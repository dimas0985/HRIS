<?php
/**
 * Paycloud HRIS — Offboarding & Exit Clearance Module (HRD)
 */

require_once dirname(__DIR__, 2) . '/includes/middleware/role_guard.php';
$currentUser = guard_hrd();
$pdo = get_pdo();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        flash_set('error', 'Token keamanan tidak valid.');
        redirect('modules/offboarding/index.php');
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'create_offboarding') {
        $empId = (int) ($_POST['employee_id'] ?? 0);
        $exitDate = $_POST['exit_date'] ?: date('Y-m-d');
        $reason = trim($_POST['exit_reason'] ?? '');
        $pic = trim($_POST['handover_pic'] ?? '');
        $notes = trim($_POST['handover_notes'] ?? '');

        if ($empId > 0 && $reason !== '') {
            $pdo->beginTransaction();
            $pdo->prepare(
                "INSERT INTO offboarding_records (employee_id, exit_date, exit_reason, handover_pic, handover_notes, status, created_by)
                 VALUES (?, ?, ?, ?, ?, 'In Progress', ?)"
            )->execute([$empId, $exitDate, $reason, $pic, $notes, $currentUser['id']]);
            $offId = (int) $pdo->lastInsertId();

            $tIns = $pdo->prepare('INSERT INTO offboarding_tasks (offboarding_id, task_type, task_title, is_done) VALUES (?, ?, ?, 0)');
            $tIns->execute([$offId, 'asset_return', 'Pengembalian Laptop, ID Card & Aset Perusahaan']);
            $tIns->execute([$offId, 'asset_return', 'Pencabutan Akses Email & Sistem Internal (IT Clearance)']);
            $tIns->execute([$offId, 'administration', 'Serah Terima Pekerjaan (Handover) ke PIC']);
            $tIns->execute([$offId, 'administration', 'Exit Interview, Final Payroll & Penerbitan Paklaring']);

            $pdo->prepare("UPDATE employees SET employment_status = 'Offboarding' WHERE id = ?")->execute([$empId]);
            $pdo->commit();

            log_activity($pdo, 'internal', $currentUser['id'], 'CREATE_OFFBOARDING', 'offboarding', "Membuat proses offboarding untuk employee ID {$empId}.");
            flash_set('success', 'Proses offboarding berhasil dibuat.');
        }
        redirect('modules/offboarding/index.php');
    }

    if ($action === 'toggle_task') {
        $taskId = (int) ($_POST['task_id'] ?? 0);
        $st = $pdo->prepare('SELECT id, offboarding_id, is_done FROM offboarding_tasks WHERE id = ? LIMIT 1');
        $st->execute([$taskId]);
        $t = $st->fetch();
        if ($t) {
            $newDone = ((int) $t['is_done'] === 1) ? 0 : 1;
            $pdo->prepare('UPDATE offboarding_tasks SET is_done = ?, completed_at = ? WHERE id = ?')
                ->execute([$newDone, $newDone ? date('Y-m-d H:i:s') : null, $taskId]);
        }
        redirect('modules/offboarding/index.php');
    }

    if ($action === 'mark_cleared') {
        $offId = (int) ($_POST['offboarding_id'] ?? 0);
        $st = $pdo->prepare('SELECT employee_id FROM offboarding_records WHERE id = ? LIMIT 1');
        $st->execute([$offId]);
        $empId = (int) $st->fetchColumn();
        if ($empId > 0) {
            $pdo->beginTransaction();
            $pdo->prepare("UPDATE offboarding_records SET status = 'Cleared' WHERE id = ?")->execute([$offId]);
            $pdo->prepare("UPDATE employees SET employment_status = 'Resigned' WHERE id = ?")->execute([$empId]);
            $pdo->commit();
            log_activity($pdo, 'internal', $currentUser['id'], 'CLEAR_OFFBOARDING', 'offboarding', "Menyelesaikan Exit Clearance offboarding ID {$offId}.");
            flash_set('success', 'Offboarding selesai (Cleared) dan status karyawan menjadi Resigned.');
        }
        redirect('modules/offboarding/index.php');
    }
}

$records = $pdo->query(
    'SELECT o.*, e.employee_code, e.full_name, e.department, e.position
     FROM offboarding_records o
     INNER JOIN employees e ON e.id = o.employee_id
     ORDER BY o.created_at DESC'
)->fetchAll();

$tasksByOff = [];
foreach ($pdo->query('SELECT * FROM offboarding_tasks ORDER BY id ASC')->fetchAll() as $tk) {
    $tasksByOff[(int) $tk['offboarding_id']][] = $tk;
}

$activeEmployees = $pdo->query("SELECT id, employee_code, full_name, department FROM employees WHERE employment_status IN ('Active', 'Probation') ORDER BY full_name ASC")->fetchAll();

