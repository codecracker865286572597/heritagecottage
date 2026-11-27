<?php
/**
 * Report Export Endpoint (PDF, XLSX, CSV)
 * Heritage Cottage Hotel Management System
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/analytics_functions.php';
require_once __DIR__ . '/../includes/export_functions.php';

// Restrict financial & guest analytics exports to admin and manager roles
require_admin_login(['admin', 'manager']);

$format      = strtolower(trim($_GET['format'] ?? 'csv'));
$preset      = trim($_GET['preset'] ?? 'this_month');
$customStart = $_GET['start_date'] ?? null;
$customEnd   = $_GET['end_date'] ?? null;

$report = build_full_analytics_report($pdo, $preset, $customStart, $customEnd);
$slug   = 'heritage-cottage-report-' . $report['range']['start_date'] . '-to-' . $report['range']['end_date'];

// Clean any accidental output buffering before streaming binary file
while (ob_get_level() > 0) {
    ob_end_clean();
}

if ($format === 'pdf') {
    $pdfBinary = generate_report_pdf_string($report);
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $slug . '.pdf"');
    header('Content-Length: ' . strlen($pdfBinary));
    echo $pdfBinary;
    exit;
} elseif ($format === 'xlsx') {
    $xlsxBinary = generate_report_xlsx_string($report);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $slug . '.xlsx"');
    header('Content-Length: ' . strlen($xlsxBinary));
    echo $xlsxBinary;
    exit;
} else {
    $csvContent = generate_report_csv_string($report);
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $slug . '.csv"');
    header('Content-Length: ' . strlen($csvContent));
    echo $csvContent;
    exit;
}
