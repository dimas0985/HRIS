<?php
/**
 * Paycloud HRIS — Internal Authentication (Super Admin HRD, Staff HRD, Finance)
 * Uses isolated session namespace $_SESSION['internal_auth'].
 */

require_once __DIR__ . '/functions.php';

function internal_user(): ?array
{
    start_secure_session();
    if (empty($_SESSION['internal_auth']['id'])) {
        return null;
    }
    $lastActivity = $_SESSION['internal_auth']['last_activity'] ?? 0;
    if ((time() - $lastActivity) > SESSION_TIMEOUT_SECONDS) {
        unset($_SESSION['internal_auth']);
        flash_set('warning', 'Sesi Anda telah berakhir karena tidak ada aktivitas. Silakan login kembali.');
        return null;
    }
    $_SESSION['internal_auth']['last_activity'] = time();
    return $_SESSION['internal_auth'];
}

function require_internal_login(): array
{
    $user = internal_user();
    if (!$user) {
        flash_set('warning', 'Silakan login terlebih dahulu untuk mengakses halaman internal.');
        redirect('login.php');
    }
    return $user;
}

function require_role(array $allowedRoles): array
{
    $user = require_internal_login();
    if (!in_array($user['role'], $allowedRoles, true)) {
        http_response_code(403);
        echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><title>403 Akses Ditolak</title>'
            . '<script src="https://cdn.tailwindcss.com"></script></head>'
            . '<body class="min-h-screen bg-pink-50 flex items-center justify-center p-6 font-sans">'
            . '<div class="bg-white rounded-3xl shadow-lg border border-pink-100 p-8 max-w-md text-center space-y-4">'
            . '<div class="w-14 h-14 mx-auto rounded-2xl bg-rose-100 text-rose-600 flex items-center justify-center text-2xl font-bold">!</div>'
            . '<h1 class="text-xl font-bold text-[#1E294B]">Akses Ditolak (403)</h1>'
            . '<p class="text-sm text-slate-600">Role akun Anda tidak memiliki izin untuk membuka halaman ini.</p>'
            . '<a href="' . e(BASE_URL) . '/index.php" class="inline-block px-5 py-2.5 rounded-xl bg-[#1E294B] text-white text-sm font-bold">Kembali ke Dashboard</a>'
            . '</div></body></html>';
        exit;
    }
    return $user;
}

function attempt_internal_login(PDO $pdo, string $identifier, string $password): array
{
    $identifier = trim($identifier);
    if ($identifier === '' || $password === '') {
        return ['ok' => false, 'error' => 'Email/username dan password wajib diisi.'];
    }

    $stmt = $pdo->prepare(
        'SELECT * FROM users WHERE (email = :email OR username = :username) LIMIT 1'
    );
    $stmt->execute([
        ':email'    => $identifier,
        ':username' => $identifier,
    ]);
    $user = $stmt->fetch();

    if (!$user) {
        return ['ok' => false, 'error' => 'Email/username atau password salah.'];
    }

    if ((int) $user['is_active'] !== 1) {
        return ['ok' => false, 'error' => 'Akun Anda sedang dinonaktifkan. Hubungi Super Admin HRD.'];
    }

    if (!empty($user['locked_until']) && strtotime($user['locked_until']) > time()) {
        $waitMin = (int) ceil((strtotime($user['locked_until']) - time()) / 60);
        return ['ok' => false, 'error' => "Terlalu banyak percobaan login gagal. Coba lagi dalam {$waitMin} menit."];
    }

    if (!password_verify($password, $user['password_hash'])) {
        $attempts = (int) $user['failed_login_attempts'] + 1;
        $lockedUntil = null;
        if ($attempts >= MAX_LOGIN_ATTEMPTS) {
            $lockedUntil = date('Y-m-d H:i:s', time() + (LOGIN_LOCKOUT_MINUTES * 60));
        }
        $pdo->prepare('UPDATE users SET failed_login_attempts = ?, locked_until = ? WHERE id = ?')
            ->execute([$attempts, $lockedUntil, $user['id']]);
        return ['ok' => false, 'error' => 'Email/username atau password salah.'];
    }

    // Success: reset failed attempts & regenerate session ID
    $pdo->prepare('UPDATE users SET failed_login_attempts = 0, locked_until = NULL, last_login_at = NOW() WHERE id = ?')
        ->execute([$user['id']]);

    start_secure_session();
    session_regenerate_id(true);

    $_SESSION['internal_auth'] = [
        'id'            => (int) $user['id'],
        'username'      => $user['username'],
        'full_name'     => $user['full_name'],
        'email'         => $user['email'],
        'role'          => $user['role'],
        'last_activity' => time(),
    ];

    log_activity($pdo, 'internal', (int) $user['id'], 'LOGIN', 'auth', "Login internal berhasil ({$user['username']} / {$user['role']}).");

    return ['ok' => true, 'user' => $_SESSION['internal_auth']];
}

function internal_logout(PDO $pdo): void
{
    start_secure_session();
    $user = $_SESSION['internal_auth'] ?? null;
    if ($user && !empty($user['id'])) {
        log_activity($pdo, 'internal', (int) $user['id'], 'LOGOUT', 'auth', "Logout internal ({$user['username']}).");
    }
    unset($_SESSION['internal_auth']);
    session_regenerate_id(true);
}

function role_label(string $role): string
{
    return match ($role) {
        'super_admin' => 'Super Admin HRD',
        'staff_hrd'   => 'Staff HRD',
        'finance'     => 'Finance',
        default       => ucfirst($role),
    };
}
