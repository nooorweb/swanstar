<?php
/**
 * Save a sent-mail copy into the mailbox Sent folder via IMAP APPEND.
 * Implementation uses a small Python helper (imaplib) for reliable Dovecot APPEND.
 */

function mail_sent_folder_load_config(): void
{
    $cfg = __DIR__ . '/email_config.php';
    if (is_file($cfg)) {
        require_once $cfg;
    }
}

/** @return array{host:string,user:string,pass:string,from:string,from_name:string} */
function mail_sent_folder_credentials(): array
{
    mail_sent_folder_load_config();
    $user = defined('SMTP_USER') ? (string) SMTP_USER : '';
    $pass = defined('SMTP_PASSWORD') ? (string) SMTP_PASSWORD : '';
    $from = defined('OTP_FROM_EMAIL') && OTP_FROM_EMAIL !== '' ? (string) OTP_FROM_EMAIL : $user;
    $fromName = defined('OTP_FROM_NAME') ? (string) OTP_FROM_NAME : $from;

    $host = 'mail.privateemail.com';
    if (defined('IMAP_HOST') && IMAP_HOST !== '') {
        $host = (string) IMAP_HOST;
    } elseif (stripos($user, '@swanstarvoice.online') !== false
        || (defined('SMTP_HOST') && stripos((string) SMTP_HOST, 'hostinger') !== false)) {
        $host = 'imap.hostinger.com';
    }

    return [
        'host' => $host,
        'user' => $user,
        'pass' => $pass,
        'from' => $from,
        'from_name' => $fromName,
    ];
}

/**
 * @return array{ok:bool,message:string}
 */
function mail_sent_folder_save(
    string $toEmail,
    string $subject,
    string $htmlBody,
    ?string $fromNameOverride = null
): array {
    try {
        $cred = mail_sent_folder_credentials();
        if ($cred['user'] === '' || $cred['pass'] === '') {
            return ['ok' => false, 'message' => 'imap_credentials_missing'];
        }

        $helper = __DIR__ . '/mail_sent_folder_append.py';
        if (!is_file($helper)) {
            return ['ok' => false, 'message' => 'append_helper_missing'];
        }

        $fromName = $fromNameOverride !== null && $fromNameOverride !== ''
            ? $fromNameOverride
            : $cred['from_name'];

        $tmp = tempnam(sys_get_temp_dir(), 'senthtml_');
        if ($tmp === false) {
            return ['ok' => false, 'message' => 'temp_file_failed'];
        }
        file_put_contents($tmp, $htmlBody);

        $cmd = [
            'python3',
            $helper,
            '--host', $cred['host'],
            '--user', $cred['user'],
            '--password', $cred['pass'],
            '--from-email', $cred['from'],
            '--from-name', $fromName,
            '--to', $toEmail,
            '--subject', $subject,
            '--html-file', $tmp,
        ];

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $proc = proc_open($cmd, $descriptors, $pipes, null, null, ['bypass_shell' => true]);
        if (!is_resource($proc)) {
            @unlink($tmp);
            return ['ok' => false, 'message' => 'proc_open_failed'];
        }
        fclose($pipes[0]);
        stream_set_timeout($pipes[1], 25);
        stream_set_timeout($pipes[2], 25);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($proc);
        @unlink($tmp);

        $data = json_decode(trim((string) $stdout), true);
        if (is_array($data) && array_key_exists('ok', $data)) {
            return [
                'ok' => !empty($data['ok']),
                'message' => (string) ($data['message'] ?? ''),
            ];
        }

        return [
            'ok' => false,
            'message' => 'append_helper_bad_output:' . substr(trim((string) $stdout . ' ' . $stderr), 0, 180) . ':code=' . $code,
        ];
    } catch (Throwable $e) {
        return ['ok' => false, 'message' => $e->getMessage()];
    }
}
