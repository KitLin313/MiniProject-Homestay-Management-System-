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

$isLoggedIn = !empty($_SESSION['log_in']) && $_SESSION['log_in'] === true && !empty($_SESSION['user_id']);
$sessionRole = strtolower(trim((string)($_SESSION['role'] ?? '')));

if (!$isLoggedIn) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Authentication required. Please sign in with a customer account to make a reservation.']);
    exit;
}

if ($sessionRole !== 'customer') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Only customer accounts can make reservations. Admin and staff accounts are not permitted to create bookings.']);
    exit;
}

try {
    $repo = new ReservationRepository($conn);

    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) {
        $input = $_POST;
    }

    $userId = SchemaHelper::normalizeUserId($_SESSION['user_id'], '');
    if ($userId === '') {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Invalid user session. Please sign in again.']);
        exit;
    }

    $stmtRole = $conn->prepare("SELECT role, status FROM users WHERE user_id = ? LIMIT 1");
    if (!$stmtRole) {
        throw new Exception('Unable to verify user permissions.');
    }
    $stmtRole->bind_param("s", $userId);
    $stmtRole->execute();
    $userRow = $stmtRole->get_result()->fetch_assoc();
    $stmtRole->close();

    if (!$userRow || empty($userRow['status']) || strtolower(trim((string)$userRow['role'])) !== 'customer') {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Only active customer accounts can make reservations.']);
        exit;
    }

    $setupStatus = SchemaHelper::getReservationSetupStatus($conn, $userId);
    if (empty($setupStatus['ready'])) {
        http_response_code(403);
        echo json_encode([
            'success' => false,
            'code' => 'PROFILE_INCOMPLETE',
            'title' => $setupStatus['title'],
            'message' => $setupStatus['message'],
            'redirect_url' => '/Mini_Project/Homestay/public/profile.php?setup_required=1'
        ]);
        exit;
    }

    $custId = $repo->getCustIdByUserId($userId);

    $rawRooms = $input['room_ids'] ?? ($input['room_id'] ?? null);
    $roomIds = SchemaHelper::normalizeRoomIds($rawRooms);

    $rawCheckInDate = array_key_exists('check_in_date', $input) ? $input['check_in_date'] : date('Y-m-d');
    $rawDuration = array_key_exists('duration', $input)
        ? $input['duration']
        : (array_key_exists('duration_nights', $input) ? $input['duration_nights'] : 3);

    $dateValidation = SchemaHelper::validateBookingDates($rawCheckInDate, $rawDuration, 1, 99);
    if (empty($dateValidation['valid'])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => $dateValidation['message']]);
        exit;
    }

    $checkInDate = $dateValidation['check_in'];
    $checkOutDate = $dateValidation['check_out'];
    $duration = $dateValidation['duration'];
    $paymentMethod = SchemaHelper::normalizePaymentMethod($input['payment_method'] ?? 'Card');

    if (empty($roomIds)) {
        $available = $repo->getAvailableRooms($checkInDate, $checkOutDate);
        if (!empty($available)) {
            $roomIds = [trim((string)$available[0]['room_id'])];
        } else {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'No rooms are available for the selected dates.']);
            exit;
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
        http_response_code(($result['code'] ?? '') === 'PROFILE_INCOMPLETE' ? 403 : 400);
        echo json_encode($result);
    }
} catch (Throwable $e) {
    error_log('Reservation API error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Unable to process your reservation right now. Please try again.'
    ]);
}
