<?php
/** Domain model for the leave_request table. admin_id NULL means awaiting review. */
class LeaveRequest {
    private $leave_id;
    private $staff_id;
    private $admin_id;
    private $file_support;
    private $submitted_date;
    private $start_date;
    private $end_date;
    private $reason;
    private $status;

    public function __construct($leave_id, $staff_id, $admin_id, $file_support, $submitted_date, $start_date, $end_date, $reason, $status) {
        $this->leave_id = $leave_id !== null ? trim((string)$leave_id) : null;
        $this->staff_id = trim((string)$staff_id);
        $this->admin_id = $admin_id !== null && trim((string)$admin_id) !== '' ? trim((string)$admin_id) : null;
        $this->file_support = $file_support !== null && trim((string)$file_support) !== '' ? trim((string)$file_support) : null;
        $this->submitted_date = (string)$submitted_date;
        $this->start_date = (string)$start_date;
        $this->end_date = (string)$end_date;
        $this->reason = $reason !== null ? trim((string)$reason) : null;
        $this->status = (bool)$status;
    }

    public function get_leave_id() { return $this->leave_id; }
    public function get_staff_id() { return $this->staff_id; }
    public function get_admin_id() { return $this->admin_id; }
    public function get_file_support() { return $this->file_support; }
    public function get_submitted_date() { return $this->submitted_date; }
    public function get_start_date() { return $this->start_date; }
    public function get_end_date() { return $this->end_date; }
    public function get_reason() { return $this->reason; }
    public function get_status() { return $this->status; }

    public function get_review_status(): string {
        if ($this->admin_id === null) return 'PENDING';
        return $this->status ? 'APPROVED' : 'REJECTED';
    }

    public function toArray() {
        return [
            'leave_id' => $this->leave_id,
            'staff_id' => $this->staff_id,
            'admin_id' => $this->admin_id,
            'file_support' => $this->file_support,
            'submitted_date' => $this->submitted_date,
            'start_date' => $this->start_date,
            'end_date' => $this->end_date,
            'reason' => $this->reason,
            'status' => $this->status,
            'review_status' => $this->get_review_status()
        ];
    }
}
