<?php
    if(session_status() == PHP_SESSION_NONE){
        session_start();
        
        /* start from no login */
        $_SESSION["log_in"] = false;
    }

    require_once(__DIR__ . "/../config/db/database.php");

    /* Testing */
    $sql = 'Select user_id, name, email, role FROM USERS where user_id = "1";';

    $result = mysqli_query($conn, $sql);

    $row = mysqli_fetch_assoc($result);

    $_SESSION["user_id"] = $row["user_id"] ?? 4;
    $_SESSION["role"] = $row["role"] ?? "customer";
    $_SESSION["name"] = $row["name"] ?? "Alex Tan";
    $_SESSION["email"] = $row["email"] ?? "alex.tan@gmail.com";
    $_SESSION["log_in"] = true;

    $page = $_GET['page'] ?? 'rooms';

    if ($page === 'home') {
        include(__DIR__ . "/../views/home_page.php");
    } elseif ($page === 'admin_rooms') {
        $_SESSION["role"] = "admin";
        include(__DIR__ . "/../views/admin_rooms_page.php");
    } else {
        include(__DIR__ . "/../views/room_page.php");
    }
?>