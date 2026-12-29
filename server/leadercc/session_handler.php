<?php
declare(strict_types=1);

require_once __DIR__ . '/leadercc_common.php';

leadercc_apply_cors();
leadercc_require_post();

try {
    $conn = leadercc_db();
    leadercc_visibility_ensure_schema($conn);

    if (!leadercc_provider_enabled($conn)) {
        leadercc_app_error('LeaderCC are currently disabled', 403);
    }

    $body = leadercc_read_json_body();
    $userIdRaw = leadercc_str(leadercc_pick($body, ['user_id', 'userId', 'uid'], ''));
    $gameId = leadercc_str(leadercc_pick($body, ['game_id', 'gameId'], ''));
    $roomId = leadercc_str(leadercc_pick_allow_empty($body, ['room_id', 'roomId', 'roomid'], '0'));
    $mode = leadercc_str(leadercc_pick($body, ['mode', 'embed', 'model'], 'full-screen'));
    $lang = leadercc_str(leadercc_pick($body, ['lang', 'language'], 'en'));

    if ($userIdRaw === '' || $gameId === '') {
        leadercc_app_error('user_id and game_id are required', 400);
    }
    if ($roomId === '') {
        $roomId = '0';
    }
    if ($lang === '') {
        $lang = 'en';
    }
    $lang = leadercc_normalize_lang($lang);

    $userId = leadercc_find_user_id($conn, $userIdRaw);
    if (!$userId) {
        leadercc_app_error('User not found', 404);
    }

    // Always launch / mint with wallet_user_id (internal users.id), never display unique.
    $walletUserId = (string) $userId;

    if (!leadercc_game_is_enabled($conn, $gameId)) {
        leadercc_app_error('This game is currently unavailable', 403);
    }

    $game = leadercc_find_catalog_game($gameId, $conn);
    if ($game === null) {
        leadercc_app_error('Game not found', 404);
    }

    $baseUrl = leadercc_pick_game_base_url($game, $mode);
    if ($baseUrl === '') {
        leadercc_app_error('Launch URL unavailable for this mode', 500);
    }

    $issued = leadercc_issue_launch_token($walletUserId);
    $launchUrl = leadercc_build_launch_url(
        $baseUrl,
        $walletUserId,
        (string) $issued['token'],
        $lang,
        $roomId
    );

    leadercc_app_json([
        'status' => 'success',
        'provider' => 'leadercc',
        'data' => [
            'launch_url' => $launchUrl,
            'launchUrl' => $launchUrl,
            'game_id' => (string) $game['gameId'],
            'mode' => $mode,
            'uid' => $walletUserId,
            'wallet_user_id' => $walletUserId,
            'request_user_id' => $userIdRaw,
            'expires_in' => (int) ($issued['expires_in'] ?? 0),
            'expires_at' => (int) ($issued['expires_at'] ?? 0),
        ],
    ]);
} catch (Throwable $e) {
    leadercc_log('session_exception', ['error' => $e->getMessage()]);
    leadercc_app_error('Please try again later', 500);
}
