<?php
require_once __DIR__ . '/../../bootstrap.php';
require_once __DIR__ . '/../../../app/handlers/authHandler.php';

function apiFail(string $message, int $status): void
{
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'data' => null, 'message' => $message]);
    exit;
}

/**
 * Scheme the client used to reach us, honouring a trusted reverse proxy.
 */
function apiRequestScheme(): string
{
    $forwardedProto = strtolower(trim((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')));
    if ($forwardedProto !== '') {
        // May be a comma-separated list; the first entry is the client-facing scheme.
        $forwardedProto = trim(explode(',', $forwardedProto)[0]);
        if ($forwardedProto === 'https' || $forwardedProto === 'http') {
            return $forwardedProto;
        }
    }

    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return 'https';
    }

    if (strtolower((string) ($_SERVER['REQUEST_SCHEME'] ?? '')) === 'https') {
        return 'https';
    }

    return 'http';
}

/**
 * Split a Host-style value ("example.com", "example.com:8443", "[::1]:8080")
 * into a lowercase host and an optional integer port.
 *
 * @return array{0: ?string, 1: ?int}
 */
function apiSplitHostPort(string $hostHeader): array
{
    $hostHeader = trim($hostHeader);
    if ($hostHeader === '') {
        return [null, null];
    }

    // Prepend a scheme-relative marker so parse_url reads it as an authority.
    $parts = parse_url('//' . $hostHeader);
    if ($parts === false || !isset($parts['host']) || $parts['host'] === '') {
        return [null, null];
    }

    $host = strtolower($parts['host']);
    $port = isset($parts['port']) ? (int) $parts['port'] : null;

    return [$host, $port];
}

/**
 * Default port for a scheme when none is stated explicitly.
 */
function apiDefaultPort(string $scheme): int
{
    return $scheme === 'https' ? 443 : 80;
}

/**
 * Is $origin (an Origin header value) same-origin with this request?
 *
 * Same-origin means matching scheme, host and port. Host comparison is
 * case-insensitive. A reverse proxy in front of us can present the
 * client-facing host/port via X-Forwarded-Host / X-Forwarded-Port.
 */
function apiSameOrigin(string $origin): bool
{
    $originParts = parse_url($origin);
    if ($originParts === false || !isset($originParts['host']) || $originParts['host'] === '') {
        return false; // e.g. "Origin: null" or a malformed value
    }

    $originScheme = strtolower((string) ($originParts['scheme'] ?? ''));
    if ($originScheme !== 'http' && $originScheme !== 'https') {
        return false;
    }

    $originHost = strtolower($originParts['host']);
    $originPort = isset($originParts['port']) ? (int) $originParts['port'] : apiDefaultPort($originScheme);

    $requestScheme = apiRequestScheme();
    if ($originScheme !== $requestScheme) {
        return false;
    }

    $forwardedPort = trim((string) ($_SERVER['HTTP_X_FORWARDED_PORT'] ?? ''));
    $forwardedPort = $forwardedPort === '' ? null : (int) $forwardedPort;

    // Hosts this request may legitimately have been addressed to.
    $candidateHeaders = [];

    $forwardedHost = trim((string) ($_SERVER['HTTP_X_FORWARDED_HOST'] ?? ''));
    if ($forwardedHost !== '') {
        // May be a comma-separated list; the first entry is client-facing.
        $candidateHeaders[] = trim(explode(',', $forwardedHost)[0]);
    }

    $candidateHeaders[] = trim((string) ($_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? '')));

    foreach ($candidateHeaders as $candidateHeader) {
        if ($candidateHeader === '') {
            continue;
        }

        [$requestHost, $requestPort] = apiSplitHostPort($candidateHeader);
        if ($requestHost === null) {
            continue;
        }

        $requestPort ??= $forwardedPort ?? apiDefaultPort($requestScheme);

        if (strcasecmp($requestHost, $originHost) === 0 && $requestPort === $originPort) {
            return true;
        }
    }

    return false;
}

/**
 * Validate the PHP session and role for an API request.
 * Returns the validated DB session row.
 */
function requireApiAuth(array $allowedTypes = ['admin', 'staff']): array
{
    // Same-origin check for state-changing methods (defence in depth; SameSite=Lax also helps)
    if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD', 'OPTIONS'], true)) {
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
        // An absent Origin header (e.g. non-browser clients) is not rejected here;
        // session auth + SameSite=Lax still apply. A present Origin must match.
        if ($origin !== '' && !apiSameOrigin($origin)) {
            apiFail('Cross-origin request rejected', 403);
        }
    }

    $auth = new AuthHandler();
    $session = $auth->validateSession();

    if (!$session) {
        apiFail('Authentication required', 401);
    }

    $userType = $_SESSION['user']['user_type'] ?? '';
    if (!in_array($userType, $allowedTypes, true)) {
        apiFail('Forbidden', 403);
    }

    return $session;
}
