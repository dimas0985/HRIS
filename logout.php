<?php
require_once __DIR__ . '/includes/auth.php';
$pdo = get_pdo();
internal_logout($pdo);
flash_set('success', 'Anda telah keluar dari portal internal.');
redirect('login.php');
