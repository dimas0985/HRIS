<?php
/**
 * Paycloud HRIS — Protected Document Download Endpoint
 * Accessible only to authorized HRD (super_admin, staff_hrd) or the owning candidate.
 */

require_once dirname(__DIR__, 2) . '/includes/middleware/role_guard.php';

$pdo = get_pdo();
$candId = (int) ($_GET['id'] ?? 0);
$docType = ($_GET['type'] ?? 'cv') === 'support' ? 'support' : 'cv';

if ($candId <= 0) {
    http_response_code(400);
    exit('Permintaan tidak valid.');
}

$internal = internal_user();
$candidate = candidate_user();

$authorized = false;
if ($internal && in_array($internal['role'], ['super_admin', 'staff_hrd'], true)) {
    $authorized = true;
}

$stmt = $pdo->prepare('SELECT id, candidate_account_id, cv_path, cv_original_name, cv_mime_type, support_doc_path, support_doc_original_name FROM candidates WHERE id = ? LIMIT 1');
$stmt->execute([$candId]);
$row = $stmt->fetch();

if (!$row) {
    http_response_code(404);
    exit('Dokumen lamaran tidak ditemukan.');
}

if (!$authorized && $candidate && (int) $row['candidate_account_id'] === (int) $candidate['id']) {
    $authorized = true;
}

if (!$authorized) {
    http_response_code(403);
    exit('Anda tidak memiliki izin untuk mengunduh dokumen ini.');
}

$relPath = $docType === 'support' ? $row['support_doc_path'] : $row['cv_path'];
$origName = $docType === 'support' ? ($row['support_doc_original_name'] ?: 'dokumen_pendukung') : ($row['cv_original_name'] ?: 'cv_kandidat.pdf');

if (empty($relPath)) {
    http_response_code(404);
    exit('File belum tersedia.');
}

$fullPath = realpath(UPLOAD_PATH . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relPath));
$baseUploads = realpath(UPLOAD_PATH);

if (!$fullPath || !$baseUploads || strpos($fullPath, $baseUploads) !== 0 || !is_file($fullPath)) {
    http_response_code(404);
    exit('File fisik tidak ditemukan di server.');
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($fullPath) ?: 'application/octet-stream';
$safeName = preg_replace('/[^a-zA-Z0-9._-]/', '_', $origName);

header('Content-Type: ' . $mime);
header('Content-Disposition: inline; filename="' . $safeName . '"');
header('Content-Length: ' . filesize($fullPath));
header('X-Content-Type-Options: nosniff');
readfile($fullPath);
exit;
