<?php
header('Content-Type: application/json; charset=utf-8');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once(__DIR__ . "/../../config/db/database.php");
require_once(__DIR__ . "/../../app/repository/ReservationRepository.php");

// Admin authorization check
$sessionRole = strtolower(trim((string)($_SESSION['role'] ?? '')));
if ($sessionRole !== 'admin') {
    http_response_code(403);
    echo json_encode([
        'status' => 'error',
        'success' => false,
        'message' => 'Unauthorized: Admin privileges are required.'
    ], JSON_PRETTY_PRINT);
    exit;
}

$repo = new ReservationRepository($conn);
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

function computeReservationStats(array $reservations, array $pendingRequests): array {
    $total = count($reservations);
    $confirmed = 0;
    $pending = 0;
    $cancelled = 0;

    foreach ($reservations as $res) {
        $st = strtoupper(trim((string)($res['reservation_status'] ?? 'CONFIRM')));
        if ($st === 'CONFIRM') {
            $confirmed++;
        } elseif ($st === 'PENDING') {
            $pending++;
        } elseif ($st === 'CANCEL') {
            $cancelled++;
        }
    }

    return [
        'total' => $total,
        'confirmed' => $confirmed,
        'pending' => $pending,
        'pending_requests_count' => count($pendingRequests),
        'cancelled' => $cancelled
    ];
}

try {
    if ($method === 'GET') {
        $action = trim((string)($_GET['action'] ?? 'list'));

        if ($action === 'list') {
            $pendingRequests = $repo->getPendingDateChangeRequests();
            $reservations = $repo->getAllReservationsWithRooms();
            $stats = computeReservationStats($reservations, $pendingRequests);

            echo json_encode([
                'status' => 'success',
                'success' => true,
                'data' => [
                    'pending_requests' => $pendingRequests,
                    'reservations' => $reservations,
                    'stats' => $stats
                ]
            ], JSON_PRETTY_PRINT);
            exit;
        }

        http_response_code(400);
        echo json_encode([
            'status' => 'error',
            'success' => false,
            'message' => "Invalid GET action '{$action}'."
        ], JSON_PRETTY_PRINT);
        exit;
    }

    if ($method === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) {
            $input = $_POST;
        }

        $action = trim((string)($input['action'] ?? ($_GET['action'] ?? '')));
        $requestId = trim((string)($input['request_id'] ?? ''));

        if ($action === 'approve_date_change') {
            if ($requestId === '') {
                http_response_code(400);
                echo json_encode([
                    'status' => 'error',
                    'success' => false,
                    'message' => 'request_id is required.'
                ], JSON_PRETTY_PRINT);
                exit;
            }

            $result = $repo->approveDateChangeRequest($requestId);
            if (!empty($result['success'])) {
                $pendingRequests = $repo->getPendingDateChangeRequests();
                $reservations = $repo->getAllReservationsWithRooms();
                echo json_encode([
                    'status' => 'success',
                    'success' => true,
                    'message' => $result['message'],
                    'request_id' => $result['request_id'],
                    'reservation_id' => $result['reservation_id'],
                    'data' => [
                        'pending_requests' => $pendingRequests,
                        'reservations' => $reservations,
                        'stats' => computeReservationStats($reservations, $pendingRequests)
                    ]
                ], JSON_PRETTY_PRINT);
            } else {
                http_response_code(400);
                echo json_encode([
                    'status' => 'error',
                    'success' => false,
                    'message' => $result['message'] ?? 'Failed to approve date change request.'
                ], JSON_PRETTY_PRINT);
            }
            exit;
        }

        if ($action === 'reject_date_change') {
            if ($requestId === '') {
                http_response_code(400);
                echo json_encode([
                    'status' => 'error',
                    'success' => false,
                    'message' => 'request_id is required.'
                ], JSON_PRETTY_PRINT);
                exit;
            }

            $result = $repo->rejectDateChangeRequest($requestId);
            if (!empty($result['success'])) {
                $pendingRequests = $repo->getPendingDateChangeRequests();
                $reservations = $repo->getAllReservationsWithRooms();
                echo json_encode([
                    'status' => 'success',
                    'success' => true,
                    'message' => $result['message'],
                    'request_id' => $result['request_id'],
                    'reservation_id' => $result['reservation_id'],
                    'data' => [
                        'pending_requests' => $pendingRequests,
                        'reservations' => $reservations,
                        'stats' => computeReservationStats($reservations, $pendingRequests)
                    ]
                ], JSON_PRETTY_PRINT);
            } else {
                http_response_code(400);
                echo json_encode([
                    'status' => 'error',
                    'success' => false,
                    'message' => $result['message'] ?? 'Failed to reject date change request.'
                ], JSON_PRETTY_PRINT);
            }
            exit;
        }

        if ($action === 'cancel_reservation') {
            $reservationId = trim((string)($input['reservation_id'] ?? ''));
            if ($reservationId === '') {
                http_response_code(400);
                echo json_encode([
                    'status' => 'error',
                    'success' => false,
                    'message' => 'reservation_id is required.'
                ], JSON_PRETTY_PRINT);
                exit;
            }

            $result = $repo->cancelReservation($reservationId, null, true);
            if (!empty($result['success'])) {
                $pendingRequests = $repo->getPendingDateChangeRequests();
                $reservations = $repo->getAllReservationsWithRooms();
                echo json_encode([
                    'status' => 'success',
                    'success' => true,
                    'message' => $result['message'],
                    'reservation_id' => $result['reservation_id'],
                    'data' => [
                        'pending_requests' => $pendingRequests,
                        'reservations' => $reservations,
                        'stats' => computeReservationStats($reservations, $pendingRequests)
                    ]
                ], JSON_PRETTY_PRINT);
            } else {
                http_response_code(400);
                echo json_encode([
                    'status' => 'error',
                    'success' => false,
                    'message' => $result['message'] ?? 'Failed to cancel reservation.'
                ], JSON_PRETTY_PRINT);
            }
            exit;
        }

        http_response_code(400);
        echo json_encode([
            'status' => 'error',
            'success' => false,
            'message' => "Invalid POST action '{$action}'."
        ], JSON_PRETTY_PRINT);
        exit;
    }

    http_response_code(405);
    echo json_encode([
        'status' => 'error',
        'success' => false,
        'message' => 'Method not allowed.'
    ], JSON_PRETTY_PRINT);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'success' => false,
        'message' => 'Server error: ' . $e->getMessage()
    ], JSON_PRETTY_PRINT);
}
