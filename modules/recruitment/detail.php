<?php
/**
 * Paycloud HRIS — HRD Candidate Detail, Pipeline Update, Interview & Convert to Employee
 */

require_once dirname(__DIR__, 2) . '/includes/middleware/role_guard.php';
require_once dirname(__DIR__, 2) . '/includes/mail_helper.php';
$currentUser = guard_hrd();
$pdo = get_pdo();

$candId = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare(
    'SELECT c.*, v.department, e.id AS employee_id, e.employee_code
     FROM candidates c
     LEFT JOIN job_vacancies v ON v.id = c.vacancy_id
     LEFT JOIN employees e ON e.candidate_id = c.id
     WHERE c.id = ? LIMIT 1'
);
$stmt->execute([$candId]);
$cand = $stmt->fetch();

if (!$cand) {
    http_response_code(404);
    exit('Data kandidat tidak ditemukan.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        flash_set('error', 'Token keamanan tidak valid.');
        redirect('modules/recruitment/detail.php?id=' . $candId);
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'update_status') {
        $newStatus = $_POST['new_status'] ?? '';
        $noteForCand = trim($_POST['note_for_candidate'] ?? '');
        $internalNote = trim($_POST['internal_note'] ?? '');
        $rejReason = trim($_POST['rejection_reason'] ?? '');
        $rejNotice = trim($_POST['rejection_notice'] ?? '');

        if (!in_array($newStatus, ['Applied', 'Screening', 'Interview', 'Offering', 'Hired', 'Tidak Lolos'], true)) {
            flash_set('error', 'Status seleksi tidak valid.');
        } else {
            try {
                $pdo->beginTransaction();
                $prevStatus = $cand['current_status'];

                $pdo->prepare(
                    'UPDATE candidates SET current_status = ?, internal_notes = ?, rejection_reason = ?, rejection_notice = ? WHERE id = ?'
                )->execute([
                    $newStatus,
                    $internalNote !== '' ? $internalNote : $cand['internal_notes'],
                    $newStatus === 'Tidak Lolos' ? $rejReason : $cand['rejection_reason'],
                    $newStatus === 'Tidak Lolos' ? $rejNotice : $cand['rejection_notice'],
                    $candId,
                ]);

                $pdo->prepare(
                    'INSERT INTO candidate_status_histories (candidate_id, previous_status, new_status, note_for_candidate, internal_note, changed_by_user_id, changed_at)
                     VALUES (?, ?, ?, ?, ?, ?, NOW())'
                )->execute([$candId, $prevStatus, $newStatus, $noteForCand, $internalNote, $currentUser['id']]);

                $notifMsg = $noteForCand !== '' ? $noteForCand : "Status lamaran Anda untuk posisi {$cand['position_applied']} diperbarui menjadi {$newStatus}.";
                if ($newStatus === 'Tidak Lolos' && $rejNotice !== '') {
                    $notifMsg = $rejNotice;
                }
                $pdo->prepare(
                    'INSERT INTO candidate_notifications (candidate_account_id, candidate_id, title, message) VALUES (?, ?, ?, ?)'
                )->execute([
                    $cand['candidate_account_id'],
                    $candId,
                    "Pembaruan Status: {$newStatus}",
                    $notifMsg,
                ]);

                $pdo->commit();
                log_activity($pdo, 'internal', $currentUser['id'], 'CANDIDATE_STATUS', 'recruitment', "Mengubah status {$cand['full_name']} ({$cand['application_code']}): {$prevStatus} -> {$newStatus}.");

                $mailRes = send_candidate_status_notification_email($cand['email'], $cand['full_name'], $cand['position_applied'], $cand['application_code'], $newStatus, $notifMsg);
                if ($mailRes['ok']) {
                    flash_set('success', "Status kandidat berhasil diperbarui menjadi {$newStatus} & notifikasi email terkirim.");
                } elseif (!empty($mailRes['configured'])) {
                    flash_set('warning', "Status kandidat diperbarui menjadi {$newStatus}, namun notifikasi email gagal dikirim ({$mailRes['error']}).");
                } else {
                    flash_set('success', "Status kandidat berhasil diperbarui menjadi {$newStatus}.");
                }
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                flash_set('error', 'Gagal memperbarui status: ' . $e->getMessage());
            }
        }
        redirect('modules/recruitment/detail.php?id=' . $candId);
    }

    if ($action === 'schedule_interview') {
        $ivDate = $_POST['interview_date'] ?? '';
        $ivTime = $_POST['interview_time'] ?? '';
        $ivLoc = trim($_POST['location_or_link'] ?? '');
        $ivInstr = trim($_POST['instructions'] ?? '');
        $ivName = trim($_POST['interviewer_name'] ?? '');

        if ($ivDate === '' || $ivTime === '' || $ivLoc === '') {
            flash_set('error', 'Tanggal, waktu, dan lokasi/tautan wawancara wajib diisi.');
        } else {
            try {
                $pdo->beginTransaction();
                $pdo->prepare(
                    'INSERT INTO interview_schedules (candidate_id, interview_date, interview_time, location_or_link, instructions, interviewer_name, status, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                )->execute([$candId, $ivDate, $ivTime, $ivLoc, $ivInstr, $ivName, 'Scheduled', $currentUser['id']]);

                if ($cand['current_status'] === 'Applied' || $cand['current_status'] === 'Screening') {
                    $pdo->prepare("UPDATE candidates SET current_status = 'Interview' WHERE id = ?")->execute([$candId]);
                    $pdo->prepare(
                        'INSERT INTO candidate_status_histories (candidate_id, previous_status, new_status, note_for_candidate, changed_by_user_id, changed_at)
                         VALUES (?, ?, ?, ?, ?, NOW())'
                    )->execute([$candId, $cand['current_status'], 'Interview', "Jadwal wawancara ditetapkan pada {$ivDate} pukul {$ivTime} WIB.", $currentUser['id']]);
                }

                $pdo->prepare(
                    'INSERT INTO candidate_notifications (candidate_account_id, candidate_id, title, message) VALUES (?, ?, ?, ?)'
                )->execute([
                    $cand['candidate_account_id'],
                    $candId,
                    'Jadwal Wawancara Baru',
                    "Wawancara untuk {$cand['position_applied']} dijadwalkan pada {$ivDate} pukul {$ivTime} di {$ivLoc}.",
                ]);

                $pdo->commit();
                log_activity($pdo, 'internal', $currentUser['id'], 'SCHEDULE_INTERVIEW', 'recruitment', "Menjadwalkan interview untuk {$cand['full_name']} pada {$ivDate} {$ivTime}.");

                $mailRes = send_candidate_interview_notification_email($cand['email'], $cand['full_name'], $cand['position_applied'], $ivDate, $ivTime, $ivLoc, $ivInstr);
                if ($mailRes['ok']) {
                    flash_set('success', 'Jadwal wawancara berhasil ditambahkan dan email undangan telah dikirim.');
                } elseif (!empty($mailRes['configured'])) {
                    flash_set('warning', 'Jadwal wawancara disimpan, namun email undangan gagal dikirim (' . $mailRes['error'] . ').');
                } else {
                    flash_set('success', 'Jadwal wawancara berhasil ditambahkan dan diberitahukan di portal kandidat.');
                }
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                flash_set('error', 'Gagal menjadwalkan interview: ' . $e->getMessage());
            }
        }
        redirect('modules/recruitment/detail.php?id=' . $candId);
    }

    if ($action === 'convert_employee') {
        if ($cand['current_status'] !== 'Hired') {
            flash_set('error', 'Hanya kandidat berstatus Hired yang dapat dikonversi menjadi karyawan.');
            redirect('modules/recruitment/detail.php?id=' . $candId);
        }
        if (!empty($cand['employee_id'])) {
            flash_set('warning', 'Kandidat ini sudah dikonversi menjadi karyawan (' . $cand['employee_code'] . ').');
            redirect('modules/recruitment/detail.php?id=' . $candId);
        }

        $dept = trim($_POST['department'] ?? ($cand['department'] ?: 'Technology'));
        $baseSalary = (float) ($_POST['base_salary'] ?? 7000000);
        $probSalary = (float) ($_POST['probation_salary'] ?? 6000000);
        $joinDate = $_POST['join_date'] ?: date('Y-m-d');
        $endDate = date('Y-m-d', strtotime($joinDate . ' +3 months'));

        try {
            $pdo->beginTransaction();

            // Re-check duplicate inside transaction
            $dup = $pdo->prepare('SELECT id FROM employees WHERE candidate_id = ? LIMIT 1');
            $dup->execute([$candId]);
            if ($dup->fetchColumn()) {
                throw new RuntimeException('Karyawan untuk kandidat ini sudah terdaftar.');
            }

            $empCode = 'PYC-' . date('ym') . '-' . str_pad((string) $candId, 3, '0', STR_PAD_LEFT);
            $insEmp = $pdo->prepare(
                "INSERT INTO employees (
                    employee_code, candidate_id, ptkp, full_name, email, phone, address,
                    department, position, join_date, employment_type, employment_status,
                    base_salary, probation_salary
                ) VALUES (?, ?, 'TK/0', ?, ?, ?, ?, ?, ?, ?, 'Probation', 'Probation', ?, ?)"
            );
            $insEmp->execute([
                $empCode,
                $candId,
                $cand['full_name'],
                $cand['email'],
                $cand['phone'],
                $cand['address'],
                $dept,
                $cand['position_applied'],
                $joinDate,
                $baseSalary,
                $probSalary,
            ]);
            $empId = (int) $pdo->lastInsertId();

            // Initial Contract (Probation 3 months)
            $pdo->prepare(
                "INSERT INTO contract_histories (employee_id, contract_type, start_date, end_date, status, notes, created_by)
                 VALUES (?, 'REVIEW_3M', ?, ?, 'Active', 'Kontrak awal hasil konversi recruitment Hired', ?)"
            )->execute([$empId, $joinDate, $endDate, $currentUser['id']]);

            // Initial Onboarding Board & Tasks
            $pdo->prepare(
                "INSERT INTO onboarding_boards (employee_id, stage, progress_percent, started_at) VALUES (?, 'PRE_BOARDING', 0, ?)"
            )->execute([$empId, $joinDate]);
            $boardId = (int) $pdo->lastInsertId();

            $taskIns = $pdo->prepare('INSERT INTO onboarding_tasks (board_id, task_title, pic_name, due_date, is_done, sort_order) VALUES (?, ?, ?, ?, 0, ?)');
            $taskIns->execute([$boardId, 'Pembuatan Akun Kerja & ID Karyawan', 'IT / HRD', date('Y-m-d', strtotime($joinDate . ' +3 days')), 1]);
            $taskIns->execute([$boardId, 'Penandatanganan Kontrak Kerja Awal', 'HRD', $joinDate, 2]);
            $taskIns->execute([$boardId, 'Orientasi SOP & Serah Terima Aset Kerja', 'HRD & Lead', date('Y-m-d', strtotime($joinDate . ' +7 days')), 3]);

            $pdo->commit();
            log_activity($pdo, 'internal', $currentUser['id'], 'CONVERT_EMPLOYEE', 'recruitment', "Mengonversi kandidat {$cand['full_name']} menjadi karyawan {$empCode}.");
            flash_set('success', "Kandidat {$cand['full_name']} berhasil dikonversi menjadi karyawan ({$empCode}) beserta kontrak awal dan onboarding!");
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash_set('error', 'Gagal mengonversi kandidat: ' . $e->getMessage());
        }
        redirect('modules/recruitment/detail.php?id=' . $candId);
    }

    if ($action === 'delete_application') {
        if ($currentUser['role'] !== 'super_admin') {
            http_response_code(403);
            flash_set('error', 'Hanya Super Admin HRD yang dapat menghapus lamaran.');
            redirect('modules/recruitment/detail.php?id=' . $candId);
        }

        try {
            $pdo->beginTransaction();

            // Delete physical files safely if present inside UPLOAD_PATH
            $baseUploads = realpath(UPLOAD_PATH);
            foreach ([$cand['cv_path'] ?? '', $cand['support_doc_path'] ?? ''] as $relPath) {
                if (!empty($relPath) && $baseUploads) {
                    $fullPath = realpath(UPLOAD_PATH . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relPath));
                    if ($fullPath && strpos($fullPath, $baseUploads) === 0 && is_file($fullPath)) {
                        @unlink($fullPath);
                    }
                }
            }

            $pdo->prepare('DELETE FROM candidates WHERE id = ?')->execute([$candId]);
            $pdo->commit();

            log_activity($pdo, 'internal', $currentUser['id'], 'DELETE_APPLICATION', 'recruitment', "Menghapus lamaran {$cand['full_name']} ({$cand['application_code']}).");
            flash_set('success', "Lamaran {$cand['full_name']} ({$cand['application_code']}) berhasil dihapus.");
            redirect('modules/recruitment/index.php');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash_set('error', 'Gagal menghapus lamaran: ' . $e->getMessage());
            redirect('modules/recruitment/detail.php?id=' . $candId);
        }
    }
}

