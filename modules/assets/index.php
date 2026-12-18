<?php
/**
 * Paycloud HRIS — Company Assets & Loan History Module (HRD)
 */

require_once dirname(__DIR__, 2) . '/includes/middleware/role_guard.php';
$currentUser = guard_hrd();
$pdo = get_pdo();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        flash_set('error', 'Token keamanan tidak valid.');
        redirect('modules/assets/index.php');
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'create_asset') {
        $code = trim($_POST['asset_code'] ?? '');
        $name = trim($_POST['asset_name'] ?? '');
        $cat = trim($_POST['category'] ?? 'Laptop');
        $brand = trim($_POST['brand_type'] ?? '');
        $purchDate = !empty($_POST['purchase_date']) ? $_POST['purchase_date'] : null;
        $cond = $_POST['asset_condition'] ?? 'Baik';
        $empId = !empty($_POST['assigned_employee_id']) ? (int) $_POST['assigned_employee_id'] : null;
        $status = $empId ? 'Digunakan' : 'Tersedia';

        if ($code === '' || $name === '') {
            flash_set('error', 'Kode aset dan nama aset wajib diisi.');
        } else {
            $dup = $pdo->prepare('SELECT id FROM company_assets WHERE asset_code = ? LIMIT 1');
            $dup->execute([$code]);
            if ($dup->fetchColumn()) {
                flash_set('error', "Kode aset {$code} sudah terdaftar.");
            } else {
                $pdo->beginTransaction();
                $pdo->prepare(
                    'INSERT INTO company_assets (asset_code, asset_name, category, brand_type, purchase_date, asset_condition, status, assigned_employee_id, assigned_date)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
                )->execute([$code, $name, $cat, $brand, $purchDate, $cond, $status, $empId, $empId ? date('Y-m-d') : null]);
                $assetId = (int) $pdo->lastInsertId();

                if ($empId) {
                    $pdo->prepare("INSERT INTO asset_histories (asset_id, employee_id, action_type, notes, recorded_by) VALUES (?, ?, 'Assigned', 'Penyerahan awal aset', ?)")
                        ->execute([$assetId, $empId, $currentUser['id']]);
                }
                $pdo->commit();
                log_activity($pdo, 'internal', $currentUser['id'], 'CREATE_ASSET', 'assets', "Menambahkan aset {$code} ({$name}).");
                flash_set('success', "Aset {$code} berhasil ditambahkan.");
            }
        }
        redirect('modules/assets/index.php');
    }

    if ($action === 'assign_asset') {
        $assetId = (int) ($_POST['asset_id'] ?? 0);
        $empId = (int) ($_POST['employee_id'] ?? 0);
        if ($assetId > 0 && $empId > 0) {
            $pdo->beginTransaction();
            $pdo->prepare("UPDATE company_assets SET status = 'Digunakan', assigned_employee_id = ?, assigned_date = CURDATE() WHERE id = ?")
                ->execute([$empId, $assetId]);
            $pdo->prepare("INSERT INTO asset_histories (asset_id, employee_id, action_type, notes, recorded_by) VALUES (?, ?, 'Assigned', 'Diserahkan ke karyawan', ?)")
                ->execute([$assetId, $empId, $currentUser['id']]);
            $pdo->commit();
            log_activity($pdo, 'internal', $currentUser['id'], 'ASSIGN_ASSET', 'assets', "Menyerahkan aset ID {$assetId} ke karyawan ID {$empId}.");
            flash_set('success', 'Aset berhasil diserahkan ke karyawan.');
        }
        redirect('modules/assets/index.php');
    }

    if ($action === 'return_asset') {
        $assetId = (int) ($_POST['asset_id'] ?? 0);
        $cond = $_POST['asset_condition'] ?? 'Baik';
        $notes = trim($_POST['notes'] ?? 'Dikembalikan ke gudang');
        $st = $pdo->prepare('SELECT assigned_employee_id FROM company_assets WHERE id = ? LIMIT 1');
        $st->execute([$assetId]);
        $prevEmp = $st->fetchColumn() ?: null;

        $newStatus = in_array($cond, ['Rusak Ringan', 'Rusak Berat'], true) ? 'Perbaikan' : ($cond === 'Hilang' ? 'Hilang' : 'Tersedia');
        $histType = $cond === 'Hilang' ? 'Lost' : (in_array($cond, ['Rusak Ringan', 'Rusak Berat'], true) ? 'Damaged' : 'Returned');

        $pdo->beginTransaction();
        $pdo->prepare('UPDATE company_assets SET status = ?, asset_condition = ?, assigned_employee_id = NULL, assigned_date = NULL, notes = ? WHERE id = ?')
            ->execute([$newStatus, $cond, $notes, $assetId]);
        $pdo->prepare('INSERT INTO asset_histories (asset_id, employee_id, action_type, notes, recorded_by) VALUES (?, ?, ?, ?, ?)')
            ->execute([$assetId, $prevEmp, $histType, $notes, $currentUser['id']]);
        $pdo->commit();
        log_activity($pdo, 'internal', $currentUser['id'], 'RETURN_ASSET', 'assets', "Pengembalian aset ID {$assetId} ({$cond}).");
        flash_set('success', 'Status pengembalian aset berhasil dicatat.');
        redirect('modules/assets/index.php');
    }
}

