<?php
/**
 * Automated Mall Data Seeder for Clone Projects
 * 
 * Usage:
 *   1. Copy this file into your clone project's `public/` directory.
 *   2. Copy the `uploads/mall/` folder into your clone project's `public/uploads/` directory.
 *   3. Run via command line:
 *        php seed_mall_in_clone_project.php
 *      OR open in browser:
 *        http://your-domain.com/seed_mall_in_clone_project.php
 */

define('SKIP_SESSION', true);
require_once __DIR__ . '/config.php';

header('Content-Type: text/plain; charset=utf-8');

echo "=====================================================\n";
echo "       ONIZA / DROZLY MALL SEEDER FOR CLONE PROJECTS   \n";
echo "=====================================================\n\n";

if (!isset($conn) || !($conn instanceof mysqli)) {
    die("❌ Error: Database connection (\$conn) is not available from config.php\n");
}

echo "✅ Database connection established.\n";

// 1. Ensure Table Structure
echo "📦 Step 1: Checking and ensuring `mall_items` table...\n";
$tableSql = "CREATE TABLE IF NOT EXISTS `mall_items` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `item_name` VARCHAR(255) DEFAULT NULL,
  `name` VARCHAR(255) DEFAULT NULL,
  `category` VARCHAR(50) NOT NULL,
  `price` DECIMAL(12,2) DEFAULT NULL,
  `price_7_days` DECIMAL(15,2) DEFAULT NULL,
  `price_30_days` DECIMAL(15,2) DEFAULT NULL,
  `validity_days` INT DEFAULT NULL,
  `image_url` TEXT DEFAULT NULL,
  `svga_url` TEXT DEFAULT NULL,
  `description` TEXT DEFAULT NULL,
  `status` VARCHAR(20) DEFAULT 'active',
  `created_by` INT DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

if (!$conn->query($tableSql)) {
    die("❌ Failed to create/verify `mall_items` table: " . $conn->error . "\n");
}
// Upgrade price columns if table already existed with smaller DECIMAL precision
@$conn->query("ALTER TABLE `mall_items` 
  MODIFY COLUMN `price` DECIMAL(20,2) DEFAULT NULL,
  MODIFY COLUMN `price_7_days` DECIMAL(20,2) DEFAULT NULL,
  MODIFY COLUMN `price_30_days` DECIMAL(20,2) DEFAULT NULL");
echo "✅ Table `mall_items` is ready.\n\n";

// 2. Load Seed Data
echo "📦 Step 2: Loading mall seed items...\n";
$jsonPath = __DIR__ . '/../mall_items_live_seed.json';
if (!file_exists($jsonPath)) {
    $jsonPath = __DIR__ . '/mall_items_live_seed.json';
}

$items = [];
if (file_exists($jsonPath)) {
    $items = json_decode(file_get_contents($jsonPath), true);
}

if (empty($items)) {
    // Fallback: try fetching from live server API directly
    echo "⚠️ Local seed JSON not found, fetching directly from live Oniza API...\n";
    $ch = curl_init('https://onizavoice.online/mall_management.php');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
        'action' => 'get_all_items',
        'limit' => 500,
        'offset' => 0
    ]));
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    $res = curl_exec($ch);
    $data = json_decode((string)$res, true);
    $items = $data['data']['mall_items'] ?? [];
}

if (empty($items)) {
    die("❌ Error: Could not load mall items to seed.\n");
}

echo "✅ Found " . count($items) . " items to seed.\n\n";

// 3. Upsert Mall Items
echo "📦 Step 3: Seeding items into `mall_items`...\n";
$inserted = 0;
$updated = 0;
$failed = 0;

