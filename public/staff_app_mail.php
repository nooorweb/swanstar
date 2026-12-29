<?php
/**
 * Staff application emails.
 * Prefer HTTPS Google Apps Script bridge (SMTP is blocked on this host).
 * Fallback: Hostinger SMTP via PHPMailer if ports open later.
 */

function staff_app_mail_load_webhook_config(): void
{
    $f = __DIR__ . '/staff_app_mail_webhook.php';
    if (is_file($f)) {
        require_once $f;
    }
}

/** @return array{brand:string,logo:string,site:string,team:string,official:string} */
function staff_app_mail_is_oniza(): bool
{
    if (strpos(__DIR__, 'oniza-voice') !== false) {
        return true;
    }
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
    return str_contains($host, 'drozlychat') || str_contains($host, 'oniza');
}

function staff_app_mail_is_sukoon(): bool
{
    if (strpos(__DIR__, 'swanstar') !== false) {
        return true;
    }
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
    return strpos($host, 'sukoon') !== false || strpos($host, 'shaheen') !== false;
}

function staff_app_mail_brand(): array
{
    static $brand = null;
    if ($brand !== null) {
        return $brand;
    }

    if (staff_app_mail_is_oniza()) {
        if (!function_exists('drozly_portal_base_url')) {
            require_once __DIR__ . '/drozly_brand_helper.php';
        }
        $brand = [
            'brand' => 'Swan Star',
            'team' => 'Swan Star Support Team',
            'official' => 'Swan Star',
            'logo' => drozly_logo_url(),
            'site' => drozly_portal_base_url(),
        ];
        return $brand;
    }

    if (staff_app_mail_is_sukoon()) {
        $brand = [
            'brand' => 'Swan Star Chat Room',
            'team' => 'Swan Star Support Team',
            'official' => 'Swan Star Chat Room',
            'logo' => 'https://swanstarvoice.online/uploads/logos/logo.jpeg?v=3',
            'site' => 'https://swanstarvoice.online',
        ];
        return $brand;
    }

    $brand = [
        'brand' => 'Swan Star Chat Room',
        'team' => 'Swan Star Support Team',
        'official' => 'Swan Star Chat Room',
        'logo' => 'https://swanstarvoice.online/uploads/logos/logo.jpeg',
        'site' => 'https://swanstarvoice.online',
    ];
    return $brand;
}

function staff_app_mail_from_name(): string
{
    $b = staff_app_mail_brand();
    $cfg = __DIR__ . '/email_config.php';
    if (is_file($cfg)) {
        require_once $cfg;
    }
    if (defined('OTP_FROM_NAME') && OTP_FROM_NAME !== '' && strtolower(OTP_FROM_NAME) !== 'support') {
        return (string) OTP_FROM_NAME;
    }
    return $b['team'];
}

