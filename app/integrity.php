<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

/**
 * Calculate a rep's weekly diligence score (0–100):
 *   40% visits vs target
 *   25% calls vs target
 *   20% follow-up timeliness
 *   15% accounts won / conversion
 */
function calculate_diligence_score(int $userId): int
{
    $pdo = db();
    $month = date('Y-m-01');

    $tStmt = $pdo->prepare('SELECT target_visits, target_calls, target_won FROM targets WHERE user_id = ? AND month = ? LIMIT 1');
    $tStmt->execute([$userId, $month]);
    $target = $tStmt->fetch();

    $weekVisitTarget = max(1, (int) round(((int) ($target['target_visits'] ?? 75)) / 4));
    $weekCallTarget  = max(1, (int) round(((int) ($target['target_calls'] ?? 100)) / 4));
    $weekWonTarget   = max(1, (int) round(((int) ($target['target_won'] ?? 4)) / 4));

    $v = $pdo->prepare('SELECT COUNT(*) FROM visits WHERE user_id = ? AND check_in_time >= (CURDATE() - INTERVAL 7 DAY)');
    $v->execute([$userId]);
    $visits = (int) $v->fetchColumn();

    $c = $pdo->prepare('SELECT COUNT(*) FROM calls WHERE user_id = ? AND call_time >= (CURDATE() - INTERVAL 7 DAY)');
    $c->execute([$userId]);
    $calls = (int) $c->fetchColumn();

    $w = $pdo->prepare("SELECT COUNT(*) FROM leads WHERE assigned_to = ? AND status = 'won' AND updated_at >= (CURDATE() - INTERVAL 7 DAY)");
    $w->execute([$userId]);
    $won = (int) $w->fetchColumn();

    $od = $pdo->prepare("SELECT COUNT(*) FROM leads WHERE assigned_to = ? AND status NOT IN ('won','lost') AND next_follow_up IS NOT NULL AND next_follow_up < CURDATE()");
    $od->execute([$userId]);
    $overdue = (int) $od->fetchColumn();

    $tot = $pdo->prepare("SELECT COUNT(*) FROM leads WHERE assigned_to = ? AND status NOT IN ('won','lost') AND next_follow_up IS NOT NULL");
    $tot->execute([$userId]);
    $withFollowUp = (int) $tot->fetchColumn();

    $visitScore    = min(1.0, $visits / $weekVisitTarget) * 40;
    $callScore     = min(1.0, $calls / $weekCallTarget) * 25;
    $followupRatio = $withFollowUp > 0 ? max(0.0, 1.0 - ($overdue / $withFollowUp)) : 1.0;
    $followupScore = $followupRatio * 20;
    $wonScore      = min(1.0, $won / $weekWonTarget) * 15;

    return (int) round(min(100, $visitScore + $callScore + $followupScore + $wonScore));
}
