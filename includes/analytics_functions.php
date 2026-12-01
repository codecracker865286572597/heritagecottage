<?php
/**
 * Business Intelligence, Reports & Analytics Engine
 * Heritage Cottage Hotel Management System
 *
 * All calculations use authoritative server-side database records.
 * Only verified payments (payment_status = 'verified') count as collected revenue.
 * Historical occupancy is computed using room-nights over the selected period.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/helpers.php';

/**
 * Resolve a date preset or custom date range with strict server-side validation.
 *
 * @return array{preset:string,label:string,start_date:string,end_date:string,days:int}
 */
function resolve_report_date_range(string $preset = 'this_month', ?string $customStart = null, ?string $customEnd = null): array
{
    $today = date('Y-m-d');
    $allowedPresets = [
        'today', 'yesterday',
        'this_week', 'last_week',
        'this_month', 'last_month',
        'this_year', 'last_year',
        'custom'
    ];
    if (!in_array($preset, $allowedPresets, true)) {
        $preset = 'this_month';
    }

    switch ($preset) {
        case 'today':
            $start = $today;
            $end   = $today;
            $label = 'Today (' . date('d M Y', strtotime($today)) . ')';
            break;

        case 'yesterday':
            $yest  = date('Y-m-d', strtotime('-1 day'));
            $start = $yest;
            $end   = $yest;
            $label = 'Yesterday (' . date('d M Y', strtotime($yest)) . ')';
            break;

        case 'this_week':
            $start = date('Y-m-d', strtotime('monday this week'));
            $end   = $today;
            $label = 'This Week (' . date('d M', strtotime($start)) . ' – ' . date('d M Y', strtotime($end)) . ')';
            break;

        case 'last_week':
            $start = date('Y-m-d', strtotime('monday last week'));
            $end   = date('Y-m-d', strtotime('sunday last week'));
            $label = 'Last Week (' . date('d M', strtotime($start)) . ' – ' . date('d M Y', strtotime($end)) . ')';
            break;

        case 'last_month':
            $start = date('Y-m-01', strtotime('first day of last month'));
            $end   = date('Y-m-t', strtotime('last day of last month'));
            $label = 'Last Month (' . date('M Y', strtotime($start)) . ')';
            break;

        case 'this_year':
            $start = date('Y-01-01');
            $end   = $today;
            $label = 'This Year (' . date('Y') . ')';
            break;

        case 'last_year':
            $lastYr = (int)date('Y') - 1;
            $start  = $lastYr . '-01-01';
            $end    = $lastYr . '-12-31';
            $label  = 'Last Year (' . $lastYr . ')';
            break;

        case 'custom':
            $s = trim((string)$customStart);
            $e = trim((string)$customEnd);
            $sValid = preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) && strtotime($s) !== false;
            $eValid = preg_match('/^\d{4}-\d{2}-\d{2}$/', $e) && strtotime($e) !== false;
            if ($sValid && $eValid && $s <= $e) {
                $start = $s;
                $end   = $e;
                $label = 'Custom (' . date('d M Y', strtotime($start)) . ' – ' . date('d M Y', strtotime($end)) . ')';
            } else {
                $preset = 'this_month';
                $start  = date('Y-m-01');
                $end    = $today;
                $label  = 'This Month (' . date('M Y') . ')';
            }
            break;

        case 'this_month':
        default:
            $preset = 'this_month';
            $start  = date('Y-m-01');
            $end    = $today;
            $label  = 'This Month (' . date('M Y') . ')';
            break;
    }

    $days = max(1, (int)(new DateTime($start))->diff(new DateTime($end))->days + 1);

    return [
        'preset'     => $preset,
        'label'      => $label,
        'start_date' => $start,
        'end_date'   => $end,
        'days'       => $days,
    ];
}

/**
 * Booking statistics, status distribution, and trends (daily/weekly/monthly) within the selected creation window.
 */