$histories = $pdo->prepare(
    'SELECT h.*, u.full_name AS actor_name
     FROM candidate_status_histories h
     LEFT JOIN users u ON u.id = h.changed_by_user_id
     WHERE h.candidate_id = ? ORDER BY h.changed_at DESC, h.id DESC'
);
$histories->execute([$candId]);
$histories = $histories->fetchAll();

$interviews = $pdo->prepare('SELECT * FROM interview_schedules WHERE candidate_id = ? ORDER BY interview_date DESC, interview_time DESC');
$interviews->execute([$candId]);
$interviews = $interviews->fetchAll();

$pageTitle = 'Detail Kandidat — ' . $cand['full_name'];
$activeMenu = 'recruitment';
include dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="flex flex-wrap items-center justify-between gap-3">
    <a href="<?= e(BASE_URL) ?>/modules/recruitment/index.php" class="text-xs font-bold text-pink-600 hover:underline">← Kembali ke Daftar Kandidat</a>
    <div class="flex items-center gap-2">
        <span class="px-3.5 py-1.5 rounded-full bg-purple-100 text-purple-800 text-xs font-extrabold">Status: <?= e($cand['current_status']) ?></span>
        <?php if (!empty($cand['employee_id'])): ?>
            <span class="px-3.5 py-1.5 rounded-full bg-emerald-100 text-emerald-800 text-xs font-extrabold">Karyawan: <?= e($cand['employee_code']) ?></span>
        <?php endif; ?>
        <?php if ($currentUser['role'] === 'super_admin'): ?>
            <form method="POST" onsubmit="return confirm('Yakin ingin menghapus lamaran <?= e($cand['full_name']) ?> (<?= e($cand['application_code']) ?>)? Tindakan ini tidak dapat dibatalkan.');" class="inline">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete_application">
                <button type="submit" class="px-3.5 py-1.5 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-xs font-bold">
                    <i class="fa-solid fa-trash mr-1"></i> Hapus Lamaran
                </button>
            </form>
        <?php endif; ?>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
    <!-- Left Column: Candidate Data & CV -->
    <div class="lg:col-span-6 space-y-6">
        <div class="bg-white rounded-2xl border border-pink-100 shadow-sm p-6 space-y-3 text-xs sm:text-sm">
            <h2 class="text-base font-extrabold text-[#1E294B]"><?= e($cand['full_name']) ?> <span class="text-xs font-semibold text-purple-600">(<?= e($cand['application_code']) ?>)</span></h2>
            <p class="text-xs text-slate-500">Posisi: <strong><?= e($cand['position_applied']) ?></strong> • Dikirim: <?= e(date('d M Y H:i', strtotime($cand['submitted_at']))) ?></p>
            <div class="grid grid-cols-2 gap-2 pt-2 border-t border-pink-50 text-xs">
                <div><strong>Email:</strong> <?= e($cand['email']) ?></div>
                <div><strong>Telepon:</strong> <?= e($cand['phone']) ?></div>
                <div><strong>Pendidikan:</strong> <?= e($cand['last_education']) ?></div>
                <div><strong>Ekspektasi Gaji:</strong> <?= e($cand['expected_salary'] ?: '-') ?></div>
            </div>
            <div class="text-xs space-y-2 pt-2">
                <p><strong>Alamat:</strong><br><span class="text-slate-600"><?= nl2br(e($cand['address'])) ?></span></p>
                <p><strong>Pengalaman Kerja:</strong><br><span class="text-slate-600"><?= nl2br(e($cand['work_experience'])) ?></span></p>
                <p><strong>Motivasi Melamar:</strong><br><span class="text-slate-600"><?= nl2br(e($cand['motivation'])) ?></span></p>
            </div>
            <div class="pt-3 border-t border-pink-100 flex flex-wrap gap-2">
                <a href="<?= e(BASE_URL) ?>/modules/recruitment/download_cv.php?id=<?= (int) $cand['id'] ?>&type=cv" target="_blank"
                   class="px-4 py-2 rounded-xl bg-pink-500 hover:bg-pink-600 text-white text-xs font-bold">
                    <i class="fa-solid fa-file-pdf mr-1"></i> Lihat / Unduh CV
                </a>
                <?php if (!empty($cand['support_doc_path'])): ?>
                    <a href="<?= e(BASE_URL) ?>/modules/recruitment/download_cv.php?id=<?= (int) $cand['id'] ?>&type=support" target="_blank"
                       class="px-4 py-2 rounded-xl bg-purple-500 hover:bg-purple-600 text-white text-xs font-bold">
                        <i class="fa-solid fa-paperclip mr-1"></i> Dokumen Pendukung
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <!-- Convert to Employee when Hired -->
        <?php if ($cand['current_status'] === 'Hired' && empty($cand['employee_id'])): ?>
            <div class="bg-emerald-50 rounded-2xl border border-emerald-200 p-6 space-y-3">
                <h3 class="text-sm font-extrabold text-emerald-900"><i class="fa-solid fa-user-check mr-1.5"></i> Convert to Employee</h3>
                <p class="text-xs text-emerald-800">Kandidat berstatus Hired. Konversi ke tabel karyawan sekaligus membuat kontrak awal dan checklist onboarding.</p>
                <form method="POST" class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="convert_employee">
                    <div>
                        <label class="block font-bold text-emerald-900 mb-1">Departemen</label>
                        <select name="department" class="w-full px-3 py-2 rounded-xl border border-emerald-300 bg-white">
                            <?php foreach (['Technology', 'HR & FAT', 'Business Operations'] as $d): ?>
                                <option value="<?= $d ?>" <?= ($cand['department'] ?? '') === $d ? 'selected' : '' ?>><?= $d ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-emerald-900 mb-1">Tanggal Masuk</label>
                        <input type="date" name="join_date" value="<?= date('Y-m-d') ?>" required class="w-full px-3 py-2 rounded-xl border border-emerald-300 bg-white">
                    </div>
                    <div>
                        <label class="block font-bold text-emerald-900 mb-1">Gaji Probation (Rp)</label>
                        <input type="number" name="probation_salary" value="6000000" required class="w-full px-3 py-2 rounded-xl border border-emerald-300 bg-white">
                    </div>
                    <div>
                        <label class="block font-bold text-emerald-900 mb-1">Gaji Normal (Rp)</label>
                        <input type="number" name="base_salary" value="7000000" required class="w-full px-3 py-2 rounded-xl border border-emerald-300 bg-white">
                    </div>
                    <div class="sm:col-span-2">
                        <button type="submit" class="w-full py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold shadow-sm">
                            Convert to Employee
                        </button>
                    </div>
                </form>
            </div>
        <?php endif; ?>

        <!-- Status History -->
        <div class="bg-white rounded-2xl border border-pink-100 shadow-sm p-6 space-y-3">
            <h3 class="text-sm font-extrabold text-[#1E294B]">Riwayat Perubahan Status</h3>
            <div class="space-y-2.5 text-xs">
                <?php foreach ($histories as $h): ?>
                    <div class="p-3 rounded-xl border border-pink-100 bg-pink-50/30 space-y-1">
                        <div class="flex justify-between font-bold">
                            <span><?= $h['previous_status'] ? e($h['previous_status']) . ' → ' : '' ?><?= e($h['new_status']) ?></span>
                            <span class="text-slate-400"><?= e(date('d/m/Y H:i', strtotime($h['changed_at']))) ?></span>
                        </div>
                        <?php if (!empty($h['note_for_candidate'])): ?>
                            <p class="text-slate-600"><strong>Untuk Kandidat:</strong> <?= e($h['note_for_candidate']) ?></p>
                        <?php endif; ?>
                        <?php if (!empty($h['internal_note'])): ?>
                            <p class="text-purple-700"><strong>Catatan Internal HRD:</strong> <?= e($h['internal_note']) ?></p>
                        <?php endif; ?>
                        <?php if (!empty($h['actor_name'])): ?>
                            <p class="text-[11px] text-slate-400">Oleh: <?= e($h['actor_name']) ?></p>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- Right Column: Update Status & Interview Schedule -->
    <div class="lg:col-span-6 space-y-6">
        <div class="bg-white rounded-2xl border border-pink-100 shadow-sm p-6 space-y-4">
            <h3 class="text-base font-extrabold text-[#1E294B]">Ubah Status Seleksi & Catatan</h3>
            <form method="POST" class="space-y-3.5 text-xs sm:text-sm">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_status">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Status Baru *</label>
                    <select name="new_status" id="newStatusSelect" onchange="toggleRejectFields()" class="w-full px-3.5 py-2.5 rounded-xl border border-pink-200 bg-white font-bold">
                        <?php foreach (['Applied', 'Screening', 'Interview', 'Offering', 'Hired', 'Tidak Lolos'] as $st): ?>
                            <option value="<?= $st ?>" <?= $cand['current_status'] === $st ? 'selected' : '' ?>><?= $st ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Keterangan untuk Kandidat (Terlihat di Portal Kandidat)</label>
                    <textarea name="note_for_candidate" rows="2" placeholder="Contoh: Berkas Anda lolos tahap screening..." class="w-full px-3.5 py-2 rounded-xl border border-pink-200"></textarea>
                </div>
                <div>
                    <label class="block font-bold text-purple-700 mb-1">Catatan Internal HRD (Rahasia, Tidak Terlihat Kandidat)</label>
                    <textarea name="internal_note" rows="2" placeholder="Catatan evaluasi internal HRD..." class="w-full px-3.5 py-2 rounded-xl border border-purple-200 bg-purple-50/30"><?= e($cand['internal_notes'] ?? '') ?></textarea>
                </div>
                <div id="rejectFields" class="<?= $cand['current_status'] === 'Tidak Lolos' ? '' : 'hidden' ?> space-y-3 p-3.5 rounded-xl bg-rose-50 border border-rose-200">
                    <div>
                        <label class="block font-bold text-rose-800 mb-1">Alasan Penolakan (Internal HRD)</label>
                        <input type="text" name="rejection_reason" value="<?= e($cand['rejection_reason'] ?? '') ?>" class="w-full px-3 py-2 rounded-xl border border-rose-200 bg-white">
                    </div>
                    <div>
                        <label class="block font-bold text-rose-800 mb-1">Pemberitahuan Penolakan (Untuk Kandidat)</label>
                        <textarea name="rejection_notice" rows="2" class="w-full px-3 py-2 rounded-xl border border-rose-200 bg-white"><?= e($cand['rejection_notice'] ?? '') ?></textarea>
                    </div>
                </div>
                <button type="submit" class="w-full py-2.5 rounded-xl bg-[#1E294B] hover:bg-slate-800 text-white font-bold">
                    Simpan Perubahan Status
                </button>
            </form>
        </div>

        <div class="bg-white rounded-2xl border border-pink-100 shadow-sm p-6 space-y-4">
            <h3 class="text-base font-extrabold text-[#1E294B]">Jadwalkan Wawancara (Interview)</h3>
            <form method="POST" class="space-y-3 text-xs sm:text-sm">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="schedule_interview">
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Tanggal *</label>
                        <input type="date" name="interview_date" required class="w-full px-3 py-2 rounded-xl border border-pink-200">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Waktu *</label>
                        <input type="time" name="interview_time" required class="w-full px-3 py-2 rounded-xl border border-pink-200">
                    </div>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Lokasi atau Tautan Meeting *</label>
                    <input type="text" name="location_or_link" required placeholder="https://meet.google.com/... atau Kantor Jakarta" class="w-full px-3.5 py-2 rounded-xl border border-pink-200">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Nama Pewawancara</label>
                    <input type="text" name="interviewer_name" placeholder="Contoh: HR Manager & Tech Lead" class="w-full px-3.5 py-2 rounded-xl border border-pink-200">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Instruksi untuk Kandidat</label>
                    <textarea name="instructions" rows="2" placeholder="Mohon bergabung 10 menit sebelum jadwal..." class="w-full px-3.5 py-2 rounded-xl border border-pink-200"></textarea>
                </div>
                <button type="submit" class="w-full py-2.5 rounded-xl bg-pink-500 hover:bg-pink-600 text-white font-bold">
                    Simpan & Kirim Jadwal Interview
                </button>
            </form>

            <?php if (!empty($interviews)): ?>
                <div class="pt-3 border-t border-pink-100 space-y-2 text-xs">
                    <p class="font-bold text-slate-700">Jadwal Tercatat:</p>
                    <?php foreach ($interviews as $iv): ?>
                        <div class="p-3 rounded-xl bg-purple-50/60 border border-purple-100">
                            <p class="font-bold"><?= e(format_date_id($iv['interview_date'])) ?> • <?= e(substr($iv['interview_time'], 0, 5)) ?> WIB (<?= e($iv['status']) ?>)</p>
                            <p class="text-slate-600"><?= e($iv['location_or_link']) ?></p>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
function toggleRejectFields() {
    const val = document.getElementById('newStatusSelect').value;
    document.getElementById('rejectFields').classList.toggle('hidden', val !== 'Tidak Lolos');
}
</script>

<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
