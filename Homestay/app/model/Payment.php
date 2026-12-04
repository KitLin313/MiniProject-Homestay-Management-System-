<?php
class Payment {
    private $payment_id;
    private $reservation_id;
    private $subtotal;
    private $taxes;
    private $grand_total;
    private $payment_method;
    private $payment_datetime;
    private $status;

    public function __construct(
        $payment_id = null,
        $reservation_id = null,
        $subtotal = 0.00,
        $taxes = 0.00,
        $grand_total = 0.00,
        $payment_method = '',
        $payment_datetime = null,
        $status = 'pending'
    ) {
        $this->payment_id = $payment_id;
        $this->reservation_id = $reservation_id;
        $this->subtotal = (float)$subtotal;
        $this->taxes = (float)$taxes;
        $this->grand_total = (float)$grand_total;
        $this->payment_method = $payment_method;
        $this->payment_datetime = $payment_datetime ?? date('Y-m-d H:i:s');
        $this->status = $status;
    }

    // Getters
    public function get_payment_id() {
        return $this->payment_id;
    }

    public function get_reservation_id() {
        return $this->reservation_id;
    }

    public function get_subtotal() {
        return $this->subtotal;
    }

    public function get_taxes() {
        return $this->taxes;
    }

    public function get_grand_total() {
        return $this->grand_total;
    }

    public function get_payment_method() {
        return $this->payment_method;
    }

    public function get_payment_datetime() {
        return $this->payment_datetime;
    }

    public function get_status() {
        return $this->status;
    }

    // Setters
    public function set_payment_id($payment_id) {
        $this->payment_id = $payment_id;
    }

    public function set_reservation_id($reservation_id) {
        $this->reservation_id = $reservation_id;
    }

    public function set_subtotal($subtotal) {
        $this->subtotal = (float)$subtotal;
    }

    public function set_taxes($taxes) {
        $this->taxes = (float)$taxes;
    }

    public function set_grand_total($grand_total) {
        $this->grand_total = (float)$grand_total;
    }

    public function set_payment_method($payment_method) {
        $this->payment_method = $payment_method;
    }

    public function set_payment_datetime($payment_datetime) {
        $this->payment_datetime = $payment_datetime;
    }

    public function set_status($status) {
        $this->status = $status;
    }

    // Helper formatting methods
    public function format_subtotal() {
        return 'RM ' . number_format($this->subtotal, 2);
    }

    public function format_taxes() {
        return 'RM ' . number_format($this->taxes, 2);
    }

    public function format_grand_total() {
        return 'RM ' . number_format($this->grand_total, 2);
    }

    public function toArray() {
        return [
            'payment_id' => $this->payment_id,
            'reservation_id' => $this->reservation_id,
            'subtotal' => $this->subtotal,
            'taxes' => $this->taxes,
            'grand_total' => $this->grand_total,
            'payment_method' => $this->payment_method,
            'payment_datetime' => $this->payment_datetime,
            'status' => $this->status,
            'formatted_subtotal' => $this->format_subtotal(),
            'formatted_taxes' => $this->format_taxes(),
            'formatted_grand_total' => $this->format_grand_total()
        ];
    }
}
