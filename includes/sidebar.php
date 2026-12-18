<?php
/**
 * Paycloud HRIS — Role-Aware Sidebar
 */
$role = $currentUser['role'] ?? '';
$isSuperAdmin = ($role === 'super_admin');
$isHrd = in_array($role, ['super_admin', 'staff_hrd'], true);
$isFinance = in_array($role, ['super_admin', 'finance'], true);

function nav_item_class(string $key, string $activeMenu): string
{
    $base = 'w-full flex items-center gap-3 px-5 py-2.5 text-xs sm:text-sm transition-colors ';
    return $base . ($key === $activeMenu ? 'nav-active' : 'text-slate-600 hover:bg-pink-50/60 hover:text-[#1E294B]');
}
?>
<aside id="sidebar" class="fixed inset-y-0 left-0 z-30 w-64 bg-white border-r border-pink-100 transform -translate-x-full transition-transform duration-200 ease-in-out lg:translate-x-0 lg:static lg:inset-0 flex flex-col shrink-0">
    <!-- Brand -->
    <div class="flex items-center justify-between h-16 px-5 border-b border-pink-100">
        <a href="<?= e(BASE_URL) ?>/index.php" class="flex items-center gap-2.5 min-w-0">
            <div class="w-9 h-9 rounded-xl bg-gradient-to-br from-pink-400 to-purple-500 flex items-center justify-center text-white font-extrabold shadow-sm shrink-0">
                <i class="fa-solid fa-cloud"></i>
            </div>
            <div class="truncate">
                <span class="text-base font-extrabold tracking-tight text-[#1E294B]">Pay<span class="text-pink-500">cloud</span></span>
                <span class="block text-[10px] font-semibold text-purple-500 -mt-1">HRIS Edition</span>
            </div>
        </a>
        <button onclick="toggleSidebar()" class="lg:hidden text-slate-500 hover:text-[#1E294B] p-1.5">
            <i class="fa-solid fa-xmark text-lg"></i>
        </button>
    </div>

    <!-- Navigation -->
    <nav class="flex-1 overflow-y-auto py-4 space-y-1">
        <div class="px-5 pb-1.5 text-[10px] font-bold text-pink-400 uppercase tracking-wider">Utama</div>
        <a href="<?= e(BASE_URL) ?>/index.php" class="<?= nav_item_class('dashboard', $activeMenu) ?>">
            <i class="fa-solid fa-chart-pie w-5 text-center text-pink-500"></i> Dashboard
        </a>

        <?php if ($isHrd): ?>
            <div class="px-5 pt-4 pb-1.5 text-[10px] font-bold text-pink-400 uppercase tracking-wider">Recruitment & SDM</div>
            <a href="<?= e(BASE_URL) ?>/modules/recruitment/index.php" class="<?= nav_item_class('recruitment', $activeMenu) ?>">
                <i class="fa-solid fa-user-plus w-5 text-center text-purple-500"></i> Recruitment
            </a>
            <a href="<?= e(BASE_URL) ?>/modules/recruitment/vacancies.php" class="<?= nav_item_class('vacancies', $activeMenu) ?>">
                <i class="fa-solid fa-briefcase w-5 text-center text-purple-500"></i> Lowongan Kerja
            </a>
            <a href="<?= e(BASE_URL) ?>/modules/employees/index.php" class="<?= nav_item_class('employees', $activeMenu) ?>">
                <i class="fa-solid fa-users w-5 text-center text-pink-500"></i> Karyawan
            </a>
            <a href="<?= e(BASE_URL) ?>/modules/contracts/index.php" class="<?= nav_item_class('contracts', $activeMenu) ?>">
                <i class="fa-solid fa-file-signature w-5 text-center text-purple-500"></i> Kontrak Kerja
            </a>
            <a href="<?= e(BASE_URL) ?>/modules/performance/index.php" class="<?= nav_item_class('performance', $activeMenu) ?>">
                <i class="fa-solid fa-star w-5 text-center text-amber-500"></i> Performance Review
            </a>
        <?php endif; ?>

        <?php if ($isFinance): ?>
            <div class="px-5 pt-4 pb-1.5 text-[10px] font-bold text-pink-400 uppercase tracking-wider">Kompensasi & Pajak</div>
            <a href="<?= e(BASE_URL) ?>/modules/payroll/index.php" class="<?= nav_item_class('payroll', $activeMenu) ?>">
                <i class="fa-solid fa-money-check-dollar w-5 text-center text-emerald-500"></i> Payroll & PPh 21
            </a>
        <?php endif; ?>

        <?php if ($isHrd): ?>
            <a href="<?= e(BASE_URL) ?>/modules/bpjs/index.php" class="<?= nav_item_class('bpjs', $activeMenu) ?>">
                <i class="fa-solid fa-shield-heart w-5 text-center text-rose-500"></i> BPJS Karyawan
            </a>

            <div class="px-5 pt-4 pb-1.5 text-[10px] font-bold text-pink-400 uppercase tracking-wider">Operasional HR</div>
            <a href="<?= e(BASE_URL) ?>/modules/onboarding/index.php" class="<?= nav_item_class('onboarding', $activeMenu) ?>">
                <i class="fa-solid fa-clipboard-list w-5 text-center text-purple-500"></i> Onboarding
            </a>
            <a href="<?= e(BASE_URL) ?>/modules/offboarding/index.php" class="<?= nav_item_class('offboarding', $activeMenu) ?>">
                <i class="fa-solid fa-door-open w-5 text-center text-rose-500"></i> Offboarding
            </a>
            <a href="<?= e(BASE_URL) ?>/modules/assets/index.php" class="<?= nav_item_class('assets', $activeMenu) ?>">
                <i class="fa-solid fa-laptop-code w-5 text-center text-indigo-500"></i> Aset Perusahaan
            </a>
        <?php endif; ?>

        <?php if ($isSuperAdmin): ?>
            <div class="px-5 pt-4 pb-1.5 text-[10px] font-bold text-pink-400 uppercase tracking-wider">Administrasi</div>
            <a href="<?= e(BASE_URL) ?>/modules/accounts/index.php" class="<?= nav_item_class('accounts', $activeMenu) ?>">
                <i class="fa-solid fa-user-gear w-5 text-center text-[#1E294B]"></i> Account Management
            </a>
            <a href="<?= e(BASE_URL) ?>/modules/settings/index.php" class="<?= nav_item_class('settings', $activeMenu) ?>">
                <i class="fa-solid fa-sliders w-5 text-center text-pink-500"></i> Company Settings
            </a>
            <a href="<?= e(BASE_URL) ?>/modules/activity_logs/index.php" class="<?= nav_item_class('activity_logs', $activeMenu) ?>">
                <i class="fa-solid fa-clock-rotate-left w-5 text-center text-purple-500"></i> Activity Logs
            </a>
        <?php endif; ?>
    </nav>

    <!-- User Profile Footer -->
    <div class="p-4 border-t border-pink-100 bg-pink-50/40">
        <div class="flex items-center gap-3">
            <div class="w-9 h-9 rounded-full bg-[#1E294B] text-white flex items-center justify-center font-bold text-xs shrink-0">
                <?= e(strtoupper(substr($currentUser['full_name'] ?? 'U', 0, 2))) ?>
            </div>
            <div class="overflow-hidden">
                <p class="text-xs font-bold text-[#1E294B] truncate"><?= e($currentUser['full_name'] ?? '') ?></p>
                <p class="text-[11px] font-semibold text-pink-600 truncate"><?= e(role_label($role)) ?></p>
            </div>
        </div>
    </div>
</aside>
