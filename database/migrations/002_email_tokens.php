<?php
/**
 * Safe Migration 002 — Adds verification_expires_at to candidate_accounts if missing.
 */

function run_migration_002(PDO $pdo): bool
{
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'candidate_accounts' AND COLUMN_NAME = 'verification_expires_at'"
    );
    $stmt->execute();
    $exists = ((int) $stmt->fetchColumn()) > 0;

    if (!$exists) {
        $pdo->exec('ALTER TABLE `candidate_accounts` ADD COLUMN `verification_expires_at` DATETIME NULL AFTER `verification_token`');
        return true;
    }
    return false;
}

if (php_sapi_name() === 'cli' && realpath(__FILE__) === realpath($_SERVER['SCRIPT_FILENAME'] ?? '')) {
    require_once dirname(__DIR__, 2) . '/config/database.php';
    $added = run_migration_002(get_pdo());
    echo json_encode(['status' => 'ok', 'column_added' => $added]) . PHP_EOL;
}
