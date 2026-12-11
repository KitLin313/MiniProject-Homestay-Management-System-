<?php
header('Content-Type: application/json; charset=utf-8');

require_once(__DIR__ . "/../../app/repository/RoomRepository.php");
require_once(__DIR__ . "/../../app/repository/ReservationRepository.php");

$repo = new RoomRepository();
$resRepo = new ReservationRepository();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    if ($method === 'GET') {
        $action = $_GET['action'] ?? '';

        // Option 1: Return room inventory stats
        if ($action === 'stats' || isset($_GET['stats'])) {
            $checkIn = $_GET['check_in'] ?? null;
            $checkOut = $_GET['check_out'] ?? null;
            $stats = $repo->getRoomStats($checkIn, $checkOut);
            echo json_encode([
                'status' => 'success',
                'data' => $stats
            ], JSON_PRETTY_PRINT);
            exit;
        }

        // Option: Check single room availability for a date range
        if ($action === 'check_availability') {
            $roomId = trim((string)($_GET['room_id'] ?? ''));
            $checkIn = $_GET['check_in'] ?? date('Y-m-d');
            $checkOut = $_GET['check_out'] ?? date('Y-m-d', strtotime('+1 day'));

            $availResult = $resRepo->isRoomAvailable($roomId, $checkIn, $checkOut);
            echo json_encode([
                'status' => 'success',
                'room_id' => $roomId,
                'check_in' => $checkIn,
                'check_out' => $checkOut,
                'available' => $availResult['available'],
                'message' => $availResult['message']
            ], JSON_PRETTY_PRINT);
            exit;
        }

        // Option: Get booked date ranges for a room
        if ($action === 'booked_dates') {
            $roomId = trim((string)($_GET['room_id'] ?? ''));
            $ranges = $resRepo->getRoomBookedDateRanges($roomId);
            echo json_encode([
                'status' => 'success',
                'room_id' => $roomId,
                'count' => count($ranges),
                'data' => $ranges
            ], JSON_PRETTY_PRINT);
            exit;
        }

        // Option 2: Return predefined facilities catalog
        if ($action === 'facilities' || isset($_GET['facilities'])) {
            $facilities = $repo->getAllFacilities();
            echo json_encode([
                'status' => 'success',
                'count' => count($facilities),
                'data' => $facilities
            ], JSON_PRETTY_PRINT);
            exit;
        }

        // Option 3: Return room types catalog
        if ($action === 'types' || isset($_GET['types'])) {
            $types = $repo->getRoomTypes();
            echo json_encode([
                'status' => 'success',
                'count' => count($types),
                'data' => $types
            ], JSON_PRETTY_PRINT);
            exit;
        }

        // Option 4: Get single room by ID
        if (isset($_GET['id'])) {
            $roomId = trim((string)$_GET['id']);
            $checkIn = $_GET['check_in'] ?? null;
            $checkOut = $_GET['check_out'] ?? null;
            $room = $repo->getRoomById($roomId, $checkIn, $checkOut);

            if ($room) {
                echo json_encode([
                    'status' => 'success',
                    'data' => $room->toArray()
                ], JSON_PRETTY_PRINT);
            } else {
                http_response_code(404);
                echo json_encode([
                    'status' => 'error',
                    'message' => "Room with ID {$roomId} not found"
                ], JSON_PRETTY_PRINT);
            }
            exit;
        }

        // Option 5: Get all rooms with optional filters and dates
        $status = $_GET['status'] ?? null;
        $type = $_GET['type'] ?? null;
        $checkIn = $_GET['check_in'] ?? null;
        $checkOut = $_GET['check_out'] ?? null;

        $rooms = $repo->getAllRooms($status, $type, $checkIn, $checkOut);
        $data = array_map(function($r) {
            return $r->toArray();
        }, $rooms);

        echo json_encode([
            'status' => 'success',
            'count' => count($data),
            'filters' => [
                'status' => $status ?: 'all',
                'type' => $type ?: 'all',
                'check_in' => $checkIn,
                'check_out' => $checkOut
            ],
            'data' => $data
        ], JSON_PRETTY_PRINT);
        exit;
    } 
    elseif ($method === 'POST' || $method === 'PUT' || $method === 'DELETE') {
        require_once(__DIR__ . "/../../app/helper/AuthGuard.php");
        require_admin('', true);

        $input = json_decode(file_get_contents('php://input'), true);
        if (!$input) {
            $input = $_POST;
        }

        $action = $input['action'] ?? ($_GET['action'] ?? '');
        if ($method === 'DELETE') {
            $action = 'delete';
        }

        // Image upload handling (only applies when creating/updating with an uploaded file)
        $picturePath = null;
        if (isset($_FILES['picture']) && $_FILES['picture']['error'] !== UPLOAD_ERR_NO_FILE) {
            if (!in_array($action, ['create', 'update'], true)) {
                http_response_code(400);
                echo json_encode(['status' => 'error', 'message' => 'File upload is only supported when creating or updating a room']);
                exit;
            }

            $upload = $_FILES['picture'];
            if ($upload['error'] !== UPLOAD_ERR_OK) {
                http_response_code(400);
                echo json_encode(['status' => 'error', 'message' => 'Room photo upload failed. Please select a valid image under 5 MB.']);
                exit;
            }

            $maxFileBytes = 5 * 1024 * 1024;
            if ((int)$upload['size'] <= 0 || (int)$upload['size'] > $maxFileBytes) {
                http_response_code(400);
                echo json_encode(['status' => 'error', 'message' => 'Room photo must be a valid image file of 5 MB or smaller.']);
                exit;
            }

            $ext = strtolower(pathinfo((string)$upload['name'], PATHINFO_EXTENSION));
            $allowedExts = ['jpg', 'jpeg', 'png', 'webp'];
            $allowedMimeMap = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp',
            ];

            $detectedMime = null;
            if (class_exists('finfo')) {
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $detectedMime = $finfo->file($upload['tmp_name']) ?: null;
            }
            $imageInfo = @getimagesize($upload['tmp_name']);
            $imageMime = is_array($imageInfo) && !empty($imageInfo['mime']) ? strtolower((string)$imageInfo['mime']) : null;

            if (
                !in_array($ext, $allowedExts, true) ||
                ($detectedMime !== null && !isset($allowedMimeMap[$detectedMime])) ||
                $imageMime === null ||
                !isset($allowedMimeMap[$imageMime])
            ) {
                http_response_code(400);
                echo json_encode([
                    'status' => 'error',
                    'message' => 'Invalid file type. Only JPG, JPEG, PNG, and WEBP image files are allowed.'
                ]);
                exit;
            }

            $uploadDir = __DIR__ . '/../assest/images/rooms/';
            if (!is_dir($uploadDir) && !mkdir($uploadDir, 0777, true) && !is_dir($uploadDir)) {
                http_response_code(500);
                echo json_encode(['status' => 'error', 'message' => 'Failed to prepare room image upload directory']);
                exit;
            }

            $safeExt = ($ext === 'jpeg' && $allowedMimeMap[$imageMime] === 'jpg') ? 'jpeg' : $allowedMimeMap[$imageMime];
            $uniqueName = 'room_' . time() . '_' . random_int(100, 999) . '.' . $safeExt;
            $targetFile = $uploadDir . $uniqueName;
            if (!move_uploaded_file($upload['tmp_name'], $targetFile)) {
                http_response_code(500);
                echo json_encode(['status' => 'error', 'message' => 'Failed to save uploaded room image']);
                exit;
            }
            $picturePath = 'assets/images/rooms/' . $uniqueName;
        } elseif (!empty($input['picture_support'])) {
            $picturePath = trim($input['picture_support']);
        }

        // Facility IDs parsing (string IDs e.g. F001, F002)
        $facilityIds = null;
        if (isset($input['facility_ids'])) {
            if (is_array($input['facility_ids'])) {
                $facilityIds = array_values(array_filter(array_map('trim', array_map('strval', $input['facility_ids']))));
            } elseif (is_string($input['facility_ids'])) {
                $facilityIds = array_values(array_filter(array_map('trim', explode(',', $input['facility_ids']))));
            }
        }

        // Action 1: Create room
        if ($action === 'create') {
            $roomName = trim($input['room_name'] ?? '');
            $pricePerNight = (float)($input['price_per_night'] ?? 0);
            $roomType = trim($input['room_type'] ?? 'Single Deluxe');
            $capacity = (int)($input['capacity'] ?? 1);
            $description = trim($input['description'] ?? '');
            $roomStatus = trim($input['status'] ?? 'AVAILABLE');

            if (empty($roomName)) {
                http_response_code(400);
                echo json_encode(['status' => 'error', 'message' => 'Room name is required']);
                exit;
            }
            if ($pricePerNight < 0) {
                http_response_code(400);
                echo json_encode(['status' => 'error', 'message' => 'Nightly rate must not be negative']);
                exit;
            }

            $createdRoom = $repo->createRoom([
                'room_id' => $input['room_id'] ?? null,
                'room_name' => $roomName,
                'price_per_night' => $pricePerNight,
                'room_type' => $roomType,
                'capacity' => $capacity,
                'description' => $description,
                'status' => $roomStatus,
                'picture_support' => $picturePath ?: 'assets/images/rooms/room_101.jpg',
                'facility_ids' => $facilityIds ?: []
            ]);

            echo json_encode([
                'status' => 'success',
                'message' => "Unit '{$createdRoom->getRoomName()}' successfully saved to inventory!",
                'data' => $createdRoom->toArray()
            ], JSON_PRETTY_PRINT);
            exit;
        }

        // Action 2: Update room
        if ($action === 'update') {
            $roomId = trim((string)($input['room_id'] ?? ''));
            if ($roomId === '') {
                http_response_code(400);
                echo json_encode(['status' => 'error', 'message' => 'Valid room_id is required for update']);
                exit;
            }

            $updateData = [];
            if (isset($input['room_name'])) $updateData['room_name'] = trim($input['room_name']);
            if (isset($input['price_per_night'])) $updateData['price_per_night'] = (float)$input['price_per_night'];
            if (isset($input['room_type'])) $updateData['room_type'] = trim($input['room_type']);
            if (isset($input['capacity'])) $updateData['capacity'] = (int)$input['capacity'];
            if (isset($input['description'])) $updateData['description'] = trim($input['description']);
            if (isset($input['status'])) $updateData['status'] = trim($input['status']);
            if ($picturePath !== null) $updateData['picture_support'] = $picturePath;
            if ($facilityIds !== null) $updateData['facility_ids'] = $facilityIds;

            $updatedRoom = $repo->updateRoom($roomId, $updateData);

            echo json_encode([
                'status' => 'success',
                'message' => "Unit '{$updatedRoom->getRoomName()}' updated successfully!",
                'data' => $updatedRoom->toArray()
            ], JSON_PRETTY_PRINT);
            exit;
        }

        // Action 3: Toggle / Update status
        if ($action === 'update_status' || $action === 'toggle_status') {
            $roomId = trim((string)($input['room_id'] ?? ''));
            if ($roomId === '') {
                http_response_code(400);
                echo json_encode(['status' => 'error', 'message' => 'Valid room_id is required']);
                exit;
            }

            $currentRoom = $repo->getRoomById($roomId);
            if (!$currentRoom) {
                http_response_code(404);
                echo json_encode(['status' => 'error', 'message' => "Room {$roomId} not found"]);
                exit;
            }

            if ($action === 'toggle_status') {
                $newStatus = ($currentRoom->getStatus() === 'maintenance') ? 'available' : 'maintenance';
            } else {
                $newStatus = isset($input['status']) ? trim($input['status']) : 'available';
            }

            $updated = $repo->updateRoomStatus($roomId, $newStatus);
            if ($updated) {
                $updatedRoom = $repo->getRoomById($roomId);
                $statusLabel = (strtolower($newStatus) === 'maintenance') ? 'Under Maintenance' : 'Available';
                echo json_encode([
                    'status' => 'success',
                    'message' => "Room {$roomId} marked as '{$statusLabel}'",
                    'data' => $updatedRoom ? $updatedRoom->toArray() : null
                ], JSON_PRETTY_PRINT);
            } else {
                http_response_code(400);
                echo json_encode(['status' => 'error', 'message' => 'Failed to update room status']);
            }
            exit;
        }

        // Action 4: Delete room
        if ($action === 'delete') {
            $roomId = trim((string)($input['room_id'] ?? ($_GET['id'] ?? '')));

            if ($roomId === '') {
                http_response_code(400);
                echo json_encode(['status' => 'error', 'message' => 'Valid room_id is required for deletion']);
                exit;
            }

            $result = $repo->deleteRoom($roomId);
            if ($result['success']) {
                echo json_encode([
                    'status' => 'success',
                    'message' => $result['message'],
                    'room_id' => $roomId
                ], JSON_PRETTY_PRINT);
            } else {
                http_response_code((int)($result['code'] ?? 409));
                echo json_encode([
                    'status' => 'error',
                    'message' => $result['message'],
                    'room_id' => $roomId
                ], JSON_PRETTY_PRINT);
            }
            exit;
        }

        http_response_code(400);
        echo json_encode([
            'status' => 'error',
            'message' => "Invalid or unrecognized action '{$action}'"
        ], JSON_PRETTY_PRINT);
        exit;
    } 
    else {
        http_response_code(405);
        echo json_encode([
            'status' => 'error',
            'message' => 'Method not allowed'
        ], JSON_PRETTY_PRINT);
        exit;
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => 'Server error: ' . $e->getMessage()
    ], JSON_PRETTY_PRINT);
    exit;
}
?>
