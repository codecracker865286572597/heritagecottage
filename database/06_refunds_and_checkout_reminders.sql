-- Heritage Cottage Hotel
-- File: 06_refunds_and_checkout_reminders.sql
-- Module 7: Refund Processing & Checkout Reminders

USE heritage_cottage;

-- 1. Create refunds table to trace refund transactions back to original verified payments
CREATE TABLE IF NOT EXISTS refunds (
    refund_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    original_payment_id BIGINT UNSIGNED NOT NULL,
    booking_id BIGINT UNSIGNED NOT NULL,
    refund_amount DECIMAL(12,2) NOT NULL,
    reason VARCHAR(255) NOT NULL,
    refunded_by INT UNSIGNED NOT NULL,
    refunded_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    status ENUM('recorded', 'confirmed_externally') NOT NULL DEFAULT 'recorded',
    external_reference VARCHAR(120),
    notes TEXT,
    CONSTRAINT chk_refund_amount CHECK (refund_amount > 0),
    CONSTRAINT fk_refunds_original_payment
        FOREIGN KEY (original_payment_id) REFERENCES payments(payment_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_refunds_booking
        FOREIGN KEY (booking_id) REFERENCES bookings(booking_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_refunds_admin
        FOREIGN KEY (refunded_by) REFERENCES admin_users(admin_id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    INDEX idx_refunds_original_payment (original_payment_id),
    INDEX idx_refunds_booking (booking_id),
    INDEX idx_refunds_status (status),
    INDEX idx_refunds_created (refunded_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Add 'checkout_reminder' to notification_logs.template_type ENUM
SET @dbname = DATABASE();
SET @tablename = 'notification_logs';
SET @columnname = 'template_type';

-- Get current ENUM definition
SET @col_def = (
    SELECT COLUMN_TYPE 
    FROM information_schema.COLUMNS 
    WHERE TABLE_SCHEMA = @dbname 
      AND TABLE_NAME = @tablename 
      AND COLUMN_NAME = @columnname
);

-- Check if checkout_reminder is already in the ENUM
SET @has_checkout = (
    SELECT CASE 
        WHEN @col_def LIKE '%checkout_reminder%' THEN 1 
        ELSE 0 
    END
);

SET @sql_alter = IF(@has_checkout = 0,
    'ALTER TABLE notification_logs MODIFY COLUMN template_type ENUM(\'booking_confirmation\', \'payment_receipt\', \'payment_reminder\', \'booking_cancellation\', \'checkout_reminder\') NOT NULL',
    'SELECT "checkout_reminder already in template_type ENUM";'
);

PREPARE stmt_alter FROM @sql_alter;
EXECUTE stmt_alter;
DEALLOCATE PREPARE stmt_alter;
