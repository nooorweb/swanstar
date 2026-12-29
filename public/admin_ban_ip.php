<?php
/**
 * ADMIN BAN IP / MAC API
 *
 * Allows admins to manage IP and MAC address bans.
 * Protected by Bearer token authentication (matching admin_unban_user_g.php).
 *
 * Actions:
 *   action=list     → List all active IP/MAC bans
 *   action=add      → Ban an IP or MAC address
 *   action=remove   → Remove (deactivate) a ban by its ID
 *   action=unban_user_devices → Clear all device bans linked to a user_id
 *   action=check    → Check if a specific IP/MAC is banned
 *   action=history  → View login IP/MAC history for a user
 *
 * Method: POST (raw JSON body)
 *
 * Examples:
 *   {"action": "list"}
 *   {"action": "list", "ban_type": "ip"}
 *   {"action": "add", "ban_type": "ip", "ban_value": "192.168.1.100", "ban_reason": "Spamming", "admin_id": 1}
 *   {"action": "add", "ban_type": "mac", "ban_value": "aa:bb:cc:dd:ee:ff", "ban_reason": "Multi-account abuse", "admin_id": 1, "ban_duration": "permanent"}
 *   {"action": "remove", "ban_id": 5}
 *   {"action": "unban_user_devices", "user_id": 30025925}
 *   {"action": "check", "ip_address": "192.168.1.100", "mac_address": "aa:bb:cc:dd:ee:ff"}
 *   {"action": "history", "user_id": 42}
 */

if (!defined('SKIP_SESSION')) {
    define('SKIP_SESSION', true);
}
@ini_set('display_errors', '0');
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/ip_ban_helper.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Authorization, Content-Type');

if (strcasecmp((string) ($_SERVER['REQUEST_METHOD'] ?? ''), 'OPTIONS') === 0) {
    http_response_code(204);
    exit;
}

// ─── Token validation (PHP-FPM often hides Authorization from apache_request_headers) ─────
$headers = [];
if (function_exists('getallheaders')) {
    $headers = getallheaders() ?: [];
} elseif (function_exists('apache_request_headers')) {
    $headers = apache_request_headers() ?: [];
}
$token = (string) (
    $headers['Authorization']
    ?? $headers['authorization']
    ?? $_SERVER['HTTP_AUTHORIZATION']
    ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
    ?? ''
);
// Some proxies pass "Bearer xxx" in a custom header or only the raw token.
if ($token === '' && isset($_GET['api_token'])) {
    $token = 'Bearer ' . trim((string) $_GET['api_token']);
}
if ($token !== '' && stripos($token, 'Bearer ') !== 0) {
    $token = 'Bearer ' . ltrim($token);
}

if (!isset($API_TOKEN) || $token !== ('Bearer ' . $API_TOKEN)) {
    echo json_encode(["status" => "error", "message" => "Unauthorized access"]);
    exit;
}

// ─── Read input ────────────────────────────────────────────────────
$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = $_POST; // fallback to form POST
}

$action = trim($input['action'] ?? '');

