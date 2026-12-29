<?php
declare(strict_types=1);

require_once __DIR__ . '/wavegames_common.php';

wavegames_apply_cors();

$db = null;
try {
    $db = wavegames_db();
    wavegames_visibility_ensure_schema($db);
} catch (Throwable $e) {
    $db = null;
}

wavegames_json_response([
    'status' => 'success',
    'provider' => 'wavegames',
    'enabled' => wavegames_provider_enabled($db instanceof mysqli ? $db : null),
]);
