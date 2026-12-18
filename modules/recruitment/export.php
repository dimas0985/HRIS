<?php
require_once dirname(__DIR__, 2) . '/includes/middleware/role_guard.php';
require_once dirname(__DIR__, 2) . '/includes/export_helper.php';

$currentUser = guard_hrd();
$pdo = get_pdo();
$format = ($_GET['format'] ?? 'excel') === 'pdf' ? 'pdf' : 'excel';

$rowsDb = $pdo->query(
    'SELECT application_code, full_name, email, phone, position_applied, last_education, expected_salary, current_status, submitted_at
     FROM candidates ORDER BY submitted_at DESC'
)->fetchAll();

$headers = ['Kode', 'Nama Kandidat', 'Email', 'Telepon', 'Posisi', 'Pendidikan', 'Ekspektasi Gaji', 'Status', 'Tanggal Kirim'];
$rows = array_map(fn($r) => [
    $r['application_code'],
    $r['full_name'],
    $r['email'],
    $r['phone'],
    $r['position_applied'],
    $r['last_education'],
    $r['expected_salary'] ?: '-',
    $r['current_status'],
    date('d/m/Y H:i', strtotime($r['submitted_at'])),
], $rowsDb);

log_activity($pdo, 'internal', $currentUser['id'], 'EXPORT_RECRUITMENT', 'recruitment', "Export data recruitment ({$format}).");

if ($format === 'pdf') {
    $html = build_pdf_report_html('Laporan Recruitment & Kandidat — Paycloud HRIS', get_company_settings($pdo), $headers, $rows);
    export_pdf_html($html, 'Laporan_Recruitment_' . date('Ymd'));
}
export_excel_table('Laporan Recruitment & Kandidat', $headers, $rows, 'Laporan_Recruitment_' . date('Ymd'));
