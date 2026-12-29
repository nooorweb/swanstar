<?php
/**
 * Auth helper for Admin Play Coin Payments
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/wallet_auth_helper.php';
require_once __DIR__ . '/admin_staff_access_helper.php';

if (!function_exists('require_play_payment_admin')) {
    /**
     * @return array The admin row from admins table
     */
    function require_play_payment_admin(mysqli $conn): array
    {
        // Support JSON or form data
        $rawInput = @file_get_contents('php://input');
        $jsonInput = [];
        if (is_string($rawInput) && $rawInput !== '') {
            $decoded = json_decode($rawInput, true);
            if (is_array($decoded)) {
                $jsonInput = $decoded;
            }
        }
        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }

        $adminUserId = 0;
        $isSessionAuth = false;

        if (isset($_SESSION['user_id']) && (int)$_SESSION['user_id'] > 0) {
            $adminUserId = (int)$_SESSION['user_id'];
            $isSessionAuth = true;
        } else {
            $adminUserId = (int) ($req['admin_user_id'] ?? 0);
        }

        if ($adminUserId <= 0) {
            http_response_code(401);
            echo json_encode(['success' => false, 'message' => 'Missing or invalid admin_user_id or session']);
            exit;
        }

        if (!$isSessionAuth) {
            $token = wallet_extract_bearer_token($req);
            if ($token === '') {
                http_response_code(401);
                echo json_encode(['success' => false, 'message' => 'Authorization token missing']);
                exit;
            }

            global $API_TOKEN;
            $staticToken = trim((string) ($API_TOKEN ?? ''));

            // If it's not the static token, verify it's the user's login api_token
            if ($staticToken === '' || !hash_equals($staticToken, $token)) {
                // Check users table (because app sends user's api_token usually)
                $stmt = $conn->prepare('SELECT id FROM users WHERE id = ? AND api_token = ? LIMIT 1');
                if ($stmt) {
                    $stmt->bind_param('is', $adminUserId, $token);
                    $stmt->execute();
                    $uRow = $stmt->get_result()->fetch_assoc();
                    $stmt->close();
                    if (!$uRow) {
                        http_response_code(401);
                        echo json_encode(['success' => false, 'message' => 'Invalid token for user']);
                        exit;
                    }
                } else {
                    http_response_code(500);
                    echo json_encode(['success' => false, 'message' => 'Auth check failed']);
                    exit;
                }
            }
        }


        // Now verify the user is actually an admin in the admins table
        $admin = admin_staff_fetch($conn, $adminUserId);
        if (!$admin) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'You are not an admin']);
            exit;
        }
        if (isset($admin['is_active']) && (int)$admin['is_active'] === 0) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Admin account is suspended']);
            exit;
        }

        // Check role: must be admin or super_admin, or have specific permission
        $role = strtolower(trim((string)$admin['role']));
        $hasPerm = false;
        if (in_array($role, ['admin', 'super_admin'], true)) {
            $hasPerm = true;
        } elseif (admin_staff_has_key($conn, $admin, 'can_manage_play_payments')) {
            $hasPerm = true;
        }

        if (!$hasPerm) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'You cannot manage play payments.']);
            exit;
        }

        return $admin;
    }
}
