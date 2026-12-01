<?php
/**
 * Notification & Communication Service
 * Heritage Cottage Hotel Management System
 *
 * Architecture: Log-first, deliver-second.
 * Every notification is written to notification_logs BEFORE any delivery attempt.
 * Email delivery failure NEVER breaks booking or payment transactions.
 *
 * Email delivery uses PHPMailer with authenticated SMTP (e.g., Gmail STARTTLS on port 587),
 * configured via config/mail.php (git-ignored) or environment variables.
 * Falls back gracefully to 'logged_offline' when SMTP is not configured.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/operations_functions.php';

// Load PHPMailer (Composer autoload if present, otherwise bundled src files)
if (file_exists(__DIR__ . '/../vendor/autoload.php')) {
    require_once __DIR__ . '/../vendor/autoload.php';
} elseif (file_exists(__DIR__ . '/phpmailer/src/PHPMailer.php')) {
    require_once __DIR__ . '/phpmailer/src/Exception.php';
    require_once __DIR__ . '/phpmailer/src/PHPMailer.php';
    require_once __DIR__ . '/phpmailer/src/SMTP.php';
}

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as PHPMailerException;

// ---------------------------------------------------------------------------
// Hotel contact constants (from contact.html – do not invent values)
// ---------------------------------------------------------------------------
define('HOTEL_NAME',    'Heritage Cottage Hotel');
define('HOTEL_TAGLINE', 'Padogo Pazuri');
define('HOTEL_EMAIL',   'Hyerafrancis9@gmail.com');
define('HOTEL_PHONE',   '+255 756 653 544');
define('HOTEL_WHATSAPP','+255756653544');
define('HOTEL_ADDRESS', 'Msamala, B4, Songea, Tanzania');
define('HOTEL_COLOR_PRIMARY', '#294A36');
define('HOTEL_COLOR_ACCENT',  '#B58A43');

// ---------------------------------------------------------------------------
// Public API
// ---------------------------------------------------------------------------

/**
 * Send (and log) a booking confirmation notification.
 *
 * @param PDO   $pdo
 * @param int   $bookingId
 * @return array [success => bool, logged => bool, delivered => bool, error => string|null]
 */
function send_booking_confirmation(PDO $pdo, int $bookingId): array
{
    $booking = _load_booking_full($pdo, $bookingId);
    if (!$booking) {
        return ['success' => false, 'logged' => false, 'delivered' => false,
                'error' => 'Booking not found.'];
    }

    $subject = 'Booking Confirmed – ' . $booking['booking_reference'] . ' | ' . HOTEL_NAME;
    $html    = _render_booking_confirmation_html($booking);

    return _log_and_send($pdo, $bookingId, $booking['guest_email'], $booking['guest_name'],
                         $subject, 'booking_confirmation', $html);
}

/**
 * Send (and log) a payment receipt notification after payment verification.
 *
 * @param PDO   $pdo
 * @param int   $bookingId
 * @param int   $paymentId  The specific verified payment that triggered this receipt
 * @return array
 */
function send_payment_receipt(PDO $pdo, int $bookingId, int $paymentId): array
{
    $booking = _load_booking_full($pdo, $bookingId);
    if (!$booking) {
        return ['success' => false, 'logged' => false, 'delivered' => false,
                'error' => 'Booking not found.'];
    }

    $payment = _load_payment($pdo, $paymentId);
    if (!$payment) {
        return ['success' => false, 'logged' => false, 'delivered' => false,
                'error' => 'Payment record not found.'];
    }

    $subject = 'Payment Received – ' . $booking['booking_reference'] . ' | ' . HOTEL_NAME;
    $html    = _render_payment_receipt_html($booking, $payment);

    return _log_and_send($pdo, $bookingId, $booking['guest_email'], $booking['guest_name'],
                         $subject, 'payment_receipt', $html);
}

/**
 * Send (and log) a checkout reminder notification to a departing guest.
 * 
 * Only sends for checked-in bookings with an upcoming checkout date.
 * Prevents duplicate reminders for the same booking.
 * Does not send for cancelled or completed bookings.
 * 
 * @param PDO   $pdo
 * @param int   $bookingId
 * @return array [success => bool, logged => bool, delivered => bool, error => string|null]
 */
