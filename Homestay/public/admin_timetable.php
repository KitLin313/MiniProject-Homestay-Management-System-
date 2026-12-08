<?php
// Keep timetable dates aligned with the homestay's local calendar, not the web server timezone.
date_default_timezone_set('Asia/Kuala_Lumpur');

if (session_status() === PHP_SESSION_NONE) session_start();
require_once(__DIR__ . '/../config/db/database.php');
require_once(__DIR__ . '/../app/repository/StaffTimetableRepository.php');

$loggedIn = !empty($_SESSION['log_in']) && $_SESSION['log_in'] === true;
$role = strtolower(trim((string)($_SESSION['role'] ?? '')));
if (!$loggedIn || $role !== 'admin') {
    header('Location: /Mini_Project/Homestay/public/index.php?page=home&auth=required&target=admin_timetable');
    exit;
}

$repository = new StaffTimetableRepository($conn);
$today = new DateTime('today');
$requestedWeek = trim((string)($_GET['week'] ?? $today->format('Y-m-d')));
$requestedDate = DateTime::createFromFormat('!Y-m-d', $requestedWeek);
if (!$requestedDate || $requestedDate->format('Y-m-d') !== $requestedWeek) $requestedDate = clone $today;
$weekDate = clone $requestedDate;
$weekDate->modify('monday this week');
$weekStart = $weekDate->format('Y-m-d');
$weekEndDate = (clone $weekDate)->modify('+6 days');
$weekEnd = $weekEndDate->format('Y-m-d');
$weekDays = [];
for ($dayIndex = 0; $dayIndex < 7; $dayIndex++) {
    $day = (clone $weekDate)->modify('+' . $dayIndex . ' days');
    $weekDays[] = ['date' => $day->format('Y-m-d'), 'label' => strtoupper($day->format('l (d M)'))];
}
$previousWeek = (clone $weekDate)->modify('-7 days')->format('Y-m-d');
$nextWeek = (clone $weekDate)->modify('+7 days')->format('Y-m-d');

if (empty($_SESSION['admin_timetable_csrf'])) $_SESSION['admin_timetable_csrf'] = bin2hex(random_bytes(32));
$timetableCsrf = $_SESSION['admin_timetable_csrf'];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    try {
        if (!hash_equals((string)($_SESSION['admin_timetable_csrf'] ?? ''), (string)($_POST['csrf_token'] ?? ''))) {
            throw new RuntimeException('The form expired. Refresh the page and try again.');
        }
        $action = trim((string)($_POST['action'] ?? 'save'));
        if ($action === 'delete') {
            $scheduleId = trim((string)($_POST['schedule_id'] ?? ''));
            $oldStaffId = trim((string)($_POST['old_staff_id'] ?? ''));
            $date = trim((string)($_POST['shift_date'] ?? $weekStart));
            $repository->deleteAssignment($scheduleId, $oldStaffId);
            $_SESSION['admin_timetable_flash'] = ['type' => 'success', 'message' => 'Shift assignment deleted.'];
            $redirectWeek = DateTime::createFromFormat('!Y-m-d', $date) ?: clone $weekDate;
            $redirectWeek->modify('monday this week');
            header('Location: /Mini_Project/Homestay/public/admin_timetable.php?week=' . $redirectWeek->format('Y-m-d'));
            exit;
        }
        if ($action !== 'save') throw new InvalidArgumentException('Choose a valid shift action.');
        $scheduleId = trim((string)($_POST['schedule_id'] ?? ''));
        $oldStaffId = trim((string)($_POST['old_staff_id'] ?? ''));
        $staffId = trim((string)($_POST['staff_id'] ?? ''));
        $date = trim((string)($_POST['shift_date'] ?? ''));
        $shiftKey = trim((string)($_POST['shift_timing'] ?? ''));
        $shiftOptions = [
            '08:00|16:00' => ['08:00', '16:00'],
            '14:00|22:00' => ['14:00', '22:00'],
            '22:00|06:00' => ['22:00', '06:00']
        ];
        if (isset($shiftOptions[$shiftKey])) {
            [$startTime, $endTime] = $shiftOptions[$shiftKey];
        } elseif ($scheduleId !== '' && preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]\|(?:[01][0-9]|2[0-3]):[0-5][0-9]$/', $shiftKey)) {
            // Preserve older/custom shifts when an existing assignment is edited.
            [$startTime, $endTime] = explode('|', $shiftKey, 2);
        } else {
            throw new InvalidArgumentException('Choose a valid shift period.');
        }
        $scheduleId = $repository->saveAssignment(
            $scheduleId !== '' ? $scheduleId : null,
            $oldStaffId,
            $staffId,
            $date,
            $startTime,
            $endTime,
            trim((string)($_POST['duty_zone'] ?? ''))
        );
        $_SESSION['admin_timetable_flash'] = ['type' => 'success', 'message' => 'Staff shift saved to the timetable.'];
        $redirectWeek = DateTime::createFromFormat('!Y-m-d', $date);
        $redirectWeek->modify('monday this week');
        header('Location: /Mini_Project/Homestay/public/admin_timetable.php?week=' . $redirectWeek->format('Y-m-d'));
        exit;
    } catch (Throwable $e) {
        error_log('Staff timetable update failed: ' . $e->getMessage());
        $_SESSION['admin_timetable_flash'] = [
            'type' => 'error',
            'message' => $e instanceof mysqli_sql_exception
                ? 'Unable to save the shift. Please try again.'
                : ($e instanceof InvalidArgumentException || $e instanceof RuntimeException ? $e->getMessage() : 'Unable to save the shift. Please try again.')
        ];
        $postedDate = trim((string)($_POST['shift_date'] ?? $weekStart));
        $redirectDate = DateTime::createFromFormat('!Y-m-d', $postedDate);
        if (!$redirectDate) $redirectDate = clone $weekDate;
        $redirectDate->modify('monday this week');
        header('Location: /Mini_Project/Homestay/public/admin_timetable.php?week=' . $redirectDate->format('Y-m-d'));
        exit;
    }
}

