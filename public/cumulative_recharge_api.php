<?php
define('SKIP_SESSION', true);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

if (strcasecmp($_SERVER['REQUEST_METHOD'] ?? '', 'OPTIONS') === 0) {
    http_response_code(204);
    exit;
}

if (!isset($conn) || !($conn instanceof mysqli)) {
    $configFile = __DIR__ . '/config.php';
    $conn = null;
    if (file_exists($configFile)) {
        try {
            include $configFile;
        } catch (Throwable $e) {
            $conn = null;
        }
    }
}

if (is_file(__DIR__ . '/unique_id_history_helpers.php')) {
    require_once __DIR__ . '/unique_id_history_helpers.php';
}

if (is_file(__DIR__ . '/banner_redirect_helper.php')) {
    require_once __DIR__ . '/banner_redirect_helper.php';
}

if (is_file(__DIR__ . '/cumulative_recharge_fulfillment_helper.php')) {
    require_once __DIR__ . '/cumulative_recharge_fulfillment_helper.php';
}

// 8 Defined Cumulative Recharge Tiers with Vector SVGAs & Duration Days
function get_cumulative_tiers(): array
{
    return [
        [
            'id' => 1,
            'target_usd' => 10,
            'label' => 'Recharge 10$',
            'badge' => '10$',
            'medal_level' => '10',
            'coins' => 100000,
            'rewards' => [
                ['name' => 'Avatar Frame', 'days' => '3 Days', 'duration_days' => 3, 'type' => 'frame', 'image' => 'assets/recharge/previews/frame_tier_10.png', 'svga' => 'assets/recharge/svga/frame_tier_10.svga'],
                ['name' => 'Chat Bubble', 'days' => '3 Days', 'duration_days' => 3, 'type' => 'bubble', 'image' => 'assets/recharge/previews/bubble_tier_10.png', 'svga' => 'assets/recharge/svga/bubble_tier_10.svga'],
                ['name' => 'Coins', 'count' => '100,000', 'type' => 'coins', 'image' => 'assets/recharge/coin_reward_artwork_tier_10_item_3_2d878438.png', 'svga' => ''],
                ['name' => 'Permanent Medal', 'days' => 'Permanent', 'duration_days' => 0, 'type' => 'medal', 'level' => '10', 'image' => 'assets/recharge/previews/medal_tier_10.png', 'svga' => 'assets/recharge/svga/medal_tier_10.svga'],
            ]
        ],
        [
            'id' => 2,
            'target_usd' => 50,
            'label' => 'Recharge 50$',
            'badge' => '50$',
            'medal_level' => '50',
            'coins' => 500000,
            'rewards' => [
                ['name' => 'Avatar Frame', 'days' => '5 Days', 'duration_days' => 5, 'type' => 'frame', 'image' => 'assets/recharge/previews/frame_tier_50.png', 'svga' => 'assets/recharge/svga/frame_tier_50.svga'],
                ['name' => 'Chat Bubble', 'days' => '5 Days', 'duration_days' => 5, 'type' => 'bubble', 'image' => 'assets/recharge/previews/bubble_tier_50.png', 'svga' => 'assets/recharge/svga/bubble_tier_50.svga'],
                ['name' => 'Vehicle', 'days' => '5 Days', 'duration_days' => 5, 'type' => 'vehicle', 'image' => 'assets/recharge/previews/ride_tier_50.png', 'svga' => 'assets/recharge/svga/ride_tier_50.svga'],
                ['name' => 'Wings', 'days' => '5 Days', 'duration_days' => 5, 'type' => 'wings', 'image' => 'assets/recharge/art_reward_artwork_tier_50_item_4_abab0c87.png', 'svga' => ''],
                ['name' => 'Coins', 'count' => '500,000', 'type' => 'coins', 'image' => 'assets/recharge/coin_reward_artwork_tier_50_item_5_28c24d99.png', 'svga' => ''],
                ['name' => 'Permanent Medal', 'days' => 'Permanent', 'duration_days' => 0, 'type' => 'medal', 'level' => '50', 'image' => 'assets/recharge/previews/medal_tier_50.png', 'svga' => 'assets/recharge/svga/medal_tier_50.svga'],
            ]
        ],
        [
            'id' => 3,
            'target_usd' => 100,
            'label' => 'Recharge 100$',
            'badge' => '100$',
            'medal_level' => '100',
            'coins' => 1000000,
            'rewards' => [
                ['name' => 'Avatar Frame', 'days' => '7 Days', 'duration_days' => 7, 'type' => 'frame', 'image' => 'assets/recharge/previews/frame_tier_100.png', 'svga' => 'assets/recharge/svga/frame_tier_100.svga'],
                ['name' => 'Chat Bubble', 'days' => '7 Days', 'duration_days' => 7, 'type' => 'bubble', 'image' => 'assets/recharge/previews/bubble_tier_100.png', 'svga' => 'assets/recharge/svga/bubble_tier_100.svga'],
                ['name' => 'Luxury Yacht', 'days' => '7 Days', 'duration_days' => 7, 'type' => 'yacht', 'image' => 'assets/recharge/previews/ride_tier_100.png', 'svga' => 'assets/recharge/svga/ride_tier_100.svga'],
                ['name' => 'Wings', 'days' => '7 Days', 'duration_days' => 7, 'type' => 'wings', 'image' => 'assets/recharge/art_reward_artwork_tier_100_item_4_4e6d9cfd.png', 'svga' => ''],
                ['name' => 'Coins', 'count' => '1,000,000', 'type' => 'coins', 'image' => 'assets/recharge/coin_reward_artwork_tier_100_item_5_c36c19f4.png', 'svga' => ''],
                ['name' => 'Permanent Medal', 'days' => 'Permanent', 'duration_days' => 0, 'type' => 'medal', 'level' => '100', 'image' => 'assets/recharge/previews/medal_tier_100.png', 'svga' => 'assets/recharge/svga/medal_tier_100.svga'],
            ]
        ],
        [
            'id' => 4,
            'target_usd' => 300,
            'label' => 'Recharge 300$',
            'badge' => '300$',
            'medal_level' => '300',
            'coins' => 3000000,
            'rewards' => [
                ['name' => 'Avatar Frame', 'days' => '10 Days', 'duration_days' => 10, 'type' => 'frame', 'image' => 'assets/recharge/previews/frame_tier_300.png', 'svga' => 'assets/recharge/svga/frame_tier_300.svga'],
                ['name' => 'Chat Bubble', 'days' => '10 Days', 'duration_days' => 10, 'type' => 'bubble', 'image' => 'assets/recharge/previews/bubble_tier_300.png', 'svga' => 'assets/recharge/svga/bubble_tier_300.svga'],
                ['name' => 'Celestial Wings', 'days' => '10 Days', 'duration_days' => 10, 'type' => 'wings', 'image' => 'assets/recharge/art_reward_artwork_tier_300_item_3_02a9951b.png', 'svga' => ''],
                ['name' => 'Sports Car', 'days' => '10 Days', 'duration_days' => 10, 'type' => 'vehicle', 'image' => 'assets/recharge/previews/ride_tier_300.png', 'svga' => 'assets/recharge/svga/ride_tier_300.svga'],
                ['name' => 'VIP Crest', 'days' => '10 Days', 'duration_days' => 10, 'type' => 'vip', 'image' => 'assets/recharge/vip_reward_artwork_tier_300_item_5_3689d3a1.png', 'svga' => ''],
                ['name' => 'Coins', 'count' => '3,000,000', 'type' => 'coins', 'image' => 'assets/recharge/coin_reward_artwork_tier_300_item_6_e980d31c.png', 'svga' => ''],
                ['name' => 'Permanent Medal', 'days' => 'Permanent', 'duration_days' => 0, 'type' => 'medal', 'level' => '300', 'image' => 'assets/recharge/previews/medal_tier_300.png', 'svga' => 'assets/recharge/svga/medal_tier_300.svga'],
            ]
        ],
        [
            'id' => 5,
            'target_usd' => 500,
            'label' => 'Recharge 500$',
            'badge' => '500$',
            'medal_level' => '500',
            'coins' => 5000000,
            'rewards' => [
                ['name' => 'Avatar Frame', 'days' => '10 Days', 'duration_days' => 10, 'type' => 'frame', 'image' => 'assets/recharge/previews/frame_tier_500.png', 'svga' => 'assets/recharge/svga/frame_tier_500.svga'],
                ['name' => 'Chat Bubble', 'days' => '10 Days', 'duration_days' => 10, 'type' => 'bubble', 'image' => 'assets/recharge/wave_reward_artwork_tier_500_item_2_7f23ca0d.png', 'svga' => ''],
                ['name' => 'Pegasus Mount', 'days' => '10 Days', 'duration_days' => 10, 'type' => 'mount', 'image' => 'assets/recharge/previews/ride_tier_500.png', 'svga' => 'assets/recharge/svga/ride_tier_500.svga'],
                ['name' => 'Fire Wings', 'days' => '10 Days', 'duration_days' => 10, 'type' => 'wings', 'image' => 'assets/recharge/art_reward_artwork_tier_500_item_4_4f0e9ecb.png', 'svga' => ''],
                ['name' => 'VIP2 Crest', 'days' => '10 Days', 'duration_days' => 10, 'type' => 'vip', 'image' => 'assets/recharge/vip_reward_artwork_tier_500_item_5_1a184666.png', 'svga' => ''],
                ['name' => 'Coins', 'count' => '5,000,000', 'type' => 'coins', 'image' => 'assets/recharge/coin_reward_artwork_tier_500_item_6_9c96ca3e.png', 'svga' => ''],
                ['name' => 'Permanent Medal', 'days' => 'Permanent', 'duration_days' => 0, 'type' => 'medal', 'level' => '500', 'image' => 'assets/recharge/previews/medal_tier_500.png', 'svga' => 'assets/recharge/svga/medal_tier_500.svga'],
            ]
        ],
        [
            'id' => 6,
            'target_usd' => 1000,
            'label' => 'Recharge 1000$',
            'badge' => '1000$',
            'medal_level' => '1000',
            'coins' => 10000000,
            'rewards' => [
                ['name' => 'Avatar Frame', 'days' => '15 Days', 'duration_days' => 15, 'type' => 'frame', 'image' => 'assets/recharge/previews/frame_tier_1000.png', 'svga' => 'assets/recharge/svga/frame_tier_1000.svga'],
                ['name' => 'Chat Bubble', 'days' => '15 Days', 'duration_days' => 15, 'type' => 'bubble', 'image' => 'assets/recharge/previews/bubble_tier_1000.png', 'svga' => 'assets/recharge/svga/bubble_tier_1000.svga'],
                ['name' => 'Chariot Mount', 'days' => '15 Days', 'duration_days' => 15, 'type' => 'mount', 'image' => 'assets/recharge/previews/ride_tier_1000.png', 'svga' => 'assets/recharge/svga/ride_tier_1000.svga'],
                ['name' => 'Radiant Wings', 'days' => '15 Days', 'duration_days' => 15, 'type' => 'wings', 'image' => 'assets/recharge/ride_reward_artwork_tier_1000_item_4_dc2e432c.png', 'svga' => ''],
                ['name' => 'VIP3 Crest', 'days' => '15 Days', 'duration_days' => 15, 'type' => 'vip', 'image' => 'assets/recharge/vip_reward_artwork_tier_1000_item_5_292126fe.png', 'svga' => ''],
                ['name' => 'Coins', 'count' => '10,000,000', 'type' => 'coins', 'image' => 'assets/recharge/coin_reward_artwork_tier_1000_item_6_e31e7c65.png', 'svga' => ''],
                ['name' => 'Permanent Medal', 'days' => 'Permanent', 'duration_days' => 0, 'type' => 'medal', 'level' => '1000', 'image' => 'assets/recharge/previews/medal_tier_1000.png', 'svga' => 'assets/recharge/svga/medal_tier_1000.svga'],
            ]
        ],
        [
            'id' => 7,
            'target_usd' => 3000,
            'label' => 'Recharge 3000$',
            'badge' => '3000$',
            'medal_level' => '3000',
            'coins' => 30000000,
            'rewards' => [
                ['name' => 'Avatar Frame', 'days' => '20 Days', 'duration_days' => 20, 'type' => 'frame', 'image' => 'assets/recharge/previews/frame_tier_3000.png', 'svga' => 'assets/recharge/svga/frame_tier_3000.svga'],
                ['name' => 'Chat Bubble', 'days' => '20 Days', 'duration_days' => 20, 'type' => 'bubble', 'image' => 'assets/recharge/previews/bubble_tier_3000.png', 'svga' => 'assets/recharge/svga/bubble_tier_3000.svga'],
                ['name' => 'Dragon Mount', 'days' => '20 Days', 'duration_days' => 20, 'type' => 'mount', 'image' => 'assets/recharge/previews/ride_tier_3000.png', 'svga' => 'assets/recharge/svga/ride_tier_3000.svga'],
                ['name' => 'Gold Wings', 'days' => '20 Days', 'duration_days' => 20, 'type' => 'wings', 'image' => 'assets/recharge/art_reward_artwork_tier_3000_item_4_9a081d65.png', 'svga' => ''],
                ['name' => 'VIP4 Crest', 'days' => '20 Days', 'duration_days' => 20, 'type' => 'vip', 'image' => 'assets/recharge/vip_reward_artwork_tier_3000_item_5_fa5565ed.png', 'svga' => ''],
                ['name' => 'Coins', 'count' => '30,000,000', 'type' => 'coins', 'image' => 'assets/recharge/coin_reward_artwork_tier_3000_item_6_a073e0cf.png', 'svga' => ''],
                ['name' => 'Permanent Medal', 'days' => 'Permanent', 'duration_days' => 0, 'type' => 'medal', 'level' => '3000', 'image' => 'assets/recharge/previews/medal_tier_3000.png', 'svga' => 'assets/recharge/svga/medal_tier_3000.svga'],
            ]
        ],
        [
            'id' => 8,
            'target_usd' => 5000,
            'label' => 'Recharge 5000$',
            'badge' => '5000$',
            'medal_level' => '5000',
            'coins' => 50000000,
            'rewards' => [
                ['name' => 'Avatar Frame', 'days' => '30 Days', 'duration_days' => 30, 'type' => 'frame', 'image' => 'assets/recharge/previews/frame_tier_5000.png', 'svga' => 'assets/recharge/svga/frame_tier_5000.svga'],
                ['name' => 'Imperial Crown', 'days' => '30 Days', 'duration_days' => 30, 'type' => 'crown', 'image' => 'assets/recharge/previews/crown_tier_5000.png', 'svga' => 'assets/recharge/svga/crown_tier_5000.svga'],
                ['name' => 'Mech Mount', 'days' => '30 Days', 'duration_days' => 30, 'type' => 'mount', 'image' => 'assets/recharge/previews/ride_tier_5000.png', 'svga' => 'assets/recharge/svga/ride_tier_5000.svga'],
                ['name' => 'Luxury Car', 'days' => '30 Days', 'duration_days' => 30, 'type' => 'vehicle', 'image' => 'assets/recharge/previews/ride_tier_5000.png', 'svga' => 'assets/recharge/svga/ride_tier_5000.svga'],
                ['name' => 'Phoenix Wings', 'days' => '30 Days', 'duration_days' => 30, 'type' => 'wings', 'image' => 'assets/recharge/art_reward_artwork_tier_5000_item_6_54d3575d.png', 'svga' => ''],
                ['name' => 'VIP5 Crest', 'days' => '30 Days', 'duration_days' => 30, 'type' => 'vip', 'image' => 'assets/recharge/vip_reward_artwork_tier_5000_item_7_9167cae5.png', 'svga' => ''],
                ['name' => 'Coins', 'count' => '50,000,000', 'type' => 'coins', 'image' => 'assets/recharge/coin_reward_artwork_tier_5000_item_8_400ac24d.png', 'svga' => ''],
                ['name' => 'Permanent Medal', 'days' => 'Permanent', 'duration_days' => 0, 'type' => 'medal', 'level' => '5000', 'image' => 'assets/recharge/previews/medal_tier_5000.png', 'svga' => 'assets/recharge/svga/medal_tier_5000.svga'],
            ]
        ],
    ];
}

