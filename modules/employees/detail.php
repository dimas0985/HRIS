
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

    /*
    |--------------------------------------------------------------------------
    | RECORD RESIGNATION
    |--------------------------------------------------------------------------
    */
    if ($action === 'record_resignation') {
        if ($currentUser['role'] !== 'super_admin') {
            http_response_code(403);
            exit('Akses ditolak.');
        }

        $requestDate = trim($_POST['request_date'] ?? '');
        $effectiveDate = trim($_POST['effective_date'] ?? '');
        $reason = trim($_POST['reason'] ?? '');
        $hrNotes = trim($_POST['hr_notes'] ?? '');

        $allowedReasons = [
            'Keinginan pribadi',
            'Mendapatkan pekerjaan baru',
            'Melanjutkan pendidikan',
            'Alasan keluarga',
            'Tidak dapat melanjutkan pekerjaan',
            'Alasan lainnya'
        ];

        $validDate = static function (string $value): bool {
            $date = DateTime::createFromFormat('!Y-m-d', $value);
            return $date !== false && $date->format('Y-m-d') === $value;
        };

        if (
            !$validDate($requestDate) ||
            !$validDate($effectiveDate) ||
            $effectiveDate < $requestDate ||
            !in_array($reason, $allowedReasons, true)
        ) {
            flash_set('error', 'Tanggal atau alasan pengunduran diri tidak valid.');
            redirect('modules/employees/detail.php?id=' . $empId);
        }

        try {
            $pdo->beginTransaction();

            // Kunci data karyawan selama proses pencatatan.
            $lock = $pdo->prepare(
                'SELECT employment_status
                 FROM employees
                 WHERE id = ? AND archived_at IS NULL
                 FOR UPDATE'
            );
            $lock->execute([$empId]);
            $statusBefore = $lock->fetchColumn();

            if (!$statusBefore || $statusBefore === 'Resigned') {
                throw new RuntimeException(
                    'Karyawan tidak aktif atau sudah berstatus Resigned.'
                );
            }

            // Cegah pencatatan pengunduran diri ganda.
            $duplicate = $pdo->prepare(
                "SELECT id
                 FROM employee_resignations
                 WHERE employee_id = ?
                   AND status = 'Recorded'
                 LIMIT 1
                 FOR UPDATE"
            );
            $duplicate->execute([$empId]);

            if ($duplicate->fetchColumn()) {
                throw new RuntimeException(
                    'Riwayat pengunduran diri karyawan ini sudah tercatat.'
                );
            }

            // Periksa data Offboarding terakhir milik karyawan.
            $offboardingStmt = $pdo->prepare(
                'SELECT id, exit_date, exit_reason, status
                 FROM offboarding_records
                 WHERE employee_id = ?
                 ORDER BY id DESC
                 LIMIT 1
                 FOR UPDATE'
            );
            $offboardingStmt->execute([$empId]);
            $offboarding = $offboardingStmt->fetch(PDO::FETCH_ASSOC);

            if ($offboarding) {
                // Pastikan alasan Offboarding sesuai dengan pengunduran diri.
                if ($offboarding['exit_reason'] !== 'Resign') {
                    throw new RuntimeException(
                        'Alasan Offboarding bukan Resign. Pencatatan pengunduran diri tidak dapat dilanjutkan.'
                    );
                }

                // exit_date menjadi sumber tanggal efektif pengunduran diri.
                $effectiveDate = $offboarding['exit_date'];

            } elseif ($statusBefore === 'Offboarding') {
                throw new RuntimeException(
                    'Data Offboarding karyawan tidak ditemukan. Periksa data Offboarding terlebih dahulu.'
                );
            }

            if (
                !$validDate($effectiveDate) ||
                $effectiveDate < $requestDate
            ) {
                throw new RuntimeException(
                    'Tanggal pengajuan tidak boleh melewati tanggal efektif pengunduran diri.'
                );
            }

            // Menggunakan tanggal database agar konsisten.
            $today = $pdo->query('SELECT CURDATE()')->fetchColumn();

            // Status Resigned hanya setelah tanggal efektif terlewati.
            $statusAfter = ($effectiveDate < $today)
                ? 'Resigned'
                : $statusBefore;

            // Simpan histori pengunduran diri dan catatan HRD.
            $insert = $pdo->prepare(
                "INSERT INTO employee_resignations (
                    employee_id,
                    request_date,
                    effective_date,
                    reason,
                    hr_notes,
                    employment_status_before,
                    employment_status_after,
                    recorded_by
                ) VALUES (?, ?, ?, ?, ?, ?, 'Resigned', ?)"
            );

            $insert->execute([
                $empId,
                $requestDate,
                $effectiveDate,
                $reason,
                $hrNotes !== '' ? $hrNotes : null,
                $statusBefore,
                (int) $currentUser['id']
            ]);

            // Jangan mengubah status sebelum tanggal efektif terlewati.
            if ($statusAfter === 'Resigned') {
                $update = $pdo->prepare(
                    "UPDATE employees
                     SET employment_status = 'Resigned'
                     WHERE id = ? AND archived_at IS NULL"
                );
                $update->execute([$empId]);
            }

            $pdo->commit();

            log_activity(
                $pdo,
                'internal',
                (int) $currentUser['id'],
                'RECORD_RESIGNATION',
                'employees',
                json_encode([
                    'employee_id' => $empId,
                    'old_status' => $statusBefore,
                    'new_status' => $statusAfter,
                    'effective_date' => $effectiveDate,
                    'offboarding_id' => $offboarding['id'] ?? null
                ], JSON_UNESCAPED_UNICODE)
            );

            flash_set(
                'success',
                'Pengunduran diri berhasil dicatat. Tanggal efektif telah disesuaikan dengan data Offboarding jika tersedia.'
            );

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            flash_set(
                'error',
                'Gagal mencatat pengunduran diri: ' . $e->getMessage()
            );
        }

        redirect('modules/employees/detail.php?id=' . $empId);
    }

    /*
    |--------------------------------------------------------------------------
    | UPDATE EMPLOYEE
    |--------------------------------------------------------------------------
    */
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

        log_activity(
            $pdo,
            'internal',
            $currentUser['id'],
            'UPDATE_EMPLOYEE',
            'employees',
            "Memperbarui profil karyawan {$emp['full_name']} ({$emp['employee_code']})."
        );

        flash_set('success', 'Data profil karyawan berhasil diperbarui.');
        redirect('modules/employees/detail.php?id=' . $empId);
    }

    /*
    |--------------------------------------------------------------------------
    | UPLOAD EMPLOYEE DOCUMENT
    |--------------------------------------------------------------------------
    */
    if ($action === 'upload_doc') {
        $title = trim($_POST['doc_title'] ?? 'Dokumen Karyawan');

        $up = handle_secure_upload(
            $_FILES['doc_file'] ?? [],
            'employee_docs',
            ['pdf', 'doc', 'docx', 'png', 'jpg', 'jpeg']
        );

        if (!$up['ok']) {
            flash_set('error', $up['error']);
        } else {
            $pdo->prepare(
                "INSERT INTO documents (
                    entity_type,
                    entity_id,
                    title,
                    file_path,
                    original_name,
                    mime_type,
                    file_size,
                    uploaded_by
                ) VALUES ('employee', ?, ?, ?, ?, ?, ?, ?)"
            )->execute([
                $empId,
                $title,
                $up['relative_path'],
                $up['original_name'],
                $up['mime_type'],
                $up['size'],
                $currentUser['id']
            ]);

            log_activity(
                $pdo,
                'internal',
                $currentUser['id'],
                'UPLOAD_EMP_DOC',
                'employees',
                "Mengunggah dokumen \"{$title}\" untuk {$emp['full_name']}."
            );

            flash_set('success', 'Dokumen karyawan berhasil diunggah.');
        }

        redirect('modules/employees/detail.php?id=' . $empId);
    }
}

