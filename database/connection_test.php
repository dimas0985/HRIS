<?php
/**
 * Paycloud HRIS — Database Connection & Schema Verification Script
 */

// This diagnostic can reveal database metadata and is intended for local CLI use only.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/config/database.php';

$requiredTables = [
    'users',
    'candidate_accounts',
    'job_vacancies',
    'candidates',
    'candidate_status_histories',
    'interview_schedules',
    'candidate_notifications',
    'activity_logs',
    'company_settings',
    'employees',
    'contract_histories',
    'performance_reviews',
    'ter_references',
    'payroll_components',
    'payroll_records',
    'payroll_details',
    'onboarding_boards',
    'onboarding_tasks',
    'offboarding_records',
    'offboarding_tasks',
    'company_assets',
    'asset_histories',
    'documents',
    'password_reset_tokens',
];

$report = [
    'connected'       => false,
    'database'        => get_db_config()['dbname'],
    'server_version'  => null,
    'tables_found'    => 0,
    'tables_missing'  => [],
    'ter_rows'        => 0,
    'vacancies_rows'  => 0,
    'super_admin_set' => false,
    'error'           => null,
];

try {
    $pdo = get_pdo();
    $report['connected'] = true;
    $report['server_version'] = $pdo->getAttribute(PDO::ATTR_SERVER_VERSION);

    $existing = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    $report['tables_found'] = count($existing);

    foreach ($requiredTables as $tbl) {
        if (!in_array($tbl, $existing, true)) {
            $report['tables_missing'][] = $tbl;
        }
    }

    if (empty($report['tables_missing'])) {
        $report['ter_rows'] = (int) $pdo->query('SELECT COUNT(*) FROM ter_references')->fetchColumn();
        $report['vacancies_rows'] = (int) $pdo->query('SELECT COUNT(*) FROM job_vacancies')->fetchColumn();
        $report['super_admin_set'] = ((int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'super_admin'")->fetchColumn()) > 0;
    }
} catch (Throwable $e) {
    $report['error'] = $e->getMessage();
}

if (php_sapi_name() === 'cli') {
    echo json_encode($report, JSON_PRETTY_PRINT) . PHP_EOL;
    exit($report['connected'] && empty($report['tables_missing']) ? 0 : 1);
}

header('Content-Type: application/json; charset=utf-8');
echo json_encode($report, JSON_PRETTY_PRINT);
