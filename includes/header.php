<?php
/**
 * Paycloud HRIS — Internal Layout Header (Cute Professional Edition)
 */
if (!defined('PAYCLOUD_INIT')) {
    require_once __DIR__ . '/middleware/role_guard.php';
}
$currentUser = $currentUser ?? require_internal_login();
$pdo = $pdo ?? get_pdo();
$companySettings = get_company_settings($pdo);
$pageTitle = $pageTitle ?? 'Dashboard';
$activeMenu = $activeMenu ?? 'dashboard';
$flash = flash_get();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> — <?= e($companySettings['company_name'] ?? 'Paycloud') ?> HRIS</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background-color: #FFFDF9;
            color: #1E294B;
        }
        .nav-active {
            background: linear-gradient(90deg, #FDF2F8 0%, #F3E8FF 100%);
            color: #1E294B;
            border-right: 3px solid #EC4899;
            font-weight: 700;
        }
        ::-webkit-scrollbar { width: 6px; height: 6px; }
        ::-webkit-scrollbar-track { background: #FFFDF9; }
        ::-webkit-scrollbar-thumb { background: #FBCFE8; border-radius: 4px; }
        ::-webkit-scrollbar-thumb:hover { background: #F472B6; }
    </style>
</head>
<body class="antialiased overflow-x-hidden">
<div class="flex h-screen overflow-hidden">
    <!-- Mobile Backdrop -->
    <div id="sidebarBackdrop" onclick="toggleSidebar()" class="fixed inset-0 bg-[#1E294B]/40 backdrop-blur-xs z-20 hidden lg:hidden"></div>

    <?php include __DIR__ . '/sidebar.php'; ?>

    <div class="flex-1 flex flex-col overflow-hidden min-w-0">
        <!-- Top Header -->
        <header class="h-16 bg-white/90 backdrop-blur border-b border-pink-100 flex items-center justify-between px-4 sm:px-6 z-10 shrink-0">
            <div class="flex items-center gap-3 min-w-0">
                <button onclick="toggleSidebar()" class="lg:hidden p-2 rounded-xl text-[#1E294B] hover:bg-pink-50">
                    <i class="fa-solid fa-bars text-lg"></i>
                </button>
                <div class="truncate">
                    <h1 class="text-base sm:text-xl font-extrabold text-[#1E294B] truncate"><?= e($pageTitle) ?></h1>
                    <p class="text-[11px] text-slate-500 hidden sm:block">
                        <?= e($companySettings['company_name'] ?? 'Paycloud') ?> • Cute Professional HRIS
                    </p>
                </div>
            </div>

            <div class="flex items-center gap-3 shrink-0">
                <span class="hidden md:inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-bold bg-purple-50 text-purple-800 border border-purple-200">
                    <i class="fa-solid fa-shield-halved text-pink-500"></i>
                    <?= e(role_label($currentUser['role'])) ?>
                </span>
                <a href="<?= e(BASE_URL) ?>/logout.php"
                   class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-xs font-bold transition">
                    <i class="fa-solid fa-right-from-bracket"></i>
                    <span class="hidden sm:inline">Keluar</span>
                </a>
            </div>
        </header>

        <!-- Main Scrollable Area -->
        <main class="flex-1 overflow-y-auto p-4 sm:p-6 space-y-6">
            <?php if ($flash): ?>
                <?php
                $flashStyles = match ($flash['type']) {
                    'success' => 'bg-emerald-50 border-emerald-200 text-emerald-800',
                    'error'   => 'bg-rose-50 border-rose-200 text-rose-800',
                    'warning' => 'bg-amber-50 border-amber-200 text-amber-800',
                    default   => 'bg-purple-50 border-purple-200 text-purple-800',
                };
                ?>
                <div class="p-4 rounded-2xl border <?= $flashStyles ?> text-xs sm:text-sm font-medium flex items-center justify-between gap-3">
                    <span><?= e($flash['message']) ?></span>
                    <button onclick="this.parentElement.remove()" class="text-xs opacity-60 hover:opacity-100"><i class="fa-solid fa-xmark"></i></button>
                </div>
            <?php endif; ?>
