<?php
/**
 * Paycloud HRIS — Candidate Job Application Form (candidate/apply.php)
 */

require_once dirname(__DIR__) . '/includes/middleware/role_guard.php';
require_once dirname(__DIR__) . '/includes/upload_helper.php';

$candUser = guard_candidate();
$pdo = get_pdo();

// Fetch open published vacancies
$openVacancies = $pdo->query(
    "SELECT * FROM job_vacancies
     WHERE status = 'Published'
       AND open_date <= CURDATE()
       AND (close_date IS NULL OR close_date >= CURDATE())
     ORDER BY created_at DESC"
)->fetchAll();

// Submission idempotency token to prevent accidental double submit
if (empty($_SESSION['apply_nonce'])) {
    $_SESSION['apply_nonce'] = bin2hex(random_bytes(16));
}

$error = '';
$selectedVacancyId = (int) ($_GET['vacancy_id'] ?? $_POST['vacancy_id'] ?? ($openVacancies[0]['id'] ?? 0));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $error = 'Token keamanan tidak valid. Muat ulang halaman.';
    } elseif (empty($_POST['apply_nonce']) || !hash_equals($_SESSION['apply_nonce'], $_POST['apply_nonce'])) {
        $error = 'Formulir sudah dikirim atau kedaluwarsa. Silakan periksa daftar lamaran Anda.';
    } else {
        $vacancyId = (int) ($_POST['vacancy_id'] ?? 0);
        $fullName = trim($_POST['full_name'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $phone = trim($_POST['phone'] ?? '');
        $lastEducation = trim($_POST['last_education'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $workExperience = trim($_POST['work_experience'] ?? '');
        $motivation = trim($_POST['motivation'] ?? '');
        $expectedSalary = trim($_POST['expected_salary'] ?? '');

        // Validate vacancy is open & published
        $vacStmt = $pdo->prepare(
            "SELECT * FROM job_vacancies WHERE id = ? AND status = 'Published' AND open_date <= CURDATE() AND (close_date IS NULL OR close_date >= CURDATE()) LIMIT 1"
        );
        $vacStmt->execute([$vacancyId]);
        $vacancy = $vacStmt->fetch();

        if (!$vacancy) {
            $error = 'Lowongan yang dipilih tidak tersedia atau sudah ditutup.';
        } elseif ($fullName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $phone === '' || $lastEducation === '' || $address === '' || $workExperience === '' || $motivation === '') {
            $error = 'Semua kolom wajib harus diisi dengan benar.';
        } else {
            // Check duplicate active application for same vacancy by same candidate account
            $dupStmt = $pdo->prepare(
                "SELECT id FROM candidates WHERE candidate_account_id = ? AND vacancy_id = ? AND current_status != 'Tidak Lolos' LIMIT 1"
            );
            $dupStmt->execute([$candUser['id'], $vacancyId]);
            if ($dupStmt->fetchColumn()) {
                $error = 'Anda sudah mengirimkan lamaran aktif untuk posisi ini.';
            } else {
                // Upload CV (required)
                $cvUpload = handle_secure_upload($_FILES['cv_file'] ?? [], 'cv', ['pdf', 'doc', 'docx']);
                if (!$cvUpload['ok']) {
                    $error = 'Upload CV gagal: ' . $cvUpload['error'];
                } else {
                    // Optional supporting document
                    $supportPath = null;
                    $supportOrig = null;
                    if (!empty($_FILES['support_file']['name'])) {
                        $supUpload = handle_secure_upload($_FILES['support_file'], 'support', ['pdf', 'doc', 'docx', 'png', 'jpg', 'jpeg']);
                        if (!$supUpload['ok']) {
                            $error = 'Upload dokumen pendukung gagal: ' . $supUpload['error'];
                        } else {
                            $supportPath = $supUpload['relative_path'];
                            $supportOrig = $supUpload['original_name'];
                        }
                    }

                    if ($error === '') {
                        try {
                            $pdo->beginTransaction();

                            $appCode = 'APP-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
                            $ins = $pdo->prepare(
                                'INSERT INTO candidates (
                                    candidate_account_id, vacancy_id, application_code, full_name, email, phone,
                                    position_applied, last_education, address, work_experience, motivation,
                                    expected_salary, cv_path, cv_original_name, cv_mime_type, cv_size,
                                    support_doc_path, support_doc_original_name, current_status, submitted_at
                                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())'
                            );
                            $ins->execute([
                                $candUser['id'],
                                $vacancy['id'],
                                $appCode,
                                $fullName,
                                $email,
                                $phone,
                                $vacancy['title'],
                                $lastEducation,
                                $address,
                                $workExperience,
                                $motivation,
                                $expectedSalary,
                                $cvUpload['relative_path'],
                                $cvUpload['original_name'],
                                $cvUpload['mime_type'],
                                $cvUpload['size'],
                                $supportPath,
                                $supportOrig,
                                'Applied',
                            ]);
                            $newCandId = (int) $pdo->lastInsertId();

                            $pdo->prepare(
                                'INSERT INTO candidate_status_histories (candidate_id, previous_status, new_status, note_for_candidate, changed_at)
                                 VALUES (?, NULL, ?, ?, NOW())'
                            )->execute([
                                $newCandId,
                                'Applied',
                                'Lamaran berhasil dikirim dan menunggu pemeriksaan tim HRD.',
                            ]);

                            $pdo->prepare(
                                'INSERT INTO candidate_notifications (candidate_account_id, candidate_id, title, message)
                                 VALUES (?, ?, ?, ?)'
                            )->execute([
                                $candUser['id'],
                                $newCandId,
                                'Lamaran Terkirim (' . $appCode . ')',
                                'Lamaran Anda untuk posisi ' . $vacancy['title'] . ' telah diterima oleh sistem Paycloud.',
                            ]);

                            $pdo->commit();

                            // Regenerate nonce so back-button resubmit is blocked
                            $_SESSION['apply_nonce'] = bin2hex(random_bytes(16));
                            log_activity($pdo, 'candidate', $candUser['id'], 'SUBMIT_APPLICATION', 'recruitment', "Kandidat {$fullName} melamar posisi {$vacancy['title']} ({$appCode}).");

                            flash_set('success', "Lamaran Anda ({$appCode}) berhasil dikirim! Tim HRD akan segera meninjau berkas Anda.");
                            redirect('candidate/application_detail.php?id=' . $newCandId);
                        } catch (Throwable $e) {
                            if ($pdo->inTransaction()) {
                                $pdo->rollBack();
                            }
                            $error = 'Gagal menyimpan lamaran: ' . $e->getMessage();
                        }
                    }
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kirim Lamaran — Paycloud HRIS</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; background-color: #FFFDF9; color: #1E294B; }
    </style>
</head>
<body class="min-h-screen">
    <?php $candNavActive = 'apply'; include __DIR__ . '/_nav.php'; ?>

    <main class="max-w-4xl mx-auto p-4 sm:p-6 space-y-6">
        <div class="bg-white rounded-3xl border border-pink-100 shadow-sm p-6 sm:p-8 space-y-5">
            <div>
                <span class="inline-block px-3 py-1 rounded-full bg-pink-50 text-pink-600 text-xs font-bold mb-2">Formulir Lamaran Resmi</span>
                <h1 class="text-xl sm:text-2xl font-extrabold text-[#1E294B]">Lamar Posisi di Paycloud</h1>
                <p class="text-xs sm:text-sm text-slate-500 mt-1">Data akun Anda terisi otomatis. Unggah CV terbaru Anda dalam format PDF/DOC/DOCX (maks. 5 MB).</p>
            </div>

            <?php if ($error !== ''): ?>
                <div class="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-700 text-xs sm:text-sm font-semibold">
                    <i class="fa-solid fa-circle-exclamation mr-1"></i> <?= e($error) ?>
                </div>
            <?php endif; ?>

            <?php if (empty($openVacancies)): ?>
                <div class="p-6 rounded-2xl bg-purple-50 border border-purple-200 text-purple-900 text-sm text-center">
                    Saat ini belum ada lowongan yang dibuka. Silakan periksa kembali nanti.
                </div>
            <?php else: ?>
                <form method="POST" enctype="multipart/form-data" class="space-y-4 text-xs sm:text-sm">
                    <?= csrf_field() ?>
                    <input type="hidden" name="apply_nonce" value="<?= e($_SESSION['apply_nonce']) ?>">

                    <div>
                        <label class="block font-bold text-slate-700 mb-1.5">Posisi yang Dilamar *</label>
                        <select name="vacancy_id" required class="w-full px-4 py-2.5 rounded-xl border border-pink-200 bg-white font-semibold focus:outline-none focus:ring-2 focus:ring-pink-400">
                            <?php foreach ($openVacancies as $v): ?>
                                <option value="<?= (int) $v['id'] ?>" <?= (int) $v['id'] === $selectedVacancyId ? 'selected' : '' ?>>
                                    <?= e($v['title']) ?> — <?= e($v['department']) ?> (<?= e($v['location_type']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3.5">
                        <div>
                            <label class="block font-bold text-slate-700 mb-1.5">Nama Lengkap *</label>
                            <input type="text" name="full_name" required value="<?= e($_POST['full_name'] ?? $candUser['full_name']) ?>"
                                   class="w-full px-3.5 py-2.5 rounded-xl border border-pink-200 focus:outline-none focus:ring-2 focus:ring-pink-400">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1.5">Email *</label>
                            <input type="email" name="email" required value="<?= e($_POST['email'] ?? $candUser['email']) ?>"
                                   class="w-full px-3.5 py-2.5 rounded-xl border border-pink-200 focus:outline-none focus:ring-2 focus:ring-pink-400">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1.5">Nomor Telepon / WA *</label>
                            <input type="text" name="phone" required value="<?= e($_POST['phone'] ?? $candUser['phone']) ?>"
                                   class="w-full px-3.5 py-2.5 rounded-xl border border-pink-200 focus:outline-none focus:ring-2 focus:ring-pink-400">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <div>
                            <label class="block font-bold text-slate-700 mb-1.5">Pendidikan Terakhir *</label>
                            <input type="text" name="last_education" required value="<?= e($_POST['last_education'] ?? '') ?>"
                                   placeholder="Contoh: S1 Teknik Informatika - UI"
                                   class="w-full px-3.5 py-2.5 rounded-xl border border-pink-200 focus:outline-none focus:ring-2 focus:ring-pink-400">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1.5">Ekspektasi Gaji (Opsional)</label>
                            <input type="text" name="expected_salary" value="<?= e($_POST['expected_salary'] ?? '') ?>"
                                   placeholder="Contoh: Rp 10.000.000"
                                   class="w-full px-3.5 py-2.5 rounded-xl border border-pink-200 focus:outline-none focus:ring-2 focus:ring-pink-400">
                        </div>
                    </div>

                    <div>
                        <label class="block font-bold text-slate-700 mb-1.5">Alamat Domisili *</label>
                        <textarea name="address" rows="2" required placeholder="Alamat lengkap saat ini"
                                  class="w-full px-3.5 py-2.5 rounded-xl border border-pink-200 focus:outline-none focus:ring-2 focus:ring-pink-400"><?= e($_POST['address'] ?? '') ?></textarea>
                    </div>

                    <div>
                        <label class="block font-bold text-slate-700 mb-1.5">Ringkasan Pengalaman Kerja *</label>
                        <textarea name="work_experience" rows="3" required placeholder="Jelaskan pengalaman kerja relevan atau proyek yang pernah dikerjakan"
                                  class="w-full px-3.5 py-2.5 rounded-xl border border-pink-200 focus:outline-none focus:ring-2 focus:ring-pink-400"><?= e($_POST['work_experience'] ?? '') ?></textarea>
                    </div>

                    <div>
                        <label class="block font-bold text-slate-700 mb-1.5">Motivasi Melamar *</label>
                        <textarea name="motivation" rows="3" required placeholder="Mengapa Anda tertarik bergabung dengan Paycloud?"
                                  class="w-full px-3.5 py-2.5 rounded-xl border border-pink-200 focus:outline-none focus:ring-2 focus:ring-pink-400"><?= e($_POST['motivation'] ?? '') ?></textarea>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 p-4 rounded-2xl bg-pink-50/60 border border-pink-100">
                        <div>
                            <label class="block font-bold text-slate-700 mb-1.5">Upload CV (PDF/DOC/DOCX, maks. 5MB) *</label>
                            <input type="file" name="cv_file" required accept=".pdf,.doc,.docx"
                                   class="block w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3.5 file:rounded-xl file:border-0 file:font-bold file:bg-pink-500 file:text-white hover:file:bg-pink-600 cursor-pointer">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1.5">Dokumen Pendukung (Opsional)</label>
                            <input type="file" name="support_file" accept=".pdf,.doc,.docx,.png,.jpg,.jpeg"
                                   class="block w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3.5 file:rounded-xl file:border-0 file:font-bold file:bg-purple-500 file:text-white hover:file:bg-purple-600 cursor-pointer">
                        </div>
                    </div>

                    <div class="pt-2 flex justify-end gap-3">
                        <a href="<?= e(BASE_URL) ?>/candidate/dashboard.php" class="px-5 py-2.5 rounded-xl text-slate-600 hover:bg-slate-100 font-semibold">Batal</a>
                        <button type="submit" class="px-6 py-2.5 rounded-xl bg-gradient-to-r from-pink-500 to-purple-500 hover:opacity-95 text-white font-bold shadow-md transition">
                            <i class="fa-solid fa-paper-plane mr-1.5"></i> Kirim Lamaran
                        </button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </main>
</body>
</html>
