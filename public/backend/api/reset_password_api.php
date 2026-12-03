<?php
require_once __DIR__ . '/../../bootstrap.php';
require_once __DIR__ . '/../../../app/handlers/Database.php';
require_once __DIR__ . '/../../../app/handlers/staffsHandler.php';

header('Content-Type: application/json');

function sendResponse($success, $data = null, $message = '', $httpCode = 200)
{
  http_response_code($httpCode);
  echo json_encode([
    'success' => $success,
    'data' => $data,
    'message' => $message,
    'error' => $success ? null : ($message ?: 'An error occurred')
  ]);
  exit;
}

function loadMailConfig()
{
  static $config = null;

  if ($config !== null) {
    return $config;
  }

  $configPath = __DIR__ . '/../../../app/config/mail.php';

  if (!file_exists($configPath)) {
    throw new \Exception('Mail configuration file is missing. Copy app/config/mail.example.php to app/config/mail.php and update the SMTP credentials.');
  }

  $loadedConfig = require $configPath;
  if (!is_array($loadedConfig)) {
    throw new \Exception('Mail configuration file must return an array.');
  }

  $requiredSmtpKeys = ['host', 'username', 'password', 'port', 'from_email', 'from_name'];
  foreach ($requiredSmtpKeys as $key) {
    if (empty($loadedConfig['smtp'][$key])) {
      throw new \Exception("Mail configuration missing smtp.{$key}. Please update app/config/mail.php.");
    }
  }

  $base = $loadedConfig['options']['base_url'] ?? '';
  $origin = is_string($base) ? security_url_origin($base, true) : '';
  if ($origin === '' || strpbrk($base, '?#') !== false
      || (security_is_production() && strpos($origin, 'https://') !== 0)) {
    throw new \Exception('Mail configuration requires a valid reset link base URL.');
  }

  $config = $loadedConfig;
  return $config;
}

function sendResetEmail($email, $token, $config)
{
  $mail = new \PHPMailer\PHPMailer\PHPMailer(true);

  try {
    // Server settings
    $mail->SMTPDebug = 0;
    $mail->CharSet = 'UTF-8';

    try {
      $mail->isSMTP();
      $mail->Host = $config['smtp']['host'];
      $verifyPeer = array_key_exists('verify_peer', $config['smtp'])
        ? (bool) $config['smtp']['verify_peer']
        : true;
      $mail->SMTPOptions = array(
        'ssl' => array(
          'verify_peer' => $verifyPeer,
          'verify_peer_name' => $verifyPeer,
          'allow_self_signed' => false
        )
      );
      $mail->SMTPAuth = true;
      $mail->Username = $config['smtp']['username'];
      $mail->Password = $config['smtp']['password'];
      $mail->SMTPSecure = $config['smtp']['encryption'] ?? 'tls';
      $mail->Port = $config['smtp']['port'];
    } catch (\Exception $e) {
      error_log('SMTP Configuration Error: ' . $e->getMessage());
      throw $e;
    }

    // Recipients
    $mail->setFrom($config['smtp']['from_email'], $config['smtp']['from_name']);
    $mail->addAddress($email);

    // Content
    $baseUrl = rtrim($config['options']['base_url'], '/');
    $resetLink = $baseUrl . "/reset_password.php?token=" . rawurlencode($token);
    $resetLink = e($resetLink);

    $mail->isHTML(true);
    $mail->Subject = 'Password Reset Request';
    $mail->Body = "
            <h2>Password Reset Request</h2>
            <p>You have requested to reset your password. Click the link below to proceed:</p>
            <p><a href='{$resetLink}'>Reset Password</a></p>
            <p>This link will expire in 1 hour.</p>
            <p>If you didn't request this, please ignore this email.</p>
        ";

    $mail->send();
    return true;
  } catch (\Exception $e) {
    error_log("Mailer Error: " . $e->getMessage());
    return false;
  }
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
  header('Allow: POST');
  sendResponse(false, null, 'Method not allowed', 405);
}
csrf_require(true);

$input = json_decode(file_get_contents('php://input'), true);
if (json_last_error() !== JSON_ERROR_NONE) {
  sendResponse(false, null, 'Invalid JSON data', 400);
}
$email = $input['email'] ?? '';
if (!is_string($email) || !filter_var(trim($email), FILTER_VALIDATE_EMAIL)) {
  sendResponse(false, null, 'A valid email address is required', 400);
}
$email = trim($email);

$limits = security_config()['rate_limit'];
rate_limit_assert('reset_ip', security_client_ip(), $limits['reset_per_ip_per_hour'], 3600, true, true);
rate_limit_assert('reset_email', hash('sha256', strtolower($email)), $limits['reset_per_email_per_hour'], 3600, true, true);

try {
  $staffHandler = new StaffsHandler((new Database())->getConnection());
  $staff = $staffHandler->getStaffByEmail($email);
} catch (Throwable $e) {
  error_log('Password reset lookup failed: ' . $e->getMessage());
  sendResponse(false, null, 'Service temporarily unavailable. Please try again later.', 503);
}

if ($staff) {
  try {
    $config = loadMailConfig();
    require_once __DIR__ . '/../../../vendor/autoload.php';
    $token = bin2hex(random_bytes(32));
    if ($staffHandler->updateResetToken($staff['staff_id'], $token, $staff['reset_token'])) {
      $sent = false;
      try {
        $sent = sendResetEmail($email, $token, $config);
      } finally {
        if (!$sent) {
          $staffHandler->restoreResetToken($staff['staff_id'], $token, $staff['reset_token'], $staff['reset_token_expiry']);
        }
      }
    }
  } catch (Throwable $e) {
    error_log('Password reset delivery failed: ' . $e->getMessage());
  }
}

sendResponse(true, null, 'If that email is registered, a reset link has been sent.');
