<?php
/**
 * Legacy internal-ID editor retired. Keep the route as a safe redirect for old
 * bookmarks and navigation caches.
 */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Content-Type: application/json; charset=utf-8');
    http_response_code(410);
    echo json_encode([
        'status' => 'error',
        'message' => 'Direct database User ID changes are disabled. Use Change Unique User ID instead.',
    ]);
    exit;
}

header('Location: change_user_id.php', true, 302);
exit;

