
<?php
/**
 * Paycloud HRIS — Payroll & PPh 21 TER Module (Super Admin HRD & Finance)
 */

require_once dirname(__DIR__, 2) . '/includes/middleware/role_guard.php';
require_once dirname(__DIR__, 2) . '/includes/payroll_calculator.php';

$currentUser = guard_payroll();
$pdo = get_pdo();

$selectedYear = (int) ($_GET['year'] ?? $_POST['period_year'] ?? date('Y'));
$selectedMonth = (int) ($_GET['month'] ?? $_POST['period_month'] ?? date('n'));
if ($selectedMonth < 1 || $selectedMonth > 12 || $selectedYear < 2000 || $selectedYear > 2100) {
    http_response_code(400);
    exit('Periode payroll tidak valid.');
}
$periodStart = sprintf('%04d-%02d-01', $selectedYear, $selectedMonth);
$periodEnd = date('Y-m-t', strtotime($periodStart));

/** Validate user-entered payroll amounts before invoking the calculator. */
function payroll_amount_input(string $key, array $input): float
{
    $raw = $input[$key] ?? '0';
    if (!is_scalar($raw) || trim((string) $raw) === '' || !is_numeric($raw)) {
        throw new InvalidArgumentException('Nominal payroll harus berupa angka yang valid.');
    }
    $value = (float) $raw;
    if (!is_finite($value) || $value < 0 || $value > 9999999999999.99) {
        throw new InvalidArgumentException('Nominal payroll berada di luar rentang yang diizinkan.');
    }
    return round($value, 2);
}

function payroll_calculation_is_valid(array $calc): bool
{
    foreach (['base_salary', 'work_days', 'allowances', 'overtime', 'bonus_thr', 'deductions', 'bpjs_kes_company', 'bpjs_kes_employee', 'bpjs_tk_company', 'bpjs_tk_employee', 'gross_income', 'pph21_ter_rate', 'pph21_amount', 'net_salary'] as $field) {
        if (!isset($calc[$field]) || !is_numeric($calc[$field]) || !is_finite((float) $calc[$field]) || (float) $calc[$field] < 0) {
            return false;
        }
    }
    return (float) $calc['work_days'] <= 20 && (float) $calc['pph21_ter_rate'] <= 1;
}

/** Write the audit row on the current transaction and fail the business action if it cannot be recorded. */
function payroll_audit_or_throw(PDO $pdo, array $actor, string $action, string $description): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO activity_logs (user_id, actor_type, actor_id, action_type, module, description, ip_address, user_agent)
         VALUES (?, \'internal\', ?, ?, \'payroll\', ?, ?, ?)'
    );
    $stmt->execute([
        (int) $actor['id'],
        (int) $actor['id'],
        $action,
        $description,
        $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1',
        substr($_SERVER['HTTP_USER_AGENT'] ?? 'CLI', 0, 250),
    ]);
}

