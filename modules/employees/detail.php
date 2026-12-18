<?php
/**
 * Paycloud HRIS — Employee Profile Detail, Edit & Documents
 */

require_once dirname(__DIR__, 2) . '/includes/middleware/role_guard.php';
require_once dirname(__DIR__, 2) . '/includes/upload_helper.php';

$currentUser = guard_hrd();
$pdo = get_pdo();

$empId = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare(
    'SELECT e.*, c.application_code, c.submitted_at
     FROM employees e
     LEFT JOIN candidates c ON c.id = e.candidate_id
     WHERE e.id = ? LIMIT 1'
);
$stmt->execute([$empId]);
$emp = $stmt->fetch();

if (!$emp) {
    http_response_code(404);
    exit('Data karyawan tidak ditemukan.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        flash_set('error', 'Token keamanan tidak valid.');
        redirect('modules/employees/detail.php?id=' . $empId);
    }

    $action = $_POST['action'] ?? '';
    if ($action === 'update_employee') {
        $pdo->prepare(
            'UPDATE employees SET
                full_name = ?, email = ?, phone = ?, address = ?, nik = ?, npwp = ?, ptkp = ?,
                department = ?, position = ?, join_date = ?, employment_type = ?, employment_status = ?,
                bank_name = ?, bank_account_number = ?, bank_account_holder = ?,
                base_salary = ?, probation_salary = ?
             WHERE id = ?'
        )->execute([
            trim($_POST['full_name'] ?? $emp['full_name']),
            strtolower(trim($_POST['email'] ?? $emp['email'])),
            trim($_POST['phone'] ?? ''),
            trim($_POST['address'] ?? ''),
            trim($_POST['nik'] ?? ''),
            trim($_POST['npwp'] ?? ''),
            $_POST['ptkp'] ?? 'TK/0',
            $_POST['department'] ?? $emp['department'],
            trim($_POST['position'] ?? $emp['position']),
            $_POST['join_date'] ?: $emp['join_date'],
            $_POST['employment_type'] ?? $emp['employment_type'],
            $_POST['employment_status'] ?? $emp['employment_status'],
            trim($_POST['bank_name'] ?? ''),
            trim($_POST['bank_account_number'] ?? ''),
            trim($_POST['bank_account_holder'] ?? ''),
            (float) ($_POST['base_salary'] ?? 0),
            (float) ($_POST['probation_salary'] ?? 0),
            $empId,
        ]);
        log_activity($pdo, 'internal', $currentUser['id'], 'UPDATE_EMPLOYEE', 'employees', "Memperbarui profil karyawan {$emp['full_name']} ({$emp['employee_code']}).");
        flash_set('success', 'Data profil karyawan berhasil diperbarui.');
        redirect('modules/employees/detail.php?id=' . $empId);
    }

    if ($action === 'upload_doc') {
        $title = trim($_POST['doc_title'] ?? 'Dokumen Karyawan');
        $up = handle_secure_upload($_FILES['doc_file'] ?? [], 'employee_docs', ['pdf', 'doc', 'docx', 'png', 'jpg', 'jpeg']);
        if (!$up['ok']) {
            flash_set('error', $up['error']);
        } else {
            $pdo->prepare(
                "INSERT INTO documents (entity_type, entity_id, title, file_path, original_name, mime_type, file_size, uploaded_by)
                 VALUES ('employee', ?, ?, ?, ?, ?, ?, ?)"
            )->execute([$empId, $title, $up['relative_path'], $up['original_name'], $up['mime_type'], $up['size'], $currentUser['id']]);
            log_activity($pdo, 'internal', $currentUser['id'], 'UPLOAD_EMP_DOC', 'employees', "Mengunggah dokumen \"{$title}\" untuk {$emp['full_name']}.");
            flash_set('success', 'Dokumen karyawan berhasil diunggah.');
        }
        redirect('modules/employees/detail.php?id=' . $empId);
    }
}

$docs = $pdo->prepare("SELECT * FROM documents WHERE entity_type = 'employee' AND entity_id = ? ORDER BY created_at DESC");
$docs->execute([$empId]);
$docs = $docs->fetchAll();

