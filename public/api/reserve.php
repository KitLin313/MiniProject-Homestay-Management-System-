<?php
header('Content-Type: application/json');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once(__DIR__ . "/../../config/db/database.php");
require_once(__DIR__ . "/../../app/repository/ReservationRepository.php");

// Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed. Use POST.']);
    exit;
}

try {
    $repo = new ReservationRepository($conn);

    // Read input either from JSON payload or $_POST
    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) {
        $input = $_POST;
    }

    // Determine customer ID: from session or request
    $userId = $_SESSION['user_id'] ?? 4;
    $custId = !empty($input['cust_id']) ? (int)$input['cust_id'] : $repo->getCustIdByUserId($userId);

    // Parse room IDs
    $rawRooms = $input['room_ids'] ?? ($input['room_id'] ?? null);
    if (is_string($rawRooms)) {
        if (str_contains($rawRooms, ',')) {
            $rawRooms = explode(',', $rawRooms);
        } else {
            $rawRooms = [$rawRooms];
        }
    } elseif (is_numeric($rawRooms)) {
        $rawRooms = [(int)$rawRooms];
    } elseif (!is_array($rawRooms)) {
        $rawRooms = [];
    }

    $roomIds = array_values(array_filter(array_map('intval', $rawRooms)));

    // Parse dates and duration
    $checkInDate = !empty($input['check_in_date']) ? $input['check_in_date'] : date('Y-m-d');
    $duration = !empty($input['duration']) ? (int)$input['duration'] : (!empty($input['duration_nights']) ? (int)$input['duration_nights'] : 3);
    $checkOutDate = date('Y-m-d', strtotime($checkInDate . " +{$duration} days"));
    $paymentMethod = !empty($input['payment_method']) ? trim($input['payment_method']) : 'Credit Card';

    // Fallback if no room selected: pick first available room for the requested dates
    if (empty($roomIds)) {
        $available = $repo->getAvailableRooms($checkInDate, $checkOutDate);
        if (!empty($available)) {
            $roomIds = [(int)$available[0]['room_id']];
        } else {
            // Default sample room
            $roomIds = [102];
        }
    }

    $subtotal = !empty($input['subtotal']) ? (float)$input['subtotal'] : 0.0;
    $taxes = !empty($input['taxes']) ? (float)$input['taxes'] : null;
    $grandTotal = !empty($input['grand_total']) ? (float)$input['grand_total'] : null;

    $result = $repo->createReservation(
        $custId,
        $roomIds,
        $checkInDate,
        $duration,
        $paymentMethod,
        $subtotal,
        $taxes,
        $grandTotal
    );

    if ($result['success']) {
        echo json_encode($result);
    } else {
        http_response_code(400);
        echo json_encode($result);
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Internal server error: ' . $e->getMessage()
    ]);
}
