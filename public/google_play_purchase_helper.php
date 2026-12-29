<?php
/**
 * Google Play Developer API & Purchase Verification Helper
 * Integrates with Google Play Android Developer API (purchases.products.get and acknowledge).
 */
declare(strict_types=1);

if (!function_exists('ensure_play_iap_orders_table')) {
    function ensure_play_iap_orders_table(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        $conn->query("
            CREATE TABLE IF NOT EXISTS play_iap_orders (
                id BIGINT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                product_id VARCHAR(100) NOT NULL,
                purchase_token VARCHAR(512) NOT NULL,
                order_id VARCHAR(100) NULL,
                package_name VARCHAR(128) NOT NULL DEFAULT 'com.company.swanstar',
                coins_credited INT NOT NULL DEFAULT 0,
                google_payload LONGTEXT NULL,
                status VARCHAR(32) NOT NULL DEFAULT 'pending',
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_purchase_token (purchase_token(255)),
                INDEX idx_user_id (user_id),
                INDEX idx_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");
    }
}

if (!function_exists('play_iap_package_name')) {
    function play_iap_package_name(): string
    {
        return getenv('GOOGLE_PLAY_PACKAGE_NAME') ?: 'com.company.swanstar';
    }
}

if (!function_exists('play_iap_product_catalog')) {
    /** Gold credited for each Swan Star Play product. Sukoon pack ids are not accepted. */
    function play_iap_product_catalog(): array
    {
        return [
            'coins_usd_099' => 650000,
            'coins_usd_499' => 3276000,
            'coins_usd_999' => 6559000,
        ];
    }
}

if (!function_exists('play_iap_product_display')) {
    /** @return array<string,array{gold:int,usd:float,label:string}> */
    function play_iap_product_display(): array
    {
        return [
            'coins_usd_099' => ['gold' => 650000, 'usd' => 0.99, 'label' => '650,000 Coins'],
            'coins_usd_499' => ['gold' => 3276000, 'usd' => 4.99, 'label' => '3,276,000 Coins'],
            'coins_usd_999' => ['gold' => 6559000, 'usd' => 9.99, 'label' => '6,559,000 Coins'],
        ];
    }
}

if (!function_exists('play_service_account_is_sukoon')) {
    function play_service_account_is_sukoon(array $creds): bool
    {
        $blob = strtolower(
            (string) ($creds['project_id'] ?? '')
            . ' '
            . (string) ($creds['client_email'] ?? '')
        );
        return str_contains($blob, 'sukoon') || str_contains($blob, 'shaheen');
    }
}

if (!function_exists('get_google_play_credentials')) {
    /**
     * Load the Swan Star Play service account. Never the Sukoon / Shaheen key.
     */
    function get_google_play_credentials(): ?array
    {
        $candidatePaths = [
            defined('GOOGLE_PLAY_SERVICE_ACCOUNT_PATH') ? GOOGLE_PLAY_SERVICE_ACCOUNT_PATH : '',
            getenv('GOOGLE_PLAY_SERVICE_ACCOUNT_JSON') ?: '',
            __DIR__ . '/google_play_service_account.json',
            __DIR__ . '/firebase_service_account.json',
            '/var/www/swanstar/google_play_service_account.json',
            '/var/www/swanstar/public/firebase_service_account.json',
        ];

        foreach ($candidatePaths as $path) {
            if ($path === '' || !is_file($path)) {
                continue;
            }
            if (stripos($path, 'sukoon') !== false || stripos($path, 'shaheen') !== false) {
                continue;
            }
            $json = @file_get_contents($path);
            if ($json === false || $json === '') {
                continue;
            }
            $creds = json_decode($json, true);
            if (!is_array($creds) || empty($creds['private_key']) || empty($creds['client_email'])) {
                continue;
            }
            if (play_service_account_is_sukoon($creds)) {
                continue;
            }
            return $creds;
        }
        return null;
    }
}

if (!function_exists('get_google_play_access_token')) {
    /**
     * Generate OAuth2 access token for Google Play Android Developer API using RS256 JWT.
     */
    function get_google_play_access_token(array $creds): ?string
    {
        static $tokenCache = null;
        static $expiresAt = 0;

        if ($tokenCache !== null && time() < ($expiresAt - 60)) {
            return $tokenCache;
        }

        $now = time();
        $tokenUri = $creds['token_uri'] ?? 'https://oauth2.googleapis.com/token';
        $payload = [
            'iss' => $creds['client_email'],
            'scope' => 'https://www.googleapis.com/auth/androidpublisher',
            'aud' => $tokenUri,
            'iat' => $now,
            'exp' => $now + 3600,
        ];
        $header = ['alg' => 'RS256', 'typ' => 'JWT'];
        $b64header = rtrim(strtr(base64_encode((string) json_encode($header)), '+/', '-_'), '=');
        $b64payload = rtrim(strtr(base64_encode((string) json_encode($payload)), '+/', '-_'), '=');
        $signature_input = $b64header . '.' . $b64payload;
        $key = (string) $creds['private_key'];
        if (strpos($key, '\\n') !== false) {
            $key = str_replace('\\n', "\n", $key);
        }
        $sig = '';
        if (!@openssl_sign($signature_input, $sig, $key, OPENSSL_ALGO_SHA256)) {
            return null;
        }
        $b64sig = rtrim(strtr(base64_encode($sig), '+/', '-_'), '=');
        $jwt = $signature_input . '.' . $b64sig;

        $ch = curl_init($tokenUri);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => 'grant_type=urn:ietf:params:oauth:grant-type:jwt-bearer&assertion=' . urlencode($jwt),
            CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
        ]);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode !== 200 || !$response) {
            return null;
        }
        $data = json_decode((string) $response, true);
        if (!is_array($data) || empty($data['access_token'])) {
            return null;
        }

        $tokenCache = (string) $data['access_token'];
        $expiresAt = time() + ((int) ($data['expires_in'] ?? 3600));
        return $tokenCache;
    }
}

