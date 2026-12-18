<?php
/**
 * Paycloud HRIS — Candidate Forgot Password (SMTP Ready)
 */

require_once dirname(__DIR__) . '/includes/candidate_auth.php';

$pdo = get_pdo();
$smtpReady = is_smtp_configured();
$error = '';
$info = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $error = 'Token keamanan tidak valid. Muat ulang halaman.';
    } elseif (!$smtpReady) {
        $error = 'Layanan email (SMTP) belum dikonfigurasi pada server ini.';
    } else {
        $email = strtolower(trim($_POST['email'] ?? ''));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Masukkan alamat email yang valid.';
        } else {
            $st = $pdo->prepare('SELECT id, full_name, email, is_active FROM candidate_accounts WHERE email = ? LIMIT 1');
            $st->execute([$email]);
            $acc = $st->fetch();

            if ($acc && (int) $acc['is_active'] === 1) {
                $rawToken = bin2hex(random_bytes(32));
                $tokenHash = hash('sha256', $rawToken);

                // Invalidate previous unused tokens for this email
                $pdo->prepare("UPDATE password_reset_tokens SET used_at = NOW() WHERE account_type = 'candidate' AND email = ? AND used_at IS NULL")
                    ->execute([$email]);

                $pdo->prepare(
                    "INSERT INTO password_reset_tokens (account_type, email, token_hash, expires_at)
                     VALUES ('candidate', ?, ?, DATE_ADD(NOW(), INTERVAL 60 MINUTE))"
                )->execute([$email, $tokenHash]);

                $mailRes = send_candidate_reset_password_email($acc['email'], $acc['full_name'], $rawToken);
                if (!$mailRes['ok']) {
                    $error = 'Gagal mengirim email reset password. Silakan coba lagi nanti atau hubungi HRD.';
                } else {
                    log_activity($pdo, 'candidate', (int) $acc['id'], 'REQUEST_PASSWORD_RESET', 'candidate_auth', "Permintaan reset password ({$email}).");
                }
            }

            if ($error === '') {
                $info = 'Jika email terdaftar dan aktif, tautan reset password telah dikirim ke kotak masuk Anda (berlaku 60 menit).';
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
    <title>Lupa Password Kandidat — Paycloud HRIS</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; background: linear-gradient(135deg, #FFFDF9 0%, #FDF2F8 55%, #F3E8FF 100%); }
    </style>
</head>
<body class="min-h-screen flex items-center justify-center p-4 text-[#1E294B]">
    <div class="w-full max-w-md bg-white rounded-3xl shadow-xl border border-pink-100 p-7 space-y-4">
        <div class="text-center space-y-1">
            <h1 class="text-lg font-extrabold">Lupa Password Kandidat</h1>
            <p class="text-xs text-slate-500">Reset password akun kandidat melalui tautan email.</p>
        </div>

        <?php if (!$smtpReady): ?>
            <div class="p-4 rounded-2xl bg-amber-50 border border-amber-200 text-amber-900 text-xs leading-relaxed">
                <strong>Layanan Email Belum Tersedia:</strong> Konfigurasi SMTP belum diaktifkan pada server ini. Jika Anda lupa password, silakan hubungi tim HRD Paycloud untuk bantuan pemulihan akun.
            </div>
        <?php else: ?>
            <?php if ($error !== ''): ?>
                <div class="p-3.5 rounded-2xl bg-rose-50 border border-rose-200 text-rose-700 text-xs font-semibold"><?= e($error) ?></div>
            <?php endif; ?>
            <?php if ($info !== ''): ?>
                <div class="p-3.5 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold"><?= e($info) ?></div>
            <?php endif; ?>

            <form method="POST" class="space-y-4 text-xs sm:text-sm">
                <?= csrf_field() ?>
                <div>
                    <label class="block font-bold text-slate-700 mb-1.5">Email Terdaftar *</label>
                    <input type="email" name="email" required value="<?= e($_POST['email'] ?? '') ?>" placeholder="kandidat@email.com"
                           class="w-full px-4 py-2.5 rounded-xl border border-pink-200 focus:outline-none focus:ring-2 focus:ring-pink-400">
                </div>
                <button type="submit" class="w-full py-2.5 rounded-xl bg-gradient-to-r from-pink-500 to-purple-500 text-white font-bold shadow-sm">
                    Kirim Tautan Reset Password
                </button>
            </form>
        <?php endif; ?>

        <div class="text-center pt-2">
            <a href="<?= e(BASE_URL) ?>/candidate/login.php" class="text-xs font-bold text-pink-600 hover:underline">← Kembali ke Login Kandidat</a>
        </div>
    </div>
</body>
</html>
