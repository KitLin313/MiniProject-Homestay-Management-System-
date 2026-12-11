<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once(__DIR__ . "/../config/db/database.php");
require_once(__DIR__ . "/../app/repository/ReservationRepository.php");
require_once(__DIR__ . "/../app/helper/SchemaHelper.php");

$repo = new ReservationRepository($conn);
$userId = SchemaHelper::normalizeUserId($_SESSION['user_id'] ?? 'U004', 'U004');
$custId = $repo->getCustIdByUserId($userId);
$customer = $repo->getCustomerDetails($custId);

$actionMessage = null;
$actionMessageType = 'success';
$actionAlertPopup = null;
$ticketSuccessPopup = null;

/**
 * Fetch rooms belonging to the customer's currently checked-in (non-cancelled) stays:
 * CURDATE() between check_in_date and check_out_date inclusive.
 */
$defectRooms = [];
$stmtCheckedIn = $conn->prepare("
    SELECT rm.room_id, rm.room_name,
           MIN(rr.check_in_date) AS check_in_date,
           MAX(rr.check_out_date) AS check_out_date
    FROM room_reservation rr
    JOIN reservation r ON r.reservation_id = rr.reservation_id
    JOIN room rm ON rm.room_id = rr.room_id
    WHERE r.cust_id = ?
      AND r.status != 'CANCEL'
      AND rr.check_in_date <= CURDATE()
      AND rr.check_out_date >= CURDATE()
    GROUP BY rm.room_id, rm.room_name
    ORDER BY MIN(rr.check_in_date) ASC, rm.room_id ASC
");
if ($stmtCheckedIn) {
    $stmtCheckedIn->bind_param("s", $custId);
    $stmtCheckedIn->execute();
    $resCheckedIn = $stmtCheckedIn->get_result();
    while ($rmRow = $resCheckedIn->fetch_assoc()) {
        $defectRooms[] = $rmRow;
    }
    $stmtCheckedIn->close();
}
$hasCheckedInStay = !empty($defectRooms);
$allowedDefectRoomIds = array_map(static fn($rm) => trim((string)$rm['room_id']), $defectRooms);

// Handle Date Change Request
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'request_date_change') {
    $resId = trim((string)($_POST['reservation_id'] ?? ''));
    $newCheckIn = trim((string)($_POST['new_checkin_date'] ?? ''));
    $newCheckOut = trim((string)($_POST['new_checkout_date'] ?? ''));
    $reason = trim((string)($_POST['date_change_reason'] ?? ''));

    if ($resId === '' || $newCheckIn === '' || $newCheckOut === '') {
        $actionMessage = "Please select a reservation, proposed check-in date, and proposed check-out date.";
        $actionMessageType = 'danger';
        $actionAlertPopup = [
            'type' => 'error',
            'title' => 'Date Change Request Failed',
            'message' => $actionMessage,
        ];
    } elseif ($reason === '') {
        $actionMessage = "Please enter a reason for requesting a date change.";
        $actionMessageType = 'danger';
        $actionAlertPopup = [
            'type' => 'error',
            'title' => 'Date Change Request Failed',
            'message' => $actionMessage,
        ];
    } else {
        $cinDt = DateTime::createFromFormat('Y-m-d', $newCheckIn);
        $coutDt = DateTime::createFromFormat('Y-m-d', $newCheckOut);
        if (!$cinDt || $cinDt->format('Y-m-d') !== $newCheckIn || !$coutDt || $coutDt->format('Y-m-d') !== $newCheckOut) {
            $actionMessage = "Invalid proposed check-in or check-out date format.";
            $actionMessageType = 'danger';
            $actionAlertPopup = [
                'type' => 'error',
                'title' => 'Date Change Request Failed',
                'message' => $actionMessage,
            ];
        } elseif ($newCheckOut <= $newCheckIn) {
            $actionMessage = "Proposed check-out date must be after the proposed check-in date.";
            $actionMessageType = 'danger';
            $actionAlertPopup = [
                'type' => 'error',
                'title' => 'Date Change Request Failed',
                'message' => $actionMessage,
            ];
        } else {
            $newDuration = (int)$cinDt->diff($coutDt)->days;
            if ($newDuration < 1 || $newDuration > 99) {
                $actionMessage = "Stay duration must be between 1 and 99 nights.";
                $actionMessageType = 'danger';
                $actionAlertPopup = [
                    'type' => 'error',
                    'title' => 'Date Change Request Failed',
                    'message' => $actionMessage,
                ];
            } else {
                $dcrResult = $repo->requestDateChange($resId, $custId, $newCheckIn, $newDuration, $reason);
                if (!empty($dcrResult['success'])) {
                    $reqIdLabel = $dcrResult['request_id'] ?? '';
                    $nightLabel = $newDuration === 1 ? '1 night' : "{$newDuration} nights";
                    $actionMessage = "Date change request ({$reqIdLabel}) has been sent for Admin approval ({$newCheckIn} to {$newCheckOut}, {$nightLabel}). Your existing booking dates remain active while under review.";
                    $actionMessageType = 'success';
                    $actionAlertPopup = [
                        'type' => 'success',
                        'title' => 'Date Change Request Sent',
                        'message' => $actionMessage,
                    ];
                } else {
                    $actionMessage = $dcrResult['message'] ?? "Failed to submit date change request. Please try again.";
                    $actionMessageType = 'danger';
                    $actionAlertPopup = [
                        'type' => 'error',
                        'title' => 'Date Change Request Failed',
                        'message' => $actionMessage,
                    ];
                }
            }
        }
    }
}

// Handle Reservation Cancellation
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'cancel_reservation') {
    $resId = trim((string)($_POST['reservation_id'] ?? ''));
    if ($resId === '') {
        $actionMessage = "Missing reservation identifier for cancellation.";
        $actionMessageType = 'danger';
        $actionAlertPopup = [
            'type' => 'error',
            'title' => 'Cancellation Failed',
            'message' => $actionMessage,
        ];
    } else {
        $cancelResult = $repo->cancelReservation($resId, $custId, false);
        if (!empty($cancelResult['success'])) {
            $actionMessage = $cancelResult['message'];
            $actionMessageType = 'success';
            $actionAlertPopup = [
                'type' => 'success',
                'title' => 'Cancellation Request Sent',
                'message' => $actionMessage,
            ];
        } else {
            $actionMessage = $cancelResult['message'] ?? "Failed to cancel reservation. Please try again.";
            $actionMessageType = 'danger';
            $actionAlertPopup = [
                'type' => 'error',
                'title' => 'Cancellation Failed',
                'message' => $actionMessage,
            ];
        }
    }
}

// Handle Maintenance Ticket Report
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'report_defect') {
    $roomId = trim((string)($_POST['room_id'] ?? ''));
    $title = trim($_POST['ticket_title'] ?? '');
    $category = trim($_POST['ticket_category'] ?? 'General');
    $priority = strtoupper(trim($_POST['ticket_priority'] ?? 'MEDIUM'));
    if (!in_array($priority, ['URGENT', 'LOW', 'MEDIUM', 'HIGH'], true)) {
        $priority = 'MEDIUM';
    }
    $rawDesc = trim($_POST['ticket_desc'] ?? '');
    $description = $rawDesc !== '' ? (($category !== '' ? "[{$category}] " : '') . $rawDesc) : null;

    if (!$hasCheckedInStay) {
        $actionMessage = "Only checked-in guests (between check-in and check-out dates) can submit a maintenance report.";
        $actionMessageType = 'danger';
    } elseif ($roomId === '' || !in_array($roomId, $allowedDefectRoomIds, true)) {
        $actionMessage = "You can only report maintenance issues for a room in your active checked-in booking.";
        $actionMessageType = 'danger';
    } elseif ($title === '') {
        $actionMessage = "Please enter an Issue Title.";
        $actionMessageType = 'danger';
    } else {
        $reportDate = date('Y-m-d H:i:s');
        $conn->begin_transaction();
        try {
            $maintId = SchemaHelper::generateNextId($conn, 'maintenance', 'maintenance_id', 'M', 3);
            $maintStatus = 'PENDING';
            $stmtMaint = $conn->prepare("INSERT INTO maintenance (maintenance_id, cust_id, room_id, reported_date, title, description, type, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            if (!$stmtMaint) {
                throw new Exception($conn->error);
            }
            $stmtMaint->bind_param("ssssssss", $maintId, $custId, $roomId, $reportDate, $title, $description, $priority, $maintStatus);
            if (!$stmtMaint->execute()) {
                throw new Exception($stmtMaint->error);
            }
            $stmtMaint->close();
            $conn->commit();
            $ticketSuccessPopup = [
                'maintenance_id' => $maintId,
                'title' => $title,
                'priority' => $priority,
                'room_id' => $roomId
            ];
        } catch (Exception $e) {
            $conn->rollback();
            $actionMessage = "Could not record ticket: " . $e->getMessage();
            $actionMessageType = 'danger';
        }
    }
}

// Handle Customer Maintenance Ticket Deletion (Only allowed while status is PENDING)
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_defect') {
    $maintId = trim((string)($_POST['maintenance_id'] ?? ''));
    if ($maintId === '') {
        $actionMessage = "Missing maintenance ticket identifier.";
        $actionMessageType = 'danger';
        $actionAlertPopup = [
            'type' => 'error',
            'title' => 'Cannot Delete Ticket',
            'message' => $actionMessage,
        ];
    } else {
        $conn->begin_transaction();
        try {
            $stmtCheck = $conn->prepare("SELECT maintenance_id, title, status, room_id, reported_date FROM maintenance WHERE maintenance_id = ? AND cust_id = ? LIMIT 1 FOR UPDATE");
            if (!$stmtCheck) {
                throw new Exception($conn->error);
            }
            $stmtCheck->bind_param("ss", $maintId, $custId);
            $stmtCheck->execute();
            $maintRow = $stmtCheck->get_result()->fetch_assoc();
            $stmtCheck->close();

            if (!$maintRow) {
                $conn->rollback();
                $actionMessage = "Maintenance ticket #{$maintId} was not found under your account.";
                $actionMessageType = 'danger';
                $actionAlertPopup = [
                    'type' => 'error',
                    'title' => 'Ticket Not Found',
                    'message' => $actionMessage,
                ];
            } else {
                $maintStatusNorm = strtoupper(trim((string)($maintRow['status'] ?? '')));
                if ($maintStatusNorm !== 'PENDING') {
                    $conn->rollback();
                    $actionMessage = "Maintenance ticket #{$maintId} cannot be deleted because its status is already " . ucwords(strtolower($maintStatusNorm)) . ". Only Pending tickets can be deleted.";
                    $actionMessageType = 'danger';
                    $actionAlertPopup = [
                        'type' => 'error',
                        'title' => 'Cannot Delete Ticket',
                        'message' => $actionMessage,
                    ];
                } else {
                    $ticketRoomId = trim((string)($maintRow['room_id'] ?? ''));
                    $stmtActiveStay = $conn->prepare("SELECT r.reservation_id
                        FROM room_reservation rr
                        JOIN reservation r ON r.reservation_id = rr.reservation_id
                        WHERE r.cust_id = ?
                          AND r.status != 'CANCEL'
                          AND rr.room_id = ?
                          AND rr.check_in_date <= DATE(?)
                          AND rr.check_out_date >= DATE(?)
                          AND rr.check_out_date > CURDATE()
                        LIMIT 1 FOR UPDATE");
                    if (!$stmtActiveStay) {
                        throw new Exception($conn->error);
                    }
                    $reportedAt = (string)($maintRow['reported_date'] ?? '');
                    $stmtActiveStay->bind_param('ssss', $custId, $ticketRoomId, $reportedAt, $reportedAt);
                    $stmtActiveStay->execute();
                    $activeStay = $stmtActiveStay->get_result()->fetch_assoc();
                    $stmtActiveStay->close();

                    if (!$activeStay) {
                        $conn->rollback();
                        $actionMessage = "Maintenance ticket #{$maintId} can only be cancelled before its room's scheduled check-out date. Contact management if you need help after check-out.";
                        $actionMessageType = 'danger';
                        $actionAlertPopup = [
                            'type' => 'error',
                            'title' => 'Cancellation Unavailable',
                            'message' => $actionMessage,
                        ];
                    } else {
                        $stmtDel = $conn->prepare("DELETE FROM maintenance WHERE maintenance_id = ? AND cust_id = ? AND UPPER(TRIM(status)) = 'PENDING' LIMIT 1");
                        if (!$stmtDel) {
                            throw new Exception($conn->error);
                        }
                        $stmtDel->bind_param("ss", $maintId, $custId);
                        if (!$stmtDel->execute() || $stmtDel->affected_rows !== 1) {
                            throw new Exception($stmtDel->error ?: 'Unable to delete pending ticket.');
                        }
                        $stmtDel->close();
                        $conn->commit();

                        $deletedTitle = trim((string)($maintRow['title'] ?? ''));
                        $actionMessage = $deletedTitle !== ''
                            ? "Pending maintenance ticket #{$maintId} (\"{$deletedTitle}\") has been deleted."
                            : "Pending maintenance ticket #{$maintId} has been deleted.";
                        $actionMessageType = 'success';
                        $actionAlertPopup = [
                            'type' => 'success',
                            'title' => 'Maintenance Ticket Deleted',
                            'message' => $actionMessage,
                        ];
                    }
                }
            }
        } catch (Exception $e) {
            $conn->rollback();
            $actionMessage = "Could not delete maintenance ticket: " . $e->getMessage();
            $actionMessageType = 'danger';
            $actionAlertPopup = [
                'type' => 'error',
                'title' => 'Delete Failed',
                'message' => $actionMessage,
            ];
        }
    }
}

