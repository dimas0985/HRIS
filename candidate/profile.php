<?php
/**
 * Paycloud HRIS — Candidate Profile Management
 */

require_once dirname(__DIR__) . '/includes/middleware/role_guard.php';
$candUser = guard_candidate();
$pdo = get_pdo();
$flash = flash_get();

// Refresh email verification status from DB
$accSt = $pdo->prepare('SELECT email_verified_at FROM candidate_accounts WHERE id = ? LIMIT 1');
$accSt->execute([$candUser['id']]);
$isEmailVerified = !empty($accSt->fetchColumn());
$_SESSION['candidate_auth']['email_verified'] = $isEmailVerified;
$smtpReady = is_smtp_configured();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        flash_set('error', 'Token keamanan tidak valid.');
        redirect('candidate/profile.php');
    }

    $action = $_POST['action'] ?? '';
    if ($action === 'update_profile') {
        $fullName = trim($_POST['full_name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        if ($fullName === '' || !preg_match('/^[0-9+\-\s]{8,20}$/', $phone)) {
            flash_set('error', 'Nama lengkap dan nomor telepon (8-20 digit) wajib valid.');
        } else {
            $pdo->prepare('UPDATE candidate_accounts SET full_name = ?, phone = ? WHERE id = ?')
                ->execute([$fullName, $phone, $candUser['id']]);
            $_SESSION['candidate_auth']['full_name'] = $fullName;
            $_SESSION['candidate_auth']['phone'] = $phone;
            flash_set('success', 'Profil berhasil diperbarui.');
        }
        redirect('candidate/profile.php');
    }

    if ($action === 'resend_verification') {
        if (!$smtpReady) {
            flash_set('warning', 'Layanan email (SMTP) belum dikonfigurasi pada server ini.');
        } else {
            $mailRes = resend_candidate_verification($pdo, $candUser['id']);
            if ($mailRes['ok']) {
                flash_set('success', 'Tautan verifikasi email telah dikirim ulang ke ' . $candUser['email'] . '.');
            } else {
                flash_set('error', $mailRes['error'] ?? 'Gagal mengirim ulang email verifikasi.');
            }
        }
        redirect('candidate/profile.php');
    }

    if ($action === 'change_password') {
        $cur = $_POST['current_password'] ?? '';
        $new = $_POST['new_password'] ?? '';
        $conf = $_POST['confirm_password'] ?? '';
        $row = $pdo->prepare('SELECT password_hash FROM candidate_accounts WHERE id = ? LIMIT 1');
        $row->execute([$candUser['id']]);
        $hash = $row->fetchColumn();
        if (!$hash || !password_verify($cur, $hash)) {
            flash_set('error', 'Password saat ini salah.');
        } elseif (strlen($new) < 8 || $new !== $conf) {
            flash_set('error', 'Password baru minimal 8 karakter dan konfirmasi harus cocok.');
        } else {
            $pdo->prepare('UPDATE candidate_accounts SET password_hash = ? WHERE id = ?')
                ->execute([password_hash($new, PASSWORD_DEFAULT), $candUser['id']]);
            flash_set('success', 'Password berhasil diubah.');
        }
        redirect('candidate/profile.php');
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profil Kandidat — Paycloud HRIS</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; background-color: #FFFDF9; color: #1E294B; }
    </style>
</head>
<body class="min-h-screen">
    <?php $candNavActive = 'profile'; include __DIR__ . '/_nav.php'; ?>

    <main class="max-w-4xl mx-auto p-4 sm:p-6 space-y-6">
        <?php if ($flash): ?>
            <div class="p-4 rounded-2xl border <?= $flash['type'] === 'error' ? 'bg-rose-50 border-rose-200 text-rose-700' : 'bg-emerald-50 border-emerald-200 text-emerald-800' ?> text-xs sm:text-sm font-semibold">
                <?= e($flash['message']) ?>
            </div>
        <?php endif; ?>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <div class="bg-white rounded-3xl border border-pink-100 shadow-sm p-6 space-y-4">
                <h2 class="text-base font-extrabold">Informasi Akun</h2>
                <form method="POST" class="space-y-3.5 text-xs sm:text-sm">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="update_profile">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Email</label>
                        <input type="email" disabled value="<?= e($candUser['email']) ?>" class="w-full px-3.5 py-2 rounded-xl border border-slate-200 bg-slate-50 text-slate-500">
                        <p class="text-[11px] mt-1 <?= $isEmailVerified ? 'text-emerald-600 font-semibold' : 'text-amber-700' ?>">
                            Status verifikasi: <?= $isEmailVerified ? 'Terverifikasi' : 'Belum diverifikasi' ?>
                        </p>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Nama Lengkap *</label>
                        <input type="text" name="full_name" required value="<?= e($candUser['full_name']) ?>" class="w-full px-3.5 py-2 rounded-xl border border-pink-200">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Nomor Telepon *</label>
                        <input type="text" name="phone" required value="<?= e($candUser['phone']) ?>" class="w-full px-3.5 py-2 rounded-xl border border-pink-200">
                    </div>
                    <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#1E294B] text-white font-bold">Simpan Profil</button>
                </form>

                <?php if (!$isEmailVerified): ?>
                    <div class="pt-3 border-t border-pink-100 text-xs">
                        <?php if ($smtpReady): ?>
                            <form method="POST">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="resend_verification">
                                <button type="submit" class="px-4 py-2 rounded-xl bg-purple-50 hover:bg-purple-100 text-purple-700 border border-purple-200 font-bold">
                                    Kirim Ulang Email Verifikasi
                                </button>
                            </form>
                        <?php else: ?>
                            <p class="text-slate-500">Verifikasi email otomatis akan tersedia setelah layanan email (SMTP) diaktifkan di hosting.</p>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="bg-white rounded-3xl border border-pink-100 shadow-sm p-6 space-y-4">
                <h2 class="text-base font-extrabold">Ubah Password</h2>
                <form method="POST" class="space-y-3.5 text-xs sm:text-sm">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="change_password">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Password Saat Ini *</label>
                        <input type="password" name="current_password" required class="w-full px-3.5 py-2 rounded-xl border border-pink-200">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Password Baru (min. 8 karakter) *</label>
                        <input type="password" name="new_password" required minlength="8" class="w-full px-3.5 py-2 rounded-xl border border-pink-200">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Konfirmasi Password Baru *</label>
                        <input type="password" name="confirm_password" required minlength="8" class="w-full px-3.5 py-2 rounded-xl border border-pink-200">
                    </div>
                    <button type="submit" class="px-5 py-2.5 rounded-xl bg-pink-500 text-white font-bold">Perbarui Password</button>
                </form>
            </div>
        </div>
    </main>
</body>
</html>
