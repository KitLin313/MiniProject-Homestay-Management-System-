<?php
require_once(__DIR__ . "/../../config/db/database.php");
require_once(__DIR__ . "/../model/Staff.php");
require_once(__DIR__ . "/../model/Schedule.php");
require_once(__DIR__ . "/../model/Leave.php");
require_once(__DIR__ . "/../helper/SchemaHelper.php");

class StaffRepository {
    private $conn;

    public function __construct($dbConnection = null) {
        if ($dbConnection instanceof mysqli) {
            $this->conn = $dbConnection;
        } else {
            global $conn;
            $this->conn = $conn;
        }
        if (!$this->conn instanceof mysqli) {
            throw new RuntimeException('Database connection is unavailable.');
        }
    }

    public function getStaffByUserId(string $userId): ?Staff {
        $sql = "SELECT s.staff_id, s.user_id, s.salary, s.position,
                       u.name, u.email, u.phone_num
                FROM staff s JOIN users u ON u.user_id = s.user_id
                WHERE s.user_id = ? AND u.status = 1 AND LOWER(u.role) = 'staff'
                LIMIT 1";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param('s', $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) return null;
        return new Staff($row['staff_id'], $row['user_id'], $row['name'], $row['email'], $row['phone_num'], $row['salary'], $row['position']);
    }

    public function getUpcomingSchedules(string $staffId, int $limit = 8): array {
        $limit = max(1, min(30, $limit));
        $sql = "SELECT sc.schedule_id, sc.date, sc.start_time, sc.end_time, ss.duty_zone
                FROM staff_scheduling ss
                JOIN schedules sc ON sc.schedule_id = ss.schedule_id
                WHERE ss.staff_id = ? AND sc.date >= CURDATE()
                ORDER BY sc.date, sc.start_time
                LIMIT {$limit}";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param('s', $staffId);
        $stmt->execute();
        $result = $stmt->get_result();
        $rows = [];
        while ($row = $result->fetch_assoc()) {
            $schedule = (new Schedule($row['schedule_id'], $row['date'], $row['start_time'], $row['end_time']))->toArray();
            $schedule['duty_zone'] = $row['duty_zone'] ?? '';
            $rows[] = $schedule;
        }
        $stmt->close();
        return $rows;
    }

    /**
     * Split stored maintenance description into resident description and optional technician notes.
     */
    private function splitDescriptionAndNotes(?string $rawDescription): array {
        $text = (string)($rawDescription ?? '');
        $marker = "\n\n[Technician Notes]:\n";
        $pos = strpos($text, $marker);
        if ($pos === false) {
            return ['description' => $text, 'notes' => ''];
        }
        return [
            'description' => substr($text, 0, $pos),
            'notes' => substr($text, $pos + strlen($marker))
        ];
    }

    /**
     * Merge resident description with technician notes for storage in maintenance.description.
     */
    private function mergeDescriptionAndNotes(string $baseDescription, string $notes): string {
        $cleanNotes = trim($notes);
        if ($cleanNotes === '') {
            return $baseDescription;
        }
        return rtrim($baseDescription) . "\n\n[Technician Notes]:\n" . $cleanNotes;
    }

    public function getWorkOrders(string $staffId): array {
        $sql = "SELECT m.maintenance_id, m.cust_id, m.room_id, r.room_name, r.room_type,
                       m.reported_date, m.completed_date, m.title, m.description,
                       m.type, m.status, u.name AS reported_by
                FROM maintenance m
                JOIN room r ON r.room_id = m.room_id
                JOIN customer c ON c.cust_id = m.cust_id
                JOIN users u ON u.user_id = c.user_id
                ORDER BY CASE WHEN m.status = 'COMPLETED' THEN 1 ELSE 0 END,
                         FIELD(m.type, 'URGENT', 'HIGH', 'MEDIUM', 'LOW'),
                         FIELD(m.status, 'IN PROGRESS', 'PENDING', 'COMPLETED'),
                         m.reported_date DESC";
        $stmt = $this->conn->prepare($sql);
        $stmt->execute();
        $result = $stmt->get_result();
        $rows = [];
        while ($row = $result->fetch_assoc()) {
            $parsed = $this->splitDescriptionAndNotes($row['description'] ?? '');
            $row['description'] = $parsed['description'];
            $row['resolution_notes'] = $parsed['notes'];
            $rows[] = $row;
        }
        $stmt->close();
        return $rows;
    }

