<?php
/**
 * Paycloud HRIS — Performance Review Module (HRD)
 */

require_once dirname(__DIR__, 2) . '/includes/middleware/role_guard.php';
$currentUser = guard_hrd();
$pdo = get_pdo();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_review') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        flash_set('error', 'Token keamanan tidak valid.');
        redirect('modules/performance/index.php');
    }

    $empId = (int) ($_POST['employee_id'] ?? 0);
    $period = trim($_POST['review_period'] ?? '');
    $qScore = min(100, max(0, (float) ($_POST['ind_quality'] ?? 0)));
    $tScore = min(100, max(0, (float) ($_POST['ind_timeliness'] ?? 0)));
    $cScore = min(100, max(0, (float) ($_POST['ind_collaboration'] ?? 0)));
    $iScore = min(100, max(0, (float) ($_POST['ind_initiative'] ?? 0)));

    $totalScore = round(($qScore + $tScore + $cScore + $iScore) / 4, 2);
    $notes = trim($_POST['supervisor_notes'] ?? '');
    $evalResult = match (true) {
        $totalScore >= 90 => 'Sangat Baik',
        $totalScore >= 75 => 'Baik',
        $totalScore >= 60 => 'Cukup',
        default           => 'Perlu Perbaikan',
    };

    $indicatorsJson = json_encode([
        'Kualitas Kerja'  => $qScore,
        'Ketepatan Waktu' => $tScore,
        'Kolaborasi Tim'  => $cScore,
        'Inisiatif'       => $iScore,
    ]);

    if ($empId <= 0 || $period === '') {
        flash_set('error', 'Karyawan dan periode penilaian wajib diisi.');
    } else {
        $pdo->prepare(
            'INSERT INTO performance_reviews (employee_id, review_period, indicators_json, total_score, supervisor_notes, evaluation_result, reviewer_id, reviewed_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW())'
        )->execute([$empId, $period, $indicatorsJson, $totalScore, $notes, $evalResult, $currentUser['id']]);
        log_activity($pdo, 'internal', $currentUser['id'], 'CREATE_PERFORMANCE_REVIEW', 'performance', "Menilai karyawan ID {$empId} periode {$period} (Skor: {$totalScore}).");
        flash_set('success', "Penilaian kinerja berhasil disimpan (Skor: {$totalScore} — {$evalResult}).");
    }
    redirect('modules/performance/index.php');
}

$employees = $pdo->query("SELECT id, employee_code, full_name, department FROM employees WHERE employment_status IN ('Active', 'Probation') ORDER BY full_name ASC")->fetchAll();
$reviews = $pdo->query(
    'SELECT pr.*, e.employee_code, e.full_name, e.department, u.full_name AS reviewer_name
     FROM performance_reviews pr
     INNER JOIN employees e ON e.id = pr.employee_id
     LEFT JOIN users u ON u.id = pr.reviewer_id
     ORDER BY pr.reviewed_at DESC'
)->fetchAll();

$pageTitle = 'Performance Review';
$activeMenu = 'performance';
include dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
    <div class="lg:col-span-4 bg-white rounded-2xl border border-pink-100 shadow-sm p-6 space-y-4 self-start">
        <h2 class="text-base font-extrabold text-[#1E294B]">Input Penilaian Karyawan</h2>
        <form method="POST" class="space-y-3 text-xs sm:text-sm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_review">
            <div>
                <label class="block font-bold text-slate-700 mb-1">Karyawan *</label>
                <select name="employee_id" required class="w-full px-3 py-2 rounded-xl border border-pink-200 bg-white">
                    <?php foreach ($employees as $e): ?>
                        <option value="<?= (int) $e['id'] ?>"><?= e($e['full_name']) ?> (<?= e($e['department']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Periode Penilaian *</label>
                <input type="text" name="review_period" required value="Q4 2026" class="w-full px-3 py-2 rounded-xl border border-pink-200">
            </div>
            <div class="grid grid-cols-2 gap-2.5">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Kualitas Kerja (0-100)</label>
                    <input type="number" name="ind_quality" min="0" max="100" value="85" required class="w-full px-3 py-2 rounded-xl border border-pink-200">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Ketepatan Waktu</label>
                    <input type="number" name="ind_timeliness" min="0" max="100" value="85" required class="w-full px-3 py-2 rounded-xl border border-pink-200">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Kolaborasi Tim</label>
                    <input type="number" name="ind_collaboration" min="0" max="100" value="88" required class="w-full px-3 py-2 rounded-xl border border-pink-200">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Inisiatif</label>
                    <input type="number" name="ind_initiative" min="0" max="100" value="84" required class="w-full px-3 py-2 rounded-xl border border-pink-200">
                </div>
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Catatan Atasan / HRD</label>
                <textarea name="supervisor_notes" rows="3" class="w-full px-3 py-2 rounded-xl border border-pink-200"></textarea>
            </div>
            <button type="submit" class="w-full py-2.5 rounded-xl bg-[#1E294B] text-white font-bold">Simpan Penilaian</button>
        </form>
    </div>

    <div class="lg:col-span-8 bg-white rounded-2xl border border-pink-100 shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-pink-100 flex items-center justify-between">
            <h2 class="text-base font-extrabold text-[#1E294B]">Riwayat Penilaian Kinerja</h2>
            <div class="flex gap-2">
                <a href="<?= e(BASE_URL) ?>/modules/performance/export.php?format=excel" class="px-3 py-1.5 rounded-xl bg-emerald-50 text-emerald-700 border border-emerald-200 text-xs font-bold">Excel</a>
                <a href="<?= e(BASE_URL) ?>/modules/performance/export.php?format=pdf" class="px-3 py-1.5 rounded-xl bg-rose-50 text-rose-700 border border-rose-200 text-xs font-bold">PDF</a>
            </div>
        </div>
        <div class="divide-y divide-pink-50">
            <?php if (empty($reviews)): ?>
                <p class="p-6 text-xs text-slate-400 text-center">Belum ada riwayat penilaian kinerja.</p>
            <?php else: ?>
                <?php foreach ($reviews as $rev): ?>
                    <div class="p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs">
                        <div class="space-y-1">
                            <p class="font-extrabold text-sm text-[#1E294B]"><?= e($rev['full_name']) ?> <span class="text-xs font-normal text-slate-500">(<?= e($rev['review_period']) ?>)</span></p>
                            <p class="text-slate-600"><?= e($rev['supervisor_notes'] ?: '-') ?></p>
                            <p class="text-[11px] text-slate-400">Penilai: <?= e($rev['reviewer_name'] ?: '-') ?> • <?= e(date('d/m/Y', strtotime($rev['reviewed_at']))) ?></p>
                        </div>
                        <div class="text-right shrink-0">
                            <p class="text-lg font-extrabold text-pink-600"><?= e(number_format((float) $rev['total_score'], 1)) ?>/100</p>
                            <span class="px-2.5 py-0.5 rounded-full bg-purple-100 text-purple-800 font-bold"><?= e($rev['evaluation_result']) ?></span>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
