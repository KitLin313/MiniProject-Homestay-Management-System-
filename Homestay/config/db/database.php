<?php
    require_once(__DIR__ . "/../../app/helper/EnvHelper.php");

    $db_server = EnvHelper::get('DB_HOST', 'localhost');
    $db_user = EnvHelper::get('DB_USER', 'root');
    $db_passwd = EnvHelper::get('DB_PASS', '');
    $db_name = EnvHelper::get('DB_NAME', 'hostel_management_db');
    $db_port = (int) EnvHelper::get('DB_PORT', '3306');
    $conn = null;

    try{
        $conn = mysqli_connect($db_server, $db_user, $db_passwd, $db_name, $db_port);
    }
    catch(mysqli_sql_exception){
        $conn = null;
        echo "Could not connect! <br>";
    }
?>