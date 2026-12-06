<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once(__DIR__ . "/../config/db/database.php");

// Guests must log in to access their profile & security settings
if (empty($_SESSION["log_in"]) || empty($_SESSION["user_id"])) {
    header("Location: /Mini_Project/Homestay/public/index.php?page=rooms&auth=required&target=profile");
    exit;
}

$currentPage = 'profile';
include(__DIR__ . '/../views/profile_page.php');
