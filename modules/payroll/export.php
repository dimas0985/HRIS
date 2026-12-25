<?php
require_once dirname(__DIR__, 2) . '/includes/middleware/role_guard.php';
require_once dirname(__DIR__, 2) . '/includes/export_helper.php';

$currentUser = guard_payroll();
$pdo = get_pdo();
$format = $_GET['format'] ?? 'excel';
if (!in_array($format, ['excel', 'pdf', 'payslip_pdf'], true)) {
    http_response_code(400);
    exit('Format export tidak valid.');
}
$company = get_company_settings($pdo);

if ($format === 'payslip_pdf') {
    $recId = (int) ($_GET['id'] ?? 0);
    $st = $pdo->prepare(
        'SELECT pr.*, e.employee_code, e.full_name, e.department, e.position, e.ptkp, e.bank_name, e.bank_account_number
         FROM payroll_records pr
         INNER JOIN employees e ON e.id = pr.employee_id
         WHERE pr.id = ? LIMIT 1'
    );
    $st->execute([$recId]);
    $r = $st->fetch();
    if (!$r) {
        http_response_code(404);
        exit('Slip gaji tidak ditemukan.');
    }

    $totDed = (float) $r['deductions'] + (float) $r['pph21_amount'] + (float) $r['bpjs_kes_employee'] + (float) $r['bpjs_tk_employee'];
    $draftBanner = $r['status'] === 'Draft' ? '<div style="border:1px solid #f59e0b;background:#fffbeb;color:#92400e;padding:10px;font-weight:bold;margin-bottom:12px;">DRAFT - INTERNAL, BUKAN SLIP GAJI RESMI</div>' : '';
    $statusLabel = 'STATUS PAYROLL: ' . e($r['status']) . ($r['status'] === 'Draft' ? ' - INTERNAL' : '');
    $signatoryHtml = $r['status'] === 'Draft' ? '<p style="text-align:right;margin-top:28px;color:#b45309;font-weight:bold;">Belum difinalisasi - tidak sah sebagai slip resmi</p>' : '<p style="text-align:right;margin-top:28px;">Disahkan oleh,<br><br><br><strong>' . e($company['hr_signatory_name']) . '</strong><br>' . e($company['hr_signatory_title']) . '</p>';
    $html = '<!DOCTYPE html><html><head><meta charset="UTF-8"><style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1E294B; }
        .box { border: 1px solid #f9a8d4; border-radius: 8px; padding: 14px; margin-bottom: 12px; }
        table { width: 100%; border-collapse: collapse; margin-top: 6px; }
        td { padding: 4px 2px; }
        .right { text-align: right; }
        .net { background: #1E294B; color: #fff; padding: 10px 14px; font-weight: bold; font-size: 13px; }
    </style></head><body>' . $draftBanner
        . '<h2 style="margin:0;">' . e(strtoupper($company['company_name'])) . ' — SLIP GAJI KARYAWAN</h2>'
        . '<p style="margin:2px 0 12px 0;color:#64748b;">' . e($company['company_address']) . ' | Periode ' . sprintf('%02d/%04d', $r['period_month'], $r['period_year']) . '<br><strong>' . $statusLabel . '</strong></p>'
        . '<div class="box"><strong>' . e($r['full_name']) . '</strong> (' . e($r['employee_code']) . ')<br>'
        . e($r['position']) . ' — ' . e($r['department']) . ' | PTKP: ' . e($r['ptkp']) . ' (TER ' . e($r['pph21_ter_category']) . ')</div>'
        . '<div class="box"><strong>A. Penghasilan</strong><table>'
        . '<tr><td>Gaji Pokok</td><td class="right">' . e(format_rupiah((float) $r['base_salary'])) . '</td></tr>'
        . '<tr><td>Tunjangan</td><td class="right">' . e(format_rupiah((float) $r['allowances'])) . '</td></tr>'
        . '<tr><td>Lembur</td><td class="right">' . e(format_rupiah((float) $r['overtime'])) . '</td></tr>'
        . '<tr><td>Bonus / THR</td><td class="right">' . e(format_rupiah((float) $r['bonus_thr'])) . '</td></tr>'
        . '<tr><td><strong>Total Bruto</strong></td><td class="right"><strong>' . e(format_rupiah((float) $r['gross_income'])) . '</strong></td></tr>'
        . '</table></div>'
        . '<div class="box"><strong>B. Potongan</strong><table>'
        . '<tr><td>PPh 21 TER</td><td class="right">-' . e(format_rupiah((float) $r['pph21_amount'])) . '</td></tr>'
        . '<tr><td>BPJS Kesehatan (Karyawan)</td><td class="right">-' . e(format_rupiah((float) $r['bpjs_kes_employee'])) . '</td></tr>'
        . '<tr><td>BPJS TK (Karyawan)</td><td class="right">-' . e(format_rupiah((float) $r['bpjs_tk_employee'])) . '</td></tr>'
        . '<tr><td>Potongan Lainnya</td><td class="right">-' . e(format_rupiah((float) $r['deductions'])) . '</td></tr>'
        . '<tr><td><strong>Total Potongan</strong></td><td class="right"><strong>-' . e(format_rupiah($totDed)) . '</strong></td></tr>'
        . '</table></div>'
        . '<div class="net">TAKE HOME PAY (NETTO): ' . e(format_rupiah((float) $r['net_salary'])) . '</div>'
        . $signatoryHtml
        . '</body></html>';

    log_activity($pdo, 'internal', $currentUser['id'], 'EXPORT_PAYSLIP', 'payroll', "Mengunduh slip gaji PDF ID {$recId}.");
    export_pdf_html($html, 'Slip_Gaji_' . $r['employee_code'] . '_' . $r['period_year'] . $r['period_month'], 'portrait');
}

$year = (int) ($_GET['year'] ?? date('Y'));
$month = (int) ($_GET['month'] ?? date('n'));
$st = $pdo->prepare(
    'SELECT pr.*, e.employee_code, e.full_name, e.department, e.ptkp
     FROM payroll_records pr
     INNER JOIN employees e ON e.id = pr.employee_id
     WHERE pr.period_year = ? AND pr.period_month = ?
     ORDER BY e.full_name ASC'
);
$st->execute([$year, $month]);
$rowsDb = $st->fetchAll();
$hasDrafts = count(array_filter($rowsDb, static fn(array $row): bool => $row['status'] === 'Draft')) > 0;

$headers = ['NIK Karyawan', 'Nama', 'Departemen', 'PTKP', 'TER', 'Bruto', 'PPh 21', 'BPJS Kry', 'Gaji Bersih', 'Status'];
$rows = array_map(fn($r) => [
    $r['employee_code'],
    $r['full_name'],
    $r['department'],
    $r['ptkp'],
    $r['pph21_ter_category'],
    $format === 'pdf' ? format_rupiah((float) $r['gross_income']) : (float) $r['gross_income'],
    $format === 'pdf' ? format_rupiah((float) $r['pph21_amount']) : (float) $r['pph21_amount'],
    $format === 'pdf' ? format_rupiah((float) $r['bpjs_kes_employee'] + (float) $r['bpjs_tk_employee']) : ((float) $r['bpjs_kes_employee'] + (float) $r['bpjs_tk_employee']),
    $format === 'pdf' ? format_rupiah((float) $r['net_salary']) : (float) $r['net_salary'],
    $r['status'] === 'Draft' ? 'Draft - INTERNAL, NOT OFFICIAL' : $r['status'],
], $rowsDb);

log_activity($pdo, 'internal', $currentUser['id'], 'EXPORT_PAYROLL', 'payroll', "Export laporan payroll {$month}/{$year} ({$format}).");

if ($format === 'pdf') {
    $reportTitle = $hasDrafts ? "Laporan Payroll Internal (Draft termasuk) Periode {$month}/{$year}" : "Laporan Payroll Periode {$month}/{$year}";
    $html = build_pdf_report_html($reportTitle, $company, $headers, $rows);
    export_pdf_html($html, "Laporan_Payroll_{$year}_{$month}");
}
$workbookTitle = $hasDrafts ? "Laporan Payroll INTERNAL - Draft termasuk {$month}/{$year}" : "Laporan Payroll {$month}/{$year}";
export_excel_table($workbookTitle, $headers, $rows, "Laporan_Payroll_{$year}_{$month}");
