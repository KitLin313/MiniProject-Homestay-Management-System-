<?php
require_once(__DIR__ . "/../../config/db/database.php");
require_once(__DIR__ . "/../model/Reservation.php");
require_once(__DIR__ . "/../model/Payment.php");

class ReservationRepository {
    private $conn;

    public function __construct($dbConnection = null) {
        if ($dbConnection !== null) {
            $this->conn = $dbConnection;
        } else {
            global $conn;
            $this->conn = $conn;
        }
    }

    /**
     * Get or create customer record by user_id
     */
    public function getCustIdByUserId($userId) {
        $stmt = $this->conn->prepare("SELECT cust_id FROM customers WHERE user_id = ? LIMIT 1");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($row = $result->fetch_assoc()) {
            $stmt->close();
            return (int)$row['cust_id'];
        }
        $stmt->close();

        // If customer record doesn't exist yet, create one
        $defaultAddress = "Golden Homestay Guest, Malaysia";
        $insertStmt = $this->conn->prepare("INSERT INTO customers (user_id, address) VALUES (?, ?)");
        $insertStmt->bind_param("is", $userId, $defaultAddress);
        $insertStmt->execute();
        $newCustId = $insertStmt->insert_id;
        $insertStmt->close();
        return (int)$newCustId;
    }

    /**
     * Get Customer Profile Info including user details
     */
    public function getCustomerDetails($custId) {
        $sql = "SELECT c.cust_id, c.user_id, c.address, u.name, u.email, u.phone_num, u.role
                FROM customers c
                JOIN users u ON c.user_id = u.user_id
                WHERE c.cust_id = ? LIMIT 1";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param("i", $custId);
        $stmt->execute();
        $result = $stmt->get_result();
        $data = $result->fetch_assoc();
        $stmt->close();
        return $data;
    }

