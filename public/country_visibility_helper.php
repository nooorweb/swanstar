<?php
/**
 * Global vs country-based visibility for banners, agencies, etc.
 */

if (!function_exists('country_visibility_normalize')) {
    function country_visibility_normalize(?string $country): ?string
    {
        $country = trim((string) $country);
        if ($country === '' || strcasecmp($country, 'all') === 0) {
            return null;
        }
        if (strcasecmp($country, 'global') === 0) {
            return 'Global';
        }

        return $country;
    }
}

if (!function_exists('country_visibility_is_global')) {
    function country_visibility_is_global(?string $country): bool
    {
        $country = trim((string) $country);

        return $country === '' || strcasecmp($country, 'global') === 0;
    }
}

if (!function_exists('country_visibility_resolve_user_country')) {
    function country_visibility_resolve_user_country(mysqli $conn, $userRef): ?string
    {
        $userRef = trim((string) ($userRef ?? ''));
        if ($userRef === '' || preg_match('~^\{.*\}$~', $userRef)) {
            return null;
        }

        require_once __DIR__ . '/unique_id_history_helpers.php';
        $uid = unique_id_resolve_user_id($conn, $userRef);
        if ($uid <= 0 && ctype_digit($userRef)) {
            $uid = (int) $userRef;
        }
        if ($uid <= 0) {
            return null;
        }

        $stmt = $conn->prepare('SELECT country FROM users WHERE id = ? LIMIT 1');
        if (!$stmt) {
            return null;
        }

        $stmt->bind_param('i', $uid);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (empty($row['country'])) {
            return null;
        }

        return country_visibility_normalize((string) $row['country']);
    }
}

if (!function_exists('country_visibility_build_where')) {
    /**
     * SQL fragment: record is Global OR matches viewer country.
     */
    function country_visibility_build_where(string $column, ?string $viewerCountry, string &$types, array &$params): string
    {
        if ($viewerCountry === null || $viewerCountry === '') {
            return '1=1';
        }

        $types .= 's';
        $params[] = $viewerCountry;

        return "($column = ? OR $column = 'Global' OR $column IS NULL OR $column = '')";
    }
}

if (!function_exists('country_visibility_attach_location')) {
    function country_visibility_attach_location(array $row, string $field = 'country'): array
    {
        $loc = trim((string) ($row[$field] ?? ''));
        if ($loc === '') {
            $loc = 'Global';
        }

        $row['location'] = $loc;
        $row[$field] = $loc;
        $row['visibility'] = country_visibility_is_global($loc) ? 'global' : 'country';

        return $row;
    }
}

if (!function_exists('country_visibility_resolve_filter')) {
    /**
     * Resolve viewer country from explicit country/location param or user_id.
     */
    function country_visibility_resolve_filter(mysqli $conn, array $input): ?string
    {
        $country = country_visibility_normalize(
            (string) ($input['country'] ?? $input['location'] ?? '')
        );

        if ($country !== null) {
            return $country;
        }

        $userRef = $input['user_id'] ?? $input['host_user_id'] ?? $input['for_user_id'] ?? '';
        if ($userRef !== '' && $userRef !== null) {
            return country_visibility_resolve_user_country($conn, $userRef);
        }

        return null;
    }
}
