<?php
/**
 * Paycloud HRIS — Payroll & PPh 21 TER Module (Super Admin HRD & Finance)
 */

require_once dirname(__DIR__, 2) . '/includes/middleware/role_guard.php';
require_once dirname(__DIR__, 2) . '/includes/payroll_calculator.php';

$currentUser = guard_payroll();
$pdo = get_pdo();

$selectedYear = (int) ($_GET['year'] ?? $_POST['period_year'] ?? date('Y'));
$selectedMonth = (int) ($_GET['month'] ?? $_POST['period_month'] ?? date('n'));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        flash_set('error', 'Token keamanan tidak valid.');
        redirect("modules/payroll/index.php?year={$selectedYear}&month={$selectedMonth}");
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'generate_single') {
        $empId = (int) ($_POST['employee_id'] ?? 0);
        $stEmp = $pdo->prepare("SELECT * FROM employees WHERE id = ? AND employment_status IN ('Active', 'Probation') LIMIT 1");
        $stEmp->execute([$empId]);
        $emp = $stEmp->fetch();

        if (!$emp) {
            flash_set('error', 'Karyawan aktif tidak ditemukan.');
        } else {
            // Prevent duplicate payroll on same period
            $dup = $pdo->prepare('SELECT id FROM payroll_records WHERE employee_id = ? AND period_year = ? AND period_month = ? LIMIT 1');
            $dup->execute([$empId, $selectedYear, $selectedMonth]);
            if ($dup->fetchColumn()) {
                flash_set('warning', "Payroll untuk {$emp['full_name']} pada periode {$selectedMonth}/{$selectedYear} sudah ada.");
            } else {
                $calc = calculate_employee_payroll_record($pdo, $emp, $selectedYear, $selectedMonth, [
                    'allowances' => (float) ($_POST['allowances'] ?? 0),
                    'overtime'   => (float) ($_POST['overtime'] ?? 0),
                    'bonus_thr'  => (float) ($_POST['bonus_thr'] ?? 0),
                    'deductions' => (float) ($_POST['deductions'] ?? 0),
                ]);

                $pdo->prepare(
                    "INSERT INTO payroll_records (
                        employee_id, period_month, period_year, base_salary, allowances, overtime, bonus_thr, deductions,
                        bpjs_kes_company, bpjs_kes_employee, bpjs_tk_company, bpjs_tk_employee,
                        gross_income, pph21_ter_category, pph21_ter_rate, pph21_amount, net_salary, status, generated_by
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Finalized', ?)"
                )->execute([
                    $empId, $selectedMonth, $selectedYear,
                    $calc['base_salary'], $calc['allowances'], $calc['overtime'], $calc['bonus_thr'], $calc['deductions'],
                    $calc['bpjs_kes_company'], $calc['bpjs_kes_employee'], $calc['bpjs_tk_company'], $calc['bpjs_tk_employee'],
                    $calc['gross_income'], $calc['pph21_ter_category'], $calc['pph21_ter_rate'], $calc['pph21_amount'], $calc['net_salary'],
                    $currentUser['id'],
                ]);

                log_activity($pdo, 'internal', $currentUser['id'], 'GENERATE_PAYROLL', 'payroll', "Membuat payroll {$emp['full_name']} periode {$selectedMonth}/{$selectedYear}.");
                flash_set('success', "Payroll {$emp['full_name']} periode {$selectedMonth}/{$selectedYear} berhasil dihitung dan disimpan.");
            }
        }
        redirect("modules/payroll/index.php?year={$selectedYear}&month={$selectedMonth}");
    }

    if ($action === 'mark_paid') {
        $recId = (int) ($_POST['record_id'] ?? 0);
        $pdo->prepare("UPDATE payroll_records SET status = 'Paid' WHERE id = ?")->execute([$recId]);
        log_activity($pdo, 'internal', $currentUser['id'], 'PAYROLL_PAID', 'payroll', "Menandai payroll record ID {$recId} sebagai Paid.");
        flash_set('success', 'Status payroll diperbarui menjadi Paid.');
        redirect("modules/payroll/index.php?year={$selectedYear}&month={$selectedMonth}");
    }
}

$activeEmployees = $pdo->query("SELECT id, employee_code, full_name, department, position FROM employees WHERE employment_status IN ('Active', 'Probation') ORDER BY full_name ASC")->fetchAll();

