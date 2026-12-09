# Repair System

A web-based repair service management system with comprehensive user management and security features.

## Local Development with Docker

Install Docker with the Compose plugin and start Docker Desktop or the Docker
daemon. On Windows, the standard setup works in PowerShell or Git Bash/UCRT64.
Use PowerShell for the flat-stack setup and Git Bash for the smoke tests.
Both Docker workflows run PHP and MySQL in containers. You can leave Laragon
stopped and skip installing PHP or MySQL on Windows.
If you already have a checkout, skip the clone and run the remaining commands
from the repository root.

```sh
git clone https://github.com/Chwrld/101Shop.git
cd 101Shop
```

### 1. Install dependencies and start the app

In PowerShell, macOS, or Linux, install the Composer dependencies with this command.

```sh
docker run --rm --mount "type=bind,source=$PWD,target=/app" --workdir /app composer:2 install --no-interaction
```

In Git Bash or UCRT64 on Windows, use the command below. `pwd -W` supplies the
Windows path to your checkout, and `MSYS2_ARG_CONV_EXCL='*'` disables shell path
conversion for this command so Docker receives `/app` as the container path.
[Docker troubleshooting guide](https://docs.docker.com/desktop/troubleshoot-and-support/troubleshoot/topics/) ·
[MSYS2 path conversion](https://www.msys2.org/docs/filesystem-paths/)

```bash
MSYS2_ARG_CONV_EXCL='*' docker run --rm \
  --mount "type=bind,source=$(pwd -W),target=/app" \
  --workdir /app composer:2 install --no-interaction
```

Once Composer finishes, start the app and MySQL.

```sh
docker compose up -d --build web mysql
docker compose ps
```

Composer installs `vendor/` into your checkout and creates a local mail
configuration from the example when needed. Compose mounts your checkout into
the web container, so PHP file edits take effect without rebuilding.
If you already have `app/config/database.local.php` from a host PHP setup,
move it aside or update it for Docker. It overrides the Compose database
settings, which use the host `mysql` and port `3306` inside the network.

On a fresh database volume, MySQL imports the schema and creates the rate-limit
table automatically. Wait for MySQL to finish initializing, then open
[http://localhost:8080](http://localhost:8080/). To watch startup or diagnose a
failed connection, run `docker compose logs -f web mysql`.

If you are reusing an older volume and login returns HTTP 503, check the web
logs. If the `rate_limits` table is missing, copy the migration into the MySQL
container and run it from the MySQL prompt.

```sh
docker compose cp database/migrations/add_security_tables.sql mysql:/tmp/add_security_tables.sql
docker compose exec mysql mysql -u root -p repairsystem
```

```sql
SOURCE /tmp/add_security_tables.sql;
```

### 2. Create a local test admin

If you need a login for your local database, replace the placeholder with a
local test password and generate its hash. Open the MySQL prompt and enter
the MySQL root password configured in [docker-compose.yml](docker-compose.yml).

```sh
docker compose exec web php -r "echo password_hash('replace-with-a-local-test-password', PASSWORD_DEFAULT), PHP_EOL;"
docker compose exec mysql mysql -u root -p repairsystem
```

Paste the generated hash into the SQL statement below.

```sql
INSERT INTO staffs (full_name, username, email, password, role, status)
VALUES ('Local Admin', 'local_admin', 'local-admin@example.test',
        'paste-the-generated-hash-here', 'Admin', 'Active');
```

Sign in as `local_admin` with the original test password. Use the Staff module
to create additional accounts for role and access testing.

### 3. Run local tests

Run the security smoke tests from Bash with `curl` installed.

```sh
tr -d '\r' < scripts/security-smoke.sh | bash -s -- http://localhost:8080
```

The script checks security headers, request origin checks, CSRF protection,
and login throttling. It consumes login attempts for your IP, so use your
local test database and allow the 15-minute rate-limit window to reset if
repeated runs return HTTP 429 earlier than expected.

For a manual check, sign in as an Admin and open the dashboard and Staff
module. Create a Technician or Secretary and verify that account opens the
staff dashboard. To test email delivery or password reset, complete the mail
configuration below and use a test mailbox.

Run `docker compose down` to stop the stack and keep the local MySQL volume.

## Email Configuration for Password Reset

1. Create a Gmail account or use an existing one
2. Set up 2-Factor Authentication in your Gmail account
3. Generate an App Password:

   - Go to Google Account Settings > Security
   - Under 2-Step Verification, click on 'App passwords'
   - Select 'Other' as app and give it a name (e.g., 'RepairSystem')
   - Copy the generated 16-character password

4. Set up mail configuration:

   - Copy the example config: `cp app/config/mail.example.php app/config/mail.php`
   - Edit `app/config/mail.php` with your SMTP credentials:

   ```php
   return [
       'smtp' => [
           'host' => 'smtp.gmail.com',
           'port' => 587,
           'username' => 'your-email@gmail.com',
           'password' => 'your-16-char-app-password',
           'from_email' => 'your-email@gmail.com',
           'from_name' => 'Repair System'
       ],
       'options' => [
           'base_url' => 'http://localhost:8080',
           'token_expiry' => 3600,
           'reset_link_expiry' => '+1 hour'
       ]
   ];
   ```

   > ⚠️ IMPORTANT: Security Notes
   >
   > - The `app/config/mail.php` file contains sensitive information and is excluded from git
   > - Never commit your actual mail.php file
   > - Each team member should maintain their own mail.php file locally
   > - Use mail.example.php as a template for configuration

## Features

### Authentication & Security

- Secure login system with password hashing
- Password reset functionality with email verification
- Token-based password reset with 1-hour expiry
- Session management with automatic cleanup
- Protection against brute force attacks

### Staff Management

- Staff registration and profile management
- Role-based access control
- Activity logging and last login tracking
- Password change functionality

### Business Operations

- Customer Management
- Service Reports
- Parts Inventory
- Transaction Tracking

### Email Notifications

- Password reset links
- Account notifications
- Service status updates

## Directory Structure

```
101Shop/
├── public/                  # DocumentRoot — the only web-served directory
│   ├── index.php            # Login
│   ├── forgot_password.php
│   ├── reset_password.php
│   ├── bootstrap.php        # Shim -> app/bootstrap.php
│   ├── authentication/      # Login / logout handlers
│   ├── views/               # Admin pages
│   ├── staff/               # Staff pages
│   ├── backend/api/         # JSON API endpoints
│   ├── css/
│   ├── js/
│   └── img/
├── app/                     # Never web-served
│   ├── bootstrap.php        # Session, headers, timezone
│   ├── config/              # app.php, database.php, mail.php
│   ├── handlers/            # Business logic and data access
│   └── layout/              # Admin sidebar/navbar partials
├── database/
│   ├── schema/              # SQL dumps
│   ├── migrations/
│   └── seeders/
├── docker/                  # Apache/PHP hardening + vhost
├── storage/logs/            # Writable logs
├── docs/                    # Deployment and fix plans
└── vendor/                  # Composer dependencies
```

## Deployment

Deployment instructions for the current target platform are in [`docs/deploy/oracle-cloud-deployment.md`](docs/deploy/oracle-cloud-deployment.md).

For self-hosted Docker deployments, see [`DOCKER_DEPLOYMENT.md`](DOCKER_DEPLOYMENT.md).

### Test the InfinityFree upload with Docker

Use the standard stack on port `8080` for development. Before deploying to
InfinityFree, use the flat stack on port `8090` to test the generated upload
with Apache's `.htaccess` rules and a separate MySQL volume.
If both stacks are running, use separate browser profiles for sign-in tests
because cookies for `localhost` are shared across ports.

This workflow requires `docker-compose.flat.yml` and `docker/Dockerfile.flat`.
These files are Git-ignored and must already be present in your checkout.

1. Run the Composer install command from [local development](#1-install-dependencies-and-start-the-app)
   if you haven't installed the dependencies. From the repository root in
   PowerShell, build `dist-infinityfree/` and start the flat stack.

   ```powershell
   docker run --rm --mount "type=bind,source=$PWD,target=/app" --workdir /app/scripts php:8.4-cli bash -o pipefail -c "sed 's/[[:space:]]$//' build-infinityfree.sh | bash -s"
   docker compose -p 101shop-flat -f docker-compose.flat.yml up -d --build
   docker compose -p 101shop-flat -f docker-compose.flat.yml ps
   ```

   The build command handles Windows line endings. Rebuild the artifact after
   source changes because the flat web container serves the generated files.

2. Apply the security migration once per flat MySQL volume. The flat stack
   imports the base schema automatically. Login requires the `rate_limits`
   table. When prompted, enter the MySQL root password configured in
   `docker-compose.flat.yml`.

   ```powershell
   docker compose -p 101shop-flat -f docker-compose.flat.yml cp database/migrations/add_security_tables.sql mysql:/tmp/add_security_tables.sql
   docker compose -p 101shop-flat -f docker-compose.flat.yml exec mysql mysql -u root -p repairsystem
   ```

   ```sql
   SOURCE /tmp/add_security_tables.sql;
   ```

   To create a test login, generate a hash with the command below in a second
   terminal. Then run the [test-admin INSERT](#2-create-a-local-test-admin)
   in the flat MySQL prompt.

   ```powershell
   docker compose -p 101shop-flat -f docker-compose.flat.yml exec flat-web php -r "echo password_hash('replace-with-a-local-test-password', PASSWORD_DEFAULT), PHP_EOL;"
   ```

3. Open [http://localhost:8090](http://localhost:8090/) and try signing in.
   Run the security smoke tests from Git Bash.

   ```bash
   tr -d '\r' < scripts/security-smoke.sh | bash -s -- http://localhost:8090
   ```

   In PowerShell, confirm each request below returns HTTP `403`.

   ```powershell
   curl.exe -I http://localhost:8090/app/bootstrap.php
   curl.exe -I http://localhost:8090/vendor/autoload.php
   curl.exe -I http://localhost:8090/storage/
   ```

4. After the checks pass, upload the **contents** of `dist-infinityfree/` to
   InfinityFree's `htdocs/`, including the generated `.htaccess` files.
   The build excludes local database and mail credentials and runtime logs.
   Configure the database and mail credentials on the host after uploading.

Run `docker compose -p 101shop-flat -f docker-compose.flat.yml down` to stop the
flat stack and preserve its MySQL volume.

## Testing the Password Reset Feature

1. Click 'Forgot Password' on the login page
2. Enter your email address
3. Check your email for the reset link
4. Click the link (valid for 1 hour)
5. Enter your new password

## Troubleshooting

### Email Issues

- Verify SMTP credentials in `app/config/mail.php`
- Check if App Password is correct
- Ensure email address matches Gmail account
- Check spam folder for reset emails

### Database Issues

- Verify database connection settings
- Ensure reset token fields are added to staff table
- Check if MySQL server is running
- Verify table permissions

### Token Expiry Issues

- Check server timezone settings
- Verify system time is correct
- Ensure reset_token_expiry field is TIMESTAMP

## Security Hardening

The application includes the following protections:

- **CSRF tokens** on every state-changing request. Tokens are issued per session
  and sent on same-origin writes by `public/js/security.js` via the `X-CSRF-Token`
  header. Classic forms carry a hidden `csrf_token` field. Logout is POST-only.
- **Rate limiting** for login (per IP and per username), password-reset emails,
  reset-token attempts, and API traffic. Limits are stored in the `rate_limits`
  table. Apply `database/migrations/add_security_tables.sql` before serving
  requests. The standard Docker stack initializes it for new database volumes.
  Limits return HTTP `429` with `Retry-After`. If the store is unavailable,
  login and password reset return `503`. Other APIs log the failure and
  continue with session and role validation.
- **Transport security**: production HTTP requests redirect to HTTPS and
  `Strict-Transport-Security` is sent over verified TLS. Set `APP_ENV=production`
  and configure a canonical `APP_URL`. To use Apache's configured host instead,
  set `ServerName`, `UseCanonicalName On`, and `SetEnv APP_CANONICAL_SERVER_NAME 1`
  in server or virtual-host configuration.
- **CORS**: the app is strictly same-origin. No `Access-Control-Allow-Origin`
  headers are emitted. Origin checks include scheme, host, and effective port.
  Same-origin preflights return `204` and cross-origin preflights return `403`.
- **Security headers**: CSP in report-only mode, COOP, CORP,
  `X-Content-Type-Options`, `X-Frame-Options`, and `Referrer-Policy`.
- **Injection hardening**: prepared statements, explicit `utf8mb4` on both PDO
  and mysqli connections, output escaping on rendered values, integer ID
  validation, and generic API errors that do not leak exception details.

Relevant environment variables (see `.env.example`):

| Variable | Purpose |
| --- | --- |
| `APP_ENV` | Set to `production` to enable HTTPS redirect and HSTS. |
| `APP_URL` | Canonical HTTPS origin, with an optional port. Configure the reset link base separately in the mail configuration. |
| `TRUSTED_PROXIES` | Comma-separated exact proxy IPs trusted for `X-Forwarded-Proto` and `X-Forwarded-For`. Proxies should overwrite the scheme header and append the connecting client IP or replace the address header. |
| `CSP_REPORT_URI` | Optional CSP violation collector. |

See [Run local tests](#3-run-local-tests) for the security smoke tests. To also
check an HTTPS redirect, pass the HTTP endpoint and its expected HTTPS origin
as the second and third arguments.

See [Test the InfinityFree upload with Docker](#test-the-infinityfree-upload-with-docker)
for testing the deployment artifact and its `.htaccess` rules.

## Security Notes

- Never commit `app/config/mail.php` as it contains sensitive information
- Always use App Passwords, never your main Gmail password
- Keep the vendor directory in .gitignore
- Regularly update dependencies
- Monitor failed login attempts
- Review password reset logs periodically

## Development Notes

### For Team Members

1. Create your own `app/config/mail.php` from the example
2. Generate your own Gmail App Password
3. Use separate test email accounts for development
4. Never push sensitive configuration files

### Setting Up Test Environment

1. Create test staff accounts
2. Configure test email accounts
3. Verify password reset flow
4. Check email templates
5. Test token expiration
