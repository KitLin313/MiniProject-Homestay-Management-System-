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

    /**
     * Summarize payment revenue and method breakdown for a single calendar month (YYYY-MM),
     * filtered strictly by payments.payment_datetime.
     */
    public function getMonthRevenueSummary(string $yearMonth): array {
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $yearMonth)) {
            $yearMonth = date('Y-m');
        }

        $startDt = DateTimeImmutable::createFromFormat('!Y-m-d', $yearMonth . '-01');
        if (!$startDt) {
            $startDt = new DateTimeImmutable('first day of this month 00:00:00');
        }
        $endDt = $startDt->modify('+1 month');
        $startStr = $startDt->format('Y-m-d 00:00:00');
        $endStr = $endDt->format('Y-m-d 00:00:00');

        $summary = [
            'year_month' => $startDt->format('Y-m'),
            'paid_total' => 0.0,
            'paid_count' => 0,
            'void_total' => 0.0,
            'void_count' => 0,
            'in_progress_total' => 0.0,
            'in_progress_count' => 0,
            'methods' => [
                'Card' => ['count' => 0, 'total' => 0.0],
                'DuitNow QR' => ['count' => 0, 'total' => 0.0],
            ],
            'recent_paid' => [],
        ];

        if (!$this->conn) {
            return $summary;
        }

        $sql = "SELECT UPPER(TRIM(status)) AS payment_status,
                       payment_method,
                       COUNT(*) AS record_count,
                       COALESCE(SUM(grand_total), 0) AS total_amount
                FROM payments
                WHERE payment_datetime >= ? AND payment_datetime < ?
                GROUP BY UPPER(TRIM(status)), payment_method";

        $stmt = $this->conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param('ss', $startStr, $endStr);
            if ($stmt->execute()) {
                $res = $stmt->get_result();
                while ($row = $res->fetch_assoc()) {
                    $st = (string)($row['payment_status'] ?? '');
                    $cnt = (int)($row['record_count'] ?? 0);
                    $amt = (float)($row['total_amount'] ?? 0);
                    $method = trim((string)($row['payment_method'] ?? 'Card'));

                    if ($st === 'PAID') {
                        $summary['paid_count'] += $cnt;
                        $summary['paid_total'] += $amt;
                        if ($method === '') {
                            $method = 'Card';
                        }
                        if (!isset($summary['methods'][$method])) {
                            $summary['methods'][$method] = ['count' => 0, 'total' => 0.0];
                        }
                        $summary['methods'][$method]['count'] += $cnt;
                        $summary['methods'][$method]['total'] += $amt;
                    } elseif ($st === 'VOID') {
                        $summary['void_count'] += $cnt;
                        $summary['void_total'] += $amt;
                    } elseif ($st === 'IN PROGRESS') {
                        $summary['in_progress_count'] += $cnt;
                        $summary['in_progress_total'] += $amt;
                    }
                }
            }
            $stmt->close();
        }

        $recentSql = "SELECT p.payment_id, p.reservation_id, p.grand_total,
                             p.payment_method, p.payment_datetime, p.status AS payment_status,
                             u.name AS customer_name
                      FROM payments p
                      JOIN reservation r ON r.reservation_id = p.reservation_id
                      JOIN customer c ON c.cust_id = r.cust_id
                      JOIN users u ON u.user_id = c.user_id
                      WHERE p.payment_datetime >= ? AND p.payment_datetime < ?
                        AND UPPER(TRIM(p.status)) = 'PAID'
                      ORDER BY p.payment_datetime DESC, p.payment_id DESC
                      LIMIT 4";

        $recentStmt = $this->conn->prepare($recentSql);
        if ($recentStmt) {
            $recentStmt->bind_param('ss', $startStr, $endStr);
            if ($recentStmt->execute()) {
                $recentRes = $recentStmt->get_result();
                while ($row = $recentRes->fetch_assoc()) {
                    $summary['recent_paid'][] = $row;
                }
            }
            $recentStmt->close();
        }

        return $summary;
    }

    /**
     * Build a complete Year x Month matrix (months 1..12) from payments.payment_datetime
     * for YoY and MoM comparison reporting.
     */
    public function getMonthlySalesMatrix(?int $ensureYear = null): array {
        $currentYear = (int)date('Y');
        $currentMonth = (int)date('n');
        $yearsSet = [
            $currentYear => true,
            $currentYear - 1 => true,
        ];
        if ($ensureYear !== null && $ensureYear >= 1970 && $ensureYear <= 2100) {
            $yearsSet[$ensureYear] = true;
            $yearsSet[$ensureYear - 1] = true;
        }

        $emptyMonth = static fn(): array => [
            'paid_revenue' => 0.0,
            'paid_count' => 0,
            'void_total' => 0.0,
            'void_count' => 0,
            'pending_total' => 0.0,
            'pending_count' => 0,
            'total_records' => 0,
        ];

        $rawRows = [];
        $availableMonthsMap = [date('Y-m') => true];

        if ($this->conn) {
            $sql = "SELECT YEAR(payment_datetime) AS pay_year,
                           MONTH(payment_datetime) AS pay_month,
                           COUNT(CASE WHEN UPPER(TRIM(status)) = 'PAID' THEN 1 END) AS paid_count,
                           COALESCE(SUM(CASE WHEN UPPER(TRIM(status)) = 'PAID' THEN grand_total ELSE 0 END), 0) AS paid_revenue,
                           COUNT(CASE WHEN UPPER(TRIM(status)) = 'VOID' THEN 1 END) AS void_count,
                           COALESCE(SUM(CASE WHEN UPPER(TRIM(status)) = 'VOID' THEN grand_total ELSE 0 END), 0) AS void_total,
                           COUNT(CASE WHEN UPPER(TRIM(status)) = 'IN PROGRESS' THEN 1 END) AS pending_count,
                           COALESCE(SUM(CASE WHEN UPPER(TRIM(status)) = 'IN PROGRESS' THEN grand_total ELSE 0 END), 0) AS pending_total,
                           COUNT(*) AS total_records
                    FROM payments
                    WHERE payment_datetime IS NOT NULL
                    GROUP BY YEAR(payment_datetime), MONTH(payment_datetime)
                    ORDER BY pay_year DESC, pay_month ASC";

            $result = $this->conn->query($sql);
            if ($result) {
                while ($row = $result->fetch_assoc()) {
                    $yr = (int)($row['pay_year'] ?? 0);
                    $mo = (int)($row['pay_month'] ?? 0);
                    if ($yr < 1970 || $mo < 1 || $mo > 12) {
                        continue;
                    }
                    $yearsSet[$yr] = true;
                    $yearsSet[$yr - 1] = true;
                    $ymKey = sprintf('%04d-%02d', $yr, $mo);
                    $availableMonthsMap[$ymKey] = true;
                    $rawRows[$yr][$mo] = [
                        'paid_revenue' => round((float)($row['paid_revenue'] ?? 0), 2),
                        'paid_count' => (int)($row['paid_count'] ?? 0),
                        'void_total' => round((float)($row['void_total'] ?? 0), 2),
                        'void_count' => (int)($row['void_count'] ?? 0),
                        'pending_total' => round((float)($row['pending_total'] ?? 0), 2),
                        'pending_count' => (int)($row['pending_count'] ?? 0),
                        'total_records' => (int)($row['total_records'] ?? 0),
                    ];
                }
            }
        }

        $years = array_keys($yearsSet);
        rsort($years, SORT_NUMERIC);

        $byYear = [];
        foreach ($years as $yr) {
            $byYear[(string)$yr] = [];
            for ($m = 1; $m <= 12; $m++) {
                $byYear[(string)$yr][(string)$m] = $rawRows[$yr][$m] ?? $emptyMonth();
            }
        }

        $availableMonths = array_keys($availableMonthsMap);
        rsort($availableMonths, SORT_STRING);

        return [
            'current_year' => $currentYear,
            'current_month' => $currentMonth,
            'current_year_month' => sprintf('%04d-%02d', $currentYear, $currentMonth),
            'years' => $years,
            'by_year' => $byYear,
            'available_months' => $availableMonths,
        ];
    }

}