    /**
     * Create Reservation with ACID transaction
     *
     * @param int $custId
     * @param int|array $roomIds Single room_id or array of room_ids
     * @param string $checkInDate (Y-m-d)
     * @param int $durationNights
     * @param string $paymentMethod
     * @param float $subtotal
     * @param float $taxes
     * @param float $grandTotal
     * @return array Result [success => bool, reservation_id => int, message => string, summary => array]
     */
    public function createReservation($custId, $roomIds, $checkInDate, $durationNights, $paymentMethod = 'Credit Card', $subtotal = 0.0, $taxes = null, $grandTotal = null) {
        // Normalize roomIds to array
        $rooms = is_array($roomIds) ? $roomIds : [$roomIds];
        $rooms = array_values(array_filter(array_map('intval', $rooms)));

        if (empty($rooms)) {
            return ['success' => false, 'message' => 'No valid rooms selected for reservation.'];
        }

        $durationNights = max(1, (int)$durationNights);
        $checkInDateTime = new DateTime($checkInDate ?: date('Y-m-d'));
        $checkInDateFormatted = $checkInDateTime->format('Y-m-d');
        $checkOutDateTime = (clone $checkInDateTime)->modify("+{$durationNights} days");
        $checkOutDateFormatted = $checkOutDateTime->format('Y-m-d');

        // Verify and fetch room pricing if subtotal <= 0
        $roomDetails = [];
        $calculatedSubtotal = 0.0;
        foreach ($rooms as $roomId) {
            $stmtRoom = $this->conn->prepare("SELECT room_id, room_name, price_per_night, room_type, capacity, status FROM rooms WHERE room_id = ?");
            $stmtRoom->bind_param("i", $roomId);
            $stmtRoom->execute();
            $roomData = $stmtRoom->get_result()->fetch_assoc();
            $stmtRoom->close();

            if (!$roomData) {
                return ['success' => false, 'message' => "Room ID {$roomId} does not exist."];
            }

            // Check physical/admin status (maintenance)
            if (strtolower($roomData['status']) === 'maintenance') {
                return ['success' => false, 'message' => "Room '{$roomData['room_name']}' is currently under maintenance and cannot be reserved."];
            }

            // Date-range conflict check:
            // An overlap occurs when: existing_check_in < requested_check_out AND existing_check_out > requested_check_in
            $checkStmt = $this->conn->prepare("
                SELECT rr.check_in_date, rr.check_out_date 
                FROM room_reservations rr
                WHERE rr.room_id = ? 
                  AND rr.check_in_date < ? 
                  AND rr.check_out_date > ?
                LIMIT 1
            ");
            $checkStmt->bind_param("iss", $roomId, $checkOutDateFormatted, $checkInDateFormatted);
            $checkStmt->execute();
            $conflict = $checkStmt->get_result()->fetch_assoc();
            $checkStmt->close();

            if ($conflict) {
                return [
                    'success' => false, 
                    'message' => "Room '{$roomData['room_name']}' is already booked from {$conflict['check_in_date']} to {$conflict['check_out_date']}. Please choose different dates."
                ];
            }

            $roomDetails[] = $roomData;
            $calculatedSubtotal += ((float)$roomData['price_per_night'] * $durationNights);
        }

        if ($subtotal <= 0) {
            $subtotal = $calculatedSubtotal;
        }

        // Calculate 6% Service Tax (SST) and Grand Total
        if ($taxes === null || $taxes <= 0) {
            $taxes = round($subtotal * 0.06, 2);
        }
        if ($grandTotal === null || $grandTotal <= 0) {
            $grandTotal = round($subtotal + $taxes, 2);
        }

        // Start ACID Database Transaction
        $this->conn->begin_transaction();

        try {
            // 1. Insert into reservation table
            $reserveDate = date('Y-m-d');
            $stmtRes = $this->conn->prepare("INSERT INTO reservation (cust_id, reserve_date) VALUES (?, ?)");
            if (!$stmtRes) {
                throw new Exception("Prepare reservation failed: " . $this->conn->error);
            }
            $stmtRes->bind_param("is", $custId, $reserveDate);
            if (!$stmtRes->execute()) {
                throw new Exception("Insert reservation failed: " . $stmtRes->error);
            }
            $reservationId = $stmtRes->insert_id;
            $stmtRes->close();

            // 2. Insert into room_reservations table
            // Note: Room availability is date-driven; we do NOT permanently lock rooms.status = 'occupied'
            $stmtRR = $this->conn->prepare("INSERT INTO room_reservations (room_id, reservation_id, check_in_date, duration, check_out_date) VALUES (?, ?, ?, ?, ?)");

            if (!$stmtRR) {
                throw new Exception("Prepare room reservation failed: " . $this->conn->error);
            }

            foreach ($rooms as $roomId) {
                $stmtRR->bind_param("iisis", $roomId, $reservationId, $checkInDateFormatted, $durationNights, $checkOutDateFormatted);
                if (!$stmtRR->execute()) {
                    throw new Exception("Insert room_reservations failed for room {$roomId}: " . $stmtRR->error);
                }
            }
            $stmtRR->close();

            // 3. Insert into payments table
            $paymentStatus = 'completed';
            $paymentDatetime = date('Y-m-d H:i:s');
            $stmtPay = $this->conn->prepare("INSERT INTO payments (reservation_id, subtotal, taxes, grand_total, payment_method, payment_datetime, status) VALUES (?, ?, ?, ?, ?, ?, ?)");
            if (!$stmtPay) {
                throw new Exception("Prepare payment failed: " . $this->conn->error);
            }
            $stmtPay->bind_param("idddsss", $reservationId, $subtotal, $taxes, $grandTotal, $paymentMethod, $paymentDatetime, $paymentStatus);
            if (!$stmtPay->execute()) {
                throw new Exception("Insert payment failed: " . $stmtPay->error);
            }
            $paymentId = $stmtPay->insert_id;
            $stmtPay->close();

            // Commit transaction
            $this->conn->commit();

            $bookingReference = 'GHS-2026-' . str_pad((string)$reservationId, 4, '0', STR_PAD_LEFT);

            return [
                'success' => true,
                'reservation_id' => $reservationId,
                'payment_id' => $paymentId,
                'booking_reference' => $bookingReference,
                'message' => 'Reservation created and payment processed successfully.',
                'summary' => [
                    'reservation_id' => $reservationId,
                    'booking_reference' => $bookingReference,
                    'rooms' => $roomDetails,
                    'check_in_date' => $checkInDateFormatted,
                    'check_out_date' => $checkOutDateFormatted,
                    'duration' => $durationNights,
                    'subtotal' => $subtotal,
                    'taxes' => $taxes,
                    'grand_total' => $grandTotal,
                    'payment_method' => $paymentMethod,
                    'payment_status' => $paymentStatus,
                    'payment_datetime' => $paymentDatetime
                ]
            ];
        } catch (Exception $e) {
            // Rollback on any failure
            $this->conn->rollback();
            return [
                'success' => false,
                'message' => 'Transaction failed: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Get all reservations for a customer
     * Joining reservation, room_reservations, rooms, and payments
     *
     * @param int $custId
     * @return array
     */
    public function getReservationsByCustomer($custId) {
        $sql = "SELECT 
                    r.reservation_id,
                    r.cust_id,
                    r.reserve_date,
                    rr.room_id,
                    rr.check_in_date,
                    rr.duration,
                    rr.check_out_date,
                    rm.room_name,
                    rm.room_type,
                    rm.price_per_night,
                    rm.capacity,
                    rm.picture_support,
                    p.payment_id,
                    p.subtotal,
                    p.taxes,
                    p.grand_total,
                    p.payment_method,
                    p.payment_datetime,
                    p.status AS payment_status
                FROM reservation r
                JOIN room_reservations rr ON r.reservation_id = rr.reservation_id
                JOIN rooms rm ON rr.room_id = rm.room_id
                LEFT JOIN payments p ON r.reservation_id = p.reservation_id
                WHERE r.cust_id = ?
                ORDER BY r.reservation_id DESC, rr.room_id ASC";

        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param("i", $custId);
        $stmt->execute();
        $result = $stmt->get_result();

        $reservations = [];
        while ($row = $result->fetch_assoc()) {
            $resId = (int)$row['reservation_id'];
            if (!isset($reservations[$resId])) {
                $reservations[$resId] = [
                    'reservation_id' => $resId,
                    'booking_reference' => 'GHS-2026-' . str_pad((string)$resId, 4, '0', STR_PAD_LEFT),
                    'cust_id' => (int)$row['cust_id'],
                    'reserve_date' => $row['reserve_date'],
                    'check_in_date' => $row['check_in_date'],
                    'duration' => (int)$row['duration'],
                    'check_out_date' => $row['check_out_date'],
                    'payment_id' => $row['payment_id'],
                    'subtotal' => (float)$row['subtotal'],
                    'taxes' => (float)$row['taxes'],
                    'grand_total' => (float)$row['grand_total'],
                    'payment_method' => $row['payment_method'] ?? 'Credit Card',
                    'payment_status' => $row['payment_status'] ?? 'pending',
                    'payment_datetime' => $row['payment_datetime'],
                    'rooms' => []
                ];
            }

            $reservations[$resId]['rooms'][] = [
                'room_id' => (int)$row['room_id'],
                'room_name' => $row['room_name'],
                'room_type' => $row['room_type'],
                'price_per_night' => (float)$row['price_per_night'],
                'capacity' => (int)$row['capacity'],
                'picture_support' => $row['picture_support'],
                'check_in_date' => $row['check_in_date'],
                'check_out_date' => $row['check_out_date'],
                'duration' => (int)$row['duration']
            ];
        }
        $stmt->close();

        return array_values($reservations);
    }

    /**
     * Get detailed single reservation view with passenger details and payment breakdown
     *
     * @param int $reservationId
     * @return array|null
     */
    public function getReservationDetails($reservationId) {
        $sql = "SELECT 
                    r.reservation_id,
                    r.cust_id,
                    r.reserve_date,
                    c.user_id,
                    c.address,
                    u.name AS customer_name,
                    u.email AS customer_email,
                    u.phone_num AS customer_phone,
                    p.payment_id,
                    p.subtotal,
                    p.taxes,
                    p.grand_total,
                    p.payment_method,
                    p.payment_datetime,
                    p.status AS payment_status
                FROM reservation r
                JOIN customers c ON r.cust_id = c.cust_id
                JOIN users u ON c.user_id = u.user_id
                LEFT JOIN payments p ON r.reservation_id = p.reservation_id
                WHERE r.reservation_id = ?
                LIMIT 1";

        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param("i", $reservationId);
        $stmt->execute();
        $result = $stmt->get_result();
        $header = $result->fetch_assoc();
        $stmt->close();

        if (!$header) {
            return null;
        }

        // Fetch rooms for this reservation
        $sqlRooms = "SELECT 
                        rr.room_id,
                        rr.check_in_date,
                        rr.duration,
                        rr.check_out_date,
                        rm.room_name,
                        rm.room_type,
                        rm.price_per_night,
                        rm.capacity,
                        rm.description,
                        rm.picture_support,
                        rm.status AS room_status
                    FROM room_reservations rr
                    JOIN rooms rm ON rr.room_id = rm.room_id
                    WHERE rr.reservation_id = ?";
        $stmtR = $this->conn->prepare($sqlRooms);
        $stmtR->bind_param("i", $reservationId);
        $stmtR->execute();
        $resRooms = $stmtR->get_result();
        $rooms = [];
        while ($r = $resRooms->fetch_assoc()) {
            $rooms[] = $r;
        }
        $stmtR->close();

        $header['booking_reference'] = 'GHS-2026-' . str_pad((string)$reservationId, 4, '0', STR_PAD_LEFT);
        $header['rooms'] = $rooms;
        return $header;
    }

    /**
     * Get payment history for customer
     */
    public function getPaymentHistoryByCustomer($custId) {
        $sql = "SELECT 
                    p.payment_id,
                    p.reservation_id,
                    p.subtotal,
                    p.taxes,
                    p.grand_total,
                    p.payment_method,
                    p.payment_datetime,
                    p.status
                FROM payments p
                JOIN reservation r ON p.reservation_id = r.reservation_id
                WHERE r.cust_id = ?
                ORDER BY p.payment_datetime DESC";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param("i", $custId);
        $stmt->execute();
        $result = $stmt->get_result();
        $payments = [];
        while ($row = $result->fetch_assoc()) {
            $payments[] = $row;
        }
        $stmt->close();
        return $payments;
    }

    /**
     * Update dates for a reservation
     */
    public function updateReservationDates($reservationId, $newCheckInDate, $newDuration) {
        $newDuration = max(1, (int)$newDuration);
        $checkInDateTime = new DateTime($newCheckInDate);
        $checkInFormatted = $checkInDateTime->format('Y-m-d');
        $checkOutDateTime = (clone $checkInDateTime)->modify("+{$newDuration} days");
        $checkOutFormatted = $checkOutDateTime->format('Y-m-d');

        $stmt = $this->conn->prepare("UPDATE room_reservations SET check_in_date = ?, duration = ?, check_out_date = ? WHERE reservation_id = ?");
        $stmt->bind_param("sisi", $checkInFormatted, $newDuration, $checkOutFormatted, $reservationId);
        $success = $stmt->execute();
        $stmt->close();

        return $success;
    }

    /**
     * Get all available rooms, optionally filtered by date range
     *
     * @param string|null $checkInDate (Y-m-d)
     * @param string|null $checkOutDate (Y-m-d)
     * @return array
     */
    public function getAvailableRooms($checkInDate = null, $checkOutDate = null) {
        if (!empty($checkInDate) && !empty($checkOutDate)) {
            $sql = "SELECT r.room_id, r.room_name, r.price_per_night, r.room_type, r.capacity, r.description, r.picture_support, r.status 
                    FROM rooms r
                    WHERE r.status = 'available' 
                      AND r.room_id NOT IN (
                          SELECT rr.room_id 
                          FROM room_reservations rr
                          WHERE rr.check_in_date < ? AND rr.check_out_date > ?
                      )
                    ORDER BY r.room_id ASC";
            $stmt = $this->conn->prepare($sql);
            $stmt->bind_param("ss", $checkOutDate, $checkInDate);
            $stmt->execute();
            $result = $stmt->get_result();
            $rooms = [];
            while ($row = $result->fetch_assoc()) {
                $rooms[] = $row;
            }
            $stmt->close();
            return $rooms;
        }

        $sql = "SELECT room_id, room_name, price_per_night, room_type, capacity, description, picture_support, status 
                FROM rooms 
                WHERE status = 'available' 
                ORDER BY room_id ASC";
        $result = $this->conn->query($sql);
        $rooms = [];
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $rooms[] = $row;
            }
        }
        return $rooms;
    }

    /**
     * Check if a specific room is available for a date range
     *
     * @param int $roomId
     * @param string $checkInDate (Y-m-d)
     * @param string $checkOutDate (Y-m-d)
     * @param int|null $excludeReservationId
     * @return array [available => bool, message => string]
     */
    public function isRoomAvailable($roomId, $checkInDate, $checkOutDate, $excludeReservationId = null) {
        $roomId = (int)$roomId;
        $room = $this->getRoomById($roomId);
        if (!$room) {
            return ['available' => false, 'message' => "Room not found."];
        }
        if (strtolower($room['status']) === 'maintenance') {
            return ['available' => false, 'message' => "Room {$room['room_name']} is currently under maintenance."];
        }

        $sql = "SELECT rr.reservation_id, rr.check_in_date, rr.check_out_date 
                FROM room_reservations rr
                WHERE rr.room_id = ? 
                  AND rr.check_in_date < ? 
                  AND rr.check_out_date > ?";
        if ($excludeReservationId) {
            $sql .= " AND rr.reservation_id != " . (int)$excludeReservationId;
        }
        $sql .= " LIMIT 1";

        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param("iss", $roomId, $checkOutDate, $checkInDate);
        $stmt->execute();
        $conflict = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($conflict) {
            return [
                'available' => false,
                'message' => "Room {$room['room_name']} is already reserved from {$conflict['check_in_date']} to {$conflict['check_out_date']}."
            ];
        }

        return ['available' => true, 'message' => "Room is available."];
    }

    /**
     * Get all active and upcoming booked date ranges for a room
     *
     * @param int $roomId
     * @return array
     */
    public function getRoomBookedDateRanges($roomId) {
        $roomId = (int)$roomId;
        $sql = "SELECT check_in_date, check_out_date, duration 
                FROM room_reservations 
                WHERE room_id = ? AND check_out_date >= CURDATE()
                ORDER BY check_in_date ASC";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param("i", $roomId);
        $stmt->execute();
        $result = $stmt->get_result();
        $ranges = [];
        while ($row = $result->fetch_assoc()) {
            $ranges[] = $row;
        }
        $stmt->close();
        return $ranges;
    }

    /**
     * Get single room details
     */
    public function getRoomById($roomId) {
        $stmt = $this->conn->prepare("SELECT room_id, room_name, price_per_night, room_type, capacity, description, picture_support, status FROM rooms WHERE room_id = ?");
        $stmt->bind_param("i", $roomId);
        $stmt->execute();
        $result = $stmt->get_result();
        $room = $result->fetch_assoc();
        $stmt->close();
        return $room;
    }
}
