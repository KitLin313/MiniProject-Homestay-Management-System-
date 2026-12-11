<?php
require_once(__DIR__ . "/../../config/db/database.php");

class AdminLeaveRepository {
    private mysqli $conn;

    public function __construct(?mysqli $dbConnection = null) {
        if ($dbConnection instanceof mysqli) {
            $this->conn = $dbConnection;
        } else {
            global $conn;
            if (!$conn instanceof mysqli) throw new RuntimeException('Database connection is unavailable.');
            $this->conn = $conn;
        }
    }

    public function getAdminIdByUserId(string $userId): ?string {
        $stmt = $this->conn->prepare("SELECT admin_id FROM admin WHERE user_id = ? LIMIT 1");
        $stmt->bind_param('s', $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ? trim((string)$row['admin_id']) : null;
    }

    public function getLeaveRequests(): array {
        $sql = "SELECT lr.leave_id, lr.staff_id, lr.admin_id, lr.file_support,
                       lr.submitted_date, lr.start_date, lr.end_date, lr.reason, lr.status,
                       lr.replacement_assignments,
                       su.name AS staff_name, s.position, au.name AS reviewer_name
                FROM leave_request lr
                JOIN staff s ON s.staff_id = lr.staff_id
                JOIN users su ON su.user_id = s.user_id
                LEFT JOIN admin a ON a.admin_id = lr.admin_id
                LEFT JOIN users au ON au.user_id = a.user_id
                ORDER BY (lr.admin_id IS NULL) DESC, lr.submitted_date DESC, lr.leave_id DESC";
        $result = $this->conn->query($sql);
        $requests = [];
        while ($row = $result->fetch_assoc()) {
            $row['review_status'] = $row['admin_id'] === null
                ? 'PENDING'
                : ((int)$row['status'] === 1 ? 'APPROVED' : 'REJECTED');
            $row['replacements'] = [];
            if ($row['review_status'] === 'APPROVED') {
                $row['replacements'] = $this->getReplacementHistory((string)($row['replacement_assignments'] ?? ''));
            }
            $requests[] = $row;
        }
        return $requests;
    }

    public function getAffectedShifts(string $leaveId, bool $forUpdate = false): array {
        $sql = "SELECT sc.schedule_id, sc.date, sc.start_time, sc.end_time, ss.duty_zone
                FROM leave_request lr
                JOIN staff_scheduling ss ON ss.staff_id = lr.staff_id
                JOIN schedules sc ON sc.schedule_id = ss.schedule_id
                WHERE lr.leave_id = ? AND sc.date BETWEEN lr.start_date AND lr.end_date
                ORDER BY sc.date, sc.start_time, sc.schedule_id";
        if ($forUpdate) $sql .= ' FOR UPDATE';
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param('s', $leaveId);
        $stmt->execute();
        $result = $stmt->get_result();
        $rows = [];
        while ($row = $result->fetch_assoc()) $rows[] = $row;
        $stmt->close();
        return $rows;
    }

    public function getAvailableReplacementStaff(string $scheduleId, string $absentStaffId): array {
        $sql = "SELECT s.staff_id, s.position, u.name
                FROM schedules target
                JOIN staff s ON s.staff_id <> ?
                JOIN users u ON u.user_id = s.user_id AND u.status = 1 AND LOWER(u.role) = 'staff'
                WHERE target.schedule_id = ?
                  AND NOT EXISTS (
                      SELECT 1
                      FROM staff_scheduling other_assignment
                      JOIN schedules other_shift ON other_shift.schedule_id = other_assignment.schedule_id
                      WHERE other_assignment.staff_id = s.staff_id
                        AND TIMESTAMP(other_shift.date, other_shift.start_time) <
                            TIMESTAMP(DATE_ADD(target.date, INTERVAL (target.end_time <= target.start_time) DAY), target.end_time)
                        AND TIMESTAMP(DATE_ADD(other_shift.date, INTERVAL (other_shift.end_time <= other_shift.start_time) DAY), other_shift.end_time) >
                            TIMESTAMP(target.date, target.start_time)
                  )
                  AND NOT EXISTS (
                      SELECT 1 FROM leave_request active_leave
                      WHERE active_leave.staff_id = s.staff_id
                        AND (active_leave.admin_id IS NULL OR active_leave.status = 1)
                        AND active_leave.start_date <= DATE_ADD(target.date, INTERVAL (target.end_time <= target.start_time) DAY)
                        AND active_leave.end_date >= target.date
                  )
                ORDER BY u.name";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param('ss', $absentStaffId, $scheduleId);
        $stmt->execute();
        $result = $stmt->get_result();
        $rows = [];
        while ($row = $result->fetch_assoc()) $rows[] = $row;
        $stmt->close();
        return $rows;
    }

    public function getLeaveAttachment(string $leaveId): ?string {
        $stmt = $this->conn->prepare("SELECT file_support FROM leave_request WHERE leave_id = ? LIMIT 1");
        $stmt->bind_param('s', $leaveId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row && $row['file_support'] !== null ? (string)$row['file_support'] : null;
    }

    public function rejectLeaveRequest(string $leaveId, string $adminId): void {
        $status = 0;
        $stmt = $this->conn->prepare("UPDATE leave_request SET admin_id = ?, status = ? WHERE leave_id = ? AND admin_id IS NULL");
        $stmt->bind_param('sis', $adminId, $status, $leaveId);
        $stmt->execute();
        $updated = $stmt->affected_rows === 1;
        $stmt->close();
        if (!$updated) throw new RuntimeException('This leave request was already reviewed. Refresh the page.');
    }

    public function approveLeaveRequestWithReplacements(string $leaveId, string $adminId, array $replacementBySchedule): void {
        $this->conn->begin_transaction();
        try {
            $requestStmt = $this->conn->prepare("SELECT staff_id, start_date, end_date FROM leave_request WHERE leave_id = ? AND admin_id IS NULL FOR UPDATE");
            $requestStmt->bind_param('s', $leaveId);
            $requestStmt->execute();
            $request = $requestStmt->get_result()->fetch_assoc();
            $requestStmt->close();
            if (!$request) throw new RuntimeException('This leave request was already reviewed. Refresh the page.');

            $todayInKualaLumpur = (new DateTimeImmutable('today', new DateTimeZone('Asia/Kuala_Lumpur')))->format('Y-m-d');
            if ((string)$request['start_date'] < $todayInKualaLumpur) {
                throw new InvalidArgumentException('Past leave requests cannot be approved because their shifts have already passed. Reject the request or review it before the leave start date.');
            }

            $shifts = $this->getAffectedShifts($leaveId, true);
            $shiftIds = array_map(static fn($shift) => (string)$shift['schedule_id'], $shifts);
            $selectedIds = array_map('strval', array_keys($replacementBySchedule));
            sort($shiftIds);
            sort($selectedIds);
            if ($shiftIds !== $selectedIds) {
                throw new InvalidArgumentException('Select a replacement for every affected shift, then try again.');
            }

            $assignmentPlan = [];
            foreach ($shifts as $shift) {
                $scheduleId = (string)$shift['schedule_id'];
                $replacementId = trim((string)($replacementBySchedule[$scheduleId] ?? ''));
                if ($replacementId === '') throw new InvalidArgumentException('Choose a replacement for each affected shift.');
                $available = $this->getAvailableReplacementStaff($scheduleId, (string)$request['staff_id']);
                $availableById = array_column($available, null, 'staff_id');
                if (!isset($availableById[$replacementId])) {
                    throw new InvalidArgumentException('A selected replacement is no longer available for the shift. Refresh and choose another staff member.');
                }
                $start = strtotime($shift['date'] . ' ' . $shift['start_time']);
                $endDate = $shift['end_time'] <= $shift['start_time']
                    ? date('Y-m-d', strtotime($shift['date'] . ' +1 day'))
                    : $shift['date'];
                $end = strtotime($endDate . ' ' . $shift['end_time']);
                foreach ($assignmentPlan as $planned) {
                    if ($planned['replacement_staff_id'] === $replacementId && $planned['start'] < $end && $planned['end'] > $start) {
                        throw new InvalidArgumentException('A replacement cannot cover overlapping affected shifts. Choose another staff member for one of them.');
                    }
                }
                $assignmentPlan[] = [
                    'schedule_id' => $scheduleId,
                    'replacement_staff_id' => $replacementId,
                    'duty_zone' => (string)($shift['duty_zone'] ?? 'General Duty'),
                    'start' => $start,
                    'end' => $end
                ];
            }

            $replacementAudit = [];
            foreach ($assignmentPlan as $assignment) {
                $oldStaffId = (string)$request['staff_id'];
                $scheduleId = $assignment['schedule_id'];
                $remove = $this->conn->prepare("DELETE FROM staff_scheduling WHERE staff_id = ? AND schedule_id = ?");
                $remove->bind_param('ss', $oldStaffId, $scheduleId);
                $remove->execute();
                $removed = $remove->affected_rows === 1;
                $remove->close();
                if (!$removed) throw new RuntimeException('An affected shift changed while this request was being reviewed. Nothing was approved.');

                $insert = $this->conn->prepare("INSERT INTO staff_scheduling (staff_id, schedule_id, duty_zone) VALUES (?, ?, ?)");
                $insert->bind_param('sss', $assignment['replacement_staff_id'], $scheduleId, $assignment['duty_zone']);
                $insert->execute();
                $insert->close();

                $replacementAudit[$scheduleId] = $assignment['replacement_staff_id'];
            }

            $approved = 1;
            $replacementJson = $replacementAudit ? json_encode($replacementAudit, JSON_THROW_ON_ERROR) : null;
            $review = $this->conn->prepare("UPDATE leave_request SET admin_id = ?, status = ?, replacement_assignments = ? WHERE leave_id = ? AND admin_id IS NULL");
            $review->bind_param('siss', $adminId, $approved, $replacementJson, $leaveId);
            $review->execute();
            $updated = $review->affected_rows === 1;
            $review->close();
            if (!$updated) throw new RuntimeException('The leave request could not be approved. Nothing was changed.');
            $this->conn->commit();
        } catch (Throwable $e) {
            $this->conn->rollback();
            throw $e;
        }
    }

    private function getReplacementHistory(string $replacementJson): array {
        $replacementMap = json_decode($replacementJson, true);
        if (!is_array($replacementMap) || !$replacementMap) return [];
        $rows = [];
        foreach ($replacementMap as $scheduleId => $staffId) {
            $stmt = $this->conn->prepare("SELECT sc.schedule_id, sc.date, sc.start_time, sc.end_time,
                        rs.staff_id AS replacement_staff_id, ru.name AS replacement_name
                    FROM schedules sc
                    JOIN staff rs ON rs.staff_id = ?
                    JOIN users ru ON ru.user_id = rs.user_id
                    WHERE sc.schedule_id = ? LIMIT 1");
            $scheduleId = (string)$scheduleId;
            $staffId = (string)$staffId;
            $stmt->bind_param('ss', $staffId, $scheduleId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($row) $rows[] = $row;
        }
        usort($rows, static function ($a, $b) {
            return strcmp($a['date'] . $a['start_time'], $b['date'] . $b['start_time']);
        });
        return $rows;
    }
}
