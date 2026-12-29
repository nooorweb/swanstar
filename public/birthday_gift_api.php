<?php
/**
 * Birthday Gift — user API (after login)
 * Actions: check | claim
 */
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

function birthday_gift_json_out(array $payload, int $http = 200): void
{
    if (!headers_sent()) {
        http_response_code($http);
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

set_exception_handler(static function (Throwable $e): void {
    birthday_gift_json_out([
        'status' => 'error',
        'message' => 'Birthday gift request failed',
        'error_details' => $e->getMessage(),
        'error_type' => get_class($e),
    ], 500);
});

register_shutdown_function(static function (): void {
    $err = error_get_last();
    if (!$err || !in_array((int) $err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        return;
    }
    if (headers_sent()) {
        echo json_encode([
            'status' => 'error',
            'message' => 'Server error',
            'error_details' => (string) ($err['message'] ?? ''),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return;
    }
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'status' => 'error',
        'message' => 'Server error',
        'error_details' => (string) ($err['message'] ?? ''),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
});

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/birthday_gift_helpers.php';

try {
    $raw = file_get_contents('php://input');
    $json = [];
    if ($raw) {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            $json = $decoded;
        }
    }
    $req = array_merge($_GET, $_POST, $json);
    $action = strtolower(trim((string) ($req['action'] ?? 'check')));
    $userId = (int) ($req['user_id'] ?? 0);

    if ($userId <= 0) {
        birthday_gift_json_out(['status' => 'error', 'message' => 'user_id is required'], 200);
    }

    birthday_gift_ensure_schema($conn);

    if ($action === 'check' || $action === 'get_pending' || $action === 'pending') {
        $result = birthday_gift_get_pending_for_user($conn, $userId);
        $popup = (string) ($result['popup_type'] ?? $result['data']['popup_type'] ?? '');
        $shown = !empty($result['show']);
        $msg = 'No gift to show';
        if ($shown && $popup === 'welcome') {
            $msg = 'Welcome gift available';
        } elseif ($shown) {
            $msg = 'Birthday gift available';
        }
        birthday_gift_json_out([
            'status' => 'success',
            'message' => $msg,
            'show' => $shown,
            'popup_type' => $popup !== '' ? $popup : null,
            'reason' => $result['reason'] ?? null,
            'data' => $result['data'] ?? null,
        ], 200);
    }

    if ($action === 'claim') {
        $result = birthday_gift_claim_for_user($conn, $userId);
        birthday_gift_json_out([
            'status' => $result['ok'] ? 'success' : 'error',
            'message' => $result['message'],
            'code' => $result['code'] ?? null,
            'data' => $result['data'] ?? null,
        ], 200);
    }

    birthday_gift_json_out(['status' => 'error', 'message' => 'Invalid action. Use check or claim'], 200);
} catch (Throwable $e) {
    birthday_gift_json_out([
        'status' => 'error',
        'message' => 'Birthday gift request failed',
        'error_details' => $e->getMessage(),
        'error_type' => get_class($e),
    ], 500);
}