/** Fail closed when persisted tax values do not match an effective TER reference. */
function payroll_finalization_error(PDO $pdo, array $record): ?string
{
    foreach (['base_salary', 'allowances', 'overtime', 'bonus_thr', 'deductions', 'bpjs_kes_company', 'bpjs_kes_employee', 'bpjs_tk_company', 'bpjs_tk_employee', 'gross_income', 'pph21_ter_rate', 'pph21_amount', 'net_salary'] as $field) {
        if (!isset($record[$field]) || !is_numeric($record[$field]) || !is_finite((float) $record[$field]) || (float) $record[$field] < 0) {
            return 'Finalisasi ditolak: nilai payroll tidak lengkap atau tidak valid (' . $field . ').';
        }
    }

    $gross = (float) $record['base_salary'] + (float) $record['allowances'] + (float) $record['overtime'] + (float) $record['bonus_thr'];
    if (abs($gross - (float) $record['gross_income']) > 0.02 || (float) $record['pph21_ter_rate'] > 1) {
        return 'Finalisasi ditolak: total bruto atau tarif PPh 21 tidak konsisten.';
    }

    $expectedNet = max(0, $gross - (float) $record['deductions'] - (float) $record['pph21_amount'] - (float) $record['bpjs_kes_employee'] - (float) $record['bpjs_tk_employee']);
    if (abs($expectedNet - (float) $record['net_salary']) > 0.02) {
        return 'Finalisasi ditolak: perhitungan gaji bersih tidak konsisten.';
    }

    // The current schema stores only aggregate BPJS-TK, so do not claim a valid
    // year-end or termination reconciliation that cannot be reconstructed.
    if ((int) $record['period_month'] === 12) {
        return 'Finalisasi ditolak: rekonsiliasi PPh 21 masa pajak terakhir belum tersedia.';
    }

    $category = (string) $record['pph21_ter_category'];
    if (!in_array($category, ['A', 'B', 'C'], true)) {
        return 'Finalisasi ditolak: kategori TER tidak valid.';
    }

    $validPtkp = ['TK/0', 'TK/1', 'TK/2', 'TK/3', 'K/0', 'K/1', 'K/2', 'K/3'];
    if (!in_array(strtoupper(trim((string) ($record['ptkp'] ?? ''))), $validPtkp, true)
        || get_ter_category_from_ptkp($record['ptkp'] ?? null) !== $category) {
        return 'Finalisasi ditolak: status PTKP tidak valid atau kategorinya berbeda dari record payroll.';
    }

    $employeeId = (int) $record['employee_id'];
    $periodStart = sprintf('%04d-%02d-01', (int) $record['period_year'], (int) $record['period_month']);
    $periodEnd = date('Y-m-t', strtotime($periodStart));

    // Use the latest offboarding record as the authoritative exit-date source.
    $ending = $pdo->prepare("
        SELECT 1
        FROM offboarding_records ob
        WHERE ob.employee_id = ?
          AND ob.exit_date BETWEEN ? AND ?
          AND ob.id = (
              SELECT latest_ob.id
              FROM offboarding_records latest_ob
              WHERE latest_ob.employee_id = ob.employee_id
              ORDER BY latest_ob.created_at DESC, latest_ob.id DESC
              LIMIT 1
          )

        UNION ALL

        SELECT 1
        FROM employee_resignations
        WHERE employee_id = ?
          AND status = 'Recorded'
          AND effective_date BETWEEN ? AND ?

        UNION ALL

        SELECT 1
        FROM contract_histories ch
        WHERE ch.employee_id = ?
          AND ch.end_date BETWEEN ? AND ?
          AND NOT EXISTS (
              SELECT 1
              FROM contract_histories later
              WHERE later.employee_id = ch.employee_id
                AND later.status = 'Active'
                AND later.start_date > ch.end_date
          )
        LIMIT 1
    ");

    $ending->execute([
        $employeeId, $periodStart, $periodEnd,
        $employeeId, $periodStart, $periodEnd,
        $employeeId, $periodStart, $periodEnd,
    ]);

    if ($ending->fetchColumn()) {
        return 'Finalisasi ditolak: rekonsiliasi PPh 21 untuk periode akhir hubungan kerja belum tersedia.';
    }

    $wageBase = (float) $record['base_salary'] + (float) $record['allowances'];
    $taxableGross = (float) $record['gross_income'] + (float) $record['bpjs_kes_company'] + ($wageBase * 0.0054);

    $ter = $pdo->prepare('SELECT rate_percent FROM ter_references WHERE effective_year=? AND category=? AND min_income<=? AND (max_income IS NULL OR max_income>=?) ORDER BY min_income DESC LIMIT 1');
    $ter->execute([(int) $record['period_year'], $category, $taxableGross, $taxableGross]);
    $expectedRate = $ter->fetchColumn();

    if ($expectedRate === false) {
        return 'Finalisasi ditolak: referensi TER kategori ' . $category . ' tahun ' . (int) $record['period_year'] . ' untuk bruto kena pajak tidak tersedia.';
    }

    if (abs((float) $expectedRate - (float) $record['pph21_ter_rate']) > 0.00005
        || abs(round($taxableGross * (float) $expectedRate) - (float) $record['pph21_amount']) > 1.0) {
        return 'Finalisasi ditolak: hasil PPh 21 tidak cocok dengan referensi TER efektif. Periksa kalkulasi dan referensi pajak.';
    }

    return null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        flash_set('error', 'Token keamanan tidak valid.');
        redirect("modules/payroll/index.php?year={$selectedYear}&month={$selectedMonth}");
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'generate_period') {
        // Employees whose latest exit date is before the payroll period are excluded.
        // Employees exiting during the period remain eligible for prorated payroll.
        $eligible = $pdo->prepare("
            SELECT e.*
            FROM employees e
            WHERE e.archived_at IS NULL
              AND e.join_date <= ?

              AND NOT EXISTS (
                  SELECT 1
                  FROM offboarding_records ob
                  WHERE ob.employee_id = e.id
                    AND ob.id = (
                        SELECT latest_ob.id
                        FROM offboarding_records latest_ob
                        WHERE latest_ob.employee_id = e.id
                        ORDER BY latest_ob.created_at DESC, latest_ob.id DESC
                        LIMIT 1
                    )
                    AND ob.exit_date < ?
              )

              AND NOT EXISTS (
                  SELECT 1
                  FROM employee_resignations ended
                  WHERE ended.employee_id = e.id
                    AND ended.status = 'Recorded'
                    AND ended.effective_date < ?
              )

              AND (
                  e.employment_status IN ('Active', 'Probation', 'Offboarding')

                  OR EXISTS (
                      SELECT 1
                      FROM employee_resignations er
                      WHERE er.employee_id = e.id
                        AND er.status = 'Recorded'
                        AND er.effective_date >= ?
                  )

                  OR EXISTS (
                      SELECT 1
                      FROM offboarding_records ob
                      WHERE ob.employee_id = e.id
                        AND ob.id = (
                            SELECT latest_ob.id
                            FROM offboarding_records latest_ob
                            WHERE latest_ob.employee_id = e.id
                            ORDER BY latest_ob.created_at DESC, latest_ob.id DESC
                            LIMIT 1
                        )
                        AND ob.exit_date >= ?
                  )

                  OR EXISTS (
                      SELECT 1
                      FROM contract_histories ended_ch
                      WHERE ended_ch.employee_id = e.id
                        AND ended_ch.status IN ('Completed', 'Terminated')
                        AND ended_ch.start_date <= ?
                        AND COALESCE(ended_ch.end_date, ended_ch.start_date) >= ?
                  )
              )

              AND (
                  NOT EXISTS (
                      SELECT 1
                      FROM contract_histories ch
                      WHERE ch.employee_id = e.id
                        AND ch.status IN ('Completed', 'Terminated')
                        AND COALESCE(ch.end_date, ch.start_date) < ?
                  )

                  OR EXISTS (
                      SELECT 1
                      FROM contract_histories current_ch
                      WHERE current_ch.employee_id = e.id
                        AND current_ch.start_date <= ?
                        AND COALESCE(current_ch.end_date, current_ch.start_date) >= ?
                  )
              )
        ");

        $created = 0;
        $skipped = 0;

        try {
            $pdo->beginTransaction();

            $eligible->execute([
                $periodEnd,
                $periodStart,
                $periodStart,
                $periodStart,
                $periodStart,
                $periodEnd,
                $periodStart,
                $periodStart,
                $periodEnd,
                $periodStart,
            ]);

            foreach ($eligible->fetchAll() as $emp) {
                $dup = $pdo->prepare('SELECT id FROM payroll_records WHERE employee_id=? AND period_year=? AND period_month=? FOR UPDATE');
                $dup->execute([$emp['id'], $selectedYear, $selectedMonth]);

                if ($dup->fetchColumn()) {
                    $skipped++;
                    continue;
                }

                $calc = calculate_employee_payroll_record($pdo, $emp, $selectedYear, $selectedMonth);

                if (!payroll_calculation_is_valid($calc)) {
                    throw new RuntimeException('Kalkulasi menghasilkan nilai payroll yang tidak valid.');
                }

                $pdo->prepare("
                    INSERT INTO payroll_records (
                        employee_id, period_month, period_year, base_salary,
                        allowances, overtime, bonus_thr, deductions, work_days,
                        bpjs_kes_company, bpjs_kes_employee, bpjs_tk_company,
                        bpjs_tk_employee, gross_income, pph21_ter_category,
                        pph21_ter_rate, pph21_amount, net_salary, status, generated_by
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Draft', ?)
                ")->execute([
                    $emp['id'],
                    $selectedMonth,
                    $selectedYear,
                    $calc['base_salary'],
                    $calc['allowances'],
                    $calc['overtime'],
                    $calc['bonus_thr'],
                    $calc['deductions'],
                    $calc['work_days'],
                    $calc['bpjs_kes_company'],
                    $calc['bpjs_kes_employee'],
                    $calc['bpjs_tk_company'],
                    $calc['bpjs_tk_employee'],
                    $calc['gross_income'],
                    $calc['pph21_ter_category'],
                    $calc['pph21_ter_rate'],
                    $calc['pph21_amount'],
                    $calc['net_salary'],
                    $currentUser['id'],
                ]);

                $newRecordId = (int) $pdo->lastInsertId();

                payroll_audit_or_throw(
                    $pdo,
                    $currentUser,
                    'PAYROLL_DRAFT_CREATED',
                    json_encode([
                        'record_id' => $newRecordId,
                        'employee_id' => (int) $emp['id'],
                        'period' => [$selectedYear, $selectedMonth],
                    ], JSON_UNESCAPED_UNICODE)
                );

                $created++;
            }

            payroll_audit_or_throw(
                $pdo,
                $currentUser,
                'GENERATE_PAYROLL_PERIOD',
                json_encode([
                    'period' => [$selectedYear, $selectedMonth],
                    'created' => $created,
                    'skipped_existing' => $skipped,
                ], JSON_UNESCAPED_UNICODE)
            );

            $pdo->commit();
            flash_set('success', "Payroll periode dibuat untuk {$created} karyawan; {$skipped} rekaman yang sudah ada dilewati.");
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            flash_set('error', 'Pembuatan payroll periode gagal: ' . $e->getMessage());
        }

        redirect("modules/payroll/index.php?year={$selectedYear}&month={$selectedMonth}");
    }

    if ($action === 'generate_single') {
        $empId = (int) ($_POST['employee_id'] ?? 0);

        $stEmp = $pdo->prepare("
            SELECT e.*
            FROM employees e
            WHERE e.id = ?
              AND e.archived_at IS NULL
              AND e.join_date <= ?

              AND NOT EXISTS (
                  SELECT 1
                  FROM offboarding_records ob
                  WHERE ob.employee_id = e.id
                    AND ob.id = (
                        SELECT latest_ob.id
                        FROM offboarding_records latest_ob
                        WHERE latest_ob.employee_id = e.id
                        ORDER BY latest_ob.created_at DESC, latest_ob.id DESC
                        LIMIT 1
                    )
                    AND ob.exit_date < ?
              )

              AND NOT EXISTS (
                  SELECT 1
                  FROM employee_resignations ended
                  WHERE ended.employee_id = e.id
                    AND ended.status = 'Recorded'
                    AND ended.effective_date < ?
              )

              AND (
                  e.employment_status IN ('Active', 'Probation', 'Offboarding')

                  OR EXISTS (
                      SELECT 1
                      FROM employee_resignations er
                      WHERE er.employee_id = e.id
                        AND er.status = 'Recorded'
                        AND er.effective_date >= ?
                  )

                  OR EXISTS (
                      SELECT 1
                      FROM offboarding_records ob
                      WHERE ob.employee_id = e.id
                        AND ob.id = (
                            SELECT latest_ob.id
                            FROM offboarding_records latest_ob
                            WHERE latest_ob.employee_id = e.id
                            ORDER BY latest_ob.created_at DESC, latest_ob.id DESC
                            LIMIT 1
                        )
                        AND ob.exit_date >= ?
                  )

                  OR EXISTS (
                      SELECT 1
                      FROM contract_histories ended_ch
                      WHERE ended_ch.employee_id = e.id
                        AND ended_ch.status IN ('Completed', 'Terminated')
                        AND ended_ch.start_date <= ?
                        AND COALESCE(ended_ch.end_date, ended_ch.start_date) >= ?
                  )
              )

              AND (
                  NOT EXISTS (
                      SELECT 1
                      FROM contract_histories ch
                      WHERE ch.employee_id = e.id
                        AND ch.status IN ('Completed', 'Terminated')
                        AND COALESCE(ch.end_date, ch.start_date) < ?
                  )

                  OR EXISTS (
                      SELECT 1
                      FROM contract_histories current_ch
                      WHERE current_ch.employee_id = e.id
                        AND current_ch.start_date <= ?
                        AND COALESCE(current_ch.end_date, current_ch.start_date) >= ?
                  )
              )
            LIMIT 1
        ");

        $stEmp->execute([
            $empId,
            $periodEnd,
            $periodStart,
            $periodStart,
            $periodStart,
            $periodStart,
            $periodEnd,
            $periodStart,
            $periodStart,
            $periodEnd,
            $periodStart,
        ]);

        $emp = $stEmp->fetch();
        $amounts = [];

        try {
            foreach (['allowances', 'overtime', 'bonus_thr', 'deductions'] as $amountKey) {
                $amounts[$amountKey] = payroll_amount_input($amountKey, $_POST);
            }
        } catch (InvalidArgumentException $e) {
            flash_set('error', $e->getMessage());
            redirect("modules/payroll/index.php?year={$selectedYear}&month={$selectedMonth}");
        }

        if (!$emp) {
            flash_set('error', 'Karyawan aktif tidak ditemukan.');
        } else {
            try {
                $pdo->beginTransaction();

                $dup = $pdo->prepare('SELECT id FROM payroll_records WHERE employee_id = ? AND period_year = ? AND period_month = ? FOR UPDATE');
                $dup->execute([$empId, $selectedYear, $selectedMonth]);

                if ($dup->fetchColumn()) {
                    throw new DomainException("Payroll untuk {$emp['full_name']} pada periode {$selectedMonth}/{$selectedYear} sudah ada.");
                }

                $empLock = $pdo->prepare('SELECT id FROM employees WHERE id=? AND archived_at IS NULL FOR UPDATE');
                $empLock->execute([$empId]);

                if (!$empLock->fetchColumn()) {
                    throw new DomainException('Karyawan tidak lagi memenuhi syarat payroll.');
                }

                $calc = calculate_employee_payroll_record($pdo, $emp, $selectedYear, $selectedMonth, $amounts);

                if (!payroll_calculation_is_valid($calc)) {
                    throw new RuntimeException('Kalkulasi menghasilkan nilai payroll yang tidak valid.');
                }

                $pdo->prepare("
                    INSERT INTO payroll_records (
                        employee_id, period_month, period_year, base_salary,
                        allowances, overtime, bonus_thr, deductions, work_days,
                        bpjs_kes_company, bpjs_kes_employee, bpjs_tk_company,
                        bpjs_tk_employee, gross_income, pph21_ter_category,
                        pph21_ter_rate, pph21_amount, net_salary, status, generated_by
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Draft', ?)
                ")->execute([
                    $empId,
                    $selectedMonth,
                    $selectedYear,
                    $calc['base_salary'],
                    $calc['allowances'],
                    $calc['overtime'],
                    $calc['bonus_thr'],
                    $calc['deductions'],
                    $calc['work_days'],
                    $calc['bpjs_kes_company'],
                    $calc['bpjs_kes_employee'],
                    $calc['bpjs_tk_company'],
                    $calc['bpjs_tk_employee'],
                    $calc['gross_income'],
                    $calc['pph21_ter_category'],
                    $calc['pph21_ter_rate'],
                    $calc['pph21_amount'],
                    $calc['net_salary'],
                    $currentUser['id'],
                ]);

                $newRecordId = (int) $pdo->lastInsertId();

                payroll_audit_or_throw(
                    $pdo,
                    $currentUser,
                    'PAYROLL_DRAFT_CREATED',
                    json_encode([
                        'record_id' => $newRecordId,
                        'employee_id' => $empId,
                        'period' => [$selectedYear, $selectedMonth],
                    ], JSON_UNESCAPED_UNICODE)
                );

                $pdo->commit();
                flash_set('success', "Payroll {$emp['full_name']} periode {$selectedMonth}/{$selectedYear} berhasil dihitung dan disimpan.");
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                flash_set($e instanceof DomainException ? 'warning' : 'error', $e->getMessage());
            }
        }

        redirect("modules/payroll/index.php?year={$selectedYear}&month={$selectedMonth}");
    }

    if ($action === 'finalize') {
        if ($currentUser['role'] !== 'super_admin') {
            http_response_code(403);
            exit('Hanya Super Admin HRD yang dapat memfinalisasi payroll.');
        }

        $recId = filter_var($_POST['record_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        if (!$recId) {
            flash_set('error', 'ID payroll tidak valid.');
            redirect("modules/payroll/index.php?year={$selectedYear}&month={$selectedMonth}");
        }

        try {
            $pdo->beginTransaction();

            $lock = $pdo->prepare('SELECT pr.*, e.ptkp FROM payroll_records pr INNER JOIN employees e ON e.id=pr.employee_id WHERE pr.id=? FOR UPDATE');
            $lock->execute([(int) $recId]);
            $record = $lock->fetch();

            if (!$record) {
                throw new DomainException('Record payroll tidak ditemukan.');
            }

            if ($record['status'] !== 'Draft') {
                throw new DomainException('Hanya payroll berstatus Draft yang dapat difinalisasi.');
            }

            $draftAudit = $pdo->prepare("SELECT 1 FROM activity_logs WHERE action_type='PAYROLL_DRAFT_CREATED' AND module='payroll' AND description=? LIMIT 1");
            $draftAudit->execute([
                json_encode([
                    'record_id' => (int) $recId,
                    'employee_id' => (int) $record['employee_id'],
                    'period' => [(int) $record['period_year'], (int) $record['period_month']],
                ], JSON_UNESCAPED_UNICODE),
            ]);

            if (!$draftAudit->fetchColumn()) {
                throw new DomainException('Finalisasi ditolak: Draft ini dibuat sebelum workflow baru atau tidak memiliki audit pembuatan yang valid. Payroll lama dipertahankan tanpa perubahan.');
            }

            $taxError = payroll_finalization_error($pdo, $record);

            if ($taxError !== null) {
                throw new DomainException($taxError);
            }

            $update = $pdo->prepare("UPDATE payroll_records SET status='Finalized' WHERE id=? AND status='Draft'");
            $update->execute([(int) $recId]);

            if ($update->rowCount() !== 1) {
                throw new DomainException('Status payroll berubah; muat ulang sebelum mencoba lagi.');
            }

            payroll_audit_or_throw(
                $pdo,
                $currentUser,
                'PAYROLL_FINALIZED',
                "Finalisasi payroll record_id={$recId} periode={$record['period_month']}/{$record['period_year']}."
            );

            $pdo->commit();
            flash_set('success', 'Payroll berhasil difinalisasi.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            flash_set($e instanceof DomainException ? 'warning' : 'error', $e->getMessage());
        }

        redirect("modules/payroll/index.php?year={$selectedYear}&month={$selectedMonth}");
    }

    if ($action === 'mark_paid') {
        $recId = filter_var($_POST['record_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        if (!$recId) {
            flash_set('error', 'ID payroll tidak valid.');
            redirect("modules/payroll/index.php?year={$selectedYear}&month={$selectedMonth}");
        }

        try {
            $pdo->beginTransaction();

            $lock = $pdo->prepare('SELECT status,period_month,period_year FROM payroll_records WHERE id=? FOR UPDATE');
            $lock->execute([(int) $recId]);
            $record = $lock->fetch();

            if (!$record) {
                throw new DomainException('Record payroll tidak ditemukan.');
            }

            if ($record['status'] !== 'Finalized') {
                throw new DomainException('Hanya payroll Finalized yang dapat ditandai Paid.');
            }

            $update = $pdo->prepare("UPDATE payroll_records SET status='Paid' WHERE id=? AND status='Finalized'");
            $update->execute([(int) $recId]);

            if ($update->rowCount() !== 1) {
                throw new DomainException('Status payroll berubah; muat ulang sebelum mencoba lagi.');
            }

            payroll_audit_or_throw(
                $pdo,
                $currentUser,
                'PAYROLL_PAID',
                "Menandai payroll record_id={$recId} periode={$record['period_month']}/{$record['period_year']} sebagai Paid."
            );

            $pdo->commit();
            flash_set('success', 'Status payroll diperbarui menjadi Paid.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            flash_set($e instanceof DomainException ? 'warning' : 'error', $e->getMessage());
        }

        redirect("modules/payroll/index.php?year={$selectedYear}&month={$selectedMonth}");
    }
}

/*
 * Payroll employee list and preview.
 * The latest offboarding exit_date is used consistently with the calculator.
 */
$eligibleStmt = $pdo->prepare("
    SELECT e.*,
        (
            SELECT CONCAT(ch.contract_type, ' / ', ch.status)
            FROM contract_histories ch
            WHERE ch.employee_id = e.id
              AND ch.start_date <= ?
              AND (ch.end_date IS NULL OR ch.end_date >= ?)
            ORDER BY ch.start_date DESC, ch.id DESC
            LIMIT 1
        ) AS period_contract_status

    FROM employees e
    WHERE e.archived_at IS NULL
      AND e.join_date <= ?

      AND NOT EXISTS (
          SELECT 1
          FROM offboarding_records ob
          WHERE ob.employee_id = e.id
            AND ob.id = (
                SELECT latest_ob.id
                FROM offboarding_records latest_ob
                WHERE latest_ob.employee_id = e.id
                ORDER BY latest_ob.created_at DESC, latest_ob.id DESC
                LIMIT 1
            )
            AND ob.exit_date < ?
      )

      AND NOT EXISTS (
          SELECT 1
          FROM employee_resignations ended
          WHERE ended.employee_id = e.id
            AND ended.status = 'Recorded'
            AND ended.effective_date < ?
      )

      AND (
          e.employment_status IN ('Active', 'Probation', 'Offboarding')

          OR EXISTS (
              SELECT 1
              FROM employee_resignations er
              WHERE er.employee_id = e.id
                AND er.status = 'Recorded'
                AND er.effective_date >= ?
          )

          OR EXISTS (
              SELECT 1
              FROM offboarding_records ob
              WHERE ob.employee_id = e.id
                AND ob.id = (
                    SELECT latest_ob.id
                    FROM offboarding_records latest_ob
                    WHERE latest_ob.employee_id = e.id
                    ORDER BY latest_ob.created_at DESC, latest_ob.id DESC
                    LIMIT 1
                )
                AND ob.exit_date >= ?
          )

          OR EXISTS (
              SELECT 1
              FROM contract_histories ended_ch
              WHERE ended_ch.employee_id = e.id
                AND ended_ch.status IN ('Completed', 'Terminated')
                AND ended_ch.start_date <= ?
                AND COALESCE(ended_ch.end_date, ended_ch.start_date) >= ?
          )
      )

      AND (
          NOT EXISTS (
              SELECT 1
              FROM contract_histories ch
              WHERE ch.employee_id = e.id
                AND ch.status IN ('Completed', 'Terminated')
                AND COALESCE(ch.end_date, ch.start_date) < ?
          )

          OR EXISTS (
              SELECT 1
              FROM contract_histories current_ch
              WHERE current_ch.employee_id = e.id
                AND current_ch.start_date <= ?
                AND COALESCE(current_ch.end_date, current_ch.start_date) >= ?
          )
      )

    ORDER BY e.full_name ASC
");

$eligibleStmt->execute([
    $periodEnd,
    $periodStart,
    $periodEnd,
    $periodStart,
    $periodStart,
    $periodStart,
    $periodStart,
    $periodEnd,
    $periodStart,
    $periodStart,
    $periodEnd,
    $periodStart,
]);

$activeEmployees = $eligibleStmt->fetchAll();
$payrollPreviews = [];

foreach ($activeEmployees as $eligibleEmployee) {
    $payrollPreviews[(int) $eligibleEmployee['id']] = calculate_employee_payroll_record(
        $pdo,
        $eligibleEmployee,
        $selectedYear,
        $selectedMonth
    );
}

$stRecords = $pdo->prepare(
    'SELECT pr.*, e.employee_code, e.full_name, e.department, e.position, e.ptkp
     FROM payroll_records pr
     INNER JOIN employees e ON e.id = pr.employee_id
     WHERE pr.period_year = ? AND pr.period_month = ?
     ORDER BY e.full_name ASC'
);
$stRecords->execute([$selectedYear, $selectedMonth]);
$records = $stRecords->fetchAll();

$totalGross = array_sum(array_column($records, 'gross_income'));
$totalTax = array_sum(array_column($records, 'pph21_amount'));
$totalNet = array_sum(array_column($records, 'net_salary'));

$pageTitle = 'Payroll & PPh 21 TER';
$activeMenu = 'payroll';
include dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="bg-white rounded-2xl border border-pink-100 shadow-sm p-5 flex flex-wrap items-center justify-between gap-4">
    <div>
        <h2 class="text-base font-extrabold text-[#1E294B]">Payroll Periode <?= e(sprintf('%02d/%04d', $selectedMonth, $selectedYear)) ?></h2>
        <p class="text-xs text-slate-500">Perhitungan otomatis PPh 21 TER (PP 58/2023) dan BPJS dari database MySQL.</p>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        <form method="GET" class="flex items-center gap-2 text-xs">
            <select name="month" class="px-3 py-2 rounded-xl border border-pink-200 bg-white font-bold">
                <?php for ($m = 1; $m <= 12; $m++): ?>
                    <option value="<?= $m ?>" <?= $m === $selectedMonth ? 'selected' : '' ?>>Bulan <?= $m ?></option>
                <?php endfor; ?>
            </select>
            <input type="number" name="year" value="<?= $selectedYear ?>" min="2020" max="2035" class="w-24 px-3 py-2 rounded-xl border border-pink-200 font-bold">
            <button type="submit" class="px-3.5 py-2 rounded-xl bg-purple-100 text-purple-800 font-bold">Tampilkan</button>
        </form>
        <a href="<?= e(BASE_URL) ?>/modules/payroll/export.php?format=excel&year=<?= $selectedYear ?>&month=<?= $selectedMonth ?>" class="px-3.5 py-2 rounded-xl bg-emerald-50 text-emerald-700 border border-emerald-200 text-xs font-bold">
            <i class="fa-solid fa-file-excel mr-1"></i> Excel
        </a>
        <a href="<?= e(BASE_URL) ?>/modules/payroll/export.php?format=pdf&year=<?= $selectedYear ?>&month=<?= $selectedMonth ?>" class="px-3.5 py-2 rounded-xl bg-rose-50 text-rose-700 border border-rose-200 text-xs font-bold">
            <i class="fa-solid fa-file-pdf mr-1"></i> PDF
        </a>
    </div>
</div>

<!-- KPI Summary -->
<div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
    <div class="bg-white p-5 rounded-2xl border border-pink-100 shadow-sm">
        <p class="text-xs font-bold text-slate-500 uppercase">Total Penghasilan Bruto</p>
        <p class="text-2xl font-extrabold text-[#1E294B] mt-1"><?= e(format_rupiah($totalGross)) ?></p>
    </div>
    <div class="bg-white p-5 rounded-2xl border border-pink-100 shadow-sm">
        <p class="text-xs font-bold text-rose-500 uppercase">Total PPh 21 TER</p>
        <p class="text-2xl font-extrabold text-rose-600 mt-1"><?= e(format_rupiah($totalTax)) ?></p>
    </div>
    <div class="bg-white p-5 rounded-2xl border border-pink-100 shadow-sm">
        <p class="text-xs font-bold text-emerald-600 uppercase">Total Take Home Pay</p>
        <p class="text-2xl font-extrabold text-emerald-700 mt-1"><?= e(format_rupiah($totalNet)) ?></p>
    </div>
</div>

<!-- Generate Payroll Form -->
<div class="bg-white rounded-2xl border border-pink-100 shadow-sm p-6 space-y-4">
    <h3 class="text-sm font-extrabold text-[#1E294B]">Hitung & Simpan Payroll Karyawan</h3>
    <p class="text-xs text-slate-500">Daftar karyawan di bawah dihitung otomatis dari database untuk periode terpilih. Data payroll yang sudah ada akan dilewati.</p>

    <?php if ($activeEmployees): ?>
        <div class="overflow-x-auto rounded-xl border border-pink-100">
            <table class="w-full text-left text-xs">
                <thead class="bg-pink-50 text-slate-500">
                    <tr>
                        <th class="p-3">Karyawan / Departemen / Jabatan</th>
                        <th class="p-3">Join / Status / Kontrak</th>
                        <th class="p-3 text-right">HK</th>
                        <th class="p-3 text-right">Gaji pokok prorata</th>
                        <th class="p-3 text-right">Tunjangan DB</th>
                        <th class="p-3 text-right">Potongan DB</th>
                        <th class="p-3 text-right">Estimasi netto</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-pink-50">
                    <?php foreach ($activeEmployees as $employeePreview): $calPreview = $payrollPreviews[(int) $employeePreview['id']]; ?>
                        <tr>
                            <td class="p-3">
                                <strong><?= e($employeePreview['full_name']) ?></strong> (<?= e($employeePreview['employee_code']) ?>)
                                <div class="text-slate-500"><?= e($employeePreview['department']) ?> · <?= e($employeePreview['position']) ?></div>
                            </td>
                            <td class="p-3">
                                <?= e(format_date_id($employeePreview['join_date'])) ?>
                                <div><?= e($employeePreview['employment_status']) ?> · <?= e($employeePreview['period_contract_status'] ?? $employeePreview['employment_type']) ?></div>
                            </td>
                            <td class="p-3 text-right"><?= e(number_format($calPreview['work_days'], 0)) ?>/20</td>
                            <td class="p-3 text-right"><?= e(format_rupiah($calPreview['base_salary'])) ?></td>
                            <td class="p-3 text-right"><?= e(format_rupiah($calPreview['allowances'])) ?></td>
                            <td class="p-3 text-right"><?= e(format_rupiah($calPreview['deductions'])) ?></td>
                            <td class="p-3 text-right font-bold">
                                <?= e(format_rupiah($calPreview['net_salary'])) ?>
                                <?php if ($calPreview['salary_flag']): ?>
                                    <div class="font-normal text-amber-700"><?= e($calPreview['salary_flag']) ?></div>
                                <?php endif; ?>
                                <?php if ($calPreview['work_days_flag']): ?>
                                    <div class="font-normal text-amber-700"><?= e($calPreview['work_days_flag']) ?></div>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <form method="POST" onsubmit="return confirm('Buat payroll untuk seluruh karyawan yang memenuhi syarat pada periode ini?')">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="generate_period">
        <input type="hidden" name="period_year" value="<?= $selectedYear ?>">
        <input type="hidden" name="period_month" value="<?= $selectedMonth ?>">
        <button class="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-bold text-white">
            Buat Payroll Otomatis (<?= count($activeEmployees) ?> karyawan memenuhi filter)
        </button>
    </form>

    <?php if (empty($activeEmployees)): ?>
        <p class="text-xs text-slate-500">Belum ada karyawan aktif di database. Tambahkan karyawan terlebih dahulu.</p>
    <?php else: ?>
        <form method="POST" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 text-xs items-end">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="generate_single">
            <input type="hidden" name="period_year" value="<?= $selectedYear ?>">
            <input type="hidden" name="period_month" value="<?= $selectedMonth ?>">

            <div class="lg:col-span-2">
                <label class="block font-bold text-slate-700 mb-1">Karyawan *</label>
                <select name="employee_id" required class="w-full px-3 py-2 rounded-xl border border-pink-200 bg-white font-semibold">
                    <?php foreach ($activeEmployees as $ae): ?>
                        <option value="<?= (int) $ae['id'] ?>"><?= e($ae['full_name']) ?> (<?= e($ae['employee_code']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label class="block font-bold text-slate-700 mb-1">Tunjangan (Rp)</label>
                <input type="text" name="allowances" value="0" inputmode="numeric" autocomplete="off" placeholder="0" class="js-money-input w-full px-3 py-2 rounded-xl border border-pink-200">
            </div>

            <div>
                <label class="block font-bold text-slate-700 mb-1">Lembur (Rp)</label>
                <input type="text" name="overtime" value="0" inputmode="numeric" autocomplete="off" placeholder="0" class="js-money-input w-full px-3 py-2 rounded-xl border border-pink-200">
            </div>

            <div>
                <label class="block font-bold text-slate-700 mb-1">Bonus / THR (Rp)</label>
                <input type="text" name="bonus_thr" value="0" inputmode="numeric" autocomplete="off" placeholder="0" class="js-money-input w-full px-3 py-2 rounded-xl border border-pink-200">
            </div>

            <div>
                <label class="block font-bold text-slate-700 mb-1">Potongan Lain (Rp)</label>
                <input type="text" name="deductions" value="0" inputmode="numeric" autocomplete="off" placeholder="0" class="js-money-input w-full px-3 py-2 rounded-xl border border-pink-200">
            </div>

            <div class="lg:col-span-6 flex justify-end">
                <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#1E294B] hover:bg-slate-800 text-white font-bold">
                    <i class="fa-solid fa-calculator mr-1.5"></i> Hitung & Simpan Payroll
                </button>
            </div>
        </form>
    <?php endif; ?>
</div>

<!-- Payroll Table -->
<div class="bg-white rounded-2xl border border-pink-100 shadow-sm overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse text-xs sm:text-sm">
            <thead>
                <tr class="bg-pink-50/60 border-b border-pink-100 text-[11px] font-bold text-slate-500 uppercase">
                    <th class="py-3.5 px-4">Karyawan</th>
                    <th class="py-3.5 px-4 text-right">HK</th>
                    <th class="py-3.5 px-4 text-right">Bruto</th>
                    <th class="py-3.5 px-4 text-right">PPh 21 TER</th>
                    <th class="py-3.5 px-4 text-right">BPJS Kry</th>
                    <th class="py-3.5 px-4 text-right">Gaji Bersih</th>
                    <th class="py-3.5 px-4">Status</th>
                    <th class="py-3.5 px-4 text-right">Slip Gaji</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-pink-50">
                <?php if (empty($records)): ?>
                    <tr>
                        <td colspan="8" class="py-8 text-center text-slate-400">Belum ada data payroll untuk periode ini.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($records as $r): ?>
                        <tr class="hover:bg-pink-50/30">
                            <td class="py-3.5 px-4">
                                <p class="font-bold text-[#1E294B]"><?= e($r['full_name']) ?></p>
                                <p class="text-xs text-slate-500"><?= e($r['employee_code']) ?> • <?= e($r['ptkp']) ?> (TER <?= e($r['pph21_ter_category']) ?>)</p>
                            </td>
                            <td class="py-3.5 px-4 text-right"><?= e(number_format((float) ($r['work_days'] ?? 20), 0)) ?>/20</td>
                            <td class="py-3.5 px-4 text-right font-semibold"><?= e(format_rupiah((float) $r['gross_income'])) ?></td>
                            <td class="py-3.5 px-4 text-right text-rose-600 font-semibold">-<?= e(format_rupiah((float) $r['pph21_amount'])) ?></td>
                            <td class="py-3.5 px-4 text-right text-rose-600">-<?= e(format_rupiah((float) $r['bpjs_kes_employee'] + (float) $r['bpjs_tk_employee'])) ?></td>
                            <td class="py-3.5 px-4 text-right font-extrabold text-emerald-700"><?= e(format_rupiah((float) $r['net_salary'])) ?></td>
                            <td class="py-3.5 px-4">
                                <span class="px-2.5 py-1 rounded-full text-xs font-bold <?= $r['status'] === 'Paid' ? 'bg-emerald-100 text-emerald-800' : ($r['status'] === 'Draft' ? 'bg-amber-100 text-amber-800' : 'bg-purple-100 text-purple-800') ?>">
                                    <?= e($r['status']) ?>
                                </span>
                            </td>
                            <td class="py-3.5 px-4 text-right whitespace-nowrap space-x-1.5">
                                <?php if ($r['status'] === 'Draft' && $currentUser['role'] === 'super_admin'): ?>
                                    <form method="POST" class="inline" onsubmit="return confirm('Finalisasi payroll Draft ini? Pastikan hasil pajak sudah tervalidasi.')">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="finalize">
                                        <input type="hidden" name="record_id" value="<?= (int) $r['id'] ?>">
                                        <button type="submit" class="px-2.5 py-1.5 rounded-xl bg-purple-50 text-purple-700 border border-purple-200 text-xs font-bold">Finalisasi</button>
                                    </form>
                                <?php elseif ($r['status'] === 'Finalized'): ?>
                                    <form method="POST" class="inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="mark_paid">
                                        <input type="hidden" name="record_id" value="<?= (int) $r['id'] ?>">
                                        <button type="submit" onclick="return confirm('Konfirmasi pembayaran benar-benar telah dilakukan?')" class="px-2.5 py-1.5 rounded-xl bg-emerald-50 text-emerald-700 border border-emerald-200 text-xs font-bold">Tandai Paid</button>
                                    </form>
                                <?php endif; ?>

                                <a href="<?= e(BASE_URL) ?>/modules/payroll/payslip.php?id=<?= (int) $r['id'] ?>"
                                   class="px-3 py-1.5 rounded-xl <?= $r['status'] === 'Draft' ? 'bg-amber-600' : 'bg-[#1E294B]' ?> text-white text-xs font-bold">
                                    <?= $r['status'] === 'Draft' ? 'Lihat Draft' : 'Slip Gaji' ?>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
