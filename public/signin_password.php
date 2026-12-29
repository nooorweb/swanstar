<?php
/**
 * Password sign-in for normal users and Google users after they set a password.
 *
 * POST JSON/form:
 *   identifier OR user_id OR email OR username
 *   password
 *   fcm_token optional
 */
error_reporting(0);
ini_set('display_errors', 0);

include_once __DIR__ . '/config.php';
require_once __DIR__ . '/family_helper.php';
require_once __DIR__ . '/session_auth_helper.php';
require_once __DIR__ . '/ip_ban_helper.php';
require_once __DIR__ . '/ban_enforcement_helper.php';
require_once __DIR__ . '/device_accounts_helper.php';
require_once __DIR__ . '/user_level_helpers.php';
require_once __DIR__ . '/unique_id_history_helpers.php';
require_once __DIR__ . '/agency_user_info_helper.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Only POST allowed']);
    exit;
}

function signin_input(): array
{
    $raw = file_get_contents('php://input');
    $json = [];
    if ($raw !== false && trim($raw) !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            $json = $decoded;
        }
    }
    return array_merge($json, $_POST);
}

function signin_error(string $message, int $code = 400, array $extra = []): void
{
    http_response_code($code);
    echo json_encode(array_merge([
        'status' => 'error',
        'message' => $message,
    ], $extra));
    exit;
}

function signin_is_user_bd(mysqli $conn, int $userId): bool
{
    $stmt = $conn->prepare('SELECT 1 FROM bd_developers WHERE user_id = ? AND is_bd = 1 LIMIT 1');
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $isBd = $result && $result->num_rows > 0;
    $stmt->close();
    return $isBd;
}

function signin_ban_info(mysqli $conn, int $userId): array
{
    $stmt = $conn->prepare('
        SELECT is_banned, ban_reason, ban_expires_at, banned_at, banned_by
        FROM users
        WHERE id = ?
        LIMIT 1
    ');
    if (!$stmt) {
        return ['is_banned' => false, 'ban_type' => null, 'ban_details' => []];
    }
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $ban = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$ban) {
        return ['is_banned' => false, 'ban_type' => null, 'ban_details' => []];
    }

    $isBanned = (bool) ($ban['is_banned'] ?? false);
    if ($isBanned && !empty($ban['ban_expires_at'])) {
        $expires = new DateTime($ban['ban_expires_at']);
        if ($expires < new DateTime()) {
            $unban = $conn->prepare('
                UPDATE users
                SET is_banned = 0,
                    ban_reason = NULL,
                    banned_by = NULL,
                    banned_at = NULL,
                    ban_expires_at = NULL,
                    last_unban_at = NOW()
                WHERE id = ?
            ');
            if ($unban) {
                $unban->bind_param('i', $userId);
                $unban->execute();
                $unban->close();
            }
            $isBanned = false;
        }
    }

    return [
        'is_banned' => $isBanned,
        'ban_type' => $isBanned ? 'account_ban' : null,
        'ban_details' => [
            'room' => 'All Rooms',
            'ban_reason' => $ban['ban_reason'] ?? null,
            'banned_until' => $ban['ban_expires_at'] ?? null,
            'banned_at' => $ban['banned_at'] ?? null,
            'banned_by' => $ban['banned_by'] ?? null,
        ],
    ];
}

function signin_agency_info(mysqli $conn, int $userId): array
{
    $info = [
        'has_agency' => 0,
        'agency_details' => null,
        'is_member_of_agency' => 0,
        'member_agencies' => [],
    ];

    $stmt = $conn->prepare('SELECT * FROM agencies WHERE user_id = ? LIMIT 1');
    if ($stmt) {
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $agency = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($agency) {
            $info['has_agency'] = 1;
            $info['agency_details'] = [
                'agency_id' => (int) $agency['id'],
                'agency_name' => $agency['agency_name'] ?? null,
                'agency_code' => $agency['agency_code'] ?? null,
                'created_at' => $agency['created_at'] ?? null,
            ];
        }
    }

    $stmt = $conn->prepare('
        SELECT a.*, am.joined_at
        FROM agencies a
        JOIN agency_members am ON a.id = am.agency_id
        WHERE am.user_id = ?
    ');
    if ($stmt) {
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $info['is_member_of_agency'] = 1;
            $info['member_agencies'][] = [
                'agency_id' => (int) $row['id'],
                'agency_name' => $row['agency_name'] ?? null,
                'agency_code' => $row['agency_code'] ?? null,
                'joined_at' => $row['joined_at'] ?? null,
            ];
        }
        $stmt->close();
    }

    return $info;
}

function signin_family_info(mysqli $conn, int $userId): array
{
    $info = [
        'is_family' => 0,
        'family_details' => null,
        'role' => null,
        'pending_family' => null,
    ];

    if (!function_exists('family_ensure_schema')) {
        return $info;
    }

    family_ensure_schema($conn);
    $family = family_get_user_family_row($conn, $userId, true);
    if ($family) {
        $payload = family_build_response($conn, $family, $userId);
        $info['is_family'] = 1;
        $info['role'] = (string) ($family['role'] ?? 'member');
        $info['family_details'] = [
            'family_id' => $payload['id'],
            'family_code' => $payload['family_id'],
            'name' => $payload['name'],
            'logo' => $payload['logo'],
            'level' => $payload['level'],
            'description' => $payload['description'],
            'created_at' => $payload['created_at'],
        ];
    }

    return $info;
}

$signinRaw = file_get_contents('php://input');
$input = signin_input();
$identifier = trim((string) (
    $input['identifier']
    ?? $input['unique_user_id']
    ?? $input['user_id']
    ?? $input['id']
    ?? $input['email']
    ?? $input['username']
    ?? ''
));
$password = function_exists('login_typed_password')
    ? login_typed_password($input, is_string($signinRaw) ? $signinRaw : '')
    : (string) ($input['password'] ?? '');
$fcmToken = trim((string) ($input['fcm_token'] ?? ''));

if ($identifier === '' || $password === '') {
    signin_error('identifier/unique_user_id/user_id/email/username and password are required');
}

$isEmail = filter_var($identifier, FILTER_VALIDATE_EMAIL);
$isNumericId = preg_match('/^\d+$/', $identifier) === 1;

if ($isEmail) {
    $stmt = $conn->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
    if (!$stmt) {
        signin_error('Failed to prepare user lookup', 500);
    }
    $stmt->bind_param('s', $identifier);
} elseif ($isNumericId) {
    // Public unique id first. A combined OR query can return a different
    // account that shares this number and then fail the password check.
    $resolvedId = function_exists('unique_id_resolve_user_id')
        ? unique_id_resolve_user_id($conn, $identifier)
        : (int) $identifier;
    if ($resolvedId <= 0) {
        signin_error('User not found', 404);
    }
    $stmt = $conn->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
    if (!$stmt) {
        signin_error('Failed to prepare user lookup', 500);
    }
    $stmt->bind_param('i', $resolvedId);
} else {
    $stmt = $conn->prepare('SELECT * FROM users WHERE username = ? OR unique_user_id = ? LIMIT 1');
    if (!$stmt) {
        signin_error('Failed to prepare user lookup', 500);
    }
    $stmt->bind_param('ss', $identifier, $identifier);
}

$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$user) {
    signin_error('User not found', 404);
}

