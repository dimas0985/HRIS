<?php
/**
 * Paycloud HRIS — Candidate Application Detail & Live Status Tracking
 * Enforces strict ownership check; NEVER exposes internal_notes or internal_note.
 */

require_once dirname(__DIR__) . '/includes/middleware/role_guard.php';
$candUser = guard_candidate();
$pdo = get_pdo();
$flash = flash_get();

$appId = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare(
    'SELECT c.id, c.candidate_account_id, c.vacancy_id, c.application_code, c.full_name, c.email, c.phone,
            c.position_applied, c.last_education, c.address, c.work_experience, c.motivation, c.expected_salary,
            c.cv_original_name, c.support_doc_original_name, c.current_status, c.rejection_notice, c.submitted_at,
            v.department, v.location_type
     FROM candidates c
     LEFT JOIN job_vacancies v ON v.id = c.vacancy_id
     WHERE c.id = ? AND c.candidate_account_id = ?
     LIMIT 1'
);
$stmt->execute([$appId, $candUser['id']]);
$app = $stmt->fetch();

if (!$app) {
    http_response_code(404);
    exit('Lamaran tidak ditemukan atau Anda tidak memiliki akses.');
}

// Fetch status history (only public note_for_candidate)
$histStmt = $pdo->prepare(
    'SELECT previous_status, new_status, note_for_candidate, changed_at
     FROM candidate_status_histories
     WHERE candidate_id = ?
     ORDER BY changed_at DESC, id DESC'
);
$histStmt->execute([$app['id']]);
$histories = $histStmt->fetchAll();

// Fetch interview schedules
$intStmt = $pdo->prepare(
    'SELECT interview_date, interview_time, location_or_link, instructions, interviewer_name, status
     FROM interview_schedules
     WHERE candidate_id = ?
     ORDER BY interview_date DESC, interview_time DESC'
);
$intStmt->execute([$app['id']]);
$interviews = $intStmt->fetchAll();

$pipelineSteps = ['Applied', 'Screening', 'Interview', 'Offering', 'Hired'];
$currentStepIdx = array_search($app['current_status'], $pipelineSteps, true);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detail Lamaran <?= e($app['application_code']) ?> — Paycloud HRIS</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; background-color: #FFFDF9; color: #1E294B; }
    </style>
