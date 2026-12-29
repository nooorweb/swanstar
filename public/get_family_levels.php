<?php
include 'config.php';
require_once __DIR__ . '/family_helper.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

family_ensure_schema($conn);

$levels = family_get_active_levels($conn);

echo json_encode([
    'status' => 'success',
    'message' => 'Family levels retrieved successfully',
    'data' => [
        'levels' => $levels,
        'total_levels' => count($levels),
    ],
], JSON_PRETTY_PRINT);

$conn->close();
?>
