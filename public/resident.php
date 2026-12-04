<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once(__DIR__ . "/../config/db/database.php");

// Guests must log in to view their resident bookings and portal
if (empty($_SESSION["log_in"]) || empty($_SESSION["user_id"])) {
    header("Location: /Mini_Project/Homestay/public/index.php?page=rooms&auth=required&target=resident");
    exit;
}

$currentPage = 'resident';
include(__DIR__ . '/../views/resident_page.php');
