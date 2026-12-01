<?php
/**
 * Administrator Payments & Verification Management
 * Heritage Cottage Hotel Management System
 * 
 * Provides hotel management with a unified payments ledger and verification queue.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/payment_functions.php';
require_once __DIR__ . '/../includes/notification_functions.php';

// Strictly enforce administrative session
require_admin_login();

$currentAdmin = get_current_admin();

// ==========================================
// HANDLE MUTATIONS (POST)
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';
    if (!verify_csrf_token($submittedToken)) {
        set_flash('error', 'Security validation failed (invalid CSRF token). Action cancelled.');
        header('Location: payments.php');
        exit;
    }

    $action = $_POST['action'] ?? '';

    // ------------------------------------------
    // ACTION: VERIFY PAYMENT
    // ------------------------------------------
    if ($action === 'verify_payment') {
        $paymentId = (int)($_POST['payment_id'] ?? 0);
        if ($paymentId > 0) {
            $ok = verify_payment($pdo, $paymentId, (int)$currentAdmin['admin_id']);
            if ($ok) {
                // Optionally auto-confirm booking if fully paid
                $bIdStmt = $pdo->prepare('SELECT booking_id FROM payments WHERE payment_id = :id');
                $bIdStmt->execute([':id' => $paymentId]);
                $bId = (int)$bIdStmt->fetchColumn();
                if ($bId > 0) {
                    $summary = get_booking_payment_summary($pdo, $bId);
                    if ($summary['balance_remaining'] <= 0 && $summary['booking_status'] === 'pending') {
                        $pdo->prepare('UPDATE bookings SET booking_status = "confirmed" WHERE booking_id = :id')
                            ->execute([':id' => $bId]);
                    }
                    // Automatically send/log payment receipt upon verification (non-fatal)
                    try {
                        send_payment_receipt($pdo, $bId, $paymentId);
                    } catch (Throwable $notifEx) {
                        error_log('Auto payment receipt error: ' . $notifEx->getMessage());
                    }
                }
                set_flash('success', 'Payment verified successfully by ' . e($currentAdmin['full_name']) . '.');
            } else {
                set_flash('error', 'Unable to verify payment or payment was already verified.');
            }
        }
        header('Location: payments.php' . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : ''));
        exit;
    }

    // ------------------------------------------
    // ACTION: REJECT PAYMENT
    // ------------------------------------------
    elseif ($action === 'reject_payment') {
        $paymentId = (int)($_POST['payment_id'] ?? 0);
        $reason = trim($_POST['rejection_reason'] ?? 'Invalid code or statement mismatch');

        if ($paymentId > 0) {
            $ok = reject_payment($pdo, $paymentId, (int)$currentAdmin['admin_id'], $reason);
            if ($ok) {
                set_flash('success', 'Payment marked as rejected/failed.');
            } else {
                set_flash('error', 'Unable to reject payment.');
            }
        }
        header('Location: payments.php' . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : ''));
        exit;
    }

    // ------------------------------------------
    // ACTION: CANCEL / VOID PAYMENT (IMMUTABLE AUDIT TRAIL)
    // ------------------------------------------
    elseif ($action === 'cancel_payment') {
        $paymentId = (int)($_POST['payment_id'] ?? 0);
        $reason = trim($_POST['rejection_reason'] ?? '');

        if ($paymentId > 0) {
            $res = cancel_payment($pdo, $paymentId, (int)$currentAdmin['admin_id'], $reason);
            if ($res['success']) {
                set_flash('success', 'Payment draft cancelled and voided. Record preserved in ledger.');
            } else {
                set_flash('error', $res['error'] ?? 'Unable to cancel payment.');
            }
        }
        header('Location: payments.php' . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : ''));
        exit;
    }

    // ------------------------------------------
    // ACTION: REFUND PAYMENT
    // ------------------------------------------
    elseif ($action === 'refund_payment') {
        $paymentId = (int)($_POST['payment_id'] ?? 0);
        $refundAmount = filter_var($_POST['refund_amount'] ?? 0, FILTER_VALIDATE_FLOAT);
        $reason = trim($_POST['refund_reason'] ?? '');
        $externalRef = trim($_POST['external_reference'] ?? '');

        if ($paymentId > 0 && $refundAmount !== false && $refundAmount > 0 && $reason !== '') {
            $res = refund_payment($pdo, $paymentId, $refundAmount, $reason, (int)$currentAdmin['admin_id'], $externalRef);
            if ($res['success']) {
                set_flash('success', 'Refund of ' . format_price($refundAmount) . ' recorded for payment #' . $paymentId . '. Refund ID: #' . $res['refund_id'] . '.');
            } else {
                set_flash('error', $res['error'] ?? 'Unable to process refund.');
            }
        } else {
            set_flash('error', 'Invalid refund request. Amount must be greater than zero and a reason is required.');
        }
        header('Location: payments.php' . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : ''));
        exit;
    }

    // ------------------------------------------
    // ACTION: HARD DELETION IS PROHIBITED
    // ------------------------------------------
    elseif ($action === 'delete_payment') {
        set_flash('error', 'Security Policy: Hard-deletion of payment records is prohibited. Use Cancel/Void with a documented reason instead to preserve the financial audit trail.');
        header('Location: payments.php' . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : ''));
        exit;
    }
}

// ==========================================
// QUERY FILTERS & PARAMETERS
// ==========================================
$filterStatus = $_GET['status'] ?? 'all';
$searchQuery  = trim($_GET['q'] ?? '');

$sql = '
    SELECT 
        p.*,
        b.booking_reference,
        b.guest_name,
        b.guest_phone,
        b.total_amount as booking_total,
        b.booking_status,
        pm.method_name as channel_name,
        u_rec.full_name as recorder_name,
        u_ver.full_name as verifier_name
    FROM payments p
    JOIN bookings b ON b.booking_id = p.booking_id
    LEFT JOIN payment_methods pm ON pm.payment_method_id = p.payment_method_id
    LEFT JOIN admin_users u_rec ON u_rec.admin_id = p.recorded_by
    LEFT JOIN admin_users u_ver ON u_ver.admin_id = p.verified_by
    WHERE 1=1
';

$params = [];

if (in_array($filterStatus, ['pending', 'verified', 'failed', 'refunded', 'cancelled'], true)) {
    $sql .= ' AND p.payment_status = :status';
    $params[':status'] = $filterStatus;
}

if ($searchQuery !== '') {
    $sql .= ' AND (b.booking_reference LIKE :q OR b.guest_name LIKE :q OR p.transaction_reference LIKE :q)';
    $params[':q'] = '%' . $searchQuery . '%';
}

$sql .= ' ORDER BY p.created_at DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$payments = $stmt->fetchAll();

// Get counts for tab badges
$countPending = (int)$pdo->query('SELECT COUNT(*) FROM payments WHERE payment_status = "pending"')->fetchColumn();
$countVerified = (int)$pdo->query('SELECT COUNT(*) FROM payments WHERE payment_status = "verified"')->fetchColumn();
$countTotal = (int)$pdo->query('SELECT COUNT(*) FROM payments')->fetchColumn();

$pageTitle = 'Payments & Verification';
require_once __DIR__ . '/../includes/admin_header.php';
?>
<style>
/* ---- Payments Mobile Responsive ---- */
@media (max-width: 640px) {
    .pay-table-wrap table { display: none !important; }
    .pay-mobile-cards { display: block !important; }
    .pay-search-form { flex-direction: column !important; }
    .pay-search-form input[type="text"] { width: 100% !important; box-sizing: border-box; }
}
.pay-mobile-cards { display: none; }
.pay-mobile-card {
    border: 1px solid var(--admin-border);
    border-radius: 8px;
    padding: 14px 16px;
    margin-bottom: 10px;
    background: var(--admin-card);
}
.pay-mobile-card .pmc-row {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 8px;
    margin-bottom: 6px;
    font-size: 0.88rem;
}
.pay-mobile-card .pmc-label {
    font-size: 0.74rem;
    font-weight: 600;
    color: var(--muted);
    text-transform: uppercase;
    min-width: 90px;
}
.pay-mobile-card .pmc-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    margin-top: 10px;
}
</style>
<?php
?>