$assets = $pdo->query(
    'SELECT a.*, e.full_name AS holder_name, e.department AS holder_dept
     FROM company_assets a
     LEFT JOIN employees e ON e.id = a.assigned_employee_id
     ORDER BY a.created_at DESC'
)->fetchAll();

$employees = $pdo->query("SELECT id, employee_code, full_name, department FROM employees WHERE employment_status IN ('Active', 'Probation') ORDER BY full_name ASC")->fetchAll();
$histories = $pdo->query(
    'SELECT ah.*, a.asset_code, a.asset_name, e.full_name AS employee_name
     FROM asset_histories ah
     INNER JOIN company_assets a ON a.id = ah.asset_id
     LEFT JOIN employees e ON e.id = ah.employee_id
     ORDER BY ah.action_date DESC LIMIT 15'
)->fetchAll();

$pageTitle = 'Company Assets';
$activeMenu = 'assets';
include dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="bg-white rounded-2xl border border-pink-100 shadow-sm p-5 flex flex-wrap items-center justify-between gap-4">
    <div>
        <h2 class="text-base font-extrabold text-[#1E294B]">Inventaris Aset Perusahaan (<?= count($assets) ?>)</h2>
        <p class="text-xs text-slate-500">Catat perangkat kerja, kondisi, pemegang aset, dan riwayat serah terima.</p>
    </div>
    <div class="flex gap-2">
        <a href="<?= e(BASE_URL) ?>/modules/assets/export.php?format=excel" class="px-3.5 py-2 rounded-xl bg-emerald-50 text-emerald-700 border border-emerald-200 text-xs font-bold">Excel</a>
        <a href="<?= e(BASE_URL) ?>/modules/assets/export.php?format=pdf" class="px-3.5 py-2 rounded-xl bg-rose-50 text-rose-700 border border-rose-200 text-xs font-bold">PDF</a>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
    <div class="lg:col-span-4 bg-white rounded-2xl border border-pink-100 shadow-sm p-6 space-y-4 self-start">
        <h3 class="text-sm font-extrabold text-[#1E294B]">Tambah Aset Baru</h3>
        <form method="POST" class="space-y-3 text-xs">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create_asset">
            <div class="grid grid-cols-2 gap-2.5">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Kode Aset *</label>
                    <input type="text" name="asset_code" required placeholder="AST-001" class="w-full px-3 py-2 rounded-xl border border-pink-200">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Kategori</label>
                    <select name="category" class="w-full px-3 py-2 rounded-xl border border-pink-200 bg-white">
                        <option value="Laptop">Laptop</option>
                        <option value="Monitor">Monitor</option>
                        <option value="Smartphone">Smartphone</option>
                        <option value="Akses & Kartu">Akses & Kartu</option>
                    </select>
                </div>
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Nama Aset *</label>
                <input type="text" name="asset_name" required placeholder="MacBook Pro 14 M3" class="w-full px-3 py-2 rounded-xl border border-pink-200">
            </div>
            <div class="grid grid-cols-2 gap-2.5">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Merek / Tipe</label>
                    <input type="text" name="brand_type" placeholder="Apple" class="w-full px-3 py-2 rounded-xl border border-pink-200">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Tgl Pembelian</label>
                    <input type="date" name="purchase_date" class="w-full px-3 py-2 rounded-xl border border-pink-200">
                </div>
            </div>
            <div class="grid grid-cols-2 gap-2.5">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Kondisi</label>
                    <select name="asset_condition" class="w-full px-3 py-2 rounded-xl border border-pink-200 bg-white">
                        <option value="Baik">Baik</option>
                        <option value="Rusak Ringan">Rusak Ringan</option>
                        <option value="Rusak Berat">Rusak Berat</option>
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Pemegang Awal</label>
                    <select name="assigned_employee_id" class="w-full px-3 py-2 rounded-xl border border-pink-200 bg-white">
                        <option value="">-- Tersedia --</option>
                        <?php foreach ($employees as $emp): ?>
                            <option value="<?= (int) $emp['id'] ?>"><?= e($emp['full_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <button type="submit" class="w-full py-2.5 rounded-xl bg-[#1E294B] text-white font-bold">Simpan Aset</button>
        </form>
    </div>

    <div class="lg:col-span-8 space-y-6">
        <div class="bg-white rounded-2xl border border-pink-100 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-pink-50/60 border-b border-pink-100 font-bold text-slate-500 uppercase">
                            <th class="py-3 px-4">Aset</th>
                            <th class="py-3 px-4">Kondisi & Status</th>
                            <th class="py-3 px-4">Pemegang</th>
                            <th class="py-3 px-4 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-pink-50">
                        <?php if (empty($assets)): ?>
                            <tr><td colspan="4" class="py-8 text-center text-slate-400">Belum ada aset terdaftar.</td></tr>
                        <?php else: ?>
                            <?php foreach ($assets as $a): ?>
                                <tr class="hover:bg-pink-50/30">
                                    <td class="py-3 px-4">
                                        <span class="px-2 py-0.5 rounded bg-purple-50 text-purple-700 font-bold"><?= e($a['asset_code']) ?></span>
                                        <p class="font-bold text-[#1E294B] mt-1"><?= e($a['asset_name']) ?></p>
                                        <p class="text-[11px] text-slate-500"><?= e($a['category']) ?> <?= $a['brand_type'] ? '• ' . e($a['brand_type']) : '' ?></p>
                                    </td>
                                    <td class="py-3 px-4">
                                        <span class="px-2.5 py-0.5 rounded-full font-bold <?= $a['status'] === 'Tersedia' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' ?>"><?= e($a['status']) ?></span>
                                        <p class="text-[11px] text-slate-500 mt-1">Kondisi: <?= e($a['asset_condition']) ?></p>
                                    </td>
                                    <td class="py-3 px-4">
                                        <?php if ($a['holder_name']): ?>
                                            <p class="font-bold text-[#1E294B]"><?= e($a['holder_name']) ?></p>
                                            <p class="text-[11px] text-slate-400"><?= e($a['holder_dept']) ?></p>
                                        <?php elseif (!empty($employees)): ?>
                                            <form method="POST" class="flex items-center gap-1">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="assign_asset">
                                                <input type="hidden" name="asset_id" value="<?= (int) $a['id'] ?>">
                                                <select name="employee_id" class="px-2 py-1 rounded border border-pink-200 bg-white">
                                                    <?php foreach ($employees as $emp): ?>
                                                        <option value="<?= (int) $emp['id'] ?>"><?= e($emp['full_name']) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <button type="submit" class="px-2.5 py-1 rounded bg-[#1E294B] text-white font-bold">Serahkan</button>
                                            </form>
                                        <?php else: ?>
                                            <span class="text-slate-400">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="py-3 px-4 text-right">
                                        <?php if ($a['status'] === 'Digunakan'): ?>
                                            <form method="POST" class="inline-flex items-center gap-1">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="return_asset">
                                                <input type="hidden" name="asset_id" value="<?= (int) $a['id'] ?>">
                                                <select name="asset_condition" class="px-2 py-1 rounded border border-pink-200 bg-white">
                                                    <option value="Baik">Baik</option>
                                                    <option value="Rusak Ringan">Rusak Ringan</option>
                                                    <option value="Rusak Berat">Rusak Berat</option>
                                                    <option value="Hilang">Hilang</option>
                                                </select>
                                                <button type="submit" class="px-2.5 py-1 rounded bg-pink-500 text-white font-bold">Kembalikan</button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-pink-100 shadow-sm p-5 space-y-2.5 text-xs">
            <h3 class="font-extrabold text-[#1E294B]">Riwayat Peminjaman & Pengembalian Terbaru</h3>
            <?php if (empty($histories)): ?>
                <p class="text-slate-400">Belum ada riwayat aset.</p>
            <?php else: ?>
                <?php foreach ($histories as $h): ?>
                    <div class="flex justify-between border-b border-pink-50 pb-1.5">
                        <span><strong><?= e($h['asset_code']) ?></strong> (<?= e($h['action_type']) ?>) — <?= e($h['employee_name'] ?: 'Gudang') ?>: <?= e($h['notes']) ?></span>
                        <span class="text-slate-400"><?= e(date('d/m/Y H:i', strtotime($h['action_date']))) ?></span>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
