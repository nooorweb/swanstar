<?php
/**
 * Whole-backend kill switch. Reads a secret gist outside this app.
 * Does not open the database, start a session, or load config.php.
 */

if (!defined('BACKEND_GATE_URL')) {
    define('BACKEND_GATE_URL', '');
    define('BACKEND_GATE_CACHE', '/tmp/swanstar-backend-gate.json');
    define('BACKEND_GATE_TTL', 5);
}

if (!function_exists('backend_gate_default_message')) {
    function backend_gate_default_message(): string
    {
        return 'The app is temporarily unavailable. Please try again later.';
    }
}

if (!function_exists('backend_gate_is_off_value')) {
    function backend_gate_is_off_value($value): bool
    {
        if ($value === false || $value === 0) {
            return true;
        }
        if (is_string($value)) {
            $normalized = strtolower(trim($value));
            return in_array($normalized, ['false', '0', 'off', 'no'], true);
        }
        return false;
    }
}

if (!function_exists('backend_gate_interpret')) {
    function backend_gate_interpret($data): array
    {
        $message = backend_gate_default_message();
        if (is_array($data) && isset($data['message']) && is_string($data['message'])) {
            $trimmed = trim($data['message']);
            if ($trimmed !== '') {
                $message = $trimmed;
            }
        }
        if (!is_array($data) || !array_key_exists('backend_enabled', $data)) {
            return ['enabled' => true, 'message' => $message];
        }
        return [
            'enabled' => !backend_gate_is_off_value($data['backend_enabled']),
            'message' => $message,
        ];
    }
}

if (!function_exists('backend_gate_read_cache')) {
    function backend_gate_read_cache(): ?array
    {
        if (!is_file(BACKEND_GATE_CACHE)) {
            return null;
        }
        $raw = @file_get_contents(BACKEND_GATE_CACHE);
        if (!is_string($raw) || $raw === '') {
            return null;
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : null;
    }
}

if (!function_exists('backend_gate_write_cache')) {
    function backend_gate_write_cache(array $data): void
    {
        $encoded = json_encode($data);
        if (!is_string($encoded)) {
            return;
        }
        $tmp = BACKEND_GATE_CACHE . '.tmp';
        if (@file_put_contents($tmp, $encoded, LOCK_EX) === false) {
            return;
        }
        @chmod($tmp, 0666);
        @rename($tmp, BACKEND_GATE_CACHE);
        @chmod(BACKEND_GATE_CACHE, 0666);
    }
}

if (!function_exists('backend_gate_fetch_url')) {
    function backend_gate_fetch_url(): string
    {
        return BACKEND_GATE_URL . '?t=' . time();
    }
}

if (!function_exists('backend_gate_fetch')) {
    function backend_gate_fetch(): ?array
    {
        $body = false;
        $code = 0;
        if (BACKEND_GATE_URL === '') {
            return ['backend_enabled' => true];
        }
        $url = backend_gate_fetch_url();
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch !== false) {
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 1,
                CURLOPT_CONNECTTIMEOUT => 1,
                    CURLOPT_FOLLOWLOCATION => true,
                    CURLOPT_USERAGENT => 'FairyStarBackendGate',
                ]);
                $body = curl_exec($ch);
                $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
            }
        } else {
            $context = stream_context_create([
                'http' => [
                    'timeout' => 3,
                    'ignore_errors' => true,
                    'header' => "User-Agent: FairyStarBackendGate\r\n",
                ],
            ]);
            $body = @file_get_contents($url, false, $context);
            $code = $body !== false ? 200 : 0;
        }
        if (!is_string($body) || $body === '' || $code < 200 || $code >= 300) {
            return null;
        }
        $decoded = json_decode($body, true);
        return is_array($decoded) ? $decoded : null;
    }
}

if (!function_exists('backend_gate_state')) {
    function backend_gate_state(): array
    {
        $cached = backend_gate_read_cache();
        $freshEnough = false;
        if (is_file(BACKEND_GATE_CACHE)) {
            $age = time() - (int) @filemtime(BACKEND_GATE_CACHE);
            $freshEnough = $age >= 0 && $age < BACKEND_GATE_TTL;
        }
        if ($freshEnough && is_array($cached)) {
            return backend_gate_interpret($cached);
        }
        $fetched = backend_gate_fetch();
        if (is_array($fetched)) {
            backend_gate_write_cache($fetched);
            return backend_gate_interpret($fetched);
        }
        if (is_array($cached)) {
            return backend_gate_interpret($cached);
        }
        return ['enabled' => true, 'message' => backend_gate_default_message()];
    }
}

