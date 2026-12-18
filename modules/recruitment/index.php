<?php
/**
 * Paycloud HRIS — HRD Recruitment Pipeline & Live Candidate List
 */

require_once dirname(__DIR__, 2) . '/includes/middleware/role_guard.php';
$currentUser = guard_hrd();
$pdo = get_pdo();

$search = trim($_GET['q'] ?? '');
$status = $_GET['status'] ?? 'ALL';
$vacancyId = (int) ($_GET['vacancy_id'] ?? 0);
$dateFrom = $_GET['date_from'] ?? '';

$vacancies = $pdo->query('SELECT id, title FROM job_vacancies ORDER BY title ASC')->fetchAll();

$sql = "SELECT c.*, e.id AS employee_id
        FROM candidates c
        LEFT JOIN employees e ON e.candidate_id = c.id
        WHERE 1=1";
$params = [];

if ($search !== '') {
    $sql .= " AND (c.full_name LIKE ? OR c.email LIKE ? OR c.application_code LIKE ?)";
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
if ($status !== 'ALL' && in_array($status, ['Applied', 'Screening', 'Interview', 'Offering', 'Hired', 'Tidak Lolos'], true)) {
    $sql .= " AND c.current_status = ?";
    $params[] = $status;
}
if ($vacancyId > 0) {
    $sql .= " AND c.vacancy_id = ?";
    $params[] = $vacancyId;
}
if ($dateFrom !== '') {
    $sql .= " AND DATE(c.submitted_at) >= ?";
    $params[] = $dateFrom;
}

$sql .= " ORDER BY c.submitted_at DESC LIMIT 200";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$candidates = $stmt->fetchAll();

$totalCount = (int) $pdo->query('SELECT COUNT(*) FROM candidates')->fetchColumn();
$appliedCount = (int) $pdo->query("SELECT COUNT(*) FROM candidates WHERE current_status = 'Applied'")->fetchColumn();

$pageTitle = 'Recruitment & Kandidat';
$activeMenu = 'recruitment';
include dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="bg-white rounded-2xl border border-pink-100 shadow-sm p-5 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
    <div>
        <h2 class="text-base font-extrabold text-[#1E294B]">Pipeline Lamaran Kandidat</h2>
        <p class="text-xs text-slate-500 mt-0.5">
            Total Lamaran: <strong id="recTotalBadge"><?= $totalCount ?></strong> • Lamaran Baru (Applied): <strong id="recAppliedBadge" class="text-pink-600"><?= $appliedCount ?></strong>
            <span class="ml-2 inline-flex items-center gap-1 text-[11px] text-emerald-600 font-semibold">
                <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span> Live Auto-Sync (12s)
            </span>
        </p>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        <a href="<?= e(BASE_URL) ?>/modules/recruitment/vacancies.php" class="px-3.5 py-2 rounded-xl bg-purple-50 hover:bg-purple-100 text-purple-700 text-xs font-bold border border-purple-200">
            <i class="fa-solid fa-briefcase mr-1"></i> Kelola Lowongan
        </a>
        <a href="<?= e(BASE_URL) ?>/modules/recruitment/export.php?format=excel" class="px-3.5 py-2 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-700 text-xs font-bold border border-emerald-200">
            <i class="fa-solid fa-file-excel mr-1"></i> Export Excel
        </a>
        <a href="<?= e(BASE_URL) ?>/modules/recruitment/export.php?format=pdf" class="px-3.5 py-2 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 text-xs font-bold border border-rose-200">
            <i class="fa-solid fa-file-pdf mr-1"></i> Export PDF
        </a>
    </div>
</div>

<!-- Filter Bar -->
<form method="GET" id="filterForm" class="bg-white rounded-2xl border border-pink-100 shadow-sm p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 text-xs">
    <input type="text" name="q" value="<?= e($search) ?>" placeholder="Cari nama, email, atau kode..."
           class="px-3.5 py-2 rounded-xl border border-pink-200 focus:outline-none focus:ring-2 focus:ring-pink-400">
    <select name="vacancy_id" class="px-3 py-2 rounded-xl border border-pink-200 bg-white font-semibold">
        <option value="0">Semua Posisi</option>
        <?php foreach ($vacancies as $v): ?>
            <option value="<?= (int) $v['id'] ?>" <?= $vacancyId === (int) $v['id'] ? 'selected' : '' ?>><?= e($v['title']) ?></option>
        <?php endforeach; ?>
    </select>
    <select name="status" class="px-3 py-2 rounded-xl border border-pink-200 bg-white font-semibold">
        <option value="ALL">Semua Status</option>
        <?php foreach (['Applied', 'Screening', 'Interview', 'Offering', 'Hired', 'Tidak Lolos'] as $st): ?>
            <option value="<?= $st ?>" <?= $status === $st ? 'selected' : '' ?>><?= $st ?></option>
        <?php endforeach; ?>
    </select>
    <input type="date" name="date_from" value="<?= e($dateFrom) ?>" class="px-3 py-2 rounded-xl border border-pink-200">
    <div class="flex gap-2">
        <button type="submit" class="flex-1 py-2 rounded-xl bg-[#1E294B] text-white font-bold">Filter</button>
        <a href="<?= e(BASE_URL) ?>/modules/recruitment/index.php" class="px-3 py-2 rounded-xl bg-slate-100 text-slate-600 font-semibold">Reset</a>
    </div>
</form>

<!-- Table -->
<div class="bg-white rounded-2xl border border-pink-100 shadow-sm overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse text-xs sm:text-sm">
            <thead>
                <tr class="bg-pink-50/60 border-b border-pink-100 text-[11px] font-bold text-slate-500 uppercase">
                    <th class="py-3.5 px-4">Kandidat</th>
                    <th class="py-3.5 px-4">Posisi Dilamar</th>
                    <th class="py-3.5 px-4">Tanggal Kirim</th>
                    <th class="py-3.5 px-4">Status</th>
                    <th class="py-3.5 px-4 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody id="recTableBody" class="divide-y divide-pink-50">
                <?php if (empty($candidates)): ?>
                    <tr><td colspan="5" class="py-8 text-center text-slate-400">Belum ada data lamaran kandidat.</td></tr>
                <?php else: ?>
                    <?php foreach ($candidates as $c): ?>
                        <tr class="hover:bg-pink-50/30">
                            <td class="py-3.5 px-4">
                                <p class="font-bold text-[#1E294B]"><?= e($c['full_name']) ?></p>
                                <p class="text-xs text-slate-500"><?= e($c['email']) ?> • <?= e($c['phone']) ?></p>
                                <span class="text-[10px] font-bold text-purple-600"><?= e($c['application_code']) ?></span>
                            </td>
                            <td class="py-3.5 px-4 font-semibold text-slate-700"><?= e($c['position_applied']) ?></td>
                            <td class="py-3.5 px-4 text-xs text-slate-500"><?= e(date('d/m/Y H:i', strtotime($c['submitted_at']))) ?></td>
                            <td class="py-3.5 px-4">
                                <span class="px-2.5 py-1 rounded-full bg-purple-100 text-purple-800 text-xs font-bold"><?= e($c['current_status']) ?></span>
                                <?php if (!empty($c['employee_id'])): ?>
                                    <span class="ml-1 px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-bold">Karyawan</span>
                                <?php endif; ?>
                            </td>
                            <td class="py-3.5 px-4 text-right whitespace-nowrap space-x-1.5">
                                <a href="<?= e(BASE_URL) ?>/modules/recruitment/download_cv.php?id=<?= (int) $c['id'] ?>&type=cv" target="_blank"
                                   class="px-2.5 py-1.5 rounded-xl bg-pink-50 hover:bg-pink-100 text-pink-700 text-xs font-bold">CV</a>
                                <a href="<?= e(BASE_URL) ?>/modules/recruitment/detail.php?id=<?= (int) $c['id'] ?>"
                                   class="px-3 py-1.5 rounded-xl bg-[#1E294B] hover:bg-slate-800 text-white text-xs font-bold">Periksa</a>
                                <?php if ($currentUser['role'] === 'super_admin'): ?>
                                    <form method="POST" action="<?= e(BASE_URL) ?>/modules/recruitment/detail.php?id=<?= (int) $c['id'] ?>"
                                          onsubmit="return confirm('Hapus lamaran <?= e($c['full_name']) ?>?');" class="inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete_application">
                                        <button type="submit" class="px-2.5 py-1.5 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-xs font-bold" title="Hapus Lamaran">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div id="liveToast" class="fixed bottom-5 right-5 hidden bg-[#1E294B] text-white px-4 py-3 rounded-2xl shadow-lg text-xs font-bold z-50 border-l-4 border-pink-400"></div>

<script>
let prevTotal = <?= $totalCount ?>;
const isSuperAdmin = <?= json_encode($currentUser['role'] === 'super_admin') ?>;
const csrfTokenVal = <?= json_encode(csrf_token()) ?>;
function escHtml(s) {
    return String(s ?? '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
}
setInterval(async () => {
    try {
        const qs = new URLSearchParams(new FormData(document.getElementById('filterForm'))).toString();
        const res = await fetch('<?= e(BASE_URL) ?>/modules/recruitment/api_candidates.php?' + qs, { cache: 'no-store' });
        if (!res.ok) return;
        const data = await res.json();
        document.getElementById('recTotalBadge').textContent = data.total_count;
        document.getElementById('recAppliedBadge').textContent = data.applied_count;
        if (data.total_count > prevTotal) {
            const toast = document.getElementById('liveToast');
            toast.textContent = 'Lamaran baru masuk! Daftar kandidat diperbarui otomatis.';
            toast.classList.remove('hidden');
            setTimeout(() => toast.classList.add('hidden'), 4000);
        }
        prevTotal = data.total_count;

        const tbody = document.getElementById('recTableBody');
        if (!data.candidates || data.candidates.length === 0) {
            tbody.innerHTML = '<tr><td colspan="5" class="py-8 text-center text-slate-400">Belum ada data lamaran kandidat.</td></tr>';
            return;
        }
        tbody.innerHTML = data.candidates.map(c => `
            <tr class="hover:bg-pink-50/30">
                <td class="py-3.5 px-4">
                    <p class="font-bold text-[#1E294B]">${escHtml(c.full_name)}</p>
                    <p class="text-xs text-slate-500">${escHtml(c.email)} • ${escHtml(c.phone)}</p>
                    <span class="text-[10px] font-bold text-purple-600">${escHtml(c.application_code)}</span>
                </td>
                <td class="py-3.5 px-4 font-semibold text-slate-700">${escHtml(c.position_applied)}</td>
                <td class="py-3.5 px-4 text-xs text-slate-500">${escHtml(c.submitted_at)}</td>
                <td class="py-3.5 px-4">
                    <span class="px-2.5 py-1 rounded-full bg-purple-100 text-purple-800 text-xs font-bold">${escHtml(c.current_status)}</span>
                    ${c.employee_id ? '<span class="ml-1 px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-bold">Karyawan</span>' : ''}
                </td>
                <td class="py-3.5 px-4 text-right whitespace-nowrap space-x-1.5">
                    <a href="<?= e(BASE_URL) ?>/modules/recruitment/download_cv.php?id=${c.id}&type=cv" target="_blank" class="px-2.5 py-1.5 rounded-xl bg-pink-50 hover:bg-pink-100 text-pink-700 text-xs font-bold">CV</a>
                    <a href="<?= e(BASE_URL) ?>/modules/recruitment/detail.php?id=${c.id}" class="px-3 py-1.5 rounded-xl bg-[#1E294B] hover:bg-slate-800 text-white text-xs font-bold">Periksa</a>
                    ${isSuperAdmin ? `
                        <form method="POST" action="<?= e(BASE_URL) ?>/modules/recruitment/detail.php?id=${c.id}" onsubmit="return confirm('Hapus lamaran ini?');" class="inline">
                            <input type="hidden" name="csrf_token" value="${escHtml(csrfTokenVal)}">
                            <input type="hidden" name="action" value="delete_application">
                            <button type="submit" class="px-2.5 py-1.5 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-xs font-bold" title="Hapus Lamaran">
                                <i class="fa-solid fa-trash"></i>
                            </button>
                        </form>
                    ` : ''}
                </td>
            </tr>
        `).join('');
    } catch (e) {}
}, 12000);
</script>

<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
