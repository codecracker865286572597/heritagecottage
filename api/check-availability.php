<?php
/**
 * Room Availability Checking Endpoint (JSON API)
 * Heritage Cottage Hotel
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/booking_functions.php';

$roomTypeId = (int)($_REQUEST['room_type_id'] ?? 0);
$checkIn    = trim($_REQUEST['check_in'] ?? '');
$checkOut   = trim($_REQUEST['check_out'] ?? '');

if ($roomTypeId <= 0 || empty($checkIn) || empty($checkOut)) {
    echo json_encode([
        'success'   => false,
        'available' => false,
        'message'   => 'Room type, check-in, and check-out dates are required.'
    ]);
    exit;
}

$result = get_room_availability($pdo, $roomTypeId, $checkIn, $checkOut);

if (!empty($result['error'])) {
    echo json_encode([
        'success'   => false,
        'available' => false,
        'message'   => $result['error']
    ]);
    exit;
}

echo json_encode([
    'success'         => true,
    'available'       => $result['available'],
    'available_count' => $result['available_count'],
    'nights'          => $result['nights'],
    'room_type_name'  => $result['room_type']['type_name'],
    'nightly_rate'    => (float)$result['room_type']['price_per_night'],
    'total_amount'    => $result['total_amount'],
    'formatted_total' => format_price($result['total_amount'])
]);