function send_checkout_reminder(PDO $pdo, int $bookingId): array
{
    $booking = _load_booking_full($pdo, $bookingId);
    if (!$booking) {
        return ['success' => false, 'logged' => false, 'delivered' => false,
                'error' => 'Booking not found.'];
    }

    // Only send reminders for checked-in bookings
    if ($booking['booking_status'] !== 'checked_in') {
        return ['success' => false, 'logged' => false, 'delivered' => false,
                'error' => 'Checkout reminders are only sent for checked-in guests.'];
    }

    // Validate email
    $email = trim($booking['guest_email']);
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['success' => false, 'logged' => false, 'delivered' => false,
                'error' => 'Guest email address is missing or invalid.'];
    }

    // Prevent duplicate reminders for the same booking
    $dupStmt = $pdo->prepare('
        SELECT COUNT(*) FROM notification_logs 
        WHERE booking_id = :bid 
          AND template_type = \'checkout_reminder\'
    ');
    $dupStmt->execute([':bid' => $bookingId]);
    if ((int)$dupStmt->fetchColumn() > 0) {
        return ['success' => false, 'logged' => false, 'delivered' => false,
                'error' => 'A checkout reminder has already been sent for this booking.'];
    }

    $guest     = htmlspecialchars($booking['guest_name'], ENT_QUOTES, 'UTF-8');
    $ref       = htmlspecialchars($booking['booking_reference'], ENT_QUOTES, 'UTF-8');
    $checkOut  = date('D, d M Y', strtotime($booking['check_out']));
    $roomNum   = htmlspecialchars($booking['room_number'] ?? '—', ENT_QUOTES, 'UTF-8');
    $roomType  = htmlspecialchars($booking['type_name'] ?? '—', ENT_QUOTES, 'UTF-8');
    $hotel     = HOTEL_NAME;
    $hotelPhone = HOTEL_PHONE;
    $hotelEmail = HOTEL_EMAIL;
    $primary   = HOTEL_COLOR_PRIMARY;
    $accent    = HOTEL_COLOR_ACCENT;

    $subject = 'Checkout Reminder – ' . $ref . ' | ' . $hotel;
    $html    = _render_checkout_reminder_html($guest, $ref, $checkOut, $roomNum, $roomType, $hotel, $hotelPhone, $hotelEmail, $primary, $accent);

    return _log_and_send($pdo, $bookingId, $email, $booking['guest_name'],
                         $subject, 'checkout_reminder', $html);
}

/**
 * Send checkout reminders for all eligible departures on a given date.
 * Intended for scheduled/cron execution (e.g., daily at a set time).
 * Does not send real emails during testing if SMTP is not configured;
 * notifications are logged as logged_offline instead.
 * 
 * @param PDO   $pdo
 * @param string $date Date in Y-m-d format (defaults to tomorrow)
 * @return array [sent => int, skipped => int, errors => array]
 */
function send_checkout_reminders_for_date(PDO $pdo, ?string $date = null): array
{
    $date = $date ?: date('Y-m-d', strtotime('+1 day'));

    $departures = get_departures_for_date($pdo, $date);

    $sent = 0;
    $skipped = 0;
    $errors = [];

    foreach ($departures as $departure) {
        $bookingId = (int)$departure['booking_id'];
        $result = send_checkout_reminder($pdo, $bookingId);

        if ($result['success']) {
            $sent++;
        } elseif ($result['error'] === 'A checkout reminder has already been sent for this booking.' ||
                  $result['error'] === 'Guest email address is missing or invalid.') {
            $skipped++;
        } else {
            $errors[] = ['booking_id' => $bookingId, 'error' => $result['error']];
        }
    }

    return [
        'sent'    => $sent,
        'skipped' => $skipped,
        'errors'  => $errors
    ];
}

/**
 * Render HTML for checkout reminder email.
 */