// Fetch all reservations for this customer, displaying them until the check-out date has passed (check_out_date >= today)
$todayRow = $conn->query("SELECT CURDATE() AS today_date");
$todayDate = ($todayRow && ($rToday = $todayRow->fetch_assoc())) ? trim((string)$rToday['today_date']) : date('Y-m-d');
$allReservations = $repo->getReservationsByCustomer($custId);
$reservations = array_values(array_filter($allReservations, function ($res) use ($todayDate) {
    $checkOut = trim((string)($res['check_out_date'] ?? ''));
    return $checkOut !== '' && $checkOut >= $todayDate;
}));

$getEarliestCheckInDate = static function (array $resItem): ?string {
    $earliest = trim((string)($resItem['check_in_date'] ?? ''));
    foreach (($resItem['rooms'] ?? []) as $rm) {
        $rmCi = trim((string)($rm['check_in_date'] ?? ''));
        if ($rmCi !== '' && ($earliest === '' || $rmCi < $earliest)) {
            $earliest = $rmCi;
        }
    }
    return $earliest !== '' ? $earliest : null;
};

$isReservationCheckInPassed = static function (array $resItem) use ($todayDate, $getEarliestCheckInDate): bool {
    $earliest = $getEarliestCheckInDate($resItem);
    return $earliest === null || $earliest <= $todayDate;
};

$resEligibilityMap = [];
$anyCanDateChange = false;
$anyCanCancel = false;
$modalDefaultDateChangeRes = null;
$modalDefaultCancelRes = null;
$firstNonCancelled = null;
$firstCanModifyRes = null;

foreach ($reservations as $resItem) {
    $resIdKey = (string)$resItem['reservation_id'];
    $st = strtoupper(trim((string)($resItem['reservation_status'] ?? 'CONFIRM')));
    $paySt = strtoupper(trim((string)($resItem['payment_status'] ?? '')));
    $earliestCi = $getEarliestCheckInDate($resItem);
    $ciLabel = date('d M Y', strtotime($resItem['check_in_date']));

    $dcrElig = $repo->evaluateDateChangeEligibility(
        $resItem['date_change_stats'] ?? [],
        $st,
        $earliestCi,
        $todayDate,
        (string)$resItem['booking_reference'],
        $ciLabel
    );
    $cancelElig = $repo->evaluateCancellationEligibility(
        $st,
        $paySt,
        $earliestCi,
        false,
        $todayDate,
        (string)$resItem['booking_reference'],
        $ciLabel
    );
    $resEligibilityMap[$resIdKey] = [
        'date_change' => $dcrElig,
        'cancel' => $cancelElig,
        'checkin_passed' => ($earliestCi === null || $earliestCi <= $todayDate),
    ];

    if (!empty($dcrElig['allowed'])) {
        $anyCanDateChange = true;
        if ($modalDefaultDateChangeRes === null) {
            $modalDefaultDateChangeRes = $resItem;
        }
    }
    if (!empty($cancelElig['allowed'])) {
        $anyCanCancel = true;
        if ($modalDefaultCancelRes === null) {
            $modalDefaultCancelRes = $resItem;
        }
    }
    if ($st !== 'CANCEL') {
        if ($firstNonCancelled === null) {
            $firstNonCancelled = $resItem;
        }
        if ($firstCanModifyRes === null && (!empty($dcrElig['allowed']) || !empty($cancelElig['allowed']))) {
            $firstCanModifyRes = $resItem;
        }
    }
}

$activeReservation = $modalDefaultDateChangeRes ?? $firstCanModifyRes ?? $firstNonCancelled ?? ($reservations[0] ?? null);
if ($modalDefaultDateChangeRes === null) {
    $modalDefaultDateChangeRes = $activeReservation;
}
if ($modalDefaultCancelRes === null) {
    $modalDefaultCancelRes = $activeReservation;
}
$activeDateChangeEligibility = $activeReservation
    ? ($resEligibilityMap[(string)$activeReservation['reservation_id']]['date_change'] ?? ['allowed' => false, 'code' => 'NONE', 'title' => 'Date Change Not Allowed', 'message' => 'No active reservation available.'])
    : ['allowed' => false, 'code' => 'NONE', 'title' => 'No Active Reservation', 'message' => 'You currently have no active reservation to reschedule.'];
$activeIsCancelled = !$activeReservation || strtoupper(trim((string)($activeReservation['reservation_status'] ?? 'CONFIRM'))) === 'CANCEL';
$activeCheckInPassed = !$activeReservation || $isReservationCheckInPassed($activeReservation);
$activeCanModify = $anyCanDateChange || $anyCanCancel;

// Fetch payment transactions
$paymentHistory = $repo->getPaymentHistoryByCustomer($custId);

