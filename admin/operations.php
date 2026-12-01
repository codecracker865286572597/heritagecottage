<?php
/**
 * Front Desk Operations & Housekeeping Management
 * Heritage Cottage Hotel Management System
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/payment_functions.php';
require_once __DIR__ . '/../includes/operations_functions.php';

require_admin_login(['admin', 'manager', 'receptionist']);
$currentAdmin = get_current_admin();
$adminId = (int)$currentAdmin['admin_id'];

// ==========================================
// HANDLE POST OPERATIONS
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        set_flash('error', 'Security validation failed (invalid CSRF token).');
        header('Location: operations.php');
        exit;
    }

    $action    = $_POST['action'] ?? '';
    $bookingId = (int)($_POST['booking_id'] ?? 0);
    $roomId    = (int)($_POST['room_id'] ?? 0);

    if ($action === 'confirm_booking' && $bookingId > 0) {
        $res = confirm_booking($pdo, $bookingId, $adminId);
        set_flash($res['success'] ? 'success' : 'error', $res['success'] ? 'Reservation confirmed.' : ($res['error'] ?? 'Failed to confirm reservation.'));
    } elseif ($action === 'check_in_guest' && $bookingId > 0) {
        $notes = trim($_POST['check_in_notes'] ?? '');
        $res = check_in_guest($pdo, $bookingId, $adminId, $notes);
        set_flash($res['success'] ? 'success' : 'error', $res['success'] ? 'Guest checked into Room ' . e($res['room_number']) . '.' : ($res['error'] ?? 'Check-in failed.'));
    } elseif ($action === 'check_out_guest' && $bookingId > 0) {
        $notes = trim($_POST['check_out_notes'] ?? '');
        $res = check_out_guest($pdo, $bookingId, $adminId, $notes);
        if ($res['success']) {
            $balMsg = ($res['balance_remaining'] > 0)
                ? ' Outstanding balance: ' . format_price($res['balance_remaining']) . '.'
                : ' Account settled.';
            set_flash('success', 'Guest checked out. Room ' . e($res['room_number'] ?? '') . ' marked dirty for housekeeping.' . $balMsg);
        } else {
            set_flash('error', $res['error'] ?? 'Check-out failed.');
        }
    } elseif ($action === 'update_housekeeping' && $roomId > 0) {
        $hkStatus = $_POST['housekeeping_status'] ?? 'clean';
        $notes    = trim($_POST['notes'] ?? '');
        $res = update_room_housekeeping($pdo, $roomId, $hkStatus, $adminId, $notes);
        set_flash($res['success'] ? 'success' : 'error', $res['success'] ? 'Room housekeeping status updated.' : ($res['error'] ?? 'Failed to update housekeeping.'));
    } elseif ($action === 'update_room_status' && $roomId > 0) {
        if (!is_authorized(['admin', 'manager'])) {
            set_flash('error', 'Access denied. Only administrators and managers can change room operational status.');
            header('Location: operations.php');
            exit;
        }
        $opStatus = $_POST['room_status'] ?? 'active';
        $notes    = trim($_POST['notes'] ?? '');
        $res = update_room_operational_status($pdo, $roomId, $opStatus, $adminId, $notes);
        set_flash($res['success'] ? 'success' : 'error', $res['success'] ? 'Room operational status updated.' : ($res['error'] ?? 'Failed to update room status.'));
    }

    header('Location: operations.php');
    exit;
}

$kpis       = get_operational_kpis($pdo);
$arrivals   = get_arrivals_for_date($pdo);
$departures = get_departures_for_date($pdo);
$inHouse    = get_in_house_guests($pdo);
$roomBoard  = get_rooms_operational_board($pdo);

$pageTitle = 'Front Desk Operations';
require_once __DIR__ . '/../includes/admin_header.php';
?>
<style>
/* ---- Operations Mobile Responsive ---- */
@media (max-width: 640px) {
    /* In-house table → cards */
    .ops-inhouse-table-wrap table { display: none !important; }
    .ops-inhouse-cards { display: block !important; }
    /* Room board table → cards */
    .ops-board-table-wrap table { display: none !important; }
    .ops-board-cards { display: block !important; }
    /* Arrivals/Departures grid: single column */
    .ops-arrivals-grid { grid-template-columns: 1fr !important; }
}
.ops-inhouse-cards,
.ops-board-cards { display: none; }
.ops-mobile-card {
    border: 1px solid var(--admin-border);
    border-radius: 8px;
    padding: 12px 14px;
    margin-bottom: 10px;
    background: var(--admin-card);
}
.ops-mobile-card .omc-row {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 8px;
    margin-bottom: 5px;
    font-size: 0.87rem;
}
.ops-mobile-card .omc-label {
    font-size: 0.74rem;
    font-weight: 600;
    color: var(--muted);
    text-transform: uppercase;
    min-width: 100px;
}
.ops-mobile-card .omc-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    margin-top: 8px;
}
</style>
<?php
?>

