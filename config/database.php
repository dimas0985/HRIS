<?php
/**
 * Paycloud HRIS — Database Configuration & PDO Helper
 * Reads credentials from environment variables or config/database.local.php (never commit secrets).
 */

require_once __DIR__ . '/app.php';

function get_db_config(): array
{
    $localFile = __DIR__ . '/database.local.php';
    if (file_exists($localFile)) {
        $cfg = require $localFile;
        if (is_array($cfg)) {
            return [
                'host'     => $cfg['host'] ?? '127.0.0.1',
                'port'     => $cfg['port'] ?? '3306',
                'dbname'   => $cfg['dbname'] ?? 'paycloud_hris',
                'username' => $cfg['username'] ?? 'root',
                'password' => $cfg['password'] ?? '',
                'charset'  => $cfg['charset'] ?? 'utf8mb4',
            ];
        }
    }

    return [
        'host'     => getenv('DB_HOST') ?: '127.0.0.1',
        'port'     => getenv('DB_PORT') ?: '3306',
        'dbname'   => getenv('DB_NAME') ?: 'paycloud_hris',
        'username' => getenv('DB_USER') ?: 'root',
        'password' => getenv('DB_PASS') ?: '',
        'charset'  => 'utf8mb4',
    ];
}

/**
 * Connect to MySQL server (without selecting database) for safe database creation.
 */
function get_server_pdo(): PDO
{
    $cfg = get_db_config();
    $dsn = sprintf('mysql:host=%s;port=%s;charset=%s', $cfg['host'], $cfg['port'], $cfg['charset']);
    return new PDO($dsn, $cfg['username'], $cfg['password'], [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
}

/**
 * Get singleton PDO connection to paycloud_hris database.
 */
function get_pdo(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $cfg = get_db_config();
    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        $cfg['host'],
        $cfg['port'],
        $cfg['dbname'],
        $cfg['charset']
    );

    $pdo = new PDO($dsn, $cfg['username'], $cfg['password'], [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);

    return $pdo;
}
