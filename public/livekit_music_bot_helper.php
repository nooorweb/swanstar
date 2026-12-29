<?php
/**
 * Talks to the local LiveKit music bot. The bot joins as music-bot-{roomId}
 * and publishes a track named "music", separate from the DJ microphone.
 */

require_once __DIR__ . '/livekit_config_helper.php';
require_once __DIR__ . '/websocket_push_helper.php';

if (!function_exists('livekit_music_bot_identity')) {
    function livekit_music_bot_identity(int $roomId): string
    {
        return 'music-bot-' . $roomId;
    }
}

if (!function_exists('livekit_music_bot_wants')) {
    function livekit_music_bot_wants(array $data): bool
    {
        $mode = strtolower(trim((string) ($data['delivery'] ?? $data['playback_mode'] ?? '')));
        return $mode === 'livekit_bot';
    }
}

if (!function_exists('livekit_music_bot_base_url')) {
    function livekit_music_bot_base_url(): string
    {
        $url = trim((string) (getenv('MUSIC_BOT_URL') ?: ''));
        if ($url === '') {
            $url = 'http://127.0.0.1:58110';
        }
        return rtrim($url, '/');
    }
}

if (!function_exists('livekit_music_bot_call')) {
    /**
     * @param array<string, mixed> $body
     * @return array<string, mixed>
     */
    function livekit_music_bot_call(string $path, array $body = [], int $timeoutSeconds = 8): array
    {
        $url = livekit_music_bot_base_url() . $path;
        $payload = json_encode($body, JSON_UNESCAPED_SLASHES);
        if ($payload === false) {
            return ['ok' => false, 'publishing' => false, 'error' => 'encode failed'];
        }
        $ch = curl_init($url);
        if ($ch === false) {
            return ['ok' => false, 'publishing' => false, 'error' => 'curl unavailable'];
        }
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'X-Music-Bot-Token: ' . ws_internal_token(),
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT => $timeoutSeconds,
        ]);
        $raw = curl_exec($ch);
        $errno = curl_errno($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($raw === false || $errno !== 0) {
            return ['ok' => false, 'publishing' => false, 'error' => 'music bot unreachable'];
        }
        $decoded = json_decode((string) $raw, true);
        if (!is_array($decoded)) {
            return ['ok' => false, 'publishing' => false, 'error' => 'music bot returned an invalid response'];
        }
        if ($code >= 400 && empty($decoded['error'])) {
            $decoded['ok'] = false;
            $decoded['publishing'] = false;
            $decoded['error'] = 'music bot failed';
        }
        return $decoded;
    }
}

if (!function_exists('livekit_music_bot_status')) {
    function livekit_music_bot_status(int $roomId): array
    {
        $url = livekit_music_bot_base_url() . '/v1/status?room_id=' . $roomId;
        $ch = curl_init($url);
        if ($ch === false) {
            return ['ok' => false, 'publishing' => false, 'error' => 'curl unavailable'];
        }
        curl_setopt_array($ch, [
            CURLOPT_HTTPHEADER => ['X-Music-Bot-Token: ' . ws_internal_token()],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT_MS => 200,
            CURLOPT_TIMEOUT_MS => 300,
        ]);
        $raw = curl_exec($ch);
        $errno = curl_errno($ch);
        curl_close($ch);
        if ($raw === false || $errno !== 0) {
            return ['ok' => false, 'publishing' => false, 'error' => 'music bot unreachable'];
        }
        $decoded = json_decode((string) $raw, true);
        return is_array($decoded) ? $decoded : ['ok' => false, 'publishing' => false, 'error' => 'invalid status'];
    }
}

