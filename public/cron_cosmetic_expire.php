<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
define('SKIP_SESSION', true);
require __DIR__ . '/config.php';
require_once __DIR__ . '/cosmetic_expiry_helper.php';
require_once __DIR__ . '/backpack_equip_broadcast_helper.php';

cosmetic_expiry_apply_all($conn);
