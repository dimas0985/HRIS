<?php
/**
 * Paycloud HRIS — Protected Employee & Contract Document Download
 */

require_once dirname(__DIR__, 2) . '/includes/middleware/role_guard.php';
$currentUser = guard_hrd();
$pdo = get_pdo();

$docId = (int) ($_GET['doc_id'] ?? 0);
$contractId = (int) ($_GET['contract_id'] ?? 0);

$relPath = '';
$origName = 'document.pdf';

if ($docId > 0) {
    $st = $pdo->prepare('SELECT file_path, original_name FROM documents WHERE id = ? LIMIT 1');
    $st->execute([$docId]);
    $row = $st->fetch();
    if ($row) {
        $relPath = $row['file_path'];
        $origName = $row['original_name'];
    }
} elseif ($contractId > 0) {
    $st = $pdo->prepare('SELECT document_path, document_original_name FROM contract_histories WHERE id = ? LIMIT 1');
    $st->execute([$contractId]);
    $row = $st->fetch();
    if ($row) {
        $relPath = $row['document_path'] ?? '';
        $origName = $row['document_original_name'] ?: 'kontrak.pdf';
    }
}

if ($relPath === '') {
    http_response_code(404);
    exit('Dokumen tidak ditemukan.');
}

$fullPath = realpath(UPLOAD_PATH . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relPath));
$baseUploads = realpath(UPLOAD_PATH);
if (!$fullPath || !$baseUploads || strpos($fullPath, $baseUploads) !== 0 || !is_file($fullPath)) {
    http_response_code(404);
    exit('File fisik tidak ditemukan.');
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
