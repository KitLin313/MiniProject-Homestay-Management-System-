<?php
date_default_timezone_set('Asia/Kuala_Lumpur');
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$_SESSION['role'] = 'admin';
$_SESSION['log_in'] = true;
$_SESSION['name'] = $_SESSION['name'] ?? 'Admin Supervisor';
$_SESSION['email'] = $_SESSION['email'] ?? 'admin@goldenhomestay.com';
require_once(__DIR__ . '/../config/db/database.php');
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['payment_id'], $_POST['decision'])) {
    $paymentId = trim((string)$_POST['payment_id']);
    $rawDecision = trim((string)$_POST['decision']);
    $decision = $rawDecision === 'approve' ? 'VOID' : ($rawDecision === 'reject' ? 'PAID' : '');
    if ($paymentId !== '' && $decision !== '') {
        $stmt = $conn->prepare("UPDATE payments SET status = ? WHERE payment_id = ? AND status = 'IN PROGRESS'");
        if ($stmt) {
            $stmt->bind_param('ss', $decision, $paymentId);
            $stmt->execute();
            if ($stmt->affected_rows === 1) {
                $_SESSION['payments_notice'] = $decision === 'VOID'
                    ? [
                        'type' => 'success',
                        'title' => 'Refund Approved',
                        'message' => "Refund for {$paymentId} has been approved and recorded as VOID."
                    ]
                    : [
                        'type' => 'error',
                        'title' => 'Refund Rejected',
                        'message' => "Refund request for {$paymentId} has been rejected. Payment status remains PAID."
                    ];
            } else {
                $_SESSION['payments_notice'] = [
                    'type' => 'warning',
                    'title' => 'Already Reviewed',
                    'message' => "Refund request for {$paymentId} has already been reviewed."
                ];
            }
            $stmt->close();
        } else {
            $_SESSION['payments_notice'] = [
                'type' => 'error',
                'title' => 'Update Failed',
                'message' => 'Unable to process the refund decision. Please try again.'
            ];
        }
    } else {
        $_SESSION['payments_notice'] = [
            'type' => 'error',
            'title' => 'Invalid Request',
            'message' => 'Invalid payment identifier or refund decision.'
        ];
    }
    header('Location: /Mini_Project/Homestay/public/admin_payments.php');
    exit;
}
$paymentsNotice = $_SESSION['payments_notice'] ?? null;
unset($_SESSION['payments_notice']);
$currentPage = 'admin_payments';
include(__DIR__ . '/../views/admin_payments_page.php');
