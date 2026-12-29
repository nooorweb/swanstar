<?php
/**
 * Swan Star - Forensic Repair CLI Tool for Altered Accounts 999 & 1000
 *
 * Usage:
 *   php public/repair_altered_accounts_cli.php          (Dry run - inspects counts)
 *   php public/repair_altered_accounts_cli.php --run    (Executes the repairs in a transaction)
 */

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    echo "This script can only be run from the command line.\n";
    exit(1);
}

require_once __DIR__ . '/config.php';

$apply = in_array('--run', $argv, true) || in_array('--apply', $argv, true);

echo "====================================================================\n";
echo " BIG STAR: REPAIR FOR ALTERED ACCOUNTS 999 & 1000\n";
echo " Mode: " . ($apply ? "EXECUTE / APPLY REPAIRS" : "DRY RUN (Preview Only)") . "\n";
echo "====================================================================\n\n";

$targets = [
    [
        'old_id' => 60059786,
        'new_id' => 999,
        'label'  => 'User 60059786 -> 999',
    ],
    [
        'old_id' => 80015817,
        'new_id' => 1000,
        'label'  => 'User 80015817 -> 1000',
    ],
];

// Tables and target columns to verify/repair
$migrationMap = [
    'unique_id_change_history' => ['user_id'],
    'backpack'                 => ['user_id'],
    'backpack_profile_pictures'=> ['user_id'],
    'gift_transactions'        => ['sender_id', 'receiver_id'],
    'coin_transactions'        => ['sender_id', 'receiver_id'],
    'rooms'                    => ['creator_id'],
    'room_messages'            => ['user_id'],
    'room_participants'        => ['user_id'],
    'room_theme_purchases'     => ['user_id'],
    'custom_room_themes'       => ['user_id'],
    'cp_weekly_ranking'        => ['sender_id', 'receiver_id'],
    'chat_messages'            => ['sender_id'],
    'chatrooms'                => ['user1_id', 'user2_id'],
    'moments'                  => ['user_id'],
    'moment_comments'          => ['user_id'],
    'moment_likes'             => ['user_id'],
    'user_admin_badges'        => ['user_id'],
    'user_messages'            => ['user_id'],
];

foreach ($targets as $pair) {
    $oldId = $pair['old_id'];
    $newId = $pair['new_id'];
    echo "--------------------------------------------------------------------\n";
    echo " Target: {$pair['label']}\n";
    echo "--------------------------------------------------------------------\n";

    // Verify new user exists
    $uCheck = $conn->prepare("SELECT id, name, username, unique_user_id FROM users WHERE id = ?");
    $uCheck->bind_param("i", $newId);
    $uCheck->execute();
    $newUserData = $uCheck->get_result()->fetch_assoc();
    $uCheck->close();

    if (!$newUserData) {
        echo " [WARNING] Destination user #{$newId} not found in users table!\n";
    } else {
        echo " [OK] Destination user #{$newId} found: '{$newUserData['name']}' (unique_user_id: '{$newUserData['unique_user_id']}')\n";
    }

    $totalOrphans = 0;

    foreach ($migrationMap as $table => $columns) {
        // Check if table exists
        $tblCheck = $conn->query("SHOW TABLES LIKE '{$table}'");
        if (!$tblCheck || $tblCheck->num_rows === 0) {
            continue;
        }

        foreach ($columns as $col) {
            $colCheck = $conn->query("SHOW COLUMNS FROM `{$table}` LIKE '{$col}'");
            if (!$colCheck || $colCheck->num_rows === 0) {
                continue;
            }

            $countStmt = $conn->prepare("SELECT COUNT(*) AS cnt FROM `{$table}` WHERE `{$col}` = ?");
            $countStmt->bind_param("i", $oldId);
            $countStmt->execute();
            $cnt = (int) ($countStmt->get_result()->fetch_assoc()['cnt'] ?? 0);
            $countStmt->close();

            if ($cnt > 0) {
                echo sprintf("  - %-28s (%s = %d): %d record(s)\n", $table, $col, $oldId, $cnt);
                $totalOrphans += $cnt;
            }
        }
    }

    if ($totalOrphans === 0) {
        echo "  -> No orphaned records found for ID {$oldId}.\n\n";
    } else {
        echo "  -> Total orphaned records detected: {$totalOrphans}\n\n";
    }
}

if (!$apply) {
    echo "====================================================================\n";
    echo " DRY RUN COMPLETE. To apply these database updates, execute:\n";
    echo "   php public/repair_altered_accounts_cli.php --run\n";
    echo "====================================================================\n";
    exit(0);
}

// EXECUTION PHASE
echo "\n====================================================================\n";
echo " APPLYING REPAIRS UNDER A DATABASE TRANSACTION...\n";
echo "====================================================================\n";

$conn->begin_transaction();

try {
    foreach ($targets as $pair) {
        $oldId = $pair['old_id'];
        $newId = $pair['new_id'];
        echo "Processing {$pair['label']}...\n";

        // Special handling for room_participants duplicate prevention
        $rpCheck = $conn->query("SHOW TABLES LIKE 'room_participants'");
        if ($rpCheck && $rpCheck->num_rows > 0) {
            $dedupSql = "DELETE FROM room_participants WHERE user_id = {$oldId} AND room_id IN (SELECT r_id FROM (SELECT room_id AS r_id FROM room_participants WHERE user_id = {$newId}) tmp)";
            $conn->query($dedupSql);
        }

        foreach ($migrationMap as $table => $columns) {
            $tblCheck = $conn->query("SHOW TABLES LIKE '{$table}'");
            if (!$tblCheck || $tblCheck->num_rows === 0) {
                continue;
            }

            foreach ($columns as $col) {
                $colCheck = $conn->query("SHOW COLUMNS FROM `{$table}` LIKE '{$col}'");
                if (!$colCheck || $colCheck->num_rows === 0) {
                    continue;
                }

                $updateStmt = $conn->prepare("UPDATE `{$table}` SET `{$col}` = ? WHERE `{$col}` = ?");
                $updateStmt->bind_param("ii", $newId, $oldId);
                $updateStmt->execute();
                $affected = $updateStmt->affected_rows;
                $updateStmt->close();

                if ($affected > 0) {
                    echo "  [UPDATED] {$table}.{$col}: {$affected} row(s) migrated ({$oldId} -> {$newId})\n";
                }
            }
        }
    }

    $conn->commit();
    echo "\n[SUCCESS] All repairs committed successfully!\n";

    // Cache bust
    if (is_file(__DIR__ . '/api_cache_helper.php')) {
        require_once __DIR__ . '/api_cache_helper.php';
        if (function_exists('api_cache_bust_prefix')) {
            api_cache_bust_prefix('user_info');
            api_cache_bust_prefix('user_coins');
            api_cache_bust_prefix('backpack');
            echo "[CACHE] Flushed user_info, user_coins, backpack caches.\n";
        }
    }

} catch (Throwable $e) {
    $conn->rollback();
    echo "\n[ERROR] Migration failed and was rolled back: " . $e->getMessage() . "\n";
    exit(1);
}

echo "====================================================================\n";
echo " REPAIR COMPLETE.\n";
echo "====================================================================\n";
