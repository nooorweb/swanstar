<?php
/**
 * LIVE CP RANKING (CURRENT WEEK)
 * Real-time ranking that moves up/down during the week
 */

header('Content-Type: application/json');
include 'config.php';

/* ===============================
   TOKEN VALIDATION
================================ */
$headers = function_exists('apache_request_headers')
    ? apache_request_headers()
    : [];

$token = $headers['Authorization'] ?? '';

if ($token !== "Bearer $API_TOKEN") {
    echo json_encode([
        "status" => "error",
        "message" => "Unauthorized access"
    ]);
    exit;
}

/* ===============================
   CURRENT WEEK RANGE
================================ */
$weekStart = date('Y-m-d', strtotime('monday this week'));
$weekEnd   = date('Y-m-d', strtotime('sunday this week'));

/* ===============================
   LIVE CP RANKING QUERY
   (NO rank_position, dynamic order)
================================ */
$sql = "
    SELECT 
        u.id AS user_id,
        u.username,
        u.profile_url,
        SUM(r.total_diamond) AS total_diamond
    FROM cp_weekly_ranking r
    INNER JOIN users u ON u.id = r.receiver_id
    WHERE r.week_start = ?
      AND u.is_cp = 1
    GROUP BY r.receiver_id
    ORDER BY total_diamond DESC
    LIMIT 10
";

$stmt = $conn->prepare($sql);
$stmt->bind_param("s", $weekStart);
$stmt->execute();

$result = $stmt->get_result();
$rankings = [];
$rank = 1;

while ($row = $result->fetch_assoc()) {
    $rankings[] = [
        "rank"          => $rank++,              // LIVE rank
        "user_id"       => (int)$row['user_id'],
        "username"      => $row['username'],
        "profile_url"   => $row['profile_url'],
        "total_diamond" => (float)$row['total_diamond']
    ];
}

/* ===============================
   RESPONSE
================================ */
echo json_encode([
    "status" => "success",
    "type"   => "live_cp_ranking",
    "week" => [
        "start" => $weekStart,
        "end"   => $weekEnd
    ],
    "count" => count($rankings),
    "rankings" => $rankings
]);
