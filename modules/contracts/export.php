<?php
require_once dirname(__DIR__, 2) . '/includes/middleware/role_guard.php';
require_once dirname(__DIR__, 2) . '/includes/export_helper.php';

$currentUser = guard_hrd();
$pdo = get_pdo();
$format = ($_GET['format'] ?? 'excel') === 'pdf' ? 'pdf' : 'excel';

$rowsDb = $pdo->query(
    'SELECT e.employee_code, e.full_name, e.department, e.position, ch.contract_type, ch.start_date, ch.end_date, ch.status
     FROM contract_histories ch
     INNER JOIN employees e ON e.id = ch.employee_id
     ORDER BY ch.start_date DESC'
)->fetchAll();

$headers = ['NIK Karyawan', 'Nama', 'Departemen', 'Jabatan', 'Jenis Kontrak', 'Mulai', 'Berakhir', 'Status'];
$rows = array_map(fn($r) => [
    $r['employee_code'],
    $r['full_name'],
    $r['department'],
    $r['position'],
    $r['contract_type'],
    format_date_id($r['start_date']),
    $r['end_date'] ? format_date_id($r['end_date']) : 'Tidak Terbatas',
    $r['status'],
], $rowsDb);

log_activity($pdo, 'internal', $currentUser['id'], 'EXPORT_CONTRACTS', 'contracts', "Export laporan kontrak ({$format}).");

if ($format === 'pdf') {
    $html = build_pdf_report_html('Laporan Kontrak Kerja — Paycloud HRIS', get_company_settings($pdo), $headers, $rows);
    export_pdf_html($html, 'Laporan_Kontrak_' . date('Ymd'));
}
export_excel_table('Laporan Kontrak Kerja', $headers, $rows, 'Laporan_Kontrak_' . date('Ymd'));
