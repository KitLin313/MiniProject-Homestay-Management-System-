<?php
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

require_once(__DIR__ . "/../config/db/database.php");
require_once(__DIR__ . "/../app/helper/AuthGuard.php");
require_admin('admin_reservations', false, $conn ?? null);

$currentPage = "admin_reservations";

include(__DIR__ . "/../views/admin_reservations_page.php");
?>