if (!function_exists('backend_gate_state_cached')) {
    /** Never calls the network. Safe on a single-threaded websocket loop. */
    function backend_gate_state_cached(): array
    {
        $cached = backend_gate_read_cache();
        if (is_array($cached)) {
            return backend_gate_interpret($cached);
        }
        return ['enabled' => true, 'message' => backend_gate_default_message()];
    }
}

if (!function_exists('backend_gate_disabled_payload')) {
    function backend_gate_disabled_payload(array $state): string
    {
        $encoded = json_encode([
            'status' => 'error',
            'code' => 'backend_disabled',
            'backend_enabled' => false,
            'event' => 'backend_disabled',
            'action' => 'backend_disabled',
            'message' => $state['message'],
        ]);
        return is_string($encoded) ? $encoded : '{"status":"error","code":"backend_disabled","backend_enabled":false,"event":"backend_disabled","action":"backend_disabled"}';
    }
}

if (interface_exists('Ratchet\\MessageComponentInterface') && !class_exists('BackendGateWs', false)) {
    class BackendGateWs implements Ratchet\MessageComponentInterface
    {
        private $inner;
        private $connections;

        public function __construct($inner)
        {
            $this->inner = $inner;
            $this->connections = new SplObjectStorage();
        }

        public function onOpen(Ratchet\ConnectionInterface $conn)
        {
            if (!backend_gate_state_cached()['enabled']) {
                $this->reject($conn);
                return;
            }
            $this->connections->attach($conn);
            $this->inner->onOpen($conn);
        }

        public function onMessage(Ratchet\ConnectionInterface $from, $msg)
        {
            if (!backend_gate_state_cached()['enabled']) {
                $this->reject($from);
                return;
            }
            $this->inner->onMessage($from, $msg);
        }

        public function onClose(Ratchet\ConnectionInterface $conn)
        {
            if ($this->connections->contains($conn)) {
                $this->connections->detach($conn);
            }
            $this->inner->onClose($conn);
        }

        public function onError(Ratchet\ConnectionInterface $conn, \Exception $e)
        {
            if ($this->connections->contains($conn)) {
                $this->connections->detach($conn);
            }
            $this->inner->onError($conn, $e);
        }

        public function closeIfDisabled(): void
        {
            $state = backend_gate_state_cached();
            if ($state['enabled']) {
                return;
            }
            foreach ($this->connections as $conn) {
                $this->reject($conn);
            }
        }

        private function reject(Ratchet\ConnectionInterface $conn): void
        {
            $payload = backend_gate_disabled_payload(backend_gate_state_cached());
            try {
                $conn->send($payload);
            } catch (Throwable $e) {
            }
            try {
                $conn->close();
            } catch (Throwable $e) {
            }
            if ($this->connections->contains($conn)) {
                $this->connections->detach($conn);
            }
        }
    }
}

if (!function_exists('backend_gate_arm')) {
    function backend_gate_arm($server, $gate): void
    {
        if (!is_object($gate) || !method_exists($gate, 'closeIfDisabled')) {
            return;
        }
        if (!is_object($server) || !isset($server->loop)) {
            return;
        }
        $server->loop->addPeriodicTimer(30.0, function () use ($gate) {
            $gate->closeIfDisabled();
        });
    }
}

if (PHP_SAPI !== 'cli' && !defined('BACKEND_GATE_HTTP_HANDLED')) {
    define('BACKEND_GATE_HTTP_HANDLED', true);
    $backendGateState = backend_gate_state();
    if (!$backendGateState['enabled']) {
        if (!headers_sent()) {
            http_response_code(503);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode([
            'status' => 'error',
            'code' => 'backend_disabled',
            'backend_enabled' => false,
            'message' => $backendGateState['message'],
        ]);
        exit;
    }
    if (!headers_sent()) {
        header('X-Backend-Enabled: 1');
    }
}
