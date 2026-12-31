<?php
include 'config.php';
require_once __DIR__ . '/user_role_helper.php';
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

user_role_ensure_schema($conn);
user_role_seed_default_pngs($conn);

$raw = file_get_contents('php://input');
$json = json_decode($raw ?: '', true);
if (is_array($json)) {
    $_POST = array_merge($_POST, $json);
    $_REQUEST = array_merge($_REQUEST, $json);
}
$action = trim((string) ($_GET['action'] ?? $_POST['action'] ?? ''));

function jok($m, $x = [])
{
    return json_encode(['status' => 'success', 'message' => $m] + $x, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}
function jerr($m)
{
    return json_encode(['status' => 'error', 'message' => $m]);
}

function role_api_attach_tags(mysqli $conn, array &$users): void
{
    if (!$users) {
        return;
    }
    $ids = [];
    foreach ($users as $u) {
        $id = (int) ($u['id'] ?? $u['user_id'] ?? 0);
        if ($id > 0) {
            $ids[] = $id;
        }
    }
    $ids = array_values(array_unique($ids));
    if (!$ids) {
        return;
    }
    $in = implode(',', $ids);
    $map = [];
    $res = $conn->query("SELECT user_id, tag_name FROM user_tags WHERE user_id IN ($in) ORDER BY id DESC");
    while ($res && ($row = $res->fetch_assoc())) {
        $map[(int) $row['user_id']][] = (string) ($row['tag_name'] ?? '');
    }
    foreach ($users as &$u) {
        $uid = (int) ($u['id'] ?? $u['user_id'] ?? 0);
        $u['tags'] = $map[$uid] ?? [];
    }
    unset($u);
}

function role_save_asset(mysqli $conn, int $roleId, string $type, string $fileKey): ?string
{
    if (!isset($_FILES[$fileKey]) || $_FILES[$fileKey]['error'] !== UPLOAD_ERR_OK) {
        return null;
    }
    $ext = strtolower(pathinfo($_FILES[$fileKey]['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['png', 'jpg', 'jpeg', 'gif', 'svg', 'svga', 'webp'], true)) {
        return null;
    }
    $dir = __DIR__ . '/uploads/roles/';
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $fn = 'role_' . $type . '_' . $roleId . '_' . time() . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
    if (!move_uploaded_file($_FILES[$fileKey]['tmp_name'], $dir . $fn)) {
        return null;
    }
    $url = 'uploads/roles/' . $fn;
    $old = $conn->query("SELECT asset_url FROM role_assets WHERE role_id = {$roleId} AND asset_type = '" . $conn->real_escape_string($type) . "'");
    if ($old && ($or = $old->fetch_assoc())) {
        $p = __DIR__ . '/' . $or['asset_url'];
        if (is_file($p)) {
            @unlink($p);
        }
        $conn->query("DELETE FROM role_assets WHERE role_id = {$roleId} AND asset_type = '" . $conn->real_escape_string($type) . "'");
    }
    $stmt = $conn->prepare('INSERT INTO role_assets (role_id, asset_type, asset_url) VALUES (?, ?, ?)');
    $stmt->bind_param('iss', $roleId, $type, $url);
    $stmt->execute();
    $stmt->close();
    return $url;
}

function role_set_asset_path(mysqli $conn, int $roleId, string $type, string $relPath): void
{
    $relPath = str_replace('\\', '/', $relPath);
    $conn->query("DELETE FROM role_assets WHERE role_id = {$roleId} AND asset_type = '" . $conn->real_escape_string($type) . "'");
    $stmt = $conn->prepare('INSERT INTO role_assets (role_id, asset_type, asset_url) VALUES (?, ?, ?)');
    $stmt->bind_param('iss', $roleId, $type, $relPath);
    $stmt->execute();
    $stmt->close();
}

try {
    switch ($action) {
        case 'create':
            $name = trim((string) ($_POST['name'] ?? ''));
            if ($name === '') {
                exit(jerr('Name required'));
            }
            $stmt = $conn->prepare('INSERT INTO roles (name) VALUES (?)');
            $stmt->bind_param('s', $name);
            $stmt->execute();
            $rid = (int) $stmt->insert_id;
            $stmt->close();
            foreach (['png' => 'png', 'frame' => 'frame', 'badge' => 'badge', 'tag' => 'tag'] as $key => $type) {
                role_save_asset($conn, $rid, $type, $key);
            }
            if (!empty($_FILES['png']['tmp_name']) && empty($_FILES['badge']['tmp_name'])) {
                $png = $conn->query("SELECT asset_url FROM role_assets WHERE role_id = {$rid} AND asset_type = 'png' LIMIT 1");
                if ($png && ($p = $png->fetch_assoc())) {
                    role_set_asset_path($conn, $rid, 'badge', $p['asset_url']);
                }
            }
            echo jok('Created', ['id' => $rid, 'name' => $name]);
            break;

        case 'update':
            $id = (int) ($_POST['id'] ?? $_POST['role_id'] ?? 0);
            $name = trim((string) ($_POST['name'] ?? ''));
            if ($id <= 0) {
                exit(jerr('Required'));
            }
            if ($name !== '') {
                $stmt = $conn->prepare('UPDATE roles SET name = ? WHERE id = ?');
                $stmt->bind_param('si', $name, $id);
                $stmt->execute();
                $stmt->close();
            }
            foreach (['png' => 'png', 'frame' => 'frame', 'badge' => 'badge', 'tag' => 'tag'] as $key => $type) {
                role_save_asset($conn, $id, $type, $key);
            }
            echo jok('Updated');
            break;

        case 'set_png':
            $id = (int) ($_POST['id'] ?? $_POST['role_id'] ?? 0);
            if ($id <= 0) {
                exit(jerr('role_id required'));
            }
            $saved = role_save_asset($conn, $id, 'png', 'png');
            if ($saved === null) {
                $saved = role_save_asset($conn, $id, 'png', 'file');
            }
            if ($saved === null) {
                exit(jerr('PNG file required (field: png)'));
            }
            role_set_asset_path($conn, $id, 'badge', $saved);
            echo jok('PNG saved', ['role_id' => $id, 'role_image_url' => user_role_abs_url($saved)]);
            break;

        case 'delete':
            $id = (int) ($_POST['id'] ?? $_GET['id'] ?? 0);
            if ($id <= 0) {
                exit(jerr('Required'));
            }
            $a = $conn->query("SELECT asset_url FROM role_assets WHERE role_id = {$id}");
            while ($a && ($r = $a->fetch_assoc())) {
                $p = __DIR__ . '/' . $r['asset_url'];
                if (is_file($p)) {
                    @unlink($p);
                }
            }
            $delRoleName = '';
            $delRoleRes = $conn->query("SELECT name FROM roles WHERE id = {$id} LIMIT 1");
            if ($delRoleRes && ($delRoleRow = $delRoleRes->fetch_assoc())) {
                $delRoleName = (string) ($delRoleRow['name'] ?? '');
            }
            $affectedUids = [];
            $affRes = $conn->query("SELECT DISTINCT user_id FROM user_roles WHERE role_id = {$id}");
            while ($affRes && ($affRow = $affRes->fetch_assoc())) {
                $affectedUids[] = (int) ($affRow['user_id'] ?? 0);
            }
            $conn->query("DELETE FROM role_assets WHERE role_id = {$id}");
            $conn->query("DELETE FROM user_roles WHERE role_id = {$id}");
            $conn->query("DELETE FROM roles WHERE id = {$id}");
            if ($delRoleName !== '' && $affectedUids) {
                try {
                    if (!function_exists('user_tag_remove_staff_role') && is_file(__DIR__ . '/user_tag_helper.php')) {
                        require_once __DIR__ . '/user_tag_helper.php';
                    }
                    if (function_exists('user_tag_remove_staff_role')) {
                        foreach ($affectedUids as $affectedUid) {
                            if ($affectedUid > 0) {
                                user_tag_remove_staff_role($conn, $affectedUid, $delRoleName);
                            }
                        }
                    }
                } catch (Throwable $tagErr) {
                    error_log('role_api delete tag sync error: ' . $tagErr->getMessage());
                }
            }
            echo jok('Deleted');
            break;

        case 'list':
            $res = $conn->query("SELECT r.*, " . user_role_asset_select_sql('r') . ", (SELECT COUNT(*) FROM user_roles WHERE role_id = r.id) AS assigned_users FROM roles r ORDER BY r.id ASC");
            $list = [];
            while ($res && ($row = $res->fetch_assoc())) {
                $fmt = user_role_format_row($row);
                $fmt['assigned_users'] = (int) ($row['assigned_users'] ?? 0);
                $list[] = $fmt;
            }
            echo jok('OK', ['roles' => $list]);
            break;

        case 'get':
            $id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
            if ($id <= 0) {
                exit(jerr('Required'));
            }
            $res = $conn->query("SELECT r.*, " . user_role_asset_select_sql('r') . " FROM roles r WHERE r.id = {$id} LIMIT 1");
            $r = $res ? $res->fetch_assoc() : null;
            if (!$r) {
                exit(jerr('Not found'));
            }
            echo jok('OK', ['role' => user_role_format_row($r)]);
            break;

        case 'assign':
        case 'set_user_role':
            $uid = (int) ($_POST['user_id'] ?? $_GET['user_id'] ?? 0);
            $rid = (int) ($_POST['role_id'] ?? $_GET['role_id'] ?? 0);
            if ($uid <= 0 || $rid <= 0) {
                exit(jerr('user_id and role_id required'));
            }
            $chk = $conn->prepare('SELECT id FROM users WHERE id = ? OR unique_user_id = ? LIMIT 1');
            $uidStr = (string) $uid;
            $chk->bind_param('is', $uid, $uidStr);
            $chk->execute();
            $u = $chk->get_result()->fetch_assoc();
            $chk->close();
            if (!$u) {
                exit(jerr('User not found'));
            }
            $uid = (int) $u['id'];
            $stmt = $conn->prepare('INSERT IGNORE INTO user_roles (user_id, role_id) VALUES (?, ?)');
            $stmt->bind_param('ii', $uid, $rid);
            $stmt->execute();
            $added = $stmt->affected_rows > 0;
            $stmt->close();
            $roles = user_role_fetch_for_user($conn, $uid);
            try {
                if (!function_exists('user_tag_sync_staff_role') && is_file(__DIR__ . '/user_tag_helper.php')) {
                    require_once __DIR__ . '/user_tag_helper.php';
                }
                if (function_exists('user_tag_sync_staff_role')) {
                    $syncRoleName = '';
                    foreach ($roles as $rItem) {
                        if ((int) ($rItem['id'] ?? 0) === $rid) {
                            $syncRoleName = (string) ($rItem['name'] ?? '');
                            break;
                        }
                    }
                    if ($syncRoleName === '') {
                        $rNameStmt = $conn->prepare('SELECT name FROM roles WHERE id = ? LIMIT 1');
                        if ($rNameStmt) {
                            $rNameStmt->bind_param('i', $rid);
                            $rNameStmt->execute();
                            if ($rNameRow = $rNameStmt->get_result()->fetch_assoc()) {
                                $syncRoleName = (string) ($rNameRow['name'] ?? '');
                            }
                            $rNameStmt->close();
                        }
                    }
                    if ($syncRoleName !== '') {
                        user_tag_sync_staff_role($conn, $uid, $syncRoleName);
                    }
                }
            } catch (Throwable $tagErr) {
                error_log('role_api assign tag sync error: ' . $tagErr->getMessage());
            }
            if ($added) {
                try {
                    require_once __DIR__ . '/admin_notification_helper.php';
                    $roleName = 'Staff';
                    foreach ($roles as $rItem) {
                        if ((int)($rItem['id'] ?? 0) === $rid) {
                            $roleName = (string)($rItem['name'] ?? 'Staff');
                            break;
                        }
                    }
                    if (function_exists('admin_notify_staff_role_assigned')) {
                        admin_notify_staff_role_assigned($conn, $uid, $roleName, $rid, (int)($_SESSION['user_id'] ?? 0));
                    }
                } catch (Throwable $notifErr) {
                    error_log('role_api assign notification error: ' . $notifErr->getMessage());
                }
            }
            echo jok($added ? 'Assigned' : 'Already assigned', [
                'user_id' => $uid,
                'role_id' => $rid,
                'roles' => $roles,
                'role_image_url' => $roles[0]['role_image_url'] ?? null,
            ]);
            break;

        case 'unassign':
            $uid = (int) ($_POST['user_id'] ?? 0);
            $rid = (int) ($_POST['role_id'] ?? 0);
            if ($uid <= 0 || $rid <= 0) {
                exit(jerr('Required'));
            }
            $roleName = 'Staff';
            $rChk = $conn->prepare('SELECT name FROM roles WHERE id = ? LIMIT 1');
            if ($rChk) {
                $rChk->bind_param('i', $rid);
                $rChk->execute();
                if ($rRow = $rChk->get_result()->fetch_assoc()) {
                    $roleName = (string)($rRow['name'] ?? 'Staff');
                }
                $rChk->close();
            }
            $stmt = $conn->prepare('DELETE FROM user_roles WHERE user_id = ? AND role_id = ?');
            $stmt->bind_param('ii', $uid, $rid);
            $stmt->execute();
            $stmt->close();
            try {
                if (!function_exists('user_tag_remove_staff_role') && is_file(__DIR__ . '/user_tag_helper.php')) {
                    require_once __DIR__ . '/user_tag_helper.php';
                }
                if (function_exists('user_tag_remove_staff_role') && $roleName !== '') {
                    user_tag_remove_staff_role($conn, $uid, $roleName);
                }
            } catch (Throwable $tagErr) {
                error_log('role_api unassign tag sync error: ' . $tagErr->getMessage());
            }
            try {
                require_once __DIR__ . '/admin_notification_helper.php';
                if (function_exists('admin_notify_staff_role_unassigned')) {
                    admin_notify_staff_role_unassigned($conn, $uid, $roleName, (int)($_SESSION['user_id'] ?? 0));
                }
            } catch (Throwable $notifErr) {
                error_log('role_api unassign notification error: ' . $notifErr->getMessage());
            }
            echo jok('Unassigned', ['roles' => user_role_fetch_for_user($conn, $uid)]);
            break;

        case 'user_roles':
            $uid = (int) ($_GET['user_id'] ?? $_POST['user_id'] ?? 0);
            if ($uid <= 0) {
                exit(jerr('user_id required'));
            }
            $user = $conn->prepare('SELECT id FROM users WHERE id = ? OR unique_user_id = ? ORDER BY (id = ?) DESC LIMIT 1');
            $uidStr = (string) $uid;
            $user->bind_param('isi', $uid, $uidStr, $uid);
            $user->execute();
            $urow = $user->get_result()->fetch_assoc();
            $user->close();
            if (!$urow) {
                exit(jerr('User not found'));
            }
            $uid = (int) $urow['id'];
            $roles = user_role_fetch_for_user($conn, $uid);

            // Also seed Agency role if user owns an agency so Android gets it via role_api
            if (is_file(__DIR__ . '/agency_user_info_helper.php')) {
                require_once __DIR__ . '/agency_user_info_helper.php';
                $agInfo = agency_user_info($conn, $uid);
                if (!empty($agInfo['has_agency']) && !empty($agInfo['agency_tag_url'])) {
                    $hasAgency = false;
                    foreach ($roles as $r) {
                        if (strcasecmp((string)($r['name'] ?? ''), 'Agency') === 0) {
                            $hasAgency = true;
                            break;
                        }
                    }
                    if (!$hasAgency) {
                        $tagUrl = $agInfo['agency_tag_url'];
                        $roles[] = [
                            'id' => 999901,
                            'role_id' => 999901,
                            'name' => 'Agency',
                            'role_name' => 'Agency',
                            'role_image_url' => $tagUrl,
                            'role_png' => null,
                            'tag_url' => $tagUrl,
                            'badge_url' => null,
                            'frame_url' => null,
                            'assets' => [
                                ['asset_type' => 'tag', 'asset_url' => $tagUrl]
                            ],
                        ];
                    }
                }
            }

            echo jok('OK', [
                'user_id' => $uid,
                'roles' => $roles,
                'role_name' => $roles[0]['name'] ?? null,
                'role_image_url' => $roles[0]['role_image_url'] ?? null,
            ]);
            break;

        case 'users_list':
            $s = $conn->real_escape_string((string) ($_GET['search'] ?? ''));
            $wh = $s !== '' ? "WHERE u.id LIKE '%$s%' OR u.username LIKE '%$s%' OR u.name LIKE '%$s%' OR u.unique_user_id LIKE '%$s%'" : '';
            $res = $conn->query("SELECT u.id, u.username, u.name, u.unique_user_id, u.profile_url, u.country FROM users u $wh ORDER BY u.id DESC LIMIT 100");
            $users = [];
            while ($res && ($row = $res->fetch_assoc())) {
                user_role_attach_to_user($conn, $row);
                $users[] = $row;
            }
            role_api_attach_tags($conn, $users);
            echo jok('OK', ['users' => $users]);
            break;

        /** Users assigned to a role (App Administrator filter). */
        case 'role_users':
            $rid = (int) ($_GET['role_id'] ?? $_POST['role_id'] ?? 0);
            $s = trim((string) ($_GET['search'] ?? $_POST['search'] ?? ''));
            if ($rid <= 0) {
                exit(jerr('role_id required'));
            }
            $roleRes = $conn->query("SELECT r.*, " . user_role_asset_select_sql('r') . ", (SELECT COUNT(*) FROM user_roles WHERE role_id = r.id) AS assigned_users FROM roles r WHERE r.id = {$rid} LIMIT 1");
            $roleRow = $roleRes ? $roleRes->fetch_assoc() : null;
            if (!$roleRow) {
                exit(jerr('Role not found'));
            }
            $roleFmt = user_role_format_row($roleRow);
            $roleFmt['assigned_users'] = (int) ($roleRow['assigned_users'] ?? 0);

            $sql = "
                SELECT u.id, u.username, u.name, u.unique_user_id, u.profile_url, u.country, u.email, u.phone
                FROM user_roles ur
                INNER JOIN users u ON u.id = ur.user_id
                WHERE ur.role_id = ?
            ";
            $types = 'i';
            $params = [$rid];
            if ($s !== '') {
                $like = '%' . $s . '%';
                $sql .= " AND (CAST(u.id AS CHAR) LIKE ? OR u.username LIKE ? OR u.name LIKE ? OR CAST(u.unique_user_id AS CHAR) LIKE ?)";
                $types .= 'ssss';
                $params = array_merge($params, [$like, $like, $like, $like]);
            }
            $sql .= ' ORDER BY ur.id DESC LIMIT 500';
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                exit(jerr('Query failed'));
            }
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $res = $stmt->get_result();
            $users = [];
            while ($row = $res->fetch_assoc()) {
                user_role_attach_to_user($conn, $row);
                $users[] = [
                    'id' => (int) $row['id'],
                    'user_id' => (int) $row['id'],
                    'username' => $row['username'] ?? null,
                    'name' => $row['name'] ?? null,
                    'unique_user_id' => $row['unique_user_id'] ?? null,
                    'profile_url' => $row['profile_url'] ?? null,
                    'country' => $row['country'] ?? null,
                    'email' => $row['email'] ?? null,
                    'phone' => $row['phone'] ?? null,
                    'role_name' => $row['role_name'] ?? null,
                    'roles' => $row['roles'] ?? [],
                    'role_image_url' => $row['role_image_url'] ?? null,
                    'role_png' => $row['role_png'] ?? null,
                    'assigned_roles' => $row['assigned_roles'] ?? '-',
                    'tags' => [],
                ];
            }
            $stmt->close();
            role_api_attach_tags($conn, $users);
            echo jok('OK', [
                'role' => $roleFmt,
                'role_id' => $rid,
                'count' => count($users),
                'users' => $users,
            ]);
            break;

        default:
            echo jerr('Invalid action');
    }
} catch (Exception $e) {
    echo jerr($e->getMessage());
}