<div class="card">
    <div class="card-header" style="flex-wrap: wrap; gap: 14px;">
        <div>
            <h2>Payments & Verification Queue</h2>
            <p style="color: var(--muted); font-size: 0.9rem; margin-top: 4px;">
                Review incoming guest payments, verify M-Pesa & bank transfers, and audit the hotel payment ledger.
            </p>
        </div>

        <!-- Filter tabs -->
        <div style="display: flex; gap: 6px; flex-wrap: wrap;">
            <a href="payments.php" class="btn-secondary btn-sm <?= $filterStatus === 'all' ? 'btn-primary' : '' ?>">
                All (<?= $countTotal ?>)
            </a>
            <a href="payments.php?status=pending" class="btn-secondary btn-sm <?= $filterStatus === 'pending' ? 'btn-primary' : '' ?>" style="<?= $countPending > 0 && $filterStatus !== 'pending' ? 'border-color: #D97706; color: #D97706; font-weight: 600;' : '' ?>">
                Awaiting Verification (<?= $countPending ?>)
            </a>
            <a href="payments.php?status=verified" class="btn-secondary btn-sm <?= $filterStatus === 'verified' ? 'btn-primary' : '' ?>">
                Verified (<?= $countVerified ?>)
            </a>
            <a href="payments.php?status=failed" class="btn-secondary btn-sm <?= $filterStatus === 'failed' ? 'btn-primary' : '' ?>">
                Failed / Rejected
            </a>
            <a href="payments.php?status=cancelled" class="btn-secondary btn-sm <?= $filterStatus === 'cancelled' ? 'btn-primary' : '' ?>">
                Cancelled / Void
            </a>
        </div>
    </div>

    <!-- Search Form -->
    <div style="margin-bottom: 20px;">
        <form action="payments.php" method="GET" style="display: flex; gap: 10px; max-width: 500px;">
            <?php if ($filterStatus !== 'all'): ?>
                <input type="hidden" name="status" value="<?= e($filterStatus) ?>">
            <?php endif; ?>
            <input 
                type="text" 
                name="q" 
                value="<?= e($searchQuery) ?>" 
                placeholder="Search reference, guest name, or transaction code..."
                style="flex: 1; padding: 9px 12px; border: 1.5px solid rgba(0,0,0,0.15); border-radius: 7px; font-size: 0.9rem;"
            >
            <button type="submit" class="btn-secondary btn-sm" style="padding: 9px 14px;">Search</button>
            <?php if ($searchQuery !== ''): ?>
                <a href="payments.php<?= $filterStatus !== 'all' ? '?status=' . e($filterStatus) : '' ?>" class="btn-secondary btn-sm" style="display: flex; align-items: center;">Clear</a>
            <?php endif; ?>
        </form>
    </div>

    <?php if (empty($payments)): ?>
        <div style="text-align: center; padding: 50px 20px;">
            <p style="font-size: 1.05rem; color: var(--muted); margin-bottom: 8px;">
                No payment transactions found <?= $filterStatus !== 'all' ? 'under "' . e($filterStatus) . '"' : '' ?><?= $searchQuery !== '' ? ' matching "' . e($searchQuery) . '"' : '' ?>.
            </p>
            <p style="font-size: 0.88rem; color: var(--muted);">
                Payments can be logged directly from each reservation in the Bookings section.
            </p>
        </div>
    <?php else: ?>
        <div style="overflow-x: auto;">
            <table style="width: 100%; border-collapse: collapse; font-size: 0.9rem; text-align: left;">
                <thead>
                    <tr style="border-bottom: 2px solid var(--admin-border); color: var(--muted);">
                        <th style="padding: 12px 14px;">Date / Ref</th>
                        <th style="padding: 12px 14px;">Booking & Guest</th>
                        <th style="padding: 12px 14px;">Amount</th>
                        <th style="padding: 12px 14px;">Method / Channel</th>
                        <th style="padding: 12px 14px;">Transaction Code</th>
                        <th style="padding: 12px 14px;">Status & Staff</th>
                        <th style="padding: 12px 14px; text-align: right;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($payments as $p): ?>
                        <tr style="border-bottom: 1px solid var(--admin-border); vertical-align: top;">
                            <td style="padding: 14px;">
                                <div style="font-weight: 600;">
                                    <?= date('d M Y', strtotime($p['created_at'])) ?>
                                </div>
                                <div style="font-size: 0.78rem; color: var(--muted);">
                                    <?= date('H:i', strtotime($p['created_at'])) ?>
                                </div>
                            </td>

                            <td style="padding: 14px;">
                                <a href="booking-details.php?id=<?= (int)$p['booking_id'] ?>" style="font-weight: 700; color: var(--admin-primary); text-decoration: none;">
                                    <?= e($p['booking_reference']) ?>
                                </a>
                                <div style="font-weight: 500; color: var(--text); margin-top: 2px;">
                                    <?= e($p['guest_name']) ?>
                                </div>
                                <div style="font-size: 0.78rem; color: var(--muted);">
                                    Stay Total: <?= format_price($p['booking_total']) ?>
                                </div>
                            </td>

                            <td style="padding: 14px;">
                                <div style="font-weight: 700; font-size: 1rem; color: var(--admin-primary);">
                                    <?= format_price($p['amount']) ?>
                                </div>
                            </td>

                            <td style="padding: 14px;">
                                <strong><?= e($p['channel_name'] ?? ucfirst(str_replace('_', ' ', $p['payment_method']))) ?></strong>
                                <div style="font-size: 0.78rem; color: var(--muted);">
                                    <?= ucfirst(str_replace('_', ' ', $p['payment_method'])) ?>
                                </div>
                            </td>

                            <td style="padding: 14px;">
                                <code><?= !empty($p['transaction_reference']) ? e($p['transaction_reference']) : '—' ?></code>
                                <?php if (!empty($p['notes'])): ?>
                                    <div style="font-size: 0.75rem; color: var(--muted); margin-top: 4px; max-width: 200px;">
                                        <?= nl2br(e($p['notes'])) ?>
                                    </div>
                                <?php endif; ?>
                            </td>

                            <td style="padding: 14px;">
                                <?php if ($p['payment_status'] === 'verified'): ?>
                                    <span class="badge-status badge-active">Verified</span>
                                    <div style="font-size: 0.75rem; color: var(--muted); margin-top: 3px;">
                                        by <?= e($p['verifier_name'] ?? 'Staff') ?>
                                    </div>
                                <?php elseif ($p['payment_status'] === 'pending'): ?>
                                    <span class="badge-status badge-maintenance" style="background: #FEF3C7; color: #92400E;">Pending</span>
                                    <div style="font-size: 0.75rem; color: var(--muted); margin-top: 3px;">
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

                            <td style="padding: 14px; text-align: right; white-space: nowrap;">
                                <?php if ($p['payment_status'] === 'pending'): ?>
                                    <form action="payments.php<?= !empty($_SERVER['QUERY_STRING']) ? '?' . e($_SERVER['QUERY_STRING']) : '' ?>" method="POST" style="display:inline;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="verify_payment">
                                        <input type="hidden" name="payment_id" value="<?= (int)$p['payment_id'] ?>">
                                        <button type="submit" class="btn-primary btn-sm" style="font-size: 0.78rem;">Verify</button>
                                    </form>

                                    <form action="payments.php<?= !empty($_SERVER['QUERY_STRING']) ? '?' . e($_SERVER['QUERY_STRING']) : '' ?>" method="POST" onsubmit="var r = prompt('Reason for rejecting payment:'); if (!r) return false; this.rejection_reason.value = r;" style="display:inline;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="reject_payment">
                                        <input type="hidden" name="payment_id" value="<?= (int)$p['payment_id'] ?>">
                                        <input type="hidden" name="rejection_reason" value="">
                                        <button type="submit" class="btn-secondary btn-sm" style="font-size: 0.78rem; color: var(--admin-danger);">Reject</button>
                                    </form>

                                    <form action="payments.php<?= !empty($_SERVER['QUERY_STRING']) ? '?' . e($_SERVER['QUERY_STRING']) : '' ?>" method="POST" onsubmit="var r = prompt('Please enter the reason for cancelling/voiding this pending draft:'); if (!r) return false; this.rejection_reason.value = r;" style="display:inline;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="cancel_payment">
                                        <input type="hidden" name="payment_id" value="<?= (int)$p['payment_id'] ?>">
                                        <input type="hidden" name="rejection_reason" value="">
                                        <button type="submit" class="btn-secondary btn-sm" style="font-size: 0.78rem; color: #4B5563;">Cancel</button>
                                    </form>
                                <?php else: ?>
                                    <span title="Immutable historical record" style="color: var(--muted); font-size: 0.78rem; padding: 4px 6px;">
                                        &#128274; Locked
                                    </span>
                                    <?php if ($p['payment_status'] === 'verified'): ?>
                                        <a href="../invoice.php?ref=<?= e($p['booking_reference']) ?>" target="_blank" class="btn-secondary btn-sm" style="font-size: 0.75rem;" title="Open payment receipt / booking folio">🧾 Receipt</a>
                                    <?php endif; ?>
                                <?php endif; ?>

                                <a href="booking-details.php?id=<?= (int)$p['booking_id'] ?>" class="btn-secondary btn-sm" title="View Booking Details">View</a>
                                <?php if ($p['payment_status'] === 'verified'): ?>
                                <form action="payments.php<?= !empty($_SERVER['QUERY_STRING']) ? '?' . e($_SERVER['QUERY_STRING']) : '' ?>" method="POST" style="display:inline; margin-left: 6px;" onsubmit="var amt = prompt('Refund amount (TZS):'); if (!amt || isNaN(amt) || parseFloat(amt) <= 0) return false; this.refund_amount.value = amt; var r = prompt('Refund reason:'); if (!r) return false; this.refund_reason.value = r;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="refund_payment">
                                    <input type="hidden" name="payment_id" value="<?= (int)$p['payment_id'] ?>">
                                    <input type="hidden" name="refund_amount" value="">
                                    <input type="hidden" name="refund_reason" value="">
                                    <button type="submit" class="btn-secondary btn-sm" style="font-size: 0.72rem; color: #B42318;" title="Refund this payment">💸 Refund</button>
                                </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/admin_footer.php'; ?>
