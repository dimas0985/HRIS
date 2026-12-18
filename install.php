<?php
/**
 * Paycloud HRIS — Cute Professional Edition
 * Safe System Installer & First Super Admin Setup
 */

session_start();
require_once __DIR__ . '/database/setup.php';

$lockFile = CONFIG_PATH . '/installed.lock';
$isLocked = file_exists($lockFile);

// Also check DB directly in case lock file was removed
$superAdminExists = false;
$dbStatus = ['ok' => false, 'message' => 'Belum diperiksa'];
try {
    $serverPdo = get_server_pdo();
    $dbStatus = ['ok' => true, 'message' => 'Koneksi server MySQL/MariaDB berhasil'];

    $cfg = get_db_config();
    $stmt = $serverPdo->prepare('SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = ?');
    $stmt->execute([$cfg['dbname']]);
    if ($stmt->fetchColumn()) {
        $pdo = get_pdo();
        $tblCheck = $pdo->query("SHOW TABLES LIKE 'users'")->fetchColumn();
        if ($tblCheck) {
            $superAdminExists = ((int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'super_admin'")->fetchColumn()) > 0;
        }
    }
} catch (Throwable $e) {
    $dbStatus = ['ok' => false, 'message' => 'Gagal terhubung ke MySQL: ' . $e->getMessage()];
}

// System requirements check
$requirements = [
    ['label' => 'PHP Versi 8.0+', 'ok' => version_compare(PHP_VERSION, '8.0.0', '>='), 'detail' => PHP_VERSION],
    ['label' => 'Ekstensi PDO MySQL', 'ok' => extension_loaded('pdo_mysql'), 'detail' => extension_loaded('pdo_mysql') ? 'Aktif' : 'Tidak Aktif'],
    ['label' => 'Ekstensi Fileinfo (Validasi MIME)', 'ok' => extension_loaded('fileinfo'), 'detail' => extension_loaded('fileinfo') ? 'Aktif' : 'Tidak Aktif'],
    ['label' => 'Ekstensi Mbstring', 'ok' => extension_loaded('mbstring'), 'detail' => extension_loaded('mbstring') ? 'Aktif' : 'Tidak Aktif'],
    ['label' => 'Ekstensi OpenSSL', 'ok' => extension_loaded('openssl'), 'detail' => extension_loaded('openssl') ? 'Aktif' : 'Tidak Aktif'],
    ['label' => 'Folder uploads/ Writable', 'ok' => is_dir(UPLOAD_PATH) && is_writable(UPLOAD_PATH), 'detail' => is_writable(UPLOAD_PATH) ? 'Writable' : 'Tidak Writable'],
    ['label' => 'Folder config/ Writable', 'ok' => is_dir(CONFIG_PATH) && is_writable(CONFIG_PATH), 'detail' => is_writable(CONFIG_PATH) ? 'Writable' : 'Tidak Writable'],
];
$allReqOk = !in_array(false, array_column($requirements, 'ok'), true) && $dbStatus['ok'];

if (empty($_SESSION['install_csrf'])) {
    $_SESSION['install_csrf'] = bin2hex(random_bytes(32));
}

$errors = [];
$successMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$isLocked && !$superAdminExists) {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['install_csrf'], $csrf)) {
        $errors[] = 'Token keamanan (CSRF) tidak valid. Muat ulang halaman dan coba lagi.';
    }

    $fullName = trim($_POST['full_name'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $passwordConfirm = $_POST['password_confirm'] ?? '';

    if ($fullName === '' || mb_strlen($fullName) < 3) {
        $errors[] = 'Nama lengkap Super Admin minimal 3 karakter.';
    }
    if (!preg_match('/^[a-zA-Z0-9._-]{4,40}$/', $username)) {
        $errors[] = 'Username harus 4–40 karakter (huruf, angka, titik, underscore, atau strip).';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Format email tidak valid.';
    }
    if (strlen($password) < 8) {
        $errors[] = 'Password minimal 8 karakter.';
    }
    if ($password !== $passwordConfirm) {
        $errors[] = 'Konfirmasi password tidak cocok.';
    }
    if (!$allReqOk) {
        $errors[] = 'Pastikan seluruh kebutuhan sistem dan koneksi database terpenuhi.';
    }

    if (empty($errors)) {
        try {
            $setupInfo = run_database_setup();
            $pdo = get_pdo();

            $pdo->beginTransaction();

            // Double-check inside transaction that no super_admin exists
            $existsCount = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'super_admin'")->fetchColumn();
            if ($existsCount > 0) {
                throw new RuntimeException('Akun Super Admin sudah ada. Installer tidak dapat membuat Super Admin kedua.');
            }

            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare(
                'INSERT INTO users (username, full_name, email, password_hash, role, is_active)
                 VALUES (:username, :full_name, :email, :password_hash, :role, 1)'
            );
            $stmt->execute([
                ':username'      => $username,
                ':full_name'     => $fullName,
                ':email'         => $email,
                ':password_hash' => $hash,
                ':role'          => 'super_admin',
            ]);
            $adminId = (int) $pdo->lastInsertId();

            $pdo->prepare(
                'INSERT INTO activity_logs (user_id, actor_type, actor_id, action_type, module, description, ip_address)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $adminId,
                'internal',
                $adminId,
                'SYSTEM_INSTALL',
                'installer',
                "Instalasi Paycloud HRIS selesai dan Super Admin ({$username}) dibuat.",
                $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1',
            ]);

            $pdo->commit();

            // Lock installer
            file_put_contents($lockFile, json_encode([
                'installed_at' => date('c'),
                'database'     => $setupInfo['database'],
            ], JSON_PRETTY_PRINT));

            $isLocked = true;
            $superAdminExists = true;
            $successMessage = 'Instalasi Paycloud HRIS berhasil! Database "' . htmlspecialchars($setupInfo['database']) . '" telah siap dan installer kini terkunci.';
        } catch (Throwable $e) {
            if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = 'Gagal melakukan instalasi: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Installer — Paycloud HRIS (Cute Professional Edition)</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background: linear-gradient(135deg, #FFFDF9 0%, #FDF2F8 50%, #F3E8FF 100%);
        }
    </style>
</head>
<body class="min-h-screen text-[#1E294B] flex items-center justify-center p-4 sm:p-6">
    <div class="w-full max-w-3xl bg-white/95 backdrop-blur rounded-3xl shadow-xl border border-pink-100 overflow-hidden">
        <!-- Header -->
        <div class="bg-[#1E294B] text-white px-6 py-6 sm:px-8 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-pink-500/20 text-pink-200 text-xs font-semibold mb-2">
                    <span>Paycloud HRIS • Cute Professional Edition</span>
                </div>
                <h1 class="text-xl sm:text-2xl font-extrabold tracking-tight">Installer & Setup Database</h1>
                <p class="text-xs sm:text-sm text-slate-300 mt-1">Inisialisasi database MySQL/MariaDB dan akun Super Admin HRD pertama.</p>
            </div>
            <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-pink-400 to-purple-400 flex items-center justify-center text-white font-extrabold text-lg shadow-md shrink-0">
                P
            </div>
        </div>

        <div class="p-6 sm:p-8 space-y-6">
            <?php if ($isLocked || $superAdminExists): ?>
                <div class="p-5 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-900 space-y-3">
                    <div class="flex items-center gap-2.5 font-bold text-base">
                        <span class="w-7 h-7 rounded-full bg-emerald-500 text-white flex items-center justify-center text-xs">✓</span>
                        <span><?= $successMessage !== '' ? $successMessage : 'Installer Terkunci — Sistem Sudah Terpasang' ?></span>
                    </div>
                    <p class="text-xs sm:text-sm text-emerald-800 leading-relaxed">
                        Demi keamanan, installer tidak dapat dijalankan ulang atau membuat Super Admin kedua. Silakan masuk melalui portal internal HRD atau portal kandidat.
                    </p>
                    <div class="flex flex-wrap gap-3 pt-2">
                        <a href="login.php" class="px-5 py-2.5 rounded-xl bg-[#1E294B] hover:bg-slate-800 text-white text-xs sm:text-sm font-bold shadow-sm transition">
                            Masuk Portal Internal HRD
                        </a>
                        <a href="candidate/login.php" class="px-5 py-2.5 rounded-xl bg-pink-500 hover:bg-pink-600 text-white text-xs sm:text-sm font-bold shadow-sm transition">
                            Buka Portal Kandidat
                        </a>
                    </div>
                </div>
            <?php else: ?>
                <?php if (!empty($errors)): ?>
                    <div class="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-xs sm:text-sm space-y-1">
                        <p class="font-bold">Terjadi Kesalahan:</p>
                        <ul class="list-disc list-inside space-y-0.5">
                            <?php foreach ($errors as $err): ?>
                                <li><?= htmlspecialchars($err) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <!-- System Check -->
                <div class="space-y-3">
                    <h2 class="text-sm font-bold uppercase tracking-wider text-slate-500">1. Pemeriksaan Sistem & Database</h2>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 text-xs">
                        <?php foreach ($requirements as $req): ?>
                            <div class="flex items-center justify-between px-3.5 py-2.5 rounded-xl border <?= $req['ok'] ? 'bg-emerald-50/60 border-emerald-200' : 'bg-rose-50 border-rose-200' ?>">
                                <span class="font-semibold text-slate-700"><?= htmlspecialchars($req['label']) ?></span>
                                <span class="font-bold <?= $req['ok'] ? 'text-emerald-700' : 'text-rose-700' ?>"><?= htmlspecialchars($req['detail']) ?></span>
                            </div>
                        <?php endforeach; ?>
                        <div class="sm:col-span-2 flex items-center justify-between px-3.5 py-2.5 rounded-xl border <?= $dbStatus['ok'] ? 'bg-emerald-50/60 border-emerald-200' : 'bg-rose-50 border-rose-200' ?>">
                            <span class="font-semibold text-slate-700">Koneksi Server MySQL/MariaDB</span>
                            <span class="font-bold <?= $dbStatus['ok'] ? 'text-emerald-700' : 'text-rose-700' ?>"><?= htmlspecialchars($dbStatus['message']) ?></span>
                        </div>
                    </div>
                </div>

                <!-- Super Admin Form -->
                <form method="POST" class="space-y-4 pt-2 border-t border-pink-100">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['install_csrf']) ?>">
                    <h2 class="text-sm font-bold uppercase tracking-wider text-slate-500">2. Buat Akun Super Admin HRD Pertama</h2>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs sm:text-sm">
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1.5">Nama Lengkap *</label>
                            <input type="text" name="full_name" required value="<?= htmlspecialchars($_POST['full_name'] ?? 'Super Admin HRD') ?>"
                                   class="w-full px-3.5 py-2.5 rounded-xl border border-pink-200 focus:outline-none focus:ring-2 focus:ring-pink-400 bg-white">
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1.5">Username *</label>
                            <input type="text" name="username" required value="<?= htmlspecialchars($_POST['username'] ?? 'superadmin') ?>"
                                   class="w-full px-3.5 py-2.5 rounded-xl border border-pink-200 focus:outline-none focus:ring-2 focus:ring-pink-400 bg-white">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block font-semibold text-slate-700 mb-1.5">Email Perusahaan *</label>
                            <input type="email" name="email" required value="<?= htmlspecialchars($_POST['email'] ?? 'hrd@paycloud.id') ?>"
                                   class="w-full px-3.5 py-2.5 rounded-xl border border-pink-200 focus:outline-none focus:ring-2 focus:ring-pink-400 bg-white">
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1.5">Password (min. 8 karakter) *</label>
                            <input type="password" name="password" required minlength="8" placeholder="••••••••"
                                   class="w-full px-3.5 py-2.5 rounded-xl border border-pink-200 focus:outline-none focus:ring-2 focus:ring-pink-400 bg-white">
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 mb-1.5">Konfirmasi Password *</label>
                            <input type="password" name="password_confirm" required minlength="8" placeholder="••••••••"
                                   class="w-full px-3.5 py-2.5 rounded-xl border border-pink-200 focus:outline-none focus:ring-2 focus:ring-pink-400 bg-white">
                        </div>
                    </div>

                    <div class="pt-3 flex justify-end">
                        <button type="submit" <?= $allReqOk ? '' : 'disabled' ?>
                                class="px-6 py-3 rounded-xl bg-gradient-to-r from-[#1E294B] to-[#3B2F63] hover:opacity-95 disabled:opacity-50 text-white text-sm font-bold shadow-md transition">
                            Pasang Database & Buat Super Admin
                        </button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
