<?php
require_once(__DIR__ . "/../model/Room.php");
require_once(__DIR__ . "/../model/Facility.php");
require_once(__DIR__ . "/../helper/SchemaHelper.php");

class RoomRepository {
    private $conn;

    /**
     * Constructor accepts an optional mysqli connection.
     * If not provided, it establishes one via database configuration.
     */
    public function __construct($conn = null) {
        if ($conn instanceof mysqli) {
            $this->conn = $conn;
        } else {
            global $conn;
            if ($conn instanceof mysqli) {
                $this->conn = $conn;
            } else {
                require_once(__DIR__ . "/../../config/db/database.php");
                if (isset($conn) && $conn instanceof mysqli) {
                    $this->conn = $conn;
                    $GLOBALS['conn'] = $conn;
                }
            }
        }
    }

    /**
     * Get the active database connection.
     */
    public function getConnection() {
        return $this->conn;
    }

    /**
     * Fetch all rooms with attached facilities, with optional status and room type filtering,
     * dynamically computing availability based on check-in and check-out dates.
     *
     * @param string|null $status 'available', 'occupied', 'maintenance', or 'booked'
     * @param string|null $type room_type filter
     * @param string|null $checkInDate Check-in date (Y-m-d)
     * @param string|null $checkOutDate Check-out date (Y-m-d)
     * @return Room[]
     */
    public function getAllRooms($status = null, $type = null, $checkInDate = null, $checkOutDate = null) {
        if (!$this->conn) {
            return [];
        }

        // 1. Determine booked rooms for the given date range or for today (excluding CANCEL reservations)
        $bookedRoomIds = [];
        if (!empty($checkInDate) && !empty($checkOutDate)) {
            $stmtBooked = $this->conn->prepare("
                SELECT DISTINCT rr.room_id
                FROM room_reservation rr
                JOIN reservation r ON rr.reservation_id = r.reservation_id
                WHERE r.status != 'CANCEL'
                  AND rr.check_in_date < ? AND rr.check_out_date > ?
            ");
            if ($stmtBooked) {
                $stmtBooked->bind_param("ss", $checkOutDate, $checkInDate);
                $stmtBooked->execute();
                $resBooked = $stmtBooked->get_result();
                while ($bRow = $resBooked->fetch_assoc()) {
                    $bookedRoomIds[] = trim((string)$bRow['room_id']);
                }
                $stmtBooked->close();
            }
        } elseif (!empty($checkInDate)) {
            $nextDay = date('Y-m-d', strtotime($checkInDate . ' +1 day'));
            $stmtBooked = $this->conn->prepare("
                SELECT DISTINCT rr.room_id
                FROM room_reservation rr
                JOIN reservation r ON rr.reservation_id = r.reservation_id
                WHERE r.status != 'CANCEL'
                  AND rr.check_in_date < ? AND rr.check_out_date > ?
            ");
            if ($stmtBooked) {
                $stmtBooked->bind_param("ss", $nextDay, $checkInDate);
                $stmtBooked->execute();
                $resBooked = $stmtBooked->get_result();
                while ($bRow = $resBooked->fetch_assoc()) {
                    $bookedRoomIds[] = trim((string)$bRow['room_id']);
                }
                $stmtBooked->close();
            }
        } else {
            $today = date('Y-m-d');
            $resBooked = $this->conn->query("
                SELECT DISTINCT rr.room_id
                FROM room_reservation rr
                JOIN reservation r ON rr.reservation_id = r.reservation_id
                WHERE r.status != 'CANCEL'
                  AND rr.check_in_date <= '{$today}' AND rr.check_out_date > '{$today}'
            ");
            if ($resBooked) {
                while ($bRow = $resBooked->fetch_assoc()) {
                    $bookedRoomIds[] = trim((string)$bRow['room_id']);
                }
            }
        }

        $sql = "SELECT 
                    r.room_id,
                    r.room_name,
                    r.price_per_night,
                    r.room_type,
                    r.capacity,
                    r.description,
                    r.status,
                    r.picture_support,
                    GROUP_CONCAT(
                        CONCAT(f.facility_id, '::', f.facility_name, '::', f.category, '::', IFNULL(f.description, ''), '::', rf.quantity)
                        ORDER BY f.facility_id
                        SEPARATOR '||'
                    ) AS facilities_data
                FROM room r
                LEFT JOIN room_facilities rf ON r.room_id = rf.room_id
                LEFT JOIN facilities f ON rf.facility_id = f.facility_id";

        $where = [];
        $params = [];
        $types = '';

        if (!empty($type) && $type !== 'all') {
            $where[] = "r.room_type = ?";
            $params[] = trim($type);
            $types .= 's';
        }

        if (!empty($where)) {
            $sql .= " WHERE " . implode(" AND ", $where);
        }

        $sql .= " GROUP BY r.room_id ORDER BY r.room_id ASC";

        $rawRooms = [];

        if (!empty($params)) {
            $stmt = $this->conn->prepare($sql);
            if ($stmt) {
                $stmt->bind_param($types, ...$params);
                $stmt->execute();
                $result = $stmt->get_result();
                while ($row = $result->fetch_assoc()) {
                    $rawRooms[] = $row;
                }
                $stmt->close();
            }
        } else {
            $result = $this->conn->query($sql);
            if ($result) {
                while ($row = $result->fetch_assoc()) {
                    $rawRooms[] = $row;
                }
            }
        }

        $rooms = [];
        $filterStatusNorm = (!empty($status) && $status !== 'all') ? strtolower(trim($status)) : null;
        if ($filterStatusNorm === 'occupied' || $filterStatusNorm === 'reserved') {
            $filterStatusNorm = 'booked';
        }

        foreach ($rawRooms as $row) {
            $roomObj = $this->mapRowToRoom($row);
            $rId = $roomObj->getRoomId();
            $staticStatus = strtolower($roomObj->getStatus());

            // Compute dynamic status based on maintenance and date overlap
            if ($staticStatus === 'maintenance') {
                $effectiveStatus = 'maintenance';
            } elseif (in_array($rId, $bookedRoomIds, true)) {
                $effectiveStatus = 'occupied';
            } else {
                $effectiveStatus = 'available';
            }

            $roomObj->setStatus($effectiveStatus);

            if ($filterStatusNorm !== null) {
                if ($filterStatusNorm === 'available' && $effectiveStatus !== 'available') {
                    continue;
                }
                if ($filterStatusNorm === 'booked' && $effectiveStatus !== 'occupied') {
                    continue;
                }
                if ($filterStatusNorm === 'maintenance' && $effectiveStatus !== 'maintenance') {
                    continue;
                }
            }

            $rooms[] = $roomObj;
        }

        return $rooms;
    }

    /**
     * Fetch a single room by its room_id, including its facilities and date-specific status.
     */
    public function getRoomById($roomId, $checkInDate = null, $checkOutDate = null) {
        if (!$this->conn) {
            return null;
        }

        $roomId = trim((string)$roomId);
        if ($roomId === '') {
            return null;
        }

        $sql = "SELECT 
                    r.room_id,
                    r.room_name,
                    r.price_per_night,
                    r.room_type,
                    r.capacity,
                    r.description,
                    r.status,
                    r.picture_support,
                    GROUP_CONCAT(
                        CONCAT(f.facility_id, '::', f.facility_name, '::', f.category, '::', IFNULL(f.description, ''), '::', rf.quantity)
                        ORDER BY f.facility_id
                        SEPARATOR '||'
                    ) AS facilities_data
                FROM room r
                LEFT JOIN room_facilities rf ON r.room_id = rf.room_id
                LEFT JOIN facilities f ON rf.facility_id = f.facility_id
                WHERE r.room_id = ?
                GROUP BY r.room_id
                LIMIT 1";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return null;
        }

        $stmt->bind_param("s", $roomId);
        $stmt->execute();
        $result = $stmt->get_result();
        $room = null;

        if ($row = $result->fetch_assoc()) {
            $room = $this->mapRowToRoom($row);
        }

        $stmt->close();

        if ($room) {
            $staticStatus = strtolower($room->getStatus());
            if ($staticStatus !== 'maintenance') {
                if (!empty($checkInDate) && !empty($checkOutDate)) {
                    $stmtB = $this->conn->prepare("
                        SELECT 1 FROM room_reservation rr
                        JOIN reservation r ON rr.reservation_id = r.reservation_id
                        WHERE rr.room_id = ? AND r.status != 'CANCEL'
                          AND rr.check_in_date < ? AND rr.check_out_date > ?
                        LIMIT 1
                    ");
                    $stmtB->bind_param("sss", $roomId, $checkOutDate, $checkInDate);
                    $stmtB->execute();
                    $room->setStatus($stmtB->get_result()->fetch_row() ? 'occupied' : 'available');
                    $stmtB->close();
                } else {
                    $today = date('Y-m-d');
                    $stmtB = $this->conn->prepare("
                        SELECT 1 FROM room_reservation rr
                        JOIN reservation r ON rr.reservation_id = r.reservation_id
                        WHERE rr.room_id = ? AND r.status != 'CANCEL'
                          AND rr.check_in_date <= ? AND rr.check_out_date > ?
                        LIMIT 1
                    ");
                    $stmtB->bind_param("sss", $roomId, $today, $today);
                    $stmtB->execute();
                    $room->setStatus($stmtB->get_result()->fetch_row() ? 'occupied' : 'available');
                    $stmtB->close();
                }
            }
        }

        return $room;
    }

    /**
     * Fetch all distinct room types from the database.
     */
    public function getRoomTypes() {
        if (!$this->conn) {
            return [];
        }

        $types = [];
        $sql = "SELECT DISTINCT room_type FROM room WHERE room_type IS NOT NULL AND room_type != '' ORDER BY room_type ASC";
        $result = $this->conn->query($sql);

        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $types[] = $row['room_type'];
            }
        }

        return $types;
    }

    /**
     * Update room status normalized to Data Dictionary ('AVAILABLE', 'RESERVED', 'MAINTENANCE').
     */
    public function updateRoomStatus($roomId, $status) {
        if (!$this->conn) {
            return false;
        }

        $roomId = trim((string)$roomId);
        $dbStatus = SchemaHelper::normalizeRoomStatusForDb($status);

        $sql = "UPDATE room SET status = ? WHERE room_id = ?";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return false;
        }

        $stmt->bind_param("ss", $dbStatus, $roomId);
        $success = $stmt->execute();
        $stmt->close();

        return $success;
    }

    /**
     * Fetch all predefined facilities from the catalog.
     */
    public function getAllFacilities() {
        if (!$this->conn) {
            return [];
        }

        $sql = "SELECT facility_id, facility_name, category, description FROM facilities ORDER BY category ASC, facility_id ASC";
        $result = $this->conn->query($sql);
        $facilities = [];

        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $facilities[] = [
                    'facility_id' => trim((string)$row['facility_id']),
                    'facility_name' => $row['facility_name'],
                    'category' => $row['category'],
                    'description' => $row['description'] ?? ''
                ];
            }
        }

