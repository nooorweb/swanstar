<?php
header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', 1);

include 'config.php';
require_once __DIR__ . '/cp_legacy_schema_helper.php';
cp_legacy_ensure_user_columns($conn);

/* ---------------------------
 | AUTH TOKEN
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
$isCP = 1;
$weekStart = date('Y-m-d', strtotime('monday this week'));
$weekEnd   = date('Y-m-d', strtotime('sunday this week'));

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

$stmt = $conn->prepare($sql);
$stmt->bind_param("ssi", $weekStart, $weekEnd, $isCP);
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
 | SORT & TOP 3 PAIRS
 |--------------------------- */
usort($final, fn($x, $y) => $y['totalAmount'] <=> $x['totalAmount']);
$final = array_slice($final, 0, 3);

/* ---------------------------
 | RESPONSE
 |--------------------------- */
echo json_encode([
    "status" => "success",
    "count"  => count($final),
    "users"  => $final
]);





