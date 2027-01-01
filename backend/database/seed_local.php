<?php
declare(strict_types=1);

/**
 * CLI-only local seed script.
 * Usage: php database/seed_local.php [admin_email] [admin_password]
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

require_once __DIR__ . '/../app/db.php';

$adminEmail = strtolower(trim($argv[1] ?? 'admin@bridgapp.africa'));
$adminPass  = (string) ($argv[2] ?? 'Admin@1234!');

$pdo = db();

// 1. Seed BridgApp's two real territories (editable + Google Maps ready in Settings)
$territories = [
    ['Nairobi Core',    15, 'CBD, Westlands, Parklands, Highridge',       -1.2812000, 36.8165000, 3000],
    ['Kiambu Corridor', 10, 'Thika, Ruiru, Ruaka, Kiambu Town',           -1.1714000, 36.8356000, 6000],
];
$tStmt = $pdo->prepare(
    'INSERT INTO territories (name, daily_visit_target, areas, center_lat, center_lng, radius_metres)
     VALUES (?, ?, ?, ?, ?, ?)
     ON DUPLICATE KEY UPDATE daily_visit_target = VALUES(daily_visit_target)'
);
foreach ($territories as $t) {
    $tStmt->execute($t);
}

// 2. Seed admin account named "admin"
$uStmt = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
$uStmt->execute([$adminEmail]);
if (!$uStmt->fetchColumn()) {
    $hash = password_hash($adminPass, PASSWORD_DEFAULT);
    $ins = $pdo->prepare(
        "INSERT INTO users (name, email, phone, password_hash, role, territory_id, status)
         VALUES ('admin', ?, NULL, ?, 'admin', NULL, 'active')"
    );
    $ins->execute([$adminEmail, $hash]);
    echo "Created admin user: name=admin email={$adminEmail} password={$adminPass}\n";
    echo "IMPORTANT: Change this password immediately before production deployment.\n";
} else {
    echo "Admin user already exists: {$adminEmail}\n";
}

// 3. Seed sample Kenya public holidays (current year)
$year = date('Y');
$holidays = [
    ["{$year}-01-01", "New Year's Day"],
    ["{$year}-05-01", "Labour Day"],
    ["{$year}-06-01", "Madaraka Day"],
    ["{$year}-10-20", "Mashujaa Day"],
    ["{$year}-12-12", "Jamhuri Day"],
    ["{$year}-12-25", "Christmas Day"],
    ["{$year}-12-26", "Boxing Day"],
];
$hStmt = $pdo->prepare('INSERT IGNORE INTO holidays (holiday_date, name) VALUES (?, ?)');
foreach ($holidays as $h) {
    $hStmt->execute($h);
}

echo "Local seed complete.\n";
