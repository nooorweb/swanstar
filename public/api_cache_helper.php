<?php
/**
 * Shared short-TTL API response cache.
 * Layer order: Redis (shared) → APCu (per worker) → temp file.
 * Same API URLs and JSON — no mobile change.
 */
if (!function_exists('api_cache_redis')) {
    function api_cache_redis(): ?Redis
    {
        static $redis = null;
        static $failed = false;

        if ($failed) {
            return null;
        }
        if ($redis instanceof Redis) {
            return $redis;
        }
        $downStamp = sys_get_temp_dir() . '/swanstar-redis-down.stamp';
        if (is_file($downStamp) && (time() - (int) @filemtime($downStamp)) < 60) {
            $failed = true;
            return null;
        }
        if (!class_exists('Redis')) {
            $failed = true;
            @touch($downStamp);
            return null;
        }

        try {
            $client = new Redis();
            $host = getenv('API_CACHE_REDIS_HOST') ?: '127.0.0.1';
            $port = (int) (getenv('API_CACHE_REDIS_PORT') ?: 6379);
            if (@$client->connect($host, $port, 0.15)) {
                $redis = $client;
                return $redis;
            }
        } catch (Throwable $e) {
            // Fall back to APCu / file — live APIs keep working.
        }

        $failed = true;
        @touch($downStamp);
        return null;
    }
}

if (!function_exists('api_cache_key')) {
    function api_cache_key(string $namespace, array $parts = []): string
    {
        return $namespace . ':' . md5(json_encode($parts));
    }
}

if (!function_exists('api_cache_storage_key')) {
    function api_cache_storage_key(string $key): string
    {
        $host = preg_replace('/[^a-z0-9.-]/', '', strtolower((string) ($_SERVER['HTTP_HOST'] ?? 'default')));
        return 'swanstar:api:' . $host . ':' . $key;
    }
}

if (!function_exists('api_cache_file_path')) {
    function api_cache_file_path(string $key): string
    {
        return sys_get_temp_dir() . '/swanstar_api_' . md5(api_cache_storage_key($key)) . '.json';
    }
}

if (!function_exists('api_cache_get')) {
    function api_cache_get(string $key): ?array
    {
        $storageKey = api_cache_storage_key($key);

        $redis = api_cache_redis();
        if ($redis) {
            try {
                $raw = $redis->get($storageKey);
                if (is_string($raw) && $raw !== '') {
                    $decoded = json_decode($raw, true);
                    if (is_array($decoded)) {
                        return $decoded;
                    }
                }
            } catch (Throwable $e) {
                // Continue to APCu / file.
            }
        }

        if (function_exists('apcu_fetch')) {
            $ok = false;
            $val = apcu_fetch($storageKey, $ok);
            if ($ok && is_array($val)) {
                return $val;
            }
        }

        $path = api_cache_file_path($key);
        if (!is_file($path)) {
            return null;
        }

        $raw = @file_get_contents($path);
        if ($raw === false || $raw === '') {
            return null;
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return null;
        }

        if (isset($decoded['expires'], $decoded['payload']) && is_array($decoded['payload'])) {
            if ((int) $decoded['expires'] < time()) {
                @unlink($path);
                return null;
            }
            return $decoded['payload'];
        }

        if (filemtime($path) < time() - 30) {
            @unlink($path);
            return null;
        }

        return $decoded;
    }
}

