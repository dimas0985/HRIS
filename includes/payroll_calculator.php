
<?php
/**
 * Paycloud HRIS — Backend Payroll, BPJS & PPh 21 TER Calculator
 * Uses ter_references table in MySQL (PP 58/2023 & PMK 168/2023).
 */

define('PAYCLOUD_CAP_BPJS_KES', 12000000.0);
define('PAYCLOUD_CAP_BPJS_JP', 11086300.0);

function get_ter_category_from_ptkp(?string $ptkp): string
{
    $p = strtoupper(trim((string) $ptkp));
    if (in_array($p, ['TK/0', 'TK/1', 'K/0'], true)) {
        return 'A';
    }
    if (in_array($p, ['TK/2', 'TK/3', 'K/1', 'K/2'], true)) {
        return 'B';
    }
    return 'C';
}

function lookup_ter_rate(PDO $pdo, string $category, float $taxableGross): float
{
    $stmt = $pdo->prepare(
        'SELECT rate_percent FROM ter_references
         WHERE category = ? AND min_income <= ? AND (max_income IS NULL OR max_income >= ?)
         ORDER BY min_income DESC LIMIT 1'
    );
    $stmt->execute([$category, $taxableGross, $taxableGross]);
    $rate = $stmt->fetchColumn();
    return $rate !== false ? (float) $rate : 0.0;
}

function calculate_bpjs_contributions(array $emp, float $wageBase, string $periodDate): array
{
    $joinTs = !empty($emp['join_date']) ? strtotime($emp['join_date']) : false;
    $refTs = strtotime($periodDate);
    $diffDays = ($joinTs && $refTs) ? max(0, (int) floor(($refTs - $joinTs) / 86400)) : 0;
    $monthsWorked = (int) floor($diffDays / 30);

    $isEligible = ($diffDays >= 180) || (($emp['bpjs_status'] ?? '') === 'Aktif');

    if (!$isEligible || $wageBase <= 0) {
        return [
            'eligible'       => false,
            'diff_days'      => $diffDays,
            'months_worked'  => $monthsWorked,
            'kes_company'    => 0.0,
            'kes_employee'   => 0.0,
            'jkk_company'    => 0.0,
            'jkm_company'    => 0.0,
            'jht_company'    => 0.0,
            'jht_employee'   => 0.0,
            'jp_company'     => 0.0,
            'jp_employee'    => 0.0,
            'tk_company'     => 0.0,
            'tk_employee'    => 0.0,
            'total_company'  => 0.0,
            'total_employee' => 0.0,
        ];
    }

    $baseKes = min($wageBase, PAYCLOUD_CAP_BPJS_KES);
    $kesCompany = round($baseKes * 0.04);
    $kesEmployee = round($baseKes * 0.01);

    $jkkCompany = round($wageBase * 0.0024);
    $jkmCompany = round($wageBase * 0.0030);
    $jhtCompany = round($wageBase * 0.037);
    $jhtEmployee = round($wageBase * 0.02);

    $baseJp = min($wageBase, PAYCLOUD_CAP_BPJS_JP);
    $jpCompany = round($baseJp * 0.02);
    $jpEmployee = round($baseJp * 0.01);

    $tkCompany = $jkkCompany + $jkmCompany + $jhtCompany + $jpCompany;
    $tkEmployee = $jhtEmployee + $jpEmployee;

    return [
        'eligible'       => true,
        'diff_days'      => $diffDays,
        'months_worked'  => $monthsWorked,
        'kes_company'    => $kesCompany,
        'kes_employee'   => $kesEmployee,
        'jkk_company'    => $jkkCompany,
        'jkm_company'    => $jkmCompany,
        'jht_company'    => $jhtCompany,
        'jht_employee'   => $jhtEmployee,
        'jp_company'     => $jpCompany,
        'jp_employee'    => $jpEmployee,
        'tk_company'     => $tkCompany,
        'tk_employee'    => $tkEmployee,
        'total_company'  => $kesCompany + $tkCompany,
        'total_employee' => $kesEmployee + $tkEmployee,
    ];
}

