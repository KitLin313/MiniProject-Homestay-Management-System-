<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once(__DIR__ . "/../config/db/database.php");

// Checkout is entered from a Reserve action with room and stay details.
// Keep a short-lived session marker so the checkout form can POST back here.
$isCheckoutPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
if (!$isCheckoutPost) {
    $hasReserveDetails = !empty($_GET['room_id']) || !empty($_GET['rooms']);
    if (!$hasReserveDetails) {
        header("Location: /Mini_Project/Homestay/public/index.php?page=rooms");
        exit;
    }
    $_SESSION['checkout_access'] = true;
} elseif (empty($_SESSION['checkout_access'])) {
    header("Location: /Mini_Project/Homestay/public/index.php?page=rooms");
    exit;
} else {
    unset($_SESSION['checkout_access']);
}

// Guests cannot proceed directly through checkout without logging in
if (empty($_SESSION["log_in"]) || empty($_SESSION["user_id"])) {
    $queryString = $_SERVER['QUERY_STRING'] ?? '';
    $redirectUrl = '/Mini_Project/Homestay/public/index.php?page=rooms&auth=required' . ($queryString ? '&' . $queryString : '');
    header("Location: " . $redirectUrl);
    exit;
}

$currentPage = 'checkout';
include(__DIR__ . '/../views/checkout_page.php');
