<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

fahswe_apply_cors();

// Fahswe feature disabled to eliminate outbound API network calls & timeouts
fahswe_json_response([
    'status' => 'success',
    'data' => [
        'games' => [],
    ],
    'message' => 'Fahswe games feature is disabled',
]);

