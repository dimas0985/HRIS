<?php
/**
 * Paycloud HRIS — Employee Contract History Timeline
 */

require_once dirname(__DIR__, 2) . '/includes/middleware/role_guard.php';
$currentUser = guard_hrd();
$pdo = get_pdo();

$empId = (int) ($_GET['employee_id'] ?? 0);
$stEmp = $pdo->prepare('SELECT * FROM employees WHERE id = ? LIMIT 1');
$stEmp->execute([$empId]);
$emp = $stEmp->fetch();

if (!$emp) {
    http_response_code(404);
    exit('Karyawan tidak ditemukan.');
}

$stHist = $pdo->prepare(
    'SELECT ch.*, u.full_name AS creator_name
     FROM contract_histories ch
     LEFT JOIN users u ON u.id = ch.created_by
     WHERE ch.employee_id = ?
     ORDER BY ch.start_date DESC, ch.id DESC'
);
$stHist->execute([$empId]);
$histories = $stHist->fetchAll();

$pageTitle = 'Riwayat Kontrak — ' . $emp['full_name'];
$activeMenu = 'contracts';
include dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="flex items-center justify-between">
    <a href="<?= e(BASE_URL) ?>/modules/contracts/index.php" class="text-xs font-bold text-pink-600 hover:underline">← Kembali ke Manajemen Kontrak</a>
    <a href="<?= e(BASE_URL) ?>/modules/employees/detail.php?id=<?= (int) $emp['id'] ?>" class="text-xs font-bold text-purple-700 hover:underline">Lihat Profil Karyawan →</a>
</div>

<div class="bg-white rounded-2xl border border-pink-100 shadow-sm p-6 space-y-4">
    <div>
        <h2 class="text-base font-extrabold text-[#1E294B]"><?= e($emp['full_name']) ?> (<?= e($emp['employee_code']) ?>)</h2>
        <p class="text-xs text-slate-500"><?= e($emp['position']) ?> • <?= e($emp['department']) ?></p>
    </div>

    <div class="space-y-3">
        <?php foreach ($histories as $h): ?>
            <div class="p-4 rounded-2xl border border-pink-100 bg-pink-50/30 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs">
                <div class="space-y-1">
                    <div class="flex items-center gap-2">
                        <span class="font-extrabold text-[#1E294B] text-sm"><?= e($h['contract_type']) ?></span>
                        <span class="px-2.5 py-0.5 rounded-full font-bold <?= $h['status'] === 'Active' ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-700' ?>">
                            <?= e($h['status']) ?>
                        </span>
                    </div>
                    <p class="text-slate-600">Periode: <strong><?= e(format_date_id($h['start_date'])) ?></strong> s/d <strong><?= e($h['end_date'] ? format_date_id($h['end_date']) : 'Tidak Terbatas') ?></strong></p>
                    <?php if (!empty($h['notes'])): ?>
                        <p class="text-slate-500 italic"><?= e($h['notes']) ?></p>
                    <?php endif; ?>
                </div>
                <?php if (!empty($h['document_path'])): ?>
                    <a href="<?= e(BASE_URL) ?>/modules/employees/download_doc.php?contract_id=<?= (int) $h['id'] ?>" target="_blank"
                       class="px-3.5 py-2 rounded-xl bg-white border border-pink-200 text-pink-700 font-bold self-start sm:self-center">
                        <i class="fa-solid fa-file-pdf mr-1"></i> Unduh Dokumen
                    </a>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
