<?php
/**
 * Booking Details & Payment Processing
 * Heritage Cottage Hotel Management System
 * 
 * Allows hotel staff to view reservation details, record payments, and verify transactions.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

// Strictly enforce administrative session
require_admin_login();

$bookingId = (int)($_GET['id'] ?? 0);
if ($bookingId <= 0) {
    set_flash('error', 'Please select a valid booking.');
    header('Location: bookings.php');
    exit;
}

$currentAdmin = get_current_admin();

// ==========================================
// HANDLE MUTATIONS (POST)
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';
    if (!verify_csrf_token($submittedToken)) {
        set_flash('error', 'Security validation failed (invalid CSRF token). Action cancelled.');
        header('Location: booking-details.php?id=' . $bookingId);
        exit;
    }

    $postAction = $_POST['action'] ?? '';

    // ------------------------------------------
    // ACTION: RECORD NEW PAYMENT
    // ------------------------------------------
    if ($postAction === 'record_payment') {
        $amount       = filter_var($_POST['amount'] ?? 0, FILTER_VALIDATE_FLOAT);
        $method       = $_POST['payment_method'] ?? 'cash';
        $reference    = trim($_POST['transaction_reference'] ?? '');
        $status       = $_POST['payment_status'] ?? 'verified';
        $notes        = trim($_POST['notes'] ?? '');
        $autoConfirm  = isset($_POST['auto_confirm']) ? 1 : 0;

        $validMethods = ['cash', 'mobile_money', 'bank_transfer'];
        $validStatuses = ['pending', 'verified', 'failed', 'refunded'];

        if ($amount === false || $amount <= 0) {
            set_flash('error', 'Payment amount must be greater than zero.');
        } elseif (!in_array($method, $validMethods, true)) {
            set_flash('error', 'Invalid payment method selected.');
        } elseif (!in_array($status, $validStatuses, true)) {
            set_flash('error', 'Invalid payment status selected.');
        } else {
            try {
                $isVerified = ($status === 'verified');
                $verifiedBy = $isVerified ? (int)$currentAdmin['admin_id'] : null;
                $paymentDate = $isVerified ? date('Y-m-d H:i:s') : null;

                $stmt = $pdo->prepare('
                    INSERT INTO payments (
                        booking_id, amount, payment_method, transaction_reference,
                        payment_status, payment_date, verified_by, notes
                    ) VALUES (
                        :booking_id, :amount, :method, :ref,
                        :status, :payment_date, :verified_by, :notes
                    )
                ');

                $stmt->execute([
                    ':booking_id'    => $bookingId,
                    ':amount'        => $amount,
                    ':method'        => $method,
                    ':ref'           => $reference,
                    ':status'        => $status,
                    ':payment_date'  => $paymentDate,
                    ':verified_by'   => $verifiedBy,
                    ':notes'         => $notes
                ]);

                // Auto-confirm booking if selected and payment is verified
                if ($autoConfirm && $isVerified) {
                    $upStmt = $pdo->prepare('UPDATE bookings SET booking_status = "confirmed" WHERE booking_id = :id');
                    $upStmt->execute([':id' => $bookingId]);
                }

                set_flash('success', 'Payment of ' . format_price($amount) . ' recorded successfully.');
            } catch (PDOException $e) {
                error_log('Record payment error: ' . $e->getMessage());
                set_flash('error', 'Database error while saving payment record.');
            }
        }
        header('Location: booking-details.php?id=' . $bookingId);
        exit;
    }

    // ------------------------------------------
    // ACTION: VERIFY PENDING PAYMENT
    // ------------------------------------------
    elseif ($postAction === 'verify_payment') {
        $paymentId = (int)($_POST['payment_id'] ?? 0);
        if ($paymentId > 0) {
            try {
                $stmt = $pdo->prepare('
                    UPDATE payments 
                    SET payment_status = "verified",
                        verified_by = :admin_id,
                        payment_date = NOW()
                    WHERE payment_id = :pid AND booking_id = :bid
                ');
                $stmt->execute([
                    ':admin_id' => $currentAdmin['admin_id'],
                    ':pid'      => $paymentId,
                    ':bid'      => $bookingId
                ]);
                set_flash('success', 'Payment marked as verified by ' . e($currentAdmin['full_name']) . '.');
            } catch (PDOException $e) {
                error_log('Verify payment error: ' . $e->getMessage());
                set_flash('error', 'Failed to verify payment.');
            }
        }
        header('Location: booking-details.php?id=' . $bookingId);
        exit;
    }

    // ------------------------------------------
    // ACTION: DELETE PAYMENT RECORD
    // ------------------------------------------
    elseif ($postAction === 'delete_payment') {
        $paymentId = (int)($_POST['payment_id'] ?? 0);
        if ($paymentId > 0) {
            try {
                $stmt = $pdo->prepare('DELETE FROM payments WHERE payment_id = :pid AND booking_id = :bid');
                $stmt->execute([':pid' => $paymentId, ':bid' => $bookingId]);
                set_flash('success', 'Payment record deleted.');
            } catch (PDOException $e) {
                set_flash('error', 'Cannot delete payment.');
            }
        }
        header('Location: booking-details.php?id=' . $bookingId);
        exit;
    }
}

// ==========================================
// QUERY BOOKING DETAILS
// ==========================================
$stmt = $pdo->prepare('
    SELECT 
        b.*,
        r.room_number,
        rt.type_name,
        rt.price_per_night
    FROM bookings b
    LEFT JOIN booking_rooms br ON br.booking_id = b.booking_id
    LEFT JOIN rooms r ON r.room_id = br.room_id
    LEFT JOIN room_types rt ON rt.room_type_id = r.room_type_id
    WHERE b.booking_id = :id
    LIMIT 1
');
$stmt->execute([':id' => $bookingId]);
$booking = $stmt->fetch();

if (!$booking) {
    set_flash('error', 'Reservation not found.');
    header('Location: bookings.php');
    exit;
}

// Fetch all payment records for this reservation
$stmtPay = $pdo->prepare('
    SELECT 
        p.*,
        u.full_name as verifier_name
    FROM payments p
    LEFT JOIN admin_users u ON u.admin_id = p.verified_by
    WHERE p.booking_id = :id
    ORDER BY p.created_at DESC
');
$stmtPay->execute([':id' => $bookingId]);
$payments = $stmtPay->fetchAll();

// Calculate financial totals
$totalVerifiedPaid = 0.00;
foreach ($payments as $p) {
    if ($p['payment_status'] === 'verified') {
        $totalVerifiedPaid += (float)$p['amount'];
    }
}
$balanceRemaining = max(0, (float)$booking['total_amount'] - $totalVerifiedPaid);

$nights = (int)(new DateTime($booking['check_in']))->diff(new DateTime($booking['check_out']))->days;

$pageTitle = 'Reservation #' . $booking['booking_reference'];
require_once __DIR__ . '/../includes/admin_header.php';
?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 22px;">
    <div>
        <h1 style="font-family: 'Playfair Display', serif; font-size: 1.8rem; color: var(--admin-primary); margin: 0;">
            Reservation: <?= e($booking['booking_reference']) ?>
        </h1>
        <p style="color: var(--muted); font-size: 0.9rem; margin-top: 4px;">
            Created on <?= date('d M Y, H:i', strtotime($booking['created_at'])) ?> &bull; Guest: <?= e($booking['guest_name']) ?>
        </p>
    </div>
    <a href="bookings.php" class="btn-secondary btn-sm">&larr; Back to All Bookings</a>
</div>

<!-- Overview Cards Grid -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 20px; margin-bottom: 24px;">
    <div class="card" style="margin: 0; padding: 18px;">
        <div style="font-size: 0.8rem; font-weight: 600; color: var(--muted); text-transform: uppercase;">Total Stay Amount</div>
        <div style="font-size: 1.6rem; font-weight: 700; color: var(--admin-primary); margin-top: 4px;">
            <?= format_price($booking['total_amount']) ?>
        </div>
        <div style="font-size: 0.8rem; color: var(--muted);"><?= $nights ?> night(s) &bull; <?= (int)$booking['number_of_guests'] ?> guest(s)</div>
    </div>

    <div class="card" style="margin: 0; padding: 18px;">
        <div style="font-size: 0.8rem; font-weight: 600; color: var(--muted); text-transform: uppercase;">Total Verified Paid</div>
        <div style="font-size: 1.6rem; font-weight: 700; color: var(--admin-success); margin-top: 4px;">
            <?= format_price($totalVerifiedPaid) ?>
        </div>
        <div style="font-size: 0.8rem; color: var(--muted);"><?= count($payments) ?> payment record(s)</div>
    </div>

    <div class="card" style="margin: 0; padding: 18px;">
        <div style="font-size: 0.8rem; font-weight: 600; color: var(--muted); text-transform: uppercase;">Balance Remaining</div>
        <div style="font-size: 1.6rem; font-weight: 700; color: <?= $balanceRemaining > 0 ? '#D97706' : 'var(--admin-success)' ?>; margin-top: 4px;">
            <?= format_price($balanceRemaining) ?>
        </div>
        <div style="font-size: 0.8rem; color: var(--muted);">
            <?= $balanceRemaining <= 0 ? '✓ Paid in Full' : 'Awaiting payment' ?>
        </div>
    </div>

    <div class="card" style="margin: 0; padding: 18px;">
        <div style="font-size: 0.8rem; font-weight: 600; color: var(--muted); text-transform: uppercase;">Booking Status</div>
        <div style="margin-top: 8px;">
            <?php if ($booking['booking_status'] === 'confirmed'): ?>
                <span class="badge-status badge-active" style="font-size: 0.95rem; padding: 5px 12px;">Confirmed</span>
            <?php elseif ($booking['booking_status'] === 'pending'): ?>
                <span class="badge-status badge-maintenance" style="font-size: 0.95rem; padding: 5px 12px;">Pending</span>
            <?php elseif ($booking['booking_status'] === 'completed'): ?>
                <span class="badge-status badge-active" style="background:#E0E7FF; color:#3730A3; font-size: 0.95rem; padding: 5px 12px;">Completed</span>
            <?php else: ?>
                <span class="badge-status badge-inactive" style="font-size: 0.95rem; padding: 5px 12px;">Cancelled</span>
            <?php endif; ?>
        </div>
    </div>
</div>

<div style="display: grid; grid-template-columns: 1.3fr 1fr; gap: 24px; align-items: start;">

    <!-- Left Column: Guest & Stay Information -->
    <div>
        <div class="card">
            <div class="card-header">
                <h2>Guest & Stay Details</h2>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px; font-size: 0.92rem;">
                <div>
                    <label style="color: var(--muted); font-size: 0.8rem; font-weight: 600; text-transform: uppercase;">Guest Name</label>
                    <p style="font-weight: 600; margin-top: 2px;"><?= e($booking['guest_name']) ?></p>
                </div>

                <div>
                    <label style="color: var(--muted); font-size: 0.8rem; font-weight: 600; text-transform: uppercase;">Room Assigned</label>
                    <p style="font-weight: 600; margin-top: 2px; color: var(--admin-primary);">
                        <?= e($booking['type_name']) ?> (Unit: <?= e($booking['room_number'] ?? '—') ?>)
                    </p>
                </div>

                <div>
                    <label style="color: var(--muted); font-size: 0.8rem; font-weight: 600; text-transform: uppercase;">Email Address</label>
                    <p style="margin-top: 2px;"><a href="mailto:<?= e($booking['guest_email']) ?>" style="color: var(--admin-primary);"><?= e($booking['guest_email']) ?></a></p>
                </div>

                <div>
                    <label style="color: var(--muted); font-size: 0.8rem; font-weight: 600; text-transform: uppercase;">Phone / WhatsApp</label>
                    <p style="margin-top: 2px;"><a href="tel:<?= e($booking['guest_phone']) ?>" style="color: var(--admin-primary);"><?= e($booking['guest_phone']) ?></a></p>
                </div>

                <div>
                    <label style="color: var(--muted); font-size: 0.8rem; font-weight: 600; text-transform: uppercase;">Check-In</label>
                    <p style="margin-top: 2px; font-weight: 600;"><?= date('D, d M Y', strtotime($booking['check_in'])) ?></p>
                </div>

                <div>
                    <label style="color: var(--muted); font-size: 0.8rem; font-weight: 600; text-transform: uppercase;">Check-Out</label>
                    <p style="margin-top: 2px; font-weight: 600;"><?= date('D, d M Y', strtotime($booking['check_out'])) ?></p>
                </div>
            </div>

            <?php if (!empty($booking['special_requests'])): ?>
                <div style="margin-top: 18px; padding: 12px; background: #FAF9F5; border-radius: 8px; font-size: 0.88rem;">
                    <strong>Special Requests:</strong> <?= e($booking['special_requests']) ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Recorded Payments List -->
        <div class="card">
            <div class="card-header">
                <h2>Payment History (<?= count($payments) ?>)</h2>
            </div>

            <?php if (empty($payments)): ?>
                <p style="color: var(--muted); text-align: center; padding: 24px; font-size: 0.9rem;">
                    No payment records logged for this reservation yet. Use the form on the right to log received payments.
                </p>
            <?php else: ?>
                <table style="width: 100%; border-collapse: collapse; font-size: 0.88rem;">
                    <thead>
                        <tr style="border-bottom: 2px solid var(--admin-border); color: var(--muted); text-align: left;">
                            <th style="padding: 8px 10px;">Amount</th>
                            <th style="padding: 8px 10px;">Method</th>
                            <th style="padding: 8px 10px;">Reference / Code</th>
                            <th style="padding: 8px 10px;">Status</th>
                            <th style="padding: 8px 10px; text-align: right;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($payments as $p): ?>
                            <tr style="border-bottom: 1px solid var(--admin-border);">
                                <td style="padding: 10px; font-weight: 700; color: var(--admin-primary);">
                                    <?= format_price($p['amount']) ?>
                                </td>
                                <td style="padding: 10px; text-transform: capitalize;">
                                    <?= str_replace('_', ' ', e($p['payment_method'])) ?>
                                </td>
                                <td style="padding: 10px;">
                                    <code><?= !empty($p['transaction_reference']) ? e($p['transaction_reference']) : '—' ?></code>
                                    <?php if (!empty($p['notes'])): ?>
                                        <div style="font-size: 0.75rem; color: var(--muted);"><?= e($p['notes']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td style="padding: 10px;">
                                    <?php if ($p['payment_status'] === 'verified'): ?>
                                        <span class="badge-status badge-active">Verified</span>
                                        <div style="font-size: 0.72rem; color: var(--muted);">by <?= e($p['verifier_name'] ?? 'Staff') ?></div>
                                    <?php else: ?>
                                        <span class="badge-status badge-maintenance">Pending</span>
                                    <?php endif; ?>
                                </td>
                                <td style="padding: 10px; text-align: right;">
                                    <?php if ($p['payment_status'] !== 'verified'): ?>
                                        <form action="booking-details.php?id=<?= $bookingId ?>" method="POST" style="display:inline;">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="verify_payment">
                                            <input type="hidden" name="payment_id" value="<?= (int)$p['payment_id'] ?>">
                                            <button type="submit" class="btn-primary btn-sm" style="font-size: 0.75rem;">Verify</button>
                                        </form>
                                    <?php endif; ?>
                                    <form action="booking-details.php?id=<?= $bookingId ?>" method="POST" onsubmit="return confirm('Delete this payment record?');" style="display:inline;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete_payment">
                                        <input type="hidden" name="payment_id" value="<?= (int)$p['payment_id'] ?>">
                                        <button type="submit" class="btn-secondary btn-sm btn-danger" style="font-size: 0.75rem;">&times;</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>

    <!-- Right Column: Record New Payment Form -->
    <div>
        <div class="card" style="background: #FAFAF8; border: 1.5px dashed rgba(41,74,54,0.25);">
            <div class="card-header" style="border-bottom-color: rgba(41,74,54,0.15);">
                <h2>Record Received Payment</h2>
            </div>

            <form action="booking-details.php?id=<?= $bookingId ?>" method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="record_payment">

                <div style="margin-bottom: 14px;">
                    <label style="display:block; font-size: 0.85rem; font-weight:600; margin-bottom: 4px;">Payment Amount (TZS) *</label>
                    <input 
                        type="number" 
                        step="0.01" 
                        min="1" 
                        name="amount" 
                        required 
                        value="<?= $balanceRemaining > 0 ? (float)$balanceRemaining : (float)$booking['total_amount'] ?>"
                        style="width: 100%; padding: 10px 12px; border: 1.5px solid rgba(0,0,0,0.15); border-radius: 7px; font-size: 0.95rem; font-family: inherit;"
                    >
                    <small style="font-size: 0.78rem; color: var(--muted);">Defaults to remaining balance (<?= format_price($balanceRemaining) ?>).</small>
                </div>

                <div style="margin-bottom: 14px;">
                    <label style="display:block; font-size: 0.85rem; font-weight:600; margin-bottom: 4px;">Payment Method *</label>
                    <select name="payment_method" style="width: 100%; padding: 10px 12px; border: 1.5px solid rgba(0,0,0,0.15); border-radius: 7px; font-size: 0.95rem;">
                        <option value="cash">Cash (Front Desk)</option>
                        <option value="mobile_money" selected>Mobile Money (M-Pesa / Tigo Pesa)</option>
                        <option value="bank_transfer">Bank Transfer</option>
                    </select>
                </div>

                <div style="margin-bottom: 14px;">
                    <label style="display:block; font-size: 0.85rem; font-weight:600; margin-bottom: 4px;">Transaction / Receipt Reference</label>
                    <input 
                        type="text" 
                        name="transaction_reference" 
                        placeholder="e.g. M-Pesa Code: QWE123RTY"
                        style="width: 100%; padding: 10px 12px; border: 1.5px solid rgba(0,0,0,0.15); border-radius: 7px; font-size: 0.9rem;"
                    >
                </div>

                <div style="margin-bottom: 14px;">
                    <label style="display:block; font-size: 0.85rem; font-weight:600; margin-bottom: 4px;">Initial Verification Status</label>
                    <select name="payment_status" style="width: 100%; padding: 10px 12px; border: 1.5px solid rgba(0,0,0,0.15); border-radius: 7px; font-size: 0.95rem;">
                        <option value="verified" selected>Verified (Payment already received & verified)</option>
                        <option value="pending">Pending (Awaiting bank/statement clearance)</option>
                    </select>
                </div>

                <div style="margin-bottom: 16px;">
                    <label style="display:block; font-size: 0.85rem; font-weight:600; margin-bottom: 4px;">Internal Notes</label>
                    <input 
                        type="text" 
                        name="notes" 
                        placeholder="e.g. Received at reception desk by morning shift"
                        style="width: 100%; padding: 10px 12px; border: 1.5px solid rgba(0,0,0,0.15); border-radius: 7px; font-size: 0.9rem;"
                    >
                </div>

                <div style="margin-bottom: 20px;">
                    <label style="display: flex; align-items: center; gap: 8px; cursor: pointer; font-size: 0.85rem;">
                        <input type="checkbox" name="auto_confirm" value="1" checked style="width: 16px; height: 16px; accent-color: var(--admin-primary);">
                        <span>Automatically mark reservation as <strong>Confirmed</strong></span>
                    </label>
                </div>

                <button type="submit" class="btn-primary" style="width: 100%; justify-content: center; padding: 12px;">
                    Record Payment &rarr;
                </button>
            </form>
        </div>
    </div>

</div>

<?php require_once __DIR__ . '/../includes/admin_footer.php'; ?>
