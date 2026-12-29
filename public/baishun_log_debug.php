<?php

include_once __DIR__ . '/config.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-Debug-Token');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

ini_set('display_errors', '0');
error_reporting(0);

$token = $_GET['token'] ?? ($_SERVER['HTTP_X_DEBUG_TOKEN'] ?? '');
$expected = 'qwertyuioplkjhgfdsazxcvbnm';
if ($token !== $expected) {
    http_response_code(401);
    echo json_encode([
        'code' => 401,
        'message' => 'Unauthorized'
    ]);
    exit;
}

$logFile = __DIR__ . '/logs/baishun_callbacks.log';
if (!file_exists($logFile)) {
    http_response_code(404);
    echo json_encode([
        'code' => 404,
        'message' => 'Log file not found',
        'path' => 'logs/baishun_callbacks.log'
    ]);
    exit;
}

$lines = intval($_GET['lines'] ?? 200);
if ($lines <= 0 || $lines > 2000) {
    $lines = 200;
}

$handle = fopen($logFile, 'r');
if (!$handle) {
    http_response_code(500);
    echo json_encode([
        'code' => 500,
        'message' => 'Unable to open log file'
    ]);
    exit;
}

$buffer = '';
$lineCount = 0;
$fpos = -1;
$stat = fstat($handle);
$size = $stat['size'] ?? 0;
if ($size === 0) {
    fclose($handle);
    echo json_encode([
        'code' => 0,
        'message' => 'succeed',
        'lines' => []
    ]);
    exit;
}

while ($lineCount < $lines && -$fpos <= $size) {
    fseek($handle, $fpos, SEEK_END);
    $char = fgetc($handle);
    if ($char === "\n") {
        $lineCount++;
    }
    $buffer = $char . $buffer;
    $fpos--;
}

fclose($handle);
$rows = array_filter(explode("\n", trim($buffer)));

http_response_code(200);
echo json_encode([
    'code' => 0,
    'message' => 'succeed',
    'lines' => $rows
]);
