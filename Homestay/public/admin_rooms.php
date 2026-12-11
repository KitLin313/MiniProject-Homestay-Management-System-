<?php
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

require_once(__DIR__ . "/../config/db/database.php");
require_once(__DIR__ . "/../app/helper/AuthGuard.php");
require_admin('admin_rooms', false, $conn ?? null);

$currentPage = "admin_rooms";

include(__DIR__ . "/../views/admin_rooms_page.php");
?>
