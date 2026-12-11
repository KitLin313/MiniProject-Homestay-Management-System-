<?php
ob_start();
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once(__DIR__ . "/../../config/db/database.php");
require_once(__DIR__ . "/../../app/helper/SchemaHelper.php");
require_once(__DIR__ . "/../../app/helper/EnvHelper.php");
require_once(__DIR__ . "/../../app/helper/MailerHelper.php");
require_once(__DIR__ . "/../../app/helper/TempPasswordHelper.php");

/**
 * Send a clean JSON response, discarding any stray warnings or HTML echoed during includes.
 */
function sendAuthJson(array $payload, int $statusCode = 200): void {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload);
    exit;
}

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
function establishUserSession(array $user, ?string $authProvider = null, ?array $setupStatus = null): array {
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

    $ready = true;
    $missingPhone = false;
    $mustChangePw = false;
    if ($normalizedRole === 'customer' && $setupStatus !== null) {
        $ready = !empty($setupStatus['ready']);
        $missingPhone = !empty($setupStatus['missing_phone']);
        $mustChangePw = !empty($setupStatus['must_change_password']);
    }

    return [
        'user_id' => $userId,
        'name' => (string)$user['name'],
        'email' => (string)$user['email'],
        'role' => $normalizedRole,
        'role_label' => getAuthRoleLabel($normalizedRole),
        'auth_provider' => $authProvider,
        'profile_setup_required' => !$ready,
        'missing_phone' => $missingPhone,
        'must_change_password' => $mustChangePw
    ];
}

/**
 * Generate a cryptographically random temporary password that satisfies validatePasswordStrength().
 */
function generateSecureTemporaryPassword(int $length = 14): string {
    $length = max(12, min(20, $length));
    $upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
    $lower = 'abcdefghijkmnopqrstuvwxyz';
    $digits = '23456789';
    $symbols = '!@#$%&*?';
    $all = $upper . $lower . $digits . $symbols;

    $chars = [
        $upper[random_int(0, strlen($upper) - 1)],
        $upper[random_int(0, strlen($upper) - 1)],
        $lower[random_int(0, strlen($lower) - 1)],
        $lower[random_int(0, strlen($lower) - 1)],
        $digits[random_int(0, strlen($digits) - 1)],
        $digits[random_int(0, strlen($digits) - 1)],
        $symbols[random_int(0, strlen($symbols) - 1)],
        $symbols[random_int(0, strlen($symbols) - 1)],
    ];

    while (count($chars) < $length) {
        $chars[] = $all[random_int(0, strlen($all) - 1)];
    }

    for ($i = count($chars) - 1; $i > 0; $i--) {
        $j = random_int(0, $i);
        $tmp = $chars[$i];
        $chars[$i] = $chars[$j];
        $chars[$j] = $tmp;
    }

    return implode('', $chars);
}

/**
 * Validate password strength matching users.chk_users_password (12-20 chars, upper, lower, digit, symbol).
 */
