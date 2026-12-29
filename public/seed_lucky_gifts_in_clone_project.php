<?php
declare(strict_types=1);

/**
 * IDEMPOTENT LUCKY GIFT SEEDER FOR CLONE PROJECT (BIG STAR)
 * =========================================================
 * 1. Ensures gifts table exists.
 * 2. Ensures gift_categories table exists with the 'lucky' category and standard categories.
 * 3. Ensures app_settings has lucky_gift_enabled = '1'.
 * 4. Idempotently seeds 100% of the 16 Lucky Gift records from lucky_gifts_live_seed.json:
 *    - Matches existing records by gift_name.
 *    - Preserves source IDs where available; safely assigns auto-increment if source ID is occupied.
 *    - Updates attributes in place without duplicating records on repeated runs.
 * 5. Verifies and auto-downloads missing local media assets.
 */

define('SKIP_SESSION', true);
require_once __DIR__ . '/config.php';

if (PHP_SAPI !== 'cli') {
    header('Content-Type: text/plain; charset=utf-8');
}

if (!isset($conn) || !($conn instanceof mysqli)) {
    exit("ERROR: config.php did not provide a mysqli connection in \$conn.\n");
}

echo "====================================================\n";
echo "   BIG STAR - LUCKY GIFT SEEDER & VERIFICATION      \n";
echo "====================================================\n\n";

// 1. Ensure gifts table schema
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL;

if (!$conn->query($tableSql)) {
    exit("ERROR creating gifts table: {$conn->error}\n");
}
@$conn->query("ALTER TABLE `gifts` MODIFY COLUMN `gift_price` DECIMAL(20,2) NOT NULL DEFAULT 0.00");

// 2. Ensure gift_categories table and catalog rows
$catTableSql = <<<'SQL'
CREATE TABLE IF NOT EXISTS `gift_categories` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(100) NOT NULL,
  `type` VARCHAR(50) NOT NULL,
  `display_order` INT DEFAULT 0,
  `status` ENUM('active','inactive') DEFAULT 'active',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_gift_categories_type` (`type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL;

if (!$conn->query($catTableSql)) {
    echo "Warning creating gift_categories table: {$conn->error}\n";
}

$standardCategories = [
    ['name' => 'Gift',          'type' => 'normal',  'display_order' => 1],
    ['name' => 'Lucky Gifts',   'type' => 'lucky',   'display_order' => 2],
    ['name' => 'TikTok Gifts',  'type' => 'tiktok',  'display_order' => 3],
    ['name' => 'Special Gifts', 'type' => 'special', 'display_order' => 4],
    ['name' => 'VIP Gifts',     'type' => 'vip',     'display_order' => 5],
    ['name' => 'Country Gifts', 'type' => 'country', 'display_order' => 6],
    ['name' => 'Unique Gifts',  'type' => 'unique',  'display_order' => 7],
    ['name' => 'Event Gifts',   'type' => 'event',   'display_order' => 8],
    ['name' => 'CP Gifts',      'type' => 'cp',      'display_order' => 9],
];

