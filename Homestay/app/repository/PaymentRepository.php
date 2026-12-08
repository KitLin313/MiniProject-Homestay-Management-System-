<?php
require_once(__DIR__ . "/../../config/db/database.php");

class PaymentRepository {
    private $conn;

    public function __construct($dbConnection = null) {
        if ($dbConnection !== null) {
            $this->conn = $dbConnection;
        } else {
            global $conn;
            $this->conn = $conn;
        }
    }

    public function getAllPayments(): array {
        $sql = "SELECT p.payment_id, p.reservation_id, p.subtotal, p.taxes, p.grand_total,
                       p.payment_method, p.payment_datetime, p.status AS payment_status,
                       r.status AS reservation_status, u.name AS customer_name, u.email AS customer_email
                FROM payments p
                JOIN reservation r ON r.reservation_id = p.reservation_id
                JOIN customer c ON c.cust_id = r.cust_id
                JOIN users u ON u.user_id = c.user_id
                ORDER BY CASE p.status WHEN 'VOID' THEN 0 WHEN 'PAID' THEN 1 ELSE 2 END,
                         p.payment_datetime DESC, p.payment_id DESC";
        $result = $this->conn->query($sql);
        $payments = [];
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $payments[] = $row;
            }
        }
        return $payments;
    }

}