<div style="margin-bottom: 22px; display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 12px;">
    <div>
        <h1 style="font-family: 'Playfair Display', serif; font-size: 1.8rem; color: var(--admin-primary); margin: 0;">
            Front Desk & Room Operations
        </h1>
        <p style="color: var(--muted); font-size: 0.92rem; margin-top: 4px;">
            Today (<?= date('D, d M Y') ?>) &mdash; Arrivals, departures, in-house guests, and room housekeeping.
        </p>
    </div>
    <div style="display: flex; gap: 8px;">
        <a href="bookings.php" class="btn-secondary btn-sm">All Bookings</a>
        <a href="guests.php" class="btn-secondary btn-sm">Guest History</a>
    </div>
</div>

<!-- Operational KPI Strip -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(175px, 1fr)); gap: 14px; margin-bottom: 24px;">
    <div class="card" style="margin:0; padding:16px; border-left:4px solid var(--admin-primary);">
        <div style="font-size:0.75rem; font-weight:600; color:var(--muted); text-transform:uppercase;">Today's Arrivals</div>
        <div style="font-size:1.6rem; font-weight:700; color:var(--admin-primary);"><?= $kpis['todays_arrivals'] ?></div>
    </div>
    <div class="card" style="margin:0; padding:16px; border-left:4px solid #D97706;">
        <div style="font-size:0.75rem; font-weight:600; color:var(--muted); text-transform:uppercase;">Today's Departures</div>
        <div style="font-size:1.6rem; font-weight:700; color:#D97706;"><?= $kpis['todays_departures'] ?></div>
    </div>
    <div class="card" style="margin:0; padding:16px; border-left:4px solid #1E40AF;">
        <div style="font-size:0.75rem; font-weight:600; color:var(--muted); text-transform:uppercase;">In-House / Occupied</div>
        <div style="font-size:1.6rem; font-weight:700; color:#1E40AF;"><?= $kpis['occupied_rooms'] ?></div>
    </div>
    <div class="card" style="margin:0; padding:16px; border-left:4px solid var(--admin-success);">
        <div style="font-size:0.75rem; font-weight:600; color:var(--muted); text-transform:uppercase;">Available Rooms</div>
        <div style="font-size:1.6rem; font-weight:700; color:var(--admin-success);"><?= $kpis['available_rooms'] ?></div>
    </div>
    <div class="card" style="margin:0; padding:16px; border-left:4px solid #B58A43;">
        <div style="font-size:0.75rem; font-weight:600; color:var(--muted); text-transform:uppercase;">Cleaning / Dirty</div>
        <div style="font-size:1.6rem; font-weight:700; color:#92400E;"><?= $kpis['cleaning_rooms'] ?></div>
    </div>
    <div class="card" style="margin:0; padding:16px; border-left:4px solid var(--admin-danger);">
        <div style="font-size:0.75rem; font-weight:600; color:var(--muted); text-transform:uppercase;">Maintenance / OOS</div>
        <div style="font-size:1.6rem; font-weight:700; color:var(--admin-danger);"><?= $kpis['maintenance_rooms'] + $kpis['inactive_rooms'] ?></div>
    </div>
</div>