try {
switch ($action) {

    // ── LIST BANS ──────────────────────────────────────────────
    case 'list':
        $ban_type = $input['ban_type'] ?? null;   // 'ip', 'mac', or null (both)
        $limit    = max(1, min(200, intval($input['limit'] ?? 50)));
        $offset   = max(0, intval($input['offset'] ?? 0));

        $result = ipban_list($conn, $ban_type, $limit, $offset);
        echo json_encode([
            "status" => "success",
            "data"   => $result
        ]);
        break;

    // ── ADD BAN ────────────────────────────────────────────────
    case 'add':
        $ban_type     = trim($input['ban_type'] ?? '');       // 'ip', 'mac', or 'device'
        $ban_value    = trim($input['ban_value'] ?? '');
        $ban_reason   = trim($input['ban_reason'] ?? '');
        $admin_id     = isset($input['admin_id']) ? intval($input['admin_id']) : null;
        $ban_duration = trim($input['ban_duration'] ?? 'permanent'); // '1day','3days','7days','1month','permanent'

        // Validate required
        if ($ban_type === '' || $ban_value === '') {
            echo json_encode(["status" => "error", "message" => "Missing required fields: ban_type, ban_value"]);
            exit;
        }
        if (!in_array($ban_type, ['ip', 'mac', 'device'], true)) {
            echo json_encode(["status" => "error", "message" => "ban_type must be ip, mac, or device"]);
            exit;
        }

        // Calculate expiry
        $expires_at = null;
        switch ($ban_duration) {
            case '1day':     $expires_at = date('Y-m-d H:i:s', strtotime('+1 day'));   break;
            case '3days':    $expires_at = date('Y-m-d H:i:s', strtotime('+3 days'));  break;
            case '7days':    $expires_at = date('Y-m-d H:i:s', strtotime('+7 days'));  break;
            case '1month':   $expires_at = date('Y-m-d H:i:s', strtotime('+1 month')); break;
            case 'permanent':
            default:         $expires_at = null; break;
        }

        $result = ipban_add($conn, $ban_type, $ban_value, $ban_reason, $admin_id, $expires_at);

        $sessionKick = null;
        if (!empty($result['success']) && $ban_type === 'device') {
            try {
                require_once __DIR__ . '/ban_enforcement_helper.php';
                $sessionKick = ban_enforce_kick_device($conn, (string) $ban_value, $ban_reason);
            } catch (Throwable $e) {
                $sessionKick = ['ok' => false, 'message' => $e->getMessage()];
            }
        }

        echo json_encode([
            "status" => $result['success'] ? "success" : "error",
            "message" => $result['message'],
            "data"    => [
                "ban_id"        => $result['id'],
                "ban_type"      => $ban_type,
                "ban_value"     => $ban_value,
                "ban_reason"    => $ban_reason,
                "banned_by"     => $admin_id,
                "ban_duration"  => $ban_duration,
                "expires_at"    => $expires_at,
                "banned_at"     => date("Y-m-d H:i:s"),
                "session_kick"  => $sessionKick,
            ]
        ]);
        break;

    // ── REMOVE BAN ─────────────────────────────────────────────
    case 'remove':
        $ban_id = intval($input['ban_id'] ?? 0);
        $ban_type = trim((string) ($input['ban_type'] ?? ''));
        $ban_value = trim((string) ($input['ban_value'] ?? ''));

        // Prefer ban_id; allow ban_type + ban_value for quick unban from user table
        if ($ban_id <= 0 && $ban_type !== '' && $ban_value !== '') {
            if (!in_array($ban_type, ['ip', 'mac', 'device'], true)) {
                echo json_encode(["status" => "error", "message" => "ban_type must be ip, mac, or device"]);
                exit;
            }
            if ($ban_type === 'device' && function_exists('ipban_normalize_device_id')) {
                $ban_value = ipban_normalize_device_id($ban_value);
            }
            $find = $conn->prepare('SELECT id FROM ip_mac_bans WHERE ban_type = ? AND ban_value = ? AND is_active = 1 LIMIT 1');
            if ($find) {
                $find->bind_param('ss', $ban_type, $ban_value);
                $find->execute();
                $row = $find->get_result()->fetch_assoc();
                $find->close();
                $ban_id = (int) ($row['id'] ?? 0);
            }
            if ($ban_id <= 0) {
                echo json_encode(["status" => "error", "message" => "No active ban found for that $ban_type."]);
                exit;
            }
        }

        if ($ban_id <= 0) {
            echo json_encode(["status" => "error", "message" => "Missing required field: ban_id (or ban_type + ban_value)"]);
            exit;
        }

        $result = ipban_remove($conn, $ban_id);
        echo json_encode([
            "status"  => $result['success'] ? "success" : "error",
            "message" => $result['message'],
            "data"    => ["removed_ban_id" => $ban_id]
        ]);
        break;

    // ── UNBAN ALL DEVICES FOR A USER ───────────────────────────
    case 'unban_user_devices':
        $user_id = intval($input['user_id'] ?? $input['target_user_id'] ?? 0);
        if ($user_id <= 0) {
            echo json_encode(["status" => "error", "message" => "Missing required field: user_id"]);
            exit;
        }
        $result = ipban_unban_devices_for_user($conn, $user_id);
        echo json_encode([
            "status"  => $result['success'] ? "success" : "error",
            "message" => $result['message'],
            "data"    => $result,
        ]);
        break;

    // ── CHECK IP/MAC ───────────────────────────────────────────
    case 'check':
        $ip_address  = trim($input['ip_address'] ?? '');
        $mac_address = trim($input['mac_address'] ?? '');
        $device_id   = trim($input['device_id'] ?? '');

        if ($ip_address === '' && $mac_address === '' && $device_id === '') {
            echo json_encode(["status" => "error", "message" => "Provide at least ip_address, mac_address, or device_id"]);
            exit;
        }

        $ban_result = ipban_check($conn, $ip_address, $mac_address, $device_id);

        if ($ban_result === null) {
            echo json_encode([
                "status" => "success",
                "data"   => [
                    "is_banned"   => false,
                    "ip_address"  => $ip_address,
                    "mac_address" => $mac_address,
                    "device_id"   => $device_id,
                    "bans"        => []
                ]
            ]);
        } else {
            echo json_encode([
                "status" => "success",
                "data"   => [
                    "is_banned"   => true,
                    "ip_address"  => $ip_address,
                    "mac_address" => $mac_address,
                    "device_id"   => $device_id,
                    "bans"        => $ban_result
                ]
            ]);
        }
        break;

    // ── USER LOGIN HISTORY ─────────────────────────────────────
    case 'history':
        $user_id = intval($input['user_id'] ?? 0);

        if ($user_id <= 0) {
            echo json_encode(["status" => "error", "message" => "Missing required field: user_id"]);
            exit;
        }

        $history = ipban_get_user_login_history($conn, $user_id, 100);
        echo json_encode([
            "status" => "success",
            "data"   => [
                "user_id" => $user_id,
                "count"   => count($history),
                "history" => $history
            ]
        ]);
        break;

    // ── ALL USERS WITH LATEST IP/MAC ───────────────────────────
    case 'user_ips':
        $search   = trim((string) ($input['search'] ?? ''));
        $only_banned_ip = !empty($input['only_banned_ip']);
        $limit    = max(1, min(200, intval($input['limit'] ?? 50)));
        $offset   = max(0, intval($input['offset'] ?? 0));

        $result = ipban_list_users_latest_ips($conn, $search, $only_banned_ip, $limit, $offset);
        echo json_encode([
            'status' => 'success',
            'data'   => $result,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | (defined('JSON_INVALID_UTF8_SUBSTITUTE') ? JSON_INVALID_UTF8_SUBSTITUTE : 0));
        break;

    default:
        echo json_encode([
            "status" => "error",
            "message" => "Unknown action. Valid actions: list, add, remove, unban_user_devices, check, history, user_ips"
        ]);
        break;
}
} catch (Throwable $e) {
    http_response_code(200);
    echo json_encode([
        'status' => 'error',
        'message' => 'Ban API error (' . ($action !== '' ? $action : 'unknown') . '): ' . $e->getMessage(),
    ]);
}

