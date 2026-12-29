<?php
/**
 * Deployable CORS for admin portals → API host.
 * public/config.php is gitignored, so production may miss portal origins;
 * include this from tracked API entrypoints (e.g. agency_manager.php).
 */
if (!function_exists('api_ensure_portal_cors')) {
    function api_ensure_portal_cors(): void
    {
        if (headers_sent()) {
            return;
        }

        foreach (headers_list() as $h) {
            if (stripos($h, 'Access-Control-Allow-Origin:') === 0) {
                return;
            }
        }

        $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
        if ($origin === '') {
            return;
        }

        $originHost = strtolower((string) (parse_url($origin, PHP_URL_HOST) ?? ''));
        if ($originHost === '') {
            return;
        }

        $allowed = (
            $originHost === 'swanstarvoice.online'
            || str_ends_with($originHost, '.swanstarvoice.online')
            || $originHost === 'localhost'
            || $originHost === '127.0.0.1'
        );
        if (!$allowed) {
            return;
        }

        header('Access-Control-Allow-Origin: ' . $origin);
        header('Vary: Origin');
        header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With, Accept');
        header('Access-Control-Allow-Credentials: true');

        if (strcasecmp((string) ($_SERVER['REQUEST_METHOD'] ?? ''), 'OPTIONS') === 0) {
            http_response_code(204);
            exit;
        }
    }
}

api_ensure_portal_cors();
