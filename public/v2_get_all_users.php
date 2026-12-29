<?php
header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', 1);

include 'config.php';

/* ---------------------------
 | AUTH TOKEN (SAFE)
 |--------------------------- */
$headers = getallheaders();
$token = $headers['Authorization'] ?? '';

if ($token !== "Bearer $API_TOKEN") {
    http_response_code(401);
    echo json_encode([
        "status" => "error",
        "message" => "Unauthorized access"
    ]);
    exit;
}

/* ---------------------------
 | INPUTS
 |--------------------------- */
$country = $_GET['country'] ?? null;
$my_referral_code = $_GET['my_referral_code'] ?? null;
$isCP = $_GET['is_cp'] ?? null;

/* ---------------------------
 | QUERY LOGIC
 |--------------------------- */
if ($isCP == 'true' || $isCP == '1') {

    $isCP = 1;

    $weekStart = date('Y-m-d', strtotime('monday this week'));
    $weekEnd   = date('Y-m-d', strtotime('sunday this week'));

    $sql = "
        SELECT 
            u.id,
            u.google_id,
            u.name,
            u.email,
            u.phone,
            u.country,
            u.gender,
            u.created_at,
            u.merchant,
            u.profile_url,
            u.is_cp,
            u.cp_since,

            COALESCE(r.total_diamond, 0) AS total_diamond,
            r.week_start,
            r.week_end

        FROM users u
        LEFT JOIN cp_weekly_ranking r
            ON r.receiver_id = u.id
           AND r.week_start = ?
           AND r.week_end = ?

        WHERE is_cp = ?
        ORDER BY total_diamond DESC, u.id DESC
    ";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ssi", $weekStart, $weekEnd, $isCP);
}
elseif (!empty($my_referral_code)) {

    $sql = "SELECT id, google_id, name, email, phone, country, gender, created_at, merchant, profile_url
            FROM users
            WHERE user_referral_code = ?
            ORDER BY id DESC";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $my_referral_code);

}
elseif (!empty($country)) {

    $sql = "SELECT id, google_id, name, email, phone, country, gender, created_at, merchant, profile_url
            FROM users
            WHERE country = ?
            ORDER BY id DESC";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $country);

}
else {

    $sql = "SELECT id, google_id, name, email, phone, country, gender, created_at, merchant, profile_url
            FROM users
            ORDER BY id DESC";

    $stmt = $conn->prepare($sql);
}

/* ---------------------------
 | EXECUTION SAFETY
 |--------------------------- */
if (!$stmt) {
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => "Query preparation failed",
        "error" => $conn->error
    ]);
    exit;
}

$stmt->execute();
$result = $stmt->get_result();

$users = [];
while ($row = $result->fetch_assoc()) {
    $users[] = $row;
}

echo json_encode([
    "status" => "success",
    "count" => count($users),
    "users" => $users
]);


































