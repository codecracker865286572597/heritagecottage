-- Heritage Cottage Hotel
-- File: 02_create_tables.sql
-- Run after 01_create_database.sql.
-- Designed for MySQL/MariaDB with InnoDB and utf8mb4.

USE heritage_cottage;

-- 1. Administrator accounts (customers book as guests; no customer account is required).
CREATE TABLE IF NOT EXISTS admin_users (
    admin_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(150) NOT NULL,
    email VARCHAR(190) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('admin', 'manager', 'receptionist') NOT NULL DEFAULT 'receptionist',
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- 2. Room categories, for example Standard Room or Heritage Suite.
CREATE TABLE IF NOT EXISTS room_types (
    room_type_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    type_name VARCHAR(100) NOT NULL UNIQUE,
    description TEXT,
    price_per_night DECIMAL(12,2) NOT NULL,
    max_guests TINYINT UNSIGNED NOT NULL DEFAULT 2,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT chk_room_type_price CHECK (price_per_night >= 0),
    CONSTRAINT chk_room_type_guests CHECK (max_guests >= 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- 3. Individual physical rooms in the hotel.
CREATE TABLE IF NOT EXISTS rooms (
    room_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    room_number VARCHAR(30) NOT NULL UNIQUE,
    room_type_id INT UNSIGNED NOT NULL,
    status ENUM('active', 'maintenance', 'inactive') NOT NULL DEFAULT 'active',
    notes TEXT,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_rooms_room_type
        FOREIGN KEY (room_type_id) REFERENCES room_types(room_type_id)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- 4. Images associated with a room category.
CREATE TABLE IF NOT EXISTS room_images (
    image_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    room_type_id INT UNSIGNED NOT NULL,
    image_path VARCHAR(255) NOT NULL,
    alt_text VARCHAR(255),
    is_primary BOOLEAN NOT NULL DEFAULT FALSE,
    display_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_room_images_room_type
        FOREIGN KEY (room_type_id) REFERENCES room_types(room_type_id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    INDEX idx_room_images_type_order (room_type_id, display_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- 5. Guest reservation details. Guests do not need to register or log in.
CREATE TABLE IF NOT EXISTS bookings (
    booking_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_reference VARCHAR(30) NOT NULL UNIQUE,
    guest_name VARCHAR(150) NOT NULL,
    guest_email VARCHAR(190) NOT NULL,
    guest_phone VARCHAR(30) NOT NULL,
    check_in DATE NOT NULL,
    check_out DATE NOT NULL,
    number_of_guests TINYINT UNSIGNED NOT NULL,
    total_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    booking_status ENUM('pending', 'confirmed', 'cancelled', 'completed')
        NOT NULL DEFAULT 'pending',
    special_requests TEXT,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT chk_booking_dates CHECK (check_out > check_in),
    CONSTRAINT chk_booking_guests CHECK (number_of_guests >= 1),
    CONSTRAINT chk_booking_total CHECK (total_amount >= 0),
    INDEX idx_bookings_dates_status (check_in, check_out, booking_status),
    INDEX idx_bookings_guest_email (guest_email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- 6. Rooms allocated to a booking.
-- nightly_rate records the agreed rate so later price changes do not alter old bookings.
CREATE TABLE IF NOT EXISTS booking_rooms (
    booking_room_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_id BIGINT UNSIGNED NOT NULL,
    room_id INT UNSIGNED NOT NULL,
    nightly_rate DECIMAL(12,2) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_booking_room UNIQUE (booking_id, room_id),
    CONSTRAINT chk_booking_room_rate CHECK (nightly_rate >= 0),
    CONSTRAINT fk_booking_rooms_booking
        FOREIGN KEY (booking_id) REFERENCES bookings(booking_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_booking_rooms_room
        FOREIGN KEY (room_id) REFERENCES rooms(room_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    INDEX idx_booking_rooms_room (room_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- 7. Payment records. A booking can have more than one payment/instalment.
CREATE TABLE IF NOT EXISTS payments (
    payment_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_id BIGINT UNSIGNED NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    payment_method ENUM('cash', 'mobile_money', 'bank_transfer') NOT NULL,
    transaction_reference VARCHAR(120),
    payment_status ENUM('pending', 'verified', 'failed', 'refunded')
        NOT NULL DEFAULT 'pending',
    payment_date DATETIME NULL,
    verified_by INT UNSIGNED NULL,
    notes TEXT,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_payment_amount CHECK (amount > 0),
    CONSTRAINT fk_payments_booking
        FOREIGN KEY (booking_id) REFERENCES bookings(booking_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_payments_admin
        FOREIGN KEY (verified_by) REFERENCES admin_users(admin_id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    INDEX idx_payments_booking (booking_id),
    INDEX idx_payments_reference (transaction_reference)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- 8. Payment instructions configured by hotel management.
-- Do not store passwords, PINs, or other secret credentials here.
CREATE TABLE IF NOT EXISTS payment_methods (
    payment_method_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    method_name VARCHAR(100) NOT NULL,
    method_type ENUM('cash', 'mobile_money', 'bank_transfer') NOT NULL,
    account_name VARCHAR(150),
    account_number VARCHAR(120),
    instructions TEXT,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    display_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Helpful view for the admin dashboard: booking and assigned-room overview.
CREATE OR REPLACE VIEW booking_overview AS
SELECT
    b.booking_id,
    b.booking_reference,
    b.guest_name,
    b.guest_email,
    b.guest_phone,
    b.check_in,
    b.check_out,
    b.number_of_guests,
    b.total_amount,
    b.booking_status,
    COUNT(br.booking_room_id) AS rooms_booked,
    b.created_at
FROM bookings AS b
LEFT JOIN booking_rooms AS br ON br.booking_id = b.booking_id
GROUP BY
    b.booking_id, b.booking_reference, b.guest_name, b.guest_email,
    b.guest_phone, b.check_in, b.check_out, b.number_of_guests,
    b.total_amount, b.booking_status, b.created_at;
