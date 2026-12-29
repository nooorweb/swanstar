<?php

if (!defined('ADMIN_API_BASE_URL')) {
    define('ADMIN_API_BASE_URL', 'https://swanstarvoice.online');
}

if (!function_exists('admin_portal_api_base_url')) {
    function admin_portal_api_base_url(): string
    {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = isset($_SERVER['HTTP_HOST']) ? trim((string) $_SERVER['HTTP_HOST']) : 'swanstarvoice.online';
        $host = explode(':', $host)[0];
        return $scheme . '://' . ($host !== '' ? $host : 'swanstarvoice.online');
    }
}

if (!function_exists('admin_banner_api_base_url')) {
    function admin_banner_api_base_url(): string
    {
        return admin_portal_api_base_url();
    }
}

if (!function_exists('render_admin_app_config')) {
    function render_admin_app_config()
    {
        $config = [
            'apiBaseUrl' => admin_portal_api_base_url(),
            'bannerApiBaseUrl' => admin_banner_api_base_url(),
            'apiHost' => 'swanstarvoice.online',
            'legacyApiHosts' => [
                'swanstarvoice.online', 'www.swanstarvoice.online', 'swanstarvoice.online',
            ],
        ];

        $configJson = json_encode($config, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return '<script>
window.ADMIN_APP_CONFIG = ' . $configJson . ';
(function () {
    const config = window.ADMIN_APP_CONFIG || {};
    const apiBaseUrl = config.apiBaseUrl || window.location.origin;
    const legacyHosts = Array.isArray(config.legacyApiHosts) ? config.legacyApiHosts : [];

    function normalizeAdminApiUrl(input) {
        if (typeof input !== "string" || input === "") {
            return input;
        }

        try {
            const parsed = new URL(input, window.location.origin);
            if (legacyHosts.includes(parsed.hostname) || parsed.hostname.endsWith(".swanstarvoice.online")) {
                return apiBaseUrl + parsed.pathname + parsed.search + parsed.hash;
            }
        } catch (error) {
            return input;
        }

        return input;
    }

    window.normalizeAdminApiUrl = normalizeAdminApiUrl;

    const originalFetch = window.fetch;
    if (typeof originalFetch === "function") {
        window.fetch = function (resource, init) {
            if (typeof resource === "string") {
                resource = normalizeAdminApiUrl(resource);
            } else if (resource instanceof Request) {
                resource = new Request(normalizeAdminApiUrl(resource.url), resource);
            }
            return originalFetch.call(this, resource, init);
        };
    }

    const originalXhrOpen = XMLHttpRequest.prototype.open;
    XMLHttpRequest.prototype.open = function (method, url) {
        const normalizedUrl = typeof url === "string" ? normalizeAdminApiUrl(url) : url;
        return originalXhrOpen.apply(this, [method, normalizedUrl, ...Array.prototype.slice.call(arguments, 2)]);
    };

    function patchJQueryAjax() {
        if (!window.jQuery || !window.jQuery.ajax || window.jQuery.__adminApiPatched) {
            return;
        }

        const originalAjax = window.jQuery.ajax;
        window.jQuery.ajax = function (url, options) {
            if (typeof url === "string") {
                url = normalizeAdminApiUrl(url);
            } else if (url && typeof url === "object" && typeof url.url === "string") {
                url.url = normalizeAdminApiUrl(url.url);
            }

            if (options && typeof options.url === "string") {
                options.url = normalizeAdminApiUrl(options.url);
            }

            return originalAjax.call(this, url, options);
        };

        window.jQuery.__adminApiPatched = true;
    }

    patchJQueryAjax();

    let jqueryPatchAttempts = 0;
    const jqueryPatchTimer = window.setInterval(function () {
        patchJQueryAjax();
        jqueryPatchAttempts += 1;

        if ((window.jQuery && window.jQuery.__adminApiPatched) || jqueryPatchAttempts >= 20) {
            window.clearInterval(jqueryPatchTimer);
        }
    }, 250);
})();
</script>';
    }
}
