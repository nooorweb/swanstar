<?php
include_once __DIR__ . '/config.php';

header('Content-Type: application/json');

$log_file = __DIR__ . '/../../logs/mall_management.log';
$raw_input = file_get_contents('php://input');
$payload = json_decode($raw_input, true);

if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode([
        'status' => 'error',
        'message' => 'Invalid JSON payload',
    ]);
    exit;
}

$log_dir = dirname($log_file);
if (!is_dir($log_dir)) {
    mkdir($log_dir, 0755, true);
}

$entry = [
    'time' => date('Y-m-d H:i:s'),
    'level' => $payload['level'] ?? 'info',
    'message' => $payload['message'] ?? 'Frontend mall log',
    'context' => [
        'source' => 'frontend',
        'component' => $payload['component'] ?? null,
        'action' => $payload['action'] ?? null,
        'page' => $payload['page'] ?? null,
        'url' => $payload['url'] ?? null,
        'details' => $payload['context'] ?? null,
    ],
];

error_log(json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL, 3, $log_file);

echo json_encode([
    'status' => 'success',
    'message' => 'Frontend log stored',
]);

