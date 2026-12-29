<?php
/**
 * WEEKLY CP RANKING (AUTO FINALIZE)
 * Acts as API + Cron replacement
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
if ($token === '' && isset($_GET['token'])) {
    $token = 'Bearer ' . trim((string) $_GET['token']);
}
if ($token === '' && isset($_SERVER['HTTP_AUTHORIZATION'])) {
    $token = trim((string) $_SERVER['HTTP_AUTHORIZATION']);
}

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
   CHECK IF WEEK IS FINALIZED
================================ */
$checkStmt = $conn->prepare("
    SELECT COUNT(*) AS finalized_count
    FROM cp_weekly_ranking
    WHERE week_start = ?
      AND is_finalized = 1
");
$checkStmt->bind_param("s", $weekStart);
$checkStmt->execute();
$checkResult = $checkStmt->get_result()->fetch_assoc();

/* ===============================
   AUTO-FINALIZE IF NOT DONE
================================ */
if ((int)$checkResult['finalized_count'] === 0) {

    $conn->begin_transaction();

    try {
        // 1️⃣ Initialize rank variable (MUST be separate)
        if (!$conn->query("SET @rank := 0")) {
            throw new Exception("Failed to initialize ranking variable");
        }

        // 2️⃣ Finalize ranking for the week
        $updateSql = "
            UPDATE cp_weekly_ranking r
            JOIN (
                SELECT 
                    receiver_id, 
                    (@rank := @rank + 1) AS pos
                FROM cp_weekly_ranking
                WHERE week_start = '$weekStart'
                ORDER BY total_diamond DESC
            ) t ON r.receiver_id = t.receiver_id
            SET 
                r.rank_position = t.pos,
                r.is_finalized = 1
            WHERE r.week_start = '$weekStart'
        ";

        if (!$conn->query($updateSql)) {
            throw new Exception("Ranking update failed: " . $conn->error);
        }

        $conn->commit();

    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode([
            "status" => "error",
            "message" => "Ranking finalization failed",
            "error" => $e->getMessage()
        ]);
        exit;
    }
}

/* ===============================
   FETCH FINAL WEEKLY RANKING
================================ */
$sql = "
    SELECT 
        u.id,
        u.username,
        u.profile_url,
        r.total_diamond,
        r.rank_position
    FROM cp_weekly_ranking r
    JOIN users u ON u.id = r.receiver_id
    WHERE r.week_start = ?
    ORDER BY r.rank_position ASC
    LIMIT 10
";

$stmt = $conn->prepare($sql);
$stmt->bind_param("s", $weekStart);
$stmt->execute();
$result = $stmt->get_result();

$rankings = [];
while ($row = $result->fetch_assoc()) {
    $rankings[] = [
        "user_id"       => (int)$row['id'],
        "username"      => $row['username'],
        "profile_url"   => $row['profile_url'],
        "total_diamond" => (float)$row['total_diamond'],
        "rank"          => (int)$row['rank_position']
    ];
}

/* ===============================
   RESPONSE
================================ */
echo json_encode([
    "status" => "success",
    "type"   => "weekly_cp_ranking",
    "week" => [
        "start" => $weekStart,
        "end"   => $weekEnd
    ],
    "finalized" => true,
    "count" => count($rankings),
    "rankings" => $rankings
]);
