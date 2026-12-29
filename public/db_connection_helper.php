<?php
/**
 * Shared MySQL connection helpers for HTTP APIs and WebSocket workers.
 * Prevents "MySQL server has gone away" after idle timeouts or MySQL restarts.
 */

if (!function_exists('db_apply_session_options')) {
    function db_apply_session_options(mysqli $conn): void
    {
        $conn->set_charset('utf8mb4');
        @$conn->query('SET SESSION wait_timeout=28800');
        @$conn->query('SET SESSION interactive_timeout=28800');
        @$conn->query('SET SESSION net_read_timeout=60');
        @$conn->query('SET SESSION net_write_timeout=60');
    }
}

if (!function_exists('db_proxysql_enabled')) {
    function db_proxysql_enabled(): bool
    {
        return is_file('/etc/proxysql.cnf') && getenv('DB_DIRECT') !== '1';
    }
}

if (!function_exists('db_normalize_remote_host')) {
    function db_normalize_remote_host(string $host): string
    {
        if (str_starts_with($host, 'p:')) {
            return substr($host, 2);
        }

        return $host;
    }
}

if (!function_exists('db_connect')) {
    function db_connect(?string $host, ?string $user = null, ?string $pass = null, ?string $db = null): mysqli
    {
        $host = (string) ($host ?: (getenv('DB_HOST') ?: '127.0.0.1'));
        $user = (string) ($user ?: (getenv('DB_USER') ?: 'root'));
        $pass = (string) ($pass ?? (getenv('DB_PASS') !== false ? getenv('DB_PASS') : ''));
        $db   = (string) ($db ?: (getenv('DB_NAME') ?: 'swanstar_api'));

        $port = 3306;
        $remoteHost = db_normalize_remote_host($host);

        if ($remoteHost !== '' && $remoteHost !== '127.0.0.1' && $remoteHost !== 'localhost' && db_proxysql_enabled()) {
            $host = '127.0.0.1';
            $port = 6033;
        }
        // Do not use persistent (p:) remote connections — they hoard MySQL slots.

        if ($host === '127.0.0.1' || $host === 'localhost') {
            $conn = new mysqli($host, $user, $pass, $db, $port);
        } else {
            $conn = new mysqli($host, $user, $pass, $db);
        }

        if ($conn->connect_error) {
            throw new RuntimeException('Database connection failed: ' . $conn->connect_error);
        }
        db_apply_session_options($conn);
        return $conn;
    }
}

if (!function_exists('ensure_db_connection')) {
    function ensure_db_connection(): mysqli
    {
        global $conn, $host, $user, $pass, $db;

        static $persistentReady = false;
        if (!$persistentReady) {
            $persistentReady = true;
            $connHost = (string) ($host ?? '');
            if (
                $connHost !== ''
                && $connHost !== 'localhost'
                && $connHost !== '127.0.0.1'
                && !str_starts_with($connHost, 'p:')
            ) {
                if ($conn instanceof mysqli) {
                    @$conn->close();
                }
                $conn = db_connect($connHost, $user, $pass, $db);
            }
        }

        $needsReconnect = false;
        if (!$conn instanceof mysqli) {
            $needsReconnect = true;
        } else {
            static $lastPingAt = 0;
            if ($lastPingAt === 0 || (time() - $lastPingAt) >= 180) {
                try {
                    $needsReconnect = !$conn->ping();
                } catch (Throwable $e) {
                    $needsReconnect = true;
                }
                $lastPingAt = time();
            }
        }

        if ($needsReconnect) {
            if ($conn instanceof mysqli) {
                @$conn->close();
            }
            $connectHost = (string) ($host ?: (getenv('DB_HOST') ?: '127.0.0.1'));
            if (str_starts_with($connectHost, 'p:')) {
                $connectHost = substr($connectHost, 2);
            }
            $connectUser = (string) ($user ?: (getenv('DB_USER') ?: 'root'));
            $connectPass = (string) ($pass ?? (getenv('DB_PASS') !== false ? getenv('DB_PASS') : ''));
            $connectDb   = (string) ($db ?: (getenv('DB_NAME') ?: 'swanstar_api'));
            $conn = db_connect($connectHost, $connectUser, $connectPass, $connectDb);
        }

        return $conn;
    }
}
