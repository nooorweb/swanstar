<?php
/**
 * Fail-open realtime emitter.
 * If Node gateway is down, PHP APIs continue normally (no errors thrown to clients).
 */
if (!function_exists('realtime_emit')) {
    function realtime_emit(string $app, string $event, array $data = [], string $channel = 'global'): bool
    {
        try {
            $url = 'http://127.0.0.1:' . (getenv('REALTIME_EMIT_PORT') ?: '6102') . '/emit';
            $key = (string) (getenv('REALTIME_EMIT_KEY') ?: '<CHANGE_ME>');
            $payload = json_encode([
                'app' => $app,
                'event' => $event,
                'channel' => $channel,
                'data' => $data,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            if ($payload === false) {
                return false;
            }

            if (function_exists('curl_init')) {
                $ch = curl_init($url);
                curl_setopt_array($ch, [
                    CURLOPT_POST => true,
                    CURLOPT_HTTPHEADER => [
                        'Content-Type: application/json',
                        'X-Realtime-Key: ' . $key,
                    ],
                    CURLOPT_POSTFIELDS => $payload,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_CONNECTTIMEOUT_MS => 120,
                    CURLOPT_TIMEOUT_MS => 250,
                ]);
                curl_exec($ch);
                $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
                return $code >= 200 && $code < 300;
            }

            $ctx = stream_context_create([
                'http' => [
                    'method' => 'POST',
                    'header' => "Content-Type: application/json\r\nX-Realtime-Key: {$key}\r\n",
                    'content' => $payload,
                    'timeout' => 0.25,
                    'ignore_errors' => true,
                ],
            ]);
            $raw = @file_get_contents($url, false, $ctx);
            return $raw !== false;
        } catch (Throwable $e) {
            return false;
        }
    }
}

if (!function_exists('realtime_app_name')) {
    function realtime_app_name(): string
    {
        $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
        if (strpos($host, 'oniza') !== false) {
            return 'oniza';
        }
        // Default Sukoon / Shaheen
        return 'sukoon';
    }
}