$stmt = $conn->prepare("INSERT INTO `mall_items` 
  (`id`, `item_name`, `name`, `category`, `price_7_days`, `price_30_days`, `image_url`, `svga_url`, `description`, `status`, `created_at`, `updated_at`)
  VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
  ON DUPLICATE KEY UPDATE
    `item_name` = VALUES(`item_name`),
    `name` = VALUES(`name`),
    `category` = VALUES(`category`),
    `price_7_days` = VALUES(`price_7_days`),
    `price_30_days` = VALUES(`price_30_days`),
    `image_url` = VALUES(`image_url`),
    `svga_url` = VALUES(`svga_url`),
    `description` = VALUES(`description`),
    `status` = VALUES(`status`),
    `updated_at` = VALUES(`updated_at`)");

if (!$stmt) {
    die("❌ Failed to prepare insert statement: " . $conn->error . "\n");
}

foreach ($items as $item) {
    $id = (int)$item['id'];
    $item_name = (string)($item['item_name'] ?? $item['name'] ?? '');
    $name = (string)($item['name'] ?? $item['item_name'] ?? '');
    $category = (string)($item['category'] ?? 'headwear');
    $p7 = (string)($item['price_7_days'] ?? '0.00');
    $p30 = (string)($item['price_30_days'] ?? '0.00');
    $img = (string)($item['image_url'] ?? '');
    $svga = (string)($item['svga_url'] ?? '');
    $desc = (string)($item['description'] ?? '');
    $status = (string)($item['status'] ?? 'active');
    $created_at = (string)($item['created_at'] ?? date('Y-m-d H:i:s'));
    $updated_at = (string)($item['updated_at'] ?? date('Y-m-d H:i:s'));

    $stmt->bind_param("isssssssssss", $id, $item_name, $name, $category, $p7, $p30, $img, $svga, $desc, $status, $created_at, $updated_at);

    if ($stmt->execute()) {
        if ($stmt->affected_rows === 1) {
            $inserted++;
        } else {
            $updated++;
        }
    } else {
        $failed++;
        echo "   ❌ Failed item ID {$id} ({$item_name}): " . $stmt->error . "\n";
    }
}
$stmt->close();

echo "✅ Database Seeding Complete:\n";
echo "   - Inserted: {$inserted}\n";
echo "   - Updated: {$updated}\n";
echo "   - Failed: {$failed}\n\n";

// 4. Verify Local Assets
echo "📦 Step 4: Verifying media files (Images & SVGA)...\n";
$missingFiles = 0;
$presentFiles = 0;
$autoDownloaded = 0;

$publicRoot = __DIR__;
foreach ($items as $item) {
    foreach (['image_url', 'svga_url'] as $key) {
        $relPath = trim((string)($item[$key] ?? ''));
        if ($relPath === '' || strpos($relPath, 'http') === 0) {
            continue;
        }
        $fullPath = $publicRoot . '/' . ltrim(str_replace('\\', '/', $relPath), '/');
        if (file_exists($fullPath) && filesize($fullPath) > 0) {
            $presentFiles++;
        } else {
            // Attempt auto-download from live server
            $remoteUrl = 'https://onizavoice.online/' . ltrim(str_replace('\\', '/', $relPath), '/');
            $dir = dirname($fullPath);
            if (!is_dir($dir)) {
                @mkdir($dir, 0777, true);
            }
            $fileData = @file_get_contents($remoteUrl);
            if ($fileData !== false && strlen($fileData) > 0) {
                file_put_contents($fullPath, $fileData);
                $autoDownloaded++;
            } else {
                $missingFiles++;
                echo "   ⚠️ Missing asset: {$relPath}\n";
            }
        }
    }
}

echo "✅ Media Assets Summary:\n";
echo "   - Existing locally: {$presentFiles}\n";
if ($autoDownloaded > 0) {
    echo "   - Auto-downloaded from live server: {$autoDownloaded}\n";
}
echo "   - Missing files: {$missingFiles}\n\n";

echo "=====================================================\n";
echo "🎉 SUCCESS: Mall seeding finished successfully!\n";
echo "You can now open the Mall menu in your admin panel.\n";
echo "=====================================================\n";
