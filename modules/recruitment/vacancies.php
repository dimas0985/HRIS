<?php
/**
 * Paycloud HRIS — Job Vacancies Management (HRD)
 */

require_once dirname(__DIR__, 2) . '/includes/middleware/role_guard.php';
$currentUser = guard_hrd();
$pdo = get_pdo();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        flash_set('error', 'Token keamanan tidak valid.');
        redirect('modules/recruitment/vacancies.php');
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'save_vacancy') {
        $id = (int) ($_POST['id'] ?? 0);
        $title = trim($_POST['title'] ?? '');
        $department = trim($_POST['department'] ?? '');
        $locationType = trim($_POST['location_type'] ?? 'Hybrid - Jakarta');
        $description = trim($_POST['description'] ?? '');
        $requirements = trim($_POST['requirements'] ?? '');
        $openDate = $_POST['open_date'] ?? date('Y-m-d');
        $closeDate = !empty($_POST['close_date']) ? $_POST['close_date'] : null;
        $status = $_POST['status'] ?? 'Draft';

        if (!in_array($status, ['Draft', 'Published', 'Closed'], true)) {
            $status = 'Draft';
        }

        if ($title === '' || $department === '' || $description === '' || $requirements === '') {
            flash_set('error', 'Judul posisi, departemen, deskripsi, dan persyaratan wajib diisi.');
        } else {
            if ($id > 0) {
                $pdo->prepare(
                    'UPDATE job_vacancies SET title = ?, department = ?, description = ?, requirements = ?, location_type = ?, open_date = ?, close_date = ?, status = ? WHERE id = ?'
                )->execute([$title, $department, $description, $requirements, $locationType, $openDate, $closeDate, $status, $id]);
                log_activity($pdo, 'internal', $currentUser['id'], 'UPDATE_VACANCY', 'recruitment', "Memperbarui lowongan: {$title} ({$status}).");
                flash_set('success', "Lowongan \"{$title}\" berhasil diperbarui.");
            } else {
                $pdo->prepare(
                    'INSERT INTO job_vacancies (title, department, description, requirements, location_type, open_date, close_date, status, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
                )->execute([$title, $department, $description, $requirements, $locationType, $openDate, $closeDate, $status, $currentUser['id']]);
                log_activity($pdo, 'internal', $currentUser['id'], 'CREATE_VACANCY', 'recruitment', "Membuat lowongan baru: {$title} ({$status}).");
                flash_set('success', "Lowongan \"{$title}\" berhasil ditambahkan.");
            }
        }
        redirect('modules/recruitment/vacancies.php');
    }

    if ($action === 'change_status') {
        $id = (int) ($_POST['id'] ?? 0);
        $newStatus = $_POST['status'] ?? 'Closed';
        if (in_array($newStatus, ['Draft', 'Published', 'Closed'], true) && $id > 0) {
            $pdo->prepare('UPDATE job_vacancies SET status = ? WHERE id = ?')->execute([$newStatus, $id]);
            log_activity($pdo, 'internal', $currentUser['id'], 'VACANCY_STATUS', 'recruitment', "Mengubah status lowongan ID {$id} menjadi {$newStatus}.");
            flash_set('success', "Status lowongan diubah menjadi {$newStatus}.");
        }
        redirect('modules/recruitment/vacancies.php');
    }
}

$vacancies = $pdo->query(
    'SELECT v.*, (SELECT COUNT(*) FROM candidates c WHERE c.vacancy_id = v.id) AS applicant_count
     FROM job_vacancies v ORDER BY v.created_at DESC'
)->fetchAll();

$editVac = null;
if (!empty($_GET['edit'])) {
    $st = $pdo->prepare('SELECT * FROM job_vacancies WHERE id = ? LIMIT 1');
    $st->execute([(int) $_GET['edit']]);
    $editVac = $st->fetch() ?: null;
}