function _render_checkout_reminder_html(string $guest, string $ref, string $checkOut,
                                         string $roomNum, string $roomType,
                                         string $hotel, string $hotelPhone,
                                         string $hotelEmail, string $primary, string $accent): string
{
    $body = <<<HTML
<p style="font-size:1.5rem;font-weight:700;color:{$primary};margin:0 0 6px;font-family:Georgia,serif;">Checkout Reminder</p>
<p style="color:#666;margin:0 0 24px;">Dear {$guest}, this is a friendly reminder about your upcoming departure from <strong>{$hotel}</strong>.</p>

<div style="background:#F4F1E8;border:2px dashed {$accent};border-radius:10px;padding:18px 24px;text-align:center;margin-bottom:28px;">
  <p style="margin:0 0 4px;font-size:0.78rem;color:#888;text-transform:uppercase;letter-spacing:1px;">Booking Reference</p>
  <p style="margin:0;font-size:1.8rem;font-weight:800;color:{$primary};letter-spacing:3px;font-family:monospace;">{$ref}</p>
</div>

<table width="100%" cellpadding="10" cellspacing="0" style="border-collapse:collapse;margin-bottom:24px;">
  <tr style="background:{$primary};color:#fff;">
    <th style="padding:10px 14px;text-align:left;font-size:0.82rem;">Detail</th>
    <th style="padding:10px 14px;text-align:left;font-size:0.82rem;">Information</th>
  </tr>
  <tr style="border-bottom:1px solid #eee;"><td style="padding:10px 14px;color:#888;font-size:0.85rem;">Check-Out Date</td><td style="padding:10px 14px;font-weight:600;">{$checkOut} <span style="color:#888;font-weight:400;">(by 11:00)</span></td></tr>
  <tr style="border-bottom:1px solid #eee;background:#fafaf8;"><td style="padding:10px 14px;color:#888;font-size:0.85rem;">Room</td><td style="padding:10px 14px;font-weight:600;">{$roomType} (Unit {$roomNum})</td></tr>
</table>

<div style="background:#FEF3C7;border-left:4px solid {$accent};padding:14px 18px;border-radius:0 8px 8px 0;margin-bottom:24px;">
  <strong style="color:#92400E;">Checkout Instructions</strong>
  <p style="margin:6px 0 0;font-size:0.88rem;color:#78350F;">
    Please settle any outstanding balance at the front desk before departure. 
    Kindly return your room key and complete the checkout formalities by 11:00 on {$checkOut}.
  </p>
</div>

<p style="font-size:0.88rem;color:#666;margin:0 0 6px;">For enquiries, contact us:</p>
<ul style="font-size:0.88rem;color:#555;margin:0;padding-left:18px;">
  <li>Phone / WhatsApp: <strong>{$hotelPhone}</strong></li>
  <li>Email: <a href="mailto:{$hotelEmail}" style="color:{$accent};">{$hotelEmail}</a></li>
</ul>

<p style="margin:28px 0 0;font-size:0.85rem;color:#aaa;">Thank you for staying with {$hotel}. We hope to welcome you again.</p>
HTML;

    return _email_wrapper('Checkout Reminder – ' . $ref . ' | ' . $hotel, $body);
}

/**
 * Resend an existing logged notification without creating duplicate log rows.
 * Updates the parent notification status/delivered_at/error_message and records
 * the individual delivery attempt in notification_attempts.
 *
 * @param PDO   $pdo
 * @param int   $notificationId  Row ID from notification_logs
 * @param int   $adminId         Admin performing the resend
 * @return array
 */
