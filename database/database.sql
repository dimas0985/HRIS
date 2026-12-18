-- Paycloud HRIS — Cute Professional Edition
-- Safe, Idempotent Database Schema (MariaDB / MySQL 8+)
-- Does NOT drop or truncate existing databases or tables.

CREATE DATABASE IF NOT EXISTS `paycloud_hris`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `paycloud_hris`;

-- 1. Internal Users (Super Admin HRD, Staff HRD, Finance)
CREATE TABLE IF NOT EXISTS `users` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `username` VARCHAR(60) NOT NULL,
    `full_name` VARCHAR(120) NOT NULL,
    `email` VARCHAR(150) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `role` ENUM('super_admin', 'staff_hrd', 'finance') NOT NULL DEFAULT 'staff_hrd',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `last_login_at` DATETIME NULL,
    `failed_login_attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `locked_until` DATETIME NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_users_username` (`username`),
    UNIQUE KEY `uq_users_email` (`email`),
    INDEX `idx_users_role_active` (`role`, `is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Candidate Accounts (External Portal)
CREATE TABLE IF NOT EXISTS `candidate_accounts` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `full_name` VARCHAR(120) NOT NULL,
    `email` VARCHAR(150) NOT NULL,
    `phone` VARCHAR(30) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `privacy_agreed_at` DATETIME NOT NULL,
    `email_verified_at` DATETIME NULL,
    `verification_token` VARCHAR(100) NULL,
    `verification_expires_at` DATETIME NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `last_login_at` DATETIME NULL,
    `failed_login_attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `locked_until` DATETIME NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_candidate_accounts_email` (`email`),
    INDEX `idx_candidate_accounts_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Job Vacancies
CREATE TABLE IF NOT EXISTS `job_vacancies` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `title` VARCHAR(150) NOT NULL,
    `department` VARCHAR(100) NOT NULL,
    `description` TEXT NOT NULL,
    `requirements` TEXT NOT NULL,
    `location_type` VARCHAR(100) NOT NULL DEFAULT 'Hybrid - Jakarta',
    `open_date` DATE NOT NULL,
    `close_date` DATE NULL,
    `status` ENUM('Draft', 'Published', 'Closed') NOT NULL DEFAULT 'Draft',
    `created_by` INT UNSIGNED NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_vacancies_status_dates` (`status`, `open_date`, `close_date`),
    CONSTRAINT `fk_vacancies_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Candidates (Job Applications)
CREATE TABLE IF NOT EXISTS `candidates` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `candidate_account_id` INT UNSIGNED NOT NULL,
    `vacancy_id` INT UNSIGNED NULL,
    `application_code` VARCHAR(32) NOT NULL,
    `full_name` VARCHAR(120) NOT NULL,
    `email` VARCHAR(150) NOT NULL,
    `phone` VARCHAR(30) NOT NULL,
    `position_applied` VARCHAR(150) NOT NULL,
    `last_education` VARCHAR(120) NOT NULL,
    `address` TEXT NOT NULL,
    `work_experience` TEXT NOT NULL,
    `motivation` TEXT NOT NULL,
    `expected_salary` VARCHAR(60) NULL,
    `cv_path` VARCHAR(255) NOT NULL,
    `cv_original_name` VARCHAR(255) NOT NULL,
    `cv_mime_type` VARCHAR(100) NOT NULL,
    `cv_size` INT UNSIGNED NOT NULL DEFAULT 0,
    `support_doc_path` VARCHAR(255) NULL,
    `support_doc_original_name` VARCHAR(255) NULL,
    `current_status` ENUM('Applied', 'Screening', 'Interview', 'Offering', 'Hired', 'Tidak Lolos') NOT NULL DEFAULT 'Applied',
    `internal_notes` TEXT NULL,
    `rejection_reason` TEXT NULL,
    `rejection_notice` TEXT NULL,
    `submitted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_candidates_code` (`application_code`),
    INDEX `idx_candidates_account` (`candidate_account_id`),
    INDEX `idx_candidates_vacancy` (`vacancy_id`),
    INDEX `idx_candidates_status_submitted` (`current_status`, `submitted_at`),
    CONSTRAINT `fk_candidates_account` FOREIGN KEY (`candidate_account_id`) REFERENCES `candidate_accounts` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_candidates_vacancy` FOREIGN KEY (`vacancy_id`) REFERENCES `job_vacancies` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Candidate Status Histories
CREATE TABLE IF NOT EXISTS `candidate_status_histories` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `candidate_id` INT UNSIGNED NOT NULL,
    `previous_status` VARCHAR(40) NULL,
    `new_status` VARCHAR(40) NOT NULL,
    `note_for_candidate` TEXT NULL,
    `internal_note` TEXT NULL,
    `changed_by_user_id` INT UNSIGNED NULL,
    `changed_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_csh_candidate` (`candidate_id`, `changed_at`),
    CONSTRAINT `fk_csh_candidate` FOREIGN KEY (`candidate_id`) REFERENCES `candidates` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_csh_user` FOREIGN KEY (`changed_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Interview Schedules
CREATE TABLE IF NOT EXISTS `interview_schedules` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `candidate_id` INT UNSIGNED NOT NULL,
    `interview_date` DATE NOT NULL,
    `interview_time` TIME NOT NULL,
    `location_or_link` VARCHAR(255) NOT NULL,
    `instructions` TEXT NULL,
    `interviewer_name` VARCHAR(120) NULL,
    `interview_result` TEXT NULL,
    `status` ENUM('Scheduled', 'Completed', 'Cancelled') NOT NULL DEFAULT 'Scheduled',
    `created_by` INT UNSIGNED NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_interview_candidate` (`candidate_id`, `interview_date`),
    CONSTRAINT `fk_interview_candidate` FOREIGN KEY (`candidate_id`) REFERENCES `candidates` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_interview_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Candidate Notifications
CREATE TABLE IF NOT EXISTS `candidate_notifications` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `candidate_account_id` INT UNSIGNED NOT NULL,
    `candidate_id` INT UNSIGNED NULL,
    `title` VARCHAR(150) NOT NULL,
    `message` TEXT NOT NULL,
    `is_read` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_cnotif_account_read` (`candidate_account_id`, `is_read`),
    CONSTRAINT `fk_cnotif_account` FOREIGN KEY (`candidate_account_id`) REFERENCES `candidate_accounts` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_cnotif_candidate` FOREIGN KEY (`candidate_id`) REFERENCES `candidates` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Activity Logs
CREATE TABLE IF NOT EXISTS `activity_logs` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NULL,
    `actor_type` ENUM('internal', 'candidate', 'system') NOT NULL DEFAULT 'internal',
    `actor_id` INT UNSIGNED NULL,
    `action_type` VARCHAR(80) NOT NULL,
    `module` VARCHAR(80) NOT NULL,
    `description` TEXT NOT NULL,
    `ip_address` VARCHAR(45) NULL,
    `user_agent` VARCHAR(255) NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_logs_module_created` (`module`, `created_at`),
    INDEX `idx_logs_user` (`user_id`),
    CONSTRAINT `fk_logs_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. Company Settings
CREATE TABLE IF NOT EXISTS `company_settings` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `company_name` VARCHAR(150) NOT NULL DEFAULT 'Paycloud',
    `company_email` VARCHAR(150) NULL,
    `company_phone` VARCHAR(40) NULL,
    `company_address` TEXT NULL,
    `company_info` TEXT NULL,
    `logo_path` VARCHAR(255) NULL,
    `hr_signatory_name` VARCHAR(120) NOT NULL DEFAULT 'Super Admin HRD',
    `hr_signatory_title` VARCHAR(120) NOT NULL DEFAULT 'HR Manager',
    `hr_signature_path` VARCHAR(255) NULL,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. Employees
CREATE TABLE IF NOT EXISTS `employees` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `employee_code` VARCHAR(30) NOT NULL,
    `candidate_id` INT UNSIGNED NULL,
    `nik` VARCHAR(32) NULL,
    `npwp` VARCHAR(32) NULL,
    `ptkp` VARCHAR(10) NOT NULL DEFAULT 'TK/0',
    `full_name` VARCHAR(120) NOT NULL,
    `email` VARCHAR(150) NOT NULL,
    `phone` VARCHAR(30) NULL,
    `address` TEXT NULL,
    `department` VARCHAR(100) NOT NULL,
    `position` VARCHAR(120) NOT NULL,
    `join_date` DATE NOT NULL,
    `employment_type` ENUM('Probation', 'PKWT', 'PKWTT', 'Internship') NOT NULL DEFAULT 'Probation',
    `employment_status` ENUM('Active', 'Probation', 'Offboarding', 'Resigned', 'Terminated') NOT NULL DEFAULT 'Probation',
    `bank_name` VARCHAR(80) NULL,
    `bank_account_number` VARCHAR(50) NULL,
    `bank_account_holder` VARCHAR(120) NULL,
    `base_salary` DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
    `probation_salary` DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
    `bpjs_kes_number` VARCHAR(50) NULL,
    `bpjs_tk_number` VARCHAR(50) NULL,
    `bpjs_status` ENUM('Belum Terdaftar', 'Aktif', 'Nonaktif') NOT NULL DEFAULT 'Belum Terdaftar',
    `bpjs_notes` TEXT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_employees_code` (`employee_code`),
    UNIQUE KEY `uq_employees_candidate` (`candidate_id`),
    INDEX `idx_employees_dept_status` (`department`, `employment_status`),
    CONSTRAINT `fk_employees_candidate` FOREIGN KEY (`candidate_id`) REFERENCES `candidates` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. Contract Histories
CREATE TABLE IF NOT EXISTS `contract_histories` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `employee_id` INT UNSIGNED NOT NULL,
    `contract_type` ENUM('REVIEW_3M', 'PKWT_1Y', 'PKWT_2Y', 'PKWTT', 'TERMINATED') NOT NULL,
    `start_date` DATE NOT NULL,
    `end_date` DATE NULL,
    `status` ENUM('Active', 'Completed', 'Terminated') NOT NULL DEFAULT 'Active',
    `document_path` VARCHAR(255) NULL,
    `document_original_name` VARCHAR(255) NULL,
    `notes` TEXT NULL,
    `created_by` INT UNSIGNED NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_contracts_emp_status` (`employee_id`, `status`),
    INDEX `idx_contracts_end_date` (`end_date`),
    CONSTRAINT `fk_contracts_employee` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_contracts_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. Performance Reviews
CREATE TABLE IF NOT EXISTS `performance_reviews` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `employee_id` INT UNSIGNED NOT NULL,
    `review_period` VARCHAR(50) NOT NULL,
    `indicators_json` TEXT NULL,
    `total_score` DECIMAL(5, 2) NOT NULL DEFAULT 0.00,
    `supervisor_notes` TEXT NULL,
    `evaluation_result` ENUM('Sangat Baik', 'Baik', 'Cukup', 'Perlu Perbaikan') NOT NULL DEFAULT 'Baik',
    `reviewer_id` INT UNSIGNED NULL,
    `reviewed_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_perf_emp_period` (`employee_id`, `review_period`),
    CONSTRAINT `fk_perf_employee` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_perf_reviewer` FOREIGN KEY (`reviewer_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 13. TER References (PP 58/2023 & PMK 168/2023)
CREATE TABLE IF NOT EXISTS `ter_references` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `category` ENUM('A', 'B', 'C') NOT NULL,
    `min_income` DECIMAL(15, 2) NOT NULL,
    `max_income` DECIMAL(15, 2) NULL,
    `rate_percent` DECIMAL(6, 4) NOT NULL,
    `effective_year` SMALLINT UNSIGNED NOT NULL DEFAULT 2024,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_ter_cat_income` (`category`, `min_income`, `max_income`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 14. Payroll Components
CREATE TABLE IF NOT EXISTS `payroll_components` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL,
    `component_type` ENUM('allowance', 'deduction') NOT NULL,
    `is_taxable` TINYINT(1) NOT NULL DEFAULT 1,
    `default_amount` DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 15. Payroll Records
CREATE TABLE IF NOT EXISTS `payroll_records` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `employee_id` INT UNSIGNED NOT NULL,
    `period_month` TINYINT UNSIGNED NOT NULL,
    `period_year` SMALLINT UNSIGNED NOT NULL,
    `base_salary` DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
    `allowances` DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
    `overtime` DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
    `bonus_thr` DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
    `deductions` DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
    `bpjs_kes_company` DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
    `bpjs_kes_employee` DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
    `bpjs_tk_company` DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
    `bpjs_tk_employee` DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
    `gross_income` DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
    `pph21_ter_category` ENUM('A', 'B', 'C') NOT NULL DEFAULT 'A',
    `pph21_ter_rate` DECIMAL(6, 4) NOT NULL DEFAULT 0.0000,
    `pph21_amount` DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
    `net_salary` DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
    `status` ENUM('Draft', 'Finalized', 'Paid') NOT NULL DEFAULT 'Draft',
    `generated_by` INT UNSIGNED NULL,
    `generated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_payroll_emp_period` (`employee_id`, `period_year`, `period_month`),
    INDEX `idx_payroll_period` (`period_year`, `period_month`),
    CONSTRAINT `fk_payroll_employee` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_payroll_generated_by` FOREIGN KEY (`generated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 16. Payroll Details
CREATE TABLE IF NOT EXISTS `payroll_details` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `payroll_record_id` INT UNSIGNED NOT NULL,
    `component_id` INT UNSIGNED NULL,
    `component_name` VARCHAR(100) NOT NULL,
    `component_type` ENUM('allowance', 'deduction') NOT NULL,
    `amount` DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
    INDEX `idx_pdetails_record` (`payroll_record_id`),
    CONSTRAINT `fk_pdetails_record` FOREIGN KEY (`payroll_record_id`) REFERENCES `payroll_records` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_pdetails_component` FOREIGN KEY (`component_id`) REFERENCES `payroll_components` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 17. Onboarding Boards
CREATE TABLE IF NOT EXISTS `onboarding_boards` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `employee_id` INT UNSIGNED NOT NULL,
    `stage` ENUM('PRE_BOARDING', 'DAY_1', 'ORIENTATION', 'COMPLETED') NOT NULL DEFAULT 'PRE_BOARDING',
    `progress_percent` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `started_at` DATE NULL,
    `completed_at` DATE NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_onboarding_emp` (`employee_id`),
    CONSTRAINT `fk_onboarding_employee` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 18. Onboarding Tasks
CREATE TABLE IF NOT EXISTS `onboarding_tasks` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `board_id` INT UNSIGNED NOT NULL,
    `task_title` VARCHAR(200) NOT NULL,
    `pic_name` VARCHAR(120) NULL,
    `due_date` DATE NULL,
    `is_done` TINYINT(1) NOT NULL DEFAULT 0,
    `completed_at` DATETIME NULL,
    `sort_order` INT UNSIGNED NOT NULL DEFAULT 0,
    INDEX `idx_onb_tasks_board` (`board_id`),
    CONSTRAINT `fk_onb_tasks_board` FOREIGN KEY (`board_id`) REFERENCES `onboarding_boards` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 19. Offboarding Records
CREATE TABLE IF NOT EXISTS `offboarding_records` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `employee_id` INT UNSIGNED NOT NULL,
    `exit_date` DATE NOT NULL,
    `exit_reason` VARCHAR(150) NOT NULL,
    `handover_pic` VARCHAR(120) NULL,
    `handover_notes` TEXT NULL,
    `status` ENUM('In Progress', 'Cleared') NOT NULL DEFAULT 'In Progress',
    `created_by` INT UNSIGNED NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_offboarding_emp` (`employee_id`),
    CONSTRAINT `fk_offboarding_employee` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_offboarding_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 20. Offboarding Tasks
CREATE TABLE IF NOT EXISTS `offboarding_tasks` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `offboarding_id` INT UNSIGNED NOT NULL,
    `task_type` ENUM('asset_return', 'administration') NOT NULL DEFAULT 'administration',
    `task_title` VARCHAR(200) NOT NULL,
    `is_done` TINYINT(1) NOT NULL DEFAULT 0,
    `completed_at` DATETIME NULL,
    INDEX `idx_offb_tasks_record` (`offboarding_id`),
    CONSTRAINT `fk_offb_tasks_record` FOREIGN KEY (`offboarding_id`) REFERENCES `offboarding_records` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 21. Company Assets
CREATE TABLE IF NOT EXISTS `company_assets` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `asset_code` VARCHAR(40) NOT NULL,
    `asset_name` VARCHAR(150) NOT NULL,
    `category` VARCHAR(80) NOT NULL,
    `brand_type` VARCHAR(120) NULL,
    `purchase_date` DATE NULL,
    `asset_condition` ENUM('Baik', 'Rusak Ringan', 'Rusak Berat', 'Hilang') NOT NULL DEFAULT 'Baik',
    `status` ENUM('Tersedia', 'Digunakan', 'Perbaikan', 'Hilang') NOT NULL DEFAULT 'Tersedia',
    `assigned_employee_id` INT UNSIGNED NULL,
    `assigned_date` DATE NULL,
    `notes` TEXT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_assets_code` (`asset_code`),
    INDEX `idx_assets_status_emp` (`status`, `assigned_employee_id`),
    CONSTRAINT `fk_assets_employee` FOREIGN KEY (`assigned_employee_id`) REFERENCES `employees` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 22. Asset Histories
CREATE TABLE IF NOT EXISTS `asset_histories` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `asset_id` INT UNSIGNED NOT NULL,
    `employee_id` INT UNSIGNED NULL,
    `action_type` ENUM('Assigned', 'Returned', 'Damaged', 'Lost', 'Repaired') NOT NULL,
    `action_date` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `notes` TEXT NULL,
    `recorded_by` INT UNSIGNED NULL,
    INDEX `idx_asset_hist_asset` (`asset_id`, `action_date`),
    CONSTRAINT `fk_asset_hist_asset` FOREIGN KEY (`asset_id`) REFERENCES `company_assets` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_asset_hist_emp` FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_asset_hist_user` FOREIGN KEY (`recorded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 23. Documents
CREATE TABLE IF NOT EXISTS `documents` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `entity_type` ENUM('employee', 'candidate', 'contract', 'company') NOT NULL,
    `entity_id` INT UNSIGNED NOT NULL,
    `title` VARCHAR(150) NOT NULL,
    `file_path` VARCHAR(255) NOT NULL,
    `original_name` VARCHAR(255) NOT NULL,
    `mime_type` VARCHAR(100) NOT NULL,
    `file_size` INT UNSIGNED NOT NULL DEFAULT 0,
    `uploaded_by` INT UNSIGNED NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_documents_entity` (`entity_type`, `entity_id`),
    CONSTRAINT `fk_documents_user` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 24. Password Reset Tokens
CREATE TABLE IF NOT EXISTS `password_reset_tokens` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `account_type` ENUM('internal', 'candidate') NOT NULL,
    `email` VARCHAR(150) NOT NULL,
    `token_hash` VARCHAR(255) NOT NULL,
    `expires_at` DATETIME NOT NULL,
    `used_at` DATETIME NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_prt_email_type` (`email`, `account_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
