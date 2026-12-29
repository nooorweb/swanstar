<?php
include 'config.php';
require_once __DIR__ . '/agency_country_helper.php';
require_once __DIR__ . '/flutter_staff_helper.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

agency_country_ensure_schema($conn);

$jsonInput = json_decode(file_get_contents('php://input'), true);
if (!is_array($jsonInput)) {
    $jsonInput = [];
}

$user_id = $_GET['user_id'] ?? $_POST['user_id'] ?? ($jsonInput['user_id'] ?? '');
$country = $_GET['country'] ?? $_POST['country'] ?? ($jsonInput['country'] ?? ($jsonInput['location'] ?? ''));

// If a staff user id is provided and the user has a staff role (admin/assistant/super),
// restrict results to agencies that were created by that staff user.
$actorId = (int) (
    $jsonInput['admin_id'] ?? $jsonInput['actor_user_id'] ?? $jsonInput['staff_user_id']
    ?? $_POST['admin_id'] ?? $_POST['actor_user_id'] ?? $_GET['admin_id'] ?? $_GET['actor_user_id']
    ?? 0
);
if ($actorId <= 0 && is_numeric($user_id)) {
    $actorId = (int) $user_id;
}
// Prepare a staff-specific filter to be merged later once $where/$types/$params exist
$staffFilter = '';
$staffFilterTypes = '';
$staffFilterParams = [];
if ($actorId > 0) {
    $roleKeys = flutter_staff_role_keys($conn, $actorId);
    if (!empty($roleKeys)) {
        $requestedRole = strtolower(trim((string) (
            $jsonInput['created_by_role'] ?? $jsonInput['actor_role'] ?? $jsonInput['staff_key']
            ?? $_POST['created_by_role'] ?? $_POST['actor_role'] ?? $_POST['staff_key']
            ?? $_GET['created_by_role'] ?? $_GET['actor_role'] ?? $_GET['staff_key']
            ?? ''
        )));
        $requestedRole = str_replace(['-', ' '], '_', $requestedRole);
        if ($requestedRole === 'superadmin') {
            $requestedRole = 'super_admin';
        }
        $ownHats = array_values(array_intersect($roleKeys, ['bd', 'super_admin']));
        if ($requestedRole !== '' && in_array($requestedRole, $ownHats, true)) {
            $ownHats = [$requestedRole];
        }
        if ($ownHats !== []) {
            // BD and Super Admin: only agencies this user created under that hat.
            $parts = [];
            foreach ($ownHats as $hat) {
                $aliases = $hat === 'super_admin'
                    ? ['super_admin', 'superadmin']
                    : ['bd', 'business_developer', 'bdadmin'];
                $placeholders = implode(',', array_fill(0, count($aliases), '?'));
                $parts[] = "(a.created_by_admin_id = ? AND LOWER(TRIM(IFNULL(a.created_by_role, ''))) IN ($placeholders))";
                $staffFilterTypes .= 'i' . str_repeat('s', count($aliases));
                $staffFilterParams[] = $actorId;
                foreach ($aliases as $alias) {
                    $staffFilterParams[] = $alias;
                }
            }
            $staffFilter = '(' . implode(' OR ', $parts) . ')';
        } else {
            $staffFilter = 'a.created_by_admin_id = ?';
            $staffFilterTypes = 'i';
            $staffFilterParams[] = $actorId;
        }
    }
}

$viewerCountry = country_visibility_resolve_filter($conn, [
    'country' => $country,
    'user_id' => $user_id,
]);

$where = '1=1';
$types = '';
$params = [];
if ($viewerCountry !== null) {
    $where = country_visibility_build_where('a.country', $viewerCountry, $types, $params);
}

// Merge staff filter if prepared
if ($staffFilter !== '') {
    if ($where === '1=1') {
        $where = $staffFilter;
    } else {
        $where .= ' AND ' . $staffFilter;
    }
    $types .= $staffFilterTypes;
    foreach ($staffFilterParams as $p) {
        $params[] = $p;
    }
}

$sql = "SELECT 
            a.id,
            a.agency_name,
            a.agency_code,
            a.country,
            a.user_id as owner_id,
            COALESCE(u.username, uu.username) as owner_name,
            COALESCE(u.email, uu.email) as owner_email,
            a.created_at,
            (SELECT COUNT(*) FROM agency_members am WHERE am.agency_id = a.id) as member_count
        FROM agencies a
        LEFT JOIN users u ON a.user_id = u.id
        LEFT JOIN users uu ON a.user_id = uu.unique_user_id AND u.id IS NULL
        WHERE $where
        ORDER BY a.created_at DESC";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $conn->error]);
    exit;
}

if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$result = $stmt->get_result();

$agencies = [];
while ($row = $result->fetch_assoc()) {
    $formatted = agency_country_format_row($row);
    $formatted['member_count'] = (int) ($row['member_count'] ?? 0);
    $formatted['members_count'] = $formatted['member_count'];
    $agencies[] = $formatted;
}
$stmt->close();

echo json_encode([
    'status' => 'success',
    'total_agencies' => count($agencies),
    'agencies' => $agencies,
    'filter' => [
        'country' => $viewerCountry,
        'user_id' => $user_id !== '' ? $user_id : null,
    ],
]);

$conn->close();
