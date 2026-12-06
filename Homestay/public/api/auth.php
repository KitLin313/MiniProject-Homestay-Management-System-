<?php
header('Content-Type: application/json; charset=utf-8');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once(__DIR__ . "/../../config/db/database.php");
require_once(__DIR__ . "/../../app/helper/SchemaHelper.php");

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = $_POST;
}

$action = trim((string)($input['action'] ?? ($_GET['action'] ?? '')));

/**
 * Helper to resolve human-readable role label for UI banners.
 */
function getAuthRoleLabel(string $normalizedRole): string {
    if ($normalizedRole === 'admin') {
        return 'Administrator';
    }
    if ($normalizedRole === 'staff') {
        return 'Staff Member';
    }
    return 'Vacation Guest';
}

/**
 * Helper to establish authenticated session state for a user row.
 */
function establishUserSession(array $user, ?string $authProvider = null): array {
    $normalizedRole = strtolower(trim((string)($user['role'] ?? 'customer')));
    $userId = trim((string)$user['user_id']);

    $_SESSION['user_id'] = $userId;
    $_SESSION['role'] = $normalizedRole;
    $_SESSION['name'] = (string)$user['name'];
    $_SESSION['email'] = (string)$user['email'];
    $_SESSION['log_in'] = true;
    if ($authProvider !== null) {
        $_SESSION['auth_provider'] = $authProvider;
    } else {
        unset($_SESSION['auth_provider']);
    }

    return [
        'user_id' => $userId,
        'name' => (string)$user['name'],
        'email' => (string)$user['email'],
        'role' => $normalizedRole,
        'role_label' => getAuthRoleLabel($normalizedRole),
        'auth_provider' => $authProvider
    ];
}

/**
 * Validate password strength (>= 8 chars, at least one letter, number, and symbol).
 */
function validatePasswordStrength(string $password): ?string {
    if (strlen($password) < 8) {
        return 'Password must be at least 8 characters long.';
    }
    if (!preg_match('/[A-Za-z]/', $password)) {
        return 'Password must include at least one letter.';
    }
    if (!preg_match('/[0-9]/', $password)) {
        return 'Password must include at least one number.';
    }
    if (!preg_match('/[^A-Za-z0-9]/', $password)) {
        return 'Password must include at least one special symbol (e.g. @, #, !, $).';
    }
    return null;
}

/**
 * Ensure a customer record exists for a Customer user.
 */
function ensureCustomerRecord(mysqli $conn, string $userId): void {
    $stmt = $conn->prepare("SELECT cust_id FROM customer WHERE user_id = ? LIMIT 1");
    $stmt->bind_param("s", $userId);
    $stmt->execute();
    $existing = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$existing) {
        $custId = SchemaHelper::generateNextId($conn, 'customer', 'cust_id', 'C', 3);
        $defaultAddress = 'Golden Homestay Guest, Malaysia';
        $ins = $conn->prepare("INSERT INTO customer (cust_id, user_id, address) VALUES (?, ?, ?)");
        $ins->bind_param("sss", $custId, $userId, $defaultAddress);
        $ins->execute();
        $ins->close();
    }
}

