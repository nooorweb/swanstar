<?php
declare(strict_types=1);

require_once __DIR__ . '/leadercc_common.php';

leadercc_apply_cors();
leadercc_require_post();

try {
    $body = leadercc_read_json_body();
    $orderId = leadercc_str(leadercc_pick($body, ['orderId', 'order_id'], ''));
    $gameId = leadercc_str(leadercc_pick($body, ['gameId', 'game_id'], ''));
    $roundId = leadercc_str(leadercc_pick_allow_empty($body, ['roundId', 'round_id', 'roundID'], ''));
    $uid = leadercc_str(leadercc_pick($body, ['uid', 'userId', 'user_id'], ''));
    $coinRaw = leadercc_pick_allow_empty($body, ['coin', 'amount'], null);
    $rewardTypeRaw = leadercc_pick_allow_empty($body, ['rewardType', 'reward_type'], null);
    $winId = leadercc_str(leadercc_pick_allow_empty($body, ['winId', 'win_id', 'Win id'], ''));
    $roomId = leadercc_str(leadercc_pick_allow_empty($body, ['roomId', 'room_id', 'roomid'], ''));
    $token = leadercc_str(leadercc_pick($body, ['token'], ''));
    $sign = leadercc_str(leadercc_pick($body, ['sign', 'signature'], ''));

    if (
        $orderId === '' || $gameId === '' || $roundId === '' || $uid === ''
        || $coinRaw === null || $rewardTypeRaw === null || $sign === ''
    ) {
        leadercc_respond(LEADERCC_PARAM, 'missing fields');
    }

    if (!is_numeric($coinRaw) || !is_numeric($rewardTypeRaw)) {
        leadercc_respond(LEADERCC_PARAM, 'invalid numeric fields');
    }

    $coinVal = (float) $coinRaw;
    if (!is_finite($coinVal) || $coinVal < 0) {
        leadercc_respond(LEADERCC_PARAM, 'invalid coin');
    }

    $coinStr = leadercc_str($coinRaw);
    $rewardTypeStr = leadercc_str($rewardTypeRaw);

    leadercc_assert_game_allowed($gameId);

    // Real-time replenish docs: md5(orderId + gameId + roundId + uid + coin + rewardType + winId + key)
    // Storage-mode variant appends roomId before key — accept both.
    $signOk = leadercc_verify_sign(
        $sign,
        $orderId,
        $gameId,
        $roundId,
        $uid,
        $coinStr,
        $rewardTypeStr,
        $winId
    );
    if (!$signOk) {
        $signOk = leadercc_verify_sign(
            $sign,
            $orderId,
            $gameId,
            $roundId,
            $uid,
            $coinStr,
            $rewardTypeStr,
            $winId,
            $roomId
        );
    }
    if (!$signOk) {
        leadercc_respond(LEADERCC_SIGN);
    }

    // Token is not in the supply_order sign; if present, still validate when provided.
    if ($token !== '' && !leadercc_validate_token($uid, $token)) {
        leadercc_respond(LEADERCC_TOKEN);
    }

    $conn = leadercc_db();
    leadercc_ensure_schema($conn);

    $userId = leadercc_find_user_id($conn, $uid);
    if (!$userId) {
        $cfg = leadercc_config();
        $testUid = trim((string) ($cfg['test_uid'] ?? ''));
        if ($testUid !== '' && hash_equals($testUid, $uid)) {
            $userId = ctype_digit($uid) ? (int) $uid : 9207375;
        } else {
            leadercc_respond(LEADERCC_PARAM, 'user not found');
        }
    }

    $creditEnabled = !empty(leadercc_config()['supply_order_credit']);
    $payloadJson = json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $orderType = $rewardTypeStr;

    if ($creditEnabled) {
        if ($coinVal <= 0) {
            leadercc_respond(LEADERCC_PARAM, 'invalid supply coin');
        }
        $result = leadercc_apply_coin_delta(
            $conn,
            $userId,
            $orderId,
            abs($coinVal),
            $gameId,
            $roundId,
            $orderType,
            'supply_order',
            $roundId
        );
        $log = $conn->prepare(
            'INSERT INTO leadercc_supply_log
                (order_id, user_id, game_id, coin, order_type, credited, payload_json)
             VALUES (?, ?, ?, ?, ?, 1, ?)'
        );
        if ($log) {
            $log->bind_param('sissss', $orderId, $userId, $gameId, $coinStr, $orderType, $payloadJson);
            $log->execute();
            $log->close();
        }
        if (!empty($result['ok'])) {
            leadercc_respond(LEADERCC_OK, 'success', [
                'data' => ['coin' => (int) ($result['coin'] ?? 0)],
            ]);
        }
        $code = (int) ($result['errorCode'] ?? LEADERCC_PARAM);
        $extra = [];
        if (isset($result['coin'])) {
            $extra['data'] = ['coin' => (int) $result['coin']];
        }
        leadercc_respond($code, (string) ($result['message'] ?? ''), $extra);
    }

    // Default: validate + log only — return current coin WITHOUT crediting.
    $gold = leadercc_get_canonical_gold($conn, $userId) ?? '0.00';
    $coin = leadercc_gold_to_coin_int($gold);

    $log = $conn->prepare(
        'INSERT INTO leadercc_supply_log
            (order_id, user_id, game_id, coin, order_type, credited, payload_json)
         VALUES (?, ?, ?, ?, ?, 0, ?)'
    );
    if ($log) {
        $log->bind_param('sissss', $orderId, $userId, $gameId, $coinStr, $orderType, $payloadJson);
        $log->execute();
        $log->close();
    }

    leadercc_log('supply_order_validate_only', [
        'user_id' => $userId,
        'order_id' => $orderId,
        'coin' => $coinStr,
        'balance' => $coin,
        'credited' => false,
    ]);

    leadercc_respond(LEADERCC_OK, 'success', [
        'data' => ['coin' => $coin],
    ]);
} catch (Throwable $e) {
    leadercc_log('supply_order_exception', ['error' => $e->getMessage()]);
    leadercc_respond(LEADERCC_PARAM, 'please try again later');
}
