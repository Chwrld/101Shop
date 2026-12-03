<?php
require_once __DIR__ . '/../bootstrap.php';

require __DIR__ . '/../../app/handlers/authHandler.php';

// Logout is a state-changing action: require POST + a valid CSRF token.
if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Logout requires a POST request.';
    exit();
}

csrf_require(false);

$auth = new AuthHandler();
$auth->logout();

// Remove the old CSRF token; a fresh one is issued on the next page load.
unset($_SESSION['_csrf_token']);

header("Location: ../index.php");
exit();
