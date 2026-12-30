<?php
/**
 * ADMIN USER BALANCE API - FIXED VERSION
 * Get and manage user coins balance (gold and diamond coins)
 * Endpoint: admin_user_balance.php
 * Method: GET/POST
 * Parameters: user_id, [action, gold_coins, diamond_coins, operation]
 * 
 */

include 'config.php';
include_once __DIR__ . '/admin_staff_access_helper.php';
include_once __DIR__ . '/coin_seller_helpers.php';

$fcm_config = __DIR__ . '/fcm_config.php';
if (is_file($fcm_config)) {
    include_once $fcm_config;
}
include_once __DIR__ . '/fcm_send_helper.php';

header('Content-Type: application/json');

/**
 * Wallet section: role=admin, or permission_key wallet / user_management.
 */
function admin_can_manage_wallet(mysqli $conn): bool
{
    if (empty($_SESSION['user_id'])) {
        return false;
    }
    $admin_id = (int) $_SESSION['user_id'];

    $role = $_SESSION['role'] ?? '';
    if ($role === '') {
        $r = $conn->query('SELECT role FROM admins WHERE id = ' . $admin_id . ' LIMIT 1');
        if ($r && ($row = $r->fetch_assoc())) {
            $role = $row['role'] ?? '';
        }
    }
    if (strtolower(trim((string) $role)) === 'admin') {
        return true;
    }

    $stmt = $conn->prepare(
        "SELECT 1 FROM admin_permissions
         WHERE admin_id = ? AND permission_key IN ('wallet', 'user_management')
         LIMIT 1"
    );
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('i', $admin_id);
    $stmt->execute();
    $ok = $stmt->get_result()->num_rows > 0;
    $stmt->close();
    return $ok;
}

/**
 * Make admin_coin_transactions compatible across old/new schemas.
 * Live DBs require amount + action (NOT NULL, no default) — always set them.
 */
