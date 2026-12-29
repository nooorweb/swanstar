<?php
include 'config.php';
require_once __DIR__ . '/user_ban_history_helper.php';
ban_history_ensure_schema($conn);
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Authorization, Content-Type');

/**
 * ADMIN UNBAN USER API
 * Allows admin to unban users
 * Endpoint: admin_unban_user_g.php
 * Method: POST (raw JSON)
 */

// ✅ Token validation
$headers = apache_request_headers();
$token = $headers['Authorization'] ?? '';

if ($token !== "Bearer $API_TOKEN") {
    echo json_encode(["status" => "error", "message" => "Unauthorized access"]);
    exit;
}

// ✅ Read raw JSON input
$input = json_decode(file_get_contents('php://input'), true);

// ✅ Input validation
$admin_id = isset($input['admin_id']) ? intval($input['admin_id']) : 0;
$target_user_id = isset($input['target_user_id']) ? intval($input['target_user_id']) : 0;
$unban_reason = isset($input['unban_reason']) ? trim($input['unban_reason']) : 'Admin decision';
$unban_type = isset($input['unban_type']) ? $input['unban_type'] : 'account'; // account, room, specific
// Also clear device bans linked to this user (default true — admin expects full access back)
$also_unban_devices = array_key_exists('also_unban_devices', $input)
    ? !empty($input['also_unban_devices'])
    : true;

if ($target_user_id <= 0) {
    echo json_encode([
        "status" => "error",
        "message" => "Missing required field: target_user_id"
    ]);
    exit;
}

if (!admin_can_access_user($conn, $target_user_id)) {
    deny_admin_country_access();
}

try {
    // ✅ Check if user exists and is banned
    $check_user_stmt = $conn->prepare("
        SELECT id, unique_user_id, username, email, is_banned
        FROM users 
        WHERE id = ?
    ");
    $check_user_stmt->bind_param("i", $target_user_id);
    $check_user_stmt->execute();
    $user_result = $check_user_stmt->get_result();
    
    if ($user_result->num_rows == 0) {
        echo json_encode([
            "status" => "error",
            "message" => "User not found"
        ]);
        exit;
    }
    
    $user_data = $user_result->fetch_assoc();
    // App login / profile ID is users.id (not unique_user_id).
    $public_user_id = (string) $user_data['id'];
    
    // ✅ ACCOUNT UNBAN
    if ($unban_type == 'account') {
        $wasAccountBanned = ((int) ($user_data['is_banned'] ?? 0) === 1);
        $deviceUnban = null;

        if ($wasAccountBanned) {
            // Update user account
            $update_user_stmt = $conn->prepare("
                UPDATE users 
                SET is_banned = 0, 
                    ban_reason = NULL, 
                    banned_by = NULL, 
                    banned_at = NULL, 
                    ban_expires_at = NULL,
                    last_unban_at = NOW(),
                    unbanned_by = ?
                WHERE id = ?
            ");
            $update_user_stmt->bind_param("ii", $admin_id, $target_user_id);
            
            if (!$update_user_stmt->execute()) {
                echo json_encode([
                    "status" => "error",
                    "message" => "Failed to unban user account"
                ]);
                exit;
            }

            // Update ban history
            $update_history_stmt = $conn->prepare("
                UPDATE user_ban_history 
                SET is_active = 0,
                    unbanned_at = NOW(),
                    unbanned_by = ?,
                    unban_reason = ?
                WHERE user_id = ? 
                AND is_active = 1
                AND (ban_type = 'account_ban' OR ban_type = 'global_ban')
            ");
            $update_history_stmt->bind_param("isi", $admin_id, $unban_reason, $target_user_id);
            $update_history_stmt->execute();
        }

        // Device bans are separate from users.is_banned — clear them so check_ban matches admin.
        if ($also_unban_devices) {
            try {
                require_once __DIR__ . '/ip_ban_helper.php';
                if (function_exists('ipban_unban_devices_for_user')) {
                    $deviceUnban = ipban_unban_devices_for_user($conn, $target_user_id);
                }
            } catch (Throwable $e) {
                $deviceUnban = ['success' => false, 'message' => $e->getMessage()];
            }
        }

        // Drop mid-session ban caches so APIs stop returning banned immediately.
        try {
            require_once __DIR__ . '/ban_enforcement_helper.php';
            if (function_exists('ban_enforce_cache_forget_user')) {
                ban_enforce_cache_forget_user($target_user_id);
            }
            if (function_exists('ban_enforce_session_device_id') && function_exists('ban_enforce_cache_forget_device')) {
                $dev = ban_enforce_session_device_id($conn, $target_user_id);
                if ($dev !== '') {
                    ban_enforce_cache_forget_device($dev);
                }
            }
        } catch (Throwable $e) {
            // non-fatal
        }

        if (!$wasAccountBanned && (empty($deviceUnban) || (int) ($deviceUnban['removed'] ?? 0) === 0)) {
            echo json_encode([
                "status" => "error",
                "message" => "User account is not banned and no active device bans were found",
                "data" => ["device_unban" => $deviceUnban]
            ]);
            exit;
        }

        try {
            require_once __DIR__ . '/account_status_mail.php';
            $mail_result = sukoon_send_unban_email(
                (string) ($user_data['email'] ?? ''),
                $public_user_id
            );
        } catch (Throwable $mail_error) {
            $mail_result = ['ok' => false, 'message' => $mail_error->getMessage()];
        }
        
        echo json_encode([
            "status" => "success",
            "message" => $wasAccountBanned
                ? "User account unbanned successfully"
                : "Device bans cleared for user (account was not banned)",
            "data" => [
                "unbanned_user_id" => $target_user_id,
                "username" => $user_data['username'],
                "unbanned_by" => $admin_id,
                "unban_reason" => $unban_reason,
                "unbanned_at" => date("Y-m-d H:i:s"),
                "account_was_banned" => $wasAccountBanned,
                "device_unban" => $deviceUnban,
                "email_sent" => !empty($mail_result['ok'])
            ]
        ]);
        exit;
    }
    
} catch (Exception $e) {
    echo json_encode([
        "status" => "error",
        "message" => "Database error: " . $e->getMessage()
    ]);
}
?>
