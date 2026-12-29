<?php
/**
 * Public deposit wallet settings (USDT / crypto) for api-h5 payment-method page.
 */
if (!function_exists('payment_wallet_defaults_for_key')) {
    function payment_wallet_defaults_for_key(string $appKey): array
    {
        $appKey = strtolower(trim($appKey));
        if ($appKey === 'foorparty') {
            return [
                'wallet_address' => 'TFKv4cCmE6Mbh2ePeJnnzth5ZgmFmzE9j6',
                'network_label' => 'Tron (TRC20)',
                'coin_label' => 'USDT',
                'method_label' => 'Send USDT (TRC20)',
                'page_subtitle' => 'Send USDT on the Tron (TRC20) network only. You may use any wallet or exchange. Always verify the wallet address before sending.',
            ];
        }
        if ($appKey === 'oniza') {
            return [
                'wallet_address' => 'TJn8aE4Az91XA63hsMYo7WLzJLGo5HCy2M',
                'network_label' => 'Tron (TRC20)',
                'coin_label' => 'USDT',
                'method_label' => 'Send USDT (TRC20)',
                'page_subtitle' => 'Send USDT on the Tron (TRC20) network only. You may use any wallet or exchange. Always verify the wallet address before sending.',
            ];
        }
        return [
            'wallet_address' => 'THhXxikd5NJ23fBwcRX9Y7z7WzLYMUzWCx',
            'network_label' => 'Tron (TRC20)',
            'coin_label' => 'USDT',
            'method_label' => 'Send USDT (TRC20)',
            'page_subtitle' => 'Send USDT on the Tron (TRC20) network only. You may use any wallet or exchange. Always verify the wallet address before sending.',
        ];
    }
}

if (!function_exists('payment_wallet_defaults')) {
    function payment_wallet_defaults(): array
    {
        $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
        $dir = str_replace('\\', '/', __DIR__);

        if (strpos($host, 'foorparty') !== false || strpos($dir, 'foorparty') !== false) {
            return payment_wallet_defaults_for_key('foorparty');
        }
        if (strpos($host, 'oniza') !== false || strpos($dir, 'oniza-voice') !== false) {
            return payment_wallet_defaults_for_key('oniza');
        }
        return payment_wallet_defaults_for_key('sukoon');
    }
}

if (!function_exists('payment_wallet_app_base_url')) {
    function payment_wallet_app_base_url(?array $app = null): string
    {
        if ($app && !empty($app['domain']) && $app['domain'] !== 'localhost') {
            return 'https://' . preg_replace('/^https?:\/\//', '', (string) $app['domain']);
        }
        return payment_wallet_base_url();
    }
}

if (!function_exists('payment_wallet_base_url')) {
    function payment_wallet_base_url(): string
    {
        if (function_exists('app_base_url')) {
            $base = app_base_url();
            if ($base !== '') {
                return rtrim($base, '/');
            }
        }
        if (function_exists('banner_app_base_url')) {
            return rtrim(banner_app_base_url(), '/');
        }
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        return $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
    }
}

