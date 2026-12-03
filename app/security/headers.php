<?php
/**
 * Response security headers.
 *
 * The CSP ships in report-only mode first so the existing inline scripts and
 * styles keep working while violations are reviewed.
 */

if (!function_exists('security_send_headers')) {
    function security_send_headers(): void
    {
        $config = security_config();

        if (security_is_https() && !empty($config['hsts'])) {
            header('Strict-Transport-Security: max-age=' . (int) $config['hsts_max_age']);
        }

        $directives = [
            "default-src 'self'",
            "base-uri 'self'",
            "object-src 'none'",
            "frame-ancestors 'none'",
            "form-action 'self'",
            "script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com",
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://cdn.jsdelivr.net https://cdnjs.cloudflare.com",
            "font-src 'self' data: https://fonts.gstatic.com https://cdn.jsdelivr.net",
            "img-src 'self' data:",
            "connect-src 'self'",
            "media-src 'self'",
            "worker-src 'self' blob:",
        ];

        $reportUri = trim((string) $config['csp_report_uri']);
        if ($reportUri !== '') {
            $directives[] = 'report-uri ' . $reportUri;
        }
        header('Content-Security-Policy-Report-Only: ' . implode('; ', $directives));

        header('Cross-Origin-Opener-Policy: same-origin');
        header('Cross-Origin-Resource-Policy: same-origin');
        header('X-Permitted-Cross-Domain-Policies: none');
    }
}
