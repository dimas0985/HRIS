<?php
/**
 * Paycloud HRIS — Candidate Registration Portal
 */

require_once dirname(__DIR__) . '/includes/candidate_auth.php';

$pdo = get_pdo();
if (candidate_user()) {
    redirect('candidate/dashboard.php');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $error = 'Token keamanan tidak valid. Muat ulang halaman.';
    } else {
        $res = register_candidate_account($pdo, $_POST);
        if ($res['ok']) {
            if (!empty($res['mail_sent'])) {
                flash_set('success', 'Registrasi berhasil! Tautan verifikasi email telah dikirim ke email Anda. Silakan cek kotak masuk/spam lalu login.');
            } elseif (empty($res['smtp_configured'])) {
                flash_set('success', 'Registrasi berhasil! Layanan email (SMTP) belum dikonfigurasi di server ini, sehingga email belum dapat diverifikasi otomatis. Anda tetap dapat login.');
            } else {
                flash_set('warning', 'Registrasi berhasil, namun email verifikasi gagal dikirim. Silakan login dan kirim ulang verifikasi dari halaman Profil.');
            }
            redirect('candidate/login.php');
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
    <title>Daftar Akun Kandidat — Paycloud HRIS</title>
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
    <div class="w-full max-w-lg bg-white/95 backdrop-blur rounded-3xl shadow-xl border border-pink-100 overflow-hidden">
        <div class="bg-gradient-to-r from-pink-500 to-purple-500 text-white px-7 py-6 text-center space-y-1.5">
            <span class="inline-block px-3 py-0.5 rounded-full bg-white/20 text-[11px] font-bold">Portal Karir Paycloud</span>
            <h1 class="text-xl font-extrabold tracking-tight">Registrasi Akun Kandidat</h1>
            <p class="text-xs text-pink-100">Buat akun untuk melamar lowongan dan memantau status seleksi Anda.</p>
        </div>

        <div class="p-7 space-y-5">
            <?php if ($error !== ''): ?>
                <div class="p-3.5 rounded-2xl bg-rose-50 border border-rose-200 text-rose-700 text-xs font-semibold">
                    <i class="fa-solid fa-circle-exclamation mr-1"></i> <?= e($error) ?>
                </div>
            <?php endif; ?>

            <form method="POST" class="space-y-4 text-xs sm:text-sm">
                <?= csrf_field() ?>
                <div>
                    <label class="block font-bold text-slate-700 mb-1.5">Nama Lengkap *</label>
                    <input type="text" name="full_name" required minlength="3"
                           value="<?= e($_POST['full_name'] ?? '') ?>"
                           placeholder="Nama sesuai KTP"
                           class="w-full px-4 py-2.5 rounded-xl border border-pink-200 focus:outline-none focus:ring-2 focus:ring-pink-400">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1.5">Email Aktif *</label>
                        <input type="email" name="email" required
                               value="<?= e($_POST['email'] ?? '') ?>"
                               placeholder="kandidat@email.com"
                               class="w-full px-4 py-2.5 rounded-xl border border-pink-200 focus:outline-none focus:ring-2 focus:ring-pink-400">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1.5">Nomor Telepon / WA *</label>
                        <input type="text" name="phone" required
                               value="<?= e($_POST['phone'] ?? '') ?>"
                               placeholder="081234567890"
                               class="w-full px-4 py-2.5 rounded-xl border border-pink-200 focus:outline-none focus:ring-2 focus:ring-pink-400">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1.5">Password (min. 8 karakter) *</label>
                        <div class="relative">
                            <input type="password" id="regPass" name="password" required minlength="8" placeholder="••••••••"
                                   class="w-full px-4 py-2.5 pr-10 rounded-xl border border-pink-200 focus:outline-none focus:ring-2 focus:ring-pink-400">
                            <button type="button" onclick="togglePass('regPass', this)" class="absolute inset-y-0 right-0 px-3 text-slate-400 hover:text-[#1E294B]">
                                <i class="fa-regular fa-eye"></i>
                            </button>
                        </div>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1.5">Konfirmasi Password *</label>
                        <div class="relative">
                            <input type="password" id="regPassConfirm" name="password_confirm" required minlength="8" placeholder="••••••••"
                                   class="w-full px-4 py-2.5 pr-10 rounded-xl border border-pink-200 focus:outline-none focus:ring-2 focus:ring-pink-400">
                            <button type="button" onclick="togglePass('regPassConfirm', this)" class="absolute inset-y-0 right-0 px-3 text-slate-400 hover:text-[#1E294B]">
                                <i class="fa-regular fa-eye"></i>
                            </button>
                        </div>
                    </div>
                </div>

                <label class="flex items-start gap-2.5 p-3 rounded-xl bg-pink-50/70 border border-pink-100 cursor-pointer text-xs text-slate-600">
                    <input type="checkbox" name="privacy_agreed" value="1" required class="mt-0.5 rounded text-pink-500 focus:ring-pink-400">
                    <span>Saya menyetujui kebijakan privasi dan mengizinkan Paycloud memproses data lamaran saya untuk keperluan rekrutmen.</span>
                </label>

                <button type="submit"
                        class="w-full py-3 rounded-xl bg-gradient-to-r from-pink-500 to-purple-500 hover:opacity-95 text-white font-bold shadow-md transition">
                    Daftar Akun Kandidat
                </button>
            </form>

            <div class="pt-3 border-t border-pink-100 text-center text-xs text-slate-500">
                Sudah memiliki akun kandidat?
                <a href="<?= e(BASE_URL) ?>/candidate/login.php" class="font-bold text-pink-600 hover:underline">Login di sini</a>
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
