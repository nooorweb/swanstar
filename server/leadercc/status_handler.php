<?php
declare(strict_types=1);

require_once __DIR__ . '/leadercc_common.php';

leadercc_apply_cors();

$db = null;
try {
    $db = leadercc_db();
    leadercc_visibility_ensure_schema($db);
} catch (Throwable $e) {
    $db = null;
}

leadercc_app_json([
    'status' => 'success',
    'provider' => 'leadercc',
    'enabled' => leadercc_provider_enabled($db instanceof mysqli ? $db : null),
]);