$passwordHash = trim((string) ($user['password'] ?? ''));
if ($passwordHash === '') {
    signin_error('Password is not set for this account. Please set or reset password first.', 409, [
        'password_required_action' => 'set_password',
    ]);
}

if (!password_verify($password, $passwordHash)) {
    signin_error('Invalid password', 401);
}

$userId = (int) $user['id'];
$banInfo = signin_ban_info($conn, $userId);
if (!empty($banInfo['is_banned'])) {
    signin_error('Your account has been banned. Please contact admin.', 403, [
        'ban_type' => $banInfo['ban_type'],
        'ban_details' => $banInfo['ban_details'],
    ]);
}

$deviceId = function_exists('ipban_client_device_id') ? ipban_client_device_id($input) : '';
$devicePlatform = function_exists('ipban_client_device_platform') ? ipban_client_device_platform($input) : '';
$clientIp = $_SERVER['REMOTE_ADDR'] ?? '';
$macAddress = trim((string) ($input['mac_address'] ?? $input['mac'] ?? ''));
$ipmacBan = ipban_check($conn, $clientIp, $macAddress, $deviceId);
if ($ipmacBan !== null) {
    http_response_code(403);
    echo json_encode(ipban_deny_payload($ipmacBan), JSON_UNESCAPED_UNICODE);
    exit;
}

// Single-device: rotate token + notify previous device
$session = session_deny_shared_device(session_issue_new_token($conn, $userId, $fcmToken, $deviceId));
$token = $session['token'];

ipban_record_login(
    $conn,
    $userId,
    $clientIp,
    $macAddress,
    $_SERVER['HTTP_USER_AGENT'] ?? null,
    function_exists('ipban_client_device_name') ? ipban_client_device_name($input) : null,
    $deviceId,
    $devicePlatform
);
device_accounts_record($conn, $deviceId, $userId, $devicePlatform, $input);
ban_enforce_store_session_device($conn, $userId, $deviceId);

    $agencyInfo = agency_user_info($conn, $userId);
$familyInfo = signin_family_info($conn, $userId);
$isFamily = isset($user['is_family']) ? (int) $user['is_family'] : (int) ($familyInfo['is_family'] ?? 0);
$levelFields = user_level_attach_login_fields($conn, $userId);

echo json_encode([
    'status' => 'success',
    'message' => 'Login successful',
    'token' => $token,
    'user' => unique_id_with_display_fields([
        'id' => $userId,
        'user_id' => $userId,
        'unique_user_id' => $user['unique_user_id'] ?? null,
        'google_id' => $user['google_id'] ?? null,
        'username' => $user['username'] ?? null,
        'name' => $user['name'] ?? null,
        'email' => $user['email'] ?? null,
        'phone' => $user['phone'] ?? null,
        'country' => $user['country'] ?? null,
        'gender' => $user['gender'] ?? null,
        'dob' => $user['dob'] ?? null,
        'host' => isset($user['host']) ? (int) $user['host'] : 0,
        'merchant' => isset($user['merchant']) ? (int) $user['merchant'] : 0,
        'merchant_coins' => isset($user['merchant_coins']) ? (int) $user['merchant_coins'] : 0,
        'profile_url' => $user['profile_url'] ?? null,
        'is_family' => $isFamily,
        'has_password' => true,
    ], $conn) + $levelFields,
    'agency_info' => $agencyInfo,
    'family_info' => $familyInfo,
    'ban_info' => $banInfo,
    'is_bd' => signin_is_user_bd($conn, $userId),
]);