$pageTitle = 'Pengelolaan Lowongan Kerja';
$activeMenu = 'vacancies';
include dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
    <!-- Form Lowongan -->
    <div class="lg:col-span-5 bg-white rounded-2xl border border-pink-100 shadow-sm p-6 space-y-4 self-start">
        <div class="flex items-center justify-between">
            <h2 class="text-base font-extrabold text-[#1E294B]">
                <?= $editVac ? 'Edit Lowongan Kerja' : 'Buat Lowongan Kerja Baru' ?>
            </h2>
            <?php if ($editVac): ?>
                <a href="<?= e(BASE_URL) ?>/modules/recruitment/vacancies.php" class="text-xs font-semibold text-pink-600 hover:underline">+ Buat Baru</a>
            <?php endif; ?>
        </div>

        <form method="POST" class="space-y-3.5 text-xs sm:text-sm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_vacancy">
            <input type="hidden" name="id" value="<?= (int) ($editVac['id'] ?? 0) ?>">

            <div>
                <label class="block font-bold text-slate-700 mb-1">Nama Posisi *</label>
                <input type="text" name="title" required value="<?= e($editVac['title'] ?? '') ?>" placeholder="Contoh: Backend Engineer"
                       class="w-full px-3.5 py-2 rounded-xl border border-pink-200 focus:outline-none focus:ring-2 focus:ring-pink-400">
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Departemen *</label>
                    <select name="department" class="w-full px-3 py-2 rounded-xl border border-pink-200 bg-white font-semibold">
                        <?php foreach (['Technology', 'HR & FAT', 'Business Operations'] as $dept): ?>
                            <option value="<?= e($dept) ?>" <?= ($editVac['department'] ?? '') === $dept ? 'selected' : '' ?>><?= e($dept) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Lokasi / Tipe Kerja *</label>
                    <input type="text" name="location_type" required value="<?= e($editVac['location_type'] ?? 'Hybrid - Jakarta') ?>"
                           class="w-full px-3 py-2 rounded-xl border border-pink-200">
                </div>
            </div>

            <div class="grid grid-cols-3 gap-2.5">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Tgl Buka *</label>
                    <input type="date" name="open_date" required value="<?= e($editVac['open_date'] ?? date('Y-m-d')) ?>"
                           class="w-full px-2.5 py-2 rounded-xl border border-pink-200 text-xs">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Tgl Tutup</label>
                    <input type="date" name="close_date" value="<?= e($editVac['close_date'] ?? date('Y-m-d', strtotime('+30 days'))) ?>"
                           class="w-full px-2.5 py-2 rounded-xl border border-pink-200 text-xs">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Status *</label>
                    <select name="status" class="w-full px-2.5 py-2 rounded-xl border border-pink-200 bg-white text-xs font-bold">
                        <?php foreach (['Draft', 'Published', 'Closed'] as $st): ?>
                            <option value="<?= $st ?>" <?= ($editVac['status'] ?? 'Published') === $st ? 'selected' : '' ?>><?= $st ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div>
                <label class="block font-bold text-slate-700 mb-1">Deskripsi Pekerjaan *</label>
                <textarea name="description" rows="3" required class="w-full px-3.5 py-2 rounded-xl border border-pink-200"><?= e($editVac['description'] ?? '') ?></textarea>
            </div>

            <div>
                <label class="block font-bold text-slate-700 mb-1">Persyaratan *</label>
                <textarea name="requirements" rows="3" required class="w-full px-3.5 py-2 rounded-xl border border-pink-200"><?= e($editVac['requirements'] ?? '') ?></textarea>
            </div>

            <button type="submit" class="w-full py-2.5 rounded-xl bg-[#1E294B] hover:bg-slate-800 text-white font-bold shadow-sm transition">
                <i class="fa-solid fa-floppy-disk mr-1.5"></i> <?= $editVac ? 'Simpan Perubahan' : 'Simpan Lowongan' ?>
            </button>
        </form>
    </div>

    <!-- Daftar Lowongan -->
    <div class="lg:col-span-7 bg-white rounded-2xl border border-pink-100 shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-pink-100 flex items-center justify-between">
            <h2 class="text-base font-extrabold text-[#1E294B]">Daftar Lowongan (<?= count($vacancies) ?>)</h2>
            <a href="<?= e(BASE_URL) ?>/modules/recruitment/index.php" class="text-xs font-bold text-pink-600 hover:underline">Lihat Semua Pelamar →</a>
        </div>
        <div class="divide-y divide-pink-50">
            <?php foreach ($vacancies as $v): ?>
                <?php
                $badge = match ($v['status']) {
                    'Published' => 'bg-emerald-100 text-emerald-800',
                    'Draft'     => 'bg-purple-100 text-purple-800',
                    default     => 'bg-slate-200 text-slate-700',
                };
                ?>
                <div class="p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4 hover:bg-pink-50/30">
                    <div class="space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <h3 class="font-extrabold text-[#1E294B] text-sm"><?= e($v['title']) ?></h3>
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold <?= $badge ?>"><?= e($v['status']) ?></span>
                        </div>
                        <p class="text-xs text-slate-500">
                            <?= e($v['department']) ?> • <?= e($v['location_type']) ?> • Pelamar: <strong><?= (int) $v['applicant_count'] ?></strong>
                        </p>
                        <p class="text-[11px] text-slate-400">
                            Buka: <?= e(format_date_id($v['open_date'])) ?> — Tutup: <?= e($v['close_date'] ? format_date_id($v['close_date']) : 'Terbuka') ?>
                        </p>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <a href="?edit=<?= (int) $v['id'] ?>" class="px-3 py-1.5 rounded-xl bg-pink-50 hover:bg-pink-100 text-pink-700 text-xs font-bold">Edit</a>
                        <form method="POST" class="inline">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="change_status">
                            <input type="hidden" name="id" value="<?= (int) $v['id'] ?>">
                            <select name="status" onchange="this.form.submit()" class="text-xs font-semibold px-2.5 py-1.5 rounded-xl border border-pink-200 bg-white">
                                <option value="Draft" <?= $v['status'] === 'Draft' ? 'selected' : '' ?>>Draft</option>
                                <option value="Published" <?= $v['status'] === 'Published' ? 'selected' : '' ?>>Published</option>
                                <option value="Closed" <?= $v['status'] === 'Closed' ? 'selected' : '' ?>>Closed</option>
                            </select>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
