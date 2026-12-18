<?php
/**
 * Paycloud HRIS — Internal Dashboard Entry Point (Live Polling Enabled)
 */

require_once __DIR__ . '/includes/middleware/role_guard.php';
$currentUser = guard_internal_any();
$pdo = get_pdo();

$totalEmployees = (int) $pdo->query("SELECT COUNT(*) FROM employees WHERE employment_status IN ('Active', 'Probation')")->fetchColumn();
$totalCandidates = (int) $pdo->query('SELECT COUNT(*) FROM candidates')->fetchColumn();
$newCandidates = (int) $pdo->query("SELECT COUNT(*) FROM candidates WHERE current_status = 'Applied'")->fetchColumn();
$inProcessCandidates = (int) $pdo->query("SELECT COUNT(*) FROM candidates WHERE current_status IN ('Screening', 'Interview', 'Offering')")->fetchColumn();
$hiredCandidates = (int) $pdo->query("SELECT COUNT(*) FROM candidates WHERE current_status = 'Hired'")->fetchColumn();
$expiringContracts = (int) $pdo->query("SELECT COUNT(*) FROM contract_histories WHERE status = 'Active' AND end_date IS NOT NULL AND end_date <= DATE_ADD(CURDATE(), INTERVAL 60 DAY)")->fetchColumn();
$latestCandidates = $pdo->query('SELECT id, application_code, full_name, position_applied, current_status, submitted_at FROM candidates ORDER BY submitted_at DESC LIMIT 5')->fetchAll();
$recentLogs = $pdo->query('SELECT action_type, module, description, created_at FROM activity_logs ORDER BY id DESC LIMIT 6')->fetchAll();

$pageTitle = 'Dashboard HRIS';
$activeMenu = 'dashboard';
include __DIR__ . '/includes/header.php';
?>

<div id="dashNewCandAlert" class="hidden p-4 rounded-2xl bg-pink-50 border border-pink-200 text-pink-900 text-xs sm:text-sm font-bold flex items-center justify-between">
    <span><i class="fa-solid fa-bell mr-1.5 text-pink-500"></i> Lamaran kandidat baru baru saja masuk ke database!</span>
    <a href="<?= e(BASE_URL) ?>/modules/recruitment/index.php" class="px-3 py-1.5 rounded-xl bg-pink-500 text-white text-xs font-bold">Lihat Recruitment</a>
</div>

