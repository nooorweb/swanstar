<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

hiveplay_apply_cors();
hiveplay_require_post();

try {
    $body = hiveplay_read_json_body();

    $verified = hiveplay_verify_inbound_request($body);
    if (empty($verified['ok'])) {
        hiveplay_callback_fail((int) ($verified['code'] ?? 1001), (string) ($verified['message'] ?? 'invalid signature'));
    }

    $userIdRaw = trim((string) hiveplay_pick($body, ['user_id', 'userId'], ''));
    $ssToken = trim((string) hiveplay_pick($body, ['ss_token', 'ssToken'], ''));

    if ($userIdRaw === '' || $ssToken === '') {
        hiveplay_callback_fail(1003, 'user_id and ss_token required');
    }

    $conn = hiveplay_db();

    if (preg_match('/^[1-9][0-9]*$/', $userIdRaw)) {
        $userId = (int) $userIdRaw;
    } else {
        $userId = hiveplay_find_user_id($conn, $userIdRaw);
    }
    if (!$userId) {
        hiveplay_callback_fail(1004, 'user not found');
    }

    $gameId = trim((string) hiveplay_pick($body, ['game_id', 'gameId'], ''));
    $window = hiveplay_token_get_session_window($conn, $userId, $ssToken);
    if ($window === null) {
        if (!hiveplay_accept_ss_token_for_request($conn, $userId, $ssToken, $gameId)) {
            hiveplay_callback_fail(1005, 'invalid ss_token');
        }
        $window = ['client_balance' => null, 'wallet_base' => null];
    }

    $profile = hiveplay_get_user_profile($conn, $userId);
    if ($profile === null) {
        hiveplay_callback_fail(500, 'Please try again later');
    }

    $goldInt = (int) $profile['balance'];
    $clientSeed = $window['client_balance'];
    $walletBase = $window['wallet_base'];

    if ($goldInt <= hiveplay_int32_max()) {
        $clientBal = $goldInt;
    } elseif ($clientSeed !== null && $walletBase !== null) {
        $clientBal = hiveplay_client_balance_from_session($goldInt, $clientSeed, $walletBase);
    } else {
        $clientSeed = hiveplay_client_balance_from_real($goldInt);
        $walletBase = $goldInt;
        hiveplay_token_set_session_window($conn, $userId, $ssToken, $clientSeed, $walletBase);
        $clientBal = $clientSeed;
    }

    hiveplay_callback_ok([
        'user_id' => (string) $profile['user_id'],
        'user_name' => (string) $profile['user_name'],
        'user_avatar' => (string) $profile['user_avatar'],
        'balance' => $clientBal,
        'currency_balance' => $clientBal,
    ]);
} catch (Throwable $e) {
    hiveplay_log('get_user_info_unhandled', [
        'error' => $e->getMessage(),
    ]);
    hiveplay_callback_fail(500, 'Please try again later');
}
