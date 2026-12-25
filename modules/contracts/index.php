<?php
/**
 * Paycloud HRIS — Contract Management
 */

require_once dirname(__DIR__, 2) . '/includes/middleware/role_guard.php';
require_once dirname(__DIR__, 2) . '/includes/upload_helper.php';

$currentUser = guard_hrd();
$pdo = get_pdo();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'archive_employee') {
    if ($currentUser['role'] !== 'super_admin' || !verify_csrf($_POST['csrf_token'] ?? '')) {
        http_response_code(403); exit('Akses ditolak atau token tidak valid.');
    }
    $contractId = (int) ($_POST['contract_id'] ?? 0);
    $stmt = $pdo->prepare("SELECT ch.employee_id FROM contract_histories ch WHERE ch.id=? AND ch.status IN ('Active','Completed') AND ch.end_date IS NOT NULL AND ch.end_date < CURDATE()
        AND NOT EXISTS (SELECT 1 FROM contract_histories active WHERE active.employee_id=ch.employee_id AND active.status='Active' AND (active.end_date IS NULL OR active.end_date >= CURDATE()))");
    $stmt->execute([$contractId]);
    $archiveEmpId = (int) $stmt->fetchColumn();
    if ($archiveEmpId > 0) {
        $pdo->beginTransaction();
        $pdo->prepare("UPDATE contract_histories SET status='Completed' WHERE id=? AND status='Active'")->execute([$contractId]);
        $pdo->prepare('UPDATE employees SET archived_at = NOW() WHERE id = ? AND archived_at IS NULL')->execute([$archiveEmpId]);
        $pdo->commit();
        log_activity($pdo, 'internal', (int)$currentUser['id'], 'ARCHIVE_EMPLOYEE', 'contracts', json_encode(['employee_id'=>$archiveEmpId,'contract_id'=>$contractId]));
        flash_set('success', 'Karyawan berhasil diarsipkan.');
    } else { flash_set('error', 'Pengarsipan ditolak: kontrak belum selesai atau masih ada kontrak aktif.'); }
    redirect('modules/contracts/index.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_contract') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        flash_set('error', 'Token keamanan tidak valid.');
        redirect('modules/contracts/index.php');
    }

    $empId = (int) ($_POST['employee_id'] ?? 0);
    $contractType = $_POST['contract_type'] ?? 'PKWT_1Y';
    $startDate = $_POST['start_date'] ?: date('Y-m-d');
    $endDate = !empty($_POST['end_date']) ? $_POST['end_date'] : null;
    $notes = trim($_POST['notes'] ?? '');
    $newSalary = (float) ($_POST['new_base_salary'] ?? 0);

    $docPath = null;
    $docOrig = null;
    if (!empty($_FILES['contract_doc']['name'])) {
        $up = handle_secure_upload($_FILES['contract_doc'], 'contracts', ['pdf', 'doc', 'docx']);
        if (!$up['ok']) {
            flash_set('error', 'Upload dokumen kontrak gagal: ' . $up['error']);
            redirect('modules/contracts/index.php');
        }
        $docPath = $up['relative_path'];
        $docOrig = $up['original_name'];
    }

    try {
        $pdo->beginTransaction();
        // Mark previous active contracts as Completed
        $pdo->prepare("UPDATE contract_histories SET status = 'Completed' WHERE employee_id = ? AND status = 'Active'")->execute([$empId]);

        $newStatus = ($contractType === 'TERMINATED') ? 'Terminated' : 'Active';
        $pdo->prepare(
            'INSERT INTO contract_histories (employee_id, contract_type, start_date, end_date, status, document_path, document_original_name, notes, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([$empId, $contractType, $startDate, $endDate, $newStatus, $docPath, $docOrig, $notes, $currentUser['id']]);

        // Sync employee employment_type & employment_status
        $empType = match ($contractType) {
            'REVIEW_3M'  => 'Probation',
            'PKWTT'      => 'PKWTT',
            default      => 'PKWT',
        };
        $empStatus = match ($contractType) {
            'REVIEW_3M'  => 'Probation',
            'TERMINATED' => 'Terminated',
            default      => 'Active',
        };

        if ($newSalary > 0) {
            $pdo->prepare('UPDATE employees SET employment_type = ?, employment_status = ?, base_salary = ? WHERE id = ?')
                ->execute([$empType, $empStatus, $newSalary, $empId]);
        } else {
            $pdo->prepare('UPDATE employees SET employment_type = ?, employment_status = ? WHERE id = ?')
                ->execute([$empType, $empStatus, $empId]);
        }

        $pdo->commit();
        log_activity($pdo, 'internal', $currentUser['id'], 'CREATE_CONTRACT', 'contracts', "Membuat kontrak {$contractType} untuk employee ID {$empId}.");
        flash_set('success', 'Kontrak baru berhasil disimpan dan status karyawan diperbarui.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash_set('error', 'Gagal menyimpan kontrak: ' . $e->getMessage());
    }
    redirect('modules/contracts/index.php');
}

$contracts = $pdo->query(
    "SELECT ch.*, e.employee_code, e.full_name, e.department, e.position, e.base_salary,
            DATEDIFF(ch.end_date, CURDATE()) AS days_left
     FROM contract_histories ch
     INNER JOIN employees e ON e.id = ch.employee_id
     ORDER BY (ch.status = 'Active') DESC, ch.end_date ASC, ch.id DESC"
)->fetchAll();

$employeesList = $pdo->query("SELECT id, employee_code, full_name, department, base_salary FROM employees ORDER BY full_name ASC")->fetchAll();

$pageTitle = 'Contract Management';
$activeMenu = 'contracts';
include dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="bg-white rounded-2xl border border-pink-100 shadow-sm p-5 flex flex-wrap items-center justify-between gap-4">
    <div>
        <h2 class="text-base font-extrabold text-[#1E294B]">Manajemen Kontrak Karyawan</h2>
        <p class="text-xs text-slate-500">Pantau masa berlaku kontrak, perpanjangan PKWT/PKWTT, dan unggah dokumen kontrak.</p>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        <a href="<?= e(BASE_URL) ?>/modules/contracts/export.php?format=excel" class="px-3.5 py-2 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-700 text-xs font-bold border border-emerald-200">
            <i class="fa-solid fa-file-excel mr-1"></i> Export Excel
        </a>
        <a href="<?= e(BASE_URL) ?>/modules/contracts/export.php?format=pdf" class="px-3.5 py-2 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 text-xs font-bold border border-rose-200">
            <i class="fa-solid fa-file-pdf mr-1"></i> Export PDF
        </a>
        <button type="button" onclick="document.getElementById('addContractModal').classList.remove('hidden')"
                class="px-4 py-2 rounded-xl bg-[#1E294B] hover:bg-slate-800 text-white text-xs font-bold">
            <i class="fa-solid fa-file-signature mr-1"></i> Buat / Perpanjang Kontrak
        </button>
    </div>
</div>

<div class="bg-white rounded-2xl border border-pink-100 shadow-sm overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse text-xs sm:text-sm">
            <thead>
                <tr class="bg-pink-50/60 border-b border-pink-100 text-[11px] font-bold text-slate-500 uppercase">
                    <th class="py-3.5 px-4">Karyawan</th>
                    <th class="py-3.5 px-4">Jenis Kontrak</th>
                    <th class="py-3.5 px-4">Periode</th>
                    <th class="py-3.5 px-4">Status & Pengingat</th>
                    <th class="py-3.5 px-4 text-right">Dokumen & Riwayat</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-pink-50">
                <?php if (empty($contracts)): ?>
                    <tr><td colspan="5" class="py-8 text-center text-slate-400">Belum ada data kontrak.</td></tr>
                <?php else: ?>
                    <?php foreach ($contracts as $c): ?>
                        <tr class="hover:bg-pink-50/30">
                            <td class="py-3.5 px-4">
                                <p class="font-bold text-[#1E294B]"><?= e($c['full_name']) ?> <span class="text-xs font-normal text-slate-400">(<?= e($c['employee_code']) ?>)</span></p>
                                <p class="text-xs text-slate-500"><?= e($c['position']) ?> • <?= e($c['department']) ?></p>
                            </td>
                            <td class="py-3.5 px-4 font-bold text-purple-800"><?= e($c['contract_type']) ?></td>
                            <td class="py-3.5 px-4 text-xs text-slate-600">
                                <?= e(format_date_id($c['start_date'])) ?> — <?= e($c['end_date'] ? format_date_id($c['end_date']) : 'Tidak Terbatas') ?>
                            </td>
                            <td class="py-3.5 px-4">
                                <span class="px-2.5 py-1 rounded-full text-xs font-bold <?= $c['status'] === 'Active' ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600' ?>">
                                    <?= e($c['status']) ?>
                                </span>
                                <?php if ($c['status'] === 'Active' && $c['days_left'] !== null && (int) $c['days_left'] <= 60): ?>
                                    <span class="ml-1 px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[11px] font-bold">
                                        <?= (int) $c['days_left'] ?> hari lagi
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td class="py-3.5 px-4 text-right whitespace-nowrap space-x-1.5">
                                <?php if (!empty($c['document_path'])): ?>
                                    <a href="<?= e(BASE_URL) ?>/modules/employees/download_doc.php?contract_id=<?= (int) $c['id'] ?>" target="_blank"
                                       class="px-2.5 py-1.5 rounded-xl bg-pink-50 text-pink-700 text-xs font-bold">File</a>
                                <?php endif; ?>
                                <?php if ($currentUser['role'] === 'super_admin'): ?><a href="<?= e(BASE_URL) ?>/modules/contracts/edit.php?id=<?= (int) $c['id'] ?>" class="px-2.5 py-1.5 rounded-xl bg-amber-50 text-amber-700 text-xs font-bold">Edit</a><?php endif; ?>
                                <?php if ($currentUser['role'] === 'super_admin' && in_array($c['status'], ['Completed','Active'], true) && $c['end_date'] && $c['end_date'] < date('Y-m-d')): ?><form method="POST" class="inline" onsubmit="return confirm('Arsipkan karyawan ini? Data dan histori tetap disimpan.')"><?= csrf_field() ?><input type="hidden" name="action" value="archive_employee"><input type="hidden" name="contract_id" value="<?= (int)$c['id'] ?>"><button class="px-2.5 py-1.5 rounded-xl bg-rose-50 text-rose-700 text-xs font-bold">Arsipkan</button></form><?php endif; ?>
                                <a href="<?= e(BASE_URL) ?>/modules/contracts/history.php?employee_id=<?= (int) $c['employee_id'] ?>"
                                   class="px-3 py-1.5 rounded-xl bg-[#1E294B] text-white text-xs font-bold">Riwayat</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Add Contract Modal -->
<div id="addContractModal" class="fixed inset-0 bg-[#1E294B]/50 z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-3xl max-w-lg w-full p-6 space-y-4 shadow-xl border border-pink-100">
        <div class="flex items-center justify-between">
            <h3 class="text-base font-extrabold text-[#1E294B]">Buat / Perpanjang Kontrak</h3>
            <button onclick="document.getElementById('addContractModal').classList.add('hidden')" class="text-slate-400 hover:text-[#1E294B]"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <form method="POST" enctype="multipart/form-data" class="space-y-3 text-xs sm:text-sm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add_contract">
            <div>
                <label class="block font-bold text-slate-700 mb-1">Karyawan *</label>
                <select name="employee_id" required class="w-full px-3 py-2 rounded-xl border border-pink-200 bg-white">
                    <?php foreach ($employeesList as $el): ?>
                        <option value="<?= (int) $el['id'] ?>"><?= e($el['full_name']) ?> (<?= e($el['employee_code']) ?> — <?= e($el['department']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Jenis Kontrak *</label>
                    <select name="contract_type" class="w-full px-3 py-2 rounded-xl border border-pink-200 bg-white font-semibold">
                        <option value="REVIEW_3M">Probation / Review 3 Bulan</option>
                        <option value="PKWT_1Y">PKWT 1 Tahun</option>
                        <option value="PKWT_2Y">PKWT 2 Tahun</option>
                        <option value="PKWTT">PKWTT (Karyawan Tetap)</option>
                        <option value="TERMINATED">Tidak Diperpanjang</option>
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Penyesuaian Gaji Pokok (Opsional)</label>
                    <input type="number" name="new_base_salary" placeholder="Kosongkan jika tetap" class="w-full px-3 py-2 rounded-xl border border-pink-200">
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Tanggal Mulai *</label>
                    <input type="date" name="start_date" required value="<?= date('Y-m-d') ?>" class="w-full px-3 py-2 rounded-xl border border-pink-200">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Tanggal Berakhir</label>
                    <input type="date" name="end_date" class="w-full px-3 py-2 rounded-xl border border-pink-200">
                </div>
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Upload Dokumen Kontrak (PDF/DOCX, Opsional)</label>
                <input type="file" name="contract_doc" accept=".pdf,.doc,.docx" class="block w-full text-xs">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Catatan</label>
                <textarea name="notes" rows="2" class="w-full px-3 py-2 rounded-xl border border-pink-200"></textarea>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="document.getElementById('addContractModal').classList.add('hidden')" class="px-4 py-2 rounded-xl text-slate-600 hover:bg-slate-100 font-semibold">Batal</button>
                <button type="submit" class="px-5 py-2 rounded-xl bg-[#1E294B] text-white font-bold">Simpan Kontrak</button>
            </div>
        </form>
    </div>
</div>

<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