if (!function_exists('livekit_music_bot_token_body')) {
    /**
     * @param array<string, mixed> $session
     * @return array<string, mixed>
     */
    function livekit_music_bot_token_body(int $roomId, array $session): array
    {
        $creds = livekit_load_credentials();
        $identity = livekit_music_bot_identity($roomId);
        $token = livekit_generate_access_token(
            $creds,
            $identity,
            livekit_room_name($roomId),
            'Room music',
            21600,
            true,
            true
        );
        return [
            'room_id' => $roomId,
            'livekit_url' => (string) $creds['url'],
            'token' => $token,
            'audio_url' => (string) ($session['audio_url'] ?? ''),
            'position_ms' => (int) ($session['position_ms'] ?? 0),
            'volume' => (int) ($session['volume'] ?? 80),
            'is_playing' => !empty($session['is_playing']),
            'duration_ms' => (int) ($session['duration_ms'] ?? 0),
            'force_restart' => !empty($session['force_restart']),
        ];
    }
}

if (!function_exists('livekit_music_bot_apply_result')) {
    /**
     * bot_active is true only when the bot reports it is publishing.
     *
     * @param array<string, mixed> $session
     * @param array<string, mixed> $result
     * @return array<string, mixed>
     */
    function livekit_music_bot_apply_result(array $session, array $result): array
    {
        $publishing = !empty($result['publishing']);
        $session['delivery'] = $publishing ? 'livekit_bot' : 'client_sync';
        $session['playback_mode'] = $session['delivery'];
        $session['bot_active'] = $publishing;
        $session['bot_identity'] = $publishing
            ? (string) ($result['identity'] ?? livekit_music_bot_identity((int) ($session['room_id'] ?? 0)))
            : '';
        if (!$publishing) {
            $session['bot_error'] = (string) ($result['error'] ?? 'music bot is not publishing');
        } else {
            unset($session['bot_error']);
            if (isset($result['position_ms']) && is_numeric($result['position_ms'])) {
                $session['position_ms'] = max(0, (int) $result['position_ms']);
            }
            $session['updated_at'] = date('Y-m-d H:i:s');
        }
        return $session;
    }
}

if (!function_exists('livekit_music_bot_start')) {
    /**
     * @param array<string, mixed> $session
     * @return array<string, mixed>
     */
    function livekit_music_bot_start(array $session): array
    {
        $roomId = (int) ($session['room_id'] ?? 0);
        if ($roomId <= 0) {
            return livekit_music_bot_apply_result($session, ['publishing' => false, 'error' => 'room_id required']);
        }
        try {
            $body = livekit_music_bot_token_body($roomId, $session);
        } catch (Throwable $e) {
            return livekit_music_bot_apply_result($session, ['publishing' => false, 'error' => 'livekit token failed']);
        }
        $result = livekit_music_bot_call('/v1/start', $body, 20);
        return livekit_music_bot_apply_result($session, $result);
    }
}

if (!function_exists('livekit_music_bot_control')) {
    /**
     * @param array<string, mixed> $session
     * @return array<string, mixed>
     */
    function livekit_music_bot_control(array $session, bool $restartAudio = false, bool $seek = false): array
    {
        $roomId = (int) ($session['room_id'] ?? 0);
        $body = [
            'room_id' => $roomId,
            'is_playing' => !empty($session['is_playing']),
            'volume' => (int) ($session['volume'] ?? 80),
            'duration_ms' => (int) ($session['duration_ms'] ?? 0),
        ];
        if ($seek) {
            $body['position_ms'] = (int) ($session['position_ms'] ?? 0);
            $body['seek'] = true;
        }
        if ($restartAudio) {
            $body['audio_url'] = (string) ($session['audio_url'] ?? '');
        }
        $result = livekit_music_bot_call('/v1/update', $body, 4);
        if (empty($result['publishing'])) {
            return livekit_music_bot_apply_result($session, $result);
        }
        $session['bot_active'] = true;
        $session['delivery'] = 'livekit_bot';
        $session['playback_mode'] = 'livekit_bot';
        $session['bot_identity'] = (string) ($result['identity'] ?? livekit_music_bot_identity($roomId));
        return $session;
    }
}

if (!function_exists('livekit_music_bot_stop')) {
    function livekit_music_bot_stop(int $roomId): void
    {
        if ($roomId <= 0) {
            return;
        }
        livekit_music_bot_call('/v1/stop', ['room_id' => $roomId], 3);
    }
}
