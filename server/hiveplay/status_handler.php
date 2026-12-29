<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

hiveplay_apply_cors();

$conn = hiveplay_db();
hiveplay_ensure_schema($conn);

hiveplay_json_response([
    'status' => 'success',
    'provider' => 'hiveplay',
    'enabled' => hiveplay_provider_enabled($conn),
]);