function staff_app_mail_escape(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function staff_app_mail_wrap_html(string $title, string $bodyHtml): string
{
    $b = staff_app_mail_brand();
    $cfg = __DIR__ . '/email_config.php';
    if (is_file($cfg)) {
        require_once $cfg;
    }
    if (defined('OTP_LOGO_URL') && OTP_LOGO_URL !== '') {
        $b['logo'] = OTP_LOGO_URL;
    }
    $brand = staff_app_mail_escape($b['brand']);
    $logo = staff_app_mail_escape($b['logo']);
    $titleE = staff_app_mail_escape($title);

    return '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>' . $titleE . '</title></head>
<body style="margin:0;padding:0;background:#f4f6f8;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f4f6f8;padding:24px 12px;">
    <tr><td align="center">
      <table role="presentation" width="560" cellspacing="0" cellpadding="0" style="background:#ffffff;border-radius:12px;overflow:hidden;border:1px solid #e5e7eb;">
        <tr><td style="padding:28px 28px 12px;text-align:center;background:linear-gradient(135deg,#0f172a,#134e4a);">
          <img src="' . $logo . '" alt="' . $brand . '" width="84" height="84" style="border-radius:16px;border:2px solid rgba(255,255,255,.35);display:block;margin:0 auto 14px;object-fit:cover;">
          <div style="font-size:18px;font-weight:700;color:#ffffff;letter-spacing:.2px;">' . $brand . '</div>
        </td></tr>
        <tr><td style="padding:28px;">
          <h1 style="margin:0 0 14px;font-size:20px;color:#0f172a;">' . $titleE . '</h1>
          <div style="font-size:15px;line-height:1.65;color:#334155;">' . $bodyHtml . '</div>
        </td></tr>
        <tr><td style="padding:16px 28px 24px;font-size:12px;color:#94a3b8;text-align:center;border-top:1px solid #eef2f7;">
          This message was sent by <strong style="color:#64748b;">' . staff_app_mail_escape(staff_app_mail_brand()['team']) . '</strong>.
          Questions? Reply to <a href="mailto:' . staff_app_mail_escape(defined('OTP_FROM_EMAIL') ? (string) OTP_FROM_EMAIL : (staff_app_mail_is_oniza() ? 'support@swanstarvoice.online' : 'info@swanstarvoice.online')) . '" style="color:#64748b;">' . staff_app_mail_escape(defined('OTP_FROM_EMAIL') ? (string) OTP_FROM_EMAIL : 'support') . '</a>.
        </td></tr>
      </table>
    </td></tr>
  </table>
</body></html>';
}

function staff_app_mail_plain_from_html(string $html): string
{
    $t = html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>', '</div>'], "\n", $html)), ENT_QUOTES, 'UTF-8');
    $t = preg_replace("/[ \t]+/", ' ', $t) ?? $t;
    $t = preg_replace("/\n{3,}/", "\n\n", $t) ?? $t;
    return trim($t);
}

function staff_app_send_mail_via_webhook(string $toEmail, string $subject, string $htmlBody, string $fromName, string $plainBody = ''): array
{
    staff_app_mail_load_webhook_config();
    $url = defined('STAFF_APP_MAIL_WEBHOOK_URL') ? trim((string) STAFF_APP_MAIL_WEBHOOK_URL) : '';
    if ($url === '') {
        return ['ok' => false, 'message' => 'webhook_not_configured'];
    }
    $key = defined('STAFF_APP_MAIL_WEBHOOK_KEY') ? STAFF_APP_MAIL_WEBHOOK_KEY : '';
    if ($plainBody === '') {
        $plainBody = staff_app_mail_plain_from_html($htmlBody);
    }
    $emailConfig = __DIR__ . '/email_config.php';
    if (is_file($emailConfig)) {
        require_once $emailConfig;
    }
    $fromEmail = defined('OTP_FROM_EMAIL') ? (string) OTP_FROM_EMAIL : '';
    if ($fromEmail === '' && staff_app_mail_is_oniza()) {
        $fromEmail = 'support@swanstarvoice.online';
    }
    if ($fromEmail === '' && staff_app_mail_is_sukoon()) {
        $fromEmail = 'support@swanstarvoice.online';
    }
    $payload = json_encode([
        'to' => $toEmail,
        'subject' => $subject,
        'html' => $htmlBody,
        'text' => $plainBody,
        'fromName' => $fromName,
        'fromEmail' => $fromEmail,
        'replyTo' => $fromEmail,
        'key' => $key,
    ]);

    // Apps Script ContentService returns 302 → must NOT follow as POST.
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 25,
    ]);
    $raw = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $err = curl_error($ch);
    curl_close($ch);

    if ($err) {
        return ['ok' => false, 'message' => 'webhook_curl: ' . $err];
    }

    $headers = substr((string) $raw, 0, $headerSize);
    $resp = substr((string) $raw, $headerSize);
    $data = json_decode((string) $resp, true);

    if (($code === 301 || $code === 302 || $code === 303) && preg_match('/^Location:\s*(.+)$/mi', $headers, $m)) {
        $loc = trim($m[1]);
        $ch2 = curl_init($loc);
        curl_setopt_array($ch2, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 25,
        ]);
        $resp = curl_exec($ch2);
        $code = (int) curl_getinfo($ch2, CURLINFO_HTTP_CODE);
        $err2 = curl_error($ch2);
        curl_close($ch2);
        if ($err2) {
            return ['ok' => false, 'message' => 'webhook_redirect: ' . $err2];
        }
        $data = json_decode((string) $resp, true);
    }

    if (is_array($data) && !empty($data['ok'])) {
        return ['ok' => true, 'message' => 'sent_via_webhook'];
    }
    if (is_array($data) && isset($data['ok']) && $data['ok'] === false) {
        return ['ok' => false, 'message' => $data['message'] ?? 'webhook_rejected'];
    }
    return ['ok' => false, 'message' => 'webhook_failed_' . $code . ':' . substr((string) $resp, 0, 180)];
}

