<?php
require_once dirname(__DIR__, 2) . '/includes/middleware/role_guard.php';
$currentUser = guard_hrd();
if ($currentUser['role'] !== 'super_admin') { http_response_code(403); exit('Akses ditolak.'); }
$pdo = get_pdo();
$id = (int)($_GET['id'] ?? $_POST['contract_id'] ?? 0);
$st = $pdo->prepare('SELECT ch.*, e.employee_code, e.full_name FROM contract_histories ch JOIN employees e ON e.id=ch.employee_id WHERE ch.id=?');
$st->execute([$id]); $contract = $st->fetch();
if (!$contract) { http_response_code(404); exit('Kontrak tidak ditemukan.'); }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) { http_response_code(400); exit('Token tidak valid.'); }
    $employeeId = (int)($_POST['employee_id'] ?? 0);
    $employeeCheck = $pdo->prepare('SELECT id FROM employees WHERE id=?');
    $employeeCheck->execute([$employeeId]);
    $type = $_POST['contract_type'] ?? '';
    $status = $_POST['status'] ?? '';
    $start = $_POST['start_date'] ?? '';
    $end = ($_POST['end_date'] ?? '') !== '' ? $_POST['end_date'] : null;
    $validDate = static function($v) { $d=DateTime::createFromFormat('!Y-m-d',(string)$v); return $d && $d->format('Y-m-d')===$v; };
    if (!$employeeCheck->fetchColumn() || !in_array($type,['REVIEW_3M','PKWT_1Y','PKWT_2Y','PKWTT','TERMINATED'],true) || !in_array($status,['Active','Completed','Terminated'],true) || !$validDate($start) || ($end && (!$validDate($end) || $end<$start))) {
        flash_set('error','Data atau rentang tanggal kontrak tidak valid.'); redirect('modules/contracts/edit.php?id='.$id);
    }
    try {
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE contract_histories SET employee_id=?, contract_type=?, start_date=?, end_date=?, status=?, notes=? WHERE id=?')->execute([$employeeId,$type,$start,$end,$status,trim($_POST['notes'] ?? ''),$id]);
        $pdo->commit();
        log_activity($pdo,'internal',(int)$currentUser['id'],'UPDATE_CONTRACT','contracts',json_encode(['contract_id'=>$id,'old'=>['employee_id'=>$contract['employee_id'],'contract_type'=>$contract['contract_type'],'start_date'=>$contract['start_date'],'end_date'=>$contract['end_date'],'status'=>$contract['status'],'notes'=>$contract['notes']],'new'=>['employee_id'=>$employeeId,'contract_type'=>$type,'start_date'=>$start,'end_date'=>$end,'status'=>$status,'notes'=>trim($_POST['notes'] ?? '')]],JSON_UNESCAPED_UNICODE));
        flash_set('success','Kontrak berhasil diperbarui. Histori karyawan dan payroll tetap terjaga.'); redirect('modules/contracts/index.php');
    } catch(Throwable $e) { if($pdo->inTransaction())$pdo->rollBack(); flash_set('error','Kontrak gagal diperbarui.'); redirect('modules/contracts/edit.php?id='.$id); }
}
$employees=$pdo->query('SELECT id,employee_code,full_name FROM employees ORDER BY full_name')->fetchAll();
$pageTitle='Edit Kontrak'; $activeMenu='contracts'; include dirname(__DIR__,2).'/includes/header.php';
?>
<div class="max-w-2xl mx-auto bg-white rounded-2xl border border-pink-100 shadow-sm p-6 space-y-4">
<h2 class="text-lg font-extrabold text-[#1E294B]">Edit Kontrak</h2><p class="text-sm text-slate-500"><?= e($contract['full_name']) ?> (<?= e($contract['employee_code']) ?>)</p>
<form method="POST" class="space-y-4"><input type="hidden" name="contract_id" value="<?= $id ?>"><?= csrf_field() ?>
<label class="block text-sm font-bold">Karyawan / ID<select name="employee_id" required class="mt-1 w-full rounded-xl border border-pink-200 p-2"><?php foreach($employees as $employee): ?><option value="<?= (int)$employee['id'] ?>" <?= (int)$contract['employee_id']===(int)$employee['id']?'selected':'' ?>><?= e($employee['full_name']) ?> (<?= e($employee['employee_code']) ?> · ID <?= (int)$employee['id'] ?>)</option><?php endforeach; ?></select></label>
<label class="block text-sm font-bold">Jenis kontrak<select name="contract_type" class="mt-1 w-full rounded-xl border border-pink-200 p-2"><?php foreach(['REVIEW_3M','PKWT_1Y','PKWT_2Y','PKWTT','TERMINATED'] as $v): ?><option <?= $contract['contract_type']===$v?'selected':'' ?>><?= $v ?></option><?php endforeach; ?></select></label>
<div class="grid grid-cols-2 gap-3"><label class="text-sm font-bold">Mulai<input required type="date" name="start_date" value="<?= e($contract['start_date']) ?>" class="mt-1 w-full rounded-xl border border-pink-200 p-2"></label><label class="text-sm font-bold">Berakhir<input type="date" name="end_date" value="<?= e($contract['end_date']) ?>" class="mt-1 w-full rounded-xl border border-pink-200 p-2"></label></div>
<label class="block text-sm font-bold">Status<select name="status" class="mt-1 w-full rounded-xl border border-pink-200 p-2"><?php foreach(['Active','Completed','Terminated'] as $v): ?><option <?= $contract['status']===$v?'selected':'' ?>><?= $v ?></option><?php endforeach; ?></select></label>
<label class="block text-sm font-bold">Catatan<textarea name="notes" rows="3" class="mt-1 w-full rounded-xl border border-pink-200 p-2"><?= e($contract['notes']) ?></textarea></label>
<div class="flex justify-end gap-2"><a href="<?= e(BASE_URL) ?>/modules/contracts/index.php" class="rounded-xl px-4 py-2 text-sm">Batal</a><button class="rounded-xl bg-[#1E294B] px-5 py-2 text-sm font-bold text-white">Simpan</button></div></form></div>
<?php include dirname(__DIR__,2).'/includes/footer.php'; ?>
