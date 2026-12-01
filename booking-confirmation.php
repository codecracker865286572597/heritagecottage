<?php
/**
 * Booking Confirmation Screen
 * Heritage Cottage Hotel
 * 
 * Displays guest reservation details, booking reference code, and payment instructions.
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/helpers.php';

$reference = trim($_GET['ref'] ?? '');
$booking = null;

if (!empty($reference)) {
    try {
        $stmt = $pdo->prepare('
            SELECT 
                b.*,
                br.nightly_rate,
                r.room_number,
                rt.type_name,
                rt.description as room_description,
                (SELECT image_path FROM room_images WHERE room_type_id = rt.room_type_id AND is_primary = 1 LIMIT 1) as primary_image
            FROM bookings b
            JOIN booking_rooms br ON br.booking_id = b.booking_id
            JOIN rooms r ON r.room_id = br.room_id
            JOIN room_types rt ON rt.room_type_id = r.room_type_id
            WHERE b.booking_reference = :ref
            LIMIT 1
        ');
        $stmt->execute([':ref' => $reference]);
        $booking = $stmt->fetch();

        // Fetch active payment methods configured by management
        $pmStmt = $pdo->query('SELECT * FROM payment_methods WHERE is_active = 1 ORDER BY display_order ASC');
        $paymentMethods = $pmStmt->fetchAll();

    } catch (PDOException $e) {
        error_log('Error loading confirmation: ' . $e->getMessage());
    }
}

$pageTitle = 'Reservation Confirmed';
$activePage = 'rooms';
require_once __DIR__ . '/includes/header.php';
?>

<style>
    .confirm-hero {
        min-height: 32vh;
        background: linear-gradient(180deg, rgba(35,59,43,0.7), rgba(35,59,43,0.4)), url('assets/images/1600/_DSC0009.jpg') center/cover no-repeat;
        padding-top: 100px;
        display: flex;
        align-items: center;
        justify-content: center;
        text-align: center;
        color: #FFFFFF;
    }
    .confirm-container {
        max-width: 820px;
        margin: -40px auto 70px;
        padding: 0 20px;
        position: relative;
        z-index: 10;
    }
    .confirm-card {
        background: var(--surface);
        border-radius: 14px;
        box-shadow: 0 15px 40px rgba(41,74,54,0.08);
        border: 1px solid rgba(0,0,0,0.06);
        padding: 36px;
    }
    .badge-success-large {
        width: 64px;
        height: 64px;
        background: #DEF7EC;
        color: #03543F;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 2rem;
        margin: 0 auto 16px;
    }
    .ref-banner {
        background: #F4F1E8;
        border: 1.5px dashed var(--accent);
        border-radius: 10px;
        padding: 16px 20px;
        text-align: center;
        margin: 24px 0;
    }
    .ref-code {
        font-family: 'Inter', monospace;
        font-size: 1.6rem;
        font-weight: 700;
        color: var(--primary);
        letter-spacing: 1.5px;
    }
    .detail-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 20px;
        margin-top: 24px;
        padding-top: 20px;
        border-top: 1px solid rgba(0,0,0,0.08);
    }
    .detail-block h4 {
        font-size: 0.82rem;
        color: var(--muted);
        text-transform: uppercase;
        letter-spacing: 0.5px;
        margin-bottom: 6px;
    }
    .detail-block p {
        font-size: 1rem;
        color: var(--text);
        font-weight: 600;
    }
    .payment-instructions-box {
        background: #FAFAF8;
        border: 1px solid rgba(0,0,0,0.1);
        border-radius: 10px;
        padding: 20px;
        margin-top: 28px;
    }
    .btn-print {
        background: var(--surface);
        color: var(--primary);
        border: 1.5px solid var(--primary);
        padding: 11px 22px;
        border-radius: 8px;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.2s;
    }
    .btn-print:hover {
        background: var(--primary);
        color: #FFF;
    }
    @media print {
        header, footer, .btn-print, .btn-home {
            display: none !important;
        }
        .confirm-container {
            margin: 0;
            max-width: 100%;
        }
        .confirm-card {
            box-shadow: none;
            border: none;
            padding: 0;
        }
    }
</style>

<main>
    <section class="confirm-hero">
        <div class="container" data-animation="animate--scale-in">
            <h2 style="font-family: 'Playfair Display', serif; font-size: 2.4rem;">Reservation Details</h2>
            <p>Thank you for choosing Heritage Cottage Hotel</p>
        </div>
    </section>

    <div class="confirm-container">
        <div class="confirm-card" data-animation="animate--fade-up">

            <?php if (!$booking): ?>
                <div style="text-align: center; padding: 40px 10px;">
                    <h3 style="font-family: 'Playfair Display', serif; color: var(--primary); margin-bottom: 12px;">Booking Not Found</h3>
                    <p style="color: var(--muted); margin-bottom: 24px;">
                        We could not locate a reservation with reference "<strong><?= e($reference) ?></strong>". Please check your reference code or contact our reception.
                    </p>
                    <a href="rooms.php" class="btn">View Our Rooms &rarr;</a>
                </div>
            <?php else: ?>

                <div class="badge-success-large">&#10003;</div>
                <h2 style="font-family: 'Playfair Display', serif; text-align: center; color: var(--primary); font-size: 1.8rem; margin-bottom: 6px;">
                    Reservation Confirmed!
                </h2>
                <p style="text-align: center; color: var(--muted); font-size: 0.95rem;">
                    A booking confirmation has been registered for <strong><?= e($booking['guest_name']) ?></strong>.
                </p>

                <!-- Reference Banner -->
                <div class="ref-banner">
                    <div style="font-size: 0.85rem; color: var(--muted); text-transform: uppercase; font-weight: 600; margin-bottom: 4px;">
                        Your Official Booking Reference
                    </div>
                    <div style="position:relative;display:inline-flex;align-items:center;gap:8px;">
                        <div class="ref-code copyable" id="refCode"><?= e($booking['booking_reference']) ?></div>
                        <button type="button" class="btn-print" data-copy="<?= e($booking['booking_reference']) ?>" style="padding:6px 12px;font-size:0.8rem;margin-left:6px;">Copy</button>
                    </div>
                    <div style="font-size: 0.82rem; color: var(--muted); margin-top: 4px;">
                        Please save or screenshot this reference number for check-in.
                    </div>
                </div>

                <!-- Stay Details Grid -->
                <div class="detail-grid">
                    <div class="detail-block">
                        <h4>Room Reserved</h4>
                        <p><?= e($booking['type_name']) ?> (Unit: <?= e($booking['room_number']) ?>)</p>
                    </div>

                    <div class="detail-block">
                        <h4>Guest Name</h4>
                        <p><?= e($booking['guest_name']) ?></p>
                    </div>

                    <div class="detail-block">
                        <h4>Check-In Date</h4>
                        <p><?= date('D, d M Y', strtotime($booking['check_in'])) ?> <small style="color:var(--muted); font-weight:normal;">(from 14:00)</small></p>
                    </div>

                    <div class="detail-block">
                        <h4>Check-Out Date</h4>
                        <p><?= date('D, d M Y', strtotime($booking['check_out'])) ?> <small style="color:var(--muted); font-weight:normal;">(by 11:00)</small></p>
                    </div>

                    <div class="detail-block">
                        <h4>Number of Guests</h4>
                        <p><?= (int)$booking['number_of_guests'] ?> Guest(s)</p>
                    </div>

                    <div class="detail-block">
                        <h4>Total Amount</h4>
                        <p style="color: var(--primary); font-size: 1.2rem;"><?= format_price($booking['total_amount']) ?></p>
                    </div>
                </div>

                <?php if (!empty($booking['special_requests'])): ?>
                    <div style="margin-top: 18px; padding: 12px 16px; background: #FAF9F5; border-radius: 8px; font-size: 0.9rem;">
                        <strong>Special Requests:</strong> <?= e($booking['special_requests']) ?>
                    </div>
                <?php endif; ?>

                <!-- Payment Instructions -->
                <div class="payment-instructions-box">
                    <h3 style="font-family: 'Playfair Display', serif; font-size: 1.15rem; color: var(--primary); margin-bottom: 10px;">
                        Payment Instructions
                    </h3>

                    <?php if (!empty($paymentMethods)): ?>
                        <p style="font-size: 0.9rem; color: var(--muted); margin-bottom: 12px;">
                            You may settle your payment using any of the official hotel payment channels below:
                        </p>
                        <?php foreach ($paymentMethods as $pm): ?>
                                <div style="margin-bottom: 10px; padding: 10px; background: #FFF; border-radius: 6px; border: 1px solid rgba(0,0,0,0.06); font-size: 0.9rem;">
                                    <strong><?= e($pm['method_name']) ?></strong>
                                    <?php if (!empty($pm['account_number'])): ?>
                                        &bull; Account / Phone: 
                                        <span class="copyable" style="position:relative;display:inline-block;">
                                            <code><?= e($pm['account_number']) ?></code>
                                            <button type="button" class="btn-print" data-copy="<?= e($pm['account_number']) ?>" style="padding:3px 8px;font-size:0.72rem;margin-left:6px;vertical-align:middle;">Copy</button>
                                        </span>
                                    <?php endif; ?>
                                    <?php if (!empty($pm['account_name'])): ?>
                                        (Name: <?= e($pm['account_name']) ?>)
                                    <?php endif; ?>
                                    <?php if (!empty($pm['instructions'])): ?>
                                        <div style="color: var(--muted); font-size: 0.82rem; margin-top: 4px;"><?= e($pm['instructions']) ?></div>
                                    <?php endif; ?>
                                </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p style="font-size: 0.9rem; color: var(--muted); line-height: 1.5;">
                            <strong>Pay at Reception:</strong> You can pay upon your arrival at the hotel front desk using Cash, Credit Card, or Mobile Money (M-Pesa / Tigo Pesa). Simply show your booking reference <strong><?= e($booking['booking_reference']) ?></strong> to our reception staff.
                        </p>
                    <?php endif; ?>
                </div>

                <!-- Action Buttons -->
                <div style="margin-top: 32px; display: flex; gap: 14px; justify-content: center; flex-wrap: wrap;">
                    <a href="voucher.php?ref=<?= e($booking['booking_reference']) ?>" target="_blank" class="btn" style="background: var(--primary); color: #fff;">
                        🎫 Download Check-In Voucher
                    </a>
                    <a href="invoice.php?ref=<?= e($booking['booking_reference']) ?>" target="_blank" class="btn-print">
                        🧾 View Booking Folio / Receipt
                    </a>
                    <button type="button" class="btn-print" onclick="window.print()">
                        &#128438; Print Confirmation
                    </button>
                    <a href="index.html#home" class="btn btn-home" style="background: transparent; color: var(--primary); border: 1.5px solid var(--primary);">Return to Home</a>
                </div>

            <?php endif; ?>

        </div>
    </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
