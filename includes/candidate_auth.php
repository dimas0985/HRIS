<?php
/**
 * Paycloud HRIS — Candidate Authentication (External Portal)
 * Uses isolated session namespace $_SESSION['candidate_auth'].
 */

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/mail_helper.php';

function candidate_user(): ?array
{
    start_secure_session();
    if (empty($_SESSION['candidate_auth']['id'])) {
        return null;
    }
    $lastActivity = $_SESSION['candidate_auth']['last_activity'] ?? 0;
    if ((time() - $lastActivity) > SESSION_TIMEOUT_SECONDS) {
        unset($_SESSION['candidate_auth']);
        flash_set('warning', 'Sesi kandidat telah berakhir. Silakan login kembali.');
        return null;
    }
    $_SESSION['candidate_auth']['last_activity'] = time();
    return $_SESSION['candidate_auth'];
}

function require_candidate_login(): array
{
    $cand = candidate_user();
    if (!$cand) {
        flash_set('warning', 'Silakan login sebagai kandidat terlebih dahulu.');
        redirect('candidate/login.php');
    }
    return $cand;
}

function register_candidate_account(PDO $pdo, array $data): array
{
    $fullName = trim($data['full_name'] ?? '');
    $email = strtolower(trim($data['email'] ?? ''));
    $phone = trim($data['phone'] ?? '');
    $password = $data['password'] ?? '';
    $passwordConfirm = $data['password_confirm'] ?? '';
    $privacyAgreed = !empty($data['privacy_agreed']);

    if ($fullName === '' || mb_strlen($fullName) < 3) {
        return ['ok' => false, 'error' => 'Nama lengkap minimal 3 karakter.'];
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Format email tidak valid.'];
    }
    if (!preg_match('/^[0-9+\-\s]{8,20}$/', $phone)) {
        return ['ok' => false, 'error' => 'Nomor telepon tidak valid (8–20 digit).'];
    }
    if (strlen($password) < 8) {
        return ['ok' => false, 'error' => 'Password minimal 8 karakter.'];
    }
    if ($password !== $passwordConfirm) {
        return ['ok' => false, 'error' => 'Konfirmasi password tidak cocok.'];
    }
    if (!$privacyAgreed) {
        return ['ok' => false, 'error' => 'Anda wajib menyetujui kebijakan privasi dan penggunaan data.'];
    }

    // Check unique email
    $chk = $pdo->prepare('SELECT id FROM candidate_accounts WHERE email = ? LIMIT 1');
    $chk->execute([$email]);
    if ($chk->fetchColumn()) {
        return ['ok' => false, 'error' => 'Email sudah terdaftar. Silakan login menggunakan akun Anda.'];
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);
    $rawToken = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $rawToken);

    $stmt = $pdo->prepare(
        'INSERT INTO candidate_accounts (full_name, email, phone, password_hash, privacy_agreed_at, email_verified_at, verification_token, verification_expires_at, is_active)
         VALUES (?, ?, ?, ?, NOW(), NULL, ?, DATE_ADD(NOW(), INTERVAL 24 HOUR), 1)'
    );
    $stmt->execute([$fullName, $email, $phone, $hash, $tokenHash]);
    $newId = (int) $pdo->lastInsertId();

    log_activity($pdo, 'candidate', $newId, 'CANDIDATE_REGISTER', 'candidate_auth', "Registrasi akun kandidat baru ({$email}).");

    $mailRes = send_candidate_verification_email($email, $fullName, $rawToken);

    return [
        'ok'              => true,
        'id'              => $newId,
        'mail_sent'       => $mailRes['ok'],
        'smtp_configured' => $mailRes['configured'],
        'mail_error'      => $mailRes['error'],
    ];
}

function verify_candidate_email_token(PDO $pdo, string $rawToken): array
{
    $rawToken = trim($rawToken);
    if ($rawToken === '' || !ctype_xdigit($rawToken)) {
        return ['ok' => false, 'error' => 'Token verifikasi tidak valid.'];
    }

    $tokenHash = hash('sha256', $rawToken);
    $stmt = $pdo->prepare(
        'SELECT id, full_name, email, email_verified_at, verification_expires_at
         FROM candidate_accounts
         WHERE verification_token = ? LIMIT 1'
    );
    $stmt->execute([$tokenHash]);
    $acc = $stmt->fetch();

    if (!$acc) {
        return ['ok' => false, 'error' => 'Token verifikasi tidak ditemukan atau sudah pernah digunakan.'];
    }
    if (!empty($acc['email_verified_at'])) {
        return ['ok' => false, 'error' => 'Email akun ini sudah terverifikasi sebelumnya.'];
    }
    if (!empty($acc['verification_expires_at']) && strtotime($acc['verification_expires_at']) < time()) {
        return ['ok' => false, 'error' => 'Token verifikasi telah kedaluwarsa. Silakan minta tautan verifikasi baru.'];
    }

    $pdo->prepare(
        'UPDATE candidate_accounts
         SET email_verified_at = NOW(), verification_token = NULL, verification_expires_at = NULL
         WHERE id = ?'
    )->execute([$acc['id']]);

    log_activity($pdo, 'candidate', (int) $acc['id'], 'VERIFY_EMAIL', 'candidate_auth', "Email kandidat terverifikasi ({$acc['email']}).");

    return ['ok' => true, 'email' => $acc['email'], 'full_name' => $acc['full_name']];
}

