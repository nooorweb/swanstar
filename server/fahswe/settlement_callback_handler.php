<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

fahswe_apply_cors();
fahswe_require_post();

$rawBody = fahswe_raw_body();
$headers = fahswe_request_headers();
$path = fahswe_request_path();

if (!fahswe_verify_inbound_signature('POST', $rawBody, $headers, 'settlement', $path)) {
    fahswe_log('settlement_callback_invalid_signature', [
        'path' => $path,
        'path_candidates' => fahswe_inbound_path_candidates($path),
        'signature_header' => fahswe_pick_inbound_signature($headers, 'settlement') !== '' ? 'present' : 'missing',
        'signature_len' => strlen(fahswe_pick_inbound_signature($headers, 'settlement')),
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

fahswe_log_callback_lookup('settlement_callback_incoming', $body);

$conn = fahswe_db();
if (fahswe_is_health_check_request($body)) {
    $profile = fahswe_health_probe_profile($conn);
    if (!$profile) {
        fahswe_log_callback_lookup('settlement_callback_health_check_no_wallet', $body);
        fahswe_balance_unavailable('No demo wallet — use a real user_id');
    }
    $bal = (int) $profile['balanceMinor'];
    fahswe_log_callback_lookup(
        'settlement_callback_health_check',
        $body,
        (int) $profile['user_id'],
        $profile['gold_coins'] ?? null,
        $bal
    );
    fahswe_json_response([
        'balanceMinor' => $bal,
        'wallet' => [
            'balanceMinor' => $bal,
        ],
    ]);
}

$result = fahswe_apply_settlement($conn, $body);

fahswe_json_response([
    'balanceMinor' => $result['balanceMinor'],
    'wallet' => [
        'balanceMinor' => $result['balanceMinor'],
    ],
]);