foreach ($standardCategories as $cat) {
    $stmtCat = $conn->prepare("
        INSERT INTO gift_categories (name, type, display_order, status)
        VALUES (?, ?, ?, 'active')
        ON DUPLICATE KEY UPDATE name = VALUES(name), display_order = VALUES(display_order), status = 'active'
    ");
    if ($stmtCat) {
        $stmtCat->bind_param('ssi', $cat['name'], $cat['type'], $cat['display_order']);
        $stmtCat->execute();
        $stmtCat->close();
    }
}
echo "✓ Ensured gift_categories table and catalog entries.\n";

// 3. Ensure app_settings lucky_gift_enabled
$conn->query("
    INSERT INTO app_settings (setting_key, setting_value)
    VALUES ('lucky_gift_enabled', '1')
    ON DUPLICATE KEY UPDATE setting_value = '1'
");
$conn->query("
    INSERT INTO app_settings (setting_key, setting_value)
    VALUES ('lucky_gift_disabled_message', 'Lucky Gift is temporarily disabled.')
    ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
");
echo "✓ Ensured lucky_gift_enabled = 1 in app_settings.\n";

// 4. Load lucky_gifts_live_seed.json
$jsonPath = __DIR__ . '/lucky_gifts_live_seed.json';
if (!is_file($jsonPath)) {
    exit("ERROR: lucky_gifts_live_seed.json not found in " . __DIR__ . "\n");
}
$luckyGifts = json_decode((string) file_get_contents($jsonPath), true, 512, JSON_THROW_ON_ERROR);
echo "✓ Loaded " . count($luckyGifts) . " Lucky Gift records from JSON.\n\n";

$inserted = 0;
$updated = 0;

$checkNameStmt = $conn->prepare("SELECT id, category FROM gifts WHERE gift_name = ? LIMIT 1");
$checkIdStmt   = $conn->prepare("SELECT id, gift_name FROM gifts WHERE id = ? LIMIT 1");

$updateStmt = $conn->prepare("
    UPDATE gifts SET
        gift_price = ?,
        coin_type = ?,
        category = 'lucky',
        description = ?,
        gift_image = ?,
        gift_video = ?,
        gift_svg = ?,
        gift_file = ?,
        file_type = ?,
        is_active = ?,
        updated_at = ?
    WHERE id = ?
");

$insertExplicitIdStmt = $conn->prepare("
    INSERT INTO gifts
    (id, gift_name, gift_price, coin_type, category, description, gift_image, gift_video, gift_svg, gift_file, file_type, is_active, created_at, updated_at)
    VALUES (?, ?, ?, ?, 'lucky', ?, ?, ?, ?, ?, ?, ?, ?, ?)
");

$insertAutoIdStmt = $conn->prepare("
    INSERT INTO gifts
    (gift_name, gift_price, coin_type, category, description, gift_image, gift_video, gift_svg, gift_file, file_type, is_active, created_at, updated_at)
    VALUES (?, ?, ?, 'lucky', ?, ?, ?, ?, ?, ?, ?, ?, ?)
");

foreach ($luckyGifts as $gift) {
    $srcId       = (int) $gift['id'];
    $name        = (string) $gift['gift_name'];
    $price       = (string) $gift['gift_price'];
    $coinType    = (string) ($gift['coin_type'] ?? 'gold');
    $description = (string) ($gift['description'] ?? '');
    $image       = (string) ($gift['gift_image'] ?? '');
    $video       = (string) ($gift['gift_video'] ?? '');
    $svg         = (string) ($gift['gift_svg'] ?? '');
    $file        = (string) ($gift['gift_file'] ?? '');
    $fileType    = (string) ($gift['file_type'] ?? '');
    $active      = (int) ($gift['is_active'] ?? 1);
    $created     = (string) ($gift['created_at'] ?? date('Y-m-d H:i:s'));
    $updated     = (string) ($gift['updated_at'] ?? $created);

    // Check if gift already exists by name
    $checkNameStmt->bind_param('s', $name);
    $checkNameStmt->execute();
    $nameRes = $checkNameStmt->get_result();
    $existingByName = $nameRes->fetch_assoc();

    if ($existingByName) {
        // Update existing gift in place
        $existingId = (int) $existingByName['id'];
        $updateStmt->bind_param(
            'ssssssssisi',
            $price, $coinType, $description, $image, $video, $svg, $file, $fileType, $active, $updated, $existingId
        );
        $updateStmt->execute();
        $updated++;
        echo "   [UPDATE] ID: {$existingId} | Name: '{$name}' (price: {$price})\n";
    } else {
        // Gift does not exist yet. Check if source ID is free
        $checkIdStmt->bind_param('i', $srcId);
        $checkIdStmt->execute();
        $idRes = $checkIdStmt->get_result();
        $existingById = $idRes->fetch_assoc();

        if (!$existingById && $srcId > 0) {
            // Source ID is free, insert with exact source ID
            $insertExplicitIdStmt->bind_param(
                'isssssssssiss',
                $srcId, $name, $price, $coinType, $description, $image, $video, $svg, $file, $fileType, $active, $created, $updated
            );
            $insertExplicitIdStmt->execute();
            $newId = $srcId;
            $inserted++;
            echo "   [INSERT:EXACT_ID] ID: {$newId} | Name: '{$name}' (price: {$price})\n";
        } else {
            // Source ID is taken by another gift (e.g. ID 4 is Sawnal), insert with auto ID
            $insertAutoIdStmt->bind_param(
                'sssssssssiss',
                $name, $price, $coinType, $description, $image, $video, $svg, $file, $fileType, $active, $created, $updated
            );
            $insertAutoIdStmt->execute();
            $newId = $conn->insert_id;
            $inserted++;
            echo "   [INSERT:AUTO_ID] ID: {$newId} (source ID {$srcId} was occupied) | Name: '{$name}' (price: {$price})\n";
        }
    }
}

$checkNameStmt->close();
$checkIdStmt->close();
$updateStmt->close();
$insertExplicitIdStmt->close();
$insertAutoIdStmt->close();

echo "\n----------------------------------------------------\n";
echo "Database Seeding Summary:\n";
echo " - New records inserted: {$inserted}\n";
echo " - Existing records updated: {$updated}\n";

// Count total lucky gifts in database
$countRes = $conn->query("SELECT COUNT(*) AS cnt FROM gifts WHERE category = 'lucky'");
$totalLucky = (int) ($countRes ? $countRes->fetch_assoc()['cnt'] : 0);
echo " - Total Lucky Gifts currently in database: {$totalLucky}\n";
echo "----------------------------------------------------\n\n";

// 5. Verify local media assets
echo "Verifying local media assets...\n";
$missing = [];
$found = 0;
$downloaded = 0;

foreach ($luckyGifts as $gift) {
    foreach (['gift_image', 'gift_video', 'gift_svg', 'gift_file'] as $field) {
        $path = trim((string) ($gift[$field] ?? ''));
        if ($path === '' || preg_match('~^https?://~i', $path)) {
            continue;
        }
        $fullPath = __DIR__ . '/' . ltrim(str_replace('\\', '/', $path), '/');
        if (is_file($fullPath) && filesize($fullPath) > 0) {
            $found++;
            continue;
        }

        // Auto-download fallback from Sukoon production server
        $remoteUrl = 'https://168.144.216.1/' . ltrim(str_replace('\\', '/', $path), '/');
        $dir = dirname($fullPath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }
        $ch = curl_init($remoteUrl);
        $fp = fopen($fullPath, 'wb');
        curl_setopt($ch, CURLOPT_FILE, $fp);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Host: swanstarvoice.online', 'User-Agent: SwanStar-Seeder/1.0']);
        $success = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        fclose($fp);

        if ($success && $httpCode === 200 && filesize($fullPath) > 0) {
            $downloaded++;
            echo "   ✓ Downloaded missing asset: {$path}\n";
        } else {
            @unlink($fullPath);
            $missing[$path] = true;
            echo "   ✗ Missing asset: {$path}\n";
        }
    }
}

echo "Local Assets Verified: {$found}\n";
if ($downloaded > 0) {
    echo "Downloaded: {$downloaded}\n";
}
echo "Missing: " . count($missing) . "\n";

if ($totalLucky === 16 && count($missing) === 0) {
    echo "\n>>> SEEDING SUCCESS: 100% of Lucky Gifts (16/16) and media assets are in place! <<<\n";
    exit(0);
} else {
    echo "\n>>> WARNING: Total lucky gifts = {$totalLucky} (expected 16), missing assets = " . count($missing) . " <<<\n";
    exit(1);
}
