<?php
/**
 * Report Export Service (CSV, XLSX, PDF)
 * Heritage Cottage Hotel Management System
 *
 * Pure-PHP implementations that work in XAMPP Windows without requiring
 * Composer, ext-zip, or ext-gd.
 */

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/fpdf/fpdf.php';

/**
 * Flatten report data into structured tabular sections for CSV/XLSX/PDF export.
 */
function _format_report_rows(array $report): array
{
    $b = $report['bookings'];
    $r = $report['revenue'];
    $o = $report['occupancy'];
    $g = $report['guests'];

    $summaryRows = [
        ['Metric', 'Value'],
        ['Total Reservations', (string)$b['total_bookings']],
        ['Confirmed Reservations', (string)$b['confirmed_bookings']],
        ['Pending Reservations', (string)$b['pending_bookings']],
        ['Checked-In Stays', (string)$b['checked_in_bookings']],
        ['Completed Stays', (string)$b['completed_bookings']],
        ['Cancelled Reservations', (string)$b['cancelled_bookings']],
        ['Upcoming Arrivals (From Today)', (string)$b['upcoming_arrivals']],
        ['Total Booking Value (Non-Cancelled)', format_price($b['total_booking_value'])],
        ['Verified Payments Collected', format_price($r['verified_collected'])],
        ['Pending Verification Amount', format_price($r['pending_amount'])],
        ['Refunded Amount', format_price($r['refunded_amount'])],
        ['Net Revenue (After Refunds)', format_price($r['net_revenue'])],
        ['Outstanding Booking Balances', format_price($r['outstanding_balance'])],
        ['Occupancy Rate (Room-Nights)', $o['occupancy_pct'] . '% (' . $o['occupied_room_nights'] . ' / ' . $o['available_room_nights'] . ' room-nights)'],
        ['Active Physical Rooms', $o['active_rooms'] . ' of ' . $o['total_rooms']],
        ['Unique Guests (Period)', (string)$g['total_unique_guests']],
        ['New vs Returning Guests', $g['new_guests'] . ' new / ' . $g['returning_guests'] . ' returning'],
        ['Average Length of Stay', $g['avg_length_of_stay'] . ' night(s)'],
    ];

    $methodRows = [['Payment Method', 'Transactions', 'Verified Amount', '% Share']];
    foreach ($r['method_breakdown'] as $m) {
        $methodRows[] = [
            ucwords(str_replace('_', ' ', $m['payment_method'])),
            (string)$m['txn_count'],
            format_price($m['total_amount']),
            ($m['share_pct'] ?? 0) . '%',
        ];
    }

    $outstandingRows = [['Booking Ref', 'Guest', 'Check-In', 'Check-Out', 'Status', 'Booking Value', 'Verified Paid', 'Outstanding']];
    foreach (($r['outstanding_bookings'] ?? []) as $ob) {
        $outstandingRows[] = [
            $ob['booking_reference'],
            $ob['guest_name'],
            $ob['check_in'],
            $ob['check_out'],
            ucfirst($ob['booking_status']),
            format_price($ob['total_amount']),
            format_price($ob['verified_paid']),
            format_price($ob['outstanding_balance']),
        ];
    }

    $categoryRows = [['Room Category', 'Active Units', 'Bookings', 'Room-Nights', 'Avg Stay (Nights)', 'Utilization %', 'Booked Value', 'Verified Collected']];
    foreach ($report['room_performance'] as $rp) {
        $categoryRows[] = [
            $rp['type_name'],
            (string)$rp['active_units'],
            (string)$rp['bookings_count'],
            (string)$rp['room_nights'],
            (string)$rp['avg_duration'],
            $rp['utilization_pct'] . '%',
            format_price($rp['booked_value']),
            format_price($rp['verified_revenue']),
        ];
    }

    $guestRows = [['Guest Name', 'Email', 'Phone', 'Bookings', 'Nights', 'Billed', 'Verified Paid', 'Balance']];
    foreach ($g['top_guests'] as $tg) {
        $bal = max(0.0, (float)$tg['billed_in_period'] - (float)$tg['paid_in_period']);
        $guestRows[] = [
            $tg['guest_name'],
            $tg['guest_email'],
            $tg['guest_phone'],
            (string)$tg['bookings_in_period'],
            (string)$tg['nights_in_period'],
            format_price($tg['billed_in_period']),
            format_price($tg['paid_in_period']),
            format_price($bal),
        ];
    }

    return [
        'summary'     => $summaryRows,
        'methods'     => $methodRows,
        'outstanding' => $outstandingRows,
        'categories'  => $categoryRows,
        'guests'      => $guestRows,
    ];
}