// Current Monthly cycle (e.g. 2026-10)
$now = new DateTimeImmutable('now');
$monthStart = $now->modify('first day of this month 00:00:00')->format('Y-m-d H:i:s');
$monthEnd = $now->modify('last day of this month 23:59:59')->format('Y-m-d H:i:s');
$activityTime = $now->modify('first day of this month')->format('d/m') . ' - ' . $now->modify('last day of this month')->format('d/m');
$periodKey = $now->format('Y-m');

$jsonInput = json_decode(file_get_contents('php://input'), true);
if (!is_array($jsonInput)) {
    $jsonInput = [];
}

$userRaw = trim((string) ($_GET['user_id'] ?? $_POST['user_id'] ?? ($jsonInput['user_id'] ?? '')));
if ($userRaw === '') {
    $userRaw = trim((string) ($_GET['uid'] ?? $_POST['uid'] ?? ($jsonInput['uid'] ?? '')));
}
if ($userRaw === '') {
    $userRaw = trim((string) ($_GET['userId'] ?? $_POST['userId'] ?? ($jsonInput['userId'] ?? '')));
}
if ($userRaw === '') {
    $userRaw = trim((string) ($_GET['id'] ?? $_POST['id'] ?? ($jsonInput['id'] ?? '')));
}
if ($userRaw === '') {
    $userRaw = trim((string) ($_GET['vanity'] ?? $_POST['vanity'] ?? ($jsonInput['vanity'] ?? '')));
}
if ($userRaw === '') {
    $userRaw = trim((string) ($_GET['unique_user_id'] ?? $_POST['unique_user_id'] ?? ($jsonInput['unique_user_id'] ?? '')));
}

