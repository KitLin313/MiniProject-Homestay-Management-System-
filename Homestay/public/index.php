<?php
    if(session_status() == PHP_SESSION_NONE){
        session_start();
    }

    require_once(__DIR__ . "/../config/db/database.php");
    require_once(__DIR__ . "/../app/helper/AuthGuard.php");

    // Handle logout action
    if (isset($_GET['action']) && $_GET['action'] === 'logout') {
        $_SESSION['log_in'] = false;
        $_SESSION['role'] = 'guest';
        unset($_SESSION['user_id'], $_SESSION['name'], $_SESSION['email']);
        $redirect = $_GET['redirect'] ?? '/Mini_Project/Homestay/public/index.php';
        header("Location: " . $redirect);
        exit;
    }
    
    // Initialize guest state if no session exists
    if (!isset($_SESSION["log_in"])) {
        $_SESSION["log_in"] = false;
        $_SESSION["role"] = "guest";
        $_SESSION["user_id"] = null;
        $_SESSION["name"] = "Guest";
        $_SESSION["email"] = "";
    }

    $page = $_GET['page'] ?? 'home';

    $adminPageViews = [
        'admin_rooms' => __DIR__ . '/../views/admin_rooms_page.php',
        'admin_reservations' => __DIR__ . '/../views/admin_reservations_page.php',
        'admin_payments' => __DIR__ . '/../views/admin_payments_page.php',
    ];

    if ($page === 'home') {
        include(__DIR__ . "/../views/home_page.php");
    } elseif ($page === 'login' || $page === 'register') {
        $loginUrl = '/Mini_Project/Homestay/public/login.php' . ($page === 'register' ? '?tab=register' : '');
        header("Location: " . $loginUrl);
        exit;
    } elseif (isset($adminPageViews[$page])) {
        require_admin($page, false, $conn ?? null);
        $currentPage = $page;
        include($adminPageViews[$page]);
    } else {
        include(__DIR__ . "/../views/room_page.php");
    }
?>
