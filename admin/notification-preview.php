<?php
/**
 * Administrator Email Notification Preview
 * Heritage Cottage Hotel Management System
 *
 * Allows authenticated staff to inspect the exact HTML content and delivery metadata
 * of a logged notification.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

require_admin_login();

$notificationId = (int)($_GET['id'] ?? 0);
if ($notificationId <= 0) {
    set_flash('error', 'Invalid notification ID.');
    header('Location: bookings.php');
    exit;
}

$stmt = $pdo->prepare('
    SELECT n.*, b.booking_reference
    FROM notification_logs n
    JOIN bookings b ON b.booking_id = n.booking_id
    WHERE n.notification_id = :id
    LIMIT 1
');
$stmt->execute([':id' => $notificationId]);
$notif = $stmt->fetch();

if (!$notif) {
    set_flash('error', 'Notification record not found.');
    header('Location: bookings.php');
    exit;
}

$pageTitle = 'Email Preview — ' . $notif['booking_reference'];
require_once __DIR__ . '/../includes/admin_header.php';
?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px; flex-wrap: wrap; gap: 12px;">
    <div>
        <h1 style="font-family: 'Playfair Display', serif; font-size: 1.6rem; color: var(--admin-primary); margin: 0;">
            Email Notification Preview
        </h1>
        <p style="color: var(--muted); font-size: 0.9rem; margin-top: 4px;">
            Booking Reference: <strong><?= e($notif['booking_reference']) ?></strong>
        </p>
    </div>
    <div>
        <a href="booking-details.php?id=<?= (int)$notif['booking_id'] ?>#notifications" class="btn-secondary btn-sm">&larr; Back to Booking</a>
    </div>
</div>

<div class="card" style="padding: 18px 24px; margin-bottom: 18px;">
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 14px; font-size: 0.88rem;">
        <div>
            <div style="color: var(--muted); font-size: 0.75rem; text-transform: uppercase; font-weight: 600;">Recipient</div>
            <div style="font-weight: 600; margin-top: 2px;"><?= e($notif['recipient_name']) ?> &lt;<?= e($notif['recipient_email']) ?>&gt;</div>
        </div>
        <div>
            <div style="color: var(--muted); font-size: 0.75rem; text-transform: uppercase; font-weight: 600;">Subject</div>
            <div style="font-weight: 600; margin-top: 2px;"><?= e($notif['subject']) ?></div>
        </div>
        <div>
            <div style="color: var(--muted); font-size: 0.75rem; text-transform: uppercase; font-weight: 600;">Status</div>
            <div style="margin-top: 4px;">
                <?php if ($notif['status'] === 'sent'): ?>
                    <span class="badge-status badge-active">Sent</span>
                <?php elseif ($notif['status'] === 'logged_offline'): ?>
                    <span class="badge-status badge-maintenance">Logged Offline</span>
                <?php else: ?>
                    <span class="badge-status badge-inactive">Failed</span>
                <?php endif; ?>
            </div>
        </div>
        <div>
            <div style="color: var(--muted); font-size: 0.75rem; text-transform: uppercase; font-weight: 600;">Timestamps</div>
            <div style="margin-top: 2px;">
                Logged: <?= date('d M Y, H:i', strtotime($notif['sent_at'])) ?>
                <?php if (!empty($notif['delivered_at'])): ?>
                    <br><span style="color: var(--admin-success);">Delivered: <?= date('d M Y, H:i', strtotime($notif['delivered_at'])) ?></span>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php if (!empty($notif['error_message'])): ?>
        <div style="margin-top: 12px; padding: 10px 14px; background: #FEF3C7; border-radius: 6px; font-size: 0.84rem; color: #92400E;">
            <strong>Delivery Note:</strong> <?= e($notif['error_message']) ?>
        </div>
    <?php endif; ?>
</div>

<div class="card" style="padding: 0; overflow: hidden;">
    <iframe
        title="Email HTML Preview"
        sandbox=""
        srcdoc="<?= htmlspecialchars($notif['body_html'], ENT_QUOTES, 'UTF-8') ?>"
        style="width: 100%; min-height: 680px; border: none; display: block; background: #F5F2EA;"
    ></iframe>
</div>

<?php require_once __DIR__ . '/../includes/admin_footer.php'; ?>
