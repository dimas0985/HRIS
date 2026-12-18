<?php
/**
 * Paycloud HRIS — Account Management (Super Admin HRD Only)
 */

require_once dirname(__DIR__, 2) . '/includes/middleware/role_guard.php';
$currentUser = guard_super_admin();
$pdo = get_pdo();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        flash_set('error', 'Token keamanan tidak valid.');
        redirect('modules/accounts/index.php');
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'create_account') {
        $fullName = trim($_POST['full_name'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $role = $_POST['role'] ?? 'staff_hrd';
        $password = $_POST['password'] ?? '';

        if (!in_array($role, ['staff_hrd', 'finance', 'super_admin'], true)) {
            flash_set('error', 'Role tidak valid.');
        } elseif ($fullName === '' || !preg_match('/^[a-zA-Z0-9._-]{4,40}$/', $username) || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8) {
            flash_set('error', 'Pastikan nama, username (4-40 karakter), email valid, dan password minimal 8 karakter.');
        } else {
            $dup = $pdo->prepare('SELECT id FROM users WHERE username = ? OR email = ? LIMIT 1');
            $dup->execute([$username, $email]);
            if ($dup->fetchColumn()) {
                flash_set('error', 'Username atau email sudah digunakan.');
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $pdo->prepare(
                    'INSERT INTO users (username, full_name, email, password_hash, role, is_active) VALUES (?, ?, ?, ?, ?, 1)'
                )->execute([$username, $fullName, $email, $hash, $role]);
                log_activity($pdo, 'internal', $currentUser['id'], 'CREATE_ACCOUNT', 'accounts', "Membuat akun internal {$username} ({$role}).");
                flash_set('success', "Akun {$username} (" . role_label($role) . ") berhasil dibuat.");
            }
        }
        redirect('modules/accounts/index.php');
    }

    if ($action === 'toggle_status') {
        $targetId = (int) ($_POST['user_id'] ?? 0);
        if ($targetId === (int) $currentUser['id']) {
            flash_set('error', 'Anda tidak dapat menonaktifkan akun Anda sendiri.');
        } else {
            $stmt = $pdo->prepare('SELECT id, username, is_active FROM users WHERE id = ? LIMIT 1');
            $stmt->execute([$targetId]);
            $target = $stmt->fetch();
            if ($target) {
                $newState = ((int) $target['is_active'] === 1) ? 0 : 1;
                $pdo->prepare('UPDATE users SET is_active = ? WHERE id = ?')->execute([$newState, $targetId]);
                $stateLabel = $newState ? 'mengaktifkan' : 'menonaktifkan';
                log_activity($pdo, 'internal', $currentUser['id'], 'TOGGLE_ACCOUNT', 'accounts', "Berhasil {$stateLabel} akun {$target['username']}.");
                flash_set('success', "Akun {$target['username']} berhasil " . ($newState ? 'diaktifkan' : 'dinonaktifkan') . '.');
            }
        }
        redirect('modules/accounts/index.php');
    }

    if ($action === 'update_role') {
        $targetId = (int) ($_POST['user_id'] ?? 0);
        $newRole = $_POST['role'] ?? '';
        if ($targetId === (int) $currentUser['id']) {
            flash_set('error', 'Tidak dapat mengubah role akun sendiri.');
        } elseif (!in_array($newRole, ['super_admin', 'staff_hrd', 'finance'], true)) {
            flash_set('error', 'Role tidak valid.');
        } else {
            $pdo->prepare('UPDATE users SET role = ? WHERE id = ?')->execute([$newRole, $targetId]);
            log_activity($pdo, 'internal', $currentUser['id'], 'UPDATE_ROLE', 'accounts', "Mengubah role user ID {$targetId} menjadi {$newRole}.");
            flash_set('success', 'Role akun berhasil diperbarui.');
        }
        redirect('modules/accounts/index.php');
    }

    if ($action === 'reset_password') {
        $targetId = (int) ($_POST['user_id'] ?? 0);
        $newPass = $_POST['new_password'] ?? '';
        if (strlen($newPass) < 8) {
            flash_set('error', 'Password baru minimal 8 karakter.');
        } else {
            $hash = password_hash($newPass, PASSWORD_DEFAULT);
            $pdo->prepare('UPDATE users SET password_hash = ?, failed_login_attempts = 0, locked_until = NULL WHERE id = ?')
                ->execute([$hash, $targetId]);
            log_activity($pdo, 'internal', $currentUser['id'], 'RESET_PASSWORD', 'accounts', "Mereset password akun internal ID {$targetId}.");
            flash_set('success', 'Password akun berhasil direset.');
        }
        redirect('modules/accounts/index.php');
    }
}

$users = $pdo->query('SELECT id, username, full_name, email, role, is_active, last_login_at, created_at FROM users ORDER BY id ASC')->fetchAll();

$pageTitle = 'Account Management';
$activeMenu = 'accounts';
include dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
    <!-- Create Internal Account -->
    <div class="lg:col-span-4 bg-white rounded-2xl border border-pink-100 shadow-sm p-6 space-y-4 self-start">
        <div>
            <h2 class="text-base font-extrabold text-[#1E294B]">Buat Akun Internal Baru</h2>
            <p class="text-xs text-slate-500 mt-0.5">Tambahkan akun Staff HRD atau Finance. Tidak ada registrasi publik untuk akun internal.</p>
        </div>

        <form method="POST" class="space-y-3.5 text-xs sm:text-sm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create_account">
            <div>
                <label class="block font-bold text-slate-700 mb-1">Nama Lengkap *</label>
                <input type="text" name="full_name" required class="w-full px-3.5 py-2 rounded-xl border border-pink-200 focus:outline-none focus:ring-2 focus:ring-pink-400">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Username *</label>
                <input type="text" name="username" required pattern="[a-zA-Z0-9._-]{4,40}" placeholder="staff.hrd"
                       class="w-full px-3.5 py-2 rounded-xl border border-pink-200 focus:outline-none focus:ring-2 focus:ring-pink-400">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Email *</label>
                <input type="email" name="email" required placeholder="staff@paycloud.id"
                       class="w-full px-3.5 py-2 rounded-xl border border-pink-200 focus:outline-none focus:ring-2 focus:ring-pink-400">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Role *</label>
                <select name="role" class="w-full px-3.5 py-2 rounded-xl border border-pink-200 bg-white font-semibold focus:outline-none focus:ring-2 focus:ring-pink-400">
                    <option value="staff_hrd">Staff HRD</option>
                    <option value="finance">Finance</option>
                    <option value="super_admin">Super Admin HRD</option>
                </select>
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Password Awal (min. 8 karakter) *</label>
                <input type="password" name="password" required minlength="8" placeholder="••••••••"
                       class="w-full px-3.5 py-2 rounded-xl border border-pink-200 focus:outline-none focus:ring-2 focus:ring-pink-400">
            </div>
            <button type="submit" class="w-full py-2.5 rounded-xl bg-[#1E294B] hover:bg-slate-800 text-white font-bold shadow-sm transition">
                <i class="fa-solid fa-user-plus mr-1.5"></i> Simpan Akun
            </button>
        </form>
    </div>

    <!-- List Accounts -->
    <div class="lg:col-span-8 bg-white rounded-2xl border border-pink-100 shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-pink-100 flex items-center justify-between">
            <h2 class="text-base font-extrabold text-[#1E294B]">Daftar Akun Internal (<?= count($users) ?>)</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs sm:text-sm">
                <thead>
                    <tr class="bg-pink-50/60 border-b border-pink-100 text-[11px] font-bold text-slate-500 uppercase">
                        <th class="py-3 px-4">Pengguna</th>
                        <th class="py-3 px-4">Role</th>
                        <th class="py-3 px-4">Status</th>
                        <th class="py-3 px-4">Login Terakhir</th>
                        <th class="py-3 px-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-pink-50">
                    <?php foreach ($users as $u): ?>
                        <tr class="hover:bg-pink-50/30">
                            <td class="py-3 px-4">
                                <p class="font-bold text-[#1E294B]"><?= e($u['full_name']) ?></p>
                                <p class="text-xs text-slate-500">@<?= e($u['username']) ?> • <?= e($u['email']) ?></p>
                            </td>
                            <td class="py-3 px-4">
                                <?php if ((int) $u['id'] !== (int) $currentUser['id']): ?>
                                    <form method="POST" class="inline-flex items-center gap-1">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="update_role">
                                        <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                        <select name="role" onchange="this.form.submit()" class="text-xs font-semibold px-2.5 py-1 rounded-lg border border-pink-200 bg-white">
                                            <option value="super_admin" <?= $u['role'] === 'super_admin' ? 'selected' : '' ?>>Super Admin HRD</option>
                                            <option value="staff_hrd" <?= $u['role'] === 'staff_hrd' ? 'selected' : '' ?>>Staff HRD</option>
                                            <option value="finance" <?= $u['role'] === 'finance' ? 'selected' : '' ?>>Finance</option>
                                        </select>
                                    </form>
                                <?php else: ?>
                                    <span class="px-2.5 py-1 rounded-full bg-purple-100 text-purple-800 text-xs font-bold"><?= e(role_label($u['role'])) ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="py-3 px-4">
                                <?php if ((int) $u['is_active'] === 1): ?>
                                    <span class="px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-800 text-xs font-bold">Aktif</span>
                                <?php else: ?>
                                    <span class="px-2.5 py-1 rounded-full bg-rose-100 text-rose-700 text-xs font-bold">Nonaktif</span>
                                <?php endif; ?>
                            </td>
                            <td class="py-3 px-4 text-xs text-slate-500">
                                <?= $u['last_login_at'] ? e(date('d/m/Y H:i', strtotime($u['last_login_at']))) : 'Belum pernah' ?>
                            </td>
                            <td class="py-3 px-4 text-right space-x-1.5 whitespace-nowrap">
                                <?php if ((int) $u['id'] !== (int) $currentUser['id']): ?>
                                    <form method="POST" class="inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="toggle_status">
                                        <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                        <button type="submit" class="px-2.5 py-1 rounded-lg text-xs font-bold border <?= (int) $u['is_active'] === 1 ? 'bg-rose-50 text-rose-700 border-rose-200' : 'bg-emerald-50 text-emerald-700 border-emerald-200' ?>">
                                            <?= (int) $u['is_active'] === 1 ? 'Nonaktifkan' : 'Aktifkan' ?>
                                        </button>
                                    </form>
                                <?php endif; ?>
                                <button type="button" onclick="openResetModal(<?= (int) $u['id'] ?>, '<?= e($u['username']) ?>')"
                                        class="px-2.5 py-1 rounded-lg text-xs font-bold bg-purple-50 text-purple-700 border border-purple-200 hover:bg-purple-100">
                                    Reset Password
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Reset Password Modal -->
<div id="resetModal" class="fixed inset-0 bg-[#1E294B]/50 z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-3xl max-w-sm w-full p-6 space-y-4 shadow-xl border border-pink-100">
        <h3 class="text-base font-extrabold text-[#1E294B]">Reset Password: <span id="resetTargetName" class="text-pink-600"></span></h3>
        <form method="POST" class="space-y-3 text-xs sm:text-sm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="reset_password">
            <input type="hidden" name="user_id" id="resetUserId">
            <div>
                <label class="block font-bold text-slate-700 mb-1">Password Baru (min. 8 karakter)</label>
                <input type="password" name="new_password" required minlength="8" class="w-full px-3.5 py-2 rounded-xl border border-pink-200">
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="document.getElementById('resetModal').classList.add('hidden')" class="px-4 py-2 rounded-xl text-slate-600 hover:bg-slate-100 font-semibold">Batal</button>
                <button type="submit" class="px-4 py-2 rounded-xl bg-[#1E294B] text-white font-bold">Simpan Password</button>
            </div>
        </form>
    </div>
</div>

<script>
function openResetModal(id, username) {
    document.getElementById('resetUserId').value = id;
    document.getElementById('resetTargetName').textContent = '@' + username;
    document.getElementById('resetModal').classList.remove('hidden');
}
</script>

<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
