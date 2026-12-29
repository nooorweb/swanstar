<?php
declare(strict_types=1);

require_once __DIR__ . '/wavegames_common.php';

wavegames_apply_cors();
wavegames_require_get();

try {
    $userId = wavegames_require_auth_user_id();
    $profile = wavegames_get_user_profile(wavegames_db(), $userId);
    if (!$profile) {
        wavegames_wallet_error('User not found', 404);
    }

    wavegames_json_response([
        'success' => true,
        'message' => 'User info fetched successfully',
        'data' => wavegames_format_wallet_data($profile),
    ]);
} catch (Throwable $e) {
    wavegames_log('user_info_exception', ['error' => $e->getMessage()]);
    wavegames_wallet_error('Please try again later', 500);
}
