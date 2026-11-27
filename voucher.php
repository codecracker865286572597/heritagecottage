<?php
/**
 * Guest Check-In Voucher
 * Heritage Cottage Hotel Management System
 *
 * Accessed via: voucher.php?ref=HC-YYYY-XXXX
 * Secure: uses booking reference (not numeric ID) – no sequential enumeration risk.
 * No authentication required – guests access their own voucher directly.
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/payment_functions.php';

$reference = trim($_GET['ref'] ?? '');
$booking   = null;
$rooms     = [];
$summary   = null;

if (!empty($reference)) {
    try {
        $stmt = $pdo->prepare('
            SELECT
                b.*,
                br.nightly_rate,
                r.room_number,
                rt.type_name,
                rt.description AS room_description,
                rt.max_guests,
                (SELECT image_path
                 FROM room_images
                 WHERE room_type_id = rt.room_type_id AND is_primary = 1
                 LIMIT 1) AS primary_image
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
        }
    } catch (PDOException $e) {
        error_log('voucher.php error: ' . $e->getMessage());
    }
}

// Determine if this booking is cancellable / still valid for display
$isActive = $booking && in_array($booking['booking_status'], ['pending', 'confirmed', 'completed']);
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Booking Voucher – <?= $booking ? e($booking['booking_reference']) : 'Not Found' ?> | Heritage Cottage Hotel</title>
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
    .voucher-wrap {
        max-width: 740px;
        margin: 36px auto;
        padding: 0 20px 60px;
    }
    .voucher-header {
        background: var(--primary);
        color: #fff;
        border-radius: 12px 12px 0 0;
        padding: 28px 36px;
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 16px;
    }
    .voucher-hotel-name {
        font-family: 'Playfair Display', serif;
        font-size: 1.5rem;
        font-weight: 700;
    }
    .voucher-hotel-sub {
        font-size: 0.78rem;
        color: rgba(255,255,255,0.7);
        text-transform: uppercase;
        letter-spacing: 2px;
        margin-top: 4px;
    }
    .voucher-badge {
        background: var(--accent);
        color: #fff;
        padding: 6px 14px;
        border-radius: 6px;
        font-size: 0.78rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 1px;
        white-space: nowrap;
    }
    .voucher-body {
        background: var(--surface);
        border: 1px solid rgba(0,0,0,0.08);
        border-top: none;
        border-radius: 0 0 12px 12px;
        padding: 32px 36px;
    }
    .ref-section {
        background: #F4F1E8;
        border: 2px dashed var(--accent);
        border-radius: 10px;
        padding: 18px 24px;
        text-align: center;
        margin-bottom: 28px;
    }
    .ref-label {
        font-size: 0.72rem;
        text-transform: uppercase;
        letter-spacing: 1px;
        color: var(--muted);
        margin-bottom: 6px;
    }
    .ref-code {
        font-family: 'Inter', monospace;
        font-size: 2rem;
        font-weight: 800;
        color: var(--primary);
        letter-spacing: 4px;
    }
    .info-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 20px;
        margin-bottom: 28px;
    }
    .info-block {}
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
    .divider {
        border: none;
        border-top: 1px solid rgba(0,0,0,0.08);
        margin: 24px 0;
    }
    .financial-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 0.9rem;
    }
    .financial-table th {
        background: var(--primary);
        color: #fff;
        padding: 10px 14px;
        text-align: left;
        font-size: 0.8rem;
        font-weight: 600;
    }
    .financial-table td {
        padding: 10px 14px;
        border-bottom: 1px solid rgba(0,0,0,0.06);
    }
    .financial-table tr:nth-child(even) td {
        background: #FAFAF8;
    }
    .financial-table .total-row td {
        background: #EDF7ED;
        font-weight: 700;
        color: var(--primary);
        font-size: 1rem;
    }
    .payment-status-box {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 14px 18px;
        border-radius: 8px;
        margin-top: 20px;
        font-size: 0.9rem;
    }
    .payment-status-box.paid   { background: #EDF7ED; border: 1px solid #A7F3D0; color: #065F46; }
    .payment-status-box.partial{ background: #FEF3C7; border: 1px solid #FDE68A; color: #92400E; }
    .payment-status-box.unpaid { background: #FDE8E8; border: 1px solid #FCA5A5; color: #991B1B; }
    .rules-box {
        background: #FAFAF8;
        border: 1px solid rgba(0,0,0,0.08);
        border-radius: 8px;
        padding: 16px 20px;
        margin-top: 24px;
        font-size: 0.85rem;
        color: var(--muted);
        line-height: 1.6;
    }
    .rules-box strong { color: var(--text); }
    .contact-row {
        display: flex;
        gap: 24px;
        margin-top: 20px;
        font-size: 0.85rem;
        color: var(--muted);
        flex-wrap: wrap;
    }
    .contact-row span strong { color: var(--text); }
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
        border: 1.5px solid var(--primary);
        padding: 10px 22px;
        border-radius: 8px;
        font-size: 0.9rem;
        font-weight: 600;
        text-decoration: none;
        transition: all 0.2s;
    }
    .btn-home:hover { background: var(--accent); border-color: var(--accent); }
    .not-found {
        background: var(--surface);
        border-radius: 12px;
        padding: 60px 36px;
        text-align: center;
        border: 1px solid rgba(0,0,0,0.08);
    }
    @media print {
        .print-actions, .back-link { display: none !important; }
        .voucher-wrap { margin: 0; padding: 0; max-width: 100%; }
        body { background: #fff; }
    }
    @media (max-width: 600px) {
        .info-grid { grid-template-columns: 1fr; }
        .voucher-header { flex-direction: column; text-align: center; }
        .voucher-body { padding: 24px 20px; }
    }
</style>
</head>
<body>

<div class="voucher-wrap">

    <?php if ($booking && $isActive): ?>

    <!-- Print actions (hidden on print) -->
    <div class="print-actions">
        <a href="index.html" class="btn-home">← Back to Home</a>
        <button class="btn-print" onclick="window.print()">🖨 Print Voucher</button>
        <a href="booking-confirmation.php?ref=<?= e($booking['booking_reference']) ?>" class="btn-print">View Booking</a>
    </div>

    <!-- Voucher card -->
    <div class="voucher-header">
        <div>
            <div class="voucher-hotel-name">Heritage Cottage Hotel</div>
            <div class="voucher-hotel-sub">Padogo Pazuri</div>
        </div>
        <div class="voucher-badge">Check-In Voucher</div>
    </div>

    <div class="voucher-body">

        <!-- Reference -->
        <div class="ref-section">
            <div class="ref-label">Official Booking Reference</div>
            <div class="ref-code"><?= e($booking['booking_reference']) ?></div>
            <div style="font-size:0.78rem;color:var(--muted);margin-top:6px;">
                Present this reference at reception for check-in
            </div>
        </div>

        <!-- Guest & Stay Information -->
        <div class="info-grid">
            <div class="info-block">
                <div class="label">Guest Name</div>
                <div class="value"><?= e($booking['guest_name']) ?></div>
            </div>
            <div class="info-block">
                <div class="label">Room Category</div>
                <div class="value"><?= e($booking['type_name']) ?> <span style="color:var(--muted);font-weight:400;">(Unit <?= e($booking['room_number']) ?>)</span></div>
            </div>
            <div class="info-block">
                <div class="label">Check-In</div>
                <div class="value">
                    <?= date('D, d M Y', strtotime($booking['check_in'])) ?>
                    <div style="font-size:0.8rem;color:var(--muted);font-weight:400;">from 14:00</div>
                </div>
            </div>
            <div class="info-block">
                <div class="label">Check-Out</div>
                <div class="value">
                    <?= date('D, d M Y', strtotime($booking['check_out'])) ?>
                    <div style="font-size:0.8rem;color:var(--muted);font-weight:400;">by 11:00</div>
                </div>
            </div>
            <div class="info-block">
                <div class="label">Duration</div>
                <div class="value"><?= $nights ?> Night<?= $nights != 1 ? 's' : '' ?></div>
            </div>
            <div class="info-block">
                <div class="label">Guests</div>
                <div class="value"><?= (int)$booking['number_of_guests'] ?> Person(s)</div>
            </div>
            <div class="info-block">
                <div class="label">Contact</div>
                <div class="value" style="font-size:0.9rem;"><?= e($booking['guest_phone']) ?></div>
            </div>
            <div class="info-block">
                <div class="label">Email</div>
                <div class="value" style="font-size:0.85rem;"><?= e($booking['guest_email']) ?></div>
            </div>
        </div>

        <?php if (!empty($booking['special_requests'])): ?>
        <div style="background:#FAF9F5;border-left:3px solid var(--accent);padding:12px 16px;border-radius:0 6px 6px 0;margin-bottom:20px;font-size:0.88rem;">
            <strong>Special Requests:</strong> <?= e($booking['special_requests']) ?>
        </div>
        <?php endif; ?>

        <hr class="divider">

        <!-- Financial Summary -->
        <table class="financial-table">
            <thead>
                <tr>
                    <th>Description</th>
                    <th style="text-align:right;">Amount (TZS)</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td><?= e($booking['type_name']) ?> × <?= $nights ?> Night<?= $nights != 1 ? 's' : '' ?> @ <?= format_price($booking['nightly_rate']) ?>/night</td>
                    <td style="text-align:right;font-weight:600;"><?= format_price($booking['total_amount']) ?></td>
                </tr>
                <?php if ($summary && $summary['total_verified_paid'] > 0): ?>
                <tr>
                    <td style="color:var(--muted);">Paid (Verified)</td>
                    <td style="text-align:right;color:#065F46;font-weight:600;">– <?= format_price($summary['total_verified_paid']) ?></td>
                </tr>
                <?php endif; ?>
                <tr class="total-row">
                    <td>Balance Due at Check-In</td>
                    <td style="text-align:right;"><?= format_price($summary ? $summary['balance_remaining'] : $booking['total_amount']) ?></td>
                </tr>
            </tbody>
        </table>

        <!-- Payment status indicator -->
        <?php if ($summary): ?>
        <?php $sc = $summary['status_code']; ?>
        <div class="payment-status-box <?= $sc === 'paid' || $sc === 'overpaid' ? 'paid' : ($sc === 'partial' ? 'partial' : 'unpaid') ?>">
            <?php if ($sc === 'paid' || $sc === 'overpaid'): ?>
                ✅ <strong>Fully Paid</strong> – No payment required at check-in.
            <?php elseif ($sc === 'partial'): ?>
                ⚠️ <strong>Partially Paid</strong> – Balance of <?= format_price($summary['balance_remaining']) ?> is due at check-in.
            <?php else: ?>
                💳 <strong>Payment Due</strong> – Full amount of <?= format_price($booking['total_amount']) ?> is payable at reception.
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <hr class="divider">

        <!-- House Rules / Notes -->
        <div class="rules-box">
            <strong>Hotel Information</strong><br>
            <strong>Reception:</strong> Open 24 hours &bull;
            <strong>Breakfast:</strong> 07:00 – 10:00<br>
            <strong>Check-In:</strong> From 14:00 &bull; <strong>Check-Out:</strong> By 11:00<br>
            Please ensure your room is vacated by check-out time. Late check-out is subject to availability and may incur additional charges.
        </div>

        <div class="contact-row">
            <span>📍 <strong>Msamala, B4, Songea, Tanzania</strong></span>
            <span>📞 <strong>+255 756 653 544</strong></span>
            <span>✉️ <a href="mailto:Hyerafrancis9@gmail.com" style="color:var(--accent);">Hyerafrancis9@gmail.com</a></span>
        </div>

        <div style="text-align:center;margin-top:28px;font-size:0.78rem;color:var(--muted);">
            Generated: <?= date('d M Y, H:i') ?> &bull; Heritage Cottage Hotel &copy; <?= date('Y') ?>
        </div>

    </div>

    <?php elseif ($booking && !$isActive): ?>

    <div class="not-found">
        <div style="font-size:2rem;margin-bottom:12px;">❌</div>
        <h2 style="font-family:'Playfair Display',serif;color:var(--primary);margin-bottom:10px;">Cancelled Reservation</h2>
        <p style="color:var(--muted);">Booking <strong><?= e($reference) ?></strong> has been cancelled and cannot be presented as a check-in voucher.</p>
        <a href="index.html" class="btn-home" style="display:inline-block;margin-top:24px;">Return to Home</a>
    </div>

    <?php else: ?>

    <div class="not-found">
        <div style="font-size:2rem;margin-bottom:12px;">🔍</div>
        <h2 style="font-family:'Playfair Display',serif;color:var(--primary);margin-bottom:10px;">Voucher Not Found</h2>
        <p style="color:var(--muted);margin-bottom:6px;">
            We could not locate a reservation matching reference <strong><?= e($reference) ?></strong>.
        </p>
        <p style="color:var(--muted);">Please check your booking reference or contact our reception.</p>
        <div style="margin-top:28px;display:flex;gap:12px;justify-content:center;flex-wrap:wrap;">
            <a href="booking-confirmation.php?ref=<?= e($reference) ?>" class="btn-print">Check Booking Status</a>
            <a href="index.html" class="btn-home">Return to Home</a>
        </div>
    </div>

    <?php endif; ?>

</div>

</body>
</html>
