<?php
/**
 * Room YouTube session — websocket sync state.
 * Each client plays the same YouTube video locally (not mixed into LiveKit).
 */

function room_youtube_session_clamp_position($value): int
{
    if (!is_numeric($value)) {
        return 0;
    }
    return max(0, (int) $value);
}

/**
 * @param array<string, mixed> $input
 */
function room_youtube_session_new(int $roomId, int $ownerUserId, array $input): array
{
    $now = date('Y-m-d H:i:s');
    $videoId = trim((string) ($input['video_id'] ?? ''));
    $title = isset($input['title']) ? trim((string) $input['title']) : '';
    $isPlaying = array_key_exists('is_playing', $input)
        ? filter_var($input['is_playing'], FILTER_VALIDATE_BOOLEAN)
        : true;
    $positionMs = array_key_exists('position_ms', $input) ? $input['position_ms'] : 0;
    $durationMs = null;
    if (isset($input['duration_ms']) && is_numeric($input['duration_ms'])) {
        $durationMs = (int) $input['duration_ms'];
        if ($durationMs <= 0) {
            $durationMs = null;
        }
    }

    return [
        'room_id' => $roomId,
        'owner_user_id' => $ownerUserId,
        'video_id' => $videoId,
        'title' => $title,
        'is_playing' => $isPlaying,
        'position_ms' => room_youtube_session_clamp_position($positionMs),
        'duration_ms' => $durationMs,
        'started_at' => $now,
        'updated_at' => $now,
    ];
}

/**
 * Advance position while playing based on updated_at (for late joiners).
 *
 * @param array<string, mixed> $session
 */
function room_youtube_session_estimated_position(array $session): int
{
    $pos = room_youtube_session_clamp_position($session['position_ms'] ?? 0);
    if (empty($session['is_playing'])) {
        return $pos;
    }
    $updatedAt = $session['updated_at'] ?? $session['started_at'] ?? null;
    if (!is_string($updatedAt) || $updatedAt === '') {
        return $pos;
    }
    $ts = strtotime($updatedAt);
    if ($ts === false) {
        return $pos;
    }
    $elapsed = (int) ((microtime(true) - $ts) * 1000);
    if ($elapsed > 0) {
        $pos += $elapsed;
    }
    $duration = $session['duration_ms'] ?? null;
    if ($duration !== null && (int) $duration > 0) {
        $pos = min($pos, (int) $duration);
    }
    return max(0, $pos);
}

/**
 * Client-facing youtube_session object for join / room snapshot.
 *
 * @param array<string, mixed>|null $session
 * @return array{active:bool}|array<string, mixed>
 */
function room_youtube_session_client_state(?array $session, bool $active): array
{
    if (!$active || !is_array($session)) {
        return ['active' => false];
    }

    $durationMs = $session['duration_ms'] ?? null;
    return [
        'active' => true,
        'video_id' => (string) ($session['video_id'] ?? ''),
        'title' => (string) ($session['title'] ?? ''),
        'is_playing' => !empty($session['is_playing']),
        'position_ms' => room_youtube_session_estimated_position($session),
        'duration_ms' => ($durationMs !== null && (int) $durationMs > 0) ? (int) $durationMs : null,
        'owner_user_id' => (int) ($session['owner_user_id'] ?? 0),
    ];
}

/**
 * Broadcast / event payload for youtube_mode / youtube_mode:update.
 *
 * @param array<string, mixed>|null $session
 * @return array<string, mixed>
 */
function room_youtube_session_snapshot(
    int $roomId,
    ?array $session,
    bool $active,
    string $eventAction = 'youtube_mode'
): array {
    $eventAction = $eventAction !== '' ? $eventAction : 'youtube_mode';

    if (!$active || !is_array($session)) {
        $payload = [
            'action' => $eventAction,
            'event' => $eventAction,
            'room_id' => $roomId,
            'active' => false,
        ];
        $payload['data'] = [
            'room_id' => $roomId,
            'active' => false,
        ];
        return $payload;
    }

    $durationMs = $session['duration_ms'] ?? null;
    $core = [
        'room_id' => $roomId,
        'active' => true,
        'owner_user_id' => (int) ($session['owner_user_id'] ?? 0),
        'video_id' => (string) ($session['video_id'] ?? ''),
        'title' => (string) ($session['title'] ?? ''),
        'is_playing' => !empty($session['is_playing']),
        'position_ms' => room_youtube_session_clamp_position($session['position_ms'] ?? 0),
        'duration_ms' => ($durationMs !== null && (int) $durationMs > 0) ? (int) $durationMs : null,
    ];

    return array_merge($core, [
        'action' => $eventAction,
        'event' => $eventAction,
        'data' => $core,
    ]);
}

/**
 * @param array<string, mixed> $session
 */
function room_youtube_session_can_control(array $session, int $userRef, callable $isOwner): bool
{
    return $isOwner($session['owner_user_id'] ?? 0, $userRef);
}
