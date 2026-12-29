<?php
/**
 * Google Play In-App Coin Recharge Verification API (Swan Star Android)
 * Endpoint: POST https://swanstarvoice.online/verify_play_coin_purchase.php
 */
declare(strict_types=1);

if (!defined('SKIP_SESSION')) {
    define('SKIP_SESSION', true);
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/unique_id_history_helpers.php';
require_once __DIR__ . '/user_wallet_helper.php';
require_once __DIR__ . '/wallet_auth_helper.php';
require_once __DIR__ . '/google_play_purchase_helper.php';

header('Content-Type: application/json; charset=utf-8');

ensure_play_iap_orders_table($conn);

function verify_play_response(bool $success, string $message, ?float $goldCoins = null, bool $alreadyCredited = false, int $httpStatus = 200): void
{
    if (!headers_sent()) {
        http_response_code($httpStatus);
        header('Content-Type: application/json; charset=utf-8');
    }
    $payload = [
        'success' => $success,
    ];
    if ($success) {
        $payload['already_credited'] = $alreadyCredited;
        if ($goldCoins !== null) {
            $payload['gold_coins'] = (int) round($goldCoins);
        }
    }
    $payload['message'] = $message;
    $out = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    @file_put_contents(__DIR__.'/iap_debug.log', date('Y-m-d H:i:s') . " RESPONSE: $out\n", FILE_APPEND);
    echo $out;
    exit;
}

function consume_google_play_purchase(string $packageName, string $productId, string $purchaseToken, ?string $accessToken = null): void
{
    try {
        if ($accessToken === null || $accessToken === '') {
            $creds = get_google_play_credentials();
            if ($creds !== null) {
                $accessToken = get_google_play_access_token($creds);
            }
        }
        if ($accessToken === null || $accessToken === '') {
            return;
        }
        
        $url = sprintf(
            'https://androidpublisher.googleapis.com/androidpublisher/v3/applications/%s/purchases/products/%s/tokens/%s:consume',
            urlencode($packageName),
            urlencode($productId),
            urlencode($purchaseToken)
        );

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $accessToken,
                'Content-Length: 0',
                'Accept: application/json',
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
        ]);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        @file_put_contents(__DIR__.'/iap_consume.log', date('Y-m-d H:i:s') . " CONSUME product=$productId token=$purchaseToken HTTP_CODE=$httpCode RESPONSE=$response\n", FILE_APPEND);
    } catch (Throwable $e) {
        @file_put_contents(__DIR__.'/iap_consume.log', date('Y-m-d H:i:s') . " CONSUME ERROR: " . $e->getMessage() . "\n", FILE_APPEND);
    }
}

// Support multipart/form-data, application/x-www-form-urlencoded, and raw JSON body
$rawInput = @file_get_contents('php://input');
$jsonInput = [];
if (is_string($rawInput) && $rawInput !== '') {
    $decoded = json_decode($rawInput, true);
    if (is_array($decoded)) {
        $jsonInput = $decoded;
    }
}
$req = array_merge($_GET, $_POST, $jsonInput);
@file_put_contents(__DIR__.'/iap_debug.log', date('Y-m-d H:i:s') . " REQUEST: " . json_encode($req) . " HEADERS: " . json_encode(getallheaders()) . "\n", FILE_APPEND);

$rawUserId = unique_id_normalize($req['user_id'] ?? '');
$productId = isset($req['product_id']) ? trim((string) $req['product_id']) : '';
$purchaseToken = isset($req['purchase_token']) ? trim((string) $req['purchase_token']) : '';
$packageName = isset($req['package_name']) ? trim((string) $req['package_name']) : '';
$orderId = isset($req['order_id']) ? trim((string) $req['order_id']) : '';
$apiToken = isset($req['api_token']) ? trim((string) $req['api_token']) : '';

// 1) Require parameters
if ($rawUserId === '' || $productId === '' || $purchaseToken === '' || $packageName === '') {
    verify_play_response(false, 'Missing required fields: user_id, product_id, purchase_token, package_name');
}

// Same user resolution as User_Coins_Balance_API.php. Wallet is users.id.
if (!unique_id_is_valid($rawUserId)) {
    verify_play_response(false, 'invalid user');
}
$internalUserId = unique_id_resolve_user_id($conn, $rawUserId);
if ($internalUserId <= 0) {
    verify_play_response(false, 'invalid user');
}

// 2) Validate package_name — MUST be the Swan Star Play app
if ($packageName !== play_iap_package_name()) {
    verify_play_response(false, 'invalid package name');
}

// 3) Swan Star Play catalog only. Sukoon pack ids are not credited.
$catalog = play_iap_product_catalog();

if (!isset($catalog[$productId])) {
    verify_play_response(false, 'unknown product');
}
$coinsToAdd = (int) $catalog[$productId];

