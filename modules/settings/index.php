<?php
/**
 * Paycloud HRIS — Company Settings Module (Super Admin HRD Only)
 */

require_once dirname(__DIR__, 2) . '/includes/middleware/role_guard.php';
require_once dirname(__DIR__, 2) . '/includes/upload_helper.php';

$currentUser = guard_super_admin();
$pdo = get_pdo();
$settings = get_company_settings($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        flash_set('error', 'Token keamanan tidak valid.');
        redirect('modules/settings/index.php');
    }

    $name = trim($_POST['company_name'] ?? 'Paycloud');
    $email = trim($_POST['company_email'] ?? '');
    $phone = trim($_POST['company_phone'] ?? '');
    $address = trim($_POST['company_address'] ?? '');
    $info = trim($_POST['company_info'] ?? '');
    $sigName = trim($_POST['hr_signatory_name'] ?? 'Super Admin HRD');
    $sigTitle = trim($_POST['hr_signatory_title'] ?? 'HR Manager');

    $logoPath = $settings['logo_path'] ?? null;
    if (!empty($_FILES['logo_file']['name'])) {
        $up = handle_secure_upload($_FILES['logo_file'], 'company', ['png', 'jpg', 'jpeg', 'webp']);
        if (!$up['ok']) {
            flash_set('error', 'Upload logo gagal: ' . $up['error']);
            redirect('modules/settings/index.php');
        }
        $logoPath = $up['relative_path'];
    }

    $sigPath = $settings['hr_signature_path'] ?? null;
    if (!empty($_FILES['signature_file']['name'])) {
        $upSig = handle_secure_upload($_FILES['signature_file'], 'company', ['png', 'jpg', 'jpeg', 'webp']);
        if (!$upSig['ok']) {
            flash_set('error', 'Upload tanda tangan gagal: ' . $upSig['error']);
            redirect('modules/settings/index.php');
        }
        $sigPath = $upSig['relative_path'];
    }

    $pdo->prepare(
        'UPDATE company_settings
         SET company_name = ?, company_email = ?, company_phone = ?, company_address = ?, company_info = ?,
             logo_path = ?, hr_signatory_name = ?, hr_signatory_title = ?, hr_signature_path = ?
         WHERE id = ?'
    )->execute([$name, $email, $phone, $address, $info, $logoPath, $sigName, $sigTitle, $sigPath, $settings['id'] ?? 1]);

    log_activity($pdo, 'internal', $currentUser['id'], 'UPDATE_SETTINGS', 'settings', "Memperbarui pengaturan perusahaan ({$name}).");
    flash_set('success', 'Pengaturan perusahaan berhasil disimpan dan diterapkan pada dokumen & slip gaji.');
    redirect('modules/settings/index.php');
}

$pageTitle = 'Company Settings';
$activeMenu = 'settings';
include dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="max-w-3xl bg-white rounded-2xl border border-pink-100 shadow-sm p-6 sm:p-8 space-y-5">
    <div>
        <h2 class="text-base font-extrabold text-[#1E294B]">Identitas Perusahaan & Slip Gaji</h2>
        <p class="text-xs text-slate-500">Perubahan akan langsung digunakan pada Slip Gaji PDF, Exit Clearance, dan header sistem.</p>
    </div>

    <form method="POST" enctype="multipart/form-data" class="space-y-4 text-xs sm:text-sm">
        <?= csrf_field() ?>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="block font-bold text-slate-700 mb-1">Nama Perusahaan *</label>
                <input type="text" name="company_name" required value="<?= e($settings['company_name']) ?>" class="w-full px-3.5 py-2 rounded-xl border border-pink-200">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Email Perusahaan</label>
                <input type="email" name="company_email" value="<?= e($settings['company_email']) ?>" class="w-full px-3.5 py-2 rounded-xl border border-pink-200">
            </div>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="block font-bold text-slate-700 mb-1">Nomor Telepon</label>
                <input type="text" name="company_phone" value="<?= e($settings['company_phone']) ?>" class="w-full px-3.5 py-2 rounded-xl border border-pink-200">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Alamat Perusahaan</label>
                <input type="text" name="company_address" value="<?= e($settings['company_address']) ?>" class="w-full px-3.5 py-2 rounded-xl border border-pink-200">
            </div>
        </div>
        <div>
            <label class="block font-bold text-slate-700 mb-1">Informasi Perusahaan</label>
            <textarea name="company_info" rows="2" class="w-full px-3.5 py-2 rounded-xl border border-pink-200"><?= e($settings['company_info']) ?></textarea>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-2 border-t border-pink-100">
            <div>
                <label class="block font-bold text-slate-700 mb-1">Nama Penandatangan Slip Gaji</label>
                <input type="text" name="hr_signatory_name" value="<?= e($settings['hr_signatory_name']) ?>" class="w-full px-3.5 py-2 rounded-xl border border-pink-200">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Jabatan Penandatangan</label>
                <input type="text" name="hr_signatory_title" value="<?= e($settings['hr_signatory_title']) ?>" class="w-full px-3.5 py-2 rounded-xl border border-pink-200">
            </div>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 p-4 rounded-2xl bg-pink-50/50 border border-pink-100">
            <div class="space-y-2">
                <label class="block font-bold text-slate-700">Logo Perusahaan (PNG/JPG)</label>
                <input type="file" name="logo_file" accept=".png,.jpg,.jpeg,.webp" class="block w-full text-xs">
                <?php if (!empty($settings['logo_path'])): ?>
                    <img src="<?= e(BASE_URL) ?>/modules/settings/media.php?type=logo" alt="Logo" class="h-12 object-contain bg-white p-1 rounded border border-pink-100">
                <?php endif; ?>
            </div>
            <div class="space-y-2">
                <label class="block font-bold text-slate-700">Tanda Tangan Digital HRD (PNG/JPG)</label>
                <input type="file" name="signature_file" accept=".png,.jpg,.jpeg,.webp" class="block w-full text-xs">
                <?php if (!empty($settings['hr_signature_path'])): ?>
                    <img src="<?= e(BASE_URL) ?>/modules/settings/media.php?type=signature" alt="TTD" class="h-12 object-contain bg-white p-1 rounded border border-pink-100">
                <?php endif; ?>
            </div>
        </div>
        <button type="submit" class="px-6 py-2.5 rounded-xl bg-[#1E294B] hover:bg-slate-800 text-white font-bold shadow-sm">
            Simpan Pengaturan
        </button>
    </form>
</div>

<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