function validatePasswordStrength(string $password): ?string {
    $len = strlen($password);
    if ($len < 12 || $len > 20) {
        return 'Password must be between 12 and 20 characters long.';
    }
    if (!preg_match('/[A-Z]/', $password)) {
        return 'Password must include at least one uppercase letter.';
    }
    if (!preg_match('/[a-z]/', $password)) {
        return 'Password must include at least one lowercase letter.';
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
 * Verify a plaintext password against a stored bcrypt hash.
 */
function verifyUserPassword(string $plainPassword, string $storedPassword): bool {
    if ($plainPassword === '' || $storedPassword === '') {
        return false;
    }
    return password_verify($plainPassword, $storedPassword);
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

/**
 * Verify a Google Identity Services ID token via Google's tokeninfo endpoint.
 */
function verifyGoogleIdToken(string $idToken, string $expectedClientId): array {
    if ($idToken === '' || $expectedClientId === '') {
        throw new InvalidArgumentException('Missing Google credential or client configuration.');
    }

    $url = 'https://oauth2.googleapis.com/tokeninfo?id_token=' . rawurlencode($idToken);
    $raw = false;
    $httpCode = 0;

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        $curlOpts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 12,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ];

        $configuredCa = trim((string)ini_get('curl.cainfo'));
        if ($configuredCa === '' || !is_file($configuredCa)) {
            foreach ([
                'C:/xampp/apache/bin/curl-ca-bundle.crt',
                'C:/xampp/php/extras/ssl/cacert.pem',
            ] as $fallbackCa) {
                if (is_file($fallbackCa)) {
                    $curlOpts[CURLOPT_CAINFO] = $fallbackCa;
                    break;
                }
            }
        }

        curl_setopt_array($ch, $curlOpts);
        $raw = curl_exec($ch);
        $curlErr = curl_error($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($raw === false || $curlErr !== '') {
            throw new RuntimeException('Unable to reach Google verification service: ' . $curlErr, 502);
        }
    } elseif (filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOLEAN)) {
        $sslOpts = [
            'verify_peer' => true,
            'verify_peer_name' => true,
        ];
        $configuredCa = trim((string)ini_get('openssl.cafile'));
        if ($configuredCa === '' || !is_file($configuredCa)) {
            foreach ([
                'C:/xampp/apache/bin/curl-ca-bundle.crt',
                'C:/xampp/php/extras/ssl/cacert.pem',
            ] as $fallbackCa) {
                if (is_file($fallbackCa)) {
                    $sslOpts['cafile'] = $fallbackCa;
                    break;
                }
            }
        }
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => 12,
                'ignore_errors' => true,
            ],
            'ssl' => $sslOpts,
        ]);
        $http_response_header = [];
        $raw = @file_get_contents($url, false, $context);
        $statusLine = $http_response_header[0] ?? '';
        if (preg_match('/\s(\d{3})\s/', $statusLine, $m)) {
            $httpCode = (int)$m[1];
        }
        if ($raw === false) {
            throw new RuntimeException('Unable to reach Google verification service. Please enable extension=curl in php.ini and restart Apache.', 502);
        }
    } else {
        throw new RuntimeException('Neither PHP cURL nor allow_url_fopen is enabled. Enable extension=curl in php.ini and restart Apache.', 500);
    }

    $claims = json_decode($raw, true);
    if ($httpCode !== 200 || !is_array($claims)) {
        throw new RuntimeException('Invalid or expired Google Sign-In token.', 401);
    }

    $aud = (string)($claims['aud'] ?? '');
    $iss = (string)($claims['iss'] ?? '');
    $exp = (int)($claims['exp'] ?? 0);
    $email = trim((string)($claims['email'] ?? ''));
    $rawVerified = $claims['email_verified'] ?? false;
    $emailVerified = $rawVerified === true || $rawVerified === 'true' || $rawVerified === 1 || $rawVerified === '1';

    if (!hash_equals($expectedClientId, $aud)) {
        throw new RuntimeException('Google token audience mismatch.', 401);
    }
    if (!in_array($iss, ['https://accounts.google.com', 'accounts.google.com'], true)) {
        throw new RuntimeException('Untrusted Google token issuer.', 401);
    }
    if (($exp + 60) <= time()) {
        throw new RuntimeException('Google Sign-In session expired. Please try again.', 401);
    }
    if (!$emailVerified || $email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('Google account email is missing or not verified.', 401);
    }
    if (strlen($email) > 50) {
        throw new InvalidArgumentException('Google email address exceeds the 50-character limit.');
    }

    return [
        'email' => $email,
        'name' => trim((string)($claims['name'] ?? ''))
    ];
}

/**
 * Sign in an existing user or auto-provision a new Customer account from verified Google claims.
 */
