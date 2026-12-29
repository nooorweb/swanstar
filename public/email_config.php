<?php
/**
 * Email configuration for OTP (Swan Star).
 * Copy real mailbox values into the environment or a local untracked override.
 */

define('OTP_FROM_EMAIL', getenv('OTP_FROM_EMAIL') ?: 'support@swanstarvoice.online');
define('OTP_FROM_NAME', getenv('OTP_FROM_NAME') ?: 'Swan Star Support Team');

define('SMTP_HOST', getenv('SMTP_HOST') ?: 'mail.example.com');
define('SMTP_PORT', (int) (getenv('SMTP_PORT') ?: 465));
define('SMTP_SECURE', getenv('SMTP_SECURE') ?: 'ssl');
define('SMTP_USER', getenv('SMTP_USER') ?: 'support@swanstarvoice.online');
define('SMTP_PASSWORD', getenv('SMTP_PASSWORD') ?: '<CHANGE_ME>');
define('IMAP_HOST', getenv('IMAP_HOST') ?: 'mail.example.com');

define('OTP_LOGO_URL', getenv('OTP_LOGO_URL') ?: 'https://swanstarvoice.online/uploads/logos/logo.jpeg');

define('OTP_SUBJECT', 'Your Swan Star verification code');
define('OTP_BODY', "Swan Star: Use this OTP to reset your password: {OTP_CODE}. This code is valid for 5 minutes. Do not share it with anyone.");