<!-- Arrivals & Departures Grid -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(420px, 1fr)); gap: 22px; margin-bottom: 24px;">

    <!-- Today's Arrivals -->
    <div class="card" style="margin:0;">
        <div class="card-header">
            <h2>Today's Arrivals (<?= count($arrivals) ?>)</h2>
        </div>
        <?php if (empty($arrivals)): ?>
            <p style="color: var(--muted); text-align: center; padding: 24px; font-size: 0.9rem;">No arrivals scheduled for today.</p>
        <?php else: ?>
            <div style="display: grid; gap: 12px;">
                <?php foreach ($arrivals as $a): ?>
                    <?php $bal = max(0.0, (float)$a['total_amount'] - (float)$a['verified_paid']); ?>
                    <div style="padding: 12px 14px; border: 1px solid var(--admin-border); border-radius: 8px; background: #FAF9F5;">
                        <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:8px;">
                            <div>
                                <a href="booking-details.php?id=<?= (int)$a['booking_id'] ?>" style="font-weight:700; color:var(--admin-primary); text-decoration:none;">
                                    <?= e($a['booking_reference']) ?>
                                </a>
                                &bull; <strong><?= e($a['guest_name']) ?></strong>
                                <div style="font-size:0.82rem; color:var(--muted); margin-top:2px;">
                                    <?= e($a['type_name'] ?? '—') ?> (Room <?= e($a['room_number'] ?? '—') ?>)
                                    &bull; <?= (int)$a['number_of_guests'] ?> guest(s)
                                    &bull; Bal: <strong><?= format_price($bal) ?></strong>
                                </div>
                            </div>
                            <span class="badge-status <?= $a['booking_status'] === 'confirmed' ? 'badge-active' : 'badge-maintenance' ?>">
                                <?= ucfirst($a['booking_status']) ?>
                            </span>
                        </div>
                        <div style="margin-top: 10px; display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
                            <?php if ($a['booking_status'] === 'pending'): ?>
                                <form action="operations.php" method="POST" style="display:inline;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="confirm_booking">
                                    <input type="hidden" name="booking_id" value="<?= (int)$a['booking_id'] ?>">
                                    <button type="submit" class="btn-secondary btn-sm">Confirm</button>
                                </form>
                            <?php elseif ($a['booking_status'] === 'confirmed'): ?>
                                <form action="operations.php" method="POST" style="display:inline;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="check_in_guest">
                                    <input type="hidden" name="booking_id" value="<?= (int)$a['booking_id'] ?>">
                                    <button type="submit" class="btn-primary btn-sm" <?= ($a['room_status'] ?? 'active') !== 'active' ? 'disabled' : '' ?>>
                                        Check In &rarr;
                                    </button>
                                </form>
                            <?php endif; ?>
                            <a href="booking-details.php?id=<?= (int)$a['booking_id'] ?>" class="btn-secondary btn-sm">Details</a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Today's Departures -->
    <div class="card" style="margin:0;">
        <div class="card-header">
            <h2>Due Departures (<?= count($departures) ?>)</h2>
        </div>
        <?php if (empty($departures)): ?>
            <p style="color: var(--muted); text-align: center; padding: 24px; font-size: 0.9rem;">No checked-in guests scheduled to depart today.</p>
        <?php else: ?>
            <div style="display: grid; gap: 12px;">
                <?php foreach ($departures as $d): ?>
                    <?php $bal = max(0.0, (float)$d['total_amount'] - (float)$d['verified_paid']); ?>
                    <div style="padding: 12px 14px; border: 1px solid var(--admin-border); border-radius: 8px; background: #FAF9F5;">
                        <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:8px;">
                            <div>
                                <a href="booking-details.php?id=<?= (int)$d['booking_id'] ?>" style="font-weight:700; color:var(--admin-primary); text-decoration:none;">
                                    <?= e($d['booking_reference']) ?>
                                </a>
                                &bull; <strong><?= e($d['guest_name']) ?></strong>
                                <div style="font-size:0.82rem; color:var(--muted); margin-top:2px;">
                                    Room <?= e($d['room_number'] ?? '—') ?> (<?= e($d['type_name'] ?? '—') ?>)
                                    &bull; Out: <?= date('d M Y', strtotime($d['check_out'])) ?>
                                </div>
                                <?php if ($bal > 0): ?>
                                    <div style="font-size:0.8rem; color:#B42318; font-weight:600; margin-top:3px;">
                                        Outstanding Balance: <?= format_price($bal) ?>
                                    </div>
                                <?php else: ?>
                                    <div style="font-size:0.8rem; color:var(--admin-success); font-weight:600; margin-top:3px;">
                                        Account Settled
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div style="margin-top: 10px; display:flex; gap:8px; flex-wrap:wrap;">
                            <form action="operations.php" method="POST" style="display:inline;">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="check_out_guest">
                                <input type="hidden" name="booking_id" value="<?= (int)$d['booking_id'] ?>">
                                <button type="submit" class="btn-primary btn-sm" style="background:#1E40AF;">Check Out &rarr;</button>
                            </form>
                            <a href="booking-details.php?id=<?= (int)$d['booking_id'] ?>" class="btn-secondary btn-sm">Review Folio</a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Currently In-House Guests -->
