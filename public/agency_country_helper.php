<?php
/**
 * Agency country / location visibility helpers.
 */
require_once __DIR__ . '/country_visibility_helper.php';

if (!function_exists('agency_country_ensure_schema')) {
    function agency_country_ensure_schema(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }

        $cols = $conn->query("SHOW COLUMNS FROM agencies LIKE 'country'");
        if ($cols && $cols->num_rows === 0) {
            $conn->query("
                ALTER TABLE agencies
                ADD COLUMN country VARCHAR(100) NULL DEFAULT 'Global' AFTER agency_code
            ");
            $conn->query('CREATE INDEX idx_agencies_country ON agencies (country)');
        }

        $done = true;
    }
}

if (!function_exists('agency_country_normalize')) {
    function agency_country_normalize(?string $country): string
    {
        $normalized = country_visibility_normalize($country);

        return $normalized ?? 'Global';
    }
}

if (!function_exists('agency_country_format_row')) {
    function agency_country_format_row(array $row): array
    {
        return country_visibility_attach_location($row, 'country');
    }
}
