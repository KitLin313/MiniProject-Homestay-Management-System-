<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once(__DIR__ . "/../config/db/database.php");

// Guests must log in to access their profile & security settings
if (empty($_SESSION["log_in"]) || empty($_SESSION["user_id"])) {
    header("Location: /Mini_Project/Homestay/public/login.php?target=profile");
    exit;
}

$role = strtolower(trim((string)($_SESSION["role"] ?? "")));
if ($role !== 'customer') {
    if ($role === 'admin') {
        header("Location: /Mini_Project/Homestay/public/admin_rooms.php");
    } elseif ($role === 'staff') {
        header("Location: /Mini_Project/Homestay/public/staff.php");
    } else {
        header("Location: /Mini_Project/Homestay/public/index.php?page=home");
    }
    exit;
}

$currentPage = 'profile';
include(__DIR__ . '/../views/profile_page.php');
