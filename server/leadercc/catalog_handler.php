<?php
declare(strict_types=1);

require_once __DIR__ . '/leadercc_common.php';

leadercc_apply_cors();
leadercc_require_post();

try {
    $conn = leadercc_db();
    leadercc_visibility_ensure_schema($conn);

    if (!leadercc_provider_enabled($conn)) {
        leadercc_app_json([
            'status' => 'success',
            'provider' => 'leadercc',
            'enabled' => false,
            'data' => ['games' => []],
            'message' => 'LeaderCC currently disabled',
        ]);
    }

    $games = leadercc_fetch_catalog($conn);
    leadercc_app_json([
        'status' => 'success',
        'provider' => 'leadercc',
        'enabled' => true,
        'data' => [
            'games' => $games,
        ],
    ]);
} catch (Throwable $e) {
    leadercc_log('catalog_exception', ['error' => $e->getMessage()]);
    leadercc_app_error('Please try again later', 500);
}
