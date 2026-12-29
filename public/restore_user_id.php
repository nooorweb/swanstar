<?php
/**
 * Retired endpoint.
 *
 * Historical primary-key repairs are performed only by a controlled, audited
 * maintenance operation. The admin application must never mutate users.id.
 */
header('Content-Type: application/json; charset=utf-8');
http_response_code(410);
echo json_encode([
    'status' => 'error',
    'message' => 'Database User ID restoration is disabled. User IDs are permanent.',
], JSON_UNESCAPED_SLASHES);