$stRecords = $pdo->prepare(
    'SELECT pr.*, e.employee_code, e.full_name, e.department, e.position, e.ptkp
     FROM payroll_records pr
     INNER JOIN employees e ON e.id = pr.employee_id
     WHERE pr.period_year = ? AND pr.period_month = ?
     ORDER BY e.full_name ASC'
);
$stRecords->execute([$selectedYear, $selectedMonth]);
$records = $stRecords->fetchAll();

$totalGross = array_sum(array_column($records, 'gross_income'));
$totalTax = array_sum(array_column($records, 'pph21_amount'));
$totalNet = array_sum(array_column($records, 'net_salary'));

$pageTitle = 'Payroll & PPh 21 TER';
$activeMenu = 'payroll';
include dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="bg-white rounded-2xl border border-pink-100 shadow-sm p-5 flex flex-wrap items-center justify-between gap-4">
    <div>
        <h2 class="text-base font-extrabold text-[#1E294B]">Payroll Periode <?= e(sprintf('%02d/%04d', $selectedMonth, $selectedYear)) ?></h2>
        <p class="text-xs text-slate-500">Perhitungan otomatis PPh 21 TER (PP 58/2023) dan BPJS dari database MySQL.</p>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        <form method="GET" class="flex items-center gap-2 text-xs">
            <select name="month" class="px-3 py-2 rounded-xl border border-pink-200 bg-white font-bold">
                <?php for ($m = 1; $m <= 12; $m++): ?>
                    <option value="<?= $m ?>" <?= $m === $selectedMonth ? 'selected' : '' ?>>Bulan <?= $m ?></option>
                <?php endfor; ?>
            </select>
            <input type="number" name="year" value="<?= $selectedYear ?>" min="2020" max="2035" class="w-24 px-3 py-2 rounded-xl border border-pink-200 font-bold">
            <button type="submit" class="px-3.5 py-2 rounded-xl bg-purple-100 text-purple-800 font-bold">Tampilkan</button>
        </form>
        <a href="<?= e(BASE_URL) ?>/modules/payroll/export.php?format=excel&year=<?= $selectedYear ?>&month=<?= $selectedMonth ?>" class="px-3.5 py-2 rounded-xl bg-emerald-50 text-emerald-700 border border-emerald-200 text-xs font-bold">
            <i class="fa-solid fa-file-excel mr-1"></i> Excel
        </a>
        <a href="<?= e(BASE_URL) ?>/modules/payroll/export.php?format=pdf&year=<?= $selectedYear ?>&month=<?= $selectedMonth ?>" class="px-3.5 py-2 rounded-xl bg-rose-50 text-rose-700 border border-rose-200 text-xs font-bold">
            <i class="fa-solid fa-file-pdf mr-1"></i> PDF
        </a>
    </div>
</div>

<!-- KPI Summary -->
<div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
    <div class="bg-white p-5 rounded-2xl border border-pink-100 shadow-sm">
        <p class="text-xs font-bold text-slate-500 uppercase">Total Penghasilan Bruto</p>
        <p class="text-2xl font-extrabold text-[#1E294B] mt-1"><?= e(format_rupiah($totalGross)) ?></p>
    </div>
    <div class="bg-white p-5 rounded-2xl border border-pink-100 shadow-sm">
        <p class="text-xs font-bold text-rose-500 uppercase">Total PPh 21 TER</p>
        <p class="text-2xl font-extrabold text-rose-600 mt-1"><?= e(format_rupiah($totalTax)) ?></p>
    </div>
    <div class="bg-white p-5 rounded-2xl border border-pink-100 shadow-sm">
        <p class="text-xs font-bold text-emerald-600 uppercase">Total Take Home Pay</p>
        <p class="text-2xl font-extrabold text-emerald-700 mt-1"><?= e(format_rupiah($totalNet)) ?></p>
    </div>
</div>

