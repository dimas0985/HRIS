<?php
require_once dirname(__DIR__, 2) . '/includes/middleware/role_guard.php';
require_once dirname(__DIR__, 2) . '/includes/export_helper.php';

$currentUser = guard_hrd();
$pdo = get_pdo();
$format = ($_GET['format'] ?? 'excel') === 'pdf' ? 'pdf' : 'excel';

$rowsDb = $pdo->query(
    'SELECT a.asset_code, a.asset_name, a.category, a.brand_type, a.asset_condition, a.status, e.full_name AS holder_name, a.assigned_date
     FROM company_assets a
     LEFT JOIN employees e ON e.id = a.assigned_employee_id
     ORDER BY a.asset_code ASC'
)->fetchAll();

$headers = ['Kode Aset', 'Nama Aset', 'Kategori', 'Merek/Tipe', 'Kondisi', 'Status', 'Pemegang', 'Tgl Serah Terima'];
$rows = array_map(fn($r) => [
    $r['asset_code'],
    $r['asset_name'],
    $r['category'],
    $r['brand_type'] ?: '-',
    $r['asset_condition'],
    $r['status'],
    $r['holder_name'] ?: '-',
    $r['assigned_date'] ? format_date_id($r['assigned_date']) : '-',
], $rowsDb);

log_activity($pdo, 'internal', $currentUser['id'], 'EXPORT_ASSETS', 'assets', "Export data aset perusahaan ({$format}).");

if ($format === 'pdf') {
    $html = build_pdf_report_html('Laporan Aset Perusahaan — Paycloud HRIS', get_company_settings($pdo), $headers, $rows);
    export_pdf_html($html, 'Laporan_Aset_' . date('Ymd'));
}
export_excel_table('Laporan Aset Perusahaan', $headers, $rows, 'Laporan_Aset_' . date('Ymd'));
