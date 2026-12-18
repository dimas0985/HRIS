<?php
/**
 * Shared Candidate Portal Navigation (Cute Professional Edition)
 */
$candNavActive = $candNavActive ?? 'dashboard';
?>
<header class="bg-white/95 backdrop-blur border-b border-pink-100 sticky top-0 z-20">
    <div class="max-w-6xl mx-auto px-4 sm:px-6 h-16 flex items-center justify-between gap-4">
        <a href="<?= e(BASE_URL) ?>/candidate/dashboard.php" class="flex items-center gap-2.5 shrink-0">
            <div class="w-9 h-9 rounded-xl bg-gradient-to-br from-pink-500 to-purple-500 text-white flex items-center justify-center font-extrabold shadow-sm">
                <i class="fa-solid fa-cloud"></i>
            </div>
            <div>
                <span class="text-base font-extrabold text-[#1E294B]">Pay<span class="text-pink-500">cloud</span></span>
                <span class="block text-[10px] font-semibold text-purple-500 -mt-1">Portal Kandidat</span>
            </div>
        </a>

        <nav class="hidden md:flex items-center gap-1 text-xs font-bold">
            <a href="<?= e(BASE_URL) ?>/candidate/dashboard.php"
               class="px-3.5 py-2 rounded-xl transition <?= $candNavActive === 'dashboard' ? 'bg-pink-50 text-pink-700' : 'text-slate-600 hover:bg-pink-50/50' ?>">
                <i class="fa-solid fa-house mr-1"></i> Dashboard
            </a>
            <a href="<?= e(BASE_URL) ?>/candidate/apply.php"
               class="px-3.5 py-2 rounded-xl transition <?= $candNavActive === 'apply' ? 'bg-pink-50 text-pink-700' : 'text-slate-600 hover:bg-pink-50/50' ?>">
                <i class="fa-solid fa-paper-plane mr-1"></i> Lamar Posisi
            </a>
            <a href="<?= e(BASE_URL) ?>/candidate/applications.php"
               class="px-3.5 py-2 rounded-xl transition <?= $candNavActive === 'applications' ? 'bg-pink-50 text-pink-700' : 'text-slate-600 hover:bg-pink-50/50' ?>">
                <i class="fa-solid fa-folder-open mr-1"></i> Lamaran Saya
            </a>
            <a href="<?= e(BASE_URL) ?>/candidate/profile.php"
               class="px-3.5 py-2 rounded-xl transition <?= $candNavActive === 'profile' ? 'bg-pink-50 text-pink-700' : 'text-slate-600 hover:bg-pink-50/50' ?>">
                <i class="fa-solid fa-user mr-1"></i> Profil
            </a>
        </nav>

        <div class="flex items-center gap-2.5 shrink-0">
            <span class="hidden sm:inline text-xs font-semibold text-slate-600">
                Halo, <strong class="text-[#1E294B]"><?= e($candUser['full_name']) ?></strong>
            </span>
            <a href="<?= e(BASE_URL) ?>/candidate/logout.php"
               class="px-3.5 py-2 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-xs font-bold transition">
                <i class="fa-solid fa-right-from-bracket mr-1"></i> Keluar
            </a>
        </div>
    </div>
    <!-- Mobile Nav -->
    <div class="md:hidden border-t border-pink-50 px-4 py-2 flex items-center justify-around text-[11px] font-bold bg-pink-50/30">
        <a href="<?= e(BASE_URL) ?>/candidate/dashboard.php" class="<?= $candNavActive === 'dashboard' ? 'text-pink-600' : 'text-slate-600' ?>">Dashboard</a>
        <a href="<?= e(BASE_URL) ?>/candidate/apply.php" class="<?= $candNavActive === 'apply' ? 'text-pink-600' : 'text-slate-600' ?>">Lamar</a>
        <a href="<?= e(BASE_URL) ?>/candidate/applications.php" class="<?= $candNavActive === 'applications' ? 'text-pink-600' : 'text-slate-600' ?>">Lamaran</a>
        <a href="<?= e(BASE_URL) ?>/candidate/profile.php" class="<?= $candNavActive === 'profile' ? 'text-pink-600' : 'text-slate-600' ?>">Profil</a>
    </div>
</header>
