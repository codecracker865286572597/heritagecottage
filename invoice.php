<?php
/**
 * Booking Folio / Payment Receipt
 * Heritage Cottage Hotel Management System
 *
 * Accessed via: invoice.php?ref=HC-YYYY-XXXX
 * No authentication required – uses booking reference (non-guessable) for security.
 * Shows only VERIFIED payments. Pending / cancelled / failed payments are excluded.
 * This is NOT an official tax invoice – it is an internal payment receipt / booking folio.
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/payment_functions.php';

$reference = trim($_GET['ref'] ?? '');
$booking   = null;
$payments  = [];
$summary   = null;
$nights    = 0;

if (!empty($reference)) {
    try {
        // Load booking with room details
        $stmt = $pdo->prepare('
            SELECT
                b.*,
                br.nightly_rate,
                r.room_number,
                rt.type_name,
                rt.max_guests
            FROM bookings b
            JOIN booking_rooms br ON br.booking_id = b.booking_id
            JOIN rooms r          ON r.room_id      = br.room_id
            JOIN room_types rt    ON rt.room_type_id = r.room_type_id
            WHERE b.booking_reference = :ref
            LIMIT 1
        ');
        $stmt->execute([':ref' => $reference]);
        $booking = $stmt->fetch();

        if ($booking) {
            $nights  = (new DateTime($booking['check_in']))->diff(new DateTime($booking['check_out']))->days;
            $summary = get_booking_payment_summary($pdo, (int)$booking['booking_id']);

            // Load ONLY verified payments for this booking
            $pStmt = $pdo->prepare('
                SELECT
                    p.*,
                    pm.method_name AS method_label,
                    au.full_name   AS verified_by_name
                FROM payments p
                LEFT JOIN payment_methods pm ON pm.payment_method_id = p.payment_method_id
                LEFT JOIN admin_users au      ON au.admin_id           = p.verified_by
                WHERE p.booking_id = :bid AND p.payment_status = "verified"
                ORDER BY p.payment_date ASC
            ');
            $pStmt->execute([':bid' => $booking['booking_id']]);
            $payments = $pStmt->fetchAll();
        }
    } catch (PDOException $e) {
        error_log('invoice.php error: ' . $e->getMessage());
    }
}

$invoiceNumber = $booking ? 'HC-INV-' . strtoupper(substr(md5($booking['booking_reference']), 0, 8)) : '';
$printDate     = date('d M Y');
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Booking Folio – <?= $booking ? e($booking['booking_reference']) : 'Not Found' ?> | Heritage Cottage Hotel</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Playfair+Display:wght@500;600;700&display=swap" rel="stylesheet">
<style>
    :root {
        --primary: #294A36;
        --accent:  #B58A43;
        --bg:      #F5F2EA;
        --surface: #FFFFFF;
        --text:    #2D2D2D;
        --muted:   #6B7280;
    }
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body {
        font-family: 'Inter', sans-serif;
        background: var(--bg);
        color: var(--text);
        min-height: 100vh;
    }
    .invoice-wrap {
        max-width: 760px;
        margin: 36px auto;
        padding: 0 20px 60px;
    }
    .print-actions {
        text-align: center;
        margin-bottom: 20px;
        display: flex;
        gap: 12px;
        justify-content: center;
        flex-wrap: wrap;
    }
    .btn-print {
        background: var(--surface);
        color: var(--primary);
        border: 1.5px solid var(--primary);
        padding: 10px 22px;
        border-radius: 8px;
        font-size: 0.9rem;
        font-weight: 600;
        cursor: pointer;
        text-decoration: none;
        transition: all 0.2s;
    }
    .btn-print:hover { background: var(--primary); color: #fff; }
    .btn-home {
        background: var(--primary);
        color: #fff;
        padding: 10px 22px;
        border-radius: 8px;
        font-size: 0.9rem;
        font-weight: 600;
        text-decoration: none;
        transition: all 0.2s;
    }
    .btn-home:hover { background: var(--accent); }
    .invoice-card {
        background: var(--surface);
        border-radius: 12px;
        border: 1px solid rgba(0,0,0,0.08);
        overflow: hidden;
        box-shadow: 0 8px 24px rgba(0,0,0,0.06);
    }
    .invoice-top {
        background: var(--primary);
        color: #fff;
        padding: 28px 36px;
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 20px;
    }
    .hotel-name {
        font-family: 'Playfair Display', serif;
        font-size: 1.4rem;
        font-weight: 700;
    }
    .hotel-sub {
        font-size: 0.75rem;
        color: rgba(255,255,255,0.65);
        text-transform: uppercase;
        letter-spacing: 2px;
        margin-top: 4px;
    }
    .hotel-contact {
        font-size: 0.8rem;
        color: rgba(255,255,255,0.75);
        margin-top: 10px;
        line-height: 1.6;
    }
    .doc-info { text-align: right; }
    .doc-title {
        font-size: 1.2rem;
        font-weight: 700;
        letter-spacing: 1px;
        text-transform: uppercase;
        color: var(--accent);
    }
    .doc-ref {
        font-size: 0.82rem;
        color: rgba(255,255,255,0.75);
        margin-top: 6px;
    }
    .invoice-body { padding: 32px 36px; }
    .two-col {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 24px;
        margin-bottom: 28px;
    }
    .info-block .label {
        font-size: 0.72rem;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        color: var(--muted);
        margin-bottom: 4px;
    }
    .info-block .value {
        font-size: 0.95rem;
        font-weight: 600;
        color: var(--text);
    }
    .info-block .value.large {
        font-size: 1.3rem;
        color: var(--primary);
        letter-spacing: 2px;
        font-family: monospace;
    }
    table.folio-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 0.88rem;
        margin-bottom: 20px;
    }
    .folio-table th {
        background: var(--primary);
        color: #fff;
        padding: 10px 14px;
        text-align: left;
        font-size: 0.8rem;
    }
    .folio-table th:last-child,
    .folio-table td:last-child { text-align: right; }
    .folio-table td {
        padding: 10px 14px;
        border-bottom: 1px solid rgba(0,0,0,0.06);
    }
    .folio-table tr:nth-child(even) td { background: #FAFAF8; }
    .folio-table .subtotal-row td {
        background: #F4F1E8;
        font-weight: 600;
        border-top: 2px solid rgba(0,0,0,0.1);
    }
    .folio-table .total-row td {
        background: var(--primary);
        color: #fff;
        font-weight: 700;
        font-size: 1rem;
    }
    .folio-table .balance-row td {
        font-weight: 700;
        font-size: 1rem;
    }
    .payment-pill {
        display: inline-block;
        background: #EDF7ED;
        color: #065F46;
        border: 1px solid #A7F3D0;
        padding: 2px 8px;
        border-radius: 20px;
        font-size: 0.75rem;
        font-weight: 600;
    }
    .notice-box {
        background: #FEF3C7;
        border: 1px solid #FDE68A;
        border-radius: 8px;
        padding: 14px 18px;
        font-size: 0.82rem;
        color: #92400E;
        margin-top: 20px;
    }
    .notice-box.paid-notice {
        background: #EDF7ED;
        border-color: #A7F3D0;
        color: #065F46;
    }
    .footer-note {
        text-align: center;
        margin-top: 24px;
        font-size: 0.75rem;
        color: var(--muted);
        line-height: 1.6;
    }
    .divider { border:none; border-top: 1px solid rgba(0,0,0,0.08); margin: 24px 0; }
    .not-found {
        background: var(--surface);
        border-radius: 12px;
        padding: 60px 36px;
        text-align: center;
        border: 1px solid rgba(0,0,0,0.08);
    }
    @media print {
        .print-actions { display: none !important; }
        .invoice-wrap { margin: 0; padding: 0; max-width: 100%; }
        body { background: #fff; }
        .invoice-card { box-shadow: none; border: none; }
    }
    @media (max-width: 600px) {
        .two-col { grid-template-columns: 1fr; }
        .invoice-top { flex-direction: column; }
        .doc-info { text-align: left; }
        .invoice-body { padding: 24px 20px; }
    }
</style>
</head>
<body>

<div class="invoice-wrap">

<?php if ($booking): ?>

    <div class="print-actions">
        <a href="index.html" class="btn-home">← Back to Home</a>
        <button class="btn-print" onclick="window.print()">🖨 Print / Save PDF</button>
        <a href="voucher.php?ref=<?= e($booking['booking_reference']) ?>" class="btn-print">View Voucher</a>
    </div>

    <div class="invoice-card">

        <!-- Invoice Header -->
        <div class="invoice-top">
            <div>
                <div class="hotel-name">Heritage Cottage Hotel</div>
                <div class="hotel-sub">Padogo Pazuri</div>
                <div class="hotel-contact">
                    Msamala, B4, Songea, Tanzania<br>
                    +255 756 653 544<br>
                    Hyerafrancis9@gmail.com
                </div>
            </div>
            <div class="doc-info">
                <div class="doc-title">Booking Folio</div>
                <div class="doc-ref">Ref: <?= e($invoiceNumber) ?></div>
                <div class="doc-ref">Date: <?= $printDate ?></div>
            </div>
        </div>

        <div class="invoice-body">

            <!-- Guest & Booking Info -->
            <div class="two-col">
                <div class="info-block">
                    <div class="label">Booking Reference</div>
                    <div class="value large"><?= e($booking['booking_reference']) ?></div>
                </div>
                <div class="info-block">
                    <div class="label">Booking Status</div>
                    <div class="value"><?= ucfirst($booking['booking_status']) ?></div>
                </div>
                <div class="info-block">
                    <div class="label">Guest Name</div>
                    <div class="value"><?= e($booking['guest_name']) ?></div>
                </div>
                <div class="info-block">
                    <div class="label">Contact</div>
                    <div class="value" style="font-size:0.88rem;"><?= e($booking['guest_phone']) ?><br><?= e($booking['guest_email']) ?></div>
                </div>
                <div class="info-block">
                    <div class="label">Check-In</div>
                    <div class="value"><?= date('D, d M Y', strtotime($booking['check_in'])) ?></div>
                </div>
                <div class="info-block">
                    <div class="label">Check-Out</div>
                    <div class="value"><?= date('D, d M Y', strtotime($booking['check_out'])) ?></div>
                </div>
            </div>

            <hr class="divider">

            <!-- Charges -->
            <p style="font-size:0.8rem;text-transform:uppercase;letter-spacing:1px;color:var(--muted);margin-bottom:12px;font-weight:600;">Charges</p>
            <table class="folio-table">
                <thead>
                    <tr>
                        <th>Description</th>
                        <th>Qty / Nights</th>
                        <th>Rate (TZS)</th>
                        <th>Amount (TZS)</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><?= e($booking['type_name']) ?> (Unit <?= e($booking['room_number']) ?>)</td>
                        <td><?= $nights ?> night<?= $nights != 1 ? 's' : '' ?></td>
                        <td><?= format_price($booking['nightly_rate']) ?></td>
                        <td><strong><?= format_price($booking['total_amount']) ?></strong></td>
                    </tr>
                    <tr class="subtotal-row">
                        <td colspan="3">Sub-Total</td>
                        <td><?= format_price($booking['total_amount']) ?></td>
                    </tr>
                </tbody>
            </table>

            <!-- Payments received -->
            <?php if (!empty($payments)): ?>
            <p style="font-size:0.8rem;text-transform:uppercase;letter-spacing:1px;color:var(--muted);margin:20px 0 12px;font-weight:600;">Verified Payments Received</p>
            <table class="folio-table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Method</th>
                        <th>Transaction Ref</th>
                        <th>Amount (TZS)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($payments as $pmt): ?>
                    <tr>
                        <td><?= !empty($pmt['payment_date']) ? date('d M Y', strtotime($pmt['payment_date'])) : '—' ?></td>
                        <td>
                            <?= e($pmt['method_label'] ?? ucfirst(str_replace('_', ' ', $pmt['payment_method']))) ?>
                            <span class="payment-pill">Verified</span>
                        </td>
                        <td style="font-family:monospace;font-size:0.82rem;"><?= !empty($pmt['transaction_reference']) ? e($pmt['transaction_reference']) : '—' ?></td>
                        <td><?= format_price($pmt['amount']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>

            <!-- Balance Summary -->
            <?php if ($summary): ?>
            <table class="folio-table" style="margin-top:0;">
                <tbody>
                    <tr class="subtotal-row">
                        <td colspan="3">Total Verified Paid</td>
                        <td><?= format_price($summary['total_verified_paid']) ?></td>
                    </tr>
                    <tr class="total-row">
                        <td colspan="3">Outstanding Balance</td>
                        <td><?= format_price($summary['balance_remaining']) ?></td>
                    </tr>
                </tbody>
            </table>

            <?php if ($summary['balance_remaining'] <= 0): ?>
            <div class="notice-box paid-notice">
                ✅ <strong>Account settled.</strong> No further payment is required for this booking.
            </div>
            <?php elseif ($summary['total_verified_paid'] > 0): ?>
            <div class="notice-box">
                ⚠️ <strong>Balance of <?= format_price($summary['balance_remaining']) ?> is outstanding.</strong>
                Please settle the remaining balance at reception.
            </div>
            <?php else: ?>
            <div class="notice-box">
                💳 <strong>Full amount of <?= format_price($booking['total_amount']) ?> is payable at reception.</strong>
                You can pay using Cash or Mobile Money upon check-in.
            </div>
            <?php endif; ?>
            <?php endif; ?>

            <?php if ($summary && $summary['has_pending']): ?>
            <p style="margin-top:12px;font-size:0.78rem;color:var(--muted);">
                ⏳ You have pending payment(s) awaiting verification by our accounts team. These are not reflected above until verified.
            </p>
            <?php endif; ?>

            <hr class="divider">

            <div class="footer-note">
                <strong>Heritage Cottage Hotel</strong> &bull; Msamala, B4, Songea, Tanzania<br>
                This document is an internal booking folio and is not an official tax invoice.<br>
                Generated: <?= date('d M Y, H:i') ?> &bull; &copy; <?= date('Y') ?> Heritage Cottage Hotel
            </div>

        </div>
    </div>

<?php else: ?>

    <div class="not-found">
        <div style="font-size:2rem;margin-bottom:12px;">🔍</div>
        <h2 style="font-family:'Playfair Display',serif;color:var(--primary);margin-bottom:10px;">Folio Not Found</h2>
        <p style="color:var(--muted);">We could not find a booking matching reference <strong><?= e($reference) ?></strong>.</p>
        <a href="index.html" class="btn-home" style="display:inline-block;margin-top:24px;">Return to Home</a>
    </div>

<?php endif; ?>

</div>

</body>
</html>
