#!/usr/bin/env bash
#
# Security smoke tests. Use an isolated instance with a migrated database:
#   bash scripts/security-smoke.sh http://127.0.0.1:8080
#
set -euo pipefail

BASE="${1:-http://127.0.0.1:8080}"
BASE="${BASE%/}"
ORIGIN="$(printf '%s' "$BASE" | sed -E 's#^(https?://[^/]+).*#\1#')"
JAR="$(mktemp)"
TMP="$(mktemp)"
trap 'rm -f "$JAR" "$TMP"' EXIT

failures=0

pass() { printf '  ok   %s\n' "$1"; }
fail() { printf '  FAIL %s\n' "$1"; failures=$((failures + 1)); }

expect_status() {
  local label="$1" expected="$2"
  shift 2
  local status
  status="$(curl -sS -o /dev/null -w '%{http_code}' "$@")"
  if [ "$status" = "$expected" ]; then
    pass "$label ($status)"
  else
    fail "$label (expected $expected, got $status)"
  fi
}

expect_header() {
  local label="$1" pattern="$2"
  if grep -qi "$pattern" "$TMP"; then
    pass "$label"
  else
    fail "$label"
  fi
}

echo "Security smoke tests against $BASE"

# Establish a session and read the CSRF token from the login page.
curl -sS -c "$JAR" -b "$JAR" -o "$TMP" "$BASE/index.php"
TOKEN="$(sed -n 's/.*name="csrf_token" value="\([a-f0-9]*\)".*/\1/p' "$TMP")"
if [ -n "$TOKEN" ]; then pass "CSRF token issued"; else fail "CSRF token issued"; fi

refresh_body="$(curl -sS -D "$TMP" -b "$JAR" "$BASE/index.php?sign_in_token=1")"
expect_header "Sign-in token response prevents caching" '^Cache-Control: .*no-store'
if [ -n "$TOKEN" ] && [ "$refresh_body" = "{\"csrf_token\":\"$TOKEN\"}" ]; then
  pass "Sign-in token refresh matches the current session"
else
  fail "Sign-in token refresh matches the current session"
fi

curl -sS -D "$TMP" -o /dev/null "$BASE/index.php"
expect_header "X-Content-Type-Options" "^X-Content-Type-Options: *nosniff"
expect_header "X-Frame-Options" "X-Frame-Options: *DENY"
expect_header "Report-only CSP" "^Content-Security-Policy-Report-Only:"
expect_header "Session cookie policy" '^Set-Cookie: .*HttpOnly; SameSite=Lax'
expect_header "Referrer-Policy" "Referrer-Policy: *strict-origin"

if printf '%s' "$BASE" | grep -qi '^https://'; then
  expect_header "Strict-Transport-Security" "Strict-Transport-Security:"
fi

for endpoint in dashboard_api admin_dashboard_api reset_password_api update_password_api; do
  url="$BASE/backend/api/$endpoint.php"
  expect_status "$endpoint same-origin preflight" 204 \
    -X OPTIONS -H "Origin: $ORIGIN" -H 'Access-Control-Request-Method: POST' -D "$TMP" "$url"
  if grep -qi '^Access-Control-Allow-' "$TMP"; then fail "$endpoint preflight sent CORS headers"; fi
  expect_status "$endpoint cross-origin preflight" 403 \
    -X OPTIONS -H 'Origin: https://other.example' -H 'Access-Control-Request-Method: POST' -D "$TMP" "$url"
  if grep -qi '^Access-Control-Allow-' "$TMP"; then fail "$endpoint denial sent CORS headers"; fi
done

if [[ "$ORIGIN" == http://* ]]; then other_scheme="https://${ORIGIN#http://}"; else other_scheme="http://${ORIGIN#https://}"; fi
other_port="$(printf '%s' "$ORIGIN" | sed -E 's/:[0-9]+$//'):65534"
expect_status "same host, wrong scheme rejected" 403 -X OPTIONS -H "Origin: $other_scheme" "$BASE/index.php"
expect_status "same host, wrong port rejected" 403 -X OPTIONS -H "Origin: $other_port" "$BASE/index.php"

# Cross-origin state-changing request must be rejected.
expect_status "cross-origin login rejected" 403 \
  -X POST -H 'Origin: https://evil.example' -b "$JAR" \
  -d 'username=x&password=y' "$BASE/authentication/auth.php"

# Same-origin request without a CSRF token must be rejected.
expect_status "missing CSRF token rejected" 403 \
  -X POST -H "Origin: $ORIGIN" -b "$JAR" \
  -d 'username=x&password=y' "$BASE/authentication/auth.php"

curl -sS -o "$TMP" -b "$JAR" -d 'username=x&password=y' "$BASE/authentication/auth.php"
if grep -Fq 'href="../index.php"' "$TMP"; then
  pass "rejected sign-in links to a fresh form"
else
  fail "rejected sign-in links to a fresh form"
fi

# Logout must not be a GET.
expect_status "GET logout rejected" 405 -b "$JAR" "$BASE/authentication/logout.php"

# API mutations without a token must be rejected before authentication.
expect_status "API mutation without CSRF rejected" 403 \
  -X POST -H "Origin: $ORIGIN" -b "$JAR" \
  "$BASE/backend/api/parts_api.php?action=addPart"

expect_status "logout without CSRF rejected" 403 -X POST -b "$JAR" "$BASE/authentication/logout.php"
expect_status "reset request without CSRF rejected" 403 -X POST -b "$JAR" "$BASE/backend/api/reset_password_api.php"
expect_status "reset submission without CSRF rejected" 403 -X POST -b "$JAR" "$BASE/backend/api/update_password_api.php"
for endpoint in dashboard_api admin_dashboard_api; do
  expect_status "$endpoint requires GET" 405 -X POST "$BASE/backend/api/$endpoint.php"
  expect_status "$endpoint requires authentication" 401 "$BASE/backend/api/$endpoint.php"
done

if [ -n "$TOKEN" ]; then
  username="smoke_$$_$RANDOM"
  login=(-b "$JAR" -H "Origin: $ORIGIN" -d "username=$username&password=invalid&csrf_token=$TOKEN" "$BASE/authentication/auth.php")
  for attempt in 1 2 3 4 5; do
    expect_status "login attempt $attempt within window" 302 "${login[@]}"
  done
  expect_status "login throttled" 429 -D "$TMP" "${login[@]}"
  expect_header "throttle Retry-After" "^Retry-After: [1-9][0-9]*"
fi

if [ "$#" -ge 3 ]; then
  expect_status "HTTP redirects to HTTPS" 308 -D "$TMP" \
    -H 'Host: untrusted.example' -H 'X-Forwarded-Proto: https' -H 'X-Forwarded-For: 192.0.2.8' \
    "${2%/}/index.php?smoke=1"
  redirect="$(sed -n 's/^[Ll]ocation: *//p' "$TMP" | tr -d '\r')"
  if [ "$redirect" = "${3%/}/index.php?smoke=1" ]; then pass "canonical HTTPS Location"; else fail "canonical HTTPS Location"; fi
  if grep -qi '^Strict-Transport-Security:' "$TMP"; then fail "HTTP redirect sent HSTS"; else pass "HTTP redirect omits HSTS"; fi
fi

echo
if [ "$failures" -eq 0 ]; then
  echo "All security smoke tests passed."
  exit 0
fi

echo "$failures security smoke test(s) failed."
exit 1
