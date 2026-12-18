<?php
/**
 * Safe Migration 001 — Verifies & applies base tables without destroying existing data.
 */

function run_migration_001(PDO $pdo): array
{
    $sqlFile = dirname(__DIR__) . '/database.sql';
    if (!file_exists($sqlFile)) {
        throw new RuntimeException('File database.sql tidak ditemukan.');
    }

    $sqlContent = file_get_contents($sqlFile);
    // Strip single-line comments and split by semicolon safely
    $lines = explode("\n", $sqlContent);
    $cleanLines = [];
    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || strpos($trimmed, '--') === 0) {
            continue;
        }
        $cleanLines[] = $line;
    }
    $cleanSql = implode("\n", $cleanLines);
    $statements = array_filter(array_map('trim', explode(';', $cleanSql)));

    $executed = 0;
    foreach ($statements as $stmt) {
        if ($stmt === '') {
            continue;
        }
        // Safety guard: never allow destructive statements automatically
        if (preg_match('/^\s*(DROP\s+DATABASE|DROP\s+TABLE|TRUNCATE)\b/i', $stmt)) {
            continue;
        }
        $pdo->exec($stmt);
        $executed++;
    }

    return ['executed_statements' => $executed];
}
