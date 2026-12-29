<?php
/**
 * ZEGOCLOUD Token API
 * Server-side token generation. ServerSecret ko app me kabhi expose mat karo.
 *
 * Required: AppID, ServerSecret (dashboard), UserID, Expire Time (seconds).
 * Action: action=get_token se token generate hota hai.
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/zego_config_helper.php';
require_once __DIR__ . '/room_voice_engine_helper.php';

// ZEGO SDK classes (without Symfony loader)
require_once __DIR__ . '/zego_sdk/ZEGO/ZegoErrorCodes.php';
require_once __DIR__ . '/zego_sdk/ZEGO/ZegoAssistantToken.php';
require_once __DIR__ . '/zego_sdk/ZEGO/ZegoServerAssistant.php';

use ZEGO\ZegoServerAssistant;
use ZEGO\ZegoErrorCodes;

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if (strcasecmp((string) ($_SERVER['REQUEST_METHOD'] ?? ''), 'POST') !== 0) {
    http_response_code(405);
    echo json_encode([
        'status' => 'error',
        'message' => 'Method not allowed. Use POST.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// Credentials: Admin panel → ZEGO Cloud (app_settings). Fallback = last known live keys.
$zegoCreds = (isset($conn) && $conn instanceof mysqli)
    ? zego_load_credentials($conn)
    : [
        'app_id' => (int) (zego_is_oniza() ? ZEGO_ONIZA_APP_ID : ZEGO_FALLBACK_APP_ID),
        'server_secret' => zego_is_oniza() ? ZEGO_ONIZA_SERVER_SECRET : ZEGO_FALLBACK_SERVER_SECRET,
    ];
if (!defined('ZEGO_APP_ID')) {
    define('ZEGO_APP_ID', (int) $zegoCreds['app_id']);
}
if (!defined('ZEGO_SERVER_SECRET')) {
    define('ZEGO_SERVER_SECRET', (string) $zegoCreds['server_secret']);
}
define('ZEGO_DEFAULT_EXPIRE_SECONDS', 3600);

// ========== CREATE TABLE (SQL in same file – no separate .sql file) ==========
$create_table_sql = "
CREATE TABLE IF NOT EXISTS zegocloud_tokens (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id VARCHAR(255) NOT NULL,
    token TEXT NOT NULL,
    expires_at DATETIME NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_user_id (user_id),
    INDEX idx_expires_at (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
";
if (isset($conn) && $conn instanceof mysqli) {
    static $zegoTableReady = false;
    if (!$zegoTableReady) {
        $conn->query($create_table_sql);
        $zegoTableReady = true;
    }
}

// ========== GET PARAMS (JSON body / POST / GET) ==========
$raw_input = file_get_contents('php://input');
$json_input = null;
if (!empty($raw_input)) {
    $json_input = json_decode($raw_input, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        $json_input = null;
    }
}

function getParam($key, $default = null) {
    global $json_input;
    if ($json_input !== null && isset($json_input[$key])) {
        return $json_input[$key];
    }
    if (isset($_POST[$key])) {
        return $_POST[$key];
    }
    if (isset($_GET[$key])) {
        return $_GET[$key];
    }
    return $default;
}

// ========== ACTION ROUTING ==========
$action = trim((string) getParam('action', ''));
if ($action === '' && trim((string) getParam('user_id', '')) !== '') {
    $action = 'get_token';
}

if ($action !== 'get_token') {
    http_response_code(400);
    echo json_encode([
        'status' => 'error',
        'message' => 'Invalid or missing action. Use action=get_token to generate token.',
        'data' => null
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// ========== GET TOKEN ==========
$user_id = trim((string) getParam('user_id', ''));
$room_id = trim((string) getParam('room_id', ''));
$expire_time = getParam('expire_time', ZEGO_DEFAULT_EXPIRE_SECONDS);

if ($user_id === '') {
    http_response_code(400);
    echo json_encode([
        'status' => 'error',
        'message' => 'user_id is required.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$room_id_int = (int) $room_id;
if ($room_id_int > 0 && isset($conn) && $conn instanceof mysqli) {
    $deny = room_voice_engine_assert_token_allowed($conn, $room_id_int, VOICE_ENGINE_ZEGO);
    if ($deny !== null) {
        $roomEngine = (string) ($deny['data']['voice_engine'] ?? '');
        // Old Flutter still calls this Zego URL. LiveKit-only rooms must not 409 —
        // return LiveKit url+token so the app can connect instead of showing HTTP 409.
        if ($roomEngine === VOICE_ENGINE_LIVEKIT) {
            require_once __DIR__ . '/livekit_config_helper.php';
            $userName = trim((string) getParam('user_name', getParam('name', '')));
            $role = trim((string) getParam('role', 'speaker'));
            try {
                $lkData = livekit_build_client_token_data(
                    $user_id,
                    (string) $room_id_int,
                    $userName,
                    $role !== '' ? $role : 'speaker',
                    (int) $expire_time
                );
            } catch (Throwable $e) {
                http_response_code(500);
                echo json_encode([
                    'status' => 'error',
                    'message' => $e->getMessage(),
                    'data' => $deny['data'] ?? null,
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }
            echo json_encode([
                'status' => 'success',
                'message' => 'Token generated',
                'data' => $lkData,
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        http_response_code(409);
        echo json_encode($deny, JSON_UNESCAPED_UNICODE);
        exit;
    }
}

$expire_seconds = function_exists('voice_token_expire_seconds')
    ? voice_token_expire_seconds((int) $expire_time)
    : 21600;

$payload = '';
if ($room_id !== '') {
    $payload = json_encode([
        'room_id' => $room_id,
        'privilege' => ['1' => 1, '2' => 1],
        'stream_id_list' => [],
    ], JSON_UNESCAPED_UNICODE);
}

$result = ZegoServerAssistant::generateToken04(
    ZEGO_APP_ID,
    $user_id,
    ZEGO_SERVER_SECRET,
    $expire_seconds,
    $payload
);

if ($result->code !== ZegoErrorCodes::success) {
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => $result->message ?: 'Token generation failed.',
        'data' => null
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$token = $result->token;
$expires_at_ts = time() + $expire_seconds;
$expires_at_date = date('Y-m-d H:i:s', $expires_at_ts);

// ========== SAVE TO DATABASE (SQL in same file) ==========
if (isset($conn) && $conn instanceof mysqli) {
    $insert_sql = "INSERT INTO zegocloud_tokens (user_id, token, expires_at) VALUES (?, ?, ?)";
    $stmt = $conn->prepare($insert_sql);
    if ($stmt) {
        $stmt->bind_param('sss', $user_id, $token, $expires_at_date);
        $stmt->execute();
        $stmt->close();
    }
    zego_quota_add_minutes($conn, 1);
}

echo json_encode([
    'status' => 'success',
    'message' => 'Token generated',
    'data' => [
        'app_id' => ZEGO_APP_ID,
        'token' => $token,
        'user_id' => $user_id,
        'room_id' => $room_id,
        'expires_in' => $expire_seconds,
    ]
], JSON_UNESCAPED_UNICODE);

if (isset($conn) && $conn) {
    $conn->close();
}
