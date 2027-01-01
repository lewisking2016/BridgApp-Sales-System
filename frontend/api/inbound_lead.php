<?php
declare(strict_types=1);

/**
 * Inbound Web-to-Lead Webhook (POST JSON)
 * Accepts demo requests from dukapos.africa / bridgapp.africa.
 * Optional HMAC verification via settings key `inbound_webhook_secret`
 * passed in header `X-BridgApp-Signature` (sha256 hex of raw body).
 */
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

require_once __DIR__ . '/../../backend/app/db.php';
require_once __DIR__ . '/../../backend/app/mailer.php';

$raw = (string) file_get_contents('php://input');
$secret = trim(get_setting('inbound_webhook_secret', ''));
if ($secret !== '') {
    $sig = (string) ($_SERVER['HTTP_X_BRIDGAPP_SIGNATURE'] ?? '');
    $expected = hash_hmac('sha256', $raw, $secret);
    if (!hash_equals($expected, $sig)) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'error' => 'Invalid signature']);
        exit;
    }
}

$data = json_decode($raw, true);
if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON']);
    exit;
}

$biz = trim((string) ($data['business_name'] ?? ''));
$contact = trim((string) ($data['contact_person'] ?? '')) ?: null;
$phone = trim((string) ($data['phone'] ?? '')) ?: null;
$loc = trim((string) ($data['location_text'] ?? 'Online / Inbound'));
$notes = trim((string) ($data['notes'] ?? '')) ?: null;

if ($biz === '' || ($phone === null && $contact === null)) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'business_name and phone or contact_person required']);
    exit;
}

$pdo = db();
$ownerId = (int) ($pdo->query("SELECT id FROM users WHERE role = 'admin' AND status = 'active' ORDER BY id ASC LIMIT 1")->fetchColumn() ?: 1);
$pdo->prepare(
    "INSERT INTO leads (business_name, contact_person, phone, category, location_text, status, source, etims_interest, assigned_to, created_by, notes)
     VALUES (?, ?, ?, 'other', ?, 'new', 'inbound', ?, ?, ?, ?)"
)->execute([$biz, $contact, $phone, $loc, !empty($data['etims_interest']) ? 1 : 0, $ownerId, $ownerId, $notes]);
$leadId = (int) $pdo->lastInsertId();

foreach ($pdo->query("SELECT id, email FROM users WHERE role IN ('admin','manager') AND status = 'active'")->fetchAll() as $mgr) {
    queue_email((string) $mgr['email'], (int) $mgr['id'], "New inbound lead: {$biz}", "Inbound demo request from {$biz} ({$phone}). Review in BridgApp CRM.", 'manager_pipeline_summary', 'leads', $leadId);
}

http_response_code(201);
echo json_encode(['ok' => true, 'lead_id' => $leadId]);
