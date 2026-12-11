<?php
date_default_timezone_set('Asia/Kuala_Lumpur');
if (session_status() === PHP_SESSION_NONE) session_start();
require_once(__DIR__ . '/../config/db/database.php');
require_once(__DIR__ . '/../app/helper/AuthGuard.php');
require_once(__DIR__ . '/../app/repository/AdminLeaveRepository.php');

$adminId = require_admin('admin_mc', false, $conn ?? null);
$repository = new AdminLeaveRepository($conn);

if (empty($_SESSION['admin_mc_csrf'])) $_SESSION['admin_mc_csrf'] = bin2hex(random_bytes(32));
$csrfToken = $_SESSION['admin_mc_csrf'];
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    try {
        if (!hash_equals($csrfToken, (string)($_POST['csrf_token'] ?? ''))) {
            throw new RuntimeException('The form expired. Refresh the page and try again.');
        }
        $leaveId = trim((string)($_POST['leave_id'] ?? ''));
        $action = trim((string)($_POST['action'] ?? ''));
        if ($action === 'approve') {
            $replacementBySchedule = $_POST['replacement_staff'] ?? [];
            if (!is_array($replacementBySchedule)) $replacementBySchedule = [];
            $repository->approveLeaveRequestWithReplacements($leaveId, $adminId, $replacementBySchedule);
            $_SESSION['admin_mc_flash'] = [
                'type' => 'success',
                'title' => 'MC Approved',
                'message' => !empty($replacementBySchedule)
                    ? "MC-{$leaveId} has been approved and affected shifts assigned to the selected replacements."
                    : "MC-{$leaveId} has been approved."
            ];
        } elseif ($action === 'reject') {
            $repository->rejectLeaveRequest($leaveId, $adminId);
            $_SESSION['admin_mc_flash'] = [
                'type' => 'error',
                'title' => 'MC Rejected',
                'message' => "MC-{$leaveId} request has been rejected. The staff member's roster remains unchanged."
            ];
        } else {
            throw new InvalidArgumentException('Choose a valid review action.');
        }
    } catch (Throwable $e) {
        error_log('MC approval update failed: ' . $e->getMessage());
        $message = $e instanceof mysqli_sql_exception
            ? 'The MC request could not be updated. Please try again.'
            : ($e instanceof InvalidArgumentException || $e instanceof RuntimeException ? $e->getMessage() : 'The MC request could not be updated. Please try again.');
        $_SESSION['admin_mc_flash'] = [
            'type' => 'error',
            'title' => 'MC Review Failed',
            'message' => $message
        ];
    }
    header('Location: /Mini_Project/Homestay/public/admin_mc.php');
    exit;
}

$mcError = null;
$mcRequests = [];
$todayInKualaLumpur = (new DateTimeImmutable('today', new DateTimeZone('Asia/Kuala_Lumpur')))->format('Y-m-d');
try {
    $mcRequests = $repository->getLeaveRequests();
    foreach ($mcRequests as &$request) {
        $request['is_past_leave'] = $request['review_status'] === 'PENDING'
            && (string)$request['start_date'] < $todayInKualaLumpur;
        $request['affected_shifts'] = $request['review_status'] === 'PENDING'
            ? $repository->getAffectedShifts((string)$request['leave_id'])
            : [];
        foreach ($request['affected_shifts'] as &$shift) {
            $shift['available_staff'] = empty($request['is_past_leave'])
                ? $repository->getAvailableReplacementStaff((string)$shift['schedule_id'], (string)$request['staff_id'])
                : [];
        }
        unset($shift);
    }
    unset($request);
} catch (Throwable $e) {
    error_log('MC requests could not be loaded: ' . $e->getMessage());
    $mcError = 'MC requests could not be loaded. Please refresh the page or try again later.';
}

$pendingCount = count(array_filter($mcRequests, static fn($request) => $request['review_status'] === 'PENDING'));
$approvedCount = count(array_filter($mcRequests, static fn($request) => $request['review_status'] === 'APPROVED'));
$rejectedCount = count(array_filter($mcRequests, static fn($request) => $request['review_status'] === 'REJECTED'));
$flash = $_SESSION['admin_mc_flash'] ?? null;
unset($_SESSION['admin_mc_flash']);
$currentPage = 'admin_mc';
$pageStylesheet = '/Mini_Project/Homestay/public/assest/css/admin_mc.css?v=6';
include(__DIR__ . '/../views/admin_mc_page.php');
