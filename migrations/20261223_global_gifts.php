<?php
// Idempotent, additive migration. Run before restarting the websocket workers.
// Usage: php8.3 migrations/20261223_global_gifts.php /var/www/swanstar/public
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
define('SKIP_SESSION', true);
require ($argv[1] ?? __DIR__ . '/../public') . '/config.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
foreach (['gifts' => ['is_global', 0], 'rooms' => ['global_gifts_enabled', 1]] as $table => [$column, $default]) {
    $exists = $conn->query("SHOW COLUMNS FROM `$table` LIKE '$column'");
    if (!$exists->num_rows) {
        $conn->query("ALTER TABLE `$table` ADD COLUMN `$column` TINYINT(1) NOT NULL DEFAULT $default");
    }
    echo "$table.$column ready (default $default)\n";
}