$action = strtolower(trim((string) ($_GET['action'] ?? $_POST['action'] ?? ($jsonInput['action'] ?? 'status'))));

$user = null;
$userId = 0;
$totalRechargedUsd = 0.0;
$claimedTiers = [];

// Ensure claims table exists if database connection is available
if ($conn instanceof mysqli && !$conn->connect_error) {
    @$conn->query("
        CREATE TABLE IF NOT EXISTS cumulative_recharge_claims (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id INT NOT NULL,
            period_key VARCHAR(10) NOT NULL,
            tier_id INT NOT NULL,
            target_usd DECIMAL(10,2) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_user_period_tier (user_id, period_key, tier_id),
            KEY idx_user_period (user_id, period_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    if ($userRaw !== '' && !preg_match('~^\{.*\}$~', $userRaw)) {
        require_once __DIR__ . '/unique_id_history_helpers.php';
        $resolvedId = function_exists('unique_id_resolve_user_id') ? unique_id_resolve_user_id($conn, $userRaw) : 0;
        if ($resolvedId <= 0 && ctype_digit($userRaw)) {
            $resolvedId = (int) $userRaw;
        }
        if ($resolvedId > 0) {
            $stmt = $conn->prepare("SELECT id, unique_user_id, name, username, profile_url, gold_coins FROM users WHERE id = ? LIMIT 1");
            if ($stmt) {
                $stmt->bind_param('i', $resolvedId);
                $stmt->execute();
                $res = $stmt->get_result();
                if ($row = $res->fetch_assoc()) {
                    $user = $row;
                    $userId = (int) $row['id'];
                }
                $stmt->close();
            }
        }
    }

    if ($userId > 0) {
        // Read canonical coins from user_coins table if available
        $cStmt = $conn->prepare("SELECT gold_coins FROM user_coins WHERE user_id = ? LIMIT 1");
        if ($cStmt) {
            $cStmt->bind_param('i', $userId);
            $cStmt->execute();
            $cRes = $cStmt->get_result();
            if ($crow = $cRes->fetch_assoc()) {
                $user['gold_coins'] = (float) $crow['gold_coins'];
            }
            $cStmt->close();
        }

        // Calculate cumulative recharge amount for current month
        $totalRechargeCoins = 0.0;

        // 1. Google Play IAP Orders
        $hasIapTable = false;
        $check = $conn->query("SHOW TABLES LIKE 'play_iap_orders'");
        if ($check && $check->num_rows > 0) {
            $hasIapTable = true;
        }

        if ($hasIapTable) {
            $stmt = $conn->prepare("
                SELECT COALESCE(SUM(coins_credited), 0) AS total_iap_coins
                FROM play_iap_orders
                WHERE user_id = ?
                  AND status IN ('credited', 'completed', 'success')
                  AND created_at >= ? AND created_at <= ?
            ");
            if ($stmt) {
                $stmt->bind_param('iss', $userId, $monthStart, $monthEnd);
                $stmt->execute();
                $r = $stmt->get_result()->fetch_assoc();
                $iapCoins = (float) ($r['total_iap_coins'] ?? 0);
                if ($iapCoins > 0) {
                    $totalRechargeCoins += $iapCoins;
                }
                $stmt->close();
            }
        }

        // 2. Coin transactions (Play Store purchase or merchant-to-user)
        $stmt = $conn->prepare("
            SELECT COALESCE(SUM(gold_coins_sent), 0) AS total_coins
            FROM coin_transactions
            WHERE receiver_id = ?
              AND transaction_type IN ('play_store_purchase', 'merchant_to_user', 'recharge')
              AND created_at >= ? AND created_at <= ?
        ");
        if ($stmt) {
            $stmt->bind_param('iss', $userId, $monthStart, $monthEnd);
            $stmt->execute();
            $r = $stmt->get_result()->fetch_assoc();
            $ctCoins = (float) ($r['total_coins'] ?? 0);
            if ($ctCoins > 0) {
                // If IAP table already recorded it, avoid double-counting pure play_store_purchase
                if ($hasIapTable) {
                    $stmt2 = $conn->prepare("
                        SELECT COALESCE(SUM(gold_coins_sent), 0) AS seller_coins
                        FROM coin_transactions
                        WHERE receiver_id = ?
                          AND transaction_type IN ('merchant_to_user', 'recharge')
                          AND created_at >= ? AND created_at <= ?
                    ");
                    if ($stmt2) {
                        $stmt2->bind_param('iss', $userId, $monthStart, $monthEnd);
                        $stmt2->execute();
                        $r2 = $stmt2->get_result()->fetch_assoc();
                        $totalRechargeCoins += (float) ($r2['seller_coins'] ?? 0);
                        $stmt2->close();
                    }
                } else {
                    $totalRechargeCoins += $ctCoins;
                }
            }
            $stmt->close();
        }

        // 3. Admin coin additions
        $chkAdmin = $conn->query("SHOW TABLES LIKE 'admin_coin_transactions'");
        if ($chkAdmin && $chkAdmin->num_rows > 0) {
            $stmt = $conn->prepare("
                SELECT COALESCE(SUM(gold_coins), 0) AS total_admin_coins
                FROM admin_coin_transactions
                WHERE user_id = ?
                  AND gold_coins > 0
                  AND created_at >= ? AND created_at <= ?
            ");
            if ($stmt) {
                $stmt->bind_param('iss', $userId, $monthStart, $monthEnd);
                $stmt->execute();
                $r = $stmt->get_result()->fetch_assoc();
                $adminCoins = (float) ($r['total_admin_coins'] ?? 0);
                if ($adminCoins > 0) {
                    $totalRechargeCoins += $adminCoins;
                }
                $stmt->close();
            }
        }

        // Standard Swan Star tier ratio: 800,000 coins = 1 USD (e.g. 8,000,000 coins = $10 tier)
        if ($totalRechargeCoins > 0) {
            $totalRechargedUsd = round($totalRechargeCoins / 800000, 2);
        }

        // Fetch already claimed tiers for current month
        $stmt = $conn->prepare("SELECT tier_id FROM cumulative_recharge_claims WHERE user_id = ? AND period_key = ?");
        if ($stmt) {
            $stmt->bind_param('is', $userId, $periodKey);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($r = $res->fetch_assoc()) {
                $claimedTiers[] = (int) $r['tier_id'];
            }
            $stmt->close();
        }

        // Handle Claim Action
        if ($action === 'claim') {
            $tierId = (int) ($_POST['tier_id'] ?? ($jsonInput['tier_id'] ?? 0));
            $allTiers = get_cumulative_tiers();
            $selectedTier = null;
            foreach ($allTiers as $t) {
                if ($t['id'] === $tierId) {
                    $selectedTier = $t;
                    break;
                }
            }

            if (!$selectedTier) {
                echo json_encode(['status' => 'error', 'message' => 'Invalid tier selected']);
                exit;
            }

            if (in_array($tierId, $claimedTiers, true)) {
                echo json_encode(['status' => 'error', 'message' => 'Tier already claimed for this month']);
                exit;
            }

            if ($totalRechargedUsd < $selectedTier['target_usd']) {
                echo json_encode([
                    'status' => 'error',
                    'message' => 'Accumulated recharge has not reached $' . $selectedTier['target_usd'] . ' yet'
                ]);
                exit;
            }

            // Record Claim
            $stmt = $conn->prepare("INSERT INTO cumulative_recharge_claims (user_id, period_key, tier_id, target_usd) VALUES (?, ?, ?, ?)");
            if ($stmt) {
                $stmt->bind_param('isid', $userId, $periodKey, $tierId, $selectedTier['target_usd']);
                $stmt->execute();
                $stmt->close();
            }

            // Award Coins to user if applicable
            if (!empty($selectedTier['coins'])) {
                $awardedCoins = (float) $selectedTier['coins'];
                @$conn->query("UPDATE users SET gold_coins = COALESCE(gold_coins, 0) + " . $awardedCoins . " WHERE id = " . $userId);

                $uCoinsStmt = $conn->prepare("
                    INSERT INTO user_coins (user_id, gold_coins, diamond_coins, created_at, updated_at)
                    VALUES (?, ?, 0, NOW(), NOW())
                    ON DUPLICATE KEY UPDATE gold_coins = gold_coins + VALUES(gold_coins), updated_at = NOW()
                ");
                if ($uCoinsStmt) {
                    $uCoinsStmt->bind_param('id', $userId, $awardedCoins);
                    $uCoinsStmt->execute();
                    $uCoinsStmt->close();
                }

                $ctStmt = $conn->prepare("
                    INSERT INTO coin_transactions (sender_id, receiver_id, gold_coins_sent, transaction_type, created_at)
                    VALUES (0, ?, ?, 'recharge_reward', NOW())
                ");
                if ($ctStmt) {
                    $ctStmt->bind_param('id', $userId, $awardedCoins);
                    $ctStmt->execute();
                    $ctStmt->close();
                }
            }

            // Deliver SVGA items (Frames, Bubbles, Rides, Medals) into user's backpack & profile
            $fulfillmentResult = [
                'backpack_items' => [],
                'badges' => [],
                'total_items' => 0,
            ];
            if (function_exists('cumulative_recharge_fulfill_tier_rewards')) {
                try {
                    $fulfillmentResult = cumulative_recharge_fulfill_tier_rewards($conn, $userId, $selectedTier);
                } catch (Throwable $e) {
                    error_log('cumulative_recharge fulfillment error: ' . $e->getMessage());
                }
            }

            $claimedTiers[] = $tierId;

            echo json_encode([
                'status' => 'success',
                'message' => 'Reward claimed successfully! Items have been added to your Backpack and Profile.',
                'claimed_tier' => $selectedTier,
                'awarded_items' => $fulfillmentResult,
                'total_recharged_usd' => $totalRechargedUsd,
                'claimed_tier_ids' => $claimedTiers
            ]);
            exit;
        }
    }
}

if ($action === 'claim') {
    echo json_encode([
        'status' => 'error',
        'message' => 'Please open from the mobile app while logged in to claim rewards.'
    ]);
    exit;
}

// Build Tier status response
$tiers = get_cumulative_tiers();
foreach ($tiers as &$tier) {
    $tierId = $tier['id'];
    $isClaimed = in_array($tierId, $claimedTiers, true);
    $canClaim = ($userId > 0) && (!$isClaimed) && ($totalRechargedUsd >= $tier['target_usd']);

    $tier['is_claimed'] = $isClaimed;
    $tier['can_claim'] = $canClaim;
    $tier['status_text'] = $isClaimed ? 'received' : ($canClaim ? 'receive' : 'receive');
    $tier['progress_percent'] = min(100, round(($totalRechargedUsd / $tier['target_usd']) * 100));
}
unset($tier);

$userCountry = trim((string) ($user['country'] ?? $_GET['country'] ?? $_GET['location'] ?? ''));
$bannerId = (int) ($_GET['banner_id'] ?? $_GET['bid'] ?? 0);
$bannerAudioUrl = '';
if (isset($conn) && $conn instanceof mysqli && !$conn->connect_error && function_exists('cumulative_recharge_resolve_banner_music')) {
    try {
        $bannerAudioUrl = cumulative_recharge_resolve_banner_music($conn, $userCountry, $bannerId);
    } catch (Throwable $e) {
        $bannerAudioUrl = '';
    }
}

echo json_encode([
    'status' => 'success',
    'activity_time' => $activityTime,
    'period_key' => $periodKey,
    'banner_audio_url' => $bannerAudioUrl,
    'user' => $user ? [
        'id' => (int) $user['id'],
        'display_id' => $user['unique_user_id'] ?? (string) $user['id'],
        'unique_user_id' => (string) ($user['unique_user_id'] ?? ''),
        'name' => $user['name'] ?? $user['username'] ?? 'User',
        'profile_url' => (string) ($user['profile_url'] ?? ''),
        'gold_coins' => (int) ($user['gold_coins'] ?? 0),
        'is_logged_in' => true,
    ] : [
        'id' => 0,
        'display_id' => '',
        'unique_user_id' => '',
        'name' => 'Guest',
        'profile_url' => '',
        'gold_coins' => 0,
        'is_logged_in' => false,
    ],
    'rate_label' => '800,000 = 1 USD',
    'coins_per_usd' => 800000,
    'total_recharged_coins' => (float) $totalRechargeCoins,
    'total_recharged_usd' => $totalRechargedUsd,
    'claimed_tier_ids' => $claimedTiers,
    'tiers' => $tiers,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
