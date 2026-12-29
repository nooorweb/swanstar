<?php
/**
 * Room DJ music session — websocket sync state.
 * Audio is streamed by clients from a public HTTPS URL (not mixed into LiveKit).
 */

require_once __DIR__ . '/room_moderation_helpers.php';

function room_music_session_default_volume(): int
{
    return 100;
}

function room_music_session_clamp_volume($value): int
{
    if (!is_numeric($value)) {
        return room_music_session_default_volume();
    }
    return max(0, min(100, (int) $value));
}

function room_music_session_clamp_position($value): int
{
    if (!is_numeric($value)) {
        return 0;
    }
    return max(0, (int) $value);
}

function room_music_session_max_bytes(): int
{
    return 20 * 1024 * 1024;
}

/**
 * @return list<string>
 */
function room_music_session_allowed_extensions(): array
{
    return ['mp3', 'm4a', 'aac', 'wav', 'ogg'];
}

/**
 * @return array<string, string> mime => ext
 */
function room_music_session_allowed_mimes(): array
{
    return [
        'audio/mpeg' => 'mp3',
        'audio/mp3' => 'mp3',
        'audio/x-mpeg' => 'mp3',
        'audio/mp4' => 'm4a',
        'audio/x-m4a' => 'm4a',
        'audio/m4a' => 'm4a',
        'audio/aac' => 'aac',
        'audio/x-aac' => 'aac',
        'audio/wav' => 'wav',
        'audio/x-wav' => 'wav',
        'audio/wave' => 'wav',
        'audio/ogg' => 'ogg',
        'application/ogg' => 'ogg',
        'audio/vorbis' => 'ogg',
    ];
}

function room_music_session_public_base_url(): string
{
    if (function_exists('room_chat_public_base_url')) {
        return room_chat_public_base_url();
    }
    $base = getenv('APP_BASE_URL');
    if ($base === false || trim((string) $base) === '') {
        $base = 'https://swanstarvoice.online/';
    }
    return rtrim((string) $base, '/') . '/';
}

function room_music_session_public_url(?string $path): string
{
    $path = trim((string) $path);
    if ($path === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $path)) {
        if (stripos($path, 'http://') === 0) {
            $path = 'https://' . substr($path, 7);
        }
        return $path;
    }
    return room_music_session_public_base_url() . ltrim($path, '/');
}

/**
 * @return array{ok:bool,message?:string,audio_url?:string,relative_path?:string}
 */
function room_music_session_store_upload(array $file, int $roomId): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'message' => 'Audio upload failed'];
    }
    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0 || $size > room_music_session_max_bytes()) {
        return ['ok' => false, 'message' => 'Audio too large. Maximum size is 20MB'];
    }

    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['ok' => false, 'message' => 'Invalid upload'];
    }

    $origExt = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    $allowedExt = room_music_session_allowed_extensions();
    if ($origExt !== '' && !in_array($origExt, $allowedExt, true)) {
        return ['ok' => false, 'message' => 'Invalid audio type. Allowed: mp3, m4a, aac, wav, ogg'];
    }

    $mimeMap = room_music_session_allowed_mimes();
    $mime = '';
    if (class_exists('finfo')) {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($tmp);
    }
    if ($mime === '' || $mime === 'application/octet-stream') {
        $ext = $origExt !== '' ? $origExt : 'mp3';
    } elseif (!isset($mimeMap[$mime])) {
        // Some hosts report m4a/aac oddly; fall back to extension if allowed.
        if ($origExt === '' || !in_array($origExt, $allowedExt, true)) {
            return ['ok' => false, 'message' => 'Invalid audio type. Allowed: mp3, m4a, aac, wav, ogg'];
        }
        $ext = $origExt;
    } else {
        $ext = $mimeMap[$mime];
        if ($origExt !== '' && in_array($origExt, $allowedExt, true)) {
            $ext = $origExt;
        }
    }

    $roomId = max(0, $roomId);
    $baseRel = 'uploads/room_music';
    $baseAbs = __DIR__ . '/' . $baseRel;
    if (!is_dir($baseAbs)) {
        if (!@mkdir($baseAbs, 0775, true) && !is_dir($baseAbs)) {
            return ['ok' => false, 'message' => 'Failed to create upload directory'];
        }
        @chmod($baseAbs, 0775);
    }
    if (!is_writable($baseAbs)) {
        return ['ok' => false, 'message' => 'Upload directory is not writable'];
    }

    $relDir = $baseRel . '/' . $roomId;
    $absDir = __DIR__ . '/' . $relDir;
    if (!is_dir($absDir)) {
        if (!@mkdir($absDir, 0775, true) && !is_dir($absDir)) {
            return ['ok' => false, 'message' => 'Failed to create upload directory'];
        }
        @chmod($absDir, 0775);
    }
    if (!is_writable($absDir)) {
        return ['ok' => false, 'message' => 'Upload directory is not writable'];
    }

    try {
        $token = bin2hex(random_bytes(8));
    } catch (Throwable $e) {
        $token = uniqid('m', true);
    }
    $filename = $token . '_' . time() . '.' . $ext;
    $relPath = $relDir . '/' . $filename;
    $absPath = __DIR__ . '/' . $relPath;
    if (!move_uploaded_file($tmp, $absPath)) {
        return ['ok' => false, 'message' => 'Failed to save audio file'];
    }
    @chmod($absPath, 0644);
    clearstatcache(true, $absPath);
    if (!is_file($absPath) || !is_readable($absPath) || filesize($absPath) <= 0) {
        @unlink($absPath);
        return ['ok' => false, 'message' => 'Failed to save audio file'];
    }

    $audioUrl = room_music_session_public_url($relPath);
    if (!room_music_session_url_is_served($audioUrl)) {
        return ['ok' => false, 'message' => 'Audio file is not publicly reachable'];
    }

    return [
        'ok' => true,
        'audio_url' => $audioUrl,
        'relative_path' => $relPath,
    ];
}

