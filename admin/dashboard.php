<?php
/**
 * Administrator Dashboard
 * Heritage Cottage Hotel Management System
 */

$pageTitle = 'Dashboard';
require_once __DIR__ . '/../includes/admin_header.php';

// Fetch quick overview metrics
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

    // Latest 5 Reservations
    $stmt = $pdo->query('
        SELECT b.*, rt.type_name, r.room_number 
        FROM bookings b
        LEFT JOIN booking_rooms br ON br.booking_id = b.booking_id
        LEFT JOIN rooms r ON r.room_id = br.room_id
        LEFT JOIN room_types rt ON rt.room_type_id = r.room_type_id
        ORDER BY b.created_at DESC 
        LIMIT 5
    ');
    $recentBookings = $stmt->fetchAll();

} catch (PDOException $e) {
    error_log('Dashboard stats error: ' . $e->getMessage());
    $dbError = 'Unable to fetch real-time hotel metrics.';
}
?>

<div style="margin-bottom: 24px;">
    <h1 style="font-family: 'Playfair Display', serif; font-size: 1.8rem; color: var(--admin-primary); margin-bottom: 6px;">
        Welcome, <?= e($currentAdmin['full_name']) ?>
    </h1>
    <p style="color: var(--muted); font-size: 0.95rem;">
        Heritage Cottage Hotel Management Overview & Inventory Status
    </p>
</div>

<!-- Metrics Overview Grid -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 20px; margin-bottom: 30px;">
    
    <div class="card" style="margin: 0; padding: 20px;">
        <div style="font-size: 0.85rem; font-weight: 600; color: var(--muted); text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 8px;">
            Room Categories
        </div>
        <div style="font-size: 2rem; font-weight: 700; color: var(--admin-primary); margin-bottom: 6px;">
            <?= (int)($roomTypeStats['total_types'] ?? 0) ?>
        </div>
        <div style="font-size: 0.85rem; color: var(--muted);">
            <strong style="color: var(--admin-success);"><?= (int)($roomTypeStats['active_types'] ?? 0) ?></strong> active categories
        </div>
    </div>

    <div class="card" style="margin: 0; padding: 20px;">
        <div style="font-size: 0.85rem; font-weight: 600; color: var(--muted); text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 8px;">
            Physical Rooms
        </div>
        <div style="font-size: 2rem; font-weight: 700; color: var(--admin-primary); margin-bottom: 6px;">
            <?= (int)($roomStats['total_rooms'] ?? 0) ?>
        </div>
        <div style="font-size: 0.85rem; color: var(--muted);">
            <?= (int)($roomStats['active_rooms'] ?? 0) ?> ready &bull; <?= (int)($roomStats['maintenance_rooms'] ?? 0) ?> maintenance
        </div>
    </div>

    <div class="card" style="margin: 0; padding: 20px;">
        <div style="font-size: 0.85rem; font-weight: 600; color: var(--muted); text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 8px;">
            Pending Bookings
        </div>
        <div style="font-size: 2rem; font-weight: 700; color: #D97706; margin-bottom: 6px;">
            <?= (int)($bookingStats['pending_bookings'] ?? 0) ?>
        </div>
        <div style="font-size: 0.85rem; color: var(--muted);">
            Awaiting hotel verification
        </div>
    </div>

    <div class="card" style="margin: 0; padding: 20px;">
        <div style="font-size: 0.85rem; font-weight: 600; color: var(--muted); text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 8px;">
            Confirmed Bookings
        </div>
        <div style="font-size: 2rem; font-weight: 700; color: var(--admin-success); margin-bottom: 6px;">
            <?= (int)($bookingStats['confirmed_bookings'] ?? 0) ?>
        </div>
        <div style="font-size: 0.85rem; color: var(--muted);">
            Total: <?= (int)($bookingStats['total_bookings'] ?? 0) ?> bookings
        </div>
    </div>

</div>

<!-- Quick Actions & Room Categories Preview -->
<div class="card">
    <div class="card-header">
        <h2>Room Types & Suites Management</h2>
        <a href="rooms.php?action=new" class="btn-primary">+ Add New Room Type</a>
    </div>

    <?php if (empty($recentRoomTypes)): ?>
        <div style="text-align: center; padding: 40px 20px;">
            <p style="font-size: 1.05rem; color: var(--muted); margin-bottom: 16px;">
                No room categories have been configured in the database yet.
            </p>
            <p style="font-size: 0.9rem; color: var(--muted); max-width: 500px; margin: 0 auto 24px;">
                You can add your hotel room types (such as Standard Room, Deluxe Room, Heritage Suite) with custom descriptions, prices, guest capacity, and photographs.
            </p>
            <a href="rooms.php?action=new" class="btn-primary">Create First Room Type</a>
        </div>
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
                        <th style="padding: 12px 14px; text-align: right;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recentRoomTypes as $rt): ?>
                        <tr style="border-bottom: 1px solid var(--admin-border);">
                            <td style="padding: 14px; font-weight: 600; color: var(--text);">
                                <?= e($rt['type_name']) ?>
                            </td>
                            <td style="padding: 14px; color: var(--admin-primary); font-weight: 600;">
                                <?= format_price($rt['price_per_night']) ?>
                            </td>
                            <td style="padding: 14px;">
                                <?= (int)$rt['max_guests'] ?> guests
                            </td>
                            <td style="padding: 14px;">
                                <?= (int)$rt['total_physical_rooms'] ?> rooms
                            </td>
                            <td style="padding: 14px;">
                                <?= (int)$rt['total_photos'] ?> photos
                            </td>
                            <td style="padding: 14px;">
                                <?php if ($rt['is_active']): ?>
                                    <span class="badge-status badge-active">Active</span>
                                <?php else: ?>
                                    <span class="badge-status badge-inactive">Inactive</span>
                                <?php endif; ?>
                            </td>
                            <td style="padding: 14px; text-align: right;">
                                <a href="rooms.php?action=edit&id=<?= (int)$rt['room_type_id'] ?>" class="btn-secondary btn-sm">Edit</a>
                                <a href="room-photos.php?id=<?= (int)$rt['room_type_id'] ?>" class="btn-secondary btn-sm">Photos</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div style="margin-top: 18px; text-align: right;">
            <a href="rooms.php" style="color: var(--admin-primary); font-weight: 600; text-decoration: none; font-size: 0.92rem;">
                View All Room Management &rarr;
            </a>
        </div>
    <?php endif; ?>
</div>

<!-- Real Bookings Preview -->
<div class="card">
    <div class="card-header">
        <h2>Latest Reservations</h2>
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
                        <th style="padding: 10px 12px;">Total</th>
                        <th style="padding: 10px 12px;">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recentBookings as $rb): ?>
                        <tr style="border-bottom: 1px solid var(--admin-border);">
                            <td style="padding: 12px; font-weight: 700; color: var(--admin-primary);">
                                <a href="bookings.php" style="color: inherit; text-decoration: none;">
                                    <?= e($rb['booking_reference']) ?>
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
                            <td style="padding: 12px; font-weight: 700; color: var(--admin-primary);">
                                <?= format_price($rb['total_amount']) ?>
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
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/admin_footer.php'; ?>
