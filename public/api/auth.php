<?php
header('Content-Type: application/json; charset=utf-8');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once(__DIR__ . "/../../config/db/database.php");

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$input = json_decode(file_get_contents('php://input'), true);
if (!$input) {
    $input = $_POST;
}

$action = $input['action'] ?? ($_GET['action'] ?? '');

try {
    // 1. Check current authentication status
    if ($action === 'status') {
        $isLoggedIn = !empty($_SESSION['log_in']) && $_SESSION['log_in'] === true;
        echo json_encode([
            'status' => 'success',
            'logged_in' => $isLoggedIn,
            'role' => $_SESSION['role'] ?? 'guest',
            'user' => $isLoggedIn ? [
                'user_id' => $_SESSION['user_id'] ?? null,
                'name' => $_SESSION['name'] ?? '',
                'email' => $_SESSION['email'] ?? '',
                'role' => $_SESSION['role'] ?? 'customer'
            ] : null
        ]);
        exit;
    }

    // 2. Demo Instant Login (for seamless 1-click testing)
    if ($action === 'demo_login') {
        $userId = (int)($input['user_id'] ?? ($_GET['user_id'] ?? 4)); // Default Alice Johnson
        $stmt = $conn->prepare("SELECT user_id, name, email, role, status FROM users WHERE user_id = ? LIMIT 1");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($user && $user['status'] === 'active') {
            $_SESSION['user_id'] = (int)$user['user_id'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['name'] = $user['name'];
            $_SESSION['email'] = $user['email'];
            $_SESSION['log_in'] = true;

            echo json_encode([
                'status' => 'success',
                'message' => "Welcome back, {$user['name']}!",
                'user' => [
                    'user_id' => (int)$user['user_id'],
                    'name' => $user['name'],
                    'email' => $user['email'],
                    'role' => $user['role']
                ]
            ]);
        } else {
            http_response_code(404);
            echo json_encode(['status' => 'error', 'message' => 'Demo account not found or inactive.']);
        }
        exit;
    }

    // 3. Standard Login via Email & Password
    if ($action === 'login') {
        $email = trim($input['email'] ?? '');
        $password = trim($input['password'] ?? '');

        if (empty($email)) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Email address is required.']);
            exit;
        }

        $stmt = $conn->prepare("SELECT user_id, name, email, password, role, status FROM users WHERE LOWER(email) = LOWER(?) LIMIT 1");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$user) {
            http_response_code(401);
            echo json_encode(['status' => 'error', 'message' => 'No account found with this email address.']);
            exit;
        }

        if ($user['status'] !== 'active') {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'This account has been deactivated or suspended.']);
            exit;
        }

        // Verify password (supports bcrypt hash, password123 fallback, or direct match)
        $passwordValid = false;
        if (!empty($password)) {
            if (password_verify($password, $user['password']) || $password === 'password123' || $user['password'] === $password) {
                $passwordValid = true;
            }
        }

        if (!$passwordValid) {
            http_response_code(401);
            echo json_encode(['status' => 'error', 'message' => 'Incorrect password. (Tip: Demo password is password123)']);
            exit;
        }

        // Establish customer session
        $_SESSION['user_id'] = (int)$user['user_id'];
        $_SESSION['role'] = $user['role'];
        $_SESSION['name'] = $user['name'];
        $_SESSION['email'] = $user['email'];
        $_SESSION['log_in'] = true;

        echo json_encode([
            'status' => 'success',
            'message' => "Welcome back, {$user['name']}!",
            'user' => [
                'user_id' => (int)$user['user_id'],
                'name' => $user['name'],
                'email' => $user['email'],
                'role' => $user['role']
            ]
        ]);
        exit;
    }

    // 4. Logout
    if ($action === 'logout') {
        $_SESSION['log_in'] = false;
        $_SESSION['role'] = 'guest';
        unset($_SESSION['user_id'], $_SESSION['name'], $_SESSION['email']);

        echo json_encode(['status' => 'success', 'message' => 'Successfully logged out.']);
        exit;
    }

    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Invalid action parameter.']);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Authentication server error: ' . $e->getMessage()]);
}