</head>
<body class="min-h-screen">
    <?php $candNavActive = 'applications'; include __DIR__ . '/_nav.php'; ?>

    <main class="max-w-5xl mx-auto p-4 sm:p-6 space-y-6">
        <?php if ($flash): ?>
            <div class="p-4 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs sm:text-sm font-semibold">
                <?= e($flash['message']) ?>
            </div>
        <?php endif; ?>

        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <a href="<?= e(BASE_URL) ?>/candidate/applications.php" class="text-xs font-bold text-pink-600 hover:underline">← Kembali ke Daftar Lamaran</a>
                <h1 class="text-xl sm:text-2xl font-extrabold text-[#1E294B] mt-1"><?= e($app['position_applied']) ?></h1>
                <p class="text-xs text-slate-500">Kode: <strong><?= e($app['application_code']) ?></strong> • Dikirim <?= e(date('d M Y H:i', strtotime($app['submitted_at']))) ?></p>
            </div>
            <span id="liveStatusBadge" class="px-4 py-1.5 rounded-full bg-pink-100 text-pink-800 text-xs font-extrabold">
                Status: <?= e($app['current_status']) ?>
            </span>
        </div>

        <!-- Pipeline Visual -->
        <div class="bg-white rounded-3xl border border-pink-100 shadow-sm p-6">
            <h2 class="text-sm font-extrabold mb-4">Progres Seleksi</h2>
            <?php if ($app['current_status'] === 'Tidak Lolos'): ?>
                <div class="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-xs sm:text-sm space-y-1">
                    <p class="font-bold">Status: Tidak Dilanjutkan</p>
                    <p><?= e($app['rejection_notice'] ?: 'Terima kasih telah melamar di Paycloud. Saat ini kami belum dapat melanjutkan lamaran Anda ke tahap berikutnya.') ?></p>
                </div>
            <?php else: ?>
                <div class="grid grid-cols-5 gap-2 text-center text-[11px] sm:text-xs">
                    <?php foreach ($pipelineSteps as $idx => $step): ?>
                        <?php $reached = ($currentStepIdx !== false && $idx <= $currentStepIdx); ?>
                        <div class="space-y-1.5">
                            <div class="h-2 rounded-full <?= $reached ? 'bg-gradient-to-r from-pink-500 to-purple-500' : 'bg-pink-100' ?>"></div>
                            <span class="block font-bold <?= $reached ? 'text-[#1E294B]' : 'text-slate-400' ?>"><?= e($step) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
            <!-- Status History & Interview -->
            <div class="lg:col-span-7 space-y-6">
                <?php if (!empty($interviews)): ?>
                    <div class="bg-white rounded-3xl border border-pink-100 shadow-sm p-6 space-y-3">
                        <h2 class="text-sm font-extrabold text-[#1E294B]"><i class="fa-solid fa-calendar-check text-pink-500 mr-1.5"></i> Jadwal Wawancara</h2>
                        <?php foreach ($interviews as $iv): ?>
                            <div class="p-4 rounded-2xl bg-purple-50/70 border border-purple-100 text-xs space-y-1.5">
                                <div class="flex justify-between font-bold text-[#1E294B]">
                                    <span><?= e(format_date_id($iv['interview_date'])) ?> • <?= e(substr($iv['interview_time'], 0, 5)) ?> WIB</span>
                                    <span class="px-2 py-0.5 rounded bg-white text-purple-700"><?= e($iv['status']) ?></span>
                                </div>
                                <p><strong>Lokasi / Tautan:</strong> <?= e($iv['location_or_link']) ?></p>
                                <?php if (!empty($iv['interviewer_name'])): ?>
                                    <p><strong>Pewawancara:</strong> <?= e($iv['interviewer_name']) ?></p>
                                <?php endif; ?>
                                <?php if (!empty($iv['instructions'])): ?>
                                    <p class="text-slate-600"><strong>Instruksi:</strong> <?= e($iv['instructions']) ?></p>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <div class="bg-white rounded-3xl border border-pink-100 shadow-sm p-6 space-y-4">
                    <div class="flex items-center justify-between">
                        <h2 class="text-sm font-extrabold text-[#1E294B]">Riwayat Perubahan Status</h2>
                        <span class="text-[11px] text-slate-400">Auto-update aktif</span>
                    </div>
                    <div id="statusHistoryList" class="space-y-3">
                        <?php foreach ($histories as $h): ?>
                            <div class="p-3.5 rounded-2xl border border-pink-100 bg-pink-50/30 text-xs space-y-1">
                                <div class="flex items-center justify-between">
                                    <span class="font-extrabold text-[#1E294B]">
                                        <?= $h['previous_status'] ? e($h['previous_status']) . ' → ' : '' ?><?= e($h['new_status']) ?>
                                    </span>
                                    <span class="text-[11px] text-slate-400"><?= e(date('d/m/Y H:i', strtotime($h['changed_at']))) ?></span>
                                </div>
                                <?php if (!empty($h['note_for_candidate'])): ?>
                                    <p class="text-slate-600"><?= e($h['note_for_candidate']) ?></p>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <!-- Application Info -->
            <div class="lg:col-span-5 bg-white rounded-3xl border border-pink-100 shadow-sm p-6 space-y-3 text-xs">
                <h2 class="text-sm font-extrabold text-[#1E294B]">Ringkasan Data Lamaran</h2>
                <p><strong>Nama:</strong> <?= e($app['full_name']) ?></p>
                <p><strong>Email:</strong> <?= e($app['email']) ?></p>
                <p><strong>Telepon:</strong> <?= e($app['phone']) ?></p>
                <p><strong>Pendidikan:</strong> <?= e($app['last_education']) ?></p>
                <p><strong>Ekspektasi Gaji:</strong> <?= e($app['expected_salary'] ?: '-') ?></p>
                <p><strong>Alamat:</strong><br><span class="text-slate-600"><?= nl2br(e($app['address'])) ?></span></p>
                <p><strong>Pengalaman:</strong><br><span class="text-slate-600"><?= nl2br(e($app['work_experience'])) ?></span></p>
                <p><strong>Motivasi:</strong><br><span class="text-slate-600"><?= nl2br(e($app['motivation'])) ?></span></p>

                <div class="pt-3 border-t border-pink-100 flex flex-wrap gap-2">
                    <a href="<?= e(BASE_URL) ?>/modules/recruitment/download_cv.php?id=<?= (int) $app['id'] ?>&type=cv" target="_blank"
                       class="px-3.5 py-2 rounded-xl bg-pink-50 hover:bg-pink-100 text-pink-700 font-bold">
                        <i class="fa-solid fa-file-pdf mr-1"></i> Unduh CV (<?= e($app['cv_original_name']) ?>)
                    </a>
                    <?php if (!empty($app['support_doc_original_name'])): ?>
                        <a href="<?= e(BASE_URL) ?>/modules/recruitment/download_cv.php?id=<?= (int) $app['id'] ?>&type=support" target="_blank"
                           class="px-3.5 py-2 rounded-xl bg-purple-50 hover:bg-purple-100 text-purple-700 font-bold">
                            <i class="fa-solid fa-paperclip mr-1"></i> Dokumen Pendukung
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>

    <script>
    const currentAppId = <?= (int) $app['id'] ?>;
    let lastKnownStatus = <?= json_encode($app['current_status']) ?>;
    setInterval(async () => {
        try {
            const res = await fetch('<?= e(BASE_URL) ?>/candidate/api_status.php?app_id=' + currentAppId, { cache: 'no-store' });
            if (!res.ok) return;
            const data = await res.json();
            if (data.application && data.application.current_status !== lastKnownStatus) {
                window.location.reload();
            }
        } catch (e) {}
    }, 12000);
    </script>
</body>
</html>
