<?php
/**
 * One-shot Customer Service reminder worker.
 * Crontab: * * * * * /usr/bin/php /var/www/swanstar/public/cron_customer_service_reminders.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('SKIP_SESSION', true);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/customer_service_helper.php';

try {
    customer_service_ensure_schema($conn);
    @$conn->query("SET time_zone = '+00:00'");
    $result = customer_service_process_due_reminders($conn, 200);
    echo gmdate('c') . ' claimed=' . (int) $result['claimed']
        . ' notifications_sent=' . (int) $result['notifications_sent'] . PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, gmdate('c') . ' customer-service reminder error: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
