<?php
/**
 * FOLLOW USER API
 * POST: user_id, target_user_id (aliases: follower_id, following_id, follow_user_id)
 */

include 'config.php';
require_once __DIR__ . '/user_follow_helper.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Only POST is allowed']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = $_POST;
}

[$requestedFollower, $requestedFollowing] = user_follow_pick_ids_from_input($input);

if ($requestedFollower === null || $requestedFollowing === null || trim((string) $requestedFollower) === '' || trim((string) $requestedFollowing) === '') {
    http_response_code(400);
    echo json_encode([
        'status' => 'error',
        'message' => 'user_id and target_user_id are required',
    ]);
    exit;
}

try {
    user_follow_ensure_schema($conn);

    $followerId = user_follow_resolve_id($conn, $requestedFollower);
    $followingId = user_follow_resolve_id($conn, $requestedFollowing);

    if (!$followerId || !$followingId) {
        http_response_code(404);
        echo json_encode(['status' => 'error', 'message' => 'One or both users not found']);
        exit;
    }

    if ($followerId === $followingId) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'You cannot follow yourself']);
        exit;
    }

    if (user_follow_is_following($conn, $followerId, $followingId)) {
        user_follow_sync_agency_invite($conn, $followerId, $followingId, true);
        $counts = user_follow_counts($conn, $followingId);
        echo json_encode([
            'status' => 'success',
            'message' => 'Already following',
            'data' => array_merge([
                'follower_id' => $followerId,
                'following_id' => $followingId,
                'target_user_id' => $requestedFollowing,
                'is_following' => true,
            ], $counts),
        ]);
        exit;
    }

    $insert = $conn->prepare('INSERT INTO user_follows (follower_id, following_id, created_at) VALUES (?, ?, NOW())');
    $insert->bind_param('ii', $followerId, $followingId);
    if (!$insert->execute()) {
        throw new Exception('Failed to follow user: ' . $insert->error);
    }
    $insert->close();
    user_follow_sync_agency_invite($conn, $followerId, $followingId, true);

    $counts = user_follow_counts($conn, $followingId);
    echo json_encode([
        'status' => 'success',
        'message' => 'User followed successfully',
        'data' => array_merge([
            'follower_id' => $followerId,
            'following_id' => $followingId,
            'target_user_id' => $requestedFollowing,
            'is_following' => true,
        ], $counts),
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => 'Failed to follow user',
        'error' => $e->getMessage(),
    ]);
}
