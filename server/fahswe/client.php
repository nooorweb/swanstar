<?php
declare(strict_types=1);

/**
 * @return array{ok:bool,http_code:int,data?:array,error?:string,raw?:string}
 */
function fahswe_api_request_result(string $method, string $apiPath, array $payload = []): array
{
    $cfg = fahswe_config();
    $body = $payload === [] ? '{}' : json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($body === false) {
        return ['ok' => false, 'http_code' => 500, 'error' => 'Failed to encode request body'];
    }

    $url = rtrim((string) $cfg['api_base'], '/') . $apiPath;
    $maxAttempts = 3;
    $responseBody = false;
    $curlError = '';
    $httpCode = 0;

    for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
        $signed = fahswe_build_signature($method, $apiPath, $body);
        $headers = [
            'Content-Type: application/json',
            'Accept: application/json',
            'X-Fah-App-Id: ' . $signed['headers']['X-Fah-App-Id'],
            'X-Fah-Timestamp: ' . $signed['headers']['X-Fah-Timestamp'],
            'X-Fah-Nonce: ' . $signed['headers']['X-Fah-Nonce'],
            'X-Fah-Signature: ' . $signed['headers']['X-Fah-Signature'],
        ];

        $ch = curl_init($url);
        $opts = [
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            CURLOPT_USERAGENT => 'SukoonStar-Fahswe/1.0',
        ];
        if (defined('CURLOPT_RESOLVE') && strpos($url, 'game-api.fahswe.com') !== false) {
            $opts[CURLOPT_RESOLVE] = ['game-api.fahswe.com:443:139.59.111.52'];
        }
        curl_setopt_array($ch, $opts);

        $responseBody = curl_exec($ch);
        $curlError = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErrno = (int) curl_errno($ch);
        curl_close($ch);

        fahswe_log('api_request', [
            'method' => $method,
            'path' => $apiPath,
            'attempt' => $attempt,
            'http_code' => $httpCode,
            'curl_errno' => $curlErrno ?: null,
            'curl_error' => $curlError !== '' ? $curlError : null,
        ]);

        if ($responseBody !== false && $httpCode > 0 && $httpCode < 500) {
            break;
        }

        $retryable = in_array($curlErrno, [
            CURLE_COULDNT_CONNECT,
            CURLE_OPERATION_TIMEDOUT,
            CURLE_COULDNT_RESOLVE_HOST,
            CURLE_RECV_ERROR,
            CURLE_SEND_ERROR,
            CURLE_GOT_NOTHING,
        ], true) || $httpCode >= 500 || $responseBody === false;
        if (!$retryable || $attempt >= $maxAttempts) {
            break;
        }
        usleep(300000 * $attempt);
    }

    if ($responseBody === false) {
        $detail = $curlError !== '' ? $curlError : 'unknown curl error';
        return [
            'ok' => false,
            'http_code' => 502,
            'error' => 'Fahswe API request failed — ' . $detail . '. Check server outbound to game-api.fahswe.com:443',
        ];
    }

    $decoded = json_decode($responseBody, true);
    if (!is_array($decoded)) {
        return [
            'ok' => false,
            'http_code' => 502,
            'error' => 'Invalid Fahswe API response',
            'raw' => substr((string) $responseBody, 0, 500),
        ];
    }

    if ($httpCode >= 400) {
        return [
            'ok' => false,
            'http_code' => $httpCode,
            'error' => (string) ($decoded['message'] ?? $decoded['error'] ?? 'Fahswe API error'),
            'data' => $decoded,
        ];
    }

    return ['ok' => true, 'http_code' => $httpCode, 'data' => $decoded];
}

