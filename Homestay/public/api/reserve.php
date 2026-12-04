<?php
header('Content-Type: application/json');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once(__DIR__ . "/../../config/db/database.php");
require_once(__DIR__ . "/../../app/repository/ReservationRepository.php");
require_once(__DIR__ . "/../../app/helper/SchemaHelper.php");
require_once(__DIR__ . "/../../app/helper/MailerHelper.php");

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed. Use POST.']);
    exit;
}

try {
    $repo = new ReservationRepository($conn);

    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) {
        $input = $_POST;
    }

    $userId = SchemaHelper::normalizeUserId($_SESSION['user_id'] ?? 'U004', 'U004');
    $custId = !empty($input['cust_id']) ? trim((string)$input['cust_id']) : $repo->getCustIdByUserId($userId);

    $rawRooms = $input['room_ids'] ?? ($input['room_id'] ?? null);
    if (is_string($rawRooms)) {
        if (str_contains($rawRooms, ',')) {
            $rawRooms = explode(',', $rawRooms);
        } else {
            $rawRooms = [$rawRooms];
        }
    } elseif (!is_array($rawRooms)) {
        $rawRooms = [];
    }

    $roomIds = array_values(array_filter(array_map('trim', array_map('strval', $rawRooms)), function ($v) {
        return $v !== '';
    }));

    $checkInDate = !empty($input['check_in_date']) ? $input['check_in_date'] : date('Y-m-d');
    $duration = !empty($input['duration']) ? (int)$input['duration'] : (!empty($input['duration_nights']) ? (int)$input['duration_nights'] : 3);
    $checkOutDate = date('Y-m-d', strtotime($checkInDate . " +{$duration} days"));
    $paymentMethod = SchemaHelper::normalizePaymentMethod($input['payment_method'] ?? 'Card');

    if (empty($roomIds)) {
        $available = $repo->getAvailableRooms($checkInDate, $checkOutDate);
        if (!empty($available)) {
            $roomIds = [trim((string)$available[0]['room_id'])];
        } else {
            $roomIds = ['R102'];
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
        $customer = $repo->getCustomerDetails($custId);
        $emailStatus = MailerHelper::sendReservationConfirmation(
            $customer['name'] ?? ($_SESSION['name'] ?? 'Guest'),
            $customer['email'] ?? ($_SESSION['email'] ?? ''),
            $result
        );
        $result['email_sent'] = !empty($emailStatus['success']);
        $result['email_message'] = $emailStatus['message'] ?? '';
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