// Fetch maintenance tickets
$tickets = [];
$stmtTickets = $conn->prepare("SELECT m.maintenance_id, m.room_id, m.reported_date, m.completed_date, m.title, m.description, m.type, m.status, r.room_name,
                                      EXISTS (
                                          SELECT 1
                                          FROM room_reservation rr
                                          JOIN reservation active_reservation ON active_reservation.reservation_id = rr.reservation_id
                                          WHERE active_reservation.cust_id = m.cust_id
                                            AND active_reservation.status != 'CANCEL'
                                            AND rr.room_id = m.room_id
                                            AND rr.check_in_date <= DATE(m.reported_date)
                                            AND rr.check_out_date >= DATE(m.reported_date)
                                            AND rr.check_out_date > CURDATE()
                                      ) AS can_cancel
                               FROM maintenance m 
                               LEFT JOIN room r ON m.room_id = r.room_id 
                               WHERE m.cust_id = ? 
                               ORDER BY m.maintenance_id DESC");
if ($stmtTickets) {
    $stmtTickets->bind_param("s", $custId);
    $stmtTickets->execute();
    $resT = $stmtTickets->get_result();
    while ($row = $resT->fetch_assoc()) {
        $tickets[] = $row;
    }
    $stmtTickets->close();
}

include(__DIR__ . "/layouts/head.php");
include(__DIR__ . "/layouts/header.php");
?>

<div class="resident-header">
    <div class="resident-header-inner">
        <div>
            <div style="font-size: 0.82rem; color: #64748b; margin-bottom: 4px;">
                <a href="/Mini_Project/Homestay/public/index.php" style="color: #64748b; text-decoration: none;">Home</a> 
                &rsaquo; 
                <span style="color: #0f172a; font-weight: 600;">Resident Portal</span>
            </div>
            <h1 class="resident-title">Resident Services Dashboard</h1>
            <p class="resident-subtitle">
                Manage your active accommodation tenancy, request date changes, and submit facility defect tickets.
            </p>
        </div>
        <div style="display: flex; gap: 10px; flex-wrap: wrap;">
            <?php if ($hasCheckedInStay): ?>
                <button type="button" class="btn-secondary-custom" onclick="openModal('defectModal')">
                    <i class="fas fa-wrench" style="color: #f59e0b;"></i> Report Defect
                </button>
            <?php else: ?>
                <button type="button" class="btn-secondary-custom" disabled style="opacity: 0.55; cursor: not-allowed;" title="Available only for checked-in guests between check-in and check-out dates">
                    <i class="fas fa-wrench" style="color: #94a3b8;"></i> Report Defect
                </button>
            <?php endif; ?>
            <?php if ($activeReservation && empty($activeDateChangeEligibility['allowed'])): ?>
                <button type="button" class="btn-primary-checkout res-btn-checkin-locked" style="width: auto; padding: 8px 18px; font-size: 0.9rem;" title="<?= htmlspecialchars($activeDateChangeEligibility['title'], ENT_QUOTES) ?>" onclick="showActionLockedAlert(<?= htmlspecialchars(json_encode($activeDateChangeEligibility), ENT_QUOTES) ?>)">
                    <i class="fas fa-calendar-days"></i> Request Date Change
                </button>
            <?php elseif (!$activeReservation): ?>
                <button type="button" class="btn-primary-checkout" style="width: auto; padding: 8px 18px; font-size: 0.9rem; opacity: 0.55; cursor: not-allowed;" disabled title="No active or upcoming reservation">
                    <i class="fas fa-calendar-days"></i> Request Date Change
                </button>
            <?php else: ?>
                <button type="button" class="btn-primary-checkout" style="width: auto; padding: 8px 18px; font-size: 0.9rem;" onclick="openDateChangeModal()">
                    <i class="fas fa-calendar-days"></i> Request Date Change
                </button>
            <?php endif; ?>
        </div>
    </div>
</div>

<main class="resident-page-container">
    <?php if ($actionMessage): ?>
        <div style="padding: 14px 18px; border-radius: 10px; margin-bottom: 24px; font-size: 0.9rem; font-weight: 600; display: flex; align-items: center; gap: 10px; <?= $actionMessageType === 'success' ? 'background: #dcfce7; color: #166534; border: 1px solid #bbf7d0;' : 'background: #fee2e2; color: #991b1b; border: 1px solid #fecaca;' ?>">
            <i class="fas <?= $actionMessageType === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation' ?>"></i>
            <?= htmlspecialchars($actionMessage) ?>
        </div>
    <?php endif; ?>

    <div class="resident-grid">

        <!-- Column Left: Upcoming Reservations Cards & Payment Ledger -->
        <div class="resident-main-col">

            <?php if (!empty($reservations)):
                $resPerPage = 4;
                $totalReservations = count($reservations);
                $totalResPages = (int)ceil($totalReservations / $resPerPage);
            ?>
                <div class="custom-card" id="reservations-list-section">
                    <div class="res-list-header">
                        <div class="res-list-title-group">
                            <h2 class="res-list-title">
                                <i class="fas fa-calendar-check" style="color: #4f46e5;"></i>
                                Your Reservations
                            </h2>
                            <span class="res-count-badge"><?= $totalReservations ?></span>
                        </div>
                        <span style="font-size: 0.78rem; color: #64748b; font-weight: 600;">Active &amp; Upcoming Stays</span>
                    </div>

                    <div class="res-cards-grid">
                <?php foreach ($reservations as $resIndex => $resItem):
                    $resStatusNorm = strtoupper(trim((string)($resItem['reservation_status'] ?? 'CONFIRM')));
                    if ($resStatusNorm === 'PENDING') {
                        $resStatusClass = 'is-pending';
                        $resBadgeClass = 'status-badge-pending';
                        $resBadgeStyle = '';
                        $resBadgeIcon = 'fa-clock';
                        $resBadgeLabel = 'Pending Approval';
                        $resShortLabel = 'Pending';
                    } elseif ($resStatusNorm === 'CANCEL') {
                        $resStatusClass = 'is-cancelled';
                        $resBadgeClass = 'status-badge-pending';
                        $resBadgeStyle = 'background-color: #fee2e2; color: #991b1b; border-color: #fecaca;';
                        $resBadgeIcon = 'fa-ban';
                        $resBadgeLabel = 'Cancelled';
                        $resShortLabel = 'Cancelled';
                    } else {
                        $resStatusClass = 'is-confirmed';
                        $resBadgeClass = 'status-badge-confirmed';
                        $resBadgeStyle = '';
                        $resBadgeIcon = 'fa-circle-check';
                        $resBadgeLabel = 'Confirmed (Paid)';
                        $resShortLabel = 'Confirmed';
                    }

                    $cardTitle = count($resItem['rooms']) > 1
                        ? 'Family Group Stay (' . count($resItem['rooms']) . ' Suites)'
                        : ($resItem['rooms'][0]['room_name'] ?? 'Active Homestay Reservation');
                    $modalTitle = count($resItem['rooms']) > 1
                        ? 'Family Group Stay (' . count($resItem['rooms']) . ' Suites Reserved)'
                        : ($resItem['rooms'][0]['room_name'] ?? 'Active Homestay Reservation');

                    $resEligEntry = $resEligibilityMap[(string)$resItem['reservation_id']] ?? [];
                    $dateChangeElig = $resEligEntry['date_change'] ?? ['allowed' => false, 'code' => 'NONE', 'is_final_retry' => false, 'title' => 'Date Change Not Allowed', 'message' => ''];
                    $cancelElig = $resEligEntry['cancel'] ?? ['allowed' => false, 'code' => 'NONE', 'title' => 'Cancellation Not Allowed', 'message' => ''];
                    $payStatusNormCard = strtoupper(trim((string)($resItem['payment_status'] ?? '')));
                    $isPayVoid = $payStatusNormCard === 'VOID';
                    $checkInLabel = date('d M Y', strtotime($resItem['check_in_date']));
                    $checkOutLabel = date('d M Y', strtotime($resItem['check_out_date']));
                    $durationNights = (int)$resItem['duration'];
                    $nightLabel = $durationNights === 1 ? '1 Night' : $durationNights . ' Nights';

                    $latestDcr = $resItem['date_change_request'] ?? null;
                    $dcrDetail = null;
                    $dcrCardClass = '';
                    $dcrCardIcon = '';
                    $dcrCardText = '';
                    if ($latestDcr) {
                        $dcrStatusNorm = strtoupper(trim((string)($latestDcr['status'] ?? 'PENDING')));
                        if ($dcrStatusNorm === 'PENDING') {
                            $dcrCardClass = 'is-pending';
                            $dcrCardIcon = 'fa-hourglass-half';
                            $dcrCardText = 'Date Change Pending (' . $latestDcr['request_id'] . ')';
                            $dcrTitle = 'Pending Admin Approval (' . $latestDcr['request_id'] . ')';
                            $dcrNote = 'Your existing check-in/check-out dates remain active until approved.';
                        } elseif ($dcrStatusNorm === 'APPROVED') {
                            $dcrCardClass = 'is-approved';
                            $dcrCardIcon = 'fa-circle-check';
                            $dcrCardText = 'Date Change Approved (' . $latestDcr['request_id'] . ')';
                            $dcrTitle = 'Date Change Approved (' . $latestDcr['request_id'] . ')';
                            $dcrNote = 'Your stay dates have been updated and confirmed by Management.';
                        } else {
                            $dcrCardClass = 'is-rejected';
                            $dcrCardIcon = 'fa-circle-xmark';
                            if (!empty($dateChangeElig['is_final_retry'])) {
                                $dcrCardText = 'Date Change Rejected (' . $latestDcr['request_id'] . ') · 1 Final Retry Left';
                                $dcrNote = 'You have 1 final retry remaining to submit a new date change request.';
                            } elseif (($dateChangeElig['code'] ?? '') === 'LIMIT_REACHED') {
                                $dcrCardText = 'Date Change Rejected (' . $latestDcr['request_id'] . ') · Retry Limit Reached';
                                $dcrNote = 'Maximum date change requests (1 retry after rejection) reached for this booking.';
                            } else {
                                $dcrCardText = 'Date Change Rejected (' . $latestDcr['request_id'] . ')';
                                $dcrNote = 'Your original confirmed check-in and check-out dates remain active.';
                            }
                            $dcrTitle = 'Date Change Rejected (' . $latestDcr['request_id'] . ')';
                        }
                        $dcrReqNights = (int)$latestDcr['requested_duration'];
                        $dcrDetail = [
                            'status' => $dcrStatusNorm,
                            'title' => $dcrTitle,
                            'note' => $dcrNote,
                            'requested_range' => date('d M Y', strtotime($latestDcr['requested_check_in'])) . ' – ' . date('d M Y', strtotime($latestDcr['requested_check_out'])) . ' (' . $dcrReqNights . ($dcrReqNights === 1 ? ' Night)' : ' Nights)'),
                            'reason' => (string)$latestDcr['reason'],
                        ];
                    }

                    $roomsDetail = [];
                    foreach ($resItem['rooms'] as $rIdx => $rm) {
                        $roomsDetail[] = [
                            'room_name' => (string)$rm['room_name'],
                            'room_type' => (string)$rm['room_type'],
                            'capacity' => (int)$rm['capacity'],
                            'pin' => (49100 + $rIdx * 13) . '#',
                        ];
                    }

                    $hasCheckInPassed = !empty($resEligEntry['checkin_passed']);
                    $canModifyThis = !empty($dateChangeElig['allowed']) || !empty($cancelElig['allowed']);

                    $cardPayload = [
                        'reservation_id' => $resItem['reservation_id'],
                        'booking_reference' => $resItem['booking_reference'],
                        'check_in_date' => $resItem['check_in_date'],
                        'check_out_date' => $resItem['check_out_date'],
                        'check_in_label' => $checkInLabel,
                        'check_out_label' => $checkOutLabel,
                        'duration' => $durationNights,
                        'grand_total_label' => 'RM ' . number_format((float)$resItem['grand_total'], 2),
                        'can_modify' => $canModifyThis,
                        'date_change_eligibility' => $dateChangeElig,
                        'cancel_eligibility' => $cancelElig,
                    ];

                    $detailPayload = [
                        'reservation_id' => $resItem['reservation_id'],
                        'booking_reference' => $resItem['booking_reference'],
                        'title' => $modalTitle,
                        'reservation_status' => $resStatusNorm,
                        'status_label' => $resBadgeLabel,
                        'check_in_label' => $checkInLabel,
                        'check_out_label' => $checkOutLabel,
                        'duration_label' => $nightLabel,
                        'subtotal_label' => 'RM ' . number_format((float)$resItem['subtotal'], 2),
                        'taxes_label' => 'RM ' . number_format((float)$resItem['taxes'], 2),
                        'grand_total_label' => 'RM ' . number_format((float)$resItem['grand_total'], 2),
                        'is_pay_void' => $isPayVoid,
                        'payment_status' => $payStatusNormCard,
                        'payment_method' => (string)$resItem['payment_method'],
                        'rooms' => $roomsDetail,
                        'date_change_request' => $dcrDetail,
                        'can_modify' => $canModifyThis,
                        'has_checkin_passed' => $hasCheckInPassed,
                        'date_change_eligibility' => $dateChangeElig,
                        'cancel_eligibility' => $cancelElig,
                        'card_payload' => $cardPayload,
                    ];
                ?>
                <!-- Reservation Summary Card (<?= htmlspecialchars($resItem['booking_reference']) ?>) -->
                <article class="res-summary-card reservation-card-item<?= $resStatusNorm === 'CANCEL' ? ' is-cancelled' : '' ?>" data-res-index="<?= (int)$resIndex ?>"<?= $resIndex >= $resPerPage ? ' style="display: none;"' : '' ?>>
                    <div class="res-card-top">
                        <span class="res-card-ref"><?= htmlspecialchars($resItem['booking_reference']) ?></span>
                        <span class="res-card-status <?= $resStatusClass ?>">
                            <i class="fas <?= $resBadgeIcon ?>"></i> <?= $resShortLabel ?>
                        </span>
                    </div>

                    <div>
                        <h3 class="res-card-title"><?= htmlspecialchars($cardTitle) ?></h3>
                        <div class="res-card-rooms-pills">
                            <?php foreach (array_slice($resItem['rooms'], 0, 2) as $rmChip): ?>
                                <span class="res-card-room-chip">
                                    <i class="fas fa-bed"></i>
                                    <span><?= htmlspecialchars($rmChip['room_name']) ?></span>
                                </span>
                            <?php endforeach; ?>
                            <?php if (count($resItem['rooms']) > 2): ?>
                                <span class="res-card-room-chip">+<?= count($resItem['rooms']) - 2 ?> more</span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="res-card-details-strip">
                        <div class="res-card-dates-box">
                            <div class="res-card-dates-text">
                                <span class="res-card-dates-label">Stay Period</span>
                                <span class="res-card-dates-range">
                                    <span class="res-card-date-nowrap"><?= $checkInLabel ?></span>
                                    <span>&ndash;</span>
                                    <span class="res-card-date-nowrap"><?= $checkOutLabel ?></span>
                                </span>
                            </div>
                            <span class="res-card-nights-pill"><?= $nightLabel ?></span>
                        </div>

                        <div class="res-card-meta-row">
                            <?php if ($resStatusNorm === 'CANCEL'): ?>
                                <span class="res-card-pin-preview is-muted">
                                    <i class="fas fa-ban"></i>
                                    <span>Inventory Released</span>
                                </span>
                            <?php elseif (count($roomsDetail) === 1): ?>
                                <span class="res-card-pin-preview">
                                    <i class="fas fa-key"></i>
                                    <span>PIN: <strong><?= htmlspecialchars($roomsDetail[0]['pin']) ?></strong></span>
                                </span>
                            <?php else: ?>
                                <span class="res-card-pin-preview">
                                    <i class="fas fa-key"></i>
                                    <span><strong><?= count($roomsDetail) ?></strong> Smart PINs</span>
                                </span>
                            <?php endif; ?>

                            <div class="res-card-total-box">
                                <span class="res-card-total-val<?= $isPayVoid ? ' is-void' : '' ?>">RM <?= number_format((float)$resItem['grand_total'], 2) ?></span>
                                <span class="res-card-pay-method"><?= htmlspecialchars($resItem['payment_method']) ?></span>
                            </div>
                        </div>
                    </div>

                    <?php if ($resStatusNorm === 'CANCEL'):
                        if ($payStatusNormCard === 'VOID') {
                            $refundPillClass = 'is-approved';
                            $refundPillIcon = 'fa-circle-check';
                            $refundPillText = 'Cancelled · Refund Approved (VOID)';
                        } elseif ($payStatusNormCard === 'IN PROGRESS') {
                            $refundPillClass = 'is-pending';
                            $refundPillIcon = 'fa-hourglass-half';
                            $refundPillText = 'Cancelled · Refund Pending Admin Review';
                        } else {
                            $refundPillClass = 'is-rejected';
                            $refundPillIcon = 'fa-circle-xmark';
                            $refundPillText = 'Cancelled · Refund Rejected by Admin';
                        }
                    ?>
                        <div class="res-card-dcr-pill <?= $refundPillClass ?>">
                            <i class="fas <?= $refundPillIcon ?>"></i>
                            <span><?= htmlspecialchars($refundPillText) ?></span>
                        </div>
                    <?php elseif ($latestDcr): ?>
                        <div class="res-card-dcr-pill <?= $dcrCardClass ?>">
                            <i class="fas <?= $dcrCardIcon ?>"></i>
                            <span><?= htmlspecialchars($dcrCardText) ?></span>
                        </div>
                    <?php endif; ?>

                    <?php if ($resStatusNorm !== 'CANCEL' && $hasCheckInPassed): ?>
                        <div class="res-card-dcr-pill is-locked">
                            <i class="fas fa-lock"></i>
                            <span>Checked-in / Check-in passed &mdash; changes &amp; cancellation closed</span>
                        </div>
                    <?php endif; ?>

                    <div class="res-card-actions">
                        <button type="button" class="res-card-details-btn" onclick="openReservationDetailsModal(<?= htmlspecialchars(json_encode($detailPayload), ENT_QUOTES) ?>)">
                            <i class="fas fa-eye"></i> View Details
                        </button>
                        <div class="res-card-action-pair">
                            <?php if ($resStatusNorm === 'CANCEL'): ?>
                                <a href="/Mini_Project/Homestay/public/index.php?page=rooms" class="btn-secondary-custom res-card-action-link">
                                    <i class="fas fa-bed"></i> Book New Suite
                                </a>
                                <button type="button" class="btn-outline-danger-custom res-card-action-btn res-btn-checkin-locked" title="<?= htmlspecialchars($cancelElig['title'], ENT_QUOTES) ?>" onclick="showActionLockedAlert(<?= htmlspecialchars(json_encode($cancelElig), ENT_QUOTES) ?>)">
                                    <i class="fas fa-ban"></i> Cancel
                                </button>
                            <?php else: ?>
                                <?php if (!empty($dateChangeElig['allowed'])): ?>
                                    <button type="button" class="btn-secondary-custom res-card-action-btn" onclick="openDateChangeModal(<?= htmlspecialchars(json_encode($cardPayload), ENT_QUOTES) ?>)">
                                        <i class="fas fa-calendar-pen"></i> Change Dates
                                    </button>
                                <?php else: ?>
                                    <button type="button" class="btn-secondary-custom res-card-action-btn res-btn-checkin-locked" title="<?= htmlspecialchars($dateChangeElig['title'], ENT_QUOTES) ?>" onclick="showActionLockedAlert(<?= htmlspecialchars(json_encode($dateChangeElig), ENT_QUOTES) ?>)">
                                        <i class="fas fa-calendar-pen"></i> Change Dates
                                    </button>
                                <?php endif; ?>

                                <?php if (!empty($cancelElig['allowed'])): ?>
                                    <button type="button" class="btn-outline-danger-custom res-card-action-btn" onclick="openCancelBookingModal(<?= htmlspecialchars(json_encode($cardPayload), ENT_QUOTES) ?>)">
                                        <i class="fas fa-ban"></i> Cancel
                                    </button>
                                <?php else: ?>
                                    <button type="button" class="btn-outline-danger-custom res-card-action-btn res-btn-checkin-locked" title="<?= htmlspecialchars($cancelElig['title'], ENT_QUOTES) ?>" onclick="showActionLockedAlert(<?= htmlspecialchars(json_encode($cancelElig), ENT_QUOTES) ?>)">
                                        <i class="fas fa-ban"></i> Cancel
                                    </button>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>
                <?php endforeach; ?>
                    </div>

                <?php if ($totalResPages > 1): ?>
                    <div class="res-pagination-bar" id="res-pagination-bar" aria-label="Reservations pagination">
                        <span class="res-pagination-info" id="res-pagination-info">
                            Showing 1&ndash;<?= min($resPerPage, $totalReservations) ?> of <?= $totalReservations ?> &bull; Page 1 of <?= $totalResPages ?>
                        </span>
                        <div class="res-pagination-controls" id="res-pagination-controls"></div>
                    </div>
                <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="custom-card">
                    <div style="text-align: center; padding: 40px 20px;">
                        <i class="fas fa-bed" style="font-size: 2.5rem; color: #94a3b8; margin-bottom: 12px;"></i>
                        <h3 style="font-weight: 700; color: #0f172a; margin-bottom: 6px;">No Active Reservations</h3>
                        <p style="font-size: 0.88rem; color: #64748b; margin-bottom: 18px;">
                            You currently do not have any ongoing or upcoming reservation. Browse our available suites and book today!
                        </p>
                        <a href="/Mini_Project/Homestay/public/index.php?page=rooms" class="btn-primary-checkout" style="display: inline-flex; width: auto; padding: 10px 24px;">
                            Browse Available Suites
                        </a>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Payment Receipt Ledger -->
            <?php
                $payPerPage = 3;
                $totalPayments = count($paymentHistory);
                $totalPayPages = (int)ceil($totalPayments / $payPerPage);
            ?>
            <div class="custom-card" id="payment-ledger-section">
                <div class="res-list-header">
                    <div class="res-list-title-group">
                        <h2 class="res-list-title">
                            <i class="fas fa-receipt" style="color: #4f46e5;"></i>
                            Payment Receipt Ledger
                        </h2>
                        <?php if ($totalPayments > 0): ?>
                            <span class="res-count-badge"><?= $totalPayments ?></span>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="table-custom-responsive">
                    <table class="table-custom">
                        <thead>
                            <tr>
                                <th>Invoice / TXN #</th>
                                <th>Payment Method</th>
                                <th>Date Paid</th>
                                <th>Amount</th>
                                <th>Status</th>
                                <th style="text-align: right;">Receipt</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($paymentHistory)): ?>
                                <?php foreach ($paymentHistory as $payIndex => $pay): ?>
                                    <?php
                                        $payStatusNorm = strtoupper($pay['status'] ?? '');
                                        $payBadgeStyle = $payStatusNorm === 'PAID'
                                            ? 'background-color: #dcfce7; color: #166534;'
                                            : ($payStatusNorm === 'VOID' ? 'background-color: #fee2e2; color: #991b1b;' : 'background-color: #fef3c7; color: #92400e;');
                                    ?>
                                    <tr class="payment-row-item" data-pay-index="<?= (int)$payIndex ?>"<?= $payIndex >= $payPerPage ? ' style="display: none;"' : '' ?>>
                                        <td><strong>TXN-<?= htmlspecialchars($pay['payment_id']) ?></strong></td>
                                        <td><i class="fas fa-credit-card" style="color: #4f46e5;"></i> <?= htmlspecialchars($pay['payment_method']) ?></td>
                                        <td><?= date('d M Y, h:i A', strtotime($pay['payment_datetime'])) ?></td>
                                        <td style="font-weight: 700; color: #16a34a; white-space: nowrap;">RM <?= number_format($pay['grand_total'], 2) ?></td>
                                        <td>
                                            <span style="<?= $payBadgeStyle ?> display: inline-block; white-space: nowrap; font-size: 0.72rem; font-weight: 700; padding: 2px 8px; border-radius: 4px;">
                                                <?= htmlspecialchars($payStatusNorm) ?>
                                            </span>
                                        </td>
                                        <td style="text-align: center;">
                                            <?php if (in_array($payStatusNorm, ['PAID', 'VOID'], true)): ?>
                                                <a href="/Mini_Project/Homestay/public/receipt.php?payment_id=<?= urlencode((string)$pay['payment_id']) ?>" target="_blank" rel="noopener" class="btn-secondary-custom" style="display: inline-block; padding: 4px 8px; font-size: 0.75rem;" aria-label="<?= $payStatusNorm === 'VOID' ? 'View refund receipt' : 'View receipt' ?> for TXN-<?= htmlspecialchars($pay['payment_id'], ENT_QUOTES, 'UTF-8') ?>" title="<?= $payStatusNorm === 'VOID' ? 'View refund receipt' : 'View receipt' ?>">
                                                    <i class="fas fa-eye"></i>
                                                </a>
                                            <?php else: ?>
                                                <span style="color: #94a3b8;">—</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="6" style="text-align: center; color: #94a3b8; padding: 20px;">
                                        No payment records on file yet.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($totalPayPages > 1): ?>
                    <div class="res-pagination-bar" id="pay-pagination-bar" aria-label="Payment history pagination">
                        <span class="res-pagination-info" id="pay-pagination-info">
                            Page 1 of <?= $totalPayPages ?>
                        </span>
                        <div class="res-pagination-controls" id="pay-pagination-controls"></div>
                    </div>
                <?php endif; ?>
            </div>

        </div>

        <!-- Column Right: Maintenance Helpdesk & Defect Tracking -->
        <div class="resident-side-col">
            <?php
                $displayTickets = $tickets;
                $totalTicketsCount = count($displayTickets);
                $activeTicketsCount = count(array_filter($displayTickets, static function ($t) {
                    return strtoupper(trim((string)($t['status'] ?? 'PENDING'))) !== 'COMPLETED';
                }));
                $completedTicketsCount = $totalTicketsCount - $activeTicketsCount;
            ?>
            <div class="custom-card">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px; gap: 10px;">
                    <div>
                        <h2 class="card-title-section" style="margin-bottom: 2px;">
                            <span style="color: #d97706; display: inline-flex; align-items: center;"><?= SchemaHelper::renderMaintenanceIcon(22) ?></span>
                            Maintenance Helpdesk
                            <span class="res-count-badge"><?= $totalTicketsCount ?></span>
                        </h2>
                        <small style="color: #64748b; font-size: 0.78rem;">Report room defects &amp; track technician visits</small>
                    </div>
                    <?php if ($hasCheckedInStay): ?>
                        <button type="button" class="btn-primary-checkout" style="width: auto; padding: 6px 14px; font-size: 0.8rem; white-space: nowrap;" onclick="openModal('defectModal')">
                            <i class="fas fa-plus"></i> New Ticket
                        </button>
                    <?php else: ?>
                        <button type="button" class="btn-primary-checkout" style="width: auto; padding: 6px 14px; font-size: 0.8rem; white-space: nowrap; opacity: 0.55; cursor: not-allowed;" disabled title="Available only for checked-in guests between check-in and check-out dates">
                            <i class="fas fa-plus"></i> New Ticket
                        </button>
                    <?php endif; ?>
                </div>

                <?php if (!$hasCheckedInStay): ?>
                    <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 9px 12px; margin-bottom: 12px; font-size: 0.78rem; color: #64748b; display: flex; align-items: center; gap: 8px;">
                        <i class="fas fa-circle-info" style="color: #6366f1;"></i>
                        <span>Defect reporting is only available while checked in (between your check-in and check-out dates).</span>
                    </div>
                <?php endif; ?>

                <!-- Category Filter Tabs: All | Active | Completed -->
                <div class="ticket-tabs-bar" role="tablist" aria-label="Filter maintenance tickets">
                    <button type="button" class="ticket-tab-btn is-active" role="tab" aria-selected="true" onclick="filterResidentTickets('all', this)">
                        All
                    </button>
                    <button type="button" class="ticket-tab-btn" role="tab" aria-selected="false" onclick="filterResidentTickets('active', this)">
                        Active (<?= $activeTicketsCount ?>)
                    </button>
                    <button type="button" class="ticket-tab-btn" role="tab" aria-selected="false" onclick="filterResidentTickets('completed', this)">
                        Completed (<?= $completedTicketsCount ?>)
                    </button>
                </div>

                <!-- Ticket Feed -->
                <div id="ticketsList">
                    <?php if (!empty($displayTickets)): ?>
                        <?php foreach ($displayTickets as $ticket): ?>
                            <?php
                                $tTypeNorm = strtoupper($ticket['type'] ?? 'MEDIUM');
                                $tStatusNorm = strtoupper($ticket['status'] ?? 'PENDING');
                                $ticketCategory = $tStatusNorm === 'COMPLETED' ? 'completed' : 'active';
                                $badgeClass = 'priority-medium';
                                if (in_array($tTypeNorm, ['URGENT', 'HIGH'], true)) {
                                    $badgeClass = 'priority-urgent';
                                } elseif ($tTypeNorm === 'LOW' || $tStatusNorm === 'COMPLETED') {
                                    $badgeClass = 'priority-low';
                                }
                                $statusColor = $tStatusNorm === 'COMPLETED' ? '#16a34a' : ($tStatusNorm === 'IN PROGRESS' ? '#d97706' : '#64748b');
                            ?>
                            <div class="ticket-item" data-ticket-category="<?= $ticketCategory ?>">
                                <div class="ticket-header">
                                    <span class="<?= $badgeClass ?>"><?= htmlspecialchars($tTypeNorm) ?></span>
                                    <span style="font-size: 0.75rem; font-weight: 700; color: <?= $statusColor ?>;">
                                        <?= ucwords(strtolower($tStatusNorm)) ?>
                                    </span>
                                </div>
                                <div class="ticket-title"><?= htmlspecialchars($ticket['title']) ?></div>
                                <?php $ticketDescText = trim((string)($ticket['description'] ?? '')); ?>
                                <?php if ($ticketDescText !== ''): ?>
                                    <div class="ticket-desc"><?= nl2br(htmlspecialchars($ticketDescText)) ?></div>
                                <?php endif; ?>
                                <div class="ticket-footer">
                                    <span><i class="fas fa-clock"></i> Reported: <?= date('d M Y', strtotime($ticket['reported_date'])) ?></span>
                                    <span><strong>Room:</strong> <?= htmlspecialchars($ticket['room_name'] ?? 'Room ' . $ticket['room_id']) ?></span>
                                </div>
                                <?php if ($tStatusNorm === 'PENDING'): ?>
                                    <div class="ticket-actions-bar">
                                        <span class="ticket-pending-hint">#<?= htmlspecialchars($ticket['maintenance_id']) ?> &bull; Pending review</span>
                                        <?php if ((int)($ticket['can_cancel'] ?? 0) === 1): ?>
                                        <form method="POST" action="/Mini_Project/Homestay/public/resident.php" class="js-delete-ticket-form"
                                              data-ticket-id="<?= htmlspecialchars($ticket['maintenance_id'], ENT_QUOTES) ?>"
                                              data-ticket-title="<?= htmlspecialchars($ticket['title'], ENT_QUOTES) ?>">
                                            <input type="hidden" name="action" value="delete_defect">
                                            <input type="hidden" name="maintenance_id" value="<?= htmlspecialchars($ticket['maintenance_id'], ENT_QUOTES) ?>">
                                            <button type="submit" class="btn-outline-danger-custom ticket-delete-btn">
                                                <i class="fas fa-trash-can"></i> Delete
                                            </button>
                                        </form>
                                        <?php else: ?>
                                            <span class="ticket-cancel-locked-hint">Cancellation closes on the check-out date</span>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                        <div id="ticketFilterEmpty" class="ticket-empty-filter" style="display: none;"></div>
                    <?php else: ?>
                        <div id="ticketFilterEmpty" class="ticket-empty-filter">
                            No maintenance tickets submitted yet.
                        </div>
                    <?php endif; ?>
                </div>

            </div>
        </div>

    </div>
