<?php
/**
 * Send OTP to email via SMTP.
 * Configuration: email_config.php with SMTP_* and OTP_* constants.
 *
 * POST (JSON or form): email (required)
 * Response: { "status": "success", "message": "OTP sent to your email" } or error
 */

include_once __DIR__ . '/config.php';

$config_file = __DIR__ . '/email_config.php';
if (!is_file($config_file)) {
    header('Content-Type: application/json; charset=utf-8');
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Email configuration missing.']);
    exit;
}
require $config_file;

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Only POST allowed']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true) ?: $_POST ?: [];
$email = trim((string) ($input['email'] ?? ''));

if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Valid email is required']);
    exit;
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

$rate = $conn->prepare("SELECT 1 FROM email_otp WHERE email = ? AND created_at > DATE_SUB(NOW(), INTERVAL 60 SECOND) LIMIT 1");
$rate->bind_param("s", $email);
$rate->execute();
if ($rate->get_result()->num_rows > 0) {
    $rate->close();
    http_response_code(429);
    echo json_encode(['status' => 'error', 'message' => 'Please wait 60 seconds before requesting another OTP']);
    exit;
}
$rate->close();

$otp = (string) random_int(100000, 999999);
$otp_hash = hash('sha256', $otp);
$expires_at = date('Y-m-d H:i:s', time() + 300);

$del = $conn->prepare("DELETE FROM email_otp WHERE email = ?");
$del->bind_param("s", $email);
$del->execute();
$del->close();

$ins = $conn->prepare("INSERT INTO email_otp (email, otp_hash, expires_at) VALUES (?, ?, ?)");
$ins->bind_param("sss", $email, $otp_hash, $expires_at);
if (!$ins->execute()) {
    $ins->close();
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Failed to store OTP']);
    exit;
}
$ins->close();

$subject    = defined('OTP_SUBJECT') ? OTP_SUBJECT : 'Your verification code';
$body       = defined('OTP_BODY') ? str_replace(['{{OTP}}', '{OTP_CODE}'], $otp, OTP_BODY) : "Darkparty: Use this OTP to reset your password: {$otp}. This code is valid for 5 minutes. Do not share it with anyone.";

$logo_url = (defined('OTP_LOGO_URL') && OTP_LOGO_URL !== '') ? OTP_LOGO_URL : '';
$html_body = '';
if ($logo_url !== '') {
    $html_body = '
    <div style="font-family: Arial, sans-serif; max-width: 480px; margin: 0 auto;">
        <p style="text-align: center; margin-bottom: 24px;">
            <img src="' . htmlspecialchars($logo_url) . '" alt="Logo" style="max-width: 180px; height: auto;" />
        </p>
        <p style="font-size: 16px; line-height: 1.5; color: #333;">' . nl2br(htmlspecialchars($body)) . '</p>
    </div>';
} else {
    $html_body = '<p style="font-family: Arial, sans-serif; font-size: 16px;">' . nl2br(htmlspecialchars($body)) . '</p>';
}

if (!defined('SMTP_HOST') || SMTP_HOST === '' || !defined('SMTP_USER') || SMTP_USER === '' || !defined('SMTP_PASSWORD') || SMTP_PASSWORD === '') {
    $d = $conn->prepare("DELETE FROM email_otp WHERE email = ?");
    $d->bind_param("s", $email);
    $d->execute();
    $d->close();
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Email sender is not configured']);
    exit;
}

$autoload = __DIR__ . '/vendor/autoload.php';
if (!is_file($autoload)) {
    $d = $conn->prepare("DELETE FROM email_otp WHERE email = ?");
    $d->bind_param("s", $email);
    $d->execute();
    $d->close();
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Email library missing']);
    exit;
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
    $mail->Body = $html_body;
    $mail->AltBody = $body;
    $mail->isHTML(true);
    $mail->send();
} catch (Throwable $e) {
    $d = $conn->prepare("DELETE FROM email_otp WHERE email = ?");
    $d->bind_param("s", $email);
    $d->execute();
    $d->close();
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => 'Failed to send email.',
        'detail' => $e->getMessage(),
    ]);
    exit;
}

$out = [
    'status'  => 'success',
    'message' => 'OTP sent to your email',
    'hint'    => 'If you do not receive it: 1) Check spam/junk. 2) Confirm the Hostinger mailbox and domain SMTP settings are active.',
];
echo json_encode($out);