/*
|--------------------------------------------------------------------------
| EMPLOYEE DOCUMENTS
|--------------------------------------------------------------------------
*/
$docs = $pdo->prepare(
    "SELECT *
     FROM documents
     WHERE entity_type = 'employee'
       AND entity_id = ?
     ORDER BY created_at DESC"
);
$docs->execute([$empId]);
$docs = $docs->fetchAll();

/*
|--------------------------------------------------------------------------
| RESIGNATION HISTORY
|--------------------------------------------------------------------------
*/
$resignations = $pdo->prepare(
    'SELECT er.*, u.full_name AS recorder_name
     FROM employee_resignations er
     LEFT JOIN users u ON u.id = er.recorded_by
     WHERE er.employee_id = ?
     ORDER BY er.created_at DESC'
);
$resignations->execute([$empId]);
$resignations = $resignations->fetchAll();

$pageTitle = 'Profil Karyawan — ' . $emp['full_name'];
$activeMenu = 'employees';

include dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="flex flex-wrap items-center justify-between gap-3">
    <a href="<?= e(BASE_URL) ?>/modules/employees/index.php"
       class="text-xs font-bold text-pink-600 hover:underline">
        ← Kembali ke Daftar Karyawan
    </a>

    <div class="flex items-center gap-2">
        <?php if (!empty($emp['candidate_id'])): ?>
            <a href="<?= e(BASE_URL) ?>/modules/recruitment/detail.php?id=<?= (int) $emp['candidate_id'] ?>"
               class="px-3.5 py-1.5 rounded-xl bg-pink-50 text-pink-700 text-xs font-bold border border-pink-200">
                Riwayat Recruitment (<?= e($emp['application_code']) ?>)
            </a>
        <?php endif; ?>

        <a href="<?= e(BASE_URL) ?>/modules/contracts/history.php?employee_id=<?= (int) $emp['id'] ?>"
           class="px-3.5 py-1.5 rounded-xl bg-purple-50 text-purple-700 text-xs font-bold border border-purple-200">
            Riwayat Kontrak
        </a>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-12 gap-6">

    <!-- EMPLOYEE PROFILE -->
    <div class="lg:col-span-8 bg-white rounded-2xl border border-pink-100 shadow-sm p-6 space-y-4">

        <h2 class="text-base font-extrabold text-[#1E294B]">
            Edit Profil & Data Payroll Karyawan
        </h2>

        <form method="POST" class="space-y-4 text-xs sm:text-sm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_employee">

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Kode Karyawan</label>
                    <input type="text" disabled
                           value="<?= e($emp['employee_code']) ?>"
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50">
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">Nama Lengkap *</label>
                    <input type="text" name="full_name" required
                           value="<?= e($emp['full_name']) ?>"
                           class="w-full px-3 py-2 rounded-xl border border-pink-200">
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">Email *</label>
                    <input type="email" name="email" required
                           value="<?= e($emp['email']) ?>"
                           class="w-full px-3 py-2 rounded-xl border border-pink-200">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">No. Telepon</label>
                    <input type="text" name="phone"
                           value="<?= e($emp['phone']) ?>"
                           class="w-full px-3 py-2 rounded-xl border border-pink-200">
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">NIK</label>
                    <input type="text" name="nik"
                           value="<?= e($emp['nik']) ?>"
                           class="w-full px-3 py-2 rounded-xl border border-pink-200">
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">NPWP</label>
                    <input type="text" name="npwp"
                           value="<?= e($emp['npwp']) ?>"
                           class="w-full px-3 py-2 rounded-xl border border-pink-200">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Departemen</label>
                    <select name="department"
                            class="w-full px-3 py-2 rounded-xl border border-pink-200 bg-white">
                        <?php foreach (['Technology', 'HR & FAT', 'Business Operations'] as $d): ?>
                            <option value="<?= e($d) ?>"
                                <?= $emp['department'] === $d ? 'selected' : '' ?>>
                                <?= e($d) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">Jabatan</label>
                    <input type="text" name="position" required
                           value="<?= e($emp['position']) ?>"
                           class="w-full px-3 py-2 rounded-xl border border-pink-200">
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">Tanggal Masuk</label>
                    <input type="date" name="join_date" required
                           value="<?= e($emp['join_date']) ?>"
                           class="w-full px-3 py-2 rounded-xl border border-pink-200">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Tipe Kerja</label>
                    <select name="employment_type"
                            class="w-full px-3 py-2 rounded-xl border border-pink-200 bg-white">
                        <?php foreach (['Probation', 'PKWT', 'PKWTT', 'Internship'] as $t): ?>
                            <option value="<?= e($t) ?>"
                                <?= $emp['employment_type'] === $t ? 'selected' : '' ?>>
                                <?= e($t) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">Status Karyawan</label>
                    <select name="employment_status"
                            class="w-full px-3 py-2 rounded-xl border border-pink-200 bg-white">
                        <?php foreach (['Active', 'Probation', 'Offboarding', 'Resigned', 'Terminated'] as $s): ?>
                            <option value="<?= e($s) ?>"
                                <?= $emp['employment_status'] === $s ? 'selected' : '' ?>>
                                <?= e($s) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">PTKP</label>
                    <select name="ptkp"
                            class="w-full px-3 py-2 rounded-xl border border-pink-200 bg-white">
                        <?php foreach (['TK/0', 'TK/1', 'TK/2', 'TK/3', 'K/0', 'K/1', 'K/2', 'K/3', 'K/I/0'] as $p): ?>
                            <option value="<?= e($p) ?>"
                                <?= $emp['ptkp'] === $p ? 'selected' : '' ?>>
                                <?= e($p) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Gaji Probation (Rp)</label>
                    <input type="number" name="probation_salary"
                           value="<?= e($emp['probation_salary']) ?>"
                           class="w-full px-3 py-2 rounded-xl border border-pink-200">
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">Gaji Pokok Normal (Rp)</label>
                    <input type="number" name="base_salary"
                           value="<?= e($emp['base_salary']) ?>"
                           class="w-full px-3 py-2 rounded-xl border border-pink-200">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 p-4 rounded-2xl bg-pink-50/50 border border-pink-100">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Nama Bank</label>
                    <input type="text" name="bank_name"
                           value="<?= e($emp['bank_name']) ?>"
                           placeholder="BCA / Mandiri"
                           class="w-full px-3 py-2 rounded-xl border border-pink-200 bg-white">
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">Nomor Rekening</label>
                    <input type="text" name="bank_account_number"
                           value="<?= e($emp['bank_account_number']) ?>"
                           class="w-full px-3 py-2 rounded-xl border border-pink-200 bg-white">
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">Atas Nama</label>
                    <input type="text" name="bank_account_holder"
                           value="<?= e($emp['bank_account_holder']) ?>"
                           class="w-full px-3 py-2 rounded-xl border border-pink-200 bg-white">
                </div>
            </div>

            <div>
                <label class="block font-bold text-slate-700 mb-1">Alamat</label>
                <textarea name="address" rows="2"
                          class="w-full px-3 py-2 rounded-xl border border-pink-200"><?= e($emp['address']) ?></textarea>
            </div>

            <button type="submit"
                    class="px-6 py-2.5 rounded-xl bg-[#1E294B] hover:bg-slate-800 text-white font-bold shadow-sm">
                Simpan Perubahan Profil
            </button>
        </form>
    </div>

    <!-- EMPLOYEE DOCUMENTS -->
    <div class="lg:col-span-4 bg-white rounded-2xl border border-pink-100 shadow-sm p-6 space-y-4 self-start">

        <h2 class="text-base font-extrabold text-[#1E294B]">
            Dokumen Karyawan
        </h2>

        <form method="POST" enctype="multipart/form-data" class="space-y-3 text-xs">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="upload_doc">

            <div>
                <label class="block font-bold text-slate-700 mb-1">Judul Dokumen *</label>
                <input type="text" name="doc_title" required
                       placeholder="Contoh: KTP / NPWP / Ijazah"
                       class="w-full px-3 py-2 rounded-xl border border-pink-200">
            </div>

            <div>
                <label class="block font-bold text-slate-700 mb-1">Pilih File (maks. 5MB) *</label>
                <input type="file" name="doc_file" required
                       accept=".pdf,.doc,.docx,.png,.jpg,.jpeg"
                       class="block w-full text-xs">
            </div>

            <button type="submit"
                    class="w-full py-2 rounded-xl bg-pink-500 hover:bg-pink-600 text-white font-bold">
                Unggah Dokumen
            </button>
        </form>

        <div class="pt-3 border-t border-pink-100 space-y-2 text-xs">
            <?php if (empty($docs)): ?>
                <p class="text-slate-400">Belum ada dokumen diunggah.</p>
            <?php else: ?>
                <?php foreach ($docs as $d): ?>
                    <div class="p-3 rounded-xl bg-pink-50/40 border border-pink-100 flex items-center justify-between gap-2">
                        <div class="truncate">
                            <p class="font-bold text-[#1E294B] truncate">
                                <?= e($d['title']) ?>
                            </p>
                            <p class="text-[11px] text-slate-500 truncate">
                                <?= e($d['original_name']) ?>
                            </p>
                        </div>

                        <a href="<?= e(BASE_URL) ?>/modules/employees/download_doc.php?doc_id=<?= (int) $d['id'] ?>"
                           target="_blank"
                           class="px-2.5 py-1 rounded-lg bg-white border border-pink-200 text-pink-700 font-bold shrink-0">
                            Unduh
                        </a>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- RESIGNATION HISTORY -->
