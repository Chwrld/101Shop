<?php
require_once __DIR__ . '/../../bootstrap.php';
require_once __DIR__ . '/../../../app/handlers/authHandler.php';

set_exception_handler(function (Throwable $error): void {
    error_log('API error: ' . $error->getMessage());
    apiFail('An internal error occurred', 500);
});

function apiFail(string $message, int $status): void
{
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'data' => null, 'message' => $message]);
    exit;
}

function requireApiMethod(string $method): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== $method) {
        header('Allow: ' . $method);
        apiFail('Method not allowed', 405);
    }
}

function apiPositiveId($value, string $label = 'ID'): int
{
    if ((!is_int($value) && (!is_string($value) || !ctype_digit($value)))
        || filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
        apiFail($label . ' must be a positive integer', 400);
    }
    return (int) $value;
}

/**
 * Validate the PHP session and role for an API request.
 * Returns the validated DB session row.
 */
function requireApiAuth(array $allowedTypes = ['admin', 'staff']): array
{
    $limits = security_config()['rate_limit'];
    $client = security_client_ip();

    if (security_is_state_changing_method()) {
        // CSRF token is mandatory for mutations (defence in depth on top of
        // the same-origin check performed by bootstrap).
        csrf_require(true);
        rate_limit_assert('api_write', $client, (int) $limits['api_write_per_minute'], 60, true);
    } else {
        rate_limit_assert('api_read', $client, (int) $limits['api_read_per_minute'], 60, true);
    }

    if (empty($_SESSION['user']['session_token'])) {
        apiFail('Authentication required', 401);
    }
    try {
        $auth = new AuthHandler();
        $session = $auth->validateSession();
    } catch (Throwable $e) {
        error_log('API session validation failed: ' . $e->getMessage());
        apiFail('An internal error occurred', 500);
    }

    if (!$session) {
        apiFail('Authentication required', 401);
    }

    $userType = $_SESSION['user']['user_type'] ?? '';
    if (!in_array($userType, $allowedTypes, true)) {
        apiFail('Forbidden', 403);
    }

    return $session;
}
