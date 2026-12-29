<?php
declare(strict_types=1);

define('SKIP_SESSION', true);
require_once __DIR__ . '/config.php';

if (PHP_SAPI !== 'cli') {
    header('Content-Type: text/plain; charset=utf-8');
}
if (!isset($conn) || !($conn instanceof mysqli)) {
    exit("ERROR: config.php did not provide a mysqli connection in \$conn.\n");
}

$tableSql = <<<'SQL'
CREATE TABLE IF NOT EXISTS `gifts` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `gift_name` VARCHAR(255) NOT NULL,
  `gift_price` DECIMAL(20,2) NOT NULL DEFAULT 0.00,
  `coin_type` VARCHAR(20) NOT NULL DEFAULT 'gold',
  `category` VARCHAR(50) NOT NULL DEFAULT 'normal',
  `description` TEXT DEFAULT NULL,
  `gift_image` TEXT DEFAULT NULL,
  `gift_video` TEXT DEFAULT NULL,
  `gift_svg` TEXT DEFAULT NULL,
  `gift_file` TEXT DEFAULT NULL,
  `file_type` VARCHAR(50) DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_gifts_name` (`gift_name`),
  KEY `idx_gifts_category` (`category`),
  KEY `idx_gifts_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL;

if (!$conn->query($tableSql)) {
    exit("ERROR creating gifts table: {$conn->error}\n");
}

@$conn->query("ALTER TABLE `gifts` MODIFY COLUMN `gift_price` DECIMAL(20,2) NOT NULL DEFAULT 0.00");

$jsonPath = __DIR__ . '/gifts_live_seed.json';
if (!is_file($jsonPath)) {
    exit("ERROR: gifts_live_seed.json must be beside this script.\n");
}
$gifts = json_decode((string) file_get_contents($jsonPath), true, 512, JSON_THROW_ON_ERROR);

$sql = <<<'SQL'
INSERT INTO `gifts`
(`id`, `gift_name`, `gift_price`, `coin_type`, `category`, `description`, `gift_image`, `gift_video`, `gift_svg`, `gift_file`, `file_type`, `is_active`, `created_at`, `updated_at`)
VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
ON DUPLICATE KEY UPDATE
`gift_name` = VALUES(`gift_name`), `gift_price` = VALUES(`gift_price`),
`coin_type` = VALUES(`coin_type`), `category` = VALUES(`category`),
`description` = VALUES(`description`), `gift_image` = VALUES(`gift_image`),
`gift_video` = VALUES(`gift_video`), `gift_svg` = VALUES(`gift_svg`),
`gift_file` = VALUES(`gift_file`), `file_type` = VALUES(`file_type`),
`is_active` = VALUES(`is_active`), `updated_at` = VALUES(`updated_at`)
SQL;
$stmt = $conn->prepare($sql);
if (!$stmt) {
    exit("ERROR preparing gift upsert: {$conn->error}\n");
}

$seeded = 0;
foreach ($gifts as $gift) {
    $id = (int) $gift['id'];
    $name = (string) $gift['gift_name'];
    $price = (string) $gift['gift_price'];
    $coinType = (string) $gift['coin_type'];
    $category = (string) $gift['category'];
    $description = (string) ($gift['description'] ?? '');
    $image = (string) ($gift['gift_image'] ?? '');
    $video = (string) ($gift['gift_video'] ?? '');
    $svg = (string) ($gift['gift_svg'] ?? '');
    $file = (string) ($gift['gift_file'] ?? '');
    $fileType = (string) ($gift['file_type'] ?? '');
    $active = (int) ($gift['is_active'] ?? 1);
    $created = (string) ($gift['created_at'] ?? date('Y-m-d H:i:s'));
    $updated = (string) ($gift['updated_at'] ?? $created);
    $stmt->bind_param('isssssssssisss', $id, $name, $price, $coinType, $category, $description, $image, $video, $svg, $file, $fileType, $active, $created, $updated);
    if (!$stmt->execute()) {
        exit("ERROR seeding gift {$id}: {$stmt->error}\n");
    }
    $seeded++;
}
$stmt->close();

$missing = [];
$downloaded = 0;
$existing = 0;

echo "Verifying and downloading media assets...\n";
foreach ($gifts as $gift) {
    foreach (['gift_image', 'gift_video', 'gift_svg', 'gift_file'] as $field) {
        $path = trim((string) ($gift[$field] ?? ''));
        if ($path === '' || preg_match('~^https?://~i', $path)) {
            continue;
        }
        $fullPath = __DIR__ . '/' . ltrim(str_replace('\\', '/', $path), '/');
        if (is_file($fullPath) && filesize($fullPath) > 0) {
            $existing++;
            continue;
        }
        // Auto-download from onizavoice.online
        $remoteUrl = 'https://onizavoice.online/' . ltrim(str_replace('\\', '/', $path), '/');
        $dir = dirname($fullPath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }
        $ch = curl_init($remoteUrl);
        $fp = fopen($fullPath, 'wb');
        curl_setopt($ch, CURLOPT_FILE, $fp);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 60);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0');
        $success = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        fclose($fp);

        if ($success && $httpCode === 200 && filesize($fullPath) > 0) {
            $downloaded++;
            echo "   ✅ Downloaded: {$path}\n";
        } else {
            @unlink($fullPath);
            $missing[$path] = true;
            echo "   ❌ Failed to download: {$path}\n";
        }
    }
}

echo "Seeded/updated {$seeded} gifts.\n";
echo "Existing local assets: {$existing}\n";
if ($downloaded > 0) {
    echo "Downloaded from live server: {$downloaded}\n";
}
echo 'Missing referenced local assets: ' . count($missing) . "\n";
exit(count($missing) === 0 ? 0 : 2);