/**
 * True when a public GET/Range of this URL returns audio bytes, not an HTML 404.
 */
function room_music_session_url_is_served(string $audioUrl): bool
{
    $audioUrl = trim($audioUrl);
    $path = parse_url($audioUrl, PHP_URL_PATH);
    if (!is_string($path) || $path === '' || !function_exists('curl_init')) {
        return false;
    }

    $host = parse_url($audioUrl, PHP_URL_HOST);
    $host = is_string($host) && $host !== '' ? $host : 'swanstarvoice.online';
    $candidates = [
        ['url' => $audioUrl, 'host' => null, 'insecure' => false],
        ['url' => 'https://127.0.0.1' . $path, 'host' => $host, 'insecure' => true],
        ['url' => 'http://127.0.0.1' . $path, 'host' => $host, 'insecure' => false],
    ];
    foreach ($candidates as $candidate) {
        if (room_music_session_probe_audio_url($candidate['url'], $candidate['host'], $candidate['insecure'])) {
            return true;
        }
    }
    return false;
}

function room_music_session_probe_audio_url(string $url, ?string $host, bool $insecure): bool
{
    $ch = curl_init($url);
    if ($ch === false) {
        return false;
    }
    $headers = ['Range: bytes=0-8191'];
    if ($host !== null && $host !== '') {
        $headers[] = 'Host: ' . $host;
    }
    curl_setopt_array($ch, [
        CURLOPT_NOBODY => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 5,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_SSL_VERIFYPEER => !$insecure,
        CURLOPT_SSL_VERIFYHOST => $insecure ? 0 : 2,
    ]);
    curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $type = strtolower((string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE));
    curl_close($ch);
    if ($code !== 200 && $code !== 206) {
        return false;
    }
    if ($type === '' || strpos($type, 'text/html') !== false) {
        return false;
    }
    return strpos($type, 'audio/') === 0
        || strpos($type, 'application/octet-stream') === 0
        || strpos($type, 'application/ogg') === 0
        || strpos($type, 'video/mp4') === 0
        || strpos($type, 'application/mp4') === 0;
}

/**
 * Delete a previously uploaded room music file if it lives under uploads/room_music/.
 */
function room_music_session_delete_audio_file(?string $audioUrl): bool
{
    $audioUrl = trim((string) $audioUrl);
    if ($audioUrl === '') {
        return false;
    }

    $path = $audioUrl;
    if (preg_match('#^https?://#i', $path)) {
        $parts = parse_url($path);
        $path = (string) ($parts['path'] ?? '');
    }
    $path = rawurldecode($path);
    $marker = '/uploads/room_music/';
    $pos = stripos($path, $marker);
    if ($pos === false) {
        return false;
    }
    $rel = ltrim(substr($path, $pos + 1), '/'); // uploads/room_music/...
    if ($rel === '' || strpos($rel, '..') !== false) {
        return false;
    }
    $abs = __DIR__ . '/' . $rel;
    $real = realpath($abs);
    $root = realpath(__DIR__ . '/uploads/room_music');
    if ($real === false || $root === false || strpos($real, $root) !== 0) {
        return false;
    }
    if (!is_file($real)) {
        return false;
    }
    return @unlink($real);
}

