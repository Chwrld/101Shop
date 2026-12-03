<?php
/**
 * Central security configuration.
 *
 * Values are environment-driven so local, Docker, and shared-hosting
 * deployments can differ without code changes.
 */

// Default to development so local/Docker HTTP setups are not force-redirected.
// Production deployments must set APP_ENV=production.
$env = getenv('APP_ENV') ?: ($_ENV['APP_ENV'] ?? 'development');
$appUrl = getenv('APP_URL') ?: '';
$proxyList = getenv('TRUSTED_PROXIES') ?: '';

$trustedProxies = [];
foreach (explode(',', $proxyList) as $proxy) {
    $proxy = trim($proxy);
    if ($proxy !== '') {
        $trustedProxies[] = $proxy;
    }
}

return [
    'env' => $env,
    'app_url' => rtrim($appUrl, '/'),

    // Only honour X-Forwarded-* when the request comes from one of these.
    'trusted_proxies' => $trustedProxies,

    // Force HTTPS and advertise HSTS in production only.
    'hsts' => $env === 'production',
    'hsts_max_age' => 31536000,

    'csp_report_uri' => getenv('CSP_REPORT_URI') ?: '',

    'rate_limit' => [
        // Requests allowed per window, per client (IP or session).
        'api_read_per_minute' => 180,
        'api_write_per_minute' => 60,
        // Login throttling.
        'login_max_attempts' => 5,
        'login_ip_max_attempts' => 20,
        'login_window' => 900,
        // Password reset / token endpoints.
        'reset_per_email_per_hour' => 3,
        'reset_per_ip_per_hour' => 10,
        'reset_token_per_hour' => 10,
    ],
];