$pageTitle = 'Offboarding Karyawan';
$activeMenu = 'offboarding';
include dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
    <div class="lg:col-span-4 bg-white rounded-2xl border border-pink-100 shadow-sm p-6 space-y-4 self-start">
        <h2 class="text-base font-extrabold text-[#1E294B]">Catat Proses Offboarding</h2>
        <?php if (empty($activeEmployees)): ?>
            <p class="text-xs text-slate-500">Tidak ada karyawan aktif yang dapat diproses offboarding.</p>
        <?php else: ?>
            <form method="POST" class="space-y-3 text-xs sm:text-sm">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create_offboarding">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Karyawan *</label>
                    <select name="employee_id" required class="w-full px-3 py-2 rounded-xl border border-pink-200 bg-white">
                        <?php foreach ($activeEmployees as $ae): ?>
                            <option value="<?= (int) $ae['id'] ?>"><?= e($ae['full_name']) ?> (<?= e($ae['department']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Tanggal Keluar *</label>
                        <input type="date" name="exit_date" required value="<?= date('Y-m-d') ?>" class="w-full px-3 py-2 rounded-xl border border-pink-200">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Alasan Keluar *</label>
                        <select name="exit_reason" class="w-full px-3 py-2 rounded-xl border border-pink-200 bg-white">
                            <option value="Resign">Resign</option>
                            <option value="Kontrak Berakhir">Kontrak Berakhir</option>
                            <option value="Pensiun">Pensiun</option>
                            <option value="PHK">PHK</option>
                        </select>
                    </div>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">PIC Penerima Handover</label>
                    <input type="text" name="handover_pic" placeholder="Nama atasan / pengganti" class="w-full px-3 py-2 rounded-xl border border-pink-200">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Catatan Handover</label>
                    <textarea name="handover_notes" rows="2" class="w-full px-3 py-2 rounded-xl border border-pink-200"></textarea>
                </div>
                <button type="submit" class="w-full py-2.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-bold">Mulai Offboarding</button>
            </form>
        <?php endif; ?>
    </div>

    <div class="lg:col-span-8 space-y-4">
        <?php if (empty($records)): ?>
            <div class="bg-white rounded-2xl border border-pink-100 p-8 text-center text-xs text-slate-400">Belum ada data offboarding.</div>
        <?php else: ?>
            <?php foreach ($records as $rec): ?>
                <?php
                $tasks = $tasksByOff[(int) $rec['id']] ?? [];
                $doneCount = count(array_filter($tasks, fn($t) => (int) $t['is_done'] === 1));
                $heldAssets = $pdo->prepare("SELECT asset_code, asset_name FROM company_assets WHERE assigned_employee_id = ? AND status = 'Digunakan'");
                $heldAssets->execute([$rec['employee_id']]);
                $assetsOut = $heldAssets->fetchAll();
                ?>
                <div class="bg-white rounded-2xl border border-pink-100 shadow-sm p-6 space-y-3 text-xs">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h3 class="text-base font-extrabold text-[#1E294B]"><?= e($rec['full_name']) ?> <span class="text-xs font-normal text-slate-500">(<?= e($rec['employee_code']) ?>)</span></h3>
                            <p class="text-slate-500"><?= e($rec['exit_reason']) ?> • Keluar: <strong><?= e(format_date_id($rec['exit_date'])) ?></strong> • PIC: <?= e($rec['handover_pic'] ?: '-') ?></p>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="px-3 py-1 rounded-full font-bold <?= $rec['status'] === 'Cleared' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' ?>">
                                <?= e($rec['status']) ?> (<?= $doneCount ?>/<?= count($tasks) ?>)
                            </span>
                            <a href="<?= e(BASE_URL) ?>/modules/offboarding/clearance.php?id=<?= (int) $rec['id'] ?>" target="_blank"
                               class="px-3 py-1.5 rounded-xl bg-[#1E294B] text-white font-bold">Exit Clearance</a>
                        </div>
                    </div>

                    <?php if (!empty($assetsOut)): ?>
                        <div class="p-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 font-semibold">
                            Aset perusahaan yang masih dipegang: <?= e(implode(', ', array_map(fn($a) => $a['asset_code'] . ' ' . $a['asset_name'], $assetsOut))) ?>
                        </div>
                    <?php endif; ?>

                    <div class="space-y-1.5 pt-1">
                        <?php foreach ($tasks as $tk): ?>
                            <form method="POST" class="flex items-center gap-2">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="toggle_task">
                                <input type="hidden" name="task_id" value="<?= (int) $tk['id'] ?>">
                                <input type="checkbox" <?= (int) $tk['is_done'] === 1 ? 'checked' : '' ?> onchange="this.form.submit()" class="rounded text-rose-500 cursor-pointer">
                                <span class="<?= (int) $tk['is_done'] === 1 ? 'line-through text-slate-400' : 'text-slate-700 font-medium' ?>">
                                    [<?= $tk['task_type'] === 'asset_return' ? 'Aset' : 'Admin' ?>] <?= e($tk['task_title']) ?>
                                </span>
                            </form>
                        <?php endforeach; ?>
                    </div>

                    <?php if ($rec['status'] !== 'Cleared'): ?>
                        <form method="POST" class="pt-2 flex justify-end">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="mark_cleared">
                            <input type="hidden" name="offboarding_id" value="<?= (int) $rec['id'] ?>">
                            <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold">Selesaikan Exit Clearance</button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
