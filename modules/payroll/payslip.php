<?php
/**
 * Paycloud HRIS — Official Payslip View (with Company Identity)
 */

require_once dirname(__DIR__, 2) . '/includes/middleware/role_guard.php';
$currentUser = guard_payroll();
$pdo = get_pdo();

$recId = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare(
    'SELECT pr.*, e.employee_code, e.full_name, e.department, e.position, e.ptkp, e.bank_name, e.bank_account_number
     FROM payroll_records pr
     INNER JOIN employees e ON e.id = pr.employee_id
     WHERE pr.id = ? LIMIT 1'
);
$stmt->execute([$recId]);
$r = $stmt->fetch();

if (!$r) {
    http_response_code(404);
    exit('Slip gaji tidak ditemukan.');
}

$company = get_company_settings($pdo);
$totalDeductions = (float) $r['deductions'] + (float) $r['pph21_amount'] + (float) $r['bpjs_kes_employee'] + (float) $r['bpjs_tk_employee'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Slip Gaji <?= e($r['full_name']) ?> — <?= e($company['company_name']) ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; background-color: #FFFDF9; color: #1E294B; }
        @media print { .no-print { display: none !important; } body { background: #fff; } }
    </style>
</head>
<body class="p-4 sm:p-8">
    <div class="max-w-2xl mx-auto space-y-4">
        <div class="flex items-center justify-between no-print">
            <a href="<?= e(BASE_URL) ?>/modules/payroll/index.php?year=<?= (int) $r['period_year'] ?>&month=<?= (int) $r['period_month'] ?>" class="text-xs font-bold text-pink-600 hover:underline">← Kembali ke Payroll</a>
            <div class="flex gap-2">
                <a href="<?= e(BASE_URL) ?>/modules/payroll/export.php?format=payslip_pdf&id=<?= (int) $r['id'] ?>" class="px-4 py-2 rounded-xl bg-rose-500 text-white text-xs font-bold">Unduh PDF</a>
                <button onclick="window.print()" class="px-4 py-2 rounded-xl bg-[#1E294B] text-white text-xs font-bold">Cetak</button>
            </div>
        </div>

        <div class="bg-white rounded-3xl border border-pink-100 shadow-sm p-6 sm:p-8 space-y-5 text-xs sm:text-sm">
            <?php if ($r['status'] === 'Draft'): ?>
                <div class="rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 font-extrabold text-amber-900">DRAFT — INTERNAL, BUKAN SLIP GAJI RESMI</div>
            <?php endif; ?>
            <div class="border-b border-pink-100 pb-4 flex justify-between items-start">
                <div>
                    <h1 class="text-lg font-extrabold text-[#1E294B]"><?= e(strtoupper($company['company_name'])) ?></h1>
                    <p class="text-xs text-slate-500"><?= e($company['company_address']) ?></p>
                    <p class="text-xs font-bold mt-1 <?= $r['status'] === 'Draft' ? 'text-amber-700' : 'text-slate-600' ?>">STATUS PAYROLL: <?= e($r['status']) ?><?= $r['status'] === 'Draft' ? ' — INTERNAL' : '' ?></p>
                    <p class="text-xs font-bold text-pink-600 mt-1">SLIP GAJI KARYAWAN • PERIODE <?= e(sprintf('%02d/%04d', $r['period_month'], $r['period_year'])) ?></p>
                </div>
                <span class="px-3 py-1 rounded-full bg-purple-100 text-purple-800 text-xs font-bold">PTKP: <?= e($r['ptkp']) ?> (TER <?= e($r['pph21_ter_category']) ?>)</span>
            </div>

            <div class="grid grid-cols-2 gap-2 bg-pink-50/40 p-4 rounded-2xl border border-pink-100 text-xs">
                <div><strong>Nama:</strong> <?= e($r['full_name']) ?> (<?= e($r['employee_code']) ?>)</div>
                <div><strong>Departemen:</strong> <?= e($r['department']) ?></div>
                <div><strong>Jabatan:</strong> <?= e($r['position']) ?></div>
                <div><strong>Rekening:</strong> <?= e(($r['bank_name'] ?: '-') . ' ' . ($r['bank_account_number'] ?: '')) ?></div>
            </div>

            <div class="space-y-1.5 text-xs">
                <p class="font-extrabold uppercase text-slate-700 border-b border-pink-100 pb-1">A. Penghasilan</p>
                <div class="flex justify-between"><span>Gaji Pokok</span><span><?= e(format_rupiah((float) $r['base_salary'])) ?></span></div>
                <div class="flex justify-between"><span>Tunjangan</span><span><?= e(format_rupiah((float) $r['allowances'])) ?></span></div>
                <div class="flex justify-between"><span>Lembur</span><span><?= e(format_rupiah((float) $r['overtime'])) ?></span></div>
                <div class="flex justify-between"><span>Bonus / THR</span><span><?= e(format_rupiah((float) $r['bonus_thr'])) ?></span></div>
                <div class="flex justify-between font-bold pt-1 border-t border-pink-50"><span>Total Bruto</span><span><?= e(format_rupiah((float) $r['gross_income'])) ?></span></div>
            </div>

            <div class="space-y-1.5 text-xs">
                <p class="font-extrabold uppercase text-rose-700 border-b border-pink-100 pb-1">B. Potongan</p>
                <div class="flex justify-between"><span>PPh 21 TER (<?= e(number_format((float) $r['pph21_ter_rate'] * 100, 2)) ?>%)</span><span class="text-rose-600">-<?= e(format_rupiah((float) $r['pph21_amount'])) ?></span></div>
                <div class="flex justify-between"><span>BPJS Kesehatan (Karyawan)</span><span class="text-rose-600">-<?= e(format_rupiah((float) $r['bpjs_kes_employee'])) ?></span></div>
                <div class="flex justify-between"><span>BPJS Ketenagakerjaan (Karyawan)</span><span class="text-rose-600">-<?= e(format_rupiah((float) $r['bpjs_tk_employee'])) ?></span></div>
                <div class="flex justify-between"><span>Potongan Lainnya</span><span class="text-rose-600">-<?= e(format_rupiah((float) $r['deductions'])) ?></span></div>
                <div class="flex justify-between font-bold text-rose-700 pt-1 border-t border-pink-50"><span>Total Potongan</span><span>-<?= e(format_rupiah($totalDeductions)) ?></span></div>
            </div>

            <div class="bg-[#1E294B] text-white p-4 rounded-2xl flex justify-between items-center">
                <span class="font-bold text-xs uppercase">Take Home Pay (Gaji Bersih)</span>
                <span class="text-lg font-extrabold"><?= e(format_rupiah((float) $r['net_salary'])) ?></span>
            </div>

            <div class="flex justify-between items-end pt-3 text-xs text-slate-500">
                <span>Iuran BPJS Perusahaan: <?= e(format_rupiah((float) $r['bpjs_kes_company'] + (float) $r['bpjs_tk_company'])) ?></span>
                <div class="text-right">
                    <?php if ($r['status'] === 'Draft'): ?>
                        <p class="font-bold text-amber-700">Belum difinalisasi — tidak sah sebagai slip resmi</p>
                    <?php else: ?>
                        <p>Disahkan oleh,</p>
                        <p class="font-bold text-[#1E294B] mt-6"><?= e($company['hr_signatory_name']) ?></p>
                        <p class="text-[11px]"><?= e($company['hr_signatory_title']) ?></p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
