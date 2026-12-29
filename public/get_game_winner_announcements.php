<?php
include 'config.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode([
        'status' => 'error',
        'message' => 'Method not allowed'
    ]);
    exit;
}

try {
    $query = $conn->prepare("
        SELECT id, title, content, created_at
        FROM admin_messages
        WHERE message_type = 'event'
          AND title = 'Game Winner'
          AND is_global = 1
        ORDER BY created_at DESC
        LIMIT 50
    ");
    $query->execute();
    $result = $query->get_result();

    $announcements = [];
    while ($row = $result->fetch_assoc()) {
        $announcements[] = [
            'id' => (int) $row['id'],
            'title' => $row['title'],
            'message' => $row['content'],
            'created_at' => $row['created_at']
        ];
    }

    echo json_encode([
        'status' => 'success',
        'message' => 'Winner announcements fetched successfully',
        'total' => count($announcements),
        'data' => $announcements
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => 'Failed to fetch winner announcements',
        'error' => $e->getMessage()
    ]);
}
