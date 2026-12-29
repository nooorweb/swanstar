<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

hiveplay_apply_cors();
hiveplay_require_post();

try {
    $conn = hiveplay_db();
    hiveplay_ensure_schema($conn);
    $games = hiveplay_fetch_catalog($conn);
    hiveplay_json_response([
        'status' => 'success',
        'provider' => 'hiveplay',
        'games' => $games,
        'data' => [
            'games' => $games,
        ],
    ]);
} catch (Throwable $e) {
    hiveplay_log('catalog_exception', ['error' => $e->getMessage()]);
    hiveplay_error($e->getMessage(), 502);
}
