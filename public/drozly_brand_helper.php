<?php
/**
 * Swan Star branding (Oniza codebase / oniza-voice install).
 * APIs stay on https://swanstarvoice.online — portal on https://www.swanstarvoice.online
 */

if (!function_exists('drozly_is_install')) {
    function drozly_is_install(): bool
    {
        $dir = str_replace('\\', '/', __DIR__);
        if (strpos($dir, 'oniza-voice') !== false || strpos($dir, '/oniza') !== false) {
            return true;
        }
        $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
        $host = explode(':', $host)[0];
        return str_contains($host, 'drozlychat')
            || str_contains($host, 'onizavoice')
            || str_contains($host, 'oniza');
    }
}

if (!function_exists('drozly_brand_name')) {
    function drozly_brand_name(): string
    {
        return 'Swan Star';
    }
}

if (!function_exists('drozly_api_host')) {
    function drozly_api_host(): string
    {
        return 'swanstarvoice.online';
    }
}

if (!function_exists('drozly_portal_host')) {
    function drozly_portal_host(): string
    {
        return 'www.swanstarvoice.online';
    }
}

if (!function_exists('drozly_api_base_url')) {
    function drozly_api_base_url(): string
    {
        return 'https://swanstarvoice.online';
    }
}

if (!function_exists('drozly_portal_base_url')) {
    function drozly_portal_base_url(): string
    {
        return 'https://www.swanstarvoice.online';
    }
}

/** @deprecated Use drozly_api_base_url() for API/mobile URLs. */
if (!function_exists('drozly_base_url')) {
    function drozly_base_url(): string
    {
        return drozly_api_base_url();
    }
}

if (!function_exists('drozly_logo_url')) {
    function drozly_logo_url(): string
    {
        return drozly_portal_base_url() . '/static/logo1.png?v=5';
    }
}

if (!function_exists('drozly_support_email')) {
    function drozly_support_email(): string
    {
        return 'support@swanstarvoice.online';
    }
}
