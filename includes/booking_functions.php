<?php
/**
 * Booking Engine & Room Availability Helpers
 * Heritage Cottage Hotel Management System
 * 
 * Provides race-condition resistant availability checking and reservation processing.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/helpers.php';

/**
 * Validate date format (YYYY-MM-DD).
 */
function is_valid_date_format(string $date): bool {
    $d = DateTime::createFromFormat('Y-m-d', $date);
    return $d && $d->format('Y-m-d') === $date;
}

/**
 * Check if a room category has available physical units for the specified dates.
 * 
 * Overlap formula: (check_in < requested_check_out) AND (check_out > requested_check_in)
 * 
 * @param PDO $pdo
 * @param int $roomTypeId
 * @param string $checkIn (YYYY-MM-DD)
 * @param string $checkOut (YYYY-MM-DD)
 * @return array Availability result
 */
function get_room_availability(PDO $pdo, int $roomTypeId, string $checkIn, string $checkOut): array {
    if (!is_valid_date_format($checkIn) || !is_valid_date_format($checkOut)) {
        return ['available' => false, 'error' => 'Invalid date format. Please use YYYY-MM-DD.'];
    }

    $today = date('Y-m-d');
    if ($checkIn < $today) {
        return ['available' => false, 'error' => 'Check-in date cannot be in the past.'];
    }

    if ($checkOut <= $checkIn) {
        return ['available' => false, 'error' => 'Check-out date must be at least one day after check-in.'];
    }

    $diff = (new DateTime($checkIn))->diff(new DateTime($checkOut));
    $nights = (int)$diff->days;

    // Fetch room type details
    $typeStmt = $pdo->prepare('SELECT * FROM room_types WHERE room_type_id = :id AND is_active = 1');
    $typeStmt->execute([':id' => $roomTypeId]);
    $roomType = $typeStmt->fetch();

    if (!$roomType) {
        return ['available' => false, 'error' => 'Selected room category is not active or does not exist.'];
    }

    // Query active physical rooms not booked during the requested date window
    $sql = '
        SELECT r.room_id, r.room_number 
        FROM rooms r
        WHERE r.room_type_id = :room_type_id
          AND r.status = "active"
          AND r.room_id NOT IN (
              SELECT br.room_id
              FROM booking_rooms br
              JOIN bookings b ON b.booking_id = br.booking_id
              WHERE b.booking_status IN ("pending", "confirmed", "checked_in")
                AND b.check_in < :check_out
                AND b.check_out > :check_in
          )
        ORDER BY r.room_number ASC
    ';

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':room_type_id' => $roomTypeId,
        ':check_in'     => $checkIn,
        ':check_out'    => $checkOut
    ]);

    $availableRooms = $stmt->fetchAll();
    $totalAmount = (float)$roomType['price_per_night'] * $nights;

    return [
        'available'       => count($availableRooms) > 0,
        'nights'          => $nights,
        'room_type'       => $roomType,
        'available_count' => count($availableRooms),
        'available_rooms' => $availableRooms,
        'total_amount'    => $totalAmount
    ];
}

/**
 * Generate a unique, readable booking reference code (e.g. HC-2026-7B9F).
 */
function generate_booking_reference(PDO $pdo): string {
    $year = date('Y');
    do {
        $random = strtoupper(bin2hex(random_bytes(2))); // 4 chars
        $ref = 'HC-' . $year . '-' . $random;
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM bookings WHERE booking_reference = :ref');
        $stmt->execute([':ref' => $ref]);
    } while ($stmt->fetchColumn() > 0);

    return $ref;
}

/**
 * Atomically reserve a room for a guest using MySQL transactions.
 * 
 * @param PDO $pdo
 * @param array $bookingData
 * @return array Result containing status and booking reference
 */
