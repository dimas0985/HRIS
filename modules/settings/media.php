<?php
/**
 * Paycloud HRIS — Protected Company Logo / Signature Image Reader
 */

require_once dirname(__DIR__, 2) . '/includes/middleware/role_guard.php';
$currentUser = guard_internal_any();
$pdo = get_pdo();

$type = ($_GET['type'] ?? 'logo') === 'signature' ? 'signature' : 'logo';
$settings = get_company_settings($pdo);
$relPath = $type === 'signature' ? ($settings['hr_signature_path'] ?? '') : ($settings['logo_path'] ?? '');

if ($relPath === '') {
    http_response_code(404);
    exit;
}

$fullPath = realpath(UPLOAD_PATH . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relPath));
$baseUploads = realpath(UPLOAD_PATH);
if (!$fullPath || !$baseUploads || strpos($fullPath, $baseUploads) !== 0 || !is_file($fullPath)) {
    http_response_code(404);
    exit;
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($fullPath) ?: 'image/png';
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($fullPath));
readfile($fullPath);
exit;
