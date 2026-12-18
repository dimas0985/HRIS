<?php
/**
 * Paycloud HRIS — Onboarding Kanban & Checklist Module (HRD)
 */

require_once dirname(__DIR__, 2) . '/includes/middleware/role_guard.php';
$currentUser = guard_hrd();
$pdo = get_pdo();

$stages = [
    'PRE_BOARDING' => '1. Pre-Boarding',
    'DAY_1'        => '2. Day-1 & Akun',
    'ORIENTATION'  => '3. Orientasi & Aset',
    'COMPLETED'    => '4. Selesai',
];

function recalculate_onboarding_progress(PDO $pdo, int $boardId): void
{
    $total = (int) $pdo->query("SELECT COUNT(*) FROM onboarding_tasks WHERE board_id = {$boardId}")->fetchColumn();
    $done = (int) $pdo->query("SELECT COUNT(*) FROM onboarding_tasks WHERE board_id = {$boardId} AND is_done = 1")->fetchColumn();
    $pct = $total > 0 ? (int) round(($done / $total) * 100) : 0;
    $completedAt = ($total > 0 && $done === $total) ? date('Y-m-d') : null;
    $pdo->prepare('UPDATE onboarding_boards SET progress_percent = ?, completed_at = ? WHERE id = ?')
        ->execute([$pct, $completedAt, $boardId]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        flash_set('error', 'Token keamanan tidak valid.');
        redirect('modules/onboarding/index.php');
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'create_board') {
        $empId = (int) ($_POST['employee_id'] ?? 0);
        $startedAt = $_POST['started_at'] ?: date('Y-m-d');
        if ($empId > 0) {
            $dup = $pdo->prepare('SELECT id FROM onboarding_boards WHERE employee_id = ? LIMIT 1');
            $dup->execute([$empId]);
            if ($dup->fetchColumn()) {
                flash_set('warning', 'Karyawan ini sudah memiliki papan onboarding.');
            } else {
                $pdo->beginTransaction();
                $pdo->prepare("INSERT INTO onboarding_boards (employee_id, stage, progress_percent, started_at) VALUES (?, 'PRE_BOARDING', 0, ?)")
                    ->execute([$empId, $startedAt]);
                $boardId = (int) $pdo->lastInsertId();
                $tIns = $pdo->prepare('INSERT INTO onboarding_tasks (board_id, task_title, pic_name, due_date, is_done, sort_order) VALUES (?, ?, ?, ?, 0, ?)');
                $tIns->execute([$boardId, 'Pembuatan Akun Email & Akses Sistem', 'IT / HRD', date('Y-m-d', strtotime($startedAt . ' +2 days')), 1]);
                $tIns->execute([$boardId, 'Penandatanganan Kontrak & Kebijakan Perusahaan', 'HRD', $startedAt, 2]);
                $tIns->execute([$boardId, 'Orientasi Tim & Penyerahan Aset Kerja', 'Lead & HRD', date('Y-m-d', strtotime($startedAt . ' +5 days')), 3]);
                $pdo->commit();
                log_activity($pdo, 'internal', $currentUser['id'], 'CREATE_ONBOARDING', 'onboarding', "Membuat onboarding board untuk employee ID {$empId}.");
                flash_set('success', 'Onboarding board berhasil dibuat.');
            }
        }
        redirect('modules/onboarding/index.php');
    }

    if ($action === 'add_task') {
        $boardId = (int) ($_POST['board_id'] ?? 0);
        $title = trim($_POST['task_title'] ?? '');
        $pic = trim($_POST['pic_name'] ?? 'HRD');
        $due = !empty($_POST['due_date']) ? $_POST['due_date'] : null;
        if ($boardId > 0 && $title !== '') {
            $pdo->prepare('INSERT INTO onboarding_tasks (board_id, task_title, pic_name, due_date, is_done, sort_order) VALUES (?, ?, ?, ?, 0, 99)')
                ->execute([$boardId, $title, $pic, $due]);
            recalculate_onboarding_progress($pdo, $boardId);
            flash_set('success', 'Tugas onboarding ditambahkan.');
        }
        redirect('modules/onboarding/index.php');
    }

    if ($action === 'toggle_task') {
        $taskId = (int) ($_POST['task_id'] ?? 0);
        $st = $pdo->prepare('SELECT id, board_id, is_done FROM onboarding_tasks WHERE id = ? LIMIT 1');
        $st->execute([$taskId]);
        $t = $st->fetch();
        if ($t) {
            $newDone = ((int) $t['is_done'] === 1) ? 0 : 1;
            $pdo->prepare('UPDATE onboarding_tasks SET is_done = ?, completed_at = ? WHERE id = ?')
                ->execute([$newDone, $newDone ? date('Y-m-d H:i:s') : null, $taskId]);
            recalculate_onboarding_progress($pdo, (int) $t['board_id']);
        }
        redirect('modules/onboarding/index.php');
    }

    if ($action === 'move_stage') {
        $boardId = (int) ($_POST['board_id'] ?? 0);
        $newStage = $_POST['stage'] ?? '';
        if ($boardId > 0 && array_key_exists($newStage, $stages)) {
            $pdo->prepare('UPDATE onboarding_boards SET stage = ? WHERE id = ?')->execute([$newStage, $boardId]);
            if ($newStage === 'COMPLETED') {
                $pdo->prepare('UPDATE onboarding_tasks SET is_done = 1, completed_at = COALESCE(completed_at, NOW()) WHERE board_id = ?')->execute([$boardId]);
                recalculate_onboarding_progress($pdo, $boardId);
            }
            log_activity($pdo, 'internal', $currentUser['id'], 'MOVE_ONBOARDING', 'onboarding', "Memindahkan onboarding board ID {$boardId} ke {$newStage}.");
            flash_set('success', 'Tahap onboarding diperbarui.');
        }
        redirect('modules/onboarding/index.php');
    }
}

