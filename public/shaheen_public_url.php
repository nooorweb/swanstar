<?php
/**
 * Normalize media URLs to the current app host (Flutter BASE_URL / HTTP_HOST).
 */
if (!function_exists('shaheen_public_url')) {
    function shaheen_public_url($url)
    {
        if ($url === null || $url === '') {
            return $url;
        }

        $url = trim((string) $url);
        if ($url === '') {
            return $url;
        }

        require_once __DIR__ . '/mobile_api_compat_helper.php';

        $badHosts = [
            'api.shaheenapp.com',
            'shaheenapp.com',
            'www.shaheenapp.com',
            'api.onizaapp.com',
            'onizaapp.com',
            'your-domain.com',
            'www.your-domain.com',
        ];

        if (preg_match('~^https?://~i', $url)) {
            $parts = parse_url($url);
            $host = strtolower((string) ($parts['host'] ?? ''));
            $path = ltrim((string) ($parts['path'] ?? ''), '/');
            $query = isset($parts['query']) ? ('?' . $parts['query']) : '';
            $currentHost = strtolower(explode(':', (string) ($_SERVER['HTTP_HOST'] ?? ''))[0]);

            if ($host === $currentHost || $host === 'www.' . $currentHost) {
                return $url;
            }

            if (in_array($host, $badHosts, true) || $host === '') {
                return mobile_absolutize_url($path) . $query;
            }

            $knownHosts = [
                'swanstarvoice.online', 'www.swanstarvoice.online',
                'swanstarvoice.online', 'www.swanstarvoice.online',
                'swanstarvoice.online', 'www.swanstarvoice.online',
                'swanstarvoice.online', 'www.swanstarvoice.online',
                'swanstarvoice.online', 'www.swanstarvoice.online',
                'foorparty.online', 'www.foorparty.online',
            ];
            if ($currentHost !== '' && in_array($host, $knownHosts, true)) {
                return mobile_absolutize_url($path) . $query;
            }

            return $url;
        }

        return mobile_absolutize_url($url);
    }
}
