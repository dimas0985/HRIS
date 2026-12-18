<?php
/**
 * Paycloud HRIS — Candidate Applications List (Own Data Only)
 */

require_once dirname(__DIR__) . '/includes/middleware/role_guard.php';
$candUser = guard_candidate();
$pdo = get_pdo();

$stmt = $pdo->prepare(
    'SELECT c.*, v.department, v.location_type
     FROM candidates c
     LEFT JOIN job_vacancies v ON v.id = c.vacancy_id
     WHERE c.candidate_account_id = ?
     ORDER BY c.submitted_at DESC'
);
$stmt->execute([$candUser['id']]);
$applications = $stmt->fetchAll();

$statusLabels = [
    'Applied'     => ['bg-purple-100 text-purple-800', 'Lamaran berhasil dikirim'],
    'Screening'   => ['bg-blue-100 text-blue-800', 'Lamaran sedang diperiksa'],
    'Interview'   => ['bg-amber-100 text-amber-800', 'Masuk tahap wawancara'],
    'Offering'    => ['bg-pink-100 text-pink-800', 'Masuk tahap penawaran kerja'],
    'Hired'       => ['bg-emerald-100 text-emerald-800', 'Diterima'],
    'Tidak Lolos' => ['bg-rose-100 text-rose-700', 'Tidak dilanjutkan'],
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lamaran Saya — Paycloud HRIS</title>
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
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-xl font-extrabold text-[#1E294B]">Riwayat Lamaran Saya</h1>
                <p class="text-xs text-slate-500">Pantau status terkini setiap lamaran yang pernah Anda kirimkan.</p>
            </div>
            <a href="<?= e(BASE_URL) ?>/candidate/apply.php" class="px-4 py-2.5 rounded-xl bg-gradient-to-r from-pink-500 to-purple-500 text-white text-xs font-bold shadow-sm">
                <i class="fa-solid fa-plus mr-1"></i> Lamar Posisi Lain
            </a>
        </div>

        <div class="bg-white rounded-3xl border border-pink-100 shadow-sm overflow-hidden">
            <?php if (empty($applications)): ?>
                <div class="p-10 text-center space-y-3">
                    <p class="text-sm font-semibold text-slate-500">Anda belum mengirimkan lamaran pekerjaan.</p>
                    <a href="<?= e(BASE_URL) ?>/candidate/apply.php" class="inline-block px-5 py-2.5 rounded-xl bg-pink-500 text-white text-xs font-bold">Kirim Lamaran Pertama</a>
                </div>
            <?php else: ?>
                <div class="divide-y divide-pink-50">
                    <?php foreach ($applications as $app): ?>
                        <?php [$cls, $desc] = $statusLabels[$app['current_status']] ?? ['bg-slate-100 text-slate-700', $app['current_status']]; ?>
                        <div class="p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4 hover:bg-pink-50/30">
                            <div class="space-y-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-[11px] font-bold text-purple-600 bg-purple-50 px-2 py-0.5 rounded"><?= e($app['application_code']) ?></span>
                                    <h2 class="font-extrabold text-[#1E294B] text-sm sm:text-base"><?= e($app['position_applied']) ?></h2>
                                </div>
                                <p class="text-xs text-slate-500">
                                    <?= e($app['department'] ?? 'Paycloud') ?> • Dikirim: <?= e(date('d M Y, H:i', strtotime($app['submitted_at']))) ?>
                                </p>
                                <p class="text-xs text-slate-600"><?= e($desc) ?></p>
                            </div>
                            <div class="flex items-center gap-3 shrink-0">
                                <span class="px-3 py-1 rounded-full text-xs font-bold <?= $cls ?>"><?= e($app['current_status']) ?></span>
                                <a href="<?= e(BASE_URL) ?>/candidate/application_detail.php?id=<?= (int) $app['id'] ?>"
                                   class="px-4 py-2 rounded-xl bg-[#1E294B] hover:bg-slate-800 text-white text-xs font-bold">
                                    Detail & Riwayat
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </main>
</body>
</html>
