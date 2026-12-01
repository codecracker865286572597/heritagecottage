<?php
/**
 * Administrator Bookings & Payment Ledger Management
 * Heritage Cottage Hotel Management System
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/payment_functions.php';
require_once __DIR__ . '/../includes/operations_functions.php';

// Strictly enforce administrative session
require_admin_login(['admin', 'manager', 'receptionist']);
$currentAdmin = get_current_admin();

// ==========================================
// HANDLE MUTATIONS (POST)
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';
    if (!verify_csrf_token($submittedToken)) {
        set_flash('error', 'Security validation failed (invalid CSRF token).');
        header('Location: bookings.php');
        exit;
    }

    $action = $_POST['action'] ?? '';
    $bookingId = (int)($_POST['booking_id'] ?? 0);
    $adminId = (int)$currentAdmin['admin_id'];

    if ($action === 'confirm_booking' && $bookingId > 0) {
        $res = confirm_booking($pdo, $bookingId, $adminId);
        set_flash($res['success'] ? 'success' : 'error', $res['success'] ? 'Reservation confirmed.' : ($res['error'] ?? 'Failed to confirm reservation.'));
    } elseif ($action === 'cancel_booking' && $bookingId > 0) {
        $reason = trim($_POST['cancellation_reason'] ?? '');
        $res = cancel_booking($pdo, $bookingId, $adminId, $reason);
        set_flash($res['success'] ? 'success' : 'error', $res['success'] ? 'Reservation cancelled and reason recorded.' : ($res['error'] ?? 'Failed to cancel reservation.'));
    } elseif ($action === 'check_in_guest' && $bookingId > 0) {
        $res = check_in_guest($pdo, $bookingId, $adminId);
        set_flash($res['success'] ? 'success' : 'error', $res['success'] ? 'Guest checked into Room ' . e($res['room_number']) . '.' : ($res['error'] ?? 'Check-in failed.'));
    } elseif ($action === 'check_out_guest' && $bookingId > 0) {
        $res = check_out_guest($pdo, $bookingId, $adminId);
        set_flash($res['success'] ? 'success' : 'error', $res['success'] ? 'Guest checked out and stay completed.' : ($res['error'] ?? 'Check-out failed.'));
    }

    header('Location: bookings.php' . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : ''));
    exit;
}

// ==========================================
// RENDER VIEW & FILTERS
// ==========================================
$filterStatus  = $_GET['status'] ?? 'all';
$filterPayment = $_GET['payment'] ?? 'all';
$filterOp      = $_GET['op'] ?? 'all';
$dateFrom      = trim($_GET['date_from'] ?? '');
$dateTo        = trim($_GET['date_to'] ?? '');
$searchQuery   = trim($_GET['q'] ?? '');

// Query bookings with room and VERIFIED payments strictly separated from pending
$sql = '
    SELECT 
        b.*,
        r.room_number,
        rt.type_name,
        COALESCE(SUM(CASE WHEN p.payment_status = "verified" THEN p.amount ELSE 0 END), 0) AS verified_paid,
        COALESCE(SUM(CASE WHEN p.payment_status = "pending" THEN p.amount ELSE 0 END), 0) AS pending_paid,
        COUNT(CASE WHEN p.payment_status = "pending" THEN 1 END) AS pending_payments_count
    FROM bookings b
    LEFT JOIN booking_rooms br ON br.booking_id = b.booking_id
    LEFT JOIN rooms r ON r.room_id = br.room_id
    LEFT JOIN room_types rt ON rt.room_type_id = r.room_type_id
    LEFT JOIN payments p ON p.booking_id = b.booking_id
    WHERE 1=1
';

$params = [];

if (in_array($filterStatus, ['pending', 'confirmed', 'checked_in', 'cancelled', 'completed'], true)) {
    $sql .= ' AND b.booking_status = :filter_status';
    $params[':filter_status'] = $filterStatus;
}

if ($filterOp === 'arrivals_today') {
    $sql .= ' AND b.check_in = CURDATE() AND b.booking_status IN ("pending", "confirmed")';
} elseif ($filterOp === 'departures_today') {
    $sql .= ' AND b.check_out <= CURDATE() AND b.booking_status = "checked_in"';
} elseif ($filterOp === 'in_house') {
    $sql .= ' AND b.booking_status = "checked_in"';
}

if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
    $sql .= ' AND b.check_in >= :date_from';
    $params[':date_from'] = $dateFrom;
}

if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
    $sql .= ' AND b.check_out <= :date_to';
    $params[':date_to'] = $dateTo;
}

if ($searchQuery !== '') {
    $sql .= ' AND (b.booking_reference LIKE :q OR b.guest_name LIKE :q OR b.guest_email LIKE :q OR b.guest_phone LIKE :q)';
    $params[':q'] = '%' . $searchQuery . '%';
}

$sql .= ' GROUP BY b.booking_id';

// Apply HAVING for payment status filtering based on aggregated verified sums
if ($filterPayment === 'unpaid') {
    $sql .= ' HAVING verified_paid = 0';
} elseif ($filterPayment === 'partial') {
    $sql .= ' HAVING verified_paid > 0 AND verified_paid < b.total_amount';
} elseif ($filterPayment === 'paid') {
    $sql .= ' HAVING verified_paid >= b.total_amount';
} elseif ($filterPayment === 'awaiting') {
    $sql .= ' HAVING pending_payments_count > 0';
}

$sql .= ' ORDER BY b.created_at DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$bookings = $stmt->fetchAll();

$pageTitle = 'Bookings & Payments';
require_once __DIR__ . '/../includes/admin_header.php';
?>
<style>
/* ---- Bookings Mobile Responsive ---- */
@media (max-width: 640px) {
    .bk-table-wrap table { display: none !important; }
    .bk-mobile-cards { display: block !important; }
    /* Filter bar: stack vertically */
    .bk-filter-bar { flex-direction: column !important; align-items: stretch !important; }
    .bk-filter-bar form { flex-direction: column !important; }
    .bk-filter-bar input[type="date"],
    .bk-filter-bar input[type="text"] { width: 100% !important; box-sizing: border-box; }
}
.bk-mobile-cards { display: none; }
.bk-mobile-card {
    border: 1px solid var(--admin-border);
    border-radius: 8px;
    padding: 14px 16px;
    margin-bottom: 10px;
    background: var(--admin-card);
}
.bk-mobile-card .bmc-ref { font-weight: 700; color: var(--admin-primary); font-size: 0.95rem; }
.bk-mobile-card .bmc-guest { font-weight: 600; font-size: 0.95rem; margin-top: 4px; }
.bk-mobile-card .bmc-meta { font-size: 0.82rem; color: var(--muted); margin-top: 2px; }
.bk-mobile-card .bmc-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 8px;
    margin-top: 8px;
    font-size: 0.85rem;
}
.bk-mobile-card .bmc-actions {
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
            <h2>Guest Reservations & Bookings</h2>
            <p style="color: var(--muted); font-size: 0.9rem; margin-top: 4px;">
                Manage incoming guest reservations, room door assignments, verified payments, and outstanding balances.
            </p>
        </div>

        <!-- Filter tabs for Booking Status -->
        <div style="display: flex; gap: 6px; flex-wrap: wrap;">
            <a href="bookings.php<?= $filterPayment !== 'all' ? '?payment=' . e($filterPayment) : '' ?>" class="btn-secondary btn-sm <?= $filterStatus === 'all' && $filterOp === 'all' ? 'btn-primary' : '' ?>">All Bookings</a>
            <a href="bookings.php?status=pending<?= $filterPayment !== 'all' ? '&payment=' . e($filterPayment) : '' ?>" class="btn-secondary btn-sm <?= $filterStatus === 'pending' ? 'btn-primary' : '' ?>">Pending</a>
            <a href="bookings.php?status=confirmed<?= $filterPayment !== 'all' ? '&payment=' . e($filterPayment) : '' ?>" class="btn-secondary btn-sm <?= $filterStatus === 'confirmed' ? 'btn-primary' : '' ?>">Confirmed</a>
            <a href="bookings.php?status=checked_in<?= $filterPayment !== 'all' ? '&payment=' . e($filterPayment) : '' ?>" class="btn-secondary btn-sm <?= $filterStatus === 'checked_in' ? 'btn-primary' : '' ?>">Checked In</a>
            <a href="bookings.php?status=completed<?= $filterPayment !== 'all' ? '&payment=' . e($filterPayment) : '' ?>" class="btn-secondary btn-sm <?= $filterStatus === 'completed' ? 'btn-primary' : '' ?>">Completed</a>
            <a href="bookings.php?status=cancelled<?= $filterPayment !== 'all' ? '&payment=' . e($filterPayment) : '' ?>" class="btn-secondary btn-sm <?= $filterStatus === 'cancelled' ? 'btn-primary' : '' ?>">Cancelled</a>
            <a href="bookings.php?op=arrivals_today" class="btn-secondary btn-sm <?= $filterOp === 'arrivals_today' ? 'btn-primary' : '' ?>">Today's Arrivals</a>
            <a href="bookings.php?op=departures_today" class="btn-secondary btn-sm <?= $filterOp === 'departures_today' ? 'btn-primary' : '' ?>">Today's Departures</a>
        </div>
    </div>

    <!-- Secondary Filter Bar: Payment Status, Dates & Search -->
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 12px; background: #FAF9F5; padding: 12px 16px; border-radius: 8px;">
        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
            <span style="font-size: 0.85rem; font-weight: 600; color: var(--muted); text-transform: uppercase;">Payment Filter:</span>
            <a href="bookings.php<?= $filterStatus !== 'all' ? '?status=' . e($filterStatus) : '' ?>" class="btn-secondary btn-sm <?= $filterPayment === 'all' ? 'btn-primary' : '' ?>">All</a>
            <a href="bookings.php?payment=unpaid<?= $filterStatus !== 'all' ? '&status=' . e($filterStatus) : '' ?>" class="btn-secondary btn-sm <?= $filterPayment === 'unpaid' ? 'btn-primary' : '' ?>">Unpaid</a>
            <a href="bookings.php?payment=partial<?= $filterStatus !== 'all' ? '&status=' . e($filterStatus) : '' ?>" class="btn-secondary btn-sm <?= $filterPayment === 'partial' ? 'btn-primary' : '' ?>">Partially Paid</a>
            <a href="bookings.php?payment=paid<?= $filterStatus !== 'all' ? '&status=' . e($filterStatus) : '' ?>" class="btn-secondary btn-sm <?= $filterPayment === 'paid' ? 'btn-primary' : '' ?>">Paid in Full</a>
            <a href="bookings.php?payment=awaiting<?= $filterStatus !== 'all' ? '&status=' . e($filterStatus) : '' ?>" class="btn-secondary btn-sm <?= $filterPayment === 'awaiting' ? 'btn-primary' : '' ?>" style="border-color: #D97706; color: <?= $filterPayment === 'awaiting' ? '#FFF' : '#D97706' ?>;">Awaiting Verification</a>
        </div>

        <form action="bookings.php" method="GET" style="display: flex; gap: 6px; flex-wrap: wrap; align-items: center;">
            <?php if ($filterStatus !== 'all'): ?><input type="hidden" name="status" value="<?= e($filterStatus) ?>"><?php endif; ?>
            <?php if ($filterPayment !== 'all'): ?><input type="hidden" name="payment" value="<?= e($filterPayment) ?>"><?php endif; ?>
            <?php if ($filterOp !== 'all'): ?><input type="hidden" name="op" value="<?= e($filterOp) ?>"><?php endif; ?>
            <input type="date" name="date_from" value="<?= e($dateFrom) ?>" title="Check-in from" style="padding: 5px 8px; border: 1.5px solid rgba(0,0,0,0.15); border-radius: 6px; font-size: 0.82rem;">
            <input type="date" name="date_to" value="<?= e($dateTo) ?>" title="Check-out to" style="padding: 5px 8px; border: 1.5px solid rgba(0,0,0,0.15); border-radius: 6px; font-size: 0.82rem;">
            <input 
                type="text" 
                name="q" 
                value="<?= e($searchQuery) ?>" 
                placeholder="Search reference, guest..."
                style="padding: 6px 10px; border: 1.5px solid rgba(0,0,0,0.15); border-radius: 6px; font-size: 0.85rem;"
            >
            <button type="submit" class="btn-secondary btn-sm">Filter</button>
            <?php if ($searchQuery !== '' || $dateFrom !== '' || $dateTo !== ''): ?>
                <a href="bookings.php" class="btn-secondary btn-sm">&times;</a>
            <?php endif; ?>
        </form>
    </div>

    <?php if (empty($bookings)): ?>
        <div style="text-align: center; padding: 50px 20px;">
            <p style="font-size: 1.05rem; color: var(--muted); margin-bottom: 8px;">
                No reservations found matching the selected criteria.
            </p>
            <p style="font-size: 0.88rem; color: var(--muted);">
                When guests book rooms on the website, their reservations will appear here in real time.
            </p>
        </div>
    <?php else: ?>
        <div style="overflow-x: auto;">
            <table style="width: 100%; border-collapse: collapse; font-size: 0.92rem; text-align: left;">
                <thead>
                    <tr style="border-bottom: 2px solid var(--admin-border); color: var(--muted);">
                        <th style="padding: 12px 14px;">Reference</th>
                        <th style="padding: 12px 14px;">Guest Details</th>
                        <th style="padding: 12px 14px;">Room / Unit</th>
                        <th style="padding: 12px 14px;">Stay Window</th>
                        <th style="padding: 12px 14px;">Total & Paid</th>
                        <th style="padding: 12px 14px;">Payment Status</th>
                        <th style="padding: 12px 14px;">Booking Status</th>
                        <th style="padding: 12px 14px; text-align: right;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($bookings as $b): ?>
                        <?php 
                            $nights = (int)(new DateTime($b['check_in']))->diff(new DateTime($b['check_out']))->days;
                            $verifiedPaid = (float)$b['verified_paid'];
                            $totalAmount  = (float)$b['total_amount'];
                            $balanceRem   = max(0.00, $totalAmount - $verifiedPaid);
                            $hasPending   = ((int)$b['pending_payments_count'] > 0);

                            $payStatus = calculate_payment_status($totalAmount, $verifiedPaid, $hasPending);
                        ?>
                        <tr style="border-bottom: 1px solid var(--admin-border); vertical-align: top;">
                            <td style="padding: 14px;">
                                <a href="booking-details.php?id=<?= (int)$b['booking_id'] ?>" style="text-decoration: none;">
                                    <code style="font-weight: 700; color: var(--admin-primary); font-size: 0.95rem;">
                                        <?= e($b['booking_reference']) ?>
                                    </code>
                                </a>
                                <div style="font-size: 0.75rem; color: var(--muted); margin-top: 4px;">
                                    <?= date('d M Y, H:i', strtotime($b['created_at'])) ?>
                                </div>
                            </td>

                            <td style="padding: 14px;">
                                <div style="font-weight: 600; color: var(--text);">
                                    <?= e($b['guest_name']) ?>
                                </div>
                                <div style="font-size: 0.82rem; color: var(--muted);">
                                    <?= e($b['guest_phone']) ?>
                                </div>
                                <div style="font-size: 0.82rem; color: var(--muted);">
                                    <?= e($b['guest_email']) ?>
                                </div>
                                <?php if (!empty($b['special_requests'])): ?>
                                    <div style="margin-top: 6px; font-size: 0.78rem; background: #FAF9F5; padding: 4px 8px; border-radius: 4px; color: var(--text);">
                                        <strong>Req:</strong> <?= e($b['special_requests']) ?>
                                    </div>
                                <?php endif; ?>
                            </td>

                            <td style="padding: 14px;">
                                <div style="font-weight: 600;">
                                    <?= e($b['type_name'] ?? 'Unassigned') ?>
                                </div>
                                <div style="font-size: 0.82rem; color: var(--admin-success); font-weight: 600;">
                                    Unit: <?= e($b['room_number'] ?? '—') ?>
                                </div>
                                <div style="font-size: 0.78rem; color: var(--muted);">
                                    <?= (int)$b['number_of_guests'] ?> guest(s)
                                </div>
                            </td>

                            <td style="padding: 14px;">
                                <div><strong>In:</strong> <?= date('d M Y', strtotime($b['check_in'])) ?></div>
                                <div><strong>Out:</strong> <?= date('d M Y', strtotime($b['check_out'])) ?></div>
                                <div style="font-size: 0.78rem; color: var(--muted); margin-top: 2px;">
                                    <?= $nights ?> night(s)
                                </div>
                            </td>

                            <td style="padding: 14px;">
                                <div style="font-weight: 700; color: var(--admin-primary);">
                                    <?= format_price($totalAmount) ?>
                                </div>
                                <div style="font-size: 0.8rem; color: var(--admin-success); font-weight: 600;">
                                    Paid: <?= format_price($verifiedPaid) ?>
                                </div>
                                <?php if ($balanceRem > 0): ?>
                                    <div style="font-size: 0.78rem; color: #D97706; margin-top: 2px;">
                                        Bal: <?= format_price($balanceRem) ?>
                                    </div>
                                <?php else: ?>
                                    <div style="font-size: 0.75rem; color: var(--admin-success); margin-top: 2px;">
                                        ✓ Settled
                                    </div>
                                <?php endif; ?>
                            </td>

                            <td style="padding: 14px;">
                                <span class="badge-status <?= e($payStatus['badge_class']) ?>">
                                    <?= e($payStatus['label']) ?>
                                </span>
                                <?php if ($hasPending): ?>
                                    <div style="margin-top: 4px;">
                                        <a href="booking-details.php?id=<?= (int)$b['booking_id'] ?>" class="badge-status" style="background:#FEF3C7; color:#92400E; text-decoration:none; font-size:0.7rem;">
                                            ⚠ <?= (int)$b['pending_payments_count'] ?> Verification Needed
                                        </a>
                                    </div>
                                <?php endif; ?>
                            </td>

                            <td style="padding: 14px;">
                                <?php if ($b['booking_status'] === 'confirmed'): ?>
                                    <span class="badge-status badge-active">Confirmed</span>
                                <?php elseif ($b['booking_status'] === 'checked_in'): ?>
                                    <span class="badge-status" style="background:#DBEAFE; color:#1E40AF;">Checked In</span>
                                <?php elseif ($b['booking_status'] === 'pending'): ?>
                                    <span class="badge-status badge-maintenance" style="background:#FEF3C7; color:#92400E;">Pending</span>
                                <?php elseif ($b['booking_status'] === 'completed'): ?>
                                    <span class="badge-status badge-active" style="background:#E0E7FF; color:#3730A3;">Completed</span>
                                <?php else: ?>
                                    <span class="badge-status badge-inactive">Cancelled</span>
                                <?php endif; ?>
                            </td>

                            <td style="padding: 14px; text-align: right; white-space: nowrap;">
                                <div style="display: flex; flex-direction: column; gap: 6px; align-items: flex-end;">
                                    <a href="booking-details.php?id=<?= (int)$b['booking_id'] ?>" class="btn-primary btn-sm" style="font-size: 0.8rem; text-decoration: none;">
                                        View & Manage &rarr;
                                    </a>

                                    <?php if ($b['booking_status'] === 'pending'): ?>
                                        <div style="display:flex; gap:4px;">
                                            <form action="bookings.php<?= !empty($_SERVER['QUERY_STRING']) ? '?' . e($_SERVER['QUERY_STRING']) : '' ?>" method="POST" style="display:inline;">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="confirm_booking">
                                                <input type="hidden" name="booking_id" value="<?= (int)$b['booking_id'] ?>">
                                                <button type="submit" class="btn-secondary btn-sm" style="font-size:0.74rem; padding:3px 7px;">Confirm</button>
                                            </form>
                                            <form action="bookings.php<?= !empty($_SERVER['QUERY_STRING']) ? '?' . e($_SERVER['QUERY_STRING']) : '' ?>" method="POST" onsubmit="var r = prompt('Cancellation reason:'); if (!r || !r.trim()) return false; this.cancellation_reason.value = r.trim();" style="display:inline;">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="cancel_booking">
                                                <input type="hidden" name="booking_id" value="<?= (int)$b['booking_id'] ?>">
                                                <input type="hidden" name="cancellation_reason" value="">
                                                <button type="submit" class="btn-secondary btn-sm" style="font-size:0.74rem; padding:3px 7px; color:var(--admin-danger);">Cancel</button>
                                            </form>
                                        </div>
                                    <?php elseif ($b['booking_status'] === 'confirmed'): ?>
                                        <div style="display:flex; gap:4px;">
                                            <form action="bookings.php<?= !empty($_SERVER['QUERY_STRING']) ? '?' . e($_SERVER['QUERY_STRING']) : '' ?>" method="POST" style="display:inline;">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="check_in_guest">
                                                <input type="hidden" name="booking_id" value="<?= (int)$b['booking_id'] ?>">
                                                <button type="submit" class="btn-secondary btn-sm" style="font-size:0.74rem; padding:3px 7px; color:var(--admin-primary); font-weight:600;">Check In</button>
                                            </form>
                                            <form action="bookings.php<?= !empty($_SERVER['QUERY_STRING']) ? '?' . e($_SERVER['QUERY_STRING']) : '' ?>" method="POST" onsubmit="var r = prompt('Cancellation reason:'); if (!r || !r.trim()) return false; this.cancellation_reason.value = r.trim();" style="display:inline;">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="cancel_booking">
                                                <input type="hidden" name="booking_id" value="<?= (int)$b['booking_id'] ?>">
                                                <input type="hidden" name="cancellation_reason" value="">
                                                <button type="submit" class="btn-secondary btn-sm" style="font-size:0.74rem; padding:3px 7px; color:var(--admin-danger);">Cancel</button>
                                            </form>
                                        </div>
                                    <?php elseif ($b['booking_status'] === 'checked_in'): ?>
                                        <form action="bookings.php<?= !empty($_SERVER['QUERY_STRING']) ? '?' . e($_SERVER['QUERY_STRING']) : '' ?>" method="POST" style="display:inline;">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="check_out_guest">
                                            <input type="hidden" name="booking_id" value="<?= (int)$b['booking_id'] ?>">
                                            <button type="submit" class="btn-secondary btn-sm" style="font-size:0.74rem; padding:3px 7px; color:#1E40AF; font-weight:600;">Check Out</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/admin_footer.php'; ?>
