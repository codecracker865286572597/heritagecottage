-- Heritage Cottage Hotel
-- File: 04_notifications_and_invoicing.sql
-- Module 4: Guest Notifications, Communications & Invoicing

USE heritage_cottage;

-- 1. Create notification_logs table for auditability and outbox tracking
CREATE TABLE IF NOT EXISTS notification_logs (
    notification_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_id BIGINT UNSIGNED NOT NULL,
    recipient_email VARCHAR(190) NOT NULL,
    recipient_name VARCHAR(150) NOT NULL,
    subject VARCHAR(255) NOT NULL,
    template_type ENUM('booking_confirmation', 'payment_receipt', 'payment_reminder', 'booking_cancellation') NOT NULL,
    body_html MEDIUMTEXT NOT NULL,
    status ENUM('sent', 'logged_offline', 'failed') NOT NULL DEFAULT 'logged_offline',
    error_message TEXT NULL,
    sent_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_notifications_booking
        FOREIGN KEY (booking_id) REFERENCES bookings(booking_id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    INDEX idx_notifications_booking (booking_id),
    INDEX idx_notifications_template (template_type),
    INDEX idx_notifications_sent_at (sent_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
