<?php
/**
 * Paycloud HRIS — Candidate Login Portal
 */

require_once dirname(__DIR__) . '/includes/candidate_auth.php';

$pdo = get_pdo();
if (candidate_user()) {
    redirect('candidate/dashboard.php');
}

$error = '';
$flash = flash_get();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $error = 'Token keamanan tidak valid. Muat ulang halaman.';
    } else {
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $res = attempt_candidate_login($pdo, $email, $password);
        if ($res['ok']) {
            flash_set('success', 'Selamat datang, ' . $res['candidate']['full_name'] . '!');
            redirect('candidate/dashboard.php');
        } else {
            $error = $res['error'];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login Kandidat — Paycloud HRIS</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background: linear-gradient(135deg, #FFFDF9 0%, #FDF2F8 55%, #F3E8FF 100%);
        }
    </style>
</head>
<body class="min-h-screen flex items-center justify-center p-4 text-[#1E294B]">
    <div class="w-full max-w-md bg-white/95 backdrop-blur rounded-3xl shadow-xl border border-pink-100 overflow-hidden">
        <div class="bg-gradient-to-r from-pink-500 to-purple-500 text-white px-7 py-6 text-center space-y-1.5">
            <span class="inline-block px-3 py-0.5 rounded-full bg-white/20 text-[11px] font-bold">Portal Karir Paycloud</span>
            <h1 class="text-xl font-extrabold tracking-tight">Login Kandidat</h1>
            <p class="text-xs text-pink-100">Masuk untuk melamar posisi terbuka & pantau status seleksi Anda.</p>
        </div>

        <div class="p-7 space-y-5">
            <?php if ($flash): ?>
                <?php $cls = $flash['type'] === 'success' ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-purple-50 border-purple-200 text-purple-800'; ?>
                <div class="p-3.5 rounded-2xl border <?= $cls ?> text-xs font-medium">
                    <?= e($flash['message']) ?>
                </div>
            <?php endif; ?>

            <?php if ($error !== ''): ?>
                <div class="p-3.5 rounded-2xl bg-rose-50 border border-rose-200 text-rose-700 text-xs font-semibold">
                    <i class="fa-solid fa-circle-exclamation mr-1"></i> <?= e($error) ?>
                </div>
            <?php endif; ?>

            <form method="POST" class="space-y-4 text-xs sm:text-sm">
                <?= csrf_field() ?>
                <div>
                    <label class="block font-bold text-slate-700 mb-1.5">Email</label>
                    <input type="email" name="email" required autocomplete="email"
                           value="<?= e($_POST['email'] ?? '') ?>"
                           placeholder="kandidat@email.com"
                           class="w-full px-4 py-2.5 rounded-xl border border-pink-200 focus:outline-none focus:ring-2 focus:ring-pink-400">
                </div>

                <div>
                    <div class="flex items-center justify-between mb-1.5">
                        <label class="font-bold text-slate-700">Password</label>
                        <a href="<?= e(BASE_URL) ?>/candidate/forgot_password.php" class="text-xs font-semibold text-pink-600 hover:underline">Lupa password?</a>
                    </div>
                    <div class="relative">
                        <input type="password" id="candPass" name="password" required autocomplete="current-password" placeholder="••••••••"
                               class="w-full px-4 py-2.5 pr-10 rounded-xl border border-pink-200 focus:outline-none focus:ring-2 focus:ring-pink-400">
                        <button type="button" onclick="togglePass('candPass', this)" class="absolute inset-y-0 right-0 px-3 text-slate-400 hover:text-[#1E294B]">
                            <i class="fa-regular fa-eye"></i>
                        </button>
                    </div>
                </div>

                <button type="submit"
                        class="w-full py-3 rounded-xl bg-gradient-to-r from-pink-500 to-purple-500 hover:opacity-95 text-white font-bold shadow-md transition">
                    Masuk ke Portal Kandidat
                </button>
            </form>

            <div class="pt-4 border-t border-pink-100 text-center space-y-2 text-xs text-slate-500">
                <p>Belum punya akun kandidat?
                    <a href="<?= e(BASE_URL) ?>/candidate/register.php" class="font-bold text-pink-600 hover:underline">Daftar Sekarang</a>
                </p>
                <p>
                    <a href="<?= e(BASE_URL) ?>/login.php" class="text-slate-400 hover:text-[#1E294B] font-semibold">Login Internal HRD / Finance →</a>
                </p>
            </div>
        </div>
    </div>

    <script>
    function togglePass(id, btn) {
        const inp = document.getElementById(id);
        const icon = btn.querySelector('i');
        if (inp.type === 'password') {
            inp.type = 'text';
            icon.classList.replace('fa-eye', 'fa-eye-slash');
        } else {
            inp.type = 'password';
            icon.classList.replace('fa-eye-slash', 'fa-eye');
        }
    }
    </script>
</body>
</html>
