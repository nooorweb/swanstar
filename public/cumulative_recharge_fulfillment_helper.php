<?php
/**
 * Cumulative Recharge Fulfillment Helper
 * Swan Star Platform
 *
 * Handles catalog registration in `mall_items` & `admin_badges`,
 * and automatic fulfillment into `backpack` and `user_admin_badges`.
 */

declare(strict_types=1);

if (!function_exists('cumulative_recharge_catalog_category')) {
    /**
     * Maps recharge reward types to categories understood by the mobile mall/backpack APIs.
     */
    function cumulative_recharge_catalog_category(string $type): string
    {
        $type = strtolower(trim($type));

        if ($type === 'frame' || $type === 'crown') {
            return 'headwear';
        }
        if ($type === 'mount' || $type === 'vehicle' || $type === 'yacht') {
            return 'ride';
        }

        return $type !== '' ? $type : 'general';
    }
}

if (!function_exists('cumulative_recharge_parse_days')) {
    /**
     * Extracts integer days from strings like '3 Days', '30 Days', 'Permanent', or raw int.
     */
    function cumulative_recharge_parse_days(mixed $val): int
    {
        if (is_int($val)) {
            return max(1, $val);
        }
        $str = strtolower(trim((string) $val));
        if ($str === 'permanent' || $str === '' || $str === '0') {
            return 3650; // 10 years for permanent items in backpack if applicable
        }
        if (preg_match('/(\d+)/', $str, $m)) {
            return max(1, (int) $m[1]);
        }
        return 7;
    }
}