</main>

<!-- Reservation Details Modal -->
<div class="modal-overlay" id="reservationDetailsModal" style="display: none;">
    <div class="modal-dialog-custom res-details-modal-dialog">
        <div class="modal-header-custom">
            <h3 class="modal-title-custom"><i class="fas fa-calendar-check"></i> Reservation Details</h3>
            <button type="button" class="modal-close-btn" onclick="closeModal('reservationDetailsModal')" aria-label="Close reservation details">&times;</button>
        </div>
        <div class="modal-body-custom res-details-modal-body">
            <div class="res-details-top-block">
                <div>
                    <span id="detail_modal_ref" style="background-color: #e0e7ff; color: #4338ca; font-size: 0.75rem; font-weight: 700; padding: 4px 12px; border-radius: 9999px; display: inline-block; margin-bottom: 8px;"></span>
                    <h2 id="detail_modal_title" style="font-size: 1.25rem; font-weight: 800; color: #0f172a; margin-bottom: 4px;"></h2>
                    <div id="detail_modal_dates" style="font-size: 0.84rem; color: #64748b;"></div>
                </div>
                <span id="detail_modal_status_badge" class="status-badge-confirmed"></span>
            </div>

            <div id="detail_modal_dcr_banner" style="display: none; border-radius: 10px; padding: 12px 14px; font-size: 0.84rem; margin-bottom: 16px;"></div>

            <div id="detail_modal_rooms_grid" class="resident-allocations-grid"></div>

            <div id="detail_modal_notice_banner" style="border-radius: 10px; padding: 11px 14px; font-size: 0.83rem; margin-bottom: 16px;"></div>

            <div class="res-details-ledger-grid">
                <div>
                    <span style="color: #64748b; display: block; font-size: 0.75rem;">Accommodation Subtotal</span>
                    <strong id="detail_modal_subtotal" style="color: #0f172a;"></strong>
                </div>
                <div>
                    <span style="color: #64748b; display: block; font-size: 0.75rem;">Service Tax (6% SST)</span>
                    <strong id="detail_modal_taxes" style="color: #0f172a;"></strong>
                </div>
                <div>
                    <span id="detail_modal_total_label" style="color: #64748b; display: block; font-size: 0.75rem;">Grand Total Cleared</span>
                    <strong id="detail_modal_total" style="font-size: 0.95rem;"></strong>
                </div>
                <div>
                    <span style="color: #64748b; display: block; font-size: 0.75rem;">Payment Method</span>
                    <strong id="detail_modal_payment_method" style="color: #4f46e5;"></strong>
                </div>
            </div>

            <div class="res-details-modal-footer">
                <button type="button" class="btn-secondary-custom" style="padding: 7px 14px; font-size: 0.82rem;" onclick="closeModal('reservationDetailsModal')">Close</button>
                <div id="detail_modal_actions" style="display: flex; gap: 8px; flex-wrap: wrap;"></div>
            </div>
        </div>
    </div>