<div class="card">
    <div class="card-header">
        <h2>Currently In-House Guests (<?= count($inHouse) ?>)</h2>
    </div>
    <?php if (empty($inHouse)): ?>
        <p style="color: var(--muted); text-align: center; padding: 20px; font-size: 0.9rem;">No guests are currently checked in.</p>
    <?php else: ?>
        <div style="overflow-x: auto;">
            <table style="width:100%; border-collapse:collapse; font-size:0.9rem; text-align:left;">
                <thead>
                    <tr style="border-bottom:2px solid var(--admin-border); color:var(--muted);">
                        <th style="padding:10px 12px;">Room</th>
                        <th style="padding:10px 12px;">Booking Ref</th>
                        <th style="padding:10px 12px;">Guest</th>
                        <th style="padding:10px 12px;">Checked In</th>
                        <th style="padding:10px 12px;">Scheduled Out</th>
                        <th style="padding:10px 12px;">Balance</th>
                        <th style="padding:10px 12px; text-align:right;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($inHouse as $g): ?>
                        <?php $bal = max(0.0, (float)$g['total_amount'] - (float)$g['verified_paid']); ?>
                        <tr style="border-bottom:1px solid var(--admin-border);">
                            <td style="padding:10px 12px; font-weight:700; color:var(--admin-primary);">Room <?= e($g['room_number'] ?? '—') ?></td>
                            <td style="padding:10px 12px;"><code><?= e($g['booking_reference']) ?></code></td>
                            <td style="padding:10px 12px;">
                                <strong><?= e($g['guest_name']) ?></strong>
                                <div style="font-size:0.78rem; color:var(--muted);"><?= e($g['guest_phone']) ?></div>
                            </td>
                            <td style="padding:10px 12px;"><?= !empty($g['checked_in_at']) ? date('d M, H:i', strtotime($g['checked_in_at'])) : '—' ?></td>
                            <td style="padding:10px 12px;"><?= date('d M Y', strtotime($g['check_out'])) ?></td>
                            <td style="padding:10px 12px; font-weight:600; color:<?= $bal > 0 ? '#D97706' : 'var(--admin-success)' ?>;">
                                <?= $bal > 0 ? format_price($bal) : 'Settled' ?>
                            </td>
                            <td style="padding:10px 12px; text-align:right; white-space:nowrap;">
                                <a href="booking-details.php?id=<?= (int)$g['booking_id'] ?>" class="btn-secondary btn-sm">Folio / Check Out</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- Room Status & Housekeeping Board -->