$currentPage = 'admin_timetable';
$pageStylesheet = '/Mini_Project/Homestay/public/assest/css/admin_timetable.css?v=10';
$flash = $_SESSION['admin_timetable_flash'] ?? null;
unset($_SESSION['admin_timetable_flash']);
$staffMembers = $repository->getStaffMembers();
$assignments = [];
$timetableSchemaError = null;
try {
    $assignments = $repository->getWeekAssignments($weekStart, $weekEnd);
} catch (Throwable $e) {
    error_log('Staff timetable could not be loaded: ' . $e->getMessage());
    $timetableSchemaError = 'The staff timetable could not be loaded. Please refresh the page or try again later.';
}
$currentWeekLabel = $weekDate->format('d M') . ' – ' . $weekEndDate->format('d M Y');
$shiftRows = [
    '08:00:00|16:00:00' => ['name' => 'Morning', 'start' => '08:00', 'end' => '16:00', 'class' => 'morning', 'icon' => 'fa-sun'],
    '14:00:00|22:00:00' => ['name' => 'Afternoon', 'start' => '14:00', 'end' => '22:00', 'class' => 'afternoon', 'icon' => 'fa-cloud-sun'],
    '22:00:00|06:00:00' => ['name' => 'Night', 'start' => '22:00', 'end' => '06:00', 'class' => 'night', 'icon' => 'fa-moon']
];
foreach ($assignments as $assignment) {
    $key = $assignment['start_time'] . '|' . $assignment['end_time'];
    if (!isset($shiftRows[$key])) {
        $hour = (int)substr($assignment['start_time'], 0, 2);
        $shiftRows[$key] = [
            'name' => $hour < 14 ? 'Morning' : ($hour < 22 ? 'Afternoon' : 'Night'),
            'start' => substr($assignment['start_time'], 0, 5),
            'end' => substr($assignment['end_time'], 0, 5),
            'class' => $hour < 14 ? 'morning' : ($hour < 22 ? 'afternoon' : 'night'),
            'icon' => $hour < 14 ? 'fa-sun' : ($hour < 22 ? 'fa-cloud-sun' : 'fa-moon')
        ];
    }
}
usort($shiftRows, static function ($a, $b) { return strcmp($a['start'], $b['start']); });

include(__DIR__ . '/../views/admin_timetable_page.php');
