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
        $exitDate = trim($_POST['exit_date'] ?? '');
        $reason = trim($_POST['exit_reason'] ?? '');
        $pic = trim($_POST['handover_pic'] ?? '');
        $notes = trim($_POST['handover_notes'] ?? '');

        $allowedReasons = ['Resign', 'Kontrak Berakhir', 'Pensiun', 'PHK'];
        $dateObject = DateTimeImmutable::createFromFormat('!Y-m-d', $exitDate);
        $dateErrors = DateTimeImmutable::getLastErrors();
        $validDate = $dateObject !== false
            && ($dateErrors === false || ($dateErrors['warning_count'] === 0 && $dateErrors['error_count'] === 0))
            && $dateObject->format('Y-m-d') === $exitDate;

        if ($empId <= 0 || !$validDate || !in_array($reason, $allowedReasons, true)) {
            flash_set('error', 'Data offboarding tidak valid. Periksa karyawan, tanggal keluar, dan alasan.');
            redirect('modules/offboarding/index.php');
        }

        try {
            $pdo->beginTransaction();

            $empStmt = $pdo->prepare(
                'SELECT id, employment_status FROM employees WHERE id = ? FOR UPDATE'
            );
            $empStmt->execute([$empId]);
            $employee = $empStmt->fetch(PDO::FETCH_ASSOC);

            if (!$employee || !in_array($employee['employment_status'], ['Active', 'Probation'], true)) {
                throw new RuntimeException('Karyawan tidak ditemukan atau statusnya tidak memenuhi syarat offboarding.');
            }

            $duplicateStmt = $pdo->prepare(
                "SELECT id FROM offboarding_records
                 WHERE employee_id = ? AND status = 'In Progress'
                 LIMIT 1 FOR UPDATE"
            );
            $duplicateStmt->execute([$empId]);

            if ($duplicateStmt->fetchColumn()) {
                throw new RuntimeException('Karyawan sudah memiliki proses offboarding yang masih berjalan.');
            }

            // Jika ada catatan resign Recorded, selaraskan tanggalnya.
            // Tidak membuat catatan resign baru karena alasan detail resign berbeda
            // dengan pilihan alasan keluar pada formulir offboarding.
            if ($reason === 'Resign') {
                $resignationStmt = $pdo->prepare(
                    "SELECT id FROM employee_resignations
                     WHERE employee_id = ? AND status = 'Recorded'
                     ORDER BY id DESC FOR UPDATE"
                );
                $resignationStmt->execute([$empId]);
                $resignationIds = $resignationStmt->fetchAll(PDO::FETCH_COLUMN);

                if (count($resignationIds) > 1) {
                    throw new RuntimeException('Terdapat lebih dari satu catatan resign aktif. Periksa riwayat resign terlebih dahulu.');
                }

                if (count($resignationIds) === 1) {
                    $syncStmt = $pdo->prepare(
                        "UPDATE employee_resignations
                         SET effective_date = ?
                         WHERE id = ? AND status = 'Recorded'"
                    );
                    $syncStmt->execute([$exitDate, $resignationIds[0]]);
                }
            }

            $insertStmt = $pdo->prepare(
                "INSERT INTO offboarding_records
                    (employee_id, exit_date, exit_reason, handover_pic, handover_notes, status, created_by)
                 VALUES (?, ?, ?, ?, ?, 'In Progress', ?)"
            );
            $insertStmt->execute([
                $empId,
                $exitDate,
                $reason,
                $pic !== '' ? $pic : null,
                $notes !== '' ? $notes : null,
                $currentUser['id']
            ]);

            $offId = (int) $pdo->lastInsertId();

            $taskStmt = $pdo->prepare(
                'INSERT INTO offboarding_tasks (offboarding_id, task_type, task_title, is_done)
                 VALUES (?, ?, ?, 0)'
            );
            $taskStmt->execute([$offId, 'asset_return', 'Pengembalian Laptop, ID Card & Aset Perusahaan']);
            $taskStmt->execute([$offId, 'asset_return', 'Pencabutan Akses Email & Sistem Internal (IT Clearance)']);
            $taskStmt->execute([$offId, 'administration', 'Serah Terima Pekerjaan (Handover) ke PIC']);
            $taskStmt->execute([$offId, 'administration', 'Exit Interview, Final Payroll & Penerbitan Paklaring']);

            $updateEmployee = $pdo->prepare(
                "UPDATE employees SET employment_status = 'Offboarding' WHERE id = ?"
            );
            $updateEmployee->execute([$empId]);

            $pdo->commit();

            try {
                log_activity(
                    $pdo,
                    'internal',
                    $currentUser['id'],
                    'CREATE_OFFBOARDING',
                    'offboarding',
                    "Membuat proses offboarding untuk employee ID {$empId}."
                );
            } catch (Throwable $logError) {
                error_log('Offboarding activity log failed: ' . $logError->getMessage());
            }

            flash_set('success', 'Proses offboarding berhasil dibuat.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('Create offboarding failed: ' . $e->getMessage());
            flash_set('error', $e instanceof RuntimeException
                ? $e->getMessage()
                : 'Proses offboarding gagal disimpan. Periksa log aplikasi.');
        }

        redirect('modules/offboarding/index.php');
   }

    if ($action === 'toggle_task') {
        $taskId = (int) ($_POST['task_id'] ?? 0);

        try {
            $pdo->beginTransaction();

            // Cari offboarding_id dari tugas.
            $lookupStmt = $pdo->prepare(
                'SELECT offboarding_id FROM offboarding_tasks WHERE id = ?'
            );
            $lookupStmt->execute([$taskId]);
            $offId = $lookupStmt->fetchColumn();

            if (!$offId) {
                throw new RuntimeException('Tugas offboarding tidak ditemukan.');
            }

            // Kunci record induk terlebih dahulu.
            $offStmt = $pdo->prepare(
                'SELECT id, status FROM offboarding_records WHERE id = ? FOR UPDATE'
            );
            $offStmt->execute([(int) $offId]);
            $offboarding = $offStmt->fetch(PDO::FETCH_ASSOC);

            if (!$offboarding) {
                throw new RuntimeException('Data offboarding tidak ditemukan.');
            }

            if ($offboarding['status'] === 'Cleared') {
                throw new RuntimeException('Tugas tidak dapat diubah karena clearance sudah selesai.');
            }

            // Kunci baris tugas setelah record induk terkunci.
            $taskStmt = $pdo->prepare(
                'SELECT id, is_done FROM offboarding_tasks
                 WHERE id = ? AND offboarding_id = ?
                 FOR UPDATE'
            );
            $taskStmt->execute([$taskId, (int) $offId]);
            $task = $taskStmt->fetch(PDO::FETCH_ASSOC);

            if (!$task) {
                throw new RuntimeException('Tugas offboarding tidak ditemukan.');
            }

            $newDone = ((int) $task['is_done'] === 1) ? 0 : 1;

            $updateTask = $pdo->prepare(
                'UPDATE offboarding_tasks
                 SET is_done = ?, completed_at = ?
                 WHERE id = ?'
            );
            $updateTask->execute([
                $newDone,
                $newDone ? date('Y-m-d H:i:s') : null,
                $taskId
            ]);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('Toggle offboarding task failed: ' . $e->getMessage());
            flash_set('error', $e instanceof RuntimeException
                ? $e->getMessage()
                : 'Status tugas gagal diperbarui.');
        }

        redirect('modules/offboarding/index.php');
    }

    if ($action === 'mark_cleared') {
        $offId = (int) ($_POST['offboarding_id'] ?? 0);

        try {
            $pdo->beginTransaction();

            $offStmt = $pdo->prepare(
                'SELECT id, employee_id, status FROM offboarding_records WHERE id = ? FOR UPDATE'
            );
            $offStmt->execute([$offId]);
            $offboarding = $offStmt->fetch(PDO::FETCH_ASSOC);

            if (!$offboarding) {
                throw new RuntimeException('Data offboarding tidak ditemukan.');
            }

            if ($offboarding['status'] === 'Cleared') {
                throw new RuntimeException('Exit Clearance sudah diselesaikan sebelumnya.');
            }

            $taskCheck = $pdo->prepare(
                'SELECT COUNT(*) AS total_tasks,
                        COALESCE(SUM(CASE WHEN is_done = 1 THEN 1 ELSE 0 END), 0) AS completed_tasks
                 FROM offboarding_tasks
                 WHERE offboarding_id = ?'
            );
            $taskCheck->execute([$offId]);
            $taskProgress = $taskCheck->fetch(PDO::FETCH_ASSOC);

            if (
                (int) $taskProgress['total_tasks'] === 0 ||
                (int) $taskProgress['completed_tasks'] !== (int) $taskProgress['total_tasks']
            ) {
                throw new RuntimeException('Exit Clearance belum dapat diselesaikan. Semua tugas wajib dituntaskan.');
            }

            $clearStmt = $pdo->prepare(
                "UPDATE offboarding_records SET status = 'Cleared' WHERE id = ?"
            );
            $clearStmt->execute([$offId]);

            // Status karyawan tetap Offboarding.
            // Resigned hanya boleh berlaku setelah exit_date terlewati.
            $pdo->commit();

            try {
                log_activity(
                    $pdo,
                    'internal',
                    $currentUser['id'],
                    'CLEAR_OFFBOARDING',
                    'offboarding',
                    "Menyelesaikan Exit Clearance offboarding ID {$offId}."
                );
            } catch (Throwable $logError) {
                error_log('Offboarding activity log failed: ' . $logError->getMessage());
            }

            flash_set('success', 'Exit Clearance selesai. Status kepegawaian akan mengikuti tanggal kerja terakhir.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('Clear offboarding failed: ' . $e->getMessage());
            flash_set('error', $e instanceof RuntimeException
                ? $e->getMessage()
                : 'Exit Clearance gagal diselesaikan.');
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
                                <input type="checkbox" <?= (int) $tk['is_done'] === 1 ? 'checked' : '' ?> <?= $rec['status'] === 'Cleared' ? 'disabled' : '' ?> onchange="this.form.submit()" class="rounded text-rose-500 <?= $rec['status'] === 'Cleared' ? 'cursor-not-allowed opacity-60' : 'cursor-pointer' ?>">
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