function staff_app_save_to_sent_folder(string $toEmail, string $subject, string $htmlBody, string $fromName): void
{
    $helper = __DIR__ . '/mail_sent_folder.php';
    if (!is_file($helper)) {
        return;
    }
    require_once $helper;
    if (function_exists('mail_sent_folder_save')) {
        mail_sent_folder_save($toEmail, $subject, $htmlBody, $fromName);
    }
}

function staff_app_send_mail_via_smtp(string $toEmail, string $subject, string $htmlBody, string $fromName): array
{
    $cfg = __DIR__ . '/email_config.php';
    if (is_file($cfg)) {
        require_once $cfg;
    }
    $autoload = __DIR__ . '/vendor/autoload.php';
    if (!is_file($autoload)) {
        return ['ok' => false, 'message' => 'phpmailer_missing'];
    }
    if (!defined('SMTP_HOST') || SMTP_HOST === '' || !defined('SMTP_USER') || SMTP_USER === '' || !defined('SMTP_PASSWORD') || SMTP_PASSWORD === '') {
        return ['ok' => false, 'message' => 'smtp_not_configured'];
    }
    require_once $autoload;
    $fromEmail = defined('OTP_FROM_EMAIL') && OTP_FROM_EMAIL !== '' ? OTP_FROM_EMAIL : SMTP_USER;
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
        $mail->Timeout = 20;
        $mail->SMTPOptions = [
            'ssl' => [
                'verify_peer' => false,
                'verify_peer_name' => false,
                'allow_self_signed' => true,
            ],
        ];
        $mail->setFrom($fromEmail, $fromName);
        $mail->addReplyTo($fromEmail, $fromName);
        $mail->addAddress($toEmail);
        $mail->Subject = $subject;
        $mail->isHTML(true);
        $mail->Body = $htmlBody;
        $mail->AltBody = staff_app_mail_plain_from_html($htmlBody);
        $mail->send();
        return ['ok' => true, 'message' => 'sent_via_smtp'];
    } catch (Throwable $e) {
        return ['ok' => false, 'message' => $e->getMessage()];
    }
}

function staff_app_send_mail(string $toEmail, string $subject, string $htmlBody): array
{
    $toEmail = trim($toEmail);
    if ($toEmail === '' || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'message' => 'invalid_email'];
    }
    $fromName = staff_app_mail_from_name();
    $plain = staff_app_mail_plain_from_html($htmlBody);

    // DO blocks SMTP → use Apps Script bridge first (Send mail as = support@ domain From).
    $viaWebhook = staff_app_send_mail_via_webhook($toEmail, $subject, $htmlBody, $fromName, $plain);
    if (!empty($viaWebhook['ok'])) {
        staff_app_save_to_sent_folder($toEmail, $subject, $htmlBody, $fromName);
        return $viaWebhook;
    }

    $viaSmtp = staff_app_send_mail_via_smtp($toEmail, $subject, $htmlBody, $fromName);
    if (!empty($viaSmtp['ok'])) {
        staff_app_save_to_sent_folder($toEmail, $subject, $htmlBody, $fromName);
        return $viaSmtp;
    }

    return [
        'ok' => false,
        'message' => 'mail_failed',
        'webhook' => $viaWebhook['message'] ?? '',
        'smtp' => $viaSmtp['message'] ?? '',
    ];
}

function staff_app_submit_success_message(): string
{
    $b = staff_app_mail_brand();
    return 'Your application has been submitted successfully. Our team will review your form and contact you if you are selected for the next stage. Thank you for applying to ' . $b['official'] . '.';
}

function staff_app_mail_role_line(string $roleLabel): string
{
    $roleLabel = trim($roleLabel);
    if ($roleLabel === '') {
        return '';
    }
    return '<p style="margin:14px 0;padding:12px 14px;background:#f8fafc;border-radius:8px;border:1px solid #e2e8f0;">'
        . '<strong>Role applied for:</strong> ' . staff_app_mail_escape($roleLabel) . '</p>';
}