$displayUserId = (string)$internalUserId;
$userNickname = '';
$stmtUser = $conn->prepare("SELECT unique_user_id, username, name FROM users WHERE id = ?");
if ($stmtUser) {
    $stmtUser->bind_param("i", $internalUserId);
    $stmtUser->execute();
    $uRow = $stmtUser->get_result()->fetch_assoc();
    $stmtUser->close();
    if ($uRow) {
        $displayUserId = (string)($uRow['unique_user_id'] ?: $internalUserId);
        $userNickname = (string)($uRow['name'] ?: $uRow['username']);
    }
}


$token = wallet_extract_bearer_token($req);
if ($token === '' && $apiToken !== '') {
    $token = $apiToken;
}

global $API_TOKEN;
$staticToken = trim((string) ($API_TOKEN ?? ''));
$isAuthorized = false;

if ($token !== '') {
    // Check if matching per-user api_token
    $stmt = $conn->prepare('SELECT id FROM users WHERE id = ? AND api_token = ? LIMIT 1');
    if ($stmt) {
        $stmt->bind_param('is', $internalUserId, $token);
        $stmt->execute();
        $userMatch = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($userMatch) {
            $isAuthorized = true;
        }
    }
    // Check if matching static API_TOKEN
    if (!$isAuthorized && $staticToken !== '' && hash_equals($staticToken, $token)) {
        $isAuthorized = true;
    }
}

if (!$isAuthorized) {
    verify_play_response(false, 'unauthorized');
}

