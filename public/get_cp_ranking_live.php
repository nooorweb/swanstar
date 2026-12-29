<?php
// Prevent any output before JSON and suppress warnings/errors
error_reporting(0);
ini_set('display_errors', 0);

// Start output buffering to catch any unwanted output
ob_start();

include 'config.php';
require_once __DIR__ . '/cp_legacy_schema_helper.php';
cp_legacy_ensure_user_columns($conn);

// Set proper headers for JSON response (override config.php if needed)
header('Content-Type: application/json; charset=utf-8', true);
header('Cache-Control: no-store, no-cache, must-revalidate', true);
header('Pragma: no-cache', true);

// Clean any output that might have been generated
ob_clean();

/* ---------------------------
 | AUTH TOKEN
 |--------------------------- */
// Try multiple ways to get Authorization header (Flutter might send it differently)
$headers = [];
if (function_exists('getallheaders')) {
    $headers = getallheaders();
} elseif (function_exists('apache_request_headers')) {
    $headers = apache_request_headers();
}

// Get Authorization header from multiple sources
$authHeader = $headers['Authorization'] ?? $headers['authorization'] ?? $_SERVER['HTTP_AUTHORIZATION'] ?? '';
if ($authHeader === '' && isset($_GET['token'])) {
    $authHeader = 'Bearer ' . trim((string) $_GET['token']);
}

// Normalize header (handle case sensitivity)
$authHeader = trim($authHeader);

// Expected format: "Bearer <CHANGE_ME>"
$expectedToken = "Bearer $API_TOKEN";

// Compare the full header value (with Bearer prefix)
if ($authHeader !== $expectedToken) {
    ob_clean();
    http_response_code(401);
    header('Content-Type: application/json; charset=utf-8', true);
    echo json_encode([
        "status" => "error",
        "message" => "Unauthorized access"
    ]);
    exit;
}

/* ---------------------------
 | INPUTS
 |--------------------------- */
$userId = isset($_GET['user_id']) ? (int)$_GET['user_id'] : null;
$isCP = 1;
$weekStart = date('Y-m-d', strtotime('monday this week'));
$weekEnd   = date('Y-m-d', strtotime('sunday this week'));

try {
    // Enable mysqli exceptions for better error handling
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

/* ---------------------------
 | SQL (FETCH ALL CPs)
 |--------------------------- */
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
        u.cp_maker,

        COALESCE(r.total_diamond, 0) AS total_diamond,
        r.week_start,
        r.week_end

    FROM users u
    LEFT JOIN cp_weekly_ranking r
        ON r.receiver_id = u.id
       AND r.week_start = ?
       AND r.week_end   = ?

    WHERE u.is_cp = ?
";

if ($userId) {
    $sql .= " AND (u.id = ? OR u.cp_maker = ?) ";
}

$stmt = $conn->prepare($sql);

if ($userId) {
    $stmt->bind_param("ssiii", $weekStart, $weekEnd, $isCP, $userId, $userId);
} else {
    $stmt->bind_param("ssi", $weekStart, $weekEnd, $isCP);
}

$stmt->execute();
$result = $stmt->get_result();

/* ---------------------------
 | INDEX USERS BY ID
 |--------------------------- */
$users = [];

while ($row = $result->fetch_assoc()) {
    $uid = (int)$row['id'];
    $users[$uid] = [
        'id'            => $uid,
        'google_id'     => $row['google_id'],
        'name'          => $row['name'],
        'email'         => $row['email'],
        'phone'         => $row['phone'],
        'country'       => $row['country'],
        'gender'        => $row['gender'],
        'created_at'    => $row['created_at'],
        'merchant'      => $row['merchant'],
        'profile_url'   => $row['profile_url'],
        'is_cp'         => $row['is_cp'],
        'cp_since'      => $row['cp_since'],
        'cp_maker'      => (int)$row['cp_maker'],
        'total_diamond' => (int)$row['total_diamond'],
        'week_start'    => $row['week_start'],
        'week_end'      => $row['week_end']
    ];
}

/* ---------------------------
 | BUILD MUTUAL CP PAIRS
 |--------------------------- */
$pairs = [];

foreach ($users as $u) {
    $uid = $u['id'];
    $cid = $u['cp_maker'];

    // must exist and be mutual
    if (
        !$cid ||
        !isset($users[$cid]) ||
        $users[$cid]['cp_maker'] !== $uid
    ) {
        continue;
    }

    // unique pair key (A_B same as B_A)
    $pairKey = min($uid, $cid) . '_' . max($uid, $cid);

    if (!isset($pairs[$pairKey])) {
        $pairs[$pairKey] = [
            $users[$uid],
            $users[$cid]
        ];
    }
}

/* ---------------------------
 | PICK PARENT + SUM TOTAL
 |--------------------------- */
$final = [];

foreach ($pairs as [$a, $b]) {

    if ($a['total_diamond'] >= $b['total_diamond']) {
        $parent = $a;
        $child  = $b;
    } else {
        $parent = $b;
        $child  = $a;
    }

    $final[] = [
        'id'            => $parent['id'],
        'google_id'     => $parent['google_id'],
        'name'          => $parent['name'],
        'email'         => $parent['email'],
        'phone'         => $parent['phone'],
        'country'       => $parent['country'],
        'gender'        => $parent['gender'],
        'created_at'    => $parent['created_at'],
        'merchant'      => $parent['merchant'],
        'profile_url'   => $parent['profile_url'],
        'is_cp'         => $parent['is_cp'],
        'cp_since'      => $parent['cp_since'],

        // ✅ parent individual
        'total_diamond' => $parent['total_diamond'],

        // ✅ pair ranking
        'totalAmount'   => $a['total_diamond'] + $b['total_diamond'],

        'week_start'    => $parent['week_start'],
        'week_end'      => $parent['week_end'],

        // child keeps its own total
        'cpUser'        => [
            'id'            => $child['id'],
            'google_id'     => $child['google_id'],
            'name'          => $child['name'],
            'email'         => $child['email'],
            'phone'         => $child['phone'],
            'country'       => $child['country'],
            'gender'        => $child['gender'],
            'created_at'    => $child['created_at'],
            'merchant'      => $child['merchant'],
            'profile_url'   => $child['profile_url'],
            'is_cp'         => $child['is_cp'],
            'cp_since'      => $child['cp_since'],
            'total_diamond' => $child['total_diamond'],
            'week_start'    => $child['week_start'],
            'week_end'      => $child['week_end']
        ]
    ];
}

/* ---------------------------
 | SORT & TOP PAIRS
 |--------------------------- */
usort($final, fn($x, $y) => $y['totalAmount'] <=> $x['totalAmount']);
// $final = array_slice($final, 0, 3);

/* ---------------------------
 | RESPONSE
 |--------------------------- */
// Clean output before sending response
ob_clean();

echo json_encode([
    "status" => "success",
    "count"  => count($final),
    "users"  => $final
], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    // Log error
    error_log("CP Ranking Error: " . $e->getMessage());

    // Clean any output before sending error
    ob_clean();
    
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8', true);
    echo json_encode([
        "status" => "error",
        "message" => "Something went wrong",
        "error" => $e->getMessage() // remove in production if needed
    ]);
}