</div>

<!-- Date Change Request Modal -->
<div class="modal-overlay" id="dateChangeModal" style="display: none;">
    <div class="modal-dialog-custom">
        <div class="modal-header-custom">
            <h3 class="modal-title-custom"><i class="fas fa-calendar-pen"></i> Request Date Change</h3>
            <button type="button" class="modal-close-btn" onclick="closeModal('dateChangeModal')">&times;</button>
        </div>
        <div class="modal-body-custom">
            <?php if ($anyCanDateChange && $modalDefaultDateChangeRes):
                $defaultNewCheckIn = date('Y-m-d', strtotime('+7 days'));
                $defaultNewNights = max(1, (int)$modalDefaultDateChangeRes['duration']);
                $defaultNewCheckOut = date('Y-m-d', strtotime($defaultNewCheckIn . " +{$defaultNewNights} days"));
            ?>
                <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 12px; font-size: 0.85rem; margin-bottom: 16px;">
                    <div style="display: flex; justify-content: space-between; margin-bottom: 4px;">
                        <span style="color: #64748b;">Current Check-In:</span>
                        <strong id="dcr_modal_current_checkin" style="color: #0f172a;"><?= date('d M Y', strtotime($modalDefaultDateChangeRes['check_in_date'])) ?></strong>
                    </div>
                    <div style="display: flex; justify-content: space-between; margin-bottom: 4px;">
                        <span style="color: #64748b;">Current Duration:</span>
                        <strong id="dcr_modal_current_duration" style="color: #0f172a;"><?= (int)$modalDefaultDateChangeRes['duration'] ?> Nights (Ends <?= date('d M Y', strtotime($modalDefaultDateChangeRes['check_out_date'])) ?>)</strong>
                    </div>
                    <div style="display: flex; justify-content: space-between;">
                        <span style="color: #64748b;">Booking Reference:</span>
                        <strong id="dcr_modal_booking_ref" style="color: #4f46e5;"><?= htmlspecialchars($modalDefaultDateChangeRes['booking_reference']) ?></strong>
                    </div>
                </div>

                <div id="dcr_retry_notice" style="display: none; background-color: #fef2f2; border: 1px solid #fecaca; border-radius: 8px; padding: 10px 12px; font-size: 0.8rem; color: #991b1b; margin-bottom: 14px;"></div>

                <form method="POST" action="/Mini_Project/Homestay/public/resident.php">
                    <input type="hidden" name="action" value="request_date_change">
                    <input type="hidden" name="reservation_id" id="dcr_modal_reservation_id" value="<?= htmlspecialchars($modalDefaultDateChangeRes['reservation_id']) ?>">

                    <div class="form-row-2 dcr-date-fields">
                        <div class="form-group-custom">
                            <label class="form-label-custom" for="dcr_new_checkin">New Proposed Check-In Date</label>
                            <input type="date" name="new_checkin_date" id="dcr_new_checkin" class="form-control-custom" value="<?= htmlspecialchars($defaultNewCheckIn) ?>" min="<?= date('Y-m-d') ?>" onchange="syncDateChangeCheckout()" oninput="syncDateChangeCheckout()" required>
                        </div>

                        <div class="form-group-custom">
                            <label class="form-label-custom" for="dcr_new_checkout">New Proposed Check-Out Date <small style="font-weight: 500; color: #64748b;">(Auto-calculated)</small></label>
                            <input type="date" name="new_checkout_date" id="dcr_new_checkout" class="form-control-custom" value="<?= htmlspecialchars($defaultNewCheckOut) ?>" min="<?= htmlspecialchars($defaultNewCheckOut) ?>" max="<?= htmlspecialchars($defaultNewCheckOut) ?>" readonly tabindex="-1" style="background: #f1f5f9; color: #334155; cursor: not-allowed;" required>
                        </div>
                    </div>

                    <div style="display: flex; justify-content: space-between; align-items: center; background: #f1f5f9; border: 1px solid #e2e8f0; border-radius: 8px; padding: 8px 12px; font-size: 0.82rem; color: #475569; margin-bottom: 14px;">
                        <span><i class="fas fa-moon" style="color: #4f46e5; margin-right: 4px;"></i> Fixed Stay Duration:</span>
                        <strong id="dcr_calculated_nights_badge" style="color: #0f172a;"><?= $defaultNewNights ?> Night<?= $defaultNewNights > 1 ? 's' : '' ?> (Fixed to Original Booking)</strong>
                    </div>
                    <small style="display: block; color: #64748b; font-size: 0.75rem; margin-top: -8px; margin-bottom: 14px;">Date changes preserve your original stay duration. Subject to room availability on the requested dates.</small>

                    <div class="form-group-custom">
                        <label class="form-label-custom">Reason for Rescheduling</label>
                        <textarea name="date_change_reason" class="form-control-custom" rows="3" placeholder="e.g. Flight delay, university orientation shifted..." required></textarea>
                    </div>

                    <div style="background-color: #fef3c7; border: 1px solid #fde68a; border-radius: 8px; padding: 10px 12px; font-size: 0.8rem; color: #92400e; margin-bottom: 16px;">
                        <i class="fas fa-info-circle"></i> <strong>Workflow Notice:</strong> Your date change request is submitted for Admin approval. Your existing check-in and check-out dates remain active while under review.
                    </div>

                    <div style="display: flex; gap: 10px;">
                        <button type="button" class="btn-secondary-custom" style="flex: 1; justify-content: center;" onclick="closeModal('dateChangeModal')">Cancel</button>
                        <button type="submit" class="btn-primary-checkout" style="flex: 1; padding: 10px 16px;">
                            <i class="fas fa-paper-plane"></i> Submit Request
                        </button>
                    </div>
                </form>
            <?php else: ?>
                <p style="text-align: center; color: #64748b;"><?= $activeIsCancelled ? ($activeReservation ? 'Cancelled reservations cannot be rescheduled.' : 'No active reservation to reschedule.') : 'Date change is not allowed once the check-in date has arrived or passed.' ?></p>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Cancel Reservation Confirmation Modal -->
<div class="modal-overlay" id="cancelBookingModal" style="display: none;">
    <div class="modal-dialog-custom">
        <div class="modal-header-custom" style="background-color: #dc2626;">
            <h3 class="modal-title-custom"><i class="fas fa-ban"></i> Cancel Reservation</h3>
            <button type="button" class="modal-close-btn" onclick="closeModal('cancelBookingModal')">&times;</button>
        </div>
        <div class="modal-body-custom">
            <?php if ($anyCanCancel && $modalDefaultCancelRes): ?>
                <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 12px; font-size: 0.85rem; margin-bottom: 16px;">
                    <div style="display: flex; justify-content: space-between; margin-bottom: 4px;">
                        <span style="color: #64748b;">Booking Reference:</span>
                        <strong id="cancel_modal_booking_ref" style="color: #4f46e5;"><?= htmlspecialchars($modalDefaultCancelRes['booking_reference']) ?></strong>
                    </div>
                    <div style="display: flex; justify-content: space-between; margin-bottom: 4px;">
                        <span style="color: #64748b;">Stay Dates:</span>
                        <strong id="cancel_modal_stay_dates" style="color: #0f172a;"><?= date('d M Y', strtotime($modalDefaultCancelRes['check_in_date'])) ?> &ndash; <?= date('d M Y', strtotime($modalDefaultCancelRes['check_out_date'])) ?> (<?= (int)$modalDefaultCancelRes['duration'] ?> Nights)</strong>
                    </div>
                    <div style="display: flex; justify-content: space-between;">
                        <span style="color: #64748b;">Amount Paid:</span>
                        <strong id="cancel_modal_amount" style="color: #0f172a;">RM <?= number_format($modalDefaultCancelRes['grand_total'], 2) ?></strong>
                    </div>
                </div>

                <div style="background-color: #fef2f2; border: 1px solid #fecaca; border-radius: 8px; padding: 12px 14px; font-size: 0.82rem; color: #991b1b; margin-bottom: 18px;">
                    <i class="fas fa-triangle-exclamation"></i> <strong>Are you sure?</strong> Cancelling this reservation will release your reserved room(s), send any paid transaction for admin refund review, and withdraw pending date-change requests. This action cannot be undone.
                </div>

                <form method="POST" action="/Mini_Project/Homestay/public/resident.php">
                    <input type="hidden" name="action" value="cancel_reservation">
                    <input type="hidden" name="reservation_id" id="cancel_modal_reservation_id" value="<?= htmlspecialchars($modalDefaultCancelRes['reservation_id']) ?>">

                    <div style="display: flex; gap: 10px;">
                        <button type="button" class="btn-secondary-custom" style="flex: 1; justify-content: center;" onclick="closeModal('cancelBookingModal')">Keep Booking</button>
                        <button type="submit" class="btn-primary-checkout" style="flex: 1; padding: 10px 16px; background-color: #dc2626;">
                            <i class="fas fa-ban"></i> Confirm Cancellation
                        </button>
                    </div>
                </form>
            <?php else: ?>
                <p style="text-align: center; color: #64748b;"><?= $activeIsCancelled ? 'No active reservation available to cancel.' : 'Cancellation is not allowed once the check-in date has arrived or passed.' ?></p>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Defect Reporting Modal -->
