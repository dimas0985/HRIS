<?php
require_once dirname(__DIR__, 2) . '/includes/middleware/role_guard.php';
require_once dirname(__DIR__, 2) . '/includes/export_helper.php';

$currentUser = guard_hrd();
$pdo = get_pdo();
$format = ($_GET['format'] ?? 'excel') === 'pdf' ? 'pdf' : 'excel';

$rowsDb = $pdo->query(
    'SELECT employee_code, full_name, email, phone, department, position, join_date, employment_type, employment_status, ptkp, base_salary
     FROM employees ORDER BY full_name ASC'
)->fetchAll();

$headers = ['NIK Karyawan', 'Nama', 'Email', 'Telepon', 'Departemen', 'Jabatan', 'Tgl Masuk', 'Tipe', 'Status', 'PTKP', 'Gaji Pokok'];
$rows = array_map(fn($r) => [
    $r['employee_code'],
    $r['full_name'],
    $r['email'],
    $r['phone'] ?: '-',
    $r['department'],
    $r['position'],
    format_date_id($r['join_date']),
    $r['employment_type'],
    $r['employment_status'],
    $r['ptkp'],
    $format === 'pdf' ? format_rupiah((float) $r['base_salary']) : (float) $r['base_salary'],
], $rowsDb);

log_activity($pdo, 'internal', $currentUser['id'], 'EXPORT_EMPLOYEES', 'employees', "Export data karyawan ({$format}).");

if ($format === 'pdf') {
    $html = build_pdf_report_html('Laporan Data Karyawan — Paycloud HRIS', get_company_settings($pdo), $headers, $rows);
    export_pdf_html($html, 'Laporan_Karyawan_' . date('Ymd'));
}
export_excel_table('Laporan Data Karyawan', $headers, $rows, 'Laporan_Karyawan_' . date('Ymd'));
