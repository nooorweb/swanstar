<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

fahswe_apply_cors();
fahswe_require_post();

$rawBody = fahswe_raw_body();
$headers = fahswe_request_headers();
$path = fahswe_request_path();

if (!fahswe_verify_inbound_signature('POST', $rawBody, $headers, 'user', $path)) {
    fahswe_log('user_callback_invalid_signature', [
        'path' => $path,
        'path_candidates' => fahswe_inbound_path_candidates($path),
        'signature_header' => fahswe_pick_inbound_signature($headers, 'user') !== '' ? 'present' : 'missing',
        'signature_len' => strlen(fahswe_pick_inbound_signature($headers, 'user')),
        'timestamp' => fahswe_header_value($headers, 'X-Fah-Timestamp'),
        'nonce' => fahswe_header_value($headers, 'X-Fah-Nonce'),
        'body_len' => strlen($rawBody),
        'body_preview' => substr($rawBody, 0, 120),
        'header_names' => array_keys($headers),
    ]);
    fahswe_error('Invalid signature', 401);
}

$body = $rawBody !== '' ? json_decode($rawBody, true) : [];
if (!is_array($body)) {
    fahswe_error('Invalid JSON body', 400);
}

fahswe_log_callback_lookup('user_callback_incoming', $body);

$conn = fahswe_db();
if (fahswe_is_health_check_request($body)) {
    $profile = fahswe_health_probe_profile($conn);
    if (!$profile) {
        fahswe_log_callback_lookup('user_callback_health_check_no_wallet', $body);
        fahswe_balance_unavailable('No demo wallet — use a real user_id');
    }
    fahswe_log_callback_lookup(
        'user_callback_health_check',
        $body,
        (int) $profile['user_id'],
        $profile['gold_coins'] ?? null,
        $profile['balanceMinor'] ?? null
    );
    fahswe_json_response(fahswe_format_user_callback_response($profile));
}

$externalUserId = fahswe_payload_user_id($body);

if ($externalUserId === '') {
    fahswe_log_callback_lookup('user_callback_missing_id', $body);
    fahswe_balance_unavailable('externalUserId required');
}

$conn = fahswe_db();
$userId = fahswe_find_user_id($conn, $externalUserId);
if (!$userId) {
    fahswe_log_callback_lookup('user_callback_user_not_found', $body);
    fahswe_balance_unavailable('User not found');
}

$profile = fahswe_get_user_profile($conn, $userId);
if (!$profile) {
    fahswe_log_callback_lookup('user_callback_wallet_unavailable', $body, $userId);
    fahswe_balance_unavailable('User wallet unavailable');
}

fahswe_log_callback_lookup(
    'user_callback_ok',
    $body,
    $userId,
    $profile['gold_coins'] ?? null,
    $profile['balanceMinor'] ?? null
);

fahswe_json_response(fahswe_format_user_callback_response($profile));
