<?php

require_once __DIR__ . '/family_helper.php';

if (!function_exists('family_profile_attach_to_response')) {
    /**
     * Add the user's approved family onto a profile payload.
     * A missing family, or a family lookup problem, must not take the profile down.
     */
    function family_profile_attach_to_response(mysqli $conn, array &$response): void
    {
        if (!isset($response['user']) || !is_array($response['user'])) {
            return;
        }

        $response['user']['is_family'] = 0;
        $response['user']['family'] = null;
        $response['family'] = null;

        $userId = (int) ($response['user']['id'] ?? 0);
        if ($userId <= 0) {
            return;
        }

        try {
            $row = family_get_user_family_row($conn, $userId, true);
            if (!$row) {
                return;
            }
            $family = family_build_response($conn, $row, $userId);
            $response['user']['is_family'] = 1;
            $response['user']['family'] = $family;
            $response['family'] = $family;
        } catch (Throwable $e) {
            $response['user']['is_family'] = 0;
            $response['user']['family'] = null;
            $response['family'] = null;
        }
    }
}
