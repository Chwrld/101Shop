# Repair System

A web-based repair service management system with comprehensive user management and security features.

## Setup Instructions

### 1. Clone the Repository

```bash
git clone https://github.com/CodeWithErza/RepairSystem.git
cd RepairSystem
```

### 2. Install Dependencies

```bash
composer install
```

This will:

- Install required packages (including PHPMailer for email notifications)
- Set up autoloading
- Create initial configuration files

### 3. Database Setup

1. Create a MySQL database named 'repairsystem'
2. Import the main database schema:
   ```bash
   mysql -u root repairsystem < database/schema/repairsystem.sql
   ```
3. Apply the password reset feature migration:
   ```bash
   mysql -u root repairsystem < database/migrations/add_reset_token_fields.sql
   ```
4. Only for databases created before the progress-comments feature — apply the
   progress-comments migration (it also adds any columns missing from an older
   `service_progress_comments` table, and is safe to re-run):
   ```bash
   mysql -u root repairsystem < database/migrations/add_service_progress_comments.sql
   ```
5. Configure database connection in `app/config/database.php`:
   ```php
   return [
       'host' => 'localhost',
       'dbname' => 'repairsystem',
       'username' => 'root',
       'password' => ''
   ];
   ```

### 4. Email Configuration (Required for Password Reset)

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

Docker is also supported for local development and self-hosted deployments; see [`DOCKER_DEPLOYMENT.md`](DOCKER_DEPLOYMENT.md).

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
  requests. Docker initializes it for new database volumes. Limits return
  HTTP `429` with `Retry-After`. If the store is unavailable, login and password
  reset return `503`. Other APIs log the failure and continue with session and
  role validation.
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

Run the security smoke tests against a running instance:

```bash
bash scripts/security-smoke.sh http://localhost:8080
```

Use an isolated instance with a migrated database. The smoke script consumes
the login rate limit on the current client IP. To check the HTTPS redirect as
well, pass a production HTTP endpoint and its expected HTTPS origin as the
second and third arguments.

Build the flattened InfinityFree artifact with `bash scripts/build-infinityfree.sh`.
Serve it with Apache and allow `AuthConfig` overrides so the bundled
`.htaccess` files protect `app/`, `vendor/`, and `storage/`. The build excludes
local credentials and runtime logs. Configure database and mail credentials on
the host after uploading.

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
