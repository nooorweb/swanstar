<?php
declare(strict_types=1);

function hiveplay_normalize_timestamp($value): ?int
{
    if ($value === null || $value === '' || is_array($value) || is_bool($value)) {
        return null;
    }
    if (!is_numeric($value)) {
        return null;
    }
    $asInt = (int) $value;
    if ($asInt <= 0) {
        return null;
    }
    // HivePlay catalog uses ms; callbacks use seconds.
    if ($asInt > 20000000000) {
        return (int) floor($asInt / 1000);
    }
    return $asInt;
}

function hiveplay_inbound_signature(string $nonce, string $appKey, $timestamp): string
{
    return strtolower(md5($nonce . $appKey . (string) $timestamp));
}

function hiveplay_catalog_signature(string $appId, string $appKey, string $nonce, string $timestamp): string
{
    return strtolower(md5($appId . $appKey . $nonce . $timestamp));
}

function hiveplay_verify_inbound_request(array $body): array
{
    $cfg = hiveplay_config();
    $verify = (bool) ($cfg['verify_callback_signature'] ?? true);
    $appKey = (string) ($cfg['app_key'] ?? '');
    $expectedAppId = (string) ($cfg['app_id'] ?? '');

    $timestampRaw = hiveplay_pick($body, ['timestamp'], '');
    $nonce = trim((string) hiveplay_pick($body, ['signature_nonce', 'signatureNonce', 'nonce'], ''));
    $signature = strtolower(trim((string) hiveplay_pick($body, ['signature'], '')));
    $appId = trim((string) hiveplay_pick($body, ['app_id', 'appId'], ''));

    if ($expectedAppId !== '' && $appId !== '' && $appId !== $expectedAppId) {
        return ['ok' => false, 'code' => 1007, 'message' => 'invalid app_id'];
    }

    $ts = hiveplay_normalize_timestamp($timestampRaw);
    if ($ts === null) {
        return ['ok' => false, 'code' => 1002, 'message' => 'invalid timestamp'];
    }

    $maxAge = (int) ($cfg['timestamp_max_age'] ?? 300);
    if ($maxAge <= 0) {
        $maxAge = 300;
    }
    if (abs(time() - $ts) > $maxAge) {
        return ['ok' => false, 'code' => 1002, 'message' => 'timestamp expired'];
    }

    if (!$verify) {
        return ['ok' => true, 'code' => 0, 'message' => 'succeed'];
    }

    if ($appKey === '') {
        return ['ok' => false, 'code' => 500, 'message' => 'app_key not configured'];
    }
    if ($nonce === '' || $signature === '' || strlen($signature) !== 32) {
        return ['ok' => false, 'code' => 1001, 'message' => 'invalid signature'];
    }

    $expected = hiveplay_inbound_signature($nonce, $appKey, (string) $timestampRaw);
    $expectedSeconds = hiveplay_inbound_signature($nonce, $appKey, (string) $ts);
    if (!hash_equals($expected, $signature) && !hash_equals($expectedSeconds, $signature)) {
        return ['ok' => false, 'code' => 1001, 'message' => 'invalid signature'];
    }

    return ['ok' => true, 'code' => 0, 'message' => 'succeed'];
}
