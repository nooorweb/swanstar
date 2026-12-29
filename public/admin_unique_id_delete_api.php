<?php
/**
 * ADMIN DELETE UNIQUE USER ID
 *
 * Clear users.unique_user_id (display ID only). users.id / wallet stay.
 * Old unique IDs remain in unique_id_change_history so lookups still resolve.
 *
 * Actions:
 *   preview     scope=single|country|all  user_id?  country?
 *   countries
 *   lookup      user_id
 *   delete      scope=single|country|all  user_id?  country?  after_id?
 */

include __DIR__ . '/config.php';
require_once __DIR__ . '/unique_id_history_helpers.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

function uid_del_json(int $code, array $payload): void
{
    http_response_code($code);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$raw = file_get_contents('php://input');
$json = [];
if (is_string($raw) && trim($raw) !== '') {
    $decoded = json_decode($raw, true);
    if (is_array($decoded)) {
        $json = $decoded;
    }
}
$req = array_merge($_GET, $_POST, $json);
$action = strtolower(trim((string) ($req['action'] ?? '')));

if ($action === '' || $action === 'help') {
    echo json_encode([
        'API_Title' => 'Admin Delete Unique ID',
        'Description' => 'Delete unique_user_id for one user, one country, or all users. Does not delete the account or coins.',
        'Actions' => ['preview', 'countries', 'lookup', 'delete'],
        'Scopes' => ['single', 'country', 'all'],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

$adminId = (int) ($req['admin_id'] ?? ($_SESSION['user_id'] ?? 0));
$headers = function_exists('apache_request_headers') ? apache_request_headers() : [];
$authHeader = trim((string) (($headers['Authorization'] ?? $headers['authorization'] ?? '') ?: ($_SERVER['HTTP_AUTHORIZATION'] ?? '')));
$bearerOk = isset($API_TOKEN) && $authHeader === ('Bearer ' . $API_TOKEN);
$sessionOk = isset($_SESSION['user_id']) && (int) $_SESSION['user_id'] > 0;

$adminOk = false;
if ($adminId > 0) {
    $st = $conn->prepare('SELECT role FROM admins WHERE id = ? LIMIT 1');
    if ($st) {
        $st->bind_param('i', $adminId);
        $st->execute();
        $adminOk = (bool) $st->get_result()->fetch_assoc();
        $st->close();
    }
}

if (!$bearerOk && !$sessionOk && !$adminOk) {
    uid_del_json(401, ['status' => 'error', 'message' => 'Unauthorized access']);
}
if ($sessionOk && $adminId <= 0) {
    $adminId = (int) $_SESSION['user_id'];
}

$lockedCountry = function_exists('admin_country_filter') ? admin_country_filter() : null;
$canAllCountries = ($lockedCountry === null);

function uid_del_scope_country(array $req, $lockedCountry, bool $canAll): ?string
{
    $scope = strtolower(trim((string) ($req['scope'] ?? 'single')));
    $country = trim((string) ($req['country'] ?? ''));
    if ($lockedCountry !== null) {
        return $lockedCountry;
    }
    if ($scope === 'all' && $canAll) {
        return null;
    }
    if ($country === '' || $country === '(no country)') {
        return $country === '(no country)' ? '' : ($scope === 'country' ? '' : null);
    }
    return $country;
}

if ($action === 'countries') {
    $stats = unique_id_clear_country_stats($conn, $canAllCountries ? null : (string) $lockedCountry);
    uid_del_json(200, [
        'status' => 'success',
        'message' => 'Country stats loaded',
        'data' => [
            'can_delete_all' => $canAllCountries,
            'locked_country' => $lockedCountry,
            'total' => unique_id_clear_count($conn, $canAllCountries ? null : (string) $lockedCountry),
            'countries' => $stats,
        ],
    ]);
}

if ($action === 'lookup' || ($action === 'preview' && strtolower((string) ($req['scope'] ?? '')) === 'single')) {
    $ref = $req['user_id'] ?? $req['unique_user_id'] ?? '';
    $userId = unique_id_resolve_user_id($conn, $ref);
    if ($userId <= 0) {
        uid_del_json(400, ['status' => 'error', 'message' => 'Valid user_id is required']);
    }
    if (function_exists('admin_can_access_user') && !admin_can_access_user($conn, $userId)) {
        deny_admin_country_access();
    }
    $st = $conn->prepare(
        'SELECT id, unique_user_id, username, name, country FROM users WHERE id = ? LIMIT 1'
    );
    $st->bind_param('i', $userId);
    $st->execute();
    $user = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$user) {
        uid_del_json(404, ['status' => 'error', 'message' => 'User not found']);
    }
    uid_del_json(200, [
        'status' => 'success',
        'message' => 'User loaded',
        'data' => [
            'scope' => 'single',
            'count' => unique_id_has_value($user['unique_user_id'] ?? '') ? 1 : 0,
            'user' => [
                'user_id' => (int) $user['id'],
                'unique_user_id' => $user['unique_user_id'] ?? null,
                'username' => $user['username'] ?? null,
                'name' => $user['name'] ?? null,
                'country' => $user['country'] ?? null,
            ],
        ],
    ]);
}

if ($action === 'preview') {
    $scope = strtolower(trim((string) ($req['scope'] ?? 'country')));
    if ($scope === 'all') {
        if (!$canAllCountries) {
            uid_del_json(403, [
                'status' => 'error',
                'message' => 'You can only delete unique IDs for country: ' . $lockedCountry,
            ]);
        }
        $count = unique_id_clear_count($conn, null);
        uid_del_json(200, [
            'status' => 'success',
            'message' => 'Preview loaded',
            'data' => ['scope' => 'all', 'country' => null, 'count' => $count],
        ]);
    }

    $country = trim((string) ($req['country'] ?? ''));
    if ($lockedCountry !== null) {
        $country = $lockedCountry;
    }
    if ($country === '') {
        uid_del_json(400, ['status' => 'error', 'message' => 'Country is required']);
    }
    $countCountry = $country === '(no country)' ? '' : $country;
    $count = unique_id_clear_count($conn, $countCountry === '' ? '' : $countCountry);
    if ($country === '(no country)') {
        $st = $conn->prepare(
            "SELECT COUNT(*) AS total FROM users
             WHERE unique_user_id IS NOT NULL AND TRIM(unique_user_id) != ''
               AND (country IS NULL OR TRIM(country) = '')"
        );
        $st->execute();
        $count = (int) ($st->get_result()->fetch_assoc()['total'] ?? 0);
        $st->close();
    }
    uid_del_json(200, [
        'status' => 'success',
        'message' => 'Preview loaded',
        'data' => ['scope' => 'country', 'country' => $country, 'count' => $count],
    ]);
}

if ($action !== 'delete') {
    uid_del_json(400, ['status' => 'error', 'message' => 'Invalid action']);
}

$scope = strtolower(trim((string) ($req['scope'] ?? 'single')));
$afterId = (int) ($req['after_id'] ?? 0);
$limit = (int) ($req['limit'] ?? 200);

if ($scope === 'single') {
    $ref = $req['user_id'] ?? $req['unique_user_id'] ?? '';
    $userId = unique_id_resolve_user_id($conn, $ref);
    if ($userId <= 0) {
        uid_del_json(400, ['status' => 'error', 'message' => 'Valid user_id is required']);
    }
    if (function_exists('admin_can_access_user') && !admin_can_access_user($conn, $userId)) {
        deny_admin_country_access();
    }
    $result = unique_id_clear_one($conn, $userId, $adminId);
    if (empty($result['ok'])) {
        uid_del_json(400, ['status' => 'error', 'message' => $result['message']]);
    }
    if (is_file(__DIR__ . '/api_cache_helper.php')) {
        require_once __DIR__ . '/api_cache_helper.php';
        if (function_exists('api_cache_bust_prefix')) {
            api_cache_bust_prefix('user_info');
            api_cache_bust_prefix('user_coins');
        }
    }
    uid_del_json(200, ['status' => 'success', 'message' => $result['message'], 'data' => $result]);
}

if ($scope === 'all') {
    if (!$canAllCountries) {
        uid_del_json(403, [
            'status' => 'error',
            'message' => 'Removing unique IDs for all users is only available to Global / super admin. Use country scope.',
        ]);
    }
    $batch = unique_id_clear_batch($conn, null, $adminId, $afterId, $limit);
    uid_del_json(200, ['status' => 'success', 'message' => $batch['message'], 'data' => $batch]);
}

if ($scope === 'country') {
    $country = trim((string) ($req['country'] ?? ''));
    if ($lockedCountry !== null) {
        $country = $lockedCountry;
    }
    if ($country === '') {
        uid_del_json(400, ['status' => 'error', 'message' => 'Country is required']);
    }

    if ($country === '(no country)') {
        $sql = "SELECT id FROM users
                WHERE unique_user_id IS NOT NULL AND TRIM(unique_user_id) != ''
                  AND (country IS NULL OR TRIM(country) = '')
                  AND id > ?
                ORDER BY id ASC LIMIT ?";
        $limit = max(1, min(500, $limit));
        $st = $conn->prepare($sql);
        $st->bind_param('ii', $afterId, $limit);
        $st->execute();
        $res = $st->get_result();
        $cleared = 0;
        $lastId = $afterId;
        while ($row = $res->fetch_assoc()) {
            $uid = (int) $row['id'];
            $one = unique_id_clear_one($conn, $uid, $adminId);
            $lastId = $uid;
            if (!empty($one['cleared'])) {
                $cleared++;
            }
        }
        $st->close();
        $cnt = $conn->query(
            "SELECT COUNT(*) AS total FROM users
             WHERE unique_user_id IS NOT NULL AND TRIM(unique_user_id) != ''
               AND (country IS NULL OR TRIM(country) = '')"
        );
        $remaining = (int) (($cnt ? $cnt->fetch_assoc()['total'] : 0) ?? 0);
        uid_del_json(200, [
            'status' => 'success',
            'message' => "Removed {$cleared} unique ID(s). Remaining: {$remaining}. User accounts were not deleted.",
            'data' => [
                'ok' => true,
                'cleared' => $cleared,
                'remaining' => $remaining,
                'last_id' => $lastId,
            ],
        ]);
    }

    $batch = unique_id_clear_batch($conn, $country, $adminId, $afterId, $limit);
    uid_del_json(200, ['status' => 'success', 'message' => $batch['message'], 'data' => $batch]);
}

uid_del_json(400, ['status' => 'error', 'message' => 'Invalid scope. Use single, country, or all']);
