-- Employee lifecycle additions. Run once against the existing database.
ALTER TABLE employees
    ADD COLUMN archived_at DATETIME NULL DEFAULT NULL AFTER updated_at;

CREATE TABLE IF NOT EXISTS employee_resignations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    employee_id INT UNSIGNED NOT NULL,
    request_date DATE NOT NULL,
    effective_date DATE NOT NULL,
    reason ENUM('Keinginan pribadi', 'Mendapatkan pekerjaan baru', 'Melanjutkan pendidikan', 'Alasan keluarga', 'Tidak dapat melanjutkan pekerjaan', 'Alasan lainnya') NOT NULL,
    hr_notes TEXT NULL,
    status ENUM('Recorded', 'Cancelled') NOT NULL DEFAULT 'Recorded',
    employment_status_before VARCHAR(30) NOT NULL,
    employment_status_after VARCHAR(30) NOT NULL DEFAULT 'Resigned',
    recorded_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_resignation_employee_date (employee_id, effective_date),
    CONSTRAINT fk_resignation_employee FOREIGN KEY (employee_id) REFERENCES employees (id) ON DELETE CASCADE,
    CONSTRAINT fk_resignation_user FOREIGN KEY (recorded_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
