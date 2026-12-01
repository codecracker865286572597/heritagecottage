<?php
/**
 * Hotel Operations Management Helpers
 * Heritage Cottage Hotel Management System
 *
 * Provides validated booking status transitions, transactional check-in/check-out,
 * room housekeeping & operational status management, guest history, and audit logging.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/payment_functions.php';

/**
 * Record an operational audit log entry.
 * Non-fatal: returns false on failure but does not throw, so the calling
 * operation can still complete. Errors are logged with context for visibility.
 * 
 * @return bool true if the audit entry was written, false otherwise
 */
function log_operation(PDO $pdo, string $actionType, ?int $bookingId, ?int $roomId, ?int $adminId, ?string $notes = null): bool
{
    try {
        $stmt = $pdo->prepare('
            INSERT INTO operation_logs (action_type, booking_id, room_id, admin_id, notes)
            VALUES (:action_type, :booking_id, :room_id, :admin_id, :notes)
        ');
        $result = $stmt->execute([
            ':action_type' => $actionType,
            ':booking_id'  => $bookingId,
            ':room_id'     => $roomId,
            ':admin_id'    => $adminId,
            ':notes'       => ($notes !== null && trim($notes) !== '') ? trim($notes) : null,
        ]);
        return (bool)$result;
    } catch (Exception $e) {
        error_log('log_operation error (action=' . $actionType . ', booking_id=' . var_export($bookingId, true) . ', room_id=' . var_export($roomId, true) . ', admin_id=' . var_export($adminId, true) . '): ' . $e->getMessage());
        return false;
    }
}

/**
 * Enforce strict booking status state machine transitions.
 */
function can_transition_booking_status(string $currentStatus, string $targetStatus): bool
{
    $transitions = [
        'pending'    => ['confirmed', 'cancelled'],
        'confirmed'  => ['checked_in', 'cancelled'],
        'checked_in' => ['completed'],
        'cancelled'  => [],
        'completed'  => [],
    ];

    return isset($transitions[$currentStatus]) && in_array($targetStatus, $transitions[$currentStatus], true);
}

/**
 * Confirm a pending reservation.
 */
function confirm_booking(PDO $pdo, int $bookingId, int $adminId): array
{
    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare('SELECT booking_status FROM bookings WHERE booking_id = :id FOR UPDATE');
        $stmt->execute([':id' => $bookingId]);
        $current = $stmt->fetchColumn();

        if (!$current) {
            $pdo->rollBack();
            return ['success' => false, 'error' => 'Reservation not found.'];
        }

        if (!can_transition_booking_status($current, 'confirmed')) {
            $pdo->rollBack();
            return ['success' => false, 'error' => 'Cannot confirm a reservation with status "' . ucfirst(str_replace('_', ' ', $current)) . '".'];
        }

        $upd = $pdo->prepare('UPDATE bookings SET booking_status = "confirmed" WHERE booking_id = :id');
        $upd->execute([':id' => $bookingId]);

        $pdo->commit();
        log_operation($pdo, 'booking_confirmed', $bookingId, null, $adminId, 'Reservation confirmed.');

        return ['success' => true, 'error' => null];
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('confirm_booking error: ' . $e->getMessage());
        return ['success' => false, 'error' => 'Database error while confirming reservation.'];
    }
}

/**
 * Cancel a pending or confirmed reservation with a mandatory recorded reason.
 */
function cancel_booking(PDO $pdo, int $bookingId, int $adminId, string $reason): array
{
    $reason = trim($reason);
    if ($reason === '') {
        return ['success' => false, 'error' => 'A cancellation reason is required.'];
    }

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare('SELECT booking_status FROM bookings WHERE booking_id = :id FOR UPDATE');
        $stmt->execute([':id' => $bookingId]);
        $current = $stmt->fetchColumn();

        if (!$current) {
            $pdo->rollBack();
            return ['success' => false, 'error' => 'Reservation not found.'];
        }

        if (!can_transition_booking_status($current, 'cancelled')) {
            $pdo->rollBack();
            return ['success' => false, 'error' => 'Cannot cancel a reservation with status "' . ucfirst(str_replace('_', ' ', $current)) . '".'];
        }

        $upd = $pdo->prepare('
            UPDATE bookings
            SET booking_status = "cancelled",
                cancelled_at = NOW(),
                cancelled_by = :admin_id,
                cancellation_reason = :reason
            WHERE booking_id = :id
        ');
        $upd->execute([
            ':admin_id' => $adminId,
            ':reason'   => $reason,
            ':id'       => $bookingId,
        ]);

        $pdo->commit();
        log_operation($pdo, 'booking_cancelled', $bookingId, null, $adminId, 'Cancelled: ' . $reason);

        return ['success' => true, 'error' => null];
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('cancel_booking error: ' . $e->getMessage());
        return ['success' => false, 'error' => 'Database error while cancelling reservation.'];
    }
}

