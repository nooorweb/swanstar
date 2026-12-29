<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

hiveplay_apply_cors();
hiveplay_require_post();

try {
    $body = hiveplay_read_json_body();
    $userIdRaw = trim((string) hiveplay_pick($body, ['user_id', 'userId'], ''));
    $gameId = trim((string) hiveplay_pick($body, ['game_id', 'gameId', 'third_party_id', 'thirdPartyId'], ''));
    $engameId = trim((string) hiveplay_pick($body, ['engame_id', 'engameId'], ''));
    $roomId = trim((string) hiveplay_pick($body, ['room_id', 'roomId'], ''));
    $mode = hiveplay_normalize_launch_mode((string) hiveplay_pick($body, ['mode'], ''), $roomId);

    if ($userIdRaw === '' || ($gameId === '' && $engameId === '')) {
        hiveplay_error('user_id and game_id or engame_id are required', 400);
    }

    $conn = hiveplay_db();
    hiveplay_ensure_schema($conn);

    if (!hiveplay_provider_enabled($conn)) {
        hiveplay_error('HivePlay games are currently disabled', 403);
    }

    if (!hiveplay_game_is_enabled($conn, $engameId, $gameId !== '' ? $gameId : null)) {
        hiveplay_error('This game is currently unavailable', 403);
    }

    $userId = hiveplay_find_user_id($conn, $userIdRaw);
    if (!$userId) {
        hiveplay_error('User not found', 404);
    }

    $game = hiveplay_find_game($conn, $engameId, $gameId);
    $catalogItem = $game ? hiveplay_catalog_item_from_row($game) : null;
    $baseUrl = $catalogItem ? hiveplay_base_url_for_mode($catalogItem, $mode) : '';

    // Enter hot path: DB only — never hit upstream or upsert catalog mid-enter.
    if ($catalogItem === null || $baseUrl === '') {
        try {
            $fromDb = hiveplay_games_from_db($conn);
            foreach ($fromDb as $item) {
                $eid = (string) ($item['engameId'] ?? '');
                $tid = (string) ($item['thirdPartyId'] ?? '');
                if (($engameId !== '' && $eid === $engameId) || ($gameId !== '' && ($tid === $gameId || $eid === $gameId))) {
                    $catalogItem = $item;
                    $baseUrl = hiveplay_base_url_for_mode($catalogItem, $mode);
                    break;
                }
            }
        } catch (Throwable $e) {
            hiveplay_log('session_catalog_db_failed', ['error' => $e->getMessage()]);
        }
    }

    if ($catalogItem === null || $baseUrl === '') {
        hiveplay_error('Game not found', 404);
    }

    // Orphan-stake recovery is CLI / cron only — running it on every session
    // enter caused multi-minute DB queries and HivePlay change_balance 499s.

    $session = hiveplay_mint_session_code(
        $conn,
        $userId,
        $gameId !== '' ? $gameId : (string) ($catalogItem['thirdPartyId'] ?? $catalogItem['engameId'] ?? ''),
        $roomId
    );
    $launchUrl = hiveplay_build_launch_url(
        $catalogItem,
        (string) $session['code'],
        (string) $userId,
        $roomId,
        $mode
    );

    if ($roomId !== '' && $mode === 'voice-room') {
        $ragHelper = dirname(__DIR__, 2) . '/public/room_active_game_helper.php';
        if (is_readable($ragHelper)) {
            require_once $ragHelper;
            try {
                rag_handle_provider_session(
                    $conn,
                    'hiveplay',
                    $gameId !== '' ? $gameId : (string) ($catalogItem['thirdPartyId'] ?? $catalogItem['engameId'] ?? ''),
                    $roomId,
                    (string) ($session['code'] ?? ''),
                    [
                        'game_name' => (string) ($catalogItem['name'] ?? ''),
                        'game_icon_url' => (string) ($catalogItem['iconUrl'] ?? ''),
                    ]
                );
            } catch (Throwable $e) {
                hiveplay_log('rag_game_start_skipped', ['error' => $e->getMessage()]);
            }
        }
    }

    hiveplay_json_response([
        'status' => 'success',
        'provider' => 'hiveplay',
        'launch_url' => $launchUrl,
        'data' => [
            'code' => (string) $session['code'],
            'launch_url' => $launchUrl,
            'launchUrl' => $launchUrl,
            'url' => $launchUrl,
            'expires_at' => (int) $session['expires_at'],
            'mode' => $mode,
        ],
    ]);
} catch (Throwable $e) {
    hiveplay_log('session_exception', ['error' => $e->getMessage()]);
    hiveplay_error('Please try again later', 500);
}
