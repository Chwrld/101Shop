<?php
/**
 * Session-bound CSRF tokens.
 *
 * Tokens are validated with hash_equals(). AJAX clients send the token in the
 * X-CSRF-Token header; classic forms send a hidden csrf_token field.
 */

if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return '';
        }

        if (empty($_SESSION['_csrf_token']) || !is_string($_SESSION['_csrf_token'])) {
            $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['_csrf_token'];
    }
}

if (!function_exists('csrf_rotate')) {
    function csrf_rotate(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        }
    }
}

if (!function_exists('csrf_meta')) {
    function csrf_meta(): string
    {
        return '<meta name="csrf-token" content="' . e(csrf_token()) . '">';
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
    }
}

if (!function_exists('csrf_token_from_request')) {
    function csrf_token_from_request(): string
    {
        $header = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if ($header !== '') {
            return (string) $header;
        }

        $post = $_POST['csrf_token'] ?? '';
        if (is_string($post) && $post !== '') {
            return $post;
        }

        return '';
    }
}

if (!function_exists('csrf_validate')) {
    function csrf_validate(?string $token = null): bool
    {
        $expected = $_SESSION['_csrf_token'] ?? '';
        if (!is_string($expected) || $expected === '') {
            return false;
        }

        if ($token === null) {
            $token = csrf_token_from_request();
        }

        return is_string($token) && $token !== '' && hash_equals($expected, $token);
    }
}

if (!function_exists('csrf_require')) {
    /**
     * Abort the request unless a valid CSRF token is present.
     *
     * @param bool $json Send a JSON error body (for API endpoints).
     */
    function csrf_require(bool $json = false): void
    {
        if (csrf_validate()) {
            return;
        }

        error_log('CSRF validation failed for ' . ($_SERVER['SCRIPT_NAME'] ?? 'unknown route'));

        http_response_code(403);
        if ($json) {
            header('Content-Type: application/json');
            echo json_encode([
                'success' => false,
                'data' => null,
                'message' => 'Invalid or missing security token. Refresh the page and try again.',
            ]);
        } else {
            header('Content-Type: text/plain; charset=UTF-8');
            echo 'Invalid or missing security token. Refresh the page and try again.';
        }
        exit;
    }
}
