<?php
declare(strict_types=1);

function hiveplay_is_oniza(): bool
{
    $dir = strtolower(str_replace('\\', '/', __DIR__));
    if (strpos($dir, 'oniza-voice') !== false) {
        return true;
    }
    $app = strtolower((string) (getenv('APP_CODE') ?: ''));
    if ($app === 'oniza') {
        return true;
    }
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
    return $host !== '' && (str_contains($host, 'onizavoice') || str_contains($host, 'drozly'));
}

function hiveplay_file_config(): array
{
    static $fileConfig = null;
    if ($fileConfig !== null) {
        return $fileConfig;
    }

    $defaults = [
        'app_id' => '<CHANGE_ME>',
        'app_key' => '<CHANGE_ME>',
        'env' => 'prod',
        'api_base' => 'https://api2023.duolepoker.com',
        'enabled' => false,
        'verify_callback_signature' => true,
        'timestamp_max_age' => 300,
        // Must stay >> longest live round. 900s (15m) was killing mid-session play
        // and leaving bets deducted with no result credit (wallet stuck near 0).
        'code_ttl_seconds' => 86400,
        'ss_token_ttl_seconds' => 315360000,
        // Idle gap after last bet before auto-refunding unsettled stakes.
        'orphan_refund_idle_seconds' => 300,
        'language' => 2,
    ];

    $exampleFile = __DIR__ . '/config.example.php';
    if (is_readable($exampleFile)) {
        $fromExample = require $exampleFile;
        if (is_array($fromExample)) {
            $defaults = array_merge($defaults, $fromExample);
        }
    }

    $localFile = __DIR__ . '/config.local.php';
    if (is_readable($localFile)) {
        $fromLocal = require $localFile;
        if (is_array($fromLocal)) {
            $defaults = array_merge($defaults, $fromLocal);
        }
    }

    // Oniza/Drozly merchant (app 100101). Loaded after local so a copied Sukoon
    // config.local.php cannot steal Oniza callbacks. Sukoon path never enters here.
    if (hiveplay_is_oniza()) {
        $onizaFile = __DIR__ . '/config.oniza.php';
        if (is_readable($onizaFile)) {
            $fromOniza = require $onizaFile;
            if (is_array($fromOniza)) {
                $defaults = array_merge($defaults, $fromOniza);
            }
        }
    }

    $envMap = [
        'HIVEPLAY_APP_ID' => 'app_id',
        'HIVEPLAY_APP_KEY' => 'app_key',
        'HIVEPLAY_ENV' => 'env',
        'HIVEPLAY_API_BASE' => 'api_base',
    ];
    foreach ($envMap as $envName => $key) {
        $value = getenv($envName);
        if ($value !== false && trim((string) $value) !== '') {
            $defaults[$key] = trim((string) $value);
        }
    }

    if (getenv('HIVEPLAY_SKIP_CALLBACK_VERIFY') === '1') {
        $defaults['verify_callback_signature'] = false;
    }

    $envEnabled = getenv('HIVEPLAY_ENABLED');
    if ($envEnabled !== false && trim((string) $envEnabled) !== '') {
        $defaults['enabled'] = !in_array(strtolower(trim((string) $envEnabled)), ['0', 'false', 'no', 'off'], true);
    }

    $defaults['api_base'] = rtrim((string) $defaults['api_base'], '/');
    $defaults['env'] = hiveplay_normalize_env((string) $defaults['env']);
    $fileConfig = $defaults;
    return $fileConfig;
}

function hiveplay_normalize_env(string $env): string
{
    $env = strtolower(trim($env));
    if (in_array($env, ['production', 'live', 'online'], true)) {
        return 'prod';
    }
    if (in_array($env, ['development', 'debug'], true)) {
        return 'dev';
    }
    if (!in_array($env, ['prod', 'test', 'dev'], true)) {
        return 'prod';
    }
    return $env;
}

function hiveplay_config(): array
{
    static $config = null;
    if ($config !== null) {
        return $config;
    }

    $merged = hiveplay_file_config();
    global $conn;
    if (isset($conn) && $conn instanceof mysqli && function_exists('hiveplay_load_config_row')) {
        $row = hiveplay_load_config_row($conn);
        if ($row === null && function_exists('hiveplay_ensure_schema')) {
            hiveplay_ensure_schema($conn);
            $row = hiveplay_load_config_row($conn);
        }
        if (is_array($row)) {
            foreach (['app_id', 'app_key', 'env', 'api_base'] as $key) {
                $dbKey = $key === 'api_base' ? 'api_base_url' : $key;
                $value = trim((string) ($row[$dbKey] ?? ''));
                if ($value !== '') {
                    $merged[$key] = $value;
                }
            }
            if (array_key_exists('enabled', $row) && $row['enabled'] !== null && $row['enabled'] !== '') {
                $merged['enabled'] = ((int) $row['enabled'] === 1);
            }
        }
    }

    $merged['api_base'] = rtrim((string) $merged['api_base'], '/');
    $merged['env'] = hiveplay_normalize_env((string) ($merged['env'] ?? 'prod'));
    $config = $merged;
    return $config;
}

function hiveplay_require_app_key(): string
{
    $key = (string) (hiveplay_config()['app_key'] ?? '');
    if ($key === '') {
        hiveplay_error('HivePlay app_key not configured on server', 500);
    }
    return $key;
}

function hiveplay_public_base_url(): string
{
    $host = strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? '')));
    if ($host === '' || $host === 'localhost' || strpos($host, '127.0.0.1') === 0) {
        return 'https://swanstarvoice.online';
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((string) ($_SERVER['SERVER_PORT'] ?? '') === '443');
    $scheme = $https ? 'https' : 'http';
    return $scheme . '://' . $host;
}

function hiveplay_callback_urls(): array
{
    $base = hiveplay_public_base_url();
    return [
        'sstoken' => $base . '/hiveplay_get_sstoken.php',
        'user_info' => $base . '/hiveplay_get_user_info.php',
        'change_balance' => $base . '/hiveplay_change_balance.php',
    ];
}
