<?php
/**
 * Paycloud HRIS — Candidate Dashboard (Full Version with Live AJAX Polling)
 */

require_once dirname(__DIR__) . '/includes/middleware/role_guard.php';
$candUser = guard_candidate();
$pdo = get_pdo();
$flash = flash_get();

$appsStmt = $pdo->prepare(
    'SELECT id, application_code, position_applied, current_status, submitted_at, updated_at
     FROM candidates WHERE candidate_account_id = ? ORDER BY submitted_at DESC'
);
$appsStmt->execute([$candUser['id']]);
$applications = $appsStmt->fetchAll();

$notifStmt = $pdo->prepare(
    'SELECT * FROM candidate_notifications WHERE candidate_account_id = ? ORDER BY id DESC LIMIT 8'
);
$notifStmt->execute([$candUser['id']]);
$notifications = $notifStmt->fetchAll();

$ivStmt = $pdo->prepare(
    "SELECT i.interview_date, i.interview_time, i.location_or_link, c.position_applied, c.id AS candidate_id
     FROM interview_schedules i
     INNER JOIN candidates c ON c.id = i.candidate_id
     WHERE c.candidate_account_id = ? AND i.status = 'Scheduled'
     ORDER BY i.interview_date ASC, i.interview_time ASC"
);
$ivStmt->execute([$candUser['id']]);
$upcomingInterviews = $ivStmt->fetchAll();

$openVacanciesCount = (int) $pdo->query("SELECT COUNT(*) FROM job_vacancies WHERE status = 'Published' AND open_date <= CURDATE() AND (close_date IS NULL OR close_date >= CURDATE())")->fetchColumn();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Kandidat — Paycloud HRIS</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; background-color: #FFFDF9; color: #1E294B; }
    </style>
