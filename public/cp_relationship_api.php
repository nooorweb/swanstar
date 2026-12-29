<?php
/**
 * CP Relationship API — request, confirm, list, categories, levels.
 */
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

try {
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/unique_id_history_helpers.php';
require_once __DIR__ . '/cp_relationship_helper.php';
require_once __DIR__ . '/cp_gift_flow_helper.php';

cp_rel_ensure_schema($conn);
cp_gift_flow_ensure_schema($conn);

$raw = file_get_contents('php://input');
$json = [];
if ($raw !== false && trim($raw) !== '') {
    $decoded = json_decode($raw, true);
    if (is_array($decoded)) {
        $json = $decoded;
    }
}
$data = array_merge($_GET, $_POST, $json);
if (function_exists('unique_id_resolve_user_id')) {
    if (isset($data['user_id'])) {
        $data['user_id'] = unique_id_resolve_user_id($conn, $data['user_id']);
    }
    if (isset($data['partner_id'])) {
        $data['partner_id'] = unique_id_resolve_user_id($conn, $data['partner_id']);
    }
}
$action = strtolower(trim((string) ($data['action'] ?? 'list')));

try {
    switch ($action) {
        case 'categories':
            $res = $conn->query('SELECT id, slug, name, icon_url, sort_order FROM cp_categories WHERE is_active = 1 ORDER BY sort_order ASC, id ASC');
            $rows = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
            cp_rel_json(200, ['status' => 'success', 'data' => ['categories' => $rows]]);
            break;

        case 'levels':
            $categoryId = (int) ($data['category_id'] ?? 0);
            if ($categoryId <= 0) {
                cp_rel_json(400, ['status' => 'error', 'message' => 'category_id required']);
            }
            $stmt = $conn->prepare('
                SELECT level_number, name, min_cp_value, reward_type, reward_amount, reward_gift_id
                FROM cp_levels WHERE category_id = ? AND is_active = 1 ORDER BY level_number ASC
            ');
            $stmt->bind_param('i', $categoryId);
            $stmt->execute();
            $levels = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
            cp_rel_json(200, ['status' => 'success', 'data' => ['levels' => $levels]]);
            break;

        case 'request':
            $userId = (int) ($data['user_id'] ?? 0);
            $partnerId = (int) ($data['partner_id'] ?? 0);
            $categoryId = (int) ($data['category_id'] ?? 0);
            $result = cp_rel_request($conn, $userId, $partnerId, $categoryId);
            cp_rel_json($result['ok'] ? 200 : 400, array_merge(['status' => $result['ok'] ? 'success' : 'error'], $result));
            break;

        case 'respond':
            $userId = (int) ($data['user_id'] ?? 0);
            $relationshipId = (int) ($data['relationship_id'] ?? 0);
            $accept = filter_var($data['accept'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $conn->begin_transaction();
            $result = cp_rel_respond($conn, $relationshipId, $userId, $accept);
            if ($result['ok']) {
                $conn->commit();
            } else {
                $conn->rollback();
            }
            cp_rel_json($result['ok'] ? 200 : 400, array_merge(['status' => $result['ok'] ? 'success' : 'error'], $result));
            break;

        case 'end':
            $userId = (int) ($data['user_id'] ?? 0);
            $relationshipId = (int) ($data['relationship_id'] ?? 0);
            $result = cp_rel_end($conn, $relationshipId, $userId);
            if (!empty($result['ok'])) {
                $otherId = (int) ($result['other_user_id'] ?? 0);
                if ($otherId > 0) {
                    try {
                        cp_gift_send_terminated_chat(
                            $conn,
                            $userId,
                            $otherId,
                            $relationshipId,
                            (string) ($result['category_name'] ?? '')
                        );
                    } catch (Throwable $e) {
                        error_log('cp terminate chat: ' . $e->getMessage());
                    }
                    if (is_file(__DIR__ . '/assistant_helper.php')) {
                        require_once __DIR__ . '/assistant_helper.php';
                    }
                    if (function_exists('assistant_send_notice')) {
                        $senderProfile = function_exists('cp_gift_user_profile') ? cp_gift_user_profile($conn, $userId) : [];
                        $senderName = !empty($senderProfile['name']) ? $senderProfile['name'] : 'User';
                        $catName = (string) ($result['category_name'] ?? 'CP');
                        assistant_send_notice(
                            $conn,
                            $otherId,
                            'CP Relationship Terminated',
                            "Your CP relationship with {$senderName} in {$catName} has been terminated.",
                            'cp_terminated',
                            ['relationship_id' => $relationshipId, 'partner_id' => $userId, 'category_name' => $catName]
                        );
                    }
                }
            }
            cp_rel_json($result['ok'] ? 200 : 400, array_merge(['status' => $result['ok'] ? 'success' : 'error'], $result));
            break;

        case 'pending':
            $userId = (int) ($data['user_id'] ?? 0);
            $rows = cp_rel_list_for_user($conn, $userId, 'pending');
            cp_rel_json(200, [
                'status' => 'success',
                'data' => [
                    'relationships' => $rows,
                    'ttl_seconds' => cp_rel_request_ttl_seconds(),
                    'max_active' => cp_rel_max_active(),
                ],
            ]);
            break;

        case 'gift_requests':
            $userId = (int) ($data['user_id'] ?? 0);
            $role = strtolower(trim((string) ($data['role'] ?? 'receiver')));
            if (!in_array($role, ['receiver', 'sender'], true)) {
                $role = 'receiver';
            }
            $status = isset($data['status']) ? trim((string) $data['status']) : 'pending';
            if ($status === '') {
                $status = 'pending';
            }
            $requests = cp_gift_list_requests($conn, $userId, $role, $status === 'all' ? null : $status);
            cp_rel_json(200, [
                'status' => 'success',
                'data' => [
                    'requests' => $requests,
                    'ttl_seconds' => cp_gift_flow_ttl_seconds(),
                    'max_active' => cp_rel_max_active(),
                ],
            ]);
            break;

        case 'gift_respond':
            $userId = (int) ($data['user_id'] ?? 0);
            $requestId = (int) ($data['request_id'] ?? 0);
            $accept = filter_var($data['accept'] ?? false, FILTER_VALIDATE_BOOLEAN);
            if ($userId <= 0 || $requestId <= 0) {
                cp_rel_json(400, ['status' => 'error', 'message' => 'user_id and request_id required']);
            }
            $conn->begin_transaction();
            $result = cp_gift_respond($conn, $requestId, $userId, $accept);
            if ($result['ok']) {
                $conn->commit();
            } else {
                $conn->rollback();
            }
            cp_rel_json($result['ok'] ? 200 : 400, array_merge(['status' => $result['ok'] ? 'success' : 'error'], $result));
            break;

        case 'gift_action':
            $userId = (int) ($data['user_id'] ?? 0);
            $actionId = isset($data['gift_action_id']) ? (int) $data['gift_action_id'] : null;
            $batchId = isset($data['batch_id']) ? trim((string) $data['batch_id']) : null;
            if ($userId <= 0) {
                cp_rel_json(400, ['status' => 'error', 'message' => 'user_id required']);
            }
            $payload = cp_gift_action_status($conn, $userId, $actionId ?: null, $batchId);
            if ($payload === null) {
                cp_rel_json(404, ['status' => 'error', 'message' => 'Gift action not found']);
            }
            cp_rel_json(200, ['status' => 'success', 'data' => $payload]);
            break;

        case 'list':
        default:
            $userId = (int) ($data['user_id'] ?? 0);
            $status = isset($data['status']) ? trim((string) $data['status']) : 'active';
            if ($status === 'all') {
                $status = null;
            }
            $rows = cp_rel_list_for_user($conn, $userId, $status);
            cp_rel_json(200, [
                'status' => 'success',
                'data' => [
                    'relationships' => $rows,
                    'active_count' => cp_rel_count_active($conn, $userId),
                    'max_active' => cp_rel_max_active(),
                    'ttl_seconds' => cp_rel_request_ttl_seconds(),
                ],
            ]);
    }
} catch (Throwable $e) {
    cp_rel_json(200, ['status' => 'error', 'message' => $e->getMessage()]);
}
} catch (Throwable $e) {
    http_response_code(200);
    echo json_encode(['status' => 'error', 'message' => 'Request failed'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