function get_booking_analytics(PDO $pdo, string $startDate, string $endDate, string $granularity = 'daily'): array
{
    $stmt = $pdo->prepare('
        SELECT
            COUNT(*) AS total_bookings,
            SUM(CASE WHEN booking_status = "confirmed" THEN 1 ELSE 0 END) AS confirmed_bookings,
            SUM(CASE WHEN booking_status = "pending" THEN 1 ELSE 0 END) AS pending_bookings,
            SUM(CASE WHEN booking_status = "checked_in" THEN 1 ELSE 0 END) AS checked_in_bookings,
            SUM(CASE WHEN booking_status = "completed" THEN 1 ELSE 0 END) AS completed_bookings,
            SUM(CASE WHEN booking_status = "cancelled" THEN 1 ELSE 0 END) AS cancelled_bookings,
            COALESCE(SUM(CASE WHEN booking_status != "cancelled" THEN total_amount ELSE 0 END), 0) AS total_booking_value,
            COALESCE(AVG(CASE WHEN booking_status != "cancelled" THEN DATEDIFF(check_out, check_in) END), 0) AS avg_stay_nights
        FROM bookings
        WHERE DATE(created_at) BETWEEN :start AND :end
    ');
    $stmt->execute([':start' => $startDate, ':end' => $endDate]);
    $row = $stmt->fetch() ?: [];

    $upcomingArrivals = (int)$pdo->query('
        SELECT COUNT(*) FROM bookings
        WHERE check_in >= CURDATE() AND booking_status IN ("pending", "confirmed")
    ')->fetchColumn();

    if ($granularity === 'monthly') {
        $groupExpr = 'DATE_FORMAT(created_at, "%Y-%m")';
    } elseif ($granularity === 'weekly') {
        $groupExpr = 'DATE_FORMAT(created_at, "%x-W%v")';
    } else {
        $groupExpr = 'DATE(created_at)';
    }

    $trendStmt = $pdo->prepare("
        SELECT
            {$groupExpr} AS trend_date,
            COUNT(*) AS bookings_count,
            COALESCE(SUM(CASE WHEN booking_status != 'cancelled' THEN total_amount ELSE 0 END), 0) AS booking_value
        FROM bookings
        WHERE DATE(created_at) BETWEEN :start AND :end
        GROUP BY {$groupExpr}
        ORDER BY MIN(created_at) ASC
    ");
    $trendStmt->execute([':start' => $startDate, ':end' => $endDate]);

    return [
        'total_bookings'      => (int)($row['total_bookings'] ?? 0),
        'confirmed_bookings'  => (int)($row['confirmed_bookings'] ?? 0),
        'pending_bookings'    => (int)($row['pending_bookings'] ?? 0),
        'checked_in_bookings' => (int)($row['checked_in_bookings'] ?? 0),
        'completed_bookings'  => (int)($row['completed_bookings'] ?? 0),
        'cancelled_bookings'  => (int)($row['cancelled_bookings'] ?? 0),
        'upcoming_arrivals'   => $upcomingArrivals,
        'total_booking_value' => round((float)($row['total_booking_value'] ?? 0), 2),
        'avg_stay_nights'     => round((float)($row['avg_stay_nights'] ?? 0), 1),
        'daily_trend'         => $trendStmt->fetchAll(),
    ];
}

/**
 * Paginated booking performance list for Booking Reports table.
 */
function get_booking_performance_list(PDO $pdo, string $startDate, string $endDate, int $page = 1, int $perPage = 15): array
{
    $page    = max(1, $page);
    $perPage = max(1, min(100, $perPage));
    $offset  = ($page - 1) * $perPage;

    $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM bookings WHERE DATE(created_at) BETWEEN :start AND :end');
    $cntStmt->execute([':start' => $startDate, ':end' => $endDate]);
    $totalRows = (int)$cntStmt->fetchColumn();

    $stmt = $pdo->prepare('
        SELECT
            b.booking_id,
            b.booking_reference,
            b.guest_name,
            b.created_at,
            b.check_in,
            b.check_out,
            b.booking_status,
            b.total_amount,
            GROUP_CONCAT(DISTINCT CONCAT(rt.type_name, " (#", r.room_number, ")") SEPARATOR ", ") AS room_label,
            COALESCE(vp.verified_sum, 0) AS verified_paid,
            COALESCE(vp.pending_cnt, 0) AS pending_cnt
        FROM bookings b
        LEFT JOIN booking_rooms br ON br.booking_id = b.booking_id
        LEFT JOIN rooms r ON r.room_id = br.room_id
        LEFT JOIN room_types rt ON rt.room_type_id = r.room_type_id
        LEFT JOIN (
            SELECT
                booking_id,
                GREATEST(0,
                    SUM(CASE WHEN payment_status = "verified" THEN amount ELSE 0 END) -
                    SUM(CASE WHEN payment_status = "refunded" THEN amount ELSE 0 END)
                ) AS verified_sum,
                COUNT(CASE WHEN payment_status = "pending" THEN 1 END) AS pending_cnt
            FROM payments
            GROUP BY booking_id
        ) vp ON vp.booking_id = b.booking_id
        WHERE DATE(b.created_at) BETWEEN :start AND :end
        GROUP BY b.booking_id
        ORDER BY b.created_at DESC
        LIMIT :lim OFFSET :off
    ');
    $stmt->bindValue(':start', $startDate, PDO::PARAM_STR);
    $stmt->bindValue(':end', $endDate, PDO::PARAM_STR);
    $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
    $stmt->execute();

    return [
        'rows'        => $stmt->fetchAll(),
        'total_rows'  => $totalRows,
        'page'        => $page,
        'per_page'    => $perPage,
        'total_pages' => max(1, (int)ceil($totalRows / $perPage)),
    ];
}

/**
 * Revenue, verified collections, refunds, outstanding balances, and payment method breakdown.
 */
function get_revenue_analytics(PDO $pdo, string $startDate, string $endDate, string $granularity = 'daily'): array
{
    // Verified, pending, and refunded totals by payment receipt/verification date
    $pStmt = $pdo->prepare('
        SELECT
            COALESCE(SUM(CASE WHEN payment_status = "verified" THEN amount ELSE 0 END), 0) AS verified_collected,
            COALESCE(SUM(CASE WHEN payment_status = "pending" THEN amount ELSE 0 END), 0) AS pending_amount,
            COALESCE(SUM(CASE WHEN payment_status = "refunded" THEN amount ELSE 0 END), 0) AS refunded_amount,
            COUNT(CASE WHEN payment_status = "verified" THEN 1 END) AS verified_count,
            COUNT(CASE WHEN payment_status = "pending" THEN 1 END) AS pending_count,
            COUNT(CASE WHEN payment_status = "refunded" THEN 1 END) AS refunded_count
        FROM payments
        WHERE DATE(COALESCE(payment_date, created_at)) BETWEEN :start AND :end
    ');
    $pStmt->execute([':start' => $startDate, ':end' => $endDate]);
    $pRow = $pStmt->fetch() ?: [];

    // Payment method breakdown (verified payments only)
    $mStmt = $pdo->prepare('
        SELECT
            p.payment_method,
            COUNT(*) AS txn_count,
            COALESCE(SUM(p.amount), 0) AS total_amount
        FROM payments p
        WHERE p.payment_status = "verified"
          AND DATE(COALESCE(p.payment_date, p.created_at)) BETWEEN :start AND :end
        GROUP BY p.payment_method
        ORDER BY total_amount DESC
    ');
    $mStmt->execute([':start' => $startDate, ':end' => $endDate]);
    $methodBreakdown = $mStmt->fetchAll();

    $verifiedCollected = round((float)($pRow['verified_collected'] ?? 0), 2);
    foreach ($methodBreakdown as &$mb) {
        $mb['total_amount'] = round((float)$mb['total_amount'], 2);
        $mb['share_pct']    = $verifiedCollected > 0
            ? round(($mb['total_amount'] / $verifiedCollected) * 100, 1)
            : 0.0;
    }
    unset($mb);

    // Verified revenue trend (daily / weekly / monthly)
    $dateExpr = 'COALESCE(payment_date, created_at)';
    if ($granularity === 'monthly') {
        $groupExpr = "DATE_FORMAT({$dateExpr}, '%Y-%m')";
    } elseif ($granularity === 'weekly') {
        $groupExpr = "DATE_FORMAT({$dateExpr}, '%x-W%v')";
    } else {
        $groupExpr = "DATE({$dateExpr})";
    }

    $tStmt = $pdo->prepare("
        SELECT
            {$groupExpr} AS trend_date,
            COUNT(*) AS payment_count,
            COALESCE(SUM(amount), 0) AS verified_amount
        FROM payments
        WHERE payment_status = 'verified'
          AND DATE({$dateExpr}) BETWEEN :start AND :end
        GROUP BY {$groupExpr}
        ORDER BY MIN({$dateExpr}) ASC
    ");
    $tStmt->execute([':start' => $startDate, ':end' => $endDate]);
    $revenueTrend = $tStmt->fetchAll();

    // Settlement breakdown across active/non-cancelled bookings created in period
    $sStmt = $pdo->prepare('
        SELECT
            SUM(CASE WHEN COALESCE(vp.verified_sum, 0) = 0 THEN 1 ELSE 0 END) AS unpaid_count,
            SUM(CASE WHEN COALESCE(vp.verified_sum, 0) > 0 AND COALESCE(vp.verified_sum, 0) < b.total_amount THEN 1 ELSE 0 END) AS partial_count,
            SUM(CASE WHEN COALESCE(vp.verified_sum, 0) >= b.total_amount THEN 1 ELSE 0 END) AS paid_count,
            COALESCE(SUM(GREATEST(0, b.total_amount - COALESCE(vp.verified_sum, 0))), 0) AS outstanding_balance
        FROM bookings b
        LEFT JOIN (
            SELECT
                booking_id,
                GREATEST(0,
                    SUM(CASE WHEN payment_status = "verified" THEN amount ELSE 0 END) -
                    SUM(CASE WHEN payment_status = "refunded" THEN amount ELSE 0 END)
                ) AS verified_sum
            FROM payments
            WHERE payment_status IN ("verified", "refunded")
            GROUP BY booking_id
        ) vp ON vp.booking_id = b.booking_id
        WHERE b.booking_status != "cancelled"
          AND DATE(b.created_at) BETWEEN :start AND :end
    ');
    $sStmt->execute([':start' => $startDate, ':end' => $endDate]);
    $sRow = $sStmt->fetch() ?: [];

    // Verified payment history in period (for tables & exports)
    $hStmt = $pdo->prepare('
        SELECT
            p.payment_id,
            COALESCE(p.payment_date, p.created_at) AS effective_date,
            p.amount,
            p.payment_method,
            p.transaction_reference,
            b.booking_reference,
            b.guest_name,
            pm.method_name AS channel_name
        FROM payments p
        JOIN bookings b ON b.booking_id = p.booking_id
        LEFT JOIN payment_methods pm ON pm.payment_method_id = p.payment_method_id
        WHERE p.payment_status = "verified"
          AND DATE(COALESCE(p.payment_date, p.created_at)) BETWEEN :start AND :end
        ORDER BY effective_date DESC
        LIMIT 100
    ');
    $hStmt->execute([':start' => $startDate, ':end' => $endDate]);

    $verifiedCollected = round((float)($pRow['verified_collected'] ?? 0), 2);
    $refundedAmount    = round((float)($pRow['refunded_amount'] ?? 0), 2);

    // Bookings with outstanding balances (non-cancelled, created in period)
    $obStmt = $pdo->prepare('
        SELECT
            b.booking_id,
            b.booking_reference,
            b.guest_name,
            b.total_amount,
            b.booking_status,
            b.check_in,
            b.check_out,
            COALESCE(vp.verified_sum, 0) AS verified_paid,
            GREATEST(0, b.total_amount - COALESCE(vp.verified_sum, 0)) AS outstanding_balance
        FROM bookings b
        LEFT JOIN (
            SELECT
                booking_id,
                GREATEST(0,
                    SUM(CASE WHEN payment_status = "verified" THEN amount ELSE 0 END) -
                    SUM(CASE WHEN payment_status = "refunded" THEN amount ELSE 0 END)
                ) AS verified_sum
            FROM payments
            WHERE payment_status IN ("verified", "refunded")
            GROUP BY booking_id
        ) vp ON vp.booking_id = b.booking_id
        WHERE b.booking_status != "cancelled"
          AND DATE(b.created_at) BETWEEN :start AND :end
          AND (b.total_amount - COALESCE(vp.verified_sum, 0)) > 0.009
        ORDER BY outstanding_balance DESC, b.check_in ASC
        LIMIT 100
    ');
    $obStmt->execute([':start' => $startDate, ':end' => $endDate]);

    return [
        'verified_collected'   => $verifiedCollected,
        'pending_amount'       => round((float)($pRow['pending_amount'] ?? 0), 2),
        'refunded_amount'      => $refundedAmount,
        'net_revenue'          => max(0.00, round($verifiedCollected - $refundedAmount, 2)),
        'verified_count'       => (int)($pRow['verified_count'] ?? 0),
        'pending_count'        => (int)($pRow['pending_count'] ?? 0),
        'refunded_count'       => (int)($pRow['refunded_count'] ?? 0),
        'unpaid_count'         => (int)($sRow['unpaid_count'] ?? 0),
        'partial_count'        => (int)($sRow['partial_count'] ?? 0),
        'paid_count'           => (int)($sRow['paid_count'] ?? 0),
        'outstanding_balance'  => round((float)($sRow['outstanding_balance'] ?? 0), 2),
        'method_breakdown'     => $methodBreakdown,
        'daily_trend'          => $revenueTrend,
        'payment_history'      => $hStmt->fetchAll(),
        'outstanding_bookings' => $obStmt->fetchAll(),
    ];
}

/**
 * Room inventory snapshot and room-night occupancy analytics over [startDate, endDate].
 *
 * Methodology:
 * - Available Room-Nights = Active Physical Rooms * Days in Period
 * - Occupied Room-Nights = Sum of overlapping nights for confirmed, checked_in, and completed bookings
 * - Occupancy % = (Occupied Room-Nights / Available Room-Nights) * 100
 */
function get_occupancy_analytics(PDO $pdo, string $startDate, string $endDate): array
{
    $days = max(1, (int)(new DateTime($startDate))->diff(new DateTime($endDate))->days + 1);

    $inv = $pdo->query('
        SELECT
            COUNT(*) AS total_rooms,
            SUM(CASE WHEN status = "active" THEN 1 ELSE 0 END) AS active_rooms,
            SUM(CASE WHEN status = "maintenance" THEN 1 ELSE 0 END) AS maintenance_rooms,
            SUM(CASE WHEN status = "inactive" THEN 1 ELSE 0 END) AS inactive_rooms
        FROM rooms
    ')->fetch() ?: [];

    $occupiedNow = (int)$pdo->query('
        SELECT COUNT(DISTINCT br.room_id)
        FROM booking_rooms br
        JOIN bookings b ON b.booking_id = br.booking_id
        WHERE b.booking_status = "checked_in"
    ')->fetchColumn();

    $activeRooms = (int)($inv['active_rooms'] ?? 0);
    $availableNow = max(0, $activeRooms - $occupiedNow);
    $availableRoomNights = $activeRooms * $days;

    $rnStmt = $pdo->prepare('
        SELECT
            COALESCE(SUM(
                GREATEST(0, DATEDIFF(
                    LEAST(b.check_out, DATE_ADD(:end_dt, INTERVAL 1 DAY)),
                    GREATEST(b.check_in, :start_dt)
                ))
            ), 0) AS occupied_room_nights
        FROM bookings b
        JOIN booking_rooms br ON br.booking_id = b.booking_id
        WHERE b.booking_status IN ("confirmed", "checked_in", "completed")
          AND b.check_in <= :end_dt2
          AND b.check_out > :start_dt2
    ');
    $rnStmt->execute([
        ':start_dt'  => $startDate,
        ':end_dt'    => $endDate,
        ':start_dt2' => $startDate,
        ':end_dt2'   => $endDate,
    ]);
    $occupiedRoomNights = (int)$rnStmt->fetchColumn();

    $occupancyPct = $availableRoomNights > 0
        ? min(100.0, round(($occupiedRoomNights / $availableRoomNights) * 100, 1))
        : 0.0;

    // Daily occupancy series (sample up to 31 points for chart clarity)
    $dailySeries = [];
    if ($activeRooms > 0 && $days <= 35) {
        $dayQuery = $pdo->prepare('
            SELECT COUNT(DISTINCT br.room_id)
            FROM booking_rooms br
            JOIN bookings b ON b.booking_id = br.booking_id
            WHERE b.booking_status IN ("confirmed", "checked_in", "completed")
              AND b.check_in <= :d
              AND b.check_out > :d2
        ');
        $cur = new DateTime($startDate);
        $endObj = new DateTime($endDate);
        while ($cur <= $endObj) {
            $dStr = $cur->format('Y-m-d');
            $dayQuery->execute([':d' => $dStr, ':d2' => $dStr]);
            $occCount = (int)$dayQuery->fetchColumn();
            $dailySeries[] = [
                'date'          => $dStr,
                'occupied'      => $occCount,
                'occupancy_pct' => round(($occCount / $activeRooms) * 100, 1),
            ];
            $cur->modify('+1 day');
        }
    }

    // Most frequently booked individual rooms in period
    $topRoomsStmt = $pdo->prepare('
        SELECT
            r.room_id,
            r.room_number,
            rt.type_name,
            r.status,
            COUNT(DISTINCT b.booking_id) AS bookings_count,
            COALESCE(SUM(
                CASE WHEN b.booking_id IS NOT NULL THEN
                    GREATEST(0, DATEDIFF(
                        LEAST(b.check_out, DATE_ADD(:end_dt3, INTERVAL 1 DAY)),
                        GREATEST(b.check_in, :start_dt3)
                    ))
                ELSE 0 END
            ), 0) AS room_nights
        FROM rooms r
        JOIN room_types rt ON rt.room_type_id = r.room_type_id
        LEFT JOIN booking_rooms br ON br.room_id = r.room_id
        LEFT JOIN bookings b ON b.booking_id = br.booking_id
            AND b.booking_status IN ("confirmed", "checked_in", "completed")
            AND b.check_in <= :end_dt4
            AND b.check_out > :start_dt4
        GROUP BY r.room_id
        ORDER BY room_nights DESC, bookings_count DESC, r.room_number ASC
    ');
    $topRoomsStmt->execute([
        ':start_dt3' => $startDate,
        ':end_dt3'   => $endDate,
        ':start_dt4' => $startDate,
        ':end_dt4'   => $endDate,
    ]);

    return [
        'total_rooms'           => (int)($inv['total_rooms'] ?? 0),
        'active_rooms'          => $activeRooms,
        'occupied_now'          => $occupiedNow,
        'available_now'         => $availableNow,
        'maintenance_rooms'     => (int)($inv['maintenance_rooms'] ?? 0),
        'inactive_rooms'        => (int)($inv['inactive_rooms'] ?? 0),
        'days_in_period'        => $days,
        'available_room_nights' => $availableRoomNights,
        'occupied_room_nights'  => $occupiedRoomNights,
        'occupancy_pct'         => $occupancyPct,
        'daily_series'          => $dailySeries,
        'most_booked_rooms'     => $topRoomsStmt->fetchAll(),
    ];
}

/**
 * Room category performance report (bookings, room-nights, booked value, verified revenue, utilization).
 */
function get_room_performance_report(PDO $pdo, string $startDate, string $endDate): array
{
    $days = max(1, (int)(new DateTime($startDate))->diff(new DateTime($endDate))->days + 1);

    $stmt = $pdo->prepare('
        SELECT
            rt.room_type_id,
            rt.type_name,
            rt.price_per_night,
            (SELECT COUNT(*) FROM rooms r2 WHERE r2.room_type_id = rt.room_type_id AND r2.status = "active") AS active_units,
            COUNT(DISTINCT CASE WHEN b.booking_id IS NOT NULL THEN b.booking_id END) AS bookings_count,
            COALESCE(SUM(
                CASE WHEN b.booking_id IS NOT NULL THEN
                    GREATEST(0, DATEDIFF(
                        LEAST(b.check_out, DATE_ADD(:end_dt, INTERVAL 1 DAY)),
                        GREATEST(b.check_in, :start_dt)
                    ))
                ELSE 0 END
            ), 0) AS room_nights,
            COALESCE(SUM(CASE WHEN b.booking_id IS NOT NULL THEN b.total_amount ELSE 0 END), 0) AS booked_value,
            COALESCE(AVG(CASE WHEN b.booking_id IS NOT NULL THEN DATEDIFF(b.check_out, b.check_in) END), 0) AS avg_duration,
            COALESCE(SUM(CASE WHEN b.booking_id IS NOT NULL THEN COALESCE(vp.verified_sum, 0) ELSE 0 END), 0) AS verified_revenue
        FROM room_types rt
        LEFT JOIN rooms r ON r.room_type_id = rt.room_type_id
        LEFT JOIN booking_rooms br ON br.room_id = r.room_id
        LEFT JOIN bookings b ON b.booking_id = br.booking_id
            AND b.booking_status IN ("confirmed", "checked_in", "completed")
            AND b.check_in <= :end_dt2
            AND b.check_out > :start_dt2
        LEFT JOIN (
            SELECT
                booking_id,
                GREATEST(0,
                    SUM(CASE WHEN payment_status = "verified" THEN amount ELSE 0 END) -
                    SUM(CASE WHEN payment_status = "refunded" THEN amount ELSE 0 END)
                ) AS verified_sum
            FROM payments
            WHERE payment_status IN ("verified", "refunded")
            GROUP BY booking_id
        ) vp ON vp.booking_id = b.booking_id
        GROUP BY rt.room_type_id
        ORDER BY verified_revenue DESC, bookings_count DESC
    ');
    $stmt->execute([
        ':start_dt'  => $startDate,
        ':end_dt'    => $endDate,
        ':start_dt2' => $startDate,
        ':end_dt2'   => $endDate,
    ]);

    $rows = $stmt->fetchAll();
    foreach ($rows as &$row) {
        $cap = (int)$row['active_units'] * $days;
        $row['utilization_pct'] = $cap > 0 ? min(100.0, round(((int)$row['room_nights'] / $cap) * 100, 1)) : 0.0;
        $row['avg_duration']    = round((float)$row['avg_duration'], 1);
        $row['booked_value']    = round((float)$row['booked_value'], 2);
        $row['verified_revenue']= round((float)$row['verified_revenue'], 2);
    }
    unset($row);

    return $rows;
}

/**
 * Guest analytics: unique guests, new vs returning, average length of stay, and top guests.
 */
function get_guest_analytics(PDO $pdo, string $startDate, string $endDate): array
{
    $stmt = $pdo->prepare('
        SELECT
            LOWER(TRIM(b.guest_email)) AS guest_key,
            MAX(b.guest_name) AS guest_name,
            MAX(b.guest_email) AS guest_email,
            MAX(b.guest_phone) AS guest_phone,
            COUNT(DISTINCT b.booking_id) AS bookings_in_period,
            COALESCE(SUM(DATEDIFF(b.check_out, b.check_in)), 0) AS nights_in_period,
            COALESCE(SUM(b.total_amount), 0) AS billed_in_period,
            COALESCE(SUM(COALESCE(vp.verified_sum, 0)), 0) AS paid_in_period,
            (
                SELECT COUNT(*) FROM bookings b_prev
                WHERE LOWER(TRIM(b_prev.guest_email)) = LOWER(TRIM(b.guest_email))
                  AND DATE(b_prev.created_at) < :start_prev
            ) AS prior_bookings_count
        FROM bookings b
        LEFT JOIN (
            SELECT
                booking_id,
                GREATEST(0,
                    SUM(CASE WHEN payment_status = "verified" THEN amount ELSE 0 END) -
                    SUM(CASE WHEN payment_status = "refunded" THEN amount ELSE 0 END)
                ) AS verified_sum
            FROM payments
            WHERE payment_status IN ("verified", "refunded")
            GROUP BY booking_id
        ) vp ON vp.booking_id = b.booking_id
        WHERE b.booking_status != "cancelled"
          AND DATE(b.created_at) BETWEEN :start AND :end
        GROUP BY LOWER(TRIM(b.guest_email))
        ORDER BY bookings_in_period DESC, paid_in_period DESC
    ');
    $stmt->execute([
        ':start_prev' => $startDate,
        ':start'      => $startDate,
        ':end'        => $endDate,
    ]);
    $guests = $stmt->fetchAll();

    $newGuests = 0;
    $returningGuests = 0;
    $totalNights = 0;
    $totalBookings = 0;

    foreach ($guests as $g) {
        if ((int)$g['prior_bookings_count'] > 0 || (int)$g['bookings_in_period'] > 1) {
            $returningGuests++;
        } else {
            $newGuests++;
        }
        $totalNights   += (int)$g['nights_in_period'];
        $totalBookings += (int)$g['bookings_in_period'];
    }

    // Guest activity trend by booking date
    $gtStmt = $pdo->prepare('
        SELECT
            DATE(created_at) AS trend_date,
            COUNT(DISTINCT LOWER(TRIM(guest_email))) AS unique_guests,
            COUNT(*) AS bookings_count
        FROM bookings
        WHERE booking_status != "cancelled"
          AND DATE(created_at) BETWEEN :start AND :end
        GROUP BY DATE(created_at)
        ORDER BY trend_date ASC
    ');
    $gtStmt->execute([':start' => $startDate, ':end' => $endDate]);

    return [
        'total_unique_guests' => count($guests),
        'new_guests'          => $newGuests,
        'returning_guests'    => $returningGuests,
        'avg_length_of_stay'  => $totalBookings > 0 ? round($totalNights / $totalBookings, 1) : 0.0,
        'top_guests'          => array_slice($guests, 0, 25),
        'guest_trend'         => $gtStmt->fetchAll(),
    ];
}

/**
 * Assemble complete analytics payload for dashboard and exports.
 */
function build_full_analytics_report(PDO $pdo, string $preset = 'this_month', ?string $customStart = null, ?string $customEnd = null, string $granularity = 'daily'): array
{
    $allowedGran = ['daily', 'weekly', 'monthly'];
    if (!in_array($granularity, $allowedGran, true)) {
        $granularity = 'daily';
    }

    $range = resolve_report_date_range($preset, $customStart, $customEnd);
    $start = $range['start_date'];
    $end   = $range['end_date'];

    return [
        'hotel_name'       => 'Heritage Cottage Hotel',
        'generated_at'     => date('Y-m-d H:i:s'),
        'granularity'      => $granularity,
        'range'            => $range,
        'bookings'         => get_booking_analytics($pdo, $start, $end, $granularity),
        'revenue'          => get_revenue_analytics($pdo, $start, $end, $granularity),
        'occupancy'        => get_occupancy_analytics($pdo, $start, $end),
        'room_performance' => get_room_performance_report($pdo, $start, $end),
        'guests'           => get_guest_analytics($pdo, $start, $end),
    ];
}
