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
            'eligible'      => false,
            'diff_days'     => $diffDays,
            'months_worked' => $monthsWorked,
            'kes_company'   => 0.0,
            'kes_employee'  => 0.0,
            'jkk_company'   => 0.0,
            'jkm_company'   => 0.0,
            'jht_company'   => 0.0,
            'jht_employee'  => 0.0,
            'jp_company'    => 0.0,
            'jp_employee'   => 0.0,
            'tk_company'    => 0.0,
            'tk_employee'   => 0.0,
            'total_company' => 0.0,
            'total_employee'=> 0.0,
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
        'eligible'      => true,
        'diff_days'     => $diffDays,
        'months_worked' => $monthsWorked,
        'kes_company'   => $kesCompany,
        'kes_employee'  => $kesEmployee,
        'jkk_company'   => $jkkCompany,
        'jkm_company'   => $jkmCompany,
        'jht_company'   => $jhtCompany,
        'jht_employee'  => $jhtEmployee,
        'jp_company'    => $jpCompany,
        'jp_employee'   => $jpEmployee,
        'tk_company'    => $tkCompany,
        'tk_employee'   => $tkEmployee,
        'total_company' => $kesCompany + $tkCompany,
        'total_employee'=> $kesEmployee + $tkEmployee,
    ];
}

function calculate_employee_payroll_record(PDO $pdo, array $emp, int $year, int $month, array $inputs = []): array
{
    $isProbation = (($emp['employment_type'] ?? '') === 'Probation' || ($emp['employment_status'] ?? '') === 'Probation');
    $baseSalary = isset($inputs['base_salary'])
        ? (float) $inputs['base_salary']
        : ($isProbation && (float) ($emp['probation_salary'] ?? 0) > 0 ? (float) $emp['probation_salary'] : (float) $emp['base_salary']);

    $allowances = (float) ($inputs['allowances'] ?? 0);
    $overtime = (float) ($inputs['overtime'] ?? 0);
    $bonusThr = (float) ($inputs['bonus_thr'] ?? 0);
    $deductions = (float) ($inputs['deductions'] ?? 0);

    $grossIncome = $baseSalary + $allowances + $overtime + $bonusThr;
    $periodDate = sprintf('%04d-%02d-25', $year, $month);
    $bpjs = calculate_bpjs_contributions($emp, $baseSalary + $allowances, $periodDate);

    // Per PP 58/2023, employer-paid JKK, JKM, and BPJS Kesehatan are added to taxable gross
    $taxableGross = $grossIncome + $bpjs['kes_company'] + $bpjs['jkk_company'] + $bpjs['jkm_company'];
    $terCategory = get_ter_category_from_ptkp($emp['ptkp'] ?? 'TK/0');
    $terRate = lookup_ter_rate($pdo, $terCategory, $taxableGross);
    $pph21Amount = round($taxableGross * $terRate);

    $totalEmpDeductions = $deductions + $pph21Amount + $bpjs['total_employee'];
    $netSalary = max(0.0, $grossIncome - $totalEmpDeductions);

    return [
        'base_salary'        => $baseSalary,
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
