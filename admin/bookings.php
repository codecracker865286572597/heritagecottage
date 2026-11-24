<?php
/**
 * Administrator Bookings Management
 * Heritage Cottage Hotel Management System
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

// Strictly enforce administrative session
require_admin_login();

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

    // ------------------------------------------
    // ACTION: UPDATE BOOKING STATUS
    // ------------------------------------------
    if ($action === 'update_status') {
        $bookingId = (int)($_POST['booking_id'] ?? 0);
        $newStatus = $_POST['status'] ?? '';
        $allowedStatuses = ['pending', 'confirmed', 'cancelled', 'completed'];

        if ($bookingId > 0 && in_array($newStatus, $allowedStatuses, true)) {
            try {
                $stmt = $pdo->prepare('UPDATE bookings SET booking_status = :status WHERE booking_id = :id');
                $stmt->execute([':status' => $newStatus, ':id' => $bookingId]);
                set_flash('success', 'Booking status updated to ' . ucfirst($newStatus) . '.');
            } catch (PDOException $e) {
                error_log('Update booking status error: ' . $e->getMessage());
                set_flash('error', 'Database error while updating booking status.');
            }
        }
        header('Location: bookings.php');
        exit;
    }
}

// ==========================================
// RENDER VIEW
// ==========================================
$filterStatus = $_GET['status'] ?? 'all';

// Query bookings with room and category info
$sql = '
    SELECT 
        b.*,
        r.room_number,
        rt.type_name,
        COALESCE(SUM(p.amount), 0) as paid_amount
    FROM bookings b
    LEFT JOIN booking_rooms br ON br.booking_id = b.booking_id
    LEFT JOIN rooms r ON r.room_id = br.room_id
    LEFT JOIN room_types rt ON rt.room_type_id = r.room_type_id
    LEFT JOIN payments p ON p.booking_id = b.booking_id
';

$params = [];
if (in_array($filterStatus, ['pending', 'confirmed', 'cancelled', 'completed'], true)) {
    $sql .= ' WHERE b.booking_status = :filter_status';
    $params[':filter_status'] = $filterStatus;
}

$sql .= ' GROUP BY b.booking_id ORDER BY b.created_at DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$bookings = $stmt->fetchAll();

$pageTitle = 'Bookings';
require_once __DIR__ . '/../includes/admin_header.php';
?>

<div class="card">
    <div class="card-header">
        <div>
            <h2>Guest Reservations & Bookings</h2>
            <p style="color: var(--muted); font-size: 0.9rem; margin-top: 4px;">
                Manage incoming guest reservations, room door assignments, and booking status.
            </p>
        </div>

        <!-- Filter tabs -->
        <div style="display: flex; gap: 6px; flex-wrap: wrap;">
            <a href="bookings.php" class="btn-secondary btn-sm <?= $filterStatus === 'all' ? 'btn-primary' : '' ?>">All</a>
            <a href="bookings.php?status=pending" class="btn-secondary btn-sm <?= $filterStatus === 'pending' ? 'btn-primary' : '' ?>">Pending</a>
            <a href="bookings.php?status=confirmed" class="btn-secondary btn-sm <?= $filterStatus === 'confirmed' ? 'btn-primary' : '' ?>">Confirmed</a>
            <a href="bookings.php?status=cancelled" class="btn-secondary btn-sm <?= $filterStatus === 'cancelled' ? 'btn-primary' : '' ?>">Cancelled</a>
            <a href="bookings.php?status=completed" class="btn-secondary btn-sm <?= $filterStatus === 'completed' ? 'btn-primary' : '' ?>">Completed</a>
        </div>
    </div>

    <?php if (empty($bookings)): ?>
        <div style="text-align: center; padding: 50px 20px;">
            <p style="font-size: 1.05rem; color: var(--muted); margin-bottom: 8px;">
                No reservations found <?= $filterStatus !== 'all' ? 'matching "' . e($filterStatus) . '"' : 'yet' ?>.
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
                        <th style="padding: 12px 14px;">Total / Paid</th>
                        <th style="padding: 12px 14px;">Status</th>
                        <th style="padding: 12px 14px; text-align: right;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($bookings as $b): ?>
                        <?php 
                            $nights = (int)(new DateTime($b['check_in']))->diff(new DateTime($b['check_out']))->days;
                        ?>
                        <tr style="border-bottom: 1px solid var(--admin-border); vertical-align: top;">
                            <td style="padding: 14px;">
                                <code style="font-weight: 700; color: var(--admin-primary); font-size: 0.95rem;">
                                    <?= e($b['booking_reference']) ?>
                                </code>
                                <div style="font-size: 0.75rem; color: var(--muted); margin-top: 4px;">
                                    <?= date('d M Y, H:i', strtotime($b['created_at'])) ?>
                                </div>
                            </td>

                            <td style="padding: 14px;">
                                <div style="font-weight: 600; color: var(--text);">
                                    <?= e($b['guest_name']) ?>
                                </div>
                                <div style="font-size: 0.82rem; color: var(--muted);">
                                    <?= e($b['guest_email']) ?>
                                </div>
                                <div style="font-size: 0.82rem; color: var(--muted);">
                                    <?= e($b['guest_phone']) ?>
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
                                    <?= format_price($b['total_amount']) ?>
                                </div>
                                <div style="font-size: 0.8rem; color: var(--muted);">
                                    Paid: <?= format_price($b['paid_amount']) ?>
                                </div>
                            </td>

                            <td style="padding: 14px;">
                                <?php if ($b['booking_status'] === 'confirmed'): ?>
                                    <span class="badge-status badge-active">Confirmed</span>
                                <?php elseif ($b['booking_status'] === 'pending'): ?>
                                    <span class="badge-status badge-maintenance" style="background:#FEF3C7; color:#92400E;">Pending</span>
                                <?php elseif ($b['booking_status'] === 'completed'): ?>
                                    <span class="badge-status badge-active" style="background:#E0E7FF; color:#3730A3;">Completed</span>
                                <?php else: ?>
                                    <span class="badge-status badge-inactive">Cancelled</span>
                                <?php endif; ?>
                            </td>

                            <td style="padding: 14px; text-align: right;">
                                <form action="bookings.php" method="POST" style="display: inline-block;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="update_status">
                                    <input type="hidden" name="booking_id" value="<?= (int)$b['booking_id'] ?>">
                                    <select 
                                        name="status" 
                                        onchange="this.form.submit()" 
                                        style="padding: 5px 8px; border-radius: 5px; font-size: 0.82rem; border: 1px solid rgba(0,0,0,0.15); cursor: pointer;"
                                    >
                                        <option value="pending" <?= $b['booking_status'] === 'pending' ? 'selected' : '' ?>>Pending</option>
                                        <option value="confirmed" <?= $b['booking_status'] === 'confirmed' ? 'selected' : '' ?>>Confirm</option>
                                        <option value="completed" <?= $b['booking_status'] === 'completed' ? 'selected' : '' ?>>Completed</option>
                                        <option value="cancelled" <?= $b['booking_status'] === 'cancelled' ? 'selected' : '' ?>>Cancel</option>
                                    </select>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/admin_footer.php'; ?>
