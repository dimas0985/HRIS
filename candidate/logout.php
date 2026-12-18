<?php
require_once dirname(__DIR__) . '/includes/candidate_auth.php';
$pdo = get_pdo();
candidate_logout($pdo);
flash_set('success', 'Anda telah keluar dari portal kandidat.');
redirect('candidate/login.php');
