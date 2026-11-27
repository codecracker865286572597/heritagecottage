-- Heritage Cottage Hotel
-- File: 05_hotel_operations.sql
-- Module 5: Hotel Operations Management (Check-In, Check-Out, Housekeeping, Audit Trail)
-- Non-destructive migration: preserves all existing bookings, rooms, and payments.

USE heritage_cottage;

-- 1. Extend bookings table with operational lifecycle status, check-in/out & cancellation tracking
ALTER TABLE bookings
    MODIFY COLUMN booking_status ENUM('pending', 'confirmed', 'checked_in', 'cancelled', 'completed')
        NOT NULL DEFAULT 'pending',
    ADD COLUMN IF NOT EXISTS checked_in_at DATETIME NULL DEFAULT NULL AFTER special_requests,
    ADD COLUMN IF NOT EXISTS checked_in_by INT UNSIGNED NULL DEFAULT NULL AFTER checked_in_at,
    ADD COLUMN IF NOT EXISTS check_in_notes TEXT NULL DEFAULT NULL AFTER checked_in_by,
    ADD COLUMN IF NOT EXISTS checked_out_at DATETIME NULL DEFAULT NULL AFTER check_in_notes,
    ADD COLUMN IF NOT EXISTS checked_out_by INT UNSIGNED NULL DEFAULT NULL AFTER checked_out_at,
    ADD COLUMN IF NOT EXISTS check_out_notes TEXT NULL DEFAULT NULL AFTER checked_out_by,
    ADD COLUMN IF NOT EXISTS cancelled_at DATETIME NULL DEFAULT NULL AFTER check_out_notes,
    ADD COLUMN IF NOT EXISTS cancelled_by INT UNSIGNED NULL DEFAULT NULL AFTER cancelled_at,
    ADD COLUMN IF NOT EXISTS cancellation_reason TEXT NULL DEFAULT NULL AFTER cancelled_by;

-- Add foreign keys for staff attribution (safe if rerun check handled in PHP or named constraints)
ALTER TABLE bookings
    ADD CONSTRAINT fk_bookings_checked_in_by
        FOREIGN KEY (checked_in_by) REFERENCES admin_users(admin_id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    ADD CONSTRAINT fk_bookings_checked_out_by
        FOREIGN KEY (checked_out_by) REFERENCES admin_users(admin_id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    ADD CONSTRAINT fk_bookings_cancelled_by
        FOREIGN KEY (cancelled_by) REFERENCES admin_users(admin_id)
        ON UPDATE CASCADE ON DELETE SET NULL;

-- 2. Extend rooms table with housekeeping status (separate from physical bookability status)
ALTER TABLE rooms
    ADD COLUMN IF NOT EXISTS housekeeping_status ENUM('clean', 'dirty', 'cleaning', 'inspected')
        NOT NULL DEFAULT 'clean' AFTER status,
    ADD COLUMN IF NOT EXISTS housekeeping_updated_at TIMESTAMP NULL DEFAULT NULL AFTER housekeeping_status,
    ADD COLUMN IF NOT EXISTS housekeeping_updated_by INT UNSIGNED NULL DEFAULT NULL AFTER housekeeping_updated_at;

ALTER TABLE rooms
    ADD CONSTRAINT fk_rooms_hk_updated_by
        FOREIGN KEY (housekeeping_updated_by) REFERENCES admin_users(admin_id)
        ON UPDATE CASCADE ON DELETE SET NULL;

-- 3. Create operation_logs table for hotel operations audit trail
CREATE TABLE IF NOT EXISTS operation_logs (
    log_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    action_type VARCHAR(50) NOT NULL,
    booking_id BIGINT UNSIGNED NULL,
    room_id INT UNSIGNED NULL,
    admin_id INT UNSIGNED NULL,
    notes TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_oplog_booking
        FOREIGN KEY (booking_id) REFERENCES bookings(booking_id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_oplog_room
        FOREIGN KEY (room_id) REFERENCES rooms(room_id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_oplog_admin
        FOREIGN KEY (admin_id) REFERENCES admin_users(admin_id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    INDEX idx_oplog_booking (booking_id),
    INDEX idx_oplog_room (room_id),
    INDEX idx_oplog_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
