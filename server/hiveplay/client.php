<?php
declare(strict_types=1);

function hiveplay_catalog_cache_path(): string
{
    $dir = dirname(__DIR__, 2) . '/public/logs';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    return $dir . '/hiveplay_catalog_cache.json';
}

function hiveplay_write_catalog_cache(array $catalog): void
{
    @file_put_contents(hiveplay_catalog_cache_path(), json_encode([
        'saved_at' => time(),
        'catalog' => $catalog,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
}

function hiveplay_read_catalog_cache(int $maxAge = 300): ?array
{
    $path = hiveplay_catalog_cache_path();
    if (!is_readable($path)) {
        return null;
    }
    $raw = @file_get_contents($path);
    if ($raw === false || $raw === '') {
        return null;
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded) || empty($decoded['catalog']) || !is_array($decoded['catalog'])) {
        return null;
    }
    $age = time() - (int) ($decoded['saved_at'] ?? 0);
    if ($age < 0 || $age > $maxAge) {
        return null;
    }
    return $decoded['catalog'];
}

function hiveplay_normalize_catalog_games(array $rawGames): array
{
    $out = [];
    foreach ($rawGames as $game) {
        if (!is_array($game)) {
            continue;
        }
        $engameId = trim((string) ($game['gameId'] ?? $game['engameId'] ?? $game['engame_id'] ?? ''));
        $thirdPartyId = trim((string) ($game['thirdPartyId'] ?? $game['third_party_id'] ?? ''));
        $name = trim((string) ($game['gameName'] ?? $game['name'] ?? ''));
        $startUrl = trim((string) ($game['startUrl'] ?? $game['start_url'] ?? ''));
        if ($engameId === '' && $thirdPartyId === '') {
            continue;
        }
        $out[] = [
            'gameId' => $engameId !== '' ? $engameId : $thirdPartyId,
            'name' => $name !== '' ? $name : ('Game ' . $engameId),
            'iconUrl' => (string) ($game['gameIcon'] ?? $game['iconUrl'] ?? $game['icon'] ?? ''),
            'startUrl' => $startUrl,
            'engameId' => $engameId,
            'thirdPartyId' => $thirdPartyId,
            'screenWidth' => (string) ($game['screenWidth'] ?? ''),
            'screenHeight' => (string) ($game['screenHeight'] ?? ''),
            'safeHeight' => (string) ($game['safeHeight'] ?? ''),
            'screen' => (string) ($game['screen'] ?? ''),
            'version' => (string) ($game['version'] ?? ''),
            'verticalGameUrl' => (string) ($game['verticalGameUrl'] ?? ''),
            'enabled' => true,
            'view' => (string) ($game['view'] ?? $game['screen'] ?? 'full-screen'),
        ];
    }
    return $out;
}

function hiveplay_catalog_item_from_row(array $row): array
{
    $engameId = (string) ($row['engame_id'] ?? $row['engameId'] ?? $row['gameId'] ?? '');
    $thirdPartyId = (string) ($row['third_party_id'] ?? $row['thirdPartyId'] ?? '');
    return [
        'gameId' => $engameId !== '' ? $engameId : $thirdPartyId,
        'name' => (string) ($row['name'] ?? $row['gameName'] ?? ''),
        'iconUrl' => (string) ($row['icon'] ?? $row['iconUrl'] ?? $row['gameIcon'] ?? ''),
        'startUrl' => (string) ($row['start_url'] ?? $row['startUrl'] ?? ''),
        'verticalGameUrl' => (string) ($row['vertical_game_url'] ?? $row['verticalGameUrl'] ?? ''),
        'engameId' => $engameId,
        'thirdPartyId' => $thirdPartyId,
        'screenWidth' => (string) ($row['screen_width'] ?? $row['screenWidth'] ?? ''),
        'screenHeight' => (string) ($row['screen_height'] ?? $row['screenHeight'] ?? ''),
        'safeHeight' => (string) ($row['safe_height'] ?? $row['safeHeight'] ?? ''),
        'screen' => (string) ($row['screen'] ?? ''),
        'version' => (string) ($row['version'] ?? ''),
        'enabled' => array_key_exists('enabled', $row)
            ? ((int) $row['enabled'] === 1 || $row['enabled'] === true)
            : true,
        'view' => (string) ($row['screen'] ?? $row['view'] ?? 'full-screen'),
    ];
}

function hiveplay_games_from_db(mysqli $conn): array
{
    $rows = hiveplay_list_managed_games($conn);
    $out = [];
    foreach ($rows as $row) {
        $out[] = hiveplay_catalog_item_from_row($row);
    }
    return $out;
}

function hiveplay_apply_visibility(mysqli $conn, array $games, bool $includeDisabled = false): array
{
    if (!hiveplay_provider_enabled($conn)) {
        return [];
    }

    hiveplay_upsert_games($conn, $games);
    $flags = [];
    foreach (hiveplay_list_managed_games($conn) as $row) {
        $flags[(string) $row['engame_id']] = ((int) $row['enabled'] === 1);
        $tp = trim((string) ($row['third_party_id'] ?? ''));
        if ($tp !== '') {
            $flags[$tp] = ((int) $row['enabled'] === 1);
        }
    }

    $out = [];
    foreach ($games as $game) {
        if (!is_array($game)) {
            continue;
        }
        $engameId = (string) ($game['engameId'] ?? $game['gameId'] ?? '');
        $thirdPartyId = (string) ($game['thirdPartyId'] ?? '');
        $enabled = true;
        if ($engameId !== '' && array_key_exists($engameId, $flags)) {
            $enabled = $flags[$engameId];
        } elseif ($thirdPartyId !== '' && array_key_exists($thirdPartyId, $flags)) {
            $enabled = $flags[$thirdPartyId];
        }
        $game['enabled'] = $enabled;
        if ($includeDisabled || $enabled) {
            $out[] = $game;
        }
    }
    return $out;
}

function hiveplay_fetch_upstream_catalog(): array
{
    $cfg = hiveplay_config();
    $appId = (string) ($cfg['app_id'] ?? '');
    $appKey = (string) ($cfg['app_key'] ?? '');
    $env = (string) ($cfg['env'] ?? 'prod');
    $base = rtrim((string) ($cfg['api_base'] ?? 'https://api2023.duolepoker.com'), '/');

    if ($appId === '' || $appKey === '') {
        return ['ok' => false, 'error' => 'HivePlay credentials missing', 'http_code' => 500];
    }

    $timestamp = (string) (int) round(microtime(true) * 1000);
    $nonce = $timestamp . substr(hiveplay_random_token(4), 0, 3);
    $signature = hiveplay_catalog_signature($appId, $appKey, $nonce, $timestamp);
    $payload = [
        'appId' => $appId,
        'timestamp' => $timestamp,
        'nonce' => $nonce,
        'signature' => $signature,
        'env' => $env,
    ];
    $body = json_encode($payload, JSON_UNESCAPED_SLASHES);
    $url = $base . '/v1/h5-game/third/game_info';

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Accept: application/json',
        ],
        CURLOPT_RETURNTRANSFER => true,
        // A stale file/DB catalog is available below. Fail over promptly so a
        // provider outage cannot hold an app request open for 30 seconds.
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT => 8,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_USERAGENT => 'NewApp-HivePlay/1.0',
    ]);
    $responseBody = curl_exec($ch);
    $curlError = curl_error($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    hiveplay_log('catalog_request', [
        'http_code' => $httpCode,
        'curl_error' => $curlError !== '' ? $curlError : null,
        'env' => $env,
    ]);

    if ($responseBody === false) {
        return ['ok' => false, 'error' => 'HivePlay catalog request failed', 'http_code' => 502];
    }

    $decoded = json_decode((string) $responseBody, true);
    if (!is_array($decoded)) {
        return ['ok' => false, 'error' => 'Invalid HivePlay catalog response', 'http_code' => 502];
    }

    $code = (string) ($decoded['code'] ?? $httpCode);
    if ($code !== '200' && (int) $code !== 200) {
        return [
            'ok' => false,
            'error' => (string) ($decoded['msg'] ?? $decoded['message'] ?? 'HivePlay catalog error'),
            'http_code' => $httpCode > 0 ? $httpCode : 502,
            'data' => $decoded,
        ];
    }

    $rawGames = $decoded['data'] ?? [];
    if (!is_array($rawGames)) {
        $rawGames = [];
    }

    return ['ok' => true, 'games' => hiveplay_normalize_catalog_games($rawGames), 'http_code' => $httpCode];
}