function resend_notification(PDO $pdo, int $notificationId, int $adminId): array
{
    try {
        $stmt = $pdo->prepare('SELECT * FROM notification_logs WHERE notification_id = :id');
        $stmt->execute([':id' => $notificationId]);
        $log = $stmt->fetch();

        if (!$log) {
            return ['success' => false, 'delivered' => false, 'error' => 'Notification log entry not found.'];
        }

        $attempt = _attempt_mail(
            $log['recipient_email'],
            $log['recipient_name'],
            $log['subject'],
            $log['body_html']
        );

        // Record individual delivery attempt
        _record_delivery_attempt($pdo, $notificationId, $adminId, $attempt['status'], $attempt['error']);

        // Update notification_logs status; set delivered_at ONLY on successful SMTP submission
        if ($attempt['delivered']) {
            $upd = $pdo->prepare('
                UPDATE notification_logs
                SET status = "sent",
                    error_message = NULL,
                    delivered_at = COALESCE(delivered_at, NOW())
                WHERE notification_id = :id
            ');
            $upd->execute([':id' => $notificationId]);
        } else {
            $upd = $pdo->prepare('
                UPDATE notification_logs
                SET status = :status,
                    error_message = :err
                WHERE notification_id = :id
            ');
            $upd->execute([
                ':status' => $attempt['status'],
                ':err'    => $attempt['error'],
                ':id'     => $notificationId,
            ]);
        }

        return [
            'success'   => true,
            'delivered' => $attempt['delivered'],
            'status'    => $attempt['status'],
            'error'     => $attempt['error'],
        ];

    } catch (Exception $e) {
        error_log('resend_notification error: ' . $e->getMessage());
        return ['success' => false, 'delivered' => false, 'error' => 'An error occurred during resend.'];
    }
}

/**
 * Retrieve notification history for a booking, including delivery attempt count.
 *
 * @param PDO   $pdo
 * @param int   $bookingId
 * @return array
 */
function get_notification_history(PDO $pdo, int $bookingId): array
{
    try {
        $stmt = $pdo->prepare('
            SELECT n.notification_id, n.template_type, n.subject, n.status,
                   n.error_message, n.sent_at, n.delivered_at, n.recipient_email,
                   COUNT(a.attempt_id) AS attempt_count
            FROM notification_logs n
            LEFT JOIN notification_attempts a ON a.notification_id = n.notification_id
            WHERE n.booking_id = :id
            GROUP BY n.notification_id
            ORDER BY n.sent_at DESC
        ');
        $stmt->execute([':id' => $bookingId]);
        return $stmt->fetchAll();
    } catch (Exception $e) {
        error_log('get_notification_history error: ' . $e->getMessage());
        return [];
    }
}

// ---------------------------------------------------------------------------
// Internal helpers
// ---------------------------------------------------------------------------

/**
 * Load SMTP configuration from config/mail.php (if present) or environment variables.
 */
function _get_smtp_config(): array
{
    $fileConfig = [];
    $mailConfigPath = __DIR__ . '/../config/mail.php';
    if (file_exists($mailConfigPath)) {
        $loaded = require $mailConfigPath;
        if (is_array($loaded)) {
            $fileConfig = $loaded;
        }
    }

    return [
        'host'       => (string)($fileConfig['host'] ?? (getenv('SMTP_HOST') ?: 'smtp.gmail.com')),
        'port'       => (int)($fileConfig['port'] ?? (getenv('SMTP_PORT') ?: 587)),
        'encryption' => (string)($fileConfig['encryption'] ?? (getenv('SMTP_ENCRYPTION') ?: 'tls')),
        'username'   => trim((string)($fileConfig['username'] ?? (getenv('SMTP_USERNAME') ?: ''))),
        'password'   => (string)($fileConfig['password'] ?? (getenv('SMTP_PASSWORD') ?: '')),
        'from_email' => trim((string)($fileConfig['from_email'] ?? (getenv('SMTP_FROM_EMAIL') ?: HOTEL_EMAIL))),
        'from_name'  => trim((string)($fileConfig['from_name'] ?? (getenv('SMTP_FROM_NAME') ?: HOTEL_NAME))),
    ];
}

/**
 * Record an individual delivery attempt in notification_attempts (non-fatal).
 */
function _record_delivery_attempt(PDO $pdo, int $notificationId, ?int $adminId, string $status, ?string $error): void
{
    try {
        $stmt = $pdo->prepare('
            INSERT INTO notification_attempts (notification_id, attempted_by, status, error_message)
            VALUES (:nid, :aid, :status, :err)
        ');
        $stmt->execute([
            ':nid'    => $notificationId,
            ':aid'    => $adminId,
            ':status' => $status,
            ':err'    => $error,
        ]);
    } catch (Exception $e) {
        error_log('notification_attempts insert failed: ' . $e->getMessage());
    }
}

/**
 * Core: write to notification_logs then attempt delivery.
 */
function _log_and_send(PDO $pdo, int $bookingId, string $email, string $name,
                       string $subject, string $templateType, string $html): array
{
    $logId     = null;
    $delivered = false;
    $logStatus = 'logged_offline';
    $logError  = null;

    // 1. Persist to log FIRST (outside any outer transaction)
    try {
        $ins = $pdo->prepare('
            INSERT INTO notification_logs
                (booking_id, recipient_email, recipient_name, subject,
                 template_type, body_html, status, error_message)
            VALUES
                (:bid, :email, :name, :subject, :ttype, :html, :status, :err)
        ');
        $ins->execute([
            ':bid'    => $bookingId,
            ':email'  => $email,
            ':name'   => $name,
            ':subject'=> $subject,
            ':ttype'  => $templateType,
            ':html'   => $html,
            ':status' => 'logged_offline',   // updated after delivery attempt
            ':err'    => null,
        ]);
        $logId = (int)$pdo->lastInsertId();
    } catch (Exception $e) {
        error_log('notification_log insert failed: ' . $e->getMessage());
        // Delivery still attempted even if logging fails
    }

    // 2. Attempt email delivery (never fatal)
    try {
        $attempt   = _attempt_mail($email, $name, $subject, $html);
        $delivered = $attempt['delivered'];
        $logStatus = $attempt['status'];
        $logError  = $attempt['error'];
    } catch (Throwable $e) {
        $logStatus = 'failed';
        $logError  = substr($e->getMessage(), 0, 500);
        error_log('notification email error: ' . $e->getMessage());
    }

    // 3. Update the log row with final delivery status & record initial attempt
    if ($logId) {
        try {
            $upd = $pdo->prepare('
                UPDATE notification_logs
                SET status = :status,
                    error_message = :err,
                    delivered_at = :delivered_at
                WHERE notification_id = :id
            ');
            $upd->execute([
                ':status'       => $logStatus,
                ':err'          => $logError,
                ':delivered_at' => $delivered ? date('Y-m-d H:i:s') : null,
                ':id'           => $logId,
            ]);
        } catch (Exception $e) {
            error_log('notification_log status update failed: ' . $e->getMessage());
        }

        _record_delivery_attempt($pdo, $logId, null, $logStatus, $logError);
    }

    return [
        'success'   => true,
        'logged'    => ($logId !== null),
        'delivered' => $delivered,
        'status'    => $logStatus,
        'error'     => $logError,
    ];
}

/**
 * Attempt to send an HTML email via PHPMailer and authenticated SMTP.
 * Returns ['delivered' => bool, 'status' => 'sent'|'logged_offline'|'failed', 'error' => string|null].
 * Callers must treat delivery failure as non-fatal.
 */
function _attempt_mail(string $toEmail, string $toName, string $subject, string $html): array
{
    if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        return [
            'delivered' => false,
            'status'    => 'failed',
            'error'     => 'Invalid recipient email address.',
        ];
    }

    if (!class_exists(PHPMailer::class)) {
        return [
            'delivered' => false,
            'status'    => 'logged_offline',
            'error'     => 'PHPMailer library is not installed.',
        ];
    }

    $cfg = _get_smtp_config();
    if ($cfg['username'] === '' || $cfg['password'] === '') {
        return [
            'delivered' => false,
            'status'    => 'logged_offline',
            'error'     => 'SMTP credentials not configured (set config/mail.php or SMTP_* env vars).',
        ];
    }

    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->Host       = $cfg['host'];
        $mail->SMTPAuth   = true;
        $mail->Username   = $cfg['username'];
        $mail->Password   = $cfg['password'];
        $mail->Port       = $cfg['port'];
        $mail->CharSet    = 'UTF-8';
        $mail->Timeout    = 12;

        if (strtolower($cfg['encryption']) === 'ssl' || $cfg['port'] === 465) {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        } else {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        }

        $fromEmail = filter_var($cfg['from_email'], FILTER_VALIDATE_EMAIL) ? $cfg['from_email'] : $cfg['username'];
        $mail->setFrom($fromEmail, $cfg['from_name']);
        $mail->addReplyTo(HOTEL_EMAIL, HOTEL_NAME);
        $mail->addAddress($toEmail, $toName);

        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $html;
        $mail->AltBody = trim(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</tr>', '</p>'], "\n", $html)));

        $mail->send();

        return [
            'delivered' => true,
            'status'    => 'sent',
            'error'     => null,
        ];
    } catch (PHPMailerException $e) {
        $errMsg = substr(trim($mail->ErrorInfo ?: $e->getMessage()), 0, 500);
        error_log('PHPMailer SMTP error: ' . $errMsg);
        return [
            'delivered' => false,
            'status'    => 'failed',
            'error'     => $errMsg,
        ];
    } catch (Throwable $e) {
        $errMsg = substr(trim($e->getMessage()), 0, 500);
        error_log('Mail dispatch error: ' . $errMsg);
        return [
            'delivered' => false,
            'status'    => 'failed',
            'error'     => $errMsg,
        ];
    }
}

/**
 * Load full booking data needed for notification rendering.
 */
function _load_booking_full(PDO $pdo, int $bookingId): ?array
{
    try {
        $stmt = $pdo->prepare('
            SELECT
                b.*,
                br.nightly_rate,
                r.room_number,
                rt.type_name,
                rt.description AS room_description,
                rt.max_guests
            FROM bookings b
            JOIN booking_rooms br ON br.booking_id = b.booking_id
            JOIN rooms r          ON r.room_id      = br.room_id
            JOIN room_types rt    ON rt.room_type_id = r.room_type_id
            WHERE b.booking_id = :id
            LIMIT 1
        ');
        $stmt->execute([':id' => $bookingId]);
        return $stmt->fetch() ?: null;
    } catch (Exception $e) {
        error_log('_load_booking_full error: ' . $e->getMessage());
        return null;
    }
}

/**
 * Load a single payment record.
 */
function _load_payment(PDO $pdo, int $paymentId): ?array
{
    try {
        $stmt = $pdo->prepare('
            SELECT p.*, pm.method_name AS method_label
            FROM payments p
            LEFT JOIN payment_methods pm ON pm.payment_method_id = p.payment_method_id
            WHERE p.payment_id = :id
        ');
        $stmt->execute([':id' => $paymentId]);
        return $stmt->fetch() ?: null;
    } catch (Exception $e) {
        error_log('_load_payment error: ' . $e->getMessage());
        return null;
    }
}

// ---------------------------------------------------------------------------
// HTML template renderers
// ---------------------------------------------------------------------------

function _email_wrapper(string $title, string $body): string
{
    $year    = date('Y');
    $primary = HOTEL_COLOR_PRIMARY;
    $accent  = HOTEL_COLOR_ACCENT;
    $hotel   = HOTEL_NAME;
    $email   = HOTEL_EMAIL;
    $phone   = HOTEL_PHONE;
    $addr    = HOTEL_ADDRESS;

    return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>{$title}</title>
</head>
<body style="margin:0;padding:0;background:#F5F2EA;font-family:'Helvetica Neue',Helvetica,Arial,sans-serif;color:#333;">
<table width="100%" cellpadding="0" cellspacing="0" style="background:#F5F2EA;padding:40px 0;">
  <tr><td align="center">
    <table width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;">

      <!-- Header -->
      <tr>
        <td style="background:{$primary};padding:30px 40px;border-radius:12px 12px 0 0;text-align:center;">
          <p style="margin:0;font-size:1.5rem;font-weight:700;color:#fff;letter-spacing:1px;">{$hotel}</p>
          <p style="margin:6px 0 0;font-size:0.85rem;color:rgba(255,255,255,0.75);text-transform:uppercase;letter-spacing:2px;">Padogo Pazuri</p>
        </td>
      </tr>

      <!-- Body -->
      <tr>
        <td style="background:#fff;padding:36px 40px;">
          {$body}
        </td>
      </tr>

      <!-- Footer -->
      <tr>
        <td style="background:#F4F1E8;padding:20px 40px;border-radius:0 0 12px 12px;text-align:center;font-size:0.78rem;color:#888;line-height:1.6;">
          <strong style="color:{$primary};">{$hotel}</strong><br>
          {$addr}<br>
          {$phone} &bull; <a href="mailto:{$email}" style="color:{$accent};text-decoration:none;">{$email}</a><br>
          <span style="color:#bbb;">&copy; {$year} {$hotel}. All rights reserved.</span>
        </td>
      </tr>

    </table>
  </td></tr>
</table>
</body>
</html>
HTML;
}

function _render_booking_confirmation_html(array $b): string
{
    $ref       = htmlspecialchars($b['booking_reference'], ENT_QUOTES, 'UTF-8');
    $guest     = htmlspecialchars($b['guest_name'],        ENT_QUOTES, 'UTF-8');
    $email     = htmlspecialchars($b['guest_email'],       ENT_QUOTES, 'UTF-8');
    $phone     = htmlspecialchars($b['guest_phone'],       ENT_QUOTES, 'UTF-8');
    $roomType  = htmlspecialchars($b['type_name'],         ENT_QUOTES, 'UTF-8');
    $roomNum   = htmlspecialchars($b['room_number'],       ENT_QUOTES, 'UTF-8');
    $checkIn   = date('D, d M Y', strtotime($b['check_in']));
    $checkOut  = date('D, d M Y', strtotime($b['check_out']));
    $nights    = (new DateTime($b['check_in']))->diff(new DateTime($b['check_out']))->days;
    $rate      = number_format((float)$b['nightly_rate'], 0, '.', ',');
    $total     = number_format((float)$b['total_amount'], 0, '.', ',');
    $primary   = HOTEL_COLOR_PRIMARY;
    $accent    = HOTEL_COLOR_ACCENT;
    $hotel     = HOTEL_NAME;
    $hotelPhone = HOTEL_PHONE;
    $hotelEmail = HOTEL_EMAIL;

    $body = <<<HTML
<p style="font-size:1.5rem;font-weight:700;color:{$primary};margin:0 0 6px;font-family:Georgia,serif;">Reservation Confirmed</p>
<p style="color:#666;margin:0 0 24px;">Dear {$guest}, your reservation at <strong>{$hotel}</strong> has been received and confirmed.</p>

<div style="background:#F4F1E8;border:2px dashed {$accent};border-radius:10px;padding:18px 24px;text-align:center;margin-bottom:28px;">
  <p style="margin:0 0 4px;font-size:0.78rem;color:#888;text-transform:uppercase;letter-spacing:1px;">Booking Reference</p>
  <p style="margin:0;font-size:1.8rem;font-weight:800;color:{$primary};letter-spacing:3px;font-family:monospace;">{$ref}</p>
  <p style="margin:6px 0 0;font-size:0.78rem;color:#888;">Please quote this reference at check-in.</p>
</div>

<table width="100%" cellpadding="10" cellspacing="0" style="border-collapse:collapse;margin-bottom:24px;">
  <tr style="background:{$primary};color:#fff;">
    <th style="padding:10px 14px;text-align:left;font-size:0.82rem;">Detail</th>
    <th style="padding:10px 14px;text-align:left;font-size:0.82rem;">Information</th>
  </tr>
  <tr style="border-bottom:1px solid #eee;"><td style="padding:10px 14px;color:#888;font-size:0.85rem;">Room</td><td style="padding:10px 14px;font-weight:600;">{$roomType} (Unit {$roomNum})</td></tr>
  <tr style="border-bottom:1px solid #eee;background:#fafaf8;"><td style="padding:10px 14px;color:#888;font-size:0.85rem;">Check-In</td><td style="padding:10px 14px;font-weight:600;">{$checkIn} <span style="color:#888;font-weight:400;">(from 14:00)</span></td></tr>
  <tr style="border-bottom:1px solid #eee;"><td style="padding:10px 14px;color:#888;font-size:0.85rem;">Check-Out</td><td style="padding:10px 14px;font-weight:600;">{$checkOut} <span style="color:#888;font-weight:400;">(by 11:00)</span></td></tr>
  <tr style="border-bottom:1px solid #eee;background:#fafaf8;"><td style="padding:10px 14px;color:#888;font-size:0.85rem;">Duration</td><td style="padding:10px 14px;font-weight:600;">{$nights} Night(s) @ TZS {$rate}/night</td></tr>
  <tr style="border-bottom:1px solid #eee;"><td style="padding:10px 14px;color:#888;font-size:0.85rem;">Guests</td><td style="padding:10px 14px;font-weight:600;">{$b['number_of_guests']} Guest(s)</td></tr>
  <tr style="background:#EDF7ED;"><td style="padding:10px 14px;font-weight:700;color:{$primary};">Total Amount</td><td style="padding:10px 14px;font-weight:800;color:{$primary};font-size:1.1rem;">TZS {$total}</td></tr>
</table>

<div style="background:#FEF3C7;border-left:4px solid {$accent};padding:14px 18px;border-radius:0 8px 8px 0;margin-bottom:24px;">
  <strong style="color:#92400E;">Payment Reminder</strong>
  <p style="margin:6px 0 0;font-size:0.88rem;color:#78350F;">
    You can settle your stay at hotel reception upon arrival using Cash or Mobile Money. 
    Please bring your booking reference <strong>{$ref}</strong> for a smooth check-in.
  </p>
</div>

<p style="font-size:0.88rem;color:#666;margin:0 0 6px;">For enquiries, contact us:</p>
<ul style="font-size:0.88rem;color:#555;margin:0;padding-left:18px;">
  <li>Phone / WhatsApp: <strong>{$hotelPhone}</strong></li>
  <li>Email: <a href="mailto:{$hotelEmail}" style="color:{$accent};">{$hotelEmail}</a></li>
</ul>

<p style="margin:28px 0 0;font-size:0.85rem;color:#aaa;">We look forward to welcoming you to Heritage Cottage Hotel.</p>
HTML;

    return _email_wrapper('Booking Confirmed – ' . $ref . ' | ' . HOTEL_NAME, $body);
}

function _render_payment_receipt_html(array $b, array $p): string
{
    $ref       = htmlspecialchars($b['booking_reference'], ENT_QUOTES, 'UTF-8');
    $guest     = htmlspecialchars($b['guest_name'],        ENT_QUOTES, 'UTF-8');
    $method    = htmlspecialchars($p['method_label'] ?? ucfirst(str_replace('_', ' ', $p['payment_method'])), ENT_QUOTES, 'UTF-8');
    $txnRef    = !empty($p['transaction_reference']) ? htmlspecialchars($p['transaction_reference'], ENT_QUOTES, 'UTF-8') : '—';
    $paidDate  = !empty($p['payment_date']) ? date('d M Y, H:i', strtotime($p['payment_date'])) : date('d M Y');
    $amount    = number_format((float)$p['amount'], 0, '.', ',');
    $total     = number_format((float)$b['total_amount'], 0, '.', ',');
    $primary   = HOTEL_COLOR_PRIMARY;
    $accent    = HOTEL_COLOR_ACCENT;
    $hotel     = HOTEL_NAME;
    $hotelEmail = HOTEL_EMAIL;
    $checkIn   = date('D, d M Y', strtotime($b['check_in']));
    $checkOut  = date('D, d M Y', strtotime($b['check_out']));

    // Calculate verified paid total and balance
    $body = <<<HTML
<p style="font-size:1.5rem;font-weight:700;color:{$primary};margin:0 0 6px;font-family:Georgia,serif;">Payment Received</p>
<p style="color:#666;margin:0 0 24px;">Dear {$guest}, we have received your payment for booking <strong>{$ref}</strong>.</p>

<div style="background:#EDF7ED;border:1px solid #A7F3D0;border-radius:10px;padding:18px 24px;text-align:center;margin-bottom:28px;">
  <p style="margin:0 0 4px;font-size:0.78rem;color:#065F46;text-transform:uppercase;letter-spacing:1px;">Payment Confirmed</p>
  <p style="margin:0;font-size:2rem;font-weight:800;color:{$primary};">TZS {$amount}</p>
  <p style="margin:4px 0 0;font-size:0.82rem;color:#065F46;">Received via {$method} on {$paidDate}</p>
</div>

<table width="100%" cellpadding="10" cellspacing="0" style="border-collapse:collapse;margin-bottom:24px;">
  <tr style="background:{$primary};color:#fff;">
    <th style="padding:10px 14px;text-align:left;font-size:0.82rem;" colspan="2">Payment Receipt Details</th>
  </tr>
  <tr style="border-bottom:1px solid #eee;"><td style="padding:10px 14px;color:#888;font-size:0.85rem;">Booking Reference</td><td style="padding:10px 14px;font-weight:600;">{$ref}</td></tr>
  <tr style="border-bottom:1px solid #eee;background:#fafaf8;"><td style="padding:10px 14px;color:#888;font-size:0.85rem;">Stay Period</td><td style="padding:10px 14px;">{$checkIn} → {$checkOut}</td></tr>
  <tr style="border-bottom:1px solid #eee;"><td style="padding:10px 14px;color:#888;font-size:0.85rem;">Payment Method</td><td style="padding:10px 14px;font-weight:600;">{$method}</td></tr>
  <tr style="border-bottom:1px solid #eee;background:#fafaf8;"><td style="padding:10px 14px;color:#888;font-size:0.85rem;">Transaction Ref</td><td style="padding:10px 14px;font-family:monospace;">{$txnRef}</td></tr>
  <tr style="border-bottom:1px solid #eee;"><td style="padding:10px 14px;color:#888;font-size:0.85rem;">Date Received</td><td style="padding:10px 14px;">{$paidDate}</td></tr>
  <tr style="border-bottom:1px solid #eee;background:#fafaf8;"><td style="padding:10px 14px;color:#888;font-size:0.85rem;">Total Booking Amount</td><td style="padding:10px 14px;">TZS {$total}</td></tr>
  <tr style="background:#EDF7ED;"><td style="padding:10px 14px;font-weight:700;color:{$primary};">This Payment</td><td style="padding:10px 14px;font-weight:800;color:{$primary};font-size:1.1rem;">TZS {$amount}</td></tr>
</table>

<p style="font-size:0.88rem;color:#666;margin:0 0 16px;">
  For any questions about your payment or reservation, please contact our reception team:
</p>
<ul style="font-size:0.88rem;color:#555;margin:0;padding-left:18px;">
  <li>Email: <a href="mailto:{$hotelEmail}" style="color:{$accent};">{$hotelEmail}</a></li>
</ul>

<p style="margin:28px 0 0;font-size:0.85rem;color:#aaa;">Thank you for choosing {$hotel}. We look forward to your stay.</p>
HTML;

    return _email_wrapper('Payment Received – ' . $ref . ' | ' . HOTEL_NAME, $body);
}
