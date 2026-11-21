<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once(__DIR__ . "/../config/db/database.php");

if (empty($_SESSION["user_id"])) {
    $sql = 'SELECT user_id, name, email, role FROM users WHERE user_id = 4;';
    $result = mysqli_query($conn, $sql);
    if ($result && $row = mysqli_fetch_assoc($result)) {
        $_SESSION["user_id"] = $row["user_id"];
        $_SESSION["role"] = $row["role"];
        $_SESSION["name"] = $row["name"];
        $_SESSION["email"] = $row["email"];
        $_SESSION["log_in"] = true;
    } else {
        $_SESSION["user_id"] = 4;
        $_SESSION["role"] = "customer";
        $_SESSION["name"] = "Alex Tan";
        $_SESSION["email"] = "alex.tan@gmail.com";
        $_SESSION["log_in"] = true;
    }
}

$currentPage = 'checkout';
include(__DIR__ . '/../views/checkout_page.php');