        return $facilities;
    }

    /**
     * Retrieve aggregate room inventory statistics for KPI ribbons.
     */
    public function getRoomStats($checkInDate = null, $checkOutDate = null) {
        if (!$this->conn) {
            return [
                'total' => 0,
                'available' => 0,
                'occupied' => 0,
                'maintenance' => 0,
                'occupancy_rate' => 0
            ];
        }

        $sql = "SELECT 
                    COUNT(*) AS total_rooms,
                    SUM(CASE WHEN UPPER(status) = 'MAINTENANCE' THEN 1 ELSE 0 END) AS maintenance_rooms
                FROM room";
        $totalResult = $this->conn->query($sql);
        $totalRow = $totalResult ? $totalResult->fetch_assoc() : [];
        $total = (int)($totalRow['total_rooms'] ?? 0);
        $maintenance = (int)($totalRow['maintenance_rooms'] ?? 0);

        if (!empty($checkInDate) && !empty($checkOutDate)) {
            $occStmt = $this->conn->prepare("
                SELECT COUNT(DISTINCT rr.room_id) AS occupied_count
                FROM room_reservation rr
                JOIN reservation res ON rr.reservation_id = res.reservation_id
                JOIN room r ON rr.room_id = r.room_id
                WHERE UPPER(r.status) != 'MAINTENANCE'
                  AND res.status != 'CANCEL'
                  AND rr.check_in_date < ? AND rr.check_out_date > ?
            ");
            if ($occStmt) {
                $occStmt->bind_param("ss", $checkOutDate, $checkInDate);
                $occStmt->execute();
                $occRow = $occStmt->get_result()->fetch_assoc();
                $occupied = (int)($occRow['occupied_count'] ?? 0);
                $occStmt->close();
            } else {
                $occupied = 0;
            }
        } else {
            $today = date('Y-m-d');
            $occSql = "SELECT COUNT(DISTINCT rr.room_id) AS occupied_count
                       FROM room_reservation rr
                       JOIN reservation res ON rr.reservation_id = res.reservation_id
                       JOIN room r ON rr.room_id = r.room_id
                       WHERE UPPER(r.status) != 'MAINTENANCE'
                         AND res.status != 'CANCEL'
                         AND rr.check_in_date <= '{$today}' AND rr.check_out_date > '{$today}'";
            $occRes = $this->conn->query($occSql);
            $occRow = $occRes ? $occRes->fetch_assoc() : [];
            $occupied = (int)($occRow['occupied_count'] ?? 0);
        }

        $available = max(0, $total - $maintenance - $occupied);
        $occRate = ($total > 0) ? round(($occupied / $total) * 100) : 0;

        return [
            'total' => $total,
            'available' => $available,
            'occupied' => $occupied,
            'maintenance' => $maintenance,
            'occupancy_rate' => $occRate
        ];
    }

    /**
     * Create a new room in inventory with associated facilities.
     */
    public function createRoom(array $data) {
        if (!$this->conn) {
            throw new Exception("Database connection unavailable");
        }

        $roomName = trim($data['room_name'] ?? '');
        $pricePerNight = (float)($data['price_per_night'] ?? 0);
        $roomType = substr(trim($data['room_type'] ?? 'Single Deluxe'), 0, 25);
        $capacity = max(1, min(99, (int)($data['capacity'] ?? 1)));
        $description = trim($data['description'] ?? '');
        $dbStatus = SchemaHelper::normalizeRoomStatusForDb($data['status'] ?? 'AVAILABLE');
        $pictureSupport = trim($data['picture_support'] ?? 'assets/images/rooms/room_101.jpg');
        $facilityIds = isset($data['facility_ids']) && is_array($data['facility_ids']) ? $data['facility_ids'] : [];

        if ($roomName === '') {
            throw new Exception("Room / Unit name is required");
        }
        if ($pricePerNight < 0) {
            throw new Exception("Nightly rate must not be negative");
        }

        $this->conn->begin_transaction();

        try {
            $newRoomId = !empty($data['room_id'])
                ? substr(trim((string)$data['room_id']), 0, 4)
                : SchemaHelper::generateNextId($this->conn, 'room', 'room_id', 'R', 3);

            $sql = "INSERT INTO room (room_id, room_name, price_per_night, room_type, capacity, description, status, picture_support) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt = $this->conn->prepare($sql);
            if (!$stmt) {
                throw new Exception("Failed to prepare room insert statement: " . $this->conn->error);
            }

            $stmt->bind_param("ssdsisss", $newRoomId, $roomName, $pricePerNight, $roomType, $capacity, $description, $dbStatus, $pictureSupport);
            if (!$stmt->execute()) {
                throw new Exception("Failed to insert room: " . $stmt->error);
            }
            $stmt->close();

            if (!empty($facilityIds)) {
                $facSql = "INSERT INTO room_facilities (room_id, facility_id, quantity) VALUES (?, ?, 1)
                           ON DUPLICATE KEY UPDATE quantity = 1";
                $facStmt = $this->conn->prepare($facSql);
                if ($facStmt) {
                    foreach ($facilityIds as $fid) {
                        $fid = trim((string)$fid);
                        if ($fid !== '') {
                            $facStmt->bind_param("ss", $newRoomId, $fid);
                            $facStmt->execute();
                        }
                    }
                    $facStmt->close();
                }
            }

            $this->conn->commit();
            return $this->getRoomById($newRoomId);
        } catch (Exception $e) {
            $this->conn->rollback();
            throw $e;
        }
    }

    /**
     * Update an existing room's details and attached facilities.
     */
    public function updateRoom($roomId, array $data) {
        if (!$this->conn) {
            throw new Exception("Database connection unavailable");
        }

        $roomId = trim((string)$roomId);
        if ($roomId === '') {
            throw new Exception("Invalid room ID");
        }

        $existing = $this->getRoomById($roomId);
        if (!$existing) {
            throw new Exception("Room with ID {$roomId} not found");
        }

        $roomName = trim($data['room_name'] ?? $existing->getRoomName());
        $pricePerNight = isset($data['price_per_night']) ? (float)$data['price_per_night'] : $existing->getPricePerNight();
        $roomType = substr(trim($data['room_type'] ?? $existing->getRoomType()), 0, 25);
        $capacity = max(1, min(99, isset($data['capacity']) ? (int)$data['capacity'] : $existing->getCapacity()));
        $description = isset($data['description']) ? trim($data['description']) : $existing->getDescription();
        $dbStatus = SchemaHelper::normalizeRoomStatusForDb($data['status'] ?? $existing->getStatus());
        $pictureSupport = isset($data['picture_support']) && $data['picture_support'] !== ''
            ? trim($data['picture_support'])
            : $existing->getPictureSupport();

        $this->conn->begin_transaction();

        try {
            $sql = "UPDATE room SET room_name = ?, price_per_night = ?, room_type = ?, capacity = ?, description = ?, status = ?, picture_support = ? WHERE room_id = ?";
            $stmt = $this->conn->prepare($sql);
            if (!$stmt) {
                throw new Exception("Failed to prepare room update: " . $this->conn->error);
            }

            $stmt->bind_param("sdsissss", $roomName, $pricePerNight, $roomType, $capacity, $description, $dbStatus, $pictureSupport, $roomId);
            if (!$stmt->execute()) {
                throw new Exception("Failed to execute room update: " . $stmt->error);
            }
            $stmt->close();

            if (isset($data['facility_ids']) && is_array($data['facility_ids'])) {
                $delStmt = $this->conn->prepare("DELETE FROM room_facilities WHERE room_id = ?");
                if ($delStmt) {
                    $delStmt->bind_param("s", $roomId);
                    $delStmt->execute();
                    $delStmt->close();
                }

                if (!empty($data['facility_ids'])) {
                    $insStmt = $this->conn->prepare("INSERT INTO room_facilities (room_id, facility_id, quantity) VALUES (?, ?, 1)");
                    if ($insStmt) {
                        foreach ($data['facility_ids'] as $fid) {
                            $fid = trim((string)$fid);
                            if ($fid !== '') {
                                $insStmt->bind_param("ss", $roomId, $fid);
                                $insStmt->execute();
                            }
                        }
                        $insStmt->close();
                    }
                }
            }

            $this->conn->commit();
            return $this->getRoomById($roomId);
        } catch (Exception $e) {
            $this->conn->rollback();
            throw $e;
        }
    }

    /**
     * Delete a room from inventory after ensuring no active or future reservations exist.
     */
    public function deleteRoom($roomId) {
        if (!$this->conn) {
            return ['success' => false, 'code' => 500, 'message' => 'Database connection unavailable'];
        }

        $roomId = trim((string)$roomId);
        if ($roomId === '') {
            return ['success' => false, 'code' => 400, 'message' => 'Invalid room ID'];
        }

        $existing = $this->getRoomById($roomId);
        if (!$existing) {
            return ['success' => false, 'code' => 404, 'message' => "Room #{$roomId} does not exist"];
        }

        $chkSql = "SELECT COUNT(*) AS active_cnt, MAX(rr.check_out_date) AS latest_checkout
                   FROM room_reservation rr
                   JOIN reservation res ON rr.reservation_id = res.reservation_id
                   WHERE rr.room_id = ?
                     AND UPPER(res.status) != 'CANCEL'
                     AND (rr.check_in_date >= CURDATE() OR rr.check_out_date >= CURDATE())";
        $stmtChk = $this->conn->prepare($chkSql);
        if (!$stmtChk) {
            throw new Exception("Failed to prepare reservation conflict check: " . $this->conn->error);
        }
        $stmtChk->bind_param("s", $roomId);
        if (!$stmtChk->execute()) {
            $err = $stmtChk->error;
            $stmtChk->close();
            throw new Exception("Failed to check reservation conflicts: " . $err);
        }
        $res = $stmtChk->get_result();
        $row = $res ? $res->fetch_assoc() : null;
        $stmtChk->close();

        $activeCount = (int)($row['active_cnt'] ?? 0);
        $latestCheckout = $row['latest_checkout'] ?? null;
        if ($activeCount > 0) {
            $untilNote = $latestCheckout ? " (latest check-out: {$latestCheckout})" : "";
            $isMaintenance = strtolower((string)$existing->getStatus()) === 'maintenance';
            $message = $isMaintenance
                ? "Cannot delete room '{$existing->getRoomName()}': unit is currently under maintenance, but still has {$activeCount} active/future reservation(s){$untilNote}. Deletion can only occur when there are no reservations with check-in or check-out dates in the future."
                : "Cannot delete room '{$existing->getRoomName()}': unit still has {$activeCount} active/future reservation(s){$untilNote}. Please change the room status to 'Under Maintenance' first to prevent new bookings; deletion can only occur when there are no reservations with check-in or check-out dates in the future.";
            return [
                'success' => false,
                'code' => 409,
                'message' => $message
            ];
        }

        $this->conn->begin_transaction();

        try {
            $delRf = $this->conn->prepare("DELETE FROM room_facilities WHERE room_id = ?");
            if ($delRf) {
                $delRf->bind_param("s", $roomId);
                $delRf->execute();
                $delRf->close();
            }

            $delR = $this->conn->prepare("DELETE FROM room WHERE room_id = ?");
            if (!$delR) {
                throw new Exception("Failed to prepare room delete: " . $this->conn->error);
            }
            $delR->bind_param("s", $roomId);
            if (!$delR->execute()) {
                throw new Exception("Failed to delete room: " . $delR->error);
            }
            $delR->close();

            $this->conn->commit();
            return [
                'success' => true,
                'message' => "Room '{$existing->getRoomName()}' (ID: {$roomId}) successfully removed from inventory."
            ];
        } catch (Exception $e) {
            $this->conn->rollback();
            throw $e;
        }
    }

    /**
     * Helper to map a database query row into a Room instance with Facility models attached.
     */
    private function mapRowToRoom(array $row) {
        $facilities = [];

        if (!empty($row['facilities_data'])) {
            $facilityTokens = explode('||', $row['facilities_data']);
            foreach ($facilityTokens as $token) {
                $parts = explode('::', $token);
                if (count($parts) >= 2) {
                    $facId = !empty($parts[0]) ? trim((string)$parts[0]) : null;
                    $facName = $parts[1] ?? '';
                    $facCat = $parts[2] ?? '';
                    $facDesc = $parts[3] ?? '';
                    $facQty = isset($parts[4]) ? (int)$parts[4] : 1;

                    $facilities[] = new Facility($facId, $facName, $facCat, $facDesc, $facQty);
                }
            }
        }

        return new Room(
            $row['room_id'] ?? null,
            $row['room_name'] ?? '',
            $row['price_per_night'] ?? 0.0,
            $row['room_type'] ?? '',
            $row['capacity'] ?? 1,
            $row['description'] ?? '',
            $row['status'] ?? 'AVAILABLE',
            $row['picture_support'] ?? '',
            $facilities
        );
    }
}
?>