<!-- Generate Payroll Form -->
<div class="bg-white rounded-2xl border border-pink-100 shadow-sm p-6 space-y-4">
    <h3 class="text-sm font-extrabold text-[#1E294B]">Hitung & Simpan Payroll Karyawan</h3>
    <?php if (empty($activeEmployees)): ?>
        <p class="text-xs text-slate-500">Belum ada karyawan aktif di database. Tambahkan karyawan terlebih dahulu.</p>
    <?php else: ?>
        <form method="POST" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 text-xs items-end">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="generate_single">
            <input type="hidden" name="period_year" value="<?= $selectedYear ?>">
            <input type="hidden" name="period_month" value="<?= $selectedMonth ?>">
            <div class="lg:col-span-2">
                <label class="block font-bold text-slate-700 mb-1">Karyawan *</label>
                <select name="employee_id" required class="w-full px-3 py-2 rounded-xl border border-pink-200 bg-white font-semibold">
                    <?php foreach ($activeEmployees as $ae): ?>
                        <option value="<?= (int) $ae['id'] ?>"><?= e($ae['full_name']) ?> (<?= e($ae['employee_code']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Tunjangan (Rp)</label>
                <input type="number" name="allowances" value="0" min="0" class="w-full px-3 py-2 rounded-xl border border-pink-200">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Lembur (Rp)</label>
                <input type="number" name="overtime" value="0" min="0" class="w-full px-3 py-2 rounded-xl border border-pink-200">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Bonus / THR (Rp)</label>
                <input type="number" name="bonus_thr" value="0" min="0" class="w-full px-3 py-2 rounded-xl border border-pink-200">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Potongan Lain (Rp)</label>
                <input type="number" name="deductions" value="0" min="0" class="w-full px-3 py-2 rounded-xl border border-pink-200">
            </div>
            <div class="lg:col-span-6 flex justify-end">
                <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#1E294B] hover:bg-slate-800 text-white font-bold">
                    <i class="fa-solid fa-calculator mr-1.5"></i> Hitung & Simpan Payroll
                </button>
            </div>
        </form>
    <?php endif; ?>
</div>

<!-- Payroll Table -->
<div class="bg-white rounded-2xl border border-pink-100 shadow-sm overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse text-xs sm:text-sm">
            <thead>
                <tr class="bg-pink-50/60 border-b border-pink-100 text-[11px] font-bold text-slate-500 uppercase">
                    <th class="py-3.5 px-4">Karyawan</th>
                    <th class="py-3.5 px-4 text-right">Bruto</th>
                    <th class="py-3.5 px-4 text-right">PPh 21 TER</th>
                    <th class="py-3.5 px-4 text-right">BPJS Kry</th>
                    <th class="py-3.5 px-4 text-right">Gaji Bersih</th>
                    <th class="py-3.5 px-4">Status</th>
                    <th class="py-3.5 px-4 text-right">Slip Gaji</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-pink-50">
                <?php if (empty($records)): ?>
                    <tr><td colspan="7" class="py-8 text-center text-slate-400">Belum ada data payroll untuk periode ini.</td></tr>
                <?php else: ?>
                    <?php foreach ($records as $r): ?>
                        <tr class="hover:bg-pink-50/30">
                            <td class="py-3.5 px-4">
                                <p class="font-bold text-[#1E294B]"><?= e($r['full_name']) ?></p>
                                <p class="text-xs text-slate-500"><?= e($r['employee_code']) ?> • <?= e($r['ptkp']) ?> (TER <?= e($r['pph21_ter_category']) ?>)</p>
                            </td>
                            <td class="py-3.5 px-4 text-right font-semibold"><?= e(format_rupiah((float) $r['gross_income'])) ?></td>
                            <td class="py-3.5 px-4 text-right text-rose-600 font-semibold">-<?= e(format_rupiah((float) $r['pph21_amount'])) ?></td>
                            <td class="py-3.5 px-4 text-right text-rose-600">-<?= e(format_rupiah((float) $r['bpjs_kes_employee'] + (float) $r['bpjs_tk_employee'])) ?></td>
                            <td class="py-3.5 px-4 text-right font-extrabold text-emerald-700"><?= e(format_rupiah((float) $r['net_salary'])) ?></td>
                            <td class="py-3.5 px-4">
                                <span class="px-2.5 py-1 rounded-full text-xs font-bold <?= $r['status'] === 'Paid' ? 'bg-emerald-100 text-emerald-800' : 'bg-purple-100 text-purple-800' ?>">
                                    <?= e($r['status']) ?>
                                </span>
                            </td>
                            <td class="py-3.5 px-4 text-right whitespace-nowrap space-x-1.5">
                                <?php if ($r['status'] !== 'Paid'): ?>
                                    <form method="POST" class="inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="mark_paid">
                                        <input type="hidden" name="record_id" value="<?= (int) $r['id'] ?>">
                                        <button type="submit" class="px-2.5 py-1.5 rounded-xl bg-emerald-50 text-emerald-700 border border-emerald-200 text-xs font-bold">Tandai Paid</button>
                                    </form>
                                <?php endif; ?>
                                <a href="<?= e(BASE_URL) ?>/modules/payroll/payslip.php?id=<?= (int) $r['id'] ?>"
                                   class="px-3 py-1.5 rounded-xl bg-[#1E294B] text-white text-xs font-bold">Slip Gaji</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