function ensureAdminCoinTransactionsSchema(mysqli $conn): void
{
    static $done = false;
    if ($done) {
        return;
    }

    $cols = [];
    $result = $conn->query('SHOW COLUMNS FROM admin_coin_transactions');
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $cols[$row['Field']] = true;
        }
    } else {
        $conn->query("
            CREATE TABLE IF NOT EXISTS admin_coin_transactions (
                id INT AUTO_INCREMENT PRIMARY KEY,
                admin_id INT NOT NULL,
                user_id INT NOT NULL,
                operation VARCHAR(50) NULL,
                gold_coins DECIMAL(15,2) NOT NULL DEFAULT 0.00,
                diamond_coins DECIMAL(15,2) NOT NULL DEFAULT 0.00,
                reason TEXT NULL,
                coin_type VARCHAR(20) NOT NULL DEFAULT 'gold',
                amount DECIMAL(15,2) NOT NULL DEFAULT 0.00,
                action VARCHAR(50) NOT NULL DEFAULT 'adjust',
                note TEXT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY idx_admin_coin_user (user_id),
                KEY idx_admin_coin_admin (admin_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $done = true;
        return;
    }

    $alters = [
        'operation' => "ALTER TABLE admin_coin_transactions ADD COLUMN operation VARCHAR(50) NULL",
        'gold_coins' => "ALTER TABLE admin_coin_transactions ADD COLUMN gold_coins DECIMAL(15,2) NOT NULL DEFAULT 0.00",
        'diamond_coins' => "ALTER TABLE admin_coin_transactions ADD COLUMN diamond_coins DECIMAL(15,2) NOT NULL DEFAULT 0.00",
        'reason' => "ALTER TABLE admin_coin_transactions ADD COLUMN reason TEXT NULL",
        'coin_type' => "ALTER TABLE admin_coin_transactions ADD COLUMN coin_type VARCHAR(20) NOT NULL DEFAULT 'gold'",
        'amount' => "ALTER TABLE admin_coin_transactions ADD COLUMN amount DECIMAL(15,2) NOT NULL DEFAULT 0.00",
        'action' => "ALTER TABLE admin_coin_transactions ADD COLUMN action VARCHAR(50) NOT NULL DEFAULT 'adjust'",
        'note' => "ALTER TABLE admin_coin_transactions ADD COLUMN note TEXT NULL",
    ];
    foreach ($alters as $col => $sql) {
        if (!isset($cols[$col])) {
            @$conn->query($sql);
        }
    }

    @$conn->query("ALTER TABLE admin_coin_transactions MODIFY amount DECIMAL(15,2) NOT NULL DEFAULT 0.00");
    @$conn->query("ALTER TABLE admin_coin_transactions MODIFY action VARCHAR(50) NOT NULL DEFAULT 'adjust'");
    @$conn->query("ALTER TABLE admin_coin_transactions MODIFY coin_type VARCHAR(20) NOT NULL DEFAULT 'gold'");

    $done = true;
}

function recordAdminCoinTransaction(
    mysqli $conn,
    int $admin_id,
    int $user_id,
    string $operation,
    float $gold_coins,
    float $diamond_coins,
    string $reason
): void {
    ensureAdminCoinTransactionsSchema($conn);

    $amount = abs($gold_coins) + abs($diamond_coins);
    if (abs($diamond_coins) > 0 && abs($gold_coins) <= 0) {
        $coin_type = 'diamond';
    } elseif (abs($gold_coins) > 0 && abs($diamond_coins) > 0) {
        $coin_type = 'both';
    } else {
        $coin_type = 'gold';
    }
    $action = $operation !== '' ? $operation : 'adjust';
    $note = $reason;

    $stmt = $conn->prepare('
        INSERT INTO admin_coin_transactions
            (admin_id, user_id, operation, gold_coins, diamond_coins, reason, coin_type, amount, action, note)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ');
    if (!$stmt) {
        throw new Exception('Failed to prepare admin coin transaction: ' . $conn->error);
    }
    $stmt->bind_param(
        'iisddssdss',
        $admin_id,
        $user_id,
        $operation,
        $gold_coins,
        $diamond_coins,
        $reason,
        $coin_type,
        $amount,
        $action,
        $note
    );
    if (!$stmt->execute()) {
        throw new Exception('Failed to record admin coin transaction: ' . $stmt->error);
    }
    $stmt->close();
}


/**
 * Resolve panel input (db id or unique display id) → users.id
 */
function admin_wallet_resolve_user_id(mysqli $conn, $raw): int
{
    $raw = trim((string) $raw);
    if ($raw === '' || !ctype_digit($raw)) {
        return 0;
    }
    $ref = (int) $raw;
    if ($ref <= 0) {
        return 0;
    }
    if (function_exists('unique_id_resolve_user_id')) {
        $resolved = (int) unique_id_resolve_user_id($conn, $ref);
        if ($resolved > 0) {
            return $resolved;
        }
    }
    $st = $conn->prepare('SELECT id FROM users WHERE id = ? OR unique_user_id = ? LIMIT 1');
    if (!$st) {
        return 0;
    }
    $key = (string) $ref;
    $st->bind_param('is', $ref, $key);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();
    return $row ? (int) $row['id'] : 0;
}

/**
 * Apply one balance change. Returns [ok, message, data?]
 */
function admin_wallet_apply_change(
    mysqli $conn,
    int $user_id,
    string $action,
    float $gold_coins,
    float $diamond_coins,
    int $admin_id,
    string $reason
): array {
    if ($user_id <= 0) {
        return [false, 'Invalid user', null];
    }
    if ($gold_coins < 0 || $diamond_coins < 0) {
        return [false, 'Coin values cannot be negative', null];
    }
    if (!in_array($action, ['update', 'add', 'deduct'], true)) {
        return [false, 'Invalid action', null];
    }
    if (!admin_can_access_user($conn, $user_id)) {
        return [false, 'Access denied for this country', null];
    }

    $ensure = $conn->prepare('INSERT IGNORE INTO user_coins (user_id, gold_coins, diamond_coins) VALUES (?, 0.00, 0.00)');
    if ($ensure) {
        $ensure->bind_param('i', $user_id);
        $ensure->execute();
        $ensure->close();
    }

    $conn->begin_transaction();
    try {
        $current_stmt = $conn->prepare('SELECT * FROM user_coins WHERE user_id = ? FOR UPDATE');
        $current_stmt->bind_param('i', $user_id);
        $current_stmt->execute();
        $current_result = $current_stmt->get_result();
        if ($current_result->num_rows === 0) {
            $create_stmt = $conn->prepare('INSERT INTO user_coins (user_id, gold_coins, diamond_coins) VALUES (?, 0.00, 0.00)');
            $create_stmt->bind_param('i', $user_id);
            $create_stmt->execute();
            $create_stmt->close();
            $current_gold = 0.00;
            $current_diamond = 0.00;
        } else {
            $current_data = $current_result->fetch_assoc();
            $current_gold = floatval($current_data['gold_coins']);
            $current_diamond = floatval($current_data['diamond_coins']);
        }
        $current_stmt->close();

        $new_gold = $current_gold;
        $new_diamond = $current_diamond;
        switch ($action) {
            case 'update':
                $new_gold = $gold_coins;
                $new_diamond = $diamond_coins;
                break;
            case 'add':
                $new_gold += $gold_coins;
                $new_diamond += $diamond_coins;
                break;
            case 'deduct':
                $new_gold = max(0, $new_gold - $gold_coins);
                $new_diamond = max(0, $new_diamond - $diamond_coins);
                break;
        }

        $update_stmt = $conn->prepare('UPDATE user_coins SET gold_coins = ?, diamond_coins = ?, updated_at = NOW() WHERE user_id = ?');
        $update_stmt->bind_param('ddi', $new_gold, $new_diamond, $user_id);
        if (!$update_stmt->execute()) {
            throw new Exception('Failed to update user balance');
        }
        $update_stmt->close();

        if ($admin_id > 0) {
            recordAdminCoinTransaction($conn, $admin_id, $user_id, $action, $gold_coins, $diamond_coins, $reason);
        }
        if ($action === 'add' && $gold_coins > 0) {
            require_once __DIR__ . '/svip_score_helper.php';
            svip_score_add($conn, $user_id, (int) floor($gold_coins), 'admin_recharge', (string) $admin_id, $reason);
        }
        @$conn->query(
            'UPDATE users SET gold_coins = ' . floatval($new_gold)
            . ', diamond_coins = ' . floatval($new_diamond)
            . ', updated_at = NOW() WHERE id = ' . intval($user_id)
        );

        $conn->commit();

        $updated_stmt = $conn->prepare('SELECT * FROM user_coins WHERE user_id = ?');
        $updated_stmt->bind_param('i', $user_id);
        $updated_stmt->execute();
        $updated_data = $updated_stmt->get_result()->fetch_assoc();
        $updated_stmt->close();

        return [true, 'User balance updated successfully', [
            'previous_balance' => [
                'gold_coins' => $current_gold,
                'diamond_coins' => $current_diamond,
            ],
            'new_balance' => $updated_data,
            'changes' => [
                'gold_coins' => $new_gold - $current_gold,
                'diamond_coins' => $new_diamond - $current_diamond,
            ],
        ]];
    } catch (Exception $e) {
        $conn->rollback();
        return [false, $e->getMessage(), null];
    }
}

if (is_file(__DIR__ . '/unique_id_history_helpers.php')) {
    require_once __DIR__ . '/unique_id_history_helpers.php';
}

$action = $_REQUEST['action'] ?? 'get'; // get, update, add, deduct, bulk, add_all, user_count

/**
 * Swan Star Assistant notice text for global coin credit.
 * @param string $mode 'hardcoded' | 'custom' | 'auto'
 */
function admin_wallet_format_all_credit_message(float $gold, float $diamond, string $mode = 'hardcoded'): string
{
    $parts = [];
    if ($gold > 0) {
        $parts[] = (function_exists('coin_seller_format_credit_amount')
            ? coin_seller_format_credit_amount($gold)
            : number_format($gold, 2, '.', ',')) . ' gold coins';
    }
    if ($diamond > 0) {
        $parts[] = (function_exists('coin_seller_format_credit_amount')
            ? coin_seller_format_credit_amount($diamond)
            : number_format($diamond, 2, '.', ',')) . ' diamond coins';
    }
    $amountText = count($parts) === 2
        ? $parts[0] . ' and ' . $parts[1]
        : ($parts[0] ?? 'coins');

    if ($mode === 'hardcoded') {
        return 'These coins (' . $amountText . ') are the gifts from Sukoon App Assistant.';
    }

    return 'Your account has been credited with ' . $amountText . ' from Sukoon.';
}

/**
 * Insert one admin_messages row and fan-out to user_messages (Assistant inbox).
 * @return array{0:int,1:int,2:string,3:string}
 */
function admin_wallet_notify_all_users_credit(
    mysqli $conn,
    float $gold,
    float $diamond,
    ?string $countryFilter,
    string $messageMode = 'hardcoded',
    string $customTitle = '',
    string $customContent = ''
): array {
    $messageMode = strtolower(trim($messageMode));
    if (!in_array($messageMode, ['hardcoded', 'custom'], true)) {
        $messageMode = 'hardcoded';
    }

    if ($messageMode === 'custom') {
        $title = trim($customTitle);
        $content = trim($customContent);
        if ($title === '') {
            $title = 'Account Credited';
        }
        if ($content === '') {
            $content = admin_wallet_format_all_credit_message($gold, $diamond, 'auto');
        }
    } else {
        $title = 'Gift from Sukoon App Assistant';
        $content = admin_wallet_format_all_credit_message($gold, $diamond, 'hardcoded');
    }

    // coin_credit stays private to Swan Star Assistant (not Admin Message history)
    $messageType = 'coin_credit';
    $country = $countryFilter !== null ? $countryFilter : '';
    $isGlobal = $countryFilter === null ? 1 : 0;
    $imagePath = '';

    $msg = $conn->prepare("
        INSERT INTO admin_messages
            (message_type, title, content, message, image_path, country, is_global, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
    ");
    if (!$msg) {
        throw new Exception('Failed to create Assistant message: ' . $conn->error);
    }
    $msg->bind_param('ssssssi', $messageType, $title, $content, $content, $imagePath, $country, $isGlobal);
    if (!$msg->execute()) {
        $err = $msg->error;
        $msg->close();
        throw new Exception('Failed to create Assistant message: ' . $err);
    }
    $mid = (int) $msg->insert_id;
    $msg->close();

    @$conn->query(
        "UPDATE admin_messages SET message = '" . $conn->real_escape_string($content) . "',
         target_type = 'all'
         WHERE id = " . (int) $mid
    );

    $usersNotified = 0;
    if ($countryFilter === null) {
        $bulk = $conn->prepare("
            INSERT IGNORE INTO user_messages (user_id, message_id, is_read, created_at)
            SELECT id, ?, 0, NOW() FROM users
        ");
        if ($bulk) {
            $bulk->bind_param('i', $mid);
        }
    } else {
        $bulk = $conn->prepare("
            INSERT IGNORE INTO user_messages (user_id, message_id, is_read, created_at)
            SELECT id, ?, 0, NOW() FROM users WHERE country = ?
        ");
        if ($bulk) {
            $bulk->bind_param('is', $mid, $countryFilter);
        }
    }
    if ($bulk && $bulk->execute()) {
        $usersNotified = (int) $bulk->affected_rows;
    }
    if ($bulk) {
        $bulk->close();
    }

    return [$mid, $usersNotified, $title, $content];
}

// ——— USER COUNT (for confirm dialog) ———
if ($action === 'user_count') {
    if (!admin_can_manage_wallet($conn)) {
        http_response_code(403);
        echo json_encode([
            'status' => 'error',
            'code' => 'no_wallet_permission',
            'message' => 'You do not have permission to manage wallet balance. Please contact the app owner.',
        ]);
        exit;
    }

    $countryFilter = function_exists('admin_country_filter') ? admin_country_filter() : null;
    if ($countryFilter === null) {
        $r = $conn->query('SELECT COUNT(*) AS c FROM users');
        $count = $r ? (int) ($r->fetch_assoc()['c'] ?? 0) : 0;
        $scope = 'all';
    } else {
        $st = $conn->prepare('SELECT COUNT(*) AS c FROM users WHERE country = ?');
        $st->bind_param('s', $countryFilter);
        $st->execute();
        $count = (int) (($st->get_result()->fetch_assoc()['c'] ?? 0));
        $st->close();
        $scope = $countryFilter;
    }

    echo json_encode([
        'status' => 'success',
        'data' => [
            'count' => $count,
            'scope' => $scope,
            'country' => $countryFilter,
        ],
    ]);
    exit;
}

// ——— ADD ALL: credit every (scoped) user + Assistant notice ———
if ($action === 'add_all') {
    if (!admin_can_manage_wallet($conn)) {
        http_response_code(403);
        echo json_encode([
            'status' => 'error',
            'code' => 'no_wallet_permission',
            'message' => 'You do not have permission to manage wallet balance. Please contact the app owner.',
        ]);
        exit;
    }

    $admin_id = isset($_POST['admin_id']) ? (int) $_POST['admin_id'] : (int) ($_SESSION['user_id'] ?? 0);
    $gold_coins = isset($_POST['gold_coins']) ? floatval($_POST['gold_coins']) : 0;
    $diamond_coins = isset($_POST['diamond_coins']) ? floatval($_POST['diamond_coins']) : 0;
    $reason = trim((string) ($_POST['reason'] ?? 'Admin send coins to all users'));
    $messageMode = strtolower(trim((string) ($_POST['message_mode'] ?? 'hardcoded')));
    if (!in_array($messageMode, ['hardcoded', 'custom'], true)) {
        $messageMode = 'hardcoded';
    }
    $msgTitle = trim((string) ($_POST['message_title'] ?? ''));
    $msgContent = trim((string) ($_POST['message_content'] ?? ''));

    if ($gold_coins < 0 || $diamond_coins < 0) {
        echo json_encode(['status' => 'error', 'message' => 'Coin values cannot be negative']);
        exit;
    }
    if ($gold_coins <= 0 && $diamond_coins <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Enter gold or diamond amount greater than 0']);
        exit;
    }

    $countryFilter = function_exists('admin_country_filter') ? admin_country_filter() : null;

    try {
        $conn->begin_transaction();

        if ($countryFilter === null) {
            $ensure = $conn->query("
                INSERT IGNORE INTO user_coins (user_id, gold_coins, diamond_coins)
                SELECT id, 0.00, 0.00 FROM users
            ");
            if ($ensure === false) {
                throw new Exception('Failed to ensure user_coins rows: ' . $conn->error);
            }

            $upd = $conn->prepare("
                UPDATE user_coins
                SET gold_coins = gold_coins + ?,
                    diamond_coins = diamond_coins + ?,
                    updated_at = NOW()
            ");
            if (!$upd) {
                throw new Exception('Failed to prepare balance update: ' . $conn->error);
            }
            $upd->bind_param('dd', $gold_coins, $diamond_coins);
            if (!$upd->execute()) {
                throw new Exception('Failed to credit all users: ' . $upd->error);
            }
            $usersAffected = (int) $upd->affected_rows;
            $upd->close();

            @$conn->query(
                'UPDATE users SET gold_coins = IFNULL(gold_coins, 0) + ' . floatval($gold_coins)
                . ', diamond_coins = IFNULL(diamond_coins, 0) + ' . floatval($diamond_coins)
                . ', updated_at = NOW()'
            );
        } else {
            $ensure = $conn->prepare("
                INSERT IGNORE INTO user_coins (user_id, gold_coins, diamond_coins)
                SELECT id, 0.00, 0.00 FROM users WHERE country = ?
            ");
            if (!$ensure) {
                throw new Exception('Failed to ensure user_coins rows: ' . $conn->error);
            }
            $ensure->bind_param('s', $countryFilter);
            if (!$ensure->execute()) {
                throw new Exception('Failed to ensure user_coins rows: ' . $ensure->error);
            }
            $ensure->close();

            $upd = $conn->prepare("
                UPDATE user_coins uc
                INNER JOIN users u ON u.id = uc.user_id
                SET uc.gold_coins = uc.gold_coins + ?,
                    uc.diamond_coins = uc.diamond_coins + ?,
                    uc.updated_at = NOW()
                WHERE u.country = ?
            ");
            if (!$upd) {
                throw new Exception('Failed to prepare balance update: ' . $conn->error);
            }
            $upd->bind_param('dds', $gold_coins, $diamond_coins, $countryFilter);
            if (!$upd->execute()) {
                throw new Exception('Failed to credit users: ' . $upd->error);
            }
            $usersAffected = (int) $upd->affected_rows;
            $upd->close();

            @$conn->query(
                'UPDATE users SET gold_coins = IFNULL(gold_coins, 0) + ' . floatval($gold_coins)
                . ', diamond_coins = IFNULL(diamond_coins, 0) + ' . floatval($diamond_coins)
                . ", updated_at = NOW() WHERE country = '" . $conn->real_escape_string($countryFilter) . "'"
            );
        }

        if ($gold_coins > 0) {
            require_once __DIR__ . '/svip_score_helper.php';
            svip_score_ensure_schema($conn);
            $scoreAdd = (int) floor($gold_coins);
            if ($countryFilter === null) {
                @$conn->query('UPDATE users SET svip_score = svip_score + ' . $scoreAdd);
            } else {
                @$conn->query("UPDATE users SET svip_score = svip_score + " . $scoreAdd . " WHERE country = '" . $conn->real_escape_string($countryFilter) . "'");
            }
        }

        if ($admin_id > 0) {
            $auditReason = $reason !== '' ? $reason : 'Admin send coins to all users';
            $auditReason .= ' | users=' . $usersAffected
                . ($countryFilter !== null ? (' | country=' . $countryFilter) : ' | scope=all');
            recordAdminCoinTransaction(
                $conn,
                $admin_id,
                0,
                'add_all',
                $gold_coins,
                $diamond_coins,
                $auditReason
            );
        }

        [$messageId, $usersNotified, $finalTitle, $finalContent] = admin_wallet_notify_all_users_credit(
            $conn,
            $gold_coins,
            $diamond_coins,
            $countryFilter,
            $messageMode,
            $msgTitle,
            $msgContent
        );

        $conn->commit();

        echo json_encode([
            'status' => 'success',
            'message' => "Coins sent to {$usersAffected} users. Assistant notice delivered to {$usersNotified} users.",
            'data' => [
                'users_affected' => $usersAffected,
                'users_notified' => $usersNotified,
                'gold_coins' => $gold_coins,
                'diamond_coins' => $diamond_coins,
                'message_id' => $messageId,
                'message_mode' => $messageMode,
                'message_title' => $finalTitle,
                'message_content' => $finalContent,
                'scope' => $countryFilter === null ? 'all' : $countryFilter,
            ],
        ]);

        if (function_exists('fastcgi_finish_request')) {
            @fastcgi_finish_request();
        } else {
            @ob_flush();
            @flush();
        }

        if (function_exists('send_fcm_to_user')) {
            $fcmUsers = [];
            if ($countryFilter === null) {
                $fr = $conn->query('SELECT id FROM users');
            } else {
                $fs = $conn->prepare('SELECT id FROM users WHERE country = ?');
                $fs->bind_param('s', $countryFilter);
                $fs->execute();
                $fr = $fs->get_result();
            }
            if ($fr) {
                while ($u = $fr->fetch_assoc()) {
                    $fcmUsers[] = (int) $u['id'];
                }
            }
            $body = strlen($finalContent) > 120 ? substr($finalContent, 0, 117) . '...' : $finalContent;
            foreach ($fcmUsers as $uid) {
                try {
                    send_fcm_to_user($conn, $uid, $finalTitle, $body, [
                        'type' => 'assistant',
                        'message_type' => 'coin_credit',
                        'message_id' => (string) $messageId,
                        'sender_id' => '0',
                        'sender_name' => 'Swan Star Assistant',
                        'title' => $finalTitle,
                        'body' => $body,
                        'gold_coins' => (string) $gold_coins,
                        'diamond_coins' => (string) $diamond_coins,
                    ]);
                } catch (Throwable $t) {
                    error_log('add_all FCM failed for user ' . $uid . ': ' . $t->getMessage());
                }
            }
        }
    } catch (Exception $e) {
        @$conn->rollback();
        echo json_encode([
            'status' => 'error',
            'message' => $e->getMessage(),
        ]);
    }
    exit;
}

// ——— BULK: multiple user_id + coins in one submit ———
if ($action === 'bulk') {
    if (!admin_can_manage_wallet($conn)) {
        http_response_code(403);
        echo json_encode([
            'status' => 'error',
            'code' => 'no_wallet_permission',
            'message' => 'You do not have permission to manage wallet balance. Please contact the app owner.',
        ]);
        exit;
    }

    $admin_id = isset($_POST['admin_id']) ? (int) $_POST['admin_id'] : (int) ($_SESSION['user_id'] ?? 0);
    $reason = trim((string) ($_POST['reason'] ?? 'Bulk admin adjustment'));
    $op = trim((string) ($_POST['operation'] ?? 'add'));
    if (!in_array($op, ['add', 'deduct', 'update'], true)) {
        $op = 'add';
    }

    $itemsRaw = $_POST['items'] ?? '[]';
    if (is_array($itemsRaw)) {
        $items = $itemsRaw;
    } else {
        $items = json_decode((string) $itemsRaw, true);
    }
    if (!is_array($items) || !count($items)) {
        echo json_encode(['status' => 'error', 'message' => 'Add at least one user row (user_id + coins).']);
        exit;
    }
    if (count($items) > 200) {
        echo json_encode(['status' => 'error', 'message' => 'Max 200 users per bulk submit.']);
        exit;
    }

    $results = [];
    $okCount = 0;
    $failCount = 0;
    foreach ($items as $idx => $row) {
        if (!is_array($row)) {
            $failCount++;
            $results[] = ['index' => $idx, 'input' => null, 'status' => 'error', 'message' => 'Invalid row'];
            continue;
        }
        $inputId = $row['user_id'] ?? $row['id'] ?? '';
        $gold = isset($row['gold_coins']) ? floatval($row['gold_coins']) : 0;
        $diamond = isset($row['diamond_coins']) ? floatval($row['diamond_coins']) : 0;
        $resolved = admin_wallet_resolve_user_id($conn, $inputId);
        if ($resolved <= 0) {
            $failCount++;
            $results[] = [
                'index' => $idx,
                'input' => (string) $inputId,
                'status' => 'error',
                'message' => 'User not found',
            ];
            continue;
        }
        if ($gold <= 0 && $diamond <= 0 && $op !== 'update') {
            $failCount++;
            $results[] = [
                'index' => $idx,
                'input' => (string) $inputId,
                'user_id' => $resolved,
                'status' => 'error',
                'message' => 'Enter gold or diamond amount',
            ];
            continue;
        }
        [$ok, $msg, $data] = admin_wallet_apply_change(
            $conn,
            $resolved,
            $op,
            $gold,
            $diamond,
            $admin_id,
            $reason !== '' ? $reason : 'Bulk admin adjustment'
        );
        if ($ok) {
            $okCount++;
            $results[] = [
                'index' => $idx,
                'input' => (string) $inputId,
                'user_id' => $resolved,
                'status' => 'success',
                'message' => $msg,
                'gold_coins' => $gold,
                'diamond_coins' => $diamond,
                'new_balance' => $data['new_balance'] ?? null,
            ];
        } else {
            $failCount++;
            $results[] = [
                'index' => $idx,
                'input' => (string) $inputId,
                'user_id' => $resolved,
                'status' => 'error',
                'message' => $msg,
            ];
        }
    }

    echo json_encode([
        'status' => $okCount > 0 ? 'success' : 'error',
        'message' => "Bulk done: {$okCount} ok, {$failCount} failed",
        'data' => [
            'ok' => $okCount,
            'failed' => $failCount,
            'operation' => $op,
            'results' => $results,
        ],
    ]);
    exit;
}

// ✅ Input validation
$user_id = isset($_REQUEST['user_id']) ? intval($_REQUEST['user_id']) : 0;
if ($user_id > 0) {
    $resolvedSingle = admin_wallet_resolve_user_id($conn, $user_id);
    if ($resolvedSingle > 0) {
        $user_id = $resolvedSingle;
    }
}

// ✅ Validate user_id
if ($user_id <= 0) {
    echo json_encode([
        "status" => "error", 
        "message" => "Valid user_id is required"
    ]);
    exit;
}

try {
    // ✅ Check if user exists
    $user_check = $conn->prepare("SELECT id FROM users WHERE id = ?");
    $user_check->bind_param("i", $user_id);
    $user_check->execute();
    
    if ($user_check->get_result()->num_rows === 0) {
        echo json_encode([
            "status" => "error", 
            "message" => "User not found"
        ]);
        exit;
    }

    if (!admin_can_access_user($conn, $user_id)) {
        deny_admin_country_access();
    }

    
    // ✅ Ensure user_coins record exists (BEFORE any action)
    $ensure_coins = $conn->prepare("
        INSERT IGNORE INTO user_coins (user_id, gold_coins, diamond_coins) 
        VALUES (?, 0.00, 0.00)
    ");
    $ensure_coins->bind_param("i", $user_id);
    $ensure_coins->execute();
    
    if ($action === 'get') {
        // ✅ GET USER BALANCE
        $balance_stmt = $conn->prepare("
            SELECT * FROM user_coins WHERE user_id = ?
        ");
        $balance_stmt->bind_param("i", $user_id);
        $balance_stmt->execute();
        $balance_result = $balance_stmt->get_result();
        
        if ($balance_result->num_rows === 0) {
            // Create record if it doesn't exist
            $create_stmt = $conn->prepare("
                INSERT INTO user_coins (user_id, gold_coins, diamond_coins) 
                VALUES (?, 0.00, 0.00)
            ");
            $create_stmt->bind_param("i", $user_id);
            $create_stmt->execute();
            
            $balance_data = [
                'user_id' => $user_id,
                'gold_coins' => '0.00',
                'diamond_coins' => '0.00'
            ];
        } else {
            $balance_data = $balance_result->fetch_assoc();
        }
        
        echo json_encode([
            "status" => "success",
            "message" => "User balance retrieved successfully",
            "data" => $balance_data
        ]);
        
    } elseif (in_array($action, ['update', 'add', 'deduct'])) {
        // ✅ Permission gate: wallet is a separate section
        if (!admin_can_manage_wallet($conn)) {
            http_response_code(403);
            echo json_encode([
                "status" => "error",
                "code" => "no_wallet_permission",
                "message" => "You do not have permission to manage wallet balance. Please contact the app owner."
            ]);
            exit;
        }

        // ✅ UPDATE/ADD/DEDUCT USER BALANCE
        $gold_coins = isset($_POST['gold_coins']) ? floatval($_POST['gold_coins']) : 0;
        $diamond_coins = isset($_POST['diamond_coins']) ? floatval($_POST['diamond_coins']) : 0;
        $admin_id = isset($_POST['admin_id']) ? intval($_POST['admin_id']) : 0;
        $reason = $_POST['reason'] ?? 'Admin adjustment';
        
        if ($gold_coins < 0 || $diamond_coins < 0) {
            echo json_encode([
                "status" => "error", 
                "message" => "Coin values cannot be negative"
            ]);
            exit;
        }
        
        // ✅ Start transaction
        $conn->begin_transaction();
        
        try {
            // ✅ Get current balance (with FOR UPDATE to lock the row)
            $current_stmt = $conn->prepare("SELECT * FROM user_coins WHERE user_id = ? FOR UPDATE");
            $current_stmt->bind_param("i", $user_id);
            $current_stmt->execute();
            $current_result = $current_stmt->get_result();
            
            if ($current_result->num_rows === 0) {
                // Create record if it doesn't exist
                $create_stmt = $conn->prepare("
                    INSERT INTO user_coins (user_id, gold_coins, diamond_coins) 
                    VALUES (?, 0.00, 0.00)
                ");
                $create_stmt->bind_param("i", $user_id);
                $create_stmt->execute();
                
                $current_gold = 0.00;
                $current_diamond = 0.00;
            } else {
                $current_data = $current_result->fetch_assoc();
                $current_gold = floatval($current_data['gold_coins']);
                $current_diamond = floatval($current_data['diamond_coins']);
            }
            
            // ✅ Calculate new balances based on operation
            $new_gold = $current_gold;
            $new_diamond = $current_diamond;
            
            switch ($action) {
                case 'update':
                    $new_gold = $gold_coins;
                    $new_diamond = $diamond_coins;
                    break;
                    
                case 'add':
                    $new_gold += $gold_coins;
                    $new_diamond += $diamond_coins;
                    break;
                    
                case 'deduct':
                    $new_gold = max(0, $new_gold - $gold_coins);
                    $new_diamond = max(0, $new_diamond - $diamond_coins);
                    break;
            }
            
            // ✅ Update balance
            $update_stmt = $conn->prepare("
                UPDATE user_coins 
                SET gold_coins = ?, diamond_coins = ?, updated_at = NOW() 
                WHERE user_id = ?
            ");
            $update_stmt->bind_param("ddi", $new_gold, $new_diamond, $user_id);
            
            if ($update_stmt->execute()) {
                ensureAdminCoinTransactionsSchema($conn);

                // ✅ Record transaction for audit (amount + action required on live schema)
                if ($admin_id > 0) {
                    recordAdminCoinTransaction(
                        $conn,
                        $admin_id,
                        $user_id,
                        $action,
                        $gold_coins,
                        $diamond_coins,
                        $reason
                    );
                }

                // Keep legacy users.* coin columns in sync when present
                @$conn->query("UPDATE users SET gold_coins = " . floatval($new_gold) . ", diamond_coins = " . floatval($new_diamond) . ", updated_at = NOW() WHERE id = " . intval($user_id));
                
                // ✅ Commit transaction
                $conn->commit();
                
                // ✅ Get updated balance
                $updated_stmt = $conn->prepare("SELECT * FROM user_coins WHERE user_id = ?");
                $updated_stmt->bind_param("i", $user_id);
                $updated_stmt->execute();
                $updated_result = $updated_stmt->get_result();
                $updated_data = $updated_result->fetch_assoc();
                
                echo json_encode([
                    "status" => "success",
                    "message" => "User balance updated successfully",
                    "data" => [
                        "previous_balance" => [
                            "gold_coins" => $current_gold,
                            "diamond_coins" => $current_diamond
                        ],
                        "new_balance" => $updated_data,
                        "changes" => [
                            "gold_coins" => $new_gold - $current_gold,
                            "diamond_coins" => $new_diamond - $current_diamond
                        ]
                    ]
                ]);
            } else {
                throw new Exception("Failed to update user balance");
            }
            
        } catch (Exception $e) {
            $conn->rollback();
            throw $e;
        }
    } else {
        echo json_encode([
            "status" => "error", 
            "message" => "Invalid action. Use: get, update, add, deduct, bulk, add_all, or user_count"
        ]);
    }
    
} catch (Exception $e) {
    echo json_encode([
        "status" => "error", 
        "message" => "Database error: " . $e->getMessage()
    ]);
}
?>
