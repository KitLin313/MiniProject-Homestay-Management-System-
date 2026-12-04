<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once(__DIR__ . "/../config/db/database.php");

// Guests cannot proceed directly through checkout without logging in
if (empty($_SESSION["log_in"]) || empty($_SESSION["user_id"])) {
    $queryString = $_SERVER['QUERY_STRING'] ?? '';
    $redirectUrl = '/Mini_Project/Homestay/public/index.php?page=rooms&auth=required' . ($queryString ? '&' . $queryString : '');
    header("Location: " . $redirectUrl);
    exit;
}

$currentPage = 'checkout';
include(__DIR__ . '/../views/checkout_page.php');
