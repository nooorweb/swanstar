<?php
/**
 * Wallet / coin operation auth helpers.
 * Prefer user api_token ownership or real admin session — never trust client admin_id alone.
 */

require_once __DIR__ . '/session_auth_helper.php';

if (!function_exists('wallet_read_auth_header')) {
    function wallet_read_auth_header(): string
    {
        $headers = [];
        if (function_exists('apache_request_headers')) {
            $headers = apache_request_headers();
        } elseif (function_exists('getallheaders')) {
            $headers = getallheaders();
        }
        if (!is_array($headers)) {
            $headers = [];
        }
        $auth = $headers['Authorization'] ?? $headers['authorization'] ?? ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
        return trim((string) $auth);
    }
}

if (!function_exists('wallet_extract_bearer_token')) {
    function wallet_extract_bearer_token(array $req = []): string
    {
        global $API_TOKEN;
        $staticToken = trim((string) ($API_TOKEN ?? ''));

        // Prefer per-user login token from body/query (app often sends static Bearer + user token field).
        foreach (['api_token', 'login_token', 'auth_token', 'user_token', 'seller_token'] as $key) {
            $candidate = trim((string) ($req[$key] ?? $_POST[$key] ?? $_GET[$key] ?? ''));
            if ($candidate === '') {
                continue;
            }
            if ($staticToken !== '' && hash_equals($staticToken, $candidate)) {
                continue;
            }
            return $candidate;
        }

        $auth = wallet_read_auth_header();
        $bearer = '';
        if (preg_match('/Bearer\s+(\S+)/i', $auth, $m)) {
            $bearer = trim($m[1]);
        } elseif ($auth !== '') {
            $bearer = $auth;
        }
        if ($bearer !== '' && !($staticToken !== '' && hash_equals($staticToken, $bearer))) {
            return $bearer;
        }

        $fallback = trim((string) ($req['token'] ?? $_POST['token'] ?? $_GET['token'] ?? ''));
        if ($fallback !== '' && !($staticToken !== '' && hash_equals($staticToken, $fallback))) {
            return $fallback;
        }
        return '';
    }
}

if (!function_exists('wallet_is_admin_session')) {
    function wallet_is_admin_session(): bool
    {
        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }
        if (empty($_SESSION['user_id'])) {
            return false;
        }
        $role = strtolower(trim((string) ($_SESSION['role'] ?? '')));
        if (in_array($role, ['admin', 'subadmin', 'super_admin', 'god'], true)) {
            return true;
        }
        return !empty($_SESSION['permissions']) || !empty($_SESSION['admin_id']);
    }
}

if (!function_exists('wallet_require_admin_session')) {
    function wallet_require_admin_session(): void
    {
        if (wallet_is_admin_session()) {
            return;
        }
        if (!headers_sent()) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode([
            'status' => 'error',
            'message' => 'Unauthorized. Admin login required.',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

if (!function_exists('wallet_require_user_owner')) {
    /**
     * Ensure caller owns $userId via users.api_token (login token).
     * Rejects empty token and static $API_TOKEN (app shared secret is not user auth).
     */
    function wallet_require_user_owner(mysqli $conn, int $userId, array $req = []): void
    {
        if ($userId <= 0) {
            if (!headers_sent()) {
                http_response_code(400);
                header('Content-Type: application/json; charset=utf-8');
            }
            echo json_encode(['status' => 'error', 'message' => 'Valid user_id is required'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $token = wallet_extract_bearer_token($req);
        if ($token === '') {
            if (!headers_sent()) {
                http_response_code(401);
                header('Content-Type: application/json; charset=utf-8');
            }
            echo json_encode([
                'status' => 'error',
                'code' => 'token_missing',
                'message' => 'Authorization token missing',
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        global $API_TOKEN;
        $staticToken = trim((string) ($API_TOKEN ?? ''));
        if ($staticToken !== '' && hash_equals($staticToken, $token)) {
            if (!headers_sent()) {
                http_response_code(401);
                header('Content-Type: application/json; charset=utf-8');
            }
            echo json_encode([
                'status' => 'error',
                'message' => 'User login token required for this action',
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $stmt = $conn->prepare('SELECT id FROM users WHERE id = ? AND api_token = ? LIMIT 1');
        if (!$stmt) {
            if (!headers_sent()) {
                http_response_code(500);
                header('Content-Type: application/json; charset=utf-8');
            }
            echo json_encode(['status' => 'error', 'message' => 'Auth check failed'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $stmt->bind_param('is', $userId, $token);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        // If not matched by extracted token, check Authorization header directly as fallback
        if (!$row) {
            $auth = wallet_read_auth_header();
            $headerBearer = '';
            if (preg_match('/Bearer\s+(\S+)/i', $auth, $m)) {
                $headerBearer = trim($m[1]);
            }
            if ($headerBearer !== '' && $headerBearer !== $token && !($staticToken !== '' && hash_equals($staticToken, $headerBearer))) {
                $stmtH = $conn->prepare('SELECT id FROM users WHERE id = ? AND api_token = ? LIMIT 1');
                if ($stmtH) {
                    $stmtH->bind_param('is', $userId, $headerBearer);
                    $stmtH->execute();
                    $row = $stmtH->get_result()->fetch_assoc();
                    $stmtH->close();
                }
            }
        }

        // Check 60-second grace window for recent token transitions
        if (!$row && function_exists('session_is_token_recently_valid') && session_is_token_recently_valid($userId, $token)) {
            $stmtG = $conn->prepare('SELECT id FROM users WHERE id = ? LIMIT 1');
            if ($stmtG) {
                $stmtG->bind_param('i', $userId);
                $stmtG->execute();
                $row = $stmtG->get_result()->fetch_assoc();
                $stmtG->close();
            }
        }

        if (!$row) {
            $chkUser = $conn->prepare('SELECT id, api_token FROM users WHERE id = ? LIMIT 1');
            $isReplaced = false;
            if ($chkUser) {
                $chkUser->bind_param('i', $userId);
                $chkUser->execute();
                $uRow = $chkUser->get_result()->fetch_assoc();
                $chkUser->close();
                if ($uRow && !empty($uRow['api_token']) && $uRow['api_token'] !== $token) {
                    $isReplaced = true;
                }
            }

            $enforceSingle = function_exists('session_is_single_device_enforced') ? session_is_single_device_enforced($conn) : false;
            if ($enforceSingle && $isReplaced && function_exists('session_send_replaced_response')) {
                session_send_replaced_response(401);
                exit;
            }

            if (!headers_sent()) {
                http_response_code(401);
                header('Content-Type: application/json; charset=utf-8');
            }
            echo json_encode([
                'status' => 'error',
                'code' => 'unauthorized',
                'message' => 'Unauthorized access',
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if (!function_exists('ban_enforce_exit_if_banned')) {
            $banHelper = __DIR__ . '/ban_enforcement_helper.php';
            if (is_file($banHelper)) {
                require_once $banHelper;
            }
        }
        if (function_exists('ban_enforce_exit_if_banned')) {
            ban_enforce_exit_if_banned($conn, $userId);
        }
    }
}

if (!function_exists('wallet_deny_mint')) {
    /** Hard-disable a free-mint endpoint. */
    function wallet_deny_mint(string $message = 'This coin mint endpoint is disabled'): void
    {
        if (!headers_sent()) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode([
            'status' => 'error',
            'code' => 'mint_disabled',
            'message' => $message,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
}
