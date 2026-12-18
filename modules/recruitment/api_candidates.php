<?php
/**
 * Paycloud HRIS — HRD Live Candidates Polling API
 */

require_once dirname(__DIR__, 2) . '/includes/middleware/role_guard.php';
$currentUser = guard_hrd();
$pdo = get_pdo();

$search = trim($_GET['q'] ?? '');
$status = $_GET['status'] ?? 'ALL';
$vacancyId = (int) ($_GET['vacancy_id'] ?? 0);
$dateFrom = $_GET['date_from'] ?? '';

$sql = "SELECT c.id, c.application_code, c.full_name, c.email, c.phone, c.position_applied,
               c.current_status, c.submitted_at, e.id AS employee_id
        FROM candidates c
        LEFT JOIN employees e ON e.candidate_id = c.id
        WHERE 1=1";
$params = [];

if ($search !== '') {
    $sql .= " AND (c.full_name LIKE ? OR c.email LIKE ? OR c.application_code LIKE ?)";
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
if ($status !== 'ALL' && in_array($status, ['Applied', 'Screening', 'Interview', 'Offering', 'Hired', 'Tidak Lolos'], true)) {
    $sql .= " AND c.current_status = ?";
    $params[] = $status;
}
if ($vacancyId > 0) {
    $sql .= " AND c.vacancy_id = ?";
    $params[] = $vacancyId;
}
if ($dateFrom !== '') {
    $sql .= " AND DATE(c.submitted_at) >= ?";
    $params[] = $dateFrom;
}

$sql .= " ORDER BY c.submitted_at DESC LIMIT 200";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$totalCount = (int) $pdo->query('SELECT COUNT(*) FROM candidates')->fetchColumn();
$appliedCount = (int) $pdo->query("SELECT COUNT(*) FROM candidates WHERE current_status = 'Applied'")->fetchColumn();

header('Content-Type: application/json; charset=utf-8');
echo json_encode([
    'total_count'   => $totalCount,
    'applied_count' => $appliedCount,
    'candidates'    => $rows,
]);