<section class="mt-6 bg-white rounded-2xl border border-pink-100 shadow-sm p-6 space-y-4">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-base font-extrabold text-[#1E294B]">
                Histori Pengunduran Diri
            </h2>
            <p class="text-xs text-slate-500">
                Riwayat resign tetap tersimpan untuk audit.
            </p>
        </div>

        <?php if ($currentUser['role'] === 'super_admin' && empty($emp['archived_at'])): ?>
            <button type="button"
                    onclick="document.getElementById('resignModal').classList.remove('hidden')"
                    class="px-4 py-2 rounded-xl bg-rose-600 text-white text-xs font-bold">
                Catat Pengunduran Diri
            </button>
        <?php endif; ?>
    </div>

    <?php if (!$resignations): ?>
        <p class="text-sm text-slate-400">
            Belum ada histori pengunduran diri.
        </p>
    <?php else: ?>
        <div class="space-y-3">
            <?php foreach ($resignations as $resignation): ?>
                <div class="p-4 rounded-xl border border-pink-100 bg-pink-50/30 text-sm">

                    <div class="flex flex-wrap justify-between gap-2 font-bold text-[#1E294B]">
                        <span>
                            <?= e($resignation['reason']) ?> · <?= e($resignation['status']) ?>
                        </span>

                        <span class="text-xs text-slate-500">
                            Dicatat <?= e(format_date_id(substr($resignation['created_at'], 0, 10))) ?>
                            oleh <?= e($resignation['recorder_name'] ?? 'Pengguna dihapus') ?>
                        </span>
                    </div>

                    <p class="mt-2 text-xs text-slate-600">
                        Pengajuan <?= e(format_date_id($resignation['request_date'])) ?>
                        · Hari terakhir <?= e(format_date_id($resignation['effective_date'])) ?>
                    </p>

                    <p class="mt-1 text-xs text-slate-600">
                        Status:
                        <?= e($resignation['employment_status_before']) ?>
                        → <?= e($resignation['employment_status_after']) ?>
                    </p>

                    <?php if ($resignation['hr_notes']): ?>
                        <p class="mt-2 text-xs text-slate-600">
                            <?= nl2br(e($resignation['hr_notes'])) ?>
                        </p>
                    <?php endif; ?>

                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<!-- RESIGNATION MODAL -->
<?php if ($currentUser['role'] === 'super_admin' && empty($emp['archived_at'])): ?>

<div id="resignModal"
     class="fixed inset-0 z-50 hidden flex bg-[#1E294B]/50 items-center justify-center p-4">

    <div class="w-full max-w-lg rounded-3xl bg-white p-6 shadow-xl space-y-4">

        <h3 class="font-extrabold text-[#1E294B]">
            Catat Pengunduran Diri ·
            <?= e($emp['full_name']) ?>
            (<?= e($emp['employee_code']) ?>)
        </h3>

        <p class="text-xs text-slate-500">
            <?= e($emp['department']) ?> · <?= e($emp['position']) ?>
        </p>

        <form method="POST"
              onsubmit="return confirm('Simpan pencatatan pengunduran diri karyawan ini?')"
              class="space-y-3 text-sm">

            <?= csrf_field() ?>
            <input type="hidden" name="action" value="record_resignation">

            <div class="grid grid-cols-2 gap-3">
                <label>
                    Tanggal pengajuan
                    <input required type="date"
                           name="request_date"
                           value="<?= date('Y-m-d') ?>"
                           class="mt-1 w-full rounded-xl border border-pink-200 p-2">
                </label>

                <label>
                    Tanggal efektif
                    <input required type="date"
                           name="effective_date"
                           value="<?= date('Y-m-d') ?>"
                           class="mt-1 w-full rounded-xl border border-pink-200 p-2">
                </label>
            </div>

            <label class="block">
                Alasan
                <select name="reason" required
                        class="mt-1 w-full rounded-xl border border-pink-200 p-2">
                    <?php foreach ([
                        'Keinginan pribadi',
                        'Mendapatkan pekerjaan baru',
                        'Melanjutkan pendidikan',
                        'Alasan keluarga',
                        'Tidak dapat melanjutkan pekerjaan',
                        'Alasan lainnya'
                    ] as $reasonOption): ?>
                        <option value="<?= e($reasonOption) ?>">
                            <?= e($reasonOption) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>

            <label class="block">
                Catatan tambahan HRD
                <textarea name="hr_notes" rows="3"
                          class="mt-1 w-full rounded-xl border border-pink-200 p-2"></textarea>
            </label>

            <div class="flex justify-end gap-2">
                <button type="button"
                        onclick="document.getElementById('resignModal').classList.add('hidden')"
                        class="rounded-xl px-4 py-2">
                    Batal
                </button>

                <button type="submit"
                        class="rounded-xl bg-rose-600 px-4 py-2 font-bold text-white">
                    Simpan Resign
                </button>
            </div>
        </form>
    </div>
</div>

<?php endif; ?>

<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