function hiveplay_fetch_catalog(mysqli $conn, bool $forceLive = false): array
{
    if (!$forceLive) {
        // Game metadata changes infrequently; a one-hour cache avoids periodic
        // provider latency spikes and catalog-refresh stampedes in the app.
        $cached = hiveplay_read_catalog_cache(3600);
        if (is_array($cached)) {
            return hiveplay_apply_visibility($conn, $cached);
        }
    }

    $result = hiveplay_fetch_upstream_catalog();
    // An HTTP 200 with data:[] is a real provider response today. Caching it
    // hides the games already stored in hiveplay_games, so the phone list stays empty.
    if (!empty($result['ok']) && isset($result['games']) && is_array($result['games']) && $result['games'] !== []) {
        hiveplay_write_catalog_cache($result['games']);
        return hiveplay_apply_visibility($conn, $result['games']);
    }

    $stale = hiveplay_read_catalog_cache(86400);
    if (is_array($stale)) {
        hiveplay_log('catalog_stale_fallback', ['error' => $result['error'] ?? 'upstream empty']);
        return hiveplay_apply_visibility($conn, $stale);
    }

    $fromDb = hiveplay_games_from_db($conn);
    if ($fromDb !== []) {
        hiveplay_log('catalog_db_fallback', [
            'count' => count($fromDb),
            'error' => (string) ($result['error'] ?? 'upstream empty'),
        ]);
        hiveplay_write_catalog_cache($fromDb);
        return hiveplay_apply_visibility($conn, $fromDb);
    }

    throw new RuntimeException((string) ($result['error'] ?? 'HivePlay catalog unavailable'));
}