    public function startWorkOrder(string $maintenanceId, string $staffId): bool {
        $stmt = $this->conn->prepare("UPDATE maintenance
            SET status = 'IN PROGRESS'
            WHERE maintenance_id = ? AND status = 'PENDING'");
        $stmt->bind_param('s', $maintenanceId);
        $stmt->execute();
        $ok = $stmt->affected_rows === 1;
        $stmt->close();
        return $ok;
    }

    public function saveWorkOrderNotes(string $maintenanceId, string $staffId, string $notes): bool {
        $fetch = $this->conn->prepare("SELECT description FROM maintenance WHERE maintenance_id = ? AND status = 'IN PROGRESS' LIMIT 1");
        $fetch->bind_param('s', $maintenanceId);
        $fetch->execute();
        $row = $fetch->get_result()->fetch_assoc();
        $fetch->close();
        if (!$row) {
            return false;
        }

        $parsed = $this->splitDescriptionAndNotes($row['description'] ?? '');
        $merged = $this->mergeDescriptionAndNotes($parsed['description'], $notes);

        $stmt = $this->conn->prepare("UPDATE maintenance SET description = ? WHERE maintenance_id = ? AND status = 'IN PROGRESS'");
        $stmt->bind_param('ss', $merged, $maintenanceId);
        $stmt->execute();
        $stmt->close();
        return true;
    }

    public function completeWorkOrder(string $maintenanceId, string $staffId, string $notes = ''): bool {
        $fetch = $this->conn->prepare("SELECT description FROM maintenance WHERE maintenance_id = ? AND status IN ('PENDING', 'IN PROGRESS') LIMIT 1");
        $fetch->bind_param('s', $maintenanceId);
        $fetch->execute();
        $row = $fetch->get_result()->fetch_assoc();
        $fetch->close();
        if (!$row) {
            return false;
        }

        $parsed = $this->splitDescriptionAndNotes($row['description'] ?? '');
        $finalNotes = trim($notes) !== '' ? trim($notes) : $parsed['notes'];
        $merged = $this->mergeDescriptionAndNotes($parsed['description'], $finalNotes);

        $stmt = $this->conn->prepare("UPDATE maintenance
            SET description = ?, status = 'COMPLETED',
                completed_date = GREATEST(CURRENT_TIMESTAMP, reported_date)
            WHERE maintenance_id = ? AND status IN ('PENDING', 'IN PROGRESS')");
        $stmt->bind_param('ss', $merged, $maintenanceId);
        $stmt->execute();
        $ok = $stmt->affected_rows === 1;
        $stmt->close();
        return $ok;
    }

    public function getLeaveRequests(string $staffId, int $limit = 8): array {
        $limit = max(1, min(30, $limit));
        $sql = "SELECT lr.leave_id, lr.staff_id, lr.admin_id, lr.file_support,
                       lr.submitted_date, lr.start_date, lr.end_date, lr.reason,
                       lr.status, a.user_id AS reviewer_user_id, au.name AS reviewer_name
                FROM leave_request lr
                LEFT JOIN admin a ON a.admin_id = lr.admin_id
                LEFT JOIN users au ON au.user_id = a.user_id
                WHERE lr.staff_id = ?
                ORDER BY lr.submitted_date DESC, lr.leave_id DESC
                LIMIT {$limit}";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param('s', $staffId);
        $stmt->execute();
        $result = $stmt->get_result();
        $rows = [];
        while ($row = $result->fetch_assoc()) {
            $model = new LeaveRequest($row['leave_id'], $row['staff_id'], $row['admin_id'], $row['file_support'], $row['submitted_date'], $row['start_date'], $row['end_date'], $row['reason'], $row['status']);
            $rows[] = array_merge($model->toArray(), ['reviewer_name' => $row['reviewer_name']]);
        }
        $stmt->close();
        return $rows;
    }

    public function getLeaveAttachment(string $leaveId, string $staffId): ?string {
        $stmt = $this->conn->prepare("SELECT file_support FROM leave_request
            WHERE leave_id = ? AND staff_id = ? AND file_support IS NOT NULL LIMIT 1");
        $stmt->bind_param('ss', $leaveId, $staffId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ? (string)$row['file_support'] : null;
    }

    public function submitLeaveRequest(string $staffId, string $startDate, string $endDate, ?string $reason, string $fileSupport): string {
        if (trim($fileSupport) === '') {
            throw new InvalidArgumentException('Upload a supporting document before submitting the leave request.');
        }
        $start = DateTime::createFromFormat('!Y-m-d', $startDate);
        $end = DateTime::createFromFormat('!Y-m-d', $endDate);
        $today = new DateTime('today');
        if (!$start || $start->format('Y-m-d') !== $startDate || !$end || $end->format('Y-m-d') !== $endDate || $end < $start || $start < $today) {
            throw new InvalidArgumentException('Choose valid leave dates starting today or later.');
        }
        $reason = trim((string)$reason);
        if (strlen($reason) > 5000) throw new InvalidArgumentException('Leave reason is too long.');

        $conflict = $this->conn->prepare("SELECT leave_id FROM leave_request
            WHERE staff_id = ? AND start_date <= ? AND end_date >= ?
              AND (admin_id IS NULL OR status = 1) LIMIT 1");
        $conflict->bind_param('sss', $staffId, $endDate, $startDate);
        $conflict->execute();
        $hasConflict = (bool)$conflict->get_result()->fetch_assoc();
        $conflict->close();
        if ($hasConflict) throw new InvalidArgumentException('These dates overlap a pending or approved leave request.');

        $this->conn->begin_transaction();
        try {
            $leaveId = SchemaHelper::generateNextId($this->conn, 'leave_request', 'leave_id', 'L', 3);
            $submittedDate = date('Y-m-d');
            $pendingStatus = 0; // admin_id NULL differentiates pending from rejected.
            $stmt = $this->conn->prepare("INSERT INTO leave_request
                (leave_id, staff_id, admin_id, file_support, submitted_date, start_date, end_date, reason, status)
                VALUES (?, ?, NULL, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param('sssssssi', $leaveId, $staffId, $fileSupport, $submittedDate, $startDate, $endDate, $reason, $pendingStatus);
            $stmt->execute();
            $stmt->close();
            $this->conn->commit();
            return $leaveId;
        } catch (Throwable $e) {
            $this->conn->rollback();
            throw $e;
        }
    }

    /** Admin-side operation: pending requests have no admin_id; status records approve/reject. */
    public function reviewLeaveRequest(string $leaveId, string $adminId, bool $approved): bool {
        $status = $approved ? 1 : 0;
        $stmt = $this->conn->prepare("UPDATE leave_request SET admin_id = ?, status = ?
            WHERE leave_id = ? AND admin_id IS NULL");
        $stmt->bind_param('sis', $adminId, $status, $leaveId);
        $stmt->execute();
        $ok = $stmt->affected_rows === 1;
        $stmt->close();
        return $ok;
    }
}
