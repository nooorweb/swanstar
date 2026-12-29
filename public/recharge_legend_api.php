<?php
define('SKIP_SESSION', true);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

include __DIR__ . '/config.php';
require_once __DIR__ . '/recharge_legend_helper.php';
require_once __DIR__ . '/banner_redirect_helper.php';

$jsonInput = json_decode(file_get_contents('php://input'), true);
if (!is_array($jsonInput)) {
    $jsonInput = [];
}

$action = strtolower(trim((string) (
    $_GET['action'] ?? $_POST['action'] ?? ($jsonInput['action'] ?? 'status')
)));
$userRaw = $_GET['user_id'] ?? $_POST['user_id'] ?? ($jsonInput['user_id'] ?? '');
if ($userRaw === '') {
    $userRaw = $_GET['uid'] ?? $_POST['uid'] ?? ($jsonInput['uid'] ?? '');
}
if ($userRaw === '') {
    $userRaw = $_GET['userId'] ?? $_POST['userId'] ?? ($jsonInput['userId'] ?? '');
}

try {
    recharge_legend_ensure_banner($conn);
    $user = recharge_legend_resolve_user($conn, $userRaw);
    $userId = $user['id'] ?? 0;
    $status = recharge_legend_status($conn, (int) $userId);
    $base = rtrim(banner_app_base_url(), '/');
    $rechargeUrl = $base . '/api-h5/?p=recharge';
    if ($userRaw !== '') {
        $rechargeUrl .= '&user_id=' . rawurlencode((string) $userRaw);
    }

    echo json_encode([
        'status' => 'success',
        'action' => $action === '' ? 'status' : $action,
        'page_url' => $base . '/recharge_legend.php',
        'recharge_url' => $rechargeUrl,
        'user' => $user ?: [
            'id' => 0,
            'display_id' => '',
            'name' => '',
            'gold_coins' => 0,
            'found' => false,
        ],
        'user_found' => (bool) $user,
        'daily' => $status['daily'],
        'weekly' => $status['weekly'],
        'just_granted' => $status['just_granted'],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    error_log('recharge_legend_api: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => 'Could not load Recharge Legend',
    ]);
}
