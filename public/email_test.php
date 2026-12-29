<?php
/**
 * Test email config and SMTP connection. Run in browser or: php email_test.php
 * Helps debug "Failed to send email" – shows what is configured and the real SMTP error.
 * DELETE or protect this file in production (it exposes config status).
 */
header('Content-Type: application/json; charset=utf-8');

$base = __DIR__;
$config_path = $base . '/email_config.php';
$config_exists = is_file($config_path);
$vendor_autoload = $base . '/vendor/autoload.php';
$vendor_exists = is_file($vendor_autoload);

$out = [
    'email_config.php'     => $config_exists ? 'found' : 'MISSING – copy from email_config.sample.php',
    'vendor/autoload.php'  => $vendor_exists ? 'found' : 'MISSING – run: composer install',
];

if (!$config_exists) {
    echo json_encode($out, JSON_PRETTY_PRINT);
    exit;
}

include $config_path;
$out['OTP_FROM_EMAIL'] = defined('OTP_FROM_EMAIL') ? OTP_FROM_EMAIL : 'not set';
$out['OTP_FROM_NAME']  = defined('OTP_FROM_NAME') ? OTP_FROM_NAME : 'not set';
$out['SMTP_HOST']      = defined('SMTP_HOST') ? SMTP_HOST : 'not set';
$out['SMTP_PORT']      = defined('SMTP_PORT') ? SMTP_PORT : 'not set';
$out['SMTP_SECURE']    = defined('SMTP_SECURE') ? SMTP_SECURE : 'not set';
$out['SMTP_USER']      = defined('SMTP_USER') && SMTP_USER !== '' ? SMTP_USER : 'not set (required)';
$out['SMTP_PASSWORD']  = (defined('SMTP_PASSWORD') && SMTP_PASSWORD !== '') ? '*** set ***' : 'not set (required)';

if (!defined('SMTP_USER') || SMTP_USER === '' || !defined('SMTP_PASSWORD') || SMTP_PASSWORD === '') {
    $out['smtp_test'] = 'skipped – set SMTP_USER and SMTP_PASSWORD in email_config.php';
    echo json_encode($out, JSON_PRETTY_PRINT);
    exit;
}

if (!$vendor_exists) {
    $out['smtp_test'] = 'skipped – composer install needed';
    echo json_encode($out, JSON_PRETTY_PRINT);
    exit;
}

require_once $vendor_autoload;
$mail = new \PHPMailer\PHPMailer\PHPMailer(true);
$mail->isSMTP();
$mail->Host       = defined('SMTP_HOST') ? SMTP_HOST : 'localhost';
$mail->SMTPAuth   = true;
$mail->Username   = SMTP_USER;
$mail->Password   = SMTP_PASSWORD;
$mail->SMTPSecure = defined('SMTP_SECURE') ? SMTP_SECURE : 'tls';
$mail->Port       = defined('SMTP_PORT') ? (int) SMTP_PORT : 587;
$mail->SMTPOptions = [
    'ssl' => [
        'verify_peer'       => false,
        'verify_peer_name'  => false,
        'allow_self_signed' => true,
    ],
];
$mail->setFrom(OTP_FROM_EMAIL, OTP_FROM_NAME ?? '');
$mail->addAddress(OTP_FROM_EMAIL);
$mail->Subject = 'Test';
$mail->Body    = 'Test';

try {
    $mail->send();
    $out['smtp_test'] = 'OK – test email sent to ' . OTP_FROM_EMAIL;
} catch (Throwable $e) {
    $out['smtp_test'] = 'FAILED';
    $out['smtp_error'] = $e->getMessage();
}

echo json_encode($out, JSON_PRETTY_PRINT);
