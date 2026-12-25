<?php
/** Safe migration 004: stores HK snapshot for new payroll calculations. */
function run_migration_004(PDO $pdo): bool
{
    $stmt=$pdo->query("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='payroll_records' AND COLUMN_NAME='work_days'");
    if ((int)$stmt->fetchColumn()) return false;
    $pdo->exec('ALTER TABLE payroll_records ADD COLUMN work_days DECIMAL(5,2) NOT NULL DEFAULT 20.00 AFTER deductions');
    return true;
}
