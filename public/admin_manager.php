<?php
// api/admin_manager.php

ob_start();
ini_set('display_errors', 0);
error_reporting(E_ALL);

header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST");
header("Access-Control-Allow-Headers: Content-Type");
header('Content-Type: application/json');

$config_paths = [
    __DIR__ . '/admin/src/config.php',
    __DIR__ . '/admin/config.php',
    __DIR__ . '/config.php',
    '../config.php',
    '../../config.php',
];
$config_loaded = false;

foreach ($config_paths as $path) {
    if (file_exists($path)) {
        include_once $path;
        $config_loaded = true;
        break;
    }
}

ob_clean();

if (!$config_loaded || !isset($conn)) {
    echo json_encode(['status' => 'error', 'message' => 'Database connection failed.']);
    exit;
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/admin/src/admin_session_helper.php';
require_once __DIR__ . '/admin_staff_access_helper.php';

function ensure_admin_active_column(mysqli $conn): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    $res = @$conn->query("SHOW COLUMNS FROM admins LIKE 'is_active'");
    if (!$res || $res->num_rows === 0) {
        @$conn->query("ALTER TABLE admins ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER role");
    }
}

function ensure_admin_creator_column(mysqli $conn): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    $res = @$conn->query("SHOW COLUMNS FROM admins LIKE 'created_by'");
    if (!$res || $res->num_rows === 0) {
        @$conn->query("ALTER TABLE admins ADD COLUMN created_by INT NULL AFTER country");
    }
}

function clear_admin_remember_tokens(mysqli $conn, int $adminId): void
{
    $stmt = $conn->prepare("DELETE FROM remember_tokens WHERE admin_id = ?");
    if ($stmt) {
        $stmt->bind_param("i", $adminId);
        $stmt->execute();
        $stmt->close();
    }
}

function revoke_sub_admin_access(mysqli $conn, int $adminId): void
{
    $stmt = $conn->prepare("UPDATE admins SET is_active = 0, updated_at = NOW() WHERE id = ? AND role IN ('sub_admin', 'assistant_manager', 'cs_team', 'customer_service')");
    if ($stmt) {
        $stmt->bind_param("i", $adminId);
        $stmt->execute();
        $stmt->close();
    }
    clear_admin_remember_tokens($conn, $adminId);
}

ensure_admin_active_column($conn);
ensure_admin_creator_column($conn);

function admin_manager_actor(mysqli $conn): array
{
    $uid = (int) ($_SESSION['user_id'] ?? 0);
    $admin = admin_staff_fetch($conn, $uid);
    if (!$admin) {
        echo json_encode(['status' => 'error', 'message' => 'Login required. Please sign in to admin panel first.']);
        exit;
    }
    return $admin;
}

function admin_manager_can_manage_target(mysqli $conn, array $actor, array $target): bool
{
    $targetRole = strtolower(trim((string) ($target['role'] ?? '')));
    if ($targetRole === 'admin') {
        return false;
    }
    if (admin_staff_is_god($actor)) {
        return true;
    }
    if (!admin_staff_is_country_super($actor)) {
        return $targetRole !== 'super_admin';
    }
    $actorCountry = admin_staff_country($actor);
    $targetCountry = trim((string) ($target['country'] ?? ''));
    if ($actorCountry !== null && strcasecmp($actorCountry, $targetCountry) !== 0) {
        return false;
    }
    return in_array($targetRole, ['sub_admin', 'assistant_manager', 'bd', 'cs_team', 'customer_service'], true);
}

function require_admin_manager_access(mysqli $conn): void
{
    if (empty($_SESSION['user_id'])) {
        echo json_encode(['status' => 'error', 'message' => 'Login required. Please sign in to admin panel first.']);
        exit;
    }
    $uid = (int) $_SESSION['user_id'];
    $admin = admin_staff_fetch($conn, $uid);
    if (!$admin || (isset($admin['is_active']) && (int) $admin['is_active'] === 0)) {
        echo json_encode(['status' => 'error', 'message' => 'Login required. Please sign in to admin panel first.']);
        exit;
    }
    if (admin_staff_is_god($admin)) {
        return;
    }
    if (!admin_staff_has_key($conn, $admin, 'sub_admin_manage')) {
        echo json_encode(['status' => 'error', 'message' => 'You do not have role management permission.']);
        exit;
    }
}

