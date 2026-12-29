<?php
/**
 * Request a 6 digit OTP for password reset.
 *
 * Logged-in users may send: user_id, email, or api_token / Authorization Bearer.
 * Logged-out users should send: user_id (id or unique_user_id). The OTP is sent
 * to the email stored on that account.
 */
error_reporting(0);
ini_set('display_errors', 0);

include_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Only POST allowed']);
    exit;
}

function password_otp_input(): array
{
    $raw = file_get_contents('php://input');
    $json = [];
    if ($raw !== false && trim($raw) !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            $json = $decoded;
        }
    }
    return array_merge($json, $_POST);
}

function password_otp_error(string $message, int $code = 400, array $extra = []): void
{
    http_response_code($code);
    echo json_encode(array_merge([
        'status' => 'error',
        'message' => $message,
    ], $extra));
    exit;
}

function mask_password_email(string $email): string
{
    $parts = explode('@', $email, 2);
    if (count($parts) !== 2) {
        return $email;
    }
    $name = $parts[0];
    $domain = $parts[1];
    $visible = substr($name, 0, 2);
    return $visible . str_repeat('*', max(1, strlen($name) - 2)) . '@' . $domain;
}

function resolve_password_otp_user(mysqli $conn, array $input): ?array
{
    $userId = isset($input['user_id']) ? (int) $input['user_id'] : 0;
    $email = trim((string) ($input['email'] ?? ''));
    $apiToken = trim((string) ($input['api_token'] ?? ''));
    $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? '';

    if ($apiToken === '' && preg_match('/^Bearer\s+(.+)$/i', $authHeader, $matches)) {
        $apiToken = trim($matches[1]);
    }

    if ($userId > 0) {
        $stmt = $conn->prepare('SELECT id, unique_user_id, email FROM users WHERE id = ? OR unique_user_id = ? LIMIT 1');
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param("ss", $userId, $userId);
    } elseif ($apiToken !== '') {
        $stmt = $conn->prepare('SELECT id, unique_user_id, email FROM users WHERE api_token = ? LIMIT 1');
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('s', $apiToken);
    } elseif ($email !== '') {
        $stmt = $conn->prepare('SELECT id, unique_user_id, email FROM users WHERE email = ? LIMIT 1');
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('s', $email);
    } else {
        password_otp_error('user_id, email, or api_token is required');
    }

    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result && $result->num_rows > 0 ? $result->fetch_assoc() : null;
    $stmt->close();

    return $user ?: null;
}

function send_password_otp_email(string $email, string $otp): array
{
    $configFile = __DIR__ . '/email_config.php';
    if (!is_file($configFile)) {
        return ['ok' => false, 'message' => 'Email configuration missing'];
    }
    require $configFile;

    if (!defined('SMTP_HOST') || SMTP_HOST === '' || !defined('SMTP_USER') || SMTP_USER === '' || !defined('SMTP_PASSWORD') || SMTP_PASSWORD === '') {
        return ['ok' => false, 'message' => 'Email sender is not configured'];
    }

    $subject = defined('OTP_SUBJECT') ? OTP_SUBJECT : 'Your password reset code';
    $body = defined('OTP_BODY')
        ? str_replace(['{{OTP}}', '{OTP_CODE}'], $otp, OTP_BODY)
        : "Swan Star: Use this OTP to reset your password: {$otp}. This code is valid for 5 minutes. Do not share it with anyone.";

    $logoUrl = (defined('OTP_LOGO_URL') && OTP_LOGO_URL !== '') ? OTP_LOGO_URL : '';
    $html = '<p style="font-family: Arial, sans-serif; font-size: 16px;">' . nl2br(htmlspecialchars($body)) . '</p>';
    if ($logoUrl !== '') {
        $html = '<div style="font-family: Arial, sans-serif; max-width: 480px; margin: 0 auto;">'
            . '<p style="text-align:center;margin-bottom:24px;"><img src="' . htmlspecialchars($logoUrl) . '" alt="Logo" style="max-width:180px;height:auto;" /></p>'
            . '<p style="font-size:16px;line-height:1.5;color:#333;">' . nl2br(htmlspecialchars($body)) . '</p>'
            . '</div>';
    }

    $autoload = __DIR__ . '/vendor/autoload.php';
    if (!is_file($autoload)) {
        return ['ok' => false, 'message' => 'Email library missing'];
    }
    require_once $autoload;

    try {
        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = SMTP_HOST;
        $mail->SMTPAuth = true;
        $mail->Username = SMTP_USER;
        $mail->Password = SMTP_PASSWORD;
        $mail->SMTPSecure = defined('SMTP_SECURE') ? SMTP_SECURE : 'ssl';
        $mail->Port = defined('SMTP_PORT') ? (int) SMTP_PORT : 465;
        $mail->CharSet = 'UTF-8';
        $mail->SMTPOptions = [
            'ssl' => [
                'verify_peer' => false,
                'verify_peer_name' => false,
                'allow_self_signed' => true,
            ],
        ];
        $mail->setFrom(OTP_FROM_EMAIL, defined('OTP_FROM_NAME') ? OTP_FROM_NAME : '');
        $mail->addAddress($email);
        $mail->Subject = $subject;
        $mail->Body = $html;
        $mail->AltBody = $body;
        $mail->isHTML(true);
        $mail->send();
        return ['ok' => true, 'message_id' => null];
    } catch (Throwable $e) {
        return ['ok' => false, 'message' => 'Failed to send email', 'detail' => $e->getMessage()];
    }
}