function calculate_employee_payroll_record(PDO $pdo, array $emp, int $year, int $month, array $inputs = []): array
{
    $periodStart = sprintf('%04d-%02d-01', $year, $month);
    $periodEnd = date('Y-m-t', strtotime($periodStart));
    $joinDate = (string) ($emp['join_date'] ?? $periodStart);
    $eligibleStart = max($joinDate, $periodStart);
    $eligibleEnd = $periodEnd;

    // Riwayat kontrak tetap menjadi salah satu batas masa kerja.
    $contractQuery = $pdo->prepare("
        SELECT contract_type, status, start_date, end_date
        FROM contract_histories
        WHERE employee_id = ?
          AND start_date <= ?
          AND (end_date IS NULL OR end_date >= ?)
        ORDER BY start_date DESC, id DESC
    ");
    $contractQuery->execute([(int) $emp['id'], $periodEnd, $periodStart]);
    $contracts = $contractQuery->fetchAll();

    $periodContract = $contracts[0] ?? null;
    $contractAtStart = null;

    foreach ($contracts as $contract) {
        if (
            $contract['start_date'] <= $periodStart
            && (empty($contract['end_date']) || $contract['end_date'] >= $periodStart)
        ) {
            $contractAtStart = $contract;
            break;
        }
    }

    if (
        $periodContract
        && !empty($periodContract['end_date'])
        && $periodContract['end_date'] < $eligibleEnd
    ) {
        $eligibleEnd = $periodContract['end_date'];
    }

    if (($periodContract['status'] ?? '') === 'Terminated') {
        $terminationDate = $periodContract['end_date'] ?: $periodContract['start_date'];

        if ($terminationDate < $eligibleEnd) {
            $eligibleEnd = $terminationDate;
        }
    }

    // Tanggal keluar Offboarding menjadi acuan utama tanggal kerja terakhir.
    // Ambil record Offboarding terbaru milik karyawan.
    $offboardingQuery = $pdo->prepare("
        SELECT exit_date
        FROM offboarding_records
        WHERE employee_id = ?
        ORDER BY created_at DESC, id DESC
        LIMIT 1
    ");
    $offboardingQuery->execute([(int) $emp['id']]);
    $offboardingDate = $offboardingQuery->fetchColumn();

    if (
        $offboardingDate
        && $offboardingDate <= $periodEnd
        && $offboardingDate < $eligibleEnd
    ) {
        $eligibleEnd = (string) $offboardingDate;
    }

    // Resignation tetap menjadi batas tambahan.
    // Gunakan tanggal yang lebih awal agar effective_date yang lebih akhir
    // tidak pernah menggeser tanggal keluar dari Offboarding.
    $resignQuery = $pdo->prepare("
        SELECT effective_date
        FROM employee_resignations
        WHERE employee_id = ?
          AND status = 'Recorded'
          AND effective_date <= ?
        ORDER BY effective_date ASC
        LIMIT 1
    ");
    $resignQuery->execute([(int) $emp['id'], $periodEnd]);
    $resignDate = $resignQuery->fetchColumn();

    if ($resignDate && $resignDate < $eligibleEnd) {
        $eligibleEnd = (string) $resignDate;
    }

    // HK menggunakan basis payroll tetap 30 hari dan 20 hari kerja.
    // Tanggal keluar dihitung inklusif sebagai hari kerja terakhir.
    $firstActiveDay = $eligibleStart <= $periodStart
        ? 1
        : max(1, (int) date('j', strtotime($eligibleStart)));

    $lastActiveDay = $eligibleEnd >= $periodEnd
        ? 30
        : min(30, (int) date('j', strtotime($eligibleEnd)));

    $activeCalendarDays = ($eligibleEnd < $periodStart)
        ? 0
        : max(0, $lastActiveDay - $firstActiveDay + 1);

    $rawWorkDays = (int) round(($activeCalendarDays / 30) * 20, 0);
    $workDays = (float) min(20, $rawWorkDays);
    $workDaysFlag = $rawWorkDays > 20
        ? 'HK hasil prorata melewati batas 20 hari dan dibatasi.'
        : null;

    $normalSalary = (float) ($inputs['base_salary'] ?? $emp['base_salary'] ?? 0);
    $probationSalary = (float) ($emp['probation_salary'] ?? 0);

    $isProbation = (($contractAtStart['contract_type'] ?? '') === 'REVIEW_3M')
        || (
            !$periodContract
            && (
                ($emp['employment_type'] ?? '') === 'Probation'
                || ($emp['employment_status'] ?? '') === 'Probation'
            )
        );

    // Tanggal kelulusan probation jika ada kontrak non-probation
    // yang dimulai di dalam periode berjalan.
    $graduationDate = null;

    foreach ($contracts as $contract) {
        if (
            ($contract['contract_type'] ?? '') !== 'REVIEW_3M'
            && $contract['start_date'] >= $periodStart
            && $contract['start_date'] <= $periodEnd
        ) {
            $graduationDate = $contract['start_date'];
            break;
        }
    }

    $appliedSalary = $normalSalary;
    $salaryFlag = null;

    if ($isProbation && $probationSalary > 0) {
        $appliedSalary = $probationSalary;

        if ($graduationDate) {
            $graduationDay = (int) date('j', strtotime($graduationDate));

            if ($graduationDay <= 20) {
                $probationDays = max(0, $graduationDay - $firstActiveDay);

                $normalDays = max(
                    0,
                    min($lastActiveDay, 30) - max($graduationDay, $firstActiveDay) + 1
                );

                $appliedSalary = ($probationSalary * $probationDays / 30)
                    + ($normalSalary * $normalDays / 30);
            } else {
                $salaryFlag = 'Kelulusan probation setelah tanggal 20; gaji normal berlaku periode berikutnya.';
            }
        }
    }

    if ($graduationDate && (int) date('j', strtotime($graduationDate)) > 20) {
        $salaryFlag = 'Kelulusan probation setelah tanggal 20; gaji normal berlaku periode berikutnya.';
    }

    if (
        (int) date('j', strtotime($joinDate)) > 20
        && $joinDate >= $periodStart
        && $joinDate <= $periodEnd
    ) {
        $salaryFlag = trim(
            ($salaryFlag ? $salaryFlag . ' ' : '')
            . 'Tanggal bergabung melewati cutoff tanggal 20; payroll prorata ditandai untuk ditinjau.'
        );
    }

    $baseSalary = round($appliedSalary * ($workDays / 20), 2);

    // Komponen payroll default dari database.
    $componentStmt = $pdo->query("
        SELECT component_type, COALESCE(SUM(default_amount), 0) AS amount
        FROM payroll_components
        WHERE is_active = 1
        GROUP BY component_type
    ");

    $componentDefaults = [
        'allowance' => 0.0,
        'deduction' => 0.0,
    ];

    foreach ($componentStmt->fetchAll() as $component) {
        $componentDefaults[$component['component_type']] = (float) $component['amount'];
    }

    $allowances = array_key_exists('allowances', $inputs)
        ? (float) $inputs['allowances']
        : round($componentDefaults['allowance'] * ($workDays / 20), 2);

    $overtime = (float) ($inputs['overtime'] ?? 0);
    $bonusThr = (float) ($inputs['bonus_thr'] ?? 0);

    $deductions = array_key_exists('deductions', $inputs)
        ? (float) $inputs['deductions']
        : round($componentDefaults['deduction'] * ($workDays / 20), 2);

    $grossIncome = $baseSalary + $allowances + $overtime + $bonusThr;

    $periodDate = sprintf('%04d-%02d-25', $year, $month);

    $bpjs = calculate_bpjs_contributions(
        $emp,
        $baseSalary + $allowances,
        $periodDate
    );

    // Per PP 58/2023, JKK, JKM, dan BPJS Kesehatan
    // yang dibayar perusahaan masuk ke penghasilan bruto kena pajak.
    $taxableGross = $grossIncome
        + $bpjs['kes_company']
        + $bpjs['jkk_company']
        + $bpjs['jkm_company'];

    $terCategory = get_ter_category_from_ptkp($emp['ptkp'] ?? 'TK/0');
    $terRate = lookup_ter_rate($pdo, $terCategory, $taxableGross);
    $pph21Amount = round($taxableGross * $terRate);

    $totalEmpDeductions = $deductions
        + $pph21Amount
        + $bpjs['total_employee'];

    $netSalary = max(0.0, $grossIncome - $totalEmpDeductions);

    return [
        'base_salary'        => $baseSalary,
        'work_days'          => $workDays,
        'salary_flag'        => $salaryFlag,
        'work_days_flag'     => $workDaysFlag,
        'allowances'         => $allowances,
        'overtime'           => $overtime,
        'bonus_thr'          => $bonusThr,
        'deductions'         => $deductions,
        'bpjs_kes_company'   => $bpjs['kes_company'],
        'bpjs_kes_employee'  => $bpjs['kes_employee'],
        'bpjs_tk_company'    => $bpjs['tk_company'],
        'bpjs_tk_employee'   => $bpjs['tk_employee'],
        'gross_income'       => $grossIncome,
        'pph21_ter_category' => $terCategory,
        'pph21_ter_rate'     => $terRate,
        'pph21_amount'       => $pph21Amount,
        'net_salary'         => $netSalary,
    ];
}