<div class="modal-overlay" id="defectModal" style="display: none;">
    <div class="modal-dialog-custom">
        <div class="modal-header-custom" style="background-color: #0f172a;">
            <h3 class="modal-title-custom"><span style="color: #f59e0b; display: inline-flex; align-items: center;"><?= SchemaHelper::renderMaintenanceIcon(22) ?></span> Report Defect / Maintenance</h3>
            <button type="button" class="modal-close-btn" onclick="closeModal('defectModal')">&times;</button>
        </div>
        <div class="modal-body-custom">
            <?php if ($hasCheckedInStay): ?>
            <form method="POST" action="/Mini_Project/Homestay/public/resident.php">
                <input type="hidden" name="action" value="report_defect">

                <div class="form-group-custom">
                    <label class="form-label-custom">Affected Room</label>
                    <select name="room_id" class="form-select-custom" required>
                        <?php foreach ($defectRooms as $rm): ?>
                            <option value="<?= htmlspecialchars($rm['room_id']) ?>">
                                <?= htmlspecialchars($rm['room_name']) ?> (ID: <?= htmlspecialchars($rm['room_id']) ?> &bull; <?= date('d M', strtotime($rm['check_in_date'])) ?>–<?= date('d M Y', strtotime($rm['check_out_date'])) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (count($defectRooms) > 1): ?>
                        <small style="display: block; margin-top: 4px; font-size: 0.74rem; color: #64748b;">
                            Select the room from your active family/group booking.
                        </small>
                    <?php endif; ?>
                </div>

                <div class="form-row-2">
                    <div class="form-group-custom">
                        <label class="form-label-custom">Category</label>
                        <select name="ticket_category" class="form-select-custom" required>
                            <option value="HVAC">Air Conditioning</option>
                            <option value="Plumbing">Plumbing & Water</option>
                            <option value="Electrical">Electrical & Lights</option>
                            <option value="Furniture">Furniture & Lock</option>
                            <option value="General">General Facility</option>
                        </select>
                    </div>
                    <div class="form-group-custom">
                        <label class="form-label-custom">Priority</label>
                        <select name="ticket_priority" class="form-select-custom">
                            <option value="Low">Low</option>
                            <option value="Medium" selected>Medium</option>
                            <option value="High">High</option>
                            <option value="Urgent">Urgent</option>
                        </select>
                    </div>
                </div>

                <div class="form-group-custom">
                    <label class="form-label-custom">Issue Title <span style="color: #ef4444;">*</span></label>
                    <input type="text" name="ticket_title" class="form-control-custom" required>
                </div>

                <div class="form-group-custom">
                    <label class="form-label-custom">Description of Problem <small style="font-weight: 500; color: #64748b;">(Optional)</small></label>
                    <textarea name="ticket_desc" class="form-control-custom" rows="3"></textarea>
                </div>

                <div style="display: flex; gap: 10px; margin-top: 20px;">
                    <button type="button" class="btn-secondary-custom" style="flex: 1; justify-content: center;" onclick="closeModal('defectModal')">Cancel</button>
                    <button type="submit" class="btn-primary-checkout" style="flex: 1; padding: 10px 16px;">
                        <i class="fas fa-paper-plane"></i> Submit Ticket
                    </button>
                </div>
            </form>
            <?php else: ?>
                <div style="text-align: center; padding: 14px 8px;">
                    <p style="margin: 0 0 14px; font-size: 0.88rem; color: #475569; line-height: 1.5;">
                        Only checked-in guests (between check-in and check-out dates) can report maintenance issues for their booked rooms.
                    </p>
                    <button type="button" class="btn-secondary-custom" onclick="closeModal('defectModal')">Close</button>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Maintenance Ticket Success Pop-up Modal -->
<div class="modal-overlay" id="ticketSuccessModal" style="display: <?= $ticketSuccessPopup ? 'flex' : 'none' ?>;">
    <div class="modal-dialog-custom" style="max-width: 440px; text-align: center;">
        <div class="modal-body-custom" style="padding: 36px 26px 28px;">
            <div style="width: 68px; height: 68px; margin: 0 auto 16px; border-radius: 50%; border: 4px solid #dcfce7; background: #ffffff; display: flex; align-items: center; justify-content: center;">
                <svg viewBox="0 0 24 24" width="32" height="32" fill="none" stroke="#22c55e" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <polyline points="20 6 9 17 4 12"></polyline>
                </svg>
            </div>
            <h3 style="margin: 0 0 8px; font-size: 1.35rem; font-weight: 800; color: #0f172a;">Ticket Submitted!</h3>
            <?php if ($ticketSuccessPopup): ?>
                <div style="display: inline-flex; align-items: center; gap: 8px; margin-bottom: 12px;">
                    <span style="background: #e0e7ff; color: #4338ca; font-size: 0.76rem; font-weight: 800; padding: 4px 10px; border-radius: 9999px;">
                        Ticket #<?= htmlspecialchars($ticketSuccessPopup['maintenance_id']) ?>
                    </span>
                    <span style="background: #f1f5f9; color: #334155; font-size: 0.76rem; font-weight: 700; padding: 4px 10px; border-radius: 9999px;">
                        <?= htmlspecialchars($ticketSuccessPopup['priority']) ?>
                    </span>
                </div>
                <p style="margin: 0 0 22px; font-size: 0.9rem; color: #475569; line-height: 1.55;">
                    Your maintenance report for <strong><?= htmlspecialchars($ticketSuccessPopup['title']) ?></strong> has been received. Our on-duty technician will attend to it shortly.
                </p>
            <?php endif; ?>
            <button type="button" class="btn-primary-checkout" style="width: 100%; padding: 11px 18px;" onclick="closeModal('ticketSuccessModal')">
                <i class="fas fa-check"></i> OK, Got It
            </button>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.26.26"></script>
<script>
function showResidentAlert(options) {
    if (window.Swal) {
        return Swal.fire(options);
    }
    if (options && options.showCancelButton) {
        return Promise.resolve({
            isConfirmed: window.confirm(`${(options && options.title) || 'Confirm'}\n${(options && options.text) || ''}`)
        });
    }
    window.alert(`${(options && options.title) || 'Notice'}\n${(options && options.text) || ''}`);
    return Promise.resolve({ isConfirmed: true });
}

function showActionLockedAlert(lockInfo) {
    if (!lockInfo) return Promise.resolve({ isConfirmed: false });
    return showResidentAlert({
        icon: lockInfo.icon || 'warning',
        title: lockInfo.title || 'Action Not Allowed',
        text: lockInfo.message || lockInfo.text || 'This action is no longer permitted for this booking.',
        confirmButtonText: 'OK',
        confirmButtonColor: '#4f46e5'
    });
}

function showCheckInLockedAlert(actionType, bookingRef = '', checkInLabel = '') {
    const isDateChange = actionType === 'date_change';
    const refSuffix = bookingRef ? ` for ${bookingRef}` : '';
    const dateNote = checkInLabel ? ` (Check-in: ${checkInLabel})` : '';
    return showActionLockedAlert({
        icon: 'warning',
        title: isDateChange ? 'Date Change Not Allowed' : 'Cancellation Not Allowed',
        message: isDateChange
            ? `You cannot request a date change${refSuffix} because the check-in date${dateNote} has already arrived or passed.`
            : `You cannot cancel this booking${refSuffix} because the check-in date${dateNote} has already arrived or passed.`
    });
}

const residentActionPopup = <?= json_encode($actionAlertPopup, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
if (residentActionPopup && residentActionPopup.message) {
    const popupIcon = ['success', 'info', 'warning', 'error'].includes(residentActionPopup.type)
        ? residentActionPopup.type
        : 'info';
    const popupColorMap = {
        success: '#16a34a',
        info: '#4f46e5',
        warning: '#d97706',
        error: '#dc2626'
    };
    showResidentAlert({
        icon: popupIcon,
        title: residentActionPopup.title || 'Request Update',
        text: residentActionPopup.message,
        confirmButtonText: 'OK',
        confirmButtonColor: popupColorMap[popupIcon] || '#4f46e5'
    });
}

document.querySelectorAll('.js-delete-ticket-form').forEach(form => {
    form.addEventListener('submit', async event => {
        if (form.dataset.confirmed === '1') {
            return;
        }
        event.preventDefault();
        const ticketId = form.dataset.ticketId || '';
        const ticketTitle = form.dataset.ticketTitle || 'this ticket';

        const confirmResult = await showResidentAlert({
            icon: 'warning',
            title: 'Delete Maintenance Ticket?',
            text: `Delete pending ticket #${ticketId} ("${ticketTitle}")? This action cannot be undone.`,
            showCancelButton: true,
            confirmButtonText: 'Yes, Delete',
            cancelButtonText: 'Cancel',
            confirmButtonColor: '#dc2626',
            cancelButtonColor: '#64748b',
            reverseButtons: true
        });

        if (!confirmResult || !confirmResult.isConfirmed) {
            return;
        }

        form.dataset.confirmed = '1';
        const btn = form.querySelector('button[type="submit"]');
        if (btn) btn.disabled = true;
        form.submit();
    });
});

function formatLocalYmdDate(dateObj) {
    const y = dateObj.getFullYear();
    const m = String(dateObj.getMonth() + 1).padStart(2, '0');
    const d = String(dateObj.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
}

function parseYmdDate(str) {
    const parts = String(str || '').split('-');
    if (parts.length !== 3) return null;
    const d = new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]));
    return isNaN(d.getTime()) ? null : d;
}

let activeDateChangeDuration = <?= (int)($modalDefaultDateChangeRes ? max(1, (int)$modalDefaultDateChangeRes['duration']) : 1) ?>;

function syncDateChangeCheckout() {
    const cinEl = document.getElementById('dcr_new_checkin');
    const coutEl = document.getElementById('dcr_new_checkout');
    const badgeEl = document.getElementById('dcr_calculated_nights_badge');
    if (!cinEl || !coutEl) return;

    const nights = Math.max(1, Number(activeDateChangeDuration || 1));
    const nightLabel = `${nights} Night${nights > 1 ? 's' : ''}`;
    const d1 = parseYmdDate(cinEl.value);
    if (!d1) {
        coutEl.value = '';
        if (badgeEl) {
            badgeEl.textContent = `${nightLabel} (Fixed to Original Booking)`;
            badgeEl.style.color = '#0f172a';
        }
        return;
    }

    const targetCout = new Date(d1);
    targetCout.setDate(targetCout.getDate() + nights);
    const targetCoutStr = formatLocalYmdDate(targetCout);
    coutEl.min = targetCoutStr;
    coutEl.max = targetCoutStr;
    coutEl.value = targetCoutStr;
    coutEl.setCustomValidity('');

    if (badgeEl) {
        badgeEl.textContent = `${nightLabel} (Fixed to Original Booking)`;
        badgeEl.style.color = '#0f172a';
    }
}

const defaultActiveResData = <?= json_encode($activeReservation ? [
    'reservation_id' => $activeReservation['reservation_id'],
    'booking_reference' => $activeReservation['booking_reference'],
    'check_in_date' => $activeReservation['check_in_date'],
    'check_out_date' => $activeReservation['check_out_date'],
    'check_in_label' => date('d M Y', strtotime($activeReservation['check_in_date'])),
    'check_out_label' => date('d M Y', strtotime($activeReservation['check_out_date'])),
    'duration' => (int)$activeReservation['duration'],
    'grand_total_label' => 'RM ' . number_format((float)$activeReservation['grand_total'], 2),
    'can_modify' => $anyCanDateChange || $anyCanCancel,
    'date_change_eligibility' => $resEligibilityMap[(string)$activeReservation['reservation_id']]['date_change'] ?? null,
    'cancel_eligibility' => $resEligibilityMap[(string)$activeReservation['reservation_id']]['cancel'] ?? null,
] : null) ?>;