if (!function_exists('cumulative_recharge_ensure_mall_item')) {
    /**
     * Ensures an item exists in `mall_items` table with correct SVGA and preview URLs.
     */
    function cumulative_recharge_ensure_mall_item(
        mysqli $conn,
        string $itemName,
        string $category,
        int $validityDays,
        string $imageUrl,
        string $svgaUrl,
        string $desc = ''
    ): int {
        $itemName = trim($itemName);
        $category = trim($category);
        if ($category === '') {
            $category = 'general';
        }

        $category = cumulative_recharge_catalog_category($category);

        // Check by exact item_name
        $stmt = $conn->prepare("SELECT id FROM mall_items WHERE item_name = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param('s', $itemName);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($row) {
                $itemId = (int) $row['id'];
                // Keep previously registered recharge items synchronized with the source tier map.
                $upd = $conn->prepare("
                    UPDATE mall_items
                    SET category = ?, validity_days = ?, image_url = ?, svga_url = ?, description = ?, updated_at = NOW()
                    WHERE id = ?
                ");
                if ($upd) {
                    $upd->bind_param('sisssi', $category, $validityDays, $imageUrl, $svgaUrl, $desc, $itemId);
                    $upd->execute();
                    $upd->close();
                }
                return $itemId;
            }
        }

        // Insert new mall item
        $status = 'active';
        $price = 0.00;
        $ins = $conn->prepare("
            INSERT INTO mall_items (item_name, name, category, price, validity_days, image_url, svga_url, description, status, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
        ");
        if ($ins) {
            $ins->bind_param('sssdissss', $itemName, $itemName, $category, $price, $validityDays, $imageUrl, $svgaUrl, $desc, $status);
            $ins->execute();
            $newId = (int) $ins->insert_id;
            $ins->close();
            return $newId;
        }

        return 0;
    }
}

if (!function_exists('cumulative_recharge_ensure_badge')) {
    /**
     * Ensures an animated medal/badge exists in `admin_badges`.
     */
    function cumulative_recharge_ensure_badge(mysqli $conn, string $badgeName, string $badgeUrl): int
    {
        $badgeName = trim($badgeName);
        $badgeUrl = trim($badgeUrl);

        $stmt = $conn->prepare("SELECT id, badge_url FROM admin_badges WHERE name = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param('s', $badgeName);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($row) {
                $badgeId = (int) $row['id'];
                if ((string) ($row['badge_url'] ?? '') !== $badgeUrl) {
                    $upd = $conn->prepare("UPDATE admin_badges SET badge_url = ? WHERE id = ?");
                    if ($upd) {
                        $upd->bind_param('si', $badgeUrl, $badgeId);
                        $upd->execute();
                        $upd->close();
                    }
                }
                return $badgeId;
            }
        }

        $ins = $conn->prepare("INSERT INTO admin_badges (name, badge_url) VALUES (?, ?)");
        if ($ins) {
            $ins->bind_param('ss', $badgeName, $badgeUrl);
            $ins->execute();
            $newId = (int) $ins->insert_id;
            $ins->close();
            return $newId;
        }

        return 0;
    }
}

if (!function_exists('cumulative_recharge_grant_backpack_item')) {
    /**
     * Grants or extends a mall item in the user's `backpack`.
     */
    function cumulative_recharge_grant_backpack_item(
        mysqli $conn,
        int $userId,
        int $itemId,
        string $category,
        int $days
    ): array {
        $days = max(1, $days);

        $category = cumulative_recharge_catalog_category($category);

        // Check if user already owns an active copy in backpack
        $stmt = $conn->prepare("
            SELECT id, expires_at, purchased_days
            FROM backpack
            WHERE user_id = ? AND item_id = ? AND expires_at > NOW()
            ORDER BY expires_at DESC
            LIMIT 1
        ");

        if ($stmt) {
            $stmt->bind_param('ii', $userId, $itemId);
            $stmt->execute();
            $existing = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($existing) {
                $backpackId = (int) $existing['id'];
                $currentExpires = strtotime((string) $existing['expires_at']) ?: time();
                $baseTime = max(time(), $currentExpires);
                $newExpires = date('Y-m-d H:i:s', $baseTime + ($days * 86400));
                $newPurchasedDays = (string) (((int) ($existing['purchased_days'] ?? 0)) + $days);

                $upd = $conn->prepare("UPDATE backpack SET item_category = ?, expires_at = ?, purchased_days = ? WHERE id = ?");
                if ($upd) {
                    $upd->bind_param('sssi', $category, $newExpires, $newPurchasedDays, $backpackId);
                    $upd->execute();
                    $upd->close();
                }

                return [
                    'backpack_id' => $backpackId,
                    'item_id' => $itemId,
                    'category' => $category,
                    'action' => 'extended',
                    'days_added' => $days,
                    'expires_at' => $newExpires,
                ];
            }
        }

        // Insert new backpack item
        $expiresAt = date('Y-m-d H:i:s', time() + ($days * 86400));
        $purchasedDays = (string) $days;

        $ins = $conn->prepare("
            INSERT INTO backpack (user_id, item_id, item_category, purchased_days, expires_at, is_equipped)
            VALUES (?, ?, ?, ?, ?, 0)
        ");

        $backpackId = 0;
        if ($ins) {
            $ins->bind_param('iisss', $userId, $itemId, $category, $purchasedDays, $expiresAt);
            $ins->execute();
            $backpackId = (int) $ins->insert_id;
            $ins->close();
        }

        // Audit log if mall_history_log exists
        if (is_file(__DIR__ . '/mall_history_helpers.php')) {
            require_once __DIR__ . '/mall_history_helpers.php';
            if (function_exists('mall_history_log')) {
                try {
                    mall_history_log($conn, [
                        'source_type' => 'recharge_reward',
                        'user_id' => $userId,
                        'item_id' => $itemId,
                        'backpack_id' => $backpackId,
                        'sent_by_admin_id' => 0,
                        'days' => $days,
                        'expires_at' => $expiresAt,
                    ]);
                } catch (Throwable $e) {
                    // non-fatal
                }
            }
        }

        return [
            'backpack_id' => $backpackId,
            'item_id' => $itemId,
            'category' => $category,
            'action' => 'added',
            'days_added' => $days,
            'expires_at' => $expiresAt,
        ];
    }
}

if (!function_exists('cumulative_recharge_grant_badge')) {
    /**
     * Grants permanent badge to user in `user_admin_badges`.
     */
    function cumulative_recharge_grant_badge(mysqli $conn, int $userId, int $badgeId): bool
    {
        if ($userId <= 0 || $badgeId <= 0) {
            return false;
        }

        $stmt = $conn->prepare("
            INSERT INTO user_admin_badges (user_id, badge_id)
            VALUES (?, ?)
            ON DUPLICATE KEY UPDATE badge_id = VALUES(badge_id)
        ");

        if ($stmt) {
            $stmt->bind_param('ii', $userId, $badgeId);
            $stmt->execute();
            $ok = $stmt->affected_rows >= 0;
            $stmt->close();
            return $ok;
        }

        return false;
    }
}

if (!function_exists('cumulative_recharge_fulfill_tier_rewards')) {
    /**
     * Delivers all items for a claimed tier into user's backpack and badges.
     */
    function cumulative_recharge_fulfill_tier_rewards(mysqli $conn, int $userId, array $tier): array
    {
        $awarded = [
            'backpack_items' => [],
            'badges' => [],
            'total_items' => 0,
        ];

        if ($userId <= 0 || empty($tier['rewards'])) {
            return $awarded;
        }

        $tierUsd = (int) ($tier['target_usd'] ?? 0);
        $tierLabel = (string) ($tier['label'] ?? "Recharge {$tierUsd}$");

        foreach ($tier['rewards'] as $rw) {
            $type = (string) ($rw['type'] ?? 'general');
            $name = (string) ($rw['name'] ?? 'Reward');
            $svga = (string) ($rw['svga'] ?? '');
            $img = (string) ($rw['image'] ?? '');
            $durationDays = isset($rw['duration_days']) ? (int) $rw['duration_days'] : cumulative_recharge_parse_days($rw['days'] ?? 7);

            // 1. Coins are handled directly in balance update, skip here
            if ($type === 'coins') {
                continue;
            }

            // 2. Permanent Medal -> admin_badges & user_admin_badges
            if ($type === 'medal') {
                $badgeName = "Recharge {$tierUsd}$ Medal";
                $badgeUrl = $svga !== '' ? $svga : $img;
                $badgeId = cumulative_recharge_ensure_badge($conn, $badgeName, $badgeUrl);
                if ($badgeId > 0) {
                    cumulative_recharge_grant_badge($conn, $userId, $badgeId);
                    $awarded['badges'][] = [
                        'badge_id' => $badgeId,
                        'name' => $badgeName,
                        'badge_url' => $badgeUrl,
                        'permanent' => true,
                    ];
                    $awarded['total_items']++;
                }
                continue;
            }

            // 3. Avatar Frames, Chat Bubbles, Rides, Wings, VIP Crests, Mounts -> mall_items & backpack
            $uniqueItemName = "Recharge {$tierUsd}$ {$name}";
            $category = cumulative_recharge_catalog_category($type);

            $itemId = cumulative_recharge_ensure_mall_item(
                $conn,
                $uniqueItemName,
                $category,
                $durationDays,
                $img,
                $svga,
                "Awarded from {$tierLabel}"
            );

            if ($itemId > 0) {
                $grant = cumulative_recharge_grant_backpack_item($conn, $userId, $itemId, $category, $durationDays);
                $grant['item_name'] = $uniqueItemName;
                $grant['name'] = $name;
                $grant['image_url'] = $img;
                $grant['svga_url'] = $svga;
                $awarded['backpack_items'][] = $grant;
                $awarded['total_items']++;
            }
        }

        return $awarded;
    }
}
