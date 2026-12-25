-- Payroll work-day snapshot for new payroll records; existing records remain unchanged.
ALTER TABLE payroll_records
    ADD COLUMN work_days DECIMAL(5,2) NOT NULL DEFAULT 20.00 AFTER deductions;
