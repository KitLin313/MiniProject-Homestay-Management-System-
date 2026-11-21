<?php
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

require_once(__DIR__ . "/../config/db/database.php");

// Set role to admin for the admin room management console
$_SESSION["role"] = "admin";
if (empty($_SESSION["name"])) {
    $_SESSION["name"] = "Admin Supervisor";
}
if (empty($_SESSION["email"])) {
    $_SESSION["email"] = "admin@goldenhomestay.com";
}
$_SESSION["log_in"] = true;

$currentPage = "admin_rooms";

include(__DIR__ . "/../views/admin_rooms_page.php");
?>
