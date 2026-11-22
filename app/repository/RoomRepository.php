<?php
require_once(__DIR__ . "/../model/Room.php");
require_once(__DIR__ . "/../model/Facility.php");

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
                require(__DIR__ . "/../../config/db/database.php");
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
     * @param string|null $type room_type filter (e.g. 'Single Deluxe', 'Double Standard')
     * @param string|null $checkInDate Check-in date (Y-m-d)
     * @param string|null $checkOutDate Check-out date (Y-m-d)
     * @return Room[]
     */
    public function getAllRooms($status = null, $type = null, $checkInDate = null, $checkOutDate = null) {
        if (!$this->conn) {
            return [];
        }

        // 1. Determine booked rooms for the given date range or for today
        $bookedRoomIds = [];
        if (!empty($checkInDate) && !empty($checkOutDate)) {
            $stmtBooked = $this->conn->prepare("
                SELECT DISTINCT room_id FROM room_reservations 
                WHERE check_in_date < ? AND check_out_date > ?
            ");
            if ($stmtBooked) {
                $stmtBooked->bind_param("ss", $checkOutDate, $checkInDate);
                $stmtBooked->execute();
                $resBooked = $stmtBooked->get_result();
                while ($bRow = $resBooked->fetch_assoc()) {
                    $bookedRoomIds[] = (int)$bRow['room_id'];
                }
                $stmtBooked->close();
            }
        } elseif (!empty($checkInDate)) {
            $nextDay = date('Y-m-d', strtotime($checkInDate . ' +1 day'));
            $stmtBooked = $this->conn->prepare("
                SELECT DISTINCT room_id FROM room_reservations 
                WHERE check_in_date < ? AND check_out_date > ?
            ");
            if ($stmtBooked) {
                $stmtBooked->bind_param("ss", $nextDay, $checkInDate);
                $stmtBooked->execute();
                $resBooked = $stmtBooked->get_result();
                while ($bRow = $resBooked->fetch_assoc()) {
                    $bookedRoomIds[] = (int)$bRow['room_id'];
                }
                $stmtBooked->close();
            }
        } else {
            $today = date('Y-m-d');
            $resBooked = $this->conn->query("
                SELECT DISTINCT room_id FROM room_reservations 
                WHERE check_in_date <= '{$today}' AND check_out_date > '{$today}'
            ");
            if ($resBooked) {
                while ($bRow = $resBooked->fetch_assoc()) {
                    $bookedRoomIds[] = (int)$bRow['room_id'];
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
                FROM rooms r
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
        if ($filterStatusNorm === 'occupied') {
            $filterStatusNorm = 'booked';
        }

        foreach ($rawRooms as $row) {
            $roomObj = $this->mapRowToRoom($row);
            $rId = $roomObj->getRoomId();
            $staticStatus = strtolower($roomObj->getStatus());

            // Compute dynamic status based on maintenance and date overlap
            if ($staticStatus === 'maintenance') {
                $effectiveStatus = 'maintenance';
            } elseif (in_array($rId, $bookedRoomIds)) {
                $effectiveStatus = 'occupied';
            } else {
                $effectiveStatus = 'available';
            }

            $roomObj->setStatus($effectiveStatus);

            // Filter if status filter was provided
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
     *
     * @param int $roomId
     * @param string|null $checkInDate
     * @param string|null $checkOutDate
     * @return Room|null
     */
    public function getRoomById($roomId, $checkInDate = null, $checkOutDate = null) {
        if (!$this->conn) {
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
                FROM rooms r
                LEFT JOIN room_facilities rf ON r.room_id = rf.room_id
                LEFT JOIN facilities f ON rf.facility_id = f.facility_id
                WHERE r.room_id = ?
                GROUP BY r.room_id
                LIMIT 1";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return null;
        }

        $stmt->bind_param("i", $roomId);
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
                    $stmtB = $this->conn->prepare("SELECT 1 FROM room_reservations WHERE room_id = ? AND check_in_date < ? AND check_out_date > ? LIMIT 1");
                    $stmtB->bind_param("iss", $roomId, $checkOutDate, $checkInDate);
                    $stmtB->execute();
                    if ($stmtB->get_result()->fetch_row()) {
                        $room->setStatus('occupied');
                    } else {
                        $room->setStatus('available');
                    }
                    $stmtB->close();
                } else {
                    $today = date('Y-m-d');
                    $stmtB = $this->conn->prepare("SELECT 1 FROM room_reservations WHERE room_id = ? AND check_in_date <= ? AND check_out_date > ? LIMIT 1");
                    $stmtB->bind_param("iss", $roomId, $today, $today);
                    $stmtB->execute();
                    if ($stmtB->get_result()->fetch_row()) {
                        $room->setStatus('occupied');
                    } else {
                        $room->setStatus('available');
                    }
                    $stmtB->close();
                }
            }
        }

        return $room;
    }

    /**
     * Fetch all distinct room types from the database.
     *
     * @return string[]
     */
    public function getRoomTypes() {
        if (!$this->conn) {
            return [];
        }

        $types = [];
        $sql = "SELECT DISTINCT room_type FROM rooms WHERE room_type IS NOT NULL AND room_type != '' ORDER BY room_type ASC";
        $result = $this->conn->query($sql);

        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $types[] = $row['room_type'];
            }
        }

        return $types;
    }

    /**
     * Update room status ('available', 'occupied', 'maintenance').
     * Uses prepared statements for SQL injection safety.
     *
     * @param int $roomId
     * @param string $status
     * @return bool
     */
    public function updateRoomStatus($roomId, $status) {
        if (!$this->conn) {
            return false;
        }

        $normalizedStatus = strtolower(trim($status));
        if ($normalizedStatus === 'booked') {
            $normalizedStatus = 'occupied';
        }

        $allowedStatuses = ['available', 'occupied', 'maintenance'];
        if (!in_array($normalizedStatus, $allowedStatuses)) {
            return false;
        }

        $sql = "UPDATE rooms SET status = ? WHERE room_id = ?";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return false;
        }

        $stmt->bind_param("si", $normalizedStatus, $roomId);
        $success = $stmt->execute();
        $stmt->close();

        return $success;
    }

    /**
     * Fetch all predefined facilities from the catalog.
     *
     * @return array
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
                    'facility_id' => (int)$row['facility_id'],
                    'facility_name' => $row['facility_name'],
                    'category' => $row['category'],
                    'description' => $row['description'] ?? ''
                ];
            }
        }

        return $facilities;
    }

    /**
     * Retrieve aggregate room inventory statistics for KPI ribbons,
     * calculating occupancy based on active reservations.
     *
     * @param string|null $checkInDate
     * @param string|null $checkOutDate
     * @return array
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

        // Count total rooms & maintenance
        $sql = "SELECT 
                    COUNT(*) AS total_rooms,
                    SUM(CASE WHEN LOWER(status) = 'maintenance' THEN 1 ELSE 0 END) AS maintenance_rooms
                FROM rooms";
        $totalResult = $this->conn->query($sql);
        $totalRow = $totalResult ? $totalResult->fetch_assoc() : [];
        $total = (int)($totalRow['total_rooms'] ?? 0);
        $maintenance = (int)($totalRow['maintenance_rooms'] ?? 0);

        // Count occupied rooms during dates or today
        if (!empty($checkInDate) && !empty($checkOutDate)) {
            $occStmt = $this->conn->prepare("
                SELECT COUNT(DISTINCT rr.room_id) AS occupied_count
                FROM room_reservations rr
                JOIN rooms r ON rr.room_id = r.room_id
                WHERE r.status != 'maintenance'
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
                       FROM room_reservations rr
                       JOIN rooms r ON rr.room_id = r.room_id
                       WHERE r.status != 'maintenance'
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
     * Transactional execution ensures data integrity.
     *
     * @param array $data
     * @return Room|null
     * @throws Exception
     */
    public function createRoom(array $data) {
        if (!$this->conn) {
            throw new Exception("Database connection unavailable");
        }

        $roomName = trim($data['room_name'] ?? '');
        $pricePerNight = (float)($data['price_per_night'] ?? 0);
        $roomType = trim($data['room_type'] ?? 'Single Deluxe');
        $capacity = (int)($data['capacity'] ?? 1);
        $description = trim($data['description'] ?? '');
        $status = strtolower(trim($data['status'] ?? 'available'));
        $pictureSupport = trim($data['picture_support'] ?? 'assets/images/rooms/room_101.jpeg');
        $facilityIds = isset($data['facility_ids']) && is_array($data['facility_ids']) ? $data['facility_ids'] : [];

        if (empty($roomName)) {
            throw new Exception("Room / Unit name is required");
        }
        if ($pricePerNight <= 0) {
            throw new Exception("Nightly rate must be greater than zero");
        }
        if ($capacity < 1) {
            $capacity = 1;
        }

        $allowedStatuses = ['available', 'occupied', 'maintenance'];
        if (!in_array($status, $allowedStatuses)) {
            $status = 'available';
        }

        $this->conn->begin_transaction();

        try {
            $sql = "INSERT INTO rooms (room_name, price_per_night, room_type, capacity, description, status, picture_support) 
                    VALUES (?, ?, ?, ?, ?, ?, ?)";
            $stmt = $this->conn->prepare($sql);
            if (!$stmt) {
                throw new Exception("Failed to prepare room insert statement: " . $this->conn->error);
            }

            $stmt->bind_param("sdsisss", $roomName, $pricePerNight, $roomType, $capacity, $description, $status, $pictureSupport);
            if (!$stmt->execute()) {
                throw new Exception("Failed to insert room: " . $stmt->error);
            }

            $newRoomId = (int)$this->conn->insert_id;
            $stmt->close();

            // Insert facility mappings into room_facilities junction table
            if (!empty($facilityIds)) {
                $facSql = "INSERT INTO room_facilities (room_id, facility_id, quantity) VALUES (?, ?, 1)
                           ON DUPLICATE KEY UPDATE quantity = 1";
                $facStmt = $this->conn->prepare($facSql);
                if ($facStmt) {
                    foreach ($facilityIds as $fid) {
                        $fid = (int)$fid;
                        if ($fid > 0) {
                            $facStmt->bind_param("ii", $newRoomId, $fid);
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
     * Transactional execution ensures data integrity.
     *
     * @param int $roomId
     * @param array $data
     * @return Room|null
     * @throws Exception
     */
    public function updateRoom($roomId, array $data) {
        if (!$this->conn) {
            throw new Exception("Database connection unavailable");
        }

        $roomId = (int)$roomId;
        if ($roomId <= 0) {
            throw new Exception("Invalid room ID");
        }

        // Verify room exists
        $existing = $this->getRoomById($roomId);
        if (!$existing) {
            throw new Exception("Room with ID {$roomId} not found");
        }

        $roomName = trim($data['room_name'] ?? $existing->getRoomName());
        $pricePerNight = isset($data['price_per_night']) ? (float)$data['price_per_night'] : $existing->getPricePerNight();
        $roomType = trim($data['room_type'] ?? $existing->getRoomType());
        $capacity = isset($data['capacity']) ? (int)$data['capacity'] : $existing->getCapacity();
        $description = isset($data['description']) ? trim($data['description']) : $existing->getDescription();
        $status = isset($data['status']) ? strtolower(trim($data['status'])) : $existing->getStatus();
        $pictureSupport = isset($data['picture_support']) && $data['picture_support'] !== '' 
            ? trim($data['picture_support']) 
            : $existing->getPictureSupport();

        $allowedStatuses = ['available', 'occupied', 'maintenance'];
        if (!in_array($status, $allowedStatuses)) {
            $status = $existing->getStatus();
        }

        $this->conn->begin_transaction();

        try {
            $sql = "UPDATE rooms SET room_name = ?, price_per_night = ?, room_type = ?, capacity = ?, description = ?, status = ?, picture_support = ? WHERE room_id = ?";
            $stmt = $this->conn->prepare($sql);
            if (!$stmt) {
                throw new Exception("Failed to prepare room update: " . $this->conn->error);
            }

            $stmt->bind_param("sdsisssi", $roomName, $pricePerNight, $roomType, $capacity, $description, $status, $pictureSupport, $roomId);
            if (!$stmt->execute()) {
                throw new Exception("Failed to execute room update: " . $stmt->error);
            }
            $stmt->close();

            // Synchronize attached facilities if explicitly provided
            if (isset($data['facility_ids']) && is_array($data['facility_ids'])) {
                $delSql = "DELETE FROM room_facilities WHERE room_id = ?";
                $delStmt = $this->conn->prepare($delSql);
                if ($delStmt) {
                    $delStmt->bind_param("i", $roomId);
                    $delStmt->execute();
                    $delStmt->close();
                }

                if (!empty($data['facility_ids'])) {
                    $insSql = "INSERT INTO room_facilities (room_id, facility_id, quantity) VALUES (?, ?, 1)";
                    $insStmt = $this->conn->prepare($insSql);
                    if ($insStmt) {
                        foreach ($data['facility_ids'] as $fid) {
                            $fid = (int)$fid;
                            if ($fid > 0) {
                                $insStmt->bind_param("ii", $roomId, $fid);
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
     * Delete a room from inventory after checking for active reservation conflicts.
     *
     * @param int $roomId
     * @param bool $forceForceful
     * @return array ['success' => bool, 'message' => string]
     * @throws Exception
     */
    public function deleteRoom($roomId, $force = false) {
        if (!$this->conn) {
            return ['success' => false, 'message' => 'Database connection unavailable'];
        }

        $roomId = (int)$roomId;
        if ($roomId <= 0) {
            return ['success' => false, 'message' => 'Invalid room ID'];
        }

        $existing = $this->getRoomById($roomId);
        if (!$existing) {
            return ['success' => false, 'message' => "Room #{$roomId} does not exist"];
        }

        // Conflict check: Check for active or upcoming reservations (check_out_date >= CURDATE())
        $chkSql = "SELECT COUNT(*) AS active_cnt 
                   FROM room_reservations
                   WHERE room_id = ? AND check_out_date >= CURDATE()";
        $stmtChk = $this->conn->prepare($chkSql);
        if ($stmtChk) {
            $stmtChk->bind_param("i", $roomId);
            $stmtChk->execute();
            $res = $stmtChk->get_result();
            if ($row = $res->fetch_assoc()) {
                $activeCount = (int)$row['active_cnt'];
                if ($activeCount > 0 && !$force) {
                    $stmtChk->close();
                    return [
                        'success' => false,
                        'message' => "Cannot delete room '{$existing->getRoomName()}': unit has {$activeCount} active/future reservation(s). Consider setting its status to 'maintenance' instead."
                    ];
                }
            }
            $stmtChk->close();
        }

        $this->conn->begin_transaction();

        try {
            // Remove junction rows first
            $delRf = $this->conn->prepare("DELETE FROM room_facilities WHERE room_id = ?");
            if ($delRf) {
                $delRf->bind_param("i", $roomId);
                $delRf->execute();
                $delRf->close();
            }

            // Remove room row
            $delR = $this->conn->prepare("DELETE FROM rooms WHERE room_id = ?");
            if (!$delR) {
                throw new Exception("Failed to prepare room delete: " . $this->conn->error);
            }
            $delR->bind_param("i", $roomId);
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
     *
     * @param array $row
     * @return Room
     */
    private function mapRowToRoom(array $row) {
        $facilities = [];

        if (!empty($row['facilities_data'])) {
            $facilityTokens = explode('||', $row['facilities_data']);
            foreach ($facilityTokens as $token) {
                $parts = explode('::', $token);
                if (count($parts) >= 2) {
                    $facId = !empty($parts[0]) ? (int)$parts[0] : null;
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
            $row['status'] ?? 'available',
            $row['picture_support'] ?? '',
            $facilities
        );
    }
}
?>
