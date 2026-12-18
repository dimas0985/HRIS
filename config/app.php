<?php
/**
 * Paycloud HRIS — Application Configuration
 * Compatible with XAMPP local & cPanel shared hosting.
 */

if (!defined('PAYCLOUD_INIT')) {
    define('PAYCLOUD_INIT', true);
}

// Timezone
date_default_timezone_set('Asia/Jakarta');

// Application Root Path
define('BASE_PATH', dirname(__DIR__));
define('UPLOAD_PATH', BASE_PATH . DIRECTORY_SEPARATOR . 'uploads');
define('CONFIG_PATH', BASE_PATH . DIRECTORY_SEPARATOR . 'config');

// Load .env if present (never overrides existing server/cPanel env vars)
require_once CONFIG_PATH . '/env.php';
load_env_file(BASE_PATH . DIRECTORY_SEPARATOR . '.env');

// Auto-detect Base URL safely for both XAMPP (/HRIS) and cPanel root domain
function paycloud_base_url(): string
{
    $configuredUrl = trim((string) env_get('APP_URL', ''));
    if ($configuredUrl !== '') {
        return rtrim($configuredUrl, '/');
    }
    if (php_sapi_name() === 'cli') {
        return 'http://localhost/HRIS';
    }
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443)
        || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
    $scheme = $isHttps ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';

    // Determine project subfolder relative to DOCUMENT_ROOT
    $docRoot = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');
    $baseDir = str_replace('\\', '/', realpath(BASE_PATH) ?: '');
    $subPath = '';
    if ($docRoot !== '' && $baseDir !== '' && strpos($baseDir, $docRoot) === 0) {
        $subPath = substr($baseDir, strlen($docRoot));
    }
    $subPath = '/' . trim($subPath, '/');
    if ($subPath === '/') {
        $subPath = '';
    }
    return $scheme . '://' . $host . $subPath;
}

define('BASE_URL', paycloud_base_url());

// Security & Session Constants
define('SESSION_TIMEOUT_SECONDS', 3600); // 60 minutes
define('MAX_LOGIN_ATTEMPTS', 5);
define('LOGIN_LOCKOUT_MINUTES', 15);
define('MAX_UPLOAD_SIZE_BYTES', 5 * 1024 * 1024); // 5 MB

// App Branding Defaults
define('APP_NAME', 'Paycloud HRIS');
define('APP_EDITION', 'Cute Professional Edition');
