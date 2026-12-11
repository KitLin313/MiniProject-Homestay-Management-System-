<?php
/**
 * Shared authentication and authorization guard for admin-only entry points and APIs.
 */

if (!function_exists('require_admin')) {
    /**
     * Require an authenticated administrator session confirmed against `users` and `admin` tables.
     *
     * @param string $loginTarget Optional login redirect target key (e.g. 'admin_rooms', 'admin_reservations').
     * @param bool $jsonResponse Return JSON 401/403 responses instead of redirecting or printing plain text.
     * @param mysqli|null $dbConnection Optional database connection override.
     * @return string Verified `admin.admin_id` for the current administrator.
     */
    function require_admin(string $loginTarget = '', bool $jsonResponse = false, ?mysqli $dbConnection = null): string {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $loggedIn = !empty($_SESSION['log_in']) && $_SESSION['log_in'] === true;
        $role = strtolower(trim((string)($_SESSION['role'] ?? '')));
        $userId = trim((string)($_SESSION['user_id'] ?? ''));

        if (!$loggedIn || $role !== 'admin' || $userId === '') {
            if ($jsonResponse) {
                http_response_code($loggedIn ? 403 : 401);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode([
                    'status' => 'error',
                    'success' => false,
                    'message' => $loggedIn
                        ? 'Unauthorized: Administrator privileges are required.'
                        : 'Authentication required: Please sign in as an administrator.'
                ], JSON_PRETTY_PRINT);
                exit;
            }

            if ($loggedIn && $role !== 'admin') {
                http_response_code(403);
                exit('Forbidden: Administrator privileges are required.');
            }

            $loginUrl = '/Mini_Project/Homestay/public/login.php';
            if ($loginTarget !== '') {
                $loginUrl .= '?target=' . rawurlencode($loginTarget);
            }
            header('Location: ' . $loginUrl);
            exit;
        }

        if ($dbConnection === null) {
            global $conn;
            if (!isset($conn) || !($conn instanceof mysqli)) {
                require_once(__DIR__ . '/../../config/db/database.php');
            }
            $dbConnection = $conn ?? null;
        }

        $adminRow = null;
        if ($dbConnection instanceof mysqli) {
            $stmt = $dbConnection->prepare(
                "SELECT a.admin_id, u.role, u.status
                 FROM admin a
                 JOIN users u ON u.user_id = a.user_id
                 WHERE a.user_id = ?
                 LIMIT 1"
            );
            if ($stmt) {
                $stmt->bind_param('s', $userId);
                if ($stmt->execute()) {
                    $adminRow = $stmt->get_result()->fetch_assoc();
                }
                $stmt->close();
            }
        }

        $dbRole = strtolower(trim((string)($adminRow['role'] ?? '')));
        $dbStatus = (int)($adminRow['status'] ?? 0);
        $adminId = trim((string)($adminRow['admin_id'] ?? ''));

        if (!$adminRow || $adminId === '' || $dbRole !== 'admin' || $dbStatus !== 1) {
            if ($jsonResponse) {
                http_response_code(403);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode([
                    'status' => 'error',
                    'success' => false,
                    'message' => 'This account does not have an active administrator profile.'
                ], JSON_PRETTY_PRINT);
                exit;
            }

            http_response_code(403);
            exit('This account does not have an administrator profile.');
        }

        return $adminId;
    }
}
