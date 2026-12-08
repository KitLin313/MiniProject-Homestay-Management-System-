<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once(__DIR__ . "/../config/db/database.php");

$isLoggedIn = !empty($_SESSION["log_in"]) && $_SESSION["log_in"] === true && !empty($_SESSION["user_id"]);
if ($isLoggedIn) {
    $role = strtolower(trim((string)($_SESSION["role"] ?? "customer")));
    $redirect = trim((string)($_GET["redirect"] ?? ""));
    if ($redirect !== "" && strpos($redirect, "/Mini_Project/Homestay/") === 0) {
        header("Location: " . $redirect);
        exit;
    }
    if ($role === "admin") {
        header("Location: /Mini_Project/Homestay/public/admin_rooms.php");
        exit;
    }
    if ($role === "staff") {
        header("Location: /Mini_Project/Homestay/public/staff.php");
        exit;
    }
    header("Location: /Mini_Project/Homestay/public/resident.php");
    exit;
}

$currentPage = "login";
include(__DIR__ . "/../views/login_page.php");
