<?php
/**
 * Email configuration for OTP (Resend API). Copy to email_config.php.
 * Sign up & get API key: https://resend.com (then https://resend.com/api-keys)
 * Verify your domain in Resend so "From" address is allowed.
 */

define('OTP_FROM_EMAIL', 'onboarding@resend.dev');  // Use your verified domain in production
define('OTP_FROM_NAME', 'Swan Star');

define('RESEND_API_KEY', 're_your_api_key');       // From https://resend.com/api-keys

// Logo at top of OTP email (full URL, e.g. https://yourdomain.com/logo.png)
define('OTP_LOGO_URL', 'https://yourdomain.com/logo.png');

// Optional: custom subject and body (use {{OTP}} or {OTP_CODE})
// define('OTP_SUBJECT', 'Your verification code');
// define('OTP_BODY', "Your one-time verification code is: {{OTP}}\n\nThis code expires in 10 minutes. Do not share it with anyone.");
