<?php
/** Database-backed fixed windows. The row lock serializes hits for each key. */
function security_db(): ?mysqli
{
    static $db = null;
    static $failed = false;
    if ($db === null && !$failed) {
        try {
            require_once __DIR__ . '/../handlers/Database.php';
            $db = (new Database())->getConnection();
        } catch (Throwable $e) {
            error_log('Rate limiter connection failed: ' . $e->getMessage());
            $failed = true;
        }
    }
    return $db;
}

if (!function_exists('rate_limit_hit')) {
    /**
     * Record a hit and report whether the caller is still within the limit.
     *
     * @return array{allowed:bool,remaining:int,retry_after:int}|null
     */
    function rate_limit_hit(string $bucket, string $identifier, int $max, int $windowSeconds): ?array
    {
        $result = ['allowed' => true, 'remaining' => $max, 'retry_after' => 0];

        $db = security_db();
        if ($db === null) {
            return null;
        }

        $bucket = substr($bucket, 0, 64);
        $identifier = substr($identifier, 0, 191);
        $max = max(1, $max);
        $windowSeconds = max(1, $windowSeconds);
        $now = time();

        try {
            // Opportunistic cleanup of expired windows.
            if (random_int(1, 100) === 1) {
                $db->query('DELETE FROM rate_limits WHERE expires_at < ' . (int) $now);
            }

            $db->begin_transaction();

            // Seed expires_at in the future so a concurrent cleanup pass cannot
            // delete the row between INSERT and UPDATE.
            $initialExpires = $now + $windowSeconds + 60;
            $insert = $db->prepare('INSERT INTO rate_limits (bucket, identifier, window_start, hits, expires_at)
                VALUES (?, ?, ?, 0, ?) ON DUPLICATE KEY UPDATE identifier = identifier');
            $insert->bind_param('ssii', $bucket, $identifier, $now, $initialExpires);
            $insert->execute();
            $insert->close();

            $select = $db->prepare('SELECT window_start, hits FROM rate_limits WHERE bucket = ? AND identifier = ? FOR UPDATE');
            $select->bind_param('ss', $bucket, $identifier);
            $select->execute();
            $row = $select->get_result()->fetch_assoc();
            $select->close();

            $windowStart = (int) ($row['window_start'] ?? 0);
            $hits = (int) ($row['hits'] ?? 0);

            if ($windowStart <= 0 || ($now - $windowStart) >= $windowSeconds) {
                $windowStart = $now;
                $hits = 0;
            }

            $allowed = $hits < $max;
            if ($allowed) {
                $hits++;
            } else {
                $result['retry_after'] = max(1, ($windowStart + $windowSeconds) - $now);
            }

            $expiresAt = $windowStart + $windowSeconds + 60;
            $update = $db->prepare('UPDATE rate_limits SET window_start = ?, hits = ?, expires_at = ? WHERE bucket = ? AND identifier = ?');
            $update->bind_param('iiiss', $windowStart, $hits, $expiresAt, $bucket, $identifier);
            $update->execute();
            $update->close();

            $db->commit();

            $result['allowed'] = $allowed;
            $result['remaining'] = max(0, $max - $hits);
        } catch (Throwable $e) {
            try {
                $db->rollback();
            } catch (Throwable $ignored) {
                // ignore
            }
            error_log('Rate limiter error: ' . $e->getMessage());
            return null;
        }

        return $result;
    }
}

if (!function_exists('rate_limit_clear')) {
    function rate_limit_clear(string $bucket, string $identifier): void
    {
        $db = security_db();
        if ($db === null) {
            return;
        }

        try {
            $stmt = $db->prepare('DELETE FROM rate_limits WHERE bucket = ? AND identifier = ?');
            $bucket = substr($bucket, 0, 64);
            $identifier = substr($identifier, 0, 191);
            $stmt->bind_param('ss', $bucket, $identifier);
            $stmt->execute();
            $stmt->close();
        } catch (Throwable $e) {
            error_log('Rate limiter clear error: ' . $e->getMessage());
        }
    }
}

if (!function_exists('rate_limit_assert')) {
    function rate_limit_assert(string $bucket, string $identifier, int $max, int $windowSeconds, bool $json = true, bool $required = false): void
    {
        $state = rate_limit_hit($bucket, $identifier, $max, $windowSeconds);
        if ($state === null) {
            if ($required) {
                rate_limit_error(503, 'Service temporarily unavailable. Please try again later.', $json);
            }
            return;
        }
        if ($state['allowed']) {
            return;
        }

        $retryAfter = $state['retry_after'];
        header('Retry-After: ' . $retryAfter);
        header('X-RateLimit-Limit: ' . $max);
        header('X-RateLimit-Remaining: 0');
        rate_limit_error(429, 'Too many requests. Please wait ' . $retryAfter . ' seconds and try again.', $json);
    }
}

function rate_limit_error(int $status, string $message, bool $json): void
{
    http_response_code($status);
    if ($json) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'data' => null, 'message' => $message]);
    } else {
        header('Content-Type: text/plain; charset=UTF-8');
        echo $message;
    }
    exit;
}

function rate_limit_reset_token(bool $json): void
{
    $limits = security_config()['rate_limit'];
    rate_limit_assert('reset_token', security_client_ip(), $limits['reset_token_per_hour'], 3600, $json, true);
}
