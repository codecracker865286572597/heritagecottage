<?php
/**
 * Payment & Ledger Helper Functions
 * Heritage Cottage Hotel Management System
 * 
 * Provides unified financial calculations, payment recording, and verification workflows.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/helpers.php';

/**
 * Determine payment status based on verified payments vs stay amount.
 * 
 * @param float $totalAmount Total stay cost
 * @param float $verifiedPaid Total verified payments
 * @param bool $hasPending Whether any payments are pending verification
 * @return array Status details (code, label, badge_class, has_pending)
 */
function calculate_payment_status(float $totalAmount, float $verifiedPaid, bool $hasPending = false): array {
    $code = 'unpaid';
    $label = 'Unpaid';
    $badgeClass = 'badge-inactive';

    if ($totalAmount <= 0) {
        $code = 'complimentary';
        $label = 'Complimentary';
        $badgeClass = 'badge-active';
    } elseif ($verifiedPaid >= $totalAmount) {
        $code = ($verifiedPaid > $totalAmount) ? 'overpaid' : 'paid';
        $label = ($verifiedPaid > $totalAmount) ? 'Overpaid' : 'Paid in Full';
        $badgeClass = 'badge-active';
    } elseif ($verifiedPaid > 0) {
        $code = 'partial';
        $label = 'Partially Paid';
        $badgeClass = 'badge-maintenance';
    }

    return [
        'code'        => $code,
        'label'       => $label,
        'badge_class' => $badgeClass,
        'has_pending' => $hasPending
    ];
}

/**
 * Retrieve a complete financial summary for a booking.
 * 
 * @param PDO $pdo
 * @param int $bookingId
 * @return array Financial breakdown or empty if not found
 */
