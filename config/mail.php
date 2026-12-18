<?php
/**
 * Paycloud HRIS — SMTP Configuration Helper
 * Reads SMTP credentials purely from environment variables / .env.
 */

require_once __DIR__ . '/app.php';

function get_smtp_config(): array
{
    return [
        'enabled'    => env_bool('SMTP_ENABLED', false),
        'host'       => trim((string) env_get('SMTP_HOST', '')),
        'port'       => (int) env_get('SMTP_PORT', '587'),
        'encryption' => strtolower(trim((string) env_get('SMTP_ENCRYPTION', 'tls'))), // ssl, tls, or none
        'username'   => trim((string) env_get('SMTP_USERNAME', '')),
        'password'   => (string) env_get('SMTP_PASSWORD', ''),
        'from_email' => trim((string) env_get('SMTP_FROM_EMAIL', '')),
        'from_name'  => trim((string) env_get('SMTP_FROM_NAME', 'Paycloud HRIS')),
    ];
}

function is_smtp_configured(): bool
{
    $cfg = get_smtp_config();
    if (!$cfg['enabled']) {
        return false;
    }
    return $cfg['host'] !== ''
        && $cfg['port'] > 0
        && $cfg['username'] !== ''
        && $cfg['password'] !== ''
        && filter_var($cfg['from_email'], FILTER_VALIDATE_EMAIL) !== false;
}