<div class="card">
    <div class="card-header">
        <div>
            <h2>Room Occupancy & Housekeeping Board</h2>
            <p style="color: var(--muted); font-size: 0.88rem; margin-top: 4px;">
                Manage physical condition (Active / Maintenance / Out of Service) and housekeeping readiness separately from date-based reservations.
            </p>
        </div>
    </div>

    <div style="overflow-x: auto;">
        <table style="width:100%; border-collapse:collapse; font-size:0.88rem; text-align:left;">
            <thead>
                <tr style="border-bottom:2px solid var(--admin-border); color:var(--muted);">
                    <th style="padding:10px 12px;">Room</th>
                    <th style="padding:10px 12px;">Category</th>
                    <th style="padding:10px 12px;">Current Occupancy</th>
                    <th style="padding:10px 12px;">Physical Status</th>
                    <th style="padding:10px 12px;">Housekeeping</th>
                    <th style="padding:10px 12px;">Notes</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($roomBoard as $rm): ?>
                    <tr style="border-bottom:1px solid var(--admin-border); vertical-align: middle;">
                        <td style="padding:10px 12px; font-weight:700; color:var(--admin-primary);">Room <?= e($rm['room_number']) ?></td>
                        <td style="padding:10px 12px;"><?= e($rm['type_name']) ?></td>
                        <td style="padding:10px 12px;">
                            <?php if (!empty($rm['occupied_booking_id'])): ?>
                                <span class="badge-status" style="background:#DBEAFE; color:#1E40AF;">Occupied</span>
                                <div style="font-size:0.75rem; color:var(--muted); margin-top:2px;">
                                    <a href="booking-details.php?id=<?= (int)$rm['occupied_booking_id'] ?>" style="color:var(--admin-primary); font-weight:600;"><?= e($rm['occupied_guest']) ?></a>
                                    (out <?= date('d M', strtotime($rm['occupied_check_out'])) ?>)
                                </div>
                            <?php elseif (!empty($rm['reserved_today_id'])): ?>
                                <span class="badge-status" style="background:#FEF3C7; color:#92400E;">Reserved Today</span>
                                <div style="font-size:0.75rem; color:var(--muted); margin-top:2px;">
                                    <a href="booking-details.php?id=<?= (int)$rm['reserved_today_id'] ?>" style="color:var(--admin-primary);"><?= e($rm['reserved_today_guest']) ?></a>
                                </div>
                            <?php elseif ($rm['status'] === 'active'): ?>
                                <span class="badge-status badge-active">Available</span>
                            <?php else: ?>
                                <span class="badge-status badge-inactive">Unavailable</span>
                            <?php endif; ?>
                        </td>
                        <td style="padding:10px 12px;">
                            <form action="operations.php" method="POST" style="display:inline-flex; gap:4px; align-items:center;">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="update_room_status">
                                <input type="hidden" name="room_id" value="<?= (int)$rm['room_id'] ?>">
                                <select name="room_status" onchange="this.form.submit()" style="padding:4px 6px; border-radius:5px; font-size:0.8rem; border:1px solid rgba(0,0,0,0.15);">
                                    <option value="active" <?= $rm['status'] === 'active' ? 'selected' : '' ?>>Active</option>
                                    <option value="maintenance" <?= $rm['status'] === 'maintenance' ? 'selected' : '' ?>>Maintenance</option>
                                    <option value="inactive" <?= $rm['status'] === 'inactive' ? 'selected' : '' ?>>Out of Service</option>
                                </select>
                            </form>
                        </td>
                        <td style="padding:10px 12px;">
                            <form action="operations.php" method="POST" style="display:inline-flex; gap:4px; align-items:center;">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="update_housekeeping">
                                <input type="hidden" name="room_id" value="<?= (int)$rm['room_id'] ?>">
                                <select name="housekeeping_status" onchange="this.form.submit()" style="padding:4px 6px; border-radius:5px; font-size:0.8rem; border:1px solid rgba(0,0,0,0.15);">
                                    <option value="clean" <?= ($rm['housekeeping_status'] ?? 'clean') === 'clean' ? 'selected' : '' ?>>Clean</option>
                                    <option value="dirty" <?= ($rm['housekeeping_status'] ?? '') === 'dirty' ? 'selected' : '' ?>>Dirty</option>
                                    <option value="cleaning" <?= ($rm['housekeeping_status'] ?? '') === 'cleaning' ? 'selected' : '' ?>>Cleaning</option>
                                    <option value="inspected" <?= ($rm['housekeeping_status'] ?? '') === 'inspected' ? 'selected' : '' ?>>Inspected</option>
                                </select>
                            </form>
                        </td>
                        <td style="padding:10px 12px; font-size:0.8rem; color:var(--muted);">
                            <?= !empty($rm['notes']) ? e($rm['notes']) : '—' ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/admin_footer.php'; ?>
