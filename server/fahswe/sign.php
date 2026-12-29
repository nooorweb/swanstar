<?php
declare(strict_types=1);

function fahswe_body_hash(string $body): string
{
    return hash('sha256', $body);
}

function fahswe_canonical_string(string $method, string $path, string $timestamp, string $nonce, string $body): string
{
    return strtoupper($method) . "\n" . $path . "\n" . $timestamp . "\n" . $nonce . "\n" . fahswe_body_hash($body);
}

/** Fahswe docs §10 — inbound callback canonical (NOT outbound METHOD\\nPATH). */
function fahswe_callback_canonical_string(string $timestamp, string $nonce, string $body): string
{
    return $timestamp . "\n" . $nonce . "\n" . $body;
}

function fahswe_normalize_signature_value(string $signature): string
{
    $signature = trim($signature);
    if ($signature === '') {
        return '';
    }
    if (stripos($signature, 'sha256=') === 0) {
        $signature = substr($signature, 7);
    }
    if (stripos($signature, 'v1=') === 0) {
        $signature = substr($signature, 3);
    }

    return strtolower(trim($signature));
}

/**
 * Inbound callback canonical forms (Fahswe §10). Do not use outbound METHOD\\nPATH here.
 *
 * @return array<string, string>
 */
function fahswe_inbound_callback_canonical_candidates(string $timestamp, string $nonce, string $body): array
{
    $digest = fahswe_body_hash($body);

    return [
        'ts_nonce_raw' => fahswe_callback_canonical_string($timestamp, $nonce, $body),
        'ts_nonce_sha' => implode("\n", [$timestamp, $nonce, $digest]),
    ];
}

/**
 * @return array{ok:bool, matched:?string}
 */
function fahswe_match_inbound_callback_signature(
    string $timestamp,
    string $nonce,
    string $body,
    string $signature,
    string $secret
): array {
    $signature = fahswe_normalize_signature_value($signature);
    if ($signature === '') {
        return ['ok' => false, 'matched' => null];
    }

    foreach (fahswe_inbound_callback_canonical_candidates($timestamp, $nonce, $body) as $name => $canonical) {
        $expectedHex = strtolower(hash_hmac('sha256', $canonical, $secret));
        if (hash_equals($expectedHex, $signature)) {
            return ['ok' => true, 'matched' => $name];
        }
    }

    return ['ok' => false, 'matched' => null];
}

function fahswe_build_signature(string $method, string $path, string $body, ?string $timestamp = null, ?string $nonce = null): array
{
    $cfg = fahswe_config();
    $secret = fahswe_require_secret();
    $timestamp = $timestamp ?? (string) time();
    $nonce = $nonce ?? bin2hex(random_bytes(16));
    $canonical = fahswe_canonical_string($method, $path, $timestamp, $nonce, $body);
    $signature = hash_hmac('sha256', $canonical, $secret);

    return [
        'timestamp' => $timestamp,
        'nonce' => $nonce,
        'signature' => $signature,
        'headers' => [
            'X-Fah-App-Id' => (string) $cfg['app_id'],
            'X-Fah-Timestamp' => $timestamp,
            'X-Fah-Nonce' => $nonce,
            'X-Fah-Signature' => $signature,
        ],
    ];
}

function fahswe_header_value(array $headers, string $name): string
{
    foreach ($headers as $key => $value) {
        if (strcasecmp((string) $key, $name) === 0) {
            return (string) $value;
        }
    }
    return '';
}

/**
 * @return list<string>
 */
function fahswe_signature_header_candidates(?string $callbackType = null): array
{
    $headers = ['X-Fah-Signature'];
    if ($callbackType === 'user') {
        array_unshift($headers, 'X-Fah-User-Signature');
    } elseif ($callbackType === 'settlement') {
        array_unshift($headers, 'X-Fah-Settlement-Signature');
    }
    return array_values(array_unique($headers));
}

function fahswe_pick_inbound_signature(array $headers, ?string $callbackType = null): string
{
    foreach (fahswe_signature_header_candidates($callbackType) as $headerName) {
        $value = strtolower(trim(fahswe_header_value($headers, $headerName)));
        if ($value !== '') {
            return $value;
        }
    }
    return '';
}

/**
 * @return list<string>
 */
function fahswe_inbound_path_candidates(?string $fallbackPath = null): array
{
    $paths = [];

    if ($fallbackPath !== null && $fallbackPath !== '') {
        $paths[] = $fallbackPath;
    }

    $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
    $requestPath = parse_url($uri, PHP_URL_PATH);
    if (is_string($requestPath) && $requestPath !== '') {
        $paths[] = $requestPath;
    }

    $scriptName = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
    if ($scriptName !== '') {
        $paths[] = $scriptName;
    }

    $phpSelf = (string) ($_SERVER['PHP_SELF'] ?? '');
    if ($phpSelf !== '') {
        $paths[] = $phpSelf;
    }

    $normalized = [];
    foreach ($paths as $path) {
        if ($path === '') {
            continue;
        }
        if ($path[0] !== '/') {
            $path = '/' . $path;
        }
        $normalized[] = $path;
        if (substr($path, -1) === '/' && strlen($path) > 1) {
            $normalized[] = rtrim($path, '/');
        }
    }

    return array_values(array_unique($normalized));
}

function fahswe_verify_inbound_signature(
    string $method,
    string $body,
    array $headers,
    ?string $callbackType = null,
    ?string $path = null
): bool {
    if (!(bool) (fahswe_config()['verify_callback_signature'] ?? true)) {
        return true;
    }

    $timestamp = trim(fahswe_header_value($headers, 'X-Fah-Timestamp'));
    $nonce = trim(fahswe_header_value($headers, 'X-Fah-Nonce'));
    $signature = fahswe_pick_inbound_signature($headers, $callbackType);
    $appId = trim(fahswe_header_value($headers, 'X-Fah-App-Id'));

    if ($timestamp === '' || $nonce === '' || $signature === '') {
        return false;
    }

    if ($appId !== '' && $appId !== (string) fahswe_config()['app_id']) {
        return false;
    }

    $secret = fahswe_require_secret();
    $match = fahswe_match_inbound_callback_signature($timestamp, $nonce, $body, $signature, $secret);

    return $match['ok'];
}

function fahswe_request_path(): string
{
    $candidates = fahswe_inbound_path_candidates();
    return $candidates[0] ?? '/';
}
