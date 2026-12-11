<?php
require_once(__DIR__ . "/../../config/db/database.php");
require_once(__DIR__ . "/../helper/SchemaHelper.php");

class StaffTimetableRepository {
    private $conn;

    public function __construct($dbConnection = null) {
        if ($dbConnection instanceof mysqli) {
            $this->conn = $dbConnection;
        } else {
            global $conn;
            $this->conn = $conn;
        }
        if (!$this->conn instanceof mysqli) throw new RuntimeException('Database connection is unavailable.');
    }

    public function getStaffMembers(): array {
        $sql = "SELECT s.staff_id, u.name, s.position
                FROM staff s JOIN users u ON u.user_id = s.user_id
                WHERE u.status = 1 AND LOWER(u.role) = 'staff'
                ORDER BY u.name";
        $result = $this->conn->query($sql);
        $staff = [];
        while ($row = $result->fetch_assoc()) $staff[] = $row;
        return $staff;
    }

    public function getWeekAssignments(string $weekStart, string $weekEnd): array {
        $stmt = $this->conn->prepare("SELECT ss.staff_id, ss.schedule_id, ss.duty_zone,
                    sc.date, sc.start_time, sc.end_time, u.name AS staff_name, s.position,
                    EXISTS (
                        SELECT 1 FROM leave_request lr
                        WHERE lr.staff_id = ss.staff_id AND lr.admin_id IS NULL
                          AND lr.start_date <= sc.date
                          AND lr.end_date >= sc.date
                    ) AS has_pending_leave
                FROM staff_scheduling ss
                JOIN schedules sc ON sc.schedule_id = ss.schedule_id
                JOIN staff s ON s.staff_id = ss.staff_id
                JOIN users u ON u.user_id = s.user_id
                WHERE sc.date BETWEEN ? AND ?
                ORDER BY sc.date, sc.start_time, u.name");
        $stmt->bind_param('ss', $weekStart, $weekEnd);
        $stmt->execute();
        $result = $stmt->get_result();
        $rows = [];
        while ($row = $result->fetch_assoc()) $rows[] = $row;
        $stmt->close();
        return $rows;
    }

    /** Block direct timetable changes while any assignment on a schedule has pending leave. */
    private function assertScheduleHasNoPendingLeave(string $scheduleId): void {
        $stmt = $this->conn->prepare("SELECT 1
            FROM staff_scheduling ss
            JOIN schedules sc ON sc.schedule_id = ss.schedule_id
            JOIN leave_request lr ON lr.staff_id = ss.staff_id
                AND lr.admin_id IS NULL
                AND lr.start_date <= sc.date
                AND lr.end_date >= sc.date
            WHERE ss.schedule_id = ?
            LIMIT 1");
        $stmt->bind_param('s', $scheduleId);
        $stmt->execute();
        $isLocked = (bool)$stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($isLocked) {
            throw new InvalidArgumentException('This shift is locked while a leave request is pending. Review it in MC Approvals & Replacement.');
        }
    }

    /** Prevent changes to assignments whose scheduled date has already passed (Kuala Lumpur calendar). */
    private function assertScheduleIsNotPast(string $scheduleId): void {
        $stmt = $this->conn->prepare('SELECT date FROM schedules WHERE schedule_id = ? LIMIT 1 FOR UPDATE');
        $stmt->bind_param('s', $scheduleId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) throw new InvalidArgumentException('The selected shift no longer exists. Refresh and try again.');
        if ((string)$row['date'] < date('Y-m-d')) {
            throw new InvalidArgumentException('Past shifts cannot be edited or deleted.');
        }
    }

    /** Remove one staff assignment and delete its schedule row when no assignments remain. */
    public function deleteAssignment(string $scheduleId, string $staffId): void {
        $scheduleId = trim($scheduleId);
        $staffId = trim($staffId);
        if ($scheduleId === '' || $staffId === '') {
            throw new InvalidArgumentException('The selected shift assignment is invalid. Refresh and try again.');
        }

        $this->conn->begin_transaction();
        try {
            $this->assertScheduleIsNotPast($scheduleId);
            $this->assertScheduleHasNoPendingLeave($scheduleId);
            $delete = $this->conn->prepare('DELETE FROM staff_scheduling WHERE schedule_id = ? AND staff_id = ?');
            $delete->bind_param('ss', $scheduleId, $staffId);
            $delete->execute();
            $deleted = $delete->affected_rows === 1;
            $delete->close();
            if (!$deleted) throw new InvalidArgumentException('The selected shift assignment no longer exists. Refresh and try again.');

            $cleanup = $this->conn->prepare('DELETE sc FROM schedules sc LEFT JOIN staff_scheduling ss ON ss.schedule_id = sc.schedule_id WHERE sc.schedule_id = ? AND ss.schedule_id IS NULL');
            $cleanup->bind_param('s', $scheduleId);
            $cleanup->execute();
            $cleanup->close();
            $this->conn->commit();
        } catch (Throwable $e) {
            $this->conn->rollback();
            throw $e;
        }
    }

    /** Create or edit one staff-to-schedule assignment without changing other staff on a shared schedule. */
    public function saveAssignment(?string $scheduleId, string $oldStaffId, string $staffId, string $date, string $startTime, string $endTime, string $dutyZone): string {
        $dateObject = DateTime::createFromFormat('!Y-m-d', $date);
        $startObject = DateTime::createFromFormat('!H:i', $startTime);
        $endObject = DateTime::createFromFormat('!H:i', $endTime);
        if (!$dateObject || $dateObject->format('Y-m-d') !== $date || $dateObject->format('Y-m-d') < date('Y-m-d')) {
            throw new InvalidArgumentException('Choose today or a future date for the shift.');
        }
        if (!$startObject || $startObject->format('H:i') !== $startTime || !$endObject || $endObject->format('H:i') !== $endTime) {
            throw new InvalidArgumentException('Choose a valid shift time.');
        }
        $startMinutes = ((int)$startObject->format('H')) * 60 + (int)$startObject->format('i');
        $endMinutes = ((int)$endObject->format('H')) * 60 + (int)$endObject->format('i');
        $shiftDuration = ($endMinutes - $startMinutes + 1440) % 1440;
        if ($shiftDuration < 1 || $shiftDuration > 12 * 60) {
            throw new InvalidArgumentException('A shift must be longer than zero and no longer than 12 hours.');
        }
        $dutyZone = trim($dutyZone);
        if ($dutyZone === '') throw new InvalidArgumentException('Enter the assigned duty or patrol zone.');
        if (strlen($dutyZone) > 100) throw new InvalidArgumentException('Duty zone must be 100 characters or fewer.');

        $staffCheck = $this->conn->prepare("SELECT s.staff_id FROM staff s JOIN users u ON u.user_id = s.user_id WHERE s.staff_id = ? AND u.status = 1 AND LOWER(u.role) = 'staff' LIMIT 1");
        $staffCheck->bind_param('s', $staffId);
        $staffCheck->execute();
        $staffExists = (bool)$staffCheck->get_result()->fetch_assoc();
        $staffCheck->close();
        if (!$staffExists) throw new InvalidArgumentException('Choose an active staff member.');

        $dateForDb = $dateObject->format('Y-m-d');
        $startForDb = $startTime . ':00';
        $endForDb = $endTime . ':00';
        $scheduleId = $scheduleId !== null ? trim($scheduleId) : '';
        $oldStaffId = trim($oldStaffId);

        $shiftEndDate = $shiftDuration + $startMinutes >= 1440
            ? (clone $dateObject)->modify('+1 day')->format('Y-m-d')
            : $dateForDb;
        $leaveCheck = $this->conn->prepare("SELECT leave_id FROM leave_request
            WHERE staff_id = ? AND (admin_id IS NULL OR status = 1)
              AND start_date <= ? AND end_date >= ? LIMIT 1");
        $leaveCheck->bind_param('sss', $staffId, $shiftEndDate, $dateForDb);
        $leaveCheck->execute();
        $hasLeaveConflict = (bool)$leaveCheck->get_result()->fetch_assoc();
        $leaveCheck->close();
        if ($hasLeaveConflict) {
            throw new InvalidArgumentException('This staff member has a pending or approved leave request during this shift.');
        }

        $this->conn->begin_transaction();
        try {
            $assignmentCount = 0;
            if ($scheduleId !== '') {
                $this->assertScheduleIsNotPast($scheduleId);
                $this->assertScheduleHasNoPendingLeave($scheduleId);
                $assignmentCheck = $this->conn->prepare("SELECT staff_id FROM staff_scheduling WHERE schedule_id = ? AND staff_id = ? FOR UPDATE");
                $assignmentCheck->bind_param('ss', $scheduleId, $oldStaffId);
                $assignmentCheck->execute();
                if (!$assignmentCheck->get_result()->fetch_assoc()) throw new InvalidArgumentException('The selected shift assignment no longer exists. Refresh and try again.');
                $assignmentCheck->close();

                $countStmt = $this->conn->prepare("SELECT COUNT(*) AS assignment_count FROM staff_scheduling WHERE schedule_id = ? FOR UPDATE");
                $countStmt->bind_param('s', $scheduleId);
                $countStmt->execute();
                $assignmentCount = (int)$countStmt->get_result()->fetch_assoc()['assignment_count'];
                $countStmt->close();
            }

            $excludeScheduleId = ($scheduleId !== '' && $oldStaffId === $staffId) ? $scheduleId : '';
            $candidateStartDate = (clone $dateObject)->modify('-1 day')->format('Y-m-d');
            $candidateEndDate = (clone $dateObject)->modify('+1 day')->format('Y-m-d');
            $overlapSql = "SELECT ss.schedule_id, sc.date, sc.start_time, sc.end_time FROM staff_scheduling ss
                JOIN schedules sc ON sc.schedule_id = ss.schedule_id
                WHERE ss.staff_id = ? AND sc.date BETWEEN ? AND ?";
            if ($excludeScheduleId !== '') $overlapSql .= " AND ss.schedule_id <> ?";
            $overlap = $this->conn->prepare($overlapSql);
            if ($excludeScheduleId !== '') {
                $overlap->bind_param('ssss', $staffId, $candidateStartDate, $candidateEndDate, $excludeScheduleId);
            } else {
                $overlap->bind_param('sss', $staffId, $candidateStartDate, $candidateEndDate);
            }
            $overlap->execute();
            $overlapRows = $overlap->get_result();
            $newStartTimestamp = strtotime($dateForDb . ' ' . $startForDb);
            $newEndDate = $shiftDuration + $startMinutes >= 1440
                ? date('Y-m-d', strtotime($dateForDb . ' +1 day'))
                : $dateForDb;
            $newEndTimestamp = strtotime($newEndDate . ' ' . $endForDb);
            $hasOverlap = false;
            while ($existing = $overlapRows->fetch_assoc()) {
                $existingDate = $existing['date'];
                $existingStart = substr((string)$existing['start_time'], 0, 5);
                $existingEnd = substr((string)$existing['end_time'], 0, 5);
                $existingCrossesMidnight = $existingEnd <= $existingStart;
                $existingEndDate = $existingCrossesMidnight
                    ? date('Y-m-d', strtotime($existingDate . ' +1 day'))
                    : $existingDate;
                $existingStartTimestamp = strtotime($existingDate . ' ' . $existing['start_time']);
                $existingEndTimestamp = strtotime($existingEndDate . ' ' . $existing['end_time']);
                if ($existingStartTimestamp < $newEndTimestamp && $existingEndTimestamp > $newStartTimestamp) {
                    $hasOverlap = true;
                    break;
                }
            }
            $overlap->close();
            if ($hasOverlap) throw new InvalidArgumentException('This staff member already has an overlapping shift.');

            $scheduleToUse = $scheduleId;
            $reuseSchedule = $scheduleId !== '' && $assignmentCount === 1;
            if ($scheduleId !== '' && $oldStaffId !== $staffId) {
                $removeOld = $this->conn->prepare("DELETE FROM staff_scheduling WHERE schedule_id = ? AND staff_id = ?");
                $removeOld->bind_param('ss', $scheduleId, $oldStaffId);
                $removeOld->execute();
                $removeOld->close();
            }

            if ($reuseSchedule) {
                $updateSchedule = $this->conn->prepare("UPDATE schedules SET date = ?, start_time = ?, end_time = ? WHERE schedule_id = ?");
                $updateSchedule->bind_param('ssss', $dateForDb, $startForDb, $endForDb, $scheduleId);
                $updateSchedule->execute();
                $updateSchedule->close();
            } elseif ($scheduleId === '' || $assignmentCount > 1) {
                if ($scheduleId === '') {
                    // New assignment.
                } else {
                    $removeOld = $this->conn->prepare("DELETE FROM staff_scheduling WHERE schedule_id = ? AND staff_id = ?");
                    $removeOld->bind_param('ss', $scheduleId, $oldStaffId);
                    $removeOld->execute();
                    $removeOld->close();
                }
                $scheduleToUse = SchemaHelper::generateNextId($this->conn, 'schedules', 'schedule_id', 'SE', 3);
                $insertSchedule = $this->conn->prepare("INSERT INTO schedules (schedule_id, date, start_time, end_time) VALUES (?, ?, ?, ?)");
                $insertSchedule->bind_param('ssss', $scheduleToUse, $dateForDb, $startForDb, $endForDb);
                $insertSchedule->execute();
                $insertSchedule->close();
            }

            $upsert = $this->conn->prepare("INSERT INTO staff_scheduling (staff_id, schedule_id, duty_zone) VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE duty_zone = VALUES(duty_zone)");
            $upsert->bind_param('sss', $staffId, $scheduleToUse, $dutyZone);
            $upsert->execute();
            $upsert->close();

            if ($scheduleId !== '' && $scheduleId !== $scheduleToUse) {
                $cleanup = $this->conn->prepare("DELETE sc FROM schedules sc LEFT JOIN staff_scheduling ss ON ss.schedule_id = sc.schedule_id WHERE sc.schedule_id = ? AND ss.schedule_id IS NULL");
                $cleanup->bind_param('s', $scheduleId);
                $cleanup->execute();
                $cleanup->close();
            }

            $this->conn->commit();
            return $scheduleToUse;
        } catch (Throwable $e) {
            $this->conn->rollback();
            throw $e;
        }
    }
}
