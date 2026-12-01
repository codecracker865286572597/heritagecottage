<?php
/**
 * Booking Details & Payment Processing
 * Heritage Cottage Hotel Management System
 * 
 * Allows hotel staff to view reservation details, record payments, and verify transactions.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/payment_functions.php';
require_once __DIR__ . '/../includes/notification_functions.php';
require_once __DIR__ . '/../includes/operations_functions.php';

// Strictly enforce administrative session
require_admin_login(['admin', 'manager', 'receptionist']);

$bookingId = (int)($_GET['id'] ?? 0);
if ($bookingId <= 0) {
    set_flash('error', 'Please select a valid booking.');
    header('Location: bookings.php');
    exit;
}

$currentAdmin = get_current_admin();

// Fetch active payment methods configured in the system
$pmStmt = $pdo->query('SELECT * FROM payment_methods WHERE is_active = 1 ORDER BY display_order ASC');
$activePaymentMethods = $pmStmt->fetchAll();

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
        $methodChoice = $_POST['payment_method_choice'] ?? '';
        $reference    = trim($_POST['transaction_reference'] ?? '');
        $status       = $_POST['payment_status'] ?? 'pending';
        $notes        = trim($_POST['notes'] ?? '');
        $autoConfirm  = isset($_POST['auto_confirm']) ? 1 : 0;

        // Parse method and method ID if provided as "method_type:method_id"
        $methodType = 'cash';
        $methodId = null;

        if (strpos($methodChoice, ':') !== false) {
            [$methodType, $methodIdStr] = explode(':', $methodChoice, 2);
            $methodId = (int)$methodIdStr;
        } else {
            $methodType = $methodChoice ?: 'cash';
        }

        $res = record_booking_payment($pdo, [
            'booking_id'            => $bookingId,
            'amount'                => $amount,
            'payment_method'        => $methodType,
            'payment_method_id'     => $methodId,
            'transaction_reference' => $reference,
            'payment_status'        => $status,
            'notes'                 => $notes,
            'recorded_by'           => (int)$currentAdmin['admin_id'],
            'verified_by'           => ($status === 'verified') ? (int)$currentAdmin['admin_id'] : null,
            'payment_date'          => ($status === 'verified') ? date('Y-m-d H:i:s') : null
        ]);

        if ($res['success']) {
            // Auto-confirm booking if selected and payment is verified
            if ($autoConfirm && $status === 'verified') {
                $upStmt = $pdo->prepare('UPDATE bookings SET booking_status = "confirmed" WHERE booking_id = :id AND booking_status = "pending"');
                $upStmt->execute([':id' => $bookingId]);
            }
            // Automatically send/log payment receipt when payment is recorded as verified (non-fatal)
            if ($status === 'verified' && !empty($res['payment_id'])) {
                try {
                    send_payment_receipt($pdo, $bookingId, (int)$res['payment_id']);
                } catch (Throwable $notifEx) {
                    error_log('Auto payment receipt error: ' . $notifEx->getMessage());
                }
            }
            set_flash('success', 'Payment of ' . format_price($amount) . ' recorded successfully (' . ucfirst($status) . ').');
        } else {
            set_flash('error', $res['error'] ?? 'Failed to record payment.');
        }

        header('Location: booking-details.php?id=' . $bookingId);
        exit;
    }

    // ------------------------------------------
    // ACTION: VERIFY PENDING PAYMENT
    // ------------------------------------------
    elseif ($postAction === 'verify_payment') {
        $paymentId = (int)($_POST['payment_id'] ?? 0);
        $autoConfirm = isset($_POST['auto_confirm_on_verify']) ? 1 : 0;

        if ($paymentId > 0) {
            $success = verify_payment($pdo, $paymentId, (int)$currentAdmin['admin_id'], $bookingId);
            if ($success) {
                if ($autoConfirm) {
                    $pdo->prepare('UPDATE bookings SET booking_status = "confirmed" WHERE booking_id = :id AND booking_status = "pending"')
                        ->execute([':id' => $bookingId]);
                }
                // Automatically send/log payment receipt upon verification (non-fatal)
                try {
                    send_payment_receipt($pdo, $bookingId, $paymentId);
                } catch (Throwable $notifEx) {
                    error_log('Auto payment receipt error: ' . $notifEx->getMessage());
                }
                set_flash('success', 'Payment verified successfully by ' . e($currentAdmin['full_name']) . '.');
            } else {
                set_flash('error', 'Unable to verify payment or payment already verified.');
            }
        }
        header('Location: booking-details.php?id=' . $bookingId);
        exit;
    }

    // ------------------------------------------
    // ACTION: REJECT PAYMENT
    // ------------------------------------------
    elseif ($postAction === 'reject_payment') {
        $paymentId = (int)($_POST['payment_id'] ?? 0);
        $reason = trim($_POST['rejection_reason'] ?? 'Invalid or unverified transaction');

        if ($paymentId > 0) {
            $success = reject_payment($pdo, $paymentId, (int)$currentAdmin['admin_id'], $reason, $bookingId);
            if ($success) {
                set_flash('success', 'Payment marked as rejected/failed.');
            } else {
                set_flash('error', 'Unable to reject payment.');
            }
        }
        header('Location: booking-details.php?id=' . $bookingId);
        exit;
    }

    // ------------------------------------------
    // ACTION: CANCEL / VOID PENDING PAYMENT (IMMUTABLE AUDIT TRAIL)
    // ------------------------------------------
    elseif ($postAction === 'cancel_payment') {
        $paymentId = (int)($_POST['payment_id'] ?? 0);
        $reason = trim($_POST['rejection_reason'] ?? '');

        if ($paymentId > 0) {
            $res = cancel_payment($pdo, $paymentId, (int)$currentAdmin['admin_id'], $reason, $bookingId);
            if ($res['success']) {
                set_flash('success', 'Payment draft cancelled and voided. Record preserved in ledger.');
            } else {
                set_flash('error', $res['error'] ?? 'Unable to cancel payment.');
            }
        }
        header('Location: booking-details.php?id=' . $bookingId);
        exit;
    }

    // ------------------------------------------
    // ACTION: HARD DELETION IS PROHIBITED
    // ------------------------------------------
    elseif ($postAction === 'delete_payment') {
        set_flash('error', 'Security Policy: Hard-deletion of payment records is prohibited. Use Cancel/Void with a documented reason instead to preserve the financial audit trail.');
        header('Location: booking-details.php?id=' . $bookingId);
        exit;
    }

    // ------------------------------------------
    // ACTION: RESEND NOTIFICATION
    // ------------------------------------------
    elseif ($postAction === 'resend_notification') {
        $notifId = (int)($_POST['notification_id'] ?? 0);
        if ($notifId > 0) {
            $res = resend_notification($pdo, $notifId, (int)$currentAdmin['admin_id']);
            if ($res['success']) {
                if ($res['delivered']) {
                    set_flash('success', 'Notification sent successfully via SMTP.');
                } elseif (($res['status'] ?? '') === 'failed') {
                    set_flash('error', 'SMTP delivery failed: ' . ($res['error'] ?? 'Unknown error') . ' (Attempt logged).');
                } else {
                    set_flash('success', 'Notification queued offline (' . ($res['error'] ?? 'SMTP not configured') . ').');
                }
            } else {
                set_flash('error', $res['error'] ?? 'Resend failed.');
            }
        }
        header('Location: booking-details.php?id=' . $bookingId . '#notifications');
        exit;
    }

    // ------------------------------------------
    // ACTION: SEND BOOKING CONFIRMATION EMAIL
    // ------------------------------------------
    elseif ($postAction === 'send_confirmation') {
        $result = send_booking_confirmation($pdo, $bookingId);
        if ($result['success']) {
            if ($result['delivered']) {
                set_flash('success', 'Booking confirmation email sent to guest via SMTP.');
            } elseif (($result['status'] ?? '') === 'failed') {
                set_flash('error', 'Booking confirmation logged, but SMTP delivery failed: ' . ($result['error'] ?? 'Unknown error'));
            } else {
                set_flash('success', 'Booking confirmation logged offline (' . ($result['error'] ?? 'SMTP not configured') . ').');
            }
        } else {
            set_flash('error', $result['error'] ?? 'Failed to send confirmation.');
        }
        header('Location: booking-details.php?id=' . $bookingId . '#notifications');
        exit;
    }

    // ------------------------------------------
    // ACTION: SEND PAYMENT RECEIPT EMAIL
    // ------------------------------------------
    elseif ($postAction === 'send_payment_receipt') {
        $paymentId = (int)($_POST['payment_id'] ?? 0);
        if ($paymentId > 0) {
            // Verify this payment belongs to this booking and is verified
            $chk = $pdo->prepare('SELECT payment_status, booking_id FROM payments WHERE payment_id = :id');
            $chk->execute([':id' => $paymentId]);
            $pmtRow = $chk->fetch();

            if (!$pmtRow || (int)$pmtRow['booking_id'] !== $bookingId) {
                set_flash('error', 'Invalid payment ID.');
            } elseif ($pmtRow['payment_status'] !== 'verified') {
                set_flash('error', 'Security: Payment receipts can only be sent for verified payments. This payment has not been verified yet.');
            } else {
                $result = send_payment_receipt($pdo, $bookingId, $paymentId);
                if ($result['success']) {
                    if ($result['delivered']) {
                        set_flash('success', 'Payment receipt sent to guest via SMTP.');
                    } elseif (($result['status'] ?? '') === 'failed') {
                        set_flash('error', 'Payment receipt logged, but SMTP delivery failed: ' . ($result['error'] ?? 'Unknown error'));
                    } else {
                        set_flash('success', 'Payment receipt logged offline (' . ($result['error'] ?? 'SMTP not configured') . ').');
                    }
                } else {
                    set_flash('error', $result['error'] ?? 'Failed to send receipt.');
                }
            }
        }
        header('Location: booking-details.php?id=' . $bookingId . '#notifications');
        exit;
    }

    // ------------------------------------------
    // ACTION: CONFIRM RESERVATION
    // ------------------------------------------
    elseif ($postAction === 'confirm_booking') {
        $res = confirm_booking($pdo, $bookingId, (int)$currentAdmin['admin_id']);
        if ($res['success']) {
            set_flash('success', 'Reservation confirmed successfully.');
        } else {
            set_flash('error', $res['error'] ?? 'Unable to confirm reservation.');
        }
        header('Location: booking-details.php?id=' . $bookingId);
        exit;
    }

    // ------------------------------------------
    // ACTION: CANCEL RESERVATION (WITH REASON)
    // ------------------------------------------
    elseif ($postAction === 'cancel_booking') {
        $reason = trim($_POST['cancellation_reason'] ?? '');
        $res = cancel_booking($pdo, $bookingId, (int)$currentAdmin['admin_id'], $reason);
        if ($res['success']) {
            set_flash('success', 'Reservation cancelled and reason recorded.');
        } else {
            set_flash('error', $res['error'] ?? 'Unable to cancel reservation.');
        }
        header('Location: booking-details.php?id=' . $bookingId);
        exit;
    }

    // ------------------------------------------
    // ACTION: CHECK IN GUEST
    // ------------------------------------------
    elseif ($postAction === 'check_in_guest') {
        $notes = trim($_POST['check_in_notes'] ?? '');
        $res = check_in_guest($pdo, $bookingId, (int)$currentAdmin['admin_id'], $notes);
        if ($res['success']) {
            set_flash('success', 'Guest checked into Room ' . e($res['room_number']) . ' successfully.');
        } else {
            set_flash('error', $res['error'] ?? 'Check-in failed.');
        }
        header('Location: booking-details.php?id=' . $bookingId);
        exit;
    }

    // ------------------------------------------
    // ACTION: CHECK OUT GUEST
    // ------------------------------------------
    elseif ($postAction === 'check_out_guest') {
        $notes = trim($_POST['check_out_notes'] ?? '');
        $res = check_out_guest($pdo, $bookingId, (int)$currentAdmin['admin_id'], $notes);
        if ($res['success']) {
            $balNote = ($res['balance_remaining'] > 0)
                ? ' Note: Outstanding balance of ' . format_price($res['balance_remaining']) . ' remains on this folio.'
                : ' Account settled.';
            set_flash('success', 'Guest checked out and Room ' . e($res['room_number'] ?? '') . ' flagged for cleaning.' . $balNote);
        } else {
            set_flash('error', $res['error'] ?? 'Check-out failed.');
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
        r.room_id,
        r.room_number,
        r.status AS room_operational_status,
        r.housekeeping_status,
        rt.type_name,
        rt.price_per_night,
        u_ci.full_name AS checked_in_by_name,
        u_co.full_name AS checked_out_by_name,
        u_ca.full_name AS cancelled_by_name
    FROM bookings b
    LEFT JOIN booking_rooms br ON br.booking_id = b.booking_id
    LEFT JOIN rooms r ON r.room_id = br.room_id
    LEFT JOIN room_types rt ON rt.room_type_id = r.room_type_id
    LEFT JOIN admin_users u_ci ON u_ci.admin_id = b.checked_in_by
    LEFT JOIN admin_users u_co ON u_co.admin_id = b.checked_out_by
    LEFT JOIN admin_users u_ca ON u_ca.admin_id = b.cancelled_by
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

// Fetch all payment records for this reservation with staff attribution
$stmtPay = $pdo->prepare('
    SELECT 
        p.*,
        pm.method_name as channel_name,
        u_ver.full_name as verifier_name,
        u_rec.full_name as recorder_name
    FROM payments p
    LEFT JOIN payment_methods pm ON pm.payment_method_id = p.payment_method_id
    LEFT JOIN admin_users u_ver ON u_ver.admin_id = p.verified_by
    LEFT JOIN admin_users u_rec ON u_rec.admin_id = p.recorded_by
    WHERE p.booking_id = :id
    ORDER BY p.created_at DESC
');
$stmtPay->execute([':id' => $bookingId]);
$payments = $stmtPay->fetchAll();

// Calculate financial summary using unified helper
$paymentSummary = get_booking_payment_summary($pdo, $bookingId);
$totalVerifiedPaid = $paymentSummary['total_verified_paid'] ?? 0.00;
$balanceRemaining  = $paymentSummary['balance_remaining'] ?? (float)$booking['total_amount'];

$nights = (int)(new DateTime($booking['check_in']))->diff(new DateTime($booking['check_out']))->days;

// Module 4: Notification history for this booking
$notificationHistory = get_notification_history($pdo, $bookingId);

// Module 4: Verified payments list (for per-payment receipt send buttons)
$verifiedPayments = array_filter($payments, fn($p) => $p['payment_status'] === 'verified');

// Module 5: Operational audit logs for this booking
$operationLogs = get_booking_operation_logs($pdo, $bookingId);

$pageTitle = 'Reservation #' . $booking['booking_reference'];
require_once __DIR__ . '/../includes/admin_header.php';
?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 22px; flex-wrap: wrap; gap: 12px;">
    <div>
        <h1 style="font-family: 'Playfair Display', serif; font-size: 1.8rem; color: var(--admin-primary); margin: 0;">
            Reservation: <?= e($booking['booking_reference']) ?>
        </h1>
        <p style="color: var(--muted); font-size: 0.9rem; margin-top: 4px;">
            Created on <?= date('d M Y, H:i', strtotime($booking['created_at'])) ?> &bull; Guest: <?= e($booking['guest_name']) ?>
        </p>
    </div>
    <div style="display: flex; gap: 10px; flex-wrap: wrap;">
        <a href="../voucher.php?ref=<?= e($booking['booking_reference']) ?>" target="_blank" class="btn-secondary btn-sm" title="Open printable check-in voucher">🎫 Voucher</a>
        <a href="../invoice.php?ref=<?= e($booking['booking_reference']) ?>" target="_blank" class="btn-secondary btn-sm" title="Open booking folio / receipt">🧾 Folio / Receipt</a>
        <a href="payments.php" class="btn-secondary btn-sm">All Payments Queue</a>
        <a href="bookings.php" class="btn-secondary btn-sm">&larr; Back to All Bookings</a>
    </div>
</div>

<!-- Overview Cards Grid -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 18px; margin-bottom: 24px;">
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
            <?= $balanceRemaining <= 0 ? '✓ Paid in Full' : 'Outstanding balance' ?>
        </div>
    </div>

    <div class="card" style="margin: 0; padding: 18px;">
        <div style="font-size: 0.8rem; font-weight: 600; color: var(--muted); text-transform: uppercase;">Payment Status</div>
        <div style="margin-top: 8px; display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
            <span class="badge-status <?= e($paymentSummary['badge_class']) ?>" style="font-size: 0.9rem; padding: 4px 10px;">
                <?= e($paymentSummary['status_label']) ?>
            </span>
            <?php if (!empty($paymentSummary['has_pending'])): ?>
                <span class="badge-status" style="background: #FEF3C7; color: #92400E; font-size: 0.75rem;">
                    Verification Needed (<?= (int)$paymentSummary['pending_count'] ?>)
                </span>
            <?php endif; ?>
        </div>
    </div>

    <div class="card" style="margin: 0; padding: 18px;">
        <div style="font-size: 0.8rem; font-weight: 600; color: var(--muted); text-transform: uppercase;">Booking Status</div>
        <div style="margin-top: 8px;">
            <?php if ($booking['booking_status'] === 'confirmed'): ?>
                <span class="badge-status badge-active" style="font-size: 0.9rem; padding: 4px 10px;">Confirmed</span>
            <?php elseif ($booking['booking_status'] === 'checked_in'): ?>
                <span class="badge-status" style="background:#DBEAFE; color:#1E40AF; font-size: 0.9rem; padding: 4px 10px;">Checked In</span>
            <?php elseif ($booking['booking_status'] === 'pending'): ?>
                <span class="badge-status badge-maintenance" style="font-size: 0.9rem; padding: 4px 10px;">Pending</span>
            <?php elseif ($booking['booking_status'] === 'completed'): ?>
                <span class="badge-status badge-active" style="background:#E0E7FF; color:#3730A3; font-size: 0.9rem; padding: 4px 10px;">Completed</span>
            <?php else: ?>
                <span class="badge-status badge-inactive" style="font-size: 0.9rem; padding: 4px 10px;">Cancelled</span>
            <?php endif; ?>
        </div>
    </div>
</div>

<div style="display: grid; grid-template-columns: 1.35fr 1fr; gap: 24px; align-items: start;">

    <!-- Left Column: Guest & Stay Information + Payment History -->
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

            <?php if (!empty($booking['checked_in_at']) || !empty($booking['checked_out_at']) || !empty($booking['cancelled_at'])): ?>
                <div style="margin-top: 16px; padding-top: 14px; border-top: 1px solid var(--admin-border); font-size: 0.85rem; display: grid; gap: 6px;">
                    <?php if (!empty($booking['checked_in_at'])): ?>
                        <div>
                            <strong style="color:#1E40AF;">Checked In:</strong>
                            <?= date('d M Y, H:i', strtotime($booking['checked_in_at'])) ?>
                            <?php if (!empty($booking['checked_in_by_name'])): ?>by <?= e($booking['checked_in_by_name']) ?><?php endif; ?>
                            <?php if (!empty($booking['check_in_notes'])): ?> &mdash; <em><?= e($booking['check_in_notes']) ?></em><?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($booking['checked_out_at'])): ?>
                        <div>
                            <strong style="color:#3730A3;">Checked Out:</strong>
                            <?= date('d M Y, H:i', strtotime($booking['checked_out_at'])) ?>
                            <?php if (!empty($booking['checked_out_by_name'])): ?>by <?= e($booking['checked_out_by_name']) ?><?php endif; ?>
                            <?php if (!empty($booking['check_out_notes'])): ?> &mdash; <em><?= e($booking['check_out_notes']) ?></em><?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($booking['cancelled_at'])): ?>
                        <div style="color: var(--admin-danger);">
                            <strong>Cancelled:</strong>
                            <?= date('d M Y, H:i', strtotime($booking['cancelled_at'])) ?>
                            <?php if (!empty($booking['cancelled_by_name'])): ?>by <?= e($booking['cancelled_by_name']) ?><?php endif; ?>
                            <?php if (!empty($booking['cancellation_reason'])): ?> &mdash; Reason: <em><?= e($booking['cancellation_reason']) ?></em><?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- MODULE 5: Front Desk Operations (Check-In / Check-Out / Confirm / Cancel) -->
        <div class="card" id="operations">
            <div class="card-header">
                <h2>Front Desk Operations</h2>
                <div style="font-size: 0.82rem; color: var(--muted);">
                    Room <?= e($booking['room_number'] ?? '—') ?>:
                    <strong><?= ucfirst($booking['room_operational_status'] ?? 'active') ?></strong>
                    &bull; Housekeeping: <strong><?= ucfirst($booking['housekeeping_status'] ?? 'clean') ?></strong>
                </div>
            </div>

            <?php if ($booking['booking_status'] === 'pending'): ?>
                <div style="display: flex; flex-direction: column; gap: 14px;">
                    <div style="padding: 12px 14px; background: #FFFBEB; border: 1px solid #FDE68A; border-radius: 8px; font-size: 0.88rem; color: #92400E;">
                        This reservation is currently <strong>Pending</strong>. Confirm it before checking the guest in.
                    </div>
                    <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                        <form action="booking-details.php?id=<?= $bookingId ?>" method="POST">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="confirm_booking">
                            <button type="submit" class="btn-primary btn-sm">Confirm Reservation</button>
                        </form>

                        <form action="booking-details.php?id=<?= $bookingId ?>" method="POST" onsubmit="var r = prompt('Please enter the reason for cancelling this reservation:'); if (!r || !r.trim()) return false; this.cancellation_reason.value = r.trim();">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="cancel_booking">
                            <input type="hidden" name="cancellation_reason" value="">
                            <button type="submit" class="btn-secondary btn-sm" style="color: var(--admin-danger);">Cancel Reservation</button>
                        </form>
                    </div>
                </div>

            <?php elseif ($booking['booking_status'] === 'confirmed'): ?>
                <form action="booking-details.php?id=<?= $bookingId ?>" method="POST" style="margin-bottom: 14px;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="check_in_guest">
                    <div style="margin-bottom: 10px;">
                        <label style="display:block; font-size:0.84rem; font-weight:600; margin-bottom:4px;">Check-In Notes (optional)</label>
                        <input type="text" name="check_in_notes" placeholder="e.g. ID verified, keys handed over, early arrival..." style="width:100%; padding:9px 12px; border:1.5px solid rgba(0,0,0,0.15); border-radius:7px; font-size:0.9rem;">
                    </div>
                    <div style="display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
                        <button type="submit" class="btn-primary" <?= ($booking['room_operational_status'] ?? 'active') !== 'active' ? 'disabled' : '' ?>>
                            Check In Guest &rarr;
                        </button>
                        <?php if (($booking['room_operational_status'] ?? 'active') !== 'active'): ?>
                            <span style="font-size:0.82rem; color: var(--admin-danger);">Room is under maintenance / out of service and cannot be checked in.</span>
                        <?php endif; ?>
                    </div>
                </form>

                <form action="booking-details.php?id=<?= $bookingId ?>" method="POST" onsubmit="var r = prompt('Please enter the reason for cancelling this confirmed reservation:'); if (!r || !r.trim()) return false; this.cancellation_reason.value = r.trim();">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="cancel_booking">
                    <input type="hidden" name="cancellation_reason" value="">
                    <button type="submit" class="btn-secondary btn-sm" style="color: var(--admin-danger);">Cancel Reservation</button>
                </form>

            <?php elseif ($booking['booking_status'] === 'checked_in'): ?>
                <?php if ($balanceRemaining > 0): ?>
                    <div style="padding: 12px 14px; background: #FEF3C7; border: 1px solid #FDE68A; border-radius: 8px; font-size: 0.88rem; color: #92400E; margin-bottom: 14px;">
                        <strong>Outstanding Balance:</strong> <?= format_price($balanceRemaining) ?> remains unpaid. Record payment on the right before or at check-out (checking out will not mark unpaid balances as paid).
                    </div>
                <?php endif; ?>

                <form action="booking-details.php?id=<?= $bookingId ?>" method="POST">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="check_out_guest">
                    <div style="margin-bottom: 10px;">
                        <label style="display:block; font-size:0.84rem; font-weight:600; margin-bottom:4px;">Check-Out Notes (optional)</label>
                        <input type="text" name="check_out_notes" placeholder="e.g. Keys returned, room inspected..." style="width:100%; padding:9px 12px; border:1.5px solid rgba(0,0,0,0.15); border-radius:7px; font-size:0.9rem;">
                    </div>
                    <button type="submit" class="btn-primary" style="background: #1E40AF;">
                        Complete Stay & Check Out &rarr;
                    </button>
                </form>

            <?php elseif ($booking['booking_status'] === 'completed'): ?>
                <div style="padding: 12px 14px; background: #EEF2FF; border: 1px solid #C7D2FE; border-radius: 8px; font-size: 0.88rem; color: #3730A3;">
                    Stay completed. Checked out <?= !empty($booking['checked_out_at']) ? date('d M Y, H:i', strtotime($booking['checked_out_at'])) : '' ?>.
                </div>

            <?php else: ?>
                <div style="padding: 12px 14px; background: #FEF2F2; border: 1px solid #FECACA; border-radius: 8px; font-size: 0.88rem; color: #991B1B;">
                    This reservation is cancelled and cannot be checked in.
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
                <div style="overflow-x: auto;">
                    <table style="width: 100%; border-collapse: collapse; font-size: 0.88rem;">
                        <thead>
                            <tr style="border-bottom: 2px solid var(--admin-border); color: var(--muted); text-align: left;">
                                <th style="padding: 10px 10px;">Amount</th>
                                <th style="padding: 10px 10px;">Method / Channel</th>
                                <th style="padding: 10px 10px;">Reference / Code</th>
                                <th style="padding: 10px 10px;">Status & Staff</th>
                                <th style="padding: 10px 10px; text-align: right;">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($payments as $p): ?>
                                <tr style="border-bottom: 1px solid var(--admin-border); vertical-align: top;">
                                    <td style="padding: 10px; font-weight: 700; color: var(--admin-primary); white-space: nowrap;">
                                        <?= format_price($p['amount']) ?>
                                    </td>

                                    <td style="padding: 10px;">
                                        <strong><?= e($p['channel_name'] ?? ucfirst(str_replace('_', ' ', $p['payment_method']))) ?></strong>
                                        <div style="font-size: 0.75rem; color: var(--muted);">
                                            <?= ucfirst(str_replace('_', ' ', $p['payment_method'])) ?>
                                        </div>
                                    </td>

                                    <td style="padding: 10px;">
                                        <code><?= !empty($p['transaction_reference']) ? e($p['transaction_reference']) : '—' ?></code>
                                        <?php if (!empty($p['notes'])): ?>
                                            <div style="font-size: 0.75rem; color: var(--muted); margin-top: 4px; max-width: 200px;">
                                                <?= nl2br(e($p['notes'])) ?>
                                            </div>
                                        <?php endif; ?>
                                        <div style="font-size: 0.72rem; color: var(--muted); margin-top: 2px;">
                                            <?= date('d M Y, H:i', strtotime($p['created_at'])) ?>
                                        </div>
                                    </td>

                                    <td style="padding: 10px;">
                                        <?php if ($p['payment_status'] === 'verified'): ?>
                                            <span class="badge-status badge-active">Verified</span>
                                            <div style="font-size: 0.72rem; color: var(--muted); margin-top: 3px;">
                                                by <?= e($p['verifier_name'] ?? 'Staff') ?>
                                            </div>
                                        <?php elseif ($p['payment_status'] === 'pending'): ?>
                                            <span class="badge-status badge-maintenance">Pending</span>
                                            <div style="font-size: 0.72rem; color: var(--muted); margin-top: 3px;">
                                                rec: <?= e($p['recorder_name'] ?? 'Staff') ?>
                                            </div>
                                        <?php elseif ($p['payment_status'] === 'failed'): ?>
                                            <span class="badge-status badge-inactive">Failed / Rejected</span>
                                        <?php elseif ($p['payment_status'] === 'cancelled'): ?>
                                            <span class="badge-status" style="background:#F3F4F6; color:#4B5563;">Cancelled / Void</span>
                                            <div style="font-size: 0.72rem; color: var(--muted); margin-top: 3px;">
                                                by <?= e($p['verifier_name'] ?? 'Staff') ?>
                                            </div>
                                        <?php else: ?>
                                            <span class="badge-status" style="background:#E0E7FF; color:#3730A3;">Refunded</span>
                                        <?php endif; ?>
                                    </td>

                                    <td style="padding: 10px; text-align: right; white-space: nowrap;">
                                        <?php if ($p['payment_status'] === 'pending'): ?>
                                            <form action="booking-details.php?id=<?= $bookingId ?>" method="POST" style="display:inline;">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="verify_payment">
                                                <input type="hidden" name="payment_id" value="<?= (int)$p['payment_id'] ?>">
                                                <input type="hidden" name="auto_confirm_on_verify" value="1">
                                                <button type="submit" class="btn-primary btn-sm" style="font-size: 0.75rem; padding: 4px 8px;" title="Confirm and verify this payment">Verify</button>
                                            </form>

                                            <form action="booking-details.php?id=<?= $bookingId ?>" method="POST" onsubmit="var r = prompt('Reason for rejecting payment:'); if (!r) return false; this.rejection_reason.value = r;" style="display:inline;">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="reject_payment">
                                                <input type="hidden" name="payment_id" value="<?= (int)$p['payment_id'] ?>">
                                                <input type="hidden" name="rejection_reason" value="">
                                                <button type="submit" class="btn-secondary btn-sm" style="font-size: 0.75rem; padding: 4px 8px; color: var(--admin-danger);" title="Reject payment">Reject</button>
                                            </form>

                                            <form action="booking-details.php?id=<?= $bookingId ?>" method="POST" onsubmit="var r = prompt('Please enter the reason for cancelling/voiding this pending draft:'); if (!r) return false; this.rejection_reason.value = r;" style="display:inline;">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="cancel_payment">
                                                <input type="hidden" name="payment_id" value="<?= (int)$p['payment_id'] ?>">
                                                <input type="hidden" name="rejection_reason" value="">
                                                <button type="submit" class="btn-secondary btn-sm" style="font-size: 0.75rem; padding: 4px 8px; color: #4B5563;" title="Cancel and void this pending payment">Cancel</button>
                                            </form>
                                        <?php else: ?>
                                            <span title="Immutable historical record" style="color: var(--muted); font-size: 0.78rem; padding: 4px 6px;">
                                                &#128274; Locked
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Right Column: Record New Payment Form -->
    <div>
        <div class="card" style="background: #FAFAF8; border: 1.5px dashed rgba(41,74,54,0.25);">
            <div class="card-header" style="border-bottom-color: rgba(41,74,54,0.15);">
                <h2>Record Received Payment</h2>
            </div>

            <form action="booking-details.php?id=<?= $bookingId ?>" method="POST" id="recordPaymentForm">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="record_payment">

                <div style="margin-bottom: 14px;">
                    <label style="display:block; font-size: 0.85rem; font-weight:600; margin-bottom: 4px;">Payment Channel / Method *</label>
                    <select name="payment_method_choice" id="paymentMethodChoice" required style="width: 100%; padding: 10px 12px; border: 1.5px solid rgba(0,0,0,0.15); border-radius: 7px; font-size: 0.95rem;">
                        <?php if (!empty($activePaymentMethods)): ?>
                            <?php foreach ($activePaymentMethods as $pm): ?>
                                <option 
                                    value="<?= e($pm['method_type']) ?>:<?= (int)$pm['payment_method_id'] ?>" 
                                    data-type="<?= e($pm['method_type']) ?>"
                                    <?= ($pm['method_type'] === 'mobile_money') ? 'selected' : '' ?>
                                >
                                    <?= e($pm['method_name']) ?> (<?= !empty($pm['account_number']) ? e($pm['account_number']) : ucfirst($pm['method_type']) ?>)
                                </option>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <option value="cash" data-type="cash">Cash (Front Desk)</option>
                            <option value="mobile_money" data-type="mobile_money" selected>Mobile Money (M-Pesa / Tigo Pesa)</option>
                            <option value="bank_transfer" data-type="bank_transfer">Bank Transfer</option>
                        <?php endif; ?>
                    </select>
                </div>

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
                    <label style="display:block; font-size: 0.85rem; font-weight:600; margin-bottom: 4px;">Transaction / Receipt Reference</label>
                    <input 
                        type="text" 
                        name="transaction_reference" 
                        placeholder="e.g. M-Pesa Code: QWE123RTY, Bank Ref, or Cash Receipt #"
                        style="width: 100%; padding: 10px 12px; border: 1.5px solid rgba(0,0,0,0.15); border-radius: 7px; font-size: 0.9rem;"
                    >
                </div>

                <div style="margin-bottom: 14px;">
                    <label style="display:block; font-size: 0.85rem; font-weight:600; margin-bottom: 4px;">Payment Verification Status *</label>
                    <select name="payment_status" id="paymentStatusSelect" style="width: 100%; padding: 10px 12px; border: 1.5px solid rgba(0,0,0,0.15); border-radius: 7px; font-size: 0.95rem;">
                        <option value="pending" selected>Pending Verification (Awaiting M-Pesa / Bank statement match)</option>
                        <option value="verified">Verified (Confirmed received in hotel account / cash drawer)</option>
                    </select>
                    <small id="statusHint" style="font-size: 0.75rem; color: var(--muted); display: block; margin-top: 3px;">
                        Mobile money and bank transfers should remain Pending until checked against the hotel statement.
                    </small>
                </div>

                <div style="margin-bottom: 16px;">
                    <label style="display:block; font-size: 0.85rem; font-weight:600; margin-bottom: 4px;">Internal Notes</label>
                    <input 
                        type="text" 
                        name="notes" 
                        placeholder="e.g. Received at reception by morning shift, guest phone 07..."
                        style="width: 100%; padding: 10px 12px; border: 1.5px solid rgba(0,0,0,0.15); border-radius: 7px; font-size: 0.9rem;"
                    >
                </div>

                <div style="margin-bottom: 20px;">
                    <label style="display: flex; align-items: center; gap: 8px; cursor: pointer; font-size: 0.85rem;">
                        <input type="checkbox" name="auto_confirm" value="1" <?= ($booking['booking_status'] === 'pending') ? 'checked' : '' ?> style="width: 16px; height: 16px; accent-color: var(--admin-primary);">
                        <span>Auto-confirm reservation if payment is verified</span>
                    </label>
                </div>

                <button type="submit" class="btn-primary" style="width: 100%; justify-content: center; padding: 12px;">
                    Record Payment &rarr;
                </button>
            </form>
        </div>
    </div>

</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const methodSelect = document.getElementById('paymentMethodChoice');
    const statusSelect = document.getElementById('paymentStatusSelect');
    const statusHint = document.getElementById('statusHint');

    function adjustStatusDefault() {
        const selected = methodSelect.options[methodSelect.selectedIndex];
        const type = selected ? selected.dataset.type : '';

        if (type === 'cash') {
            statusSelect.value = 'verified';
            statusHint.textContent = 'Cash received in hand at the front desk can be verified immediately.';
        } else {
            statusSelect.value = 'pending';
            statusHint.textContent = 'Mobile money and bank transfers must remain Pending until matched against statement.';
        }
    }

    methodSelect.addEventListener('change', adjustStatusDefault);
    adjustStatusDefault();
});
</script>

<!-- ============================================================ -->
<!-- MODULE 4: COMMUNICATIONS & NOTIFICATION PANEL              -->
<!-- ============================================================ -->
<div class="card" id="notifications" style="margin-top: 0;">
    <div class="card-header" style="flex-wrap: wrap; gap: 12px;">
        <h2>📧 Communications & Notification History</h2>
        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
            <!-- Send Booking Confirmation -->
            <form action="booking-details.php?id=<?= $bookingId ?>" method="POST" style="display:inline;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="send_confirmation">
                <button type="submit" class="btn-secondary btn-sm" title="Send or resend a booking confirmation email to the guest">
                    ✉️ Send Confirmation
                </button>
            </form>

            <!-- Send Payment Receipt (only if verified payments exist) -->
            <?php if (!empty($verifiedPayments)): ?>
                <?php $latestVerified = reset($verifiedPayments); ?>
                <form action="booking-details.php?id=<?= $bookingId ?>" method="POST" style="display:inline;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="send_payment_receipt">
                    <input type="hidden" name="payment_id" value="<?= (int)$latestVerified['payment_id'] ?>">
                    <button type="submit" class="btn-secondary btn-sm" title="Send a payment receipt for the latest verified payment">
                        🧾 Send Payment Receipt
                    </button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <?php if (empty($notificationHistory)): ?>
        <p style="color: var(--muted); text-align: center; padding: 24px; font-size: 0.9rem;">
            No notification records for this reservation yet. Use the buttons above to send a confirmation or receipt.
        </p>
    <?php else: ?>
        <div style="overflow-x: auto;">
            <table style="width: 100%; border-collapse: collapse; font-size: 0.88rem;">
                <thead>
                    <tr style="border-bottom: 2px solid var(--admin-border); color: var(--muted); text-align: left;">
                        <th style="padding: 10px 12px;">Logged At</th>
                        <th style="padding: 10px 12px;">Type</th>
                        <th style="padding: 10px 12px;">Recipient</th>
                        <th style="padding: 10px 12px;">Subject</th>
                        <th style="padding: 10px 12px;">Delivery</th>
                        <th style="padding: 10px 12px; text-align: right;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($notificationHistory as $notif): ?>
                        <?php
                            $typeLabels = [
                                'booking_confirmation' => '📋 Booking Confirmation',
                                'payment_receipt'      => '💳 Payment Receipt',
                                'payment_reminder'     => '⏰ Payment Reminder',
                                'booking_cancellation' => '❌ Cancellation'
                            ];
                            $typeLabel = $typeLabels[$notif['template_type']] ?? ucfirst(str_replace('_', ' ', $notif['template_type']));
                            $attempts = (int)($notif['attempt_count'] ?? 0);
                        ?>
                        <tr style="border-bottom: 1px solid var(--admin-border); vertical-align: top;">
                            <td style="padding: 10px 12px; white-space: nowrap;">
                                <div style="font-weight: 600;"><?= date('d M Y', strtotime($notif['sent_at'])) ?></div>
                                <div style="font-size: 0.75rem; color: var(--muted);"><?= date('H:i', strtotime($notif['sent_at'])) ?></div>
                                <?php if (!empty($notif['delivered_at'])): ?>
                                    <div style="font-size: 0.72rem; color: var(--admin-success); margin-top: 2px;">
                                        Delivered: <?= date('d M, H:i', strtotime($notif['delivered_at'])) ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td style="padding: 10px 12px;">
                                <span style="font-size: 0.85rem;"><?= e($typeLabel) ?></span>
                            </td>
                            <td style="padding: 10px 12px; font-size: 0.85rem;">
                                <?= e($notif['recipient_email']) ?>
                            </td>
                            <td style="padding: 10px 12px; font-size: 0.82rem; color: var(--muted); max-width: 200px;">
                                <?= e($notif['subject']) ?>
                            </td>
                            <td style="padding: 10px 12px;">
                                <?php if ($notif['status'] === 'sent'): ?>
                                    <span class="badge-status badge-active">Sent</span>
                                <?php elseif ($notif['status'] === 'logged_offline'): ?>
                                    <span class="badge-status badge-maintenance">Logged Offline</span>
                                    <div style="font-size: 0.72rem; color: var(--muted); margin-top: 2px; max-width: 220px;">
                                        <?= !empty($notif['error_message']) ? e(substr($notif['error_message'], 0, 80)) : 'No SMTP' ?>
                                    </div>
                                <?php else: ?>
                                    <span class="badge-status badge-inactive">Failed</span>
                                    <?php if (!empty($notif['error_message'])): ?>
                                        <div style="font-size: 0.72rem; color: var(--admin-danger); margin-top: 2px; max-width: 220px;"><?= e(substr($notif['error_message'], 0, 80)) ?></div>
                                    <?php endif; ?>
                                <?php endif; ?>
                                <?php if ($attempts > 1): ?>
                                    <div style="font-size: 0.7rem; color: var(--muted); margin-top: 2px;"><?= $attempts ?> attempts</div>
                                <?php endif; ?>
                            </td>
                            <td style="padding: 10px 12px; text-align: right; white-space: nowrap;">
                                <a href="notification-preview.php?id=<?= (int)$notif['notification_id'] ?>" class="btn-secondary btn-sm" style="font-size: 0.75rem;" title="Preview email HTML">
                                    &#128065; Preview
                                </a>
                                <form action="booking-details.php?id=<?= $bookingId ?>" method="POST" style="display:inline;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="resend_notification">
                                    <input type="hidden" name="notification_id" value="<?= (int)$notif['notification_id'] ?>">
                                    <button type="submit" class="btn-secondary btn-sm" style="font-size: 0.75rem;" title="Resend this notification">
                                        &#8629; Resend
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php if (!empty($operationLogs)): ?>
<div class="card" id="operation-audit">
    <div class="card-header">
        <h2>Operational Audit Trail</h2>
    </div>
    <div style="overflow-x: auto;">
        <table style="width: 100%; border-collapse: collapse; font-size: 0.86rem;">
            <thead>
                <tr style="border-bottom: 2px solid var(--admin-border); color: var(--muted); text-align: left;">
                    <th style="padding: 8px 10px;">Time</th>
                    <th style="padding: 8px 10px;">Action</th>
                    <th style="padding: 8px 10px;">Staff</th>
                    <th style="padding: 8px 10px;">Details</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($operationLogs as $ol): ?>
                    <tr style="border-bottom: 1px solid var(--admin-border);">
                        <td style="padding: 8px 10px; white-space: nowrap;"><?= date('d M Y, H:i', strtotime($ol['created_at'])) ?></td>
                        <td style="padding: 8px 10px; font-weight: 600;"><?= e(ucwords(str_replace('_', ' ', $ol['action_type']))) ?></td>
                        <td style="padding: 8px 10px;"><?= e($ol['staff_name'] ?? 'System') ?></td>
                        <td style="padding: 8px 10px; color: var(--muted);"><?= e($ol['notes'] ?? '—') ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/admin_footer.php'; ?>