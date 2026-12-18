<?php
/**
 * Paycloud HRIS — Secure File Upload Helper
 */

require_once __DIR__ . '/functions.php';

function handle_secure_upload(array $file, string $subDir, array $allowedExts = ['pdf', 'doc', 'docx']): array
{
    if (empty($file) || !isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'error' => 'Tidak ada file yang diunggah.'];
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Gagal mengunggah file (Kode error: ' . $file['error'] . ').'];
    }

    if ($file['size'] <= 0 || $file['size'] > MAX_UPLOAD_SIZE_BYTES) {
        return ['ok' => false, 'error' => 'Ukuran file harus antara 1 byte hingga 5 MB.'];
    }

    $originalName = basename($file['name']);
    $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedExts, true)) {
        return ['ok' => false, 'error' => 'Ekstensi file tidak diizinkan. Gunakan: ' . implode(', ', $allowedExts) . '.'];
    }

    $mimeMap = [
        'pdf'  => ['application/pdf'],
        'doc'  => ['application/msword', 'application/octet-stream'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
        'png'  => ['image/png'],
        'jpg'  => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'webp' => ['image/webp'],
    ];

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $detectedMime = $finfo->file($file['tmp_name']) ?: 'application/octet-stream';

    $allowedMimes = $mimeMap[$ext] ?? [];
    if (!empty($allowedMimes) && !in_array($detectedMime, $allowedMimes, true)) {
        return ['ok' => false, 'error' => "Tipe MIME file ({$detectedMime}) tidak sesuai dengan ekstensi .{$ext}."];
    }

    $targetDir = UPLOAD_PATH . DIRECTORY_SEPARATOR . trim($subDir, '/\\');
    if (!is_dir($targetDir) && !mkdir($targetDir, 0750, true)) {
        return ['ok' => false, 'error' => 'Gagal membuat direktori penyimpanan privat.'];
    }

    $uniqueName = bin2hex(random_bytes(16)) . '.' . $ext;
    $destPath = $targetDir . DIRECTORY_SEPARATOR . $uniqueName;

    if (!move_uploaded_file($file['tmp_name'], $destPath)) {
        return ['ok' => false, 'error' => 'Gagal menyimpan file ke server.'];
    }

    return [
        'ok'            => true,
        'relative_path' => trim($subDir, '/\\') . '/' . $uniqueName,
        'original_name' => $originalName,
        'mime_type'     => $detectedMime,
        'size'          => (int) $file['size'],
    ];
}