function openReservationDetailsModal(detailData) {
    if (!detailData) return;

    const refEl = document.getElementById('detail_modal_ref');
    const titleEl = document.getElementById('detail_modal_title');
    const datesEl = document.getElementById('detail_modal_dates');
    const statusEl = document.getElementById('detail_modal_status_badge');
    const dcrEl = document.getElementById('detail_modal_dcr_banner');
    const roomsEl = document.getElementById('detail_modal_rooms_grid');
    const noticeEl = document.getElementById('detail_modal_notice_banner');
    const subtotalEl = document.getElementById('detail_modal_subtotal');
    const taxesEl = document.getElementById('detail_modal_taxes');
    const totalLabelEl = document.getElementById('detail_modal_total_label');
    const totalEl = document.getElementById('detail_modal_total');
    const payMethodEl = document.getElementById('detail_modal_payment_method');
    const actionsEl = document.getElementById('detail_modal_actions');

    if (refEl) refEl.textContent = 'Booking Reference: ' + (detailData.booking_reference || '');
    if (titleEl) titleEl.textContent = detailData.title || 'Homestay Reservation';

    if (datesEl) {
        datesEl.replaceChildren();
        const addDatePart = (prefix, boldText) => {
            datesEl.append(document.createTextNode(prefix));
            const strong = document.createElement('strong');
            strong.style.color = '#0f172a';
            strong.textContent = boldText;
            datesEl.append(strong);
        };
        addDatePart('Check-In: ', detailData.check_in_label || '');
        addDatePart(' • Duration: ', detailData.duration_label || '');
        addDatePart(' • Check-Out: ', detailData.check_out_label || '');
    }

    const resStatus = String(detailData.reservation_status || 'CONFIRM').toUpperCase();
    if (statusEl) {
        statusEl.className = resStatus === 'CONFIRM' ? 'status-badge-confirmed' : 'status-badge-pending';
        statusEl.style.cssText = resStatus === 'CANCEL'
            ? 'background-color: #fee2e2; color: #991b1b; border-color: #fecaca;'
            : '';
        statusEl.replaceChildren();
        const icon = document.createElement('i');
        icon.className = 'fas ' + (resStatus === 'PENDING' ? 'fa-clock' : (resStatus === 'CANCEL' ? 'fa-ban' : 'fa-circle-check'));
        statusEl.append(icon, document.createTextNode(' ' + (detailData.status_label || 'Confirmed (Paid)')));
    }

    if (dcrEl) {
        const dcr = detailData.date_change_request;
        if (dcr) {
            const dcrStatus = String(dcr.status || 'PENDING').toUpperCase();
            if (dcrStatus === 'PENDING') {
                dcrEl.style.backgroundColor = '#fffbeb';
                dcrEl.style.border = '1px solid #fde68a';
                dcrEl.style.color = '#92400e';
            } else if (dcrStatus === 'APPROVED') {
                dcrEl.style.backgroundColor = '#f0fdf4';
                dcrEl.style.border = '1px solid #bbf7d0';
                dcrEl.style.color = '#166534';
            } else {
                dcrEl.style.backgroundColor = '#fef2f2';
                dcrEl.style.border = '1px solid #fecaca';
                dcrEl.style.color = '#991b1b';
            }

            dcrEl.replaceChildren();
            const headRow = document.createElement('div');
            headRow.style.cssText = 'font-weight: 700; display: flex; align-items: center; gap: 8px; margin-bottom: 4px;';
            const dcrIcon = document.createElement('i');
            dcrIcon.className = 'fas ' + (dcrStatus === 'PENDING' ? 'fa-hourglass-half' : (dcrStatus === 'APPROVED' ? 'fa-circle-check' : 'fa-circle-xmark'));
            const dcrTitleSpan = document.createElement('span');
            dcrTitleSpan.textContent = dcr.title || '';
            headRow.append(dcrIcon, dcrTitleSpan);

            const reqDatesDiv = document.createElement('div');
            reqDatesDiv.style.marginBottom = '4px';
            reqDatesDiv.append(document.createTextNode('Requested Dates: '));
            const reqDatesStrong = document.createElement('strong');
            reqDatesStrong.textContent = dcr.requested_range || '';
            reqDatesDiv.append(reqDatesStrong);

            const reasonDiv = document.createElement('div');
            reasonDiv.style.cssText = 'font-size: 0.8rem; opacity: 0.92;';
            const reasonStrong = document.createElement('strong');
            reasonStrong.textContent = 'Reason:';
            reasonDiv.append(reasonStrong, document.createTextNode(' “' + (dcr.reason || '') + '” • ' + (dcr.note || '')));

            dcrEl.append(headRow, reqDatesDiv, reasonDiv);
            dcrEl.style.display = 'block';
        } else {
            dcrEl.style.display = 'none';
            dcrEl.replaceChildren();
        }
    }

    if (roomsEl) {
        roomsEl.replaceChildren();
        const rooms = Array.isArray(detailData.rooms) ? detailData.rooms : [];
        rooms.forEach(room => {
            const box = document.createElement('div');
            box.className = 'allocation-box';

            const header = document.createElement('div');
            header.className = 'allocation-header';
            const rTitle = document.createElement('span');
            rTitle.className = 'allocation-room-title';
            rTitle.textContent = room.room_name || '';
            const rBadge = document.createElement('span');
            rBadge.className = 'allocation-room-badge';
            rBadge.textContent = room.room_type || '';
            header.append(rTitle, rBadge);

            const capDiv = document.createElement('div');
            capDiv.style.cssText = 'font-size: 0.78rem; color: #64748b; margin-bottom: 8px;';
            capDiv.textContent = `Capacity: Up to ${room.capacity || 1} Guests • En-suite Bath`;

            const pinDiv = document.createElement('div');
            pinDiv.style.cssText = 'font-size: 0.85rem; color: #1e293b; background: #ffffff; padding: 6px 10px; border-radius: 6px; border: 1px solid #e2e8f0;';
            const keyIcon = document.createElement('i');
            keyIcon.className = 'fas fa-key';
            keyIcon.style.color = '#eab308';
            const pinStrong = document.createElement('strong');
            pinStrong.textContent = room.pin || '';
            pinDiv.append(keyIcon, document.createTextNode(' Smart Lock PIN: '), pinStrong);

            box.append(header, capDiv, pinDiv);
            roomsEl.append(box);
        });
    }

    if (noticeEl) {
        noticeEl.replaceChildren();
        if (resStatus === 'CANCEL') {
            const payStNorm = String(detailData.payment_status || '').toUpperCase();
            noticeEl.style.cssText = 'background-color: #fef2f2; border: 1px solid #fecaca; color: #991b1b; border-radius: 10px; padding: 12px 14px; font-size: 0.84rem; margin-bottom: 16px;';
            const nHead = document.createElement('div');
            nHead.style.cssText = 'font-weight: 700; display: flex; align-items: center; gap: 8px; margin-bottom: 2px;';
            const nIcon = document.createElement('i');
            nIcon.className = 'fas fa-ban';
            const nTitle = document.createElement('span');
            nTitle.textContent = payStNorm === 'VOID'
                ? 'Reservation Cancelled · Refund Approved (VOID)'
                : (payStNorm === 'IN PROGRESS'
                    ? 'Reservation Cancelled · Refund Pending Review'
                    : 'Reservation Cancelled · Refund Rejected by Admin');
            nHead.append(nIcon, nTitle);

            const nDesc = document.createElement('div');
            nDesc.style.cssText = 'font-size: 0.8rem; opacity: 0.92;';
            nDesc.textContent = payStNorm === 'VOID'
                ? 'This booking has been cancelled and its refund has been approved by Admin. Re-cancellation is not permitted.'
                : (payStNorm === 'IN PROGRESS'
                    ? 'This booking has been cancelled and your paid transaction is awaiting Admin refund review. Re-cancellation is not permitted.'
                    : 'This booking has been cancelled and its refund request was rejected by Admin. Re-cancellation is not permitted.');
            noticeEl.append(nHead, nDesc);
        } else {
            noticeEl.style.cssText = 'background-color: #fffbeb; border: 1px solid #fde68a; border-radius: 10px; padding: 10px 14px; font-size: 0.83rem; color: #92400e; margin-bottom: 16px; display: flex; align-items: center; gap: 10px;';
            const kIcon = document.createElement('i');
            kIcon.className = 'fas fa-key';
            kIcon.style.color = '#d97706';
            const kSpan = document.createElement('span');
            const kLabel = document.createElement('strong');
            kLabel.textContent = 'Key Return Reminder:';
            const kTime = document.createElement('strong');
            kTime.textContent = '1:00 PM';
            const kDate = document.createElement('strong');
            kDate.textContent = detailData.check_out_label || '';
            kSpan.append(kLabel, document.createTextNode(' Please remember to return your room key by '), kTime, document.createTextNode(' on your check-out date ('), kDate, document.createTextNode(').'));
            noticeEl.append(kIcon, kSpan);
            if (detailData.can_modify === false) {
                noticeEl.style.flexDirection = 'column';
                noticeEl.style.alignItems = 'flex-start';
                noticeEl.style.gap = '6px';
                const topRow = document.createElement('div');
                topRow.style.cssText = 'display: flex; align-items: center; gap: 10px;';
                topRow.append(kIcon, kSpan);
                const lockRow = document.createElement('div');
                lockRow.style.cssText = 'display: flex; align-items: center; gap: 8px; font-size: 0.78rem; color: #475569; padding-top: 6px; border-top: 1px dashed #fcd34d; width: 100%;';
                const lockIcon = document.createElement('i');
                lockIcon.className = 'fas fa-lock';
                lockIcon.style.color = '#64748b';
                const lockText = document.createElement('span');
                lockText.textContent = 'Date changes and cancellations are closed once the check-in date has arrived or passed.';
                lockRow.append(lockIcon, lockText);
                noticeEl.replaceChildren(topRow, lockRow);
            }
        }
    }

    if (subtotalEl) subtotalEl.textContent = detailData.subtotal_label || 'RM 0.00';
    if (taxesEl) taxesEl.textContent = detailData.taxes_label || 'RM 0.00';
    if (totalLabelEl) totalLabelEl.textContent = detailData.is_pay_void ? 'Grand Total (Voided)' : 'Grand Total Cleared';
    if (totalEl) {
        totalEl.textContent = detailData.grand_total_label || 'RM 0.00';
        totalEl.style.color = detailData.is_pay_void ? '#dc2626' : '#16a34a';
        totalEl.style.textDecoration = detailData.is_pay_void ? 'line-through' : 'none';
    }
    if (payMethodEl) {
        payMethodEl.replaceChildren();
        const pmIcon = document.createElement('i');
        pmIcon.className = 'fas fa-credit-card';
        payMethodEl.append(pmIcon, document.createTextNode(' ' + (detailData.payment_method || 'Card')));
    }

    if (actionsEl) {
        actionsEl.replaceChildren();
        const dcrElig = detailData.date_change_eligibility || null;
        const cancelElig = detailData.cancel_eligibility || null;

        if (resStatus === 'CANCEL') {
            const bookLink = document.createElement('a');
            bookLink.href = '/Mini_Project/Homestay/public/index.php?page=rooms';
            bookLink.className = 'btn-secondary-custom';
            bookLink.style.cssText = 'padding: 7px 14px; font-size: 0.82rem;';
            const bedIcon = document.createElement('i');
            bedIcon.className = 'fas fa-bed';
            bookLink.append(bedIcon, document.createTextNode(' Book New Suite'));

            const cancelBtn = document.createElement('button');
            cancelBtn.type = 'button';
            cancelBtn.className = 'btn-outline-danger-custom res-btn-checkin-locked';
            cancelBtn.style.cssText = 'padding: 7px 12px; font-size: 0.82rem;';
            cancelBtn.title = (cancelElig && cancelElig.title) || 'Cancellation not allowed';
            const banIcon = document.createElement('i');
            banIcon.className = 'fas fa-ban';
            cancelBtn.append(banIcon, document.createTextNode(' Cancel Booking'));
            cancelBtn.addEventListener('click', () => {
                showActionLockedAlert(cancelElig || {
                    icon: 'warning',
                    title: 'Already Cancelled',
                    message: 'This reservation has already been cancelled.'
                });
            });

            actionsEl.append(bookLink, cancelBtn);
        } else {
            const canDateChange = Boolean(dcrElig ? dcrElig.allowed : (detailData.can_modify !== false));
            const canCancel = Boolean(cancelElig ? cancelElig.allowed : (detailData.can_modify !== false));

            const changeBtn = document.createElement('button');
            changeBtn.type = 'button';
            changeBtn.className = 'btn-secondary-custom';
            changeBtn.style.cssText = 'padding: 7px 12px; font-size: 0.82rem;';
            const calIcon = document.createElement('i');
            calIcon.className = 'fas fa-calendar-pen';
            changeBtn.append(calIcon, document.createTextNode(' Change Dates'));

            const cancelBtn = document.createElement('button');
            cancelBtn.type = 'button';
            cancelBtn.className = 'btn-outline-danger-custom';
            cancelBtn.style.cssText = 'padding: 7px 12px; font-size: 0.82rem;';
            const banIcon = document.createElement('i');
            banIcon.className = 'fas fa-ban';
            cancelBtn.append(banIcon, document.createTextNode(' Cancel Booking'));

            if (!canDateChange) {
                changeBtn.classList.add('res-btn-checkin-locked');
                changeBtn.title = (dcrElig && dcrElig.title) || 'Date change not allowed';
                changeBtn.addEventListener('click', () => {
                    if (dcrElig && dcrElig.message) {
                        showActionLockedAlert(dcrElig);
                    } else {
                        showCheckInLockedAlert('date_change', detailData.booking_reference || '', detailData.check_in_label || '');
                    }
                });
            } else {
                changeBtn.addEventListener('click', () => {
                    closeModal('reservationDetailsModal');
                    openDateChangeModal(detailData.card_payload || null);
                });
            }

            if (!canCancel) {
                cancelBtn.classList.add('res-btn-checkin-locked');
                cancelBtn.title = (cancelElig && cancelElig.title) || 'Cancellation not allowed';
                cancelBtn.addEventListener('click', () => {
                    if (cancelElig && cancelElig.message) {
                        showActionLockedAlert(cancelElig);
                    } else {
                        showCheckInLockedAlert('cancel', detailData.booking_reference || '', detailData.check_in_label || '');
                    }
                });
            } else {
                cancelBtn.addEventListener('click', () => {
                    closeModal('reservationDetailsModal');
                    openCancelBookingModal(detailData.card_payload || null);
                });
            }

            actionsEl.append(changeBtn, cancelBtn);
        }
    }

    openModal('reservationDetailsModal');
}

