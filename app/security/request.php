<?php
/** Shared HTTP request checks and HTML escaping (PHP 7.4+). */
function security_config(): array
{
    static $config = null;
    return $config ?? ($config = require __DIR__ . '/../config/security.php');
}

function security_is_production(): bool
{
    return security_config()['env'] === 'production';
}

function security_is_trusted_proxy(string $ip): bool
{
    return in_array($ip, security_config()['trusted_proxies'], true);
}

function security_client_ip(): string
{
    $remote = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    if (!security_is_trusted_proxy($remote)) {
        return $remote;
    }

    // Walk from the nearest hop and stop at the first untrusted address.
    $client = $remote;
    $forwarded = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
    foreach (array_reverse($forwarded) as $hop) {
        $hop = trim($hop);
        if (!filter_var($hop, FILTER_VALIDATE_IP)) {
            break;
        }
        $client = $hop;
        if (!security_is_trusted_proxy($hop)) {
            break;
        }
    }
    return $client;
}

function security_is_https(): bool
{
    return in_array(strtolower($_SERVER['HTTPS'] ?? ''), ['on', '1'], true)
        || (security_is_trusted_proxy($_SERVER['REMOTE_ADDR'] ?? '')
            && strtolower(trim($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
}

function security_url_origin(string $url, bool $allowPath = false): string
{
    if (preg_match('/[\x00-\x20\x7f]/', $url) || strpos($url, chr(92)) !== false) {
        return '';
    }
    $parts = parse_url($url);
    $scheme = strtolower($parts['scheme'] ?? '');
    $host = strtolower($parts['host'] ?? '');
    $defaultPort = $scheme === 'https' ? 443 : 80;
    $port = $parts['port'] ?? $defaultPort;
    if (!in_array($scheme, ['http', 'https'], true)
        || !(filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            || filter_var(trim($host, '[]'), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6))
        || $port < 1 || $port > 65535
        || isset($parts['user']) || isset($parts['pass'])
        || (!$allowPath && (isset($parts['path']) || isset($parts['query']) || isset($parts['fragment'])))) {
        return '';
    }

    return $scheme . '://' . $host . ($port === $defaultPort ? '' : ':' . $port);
}

function security_is_same_origin(): bool
{
    $origin = $_SERVER['HTTP_ORIGIN'] ?? null;
    $referer = $_SERVER['HTTP_REFERER'] ?? null;
    if ($origin === null && $referer === null) {
        return true;
    }

    $scheme = security_is_https() ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? '';
    $current = security_url_origin($scheme . '://' . $host);
    $incoming = security_url_origin($origin ?? $referer, $origin === null);
    return $current !== '' && $current === $incoming;
}

function security_is_state_changing_method(): bool
{
    return !in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD', 'OPTIONS'], true);
}

function security_handle_origin(): void
{
    $preflight = ($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS';
    if (!$preflight && !security_is_state_changing_method()) {
        return;
    }
    if (!security_is_same_origin()) {
        http_response_code(403);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'data' => null, 'message' => 'Cross-origin request rejected']);
        exit;
    }
    if ($preflight) {
        http_response_code(204);
        exit;
    }
}

function security_redirect_to_https(): void
{
    if (PHP_SAPI === 'cli' || !security_is_production() || security_is_https()) {
        return;
    }

    $configured = security_config()['app_url'];
    $origin = security_url_origin($configured);
    if (strpos($origin, 'https://') !== 0) {
        // Apache needs UseCanonicalName On to supply its configured ServerName.
        $name = $_SERVER['SERVER_NAME'] ?? '';
        if (PHP_SAPI === 'cli-server' || ($_SERVER['APP_CANONICAL_SERVER_NAME'] ?? '') === '1') {
            $origin = security_url_origin('https://' . $name);
        } else {
            $origin = '';
        }
    }
    if ($origin === '') {
        http_response_code(503);
        exit('HTTPS is temporarily unavailable.');
    }

    $uri = $_SERVER['REQUEST_URI'] ?? '/';
    if (strpos($uri, '/') !== 0 || preg_match('/[\x00-\x20\x7f]/', $uri) || strpos($uri, chr(92)) !== false) {
        $uri = '/';
    }
    header('Location: ' . $origin . $uri, true, 308);
    exit;
}

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function security_valid_reset_password($password): bool
{
    return is_string($password) && strlen($password) >= 8
        && strlen($password) <= 72 && strpos($password, chr(0)) === false;
}

function security_redact_credentials($value)
{
    if (!is_array($value)) {
        return $value;
    }
    foreach ($value as $key => $entry) {
        if (in_array(strtolower((string) $key), ['password', 'password_hash', 'reset_token', 'reset_token_expiry'], true)) {
            unset($value[$key]);
        } else {
            $value[$key] = security_redact_credentials($entry);
        }
    }
    return $value;
}