$action = $_POST['action'] ?? '';

if ($action !== '') {
    require_admin_manager_access($conn);
}

// --- 1. CREATE SUB ADMIN ---
if ($action === 'create_sub_admin') {
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');
    $country  = $_POST['country'] ?? 'Global';
    $permissions = admin_sanitize_permissions($_POST['create_permissions'] ?? $_POST['permissions'] ?? []);

    if (empty($username) || empty($password)) {
        echo json_encode(['status' => 'error', 'message' => 'Username and Password are required']);
        exit;
    }

    $stmt = $conn->prepare("SELECT id FROM admins WHERE username = ?");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $stmt->store_result();

    if ($stmt->num_rows > 0) {
        echo json_encode(['status' => 'error', 'message' => 'Username already exists']);
        exit;
    }
    $stmt->close();

    $hashed_pass = password_hash($password, PASSWORD_DEFAULT);
    $requestedRole = trim($_POST['role'] ?? 'sub_admin');
    $actor = admin_manager_actor($conn);
    $permissions = admin_clamp_permissions_to_actor($permissions, admin_actor_permission_set($conn, $actor));
    $allowedRoles = ['sub_admin', 'assistant_manager', 'bd', 'cs_team', 'customer_service'];
    if (admin_staff_is_god($actor)) {
        $allowedRoles[] = 'super_admin';
    }
    $role = in_array($requestedRole, $allowedRoles, true) ? $requestedRole : 'sub_admin';
    $actorCountry = admin_staff_country($actor);
    if ($actorCountry !== null) {
        $country = $actorCountry;
    }
    $is_active = 1;

    // Save only the permissions selected in the form.
    // Role floors (AM / country super / BD) still apply at login via admin_staff_builtin_keys.
    // sub_admin has no floor — assigned keys only.

    $createdBy = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    $stmt = $conn->prepare("INSERT INTO admins (username, password, country, created_by, role, is_active) VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("sssisi", $username, $hashed_pass, $country, $createdBy, $role, $is_active);

    if ($stmt->execute()) {
        $new_admin_id = $conn->insert_id;

        $logged_by = $_SESSION['user_id'] ?? null;
        if ($logged_by) {
            $log_stmt = $conn->prepare("INSERT INTO admin_logs (admin_id, action, target_user_id, old_value, new_value, created_at) VALUES (?, 'create_sub_admin', ?, '', ?, NOW())");
            $log_stmt->bind_param("iis", $logged_by, $new_admin_id, $username);
            $log_stmt->execute();
            $log_stmt->close();
        }

        if (!empty($permissions)) {
            $perm_stmt = $conn->prepare("INSERT INTO admin_permissions (admin_id, permission_key) VALUES (?, ?)");
            foreach ($permissions as $perm) {
                $perm_stmt->bind_param("is", $new_admin_id, $perm);
                $perm_stmt->execute();
            }
            $perm_stmt->close();
        }

        echo json_encode([
            'status' => 'success',
            'message' => 'Staff role created successfully. Status: ON — they can login now.',
            'username' => $username,
            'login_url' => (isset($_SERVER['HTTP_HOST']) ? ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . '/admin/login/' : ''),
            'admin_id' => $new_admin_id,
            'permissions_count' => is_array($permissions) ? count($permissions) : 0,
        ]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'DB Error: ' . $conn->error]);
    }
    exit;

// --- 2. FETCH ALL SUB ADMINS ---
} elseif ($action === 'fetch_admins') {
    $actor = admin_manager_actor($conn);
    $actorCountry = admin_staff_country($actor);
    if ($actorCountry !== null) {
        $stmt = $conn->prepare("SELECT id, username, country, role, is_active, created_at FROM admins WHERE country = ? AND role != 'admin' ORDER BY id DESC");
        $stmt->bind_param('s', $actorCountry);
        $stmt->execute();
        $result = $stmt->get_result();
    } else {
        $sql = "SELECT id, username, country, role, is_active, created_at FROM admins ORDER BY id DESC";
        $result = $conn->query($sql);
    }

    $admins = [];
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $row['is_active'] = isset($row['is_active']) ? (int) $row['is_active'] : 1;
            $perm_sql = "SELECT permission_key FROM admin_permissions WHERE admin_id = " . (int) $row['id'];
            $perm_res = $conn->query($perm_sql);
            $perms = [];
            if ($perm_res) {
                while ($p = $perm_res->fetch_assoc()) {
                    $perms[] = $p['permission_key'];
                }
            }
            $row['permissions'] = implode(", ", array_map('ucwords', array_map(function ($v) {
                return str_replace('_', ' ', $v);
            }, $perms)));
            $admins[] = $row;
        }
    }
    echo json_encode(['status' => 'success', 'data' => $admins]);
    exit;

