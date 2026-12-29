<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

hiveplay_apply_cors();
hiveplay_require_post();

try {
    $body = hiveplay_read_json_body();
    hiveplay_log('get_sstoken', [
        'app_id' => $body['app_id'] ?? null,
        'user_id' => $body['user_id'] ?? null,
        'game_id' => $body['game_id'] ?? null,
    ]);

    $verified = hiveplay_verify_inbound_request($body);
    if (empty($verified['ok'])) {
        hiveplay_callback_fail((int) ($verified['code'] ?? 1001), (string) ($verified['message'] ?? 'invalid signature'));
    }

    $userIdRaw = trim((string) hiveplay_pick($body, ['user_id', 'userId'], ''));
    $code = trim((string) hiveplay_pick($body, ['code'], ''));
    $gameId = trim((string) hiveplay_pick($body, ['game_id', 'gameId'], ''));

    if ($userIdRaw === '' || $code === '') {
        hiveplay_callback_fail(1003, 'user_id and code required');
    }

    $conn = hiveplay_db();
    hiveplay_ensure_schema($conn);

    $userId = hiveplay_find_user_id($conn, $userIdRaw);
    if (!$userId) {
        hiveplay_callback_fail(1004, 'user not found');
    }

    $result = null;
    $lastMsg = 'invalid code';
    $lastCode = 1005;
    for ($attempt = 0; $attempt < 3; $attempt++) {
        try {
            $result = hiveplay_exchange_code_for_token($conn, $userId, $code, $gameId);
            if (!empty($result['ok'])) {
                break;
            }
            $lastCode = (int) ($result['code'] ?? 1005);
            $lastMsg = (string) ($result['message'] ?? 'invalid code');
            // Only retry transient DB failures.
            if ($lastCode !== 500 || $attempt >= 2) {
                break;
            }
            usleep(15000 * ($attempt + 1));
        } catch (Throwable $e) {
            $lastCode = 500;
            $lastMsg = 'Please try again later';
            hiveplay_log('get_sstoken_retry', [
                'error' => $e->getMessage(),
                'attempt' => $attempt + 1,
            ]);
            if ($attempt >= 2) {
                break;
            }
            usleep(15000 * ($attempt + 1));
        }
    }

    if (empty($result['ok'])) {
        hiveplay_callback_fail($lastCode, $lastMsg);
    }

    hiveplay_callback_ok([
        'ss_token' => (string) $result['ss_token'],
        'expire_date' => (int) $result['expire_date'],
    ]);
} catch (Throwable $e) {
    hiveplay_log('get_sstoken_unhandled', ['error' => $e->getMessage()]);
    hiveplay_callback_fail(500, 'Please try again later');
}
