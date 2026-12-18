<?php
/**
 * Paycloud HRIS — Excel (PhpSpreadsheet) & PDF (Dompdf) Export Helper
 */

require_once __DIR__ . '/functions.php';

$autoload = BASE_PATH . '/vendor/autoload.php';
if (file_exists($autoload)) {
    require_once $autoload;
}

use Dompdf\Dompdf;
use Dompdf\Options;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

function export_excel_table(string $title, array $headers, array $rows, string $fileBase): void
{
    if (!class_exists(Spreadsheet::class)) {
        http_response_code(500);
        exit('PhpSpreadsheet belum terpasang di vendor/.');
    }

    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle(substr(preg_replace('/[^a-zA-Z0-9 ]/', '', $title), 0, 30) ?: 'Report');

    // Title row
    $sheet->setCellValue('A1', $title);
    $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);

    // Header row at row 3
    foreach ($headers as $colIdx => $headerText) {
        $colLetter = Coordinate::stringFromColumnIndex($colIdx + 1);
        $cell = $colLetter . '3';
        $sheet->setCellValue($cell, $headerText);
        $sheet->getStyle($cell)->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $sheet->getStyle($cell)->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()->setRGB('1E294B');
        $sheet->getColumnDimension($colLetter)->setAutoSize(true);
    }

    // Data rows starting at row 4
    $rowNum = 4;
    foreach ($rows as $row) {
        foreach (array_values($row) as $colIdx => $val) {
            $colLetter = Coordinate::stringFromColumnIndex($colIdx + 1);
            $sheet->setCellValue($colLetter . $rowNum, $val);
        }
        $rowNum++;
    }

    $safeBase = preg_replace('/[^a-zA-Z0-9_-]/', '_', $fileBase);
    if (class_exists('ZipArchive')) {
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $safeBase . '.xlsx"');
        $writer = new Xlsx($spreadsheet);
    } else {
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment; filename="' . $safeBase . '.xls"');
        $writer = new Xls($spreadsheet);
    }
    header('Cache-Control: max-age=0');
    $writer->save('php://output');
    exit;
}

function export_pdf_html(string $html, string $fileBase, string $orientation = 'landscape'): void
{
    if (!class_exists(Dompdf::class)) {
        http_response_code(500);
        exit('Dompdf belum terpasang di vendor/.');
    }

    $options = new Options();
    $options->set('isRemoteEnabled', false);
    $options->set('defaultFont', 'DejaVu Sans');

    $dompdf = new Dompdf($options);
    $dompdf->loadHtml($html, 'UTF-8');
    $dompdf->setPaper('A4', $orientation);
    $dompdf->render();

    $safeBase = preg_replace('/[^a-zA-Z0-9_-]/', '_', $fileBase);
    $dompdf->stream($safeBase . '.pdf', ['Attachment' => true]);
    exit;
}

function build_pdf_report_html(string $title, array $company, array $headers, array $rows): string
{
    $th = '';
    foreach ($headers as $h) {
        $th .= '<th style="background:#1E294B;color:#fff;padding:7px 8px;border:1px solid #cbd5e1;text-align:left;">' . e((string) $h) . '</th>';
    }
    $tr = '';
    foreach ($rows as $idx => $row) {
        $bg = ($idx % 2 === 1) ? '#FDF2F8' : '#FFFFFF';
        $tr .= '<tr style="background:' . $bg . ';">';
        foreach ($row as $cell) {
            $tr .= '<td style="padding:6px 8px;border:1px solid #e2e8f0;">' . e((string) $cell) . '</td>';
        }
        $tr .= '</tr>';
    }
    return '<!DOCTYPE html><html><head><meta charset="UTF-8"><style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1E294B; }
        h1 { font-size: 15px; margin: 0 0 4px 0; }
        p { margin: 0 0 12px 0; color: #64748b; font-size: 9px; }
        table { width: 100%; border-collapse: collapse; }
    </style></head><body>'
        . '<h1>' . e($title) . '</h1>'
        . '<p>' . e($company['company_name'] ?? 'Paycloud') . ' • Dicetak: ' . date('d/m/Y H:i') . '</p>'
        . '<table><thead><tr>' . $th . '</tr></thead><tbody>' . $tr . '</tbody></table>'
        . '</body></html>';
}
