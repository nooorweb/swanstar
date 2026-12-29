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
    $coinRaw = leadercc_pick_allow_empty($body, ['coin', 'changeCoin', 'change_coin', 'amount'], null);
    $typeRaw = leadercc_pick_allow_empty($body, ['type', 'orderType', 'order_type'], null);
    $rewardTypeRaw = leadercc_pick_allow_empty($body, ['rewardType', 'reward_type'], null);
    $token = leadercc_str(leadercc_pick($body, ['token'], ''));
    $winId = leadercc_str(leadercc_pick_allow_empty($body, ['winId', 'win_id', 'Win id'], ''));
    $roomId = leadercc_str(leadercc_pick_allow_empty($body, ['roomId', 'room_id', 'roomid'], ''));
    $sign = leadercc_str(leadercc_pick($body, ['sign', 'signature'], ''));

    if (
        $orderId === '' || $gameId === '' || $roundId === '' || $uid === ''
        || $coinRaw === null || $typeRaw === null || $rewardTypeRaw === null
        || $token === '' || $sign === ''
    ) {
        leadercc_respond(LEADERCC_PARAM, 'missing fields');
    }

    if (!is_numeric($coinRaw) || !is_numeric($typeRaw) || !is_numeric($rewardTypeRaw)) {
        leadercc_respond(LEADERCC_PARAM, 'invalid numeric fields');
    }

    $coinAbs = (float) $coinRaw;
    if (!is_finite($coinAbs) || $coinAbs < 0) {
        leadercc_respond(LEADERCC_PARAM, 'invalid coin');
    }

    $type = (int) $typeRaw;
    if ($type !== 1 && $type !== 2) {
        leadercc_respond(LEADERCC_PARAM, 'invalid type');
    }

    $coinStr = leadercc_str($coinRaw);
    $typeStr = leadercc_str($typeRaw);
    $rewardTypeStr = leadercc_str($rewardTypeRaw);

    leadercc_assert_game_allowed($gameId);

    // Docs: md5(orderId + gameId + roundId + uid + coin + type + rewardType + token + winId + key)
    // Storage-mode / room games variant appends roomId before key:
    // md5(orderId + gameId + roundId + uid + coin + type + rewardType + token + winId + roomId + key)
    // Accept both variants.
    $signOk = leadercc_verify_sign(
        $sign,
        $orderId,
        $gameId,
        $roundId,
        $uid,
        $coinStr,
        $typeStr,
        $rewardTypeStr,
        $token,
        $winId,
        $roomId
    );
    if (!$signOk) {
        $signOk = leadercc_verify_sign(
            $sign,
            $orderId,
            $gameId,
            $roundId,
            $uid,
            $coinStr,
            $typeStr,
            $rewardTypeStr,
            $token,
            $winId
        );
    }
    if (!$signOk) {
        leadercc_respond(LEADERCC_SIGN);
    }

    if (!leadercc_validate_token($uid, $token)) {
        leadercc_respond(LEADERCC_TOKEN);
    }

    $conn = leadercc_db();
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

    // type 1 = consume (debit), type 2 = obtain (credit). coin is always unsigned.
    $coinDelta = $type === 1 ? -1 * abs($coinAbs) : abs($coinAbs);

    $result = leadercc_apply_coin_delta(
        $conn,
        $userId,
        $orderId,
        $coinDelta,
        $gameId,
        $roomId !== '' ? $roomId : $roundId,
        $typeStr . ':' . $rewardTypeStr,
        'update_coin',
        $roundId
    );

    if (!empty($result['ok'])) {
        leadercc_log('update_coin_ok', [
            'user_id' => $userId,
            'order_id' => $orderId,
            'coin' => $coinStr,
            'type' => $type,
            'balance' => $result['coin'] ?? null,
        ]);

        // Match Fahswe / HivePlay: announce big obtains (type=2) on the win websocket.
        // Never fail the coin response if announce fails.
        if ($type === 2) {
            $winCoins = (int) floor(abs($coinAbs));
            
            if ($winCoins > 0 && $roomId !== '') {
                try {
                    require_once dirname(__DIR__, 2) . '/public/room_weekly_level_helper.php';
                    rwl_add_game_win($conn, (int) $roomId, 1);
                } catch (Throwable $e) {}
            }

            try {
                if ($winCoins > 0) {
                    $helper = dirname(__DIR__, 2) . '/public/game_win_helper.php';
                    if (is_readable($helper)) {
                        require_once $helper;
                    }
                    if (function_exists('game_win_announce_gold_win')) {
                        $gname = '';
                        $gimage = '';
                        $game = leadercc_find_catalog_game($gameId, $conn);
                        if (is_array($game)) {
                            $gname = trim((string) ($game['name'] ?? $game['title'] ?? ''));
                            $gimage = trim((string) ($game['iconUrl'] ?? $game['imageUrl'] ?? ''));
                        }
                        if ($gimage === '' && function_exists('leadercc_icon_url_for_game')) {
                            $gimage = leadercc_icon_url_for_game($gameId);
                        }
                        $roomForAnnounce = $roomId !== '' && is_numeric($roomId) ? (int) $roomId : null;
                        game_win_announce_gold_win(
                            $conn,
                            $userId,
                            $gameId !== '' ? $gameId : 'leadercc',
                            $winCoins,
                            $orderId,
                            $roundId !== '' ? $roundId : null,
                            $gname !== '' ? $gname : null,
                            $roomForAnnounce,
                            $gimage !== '' ? $gimage : null,
                            'leadercc'
                        );
                    }
                }
            } catch (Throwable $announceError) {
                leadercc_log('game_win_announce_skipped', [
                    'error' => $announceError->getMessage(),
                    'user_id' => $userId,
                    'order_id' => $orderId,
                    'coin' => $winCoins,
                ]);
            }
        }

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
} catch (Throwable $e) {
    leadercc_log('update_coin_exception', ['error' => $e->getMessage()]);
    leadercc_respond(LEADERCC_PARAM, 'please try again later');
}