/**
 * Check in an eligible guest and confirm physical room condition.
 */
function check_in_guest(PDO $pdo, int $bookingId, int $adminId, string $notes = ''): array
{
    $notes = trim($notes);

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare('
            SELECT b.booking_status, br.room_id, r.room_number, r.status AS room_status, r.housekeeping_status
            FROM bookings b
            LEFT JOIN booking_rooms br ON br.booking_id = b.booking_id
            LEFT JOIN rooms r ON r.room_id = br.room_id
            WHERE b.booking_id = :id
            LIMIT 1
            FOR UPDATE
        ');
        $stmt->execute([':id' => $bookingId]);
        $row = $stmt->fetch();

        if (!$row) {
            $pdo->rollBack();
            return ['success' => false, 'error' => 'Reservation not found.'];
        }

        if ($row['booking_status'] === 'cancelled') {
            $pdo->rollBack();
            return ['success' => false, 'error' => 'Cancelled reservations cannot be checked in.'];
        }

        if ($row['booking_status'] === 'checked_in') {
            $pdo->rollBack();
            return ['success' => false, 'error' => 'Guest is already checked in.'];
        }

        if ($row['booking_status'] === 'completed') {
            $pdo->rollBack();
            return ['success' => false, 'error' => 'This reservation has already been completed.'];
        }

        if (!can_transition_booking_status($row['booking_status'], 'checked_in')) {
            $pdo->rollBack();
            return ['success' => false, 'error' => 'Reservation must be confirmed before check-in.'];
        }

        if (empty($row['room_id'])) {
            $pdo->rollBack();
            return ['success' => false, 'error' => 'No physical room is allocated to this reservation.'];
        }

        if ($row['room_status'] !== 'active') {
            $pdo->rollBack();
            return ['success' => false, 'error' => 'Allocated room (' . $row['room_number'] . ') is currently under maintenance or out of service.'];
        }

        // Lock the room row to prevent concurrent check-ins into the same room.
        // Lock ordering is consistent: booking row (already locked above) -> room row.
        $roomLockStmt = $pdo->prepare('
            SELECT room_id, status, housekeeping_status
            FROM rooms
            WHERE room_id = :rid
            FOR UPDATE
        ');
        $roomLockStmt->execute([':rid' => (int)$row['room_id']]);
        $lockedRoom = $roomLockStmt->fetch();

        // Re-verify room status using the freshly locked room row (it could have changed since the booking read)
        if ($lockedRoom['status'] !== 'active') {
            $pdo->rollBack();
            return ['success' => false, 'error' => 'Allocated room (' . $row['room_number'] . ') is currently under maintenance or out of service.'];
        }

        // Check if another active checked-in guest currently occupies the same physical room
        $occStmt = $pdo->prepare('
            SELECT COUNT(*)
            FROM booking_rooms br
            JOIN bookings b ON b.booking_id = br.booking_id
            WHERE br.room_id = :rid
              AND b.booking_status = "checked_in"
              AND b.booking_id != :bid
        ');
        $occStmt->execute([':rid' => (int)$row['room_id'], ':bid' => $bookingId]);
        if ((int)$occStmt->fetchColumn() > 0) {
            $pdo->rollBack();
            return ['success' => false, 'error' => 'Room ' . $row['room_number'] . ' is currently occupied by another checked-in guest.'];
        }

        $upd = $pdo->prepare('
            UPDATE bookings
            SET booking_status = "checked_in",
                checked_in_at = NOW(),
                checked_in_by = :admin_id,
                check_in_notes = :notes
            WHERE booking_id = :id
        ');
        $upd->execute([
            ':admin_id' => $adminId,
            ':notes'    => $notes !== '' ? $notes : null,
            ':id'       => $bookingId,
        ]);

        $pdo->commit();
        log_operation(
            $pdo,
            'check_in',
            $bookingId,
            (int)$row['room_id'],
            $adminId,
            'Checked into Room ' . $row['room_number'] . ($notes !== '' ? ' — ' . $notes : '')
        );

        return ['success' => true, 'room_number' => $row['room_number'], 'error' => null];
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('check_in_guest error: ' . $e->getMessage());
        return ['success' => false, 'error' => 'Database error during check-in.'];
    }
}

/**
 * Check out a currently checked-in guest, complete stay, and flag room as dirty for housekeeping.
 * Does NOT alter payments or mark unpaid balances as paid.
 */
function check_out_guest(PDO $pdo, int $bookingId, int $adminId, string $notes = ''): array
{
    $notes = trim($notes);

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare('
            SELECT b.booking_status, br.room_id, r.room_number
            FROM bookings b
            LEFT JOIN booking_rooms br ON br.booking_id = b.booking_id
            LEFT JOIN rooms r ON r.room_id = br.room_id
            WHERE b.booking_id = :id
            LIMIT 1
            FOR UPDATE
        ');
        $stmt->execute([':id' => $bookingId]);
        $row = $stmt->fetch();

        if (!$row) {
            $pdo->rollBack();
            return ['success' => false, 'error' => 'Reservation not found.'];
        }

        if (!can_transition_booking_status($row['booking_status'], 'completed')) {
            $pdo->rollBack();
            return ['success' => false, 'error' => 'Only currently checked-in guests can be checked out.'];
        }

        $upd = $pdo->prepare('
            UPDATE bookings
            SET booking_status = "completed",
                checked_out_at = NOW(),
                checked_out_by = :admin_id,
                check_out_notes = :notes
            WHERE booking_id = :id
        ');
        $upd->execute([
            ':admin_id' => $adminId,
            ':notes'    => $notes !== '' ? $notes : null,
            ':id'       => $bookingId,
        ]);

        // Flag room as needing cleaning after guest departure
        if (!empty($row['room_id'])) {
            $rmUpd = $pdo->prepare('
                UPDATE rooms
                SET housekeeping_status = "dirty",
                    housekeeping_updated_at = NOW(),
                    housekeeping_updated_by = :admin_id
                WHERE room_id = :rid
            ');
            $rmUpd->execute([
                ':admin_id' => $adminId,
                ':rid'      => (int)$row['room_id'],
            ]);
        }

        $pdo->commit();

        $summary = get_booking_payment_summary($pdo, $bookingId);
        $balance = $summary['balance_remaining'] ?? 0.0;

        log_operation(
            $pdo,
            'check_out',
            $bookingId,
            !empty($row['room_id']) ? (int)$row['room_id'] : null,
            $adminId,
            'Checked out from Room ' . ($row['room_number'] ?? '—') .
            ($balance > 0 ? ' (Outstanding Balance: ' . format_price($balance) . ')' : '') .
            ($notes !== '' ? ' — ' . $notes : '')
        );

        return [
            'success'           => true,
            'balance_remaining' => $balance,
            'room_number'       => $row['room_number'] ?? null,
            'error'             => null,
        ];
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('check_out_guest error: ' . $e->getMessage());
        return ['success' => false, 'error' => 'Database error during check-out.'];
    }
}

/**
 * Update a physical room's housekeeping status.
 */
function update_room_housekeeping(PDO $pdo, int $roomId, string $hkStatus, int $adminId, string $notes = ''): array
{
    $allowed = ['clean', 'dirty', 'cleaning', 'inspected'];
    if (!in_array($hkStatus, $allowed, true)) {
        return ['success' => false, 'error' => 'Invalid housekeeping status.'];
    }

    $notes = trim($notes);

    try {
        if ($notes !== '') {
            $stmt = $pdo->prepare('
                UPDATE rooms
                SET housekeeping_status = :hk,
                    housekeeping_updated_at = NOW(),
                    housekeeping_updated_by = :aid,
                    notes = :notes
                WHERE room_id = :rid
            ');
            $stmt->execute([
                ':hk'    => $hkStatus,
                ':aid'   => $adminId,
                ':notes' => $notes,
                ':rid'   => $roomId,
            ]);
        } else {
            $stmt = $pdo->prepare('
                UPDATE rooms
                SET housekeeping_status = :hk,
                    housekeeping_updated_at = NOW(),
                    housekeeping_updated_by = :aid
                WHERE room_id = :rid
            ');
            $stmt->execute([
                ':hk'  => $hkStatus,
                ':aid' => $adminId,
                ':rid' => $roomId,
            ]);
        }

        if ($stmt->rowCount() === 0) {
            // Confirm room exists
            $chk = $pdo->prepare('SELECT COUNT(*) FROM rooms WHERE room_id = :rid');
            $chk->execute([':rid' => $roomId]);
            if ((int)$chk->fetchColumn() === 0) {
                return ['success' => false, 'error' => 'Room not found.'];
            }
        }

        log_operation($pdo, 'housekeeping_updated', null, $roomId, $adminId, 'Housekeeping set to ' . ucfirst($hkStatus) . ($notes !== '' ? ' — ' . $notes : ''));
        return ['success' => true, 'error' => null];
    } catch (Exception $e) {
        error_log('update_room_housekeeping error: ' . $e->getMessage());
        return ['success' => false, 'error' => 'Database error while updating housekeeping status.'];
    }
}

/**
 * Update a physical room's operational availability status (active, maintenance, inactive).
 * Prevents taking an occupied room offline while a guest is checked in.
 */
function update_room_operational_status(PDO $pdo, int $roomId, string $status, int $adminId, string $notes = ''): array
{
    $allowed = ['active', 'maintenance', 'inactive'];
    if (!in_array($status, $allowed, true)) {
        return ['success' => false, 'error' => 'Invalid room operational status.'];
    }

    $notes = trim($notes);

    try {
        $pdo->beginTransaction();

        // Lock the room row to prevent concurrent status changes and check-ins.
        // Lock ordering is consistent: room row is locked first here (no booking row involved).
        $lockStmt = $pdo->prepare('SELECT room_id, status FROM rooms WHERE room_id = :rid FOR UPDATE');
        $lockStmt->execute([':rid' => $roomId]);
        if (!$lockStmt->fetch()) {
            $pdo->rollBack();
            return ['success' => false, 'error' => 'Room not found.'];
        }

        if ($status !== 'active') {
            // Recheck occupancy inside the transaction with the room row locked.
            $occStmt = $pdo->prepare('
                SELECT COUNT(*)
                FROM booking_rooms br
                JOIN bookings b ON b.booking_id = br.booking_id
                WHERE br.room_id = :rid AND b.booking_status = "checked_in"
            ');
            $occStmt->execute([':rid' => $roomId]);
            if ((int)$occStmt->fetchColumn() > 0) {
                $pdo->rollBack();
                return ['success' => false, 'error' => 'Cannot mark an occupied room as maintenance or out of service while a guest is checked in.'];
            }
        }

        if ($notes !== '') {
            $stmt = $pdo->prepare('UPDATE rooms SET status = :status, notes = :notes WHERE room_id = :rid');
            $stmt->execute([':status' => $status, ':notes' => $notes, ':rid' => $roomId]);
        } else {
            $stmt = $pdo->prepare('UPDATE rooms SET status = :status WHERE room_id = :rid');
            $stmt->execute([':status' => $status, ':rid' => $roomId]);
        }

        $pdo->commit();
        log_operation($pdo, 'room_status_changed', null, $roomId, $adminId, 'Operational status set to ' . ucfirst($status) . ($notes !== '' ? ' — ' . $notes : ''));
        return ['success' => true, 'error' => null];
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('update_room_operational_status error: ' . $e->getMessage());
        return ['success' => false, 'error' => 'Database error while updating room status.'];
    }
}

/**
 * Retrieve real-time operational KPIs for the dashboard and operations center.
 */
function get_operational_kpis(PDO $pdo): array
{
    $defaults = [
        'todays_arrivals'       => 0,
        'todays_departures'     => 0,
        'checked_in_guests'     => 0,
        'upcoming_reservations' => 0,
        'total_rooms'           => 0,
        'occupied_rooms'        => 0,
        'available_rooms'       => 0,
        'cleaning_rooms'        => 0,
        'maintenance_rooms'     => 0,
        'inactive_rooms'        => 0,
    ];

    try {
        $bStats = $pdo->query('
            SELECT
                SUM(CASE WHEN check_in = CURDATE() AND booking_status IN ("pending", "confirmed") THEN 1 ELSE 0 END) AS todays_arrivals,
                SUM(CASE WHEN check_out = CURDATE() AND booking_status = "checked_in" THEN 1 ELSE 0 END) AS todays_departures,
                SUM(CASE WHEN booking_status = "checked_in" THEN 1 ELSE 0 END) AS checked_in_guests,
                SUM(CASE WHEN check_in > CURDATE() AND booking_status IN ("pending", "confirmed") THEN 1 ELSE 0 END) AS upcoming_reservations
            FROM bookings
        ')->fetch();

        $rStats = $pdo->query('
            SELECT
                COUNT(*) AS total_rooms,
                SUM(CASE WHEN status = "maintenance" THEN 1 ELSE 0 END) AS maintenance_rooms,
                SUM(CASE WHEN status = "inactive" THEN 1 ELSE 0 END) AS inactive_rooms,
                SUM(CASE WHEN status = "active" AND housekeeping_status IN ("dirty", "cleaning") THEN 1 ELSE 0 END) AS cleaning_rooms
            FROM rooms
        ')->fetch();

        $occupiedRooms = (int)$pdo->query('
            SELECT COUNT(DISTINCT br.room_id)
            FROM booking_rooms br
            JOIN bookings b ON b.booking_id = br.booking_id
            WHERE b.booking_status = "checked_in"
        ')->fetchColumn();

        $activeRooms = (int)$pdo->query('SELECT COUNT(*) FROM rooms WHERE status = "active"')->fetchColumn();
        $availableRooms = max(0, $activeRooms - $occupiedRooms);

        return [
            'todays_arrivals'       => (int)($bStats['todays_arrivals'] ?? 0),
            'todays_departures'     => (int)($bStats['todays_departures'] ?? 0),
            'checked_in_guests'     => (int)($bStats['checked_in_guests'] ?? 0),
            'upcoming_reservations' => (int)($bStats['upcoming_reservations'] ?? 0),
            'total_rooms'           => (int)($rStats['total_rooms'] ?? 0),
            'occupied_rooms'        => $occupiedRooms,
            'available_rooms'       => $availableRooms,
            'cleaning_rooms'        => (int)($rStats['cleaning_rooms'] ?? 0),
            'maintenance_rooms'     => (int)($rStats['maintenance_rooms'] ?? 0),
            'inactive_rooms'        => (int)($rStats['inactive_rooms'] ?? 0),
        ];
    } catch (Exception $e) {
        error_log('get_operational_kpis error: ' . $e->getMessage());
        return $defaults;
    }
}

/**
 * Retrieve arrivals for a given date (defaults to today).
 */
function get_arrivals_for_date(PDO $pdo, ?string $date = null): array
{
    $date = $date ?: date('Y-m-d');
    $stmt = $pdo->prepare('
        SELECT
            b.*,
            r.room_number,
            r.status AS room_status,
            r.housekeeping_status,
            rt.type_name,
            COALESCE(SUM(CASE WHEN p.payment_status = "verified" THEN p.amount ELSE 0 END), 0) AS verified_paid
        FROM bookings b
        LEFT JOIN booking_rooms br ON br.booking_id = b.booking_id
        LEFT JOIN rooms r ON r.room_id = br.room_id
        LEFT JOIN room_types rt ON rt.room_type_id = r.room_type_id
        LEFT JOIN payments p ON p.booking_id = b.booking_id
        WHERE b.check_in = :dt
          AND b.booking_status IN ("pending", "confirmed")
        GROUP BY b.booking_id
        ORDER BY b.booking_status DESC, b.created_at ASC
    ');
    $stmt->execute([':dt' => $date]);
    return $stmt->fetchAll();
}

/**
 * Retrieve departures for a given date (defaults to today).
 * Only returns guests scheduled to depart on the exact date (check_out = :dt).
 * Overdue guests (check_out < :dt, still checked_in) are excluded — use get_overdue_departures() for those.
 */
function get_departures_for_date(PDO $pdo, ?string $date = null): array
{
    $date = $date ?: date('Y-m-d');
    $stmt = $pdo->prepare('
        SELECT
            b.*,
            r.room_number,
            rt.type_name,
            COALESCE(SUM(CASE WHEN p.payment_status = "verified" THEN p.amount ELSE 0 END), 0) AS verified_paid
        FROM bookings b
        LEFT JOIN booking_rooms br ON br.booking_id = b.booking_id
        LEFT JOIN rooms r ON r.room_id = br.room_id
        LEFT JOIN room_types rt ON rt.room_type_id = r.room_type_id
        LEFT JOIN payments p ON p.booking_id = b.booking_id
        WHERE b.check_out = :dt
          AND b.booking_status = "checked_in"
        GROUP BY b.booking_id
        ORDER BY b.check_out ASC, r.room_number ASC
    ');
    $stmt->execute([':dt' => $date]);
    return $stmt->fetchAll();
}

/**
 * Retrieve overdue departures: checked-in guests whose scheduled check-out date has passed.
 */
function get_overdue_departures(PDO $pdo, ?string $date = null): array
{
    $date = $date ?: date('Y-m-d');
    $stmt = $pdo->prepare('
        SELECT
            b.*,
            r.room_number,
            rt.type_name,
            COALESCE(SUM(CASE WHEN p.payment_status = "verified" THEN p.amount ELSE 0 END), 0) AS verified_paid,
            DATEDIFF(:dt, b.check_out) AS days_overdue
        FROM bookings b
        LEFT JOIN booking_rooms br ON br.booking_id = b.booking_id
        LEFT JOIN rooms r ON r.room_id = br.room_id
        LEFT JOIN room_types rt ON rt.room_type_id = r.room_type_id
        LEFT JOIN payments p ON p.booking_id = b.booking_id
        WHERE b.check_out < :dt
          AND b.booking_status = "checked_in"
        GROUP BY b.booking_id
        ORDER BY b.check_out ASC, r.room_number ASC
    ');
    $stmt->execute([':dt' => $date]);
    return $stmt->fetchAll();
}

/**
 * Retrieve all currently checked-in (in-house) guests.
 */
function get_in_house_guests(PDO $pdo): array
{
    $stmt = $pdo->query('
        SELECT
            b.*,
            r.room_number,
            rt.type_name,
            COALESCE(SUM(CASE WHEN p.payment_status = "verified" THEN p.amount ELSE 0 END), 0) AS verified_paid
        FROM bookings b
        LEFT JOIN booking_rooms br ON br.booking_id = b.booking_id
        LEFT JOIN rooms r ON r.room_id = br.room_id
        LEFT JOIN room_types rt ON rt.room_type_id = r.room_type_id
        LEFT JOIN payments p ON p.booking_id = b.booking_id
        WHERE b.booking_status = "checked_in"
        GROUP BY b.booking_id
        ORDER BY b.check_out ASC, r.room_number ASC
    ');
    return $stmt->fetchAll();
}

/**
 * Retrieve all physical rooms with current occupancy and housekeeping state.
 */
function get_rooms_operational_board(PDO $pdo): array
{
    $stmt = $pdo->query('
        SELECT
            r.*,
            rt.type_name,
            rt.price_per_night,
            au.full_name AS hk_updated_by_name,
            occ.booking_id AS occupied_booking_id,
            occ.booking_reference AS occupied_ref,
            occ.guest_name AS occupied_guest,
            occ.check_out AS occupied_check_out,
            res.booking_id AS reserved_today_id,
            res.booking_reference AS reserved_today_ref,
            res.guest_name AS reserved_today_guest
        FROM rooms r
        JOIN room_types rt ON rt.room_type_id = r.room_type_id
        LEFT JOIN admin_users au ON au.admin_id = r.housekeeping_updated_by
        LEFT JOIN (
            SELECT br.room_id, b.booking_id, b.booking_reference, b.guest_name, b.check_out
            FROM booking_rooms br
            JOIN bookings b ON b.booking_id = br.booking_id
            WHERE b.booking_status = "checked_in"
        ) occ ON occ.room_id = r.room_id
        LEFT JOIN (
            SELECT br.room_id, b.booking_id, b.booking_reference, b.guest_name
            FROM booking_rooms br
            JOIN bookings b ON b.booking_id = br.booking_id
            WHERE b.booking_status IN ("pending", "confirmed")
              AND b.check_in <= CURDATE()
              AND b.check_out > CURDATE()
            LIMIT 1
        ) res ON res.room_id = r.room_id
        ORDER BY rt.type_name ASC, r.room_number ASC
    ');
    return $stmt->fetchAll();
}

/**
 * Retrieve aggregated guest directory from existing booking records.
 */
function get_guest_history_list(PDO $pdo, string $search = ''): array
{
    $sql = '
        SELECT
            LOWER(TRIM(b.guest_email)) AS guest_key,
            MAX(b.guest_name) AS guest_name,
            MAX(b.guest_email) AS guest_email,
            MAX(b.guest_phone) AS guest_phone,
            COUNT(DISTINCT b.booking_id) AS total_bookings,
            SUM(CASE WHEN b.booking_status = "completed" THEN 1 ELSE 0 END) AS completed_stays,
            SUM(CASE WHEN b.booking_status = "checked_in" THEN 1 ELSE 0 END) AS active_stays,
            SUM(CASE WHEN b.booking_status != "cancelled" THEN b.total_amount ELSE 0 END) AS total_billed,
            COALESCE(SUM(vp.verified_sum), 0) AS total_paid,
            MAX(b.created_at) AS last_booking_at
        FROM bookings b
        LEFT JOIN (
            SELECT booking_id, SUM(amount) AS verified_sum
            FROM payments
            WHERE payment_status = "verified"
            GROUP BY booking_id
        ) vp ON vp.booking_id = b.booking_id
        WHERE 1=1
    ';
    $params = [];
    if ($search !== '') {
        $sql .= ' AND (b.guest_name LIKE :q OR b.guest_email LIKE :q OR b.guest_phone LIKE :q OR b.booking_reference LIKE :q)';
        $params[':q'] = '%' . $search . '%';
    }
    $sql .= ' GROUP BY LOWER(TRIM(b.guest_email)) ORDER BY last_booking_at DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/**
 * Retrieve complete stay and payment history for a specific guest email.
 */
function get_guest_profile(PDO $pdo, string $email): array
{
    $email = strtolower(trim($email));
    if ($email === '') {
        return ['reservations' => [], 'payments' => []];
    }

    $bStmt = $pdo->prepare('
        SELECT
            b.*,
            r.room_number,
            rt.type_name,
            COALESCE(SUM(CASE WHEN p.payment_status = "verified" THEN p.amount ELSE 0 END), 0) AS verified_paid
        FROM bookings b
        LEFT JOIN booking_rooms br ON br.booking_id = b.booking_id
        LEFT JOIN rooms r ON r.room_id = br.room_id
        LEFT JOIN room_types rt ON rt.room_type_id = r.room_type_id
        LEFT JOIN payments p ON p.booking_id = b.booking_id
        WHERE LOWER(TRIM(b.guest_email)) = :email
        GROUP BY b.booking_id
        ORDER BY b.check_in DESC, b.created_at DESC
    ');
    $bStmt->execute([':email' => $email]);
    $reservations = $bStmt->fetchAll();

    $pStmt = $pdo->prepare('
        SELECT
            p.*,
            b.booking_reference,
            pm.method_name AS channel_name
        FROM payments p
        JOIN bookings b ON b.booking_id = p.booking_id
        LEFT JOIN payment_methods pm ON pm.payment_method_id = p.payment_method_id
        WHERE LOWER(TRIM(b.guest_email)) = :email
        ORDER BY p.created_at DESC
    ');
    $pStmt->execute([':email' => $email]);
    $payments = $pStmt->fetchAll();

    return [
        'reservations' => $reservations,
        'payments'     => $payments,
    ];
}

/**
 * Retrieve operational audit logs for a booking.
 */
function get_booking_operation_logs(PDO $pdo, int $bookingId): array
{
    try {
        $stmt = $pdo->prepare('
            SELECT ol.*, au.full_name AS staff_name, r.room_number
            FROM operation_logs ol
            LEFT JOIN admin_users au ON au.admin_id = ol.admin_id
            LEFT JOIN rooms r ON r.room_id = ol.room_id
            WHERE ol.booking_id = :id
            ORDER BY ol.created_at DESC, ol.log_id DESC
        ');
        $stmt->execute([':id' => $bookingId]);
        return $stmt->fetchAll();
    } catch (Exception $e) {
        error_log('get_booking_operation_logs error: ' . $e->getMessage());
        return [];
    }
}

/**
 * Deactivate a room (set status = 'inactive'). The room remains in the database
 * with all history intact and can be reactivated later. Cannot deactivate while
 * a guest is checked in.
 */
function deactivate_room(PDO $pdo, int $roomId, int $adminId, string $notes = ''): array
{
    $notes = trim($notes);

    try {
        $pdo->beginTransaction();

        // Lock the room row
        $lockStmt = $pdo->prepare('SELECT room_id, room_number, status FROM rooms WHERE room_id = :rid FOR UPDATE');
        $lockStmt->execute([':rid' => $roomId]);
        $room = $lockStmt->fetch();

        if (!$room) {
            $pdo->rollBack();
            return ['success' => false, 'error' => 'Room not found.'];
        }

        if ($room['status'] === 'inactive') {
            $pdo->rollBack();
            return ['success' => false, 'error' => 'Room ' . $room['room_number'] . ' is already inactive.'];
        }

        // Cannot deactivate while occupied
        $occStmt = $pdo->prepare('
            SELECT COUNT(*)
            FROM booking_rooms br
            JOIN bookings b ON b.booking_id = br.booking_id
            WHERE br.room_id = :rid AND b.booking_status = "checked_in"
        ');
        $occStmt->execute([':rid' => $roomId]);
        if ((int)$occStmt->fetchColumn() > 0) {
            $pdo->rollBack();
            return ['success' => false, 'error' => 'Cannot deactivate Room ' . $room['room_number'] . ' while a guest is checked in.'];
        }

        $stmt = $pdo->prepare('UPDATE rooms SET status = "inactive", notes = :notes WHERE room_id = :rid');
        $stmt->execute([
            ':notes' => $notes !== '' ? $notes : null,
            ':rid'   => $roomId,
        ]);

        $pdo->commit();
        log_operation($pdo, 'room_deactivated', null, $roomId, $adminId, 'Room ' . $room['room_number'] . ' deactivated' . ($notes !== '' ? ' — ' . $notes : ''));
        return ['success' => true, 'room_number' => $room['room_number'], 'error' => null];
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('deactivate_room error: ' . $e->getMessage());
        return ['success' => false, 'error' => 'Database error while deactivating room.'];
    }
}

/**
 * Reactivate an inactive room (set status = 'active').
 */
function reactivate_room(PDO $pdo, int $roomId, int $adminId, string $notes = ''): array
{
    $notes = trim($notes);

    try {
        $pdo->beginTransaction();

        $lockStmt = $pdo->prepare('SELECT room_id, room_number, status FROM rooms WHERE room_id = :rid FOR UPDATE');
        $lockStmt->execute([':rid' => $roomId]);
        $room = $lockStmt->fetch();

        if (!$room) {
            $pdo->rollBack();
            return ['success' => false, 'error' => 'Room not found.'];
        }

        if ($room['status'] !== 'inactive') {
            $pdo->rollBack();
            return ['success' => false, 'error' => 'Room ' . $room['room_number'] . ' is not inactive.'];
        }

        $stmt = $pdo->prepare('UPDATE rooms SET status = "active", notes = :notes WHERE room_id = :rid');
        $stmt->execute([
            ':notes' => $notes !== '' ? $notes : null,
            ':rid'   => $roomId,
        ]);

        $pdo->commit();
        log_operation($pdo, 'room_reactivated', null, $roomId, $adminId, 'Room ' . $room['room_number'] . ' reactivated' . ($notes !== '' ? ' — ' . $notes : ''));
        return ['success' => true, 'room_number' => $room['room_number'], 'error' => null];
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('reactivate_room error: ' . $e->getMessage());
        return ['success' => false, 'error' => 'Database error while reactivating room.'];
    }
}

/**
 * Permanently delete a room. Only allowed when the room has never been used:
 * no booking_rooms references, no operation_logs references, and no payments.
 * Never uses cascading deletion that would destroy bookings or financial records.
 * Restricted to administrators.
 */
function delete_room(PDO $pdo, int $roomId, int $adminId): array
{
    try {
        $pdo->beginTransaction();

        // Verify room exists
        $roomStmt = $pdo->prepare('SELECT room_id, room_number, status FROM rooms WHERE room_id = :rid FOR UPDATE');
        $roomStmt->execute([':rid' => $roomId]);
        $room = $roomStmt->fetch();

        if (!$room) {
            $pdo->rollBack();
            return ['success' => false, 'error' => 'Room not found.'];
        }

        $roomNumber = $room['room_number'];

        // Check for booking references (FK RESTRICT would also block, but we check first for a clean error)
        $brStmt = $pdo->prepare('SELECT COUNT(*) FROM booking_rooms WHERE room_id = :rid');
        $brStmt->execute([':rid' => $roomId]);
        $bookingRefs = (int)$brStmt->fetchColumn();
        if ($bookingRefs > 0) {
            $pdo->rollBack();
            return ['success' => false, 'error' => 'Cannot delete Room ' . $roomNumber . ': it has existing booking records. Use deactivate instead.'];
        }

        // Check for operational history
        $olStmt = $pdo->prepare('SELECT COUNT(*) FROM operation_logs WHERE room_id = :rid');
        $olStmt->execute([':rid' => $roomId]);
        $opRefs = (int)$olStmt->fetchColumn();
        if ($opRefs > 0) {
            $pdo->rollBack();
            return ['success' => false, 'error' => 'Cannot delete Room ' . $roomNumber . ': it has operational history. Use deactivate instead.'];
        }

        // Check if occupied
        $occStmt = $pdo->prepare('
            SELECT COUNT(*) FROM booking_rooms br
            JOIN bookings b ON b.booking_id = br.booking_id
            WHERE br.room_id = :rid AND b.booking_status = "checked_in"
        ');
        $occStmt->execute([':rid' => $roomId]);
        if ((int)$occStmt->fetchColumn() > 0) {
            $pdo->rollBack();
            return ['success' => false, 'error' => 'Cannot delete Room ' . $roomNumber . ' while a guest is checked in.'];
        }

        $stmt = $pdo->prepare('DELETE FROM rooms WHERE room_id = :rid');
        $stmt->execute([':rid' => $roomId]);

        $pdo->commit();
        log_operation($pdo, 'room_deleted', null, null, $adminId, 'Room ' . $roomNumber . ' permanently deleted');
        return ['success' => true, 'room_number' => $roomNumber, 'error' => null];
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('delete_room error: ' . $e->getMessage());
        return ['success' => false, 'error' => 'Database error while deleting room.'];
    }
}

/**
 * Update a room's number. Preserves the room ID and all foreign-key relationships.
 * Historical bookings continue referencing the same room record.
 * Validates that the new room number is not already assigned to another room.
 */
function update_room_number(PDO $pdo, int $roomId, string $newRoomNumber, int $adminId): array
{
    $newRoomNumber = trim($newRoomNumber);

    if ($newRoomNumber === '') {
        return ['success' => false, 'error' => 'Room number is required.'];
    }

    try {
        $pdo->beginTransaction();

        // Verify room exists and get current number
        $roomStmt = $pdo->prepare('SELECT room_id, room_number, status FROM rooms WHERE room_id = :rid FOR UPDATE');
        $roomStmt->execute([':rid' => $roomId]);
        $room = $roomStmt->fetch();

        if (!$room) {
            $pdo->rollBack();
            return ['success' => false, 'error' => 'Room not found.'];
        }

        $oldRoomNumber = $room['room_number'];

        // No change needed
        if ($oldRoomNumber === $newRoomNumber) {
            $pdo->rollBack();
            return ['success' => false, 'error' => 'The new room number is the same as the current one.'];
        }

        // Validate uniqueness
        $checkStmt = $pdo->prepare('SELECT COUNT(*) FROM rooms WHERE room_number = :rn AND room_id != :rid');
        $checkStmt->execute([':rn' => $newRoomNumber, ':rid' => $roomId]);
        if ((int)$checkStmt->fetchColumn() > 0) {
            $pdo->rollBack();
            return ['success' => false, 'error' => 'Room number "' . $newRoomNumber . '" is already assigned to another room.'];
        }

        $stmt = $pdo->prepare('UPDATE rooms SET room_number = :rn WHERE room_id = :rid');
        $stmt->execute([':rn' => $newRoomNumber, ':rid' => $roomId]);

        $pdo->commit();
        log_operation($pdo, 'room_number_changed', null, $roomId, $adminId, 'Room number changed from "' . $oldRoomNumber . '" to "' . $newRoomNumber . '"');
        return ['success' => true, 'room_number' => $newRoomNumber, 'old_room_number' => $oldRoomNumber, 'error' => null];
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('update_room_number error: ' . $e->getMessage());
        return ['success' => false, 'error' => 'Database error while updating room number.'];
    }
}