function room_music_session_user_in_room(mysqli $db, int $roomId, int $userRef): bool
{
    if ($roomId <= 0 || $userRef <= 0) {
        return false;
    }
    if (!function_exists('room_seat_user_id_candidates')) {
        require_once __DIR__ . '/room_seat_switch_helper.php';
    }
    $ids = room_seat_user_id_candidates($db, $userRef);
    if ($ids === []) {
        $ids = [$userRef];
    }
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $sql = "SELECT id FROM room_participants WHERE room_id = ? AND user_id IN ($ph) LIMIT 1";
    $stmt = $db->prepare($sql);
    if (!$stmt) {
        return false;
    }
    $types = 'i' . str_repeat('i', count($ids));
    $params = array_merge([$roomId], $ids);
    if (function_exists('mysqli_stmt_bind')) {
        mysqli_stmt_bind($stmt, $types, $params);
    } else {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $ok = $stmt->get_result()->num_rows > 0;
    $stmt->close();
    return $ok;
}

/**
 * @return array<string, mixed>
 */
function room_music_session_new(
    int $roomId,
    int $controllerUserId,
    ?string $title = null,
    ?int $durationMs = null,
    ?string $audioUrl = null,
    ?bool $isPlaying = true,
    $positionMs = 0,
    $volume = null
): array {
    $now = date('Y-m-d H:i:s');
    return [
        'room_id' => $roomId,
        'controller_user_id' => $controllerUserId,
        'title' => $title !== null ? trim($title) : '',
        'audio_url' => room_music_session_public_url($audioUrl),
        'is_playing' => $isPlaying !== null ? (bool) $isPlaying : true,
        'position_ms' => room_music_session_clamp_position($positionMs),
        'duration_ms' => $durationMs !== null && $durationMs > 0 ? (int) $durationMs : null,
        'volume' => $volume !== null
            ? room_music_session_clamp_volume($volume)
            : room_music_session_default_volume(),
        'started_at' => $now,
        'updated_at' => $now,
    ];
}

/**
 * Advance position while playing based on updated_at (for late joiners).
 *
 * @param array<string, mixed> $session
 */
function room_music_session_estimated_position(array $session): int
{
    $pos = room_music_session_clamp_position($session['position_ms'] ?? 0);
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
 * Client-facing music_session object for join / room snapshot.
 *
 * @param array<string, mixed>|null $session
 * @return array<string, mixed>
 */
function room_music_session_client_state(?array $session, bool $active): array
{
    if (!$active || !is_array($session)) {
        return ['active' => false];
    }

    $durationMs = $session['duration_ms'] ?? null;
    $state = [
        'active' => true,
        'controller_user_id' => (int) ($session['controller_user_id'] ?? 0),
        'user_id' => (int) ($session['controller_user_id'] ?? 0),
        'title' => (string) ($session['title'] ?? ''),
        'audio_url' => room_music_session_public_url($session['audio_url'] ?? ''),
        'is_playing' => !empty($session['is_playing']),
        'position_ms' => room_music_session_estimated_position($session),
        'duration_ms' => ($durationMs !== null && (int) $durationMs > 0) ? (int) $durationMs : null,
        'volume' => room_music_session_clamp_volume($session['volume'] ?? room_music_session_default_volume()),
    ];
    if (isset($session['delivery']) && $session['delivery'] !== '') {
        $state['delivery'] = (string) $session['delivery'];
        $state['playback_mode'] = (string) ($session['playback_mode'] ?? $session['delivery']);
    }
    if (array_key_exists('bot_active', $session)) {
        $state['bot_active'] = !empty($session['bot_active']);
        $state['bot_identity'] = !empty($session['bot_active']) ? (string) ($session['bot_identity'] ?? '') : '';
    }
    return $state;
}

/**
 * @param array<string, mixed>|null $session
 * @return array<string, mixed>
 */
function room_music_session_snapshot(
    int $roomId,
    ?array $session,
    bool $active,
    string $endedReason = '',
    string $eventAction = 'music_session'
): array {
    $state = room_music_session_client_state($session, $active);
    $payload = array_merge([
        'room_id' => $roomId,
    ], $state);

    if ($active && is_array($session)) {
        $payload['started_at'] = (string) ($session['started_at'] ?? date('Y-m-d H:i:s'));
        $payload['updated_at'] = (string) ($session['updated_at'] ?? $payload['started_at']);
    } else {
        $payload['controller_user_id'] = null;
        $payload['user_id'] = null;
        $payload['title'] = null;
        $payload['audio_url'] = null;
        $payload['is_playing'] = false;
        $payload['position_ms'] = 0;
        $payload['duration_ms'] = null;
        $payload['volume'] = room_music_session_default_volume();
        $payload['started_at'] = null;
        $payload['updated_at'] = null;
        if ($endedReason !== '') {
            $payload['ended_reason'] = $endedReason;
        }
    }

    $eventAction = $eventAction !== '' ? $eventAction : 'music_session';

    return array_merge($payload, [
        'action' => $eventAction,
        'event' => $eventAction,
        'data' => $payload,
    ]);
}

function room_music_session_can_start(mysqli $db, int $roomId, int $internalUserId): bool
{
    if ($roomId <= 0 || $internalUserId <= 0) {
        return false;
    }
    // DJ = any user currently in the room (matches upload gate).
    if (room_music_session_user_in_room($db, $roomId, $internalUserId)) {
        return true;
    }
    // Fallback: room owner/admin may start even if participants row lags briefly.
    return isRoomCreatorOrAdmin($db, $roomId, $internalUserId);
}

/**
 * @param array<string, mixed> $session
 */
function room_music_session_can_stop(mysqli $db, int $roomId, int $userRef, int $internalUserId, array $session, callable $isController): bool
{
    if ($isController($session['controller_user_id'] ?? 0, $userRef)) {
        return true;
    }
    if ($internalUserId <= 0) {
        return false;
    }
    return isRoomCreatorOrAdmin($db, $roomId, $internalUserId);
}

/**
 * @param array<string, mixed> $session
 */
function room_music_session_can_update(array $session, int $userRef, callable $isController): bool
{
    return $isController($session['controller_user_id'] ?? 0, $userRef);
}
