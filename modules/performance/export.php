<?php
require_once dirname(__DIR__, 2) . '/includes/middleware/role_guard.php';
require_once dirname(__DIR__, 2) . '/includes/export_helper.php';

$currentUser = guard_hrd();
$pdo = get_pdo();
$format = ($_GET['format'] ?? 'excel') === 'pdf' ? 'pdf' : 'excel';

$rowsDb = $pdo->query(
    'SELECT e.employee_code, e.full_name, e.department, pr.review_period, pr.total_score, pr.evaluation_result, pr.supervisor_notes, pr.reviewed_at
     FROM performance_reviews pr
     INNER JOIN employees e ON e.id = pr.employee_id
     ORDER BY pr.reviewed_at DESC'
)->fetchAll();

$headers = ['NIK Karyawan', 'Nama', 'Departemen', 'Periode', 'Skor Total', 'Hasil Evaluasi', 'Catatan', 'Tanggal'];
$rows = array_map(fn($r) => [
    $r['employee_code'],
    $r['full_name'],
    $r['department'],
    $r['review_period'],
    (float) $r['total_score'],
    $r['evaluation_result'],
    $r['supervisor_notes'] ?: '-',
    date('d/m/Y', strtotime($r['reviewed_at'])),
], $rowsDb);

log_activity($pdo, 'internal', $currentUser['id'], 'EXPORT_PERFORMANCE', 'performance', "Export performance review ({$format}).");

if ($format === 'pdf') {
    $html = build_pdf_report_html('Laporan Performance Review — Paycloud HRIS', get_company_settings($pdo), $headers, $rows);
    export_pdf_html($html, 'Laporan_Performance_' . date('Ymd'));
}
export_excel_table('Laporan Performance Review', $headers, $rows, 'Laporan_Performance_' . date('Ymd'));
