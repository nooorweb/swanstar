<?php
/**
 * Server-side API health checks with cache (no bar-bar hits).
 * Used by admin API Health Monitor page only.
 * Keep in sync with tools/api_monitor/config.json
 */
if (!function_exists('health_monitor_apps')) {
    function health_monitor_apps(): array
    {
        return [
            ['id' => 'sukoon', 'name' => 'Sukoon', 'host' => 'swanstarvoice.online', 'test_user_id' => '90096738'],
            ['id' => 'swanstar', 'name' => 'Swan Star', 'host' => 'swanstarvoice.online', 'test_user_id' => '<CHANGE_ME_TEST_USER>'],
            ['id' => 'oniza', 'name' => 'Swan Star', 'host' => 'swanstarvoice.online', 'test_user_id' => '77'],
            ['id' => 'foorparty', 'name' => 'Foor Party', 'host' => 'foorparty.online', 'test_user_id' => '1'],
        ];
    }

    function health_monitor_http_checks(): array
    {
        return [
            ['key' => 'gift_categories', 'label' => 'Gift Categories', 'path' => '/get_gift_categories.php', 'mode' => 'success'],
            ['key' => 'gifts_list', 'label' => 'Gifts List', 'path' => '/get_gifts.php?limit=3', 'mode' => 'success'],
            ['key' => 'all_gifts', 'label' => 'All Gifts', 'path' => '/get_all_gifts.php?limit=3&nocache=1', 'mode' => 'success'],
            ['key' => 'send_gift', 'label' => 'Send Gift', 'path' => '/send_gift.php', 'method' => 'POST', 'post_fields' => [], 'mode' => 'alive'],
            ['key' => 'seat_gift', 'label' => 'Seat-Based Gift', 'path' => '/Seat-Based_Gifting_API.php', 'method' => 'POST', 'post_fields' => [], 'mode' => 'alive'],
            ['key' => 'lucky_gift', 'label' => 'Lucky Gift', 'path' => '/lucky_gift_api.php', 'method' => 'POST', 'post_fields' => ['action' => 'get_config'], 'mode' => 'alive'],
            ['key' => 'rooms', 'label' => 'Rooms', 'path' => '/get_rooms.php?user_id={user_id}&limit=3', 'mode' => 'http'],
            ['key' => 'all_rooms', 'label' => 'All Rooms', 'path' => '/get_all_rooms.php?limit=3', 'mode' => 'http'],
            ['key' => 'join_room', 'label' => 'Join Room', 'path' => '/join_room.php', 'method' => 'POST', 'post_fields' => [], 'mode' => 'alive'],
            ['key' => 'create_room', 'label' => 'Create Room', 'path' => '/create_room.php', 'method' => 'POST', 'post_fields' => ['user_id' => '{user_id}'], 'mode' => 'alive'],
            ['key' => 'leave_room', 'label' => 'Leave Room', 'path' => '/Leave_Room_API.php', 'method' => 'POST', 'post_fields' => [], 'mode' => 'alive'],
            ['key' => 'room_seats', 'label' => 'Room Seats API', 'path' => '/Room_Seats_Management_API.php', 'mode' => 'http'],
            ['key' => 'login', 'label' => 'Login', 'path' => '/login.php', 'mode' => 'http'],
            ['key' => 'user_info', 'label' => 'User Info', 'path' => '/get_user_info.php?user_id={user_id}', 'mode' => 'alive'],
            ['key' => 'coin_balance', 'label' => 'Coin Balance', 'path' => '/User_Coins_Balance_API.php', 'method' => 'POST', 'post_fields' => ['user_id' => '{user_id}'], 'mode' => 'http'],
            ['key' => 'backpack', 'label' => 'Backpack', 'path' => '/get_backpack.php', 'method' => 'POST', 'post_fields' => ['user_id' => '{user_id}'], 'mode' => 'alive'],
            ['key' => 'vip', 'label' => 'VIP System', 'path' => '/vip_system_api.php', 'method' => 'POST', 'post_fields' => ['user_id' => '{user_id}', 'action' => 'get_vip_info'], 'mode' => 'alive'],
            ['key' => 'mall', 'label' => 'Mall', 'path' => '/mall_api.php', 'mode' => 'http'],
            ['key' => 'banners', 'label' => 'Banners', 'path' => '/get_user_banners.php?user_id={user_id}', 'mode' => 'http'],
            ['key' => 'profile_visitor', 'label' => 'Profile Visitors', 'path' => '/profile_visitor_count.php?profile_user_id={user_id}&visitor_limit=5', 'mode' => 'alive'],
            ['key' => 'realtime_health', 'label' => 'Realtime Gateway', 'path' => '/realtime/health', 'mode' => 'http'],
        ];
    }

    function health_monitor_ws_ports(): array
    {
        return [
            ['port' => 8083, 'label' => 'Seat (Room)'],
            ['port' => 8084, 'label' => 'Rooms List'],
            ['port' => 8085, 'label' => 'Gifts (send/list)'],
            ['port' => 8088, 'label' => 'Chat'],
        ];
    }

    function health_monitor_resolve(string $value, array $app): string
    {
        $uid = (string) ($app['test_user_id'] ?? '1');
        return str_replace('{user_id}', $uid, $value);
    }

    function health_monitor_resolve_fields(array $fields, array $app): array
    {
        $out = [];
        foreach ($fields as $k => $v) {
            $out[$k] = health_monitor_resolve((string) $v, $app);
        }
        return $out;
    }

    function health_monitor_cache_path(): string
    {
        return sys_get_temp_dir() . '/swanstar_api_health_monitor_v2.json';
    }

    function health_monitor_http_probe(string $url, string $mode = 'http', string $method = 'GET', array $postFields = []): array
    {
        $t0 = microtime(true);
        $ch = curl_init($url);
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 12,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_USERAGENT => 'AdminHealthMonitor/1.2',
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
        ];
        if (strtoupper($method) === 'POST') {
            $opts[CURLOPT_POST] = true;
            $opts[CURLOPT_POSTFIELDS] = http_build_query($postFields);
        }
        curl_setopt_array($ch, $opts);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        $ms = (int) round((microtime(true) - $t0) * 1000);
        $ok = ($code >= 200 && $code < 300 && $body !== false);
        $detail = $err ?: '';

        if ($ok && in_array($mode, ['success', 'alive'], true)) {
            $data = json_decode((string) $body, true);
            if (!is_array($data) || !array_key_exists('status', $data)) {
                $ok = false;
                $detail = 'invalid json';
            } elseif ($mode === 'success') {
                $ok = (($data['status'] ?? '') === 'success');
                if (!$ok) {
                    $detail = (string) ($data['message'] ?? 'bad json status');
                }
            } else {
                $detail = substr((string) ($data['message'] ?? 'alive'), 0, 80);
            }
        }

        return [
            'ok' => $ok,
            'code' => $code,
            'ms' => $ms,
            'detail' => substr($detail, 0, 120),
            'method' => strtoupper($method),
        ];
    }

    function health_monitor_tcp_probe(string $host, int $port): array
    {
        $t0 = microtime(true);
        $fp = @fsockopen($host, $port, $errno, $errstr, 4.0);
        $ms = (int) round((microtime(true) - $t0) * 1000);
        if ($fp) {
            fclose($fp);
            return ['ok' => true, 'ms' => $ms, 'detail' => 'open'];
        }
        return ['ok' => false, 'ms' => $ms, 'detail' => substr($errstr ?: (string) $errno, 0, 120)];
    }

    function health_monitor_run(bool $force = false, int $ttl = 120): array
    {
        $cacheFile = health_monitor_cache_path();
        if (!$force && is_file($cacheFile)) {
            $raw = @file_get_contents($cacheFile);
            if ($raw) {
                $cached = json_decode($raw, true);
                if (is_array($cached) && isset($cached['_cached_at'])) {
                    $age = time() - (int) $cached['_cached_at'];
                    if ($age < $ttl) {
                        unset($cached['_cached_at']);
                        $cached['cached'] = true;
                        $cached['cache_age_sec'] = $age;
                        return $cached;
                    }
                }
            }
        }

        $started = microtime(true);
        $summary = ['total' => 0, 'ok' => 0, 'fail' => 0];
        $appsOut = [];

        foreach (health_monitor_apps() as $app) {
            $host = $app['host'];
            $row = [
                'id' => $app['id'],
                'name' => $app['name'],
                'host' => $host,
                'http' => [],
                'ws' => [],
                'ok' => true,
            ];

            foreach (health_monitor_http_checks() as $chk) {
                $path = health_monitor_resolve($chk['path'], $app);
                $url = 'https://' . $host . $path;
                $mode = $chk['mode'] ?? (!empty($chk['json_status']) ? 'success' : 'http');
                $method = $chk['method'] ?? 'GET';
                $postFields = health_monitor_resolve_fields($chk['post_fields'] ?? [], $app);
                $res = health_monitor_http_probe($url, $mode, $method, $postFields);
                $row['http'][] = array_merge([
                    'key' => $chk['key'],
                    'label' => $chk['label'],
                    'url' => $url,
                ], $res);
                $summary['total']++;
                if ($res['ok']) {
                    $summary['ok']++;
                } else {
                    $summary['fail']++;
                    $row['ok'] = false;
                }
            }

            foreach (health_monitor_ws_ports() as $ws) {
                $res = health_monitor_tcp_probe($host, (int) $ws['port']);
                $row['ws'][] = array_merge([
                    'port' => (int) $ws['port'],
                    'label' => $ws['label'],
                ], $res);
                $summary['total']++;
                if ($res['ok']) {
                    $summary['ok']++;
                } else {
                    $summary['fail']++;
                    $row['ok'] = false;
                }
            }

            $appsOut[] = $row;
        }

        $result = [
            'status' => $summary['fail'] === 0 ? 'ok' : 'issues',
            'engine_version' => '1.2.0',
            'checked_at' => date('Y-m-d H:i:s'),
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            'cache_ttl_sec' => $ttl,
            'cached' => false,
            'cache_age_sec' => 0,
            'summary' => $summary,
            'apps' => $appsOut,
        ];

        @file_put_contents($cacheFile, json_encode(array_merge($result, ['_cached_at' => time()]), JSON_UNESCAPED_UNICODE));
        return $result;
    }
}
