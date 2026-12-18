<?php
/**
 * Paycloud HRIS — Candidate Live Status Polling Endpoint (Own Data Only)
 */

require_once dirname(__DIR__) . '/includes/middleware/role_guard.php';
$candUser = guard_candidate();
$pdo = get_pdo();

header('Content-Type: application/json; charset=utf-8');

$appId = (int) ($_GET['app_id'] ?? 0);
if ($appId > 0) {
    $st = $pdo->prepare('SELECT id, application_code, current_status, updated_at FROM candidates WHERE id = ? AND candidate_account_id = ? LIMIT 1');
    $st->execute([$appId, $candUser['id']]);
    echo json_encode(['application' => $st->fetch() ?: null]);
    exit;
}

$apps = $pdo->prepare('SELECT id, application_code, position_applied, current_status, submitted_at, updated_at FROM candidates WHERE candidate_account_id = ? ORDER BY submitted_at DESC');
$apps->execute([$candUser['id']]);

$notifs = $pdo->prepare('SELECT id, title, message, is_read, created_at FROM candidate_notifications WHERE candidate_account_id = ? ORDER BY id DESC LIMIT 10');
$notifs->execute([$candUser['id']]);

echo json_encode([
    'applications'  => $apps->fetchAll(),
    'notifications' => $notifs->fetchAll(),
]);
