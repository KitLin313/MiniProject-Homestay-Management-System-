<?php
class Reservation {
    private $reservation_id;
    private $cust_id;
    private $reserve_date;
    private $status;

    public function __construct($reservation_id = null, $cust_id = null, $reserve_date = null, $status = 'CONFIRM') {
        $this->reservation_id = $reservation_id;
        $this->cust_id = $cust_id;
        $this->reserve_date = $reserve_date;
        $this->status = $status;
    }

    // Getters
    public function get_reservation_id() {
        return $this->reservation_id;
    }

    public function get_cust_id() {
        return $this->cust_id;
    }

    public function get_reserve_date() {
        return $this->reserve_date;
    }

    public function get_status() {
        return $this->status;
    }

    public function get_booking_reference() {
        if (!$this->reservation_id) {
            return 'GHS-2026-PENDING';
        }
        return 'GHS-2026-' . $this->reservation_id;
    }

    // Setters
    public function set_reservation_id($reservation_id) {
        $this->reservation_id = $reservation_id;
    }

    public function set_cust_id($cust_id) {
        $this->cust_id = $cust_id;
    }

    public function set_reserve_date($reserve_date) {
        $this->reserve_date = $reserve_date;
    }

    public function set_status($status) {
        $this->status = $status;
    }

    // Helper methods
    public function toArray() {
        return [
            'reservation_id' => $this->reservation_id,
            'cust_id' => $this->cust_id,
            'reserve_date' => $this->reserve_date,
            'status' => $this->status,
            'booking_reference' => $this->get_booking_reference()
        ];
    }
}
