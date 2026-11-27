-- Heritage Cottage Hotel
-- File: 04b_smtp_delivery_tracking.sql
-- Module 4 Enhancement: Track actual delivery timestamp and individual SMTP attempts

USE heritage_cottage;

-- 1. Add delivered_at column to distinguish creation/logging time (sent_at) from actual SMTP delivery time
ALTER TABLE notification_logs
    ADD COLUMN IF NOT EXISTS delivered_at TIMESTAMP NULL DEFAULT NULL AFTER sent_at;

-- 2. Create notification_attempts table to record each initial send and resend attempt
CREATE TABLE IF NOT EXISTS notification_attempts (
    attempt_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    notification_id BIGINT UNSIGNED NOT NULL,
    attempted_by INT UNSIGNED NULL,
    status ENUM('sent', 'logged_offline', 'failed') NOT NULL,
    error_message TEXT NULL,
    attempted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_attempts_notification
        FOREIGN KEY (notification_id) REFERENCES notification_logs(notification_id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_attempts_admin
        FOREIGN KEY (attempted_by) REFERENCES admin_users(admin_id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    INDEX idx_attempts_notification (notification_id),
    INDEX idx_attempts_time (attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
