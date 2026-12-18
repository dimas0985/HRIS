<?php
/**
 * Paycloud HRIS — BPJS Kesehatan & Ketenagakerjaan Module (HRD)
 */

require_once dirname(__DIR__, 2) . '/includes/middleware/role_guard.php';
require_once dirname(__DIR__, 2) . '/includes/payroll_calculator.php';

$currentUser = guard_hrd();
$pdo = get_pdo();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_bpjs') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        flash_set('error', 'Token keamanan tidak valid.');
        redirect('modules/bpjs/index.php');
    }

    $empId = (int) ($_POST['employee_id'] ?? 0);
    $kesNo = trim($_POST['bpjs_kes_number'] ?? '');
    $tkNo = trim($_POST['bpjs_tk_number'] ?? '');
    $status = $_POST['bpjs_status'] ?? 'Belum Terdaftar';
    $notes = trim($_POST['bpjs_notes'] ?? '');

    if (!in_array($status, ['Belum Terdaftar', 'Aktif', 'Nonaktif'], true)) {
        $status = 'Belum Terdaftar';
    }

    $pdo->prepare('UPDATE employees SET bpjs_kes_number = ?, bpjs_tk_number = ?, bpjs_status = ?, bpjs_notes = ? WHERE id = ?')
        ->execute([$kesNo, $tkNo, $status, $notes, $empId]);
    log_activity($pdo, 'internal', $currentUser['id'], 'UPDATE_BPJS', 'bpjs', "Memperbarui data BPJS karyawan ID {$empId} ({$status}).");
    flash_set('success', 'Data kepesertaan BPJS berhasil diperbarui.');
    redirect('modules/bpjs/index.php');
}

$employees = $pdo->query("SELECT * FROM employees WHERE employment_status IN ('Active', 'Probation') ORDER BY full_name ASC")->fetchAll();

$pageTitle = 'BPJS Karyawan';
$activeMenu = 'bpjs';
include dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="bg-white rounded-2xl border border-pink-100 shadow-sm p-5">
    <h2 class="text-base font-extrabold text-[#1E294B]">Kepesertaan & Iuran BPJS (Syarat Masa Kerja ≥ 6 Bulan / Aktif)</h2>
    <p class="text-xs text-slate-500 mt-0.5">Cap BPJS Kesehatan: Rp 12.000.000 (4% PT / 1% Kry) • Cap JP: Rp 11.086.300 (2% PT / 1% Kry).</p>
</div>

<div class="bg-white rounded-2xl border border-pink-100 shadow-sm overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse text-xs sm:text-sm">
            <thead>
                <tr class="bg-pink-50/60 border-b border-pink-100 text-[11px] font-bold text-slate-500 uppercase">
                    <th class="py-3.5 px-4">Karyawan & Masa Kerja</th>
                    <th class="py-3.5 px-4">Nomor BPJS Kes & TK</th>
                    <th class="py-3.5 px-4">Status</th>
                    <th class="py-3.5 px-4 text-right">Iuran PT / Kry</th>
                    <th class="py-3.5 px-4 text-right">Simpan</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-pink-50">
                <?php foreach ($employees as $emp): ?>
                    <?php $bpjs = calculate_bpjs_contributions($emp, (float) $emp['base_salary'], date('Y-m-d')); ?>
                    <tr class="hover:bg-pink-50/30">
                        <form method="POST">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="update_bpjs">
                            <input type="hidden" name="employee_id" value="<?= (int) $emp['id'] ?>">
                            <td class="py-3.5 px-4">
                                <p class="font-bold text-[#1E294B]"><?= e($emp['full_name']) ?></p>
                                <p class="text-xs text-slate-500">Join: <?= e(format_date_id($emp['join_date'])) ?> (<?= (int) $bpjs['months_worked'] ?> bln)</p>
                            </td>
                            <td class="py-3.5 px-4 space-y-1.5">
                                <input type="text" name="bpjs_kes_number" value="<?= e($emp['bpjs_kes_number']) ?>" placeholder="No. BPJS Kes"
                                       class="w-full px-2.5 py-1.5 rounded-lg border border-pink-200 text-xs">
                                <input type="text" name="bpjs_tk_number" value="<?= e($emp['bpjs_tk_number']) ?>" placeholder="No. BPJS TK"
                                       class="w-full px-2.5 py-1.5 rounded-lg border border-pink-200 text-xs">
                            </td>
                            <td class="py-3.5 px-4 space-y-1.5">
                                <select name="bpjs_status" class="w-full px-2.5 py-1.5 rounded-lg border border-pink-200 bg-white text-xs font-semibold">
                                    <?php foreach (['Belum Terdaftar', 'Aktif', 'Nonaktif'] as $st): ?>
                                        <option value="<?= $st ?>" <?= $emp['bpjs_status'] === $st ? 'selected' : '' ?>><?= $st ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <input type="text" name="bpjs_notes" value="<?= e($emp['bpjs_notes']) ?>" placeholder="Catatan administrasi"
                                       class="w-full px-2.5 py-1 rounded-lg border border-pink-100 text-[11px]">
                            </td>
                            <td class="py-3.5 px-4 text-right text-xs">
                                <?php if ($bpjs['eligible']): ?>
                                    <p class="font-bold text-[#1E294B]">PT: <?= e(format_rupiah($bpjs['total_company'])) ?></p>
                                    <p class="text-rose-600">Kry: -<?= e(format_rupiah($bpjs['total_employee'])) ?></p>
                                <?php else: ?>
                                    <span class="text-slate-400">Belum Eligible (&lt;6 Bln)</span>
                                <?php endif; ?>
                            </td>
                            <td class="py-3.5 px-4 text-right">
                                <button type="submit" class="px-3.5 py-1.5 rounded-xl bg-[#1E294B] text-white text-xs font-bold">Simpan</button>
                            </td>
                        </form>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