function staff_app_send_submitted_email(string $toEmail, string $applicantName, string $roleLabel = ''): array
{
    $b = staff_app_mail_brand();
    $name = staff_app_mail_escape($applicantName !== '' ? $applicantName : 'Applicant');
    $official = staff_app_mail_escape($b['official']);
    $team = staff_app_mail_escape($b['team']);
    $roleLine = staff_app_mail_role_line($roleLabel);
    $html = staff_app_mail_wrap_html(
        'Application Submitted',
        '<p>Dear ' . $name . ',</p>'
        . '<p>Your application has been submitted successfully.</p>'
        . $roleLine
        . '<p>Our team will review your form and contact you if you are selected for the next stage.</p>'
        . '<p>Thank you for applying to ' . $official . '.</p>'
        . '<p style="margin-top:18px;">Best Regards,<br><strong>' . $team . '</strong></p>'
    );
    $subject = $b['brand'] . ' — Application Submitted';
    if (trim($roleLabel) !== '') {
        $subject .= ' (' . $roleLabel . ')';
    }
    return staff_app_send_mail($toEmail, $subject, $html);
}

function staff_app_send_review_email(
    string $toEmail,
    string $applicantName,
    string $decision,
    string $roleLabel = '',
    string $note = '',
    string $reviewedAt = ''
): array {
    $b = staff_app_mail_brand();
    $name = staff_app_mail_escape($applicantName !== '' ? $applicantName : 'Applicant');
    $official = staff_app_mail_escape($b['official']);
    $team = staff_app_mail_escape($b['team']);
    $isApproved = ($decision === 'approved');

    if ($reviewedAt === '') {
        $reviewedAt = date('Y-m-d H:i:s');
    }
    try {
        $dt = new DateTime($reviewedAt);
        $timeLabel = $dt->format('d M Y, h:i A');
    } catch (Throwable $e) {
        $timeLabel = $reviewedAt;
    }
    $timeEsc = staff_app_mail_escape($timeLabel);
    $roleLine = staff_app_mail_role_line($roleLabel);

    if ($isApproved) {
        $title = 'Application Approved';
        $subject = $b['brand'] . ' — Application Approved';
        if (trim($roleLabel) !== '') {
            $subject .= ' (' . $roleLabel . ')';
        }
        $body = '<p>Dear ' . $name . ',</p>'
            . '<p><strong>Congratulations!</strong></p>'
            . '<p>We are pleased to inform you that your application to ' . $official . ' has been approved.</p>'
            . $roleLine
            . '<p><strong>Approved on:</strong> ' . $timeEsc . '</p>'
            . '<p>Our team will contact you shortly with further instructions regarding your role and onboarding process.</p>'
            . '<p>Welcome to the ' . $team . '!</p>'
            . '<p style="margin-top:18px;">Best Regards,<br><strong>' . $team . '</strong></p>';
    } else {
        $title = 'Application Rejected';
        $subject = $b['brand'] . ' — Application Rejected';
        if (trim($roleLabel) !== '') {
            $subject .= ' (' . $roleLabel . ')';
        }
        $body = '<p>Dear ' . $name . ',</p>'
            . '<p>Thank you for your application to ' . $official . '.</p>'
            . $roleLine
            . '<p>After reviewing your application, we regret to inform you that your application has been rejected and will not proceed to the next stage.</p>'
            . '<p><strong>Decision date:</strong> ' . $timeEsc . '</p>'
            . '<p>We appreciate your interest and encourage you to apply again in the future.</p>'
            . '<p style="margin-top:18px;">Best Regards,<br><strong>' . $team . '</strong></p>';
    }

    $note = trim($note);
    if ($note !== '') {
        $body .= '<p style="margin-top:14px;padding:12px 14px;background:#f8fafc;border-radius:8px;border:1px solid #e2e8f0;"><strong>Note:</strong> ' . staff_app_mail_escape($note) . '</p>';
    }

    $html = staff_app_mail_wrap_html($title, $body);
    return staff_app_send_mail($toEmail, $subject, $html);
}