function fahswe_api_request(string $method, string $apiPath, array $payload = []): array
{
    $result = fahswe_api_request_result($method, $apiPath, $payload);
    if (!empty($result['ok']) && isset($result['data']) && is_array($result['data'])) {
        return $result['data'];
    }

    $httpCode = (int) ($result['http_code'] ?? 502);
    $message = (string) ($result['error'] ?? 'Fahswe API error');

    if ($httpCode >= 400 && isset($result['data']) && is_array($result['data'])) {
        $code = fahswe_stable_error_code($result['data'], (string) ($result['data']['code'] ?? ''));
        if ($code === 'BALANCE_UNAVAILABLE') {
            $httpCode = 503;
        } elseif ($httpCode < 400) {
            $httpCode = 502;
        }
        fahswe_json_response([
            'status' => 'error',
            'message' => $message,
            'code' => $code !== '' ? $code : ($result['data']['code'] ?? $httpCode),
            'http' => $httpCode,
            'fahswe' => $result['data'],
        ], $httpCode);
    }

    $httpCode = $httpCode >= 400 ? $httpCode : 502;
    fahswe_error($message, $httpCode, [
        'code' => fahswe_stable_error_code($result['data'] ?? $message, ''),
        'detail' => $message,
        'upstream' => 'game-api.fahswe.com:443',
        'raw' => $result['raw'] ?? null,
    ]);
}

function fahswe_catalog_cache_path(): string
{
    $dir = dirname(__DIR__, 2) . '/public/logs';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    return $dir . '/fahswe_catalog_cache.json';
}

function fahswe_catalog_cache_ttl(): int
{
    return 300; // 5 minutes
}

function fahswe_read_catalog_cache(): ?array
{
    $path = fahswe_catalog_cache_path();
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
    if ($age < 0 || $age > fahswe_catalog_cache_ttl()) {
        return null;
    }
    return $decoded['catalog'];
}

function fahswe_write_catalog_cache(array $catalog): void
{
    $path = fahswe_catalog_cache_path();
    @file_put_contents($path, json_encode([
        'saved_at' => time(),
        'catalog' => $catalog,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
}

function fahswe_read_catalog_cache_stale(): ?array
{
    $path = fahswe_catalog_cache_path();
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
    // Accept up to 24h stale as last-resort fallback
    $age = time() - (int) ($decoded['saved_at'] ?? 0);
    if ($age < 0 || $age > 86400) {
        return null;
    }
    return $decoded['catalog'];
}

function fahswe_fetch_catalog(): array
{
    $channel = (string) fahswe_config()['channel'];
    $payload = $channel !== '' ? ['channel' => $channel] : [];

    $cached = fahswe_read_catalog_cache();
    if ($cached !== null) {
        return $cached;
    }

    $result = fahswe_api_request_result('POST', '/v1/games', $payload);
    if (!empty($result['ok']) && isset($result['data']) && is_array($result['data'])) {
        fahswe_write_catalog_cache($result['data']);
        return $result['data'];
    }

    // Only reuse stale cache when it still has games — empty stale cache
    // (e.g. after Fahswe emptied assign list, then API went 404) would hide outages.
    $stale = fahswe_read_catalog_cache_stale();
    $staleGames = (is_array($stale) && isset($stale['games']) && is_array($stale['games']))
        ? $stale['games']
        : [];
    if ($stale !== null && $staleGames !== []) {
        fahswe_log('catalog_stale_fallback', [
            'error' => $result['error'] ?? 'upstream failed',
            'stale_games' => count($staleGames),
        ]);
        return $stale;
    }

    $http = (int) ($result['http_code'] ?? 502);
    if ($http > 0 && $http < 400) {
        $http = 502;
    }
    fahswe_error(
        'Fahswe game API unavailable — catalog/session endpoints returning errors from game-api.fahswe.com',
        $http >= 400 ? $http : 502,
        [
            'code' => 'FAHSWE_UPSTREAM_DOWN',
            'detail' => $result['error'] ?? null,
            'upstream' => 'game-api.fahswe.com:443',
            'upstream_http' => $result['http_code'] ?? null,
        ]
    );
}

function fahswe_create_session(string $externalUserId, string $gameSlug, string $mode, string $roomId): array
{
    return fahswe_api_request('POST', '/v1/sessions', [
        'externalUserId' => $externalUserId,
        'gameSlug' => $gameSlug,
        'mode' => $mode,
        'roomId' => $roomId,
        'channel' => (string) fahswe_config()['channel'],
    ]);
}
