<?php
declare(strict_types=1);

require_once __DIR__ . '/wavegames_common.php';

wavegames_apply_cors();
wavegames_require_post();

try {
    $body = wavegames_read_json_body();
    $userIdRaw = trim((string) wavegames_pick($body, ['user_id', 'userId'], ''));
    $gameId = trim((string) wavegames_pick($body, ['game_id', 'gameId'], ''));
    $slug = trim((string) wavegames_pick($body, ['slug'], ''));
    $embed = strtolower(trim((string) wavegames_pick($body, ['embed'], 'half')));
    $urlTemplate = trim((string) wavegames_pick($body, ['url_template', 'urlTemplate'], ''));

    if ($userIdRaw === '' || ($gameId === '' && $slug === '')) {
        wavegames_error('user_id and game_id or slug are required', 400);
    }

    if (!in_array($embed, ['half', 'full'], true)) {
        $embed = 'half';
    }

    $conn = wavegames_db();
    wavegames_visibility_ensure_schema($conn);

    if (!wavegames_provider_enabled($conn)) {
        wavegames_error('WaveGames are currently disabled', 403);
    }

    $userId = wavegames_find_user_id($conn, $userIdRaw);
    if (!$userId) {
        wavegames_error('User not found', 404);
    }

    if (!wavegames_game_is_enabled($conn, $gameId, $slug)) {
        wavegames_error('This game is currently unavailable', 403);
    }

    // Lookup includes disabled so we can distinguish missing vs toggled off.
    $game = null;
    // Launch is a hot path: use the cached catalog and read visibility only.
    // Re-syncing every catalog row on each open caused avoidable DB writes.
    foreach (wavegames_fetch_catalog($conn, true, false) as $item) {
        $gid = (string) ($item['gameId'] ?? '');
        $gslug = (string) ($item['slug'] ?? '');
        if (($gameId !== '' && $gid === $gameId) || ($slug !== '' && $gslug === $slug)) {
            $game = $item;
            break;
        }
    }
    if ($game === null) {
        wavegames_error('Game not found', 404);
    }
    if (empty($game['enabled'])) {
        wavegames_error('This game is currently unavailable', 403);
    }

    if ($embed === 'half' && empty($game['supportsHalf'])) {
        $embed = 'full';
    }

    if ($urlTemplate === '' || strpos($urlTemplate, '{token}') === false) {
        $urlTemplate = $embed === 'half'
            ? (string) ($game['urlTemplateHalf'] ?? '')
            : (string) ($game['urlTemplateFull'] ?? '');
    }
    if ($urlTemplate === '' || strpos($urlTemplate, '{token}') === false) {
        wavegames_error('Launch URL template unavailable', 500);
    }

    $minted = wavegames_mint_jwt((string) $userId);
    $launchUrl = wavegames_fill_launch_url($urlTemplate, (string) $minted['token'], $embed);

    wavegames_json_response([
        'status' => 'success',
        'provider' => 'wavegames',
        'data' => [
            'launch_url' => $launchUrl,
            'launchUrl' => $launchUrl,
            'expires_in' => (int) $minted['expires_in'],
            'expires_at' => (int) $minted['expires_at'],
        ],
    ]);
} catch (Throwable $e) {
    wavegames_log('session_exception', ['error' => $e->getMessage()]);
    wavegames_error('Please try again later', 500);
}