<div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
    <div class="bg-white p-5 rounded-2xl border border-pink-100 shadow-sm">
        <p class="text-xs font-bold text-pink-500 uppercase tracking-wider">Karyawan Aktif</p>
        <p id="kpiEmp" class="text-3xl font-extrabold text-[#1E294B] mt-2"><?= $totalEmployees ?></p>
        <p class="text-xs text-slate-500 mt-1">Status Active & Probation</p>
    </div>
    <div class="bg-white p-5 rounded-2xl border border-pink-100 shadow-sm">
        <p class="text-xs font-bold text-purple-500 uppercase tracking-wider">Total Kandidat</p>
        <p id="kpiTotalCand" class="text-3xl font-extrabold text-[#1E294B] mt-2"><?= $totalCandidates ?></p>
        <p class="text-xs text-slate-500 mt-1">Baru (Applied): <strong id="kpiNewCand"><?= $newCandidates ?></strong></p>
    </div>
    <div class="bg-white p-5 rounded-2xl border border-pink-100 shadow-sm">
        <p class="text-xs font-bold text-indigo-500 uppercase tracking-wider">Dalam Seleksi & Hired</p>
        <p id="kpiInProcess" class="text-3xl font-extrabold text-[#1E294B] mt-2"><?= $inProcessCandidates ?></p>
        <p class="text-xs text-slate-500 mt-1">Diterima (Hired): <strong id="kpiHired"><?= $hiredCandidates ?></strong></p>
    </div>
    <div class="bg-white p-5 rounded-2xl border border-pink-100 shadow-sm">
        <p class="text-xs font-bold text-amber-600 uppercase tracking-wider">Kontrak ≤ 60 Hari</p>
        <p id="kpiContracts" class="text-3xl font-extrabold text-[#1E294B] mt-2"><?= $expiringContracts ?></p>
        <p class="text-xs text-slate-500 mt-1">Perlu evaluasi kontrak</p>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
    <div class="lg:col-span-6 bg-white rounded-2xl border border-pink-100 shadow-sm p-6 space-y-4">
        <div class="flex items-center justify-between">
            <h2 class="text-base font-extrabold text-[#1E294B]">Lamaran Masuk Terbaru</h2>
            <span class="text-[11px] text-emerald-600 font-semibold">Live Polling (12s)</span>
        </div>
        <div id="dashLatestCandidates" class="divide-y divide-pink-50 text-xs sm:text-sm">
            <?php if (empty($latestCandidates)): ?>
                <p class="text-slate-500 py-2">Belum ada lamaran masuk.</p>
            <?php else: ?>
                <?php foreach ($latestCandidates as $lc): ?>
                    <div class="py-2.5 flex items-center justify-between gap-2">
                        <div>
                            <p class="font-bold text-[#1E294B]"><?= e($lc['full_name']) ?></p>
                            <p class="text-xs text-slate-500"><?= e($lc['position_applied']) ?> • <?= e($lc['application_code']) ?></p>
                        </div>
                        <span class="px-2.5 py-1 rounded-full bg-purple-100 text-purple-800 text-xs font-bold"><?= e($lc['current_status']) ?></span>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <div class="lg:col-span-6 bg-white rounded-2xl border border-pink-100 shadow-sm p-6 space-y-4">
        <h2 class="text-base font-extrabold text-[#1E294B]">Aktivitas Sistem Terbaru</h2>
        <?php if (empty($recentLogs)): ?>
            <p class="text-xs text-slate-500">Belum ada aktivitas tercatat.</p>
        <?php else: ?>
            <div class="divide-y divide-pink-50 text-xs sm:text-sm">
                <?php foreach ($recentLogs as $log): ?>
                    <div class="py-2.5 flex flex-col sm:flex-row sm:items-center justify-between gap-1">
                        <div>
                            <span class="inline-block px-2 py-0.5 rounded-md bg-purple-50 text-purple-700 font-bold text-[11px] mr-1.5"><?= e($log['module']) ?></span>
                            <span class="text-slate-700"><?= e($log['description']) ?></span>
                        </div>
                        <span class="text-[11px] text-slate-400 shrink-0"><?= e(date('d/m/Y H:i', strtotime($log['created_at']))) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
let dashTotalCand = <?= $totalCandidates ?>;
function escDash(s) {
    return String(s ?? '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
}
setInterval(async () => {
    try {
        const res = await fetch('<?= e(BASE_URL) ?>/modules/dashboard/api_stats.php', { cache: 'no-store' });
        if (!res.ok) return;
        const d = await res.json();
        document.getElementById('kpiEmp').textContent = d.total_employees;
        document.getElementById('kpiTotalCand').textContent = d.total_candidates;
        document.getElementById('kpiNewCand').textContent = d.new_candidates;
        document.getElementById('kpiInProcess').textContent = d.in_process_candidates;
        document.getElementById('kpiHired').textContent = d.hired_candidates;
        document.getElementById('kpiContracts').textContent = d.expiring_contracts;
        if (d.total_candidates > dashTotalCand) {
            document.getElementById('dashNewCandAlert').classList.remove('hidden');
        }
        dashTotalCand = d.total_candidates;
        const box = document.getElementById('dashLatestCandidates');
        if (d.latest_candidates && d.latest_candidates.length > 0) {
            box.innerHTML = d.latest_candidates.map(lc => `
                <div class="py-2.5 flex items-center justify-between gap-2">
                    <div>
                        <p class="font-bold text-[#1E294B]">${escDash(lc.full_name)}</p>
                        <p class="text-xs text-slate-500">${escDash(lc.position_applied)} • ${escDash(lc.application_code)}</p>
                    </div>
                    <span class="px-2.5 py-1 rounded-full bg-purple-100 text-purple-800 text-xs font-bold">${escDash(lc.current_status)}</span>
                </div>
            `).join('');
        }
    } catch (e) {}
}, 12000);
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
