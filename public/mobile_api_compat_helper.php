<?php
/**
 * Mobile app compatibility (Flutter ApiConstants) — no app update required.
 */
if (!function_exists('mobile_read_auth_header')) {
    function mobile_read_auth_header(): string
    {
        $headers = [];
        if (function_exists('apache_request_headers')) {
            $headers = apache_request_headers();
        } elseif (function_exists('getallheaders')) {
            $headers = getallheaders();
        }

        $auth = $headers['Authorization'] ?? $headers['authorization'] ?? $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        if ($auth === '' && !empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
            $auth = (string) $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
        }
        return trim((string) $auth);
    }
}

if (!function_exists('mobile_api_token_valid')) {
    /**
     * Accepts: Bearer <CHANGE_ME>, bearer<CHANGE_ME>,
     * Bearer without space, raw token, and token query param.
     */
    function mobile_api_token_valid(string $apiToken): bool
    {
        $expected = trim($apiToken);
        if ($expected === '') {
            return false;
        }

        $auth = mobile_read_auth_header();
        $candidates = array_unique(array_filter([
            $auth,
            $_GET['token'] ?? '',
            $_POST['token'] ?? '',
            $_GET['api_token'] ?? '',
            $_POST['api_token'] ?? '',
        ], static fn ($v) => trim((string) $v) !== ''));

        $valid = [
            $expected,
            'Bearer ' . $expected,
            'bearer ' . $expected,
            'Bearer' . $expected,
            'bearer' . $expected,
        ];

        foreach ($candidates as $candidate) {
            $candidate = trim((string) $candidate);
            if (in_array($candidate, $valid, true)) {
                return true;
            }
            if (strcasecmp($candidate, 'Bearer ' . $expected) === 0) {
                return true;
            }
            if (strcasecmp($candidate, 'bearer' . $expected) === 0) {
                return true;
            }
        }

        return false;
    }
}

if (!function_exists('mobile_media_base_url')) {
    function mobile_media_base_url(): string
    {
        if (function_exists('banner_app_base_url')) {
            return banner_app_base_url();
        }

        return 'https://swanstarvoice.online';
    }
}

if (!function_exists('mobile_sanitize_profile_url')) {
    /** Drop placeholder / junk profile_url values from bad imports or admin typos. */
    function mobile_sanitize_profile_url(?string $url): string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return '';
        }
        $lower = strtolower($url);
        $junk = [
            'null', 'none', 'na', 'n/a', '-', 'yyyy', 'profile url', 'profile_url',
            'profileurl', 'url', 'test', 'default', 'no image', 'noimage',
        ];
        if (in_array($lower, $junk, true)) {
            return '';
        }
        if (strlen($url) < 4 && !preg_match('~^https?://~i', $url)) {
            return '';
        }
        if (preg_match('~^https?://~i', $url) && strlen($url) < 12) {
            return '';
        }
        return $url;
    }
}

if (!function_exists('mobile_absolutize_url')) {
    function mobile_absolutize_url(?string $url): string
    {
        $url = mobile_sanitize_profile_url($url);
        if ($url === '') {
            return '';
        }
        if (preg_match('~^https?://~i', $url)) {
            return $url;
        }

        return mobile_media_base_url() . '/' . ltrim($url, '/');
    }
}
