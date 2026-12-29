<?php
declare(strict_types=1);

function fahswe_is_oniza(): bool
{
    $dir = strtolower(str_replace('\\', '/', __DIR__));
    if (strpos($dir, 'oniza-voice') !== false) {
        return true;
    }
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
    return $host !== '' && (str_contains($host, 'onizavoice') || str_contains($host, 'drozly'));
}

function fahswe_config(): array
{
    static $config = null;
    if ($config !== null) {
        return $config;
    }

    $defaults = [
        'app_id' => '<CHANGE_ME>',
        'channel' => '<CHANGE_ME>',
        'api_base' => 'https://game-api.fahswe.com',
        'api_secret' => '',
        // HUD shows balanceMinor as cents: gold_coins × 100 (20,000 gold → 2,000,000)
        'coins_per_minor_unit' => 100,
        'verify_callback_signature' => true,
        'fahswe_enabled' => false,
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

    $aliasFile = __DIR__ . '/fahswe_config.local.php';
    if (is_readable($aliasFile)) {
        $fromAlias = require $aliasFile;
        if (is_array($fromAlias)) {
            $defaults = array_merge($defaults, $fromAlias);
        }
    }

    if (fahswe_is_oniza()) {
        $onizaFile = __DIR__ . '/config.oniza.php';
        if (is_readable($onizaFile)) {
            $fromOniza = require $onizaFile;
            if (is_array($fromOniza)) {
                $defaults = array_merge($defaults, $fromOniza);
            }
        }
    }

    $envSecret = getenv('FAHSWE_API_SECRET');
    if ($envSecret !== false && trim($envSecret) !== '') {
        $defaults['api_secret'] = trim($envSecret);
    }

    $envAppId = getenv('FAHSWE_APP_ID');
    if ($envAppId !== false && trim($envAppId) !== '') {
        $defaults['app_id'] = trim($envAppId);
    }

    $envChannel = getenv('FAHSWE_CHANNEL');
    if ($envChannel !== false && trim($envChannel) !== '') {
        $defaults['channel'] = trim($envChannel);
    }

    $envBase = getenv('FAHSWE_API_BASE');
    if ($envBase !== false && trim($envBase) !== '') {
        $defaults['api_base'] = rtrim(trim($envBase), '/');
    }

    if (getenv('FAHSWE_SKIP_CALLBACK_VERIFY') === '1') {
        $defaults['verify_callback_signature'] = false;
    }

    $envEnabled = getenv('FAHSWE_ENABLED');
    if ($envEnabled !== false && trim((string) $envEnabled) !== '') {
        $defaults['fahswe_enabled'] = !in_array(strtolower(trim((string) $envEnabled)), ['0', 'false', 'no', 'off'], true);
    }

    $config = $defaults;
    return $config;
}

function fahswe_require_secret(): string
{
    $secret = (string) (fahswe_config()['api_secret'] ?? '');
    if ($secret === '') {
        fahswe_error('Fahswe API secret not configured on server', 500);
    }
    return $secret;
}
