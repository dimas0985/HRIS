<?php
/**
 * Paycloud HRIS — Activity Logs Module (Super Admin HRD Only)
 */

require_once dirname(__DIR__, 2) . '/includes/middleware/role_guard.php';
$currentUser = guard_super_admin();
$pdo = get_pdo();

$moduleFilter = trim($_GET['module'] ?? 'ALL');
$q = trim($_GET['q'] ?? '');

$sql = 'SELECT l.*, u.username, u.full_name
        FROM activity_logs l
        LEFT JOIN users u ON u.id = l.user_id
        WHERE 1=1';
$params = [];

if ($moduleFilter !== 'ALL' && $moduleFilter !== '') {
    $sql .= ' AND l.module = ?';
    $params[] = $moduleFilter;
}
if ($q !== '') {
    $sql .= ' AND (l.description LIKE ? OR l.action_type LIKE ? OR u.username LIKE ?)';
    $like = '%' . $q . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
$sql .= ' ORDER BY l.id DESC LIMIT 200';

$st = $pdo->prepare($sql);
$st->execute($params);
$logs = $st->fetchAll();

$modulesList = $pdo->query('SELECT DISTINCT module FROM activity_logs ORDER BY module ASC')->fetchAll(PDO::FETCH_COLUMN);

$pageTitle = 'Activity Logs';
$activeMenu = 'activity_logs';
include dirname(__DIR__, 2) . '/includes/header.php';
?>

<form method="GET" class="bg-white rounded-2xl border border-pink-100 shadow-sm p-4 grid grid-cols-1 sm:grid-cols-4 gap-3 text-xs">
    <input type="text" name="q" value="<?= e($q) ?>" placeholder="Cari aktivitas atau username..." class="sm:col-span-2 px-3.5 py-2 rounded-xl border border-pink-200">
    <select name="module" class="px-3 py-2 rounded-xl border border-pink-200 bg-white font-semibold">
        <option value="ALL">Semua Modul</option>
        <?php foreach ($modulesList as $m): ?>
            <option value="<?= e($m) ?>" <?= $moduleFilter === $m ? 'selected' : '' ?>><?= e($m) ?></option>
        <?php endforeach; ?>
    </select>
    <div class="flex gap-2">
        <button type="submit" class="flex-1 py-2 rounded-xl bg-[#1E294B] text-white font-bold">Filter</button>
        <a href="<?= e(BASE_URL) ?>/modules/activity_logs/index.php" class="px-3 py-2 rounded-xl bg-slate-100 text-slate-600 font-semibold">Reset</a>
    </div>
</form>

<div class="bg-white rounded-2xl border border-pink-100 shadow-sm overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse text-xs">
            <thead>
                <tr class="bg-pink-50/60 border-b border-pink-100 font-bold text-slate-500 uppercase">
                    <th class="py-3 px-4">Waktu</th>
                    <th class="py-3 px-4">Aktor</th>
                    <th class="py-3 px-4">Modul & Aksi</th>
                    <th class="py-3 px-4">Deskripsi</th>
                    <th class="py-3 px-4">IP</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-pink-50">
                <?php foreach ($logs as $l): ?>
                    <tr class="hover:bg-pink-50/30">
                        <td class="py-2.5 px-4 text-slate-500 whitespace-nowrap"><?= e(date('d/m/Y H:i:s', strtotime($l['created_at']))) ?></td>
                        <td class="py-2.5 px-4 font-bold text-[#1E294B]">
                            <?= $l['full_name'] ? e($l['full_name']) . ' (@' . e($l['username']) . ')' : e(ucfirst($l['actor_type']) . ' #' . ($l['actor_id'] ?? '-')) ?>
                        </td>
                        <td class="py-2.5 px-4">
                            <span class="px-2 py-0.5 rounded bg-purple-50 text-purple-700 font-bold"><?= e($l['module']) ?></span>
                            <span class="ml-1 text-slate-600 font-semibold"><?= e($l['action_type']) ?></span>
                        </td>
                        <td class="py-2.5 px-4 text-slate-700"><?= e($l['description']) ?></td>
                        <td class="py-2.5 px-4 text-slate-400"><?= e($l['ip_address']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
