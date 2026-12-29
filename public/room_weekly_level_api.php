<?php
/**
 * Weekly Room Level API — progress, levels, contribution, game wins.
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
require_once __DIR__ . '/room_weekly_level_helper.php';
rwl_ensure_schema($conn);

$raw = file_get_contents('php://input');
$json = [];
if ($raw !== false && trim($raw) !== '') {
    $decoded = json_decode($raw, true);
    if (is_array($decoded)) {
        $json = $decoded;
    }
}
$data = array_merge($_GET, $_POST, $json);
$action = strtolower(trim((string) ($data['action'] ?? 'progress')));

try {
    switch ($action) {
        case 'levels':
            rwl_sync_official_level_requirements($conn);
            $bounds = rwl_week_bounds();
            rwl_json(200, [
                'status' => 'success',
                'data' => [
                    'levels' => rwl_get_levels_formatted($conn),
                    'week_start' => $bounds['week_start'],
                    'week_end' => $bounds['week_end'],
                    'timezone' => rwl_timezone(),
                    'game_metric' => 'wins',
                    'upgrade_buttons' => 'display_only',
                ],
            ]);
            break;

        case 'owner_reward_rules':
            rwl_json(200, [
                'status' => 'success',
                'data' => [
                    'levels' => rwl_get_owner_reward_rules($conn),
                    'rules_config' => rwl_get_rules_config($conn),
                ],
            ]);
            break;

        case 'contribution_reward_rules':
            rwl_json(200, [
                'status' => 'success',
                'data' => [
                    'levels' => rwl_get_contribution_reward_rules($conn),
                    'rules_config' => rwl_get_rules_config($conn),
                ],
            ]);
            break;

        case 'rules_config':
            rwl_json(200, [
                'status' => 'success',
                'data' => rwl_get_rules_config($conn),
            ]);
            break;

        case 'task_rules':
            rwl_json(200, [
                'status' => 'success',
                'data' => rwl_get_task_rules($conn),
            ]);
            break;

        case 'progress':
            $roomId = (int) ($data['room_id'] ?? 0);
            if ($roomId <= 0) {
                rwl_json(400, ['status' => 'error', 'message' => 'room_id required']);
            }
            rwl_json(200, [
                'status' => 'success',
                'data' => rwl_format_progress_response($conn, $roomId),
            ]);
            break;

        case 'reward_status':
            $roomId = (int) ($data['room_id'] ?? 0);
            if ($roomId <= 0) {
                rwl_json(400, ['status' => 'error', 'message' => 'room_id required']);
            }
            $progressResp = rwl_format_progress_response($conn, $roomId);
            rwl_json(200, [
                'status' => 'success',
                'data' => [
                    'room_id' => $roomId,
                    'owner_id' => $progressResp['owner_id'] ?? 0,
                    'owner_name' => $progressResp['owner_name'] ?? '',
                    'reward_rate_percent' => 10,
                    'weekly_contribution' => $progressResp['weekly_contribution'],
                    'available_reward' => $progressResp['available_reward'],
                    'reward_gold' => $progressResp['reward_gold'],
                    'week_start' => $progressResp['week_start'],
                    'timezone' => $progressResp['timezone'],
                ],
            ]);
            break;

        case 'claim_reward':
        case 'payout':
            if (!rwl_weekly_reward_enabled($conn)) {
                rwl_json(200, ['status' => 'success', 'message' => 'Weekly reward is turned off', 'data' => ['status' => 'skipped', 'reward_gold' => 0]]);
            }
            $roomId = (int) ($data['room_id'] ?? 0);
            if ($roomId <= 0) {
                rwl_json(400, ['status' => 'error', 'message' => 'room_id required']);
            }
            $payoutResult = rwl_distribute_room_weekly_10pct_reward($conn, $roomId);
            rwl_json(200, [
                'status' => $payoutResult['status'] === 'error' ? 'error' : 'success',
                'data' => $payoutResult,
            ]);
            break;

        case 'contribution':
            $roomId = (int) ($data['room_id'] ?? 0);
            $userId = (int) ($data['user_id'] ?? 0);
            if ($roomId <= 0 || $userId <= 0) {
                rwl_json(400, ['status' => 'error', 'message' => 'room_id and user_id required']);
            }
            rwl_json(200, [
                'status' => 'success',
                'data' => rwl_get_contribution($conn, $roomId, $userId),
            ]);
            break;

        case 'report_game_win':
            $roomId = (int) ($data['room_id'] ?? 0);
            if ($roomId <= 0) {
                rwl_json(400, ['status' => 'error', 'message' => 'room_id required']);
            }
            $count = max(1, (int) ($data['count'] ?? 1));
            $userId = (int) ($data['user_id'] ?? 0);
            $progress = rwl_add_game_win($conn, $roomId, $count);
            rwl_json(200, [
                'status' => 'success',
                'message' => 'Game win recorded',
                'data' => [
                    'room_id' => $roomId,
                    'user_id' => $userId > 0 ? $userId : null,
                    'count' => $count,
                    'progress' => rwl_format_progress_response($conn, $roomId),
                    'raw_progress' => $progress,
                ],
            ]);
            break;

        case 'run_weekly_rewards':
            if (!rwl_weekly_reward_enabled($conn)) {
                rwl_json(200, ['status' => 'success', 'message' => 'Weekly reward is turned off', 'data' => ['mode' => 'disabled', 'paid' => 0]]);
            }
            $token = trim((string) ($data['cron_token'] ?? ''));
            $expected = getenv('WEEKLY_CRON_TOKEN') ?: 'sukoon_weekly_cron_2026';
            if ($token !== $expected) {
                rwl_json(403, ['status' => 'error', 'message' => 'Unauthorized']);
            }
            $forceAll = !empty($data['force_all']) || !empty($data['force']);
            $weekStart = trim((string) ($data['week_start'] ?? '')) ?: null;
            $summary = rwl_distribute_weekly_rewards($conn, $weekStart, $forceAll);
            rwl_mark_monday_job_done($conn);
            rwl_json(200, ['status' => 'success', 'data' => $summary]);
            break;

        case 'cron_tick':
            if (!rwl_weekly_reward_enabled($conn)) {
                rwl_json(200, ['status' => 'success', 'message' => 'Weekly reward is turned off']);
            }
            $forceAll = !empty($data['force_all']) || !empty($data['force']);
            if (!$forceAll && !rwl_should_run_monday_job($conn)) {
                rwl_json(200, ['status' => 'success', 'message' => 'Not Monday 00:00 local for any room owner yet']);
            }
            $summary = rwl_distribute_weekly_rewards($conn, null, $forceAll);
            rwl_mark_monday_job_done($conn);
            rwl_json(200, [
                'status' => 'success',
                'data' => [
                    'mode' => $summary['mode'] ?? null,
                    'rooms_processed' => $summary['rooms_processed'] ?? 0,
                    'paid' => $summary['paid'] ?? 0,
                    'skipped' => $summary['skipped'] ?? 0,
                    'already_processed' => $summary['already_processed'] ?? 0,
                    'errors' => $summary['errors'] ?? [],
                ],
            ]);
            break;

        default:
            rwl_json(400, ['status' => 'error', 'message' => 'Unknown action']);
    }
} catch (Throwable $e) {
    rwl_json(200, ['status' => 'error', 'message' => $e->getMessage()]);
}
} catch (Throwable $e) {
    http_response_code(200);
    echo json_encode(['status' => 'error', 'message' => 'Request failed'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
