<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once(__DIR__ . '/../config/db/database.php');
require_once(__DIR__ . '/../app/repository/AdminLeaveRepository.php');

if (empty($_SESSION['log_in']) || $_SESSION['log_in'] !== true || strtolower(trim((string)($_SESSION['role'] ?? ''))) !== 'admin' || empty($_SESSION['user_id'])) {
    http_response_code(403);
    exit('Forbidden');
}

try {
    $repository = new AdminLeaveRepository($conn);
    if (!$repository->getAdminIdByUserId(trim((string)$_SESSION['user_id']))) {
        http_response_code(403);
        exit('Forbidden');
    }
    $storedPath = $repository->getLeaveAttachment(trim((string)($_GET['leave_id'] ?? '')));
    if (!$storedPath || strpos($storedPath, 'private/leave_docs/') !== 0) {
        http_response_code(404);
        exit('Document not found');
    }
    $filename = basename($storedPath);
    $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    $mimeTypes = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'png' => 'image/png'];
    $filePath = dirname(__DIR__) . '/private/leave_docs/' . $filename;
    if (!isset($mimeTypes[$extension]) || !is_file($filePath)) {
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
