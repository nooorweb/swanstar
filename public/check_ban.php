<?php
/**
 * Alias for check_user_ban_status.php (lightweight ban probe).
 *
 * GET check_ban.php?user_id={id}&device_id={stable_id}
 * Also accepts deviceId. Returns shared banned JSON when user OR device is banned.
 */
require __DIR__ . '/check_user_ban_status.php';
