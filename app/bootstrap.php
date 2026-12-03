<?php
$appConfig = require __DIR__ . '/config/app.php';

require_once __DIR__ . '/security/request.php';
require_once __DIR__ . '/security/headers.php';
require_once __DIR__ . '/security/csrf.php';
require_once __DIR__ . '/security/ratelimit.php';

date_default_timezone_set($appConfig['timezone']);

error_reporting(E_ALL);
ini_set('display_errors', 0);

header_remove('X-Powered-By');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
// Keep the origin on browser form POSTs while omitting paths and reset tokens.
header('Referrer-Policy: strict-origin');
header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
security_send_headers();
security_handle_origin();
security_redirect_to_https();

// Ensure a session is started for every request that includes bootstrap
if (session_status() === PHP_SESSION_NONE) {
    $secure = security_is_https() || security_is_production();
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_start();
}

// Establish the per-session CSRF token before any page output.
csrf_token();

// Send headers to prevent caching of authenticated pages by the browser.
// This helps ensure that after logout the back button won't show protected pages from cache.
// These headers must be sent before any output — `bootstrap.php` should be included at the top of pages.
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Cache-Control: post-check=0, pre-check=0', false);
header('Pragma: no-cache');
header('Expires: Thu, 01 Jan 1970 00:00:00 GMT');