function get_booking_payment_summary(PDO $pdo, int $bookingId): array {
    $stmt = $pdo->prepare('
        SELECT 
            b.booking_id,
            b.booking_reference,
            b.total_amount,
            b.booking_status,
            COALESCE(SUM(CASE WHEN p.payment_status = "verified" THEN p.amount ELSE 0 END), 0) AS total_verified_paid,
            COALESCE(SUM(CASE WHEN p.payment_status = "pending" THEN p.amount ELSE 0 END), 0) AS total_pending_amount,
            COUNT(CASE WHEN p.payment_status = "pending" THEN 1 END) AS pending_count,
            COUNT(p.payment_id) AS total_payment_records
        FROM bookings b
        LEFT JOIN payments p ON p.booking_id = b.booking_id
        WHERE b.booking_id = :id
        GROUP BY b.booking_id
    ');
    $stmt->execute([':id' => $bookingId]);
    $summary = $stmt->fetch();

    if (!$summary) {
        return [];
    }

    $totalAmount  = round((float)$summary['total_amount'], 2);
    $verifiedPaid = round((float)$summary['total_verified_paid'], 2);
    $balance      = max(0.00, round($totalAmount - $verifiedPaid, 2));
    $hasPending   = ((int)$summary['pending_count'] > 0);

    $statusInfo = calculate_payment_status($totalAmount, $verifiedPaid, $hasPending);

    return [
        'booking_id'          => (int)$summary['booking_id'],
        'booking_reference'   => $summary['booking_reference'],
        'booking_status'      => $summary['booking_status'],
        'total_amount'        => $totalAmount,
        'total_verified_paid' => $verifiedPaid,
        'total_pending'       => (float)$summary['total_pending_amount'],
        'balance_remaining'   => $balance,
        'pending_count'       => (int)$summary['pending_count'],
        'records_count'       => (int)$summary['total_payment_records'],
        'status_code'         => $statusInfo['code'],
        'status_label'        => $statusInfo['label'],
        'badge_class'         => $statusInfo['badge_class'],
        'has_pending'         => $hasPending
    ];
}

/**
 * Record a payment against a booking.
 * 
 * @param PDO $pdo
 * @param array $data Payment details
 * @return array Result [success => bool, payment_id => int|null, error => string|null]
 */
function record_booking_payment(PDO $pdo, array $data): array {
    $bookingId  = (int)($data['booking_id'] ?? 0);
    $amount     = filter_var($data['amount'] ?? 0, FILTER_VALIDATE_FLOAT);
    $method     = $data['payment_method'] ?? 'cash';
    $methodId   = !empty($data['payment_method_id']) ? (int)$data['payment_method_id'] : null;
    $reference  = trim($data['transaction_reference'] ?? '');
    $status     = $data['payment_status'] ?? 'pending';
    $notes      = trim($data['notes'] ?? '');
    $recordedBy = !empty($data['recorded_by']) ? (int)$data['recorded_by'] : null;
    $verifiedBy = !empty($data['verified_by']) ? (int)$data['verified_by'] : null;
    $paymentDate = !empty($data['payment_date']) ? $data['payment_date'] : null;

    $validMethods = ['cash', 'mobile_money', 'bank_transfer'];
    $validStatuses = ['pending', 'verified', 'failed', 'refunded', 'cancelled'];

    if ($bookingId <= 0) {
        return ['success' => false, 'error' => 'Invalid booking ID.'];
    }
    if ($amount === false || $amount <= 0) {
        return ['success' => false, 'error' => 'Payment amount must be greater than zero.'];
    }
    if (!in_array($method, $validMethods, true)) {
        return ['success' => false, 'error' => 'Invalid payment method selected.'];
    }
    if (!in_array($status, $validStatuses, true)) {
        return ['success' => false, 'error' => 'Invalid payment status selected.'];
    }

    if ($status === 'verified') {
        if (!$paymentDate) {
            $paymentDate = date('Y-m-d H:i:s');
        }
        if (!$verifiedBy && $recordedBy) {
            $verifiedBy = $recordedBy;
        }
    } else {
        $verifiedBy = null;
    }

    try {
        $stmt = $pdo->prepare('
            INSERT INTO payments (
                booking_id, amount, payment_method, payment_method_id,
                transaction_reference, payment_status, payment_date,
                verified_by, recorded_by, notes
            ) VALUES (
                :booking_id, :amount, :method, :method_id,
                :ref, :status, :payment_date,
                :verified_by, :recorded_by, :notes
            )
        ');

        $stmt->execute([
            ':booking_id'    => $bookingId,
            ':amount'        => $amount,
            ':method'        => $method,
            ':method_id'     => $methodId,
            ':ref'           => $reference !== '' ? $reference : null,
            ':status'        => $status,
            ':payment_date'  => $paymentDate,
            ':verified_by'   => $verifiedBy,
            ':recorded_by'   => $recordedBy,
            ':notes'         => $notes !== '' ? $notes : null
        ]);

        $paymentId = (int)$pdo->lastInsertId();

        return [
            'success'    => true,
            'payment_id' => $paymentId,
            'error'      => null
        ];
    } catch (PDOException $e) {
        error_log('record_booking_payment error: ' . $e->getMessage());
        return ['success' => false, 'error' => 'Database error while saving payment record.'];
    }
}

/**
 * Verify a pending payment record.
 * 
 * @param PDO $pdo
 * @param int $paymentId
 * @param int $verifierAdminId
 * @param int|null $bookingId Optional safety check
 * @return bool
 */
function verify_payment(PDO $pdo, int $paymentId, int $verifierAdminId, ?int $bookingId = null): bool {
    try {
        $sql = '
            UPDATE payments 
            SET payment_status = "verified",
                verified_by = :admin_id,
                payment_date = NOW()
            WHERE payment_id = :pid AND payment_status != "verified"
        ';
        $params = [
            ':admin_id' => $verifierAdminId,
            ':pid'      => $paymentId
        ];

        if ($bookingId !== null) {
            $sql .= ' AND booking_id = :bid';
            $params[':bid'] = $bookingId;
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->rowCount() > 0;
    } catch (PDOException $e) {
        error_log('verify_payment error: ' . $e->getMessage());
        return false;
    }
}

/**
 * Reject an unverified or invalid payment record.
 * 
 * @param PDO $pdo
 * @param int $paymentId
 * @param int $adminId
 * @param string $reason
 * @param int|null $bookingId Optional safety check
 * @return bool
 */
function reject_payment(PDO $pdo, int $paymentId, int $adminId, string $reason = '', ?int $bookingId = null): bool {
    try {
        $appendNote = "\n[Rejected " . date('Y-m-d H:i') . "]: " . ($reason !== '' ? $reason : 'Unverified/invalid transaction');

        $sql = '
            UPDATE payments 
            SET payment_status = "failed",
                verified_by = :admin_id,
                notes = CONCAT(COALESCE(notes, ""), :note)
            WHERE payment_id = :pid AND payment_status != "verified"
        ';
        $params = [
            ':admin_id' => $adminId,
            ':note'     => $appendNote,
            ':pid'      => $paymentId
        ];

        if ($bookingId !== null) {
            $sql .= ' AND booking_id = :bid';
            $params[':bid'] = $bookingId;
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->rowCount() > 0;
    } catch (PDOException $e) {
        error_log('reject_payment error: ' . $e->getMessage());
        return false;
    }
}

/**
 * Cancel / void an unverified pending payment.
 * Preserves the record in the ledger for complete financial auditability.
 * 
 * @param PDO $pdo
 * @param int $paymentId
 * @param int $adminId Staff member cancelling the payment
 * @param string $reason Mandatory reason for cancellation
 * @param int|null $bookingId Optional booking ID for ownership safety
 * @return array [success => bool, error => string|null]
 */
function cancel_payment(PDO $pdo, int $paymentId, int $adminId, string $reason, ?int $bookingId = null): array {
    $reason = trim($reason);
    if (empty($reason)) {
        return ['success' => false, 'error' => 'A cancellation reason is required to void this payment.'];
    }

    try {
        $chkSql = 'SELECT payment_status FROM payments WHERE payment_id = :id';
        $params = [':id' => $paymentId];
        if ($bookingId !== null) {
            $chkSql .= ' AND booking_id = :bid';
            $params[':bid'] = $bookingId;
        }
        $chk = $pdo->prepare($chkSql);
        $chk->execute($params);
        $status = $chk->fetchColumn();

        if (!$status) {
            return ['success' => false, 'error' => 'Payment record not found.'];
        }

        if ($status === 'verified') {
            return ['success' => false, 'error' => 'Security Violation: Verified payments cannot be cancelled. Record a refund if a reversal is needed.'];
        }

        if ($status === 'cancelled') {
            return ['success' => false, 'error' => 'This payment has already been cancelled.'];
        }

        // Fetch staff name for audit note
        $adminStmt = $pdo->prepare('SELECT full_name FROM admin_users WHERE admin_id = :aid');
        $adminStmt->execute([':aid' => $adminId]);
        $adminName = $adminStmt->fetchColumn() ?: 'Staff #' . $adminId;

        $appendNote = "\n[Cancelled " . date('Y-m-d H:i') . " by " . $adminName . "]: Reason - " . $reason;

        $sql = '
            UPDATE payments 
            SET payment_status = "cancelled",
                verified_by = :admin_id,
                notes = CONCAT(COALESCE(notes, ""), :note)
            WHERE payment_id = :pid AND payment_status = "pending"
        ';
        $updateStmt = $pdo->prepare($sql);
        $updateStmt->execute([
            ':admin_id' => $adminId,
            ':note'     => $appendNote,
            ':pid'      => $paymentId
        ]);

        return ['success' => $updateStmt->rowCount() > 0, 'error' => null];
    } catch (PDOException $e) {
        error_log('cancel_payment error: ' . $e->getMessage());
        return ['success' => false, 'error' => 'Database error while cancelling payment.'];
    }
}

/**
 * Retrieve global payment KPIs for admin dashboard.
 * 
 * @param PDO $pdo
 * @return array
 */
function get_payment_kpis(PDO $pdo): array {
    try {
        // Total verified revenue
        $revStmt = $pdo->query('
            SELECT COALESCE(SUM(amount), 0) FROM payments WHERE payment_status = "verified"
        ');
        $totalRevenue = (float)$revStmt->fetchColumn();

        // Pending payments awaiting verification
        $pendingStmt = $pdo->query('
            SELECT 
                COUNT(*) as count,
                COALESCE(SUM(amount), 0) as amount
            FROM payments 
            WHERE payment_status = "pending"
        ');
        $pendingData = $pendingStmt->fetch();

        // Total outstanding balance across active bookings (pending or confirmed)
        $balStmt = $pdo->query('
            SELECT 
                SUM(GREATEST(0, b.total_amount - COALESCE(vp.verified_sum, 0))) AS total_outstanding,
                SUM(CASE WHEN COALESCE(vp.verified_sum, 0) = 0 THEN 1 ELSE 0 END) AS unpaid_bookings_count,
                SUM(CASE WHEN COALESCE(vp.verified_sum, 0) > 0 AND COALESCE(vp.verified_sum, 0) < b.total_amount THEN 1 ELSE 0 END) AS partial_bookings_count,
                SUM(CASE WHEN COALESCE(vp.verified_sum, 0) >= b.total_amount THEN 1 ELSE 0 END) AS paid_bookings_count
            FROM bookings b
            LEFT JOIN (
                SELECT booking_id, SUM(amount) AS verified_sum
                FROM payments
                WHERE payment_status = "verified"
                GROUP BY booking_id
            ) vp ON vp.booking_id = b.booking_id
            WHERE b.booking_status IN ("pending", "confirmed", "checked_in")
        ');
        $balData = $balStmt->fetch();

        return [
            'total_revenue'         => $totalRevenue,
            'pending_verifications' => (int)($pendingData['count'] ?? 0),
            'pending_amount'        => (float)($pendingData['amount'] ?? 0),
            'total_outstanding'     => (float)($balData['total_outstanding'] ?? 0),
            'unpaid_count'          => (int)($balData['unpaid_bookings_count'] ?? 0),
            'partial_count'         => (int)($balData['partial_bookings_count'] ?? 0),
            'paid_count'            => (int)($balData['paid_bookings_count'] ?? 0),
        ];
    } catch (PDOException $e) {
        error_log('get_payment_kpis error: ' . $e->getMessage());
        return [
            'total_revenue'         => 0.0,
            'pending_verifications' => 0,
            'pending_amount'        => 0.0,
            'total_outstanding'     => 0.0,
            'unpaid_count'          => 0,
            'partial_count'         => 0,
            'paid_count'            => 0,
        ];
    }
}