// --- 3. GET SINGLE ADMIN DETAILS ---
} elseif ($action === 'get_admin_details') {
    $id = intval($_POST['id'] ?? 0);

    if ($id == 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid ID']);
        exit;
    }

    $stmt = $conn->prepare("SELECT id, username, country, role, is_active FROM admins WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();

    if (!$user) {
        echo json_encode(['status' => 'error', 'message' => 'User not found']);
        exit;
    }
    $actor = admin_manager_actor($conn);
    if (!admin_manager_can_manage_target($conn, $actor, $user) && !admin_staff_is_god($actor)) {
        echo json_encode(['status' => 'error', 'message' => 'Access denied for this admin']);
        exit;
    }

    $user['is_active'] = isset($user['is_active']) ? (int) $user['is_active'] : 1;

    $p_stmt = $conn->prepare("SELECT permission_key FROM admin_permissions WHERE admin_id = ?");
    $p_stmt->bind_param("i", $id);
    $p_stmt->execute();
    $p_res = $p_stmt->get_result();
    $perms = [];
    while ($row = $p_res->fetch_assoc()) {
        $perms[] = $row['permission_key'];
    }

    $user['permissions'] = $perms;
    echo json_encode(['status' => 'success', 'data' => $user]);
    exit;

// --- 4. UPDATE SUB ADMIN ---
} elseif ($action === 'update_sub_admin') {
    $id = intval($_POST['id'] ?? 0);
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');
    $country  = $_POST['country'] ?? 'Global';
    $permissions = admin_sanitize_permissions($_POST['permissions'] ?? []);
    $actor = admin_manager_actor($conn);
    $existingPerms = [];
    $exStmt = $conn->prepare('SELECT permission_key FROM admin_permissions WHERE admin_id = ?');
    if ($exStmt) {
        $exStmt->bind_param('i', $id);
        $exStmt->execute();
        $exRes = $exStmt->get_result();
        while ($exRow = $exRes->fetch_assoc()) {
            $existingPerms[] = (string) ($exRow['permission_key'] ?? '');
        }
        $exStmt->close();
    }
    $permissions = admin_merge_permissions_for_update(
        $existingPerms,
        $permissions,
        admin_actor_permission_set($conn, $actor)
    );

    if ($id == 0 || empty($username)) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid ID or Username']);
        exit;
    }

    $check = $conn->query("SELECT role, country FROM admins WHERE id = $id");
    $row = $check ? $check->fetch_assoc() : null;
    $actor = admin_manager_actor($conn);
    if ($row && !admin_manager_can_manage_target($conn, $actor, $row)) {
        echo json_encode(['status' => 'error', 'message' => 'Cannot edit this admin']);
        exit;
    }
    $actorCountry = admin_staff_country($actor);
    if ($actorCountry !== null) {
        $country = $actorCountry;
    }

    $passwordChanged = false;
    if (!empty($password)) {
        $hashed = password_hash($password, PASSWORD_DEFAULT);
        // Password change also suspends access until turned ON again
        $stmt = $conn->prepare("UPDATE admins SET username = ?, password = ?, country = ?, is_active = 0, updated_at = NOW() WHERE id = ?");
        $stmt->bind_param("sssi", $username, $hashed, $country, $id);
        $passwordChanged = true;
    } else {
        $stmt = $conn->prepare("UPDATE admins SET username = ?, country = ? WHERE id = ?");
        $stmt->bind_param("ssi", $username, $country, $id);
    }

    if ($stmt->execute()) {
        if ($passwordChanged) {
            clear_admin_remember_tokens($conn, $id);
        }

        $logged_by = $_SESSION['user_id'] ?? null;
        if ($logged_by) {
            $new_perms_str = !empty($permissions) ? implode(', ', $permissions) : 'none';
            $log_action = $passwordChanged ? 'password_change_suspend_staff_role' : 'update_sub_admin';
            $log_stmt = $conn->prepare("INSERT INTO admin_logs (admin_id, action, target_user_id, old_value, new_value, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
            $log_stmt->bind_param("isiss", $logged_by, $log_action, $id, $username, $new_perms_str);
            $log_stmt->execute();
            $log_stmt->close();
        }

        $conn->query("DELETE FROM admin_permissions WHERE admin_id = $id");

        if (!empty($permissions)) {
            $perm_stmt = $conn->prepare("INSERT INTO admin_permissions (admin_id, permission_key) VALUES (?, ?)");
            foreach ($permissions as $perm) {
                $perm_stmt->bind_param("is", $id, $perm);
                $perm_stmt->execute();
            }
            $perm_stmt->close();
        }

        $msg = $passwordChanged
            ? 'Password updated. Staff access is now suspended until you turn it ON again.'
            : 'User updated successfully!';
        echo json_encode(['status' => 'success', 'message' => $msg]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Update failed: ' . $conn->error]);
    }
    exit;

 // --- 5. TOGGLE ON/OFF ---
} elseif ($action === 'toggle_admin') {
    $id = intval($_POST['id'] ?? 0);
    $is_active = isset($_POST['is_active']) ? (int) $_POST['is_active'] : -1;

    if ($id <= 0 || ($is_active !== 0 && $is_active !== 1)) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid request']);
        exit;
    }

    $check = $conn->prepare("SELECT role, username, country FROM admins WHERE id = ?");
    $check->bind_param("i", $id);
    $check->execute();
    $row = $check->get_result()->fetch_assoc();
    $check->close();

    if (!$row) {
        echo json_encode(['status' => 'error', 'message' => 'User not found']);
        exit;
    }
    $actor = admin_manager_actor($conn);
    if (!admin_manager_can_manage_target($conn, $actor, $row)) {
        echo json_encode(['status' => 'error', 'message' => 'Cannot change this admin status']);
        exit;
    }

    $stmt = $conn->prepare("UPDATE admins SET is_active = ?, updated_at = NOW() WHERE id = ?");
    $stmt->bind_param("ii", $is_active, $id);
    if ($stmt->execute()) {
        if ($is_active === 0) {
            clear_admin_remember_tokens($conn, $id);
        }
        $logged_by = $_SESSION['user_id'] ?? null;
        if ($logged_by) {
            $state = $is_active ? 'on' : 'off';
            $log_stmt = $conn->prepare("INSERT INTO admin_logs (admin_id, action, target_user_id, old_value, new_value, created_at) VALUES (?, 'toggle_sub_admin', ?, ?, ?, NOW())");
            $uname = $row['username'];
            $log_stmt->bind_param("iiss", $logged_by, $id, $uname, $state);
            $log_stmt->execute();
            $log_stmt->close();
        }
        echo json_encode([
            'status' => 'success',
            'message' => $is_active ? 'Staff access turned ON.' : 'Staff access turned OFF (suspended).',
            'is_active' => $is_active,
        ]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Toggle failed']);
    }
    exit;

// --- 6. DELETE / SUSPEND ADMIN (soft) ---
} elseif ($action === 'delete_admin') {
    $id = intval($_POST['id'] ?? 0);

    if ($id == 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid ID']);
        exit;
    }

    $check = $conn->query("SELECT role, username, country FROM admins WHERE id = $id");
    $row = $check ? $check->fetch_assoc() : null;
    $actor = admin_manager_actor($conn);

    if ($row && !admin_manager_can_manage_target($conn, $actor, $row)) {
        echo json_encode(['status' => 'error', 'message' => 'Cannot suspend this admin']);
        exit;
    }

    $target_username = $row ? $row['username'] : 'unknown';

    // Soft suspend so login can show policy message
    revoke_sub_admin_access($conn, $id);

    $logged_by = $_SESSION['user_id'] ?? null;
    if ($logged_by) {
        $log_stmt = $conn->prepare("INSERT INTO admin_logs (admin_id, action, target_user_id, old_value, new_value, created_at) VALUES (?, 'delete_sub_admin', ?, ?, 'suspended', NOW())");
        $log_stmt->bind_param("iis", $logged_by, $id, $target_username);
        $log_stmt->execute();
        $log_stmt->close();
    }
    echo json_encode(['status' => 'success', 'message' => 'Staff account suspended (access revoked).']);
    exit;
} else {
    echo json_encode(['status' => 'error', 'message' => 'Invalid Action']);
    exit;
}
?>