$pageTitle = 'Profil Karyawan — ' . $emp['full_name'];
$activeMenu = 'employees';
include dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="flex flex-wrap items-center justify-between gap-3">
    <a href="<?= e(BASE_URL) ?>/modules/employees/index.php" class="text-xs font-bold text-pink-600 hover:underline">← Kembali ke Daftar Karyawan</a>
    <div class="flex items-center gap-2">
        <?php if (!empty($emp['candidate_id'])): ?>
            <a href="<?= e(BASE_URL) ?>/modules/recruitment/detail.php?id=<?= (int) $emp['candidate_id'] ?>" class="px-3.5 py-1.5 rounded-xl bg-pink-50 text-pink-700 text-xs font-bold border border-pink-200">
                Riwayat Recruitment (<?= e($emp['application_code']) ?>)
            </a>
        <?php endif; ?>
        <a href="<?= e(BASE_URL) ?>/modules/contracts/history.php?employee_id=<?= (int) $emp['id'] ?>" class="px-3.5 py-1.5 rounded-xl bg-purple-50 text-purple-700 text-xs font-bold border border-purple-200">
            Riwayat Kontrak
        </a>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
    <div class="lg:col-span-8 bg-white rounded-2xl border border-pink-100 shadow-sm p-6 space-y-4">
        <h2 class="text-base font-extrabold text-[#1E294B]">Edit Profil & Data Payroll Karyawan</h2>
        <form method="POST" class="space-y-4 text-xs sm:text-sm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_employee">

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Kode Karyawan</label>
                    <input type="text" disabled value="<?= e($emp['employee_code']) ?>" class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Nama Lengkap *</label>
                    <input type="text" name="full_name" required value="<?= e($emp['full_name']) ?>" class="w-full px-3 py-2 rounded-xl border border-pink-200">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Email *</label>
                    <input type="email" name="email" required value="<?= e($emp['email']) ?>" class="w-full px-3 py-2 rounded-xl border border-pink-200">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">No. Telepon</label>
                    <input type="text" name="phone" value="<?= e($emp['phone']) ?>" class="w-full px-3 py-2 rounded-xl border border-pink-200">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">NIK</label>
                    <input type="text" name="nik" value="<?= e($emp['nik']) ?>" class="w-full px-3 py-2 rounded-xl border border-pink-200">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">NPWP</label>
                    <input type="text" name="npwp" value="<?= e($emp['npwp']) ?>" class="w-full px-3 py-2 rounded-xl border border-pink-200">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Departemen</label>
                    <select name="department" class="w-full px-3 py-2 rounded-xl border border-pink-200 bg-white">
                        <?php foreach (['Technology', 'HR & FAT', 'Business Operations'] as $d): ?>
                            <option value="<?= $d ?>" <?= $emp['department'] === $d ? 'selected' : '' ?>><?= $d ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Jabatan</label>
                    <input type="text" name="position" required value="<?= e($emp['position']) ?>" class="w-full px-3 py-2 rounded-xl border border-pink-200">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Tanggal Masuk</label>
                    <input type="date" name="join_date" required value="<?= e($emp['join_date']) ?>" class="w-full px-3 py-2 rounded-xl border border-pink-200">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Tipe Kerja</label>
                    <select name="employment_type" class="w-full px-3 py-2 rounded-xl border border-pink-200 bg-white">
                        <?php foreach (['Probation', 'PKWT', 'PKWTT', 'Internship'] as $t): ?>
                            <option value="<?= $t ?>" <?= $emp['employment_type'] === $t ? 'selected' : '' ?>><?= $t ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Status Karyawan</label>
                    <select name="employment_status" class="w-full px-3 py-2 rounded-xl border border-pink-200 bg-white">
                        <?php foreach (['Active', 'Probation', 'Offboarding', 'Resigned', 'Terminated'] as $s): ?>
                            <option value="<?= $s ?>" <?= $emp['employment_status'] === $s ? 'selected' : '' ?>><?= $s ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">PTKP</label>
                    <select name="ptkp" class="w-full px-3 py-2 rounded-xl border border-pink-200 bg-white">
                        <?php foreach (['TK/0', 'TK/1', 'TK/2', 'TK/3', 'K/0', 'K/1', 'K/2', 'K/3', 'K/I/0'] as $p): ?>
                            <option value="<?= $p ?>" <?= $emp['ptkp'] === $p ? 'selected' : '' ?>><?= $p ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Gaji Probation (Rp)</label>
                    <input type="number" name="probation_salary" value="<?= e($emp['probation_salary']) ?>" class="w-full px-3 py-2 rounded-xl border border-pink-200">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Gaji Pokok Normal (Rp)</label>
                    <input type="number" name="base_salary" value="<?= e($emp['base_salary']) ?>" class="w-full px-3 py-2 rounded-xl border border-pink-200">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 p-4 rounded-2xl bg-pink-50/50 border border-pink-100">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Nama Bank</label>
                    <input type="text" name="bank_name" value="<?= e($emp['bank_name']) ?>" placeholder="BCA / Mandiri" class="w-full px-3 py-2 rounded-xl border border-pink-200 bg-white">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Nomor Rekening</label>
                    <input type="text" name="bank_account_number" value="<?= e($emp['bank_account_number']) ?>" class="w-full px-3 py-2 rounded-xl border border-pink-200 bg-white">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Atas Nama</label>
                    <input type="text" name="bank_account_holder" value="<?= e($emp['bank_account_holder']) ?>" class="w-full px-3 py-2 rounded-xl border border-pink-200 bg-white">
                </div>
            </div>

            <div>
                <label class="block font-bold text-slate-700 mb-1">Alamat</label>
                <textarea name="address" rows="2" class="w-full px-3 py-2 rounded-xl border border-pink-200"><?= e($emp['address']) ?></textarea>
            </div>

            <button type="submit" class="px-6 py-2.5 rounded-xl bg-[#1E294B] hover:bg-slate-800 text-white font-bold shadow-sm">
                Simpan Perubahan Profil
            </button>
        </form>
    </div>

    <!-- Employee Documents -->
    <div class="lg:col-span-4 bg-white rounded-2xl border border-pink-100 shadow-sm p-6 space-y-4 self-start">
        <h2 class="text-base font-extrabold text-[#1E294B]">Dokumen Karyawan</h2>
        <form method="POST" enctype="multipart/form-data" class="space-y-3 text-xs">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="upload_doc">
            <div>
                <label class="block font-bold text-slate-700 mb-1">Judul Dokumen *</label>
                <input type="text" name="doc_title" required placeholder="Contoh: KTP / NPWP / Ijazah" class="w-full px-3 py-2 rounded-xl border border-pink-200">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Pilih File (maks. 5MB) *</label>
                <input type="file" name="doc_file" required accept=".pdf,.doc,.docx,.png,.jpg,.jpeg" class="block w-full text-xs">
            </div>
            <button type="submit" class="w-full py-2 rounded-xl bg-pink-500 hover:bg-pink-600 text-white font-bold">Unggah Dokumen</button>
        </form>

        <div class="pt-3 border-t border-pink-100 space-y-2 text-xs">
            <?php if (empty($docs)): ?>
                <p class="text-slate-400">Belum ada dokumen diunggah.</p>
            <?php else: ?>
                <?php foreach ($docs as $d): ?>
                    <div class="p-3 rounded-xl bg-pink-50/40 border border-pink-100 flex items-center justify-between gap-2">
                        <div class="truncate">
                            <p class="font-bold text-[#1E294B] truncate"><?= e($d['title']) ?></p>
                            <p class="text-[11px] text-slate-500 truncate"><?= e($d['original_name']) ?></p>
                        </div>
                        <a href="<?= e(BASE_URL) ?>/modules/employees/download_doc.php?doc_id=<?= (int) $d['id'] ?>" target="_blank"
                           class="px-2.5 py-1 rounded-lg bg-white border border-pink-200 text-pink-700 font-bold shrink-0">Unduh</a>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
