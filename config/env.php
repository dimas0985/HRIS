<?php
/**
 * Paycloud HRIS — Lightweight .env Loader
 * Reads BASE_PATH/.env without overwriting existing server/cPanel environment variables.
 */

function load_env_file(string $filePath): void
{
    static $loaded = false;
    if ($loaded || !is_file($filePath) || !is_readable($filePath)) {
        return;
    }
    $loaded = true;

    $lines = file($filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return;
    }

    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '#')) {
            continue;
        }
        $eqPos = strpos($trimmed, '=');
        if ($eqPos === false) {
            continue;
        }
        $key = trim(substr($trimmed, 0, $eqPos));
        $val = trim(substr($trimmed, $eqPos + 1));

        // Strip surrounding single or double quotes
        if (strlen($val) >= 2 && (
            ($val[0] === '"' && $val[strlen($val) - 1] === '"') ||
            ($val[0] === "'" && $val[strlen($val) - 1] === "'")
        )) {
            $val = substr($val, 1, -1);
        }

        if ($key !== '' && getenv($key) === false && !array_key_exists($key, $_ENV)) {
            $_ENV[$key] = $val;
            $_SERVER[$key] = $val;
            @putenv("{$key}={$val}");
        }
    }
}

function env_get(string $key, ?string $default = null): ?string
{
    $val = getenv($key);
    if ($val !== false) {
        return (string) $val;
    }
    if (isset($_ENV[$key])) {
        return (string) $_ENV[$key];
    }
    if (isset($_SERVER[$key])) {
        return (string) $_SERVER[$key];
    }
    return $default;
}

function env_bool(string $key, bool $default = false): bool
{
    $val = env_get($key);
    if ($val === null || $val === '') {
        return $default;
    }
    return in_array(strtolower(trim($val)), ['1', 'true', 'yes', 'on'], true);
}
