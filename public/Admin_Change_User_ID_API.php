<?php
/**
 * ADMIN CHANGE USER ID API
 * Panel: admin_id = admins.id
 * Flutter Bearer: admin_id / actor_user_id = APP staff user_id (Manager / Super Admin / Admin / AM)
 */
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

try {
include 'config.php';
require_once __DIR__ . '/unique_id_history_helpers.php';
require_once __DIR__ . '/user_follow_helper.php';
require_once __DIR__ . '/admin_staff_access_helper.php';
require_once __DIR__ . '/flutter_staff_helper.php';

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

$raw = file_get_contents('php://input');
$json = (array) json_decode($raw ?: '{}', true);
$req = array_merge($_GET, $_POST, $json);

unique_user_id_ensure_varchar($conn);

$new_unique_id = unique_id_normalize(
    $req['new_unique_id'] ?? $req['newUniqueId'] ?? $req['unique_id'] ?? $req['uniqueId'] ?? $req['new_id'] ?? ''
);
$actorAppId = (int) ($req['actor_user_id'] ?? $req['super_admin_user_id'] ?? $req['admin_user_id'] ?? 0);
$postedAdminId = (int) ($req['admin_id'] ?? 0);

$flutterActor = null;
$admin_id = 0;
$logAdminId = 0;

if (flutter_staff_bearer_ok() && ($actorAppId > 0 || $postedAdminId > 0)) {
    $req['admin_id'] = $postedAdminId > 0 ? $postedAdminId : $actorAppId;
    if ($actorAppId > 0) {
        $req['actor_user_id'] = $actorAppId;
    }
    $flutterActor = flutter_staff_require_actor(
        $conn,
        $req,
        ['manager', 'super_admin', 'admin', 'assistant_manager'],
        'change_user_id'
    );
    $admin_id = (int) $flutterActor['user']['id'];
    $logAdminId = $admin_id;
} else {
    $admin_id = admin_staff_resolve_id($postedAdminId);
    $logAdminId = $admin_id;
}

$rawTarget = '';
foreach (['target_user_id', 'targetUserId'] as $k) {
    $v = trim((string) ($req[$k] ?? ''));
    if ($v !== '') {
        $rawTarget = $v;
        break;
    }
}
if ($rawTarget === '') {
    $uidField = trim((string) ($req['user_id'] ?? $req['userId'] ?? ''));
    if ($uidField !== '' && (string) $admin_id !== $uidField) {
        $rawTarget = $uidField;
    } else {
        $oldUid = trim((string) ($req['old_unique_id'] ?? $req['unique_user_id'] ?? $req['uniqueUserId'] ?? ''));
        if ($oldUid !== '' && $oldUid !== $new_unique_id) {
            $rawTarget = $oldUid;
        } elseif ($uidField !== '') {
            $rawTarget = $uidField;
        }
    }
}

$user_id = 0;
if (ctype_digit($rawTarget)) {
    $targetInt = (int) $rawTarget;
    $chkPk = $conn->prepare('SELECT id FROM users WHERE id = ? LIMIT 1');
    if ($chkPk) {
        $chkPk->bind_param('i', $targetInt);
        $chkPk->execute();
        if ($chkPk->get_result()->fetch_assoc()) {
            $user_id = $targetInt;
        }
        $chkPk->close();
    }
}
if ($user_id <= 0) {
    $user_id = unique_id_resolve_user_id($conn, $rawTarget);
}

if ($flutterActor !== null && $user_id > 0) {
    flutter_staff_require_target_country($conn, $flutterActor['country'], $user_id);
}

if ($admin_id <= 0 || $new_unique_id === '') {
    echo json_encode(['status' => 'error', 'message' => 'Missing required fields: admin_id (or actor_user_id), user_id, new_unique_id']);
    exit;
}
if ($user_id <= 0) {
    echo json_encode(['status' => 'error', 'message' => $rawTarget !== '' ? 'User not found' : 'Missing required fields: user_id or target_user_id']);
    exit;
}

if (!unique_id_is_valid_change($new_unique_id)) {
    $len = strlen($new_unique_id);
    if ($len > 12) {
        $message = "{$new_unique_id} is too long ({$len} characters). Unique ID must be 1 to 12 characters.";
    } else {
        $message = 'Unique ID may contain only English letters and numbers, with no spaces or symbols.';
    }
    echo json_encode(['status' => 'error', 'message' => $message]);
    exit;
}

if ($flutterActor === null) {
    $admin = admin_staff_require($conn, $admin_id, 'change_user_id');
    admin_staff_require_user($conn, $admin, $user_id);
}

try {
    $conn->begin_transaction();

    $user_check = $conn->prepare('SELECT id, unique_user_id FROM users WHERE id = ? FOR UPDATE');
    $user_check->bind_param('i', $user_id);
    $user_check->execute();
    $user_result = $user_check->get_result();

    if ($user_result->num_rows === 0) {
        $conn->rollback();
        echo json_encode(['status' => 'error', 'message' => 'User not found']);
        exit;
    }

    $user_data = $user_result->fetch_assoc();
    $old_unique_id = $user_data['unique_user_id'] ?? '';

    $availability = unique_id_availability_check($conn, $new_unique_id, $user_id);
    if (empty($availability['ok'])) {
        $conn->rollback();
        echo json_encode([
            'status' => 'error',
            'message' => (string) ($availability['message'] ?? 'Already assigned'),
            'already_assigned' => !empty($availability['already_assigned']),
            'conflict_user_id' => (int) ($availability['conflict_user_id'] ?? 0),
        ]);
        exit;
    }


    $update_stmt = $conn->prepare('UPDATE users SET unique_user_id = ? WHERE id = ?');
    $update_stmt->bind_param('si', $new_unique_id, $user_id);

    if ($update_stmt->execute()) {
        try {
            $log_stmt = $conn->prepare('INSERT INTO admin_logs (admin_id, action, target_user_id, old_value, new_value, created_at) VALUES (?, ?, ?, ?, ?, NOW())');
            if ($log_stmt) {
                $action = 'change_vanity_id';
                $log_stmt->bind_param('isiss', $logAdminId, $action, $user_id, $old_unique_id, $new_unique_id);
                $log_stmt->execute();
            }
        } catch (Throwable $e) {
            // App staff ids are not always in admins — do not roll back the ID change.
        }

        try {
            unique_id_history_log($conn, [
                'user_id' => $user_id,
                'old_unique_id' => $old_unique_id,
                'new_unique_id' => $new_unique_id,
                'changed_by_admin_id' => $logAdminId,
            ]);

            // Retire any prior history records for this unique ID under other accounts
            $retire_stmt = $conn->prepare('UPDATE unique_id_change_history SET deleted_at = NOW() WHERE (new_unique_id = ? OR old_unique_id = ?) AND user_id != ? AND deleted_at IS NULL');
            if ($retire_stmt) {
                $retire_stmt->bind_param('ssi', $new_unique_id, $new_unique_id, $user_id);
                $retire_stmt->execute();
                $retire_stmt->close();
            }

            // Also retire previous older history records for this user so abandoned IDs do not linger indefinitely as ghost reservations
            if ($old_unique_id !== '') {
                $retire_old = $conn->prepare('UPDATE unique_id_change_history SET deleted_at = NOW() WHERE user_id = ? AND new_unique_id != ? AND deleted_at IS NULL');
                if ($retire_old) {
                    $retire_old->bind_param('is', $user_id, $new_unique_id);
                    $retire_old->execute();
                    $retire_old->close();
                }
            }
        } catch (Throwable $e) {
        }

        $conn->commit();

        try {
            require_once __DIR__ . '/admin_notification_helper.php';
            if (function_exists('admin_notify_unique_id_changed') && $user_id > 0 && $new_unique_id !== '') {
                admin_notify_unique_id_changed($conn, $user_id, (string) $old_unique_id, (string) $new_unique_id, (int) $logAdminId);
            }
        } catch (Throwable $notifErr) {
            error_log('Admin_Change_User_ID_API notification error: ' . $notifErr->getMessage());
        }

        if (is_file(__DIR__ . '/api_cache_helper.php')) {
            require_once __DIR__ . '/api_cache_helper.php';
            if (function_exists('api_cache_bust_prefix')) {
                api_cache_bust_prefix('user_info');
                api_cache_bust_prefix('user_coins');
                api_cache_bust_prefix('backpack');
            }
        }

        echo json_encode([
            'status' => 'success',
            'message' => 'User unique ID updated successfully',
            'data' => unique_id_with_display_fields([
                'user_id' => $user_id,
                'id' => $user_id,
                'unique_user_id' => $new_unique_id,
                'old_unique_id' => $old_unique_id,
                'new_unique_id' => $new_unique_id,
                'actor_user_id' => $flutterActor ? (int) $flutterActor['user']['id'] : null,
                'updated_at' => date('Y-m-d H:i:s'),
            ], $conn),
        ], JSON_UNESCAPED_UNICODE);
    } else {
        $conn->rollback();
        echo json_encode(['status' => 'error', 'message' => 'Failed to update user unique ID']);
    }
} catch (Throwable $e) {
    if (isset($conn) && $conn instanceof mysqli) {
        try { $conn->rollback(); } catch (Throwable $ignored) {}
    }
    echo json_encode(['status' => 'error', 'message' => 'Request failed']);
}
} catch (Throwable $e) {
    http_response_code(200);
    echo json_encode(['status' => 'error', 'message' => 'Request failed']);
}