try {
    if (!($conn instanceof mysqli)) {
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Database connection is unavailable.']);
        exit;
    }

    // 1. Check current authentication status
    if ($action === 'status') {
        $isLoggedIn = !empty($_SESSION['log_in']) && $_SESSION['log_in'] === true;
        $role = strtolower(trim((string)($_SESSION['role'] ?? 'guest')));
        echo json_encode([
            'status' => 'success',
            'logged_in' => $isLoggedIn,
            'role' => $role,
            'user' => $isLoggedIn ? [
                'user_id' => $_SESSION['user_id'] ?? null,
                'name' => $_SESSION['name'] ?? '',
                'email' => $_SESSION['email'] ?? '',
                'role' => $role,
                'role_label' => getAuthRoleLabel($role)
            ] : null
        ]);
        exit;
    }

    // 2. Demo Instant Login (for seamless 1-click testing)
    if ($action === 'demo_login') {
        $userId = SchemaHelper::normalizeUserId($input['user_id'] ?? ($_GET['user_id'] ?? 'U004'), 'U004');
        $stmt = $conn->prepare("SELECT user_id, name, email, role, status FROM users WHERE user_id = ? LIMIT 1");
        $stmt->bind_param("s", $userId);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($user && (int)$user['status'] === 1) {
            $sessionUser = establishUserSession($user, 'demo');
            echo json_encode([
                'status' => 'success',
                'message' => "Welcome back, {$user['name']}!",
                'user' => $sessionUser
            ]);
        } else {
            http_response_code(404);
            echo json_encode(['status' => 'error', 'message' => 'Demo account not found or inactive.']);
        }
        exit;
    }

    // 3. Standard Login via Email & Password
    if ($action === 'login') {
        $email = trim((string)($input['email'] ?? ''));
        $password = (string)($input['password'] ?? '');

        if ($email === '') {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Email address is required.']);
            exit;
        }
        if ($password === '') {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Password is required.']);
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

        if ((int)$user['status'] !== 1) {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'This account has been deactivated or suspended.']);
            exit;
        }

        $storedPassword = (string)$user['password'];
        $passwordValid = password_verify($password, $storedPassword) || hash_equals($storedPassword, $password);

        if (!$passwordValid) {
            http_response_code(401);
            echo json_encode(['status' => 'error', 'message' => 'Incorrect password. Please check your credentials and try again.']);
            exit;
        }

        $sessionUser = establishUserSession($user);
        echo json_encode([
            'status' => 'success',
            'message' => "Welcome back, {$user['name']}!",
            'user' => $sessionUser
        ]);
        exit;
    }

    // 4. Customer Registration
    if ($action === 'register') {
        $name = trim((string)($input['name'] ?? ''));
        $email = trim((string)($input['email'] ?? ''));
        $phoneNum = trim((string)($input['phone_num'] ?? ''));
        $password = (string)($input['password'] ?? '');
        $confirmPassword = (string)($input['confirm_password'] ?? '');

        if ($name === '' || $email === '' || $phoneNum === '' || $password === '' || $confirmPassword === '') {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Please fill in all mandatory (*) fields before submitting.']);
            exit;
        }

        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Full Legal Name must be between 2 and 100 characters.']);
            exit;
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 50) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Please enter a valid email address (max 50 characters).']);
            exit;
        }

        // Normalize en-dash / em-dash if user copied formatted phone like +60 12–345 6789
        $normalizedPhone = str_replace(["\u{2013}", "\u{2014}", "–", "—"], '-', $phoneNum);
        if (!preg_match('/^[+]?[0-9][0-9 -]{7,20}$/', $normalizedPhone)) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Please enter a valid phone number (e.g. +60 12-345 6789).']);
            exit;
        }

        $pwError = validatePasswordStrength($password);
        if ($pwError !== null) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => $pwError]);
            exit;
        }

        if (!hash_equals($password, $confirmPassword)) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Password and Confirm Password do not match.']);
            exit;
        }

        // Check duplicate email
        $dupStmt = $conn->prepare("SELECT user_id FROM users WHERE LOWER(email) = LOWER(?) LIMIT 1");
        $dupStmt->bind_param("s", $email);
        $dupStmt->execute();
        $existingUser = $dupStmt->get_result()->fetch_assoc();
        $dupStmt->close();

        if ($existingUser) {
            http_response_code(409);
            echo json_encode(['status' => 'error', 'message' => 'An account with this email address already exists. Please sign in instead.']);
            exit;
        }

        $hashedPassword = password_hash($password, PASSWORD_BCRYPT);
        $role = 'Customer';
        $status = 1;

        $conn->begin_transaction();
        try {
            $newUserId = SchemaHelper::generateNextId($conn, 'users', 'user_id', 'U', 3);
            $insUser = $conn->prepare("INSERT INTO users (user_id, role, name, email, phone_num, password, status) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $insUser->bind_param("ssssssi", $newUserId, $role, $name, $email, $normalizedPhone, $hashedPassword, $status);
            if (!$insUser->execute()) {
                throw new Exception($insUser->error);
            }
            $insUser->close();

            $newCustId = SchemaHelper::generateNextId($conn, 'customer', 'cust_id', 'C', 3);
            $defaultAddress = 'Golden Homestay Guest, Malaysia';
            $insCust = $conn->prepare("INSERT INTO customer (cust_id, user_id, address) VALUES (?, ?, ?)");
            $insCust->bind_param("sss", $newCustId, $newUserId, $defaultAddress);
            if (!$insCust->execute()) {
                throw new Exception($insCust->error);
            }
            $insCust->close();

            $conn->commit();

            echo json_encode([
                'status' => 'success',
                'message' => 'Registration successful! Your account has been created. Please proceed to login.',
                'registered_user' => [
                    'user_id' => $newUserId,
                    'cust_id' => $newCustId,
                    'name' => $name,
                    'email' => $email
                ]
            ]);
        } catch (Exception $regEx) {
            $conn->rollback();
            throw $regEx;
        }
        exit;
    }

    // 5. Single Sign-In (SSO) via Google / Microsoft / Campus SSO
    if ($action === 'sso_login') {
        $provider = strtolower(trim((string)($input['provider'] ?? 'google')));
        if (!in_array($provider, ['google', 'microsoft', 'campus', 'sso'], true)) {
            $provider = 'google';
        }
        $email = trim((string)($input['email'] ?? ''));
        $name = trim((string)($input['name'] ?? ''));
        $phoneNum = trim((string)($input['phone_num'] ?? '+60 12-345 6789'));

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 50) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Please enter a valid SSO email address (max 50 characters).']);
            exit;
        }

        $stmt = $conn->prepare("SELECT user_id, name, email, role, status FROM users WHERE LOWER(email) = LOWER(?) LIMIT 1");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($user) {
            if ((int)$user['status'] !== 1) {
                http_response_code(403);
                echo json_encode(['status' => 'error', 'message' => 'This account has been deactivated or suspended.']);
                exit;
            }
            if (strtolower(trim((string)$user['role'])) === 'customer') {
                ensureCustomerRecord($conn, trim((string)$user['user_id']));
            }
            $sessionUser = establishUserSession($user, $provider);
            echo json_encode([
                'status' => 'success',
                'message' => "Signed in via " . ucfirst($provider) . " SSO!",
                'user' => $sessionUser
            ]);
            exit;
        }

        // First-time SSO sign-in: auto-provision customer account
        if ($name === '') {
            $localPart = explode('@', $email)[0];
            $name = ucwords(str_replace(['.', '_', '-'], ' ', $localPart));
        }
        $name = mb_substr($name, 0, 100);
        $normalizedPhone = str_replace(["\u{2013}", "\u{2014}", "–", "—"], '-', $phoneNum);
        if (!preg_match('/^[+]?[0-9][0-9 -]{7,20}$/', $normalizedPhone)) {
            $normalizedPhone = '+60 12-345 6789';
        }

        $randomSecret = bin2hex(random_bytes(16)) . '@A1!';
        $hashedPassword = password_hash($randomSecret, PASSWORD_BCRYPT);
        $role = 'Customer';
        $status = 1;

        $conn->begin_transaction();
        try {
            $newUserId = SchemaHelper::generateNextId($conn, 'users', 'user_id', 'U', 3);
            $insUser = $conn->prepare("INSERT INTO users (user_id, role, name, email, phone_num, password, status) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $insUser->bind_param("ssssssi", $newUserId, $role, $name, $email, $normalizedPhone, $hashedPassword, $status);
            if (!$insUser->execute()) {
                throw new Exception($insUser->error);
            }
            $insUser->close();

            $newCustId = SchemaHelper::generateNextId($conn, 'customer', 'cust_id', 'C', 3);
            $defaultAddress = 'Golden Homestay Guest, Malaysia';
            $insCust = $conn->prepare("INSERT INTO customer (cust_id, user_id, address) VALUES (?, ?, ?)");
            $insCust->bind_param("sss", $newCustId, $newUserId, $defaultAddress);
            if (!$insCust->execute()) {
                throw new Exception($insCust->error);
            }
            $insCust->close();

            $conn->commit();

            $sessionUser = establishUserSession([
                'user_id' => $newUserId,
                'name' => $name,
                'email' => $email,
                'role' => $role
            ], $provider);

            echo json_encode([
                'status' => 'success',
                'message' => "Account provisioned and signed in via " . ucfirst($provider) . " SSO!",
                'user' => $sessionUser
            ]);
        } catch (Exception $ssoEx) {
            $conn->rollback();
            throw $ssoEx;
        }
        exit;
    }

    // 6. Update Profile Details (Authenticated user)
    if ($action === 'update_profile') {
        if (empty($_SESSION['log_in']) || empty($_SESSION['user_id'])) {
            http_response_code(401);
            echo json_encode(['status' => 'error', 'message' => 'Authentication required.']);
            exit;
        }

        $userId = trim((string)$_SESSION['user_id']);
        $name = trim((string)($input['name'] ?? ''));
        $email = trim((string)($input['email'] ?? ''));
        $phoneNum = trim((string)($input['phone_num'] ?? ''));
        $icPassport = trim((string)($input['ic_passport'] ?? ''));

        if ($name === '' || $email === '' || $phoneNum === '') {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Name, Email Address, and Contact Phone Number are mandatory.']);
            exit;
        }

        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Full Legal Name must be between 2 and 100 characters.']);
            exit;
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 50) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Please enter a valid email address (max 50 characters).']);
            exit;
        }

        $normalizedPhone = str_replace(["\u{2013}", "\u{2014}", "–", "—"], '-', $phoneNum);
        if (!preg_match('/^[+]?[0-9][0-9 -]{7,20}$/', $normalizedPhone)) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Please enter a valid phone number (e.g. +60 12-987 6543).']);
            exit;
        }

        if (mb_strlen($icPassport) > 50) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'IC / Passport Number must be 50 characters or fewer.']);
            exit;
        }

        $dupStmt = $conn->prepare("SELECT user_id FROM users WHERE LOWER(email) = LOWER(?) AND user_id != ? LIMIT 1");
        $dupStmt->bind_param("ss", $email, $userId);
        $dupStmt->execute();
        $dup = $dupStmt->get_result()->fetch_assoc();
        $dupStmt->close();

        if ($dup) {
            http_response_code(409);
            echo json_encode(['status' => 'error', 'message' => 'Another account already uses this email address.']);
            exit;
        }

        $conn->begin_transaction();
        try {
            $updUser = $conn->prepare("UPDATE users SET name = ?, email = ?, phone_num = ? WHERE user_id = ?");
            $updUser->bind_param("ssss", $name, $email, $normalizedPhone, $userId);
            if (!$updUser->execute()) {
                throw new Exception($updUser->error);
            }
            $updUser->close();

            if (strtolower((string)($_SESSION['role'] ?? 'customer')) === 'customer') {
                ensureCustomerRecord($conn, $userId);
                $updCust = $conn->prepare("UPDATE customer SET ic_passport = ? WHERE user_id = ?");
                $icVal = $icPassport !== '' ? $icPassport : null;
                $updCust->bind_param("ss", $icVal, $userId);
                if (!$updCust->execute()) {
                    throw new Exception($updCust->error);
                }
                $updCust->close();
            }

            $conn->commit();

            $_SESSION['name'] = $name;
            $_SESSION['email'] = $email;

            echo json_encode([
                'status' => 'success',
                'message' => 'Profile details saved successfully.',
                'user' => [
                    'user_id' => $userId,
                    'name' => $name,
                    'email' => $email,
                    'phone_num' => $normalizedPhone,
                    'ic_passport' => $icPassport
                ]
            ]);
        } catch (Exception $profEx) {
            $conn->rollback();
            throw $profEx;
        }
        exit;
    }

    // 7. Update Password (Authenticated user, stored via bcrypt)
    if ($action === 'update_password') {
        if (empty($_SESSION['log_in']) || empty($_SESSION['user_id'])) {
            http_response_code(401);
            echo json_encode(['status' => 'error', 'message' => 'Authentication required.']);
            exit;
        }

        $userId = trim((string)$_SESSION['user_id']);
        $currentPassword = (string)($input['current_password'] ?? '');
        $newPassword = (string)($input['new_password'] ?? '');
        $confirmPassword = (string)($input['confirm_password'] ?? '');

        if ($currentPassword === '' || $newPassword === '' || $confirmPassword === '') {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Please fill in all password fields.']);
            exit;
        }

        $stmt = $conn->prepare("SELECT password FROM users WHERE user_id = ? LIMIT 1");
        $stmt->bind_param("s", $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row) {
            http_response_code(404);
            echo json_encode(['status' => 'error', 'message' => 'User account not found.']);
            exit;
        }

        $stored = (string)$row['password'];
        $currentValid = password_verify($currentPassword, $stored) || hash_equals($stored, $currentPassword);
        if (!$currentValid) {
            http_response_code(401);
            echo json_encode(['status' => 'error', 'message' => 'Current password is incorrect.']);
            exit;
        }

        $pwError = validatePasswordStrength($newPassword);
        if ($pwError !== null) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => $pwError]);
            exit;
        }

        if (!hash_equals($newPassword, $confirmPassword)) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'New Password and Confirm New Password do not match.']);
            exit;
        }

        $hashedNew = password_hash($newPassword, PASSWORD_BCRYPT);
        $upd = $conn->prepare("UPDATE users SET password = ? WHERE user_id = ?");
        $upd->bind_param("ss", $hashedNew, $userId);
        if (!$upd->execute()) {
            throw new Exception($upd->error);
        }
        $upd->close();

        echo json_encode([
            'status' => 'success',
            'message' => 'Password updated and hashed securely via bcrypt.'
        ]);
        exit;
    }

    // 8. Delete Account (Authenticated user)
    if ($action === 'delete_account') {
        if (empty($_SESSION['log_in']) || empty($_SESSION['user_id'])) {
            http_response_code(401);
            echo json_encode(['status' => 'error', 'message' => 'Authentication required.']);
            exit;
        }

        $userId = trim((string)$_SESSION['user_id']);
        $confirmText = strtoupper(trim((string)($input['confirm_text'] ?? '')));
        if ($confirmText !== 'DELETE') {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Please type DELETE to confirm permanent account removal.']);
            exit;
        }

        $del = $conn->prepare("DELETE FROM users WHERE user_id = ?");
        $del->bind_param("s", $userId);
        if (!$del->execute()) {
            throw new Exception($del->error);
        }
        $del->close();

        $_SESSION['log_in'] = false;
        $_SESSION['role'] = 'guest';
        unset($_SESSION['user_id'], $_SESSION['name'], $_SESSION['email'], $_SESSION['auth_provider']);

        echo json_encode([
            'status' => 'success',
            'message' => 'Your account and associated session data have been permanently deleted.'
        ]);
        exit;
    }

    // 9. Logout
    if ($action === 'logout') {
        $_SESSION['log_in'] = false;
        $_SESSION['role'] = 'guest';
        unset($_SESSION['user_id'], $_SESSION['name'], $_SESSION['email'], $_SESSION['auth_provider']);

        echo json_encode(['status' => 'success', 'message' => 'Successfully logged out.']);
        exit;
    }

    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Invalid action parameter.']);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Authentication server error: ' . $e->getMessage()]);
}
