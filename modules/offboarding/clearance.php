<?php
/**
 * Paycloud HRIS — Printable Exit Clearance Form
 */

require_once dirname(__DIR__, 2) . '/includes/middleware/role_guard.php';
$currentUser = guard_hrd();
$pdo = get_pdo();

$offId = (int) ($_GET['id'] ?? 0);
$st = $pdo->prepare(
    'SELECT o.*, e.employee_code, e.full_name, e.department, e.position
     FROM offboarding_records o
     INNER JOIN employees e ON e.id = o.employee_id
     WHERE o.id = ? LIMIT 1'
);
$st->execute([$offId]);
$rec = $st->fetch();
if (!$rec) {
    http_response_code(404);
    exit('Data offboarding tidak ditemukan.');
}

$tasks = $pdo->prepare('SELECT * FROM offboarding_tasks WHERE offboarding_id = ? ORDER BY id ASC');
$tasks->execute([$offId]);
$tasks = $tasks->fetchAll();

$company = get_company_settings($pdo);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Exit Clearance — <?= e($rec['full_name']) ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>@media print { .no-print { display: none !important; } }</style>
</head>
<body class="bg-slate-50 p-6 font-sans text-slate-800">
    <div class="max-w-2xl mx-auto bg-white p-8 rounded-2xl border border-slate-200 shadow-sm space-y-5 text-xs">
        <div class="flex justify-between items-center border-b-2 border-slate-900 pb-3">
            <div>
                <h1 class="text-base font-extrabold"><?= e(strtoupper($company['company_name'])) ?> — EXIT CLEARANCE</h1>
                <p class="text-slate-500"><?= e($company['company_address']) ?></p>
            </div>
            <button onclick="window.print()" class="no-print px-4 py-2 rounded-lg bg-slate-900 text-white font-bold">Cetak</button>
        </div>
        <div class="grid grid-cols-2 gap-2 bg-slate-50 p-4 rounded-xl">
            <div><strong>Nama:</strong> <?= e($rec['full_name']) ?> (<?= e($rec['employee_code']) ?>)</div>
            <div><strong>Departemen / Jabatan:</strong> <?= e($rec['department']) ?> / <?= e($rec['position']) ?></div>
            <div><strong>Alasan:</strong> <?= e($rec['exit_reason']) ?></div>
            <div><strong>Tanggal Efektif Keluar:</strong> <?= e(format_date_id($rec['exit_date'])) ?></div>
            <div class="col-span-2"><strong>PIC Handover:</strong> <?= e($rec['handover_pic'] ?: '-') ?></div>
        </div>
        <table class="w-full border border-slate-300">
            <thead><tr class="bg-slate-100"><th class="p-2 text-left">Item Clearance</th><th class="p-2 w-28 text-center">Status</th></tr></thead>
            <tbody class="divide-y divide-slate-200">
                <?php foreach ($tasks as $t): ?>
                    <tr>
                        <td class="p-2"><?= e($t['task_title']) ?></td>
                        <td class="p-2 text-center font-bold"><?= (int) $t['is_done'] === 1 ? 'CLEARED' : 'PENDING' ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <p><strong>Catatan Handover:</strong> <?= e($rec['handover_notes'] ?: '-') ?></p>
        <div class="grid grid-cols-2 gap-8 pt-10 text-center">
            <div><p class="mb-14">Karyawan,</p><p class="font-bold border-t border-slate-400 pt-1"><?= e($rec['full_name']) ?></p></div>
            <div><p class="mb-14">Disahkan HRD,</p><p class="font-bold border-t border-slate-400 pt-1"><?= e($company['hr_signatory_name']) ?></p></div>
        </div>
    </div>
</body>
</html>