if (!function_exists('api_cache_set')) {
    function api_cache_set(string $key, array $payload, int $ttl = 30): void
    {
        $ttl = max(1, $ttl);
        $storageKey = api_cache_storage_key($key);

        $redis = api_cache_redis();
        if ($redis) {
            try {
                $redis->setex($storageKey, $ttl, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            } catch (Throwable $e) {
                // Continue to APCu / file.
            }
        }

        if (function_exists('apcu_store')) {
            @apcu_store($storageKey, $payload, $ttl);
        }

        $path = api_cache_file_path($key);
        $wrapper = [
            'expires' => time() + $ttl,
            'payload' => $payload,
        ];
        @file_put_contents($path, json_encode($wrapper), LOCK_EX);
    }
}

if (!function_exists('api_cache_delete')) {
    function api_cache_delete(string $key): void
    {
        $storageKey = api_cache_storage_key($key);

        $redis = api_cache_redis();
        if ($redis) {
            try {
                $redis->del($storageKey);
            } catch (Throwable $e) {
            }
        }

        if (function_exists('apcu_delete')) {
            @apcu_delete($storageKey);
        }

        @unlink(api_cache_file_path($key));
    }
}

if (!function_exists('api_cache_bust_prefix')) {
    function api_cache_bust_prefix(string $prefix): void
    {
        $host = preg_replace('/[^a-z0-9.-]/', '', strtolower((string) ($_SERVER['HTTP_HOST'] ?? 'default')));
        $pattern = 'api:' . $host . ':' . $prefix . '*';

        $redis = api_cache_redis();
        if ($redis) {
            try {
                $it = null;
                while ($keys = $redis->scan($it, $pattern, 200)) {
                    if (!empty($keys)) {
                        $redis->del(...$keys);
                    }
                }
            } catch (Throwable $e) {
            }
        }

        if (function_exists('apcu_cache_info')) {
            $info = @apcu_cache_info(true);
            $needle = 'api:' . $host . ':' . $prefix;
            if (is_array($info) && !empty($info['cache_list'])) {
                foreach ($info['cache_list'] as $entry) {
                    $k = $entry['info'] ?? '';
                    if (is_string($k) && str_starts_with($k, $needle)) {
                        @apcu_delete($k);
                    }
                }
            }
        }

        $glob = sys_get_temp_dir() . '/swanstar_api_*.json';
        foreach (glob($glob) ?: [] as $file) {
            @unlink($file);
        }
    }
}

if (!function_exists('api_cache_gifts_bust')) {
    function api_cache_gifts_bust(): void
    {
        api_cache_bust_prefix('gift_categories:');
        api_cache_bust_prefix('gifts_list:');
        api_cache_bust_prefix('all_gifts_v3:');
    }
}

if (!function_exists('api_cache_rooms_bust')) {
    function api_cache_rooms_bust(): void
    {
        api_cache_bust_prefix('rooms_list:');
        api_cache_bust_prefix('rooms_all:');
    }
}

if (!function_exists('api_cache_stickers_bust')) {
    function api_cache_stickers_bust(): void
    {
        api_cache_bust_prefix('stickers_list:');
    }
}

if (!function_exists('api_cache_moment_feed_bust')) {
    function api_cache_moment_feed_bust(): void
    {
        api_cache_bust_prefix('moment_feed:');
    }
}

if (!function_exists('api_cache_room_seat_bust')) {
    function api_cache_room_seat_bust(int $roomId, ?string $host = null): void
    {
        $hosts = array_unique(array_filter(array_merge(
            $host !== null && $host !== '' ? [$host] : [],
            [
                (string) ($_SERVER['HTTP_HOST'] ?? ''),
                'swanstarvoice.online',
                'www.swanstarvoice.online',
                'swanstarvoice.online',
                'www.swanstarvoice.online',
                'swanstarvoice.online',
                'www.swanstarvoice.online',
                'swanstarvoice.online',
                'www.swanstarvoice.online',
                '',
            ]
        )));

        foreach ($hosts as $h) {
            api_cache_delete(api_cache_key('seat_counter', ['room' => $roomId, 'host' => $h]));
            api_cache_delete(api_cache_key('seat_list', ['room' => $roomId, 'host' => $h]));
        }
        // get_seats uses room-only key (no host in parts) — must clear this too.
        api_cache_delete(api_cache_key('seat_list', ['room' => $roomId]));
        api_cache_delete(api_cache_key('seat_counter', ['room' => $roomId]));
        api_cache_delete(api_cache_key('seat_list_http', ['room' => $roomId]));
    }
}
