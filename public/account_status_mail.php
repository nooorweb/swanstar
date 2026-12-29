<?php
/**
 * Swan Star account ban/unban email notifications.
 * Email failure never blocks the moderation action.
 */

function sukoon_status_mail_load_config(): void
{
    foreach (['email_config.php', 'staff_app_mail_webhook.php'] as $file) {
        $path = __DIR__ . '/' . $file;
        if (is_file($path)) {
            require_once $path;
        }
    }
}

function sukoon_status_mail_html(string $title, string $bodyHtml): string
{
    sukoon_status_mail_load_config();
    $logo = defined('OTP_LOGO_URL') && OTP_LOGO_URL !== ''
        ? OTP_LOGO_URL
        : 'https://swanstarvoice.online/uploads/logos/logo.jpeg';
    return '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>'
        . htmlspecialchars($title, ENT_QUOTES, 'UTF-8')
        . '</title></head><body style="margin:0;padding:0;background:#f4f6f8;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">'
        . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f4f6f8;padding:24px 12px;"><tr><td align="center">'
        . '<table role="presentation" width="560" cellspacing="0" cellpadding="0" style="background:#fff;border-radius:12px;overflow:hidden;border:1px solid #e5e7eb;">'
        . '<tr><td style="padding:28px 28px 14px;text-align:center;background:linear-gradient(135deg,#0f172a,#78350f);">'
        . '<img src="' . htmlspecialchars($logo, ENT_QUOTES, 'UTF-8') . '" alt="Swan Star Voice Chat Room" width="84" height="84" style="border-radius:16px;border:2px solid rgba(255,255,255,.35);display:block;margin:0 auto 14px;object-fit:cover;">'
        . '<div style="font-size:18px;font-weight:700;color:#fff;">Swan Star Voice Chat Room</div></td></tr>'
        . '<tr><td style="padding:28px;font-size:15px;line-height:1.65;color:#334155;">'
        . '<h1 style="margin:0 0 18px;font-size:20px;color:#0f172a;">' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</h1>'
        . $bodyHtml
        . '</td></tr><tr><td style="padding:16px 28px 24px;font-size:12px;color:#94a3b8;text-align:center;border-top:1px solid #eef2f7;">'
        . 'This message was sent by <strong style="color:#64748b;">Swan Star Support Team</strong>.'
        . '</td></tr></table></td></tr></table></body></html>';
}

/** @return array{ok:bool,message:string} */
function sukoon_status_mail_send(string $toEmail, string $subject, string $htmlBody): array
{
    sukoon_status_mail_load_config();
    $toEmail = trim($toEmail);
    if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'message' => 'user_email_missing'];
    }

    // Reuse Sukoon's proven Gmail Apps Script bridge (DigitalOcean blocks SMTP).
    $staffMailer = __DIR__ . '/staff_app_mail.php';
    if (is_file($staffMailer)) {
        require_once $staffMailer;
        if (function_exists('staff_app_send_mail')) {
            return staff_app_send_mail($toEmail, $subject, $htmlBody);
        }
    }

    $webhookUrl = defined('STAFF_APP_MAIL_WEBHOOK_URL')
        ? trim((string) STAFF_APP_MAIL_WEBHOOK_URL)
        : '';
    if ($webhookUrl !== '') {
        $payload = json_encode([
            'to' => $toEmail,
            'subject' => $subject,
            'html' => $htmlBody,
            'fromName' => 'Swan Star Support Team',
            'fromEmail' => 'support@swanstarvoice.online',
            'key' => defined('STAFF_APP_MAIL_WEBHOOK_KEY')
                ? STAFF_APP_MAIL_WEBHOOK_KEY
                : (getenv('STAFF_APP_MAIL_WEBHOOK_KEY') ?: '<CHANGE_ME>'),
        ]);
        $ch = curl_init($webhookUrl);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 25,
        ]);
        $response = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        if (!$error) {
            $data = json_decode((string) $response, true);
            if ((is_array($data) && !empty($data['ok']))
                || ($code >= 200 && $code < 400 && $response !== false && $response !== '')) {
                return ['ok' => true, 'message' => 'sent_via_webhook'];
            }
        }
    }

    $autoload = __DIR__ . '/vendor/autoload.php';
    if (!is_file($autoload)
        || !defined('SMTP_HOST')
        || !defined('SMTP_USER')
        || !defined('SMTP_PASSWORD')
        || SMTP_PASSWORD === '') {
        return ['ok' => false, 'message' => 'mail_sender_unavailable'];
    }
    try {
        require_once $autoload;
        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = SMTP_HOST;
        $mail->SMTPAuth = true;
        $mail->Username = SMTP_USER;
        $mail->Password = SMTP_PASSWORD;
        $mail->SMTPSecure = defined('SMTP_SECURE') ? SMTP_SECURE : 'ssl';
        $mail->Port = defined('SMTP_PORT') ? (int) SMTP_PORT : 465;
        $mail->CharSet = 'UTF-8';
        $mail->Timeout = 10;
        $mail->setFrom('support@swanstarvoice.online', 'Swan Star Support Team');
        $mail->addReplyTo('support@swanstarvoice.online', 'Swan Star Support');
        $mail->addAddress($toEmail);
        $mail->Subject = $subject;
        $mail->isHTML(true);
        $mail->Body = $htmlBody;
        $mail->AltBody = trim(preg_replace('/\s+/', ' ', strip_tags($htmlBody)));
        $mail->send();
        return ['ok' => true, 'message' => 'sent_via_smtp'];
    } catch (Throwable $e) {
        return ['ok' => false, 'message' => $e->getMessage()];
    }
}