function signInOrProvisionGoogleUser(mysqli $conn, string $email, string $name = '', ?string $phoneNum = null): array {
    $stmt = $conn->prepare("SELECT user_id, name, email, role, phone_num, must_change_password, status FROM users WHERE LOWER(email) = LOWER(?) LIMIT 1");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($user) {
        if ((int)$user['status'] !== 1) {
            throw new RuntimeException('This account has been deactivated or suspended.', 403);
        }
        $isCustomer = strtolower(trim((string)$user['role'])) === 'customer';
        if ($isCustomer) {
            ensureCustomerRecord($conn, trim((string)$user['user_id']));
        }
        $setupStatus = $isCustomer
            ? SchemaHelper::evaluateReservationSetup($user['phone_num'] ?? null, $user['must_change_password'] ?? 0)
            : null;
        $sessionUser = establishUserSession($user, 'google', $setupStatus);
        return [
            'status' => 'success',
            'is_new_user' => false,
            'temp_password_email_sent' => false,
            'message' => 'Signed in with Google!',
            'user' => $sessionUser
        ];
    }

    if ($name === '') {
        $localPart = explode('@', $email)[0];
        $name = ucwords(str_replace(['.', '_', '-'], ' ', $localPart));
    }
    $name = function_exists('mb_substr') ? mb_substr($name, 0, 30, 'UTF-8') : substr($name, 0, 30);
    if ($name === '') {
        $name = 'Google Guest';
    }

    $normalizedPhone = null;
    if ($phoneNum !== null && trim($phoneNum) !== '') {
        $phoneValidation = SchemaHelper::validateAndFormatPhone($phoneNum);
        if (!empty($phoneValidation['valid'])) {
            $normalizedPhone = $phoneValidation['formatted'];
        }
    }

    $tempPassword = generateSecureTemporaryPassword(14);
    $generatedPasswordHash = password_hash($tempPassword, PASSWORD_BCRYPT);
    $mustChangePassword = 1;
    $role = 'Customer';
    $status = 1;

    $conn->begin_transaction();
    try {
        $newUserId = SchemaHelper::generateNextId($conn, 'users', 'user_id', 'U', 3);
        $insUser = $conn->prepare("INSERT INTO users (user_id, role, name, email, phone_num, password, must_change_password, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $insUser->bind_param("ssssssii", $newUserId, $role, $name, $email, $normalizedPhone, $generatedPasswordHash, $mustChangePassword, $status);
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

        $mailResult = MailerHelper::sendGoogleAccountTempPassword($name, $email, $tempPassword);
        $emailSent = !empty($mailResult['success']);

        $setupStatus = SchemaHelper::evaluateReservationSetup($normalizedPhone, $mustChangePassword);
        $sessionUser = establishUserSession([
            'user_id' => $newUserId,
            'name' => $name,
            'email' => $email,
            'role' => $role
        ], 'google', $setupStatus);

        return [
            'status' => 'success',
            'is_new_user' => true,
            'temp_password_email_sent' => $emailSent,
            'email_message' => (string)($mailResult['message'] ?? ''),
            'message' => $emailSent
                ? "Account created! A temporary password has been sent to {$email}. Please update your phone number and password before making a reservation."
                : 'Account created and signed in with Google. Please complete your phone number and password setup in My Profile.',
            'user' => $sessionUser
        ];
    } catch (Exception $e) {
        $conn->rollback();
        throw $e;
    }
}

try {
    if (!($conn instanceof mysqli)) {
        sendAuthJson(['status' => 'error', 'message' => 'Database connection is unavailable. Please check database settings.'], 500);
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
    if ($action === 'forgot_password') {
        $email = trim((string)($input['email'] ?? ''));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            sendAuthJson(['status' => 'error', 'message' => 'Please enter a valid email address.'], 400);
        }

        $stmt = $conn->prepare("SELECT user_id, name, email, status FROM users WHERE LOWER(email) = LOWER(?) LIMIT 1");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$user) {
            sendAuthJson(['status' => 'error', 'message' => 'No account found with this email address.'], 404);
        }

        if ((int)$user['status'] !== 1) {
            sendAuthJson(['status' => 'error', 'message' => 'This account has been deactivated or suspended.'], 403);
        }

        $tempPassword = generateSecureTemporaryPassword(12);
        if (!TempPasswordHelper::store((string)$user['email'], $tempPassword, 900)) {
            sendAuthJson(['status' => 'error', 'message' => 'Could not generate temporary password. Please try again.'], 500);
        }

        $mailResult = MailerHelper::sendForgotPasswordTempPassword(
            (string)$user['name'],
            (string)$user['email'],
            $tempPassword
        );

        if (empty($mailResult['success'])) {
            sendAuthJson([
                'status' => 'error',
                'message' => $mailResult['message'] ?? 'Failed to send temporary password email.'
            ], 500);
        }

        sendAuthJson([
            'status' => 'success',
            'message' => "A temporary password has been sent to {$user['email']}. It expires in 15 minutes."
        ]);
    }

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

        $stmt = $conn->prepare("SELECT user_id, name, email, password, phone_num, must_change_password, role, status FROM users WHERE LOWER(email) = LOWER(?) LIMIT 1");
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

        $passwordValid = verifyUserPassword($password, (string)($user['password'] ?? ''));
        $usedTempPassword = false;

        if (!$passwordValid) {
            $usedTempPassword = TempPasswordHelper::verifyAndConsume((string)$user['email'], $password);
            if ($usedTempPassword) {
                $passwordValid = true;
                $user['must_change_password'] = 1;
                $_SESSION['temp_password_login'] = true;
            }
        } else {
            unset($_SESSION['temp_password_login']);
        }

        if (!$passwordValid) {
            http_response_code(401);
            echo json_encode(['status' => 'error', 'message' => 'Incorrect password. Please check your credentials and try again.']);
            exit;
        }

        $setupStatus = strtolower(trim((string)$user['role'])) === 'customer'
            ? SchemaHelper::evaluateReservationSetup($user['phone_num'] ?? null, $user['must_change_password'] ?? 0)
            : null;
        $sessionUser = establishUserSession($user, null, $setupStatus);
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

        if (mb_strlen($name) < 2 || mb_strlen($name) > 30) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Full Legal Name must be between 2 and 30 characters.']);
            exit;
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 50) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Please enter a valid email address (max 50 characters).']);
            exit;
        }

        $phoneCountry = trim((string)($input['phone_country'] ?? ''));
        $phoneDialCode = trim((string)($input['phone_dial_code'] ?? ''));
        $phoneResult = SchemaHelper::validateAndFormatPhone($phoneNum, $phoneDialCode, $phoneCountry);
        if (empty($phoneResult['valid'])) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => $phoneResult['message']]);
            exit;
        }
        $normalizedPhone = $phoneResult['formatted'];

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

    // 5. Verified Google Sign-In via Google Identity Services ID Token
    if ($action === 'google_id_token') {
        $expectedClientId = trim((string)EnvHelper::get('GOOGLE_CLIENT_ID', ''));
        $credential = trim((string)($input['credential'] ?? ''));

        if ($expectedClientId === '') {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => 'Google Sign-In is not configured on the server.']);
            exit;
        }

        try {
            $claims = verifyGoogleIdToken($credential, $expectedClientId);
            $result = signInOrProvisionGoogleUser($conn, $claims['email'], $claims['name']);
            sendAuthJson($result, 200);
        } catch (InvalidArgumentException $e) {
            sendAuthJson(['status' => 'error', 'message' => $e->getMessage()], 400);
        } catch (Throwable $e) {
            $errCode = (int)$e->getCode();
            sendAuthJson(['status' => 'error', 'message' => $e->getMessage()], ($errCode >= 400 && $errCode < 600) ? $errCode : 401);
        }
    }

    // 5b. Fallback local Google email sign-in (only enabled when GOOGLE_CLIENT_ID is not set)
    if ($action === 'sso_login') {
        $configuredClientId = trim((string)EnvHelper::get('GOOGLE_CLIENT_ID', ''));
        if ($configuredClientId !== '') {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'Please use the verified Continue with Google button.']);
            exit;
        }

        $email = trim((string)($input['email'] ?? ''));
        $name = trim((string)($input['name'] ?? ''));
        $rawPhoneNum = trim((string)($input['phone_num'] ?? ''));
        $phoneNum = $rawPhoneNum !== '' ? $rawPhoneNum : null;

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 50) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Please enter a valid Google email address (max 50 characters).']);
            exit;
        }

        try {
            $result = signInOrProvisionGoogleUser($conn, $email, $name, $phoneNum);
            echo json_encode($result);
        } catch (RuntimeException $e) {
            $errCode = $e->getCode();
            http_response_code(($errCode >= 400 && $errCode < 600) ? $errCode : 403);
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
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

        if ($name === '' || $email === '' || $phoneNum === '') {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Name, Email Address, and Contact Phone Number are mandatory.']);
            exit;
        }

        if (mb_strlen($name) < 2 || mb_strlen($name) > 30) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Full Legal Name must be between 2 and 30 characters.']);
            exit;
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 50) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Please enter a valid email address (max 50 characters).']);
            exit;
        }

        $phoneCountry = trim((string)($input['phone_country'] ?? ''));
        $phoneDialCode = trim((string)($input['phone_dial_code'] ?? ''));
        $phoneResult = SchemaHelper::validateAndFormatPhone($phoneNum, $phoneDialCode, $phoneCountry);
        if (empty($phoneResult['valid'])) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => $phoneResult['message']]);
            exit;
        }
        $normalizedPhone = $phoneResult['formatted'];

        $currStmt = $conn->prepare("SELECT email, password FROM users WHERE user_id = ? LIMIT 1");
        $currStmt->bind_param("s", $userId);
        $currStmt->execute();
        $currentUser = $currStmt->get_result()->fetch_assoc();
        $currStmt->close();

        if (!$currentUser) {
            http_response_code(404);
            echo json_encode(['status' => 'error', 'message' => 'User account not found.']);
            exit;
        }

        $emailChanged = strcasecmp(trim((string)$currentUser['email']), $email) !== 0;
        if ($emailChanged) {
            $currentPassword = (string)($input['current_password'] ?? '');
            if ($currentPassword === '') {
                http_response_code(400);
                echo json_encode([
                    'status' => 'error',
                    'require_password' => true,
                    'message' => 'Please enter your current password to update your email address.'
                ]);
                exit;
            }
            if (!verifyUserPassword($currentPassword, (string)($currentUser['password'] ?? ''))) {
                http_response_code(401);
                echo json_encode([
                    'status' => 'error',
                    'require_password' => true,
                    'message' => 'Incorrect current password. Your email address was not changed.'
                ]);
                exit;
            }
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
            }

            $conn->commit();

            $_SESSION['name'] = $name;
            $_SESSION['email'] = $email;

            $bookingSetup = strtolower((string)($_SESSION['role'] ?? 'customer')) === 'customer'
                ? SchemaHelper::getReservationSetupStatus($conn, $userId)
                : ['ready' => true, 'missing_phone' => false, 'must_change_password' => false];

            echo json_encode([
                'status' => 'success',
                'message' => $emailChanged
                    ? 'Profile details and email address updated successfully.'
                    : 'Profile details saved successfully.',
                'email_updated' => $emailChanged,
                'user' => [
                    'user_id' => $userId,
                    'name' => $name,
                    'email' => $email,
                    'phone_num' => $normalizedPhone
                ],
                'booking_setup' => $bookingSetup
            ]);
        } catch (Exception $profEx) {
            $conn->rollback();
            throw $profEx;
        }
        exit;
    }

    // 7. Update Password (Authenticated user)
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
        $isTempPasswordSession = !empty($_SESSION['temp_password_login']);

        if ((!$isTempPasswordSession && $currentPassword === '') || $newPassword === '' || $confirmPassword === '') {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Please fill in all password fields.']);
            exit;
        }

        $stmt = $conn->prepare("SELECT password, must_change_password FROM users WHERE user_id = ? LIMIT 1");
        $stmt->bind_param("s", $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row) {
            http_response_code(404);
            echo json_encode(['status' => 'error', 'message' => 'User account not found.']);
            exit;
        }

        $stored = (string)($row['password'] ?? '');
        $currentValid = $isTempPasswordSession || verifyUserPassword($currentPassword, $stored);
        if (!$currentValid) {
            http_response_code(401);
            echo json_encode(['status' => 'error', 'message' => 'Current password is incorrect.']);
            exit;
        }
        unset($_SESSION['temp_password_login']);

        if (!empty($row['must_change_password']) && verifyUserPassword($newPassword, $stored)) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Please choose a new password different from your temporary password.']);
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

        $hashedNewPassword = password_hash($newPassword, PASSWORD_BCRYPT);
        $upd = $conn->prepare("UPDATE users SET password = ?, must_change_password = 0 WHERE user_id = ?");
        $upd->bind_param("ss", $hashedNewPassword, $userId);
        if (!$upd->execute()) {
            throw new Exception($upd->error);
        }
        $upd->close();

        $bookingSetup = strtolower((string)($_SESSION['role'] ?? 'customer')) === 'customer'
            ? SchemaHelper::getReservationSetupStatus($conn, $userId)
            : ['ready' => true, 'missing_phone' => false, 'must_change_password' => false];

        echo json_encode([
            'status' => 'success',
            'message' => 'Password updated and hashed securely via bcrypt.',
            'booking_setup' => $bookingSetup
        ]);
        exit;
    }

    // 7b. Resend Temporary Password (Only when must_change_password = 1)
    if ($action === 'resend_temp_password') {
        if (empty($_SESSION['log_in']) || empty($_SESSION['user_id'])) {
            http_response_code(401);
            echo json_encode(['status' => 'error', 'message' => 'Authentication required.']);
            exit;
        }

        $userId = trim((string)$_SESSION['user_id']);
        $stmt = $conn->prepare("SELECT name, email, must_change_password, status FROM users WHERE user_id = ? LIMIT 1");
        $stmt->bind_param("s", $userId);
        $stmt->execute();
        $userRow = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$userRow || (int)$userRow['status'] !== 1) {
            http_response_code(404);
            echo json_encode(['status' => 'error', 'message' => 'Active user account not found.']);
            exit;
        }

        if (empty($userRow['must_change_password'])) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Your password has already been customized.']);
            exit;
        }

        $tempPassword = generateSecureTemporaryPassword(14);
        $hashedTemp = password_hash($tempPassword, PASSWORD_BCRYPT);

        $conn->begin_transaction();
        try {
            $upd = $conn->prepare("UPDATE users SET password = ?, must_change_password = 1 WHERE user_id = ?");
            $upd->bind_param("ss", $hashedTemp, $userId);
            if (!$upd->execute()) {
                throw new Exception($upd->error);
            }
            $upd->close();

            $mailResult = MailerHelper::sendGoogleAccountTempPassword((string)$userRow['name'], (string)$userRow['email'], $tempPassword);
            if (empty($mailResult['success'])) {
                $conn->rollback();
                http_response_code(502);
                echo json_encode([
                    'status' => 'error',
                    'message' => $mailResult['message'] ?? 'Unable to send temporary password email. Please check mail settings.'
                ]);
                exit;
            }

            $conn->commit();
            echo json_encode([
                'status' => 'success',
                'message' => "A new temporary password has been sent to {$userRow['email']}."
            ]);
        } catch (Exception $resendEx) {
            $conn->rollback();
            throw $resendEx;
        }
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
} catch (Throwable $e) {
    sendAuthJson(['status' => 'error', 'message' => 'Authentication server error: ' . $e->getMessage()], 500);
}