if (!function_exists('verify_google_play_purchase')) {
    /**
     * Call Google Play Developer API: purchases.products.get
     *
     * @return array{ok:bool,message?:string,purchaseState?:int,data?:array,access_token?:string}
     */
    function verify_google_play_purchase(string $packageName, string $productId, string $purchaseToken): array
    {
        $creds = get_google_play_credentials();
        if ($creds === null) {
            return [
                'ok' => false,
                'message' => 'Google Play Service Account key not configured on server',
            ];
        }

        $accessToken = get_google_play_access_token($creds);
        if ($accessToken === null || $accessToken === '') {
            return [
                'ok' => false,
                'message' => 'Failed to generate Google Play OAuth2 access token',
            ];
        }

        $url = sprintf(
            'https://androidpublisher.googleapis.com/androidpublisher/v3/applications/%s/purchases/products/%s/tokens/%s',
            urlencode($packageName),
            urlencode($productId),
            urlencode($purchaseToken)
        );

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $accessToken,
                'Accept: application/json',
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
        ]);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode !== 200 || !$response) {
            return [
                'ok' => false,
                'message' => 'Google Play API returned error code ' . $httpCode,
                'http_code' => $httpCode,
                'raw' => $response,
            ];
        }

        $data = json_decode((string) $response, true);
        if (!is_array($data)) {
            return [
                'ok' => false,
                'message' => 'Invalid response payload from Google Play API',
            ];
        }

        $purchaseState = isset($data['purchaseState']) ? (int) $data['purchaseState'] : -1;
        if ($purchaseState !== 0) { // 0 = Purchased
            return [
                'ok' => false,
                'message' => 'Purchase state is not purchased (state=' . $purchaseState . ')',
                'purchaseState' => $purchaseState,
                'data' => $data,
            ];
        }

        $googleProductId = trim((string) ($data['productId'] ?? ''));
        if ($googleProductId !== '' && $googleProductId !== $productId) {
            return [
                'ok' => false,
                'message' => 'product mismatch',
                'data' => $data,
            ];
        }

        return [
            'ok' => true,
            'purchaseState' => 0,
            'data' => $data,
            'access_token' => $accessToken,
        ];
    }
}

if (!function_exists('acknowledge_google_play_purchase')) {
    /**
     * Call Google Play Developer API: purchases.products.acknowledge
     */
    function acknowledge_google_play_purchase(string $packageName, string $productId, string $purchaseToken, ?string $accessToken = null): bool
    {
        if ($accessToken === null || $accessToken === '') {
            $creds = get_google_play_credentials();
            if ($creds === null) {
                return false;
            }
            $accessToken = get_google_play_access_token($creds);
            if ($accessToken === null || $accessToken === '') {
                return false;
            }
        }

        $url = sprintf(
            'https://androidpublisher.googleapis.com/androidpublisher/v3/applications/%s/purchases/products/%s/tokens/%s:acknowledge',
            urlencode($packageName),
            urlencode($productId),
            urlencode($purchaseToken)
        );

        $body = json_encode(['developerPayload' => 'SwanStar']);
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $accessToken,
                'Content-Type: application/json',
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
        ]);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return $httpCode === 200 || $httpCode === 204;
    }
}