function hiveplay_normalize_launch_mode(string $mode, string $roomId = ''): string
{
    $mode = strtolower(trim(str_replace('_', '-', $mode)));
    if (in_array($mode, ['voice-room', 'voiceroom', 'voice', 'half-screen', 'half'], true)) {
        return 'voice-room';
    }
    if ($roomId !== '' && in_array($mode, ['', 'real', 'production'], true)) {
        return 'voice-room';
    }
    return 'full-screen';
}

function hiveplay_base_url_for_mode(array $game, string $mode): string
{
    $full = trim((string) ($game['startUrl'] ?? $game['start_url'] ?? ''));
    $vert = trim((string) ($game['verticalGameUrl'] ?? $game['vertical_game_url'] ?? ''));
    if ($mode === 'voice-room') {
        if ($vert !== '') {
            return $vert;
        }
        return $full;
    }
    if ($full !== '') {
        return $full;
    }
    return $vert;
}

function hiveplay_build_launch_url(array $game, string $code, string $userId, string $roomId = '', string $mode = 'full-screen'): string
{
    $mode = hiveplay_normalize_launch_mode($mode, $roomId);
    $baseUrl = hiveplay_base_url_for_mode($game, $mode);
    if ($baseUrl === '') {
        throw new RuntimeException('Game startUrl missing');
    }

    $cfg = hiveplay_config();
    $engameId = (string) ($game['engameId'] ?? $game['engame_id'] ?? $game['gameId'] ?? '');
    $thirdPartyId = (string) ($game['thirdPartyId'] ?? $game['third_party_id'] ?? '');
    $gameid = $thirdPartyId !== '' ? $thirdPartyId : $engameId;
    $language = (int) ($cfg['language'] ?? 2);
    // The game client forwards a non-empty exparams into the gate logon and then
    // waits for a live-room result. Full-screen launches have no room, so an
    // empty object keeps that logon waiting and the loader capped at 95%.
    $exparams = '';
    if ($roomId !== '') {
        $encoded = json_encode([
            'room_id' => $roomId,
            'mode' => $mode,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $exparams = $encoded === false ? '' : $encoded;
    }

    $query = [
        'gameid' => $gameid,
        'engameid' => $engameId !== '' ? $engameId : $gameid,
        'code' => $code,
        'uid' => $userId,
        'bizAppId' => (string) ($cfg['app_id'] ?? ''),
        'language' => (string) $language,
        'exparams' => $exparams,
    ];

    $sep = (strpos($baseUrl, '?') === false) ? '?' : '&';
    return $baseUrl . $sep . http_build_query($query);
}
