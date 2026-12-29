<?php
/**
 * Flutter staff hierarchy (assign_role + my_permissions):
 *  Manager → Assistant Manager, Super Admin, Admin, BD (same country)
 *  AM → Super Admin, Admin, BD (same country)
 *  Super Admin → Admin, BD (same country) — one flow, not super_admin_invite_bd
 *  Admin → BD (same country)
 *  BD → nobody (agency create/list only via agency_manager.php)
 *  Nobody in app creates Manager.
 *  remove_role: Assistant Manager only — drops a role they assigned (admin/super_admin/bd).
 *  The app may send the display ID (unique_user_id) or users.id.
 *  Self grants are immediate and silent; other users must approve a pending request.
 */
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

function fsh_json(int $code, array $payload): void
{
    http_response_code($code);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

try {
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/flutter_staff_helper.php';
require_once __DIR__ . '/user_role_helper.php';
require_once __DIR__ . '/unique_id_history_helpers.php';

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$raw = file_get_contents('php://input');
$data = (array) json_decode($raw ?: '{}', true);
$req = array_merge($_GET, $_POST, $data);
$action = strtolower(trim((string) ($req['action'] ?? '')));

function fsh_normalize_target_role(string $raw): string
{
    $n = flutter_staff_normalize_role($raw);
    if ($n === 'manager' || $n === 'generalmanager' || $n === 'mgr') {
        return 'manager';
    }
    if ($n === 'superadmin' || strpos($n, 'superadmin') !== false) {
        return 'super_admin';
    }
    if ($n === 'assistantmanager' || strpos($n, 'assistantmanager') !== false) {
        return 'assistant_manager';
    }
    if ($n === 'bd' || $n === 'bdadmin' || strpos($n, 'bdadmin') !== false) {
        return 'bd';
    }
    if ($n === 'admin' || $n === 'subadmin') {
        return 'admin';
    }
    return '';
}

/**
 * Role fields the app may send. `role` is often the actor's own role ("Admin" /
 * "Super Admin") while the selected chip is in another field.
 *
 * @param array<string, mixed> $req
 * @return list<string>
 */
function fsh_role_candidates(array $req): array
{
    $found = [];
    foreach (['target_role', 'selected_role', 'assign_role', 'role_key', 'role', 'role_name', 'staff_key'] as $key) {
        if (!array_key_exists($key, $req) || is_array($req[$key])) {
            continue;
        }
        $norm = fsh_normalize_target_role((string) $req[$key]);
        if ($norm !== '' && !in_array($norm, $found, true)) {
            $found[] = $norm;
        }
    }
    return $found;
}

/**
 * @param array<string, mixed> $req
 * @param list<string> $assignable
 */
function fsh_pick_target_role(array $req, array $assignable): string
{
    $found = fsh_role_candidates($req);
    foreach ($found as $norm) {
        if (in_array($norm, $assignable, true)) {
            return $norm;
        }
    }
    return $found[0] ?? '';
}

if ($action === '') {
    fsh_json(400, [
        'status' => 'error',
        'message' => 'action required',
        'allowed' => ['my_permissions', 'assign_role', 'request_role', 'respond_role_request', 'remove_role', 'list_staff', 'user_agencies'],
    ]);
}

// Consent actions use numeric identities only. A recipient need not be staff yet.
if (in_array($action, ['assign_role', 'create_staff', 'request_role', 'respond_role_request'], true)) {
    require_once __DIR__ . '/staff_role_request_helper.php';
    try {
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        $result = staff_role_handle_action($conn, $req, $action, $method);
        fsh_json(200, $result);
    } catch (Throwable $e) {
        $code = (int) $e->getCode();
        if (!in_array($code, [400, 401, 403, 404, 405, 409], true)) {
            error_log('staff role consent flow: ' . $e->getMessage());
            fsh_json(500, ['status' => 'error', 'message' => 'Request failed']);
        }
        fsh_json($code, ['status' => 'error', 'message' => $e->getMessage()]);
    }
}

$actor = flutter_staff_require_actor(
    $conn,
    $req,
    ['manager', 'assistant_manager', 'super_admin', 'admin', 'bd'],
    ''
);
$actorUser = $actor['user'];
$actorId = (int) $actorUser['id'];
$actorKey = (string) $actor['staff_key'];
$actorCountry = trim((string) $actor['country']);
$assignable = flutter_staff_assignable_roles($actorKey);
$assignLabels = [];
foreach ($assignable as $k) {
    $assignLabels[$k] = flutter_staff_role_label($k);
}

if ($action === 'my_permissions') {
    $panels = flutter_staff_panels_for_user($conn, $actorId);
    $requestedPanel = strtolower(trim((string) ($req['panel'] ?? $req['actor_role'] ?? '')));
    if ($requestedPanel === 'sub_admin' || $requestedPanel === 'subadmin') {
        $requestedPanel = 'admin';
    }
    $activeFeatures = $panels[$actorKey]['features'] ?? [];
    if ($requestedPanel !== '' && isset($panels[$requestedPanel])) {
        if (empty($panels[$requestedPanel]['visible'])) {
            fsh_json(403, [
                'status' => 'error',
                'message' => 'This panel is not available for your account',
                'panels' => $panels,
            ]);
        }
        $activeFeatures = $panels[$requestedPanel]['features'];
    }
    $featureSet = array_flip($activeFeatures);
    fsh_json(200, [
        'status' => 'success',
        'data' => [
            'actor_user_id' => $actorId,
            'unique_user_id' => (string) ($actorUser['unique_user_id'] ?? ''),
            'role' => flutter_staff_role_label($actorKey),
            'staff_key' => $actorKey,
            'country' => $actorCountry,
            'panel' => $requestedPanel !== '' ? $requestedPanel : $actorKey,
            'features' => array_values($activeFeatures),
            'panels' => $panels,
            'can_create_agency' => isset($featureSet['agency_create']),
            'can_view_agencies' => isset($featureSet['agency_view']),
            'can_change_user_id' => isset($featureSet['change_user_id']),
            'can_create_bd' => isset($featureSet['create_bd']),
            'can_assign_roles' => ($requestedPanel === '' || $requestedPanel === $actorKey) ? $assignable : [],
            'can_assign_labels' => ($requestedPanel === '' || $requestedPanel === $actorKey) ? $assignLabels : [],
            'country_lock' => true,
            'note' => 'Show only features listed for the open panel. Admin, BD, and Host panels do not share actions.',
        ],
    ]);
}

if ($action === 'remove_role') {
    if ($method !== 'POST') {
        fsh_json(405, ['status' => 'error', 'message' => 'POST required']);
    }
    if ($actorKey !== 'assistant_manager') {
        fsh_json(403, ['status' => 'error', 'message' => 'Only Assistant Manager can remove roles']);
    }
    $targetRaw = trim((string) ($req['target_user_id'] ?? ''));
    if ($targetRaw === '' || !ctype_digit($targetRaw)) {
        fsh_json(400, ['status' => 'error', 'message' => 'target_user_id required (numeric users.id)']);
    }
    $targetId = (int) $targetRaw;
    if ($targetId === $actorId) {
        fsh_json(200, ['status' => 'error', 'message' => 'You cannot remove your own role']);
    }
    $target = flutter_staff_load_user_by_numeric_id($conn, $targetId);
    if (!$target) {
        fsh_json(404, ['status' => 'error', 'message' => 'Target user not found']);
    }
    if (!flutter_staff_same_country($actorCountry, (string) ($target['country'] ?? ''))) {
        fsh_json(403, ['status' => 'error', 'message' => 'You can only manage staff in your own country']);
    }
    $targetRole = fsh_normalize_target_role((string) ($req['role'] ?? $req['staff_key'] ?? $req['role_name'] ?? ''));
    $result = flutter_staff_remove_role($conn, $actorId, $actorKey, $targetId, $targetRole);
    if (!$result['ok']) {
        fsh_json((int) $result['http'], ['status' => 'error', 'message' => $result['message']]);
    }
    fsh_json(200, [
        'status' => 'success',
        'message' => $result['message'],
        'data' => [
            'user_id' => $targetId,
            'staff_key' => (string) ($result['staff_key'] ?? $targetRole),
            'removed_by' => $actorId,
            'removed_by_role' => $actorKey,
        ],
    ]);
}

if ($action === 'list_staff') {
    flutter_staff_ensure_assign_schema($conn);
    $wantKeys = $assignable;
    if ($wantKeys === []) {
        fsh_json(200, [
            'status' => 'success',
            'data' => [
                'country' => $actorCountry,
                'staff' => [],
                'total' => 0,
                'filter' => [
                    'assigned_by' => $actorId,
                    'assigned_by_role' => $actorKey,
                    'scope' => 'owned',
                    'country' => $actorCountry,
                ],
            ],
        ]);
    }

    $staff = [];
    $listScope = 'owned';

    // Manager sees every Assistant Manager, Super Admin, Admin, and BD in the country.
    // Each row's diamonds stay on agencies that person created under that hat.
    if ($actorKey === 'manager' && function_exists('flutter_staff_country_staff')) {
        $listScope = 'country';
        $rows = flutter_staff_country_staff($conn, $actorCountry, $wantKeys);
        foreach ($rows as $row) {
            $uid = (int) ($row['user_id'] ?? 0);
            if ($uid <= 0) {
                continue;
            }
            unique_id_attach_display_fields($row, $conn);
            $agencies = flutter_staff_enrich_agencies_list_diamonds(
                $conn,
                flutter_staff_hat_agencies($conn, $uid, (string) ($row['staff_key'] ?? ''))
            );
            $staff[] = [
                'user_id' => $uid,
                'unique_user_id' => (string) ($row['unique_user_id'] ?? ''),
                'name' => (string) ($row['name'] ?? ''),
                'username' => (string) ($row['username'] ?? ''),
                'country' => (string) ($row['country'] ?? ''),
                'profile_url' => (string) ($row['profile_url'] ?? ''),
                'role' => (string) ($row['role'] ?? ''),
                'staff_key' => (string) ($row['staff_key'] ?? ''),
                'assigned_by' => (int) ($row['assigned_by'] ?? 0),
                'assigned_by_role' => (string) ($row['assigned_by_role'] ?? ''),
                'agency_count' => count($agencies),
                'agencies' => $agencies,
            ];
        }
    } else {
        $labels = array_map('flutter_staff_role_label', $wantKeys);
        $placeholders = implode(',', array_fill(0, count($labels), '?'));
        $roleAliases = function_exists('agency_role_aliases') ? agency_role_aliases($actorKey) : [$actorKey];
        $roleAliases = array_values(array_unique(array_filter($roleAliases)));
        if ($roleAliases === []) {
            $roleAliases = [$actorKey];
        }
        $rolePlaceholders = implode(',', array_fill(0, count($roleAliases), '?'));
        // Only staff assigned by this user while wearing this exact role hat.
        $sql = "
            SELECT u.id, u.unique_user_id, u.name, u.username, u.country, u.profile_url,
                   r.name AS role_name, ur.assigned_by, ur.assigned_by_role
            FROM user_roles ur
            INNER JOIN roles r ON r.id = ur.role_id
            INNER JOIN users u ON u.id = ur.user_id
            WHERE r.name IN ($placeholders)
              AND u.country = ?
              AND ur.assigned_by = ?
              AND LOWER(TRIM(IFNULL(ur.assigned_by_role, ''))) IN ($rolePlaceholders)
            ORDER BY r.name ASC, u.id DESC
            LIMIT 500
        ";
        $st = $conn->prepare($sql);
        if ($st) {
            $types = str_repeat('s', count($labels)) . 'si' . str_repeat('s', count($roleAliases));
            $aliasParams = [];
            foreach ($roleAliases as $ra) {
                $aliasParams[] = strtolower($ra);
            }
            $params = array_merge($labels, [$actorCountry, $actorId], $aliasParams);
            $st->bind_param($types, ...$params);
            $st->execute();
            $res = $st->get_result();
            $seen = [];
            while ($row = $res->fetch_assoc()) {
                $uid = (int) $row['id'];
                $roleKey = fsh_normalize_target_role((string) $row['role_name']);
                $pack = $uid . ':' . $roleKey;
                if (isset($seen[$pack])) {
                    continue;
                }
                $seen[$pack] = true;
                $agencies = flutter_staff_enrich_agencies_list_diamonds(
                    $conn,
                    flutter_staff_hat_agencies($conn, $uid, $roleKey)
                );
                unique_id_attach_display_fields($row, $conn);
                $staff[] = [
                    'user_id' => $uid,
                    'unique_user_id' => (string) ($row['unique_user_id'] ?? ''),
                    'name' => (string) ($row['name'] ?? ''),
                    'username' => (string) ($row['username'] ?? ''),
                    'country' => (string) ($row['country'] ?? ''),
                    'profile_url' => (string) ($row['profile_url'] ?? ''),
                    'role' => flutter_staff_role_label($roleKey),
                    'staff_key' => $roleKey,
                    'assigned_by' => (int) ($row['assigned_by'] ?? 0),
                    'assigned_by_role' => (string) ($row['assigned_by_role'] ?? ''),
                    'agency_count' => count($agencies),
                    'agencies' => $agencies,
                ];
            }
            $st->close();
        }
    }

    fsh_json(200, [
        'status' => 'success',
        'data' => [
            'country' => $actorCountry,
            'staff' => $staff,
            'total' => count($staff),
            'filter' => [
                'assigned_by' => $listScope === 'owned' ? $actorId : $actorId,
                'assigned_by_role' => $listScope === 'owned' ? $actorKey : $actorKey,
                'scope' => $listScope,
                'country' => $actorCountry,
            ],
        ],
    ]);
}

if ($action === 'user_agencies') {
    $targetRaw = trim((string) ($req['target_user_id'] ?? $req['user_id'] ?? ''));
    if ($targetRaw === '' || !ctype_digit($targetRaw)) {
        fsh_json(400, ['status' => 'error', 'message' => 'target_user_id required (numeric users.id)']);
    }
    $targetId = (int) $targetRaw;
    $target = flutter_staff_load_user_by_numeric_id($conn, $targetId);
    if (!$target) {
        fsh_json(404, ['status' => 'error', 'message' => 'User not found']);
    }
    if ($targetId !== $actorId && !flutter_staff_same_country($actorCountry, (string) ($target['country'] ?? ''))) {
        fsh_json(403, ['status' => 'error', 'message' => 'You can only view users in your own country']);
    }
    $targetRole = fsh_normalize_target_role((string) ($req['role'] ?? $req['staff_key'] ?? $req['role_name'] ?? ''));
    if ($targetRole === '' && $targetId === $actorId) {
        $targetRole = $actorKey;
    }
    if ($targetRole === '') {
        $roleStmt = $conn->prepare('SELECT r.name FROM user_roles ur INNER JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = ?');
        if ($roleStmt) {
            $roleStmt->bind_param('i', $targetId);
            $roleStmt->execute();
            $roleRes = $roleStmt->get_result();
            while ($roleRow = $roleRes->fetch_assoc()) {
                $mapped = flutter_staff_role_key_from_name((string) ($roleRow['name'] ?? ''));
                if ($mapped !== '') {
                    $targetRole = $mapped;
                    break;
                }
            }
            $roleStmt->close();
        }
    }
    $agencies = flutter_staff_hat_agencies($conn, $targetId, $targetRole);
    $agencies = flutter_staff_enrich_agencies_list_diamonds($conn, $agencies);
    unique_id_attach_display_fields($target, $conn);
    fsh_json(200, [
        'status' => 'success',
        'data' => [
            'user_id' => $targetId,
            'unique_user_id' => (string) ($target['unique_user_id'] ?? ''),
            'name' => (string) ($target['name'] ?? ''),
            'country' => (string) ($target['country'] ?? ''),
            'agency_count' => count($agencies),
            'agencies' => $agencies,
        ],
    ]);
}

fsh_json(400, [
    'status' => 'error',
    'message' => 'Unknown action',
    'allowed' => ['my_permissions', 'assign_role', 'request_role', 'respond_role_request', 'remove_role', 'list_staff', 'user_agencies'],
]);
} catch (Throwable $e) {
    error_log('flutter_staff_hierarchy_api: ' . $e->getMessage());
    http_response_code(200);
    echo json_encode(['status' => 'error', 'message' => 'Request failed'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
