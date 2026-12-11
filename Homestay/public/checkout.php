<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once(__DIR__ . "/../config/db/database.php");
require_once(__DIR__ . "/../app/helper/SchemaHelper.php");

$isCheckoutPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$isLoggedIn = !empty($_SESSION["log_in"]) && $_SESSION["log_in"] === true;
$sessionRole = strtolower(trim((string)($_SESSION["role"] ?? "")));

// Admin and Staff accounts cannot access checkout or create reservations
if ($isLoggedIn && $sessionRole !== 'customer') {
    unset($_SESSION['checkout_access']);
    if ($isCheckoutPost) {
        http_response_code(403);
        exit('Forbidden: Only customer accounts can make reservations.');
    }
    header("Location: /Mini_Project/Homestay/public/index.php?page=rooms&booking_restricted=1");
    exit;
}

// Guests cannot proceed directly through checkout without logging in
if (!$isLoggedIn || empty($_SESSION["user_id"])) {
    $queryString = $_SERVER['QUERY_STRING'] ?? '';
    $redirectUrl = '/Mini_Project/Homestay/public/login.php?target=checkout' . ($queryString ? '&' . $queryString : '');
    header("Location: " . $redirectUrl);
    exit;
}

// Ensure customer has updated both phone number and temporary password before booking
$normalizedCheckoutUserId = SchemaHelper::normalizeUserId($_SESSION['user_id'], '');
$checkoutSetupStatus = ($conn instanceof mysqli)
    ? SchemaHelper::getReservationSetupStatus($conn, $normalizedCheckoutUserId)
    : ['ready' => true];
if (empty($checkoutSetupStatus['ready'])) {
    unset($_SESSION['checkout_access']);
    $_SESSION['profile_setup_notice'] = $checkoutSetupStatus;
    header("Location: /Mini_Project/Homestay/public/profile.php?setup_required=1");
    exit;
}

// Checkout is entered from a Reserve action with room and stay details.
// Keep a short-lived session marker so the checkout form can POST back here.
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

$currentPage = 'checkout';
include(__DIR__ . '/../views/checkout_page.php');
