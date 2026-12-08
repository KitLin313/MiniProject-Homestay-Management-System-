<?php
if (session_status() === PHP_SESSION_NONE) session_start();

require_once(__DIR__ . "/../config/db/database.php");
require_once(__DIR__ . "/../app/repository/StaffRepository.php");

$loggedIn = !empty($_SESSION['log_in']) && $_SESSION['log_in'] === true;
$role = strtolower(trim((string)($_SESSION['role'] ?? '')));
if (!$loggedIn || empty($_SESSION['user_id'])) {
    header('Location: /Mini_Project/Homestay/public/index.php?page=home&auth=required&target=staff');
    exit;
}
if ($role !== 'staff') {
    header('Location: /Mini_Project/Homestay/public/index.php?page=home');
    exit;
}

try {
    $staffRepository = new StaffRepository($conn);
    $staffProfile = $staffRepository->getStaffByUserId(trim((string)$_SESSION['user_id']));
} catch (Throwable $e) {
    error_log('Staff board could not be loaded: ' . $e->getMessage());
    http_response_code(503);
    $staffProfile = null;
    $staffLoadError = 'The staff board could not be loaded. Please try again later.';
}

if (!$staffProfile && !isset($staffLoadError)) {
    http_response_code(403);
    $staffLoadError = 'Your login does not have an active staff profile.';
}

if ($staffProfile && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $redirectUrl = '/Mini_Project/Homestay/public/staff.php';
    $movedFilePath = null;
    try {
        if (!hash_equals((string)($_SESSION['staff_csrf'] ?? ''), (string)($_POST['csrf_token'] ?? ''))) {
            throw new RuntimeException('Your form session expired. Refresh the page and try again.');
        }
        $action = trim((string)($_POST['action'] ?? ''));
        $maintenanceId = trim((string)($_POST['maintenance_id'] ?? ''));

        if ($action === 'start_work_order') {
            $ok = $staffRepository->startWorkOrder($maintenanceId, $staffProfile->get_staff_id());
            if (!$ok) throw new RuntimeException('This work order was already claimed or is no longer pending.');
            $_SESSION['staff_flash'] = ['type' => 'success', 'message' => 'Work order started and assigned to you.'];
        } elseif ($action === 'save_work_order') {
            $notes = trim((string)($_POST['resolution_notes'] ?? ''));
            if (strlen($notes) > 10000) throw new InvalidArgumentException('Resolution notes must be under 10,000 characters.');
            if (!$staffRepository->saveWorkOrderNotes($maintenanceId, $staffProfile->get_staff_id(), $notes)) {
                throw new RuntimeException('This work order is not assigned to you or is no longer in progress.');
            }
            $_SESSION['staff_flash'] = ['type' => 'success', 'message' => 'Resolution notes saved.'];
        } elseif ($action === 'complete_work_order') {
            $notes = trim((string)($_POST['resolution_notes'] ?? ''));
            if ($notes === '') throw new InvalidArgumentException('Add a brief resolution note before closing the work order.');
            if (strlen($notes) > 10000) throw new InvalidArgumentException('Resolution notes must be under 10,000 characters.');
            if (!$staffRepository->completeWorkOrder($maintenanceId, $staffProfile->get_staff_id(), $notes)) {
                throw new RuntimeException('This work order is not assigned to you or is no longer in progress.');
            }
            $_SESSION['staff_flash'] = ['type' => 'success', 'message' => 'Work order completed and closed.'];
        } elseif ($action === 'submit_leave') {
            $startDate = trim((string)($_POST['start_date'] ?? ''));
            $endDate = trim((string)($_POST['end_date'] ?? ''));
            $reason = trim((string)($_POST['reason'] ?? ''));
            $upload = $_FILES['file_support'] ?? null;

            if (!$upload || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                throw new InvalidArgumentException('Upload a supporting document before submitting the leave request.');
            }
            if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) throw new RuntimeException('The supporting document could not be uploaded.');
            if ((int)$upload['size'] > 5 * 1024 * 1024) throw new InvalidArgumentException('Supporting documents must be 5 MB or smaller.');
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($upload['tmp_name']);
            $extensions = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];
            if (!isset($extensions[$mime])) throw new InvalidArgumentException('Upload a PDF, JPG, or PNG medical document.');
            $uploadDirectory = dirname(__DIR__) . '/private/leave_docs';
            if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0750, true) && !is_dir($uploadDirectory)) {
                throw new RuntimeException('The document upload folder could not be created.');
            }
            $filename = 'leave_' . bin2hex(random_bytes(12)) . '.' . $extensions[$mime];
            $absolutePath = $uploadDirectory . '/' . $filename;
            if (!move_uploaded_file($upload['tmp_name'], $absolutePath)) throw new RuntimeException('The supporting document could not be saved.');
            $movedFilePath = $absolutePath;
            $fileSupport = 'private/leave_docs/' . $filename;

            $leaveId = $staffRepository->submitLeaveRequest($staffProfile->get_staff_id(), $startDate, $endDate, $reason, $fileSupport);
            $_SESSION['staff_flash'] = ['type' => 'success', 'message' => "Leave request {$leaveId} submitted for management review."];
        } else {
            throw new InvalidArgumentException('Choose a valid staff action.');
        }
    } catch (Throwable $e) {
        if ($movedFilePath && is_file($movedFilePath)) unlink($movedFilePath);
        error_log('Staff update failed: ' . $e->getMessage());
        $message = $e instanceof mysqli_sql_exception
            ? 'Unable to save the staff update. Please try again.'
            : ($e instanceof InvalidArgumentException || $e instanceof RuntimeException ? $e->getMessage() : 'Unable to save the staff update. Please try again.');
        $_SESSION['staff_flash'] = ['type' => 'error', 'message' => $message];
    }
    header('Location: ' . $redirectUrl);
    exit;
}

$currentPage = 'staff_board';
$staffFlash = $_SESSION['staff_flash'] ?? null;
unset($_SESSION['staff_flash']);
if (empty($_SESSION['staff_csrf'])) $_SESSION['staff_csrf'] = bin2hex(random_bytes(32));
$staffCsrfToken = $_SESSION['staff_csrf'];
$workOrders = [];
$upcomingSchedules = [];
$leaveRequests = [];
if ($staffProfile) {
    try {
        $staffId = $staffProfile->get_staff_id();
        $workOrders = $staffRepository->getWorkOrders($staffId);
        $upcomingSchedules = $staffRepository->getUpcomingSchedules($staffId);
        $leaveRequests = $staffRepository->getLeaveRequests($staffId);
    } catch (Throwable $e) {
        error_log('Staff board data could not be loaded: ' . $e->getMessage());
        $staffLoadError = 'Some staff board information could not be loaded. Please refresh the page or try again later.';
    }
}

include(__DIR__ . '/../views/staff_board_page.php');
