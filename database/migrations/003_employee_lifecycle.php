<?php
/** Safe migration 003: employee archive and resignation history. */
function run_migration_003(PDO $pdo): array
{
    $check = $pdo->query("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='employees' AND COLUMN_NAME='archived_at'");
    $columnAdded = !(int)$check->fetchColumn();
    if ($columnAdded) $pdo->exec('ALTER TABLE employees ADD COLUMN archived_at DATETIME NULL DEFAULT NULL AFTER updated_at');

    $pdo->exec("CREATE TABLE IF NOT EXISTS employee_resignations (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        employee_id INT UNSIGNED NOT NULL,
        request_date DATE NOT NULL,
        effective_date DATE NOT NULL,
        reason ENUM('Keinginan pribadi','Mendapatkan pekerjaan baru','Melanjutkan pendidikan','Alasan keluarga','Tidak dapat melanjutkan pekerjaan','Alasan lainnya') NOT NULL,
        hr_notes TEXT NULL,
        status ENUM('Recorded','Cancelled') NOT NULL DEFAULT 'Recorded',
        employment_status_before VARCHAR(30) NOT NULL,
        employment_status_after VARCHAR(30) NOT NULL DEFAULT 'Resigned',
        recorded_by INT UNSIGNED NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_resignation_employee_date (employee_id,effective_date),
        CONSTRAINT fk_resignation_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
        CONSTRAINT fk_resignation_user FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    return ['archived_at_added'=>$columnAdded,'resignation_table_ready'=>true];
}
