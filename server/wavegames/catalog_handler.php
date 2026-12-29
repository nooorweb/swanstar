<?php
declare(strict_types=1);

require_once __DIR__ . '/wavegames_common.php';

wavegames_apply_cors();
wavegames_require_post();

try {
    $conn = wavegames_db();
    wavegames_visibility_ensure_schema($conn);
    $games = wavegames_fetch_catalog($conn);
    wavegames_json_response([
        'status' => 'success',
        'provider' => 'wavegames',
        'data' => [
            'games' => $games,
        ],
    ]);
} catch (Throwable $e) {
    wavegames_log('catalog_exception', ['error' => $e->getMessage()]);
    wavegames_error($e->getMessage(), 502);
}
