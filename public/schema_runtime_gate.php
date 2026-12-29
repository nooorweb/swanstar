<?php
/**
 * Cross-process gate so schema checks and one-shot backfills do not run
 * on every PHP-FPM worker. Touch-first: the first caller in the window does
 * the work; the rest skip.
 */
if (!function_exists('schema_runtime_path')) {
    function schema_runtime_path(string $key): string
    {
        $safe = preg_replace('/[^a-z0-9_.:-]/i', '_', $key) ?? 'gate';
        return sys_get_temp_dir() . '/swanstar-schema-' . $safe . '.stamp';
    }
}

if (!function_exists('schema_runtime_flag')) {
    /** Cached bool, or null when the window has expired. */
    function schema_runtime_flag(string $key, int $ttlSeconds): ?bool
    {
        $ttlSeconds = max(30, $ttlSeconds);
        $path = schema_runtime_path($key);
        if (!is_file($path)) {
            return null;
        }
        $age = time() - (int) @filemtime($path);
        if ($age < 0 || $age >= $ttlSeconds) {
            return null;
        }
        $raw = @file_get_contents($path);
        if ($raw === '1') {
            return true;
        }
        if ($raw === '0') {
            return false;
        }
        return null;
    }
}

if (!function_exists('schema_runtime_flag_set')) {
    function schema_runtime_flag_set(string $key, bool $value): void
    {
        @file_put_contents(schema_runtime_path($key), $value ? '1' : '0', LOCK_EX);
    }
}

if (!function_exists('schema_runtime_claim')) {
    /** True only for the caller that should run the guarded work. */
    function schema_runtime_claim(string $key, int $ttlSeconds): bool
    {
        $ttlSeconds = max(30, $ttlSeconds);
        $path = schema_runtime_path($key);
        $now = time();
        if (is_file($path)) {
            $age = $now - (int) @filemtime($path);
            if ($age >= 0 && $age < $ttlSeconds) {
                return false;
            }
        }
        @touch($path);
        return true;
    }
}
