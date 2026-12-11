<?php
// Store and display reservation/payment timestamps in the homestay's local timezone.
date_default_timezone_set('Asia/Kuala_Lumpur');

require_once(__DIR__ . "/../../config/db/database.php");
require_once(__DIR__ . "/../model/Reservation.php");
require_once(__DIR__ . "/../model/Payment.php");
require_once(__DIR__ . "/../helper/SchemaHelper.php");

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
     * Get or create customer record by user_id (VARCHAR(4) e.g. 'U004').
     */
    public function getCustIdByUserId($userId) {
        $userId = SchemaHelper::normalizeUserId($userId, '');
        if ($userId === '') {
            throw new InvalidArgumentException('Valid user ID is required.');
        }

        $stmtUser = $this->conn->prepare("SELECT role, status FROM users WHERE user_id = ? LIMIT 1");
        $stmtUser->bind_param("s", $userId);
        $stmtUser->execute();
        $userRow = $stmtUser->get_result()->fetch_assoc();
        $stmtUser->close();

        if (!$userRow || strtolower(trim((string)($userRow['role'] ?? ''))) !== 'customer') {
            throw new RuntimeException('Only customer accounts can hold a customer booking profile.');
        }

        $stmt = $this->conn->prepare("SELECT cust_id FROM customer WHERE user_id = ? LIMIT 1");
        $stmt->bind_param("s", $userId);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($row = $result->fetch_assoc()) {
            $stmt->close();
            return trim((string)$row['cust_id']);
        }
        $stmt->close();

        $this->conn->begin_transaction();
        try {
            $newCustId = SchemaHelper::generateNextId($this->conn, 'customer', 'cust_id', 'C', 3);
            $defaultAddress = "Golden Homestay Guest, Malaysia";
            $insertStmt = $this->conn->prepare("INSERT INTO customer (cust_id, user_id, address) VALUES (?, ?, ?)");
            $insertStmt->bind_param("sss", $newCustId, $userId, $defaultAddress);
            $insertStmt->execute();
            $insertStmt->close();
            $this->conn->commit();
            return $newCustId;
        } catch (Exception $e) {
            $this->conn->rollback();
            throw $e;
        }
    }

    /**
     * Get Customer Profile Info including user details.
     */
    public function getCustomerDetails($custId) {
        $custId = trim((string)$custId);
        $sql = "SELECT c.cust_id, c.user_id, c.address, u.name, u.email, u.phone_num, u.role
                FROM customer c
                JOIN users u ON c.user_id = u.user_id
                WHERE c.cust_id = ? LIMIT 1";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param("s", $custId);
        $stmt->execute();
        $result = $stmt->get_result();
        $data = $result->fetch_assoc();
        $stmt->close();
        return $data;
    }

    /**
     * Create Reservation with ACID transaction.
     */
    public function createReservation($custId, $roomIds, $checkInDate, $durationNights, $paymentMethod = 'Card', $subtotal = 0.0, $taxes = null, $grandTotal = null) {
        $custId = trim((string)$custId);
        if ($custId === '') {
            return ['success' => false, 'message' => 'Customer profile is required to make a reservation.'];
        }

        $stmtCust = $this->conn->prepare("
            SELECT c.cust_id, u.role, u.status, u.phone_num, u.must_change_password
            FROM customer c
            JOIN users u ON u.user_id = c.user_id
            WHERE c.cust_id = ?
            LIMIT 1
        ");
        if (!$stmtCust) {
            return ['success' => false, 'message' => 'Unable to verify customer account permissions.'];
        }
        $stmtCust->bind_param("s", $custId);
        $stmtCust->execute();
        $custRow = $stmtCust->get_result()->fetch_assoc();
        $stmtCust->close();

        if (!$custRow) {
            return ['success' => false, 'message' => 'Customer profile not found.'];
        }
        if (strtolower(trim((string)($custRow['role'] ?? ''))) !== 'customer') {
            return ['success' => false, 'message' => 'Only customer accounts are allowed to make reservations.'];
        }
        if (empty($custRow['status'])) {
            return ['success' => false, 'message' => 'Customer account is inactive and cannot make reservations.'];
        }

        $setupStatus = SchemaHelper::evaluateReservationSetup(
            $custRow['phone_num'] ?? null,
            $custRow['must_change_password'] ?? 0
        );
        if (empty($setupStatus['ready'])) {
            return [
                'success' => false,
                'code' => 'PROFILE_INCOMPLETE',
                'message' => $setupStatus['message']
            ];
        }

        $rooms = SchemaHelper::normalizeRoomIds($roomIds);

        if (empty($rooms)) {
            return ['success' => false, 'message' => 'No valid rooms selected for reservation.'];
        }

        $dateCheck = SchemaHelper::validateBookingDates($checkInDate, $durationNights, 1, 99);
        if (empty($dateCheck['valid'])) {
            return ['success' => false, 'message' => $dateCheck['message']];
        }

        $durationNights = $dateCheck['duration'];
        $checkInDateFormatted = $dateCheck['check_in'];
        $checkOutDateFormatted = $dateCheck['check_out'];

        $roomDetails = [];
        $calculatedSubtotal = 0.0;
        foreach ($rooms as $roomId) {
            $stmtRoom = $this->conn->prepare("SELECT room_id, room_name, price_per_night, room_type, capacity, status FROM room WHERE room_id = ?");
            $stmtRoom->bind_param("s", $roomId);
            $stmtRoom->execute();
            $roomData = $stmtRoom->get_result()->fetch_assoc();
            $stmtRoom->close();

            if (!$roomData) {
                return ['success' => false, 'message' => "Room ID {$roomId} does not exist."];
            }

            if (strtoupper($roomData['status']) === 'MAINTENANCE') {
                return ['success' => false, 'message' => "Room '{$roomData['room_name']}' is currently under maintenance and cannot be reserved."];
            }

            $checkStmt = $this->conn->prepare("
                SELECT rr.check_in_date, rr.check_out_date 
                FROM room_reservation rr
                JOIN reservation r ON rr.reservation_id = r.reservation_id
                WHERE rr.room_id = ? 
                  AND r.status != 'CANCEL'
                  AND rr.check_in_date < ? 
                  AND rr.check_out_date > ?
                LIMIT 1
            ");
            $checkStmt->bind_param("sss", $roomId, $checkOutDateFormatted, $checkInDateFormatted);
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

        // Recalculate the payable amount from database room rates; never trust totals posted by the browser.
        $subtotal = round($calculatedSubtotal, 2);
        $taxes = round($subtotal * 0.06, 2);
        $grandTotal = round($subtotal + $taxes, 2);

        $normalizedPaymentMethod = SchemaHelper::normalizePaymentMethod($paymentMethod);

        $this->conn->begin_transaction();

        try {
            // 1. Insert into reservation table with explicit CONFIRM status
            $reservationId = SchemaHelper::generateNextId($this->conn, 'reservation', 'reservation_id', 'RE', 3);
            $reserveDate = date('Y-m-d');
            $reservationStatus = 'CONFIRM';
            $stmtRes = $this->conn->prepare("INSERT INTO reservation (reservation_id, cust_id, reserve_date, status) VALUES (?, ?, ?, ?)");
            if (!$stmtRes) {
                throw new Exception("Prepare reservation failed: " . $this->conn->error);
            }
            $stmtRes->bind_param("ssss", $reservationId, $custId, $reserveDate, $reservationStatus);
            if (!$stmtRes->execute()) {
                throw new Exception("Insert reservation failed: " . $stmtRes->error);
            }
            $stmtRes->close();

            // 2. Insert into room_reservation table (DD order: room_id, reservation_id, check_in_date, check_out_date, duration)
            $stmtRR = $this->conn->prepare("INSERT INTO room_reservation (room_id, reservation_id, check_in_date, check_out_date, duration) VALUES (?, ?, ?, ?, ?)");
            if (!$stmtRR) {
                throw new Exception("Prepare room_reservation failed: " . $this->conn->error);
            }

            foreach ($rooms as $roomId) {
                $stmtRR->bind_param("ssssi", $roomId, $reservationId, $checkInDateFormatted, $checkOutDateFormatted, $durationNights);
                if (!$stmtRR->execute()) {
                    throw new Exception("Insert room_reservation failed for room {$roomId}: " . $stmtRR->error);
                }
            }
            $stmtRR->close();

            // 3. Insert into payments table
            $paymentId = SchemaHelper::generateNextId($this->conn, 'payments', 'payment_id', 'P', 3);
            $paymentStatus = 'PAID';
            $paymentDatetime = date('Y-m-d H:i:s');
            $stmtPay = $this->conn->prepare("INSERT INTO payments (payment_id, reservation_id, subtotal, taxes, grand_total, payment_method, payment_datetime, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            if (!$stmtPay) {
                throw new Exception("Prepare payment failed: " . $this->conn->error);
            }
            $stmtPay->bind_param("ssdddsss", $paymentId, $reservationId, $subtotal, $taxes, $grandTotal, $normalizedPaymentMethod, $paymentDatetime, $paymentStatus);
            if (!$stmtPay->execute()) {
                throw new Exception("Insert payment failed: " . $stmtPay->error);
            }
            $stmtPay->close();

            $this->conn->commit();

            $bookingReference = 'GHS-2026-' . $reservationId;

            return [
                'success' => true,
                'reservation_id' => $reservationId,
                'reservation_status' => $reservationStatus,
                'payment_id' => $paymentId,
                'booking_reference' => $bookingReference,
                'message' => 'Reservation created and payment processed successfully.',
                'summary' => [
                    'reservation_id' => $reservationId,
                    'reservation_status' => $reservationStatus,
                    'booking_reference' => $bookingReference,
                    'rooms' => $roomDetails,
                    'check_in_date' => $checkInDateFormatted,
                    'check_out_date' => $checkOutDateFormatted,
                    'duration' => $durationNights,
                    'subtotal' => $subtotal,
                    'taxes' => $taxes,
                    'grand_total' => $grandTotal,
                    'payment_method' => $normalizedPaymentMethod,
                    'payment_status' => $paymentStatus,
                    'payment_datetime' => $paymentDatetime
                ]
            ];
        } catch (Exception $e) {
            $this->conn->rollback();
            error_log('Reservation/payment transaction failed: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'We could not complete this reservation. Please review your booking details and try again.'
            ];
        }
    }

    /**
     * Fetch the latest date_change_request row per reservation_id (prioritizing PENDING requests).
     */
    private function getLatestDateChangeRequestsMap(array $reservationIds) {
        $ids = array_values(array_unique(array_filter(array_map('trim', array_map('strval', $reservationIds)))));
        if (empty($ids)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $types = str_repeat('s', count($ids));
        $sql = "SELECT request_id, reservation_id, current_check_in, current_check_out, current_duration,
                       requested_check_in, requested_check_out, requested_duration, reason, status, created_at, reviewed_at
                FROM date_change_request
                WHERE reservation_id IN ({$placeholders})
                ORDER BY CASE WHEN status = 'PENDING' THEN 0 ELSE 1 END, created_at DESC, request_id DESC";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return [];
        }

        $stmt->bind_param($types, ...$ids);
        $stmt->execute();
        $result = $stmt->get_result();

        $map = [];
        while ($row = $result->fetch_assoc()) {
            $resId = trim((string)$row['reservation_id']);
            if (!isset($map[$resId])) {
                $row['request_id'] = trim((string)$row['request_id']);
                $row['reservation_id'] = $resId;
                $row['current_duration'] = (int)$row['current_duration'];
                $row['requested_duration'] = (int)$row['requested_duration'];
                $map[$resId] = $row;
            }
        }
        $stmt->close();

        return $map;
    }

    /**
     * Fetch aggregate date_change_request counts and latest request summary per reservation_id.
     */
    public function getDateChangeStatsByReservations(array $reservationIds) {
        $ids = array_values(array_unique(array_filter(array_map('trim', array_map('strval', $reservationIds)))));
        if (empty($ids)) {
            return [];
        }

        $stats = [];
        foreach ($ids as $id) {
            $stats[$id] = [
                'total_count' => 0,
                'pending_count' => 0,
                'approved_count' => 0,
                'rejected_count' => 0,
                'pending_request_id' => null,
                'approved_request_id' => null,
                'latest_request_id' => null,
                'latest_status' => null,
            ];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $types = str_repeat('s', count($ids));
        $sql = "SELECT request_id, reservation_id, status
                FROM date_change_request
                WHERE reservation_id IN ({$placeholders})
                ORDER BY created_at DESC, request_id DESC";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return $stats;
        }

        $stmt->bind_param($types, ...$ids);
        $stmt->execute();
        $result = $stmt->get_result();

        while ($row = $result->fetch_assoc()) {
            $resId = trim((string)$row['reservation_id']);
            if (!isset($stats[$resId])) {
                continue;
            }
            $reqId = trim((string)$row['request_id']);
            $status = strtoupper(trim((string)($row['status'] ?? 'PENDING')));

            $stats[$resId]['total_count']++;
            if ($stats[$resId]['latest_request_id'] === null) {
                $stats[$resId]['latest_request_id'] = $reqId;
                $stats[$resId]['latest_status'] = $status;
            }
            if ($status === 'PENDING') {
                $stats[$resId]['pending_count']++;
                if ($stats[$resId]['pending_request_id'] === null) {
                    $stats[$resId]['pending_request_id'] = $reqId;
                }
            } elseif ($status === 'APPROVED') {
                $stats[$resId]['approved_count']++;
                if ($stats[$resId]['approved_request_id'] === null) {
                    $stats[$resId]['approved_request_id'] = $reqId;
                }
            } elseif ($status === 'REJECTED') {
                $stats[$resId]['rejected_count']++;
            }
        }
        $stmt->close();

        return $stats;
    }

    /**
     * Evaluate whether a customer can submit a date-change request for a reservation.
     * Enforces: active non-cancelled stay, before check-in date, no pending/approved request,
     * and at most 1 final retry after Admin rejection (max 2 requests per booking).
     */
    public function evaluateDateChangeEligibility(
        array $dcrStats,
        string $reservationStatus,
        ?string $earliestCheckIn,
        ?string $todayDate = null,
        string $bookingRef = '',
        string $checkInLabel = ''
    ): array {
        $statusNorm = strtoupper(trim($reservationStatus));
        $today = $todayDate !== null && $todayDate !== '' ? $todayDate : date('Y-m-d');
        $refLabel = $bookingRef !== '' ? $bookingRef : 'this booking';

        if ($statusNorm === 'CANCEL') {
            return [
                'allowed' => false,
                'code' => 'CANCELLED',
                'is_final_retry' => false,
                'title' => 'Reservation Cancelled',
                'message' => "You cannot request a date change for {$refLabel} because this reservation has already been cancelled."
            ];
        }

        if ($earliestCheckIn === null || $earliestCheckIn === '' || $earliestCheckIn <= $today) {
            $dateNote = $checkInLabel !== '' ? " (Check-in: {$checkInLabel})" : '';
            return [
                'allowed' => false,
                'code' => 'CHECKIN_PASSED',
                'is_final_retry' => false,
                'title' => 'Date Change Not Allowed',
                'message' => "You cannot request a date change for {$refLabel} because the check-in date{$dateNote} has already arrived or passed."
            ];
        }

        $pendingCount = (int)($dcrStats['pending_count'] ?? 0);
        $approvedCount = (int)($dcrStats['approved_count'] ?? 0);
        $rejectedCount = (int)($dcrStats['rejected_count'] ?? 0);
        $totalCount = (int)($dcrStats['total_count'] ?? 0);

        if ($pendingCount > 0) {
            $pendingId = trim((string)($dcrStats['pending_request_id'] ?? $dcrStats['latest_request_id'] ?? ''));
            $reqText = $pendingId !== '' ? " ({$pendingId})" : '';
            return [
                'allowed' => false,
                'code' => 'PENDING',
                'is_final_retry' => false,
                'title' => 'Date Change Already Pending',
                'message' => "Your date change request{$reqText} for {$refLabel} is currently pending Admin review. You cannot submit another request while it is awaiting approval."
            ];
        }

        if ($approvedCount > 0) {
            $approvedId = trim((string)($dcrStats['approved_request_id'] ?? $dcrStats['latest_request_id'] ?? ''));
            $reqText = $approvedId !== '' ? " ({$approvedId})" : '';
            return [
                'allowed' => false,
                'code' => 'APPROVED',
                'is_final_retry' => false,
                'title' => 'Date Change Already Approved',
                'message' => "Your date change request{$reqText} for {$refLabel} was already approved by Admin. Additional date changes are not allowed for this booking."
            ];
        }

        if ($totalCount >= 2 || $rejectedCount >= 2) {
            return [
                'allowed' => false,
                'code' => 'LIMIT_REACHED',
                'is_final_retry' => false,
                'title' => 'Date Change Limit Reached',
                'message' => "You cannot request another date change for {$refLabel} because you have already used your 1 final retry after Admin rejection (maximum 2 requests per booking)."
            ];
        }

        return [
            'allowed' => true,
            'code' => $rejectedCount === 1 ? 'FINAL_RETRY' : 'ALLOWED',
            'is_final_retry' => ($rejectedCount === 1),
            'previous_rejected_id' => $rejectedCount === 1 ? ($dcrStats['latest_request_id'] ?? null) : null,
            'title' => '',
            'message' => ''
        ];
    }

    /**
     * Evaluate whether a customer (or admin) can cancel a reservation.
     * Blocks re-cancellation if already cancelled or if a refund has been queued/reviewed by Admin.
     */
    public function evaluateCancellationEligibility(
        string $reservationStatus,
        string $paymentStatus,
        ?string $earliestCheckIn,
        bool $isAdmin = false,
        ?string $todayDate = null,
        string $bookingRef = '',
        string $checkInLabel = ''
    ): array {
        $resStatusNorm = strtoupper(trim($reservationStatus));
        $payStatusNorm = strtoupper(trim($paymentStatus));
        $today = $todayDate !== null && $todayDate !== '' ? $todayDate : date('Y-m-d');
        $refLabel = $bookingRef !== '' ? $bookingRef : 'this booking';

        if ($resStatusNorm === 'CANCEL') {
            if ($payStatusNorm === 'VOID') {
                return [
                    'allowed' => false,
                    'code' => 'REFUND_APPROVED',
                    'title' => 'Already Cancelled & Refunded',
                    'message' => "Reservation {$refLabel} has already been cancelled and its refund was approved (VOID) by Admin. Another cancellation is not allowed."
                ];
            }
            if ($payStatusNorm === 'IN PROGRESS') {
                return [
                    'allowed' => false,
                    'code' => 'REFUND_PENDING',
                    'title' => 'Cancellation Already Submitted',
                    'message' => "Reservation {$refLabel} has already been cancelled and your refund request is currently awaiting Admin review. Only one cancellation is allowed per booking."
                ];
            }
            if ($payStatusNorm === 'PAID') {
                return [
                    'allowed' => false,
                    'code' => 'REFUND_REJECTED',
                    'title' => 'Cancellation Not Allowed',
                    'message' => "Reservation {$refLabel} was already cancelled and its refund request was reviewed and rejected by Admin. You cannot submit another cancellation."
                ];
            }
            return [
                'allowed' => false,
                'code' => 'ALREADY_CANCELLED',
                'title' => 'Already Cancelled',
                'message' => "Reservation {$refLabel} has already been cancelled. Only one cancellation is allowed per booking."
            ];
        }

        if ($payStatusNorm === 'VOID' || $payStatusNorm === 'IN PROGRESS') {
            return [
                'allowed' => false,
                'code' => 'REFUND_REVIEWED',
                'title' => 'Cancellation Not Allowed',
                'message' => "A refund review or void transaction is already recorded for {$refLabel}. Another cancellation cannot be submitted."
            ];
        }

        if (!$isAdmin && ($earliestCheckIn === null || $earliestCheckIn === '' || $earliestCheckIn <= $today)) {
            $dateNote = $checkInLabel !== '' ? " (Check-in: {$checkInLabel})" : '';
            return [
                'allowed' => false,
                'code' => 'CHECKIN_PASSED',
                'title' => 'Cancellation Not Allowed',
                'message' => "You cannot cancel {$refLabel} because the check-in date{$dateNote} has already arrived or passed."
            ];
        }

        return [
            'allowed' => true,
            'code' => 'ALLOWED',
            'title' => '',
            'message' => ''
        ];
    }

    /**
     * Get all reservations for a customer.
     */
    public function getReservationsByCustomer($custId) {
        $custId = trim((string)$custId);
        $sql = "SELECT 
                    r.reservation_id,
                    r.cust_id,
                    r.reserve_date,
                    r.status AS reservation_status,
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
                JOIN room_reservation rr ON r.reservation_id = rr.reservation_id
                JOIN room rm ON rr.room_id = rm.room_id
                LEFT JOIN payments p ON r.reservation_id = p.reservation_id
                WHERE r.cust_id = ?
                ORDER BY CASE WHEN r.status != 'CANCEL' THEN 0 ELSE 1 END, r.reservation_id DESC, rr.room_id ASC";

        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param("s", $custId);
        $stmt->execute();
        $result = $stmt->get_result();

        $reservations = [];
        while ($row = $result->fetch_assoc()) {
            $resId = trim((string)$row['reservation_id']);
            if (!isset($reservations[$resId])) {
                $reservations[$resId] = [
                    'reservation_id' => $resId,
                    'booking_reference' => 'GHS-2026-' . $resId,
                    'cust_id' => trim((string)$row['cust_id']),
                    'reserve_date' => $row['reserve_date'],
                    'reservation_status' => strtoupper(trim((string)($row['reservation_status'] ?? 'CONFIRM'))),
                    'check_in_date' => $row['check_in_date'],
                    'duration' => (int)$row['duration'],
                    'check_out_date' => $row['check_out_date'],
                    'payment_id' => $row['payment_id'],
                    'subtotal' => (float)$row['subtotal'],
                    'taxes' => (float)$row['taxes'],
                    'grand_total' => (float)$row['grand_total'],
                    'payment_method' => $row['payment_method'] ?? 'Card',
                    'payment_status' => $row['payment_status'] ?? 'IN PROGRESS',
                    'payment_datetime' => $row['payment_datetime'],
                    'rooms' => [],
                    'date_change_request' => null
                ];
            }

            $reservations[$resId]['rooms'][] = [
                'room_id' => trim((string)$row['room_id']),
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

        if (!empty($reservations)) {
            $resIds = array_keys($reservations);
            $dcrMap = $this->getLatestDateChangeRequestsMap($resIds);
            $dcrStatsMap = $this->getDateChangeStatsByReservations($resIds);
            foreach ($reservations as $resId => &$resData) {
                $resData['date_change_request'] = $dcrMap[$resId] ?? null;
                $resData['date_change_stats'] = $dcrStatsMap[$resId] ?? [
                    'total_count' => 0,
                    'pending_count' => 0,
                    'approved_count' => 0,
                    'rejected_count' => 0,
                    'pending_request_id' => null,
                    'approved_request_id' => null,
                    'latest_request_id' => null,
                    'latest_status' => null,
                ];
            }
            unset($resData);
        }

        return array_values($reservations);
    }

    /**
     * Get detailed single reservation view with guest details and payment breakdown.
     */
    public function getReservationDetails($reservationId) {
        $reservationId = trim((string)$reservationId);
        $sql = "SELECT 
                    r.reservation_id,
                    r.cust_id,
                    r.reserve_date,
                    r.status AS reservation_status,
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
                JOIN customer c ON r.cust_id = c.cust_id
                JOIN users u ON c.user_id = u.user_id
                LEFT JOIN payments p ON r.reservation_id = p.reservation_id
                WHERE r.reservation_id = ?
                LIMIT 1";

        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param("s", $reservationId);
        $stmt->execute();
        $result = $stmt->get_result();
        $header = $result->fetch_assoc();
        $stmt->close();

        if (!$header) {
            return null;
        }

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
                    FROM room_reservation rr
                    JOIN room rm ON rr.room_id = rm.room_id
                    WHERE rr.reservation_id = ?";
        $stmtR = $this->conn->prepare($sqlRooms);
        $stmtR->bind_param("s", $reservationId);
        $stmtR->execute();
        $resRooms = $stmtR->get_result();
        $rooms = [];
        while ($r = $resRooms->fetch_assoc()) {
            $rooms[] = $r;
        }
        $stmtR->close();

        $dcrMap = $this->getLatestDateChangeRequestsMap([$reservationId]);

        $header['reservation_status'] = strtoupper(trim((string)($header['reservation_status'] ?? 'CONFIRM')));
        $header['booking_reference'] = 'GHS-2026-' . $reservationId;
        $header['rooms'] = $rooms;
        $header['date_change_request'] = $dcrMap[$reservationId] ?? null;
        return $header;
    }

    /**
     * Get payment history for customer.
     */
    public function getPaymentHistoryByCustomer($custId) {
        $custId = trim((string)$custId);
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
        $stmt->bind_param("s", $custId);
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
     * Get the earliest check-in date across a reservation's room rows.
     */
    private function getEarliestCheckInDate(array $roomRows) {
        $earliest = null;
        foreach ($roomRows as $rr) {
            $ci = trim((string)($rr['check_in_date'] ?? ''));
            if ($ci !== '' && ($earliest === null || $ci < $earliest)) {
                $earliest = $ci;
            }
        }
        return $earliest;
    }

    /**
     * Submit a pending date-change request for Admin approval without overwriting room_reservation dates.
     */
    public function requestDateChange($reservationId, $custId, $newCheckInDate, $newDuration, $reason) {
        $reservationId = trim((string)$reservationId);
        $custId = trim((string)$custId);
        $newCheckInDate = trim((string)$newCheckInDate);
        $newDurationInt = (int)$newDuration;
        $reason = trim((string)$reason);

        if ($reservationId === '' || $custId === '') {
            return ['success' => false, 'message' => 'Missing reservation or customer identifier.'];
        }

        if ($reason === '') {
            return ['success' => false, 'message' => 'Please enter a reason for requesting a date change.'];
        }

        $checkInDateTime = DateTime::createFromFormat('Y-m-d', $newCheckInDate);
        if (!$checkInDateTime || $checkInDateTime->format('Y-m-d') !== $newCheckInDate) {
            return ['success' => false, 'message' => 'Invalid proposed check-in date format.'];
        }

        if ($newCheckInDate < date('Y-m-d')) {
            return ['success' => false, 'message' => 'Proposed check-in date cannot be earlier than today.'];
        }

        if ($newDurationInt < 1 || $newDurationInt > 99) {
            return ['success' => false, 'message' => 'Stay duration must be between 1 and 99 nights.'];
        }

        $checkInFormatted = $checkInDateTime->format('Y-m-d');
        $checkOutDateTime = (clone $checkInDateTime)->modify("+{$newDurationInt} days");
        $checkOutFormatted = $checkOutDateTime->format('Y-m-d');

        $this->conn->begin_transaction();
        try {
            // 1. Lock reservation, verify ownership, status, check-in cutoff, and retry limits
            $stmtRes = $this->conn->prepare("SELECT reservation_id, cust_id, status FROM reservation WHERE reservation_id = ? LIMIT 1 FOR UPDATE");
            if (!$stmtRes) {
                throw new Exception("Prepare reservation lookup failed: " . $this->conn->error);
            }
            $stmtRes->bind_param("s", $reservationId);
            $stmtRes->execute();
            $resRow = $stmtRes->get_result()->fetch_assoc();
            $stmtRes->close();

            if (!$resRow) {
                $this->conn->rollback();
                return ['success' => false, 'message' => 'Reservation record not found.'];
            }

            if (trim((string)$resRow['cust_id']) !== $custId) {
                $this->conn->rollback();
                return ['success' => false, 'message' => 'You are not authorized to request changes for this reservation.'];
            }

            // 2. Fetch current room_reservation dates and room IDs
            $stmtRooms = $this->conn->prepare("SELECT room_id, check_in_date, check_out_date, duration FROM room_reservation WHERE reservation_id = ? ORDER BY room_id ASC");
            if (!$stmtRooms) {
                throw new Exception("Prepare room_reservation lookup failed: " . $this->conn->error);
            }
            $stmtRooms->bind_param("s", $reservationId);
            $stmtRooms->execute();
            $roomsResult = $stmtRooms->get_result();
            $reservedRooms = [];
            while ($rr = $roomsResult->fetch_assoc()) {
                $reservedRooms[] = $rr;
            }
            $stmtRooms->close();

            if (empty($reservedRooms)) {
                $this->conn->rollback();
                return ['success' => false, 'message' => 'No rooms are linked to this reservation.'];
            }

            $earliestCheckIn = $this->getEarliestCheckInDate($reservedRooms);
            $statsMap = $this->getDateChangeStatsByReservations([$reservationId]);
            $dcrStats = $statsMap[$reservationId] ?? [];
            $eligibility = $this->evaluateDateChangeEligibility(
                $dcrStats,
                (string)$resRow['status'],
                $earliestCheckIn,
                date('Y-m-d'),
                'GHS-2026-' . $reservationId
            );
            if (empty($eligibility['allowed'])) {
                $this->conn->rollback();
                return ['success' => false, 'message' => $eligibility['message']];
            }

            $currentCheckIn = $reservedRooms[0]['check_in_date'];
            $currentCheckOut = $reservedRooms[0]['check_out_date'];
            $currentDuration = (int)$reservedRooms[0]['duration'];

            if ($newDurationInt !== $currentDuration) {
                $this->conn->rollback();
                $expectedNightLabel = $currentDuration === 1 ? '1 night' : "{$currentDuration} nights";
                $requestedNightLabel = $newDurationInt === 1 ? '1 night' : "{$newDurationInt} nights";
                return [
                    'success' => false,
                    'message' => "Date change requests must match your original booked duration of {$expectedNightLabel} (you requested {$requestedNightLabel})."
                ];
            }

            // 3. Check availability across ALL rooms in the reservation
            foreach ($reservedRooms as $rr) {
                $avail = $this->isRoomAvailable($rr['room_id'], $checkInFormatted, $checkOutFormatted, $reservationId);
                if (empty($avail['available'])) {
                    $this->conn->rollback();
                    return ['success' => false, 'message' => $avail['message']];
                }
            }

            // 4. Record pending request and update reservation status to PENDING in transaction
            $requestId = SchemaHelper::generateNextId($this->conn, 'date_change_request', 'request_id', 'DC', 3);
            $pendingStatus = 'PENDING';

            $stmtInsert = $this->conn->prepare("
                INSERT INTO date_change_request (
                    request_id, reservation_id,
                    current_check_in, current_check_out, current_duration,
                    requested_check_in, requested_check_out, requested_duration,
                    reason, status
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            if (!$stmtInsert) {
                throw new Exception("Prepare date_change_request failed: " . $this->conn->error);
            }
            $stmtInsert->bind_param(
                "ssssississ",
                $requestId,
                $reservationId,
                $currentCheckIn,
                $currentCheckOut,
                $currentDuration,
                $checkInFormatted,
                $checkOutFormatted,
                $newDurationInt,
                $reason,
                $pendingStatus
            );
            if (!$stmtInsert->execute()) {
                throw new Exception("Insert date_change_request failed: " . $stmtInsert->error);
            }
            $stmtInsert->close();

            $stmtUpdateRes = $this->conn->prepare("UPDATE reservation SET status = 'PENDING' WHERE reservation_id = ?");
            if (!$stmtUpdateRes) {
                throw new Exception("Prepare reservation update failed: " . $this->conn->error);
            }
            $stmtUpdateRes->bind_param("s", $reservationId);
            if (!$stmtUpdateRes->execute()) {
                throw new Exception("Update reservation status failed: " . $stmtUpdateRes->error);
            }
            $stmtUpdateRes->close();

            $this->conn->commit();

            return [
                'success' => true,
                'request_id' => $requestId,
                'reservation_id' => $reservationId,
                'requested_check_in' => $checkInFormatted,
                'requested_check_out' => $checkOutFormatted,
                'requested_duration' => $newDurationInt,
                'message' => 'Date change request submitted for Admin approval.'
            ];
        } catch (Exception $e) {
            $this->conn->rollback();
            return ['success' => false, 'message' => 'Failed to submit date change request: ' . $e->getMessage()];
        }
    }

    /**
     * Get all pending date change requests with customer and room details for the Admin console.
     */
    public function getPendingDateChangeRequests() {
        $sql = "SELECT 
                    dcr.request_id,
                    dcr.reservation_id,
                    dcr.current_check_in,
                    dcr.current_check_out,
                    dcr.current_duration,
                    dcr.requested_check_in,
                    dcr.requested_check_out,
                    dcr.requested_duration,
                    dcr.reason,
                    dcr.status,
                    dcr.created_at,
                    dcr.reviewed_at,
                    r.cust_id,
                    r.reserve_date,
                    r.status AS reservation_status,
                    u.name AS customer_name,
                    u.email AS customer_email,
                    u.phone_num AS customer_phone,
                    p.grand_total,
                    p.payment_method,
                    p.status AS payment_status,
                    rr.room_id,
                    rm.room_name,
                    rm.room_type,
                    rm.price_per_night
                FROM date_change_request dcr
                JOIN reservation r ON dcr.reservation_id = r.reservation_id
                JOIN customer c ON r.cust_id = c.cust_id
                JOIN users u ON c.user_id = u.user_id
                LEFT JOIN payments p ON r.reservation_id = p.reservation_id
                LEFT JOIN room_reservation rr ON r.reservation_id = rr.reservation_id
                LEFT JOIN room rm ON rr.room_id = rm.room_id
                WHERE dcr.status = 'PENDING'
                ORDER BY dcr.created_at ASC, dcr.request_id ASC, rr.room_id ASC";

        $result = $this->conn->query($sql);
        $requests = [];

        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $reqId = trim((string)$row['request_id']);
                $resId = trim((string)$row['reservation_id']);
                if (!isset($requests[$reqId])) {
                    $requests[$reqId] = [
                        'request_id' => $reqId,
                        'reservation_id' => $resId,
                        'booking_reference' => 'GHS-2026-' . $resId,
                        'cust_id' => trim((string)$row['cust_id']),
                        'customer_name' => $row['customer_name'],
                        'customer_email' => $row['customer_email'],
                        'customer_phone' => $row['customer_phone'],
                        'reserve_date' => $row['reserve_date'],
                        'reservation_status' => strtoupper(trim((string)$row['reservation_status'])),
                        'current_check_in' => $row['current_check_in'],
                        'current_check_out' => $row['current_check_out'],
                        'current_duration' => (int)$row['current_duration'],
                        'requested_check_in' => $row['requested_check_in'],
                        'requested_check_out' => $row['requested_check_out'],
                        'requested_duration' => (int)$row['requested_duration'],
                        'reason' => $row['reason'],
                        'status' => $row['status'],
                        'created_at' => $row['created_at'],
                        'reviewed_at' => $row['reviewed_at'],
                        'grand_total' => (float)($row['grand_total'] ?? 0),
                        'payment_method' => $row['payment_method'] ?? 'Card',
                        'payment_status' => $row['payment_status'] ?? 'IN PROGRESS',
                        'rooms' => []
                    ];
                }

                if (!empty($row['room_id'])) {
                    $requests[$reqId]['rooms'][] = [
                        'room_id' => trim((string)$row['room_id']),
                        'room_name' => $row['room_name'],
                        'room_type' => $row['room_type'],
                        'price_per_night' => (float)$row['price_per_night']
                    ];
                }
            }
        }

        return array_values($requests);
    }

    /**
     * Get all reservations with associated customer, room(s), payment, and latest date-change status for Admin ledger.
     */
    public function getAllReservationsWithRooms() {
        $sql = "SELECT 
                    r.reservation_id,
                    r.cust_id,
                    r.reserve_date,
                    r.status AS reservation_status,
                    c.address,
                    u.name AS customer_name,
                    u.email AS customer_email,
                    u.phone_num AS customer_phone,
                    rr.room_id,
                    rr.check_in_date,
                    rr.check_out_date,
                    rr.duration,
                    rm.room_name,
                    rm.room_type,
                    rm.price_per_night,
                    p.payment_id,
                    p.subtotal,
                    p.taxes,
                    p.grand_total,
                    p.payment_method,
                    p.payment_datetime,
                    p.status AS payment_status
                FROM reservation r
                JOIN customer c ON r.cust_id = c.cust_id
                JOIN users u ON c.user_id = u.user_id
                LEFT JOIN room_reservation rr ON r.reservation_id = rr.reservation_id
                LEFT JOIN room rm ON rr.room_id = rm.room_id
                LEFT JOIN payments p ON r.reservation_id = p.reservation_id
                ORDER BY CASE WHEN r.status = 'PENDING' THEN 0 WHEN r.status = 'CONFIRM' THEN 1 ELSE 2 END, r.reservation_id DESC, rr.room_id ASC";

        $result = $this->conn->query($sql);
        $reservations = [];

        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $resId = trim((string)$row['reservation_id']);
                if (!isset($reservations[$resId])) {
                    $reservations[$resId] = [
                        'reservation_id' => $resId,
                        'booking_reference' => 'GHS-2026-' . $resId,
                        'cust_id' => trim((string)$row['cust_id']),
                        'reserve_date' => $row['reserve_date'],
                        'reservation_status' => strtoupper(trim((string)($row['reservation_status'] ?? 'CONFIRM'))),
                        'customer_name' => $row['customer_name'],
                        'customer_email' => $row['customer_email'],
                        'customer_phone' => $row['customer_phone'],
                        'address' => $row['address'],
                        'check_in_date' => $row['check_in_date'],
                        'check_out_date' => $row['check_out_date'],
                        'duration' => (int)($row['duration'] ?? 0),
                        'payment_id' => $row['payment_id'],
                        'subtotal' => (float)($row['subtotal'] ?? 0),
                        'taxes' => (float)($row['taxes'] ?? 0),
                        'grand_total' => (float)($row['grand_total'] ?? 0),
                        'payment_method' => $row['payment_method'] ?? 'Card',
                        'payment_status' => $row['payment_status'] ?? 'IN PROGRESS',
                        'payment_datetime' => $row['payment_datetime'],
                        'rooms' => [],
                        'date_change_request' => null
                    ];
                }

                if (!empty($row['room_id'])) {
                    $reservations[$resId]['rooms'][] = [
                        'room_id' => trim((string)$row['room_id']),
                        'room_name' => $row['room_name'],
                        'room_type' => $row['room_type'],
                        'price_per_night' => (float)$row['price_per_night'],
                        'check_in_date' => $row['check_in_date'],
                        'check_out_date' => $row['check_out_date'],
                        'duration' => (int)$row['duration']
                    ];
                }
            }
        }

        if (!empty($reservations)) {
            $resIds = array_keys($reservations);
            $dcrMap = $this->getLatestDateChangeRequestsMap($resIds);
            $dcrStatsMap = $this->getDateChangeStatsByReservations($resIds);
            foreach ($reservations as $resId => &$resData) {
                $resData['date_change_request'] = $dcrMap[$resId] ?? null;
                $resData['date_change_stats'] = $dcrStatsMap[$resId] ?? [
                    'total_count' => 0,
                    'pending_count' => 0,
                    'approved_count' => 0,
                    'rejected_count' => 0,
                    'pending_request_id' => null,
                    'approved_request_id' => null,
                    'latest_request_id' => null,
                    'latest_status' => null,
                ];
            }
            unset($resData);
        }

        return array_values($reservations);
    }

    /**
     * Admin approves a pending date change request inside an ACID transaction.
     */
    public function approveDateChangeRequest($requestId) {
        $requestId = trim((string)$requestId);
        if ($requestId === '') {
            return ['success' => false, 'message' => 'Valid request_id is required.'];
        }

        $this->conn->begin_transaction();
        try {
            $stmtReq = $this->conn->prepare("SELECT * FROM date_change_request WHERE request_id = ? LIMIT 1 FOR UPDATE");
            if (!$stmtReq) {
                throw new Exception("Prepare fetch request failed: " . $this->conn->error);
            }
            $stmtReq->bind_param("s", $requestId);
            $stmtReq->execute();
            $req = $stmtReq->get_result()->fetch_assoc();
            $stmtReq->close();

            if (!$req) {
                $this->conn->rollback();
                return ['success' => false, 'message' => "Date change request {$requestId} not found."];
            }

            if (strtoupper(trim((string)$req['status'])) !== 'PENDING') {
                $this->conn->rollback();
                return ['success' => false, 'message' => "Date change request {$requestId} has already been processed ({$req['status']})."];
            }

            $reservationId = trim((string)$req['reservation_id']);
            $reqCheckIn = $req['requested_check_in'];
            $reqCheckOut = $req['requested_check_out'];
            $reqDuration = (int)$req['requested_duration'];
            $origDuration = (int)$req['current_duration'];

            if ($origDuration > 0 && $reqDuration !== $origDuration) {
                $this->conn->rollback();
                return ['success' => false, 'message' => "Cannot approve: requested duration ({$reqDuration}) does not match original booked duration ({$origDuration})."];
            }

            // Re-check room availability for all rooms of this reservation
            $stmtRooms = $this->conn->prepare("SELECT room_id FROM room_reservation WHERE reservation_id = ?");
            $stmtRooms->bind_param("s", $reservationId);
            $stmtRooms->execute();
            $resRooms = $stmtRooms->get_result();
            $roomIds = [];
            while ($rr = $resRooms->fetch_assoc()) {
                $roomIds[] = trim((string)$rr['room_id']);
            }
            $stmtRooms->close();

            if (empty($roomIds)) {
                $this->conn->rollback();
                return ['success' => false, 'message' => "No reserved rooms found for reservation {$reservationId}."];
            }

            foreach ($roomIds as $roomId) {
                $avail = $this->isRoomAvailable($roomId, $reqCheckIn, $reqCheckOut, $reservationId);
                if (empty($avail['available'])) {
                    $this->conn->rollback();
                    return ['success' => false, 'message' => "Cannot approve: {$avail['message']}"];
                }
            }

            // Apply requested dates to room_reservation
            $stmtUpdateRR = $this->conn->prepare("UPDATE room_reservation SET check_in_date = ?, check_out_date = ?, duration = ? WHERE reservation_id = ?");
            if (!$stmtUpdateRR) {
                throw new Exception("Prepare room_reservation update failed: " . $this->conn->error);
            }
            $stmtUpdateRR->bind_param("ssis", $reqCheckIn, $reqCheckOut, $reqDuration, $reservationId);
            if (!$stmtUpdateRR->execute()) {
                throw new Exception("Update room_reservation failed: " . $stmtUpdateRR->error);
            }
            $stmtUpdateRR->close();

            // Confirm reservation status
            $stmtUpdateRes = $this->conn->prepare("UPDATE reservation SET status = 'CONFIRM' WHERE reservation_id = ?");
            if (!$stmtUpdateRes) {
                throw new Exception("Prepare reservation confirm failed: " . $this->conn->error);
            }
            $stmtUpdateRes->bind_param("s", $reservationId);
            if (!$stmtUpdateRes->execute()) {
                throw new Exception("Update reservation confirm failed: " . $stmtUpdateRes->error);
            }
            $stmtUpdateRes->close();

            // Mark request APPROVED
            $stmtUpdateDcr = $this->conn->prepare("UPDATE date_change_request SET status = 'APPROVED', reviewed_at = NOW() WHERE request_id = ?");
            if (!$stmtUpdateDcr) {
                throw new Exception("Prepare request approval update failed: " . $this->conn->error);
            }
            $stmtUpdateDcr->bind_param("s", $requestId);
            if (!$stmtUpdateDcr->execute()) {
                throw new Exception("Update request approval failed: " . $stmtUpdateDcr->error);
            }
            $stmtUpdateDcr->close();

            $this->conn->commit();

            return [
                'success' => true,
                'request_id' => $requestId,
                'reservation_id' => $reservationId,
                'message' => "Date change request {$requestId} approved! Reservation GHS-2026-{$reservationId} dates updated to {$reqCheckIn} - {$reqCheckOut}."
            ];
        } catch (Exception $e) {
            $this->conn->rollback();
            return ['success' => false, 'message' => 'Approval transaction failed: ' . $e->getMessage()];
        }
    }

    /**
     * Admin rejects a pending date change request inside an ACID transaction, keeping original dates intact.
     */
    public function rejectDateChangeRequest($requestId) {
        $requestId = trim((string)$requestId);
        if ($requestId === '') {
            return ['success' => false, 'message' => 'Valid request_id is required.'];
        }

        $this->conn->begin_transaction();
        try {
            $stmtReq = $this->conn->prepare("SELECT * FROM date_change_request WHERE request_id = ? LIMIT 1 FOR UPDATE");
            if (!$stmtReq) {
                throw new Exception("Prepare fetch request failed: " . $this->conn->error);
            }
            $stmtReq->bind_param("s", $requestId);
            $stmtReq->execute();
            $req = $stmtReq->get_result()->fetch_assoc();
            $stmtReq->close();

            if (!$req) {
                $this->conn->rollback();
                return ['success' => false, 'message' => "Date change request {$requestId} not found."];
            }

            if (strtoupper(trim((string)$req['status'])) !== 'PENDING') {
                $this->conn->rollback();
                return ['success' => false, 'message' => "Date change request {$requestId} has already been processed ({$req['status']})."];
            }

            $reservationId = trim((string)$req['reservation_id']);

            // Keep room_reservation dates unchanged; restore reservation status to CONFIRM
            $stmtUpdateRes = $this->conn->prepare("UPDATE reservation SET status = 'CONFIRM' WHERE reservation_id = ?");
            if (!$stmtUpdateRes) {
                throw new Exception("Prepare reservation restore failed: " . $this->conn->error);
            }
            $stmtUpdateRes->bind_param("s", $reservationId);
            if (!$stmtUpdateRes->execute()) {
                throw new Exception("Update reservation restore failed: " . $stmtUpdateRes->error);
            }
            $stmtUpdateRes->close();

            // Mark request REJECTED
            $stmtUpdateDcr = $this->conn->prepare("UPDATE date_change_request SET status = 'REJECTED', reviewed_at = NOW() WHERE request_id = ?");
            if (!$stmtUpdateDcr) {
                throw new Exception("Prepare request rejection update failed: " . $this->conn->error);
            }
            $stmtUpdateDcr->bind_param("s", $requestId);
            if (!$stmtUpdateDcr->execute()) {
                throw new Exception("Update request rejection failed: " . $stmtUpdateDcr->error);
            }
            $stmtUpdateDcr->close();

            $this->conn->commit();

            return [
                'success' => true,
                'request_id' => $requestId,
                'reservation_id' => $reservationId,
                'message' => "Date change request {$requestId} rejected. Original dates for GHS-2026-{$reservationId} remain confirmed."
            ];
        } catch (Exception $e) {
            $this->conn->rollback();
            return ['success' => false, 'message' => 'Rejection transaction failed: ' . $e->getMessage()];
        }
    }

    /**
     * Cancel a reservation inside an ACID transaction:
     * - Sets reservation.status = 'CANCEL'
     * - Rejects any PENDING date change requests for the reservation
     * - Queues paid payment records for admin refund review
     * - Releases room availability (including resetting RESERVED static room status to AVAILABLE if no active stays remain)
     */
    public function cancelReservation($reservationId, $custId = null, $isAdmin = false) {
        $reservationId = trim((string)$reservationId);
        $custId = $custId !== null ? trim((string)$custId) : null;

        if ($reservationId === '') {
            return ['success' => false, 'message' => 'Valid reservation_id is required.'];
        }

        $this->conn->begin_transaction();
        try {
            $stmtRes = $this->conn->prepare("SELECT reservation_id, cust_id, status FROM reservation WHERE reservation_id = ? LIMIT 1 FOR UPDATE");
            if (!$stmtRes) {
                throw new Exception("Prepare reservation lookup failed: " . $this->conn->error);
            }
            $stmtRes->bind_param("s", $reservationId);
            $stmtRes->execute();
            $resRow = $stmtRes->get_result()->fetch_assoc();
            $stmtRes->close();

            if (!$resRow) {
                $this->conn->rollback();
                return ['success' => false, 'message' => "Reservation {$reservationId} not found."];
            }

            if (!$isAdmin && ($custId === null || $custId === '' || trim((string)$resRow['cust_id']) !== $custId)) {
                $this->conn->rollback();
                return ['success' => false, 'message' => 'You are not authorized to cancel this reservation.'];
            }

            // Fetch linked rooms and payment status before modifying reservation state
            $stmtPay = $this->conn->prepare("SELECT status FROM payments WHERE reservation_id = ? LIMIT 1 FOR UPDATE");
            if (!$stmtPay) {
                throw new Exception("Prepare payment lookup failed: " . $this->conn->error);
            }
            $stmtPay->bind_param("s", $reservationId);
            $stmtPay->execute();
            $payRow = $stmtPay->get_result()->fetch_assoc();
            $stmtPay->close();
            $paymentStatus = (string)($payRow['status'] ?? '');

            $stmtRooms = $this->conn->prepare("SELECT room_id, check_in_date FROM room_reservation WHERE reservation_id = ?");
            if (!$stmtRooms) {
                throw new Exception("Prepare linked rooms lookup failed: " . $this->conn->error);
            }
            $stmtRooms->bind_param("s", $reservationId);
            $stmtRooms->execute();
            $resRooms = $stmtRooms->get_result();
            $roomRows = [];
            $roomIds = [];
            while ($rr = $resRooms->fetch_assoc()) {
                $roomRows[] = $rr;
                $roomIds[] = trim((string)$rr['room_id']);
            }
            $stmtRooms->close();

            $earliestCheckIn = $this->getEarliestCheckInDate($roomRows);
            $cancelEligibility = $this->evaluateCancellationEligibility(
                (string)$resRow['status'],
                $paymentStatus,
                $earliestCheckIn,
                $isAdmin,
                date('Y-m-d'),
                'GHS-2026-' . $reservationId
            );
            if (empty($cancelEligibility['allowed'])) {
                $this->conn->rollback();
                return [
                    'success' => false,
                    'message' => $cancelEligibility['message']
                ];
            }

            // 1. Update reservation status to CANCEL
            $stmtCancel = $this->conn->prepare("UPDATE reservation SET status = 'CANCEL' WHERE reservation_id = ?");
            if (!$stmtCancel) {
                throw new Exception("Prepare reservation cancel failed: " . $this->conn->error);
            }
            $stmtCancel->bind_param("s", $reservationId);
            if (!$stmtCancel->execute()) {
                throw new Exception("Failed to cancel reservation: " . $stmtCancel->error);
            }
            $stmtCancel->close();

            // 2. Withdraw/reject any pending date-change requests linked to this reservation
            $stmtRejectDcr = $this->conn->prepare("UPDATE date_change_request SET status = 'REJECTED', reviewed_at = NOW() WHERE reservation_id = ? AND status = 'PENDING'");
            if (!$stmtRejectDcr) {
                throw new Exception("Prepare date_change_request cleanup failed: " . $this->conn->error);
            }
            $stmtRejectDcr->bind_param("s", $reservationId);
            if (!$stmtRejectDcr->execute()) {
                throw new Exception("Failed to close pending date change requests: " . $stmtRejectDcr->error);
            }
            $stmtRejectDcr->close();

            // Paid transactions require an admin refund decision after cancellation.
            $stmtVoidPay = $this->conn->prepare("UPDATE payments SET status = 'IN PROGRESS' WHERE reservation_id = ? AND status = 'PAID'");
            if (!$stmtVoidPay) {
                throw new Exception("Prepare payment void failed: " . $this->conn->error);
            }
            $stmtVoidPay->bind_param("s", $reservationId);
            if (!$stmtVoidPay->execute()) {
                throw new Exception("Failed to void payment record: " . $stmtVoidPay->error);
            }
            $stmtVoidPay->close();

            // 4. Release static RESERVED room status to AVAILABLE if no other active non-cancelled stay holds the room
            $today = date('Y-m-d');
            foreach ($roomIds as $roomId) {
                $stmtChk = $this->conn->prepare("
                    SELECT 1
                    FROM room_reservation rr
                    JOIN reservation r ON rr.reservation_id = r.reservation_id
                    WHERE rr.room_id = ?
                      AND r.status != 'CANCEL'
                      AND rr.check_in_date <= ?
                      AND rr.check_out_date > ?
                    LIMIT 1
                ");
                if ($stmtChk) {
                    $stmtChk->bind_param("sss", $roomId, $today, $today);
                    $stmtChk->execute();
                    $hasOtherActiveStay = (bool)$stmtChk->get_result()->fetch_row();
                    $stmtChk->close();

                    if (!$hasOtherActiveStay) {
                        $stmtFree = $this->conn->prepare("UPDATE room SET status = 'AVAILABLE' WHERE room_id = ? AND UPPER(status) = 'RESERVED'");
                        if ($stmtFree) {
                            $stmtFree->bind_param("s", $roomId);
                            $stmtFree->execute();
                            $stmtFree->close();
                        }
                    }
                }
            }

            $this->conn->commit();

            $bookingRef = 'GHS-2026-' . $reservationId;
            return [
                'success' => true,
                'reservation_id' => $reservationId,
                'booking_reference' => $bookingRef,
                'message' => "Reservation {$bookingRef} has been cancelled. Any paid transaction is pending admin refund review, and reserved room dates were released."
            ];
        } catch (Exception $e) {
            $this->conn->rollback();
            return ['success' => false, 'message' => 'Cancellation failed: ' . $e->getMessage()];
        }
    }

    /**
     * Update dates for a reservation directly (kept for internal/compatibility use).
     */
    public function updateReservationDates($reservationId, $newCheckInDate, $newDuration) {
        $reservationId = trim((string)$reservationId);
        $newDuration = max(1, min(99, (int)$newDuration));
        $checkInDateTime = new DateTime($newCheckInDate);
        $checkInFormatted = $checkInDateTime->format('Y-m-d');
        $checkOutDateTime = (clone $checkInDateTime)->modify("+{$newDuration} days");
        $checkOutFormatted = $checkOutDateTime->format('Y-m-d');

        $stmt = $this->conn->prepare("UPDATE room_reservation SET check_in_date = ?, duration = ?, check_out_date = ? WHERE reservation_id = ?");
        $stmt->bind_param("siss", $checkInFormatted, $newDuration, $checkOutFormatted, $reservationId);
        $success = $stmt->execute();
        $stmt->close();

        return $success;
    }

    /**
     * Get all available rooms, optionally filtered by date range.
     */
    public function getAvailableRooms($checkInDate = null, $checkOutDate = null) {
        if (!empty($checkInDate) && !empty($checkOutDate)) {
            $sql = "SELECT r.room_id, r.room_name, r.price_per_night, r.room_type, r.capacity, r.description, r.picture_support, r.status 
                    FROM room r
                    WHERE UPPER(r.status) != 'MAINTENANCE'
                      AND r.room_id NOT IN (
                          SELECT rr.room_id 
                          FROM room_reservation rr
                          JOIN reservation res ON rr.reservation_id = res.reservation_id
                          WHERE res.status != 'CANCEL'
                            AND rr.check_in_date < ? AND rr.check_out_date > ?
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
                FROM room 
                WHERE UPPER(status) = 'AVAILABLE' 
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
     * Check if a specific room is available for a date range.
     */
    public function isRoomAvailable($roomId, $checkInDate, $checkOutDate, $excludeReservationId = null) {
        $roomId = trim((string)$roomId);
        $room = $this->getRoomById($roomId);
        if (!$room) {
            return ['available' => false, 'message' => "Room not found."];
        }
        if (strtoupper($room['status']) === 'MAINTENANCE') {
            return ['available' => false, 'message' => "Room {$room['room_name']} is currently under maintenance."];
        }

        $sql = "SELECT rr.reservation_id, rr.check_in_date, rr.check_out_date 
                FROM room_reservation rr
                JOIN reservation r ON rr.reservation_id = r.reservation_id
                WHERE rr.room_id = ? 
                  AND r.status != 'CANCEL'
                  AND rr.check_in_date < ? 
                  AND rr.check_out_date > ?";
        if (!empty($excludeReservationId)) {
            $sql .= " AND rr.reservation_id != ?";
        }
        $sql .= " LIMIT 1";

        $stmt = $this->conn->prepare($sql);
        if (!empty($excludeReservationId)) {
            $excludeId = trim((string)$excludeReservationId);
            $stmt->bind_param("ssss", $roomId, $checkOutDate, $checkInDate, $excludeId);
        } else {
            $stmt->bind_param("sss", $roomId, $checkOutDate, $checkInDate);
        }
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
     * Get all active and upcoming booked date ranges for a room.
     */
    public function getRoomBookedDateRanges($roomId) {
        $roomId = trim((string)$roomId);
        $sql = "SELECT rr.check_in_date, rr.check_out_date, rr.duration 
                FROM room_reservation rr
                JOIN reservation r ON rr.reservation_id = r.reservation_id
                WHERE rr.room_id = ? AND r.status != 'CANCEL' AND rr.check_out_date >= CURDATE()
                ORDER BY rr.check_in_date ASC";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param("s", $roomId);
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
     * Get single room details.
     */
    public function getRoomById($roomId) {
        $roomId = trim((string)$roomId);
        $stmt = $this->conn->prepare("SELECT room_id, room_name, price_per_night, room_type, capacity, description, picture_support, status FROM room WHERE room_id = ?");
        $stmt->bind_param("s", $roomId);
        $stmt->execute();
        $result = $stmt->get_result();
        $room = $result->fetch_assoc();
        $stmt->close();
        return $room;
    }
}
