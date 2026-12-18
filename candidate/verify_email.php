<?php
/**
 * Paycloud HRIS — Candidate Email Verification Endpoint
 */

require_once dirname(__DIR__) . '/includes/candidate_auth.php';

$pdo = get_pdo();
$token = trim($_GET['token'] ?? '');
$result = verify_candidate_email_token($pdo, $token);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verifikasi Email — Paycloud HRIS</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; background: linear-gradient(135deg, #FFFDF9 0%, #FDF2F8 55%, #F3E8FF 100%); }
    </style>
</head>
<body class="min-h-screen flex items-center justify-center p-4 text-[#1E294B]">
    <div class="w-full max-w-md bg-white rounded-3xl shadow-xl border border-pink-100 p-7 text-center space-y-4">
        <?php if ($result['ok']): ?>
            <div class="w-14 h-14 mx-auto rounded-2xl bg-emerald-100 text-emerald-700 flex items-center justify-center text-2xl font-extrabold">✓</div>
            <h1 class="text-xl font-extrabold">Email Terverifikasi!</h1>
            <p class="text-xs sm:text-sm text-slate-600">
                Alamat email <strong><?= e($result['email']) ?></strong> telah berhasil diverifikasi. Silakan login ke Portal Kandidat Paycloud.
            </p>
        <?php else: ?>
            <div class="w-14 h-14 mx-auto rounded-2xl bg-rose-100 text-rose-600 flex items-center justify-center text-2xl font-extrabold">!</div>
            <h1 class="text-xl font-extrabold">Verifikasi Gagal</h1>
            <p class="text-xs sm:text-sm text-rose-700 font-medium"><?= e($result['error']) ?></p>
        <?php endif; ?>

        <div class="pt-2">
            <a href="<?= e(BASE_URL) ?>/candidate/login.php" class="inline-block px-6 py-2.5 rounded-xl bg-gradient-to-r from-pink-500 to-purple-500 text-white text-xs sm:text-sm font-bold shadow-sm">
                Ke Halaman Login Kandidat
            </a>
        </div>
    </div>
</body>
</html>
