<?php
/**
 * Administrator Dashboard
 * Heritage Cottage Hotel Management System
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/payment_functions.php';
require_once __DIR__ . '/../includes/operations_functions.php';

// Strictly enforce administrative session
require_admin_login();

$currentAdmin = get_current_admin();

// Fetch overview metrics
try {
    // Room types statistics
    $stmt = $pdo->query('
        SELECT 
            COUNT(*) as total_types,
            SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) as active_types
        FROM room_types
    ');
    $roomTypeStats = $stmt->fetch();

    // Physical rooms statistics
    $stmt = $pdo->query('
        SELECT 
            COUNT(*) as total_rooms,
            SUM(CASE WHEN status = "active" THEN 1 ELSE 0 END) as active_rooms,
            SUM(CASE WHEN status = "maintenance" THEN 1 ELSE 0 END) as maintenance_rooms
        FROM rooms
    ');
    $roomStats = $stmt->fetch();

    // Bookings statistics
    $stmt = $pdo->query('
        SELECT 
            COUNT(*) as total_bookings,
            SUM(CASE WHEN booking_status = "pending" THEN 1 ELSE 0 END) as pending_bookings,
            SUM(CASE WHEN booking_status = "confirmed" THEN 1 ELSE 0 END) as confirmed_bookings
        FROM bookings
    ');
    $bookingStats = $stmt->fetch();

    // Financial & Payment KPIs
    $paymentKPIs = get_payment_kpis($pdo);

    // Module 5: Operational KPIs & Today's Movements
    $opKPIs           = get_operational_kpis($pdo);
    $todaysArrivals   = get_arrivals_for_date($pdo);
    $todaysDepartures = get_departures_for_date($pdo);

    // Recent room types
    $stmt = $pdo->query('
        SELECT 
            rt.room_type_id,
            rt.type_name,
            rt.price_per_night,
            rt.max_guests,
            rt.is_active,
            COUNT(r.room_id) as total_physical_rooms,
            (SELECT COUNT(*) FROM room_images ri WHERE ri.room_type_id = rt.room_type_id) as total_photos
        FROM room_types rt
        LEFT JOIN rooms r ON r.room_type_id = rt.room_type_id
        GROUP BY rt.room_type_id
        ORDER BY rt.created_at DESC
        LIMIT 5
    ');
    $recentRoomTypes = $stmt->fetchAll();

    // Latest 5 Reservations with verified payments
    $stmt = $pdo->query('
        SELECT 
            b.*, 
            rt.type_name, 
            r.room_number,
            COALESCE(SUM(CASE WHEN p.payment_status = "verified" THEN p.amount ELSE 0 END), 0) AS verified_paid,
            COUNT(CASE WHEN p.payment_status = "pending" THEN 1 END) AS pending_payments_count
        FROM bookings b
        LEFT JOIN booking_rooms br ON br.booking_id = b.booking_id
        LEFT JOIN rooms r ON r.room_id = br.room_id
        LEFT JOIN room_types rt ON rt.room_type_id = r.room_type_id
        LEFT JOIN payments p ON p.booking_id = b.booking_id
        GROUP BY b.booking_id
        ORDER BY b.created_at DESC 
        LIMIT 5
    ');
    $recentBookings = $stmt->fetchAll();

    // Latest 4 pending payments needing verification
    $stmtPending = $pdo->query('
        SELECT 
            p.*,
            b.booking_reference,
            b.guest_name,
            pm.method_name as channel_name
        FROM payments p
        JOIN bookings b ON b.booking_id = p.booking_id
        LEFT JOIN payment_methods pm ON pm.payment_method_id = p.payment_method_id
        WHERE p.payment_status = "pending"
        ORDER BY p.created_at DESC
        LIMIT 4
    ');
    $pendingQueue = $stmtPending->fetchAll();

} catch (PDOException $e) {
    error_log('Dashboard stats error: ' . $e->getMessage());
    $dbError = 'Unable to fetch real-time hotel metrics.';
}

$pageTitle = 'Dashboard';
require_once __DIR__ . '/../includes/admin_header.php';
?>

<div style="margin-bottom: 24px; display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 12px;">
    <div>
        <h1 style="font-family: 'Playfair Display', serif; font-size: 1.8rem; color: var(--admin-primary); margin-bottom: 6px;">
            Welcome, <?= e($currentAdmin['full_name']) ?>
        </h1>
        <p style="color: var(--muted); font-size: 0.95rem;">
            Heritage Cottage Hotel Management & Financial Overview
        </p>
    </div>
    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
        <a href="operations.php" class="btn-primary btn-sm">Front Desk Operations &rarr;</a>
        <?php if (in_array($currentAdmin['role'] ?? '', ['admin', 'manager'], true)): ?>
            <a href="reports.php" class="btn-secondary btn-sm">Reports & Analytics</a>
        <?php endif; ?>
        <a href="payments.php" class="btn-secondary btn-sm">Payments Ledger</a>
        <a href="bookings.php" class="btn-secondary btn-sm">All Bookings</a>
    </div>
</div>

<!-- Primary Financial & Operational Metrics Grid -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 18px; margin-bottom: 28px;">
    
    <!-- Total Verified Revenue -->
    <div class="card" style="margin: 0; padding: 20px; border-left: 4px solid var(--admin-success);">
        <div style="font-size: 0.8rem; font-weight: 600; color: var(--muted); text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 6px;">
            Verified Revenue
        </div>
        <div style="font-size: 1.8rem; font-weight: 700; color: var(--admin-success); margin-bottom: 4px;">
            <?= format_price($paymentKPIs['total_revenue']) ?>
        </div>
        <div style="font-size: 0.82rem; color: var(--muted);">
            Cleared in hotel accounts
        </div>
    </div>

    <!-- Outstanding Balances -->
    <div class="card" style="margin: 0; padding: 20px; border-left: 4px solid #D97706;">
        <div style="font-size: 0.8rem; font-weight: 600; color: var(--muted); text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 6px;">
            Outstanding Balance
        </div>
        <div style="font-size: 1.8rem; font-weight: 700; color: #D97706; margin-bottom: 4px;">
            <?= format_price($paymentKPIs['total_outstanding']) ?>
        </div>
        <div style="font-size: 0.82rem; color: var(--muted);">
            Across active reservations
        </div>
    </div>

    <!-- Payments Awaiting Verification -->
    <div class="card" style="margin: 0; padding: 20px; border-left: 4px solid <?= $paymentKPIs['pending_verifications'] > 0 ? '#B42318' : 'var(--admin-border)' ?>;">
        <div style="font-size: 0.8rem; font-weight: 600; color: var(--muted); text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 6px;">
            Awaiting Verification
        </div>
        <div style="font-size: 1.8rem; font-weight: 700; color: <?= $paymentKPIs['pending_verifications'] > 0 ? '#B42318' : 'var(--admin-primary)' ?>; margin-bottom: 4px;">
            <?= (int)$paymentKPIs['pending_verifications'] ?>
        </div>
        <div style="font-size: 0.82rem; color: var(--muted);">
            <?php if ($paymentKPIs['pending_verifications'] > 0): ?>
                <a href="payments.php?status=pending" style="color: #B42318; font-weight: 600; text-decoration: none;">
                    Review <?= format_price($paymentKPIs['pending_amount']) ?> &rarr;
                </a>
            <?php else: ?>
                All payments verified
            <?php endif; ?>
        </div>
    </div>

    <!-- Pending Reservations -->
    <div class="card" style="margin: 0; padding: 20px;">
        <div style="font-size: 0.8rem; font-weight: 600; color: var(--muted); text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 6px;">
            Pending Bookings
        </div>
        <div style="font-size: 1.8rem; font-weight: 700; color: var(--admin-primary); margin-bottom: 4px;">
            <?= (int)($bookingStats['pending_bookings'] ?? 0) ?>
        </div>
        <div style="font-size: 0.82rem; color: var(--muted);">
            <?= (int)($bookingStats['confirmed_bookings'] ?? 0) ?> confirmed stay(s)
        </div>
    </div>

</div>

<!-- Module 5: Operational & Room Occupancy Overview -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 14px; margin-bottom: 24px;">
    <div class="card" style="margin:0; padding:16px;">
        <div style="font-size:0.74rem; font-weight:600; color:var(--muted); text-transform:uppercase;">Today's Arrivals</div>
        <div style="font-size:1.5rem; font-weight:700; color:var(--admin-primary); margin-top:4px;"><?= (int)($opKPIs['todays_arrivals'] ?? 0) ?></div>
        <a href="operations.php" style="font-size:0.76rem; color:var(--admin-accent); text-decoration:none;">View arrivals &rarr;</a>
    </div>
    <div class="card" style="margin:0; padding:16px;">
        <div style="font-size:0.74rem; font-weight:600; color:var(--muted); text-transform:uppercase;">Today's Departures</div>
        <div style="font-size:1.5rem; font-weight:700; color:#D97706; margin-top:4px;"><?= (int)($opKPIs['todays_departures'] ?? 0) ?></div>
        <div style="font-size:0.76rem; color:var(--muted);"><?= (int)($opKPIs['checked_in_guests'] ?? 0) ?> in-house total</div>
    </div>
    <div class="card" style="margin:0; padding:16px;">
        <div style="font-size:0.74rem; font-weight:600; color:var(--muted); text-transform:uppercase;">Room Occupancy</div>
        <div style="font-size:1.5rem; font-weight:700; color:#1E40AF; margin-top:4px;"><?= (int)($opKPIs['occupied_rooms'] ?? 0) ?> / <?= (int)($opKPIs['total_rooms'] ?? 0) ?></div>
        <div style="font-size:0.76rem; color:var(--admin-success);"><?= (int)($opKPIs['available_rooms'] ?? 0) ?> available</div>
    </div>
    <div class="card" style="margin:0; padding:16px;">
        <div style="font-size:0.74rem; font-weight:600; color:var(--muted); text-transform:uppercase;">Housekeeping & Maint.</div>
        <div style="font-size:1.5rem; font-weight:700; color:#92400E; margin-top:4px;"><?= (int)($opKPIs['cleaning_rooms'] ?? 0) ?> cleaning</div>
        <div style="font-size:0.76rem; color:var(--muted);"><?= (int)($opKPIs['maintenance_rooms'] ?? 0) ?> in maintenance</div>
    </div>
    <div class="card" style="margin:0; padding:16px;">
        <div style="font-size:0.74rem; font-weight:600; color:var(--muted); text-transform:uppercase;">Upcoming Stays</div>
        <div style="font-size:1.5rem; font-weight:700; color:var(--admin-primary); margin-top:4px;"><?= (int)($opKPIs['upcoming_reservations'] ?? 0) ?></div>
        <div style="font-size:0.76rem; color:var(--muted);">Scheduled after today</div>
    </div>
</div>

<!-- Pending Verification Alert Banner (if any pending) -->
<?php if (!empty($pendingQueue)): ?>
    <div class="card" style="border: 1.5px solid #FCD34D; background: #FFFBEB; margin-bottom: 24px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px; flex-wrap: wrap; gap: 10px;">
            <div>
                <h3 style="font-family: 'Playfair Display', serif; font-size: 1.15rem; color: #92400E; margin: 0;">
                    &#9888; Action Required: <?= count($pendingQueue) ?> Payment(s) Awaiting Bank / M-Pesa Verification
                </h3>
                <p style="font-size: 0.85rem; color: #78350F; margin-top: 2px;">
                    Review submitted transaction references against hotel bank statements before verifying.
                </p>
            </div>
            <a href="payments.php?status=pending" class="btn-primary btn-sm" style="background: #92400E;">Open Verification Queue &rarr;</a>
        </div>

        <div style="overflow-x: auto;">
            <table style="width: 100%; border-collapse: collapse; font-size: 0.88rem; text-align: left;">
                <thead>
                    <tr style="border-bottom: 1.5px solid #FDE68A; color: #78350F;">
                        <th style="padding: 8px 10px;">Booking Ref</th>
                        <th style="padding: 8px 10px;">Guest</th>
                        <th style="padding: 8px 10px;">Amount</th>
                        <th style="padding: 8px 10px;">Channel</th>
                        <th style="padding: 8px 10px;">Transaction Code</th>
                        <th style="padding: 8px 10px; text-align: right;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($pendingQueue as $pq): ?>
                        <tr style="border-bottom: 1px solid #FEF3C7;">
                            <td style="padding: 8px 10px;">
                                <a href="booking-details.php?id=<?= (int)$pq['booking_id'] ?>" style="font-weight: 700; color: #92400E; text-decoration: none;">
                                    <?= e($pq['booking_reference']) ?>
                                </a>
                            </td>
                            <td style="padding: 8px 10px;"><?= e($pq['guest_name']) ?></td>
                            <td style="padding: 8px 10px; font-weight: 700; color: var(--admin-primary);"><?= format_price($pq['amount']) ?></td>
                            <td style="padding: 8px 10px;"><?= e($pq['channel_name'] ?? ucfirst($pq['payment_method'])) ?></td>
                            <td style="padding: 8px 10px;"><code><?= e($pq['transaction_reference'] ?? '—') ?></code></td>
                            <td style="padding: 8px 10px; text-align: right;">
                                <a href="booking-details.php?id=<?= (int)$pq['booking_id'] ?>" class="btn-secondary btn-sm" style="font-size: 0.75rem;">Review &rarr;</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<!-- Real Bookings Preview -->
<div class="card">
    <div class="card-header">
        <div>
            <h2>Latest Reservations & Payments</h2>
            <p style="color: var(--muted); font-size: 0.88rem; margin-top: 4px;">
                Recent guest reservations with real-time payment settlement tracking.
            </p>
        </div>
        <a href="bookings.php" class="btn-secondary btn-sm">View All Bookings &rarr;</a>
    </div>

    <?php if (empty($recentBookings)): ?>
        <p style="color: var(--muted); font-size: 0.92rem; text-align: center; padding: 24px;">
            No guest bookings recorded yet. Once reservations are placed on the website, they will appear here.
        </p>
    <?php else: ?>
        <div style="overflow-x: auto;">
            <table style="width: 100%; border-collapse: collapse; font-size: 0.92rem; text-align: left;">
                <thead>
                    <tr style="border-bottom: 2px solid var(--admin-border); color: var(--muted);">
                        <th style="padding: 10px 12px;">Reference</th>
                        <th style="padding: 10px 12px;">Guest</th>
                        <th style="padding: 10px 12px;">Room</th>
                        <th style="padding: 10px 12px;">Dates</th>
                        <th style="padding: 10px 12px;">Total / Paid</th>
                        <th style="padding: 10px 12px;">Payment Status</th>
                        <th style="padding: 10px 12px;">Booking Status</th>
                        <th style="padding: 10px 12px; text-align: right;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recentBookings as $rb): ?>
                        <?php 
                            $vPaid = (float)$rb['verified_paid'];
                            $tot = (float)$rb['total_amount'];
                            $pStatus = calculate_payment_status($tot, $vPaid, ((int)$rb['pending_payments_count'] > 0));
                        ?>
                        <tr style="border-bottom: 1px solid var(--admin-border); vertical-align: middle;">
                            <td style="padding: 12px; font-weight: 700; color: var(--admin-primary);">
                                <a href="booking-details.php?id=<?= (int)$rb['booking_id'] ?>" style="color: inherit; text-decoration: none;">
                                    <code><?= e($rb['booking_reference']) ?></code>
                                </a>
                            </td>
                            <td style="padding: 12px;">
                                <strong><?= e($rb['guest_name']) ?></strong>
                                <div style="font-size: 0.78rem; color: var(--muted);"><?= e($rb['guest_phone']) ?></div>
                            </td>
                            <td style="padding: 12px;">
                                <?= e($rb['type_name']) ?> (<?= e($rb['room_number'] ?? '—') ?>)
                            </td>
                            <td style="padding: 12px; font-size: 0.85rem;">
                                <?= date('d M', strtotime($rb['check_in'])) ?> &ndash; <?= date('d M Y', strtotime($rb['check_out'])) ?>
                            </td>
                            <td style="padding: 12px;">
                                <div style="font-weight: 700; color: var(--admin-primary);"><?= format_price($tot) ?></div>
                                <div style="font-size: 0.78rem; color: var(--admin-success); font-weight: 600;">Paid: <?= format_price($vPaid) ?></div>
                            </td>
                            <td style="padding: 12px;">
                                <span class="badge-status <?= e($pStatus['badge_class']) ?>">
                                    <?= e($pStatus['label']) ?>
                                </span>
                                <?php if (!empty($pStatus['has_pending'])): ?>
                                    <div style="font-size: 0.7rem; color: #D97706; font-weight: 600; margin-top: 2px;">
                                        Pending verification
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td style="padding: 12px;">
                                <?php if ($rb['booking_status'] === 'confirmed'): ?>
                                    <span class="badge-status badge-active">Confirmed</span>
                                <?php elseif ($rb['booking_status'] === 'pending'): ?>
                                    <span class="badge-status badge-maintenance" style="background:#FEF3C7; color:#92400E;">Pending</span>
                                <?php else: ?>
                                    <span class="badge-status badge-inactive"><?= ucfirst($rb['booking_status']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td style="padding: 12px; text-align: right;">
                                <a href="booking-details.php?id=<?= (int)$rb['booking_id'] ?>" class="btn-primary btn-sm" style="font-size: 0.8rem;">
                                    View & Pay &rarr;
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- Room Categories Overview -->
<div class="card">
    <div class="card-header">
        <h2>Room Types & Suites Inventory</h2>
        <a href="rooms.php" class="btn-secondary btn-sm">Manage Rooms &rarr;</a>
    </div>

    <?php if (empty($recentRoomTypes)): ?>
        <p style="color: var(--muted); padding: 20px; text-align: center;">No room categories configured yet.</p>
    <?php else: ?>
        <div style="overflow-x: auto;">
            <table style="width: 100%; border-collapse: collapse; font-size: 0.92rem; text-align: left;">
                <thead>
                    <tr style="border-bottom: 2px solid var(--admin-border); color: var(--muted);">
                        <th style="padding: 12px 14px;">Room Category</th>
                        <th style="padding: 12px 14px;">Nightly Rate</th>
                        <th style="padding: 12px 14px;">Max Guests</th>
                        <th style="padding: 12px 14px;">Assigned Rooms</th>
                        <th style="padding: 12px 14px;">Photos</th>
                        <th style="padding: 12px 14px;">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recentRoomTypes as $rt): ?>
                        <tr style="border-bottom: 1px solid var(--admin-border);">
                            <td style="padding: 12px 14px; font-weight: 600; color: var(--text);">
                                <?= e($rt['type_name']) ?>
                            </td>
                            <td style="padding: 12px 14px; color: var(--admin-primary); font-weight: 600;">
                                <?= format_price($rt['price_per_night']) ?>
                            </td>
                            <td style="padding: 12px 14px;">
                                <?= (int)$rt['max_guests'] ?> guests
                            </td>
                            <td style="padding: 12px 14px;">
                                <?= (int)$rt['total_physical_rooms'] ?> rooms
                            </td>
                            <td style="padding: 12px 14px;">
                                <?= (int)$rt['total_photos'] ?> photos
                            </td>
                            <td style="padding: 12px 14px;">
                                <?php if ($rt['is_active']): ?>
                                    <span class="badge-status badge-active">Active</span>
                                <?php else: ?>
                                    <span class="badge-status badge-inactive">Inactive</span>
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
