<?php
class Schedule {
    private $schedule_id;
    private $date;
    private $start_time;
    private $end_time;

    public function __construct($schedule_id, $date, $start_time, $end_time) {
        $this->schedule_id = trim((string)$schedule_id);
        $this->date = (string)$date;
        $this->start_time = (string)$start_time;
        $this->end_time = (string)$end_time;
    }

    public function get_schedule_id() { return $this->schedule_id; }
    public function get_date() { return $this->date; }
    public function get_start_time() { return $this->start_time; }
    public function get_end_time() { return $this->end_time; }

    public function toArray() {
        return [
            'schedule_id' => $this->schedule_id,
            'date' => $this->date,
            'start_time' => $this->start_time,
            'end_time' => $this->end_time
        ];
    }
}
