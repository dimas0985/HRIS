<?php
/**
 * Paycloud HRIS — Dashboard Live Stats API (AJAX Polling every 10-15s)
 */

require_once dirname(__DIR__, 2) . '/includes/middleware/role_guard.php';
$currentUser = guard_internal_any();
$pdo = get_pdo();

$totalEmployees = (int) $pdo->query("SELECT COUNT(*) FROM employees WHERE employment_status IN ('Active', 'Probation')")->fetchColumn();
$totalCandidates = (int) $pdo->query('SELECT COUNT(*) FROM candidates')->fetchColumn();
$newCandidates = (int) $pdo->query("SELECT COUNT(*) FROM candidates WHERE current_status = 'Applied'")->fetchColumn();
$inProcessCandidates = (int) $pdo->query("SELECT COUNT(*) FROM candidates WHERE current_status IN ('Screening', 'Interview', 'Offering')")->fetchColumn();
$hiredCandidates = (int) $pdo->query("SELECT COUNT(*) FROM candidates WHERE current_status = 'Hired'")->fetchColumn();
$expiringContracts = (int) $pdo->query("SELECT COUNT(*) FROM contract_histories WHERE status = 'Active' AND end_date IS NOT NULL AND end_date <= DATE_ADD(CURDATE(), INTERVAL 60 DAY)")->fetchColumn();

$latestCandidates = $pdo->query(
    'SELECT id, application_code, full_name, position_applied, current_status, submitted_at FROM candidates ORDER BY submitted_at DESC LIMIT 5'
)->fetchAll();

header('Content-Type: application/json; charset=utf-8');
echo json_encode([
    'total_employees'       => $totalEmployees,
    'total_candidates'      => $totalCandidates,
    'new_candidates'        => $newCandidates,
    'in_process_candidates' => $inProcessCandidates,
    'hired_candidates'      => $hiredCandidates,
    'expiring_contracts'    => $expiringContracts,
    'latest_candidates'     => $latestCandidates,
]);
