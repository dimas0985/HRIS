<?php
/**
 * Paycloud HRIS — Candidate Reset Password Endpoint (Single-Use Expiring Token)
 */

require_once dirname(__DIR__) . '/includes/candidate_auth.php';

$pdo = get_pdo();
$rawToken = trim($_GET['token'] ?? $_POST['token'] ?? '');
$tokenHash = ($rawToken !== '' && ctype_xdigit($rawToken)) ? hash('sha256', $rawToken) : '';

$tokenRow = null;
if ($tokenHash !== '') {
    $st = $pdo->prepare(
        "SELECT * FROM password_reset_tokens
         WHERE account_type = 'candidate' AND token_hash = ? AND used_at IS NULL AND expires_at > NOW()
         LIMIT 1"
    );
    $st->execute([$tokenHash]);
    $tokenRow = $st->fetch() ?: null;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $error = 'Token keamanan tidak valid.';
    } elseif (!$tokenRow) {
        $error = 'Tautan reset password tidak valid, sudah digunakan, atau telah kedaluwarsa.';
    } else {
        $newPass = $_POST['password'] ?? '';
        $confPass = $_POST['password_confirm'] ?? '';
        if (strlen($newPass) < 8) {
            $error = 'Password baru minimal 8 karakter.';
        } elseif ($newPass !== $confPass) {
            $error = 'Konfirmasi password tidak cocok.';
        } else {
            try {
                $pdo->beginTransaction();
                $hash = password_hash($newPass, PASSWORD_DEFAULT);
                $pdo->prepare('UPDATE candidate_accounts SET password_hash = ?, failed_login_attempts = 0, locked_until = NULL WHERE email = ?')
                    ->execute([$hash, $tokenRow['email']]);
                $pdo->prepare('UPDATE password_reset_tokens SET used_at = NOW() WHERE id = ?')
                    ->execute([$tokenRow['id']]);
                $pdo->commit();

                log_activity($pdo, 'candidate', null, 'PASSWORD_RESET_SUCCESS', 'candidate_auth', "Password kandidat direset ({$tokenRow['email']}).");
                flash_set('success', 'Password berhasil diperbarui. Silakan login menggunakan password baru Anda.');
                redirect('candidate/login.php');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $error = 'Gagal memperbarui password.';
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
    <title>Reset Password Kandidat — Paycloud HRIS</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; background: linear-gradient(135deg, #FFFDF9 0%, #FDF2F8 55%, #F3E8FF 100%); }
    </style>
</head>
<body class="min-h-screen flex items-center justify-center p-4 text-[#1E294B]">
    <div class="w-full max-w-md bg-white rounded-3xl shadow-xl border border-pink-100 p-7 space-y-4">
        <h1 class="text-lg font-extrabold text-center">Buat Password Baru</h1>

        <?php if (!$tokenRow): ?>
            <div class="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-700 text-xs text-center font-semibold">
                Tautan reset password tidak valid, sudah digunakan, atau telah kedaluwarsa.
            </div>
            <div class="text-center">
                <a href="<?= e(BASE_URL) ?>/candidate/forgot_password.php" class="text-xs font-bold text-pink-600 hover:underline">Minta Tautan Reset Baru</a>
            </div>
        <?php else: ?>
            <?php if ($error !== ''): ?>
                <div class="p-3.5 rounded-2xl bg-rose-50 border border-rose-200 text-rose-700 text-xs font-semibold"><?= e($error) ?></div>
            <?php endif; ?>
            <form method="POST" class="space-y-4 text-xs sm:text-sm">
                <?= csrf_field() ?>
                <input type="hidden" name="token" value="<?= e($rawToken) ?>">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Password Baru (min. 8 karakter) *</label>
                    <input type="password" name="password" required minlength="8" class="w-full px-4 py-2.5 rounded-xl border border-pink-200">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Konfirmasi Password Baru *</label>
                    <input type="password" name="password_confirm" required minlength="8" class="w-full px-4 py-2.5 rounded-xl border border-pink-200">
                </div>
                <button type="submit" class="w-full py-2.5 rounded-xl bg-[#1E294B] text-white font-bold">Simpan Password Baru</button>
            </form>
        <?php endif; ?>
    </div>
</body>
</html>
