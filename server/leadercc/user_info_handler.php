<?php
declare(strict_types=1);

require_once __DIR__ . '/leadercc_common.php';

leadercc_apply_cors();
leadercc_require_post();

try {
    $body = leadercc_read_json_body();
    $gameId = leadercc_str(leadercc_pick($body, ['gameId', 'game_id'], ''));
    $uid = leadercc_str(leadercc_pick($body, ['uid', 'userId', 'user_id'], ''));
    $token = leadercc_str(leadercc_pick($body, ['token'], ''));
    // roomId is optional but participates in MD5 as empty string when omitted.
    $roomId = leadercc_str(leadercc_pick_allow_empty($body, ['roomId', 'room_id', 'roomid'], ''));
    $sign = leadercc_str(leadercc_pick($body, ['sign', 'signature'], ''));

    if ($gameId === '' || $uid === '' || $token === '' || $sign === '') {
        leadercc_respond(LEADERCC_PARAM, 'missing fields');
    }

    leadercc_assert_game_allowed($gameId);

    // Docs: md5(gameId + uid + token + roomId + key)
    // Accept both with and without roomId variants.
    $signOk = leadercc_verify_sign($sign, $gameId, $uid, $token, $roomId);
    if (!$signOk && $roomId !== '') {
        $signOk = leadercc_verify_sign($sign, $gameId, $uid, $token);
    }
    if (!$signOk) {
        leadercc_respond(LEADERCC_SIGN);
    }

    if (!leadercc_validate_token($uid, $token)) {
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

    $profile = leadercc_get_user_profile($conn, $userId);
    if (!$profile) {
        $cfg = leadercc_config();
        $testUid = trim((string) ($cfg['test_uid'] ?? ''));
        if ($testUid !== '' && hash_equals($testUid, $uid)) {
            $profile = [
                'uid' => $uid,
                'nickname' => 'LeaderCC Test',
                'avatar' => leadercc_absolutize_url('uploads/default_avatar.png'),
                'coin' => 10000000,
            ];
        } else {
            leadercc_respond(LEADERCC_PARAM, 'user wallet unavailable');
        }
    }

    // Docs response shape: errorCode + data{uid,nickname,avatar,coin}
    // Return the request uid to match LeaderCC's query parameter contract.
    leadercc_respond(LEADERCC_OK, 'success', [
        'data' => [
            'uid' => $uid,
            'nickname' => (string) $profile['nickname'],
            'avatar' => (string) $profile['avatar'],
            'coin' => (int) $profile['coin'],
        ],
    ]);
} catch (Throwable $e) {
    leadercc_log('user_info_exception', ['error' => $e->getMessage()]);
    leadercc_respond(LEADERCC_PARAM, 'please try again later');
}
