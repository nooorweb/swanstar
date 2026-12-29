<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

fahswe_apply_cors();

fahswe_error('Fahswe games feature is disabled', 403, [
    'code' => 'GAME_NOT_ENABLED',
]);