function openDateChangeModal(resData = null) {
    const targetData = resData || defaultActiveResData;
    if (!targetData) {
        return;
    }
    const dcrElig = targetData.date_change_eligibility || null;
    if ((dcrElig && !dcrElig.allowed) || (!dcrElig && targetData.can_modify === false)) {
        if (dcrElig && dcrElig.message) {
            showActionLockedAlert(dcrElig);
        } else {
            showCheckInLockedAlert('date_change', targetData.booking_reference || '', targetData.check_in_label || '');
        }
        return;
    }
    const resIdInput = document.getElementById('dcr_modal_reservation_id');
    const curCinEl = document.getElementById('dcr_modal_current_checkin');
    const curDurEl = document.getElementById('dcr_modal_current_duration');
    const refEl = document.getElementById('dcr_modal_booking_ref');
    const cinEl = document.getElementById('dcr_new_checkin');
    const coutEl = document.getElementById('dcr_new_checkout');
    const retryNoticeEl = document.getElementById('dcr_retry_notice');

    const targetDuration = Math.max(1, Number(targetData.duration || 1));
    activeDateChangeDuration = targetDuration;

    if (resIdInput) resIdInput.value = targetData.reservation_id || '';
    if (curCinEl) curCinEl.textContent = targetData.check_in_label || '';
    if (curDurEl) curDurEl.textContent = `${targetDuration} Night${targetDuration > 1 ? 's' : ''} (Ends ${targetData.check_out_label || ''})`;
    if (refEl) refEl.textContent = targetData.booking_reference || '';

    if (retryNoticeEl) {
        if (dcrElig && dcrElig.is_final_retry) {
            const prevTxt = dcrElig.previous_rejected_id ? ` (${dcrElig.previous_rejected_id})` : '';
            retryNoticeEl.innerHTML = '';
            const rIcon = document.createElement('i');
            rIcon.className = 'fas fa-triangle-exclamation';
            const rStrong = document.createElement('strong');
            rStrong.textContent = ' Final Retry (1 Remaining): ';
            retryNoticeEl.append(
                rIcon,
                rStrong,
                document.createTextNode(`Your previous request${prevTxt} was rejected by Admin. You are allowed only 1 final retry for this booking.`)
            );
            retryNoticeEl.style.display = 'block';
        } else {
            retryNoticeEl.style.display = 'none';
            retryNoticeEl.textContent = '';
        }
    }

    syncDateChangeCheckout();
    openModal('dateChangeModal');
}

function openCancelBookingModal(resData = null) {
    const targetData = resData || defaultActiveResData;
    if (!targetData) {
        return;
    }
    const cancelElig = targetData.cancel_eligibility || null;
    if ((cancelElig && !cancelElig.allowed) || (!cancelElig && targetData.can_modify === false)) {
        if (cancelElig && cancelElig.message) {
            showActionLockedAlert(cancelElig);
        } else {
            showCheckInLockedAlert('cancel', targetData.booking_reference || '', targetData.check_in_label || '');
        }
        return;
    }
    const resIdInput = document.getElementById('cancel_modal_reservation_id');
    const refEl = document.getElementById('cancel_modal_booking_ref');
    const datesEl = document.getElementById('cancel_modal_stay_dates');
    const amtEl = document.getElementById('cancel_modal_amount');

    if (resIdInput) resIdInput.value = targetData.reservation_id || '';
    if (refEl) refEl.textContent = targetData.booking_reference || '';
    if (datesEl) datesEl.textContent = `${targetData.check_in_label || ''} – ${targetData.check_out_label || ''} (${targetData.duration || 1} Nights)`;
    if (amtEl) amtEl.textContent = targetData.grand_total_label || 'RM 0.00';
    openModal('cancelBookingModal');
}

function openModal(id) {
    const modal = document.getElementById(id);
    if (modal) modal.style.display = 'flex';
}

function closeModal(id) {
    const modal = document.getElementById(id);
    if (modal) modal.style.display = 'none';
}

window.addEventListener('click', function(e) {
    if (e.target.classList.contains('modal-overlay')) {
        e.target.style.display = 'none';
    }
});

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        ['reservationDetailsModal', 'dateChangeModal', 'cancelBookingModal', 'defectModal', 'ticketSuccessModal'].forEach(closeModal);
    }
});

(function() {
    const dateChangeForm = document.querySelector('#dateChangeModal form');
    if (!dateChangeForm) return;
    const cinInput = document.getElementById('dcr_new_checkin');
    const coutInput = document.getElementById('dcr_new_checkout');
    const reasonInput = dateChangeForm.querySelector('textarea[name="date_change_reason"]');
    if (!reasonInput) return;

    if (coutInput) {
        coutInput.addEventListener('input', syncDateChangeCheckout);
        coutInput.addEventListener('change', syncDateChangeCheckout);
    }

    reasonInput.addEventListener('input', function() {
        reasonInput.setCustomValidity('');
    });

    dateChangeForm.addEventListener('submit', function(e) {
        syncDateChangeCheckout();
        if (cinInput && coutInput) {
            const expectedNights = Math.max(1, Number(activeDateChangeDuration || 1));
            const d1 = parseYmdDate(cinInput.value);
            const d2 = parseYmdDate(coutInput.value);
            if (!d1 || !d2 || d2 <= d1) {
                e.preventDefault();
                coutInput.setCustomValidity('Check-out date must be after the check-in date.');
                coutInput.reportValidity();
                coutInput.focus();
                return;
            }
            const nights = Math.round((d2.getTime() - d1.getTime()) / (1000 * 3600 * 24));
            if (nights !== expectedNights) {
                e.preventDefault();
                coutInput.setCustomValidity(`Date changes must match your original ${expectedNights}-night stay.`);
                coutInput.reportValidity();
                cinInput.focus();
                return;
            }
            coutInput.setCustomValidity('');
        }

        const trimmedReason = reasonInput.value.trim();
        if (trimmedReason === '') {
            e.preventDefault();
            reasonInput.value = '';
            reasonInput.setCustomValidity('Please enter a reason for requesting a date change.');
            reasonInput.reportValidity();
            reasonInput.focus();
            return;
        }
        reasonInput.setCustomValidity('');
        reasonInput.value = trimmedReason;
    });

    syncDateChangeCheckout();
})();

function initCardPagination({ itemSelector, perPage = 3, sectionId, infoId, controlsId, showRange = false }) {
    const items = Array.from(document.querySelectorAll(itemSelector));
    const total = items.length;
    if (total <= perPage) return;

    const totalPages = Math.ceil(total / perPage);
    let currentPage = 1;

    const sectionEl = document.getElementById(sectionId);
    const infoEl = document.getElementById(infoId);
    const controlsEl = document.getElementById(controlsId);

    function getVisiblePages(current, maxPages) {
        if (maxPages <= 7) {
            return Array.from({ length: maxPages }, (_, i) => i + 1);
        }
        const pages = [1];
        if (current > 3) pages.push('...');
        const start = Math.max(2, current - 1);
        const end = Math.min(maxPages - 1, current + 1);
        for (let p = start; p <= end; p++) pages.push(p);
        if (current < maxPages - 2) pages.push('...');
        pages.push(maxPages);
        return pages;
    }

    function createBtn(html, disabled, active, ariaLabel, onClick) {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'res-page-btn' + (active ? ' is-active' : '');
        btn.innerHTML = html;
        btn.disabled = disabled;
        if (ariaLabel) btn.setAttribute('aria-label', ariaLabel);
        if (active) btn.setAttribute('aria-current', 'page');
        if (!disabled && onClick) btn.addEventListener('click', onClick);
        return btn;
    }

    function renderPage(page, shouldScroll = false) {
        currentPage = Math.max(1, Math.min(totalPages, page));
        const startIdx = (currentPage - 1) * perPage;
        const endIdx = Math.min(startIdx + perPage, total);

        items.forEach((item, idx) => {
            item.style.display = (idx >= startIdx && idx < endIdx) ? '' : 'none';
        });

        if (infoEl) {
            infoEl.textContent = showRange
                ? `Showing ${startIdx + 1}–${endIdx} of ${total} • Page ${currentPage} of ${totalPages}`
                : `Page ${currentPage} of ${totalPages}`;
        }
        if (controlsEl) {
            controlsEl.innerHTML = '';
            controlsEl.appendChild(
                createBtn('<i class="fas fa-chevron-left"></i> Prev', currentPage === 1, false, 'Previous page', () => renderPage(currentPage - 1, true))
            );

            getVisiblePages(currentPage, totalPages).forEach(item => {
                if (item === '...') {
                    const span = document.createElement('span');
                    span.className = 'res-page-ellipsis';
                    span.textContent = '...';
                    controlsEl.appendChild(span);
                } else {
                    controlsEl.appendChild(
                        createBtn(String(item), false, item === currentPage, `Page ${item}`, () => renderPage(item, true))
                    );
                }
            });

            controlsEl.appendChild(
                createBtn('Next <i class="fas fa-chevron-right"></i>', currentPage === totalPages, false, 'Next page', () => renderPage(currentPage + 1, true))
            );
        }

        if (shouldScroll && sectionEl) {
            const topOffset = sectionEl.getBoundingClientRect().top + window.scrollY - 20;
            if (window.scrollY > topOffset) {
                window.scrollTo({ top: Math.max(0, topOffset), behavior: 'smooth' });
            }
        }
    }

    renderPage(1, false);
}

initCardPagination({
    itemSelector: '.reservation-card-item',
    perPage: 4,
    sectionId: 'reservations-list-section',
    infoId: 'res-pagination-info',
    controlsId: 'res-pagination-controls',
    showRange: true
});

initCardPagination({
    itemSelector: '.payment-row-item',
    perPage: 3,
    sectionId: 'payment-ledger-section',
    infoId: 'pay-pagination-info',
    controlsId: 'pay-pagination-controls'
});

function filterResidentTickets(category, btn) {
    document.querySelectorAll('.ticket-tab-btn').forEach(tab => {
        tab.classList.remove('is-active');
        tab.setAttribute('aria-selected', 'false');
    });
    if (btn) {
        btn.classList.add('is-active');
        btn.setAttribute('aria-selected', 'true');
    }

    const items = document.querySelectorAll('#ticketsList .ticket-item');
    let visibleCount = 0;

    items.forEach(item => {
        const itemCat = item.dataset.ticketCategory || 'active';
        const show = category === 'all' || itemCat === category;
        item.style.display = show ? 'block' : 'none';
        if (show) visibleCount++;
    });

    const emptyEl = document.getElementById('ticketFilterEmpty');
    if (emptyEl) {
        if (visibleCount === 0) {
            emptyEl.textContent = category === 'active'
                ? 'No active maintenance tickets.'
                : (category === 'completed' ? 'No completed maintenance tickets.' : 'No maintenance tickets submitted yet.');
            emptyEl.style.display = 'block';
        } else {
            emptyEl.style.display = 'none';
        }
    }
}
</script>

<?php
include(__DIR__ . "/layouts/footer.php");
?>