if (!function_exists('payment_wallet_ensure_table')) {
    function payment_wallet_ensure_table(mysqli $conn): void
    {
        $conn->query("
            CREATE TABLE IF NOT EXISTS payment_wallet_settings (
                id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
                wallet_address VARCHAR(120) NOT NULL,
                network_label VARCHAR(120) NOT NULL DEFAULT 'Tron (TRC20)',
                coin_label VARCHAR(40) NOT NULL DEFAULT 'USDT',
                method_label VARCHAR(120) NOT NULL DEFAULT 'Send USDT (TRC20)',
                page_subtitle TEXT NULL,
                qr_image_path VARCHAR(255) DEFAULT NULL,
                updated_by INT DEFAULT NULL,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }
}

if (!function_exists('payment_wallet_qr_remote_url')) {
    function payment_wallet_qr_remote_url(string $walletAddress, int $size = 320): string
    {
        return 'https://api.qrserver.com/v1/create-qr-code/?size=' . $size . 'x' . $size
            . '&data=' . rawurlencode(trim($walletAddress));
    }
}

if (!function_exists('payment_wallet_generate_qr_file')) {
    function payment_wallet_generate_qr_file(string $walletAddress, ?string $publicRoot = null): ?string
    {
        $walletAddress = trim($walletAddress);
        if ($walletAddress === '') {
            return null;
        }

        $root = $publicRoot ? rtrim($publicRoot, '/\\') : __DIR__;
        $dir = $root . '/uploads/payment_wallet';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        $hash = substr(sha1(strtolower($walletAddress)), 0, 16);
        $filename = 'qr_' . $hash . '.png';
        $fullPath = $dir . '/' . $filename;
        $relative = 'uploads/payment_wallet/' . $filename;

        if (is_file($fullPath) && filesize($fullPath) > 500) {
            return $relative;
        }

        $remote = payment_wallet_qr_remote_url($walletAddress, 360);
        $ctx = stream_context_create(['http' => ['timeout' => 15, 'user_agent' => 'PaymentWallet/1.0']]);
        $bytes = @file_get_contents($remote, false, $ctx);
        if ($bytes === false || strlen($bytes) < 200) {
            return null;
        }

        if (@file_put_contents($fullPath, $bytes) === false) {
            return null;
        }

        return $relative;
    }
}

if (!function_exists('payment_wallet_row_to_payload')) {
    function payment_wallet_row_to_payload(array $row, ?array $app = null): array
    {
        $base = payment_wallet_app_base_url($app);
        $publicRoot = $app['public_path'] ?? null;
        $version = strtotime((string) ($row['updated_at'] ?? 'now')) ?: time();
        $qrPath = trim((string) ($row['qr_image_path'] ?? ''));
        if ($qrPath === '') {
            $qrPath = payment_wallet_generate_qr_file((string) $row['wallet_address'], $publicRoot) ?: '';
        }
        $qrUrl = $qrPath !== ''
            ? $base . '/' . ltrim($qrPath, '/') . '?v=' . $version
            : payment_wallet_qr_remote_url((string) $row['wallet_address']) . '&v=' . $version;

        return [
            'status' => 'success',
            'app_key' => (string) ($app['key'] ?? ''),
            'app_label' => (string) ($app['label'] ?? ''),
            'wallet_address' => (string) $row['wallet_address'],
            'network_label' => (string) $row['network_label'],
            'coin_label' => (string) $row['coin_label'],
            'method_label' => (string) $row['method_label'],
            'page_subtitle' => (string) ($row['page_subtitle'] ?? ''),
            'qr_image_url' => $qrUrl,
            'payment_page_url' => $base . '/api-h5/?p=payment-method',
            'updated_at' => (string) ($row['updated_at'] ?? ''),
            'version' => $version,
        ];
    }
}

if (!function_exists('payment_wallet_get_config')) {
    function payment_wallet_get_config(mysqli $conn, ?array $app = null): array
    {
        payment_wallet_ensure_table($conn);
        $appKey = (string) ($app['key'] ?? '');
        $defaults = $appKey !== '' ? payment_wallet_defaults_for_key($appKey) : payment_wallet_defaults();
        $publicRoot = $app['public_path'] ?? null;

        $result = $conn->query('SELECT * FROM payment_wallet_settings WHERE id = 1 LIMIT 1');
        if ($result && $row = $result->fetch_assoc()) {
            return payment_wallet_row_to_payload($row, $app);
        }

        $stmt = $conn->prepare('
            INSERT INTO payment_wallet_settings
                (id, wallet_address, network_label, coin_label, method_label, page_subtitle)
            VALUES (1, ?, ?, ?, ?, ?)
        ');
        $stmt->bind_param(
            'sssss',
            $defaults['wallet_address'],
            $defaults['network_label'],
            $defaults['coin_label'],
            $defaults['method_label'],
            $defaults['page_subtitle']
        );
        $stmt->execute();
        $stmt->close();

        $qr = payment_wallet_generate_qr_file($defaults['wallet_address'], $publicRoot);
        if ($qr) {
            $conn->query("UPDATE payment_wallet_settings SET qr_image_path = '" . $conn->real_escape_string($qr) . "' WHERE id = 1");
        }

        return payment_wallet_get_config($conn, $app);
    }
}

if (!function_exists('payment_wallet_save_config')) {
    function payment_wallet_save_config(mysqli $conn, array $input, int $adminId = 0, ?array $app = null): array
    {
        payment_wallet_ensure_table($conn);
        payment_wallet_get_config($conn, $app);
        $publicRoot = $app['public_path'] ?? null;

        $wallet = trim((string) ($input['wallet_address'] ?? ''));
        $network = trim((string) ($input['network_label'] ?? 'Tron (TRC20)'));
        $coin = trim((string) ($input['coin_label'] ?? 'USDT'));
        $method = trim((string) ($input['method_label'] ?? 'Send ' . $coin . ' (' . $network . ')'));
        $subtitle = trim((string) ($input['page_subtitle'] ?? ''));

        if ($wallet === '') {
            return ['status' => 'error', 'message' => 'Wallet address is required'];
        }
        if (strlen($wallet) < 8 || strlen($wallet) > 120) {
            return ['status' => 'error', 'message' => 'Wallet address length looks invalid'];
        }

        $qrPath = payment_wallet_generate_qr_file($wallet, $publicRoot);
        if (!$qrPath) {
            return ['status' => 'error', 'message' => 'Could not generate QR code for this wallet address'];
        }

        $stmt = $conn->prepare('
            UPDATE payment_wallet_settings
            SET wallet_address = ?, network_label = ?, coin_label = ?, method_label = ?,
                page_subtitle = ?, qr_image_path = ?, updated_by = ?
            WHERE id = 1
        ');
        $stmt->bind_param('ssssssi', $wallet, $network, $coin, $method, $subtitle, $qrPath, $adminId);
        $stmt->execute();
        $stmt->close();

        return payment_wallet_get_config($conn, $app);
    }
}

if (!function_exists('payment_wallet_save_uploaded_qr')) {
    function payment_wallet_save_uploaded_qr(mysqli $conn, array $file, int $adminId = 0, ?array $app = null): array
    {
        payment_wallet_ensure_table($conn);
        if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            return ['status' => 'error', 'message' => 'QR image upload missing'];
        }

        $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        $mime = mime_content_type($file['tmp_name']) ?: '';
        if (!isset($allowed[$mime])) {
            return ['status' => 'error', 'message' => 'QR must be JPG, PNG, or WebP'];
        }
        if (($file['size'] ?? 0) > 4 * 1024 * 1024) {
            return ['status' => 'error', 'message' => 'QR image must be under 4 MB'];
        }

        $publicRoot = $app['public_path'] ?? __DIR__;
        $dir = rtrim($publicRoot, '/\\') . '/uploads/payment_wallet';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $name = 'qr_custom_' . time() . '.' . $allowed[$mime];
        $relative = 'uploads/payment_wallet/' . $name;
        $full = rtrim($publicRoot, '/\\') . '/' . $relative;
        if (!move_uploaded_file($file['tmp_name'], $full)) {
            return ['status' => 'error', 'message' => 'Failed to save uploaded QR image'];
        }

        $stmt = $conn->prepare('UPDATE payment_wallet_settings SET qr_image_path = ?, updated_by = ? WHERE id = 1');
        $stmt->bind_param('si', $relative, $adminId);
        $stmt->execute();
        $stmt->close();

        return payment_wallet_get_config($conn, $app);
    }
}