function create_guest_reservation(PDO $pdo, array $bookingData): array {
    $roomTypeId = (int)$bookingData['room_type_id'];
    $checkIn    = $bookingData['check_in'];
    $checkOut   = $bookingData['check_out'];
    $guestName  = trim($bookingData['guest_name']);
    $guestEmail = trim($bookingData['guest_email']);
    $guestPhone = trim($bookingData['guest_phone']);
    $numGuests  = (int)$bookingData['number_of_guests'];
    $requests   = trim($bookingData['special_requests'] ?? '');

    try {
        // Begin database transaction for atomicity
        $pdo->beginTransaction();

        // 1. First check if any active physical room exists for this category
        $checkUnitsStmt = $pdo->prepare('
            SELECT COUNT(*) FROM rooms 
            WHERE room_type_id = :room_type_id AND status = "active"
        ');
        $checkUnitsStmt->execute([':room_type_id' => $roomTypeId]);
        $totalActiveUnits = (int)$checkUnitsStmt->fetchColumn();

        if ($totalActiveUnits === 0) {
            $pdo->rollBack();
            return [
                'success' => false,
                'error'   => 'No physical rooms have been registered for this category yet. Please add room units in the Admin Panel (click "Units" on the category row).'
            ];
        }

        // 2. Query available physical room for the dates with row-level locking
        $sqlCheck = '
            SELECT r.room_id, r.room_number, rt.price_per_night, rt.max_guests
            FROM rooms r
            JOIN room_types rt ON rt.room_type_id = r.room_type_id
            WHERE r.room_type_id = :room_type_id
              AND r.status = "active"
              AND rt.is_active = 1
              AND r.room_id NOT IN (
                  SELECT br.room_id
                  FROM booking_rooms br
                  JOIN bookings b ON b.booking_id = br.booking_id
                  WHERE b.booking_status IN ("pending", "confirmed", "checked_in")
                    AND b.check_in < :check_out
                    AND b.check_out > :check_in
              )
            LIMIT 1
            FOR UPDATE
        ';

        $stmt = $pdo->prepare($sqlCheck);
        $stmt->execute([
            ':room_type_id' => $roomTypeId,
            ':check_in'     => $checkIn,
            ':check_out'    => $checkOut
        ]);

        $allocatedRoom = $stmt->fetch();

        if (!$allocatedRoom) {
            $pdo->rollBack();
            return [
                'success' => false,
                'error'   => 'All rooms in this category are fully booked for the selected dates (' . date('d M', strtotime($checkIn)) . ' - ' . date('d M Y', strtotime($checkOut)) . '). Please choose different dates or another category.'
            ];
        }

        if ($numGuests > (int)$allocatedRoom['max_guests']) {
            $pdo->rollBack();
            return [
                'success' => false,
                'error'   => 'The requested guest count exceeds the maximum capacity of this room (' . $allocatedRoom['max_guests'] . ' guests).'
            ];
        }

        // Calculate nights and total
        $diff = (new DateTime($checkIn))->diff(new DateTime($checkOut));
        $nights = (int)$diff->days;
        $nightlyRate = (float)$allocatedRoom['price_per_night'];
        $totalAmount = $nightlyRate * $nights;

        // Generate booking reference
        $bookingRef = generate_booking_reference($pdo);

        // 2. Insert into bookings
        $insertBooking = $pdo->prepare('
            INSERT INTO bookings (
                booking_reference, guest_name, guest_email, guest_phone,
                check_in, check_out, number_of_guests, total_amount,
                booking_status, special_requests
            ) VALUES (
                :ref, :name, :email, :phone,
                :check_in, :check_out, :num_guests, :total_amount,
                "pending", :special_requests
            )
        ');

        $insertBooking->execute([
            ':ref'              => $bookingRef,
            ':name'             => $guestName,
            ':email'            => $guestEmail,
            ':phone'            => $guestPhone,
            ':check_in'         => $checkIn,
            ':check_out'        => $checkOut,
            ':num_guests'       => $numGuests,
            ':total_amount'     => $totalAmount,
            ':special_requests' => $requests
        ]);

        $bookingId = $pdo->lastInsertId();

        // 3. Allocate physical room in booking_rooms
        $insertRoom = $pdo->prepare('
            INSERT INTO booking_rooms (booking_id, room_id, nightly_rate)
            VALUES (:booking_id, :room_id, :nightly_rate)
        ');
        $insertRoom->execute([
            ':booking_id'    => $bookingId,
            ':room_id'       => $allocatedRoom['room_id'],
            ':nightly_rate'  => $nightlyRate
        ]);

        // Commit transaction
        $pdo->commit();

        return [
            'success'           => true,
            'booking_id'        => $bookingId,
            'booking_reference' => $bookingRef,
            'room_number'       => $allocatedRoom['room_number'],
            'nights'            => $nights,
            'total_amount'      => $totalAmount
        ];

    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Booking reservation transaction error: ' . $e->getMessage());
        return [
            'success' => false,
            'error'   => 'An error occurred while creating your reservation. Please try again.'
        ];
    }
}
