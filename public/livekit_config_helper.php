<?php
/**
 * LiveKit credentials helper.
 * Secret NEVER goes to Flutter — only backend.
 *
 * Apps may share one LiveKit server IP — room prefixes MUST differ
 * (swanstar_room_*, sukoon_room_*, kingstar_room_*, drozly_room_*) or voice will bleed.
 * Identity stays plain userId so Flutter speaking indicators (yellow flicker) match seats.
 */
declare(strict_types=1);

if (!function_exists('livekit_app_code')) {
    /**
     * Brand prefix for LiveKit room isolation on a shared server.
     * Override with APP_CODE=swanstar|sukoon|kingstar|drozly when needed.
     */
    function livekit_app_code(): string
    {
        $app = strtolower(trim((string) (getenv('APP_CODE') ?: '')));
        if (in_array($app, ['swanstar', 'sukoon', 'kingstar', 'drozly'], true)) {
            return $app;
        }

        $dir = str_replace('\\', '/', __DIR__);
        $host = strtolower(preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')));
        if (
            stripos($dir, '/swanstar') !== false
            || stripos($dir, 'swanstar') !== false
            || stripos($host, 'swanstarvoice.online') !== false
            || stripos($host, 'swanstar') !== false
        ) {
            return 'swanstar';
        }
        if (
            stripos($dir, 'kingstar-voice') !== false
            || stripos($dir, 'kingstar_voice') !== false
            || stripos($dir, 'kingstar') !== false
        ) {
            return 'kingstar';
        }
        if (
            stripos($dir, 'drozly') !== false
            || stripos($dir, 'wave-digi') !== false
        ) {
            return 'drozly';
        }

        $host = strtolower(preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')));
        if ($host !== '') {
            if (stripos($host, 'kingstarvoice') !== false || stripos($host, 'kingstar') !== false) {
                return 'kingstar';
            }
            if (stripos($host, 'drozly') !== false) {
                return 'drozly';
            }
        }

        return 'swanstar';
    }
}

if (!function_exists('livekit_is_kingstar')) {
    function livekit_is_kingstar(): bool
    {
        return livekit_app_code() === 'kingstar';
    }
}

if (!function_exists('livekit_room_name')) {
    /** LiveKit room name — brand-prefixed so shared-server apps never collide. */
    function livekit_room_name($roomId): string
    {
        return livekit_app_code() . '_room_' . trim((string) $roomId);
    }
}

if (!function_exists('livekit_participant_identity')) {
    /**
     * LiveKit participant identity — plain user id (no brand prefix).
     * Flutter maps speaking / yellow avatar flicker by identity == user_id.
     * Cross-app isolation is handled by livekit_room_name() only.
     */
    function livekit_participant_identity($userId): string
    {
        return trim((string) $userId);
    }
}

if (!function_exists('livekit_merge_config_file')) {
    /**
     * @param array{url:string,api_key:string,api_secret:string} $creds
     * @return array{url:string,api_key:string,api_secret:string}
     */
    function livekit_merge_config_file(array $creds, string $path): array
    {
        if (!is_file($path)) {
            return $creds;
        }
        /** @var mixed $cfg */
        $cfg = include $path;
        if (!is_array($cfg)) {
            return $creds;
        }
        if (!empty($cfg['url'])) {
            $creds['url'] = trim((string) $cfg['url']);
        }
        if (!empty($cfg['api_key'])) {
            $creds['api_key'] = trim((string) $cfg['api_key']);
        }
        if (!empty($cfg['api_secret'])) {
            $creds['api_secret'] = trim((string) $cfg['api_secret']);
        }
        return $creds;
    }
}

if (!function_exists('livekit_load_credentials')) {
    /**
     * @return array{url:string,api_key:string,api_secret:string}
     */
    function livekit_load_credentials(): array
    {
        $url = 'wss://livekit.swanstarvoice.online';
        $apiKey = '';
        $apiSecret = '';

        $envUrl = getenv('LIVEKIT_URL');
        $envKey = getenv('LIVEKIT_API_KEY');
        $envSecret = getenv('LIVEKIT_API_SECRET');
        if (is_string($envUrl) && $envUrl !== '') {
            $url = $envUrl;
        }
        if (is_string($envKey) && $envKey !== '') {
            $apiKey = $envKey;
        }
        if (is_string($envSecret) && $envSecret !== '') {
            $apiSecret = $envSecret;
        }

        $creds = [
            'url' => $url,
            'api_key' => $apiKey,
            'api_secret' => $apiSecret,
        ];

        $creds = livekit_merge_config_file($creds, __DIR__ . '/livekit_local_config.php');

        $creds['url'] = rtrim((string) $creds['url'], '/');
        if ($creds['url'] !== '' && strpos($creds['url'], 'wss://') !== 0 && strpos($creds['url'], 'ws://') !== 0) {
            $creds['url'] = 'wss://' . $creds['url'];
        }

        return $creds;
    }
}

if (!function_exists('livekit_b64url')) {
    function livekit_b64url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}

if (!function_exists('livekit_clock_skew_leeway_seconds')) {
    /**
     * How far to backdate iat/nbf.
     * LiveKit rejects a token until its own clock reaches iat/nbf ("token used before issued").
     * A PHP clock about 12–15 minutes fast made voice silent for that long after every fresh login.
     * 30 minutes covers that gap; a synced clock still accepts the token immediately.
     */
    function livekit_clock_skew_leeway_seconds(): int
    {
        return 1800;
    }
}

if (!function_exists('livekit_generate_access_token')) {
    /**
     * Create LiveKit access token (JWT HS256) — audio room grants.
     *
     * @param array{url?:string,api_key:string,api_secret:string} $creds
     */
    function livekit_generate_access_token(
        array $creds,
        string $identity,
        string $roomName,
        string $displayName = '',
        int $ttlSeconds = 3600,
        bool $audioOnly = true,
        bool $canPublish = true
    ): string {
        $apiKey = trim((string) ($creds['api_key'] ?? ''));
        $apiSecret = trim((string) ($creds['api_secret'] ?? ''));
        if ($apiKey === '' || $apiSecret === '') {
            throw new RuntimeException('LiveKit API key/secret not configured on server.');
        }

        $now = time();
        $ttlSeconds = max(60, min(86400, $ttlSeconds));
        $issuedAt = $now - livekit_clock_skew_leeway_seconds();

        $videoGrant = [
            'roomJoin' => true,
            'room' => $roomName,
            'canPublish' => $canPublish,
            'canSubscribe' => true,
            'canPublishData' => $canPublish,
        ];

        $claims = [
            'iss' => $apiKey,
            'sub' => $identity,
            'iat' => $issuedAt,
            'nbf' => $issuedAt,
            'exp' => $now + $ttlSeconds,
            'video' => $videoGrant,
        ];
        if ($displayName !== '') {
            $claims['name'] = $displayName;
        }

        $header = ['alg' => 'HS256', 'typ' => 'JWT'];
        $segments = [
            livekit_b64url(json_encode($header, JSON_UNESCAPED_SLASHES)),
            livekit_b64url(json_encode($claims, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)),
        ];
        $signingInput = implode('.', $segments);
        $signature = hash_hmac('sha256', $signingInput, $apiSecret, true);
        $segments[] = livekit_b64url($signature);

        return implode('.', $segments);
    }
}

if (!function_exists('livekit_generate_room_admin_token')) {
    /**
     * Server-side token with roomAdmin for RoomService API (kick participant).
     *
     * @param array{url?:string,api_key:string,api_secret:string} $creds
     */
    function livekit_generate_room_admin_token(array $creds, string $roomName, int $ttlSeconds = 120): string
    {
        $apiKey = trim((string) ($creds['api_key'] ?? ''));
        $apiSecret = trim((string) ($creds['api_secret'] ?? ''));
        if ($apiKey === '' || $apiSecret === '') {
            throw new RuntimeException('LiveKit API key/secret not configured on server.');
        }

        $now = time();
        $ttlSeconds = max(30, min(600, $ttlSeconds));
        $issuedAt = $now - livekit_clock_skew_leeway_seconds();
        $claims = [
            'iss' => $apiKey,
            'sub' => 'server-moderation',
            'iat' => $issuedAt,
            'nbf' => $issuedAt,
            'exp' => $now + $ttlSeconds,
            'video' => [
                'roomAdmin' => true,
                'room' => $roomName,
            ],
        ];

        $header = ['alg' => 'HS256', 'typ' => 'JWT'];
        $segments = [
            livekit_b64url(json_encode($header, JSON_UNESCAPED_SLASHES)),
            livekit_b64url(json_encode($claims, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)),
        ];
        $signingInput = implode('.', $segments);
        $signature = hash_hmac('sha256', $signingInput, $apiSecret, true);
        $segments[] = livekit_b64url($signature);

        return implode('.', $segments);
    }
}

if (!function_exists('livekit_http_api_base')) {
    function livekit_http_api_base(array $creds): string
    {
        $url = trim((string) ($creds['url'] ?? ''));
        $url = preg_replace('#^wss?://#i', 'https://', $url);
        return rtrim($url, '/');
    }
}

if (!function_exists('livekit_remove_participant')) {
    /**
     * Disconnect a user from a LiveKit room (fail-open).
     */
    function livekit_remove_participant(array $creds, string $roomName, string $identity): bool
    {
        $roomName = trim($roomName);
        $identity = trim($identity);
        if ($roomName === '' || $identity === '' || trim((string) ($creds['api_secret'] ?? '')) === '') {
            return false;
        }

        try {
            $token = livekit_generate_room_admin_token($creds, $roomName);
        } catch (Throwable $e) {
            error_log('livekit_remove_participant token: ' . $e->getMessage());
            return false;
        }

        $base = livekit_http_api_base($creds);
        $endpoint = $base . '/twirp/livekit.RoomService/RemoveParticipant';
        $body = json_encode(['room' => $roomName, 'identity' => $identity], JSON_UNESCAPED_SLASHES);
        if ($body === false) {
            return false;
        }

        $ch = curl_init($endpoint);
        if ($ch === false) {
            return false;
        }
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $token,
            ],
            CURLOPT_POSTFIELDS => $body,
        ]);
        $response = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode >= 200 && $httpCode < 300) {
            return true;
        }
        if ($httpCode === 404) {
            return true;
        }
        error_log('livekit_remove_participant http=' . $httpCode . ' body=' . substr((string) $response, 0, 200));
        return false;
    }
}