$boards = $pdo->query(
    'SELECT ob.*, e.employee_code, e.full_name, e.position, e.department
     FROM onboarding_boards ob
     INNER JOIN employees e ON e.id = ob.employee_id
     ORDER BY ob.created_at DESC'
)->fetchAll();

$tasksByBoard = [];
foreach ($pdo->query('SELECT * FROM onboarding_tasks ORDER BY sort_order ASC, id ASC')->fetchAll() as $tk) {
    $tasksByBoard[(int) $tk['board_id']][] = $tk;
}

$eligibleEmployees = $pdo->query(
    "SELECT id, employee_code, full_name, department FROM employees
     WHERE employment_status IN ('Active', 'Probation')
       AND id NOT IN (SELECT employee_id FROM onboarding_boards)
     ORDER BY full_name ASC"
)->fetchAll();

$pageTitle = 'Onboarding Karyawan';
$activeMenu = 'onboarding';
include dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="bg-white rounded-2xl border border-pink-100 shadow-sm p-5 flex flex-wrap items-center justify-between gap-4">
    <div>
        <h2 class="text-base font-extrabold text-[#1E294B]">Kanban Board & Checklist Onboarding</h2>
        <p class="text-xs text-slate-500">Karyawan baru hasil konversi recruitment otomatis masuk ke tahap Pre-Boarding.</p>
    </div>
    <?php if (!empty($eligibleEmployees)): ?>
        <form method="POST" class="flex flex-wrap items-center gap-2 text-xs">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create_board">
            <select name="employee_id" required class="px-3 py-2 rounded-xl border border-pink-200 bg-white font-semibold">
                <?php foreach ($eligibleEmployees as $ee): ?>
                    <option value="<?= (int) $ee['id'] ?>"><?= e($ee['full_name']) ?> (<?= e($ee['department']) ?>)</option>
                <?php endforeach; ?>
            </select>
            <input type="date" name="started_at" value="<?= date('Y-m-d') ?>" class="px-3 py-2 rounded-xl border border-pink-200">
            <button type="submit" class="px-4 py-2 rounded-xl bg-[#1E294B] text-white font-bold">+ Tambah Onboarding</button>
        </form>
    <?php endif; ?>
</div>

<div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
    <?php foreach ($stages as $stageKey => $stageTitle): ?>
        <?php $colBoards = array_filter($boards, fn($b) => $b['stage'] === $stageKey); ?>
        <div class="bg-pink-50/50 border border-pink-100 rounded-2xl p-3.5 space-y-3 min-h-[280px]">
            <div class="flex items-center justify-between px-1">
                <span class="text-xs font-extrabold text-[#1E294B]"><?= e($stageTitle) ?></span>
                <span class="px-2 py-0.5 rounded-full bg-white border border-pink-200 text-[11px] font-bold text-pink-700"><?= count($colBoards) ?></span>
            </div>

            <?php if (empty($colBoards)): ?>
                <div class="p-4 rounded-xl border border-dashed border-pink-200 text-center text-[11px] text-slate-400">Belum ada karyawan</div>
            <?php else: ?>
                <?php foreach ($colBoards as $b): ?>
                    <?php $bTasks = $tasksByBoard[(int) $b['id']] ?? []; ?>
                    <div class="bg-white rounded-2xl border border-pink-100 shadow-sm p-4 space-y-2.5 text-xs">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <p class="font-extrabold text-[#1E294B]"><?= e($b['full_name']) ?></p>
                                <p class="text-[11px] text-slate-500"><?= e($b['position']) ?> • <?= e($b['department']) ?></p>
                            </div>
                            <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-bold"><?= (int) $b['progress_percent'] ?>%</span>
                        </div>
                        <div class="w-full bg-pink-100 h-1.5 rounded-full overflow-hidden">
                            <div class="bg-gradient-to-r from-pink-500 to-purple-500 h-1.5" style="width: <?= (int) $b['progress_percent'] ?>%"></div>
                        </div>

                        <div class="space-y-1">
                            <?php foreach ($bTasks as $tk): ?>
                                <form method="POST" class="flex items-start gap-2">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="toggle_task">
                                    <input type="hidden" name="task_id" value="<?= (int) $tk['id'] ?>">
                                    <input type="checkbox" <?= (int) $tk['is_done'] === 1 ? 'checked' : '' ?> onchange="this.form.submit()" class="mt-0.5 rounded text-pink-500 cursor-pointer">
                                    <span class="<?= (int) $tk['is_done'] === 1 ? 'line-through text-slate-400' : 'text-slate-700' ?>">
                                        <?= e($tk['task_title']) ?>
                                        <?php if (!empty($tk['pic_name'])): ?>
                                            <em class="text-[10px] text-purple-600">(<?= e($tk['pic_name']) ?>)</em>
                                        <?php endif; ?>
                                    </span>
                                </form>
                            <?php endforeach; ?>
                        </div>

                        <form method="POST" class="pt-2 border-t border-pink-50 flex items-center gap-1.5">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="move_stage">
                            <input type="hidden" name="board_id" value="<?= (int) $b['id'] ?>">
                            <select name="stage" onchange="this.form.submit()" class="w-full px-2 py-1 rounded-lg border border-pink-200 bg-white text-[11px] font-semibold">
                                <?php foreach ($stages as $sk => $st): ?>
                                    <option value="<?= $sk ?>" <?= $b['stage'] === $sk ? 'selected' : '' ?>><?= e($st) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </form>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
</div>

<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
