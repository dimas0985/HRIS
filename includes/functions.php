<?php
/**
 * Paycloud HRIS — Common Helpers & Security Utilities
 */

require_once dirname(__DIR__) . '/config/database.php';

function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443);

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function csrf_token(): string
{
    start_secure_session();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(?string $token): bool
{
    start_secure_session();
    if (empty($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

function flash_set(string $type, string $message): void
{
    start_secure_session();
    $_SESSION['flash_message'] = [
        'type'    => $type, // success, error, warning, info
        'message' => $message,
    ];
}

function flash_get(): ?array
{
    start_secure_session();
    if (empty($_SESSION['flash_message'])) {
        return null;
    }
    $msg = $_SESSION['flash_message'];
    unset($_SESSION['flash_message']);
    return $msg;
}

function redirect(string $path): void
{
    if (preg_match('#^https?://#i', $path)) {
        header('Location: ' . $path);
    } else {
        $clean = ltrim($path, '/');
        header('Location: ' . BASE_URL . '/' . $clean);
    }
    exit;
}

function log_activity(
    PDO $pdo,
    string $actorType,
    ?int $actorId,
    string $actionType,
    string $module,
    string $description
): void {
    try {
        $userId = ($actorType === 'internal') ? $actorId : null;
        $stmt = $pdo->prepare(
            'INSERT INTO activity_logs (user_id, actor_type, actor_id, action_type, module, description, ip_address, user_agent)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $userId,
            $actorType,
            $actorId,
            substr($actionType, 0, 80),
            substr($module, 0, 80),
            $description,
            $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1',
            substr($_SERVER['HTTP_USER_AGENT'] ?? 'CLI', 0, 250),
        ]);
    } catch (Throwable $e) {
        // Do not break primary flow if activity logging fails
    }
}

function get_company_settings(PDO $pdo): array
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }
    try {
        $row = $pdo->query('SELECT * FROM company_settings ORDER BY id ASC LIMIT 1')->fetch();
        if ($row) {
            $cached = $row;
            return $cached;
        }
    } catch (Throwable $e) {
        // Fallback below
    }
    return [
        'company_name'       => 'Paycloud',
        'company_email'      => 'hr@paycloud.id',
        'company_phone'      => '-',
        'company_address'    => 'Jakarta, Indonesia',
        'company_info'       => 'Paycloud HRIS — Cute Professional Edition',
        'logo_path'          => null,
        'hr_signatory_name'  => 'Super Admin HRD',
        'hr_signatory_title' => 'HR Manager',
        'hr_signature_path'  => null,
    ];
}

function format_rupiah(float $amount): string
{
    return 'Rp ' . number_format($amount, 0, ',', '.');
}

function format_date_id(?string $dateStr): string
{
    if (empty($dateStr)) {
        return '-';
    }
    $ts = strtotime($dateStr);
    if ($ts === false) {
        return '-';
    }
    $months = [
        1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
        'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des',
    ];
    $m = (int) date('n', $ts);
    return date('d', $ts) . ' ' . ($months[$m] ?? date('M', $ts)) . ' ' . date('Y', $ts);
}
