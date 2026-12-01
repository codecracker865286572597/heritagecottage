<?php
/**
 * Guest History & Stay Records
 * Heritage Cottage Hotel Management System
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/operations_functions.php';

require_admin_login(['admin', 'manager', 'receptionist']);

$selectedEmail = trim($_GET['email'] ?? '');
$searchQuery   = trim($_GET['q'] ?? '');

$pageTitle = 'Guest History';
require_once __DIR__ . '/../includes/admin_header.php';
?>

<?php if ($selectedEmail !== ''): ?>
    <?php
        $profile = get_guest_profile($pdo, $selectedEmail);
        $reservations = $profile['reservations'];
        $payments     = $profile['payments'];
        $guestHeader  = $reservations[0] ?? null;
    ?>
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:20px; flex-wrap:wrap; gap:12px;">
        <div>
            <h1 style="font-family:'Playfair Display', serif; font-size:1.8rem; color:var(--admin-primary); margin:0;">
                <?= $guestHeader ? e($guestHeader['guest_name']) : 'Guest Profile' ?>
            </h1>
            <p style="color:var(--muted); font-size:0.9rem; margin-top:4px;">
                <?= e($selectedEmail) ?>
                <?php if ($guestHeader): ?> &bull; <?= e($guestHeader['guest_phone']) ?><?php endif; ?>
            </p>
        </div>
        <a href="guests.php" class="btn-secondary btn-sm">&larr; All Guests</a>
    </div>

    <?php if (!$guestHeader): ?>
        <div class="card"><p style="color:var(--muted); text-align:center; padding:24px;">No reservation records found for this guest.</p></div>
    <?php else: ?>
        <!-- Stay History -->
        <div class="card">
            <div class="card-header">
                <h2>Reservation & Stay History (<?= count($reservations) ?>)</h2>
            </div>
            <div style="overflow-x:auto;">
                <table style="width:100%; border-collapse:collapse; font-size:0.9rem; text-align:left;">
                    <thead>
                        <tr style="border-bottom:2px solid var(--admin-border); color:var(--muted);">
                            <th style="padding:10px 12px;">Reference</th>
                            <th style="padding:10px 12px;">Room</th>
                            <th style="padding:10px 12px;">Dates</th>
                            <th style="padding:10px 12px;">Status</th>
                            <th style="padding:10px 12px;">Total</th>
                            <th style="padding:10px 12px;">Paid</th>
                            <th style="padding:10px 12px;">Balance</th>
                            <th style="padding:10px 12px; text-align:right;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($reservations as $r): ?>
                            <?php $bal = max(0.0, (float)$r['total_amount'] - (float)$r['verified_paid']); ?>
                            <tr style="border-bottom:1px solid var(--admin-border);">
                                <td style="padding:10px 12px;"><code><?= e($r['booking_reference']) ?></code></td>
                                <td style="padding:10px 12px;"><?= e($r['type_name'] ?? '—') ?> (<?= e($r['room_number'] ?? '—') ?>)</td>
                                <td style="padding:10px 12px;"><?= date('d M Y', strtotime($r['check_in'])) ?> &rarr; <?= date('d M Y', strtotime($r['check_out'])) ?></td>
                                <td style="padding:10px 12px;"><?= e(ucfirst(str_replace('_', ' ', $r['booking_status']))) ?></td>
                                <td style="padding:10px 12px; font-weight:600;"><?= format_price($r['total_amount']) ?></td>
                                <td style="padding:10px 12px; color:var(--admin-success);"><?= format_price($r['verified_paid']) ?></td>
                                <td style="padding:10px 12px; color:<?= $bal > 0 ? '#D97706' : 'var(--admin-success)' ?>; font-weight:600;"><?= format_price($bal) ?></td>
                                <td style="padding:10px 12px; text-align:right;">
                                    <a href="booking-details.php?id=<?= (int)$r['booking_id'] ?>" class="btn-secondary btn-sm">View</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Payment History -->
        <div class="card">
            <div class="card-header">
                <h2>Guest Payment History (<?= count($payments) ?>)</h2>
            </div>
            <?php if (empty($payments)): ?>
                <p style="color:var(--muted); text-align:center; padding:20px;">No payment records found for this guest.</p>
            <?php else: ?>
                <div style="overflow-x:auto;">
                    <table style="width:100%; border-collapse:collapse; font-size:0.88rem; text-align:left;">
                        <thead>
                            <tr style="border-bottom:2px solid var(--admin-border); color:var(--muted);">
                                <th style="padding:10px 12px;">Date</th>
                                <th style="padding:10px 12px;">Booking Ref</th>
                                <th style="padding:10px 12px;">Method</th>
                                <th style="padding:10px 12px;">Amount</th>
                                <th style="padding:10px 12px;">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($payments as $p): ?>
                                <tr style="border-bottom:1px solid var(--admin-border);">
                                    <td style="padding:10px 12px;"><?= date('d M Y, H:i', strtotime($p['created_at'])) ?></td>
                                    <td style="padding:10px 12px;"><code><?= e($p['booking_reference']) ?></code></td>
                                    <td style="padding:10px 12px;"><?= e($p['channel_name'] ?? ucfirst(str_replace('_', ' ', $p['payment_method']))) ?></td>
                                    <td style="padding:10px 12px; font-weight:700;"><?= format_price($p['amount']) ?></td>
                                    <td style="padding:10px 12px;"><?= e(ucfirst($p['payment_status'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

<?php else: ?>
    <?php $guests = get_guest_history_list($pdo, $searchQuery); ?>
    <div class="card">
        <div class="card-header" style="flex-wrap:wrap; gap:12px;">
            <div>
                <h2>Guest History Directory</h2>
                <p style="color:var(--muted); font-size:0.9rem; margin-top:4px;">
                    Aggregated stay, payment, and balance history derived from existing reservation records.
                </p>
            </div>
            <form action="guests.php" method="GET" style="display:flex; gap:6px;">
                <input type="text" name="q" value="<?= e($searchQuery) ?>" placeholder="Search name, email, phone..." style="padding:7px 10px; border:1.5px solid rgba(0,0,0,0.15); border-radius:6px; font-size:0.86rem;">
                <button type="submit" class="btn-secondary btn-sm">Search</button>
                <?php if ($searchQuery !== ''): ?>
                    <a href="guests.php" class="btn-secondary btn-sm">Clear</a>
                <?php endif; ?>
            </form>
        </div>

        <?php if (empty($guests)): ?>
            <p style="color:var(--muted); text-align:center; padding:30px;">No guest records found.</p>
        <?php else: ?>
            <div style="overflow-x:auto;">
                <table style="width:100%; border-collapse:collapse; font-size:0.9rem; text-align:left;">
                    <thead>
                        <tr style="border-bottom:2px solid var(--admin-border); color:var(--muted);">
                            <th style="padding:10px 12px;">Guest Name</th>
                            <th style="padding:10px 12px;">Contact</th>
                            <th style="padding:10px 12px;">Reservations</th>
                            <th style="padding:10px 12px;">Total Billed</th>
                            <th style="padding:10px 12px;">Verified Paid</th>
                            <th style="padding:10px 12px;">Balance</th>
                            <th style="padding:10px 12px; text-align:right;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($guests as $g): ?>
                            <?php $bal = max(0.0, (float)$g['total_billed'] - (float)$g['total_paid']); ?>
                            <tr style="border-bottom:1px solid var(--admin-border);">
                                <td style="padding:10px 12px; font-weight:600;"><?= e($g['guest_name']) ?></td>
                                <td style="padding:10px 12px; font-size:0.84rem;">
                                    <?= e($g['guest_email']) ?><br>
                                    <span style="color:var(--muted);"><?= e($g['guest_phone']) ?></span>
                                </td>
                                <td style="padding:10px 12px;">
                                    <strong><?= (int)$g['total_bookings'] ?></strong> total
                                    <div style="font-size:0.75rem; color:var(--muted);">
                                        <?= (int)$g['completed_stays'] ?> completed &bull; <?= (int)$g['active_stays'] ?> in-house
                                    </div>
                                </td>
                                <td style="padding:10px 12px; font-weight:600;"><?= format_price($g['total_billed']) ?></td>
                                <td style="padding:10px 12px; color:var(--admin-success); font-weight:600;"><?= format_price($g['total_paid']) ?></td>
                                <td style="padding:10px 12px; color:<?= $bal > 0 ? '#D97706' : 'var(--admin-success)' ?>; font-weight:600;"><?= format_price($bal) ?></td>
                                <td style="padding:10px 12px; text-align:right;">
                                    <a href="guests.php?email=<?= urlencode($g['guest_email']) ?>" class="btn-primary btn-sm">View History &rarr;</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/admin_footer.php'; ?>