if (!function_exists('livekit_build_client_token_data')) {
    /**
     * Payload Flutter expects from get_livekit_token / get_voice_token (LiveKit branch).
     *
     * @return array<string, mixed>
     */
    function livekit_build_client_token_data(
        string $userId,
        string $roomId,
        string $userName = '',
        string $role = 'speaker',
        int $expireTime = 3600
    ): array {
        $creds = livekit_load_credentials();
        if ($creds['api_secret'] === '') {
            throw new RuntimeException('LiveKit API secret not configured on server.');
        }
        if (!function_exists('voice_token_expire_seconds') && is_file(__DIR__ . '/room_voice_engine_helper.php')) {
            require_once __DIR__ . '/room_voice_engine_helper.php';
        }
        $expireTime = function_exists('voice_token_expire_seconds')
            ? voice_token_expire_seconds($expireTime)
            : ($expireTime < 21600 ? 21600 : min($expireTime, 86400));
        $canPublish = function_exists('voice_engine_role_can_publish')
            ? voice_engine_role_can_publish($role)
            : true;
        if ($userName === '') {
            $userName = 'User ' . $userId;
        }
        $identity = livekit_participant_identity($userId);
        $roomName = livekit_room_name($roomId);
        $token = livekit_generate_access_token(
            $creds,
            $identity,
            $roomName,
            $userName,
            $expireTime,
            true,
            $canPublish
        );

        return [
            'voice_engine' => 'livekit',
            'provider' => 'livekit',
            'url' => $creds['url'],
            'ws_url' => $creds['url'],
            'token' => $token,
            'identity' => $identity,
            'user_id' => $userId,
            'user_name' => $userName,
            'room_id' => $roomId,
            'room_name' => $roomName,
            'role' => $role,
            'can_publish' => $canPublish,
            'expires_in' => $expireTime,
            'audio_only' => true,
            'use_livekit' => true,
        ];
    }
}