if (!function_exists('refund_google_play_order')) {
    /**
     * Call Google Play Developer API: orders.refund
     */
    function refund_google_play_order(string $packageName, string $orderId, bool $revoke = true, ?string $accessToken = null): array
    {
        if ($accessToken === null || $accessToken === '') {
            $creds = get_google_play_credentials();
            if ($creds === null) {
                return ['ok' => false, 'message' => 'Service account missing'];
            }
            $accessToken = get_google_play_access_token($creds);
            if ($accessToken === null || $accessToken === '') {
                return ['ok' => false, 'message' => 'Failed to generate access token'];
            }
        }

        $url = sprintf(
            'https://androidpublisher.googleapis.com/androidpublisher/v3/applications/%s/orders/%s:refund%s',
            urlencode($packageName),
            urlencode($orderId),
            $revoke ? '?revoke=true' : ''
        );

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $accessToken,
                'Content-Length: 0',
                'Accept: application/json',
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
        ]);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $data = json_decode((string)$response, true) ?: [];
        $isAlreadyRefunded = false;

        // If it's an error, check if it says already refunded
        if ($httpCode !== 200 && $httpCode !== 204) {
            $errMessage = $data['error']['message'] ?? '';
            if (stripos($errMessage, 'already refunded') !== false || stripos($errMessage, 'has been refunded') !== false || stripos($errMessage, 'is not refundable') !== false) {
                $isAlreadyRefunded = true;
            }
            return [
                'ok' => false,
                'already_refunded' => $isAlreadyRefunded,
                'message' => 'Play API Error: ' . $errMessage,
                'http_code' => $httpCode,
                'raw' => $response
            ];
        }

        return [
            'ok' => true,
            'already_refunded' => false,
            'raw' => $response,
            'data' => $data
        ];
    }
}

if (!function_exists('list_google_play_voided_purchases')) {
    /**
     * Call Google Play Developer API: purchases.voidedpurchases.list
     *
     * @return array{ok:bool,message?:string,voidedPurchases?:list<array>,nextPageToken?:?string,http_code?:int,raw?:mixed}
     */
    function list_google_play_voided_purchases(
        string $packageName,
        int $startTimeMs = 0,
        int $endTimeMs = 0,
        int $maxResults = 100,
        ?string $pageToken = null,
        int $type = 0,
        ?string $accessToken = null
    ): array {
        if ($accessToken === null || $accessToken === '') {
            $creds = get_google_play_credentials();
            if ($creds === null) {
                return ['ok' => false, 'message' => 'Service account missing'];
            }
            $accessToken = get_google_play_access_token($creds);
            if ($accessToken === null || $accessToken === '') {
                return ['ok' => false, 'message' => 'Failed to generate access token'];
            }
        }

        $query = [
            'maxResults' => max(1, min(1000, $maxResults)),
            'type' => $type, // 0 product, 1 subscription also include in-app
        ];
        if ($startTimeMs > 0) {
            $query['startTime'] = $startTimeMs;
        }
        if ($endTimeMs > 0) {
            $query['endTime'] = $endTimeMs;
        }
        if ($pageToken !== null && $pageToken !== '') {
            $query['token'] = $pageToken;
        }

        $url = sprintf(
            'https://androidpublisher.googleapis.com/androidpublisher/v3/applications/%s/purchases/voidedpurchases?%s',
            urlencode($packageName),
            http_build_query($query)
        );

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $accessToken,
                'Accept: application/json',
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
        ]);
        $response = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode !== 200 || !is_string($response) || $response === '') {
            $data = is_string($response) ? (json_decode($response, true) ?: []) : [];
            $errMessage = is_array($data) ? (string) ($data['error']['message'] ?? '') : '';
            return [
                'ok' => false,
                'message' => $errMessage !== '' ? $errMessage : ('Google Play voided API HTTP ' . $httpCode),
                'http_code' => $httpCode,
                'raw' => $response,
            ];
        }

        $data = json_decode($response, true);
        if (!is_array($data)) {
            return ['ok' => false, 'message' => 'Invalid voided purchases payload', 'http_code' => $httpCode];
        }

        $voided = [];
        if (!empty($data['voidedPurchases']) && is_array($data['voidedPurchases'])) {
            foreach ($data['voidedPurchases'] as $item) {
                if (is_array($item)) {
                    $voided[] = $item;
                }
            }
        }

        $next = null;
        if (!empty($data['tokenPagination']['nextPageToken'])) {
            $next = (string) $data['tokenPagination']['nextPageToken'];
        }

        return [
            'ok' => true,
            'voidedPurchases' => $voided,
            'nextPageToken' => $next,
            'access_token' => $accessToken,
            'raw' => $data,
        ];
    }
}

