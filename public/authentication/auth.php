<?php
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../../app/handlers/authHandler.php';
require_once __DIR__ . '/../../app/handlers/staffsHandler.php';
require_once __DIR__ . '/../../app/handlers/Database.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}
csrf_require();

unset($_SESSION['login_error'], $_SESSION['reset_error']);

if (isset($_GET['token'])) {
    rate_limit_reset_token(false);
    $token = $_GET['token'];
    $password = $_POST['password'] ?? '';
    if (!is_string($token) || !ctype_xdigit($token)) {
        $_SESSION['reset_error'] = 'Invalid or expired reset token';
        header('Location: ../index.php');
        exit;
    }

    if (!security_valid_reset_password($password) || $password !== ($_POST['confirm_password'] ?? null)) {
        $_SESSION['reset_error'] = 'Enter matching passwords of at least 8 characters and at most 72 bytes.';
        header('Location: ../reset_password.php?token=' . rawurlencode($token));
        exit;
    }

    try {
        $staff = new StaffsHandler((new Database())->getConnection());
        if ($staff->resetPassword($token, $password) === 'success') {
            $_SESSION['success_message'] = 'Password has been reset successfully. Please login with your new password.';
        } else {
            $_SESSION['reset_error'] = 'Invalid or expired reset token';
        }
        header('Location: ../index.php');
        exit;
    } catch (Throwable $e) {
        error_log('Password reset failed: ' . $e->getMessage());
        rate_limit_error(503, 'Service temporarily unavailable. Please try again later.', false);
    }
}

$rawUsername = $_POST['username'] ?? '';
$username = is_string($rawUsername) ? trim($rawUsername) : '';
$password = $_POST['password'] ?? '';
if ($username === '' || strlen($username) > 191 || !is_string($password) || $password === '' || strlen($password) > 4096) {
    $_SESSION['login_error'] = 'Invalid username or password';
    header('Location: ../index.php?error=auth');
    exit;
}

$limits = security_config()['rate_limit'];
$clientIp = security_client_ip();
// The DB uses a case- and accent-insensitive username comparison. The IP
// bucket also covers alternate spellings and limits creation of new keys.
$userKey = $clientIp . '|' . hash('sha256', mb_strtolower($username, 'UTF-8'));
rate_limit_assert('login_ip', $clientIp, $limits['login_ip_max_attempts'], $limits['login_window'], false, true);
rate_limit_assert('login_user', $userKey, $limits['login_max_attempts'], $limits['login_window'], false, true);

try {
    $auth = new AuthHandler();
    $auth->cleanExpiredSessions();
    $result = $auth->login($username, $password);
    if ($result['success']) {
        rate_limit_clear('login_user', $userKey);
        csrf_rotate();
        header('Location: ' . ($result['user_type'] === 'admin' ? '../views/home.php' : '../staff/staff_dashboard.php'));
        exit;
    }

    $_SESSION['login_error'] = $result['message'];
    $_SESSION['attempted_username'] = $username;
    header('Location: ../index.php');
    exit;
} catch (Throwable $e) {
    error_log('Login failed: ' . $e->getMessage());
    rate_limit_error(503, 'Service temporarily unavailable. Please try again later.', false);
}