$input = password_otp_input();
$user = resolve_password_otp_user($conn, $input);
if (!$user) {
    password_otp_error('User not found', 404);
}

$email = trim((string) ($user['email'] ?? ''));
if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    password_otp_error('No valid email is attached to this account', 400);
}
$email = filter_var($email, FILTER_SANITIZE_EMAIL);

$conn->query("
    CREATE TABLE IF NOT EXISTS email_otp (
        id INT AUTO_INCREMENT PRIMARY KEY,
        email VARCHAR(255) NOT NULL,
        otp_hash VARCHAR(64) NOT NULL,
        expires_at DATETIME NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_email (email),
        INDEX idx_expires (expires_at)
    )
");

$rate = $conn->prepare('SELECT 1 FROM email_otp WHERE email = ? AND created_at > DATE_SUB(NOW(), INTERVAL 60 SECOND) LIMIT 1');
$rate->bind_param('s', $email);
$rate->execute();
if ($rate->get_result()->num_rows > 0) {
    $rate->close();
    password_otp_error('Please wait 60 seconds before requesting another OTP', 429);
}
$rate->close();

$otp = (string) random_int(100000, 999999);
$otpHash = hash('sha256', $otp);
$expiresAt = date('Y-m-d H:i:s', time() + 300);

$del = $conn->prepare('DELETE FROM email_otp WHERE email = ?');
$del->bind_param('s', $email);
$del->execute();
$del->close();

$ins = $conn->prepare('INSERT INTO email_otp (email, otp_hash, expires_at) VALUES (?, ?, ?)');
$ins->bind_param('sss', $email, $otpHash, $expiresAt);
if (!$ins->execute()) {
    $ins->close();
    password_otp_error('Failed to store OTP', 500);
}
$ins->close();

$sent = send_password_otp_email($email, $otp);
if (!$sent['ok']) {
    $cleanup = $conn->prepare('DELETE FROM email_otp WHERE email = ?');
    $cleanup->bind_param('s', $email);
    $cleanup->execute();
    $cleanup->close();
    password_otp_error($sent['message'], 500, ['detail' => $sent['detail'] ?? null]);
}

$response = [
    'status' => 'success',
    'message' => 'OTP sent to user email',
    'data' => [
        'user_id' => (int) $user['id'],
        'unique_user_id' => $user['unique_user_id'] ?? null,
        'email' => mask_password_email($email),
        'expires_in_seconds' => 300,
    ],
];
if (!empty($sent['message_id'])) {
    $response['message_id'] = $sent['message_id'];
}

echo json_encode($response);