</head>
<body class="min-h-screen">
    <?php $candNavActive = 'dashboard'; include __DIR__ . '/_nav.php'; ?>

    <main class="max-w-6xl mx-auto p-4 sm:p-6 space-y-6">
        <?php if ($flash): ?>
            <div class="p-4 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs sm:text-sm font-semibold">
                <?= e($flash['message']) ?>
            </div>
        <?php endif; ?>

        <!-- Welcome Banner -->
        <div class="bg-gradient-to-r from-pink-500 to-purple-500 text-white rounded-3xl p-6 sm:p-7 shadow-md flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <p class="text-xs font-semibold text-pink-100">Selamat Datang di Portal Karir Paycloud</p>
                <h1 class="text-xl sm:text-2xl font-extrabold mt-1"><?= e($candUser['full_name']) ?></h1>
                <p class="text-xs text-pink-100 mt-1"><?= e($candUser['email']) ?> • <?= e($candUser['phone']) ?></p>
            </div>
            <a href="<?= e(BASE_URL) ?>/candidate/apply.php" class="px-5 py-3 rounded-2xl bg-white text-pink-600 hover:bg-pink-50 text-xs sm:text-sm font-extrabold shadow-sm self-start sm:self-center">
                <i class="fa-solid fa-paper-plane mr-1.5"></i> Lamar Posisi (<?= $openVacanciesCount ?> Terbuka)
            </a>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
            <!-- Applications List -->
            <div class="lg:col-span-7 bg-white rounded-3xl border border-pink-100 shadow-sm p-6 space-y-4">
                <div class="flex items-center justify-between">
                    <h2 class="text-base font-extrabold">Lamaran Saya (<span id="candAppCount"><?= count($applications) ?></span>)</h2>
                    <a href="<?= e(BASE_URL) ?>/candidate/applications.php" class="text-xs font-bold text-pink-600 hover:underline">Lihat Semua →</a>
                </div>
                <div id="candApplicationsBox" class="space-y-3">
                    <?php if (empty($applications)): ?>
                        <p class="text-xs text-slate-500">Belum ada lamaran dikirim. Klik tombol "Lamar Posisi" untuk memulai.</p>
                    <?php else: ?>
                        <?php foreach ($applications as $app): ?>
                            <a href="<?= e(BASE_URL) ?>/candidate/application_detail.php?id=<?= (int) $app['id'] ?>"
                               class="block p-4 rounded-2xl border border-pink-100 hover:bg-pink-50/40 transition">
                                <div class="flex items-center justify-between gap-2">
                                    <div>
                                        <p class="font-extrabold text-sm text-[#1E294B]"><?= e($app['position_applied']) ?></p>
                                        <p class="text-[11px] text-slate-500"><?= e($app['application_code']) ?> • <?= e(date('d M Y', strtotime($app['submitted_at']))) ?></p>
                                    </div>
                                    <span class="px-3 py-1 rounded-full bg-purple-100 text-purple-800 text-xs font-bold"><?= e($app['current_status']) ?></span>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Notifications & Interviews -->
            <div class="lg:col-span-5 space-y-6">
                <?php if (!empty($upcomingInterviews)): ?>
                    <div class="bg-white rounded-3xl border border-pink-100 shadow-sm p-6 space-y-3">
                        <h2 class="text-sm font-extrabold"><i class="fa-solid fa-calendar-day text-pink-500 mr-1.5"></i> Jadwal Interview Mendatang</h2>
                        <?php foreach ($upcomingInterviews as $iv): ?>
                            <a href="<?= e(BASE_URL) ?>/candidate/application_detail.php?id=<?= (int) $iv['candidate_id'] ?>" class="block p-3.5 rounded-2xl bg-amber-50 border border-amber-200 text-xs space-y-1">
                                <p class="font-bold text-[#1E294B]"><?= e($iv['position_applied']) ?></p>
                                <p class="text-amber-900"><?= e(format_date_id($iv['interview_date'])) ?> • <?= e(substr($iv['interview_time'], 0, 5)) ?> WIB</p>
                                <p class="text-slate-600 truncate"><?= e($iv['location_or_link']) ?></p>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <div class="bg-white rounded-3xl border border-pink-100 shadow-sm p-6 space-y-3">
                    <h2 class="text-sm font-extrabold"><i class="fa-solid fa-bell text-purple-500 mr-1.5"></i> Pemberitahuan HRD</h2>
                    <div id="candNotificationsBox" class="space-y-2.5 text-xs">
                        <?php if (empty($notifications)): ?>
                            <p class="text-slate-500">Belum ada pemberitahuan.</p>
                        <?php else: ?>
                            <?php foreach ($notifications as $n): ?>
                                <div class="p-3 rounded-2xl bg-pink-50/50 border border-pink-100">
                                    <p class="font-bold text-[#1E294B]"><?= e($n['title']) ?></p>
                                    <p class="text-slate-600 mt-0.5"><?= e($n['message']) ?></p>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <script>
    let snapshotHash = <?= json_encode(md5(json_encode($applications) . json_encode($notifications))) ?>;
    setInterval(async () => {
        try {
            const res = await fetch('<?= e(BASE_URL) ?>/candidate/api_status.php', { cache: 'no-store' });
            if (!res.ok) return;
            const data = await res.json();
            const boxes = document.getElementById('candApplicationsBox');
            if (data.applications && data.applications.length > 0) {
                document.getElementById('candAppCount').textContent = data.applications.length;
                boxes.innerHTML = data.applications.map(app => `
                    <a href="<?= e(BASE_URL) ?>/candidate/application_detail.php?id=${app.id}"
                       class="block p-4 rounded-2xl border border-pink-100 hover:bg-pink-50/40 transition">
                        <div class="flex items-center justify-between gap-2">
                            <div>
                                <p class="font-extrabold text-sm text-[#1E294B]">${app.position_applied}</p>
                                <p class="text-[11px] text-slate-500">${app.application_code}</p>
                            </div>
                            <span class="px-3 py-1 rounded-full bg-purple-100 text-purple-800 text-xs font-bold">${app.current_status}</span>
                        </div>
                    </a>
                `).join('');
            }
        } catch (e) {}
    }, 12000);
    </script>
</body>
</html>
