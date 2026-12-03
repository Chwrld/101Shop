<?php
require_once __DIR__ . '/../../bootstrap.php';
require_once __DIR__ . '/../../../app/handlers/Database.php';
require_once __DIR__ . '/../../../app/handlers/staffsHandler.php';

function resetResponse(int $status, string $message, ?string $code = null): void
{
    http_response_code($status);
    header('Content-Type: application/json');
    $response = ['success' => $status === 200, 'message' => $message];
    if ($code !== null) {
        $response['error_code'] = $code;
    }
    echo json_encode($response);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST');
    resetResponse(405, 'Method not allowed');
}

csrf_require(true);
rate_limit_reset_token(true);

$data = json_decode(file_get_contents('php://input'), true);
if (json_last_error() !== JSON_ERROR_NONE) {
    resetResponse(400, 'Invalid JSON data');
}

$token = $data['token'] ?? '';
$password = $data['password'] ?? '';
if (!is_string($token) || !ctype_xdigit($token)) {
    resetResponse(400, 'Invalid reset token', 'RESET_TOKEN_INVALID');
}
if (!security_valid_reset_password($password)) {
    resetResponse(400, 'Password must be at least 8 characters and at most 72 bytes.', 'WEAK_PASSWORD');
}

try {
    $staff = new StaffsHandler((new Database())->getConnection());
    $result = $staff->resetPassword($token, $password);
    if ($result === 'expired') {
        resetResponse(400, 'Reset token has expired', 'RESET_TOKEN_EXPIRED');
    }
    if ($result === 'invalid') {
        resetResponse(400, 'Invalid reset token', 'RESET_TOKEN_INVALID');
    }
    resetResponse(200, 'Password has been reset successfully');
} catch (Throwable $e) {
    error_log('Password reset failed: ' . $e->getMessage());
    resetResponse(503, 'Service temporarily unavailable. Please try again later.', 'PASSWORD_RESET_EXCEPTION');
}
