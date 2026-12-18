<?php
/**
 * Paycloud HRIS — Internal Portal Login (Super Admin HRD, Staff HRD, Finance)
 */

require_once __DIR__ . '/includes/auth.php';

$pdo = get_pdo();
$existing = internal_user();
if ($existing) {
    if ($existing['role'] === 'finance') {
        redirect('modules/payroll/index.php');
    }
    redirect('index.php');
}

$error = '';
$flash = flash_get();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $error = 'Token keamanan tidak valid. Muat ulang halaman dan coba lagi.';
    } else {
        $identifier = trim($_POST['identifier'] ?? '');
        $password = $_POST['password'] ?? '';
        $res = attempt_internal_login($pdo, $identifier, $password);
        if ($res['ok']) {
            $role = $res['user']['role'];
            flash_set('success', 'Selamat datang kembali, ' . $res['user']['full_name'] . '!');
            if ($role === 'finance') {
                redirect('modules/payroll/index.php');
            }
            redirect('index.php');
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
    <title>Login Internal — Paycloud HRIS</title>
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
        <div class="bg-[#1E294B] text-white px-7 py-6 text-center space-y-2">
            <div class="w-12 h-12 mx-auto rounded-2xl bg-gradient-to-br from-pink-400 to-purple-500 flex items-center justify-center text-white text-xl font-extrabold shadow-md">
                <i class="fa-solid fa-cloud"></i>
            </div>
            <h1 class="text-xl font-extrabold tracking-tight">Paycloud HRIS</h1>
            <p class="text-xs text-pink-200 font-medium">Portal Internal — HRD & Finance</p>
        </div>

        <div class="p-7 space-y-5">
            <?php if ($flash): ?>
                <div class="p-3.5 rounded-2xl bg-purple-50 border border-purple-200 text-purple-800 text-xs font-medium">
                    <?= e($flash['message']) ?>
                </div>
            <?php endif; ?>

            <?php if ($error !== ''): ?>
                <div class="p-3.5 rounded-2xl bg-rose-50 border border-rose-200 text-rose-700 text-xs font-semibold">
                    <i class="fa-solid fa-circle-exclamation mr-1"></i> <?= e($error) ?>
                </div>
            <?php endif; ?>

            <form method="POST" class="space-y-4">
                <?= csrf_field() ?>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">Email atau Username</label>
                    <input type="text" name="identifier" required autocomplete="username"
                           value="<?= e($_POST['identifier'] ?? '') ?>"
                           placeholder="superadmin atau hrd@paycloud.id"
                           class="w-full px-4 py-2.5 rounded-xl border border-pink-200 text-sm focus:outline-none focus:ring-2 focus:ring-pink-400">
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">Password</label>
                    <div class="relative">
                        <input type="password" id="internalPassword" name="password" required autocomplete="current-password"
                               placeholder="••••••••"
                               class="w-full px-4 py-2.5 pr-11 rounded-xl border border-pink-200 text-sm focus:outline-none focus:ring-2 focus:ring-pink-400">
                        <button type="button" onclick="togglePassword('internalPassword', this)"
                                class="absolute inset-y-0 right-0 px-3.5 text-slate-400 hover:text-[#1E294B]">
                            <i class="fa-regular fa-eye"></i>
                        </button>
                    </div>
                </div>

                <button type="submit"
                        class="w-full py-3 rounded-xl bg-gradient-to-r from-[#1E294B] to-[#3B2F63] hover:opacity-95 text-white text-sm font-bold shadow-md transition">
                    Masuk ke Dashboard
                </button>
            </form>

            <div class="pt-4 border-t border-pink-100 text-center space-y-2 text-xs text-slate-500">
                <p>Apakah Anda pelamar kerja?</p>
                <a href="<?= e(BASE_URL) ?>/candidate/login.php"
                   class="inline-flex items-center gap-1.5 font-bold text-pink-600 hover:text-pink-700">
                    <i class="fa-solid fa-user-tie"></i> Buka Portal Kandidat
                </a>
            </div>
        </div>
    </div>

    <script>
    function togglePassword(inputId, btn) {
        const inp = document.getElementById(inputId);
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