function resend_candidate_verification(PDO $pdo, int $accountId): array
{
    $stmt = $pdo->prepare('SELECT id, full_name, email, email_verified_at FROM candidate_accounts WHERE id = ? LIMIT 1');
    $stmt->execute([$accountId]);
    $acc = $stmt->fetch();
    if (!$acc) {
        return ['ok' => false, 'error' => 'Akun tidak ditemukan.'];
    }
    if (!empty($acc['email_verified_at'])) {
        return ['ok' => false, 'error' => 'Email Anda sudah terverifikasi.'];
    }

    $rawToken = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $rawToken);
    $pdo->prepare(
        'UPDATE candidate_accounts SET verification_token = ?, verification_expires_at = DATE_ADD(NOW(), INTERVAL 24 HOUR) WHERE id = ?'
    )->execute([$tokenHash, $accountId]);

    return send_candidate_verification_email($acc['email'], $acc['full_name'], $rawToken);
}

function attempt_candidate_login(PDO $pdo, string $email, string $password): array
{
    $email = strtolower(trim($email));
    if ($email === '' || $password === '') {
        return ['ok' => false, 'error' => 'Email dan password wajib diisi.'];
    }

    $stmt = $pdo->prepare('SELECT * FROM candidate_accounts WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $acc = $stmt->fetch();

    if (!$acc) {
        return ['ok' => false, 'error' => 'Email atau password salah.'];
    }
    if ((int) $acc['is_active'] !== 1) {
        return ['ok' => false, 'error' => 'Akun kandidat tidak aktif.'];
    }
    if (!empty($acc['locked_until']) && strtotime($acc['locked_until']) > time()) {
        $waitMin = (int) ceil((strtotime($acc['locked_until']) - time()) / 60);
        return ['ok' => false, 'error' => "Terlalu banyak percobaan login gagal. Coba lagi dalam {$waitMin} menit."];
    }

    if (!password_verify($password, $acc['password_hash'])) {
        $attempts = (int) $acc['failed_login_attempts'] + 1;
        $lockedUntil = null;
        if ($attempts >= MAX_LOGIN_ATTEMPTS) {
            $lockedUntil = date('Y-m-d H:i:s', time() + (LOGIN_LOCKOUT_MINUTES * 60));
        }
        $pdo->prepare('UPDATE candidate_accounts SET failed_login_attempts = ?, locked_until = ? WHERE id = ?')
            ->execute([$attempts, $lockedUntil, $acc['id']]);
        return ['ok' => false, 'error' => 'Email atau password salah.'];
    }

    $pdo->prepare('UPDATE candidate_accounts SET failed_login_attempts = 0, locked_until = NULL, last_login_at = NOW() WHERE id = ?')
        ->execute([$acc['id']]);

    start_secure_session();
    session_regenerate_id(true);

    $_SESSION['candidate_auth'] = [
        'id'             => (int) $acc['id'],
        'full_name'      => $acc['full_name'],
        'email'          => $acc['email'],
        'phone'          => $acc['phone'],
        'email_verified' => !empty($acc['email_verified_at']),
        'last_activity'  => time(),
    ];

    log_activity($pdo, 'candidate', (int) $acc['id'], 'CANDIDATE_LOGIN', 'candidate_auth', "Login kandidat ({$acc['email']}).");

    return ['ok' => true, 'candidate' => $_SESSION['candidate_auth']];
}

function candidate_logout(PDO $pdo): void
{
    start_secure_session();
    $cand = $_SESSION['candidate_auth'] ?? null;
    if ($cand && !empty($cand['id'])) {
        log_activity($pdo, 'candidate', (int) $cand['id'], 'CANDIDATE_LOGOUT', 'candidate_auth', "Logout kandidat ({$cand['email']}).");
    }
    unset($_SESSION['candidate_auth']);
    session_regenerate_id(true);
}