/**
 * Generate CSV content as a string (testable without sending HTTP headers).
 */
function generate_report_csv_string(array $report): string
{
    $sections = _format_report_rows($report);
    $fp = fopen('php://temp', 'r+');
    fwrite($fp, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel

    fputcsv($fp, [$report['hotel_name'] . ' - Reports & Analytics']);
    fputcsv($fp, ['Reporting Period', $report['range']['label']]);
    fputcsv($fp, ['Generated At', $report['generated_at']]);
    fputcsv($fp, []);

    $titles = [
        'summary'     => 'EXECUTIVE SUMMARY',
        'methods'     => 'VERIFIED PAYMENTS BY METHOD',
        'outstanding' => 'OUTSTANDING BALANCES REPORT',
        'categories'  => 'ROOM CATEGORY PERFORMANCE',
        'guests'      => 'GUEST ANALYTICS',
    ];

    foreach ($titles as $key => $title) {
        fputcsv($fp, [$title]);
        foreach ($sections[$key] as $row) {
            fputcsv($fp, $row);
        }
        fputcsv($fp, []);
    }

    rewind($fp);
    $csv = stream_get_contents($fp);
    fclose($fp);
    return $csv;
}

/**
 * Build a valid OOXML (.xlsx) binary string in pure PHP (no ext-zip required).
 */
function generate_report_xlsx_string(array $report): string
{
    $sections = _format_report_rows($report);

    $allRows = [
        [$report['hotel_name'] . ' — Reports & Analytics'],
        ['Reporting Period:', $report['range']['label']],
        ['Generated At:', $report['generated_at']],
        [],
        ['EXECUTIVE SUMMARY'],
    ];
    foreach ($sections['summary'] as $r) { $allRows[] = $r; }
    $allRows[] = [];
    $allRows[] = ['VERIFIED PAYMENTS BY METHOD'];
    foreach ($sections['methods'] as $r) { $allRows[] = $r; }
    $allRows[] = [];
    $allRows[] = ['OUTSTANDING BALANCES REPORT'];
    foreach ($sections['outstanding'] as $r) { $allRows[] = $r; }
    $allRows[] = [];
    $allRows[] = ['ROOM CATEGORY PERFORMANCE'];
    foreach ($sections['categories'] as $r) { $allRows[] = $r; }
    $allRows[] = [];
    $allRows[] = ['GUEST ANALYTICS'];
    foreach ($sections['guests'] as $r) { $allRows[] = $r; }

    $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
    $sheetXml .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
    $rowNum = 1;
    foreach ($allRows as $row) {
        $sheetXml .= '<row r="' . $rowNum . '">';
        $colIdx = 0;
        foreach ($row as $cell) {
            $colRef = _xlsx_col_letter($colIdx) . $rowNum;
            $val = htmlspecialchars((string)$cell, ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $sheetXml .= '<c r="' . $colRef . '" t="inlineStr"><is><t>' . $val . '</t></is></c>';
            $colIdx++;
        }
        $sheetXml .= '</row>';
        $rowNum++;
    }
    $sheetXml .= '</sheetData></worksheet>';

    $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
        . '</Types>';

    $rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
        . '</Relationships>';

    $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<sheets><sheet name="Analytics Report" sheetId="1" r:id="rId1"/></sheets>'
        . '</workbook>';

    $wbRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
        . '</Relationships>';

    return _build_stored_zip([
        '[Content_Types].xml'        => $contentTypes,
        '_rels/.rels'                => $rels,
        'xl/workbook.xml'            => $workbook,
        'xl/_rels/workbook.xml.rels' => $wbRels,
        'xl/worksheets/sheet1.xml'   => $sheetXml,
    ]);
}

function _xlsx_col_letter(int $index): string
{
    $letter = '';
    while ($index >= 0) {
        $letter = chr(($index % 26) + 65) . $letter;
        $index = intdiv($index, 26) - 1;
    }
    return $letter;
}

/**
 * Pure-PHP uncompressed (STORE) ZIP builder so XLSX works without ext-zip.
 */
function _build_stored_zip(array $files): string
{
    $data = '';
    $centralDir = '';
    $offset = 0;
    $count = 0;

    foreach ($files as $name => $content) {
        $crc  = crc32($content);
        $len  = strlen($content);
        $nLen = strlen($name);

        // Local file header
        $local = pack('VvvvvvVVVvv', 0x04034b50, 20, 0, 0, 0, 0, $crc, $len, $len, $nLen, 0) . $name . $content;
        $data .= $local;

        // Central directory header
        $centralDir .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, 0, 0, 0, $crc, $len, $len, $nLen, 0, 0, 0, 0, 0, $offset) . $name;

        $offset += strlen($local);
        $count++;
    }

    $eocd = pack('VvvvvVVv', 0x06054b50, 0, 0, $count, $count, strlen($centralDir), $offset, 0);
    return $data . $centralDir . $eocd;
}

/**
 * Generate a downloadable PDF binary string using FPDF.
 */
function generate_report_pdf_string(array $report): string
{
    $sections = _format_report_rows($report);

    $pdf = new FPDF('P', 'mm', 'A4');
    $pdf->SetAutoPageBreak(true, 15);
    $pdf->AddPage();

    // Header Banner
    $pdf->SetFillColor(41, 74, 54); // #294A36
    $pdf->SetTextColor(255, 255, 255);
    $pdf->SetFont('Arial', 'B', 16);
    $pdf->Cell(0, 12, _pdf_txt($report['hotel_name'] . ' - Reports & Analytics'), 0, 1, 'L', true);

    $pdf->SetFont('Arial', '', 9);
    $pdf->SetTextColor(60, 60, 60);
    $pdf->Ln(3);
    $pdf->Cell(0, 5, _pdf_txt('Reporting Period: ' . $report['range']['label']), 0, 1);
    $pdf->Cell(0, 5, _pdf_txt('Generated At: ' . $report['generated_at']), 0, 1);
    $pdf->Ln(4);

    // 1. Executive Summary
    _pdf_section_title($pdf, 'Executive Summary');
    foreach ($sections['summary'] as $idx => $row) {
        if ($idx === 0) {
            $pdf->SetFont('Arial', 'B', 9);
            $pdf->SetFillColor(244, 241, 232);
            $pdf->Cell(95, 7, _pdf_txt($row[0]), 1, 0, 'L', true);
            $pdf->Cell(95, 7, _pdf_txt($row[1]), 1, 1, 'R', true);
        } else {
            $pdf->SetFont('Arial', '', 9);
            $pdf->Cell(95, 6, _pdf_txt($row[0]), 1, 0, 'L');
            $pdf->Cell(95, 6, _pdf_txt($row[1]), 1, 1, 'R');
        }
    }
    $pdf->Ln(5);

    // 2. Payment Methods
    _pdf_section_title($pdf, 'Verified Payments by Method');
    $mWidths = [60, 35, 60, 35];
    foreach ($sections['methods'] as $idx => $row) {
        $pdf->SetFont('Arial', $idx === 0 ? 'B' : '', 9);
        $pdf->SetFillColor(244, 241, 232);
        $pdf->Cell($mWidths[0], 6, _pdf_txt($row[0]), 1, 0, 'L', $idx === 0);
        $pdf->Cell($mWidths[1], 6, _pdf_txt($row[1]), 1, 0, 'C', $idx === 0);
        $pdf->Cell($mWidths[2], 6, _pdf_txt($row[2]), 1, 0, 'R', $idx === 0);
        $pdf->Cell($mWidths[3], 6, _pdf_txt($row[3]), 1, 1, 'R', $idx === 0);
    }
    $pdf->Ln(5);

    // 2b. Outstanding Balances (Top 20)
    if (count($sections['outstanding']) > 1) {
        _pdf_section_title($pdf, 'Outstanding Balances Report');
        $oWidths = [28, 38, 22, 22, 22, 29, 29];
        foreach (array_slice($sections['outstanding'], 0, 21) as $idx => $row) {
            $pdf->SetFont('Arial', $idx === 0 ? 'B' : '', 7.5);
            $pdf->SetFillColor(244, 241, 232);
            $cols = [$row[0], $row[1], $row[2], $row[4], $row[5], $row[6], $row[7]];
            foreach ($cols as $i => $cell) {
                $align = ($i >= 4) ? 'R' : 'L';
                $ln    = ($i === count($cols) - 1) ? 1 : 0;
                $pdf->Cell($oWidths[$i], 6, _pdf_txt(substr($cell, 0, 20)), 1, $ln, $align, $idx === 0);
            }
        }
        $pdf->Ln(5);
    }

    // 3. Room Category Performance
    _pdf_section_title($pdf, 'Room Category Performance');
    $cWidths = [42, 16, 18, 22, 20, 20, 26, 26];
    foreach ($sections['categories'] as $idx => $row) {
        $pdf->SetFont('Arial', $idx === 0 ? 'B' : '', 7.5);
        $pdf->SetFillColor(244, 241, 232);
        foreach ($row as $i => $cell) {
            $align = ($i === 0) ? 'L' : 'R';
            $ln    = ($i === count($row) - 1) ? 1 : 0;
            $pdf->Cell($cWidths[$i], 6, _pdf_txt(substr($cell, 0, 24)), 1, $ln, $align, $idx === 0);
        }
    }
    $pdf->Ln(5);

    // 4. Guest Summary (Top 15)
    _pdf_section_title($pdf, 'Guest Analytics (Top Guests in Period)');
    $gWidths = [40, 48, 28, 16, 28, 30];
    foreach (array_slice($sections['guests'], 0, 16) as $idx => $row) {
        $pdf->SetFont('Arial', $idx === 0 ? 'B' : '', 7.5);
        $pdf->SetFillColor(244, 241, 232);
        $cols = [$row[0], $row[1], $row[2], $row[3], $row[6], $row[7]];
        foreach ($cols as $i => $cell) {
            $align = ($i >= 3) ? 'R' : 'L';
            $ln    = ($i === count($cols) - 1) ? 1 : 0;
            $pdf->Cell($gWidths[$i], 6, _pdf_txt(substr($cell, 0, 28)), 1, $ln, $align, $idx === 0);
        }
    }

    return $pdf->Output('S');
}

function _pdf_section_title(FPDF $pdf, string $title): void
{
    $pdf->SetFont('Arial', 'B', 11);
    $pdf->SetTextColor(41, 74, 54);
    $pdf->Cell(0, 7, _pdf_txt($title), 0, 1);
    $pdf->SetTextColor(40, 40, 40);
}

function _pdf_txt(string $text): string
{
    $text = str_replace(['—', '–', '•'], ['-', '-', '*'], $text);
    $converted = @iconv('UTF-8', 'ISO-8859-1//TRANSLIT//IGNORE', $text);
    return $converted !== false ? $converted : $text;
}
