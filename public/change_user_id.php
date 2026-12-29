<?php
/**
 * Retired endpoint.
 *
 * users.id is an immutable database key. Public/vanity IDs must be changed via
 * Admin_Change_User_ID_API.php, which updates users.unique_user_id only.
 */
header('Content-Type: application/json; charset=utf-8');
http_response_code(410);
echo json_encode([
    'status' => 'error',
    'message' => 'Direct database User ID changes are disabled. Use Change Unique User ID instead.',
    'replacement_endpoint' => '/Admin_Change_User_ID_API.php',
], JSON_UNESCAPED_SLASHES);

