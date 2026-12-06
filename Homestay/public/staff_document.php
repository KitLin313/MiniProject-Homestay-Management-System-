<?php
if (session_status() === PHP_SESSION_NONE) session_start();

require_once(__DIR__ . "/../config/db/database.php");
require_once(__DIR__ . "/../app/repository/StaffRepository.php");

if (empty($_SESSION['log_in']) || $_SESSION['log_in'] !== true || strtolower((string)($_SESSION['role'] ?? '')) !== 'staff') {
    http_response_code(403);
    exit('Forbidden');
}

try {
    $repository = new StaffRepository($conn);
    $profile = $repository->getStaffByUserId(trim((string)($_SESSION['user_id'] ?? '')));
    $storedPath = $profile ? $repository->getLeaveAttachment(trim((string)($_GET['leave_id'] ?? '')), $profile->get_staff_id()) : null;
    if (!$storedPath || strpos($storedPath, 'private/leave_docs/') !== 0) {
        http_response_code(404);
        exit('Document not found');
    }

    $filename = basename($storedPath);
    $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    $mimeTypes = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'png' => 'image/png'];
    if (!isset($mimeTypes[$extension])) {
        http_response_code(404);
        exit('Document not found');
    }
    $filePath = dirname(__DIR__) . '/private/leave_docs/' . $filename;
    if (!is_file($filePath)) {
        http_response_code(404);
        exit('Document not found');
    }

    header('Content-Type: ' . $mimeTypes[$extension]);
    header('Content-Length: ' . filesize($filePath));
    header('Content-Disposition: inline; filename="' . $filename . '"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store, max-age=0');
    readfile($filePath);
} catch (Throwable $e) {
    http_response_code(500);
    exit('Unable to load document');
}