function sukoon_send_ban_email(
    string $email,
    string $userId,
    string $banDuration,
    ?string $bannedUntil = null
): array {
    $id = htmlspecialchars($userId, ENT_QUOTES, 'UTF-8');
    $isPermanent = ($banDuration === 'permanent');
    $durationLabels = [
        '1hour' => '1 hour', '1day' => '1 day', '3days' => '3 days',
        '7days' => '7 days', '1month' => '1 month',
    ];
    $duration = htmlspecialchars($durationLabels[$banDuration] ?? $banDuration, ENT_QUOTES, 'UTF-8');
    $description = $isPermanent ? 'permanently banned' : 'temporarily banned for ' . $duration;
    $restriction = $isPermanent ? 'permanently restricted' : 'restricted for the duration of this ban';
    $title = $isPermanent ? 'Account Permanently Banned' : 'Account Temporarily Banned';
    $subject = $isPermanent
        ? 'Your Swan Star Voice Chat Room Account Has Been Permanently Banned'
        : 'Your Swan Star Voice Chat Room Account Has Been Temporarily Banned';

    $body = '<p>Dear User,</p>'
        . '<p>We regret to inform you that your Swan Star Voice Chat Room account has been ' . $description . ' due to serious or repeated violations of our Community Guidelines and Terms of Service.</p>'
        . '<p><strong>User ID:</strong> ' . $id . '</p>'
        . '<p>As a result, access to your account and related services has been ' . $restriction . '.</p>';
    if (!$isPermanent && $bannedUntil) {
        $body .= '<p><strong>Ban expires:</strong> ' . htmlspecialchars($bannedUntil, ENT_QUOTES, 'UTF-8') . '</p>';
    }
    $body .= '<p>If you believe this action was taken in error, you may contact our support team at <a href="mailto:support@swanstarvoice.online">support@swanstarvoice.online</a> for further review.</p>'
        . '<p>Thank you for your understanding.</p>'
        . '<p style="margin-top:18px;">Best Regards,<br><strong>Swan Star Support Team</strong></p>';
    return sukoon_status_mail_send($email, $subject, sukoon_status_mail_html($title, $body));
}

function sukoon_send_unban_email(string $email, string $userId): array
{
    $id = htmlspecialchars($userId, ENT_QUOTES, 'UTF-8');
    $body = '<p>Dear User,</p>'
        . '<p>Good news! Your Swan Star Voice Chat Room account has been reviewed and reactivated successfully.</p>'
        . '<p><strong>User ID:</strong> ' . $id . '</p>'
        . '<p>You can now log in and continue using all features of the application.</p>'
        . '<p>If you have any questions or need assistance, please contact our support team at <a href="mailto:support@swanstarvoice.online">support@swanstarvoice.online</a>.</p>'
        . '<p>Thank you for being part of the Swan Star Voice Chat Room community.</p>'
        . '<p style="margin-top:18px;">Best Regards,<br><strong>Swan Star Support Team</strong></p>';
    return sukoon_status_mail_send(
        $email,
        'Your Swan Star Voice Chat Room Account Has Been Reactivated',
        sukoon_status_mail_html('Account Reactivated', $body)
    );
}

/**
 * Notify the user on Gmail/email when admin assigns one or more profile tags.
 */
function sukoon_send_tag_added_email(string $email, string $userId, array $tags): array
{
    $tags = array_values(array_filter(array_map(static function ($tag) {
        return trim((string) $tag);
    }, $tags), static function ($tag) {
        return $tag !== '';
    }));
    if ($tags === []) {
        return ['ok' => false, 'message' => 'no_tags'];
    }

    $id = htmlspecialchars($userId, ENT_QUOTES, 'UTF-8');
    $tagHtml = implode(', ', array_map(static function ($tag) {
        return '<strong>' . htmlspecialchars($tag, ENT_QUOTES, 'UTF-8') . '</strong>';
    }, $tags));
    $title = count($tags) === 1 ? 'New Tag Added' : 'New Tags Added';
    $subject = count($tags) === 1
        ? 'A new tag was added to your Swan Star account'
        : 'New tags were added to your Swan Star account';

    $body = '<p>Dear User,</p>'
        . '<p>A tag has been added to your Swan Star Voice Chat Room profile.</p>'
        . '<p><strong>User ID:</strong> ' . $id . '</p>'
        . '<p><strong>Tag' . (count($tags) === 1 ? '' : 's') . ':</strong> ' . $tagHtml . '</p>'
        . '<p>You can see this tag on your profile in the app.</p>'
        . '<p>If you have any questions, contact <a href="mailto:support@swanstarvoice.online">support@swanstarvoice.online</a>.</p>'
        . '<p style="margin-top:18px;">Best Regards,<br><strong>Swan Star Support Team</strong></p>';

    return sukoon_status_mail_send($email, $subject, sukoon_status_mail_html($title, $body));
}