// 5) Google Play Developer API Verification
$verifyRes = verify_google_play_purchase($packageName, $productId, $purchaseToken);
if (empty($verifyRes['ok'])) {
    // Record failed attempt in play_iap_orders
    try {
        ensure_play_iap_orders_table($conn);
        $failJson = json_encode($verifyRes, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $failStmt = $conn->prepare('
            INSERT INTO play_iap_orders (user_id, display_user_id, user_nickname_snapshot, product_id, purchase_token, order_id, package_name, coins_credited, google_payload, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, 0, ?, "failed")
            ON DUPLICATE KEY UPDATE status = "failed", google_payload = VALUES(google_payload), updated_at = NOW()
        ');
        if ($failStmt) {
            $failStmt->bind_param('isssssss', $internalUserId, $displayUserId, $userNickname, $productId, $purchaseToken, $orderId, $packageName, $failJson);
            $failStmt->execute();
            $failStmt->close();
        }
    } catch (Throwable $e) {
        // ignore log error
    }
    verify_play_response(false, 'google verify failed: ' . ($verifyRes['message'] ?? 'unknown error'));
}

if ($orderId === '' && !empty($verifyRes['data']['orderId'])) {
    $orderId = trim((string) $verifyRes['data']['orderId']);
}

$ackState = isset($verifyRes['data']['acknowledgementState'])
    ? (int) $verifyRes['data']['acknowledgementState']
    : 0;

// 6) Database Ensure & Idempotency Check
ensure_play_iap_orders_table($conn);

$stmt = $conn->prepare('SELECT status, coins_credited, user_id FROM play_iap_orders WHERE purchase_token = ? LIMIT 1');
if ($stmt) {
    $stmt->bind_param('s', $purchaseToken);
    $stmt->execute();
    $existingOrder = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($existingOrder && $existingOrder['status'] === 'credited') {
        if ($ackState !== 1) {
            acknowledge_google_play_purchase($packageName, $productId, $purchaseToken, $verifyRes['access_token'] ?? null);
        }

        // The app consumes after success so the same pack can be bought again.
        consume_google_play_purchase($packageName, $productId, $purchaseToken, $verifyRes['access_token'] ?? null);

        $liveBal = user_wallet_live_balances($conn, $internalUserId);
        verify_play_response(true, 'already credited', (float) $liveBal['gold_coins'], true);
    }
}

// 7) Credit Gold Coins ONCE inside SQL Transaction
try {
    $conn->begin_transaction();

    $orderLock = $conn->prepare('SELECT id, status FROM play_iap_orders WHERE purchase_token = ? LIMIT 1 FOR UPDATE');
    if (!$orderLock) {
        throw new RuntimeException('Failed to lock purchase');
    }
    $orderLock->bind_param('s', $purchaseToken);
    $orderLock->execute();
    $lockedOrder = $orderLock->get_result()->fetch_assoc();
    $orderLock->close();

    if ($lockedOrder && (string) ($lockedOrder['status'] ?? '') === 'credited') {
        $conn->commit();
        if ($ackState !== 1) {
            acknowledge_google_play_purchase($packageName, $productId, $purchaseToken, $verifyRes['access_token'] ?? null);
        }
        consume_google_play_purchase($packageName, $productId, $purchaseToken, $verifyRes['access_token'] ?? null);
        $liveBal = user_wallet_live_balances($conn, $internalUserId);
        verify_play_response(true, 'already credited', (float) $liveBal['gold_coins'], true);
    }

    if (!$lockedOrder) {
        $pendingPayload = json_encode($verifyRes['data'] ?? $verifyRes, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $pendingStmt = $conn->prepare('
            INSERT INTO play_iap_orders (user_id, display_user_id, user_nickname_snapshot, product_id, purchase_token, order_id, package_name, coins_credited, google_payload, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, 0, ?, "pending")
        ');
        if (!$pendingStmt) {
            throw new RuntimeException('Failed to reserve purchase');
        }
        $pendingStmt->bind_param('isssssss', $internalUserId, $displayUserId, $userNickname, $productId, $purchaseToken, $orderId, $packageName, $pendingPayload);
        if (!$pendingStmt->execute()) {
            $pendingStmt->close();
            throw new RuntimeException('Failed to reserve purchase');
        }
        $pendingStmt->close();
    }

    // Lock user_coins row
    $lockStmt = $conn->prepare('SELECT gold_coins FROM user_coins WHERE user_id = ? FOR UPDATE');
    $lockStmt->bind_param('i', $internalUserId);
    $lockStmt->execute();
    $coinRow = $lockStmt->get_result()->fetch_assoc();
    $lockStmt->close();

    if (!$coinRow) {
        $insStmt = $conn->prepare('INSERT INTO user_coins (user_id, gold_coins, diamond_coins) VALUES (?, 0.00, 0.00)');
        $insStmt->bind_param('i', $internalUserId);
        $insStmt->execute();
        $insStmt->close();
        $currentGold = 0.0;
    } else {
        $currentGold = (float) $coinRow['gold_coins'];
    }

    $newGold = $currentGold + (float) $coinsToAdd;

    $updStmt = $conn->prepare('UPDATE user_coins SET gold_coins = ?, updated_at = NOW() WHERE user_id = ?');
    $updStmt->bind_param('di', $newGold, $internalUserId);
    $updStmt->execute();
    $updStmt->close();

    user_wallet_sync_users_gold($conn, $internalUserId, $newGold);

    // Save credited record in play_iap_orders
    $googlePayloadJson = json_encode($verifyRes['data'] ?? $verifyRes, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $orderStmt = $conn->prepare('
        INSERT INTO play_iap_orders (user_id, display_user_id, user_nickname_snapshot, product_id, purchase_token, order_id, package_name, coins_credited, google_payload, status)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, "credited")
        ON DUPLICATE KEY UPDATE
            order_id = VALUES(order_id),
            coins_credited = VALUES(coins_credited),
            google_payload = VALUES(google_payload),
            status = "credited",
            updated_at = NOW()
    ');
    $orderStmt->bind_param('issssssis', $internalUserId, $displayUserId, $userNickname, $productId, $purchaseToken, $orderId, $packageName, $coinsToAdd, $googlePayloadJson);

    $orderStmt->execute();
    $orderStmt->close();

    // Log transaction
    $desc = sprintf('Google Play In-App Purchase (%s): +%d gold coins (Order: %s)', $productId, $coinsToAdd, $orderId !== '' ? $orderId : 'N/A');
    $txStmt = $conn->prepare('
        INSERT INTO coin_transactions (sender_id, receiver_id, gold_coins_sent, transaction_type, description, created_at)
        VALUES (?, ?, ?, "play_store_purchase", ?, NOW())
    ');
    if ($txStmt) {
        $txStmt->bind_param('iids', $internalUserId, $internalUserId, $coinsToAdd, $desc);
        $txStmt->execute();
        $txStmt->close();
    }

    $conn->commit();
    $liveAfter = user_wallet_live_balances($conn, $internalUserId);
    $newGold = (float) $liveAfter['gold_coins'];

    try {
        require_once __DIR__ . '/recharge_legend_helper.php';
        recharge_legend_sync_user($conn, (int) $internalUserId);
    } catch (Throwable $ignoreLegend) {
        error_log('recharge_legend: ' . $ignoreLegend->getMessage());
    }

    try {
        require_once __DIR__ . '/svip_score_helper.php';
        svip_score_add(
            $conn,
            (int) $internalUserId,
            (int) $coinsToAdd,
            'iap_purchase',
            (string) ($orderId !== '' ? $orderId : $purchaseToken),
            $desc
        );
    } catch (Throwable $ignoreScore) {
        error_log('svip_score_add iap: ' . $ignoreScore->getMessage());
    }

    // 8) Acknowledge purchase with Google when it is not yet acknowledged.
    if ($ackState !== 1) {
        acknowledge_google_play_purchase($packageName, $productId, $purchaseToken, $verifyRes['access_token'] ?? null);
    }

    // 9) Consume purchase with Google so it can be purchased again
    consume_google_play_purchase($packageName, $productId, $purchaseToken, $verifyRes['access_token'] ?? null);

    verify_play_response(true, 'credited', $newGold, false);

} catch (Throwable $e) {
    if ($conn->in_transaction) {
        $conn->rollback();
    }
    verify_play_response(false, 'Failed to credit coins: ' . $e->getMessage());
}
