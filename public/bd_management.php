<?php
include 'config.php';

header('Content-Type: application/json');

// Authentication (use getallheaders() so Apache passes Authorization; HTTP_AUTHORIZATION is often missing)
$headers = function_exists('getallheaders') ? getallheaders() : [];
$authHeader = $headers['Authorization'] ?? $headers['authorization'] ?? $_SERVER['HTTP_AUTHORIZATION'] ?? '';
$publicGetActions = [
    'get_all_bds',
    'get_bd_agencies',
    'get_bd_tree',
    'get_bd_agencies_detail',
    'get_bd_agencies_report',
    'check_bd_status',
];
$requestedGetAction = $_GET['action'] ?? '';
$isPublicGetRequest = $_SERVER['REQUEST_METHOD'] === 'GET'
    && in_array($requestedGetAction, $publicGetActions, true);

$expected = 'Bearer ' . $API_TOKEN;
if (!$isPublicGetRequest && trim($authHeader) !== $expected) {
    http_response_code(401);
    die(json_encode(['status' => 'error', 'message' => 'Unauthorized']));
}

$method = $_SERVER['REQUEST_METHOD'];

// Handle different API endpoints
if ($method === 'GET') {
    handleGetRequest();
} elseif ($method === 'POST') {
    handlePostRequest();
} elseif ($method === 'DELETE') {
    handleDeleteRequest();
} else {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Method not allowed']);
}

function handleGetRequest() {
    global $conn;
    
    if (isset($_GET['action'])) {
        $action = $_GET['action'];
        
        switch ($action) {
            case 'get_all_bds':
                getAllBDs();
                break;
            case 'get_bd_agencies':
                getBDAgencies();
                break;
            case 'get_bd_tree':
            case 'get_bd_agencies_detail':
            case 'get_bd_agencies_report':
                getBDTree();
                break;
            case 'check_bd_status':
                checkBDStatus();
                break;
            default:
                echo json_encode(['status' => 'error', 'message' => 'Invalid action']);
        }
    } else {
        echo json_encode(['status' => 'error', 'message' => 'No action specified']);
    }
}

function parseRequestData() {
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        $data = $_POST;
    }
    if ((!is_array($data) || empty($data)) && !empty($_GET['action'])) {
        $data = $_GET;
    }
    return is_array($data) ? $data : [];
}

function resolveBdUserId(mysqli $conn, int $userRef): int
{
    if ($userRef <= 0) {
        return 0;
    }

    $stmt = $conn->prepare('SELECT id FROM users WHERE id = ? OR unique_user_id = ? LIMIT 1');
    if (!$stmt) {
        return $userRef;
    }
    $stmt->bind_param('ii', $userRef, $userRef);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $row ? (int) $row['id'] : 0;
}

function handlePostRequest() {
    $data = parseRequestData();
    
    if (empty($data['action'])) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid request data']);
        return;
    }
    
    $action = $data['action'];
    
    switch ($action) {
        case 'make_bd':
            makeBD($data);
            break;
        case 'assign_agency_to_bd':
            assignAgencyToBD($data);
            break;
        case 'remove_bd':
            removeBD($data);
            break;
        case 'remove_agency_from_bd':
            removeAgencyFromBD($data);
            break;
        default:
            echo json_encode(['status' => 'error', 'message' => 'Invalid action']);
    }
}

function handleDeleteRequest() {
    $data = parseRequestData();
    
    if (empty($data['action'])) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid request data']);
        return;
    }
    
    $action = $data['action'];
    
    switch ($action) {
        case 'remove_bd':
            removeBD($data);
            break;
        case 'remove_agency_from_bd':
            removeAgencyFromBD($data);
            break;
        default:
            echo json_encode(['status' => 'error', 'message' => 'Invalid action']);
    }
}

// Function to get all BD developers
function getAllBDs() {
    global $conn;

    if (is_file(__DIR__ . '/agency_manager.php')) {
        // Load helpers without running the API switch: include only if functions missing.
        if (!function_exists('agency_backfill_bd_agency_links')) {
            // Inline lightweight backfill (same as agency_manager)
            @$conn->query("
                INSERT INTO bd_developers (user_id, is_bd, created_at)
                SELECT DISTINCT a.created_by_admin_id, 1, NOW()
                FROM agencies a
                WHERE a.created_by_admin_id > 0
                  AND LOWER(TRIM(IFNULL(a.created_by_role, ''))) LIKE 'bd%'
                  AND NOT EXISTS (
                      SELECT 1 FROM bd_developers bd
                      WHERE bd.user_id = a.created_by_admin_id AND bd.is_bd = 1
                  )
            ");
            @$conn->query("
                INSERT IGNORE INTO bd_agencies (bd_id, agency_id)
                SELECT bd.id, a.id
                FROM agencies a
                INNER JOIN bd_developers bd ON bd.user_id = a.created_by_admin_id AND bd.is_bd = 1
                WHERE LOWER(TRIM(IFNULL(a.created_by_role, ''))) LIKE 'bd%'
            ");
        } else {
            agency_backfill_bd_agency_links($conn);
        }
    } else {
        @$conn->query("
            INSERT IGNORE INTO bd_agencies (bd_id, agency_id)
            SELECT bd.id, a.id
            FROM agencies a
            INNER JOIN bd_developers bd ON bd.user_id = a.created_by_admin_id AND bd.is_bd = 1
            WHERE LOWER(TRIM(IFNULL(a.created_by_role, ''))) LIKE 'bd%'
        ");
    }
    
    $sql = "SELECT 
                bd.id as bd_id,
                bd.user_id,
                bd.created_at as bd_since,
                u.username,
                u.email,
                u.country,
                u.phone,
                (
                    SELECT COUNT(DISTINCT a.id)
                    FROM agencies a
                    WHERE a.id IN (SELECT agency_id FROM bd_agencies WHERE bd_id = bd.id)
                       OR (
                            a.created_by_admin_id = bd.user_id
                            AND LOWER(TRIM(IFNULL(a.created_by_role, ''))) LIKE 'bd%'
                       )
                ) as total_agencies
            FROM bd_developers bd
            JOIN users u ON bd.user_id = u.id
            WHERE bd.is_bd = 1
            ORDER BY bd.created_at DESC";
    
    $result = $conn->query($sql);
    
    if (!$result) {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $conn->error]);
        return;
    }
    
    $bds = [];
    while ($row = $result->fetch_assoc()) {
        $bds[] = $row;
    }
    
    echo json_encode([
        'status' => 'success',
        'total_bds' => count($bds),
        'bds' => $bds
    ]);
}

// Function to make a user a BD developer
function makeBD($data) {
    global $conn;
    
    if (!isset($data['user_id'])) {
        echo json_encode(['status' => 'error', 'message' => 'User ID is required']);
        return;
    }
    
    $user_id = resolveBdUserId($conn, intval($data['user_id']));
    
    if ($user_id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'User not found']);
        return;
    }
    
    // Only allow app users (from users table), never admins
    $checkAdmin = $conn->prepare("SELECT id FROM admins WHERE id = ?");
    $checkAdmin->bind_param("i", $user_id);
    $checkAdmin->execute();
    $checkAdmin->store_result();
    if ($checkAdmin->num_rows > 0) {
        $checkAdmin->close();
        echo json_encode(['status' => 'error', 'message' => 'Cannot set admin as BD. Only app users can be set as BD.']);
        return;
    }
    $checkAdmin->close();
    
    // Check if user exists in users table
    $checkUser = $conn->prepare("SELECT id FROM users WHERE id = ?");
    $checkUser->bind_param("i", $user_id);
    $checkUser->execute();
    $checkUser->store_result();
    
    if ($checkUser->num_rows === 0) {
        echo json_encode(['status' => 'error', 'message' => 'User not found']);
        return;
    }
    $checkUser->close();
    
    // Check if already a BD
    $checkBD = $conn->prepare("SELECT id FROM bd_developers WHERE user_id = ? AND is_bd = 1");
    $checkBD->bind_param("i", $user_id);
    $checkBD->execute();
    $checkBD->store_result();
    
    if ($checkBD->num_rows > 0) {
        echo json_encode(['status' => 'error', 'message' => 'User is already a BD developer']);
        return;
    }
    $checkBD->close();
    
    // Insert as BD developer
    $stmt = $conn->prepare("INSERT INTO bd_developers (user_id, is_bd) VALUES (?, 1)");
    $stmt->bind_param("i", $user_id);
    
    if ($stmt->execute()) {
        echo json_encode([
            'status' => 'success',
            'message' => 'User successfully made a BD developer',
            'bd_id' => $stmt->insert_id
        ]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Failed to make BD: ' . $stmt->error]);
    }
    
    $stmt->close();
}

// Function to remove BD developer
function removeBD($data) {
    global $conn;
    
    if (!isset($data['user_id'])) {
        echo json_encode(['status' => 'error', 'message' => 'User ID is required']);
        return;
    }
    
    $user_id = resolveBdUserId($conn, intval($data['user_id']));
    
    if ($user_id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'User not found']);
        return;
    }
    
    // Check if exists as BD
    $checkBD = $conn->prepare("SELECT id FROM bd_developers WHERE user_id = ? AND is_bd = 1");
    $checkBD->bind_param("i", $user_id);
    $checkBD->execute();
    $bdResult = $checkBD->get_result();
    
    if ($bdResult->num_rows === 0) {
        $checkBD->close();
        echo json_encode(['status' => 'error', 'message' => 'User is not a BD developer']);
        return;
    }
    
    $bdRow = $bdResult->fetch_assoc();
    $bd_id = (int) $bdRow['id'];
    $checkBD->close();
    
    // Remove all agency assignments first
    $removeAgencies = $conn->prepare("DELETE FROM bd_agencies WHERE bd_id = ?");
    if ($removeAgencies) {
        $removeAgencies->bind_param("i", $bd_id);
        if (!$removeAgencies->execute()) {
            echo json_encode(['status' => 'error', 'message' => 'Failed to remove BD agencies: ' . $removeAgencies->error]);
            $removeAgencies->close();
            return;
        }
        $removeAgencies->close();
    }
    
    // Remove from BD developers
    $stmt = $conn->prepare("DELETE FROM bd_developers WHERE user_id = ?");
    $stmt->bind_param("i", $user_id);
    
    if ($stmt->execute()) {
        echo json_encode([
            'status' => 'success',
            'message' => 'BD developer removed successfully'
        ]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Failed to remove BD: ' . $stmt->error]);
    }
    
    $stmt->close();
}

// Function to assign agency to BD
function assignAgencyToBD($data) {
    global $conn;
    
    if (!isset($data['bd_user_id']) || !isset($data['agency_id'])) {
        echo json_encode(['status' => 'error', 'message' => 'BD User ID and Agency ID are required']);
        return;
    }
    
    $bd_user_id = resolveBdUserId($conn, intval($data['bd_user_id']));
    $agency_id = intval($data['agency_id']);

    if ($bd_user_id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'BD user not found']);
        return;
    }
    
    // Get BD ID
    $getBD = $conn->prepare("SELECT id FROM bd_developers WHERE user_id = ? AND is_bd = 1");
    $getBD->bind_param("i", $bd_user_id);
    $getBD->execute();
    $result = $getBD->get_result();
    
    if ($result->num_rows === 0) {
        echo json_encode(['status' => 'error', 'message' => 'User is not a BD developer']);
        return;
    }
    
    $bd = $result->fetch_assoc();
    $bd_id = $bd['id'];
    $getBD->close();
    
    // Check if agency exists
    $checkAgency = $conn->prepare("SELECT id FROM agencies WHERE id = ?");
    $checkAgency->bind_param("i", $agency_id);
    $checkAgency->execute();
    $checkAgency->store_result();
    
    if ($checkAgency->num_rows === 0) {
        echo json_encode(['status' => 'error', 'message' => 'Agency not found']);
        return;
    }
    $checkAgency->close();
    
    // Check if already assigned
    $checkAssignment = $conn->prepare("SELECT id FROM bd_agencies WHERE bd_id = ? AND agency_id = ?");
    $checkAssignment->bind_param("ii", $bd_id, $agency_id);
    $checkAssignment->execute();
    $checkAssignment->store_result();
    
    if ($checkAssignment->num_rows > 0) {
        echo json_encode(['status' => 'error', 'message' => 'Agency already assigned to this BD']);
        return;
    }
    $checkAssignment->close();
    
    // Assign agency to BD
    $stmt = $conn->prepare("INSERT INTO bd_agencies (bd_id, agency_id) VALUES (?, ?)");
    $stmt->bind_param("ii", $bd_id, $agency_id);
    
    if ($stmt->execute()) {
        echo json_encode([
            'status' => 'success',
            'message' => 'Agency assigned to BD successfully',
            'assignment_id' => $stmt->insert_id
        ]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Failed to assign agency: ' . $stmt->error]);
    }
    
    $stmt->close();
}

// Function to remove agency from BD
function removeAgencyFromBD($data) {
    global $conn;
    
    if (!isset($data['bd_user_id']) || !isset($data['agency_id'])) {
        echo json_encode(['status' => 'error', 'message' => 'BD User ID and Agency ID are required']);
        return;
    }
    
    $bd_user_id = resolveBdUserId($conn, intval($data['bd_user_id']));
    $agency_id = intval($data['agency_id']);

    if ($bd_user_id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'BD user not found']);
        return;
    }
    
    // Get BD ID
    $getBD = $conn->prepare("SELECT id FROM bd_developers WHERE user_id = ? AND is_bd = 1");
    $getBD->bind_param("i", $bd_user_id);
    $getBD->execute();
    $result = $getBD->get_result();
    
    if ($result->num_rows === 0) {
        echo json_encode(['status' => 'error', 'message' => 'User is not a BD developer']);
        return;
    }
    
    $bd = $result->fetch_assoc();
    $bd_id = $bd['id'];
    $getBD->close();
    
    // Check if assignment exists
    $checkAssignment = $conn->prepare("SELECT id FROM bd_agencies WHERE bd_id = ? AND agency_id = ?");
    $checkAssignment->bind_param("ii", $bd_id, $agency_id);
    $checkAssignment->execute();
    $checkAssignment->store_result();
    
    if ($checkAssignment->num_rows === 0) {
        echo json_encode(['status' => 'error', 'message' => 'Agency is not assigned to this BD']);
        return;
    }
    $checkAssignment->close();
    
    // Remove assignment
    $stmt = $conn->prepare("DELETE FROM bd_agencies WHERE bd_id = ? AND agency_id = ?");
    $stmt->bind_param("ii", $bd_id, $agency_id);
    
    if ($stmt->execute()) {
        echo json_encode([
            'status' => 'success',
            'message' => 'Agency removed from BD successfully'
        ]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Failed to remove agency: ' . $stmt->error]);
    }
    
    $stmt->close();
}

// Function to get BD agencies
function getBDAgencies() {
    global $conn;
    
    if (!isset($_GET['bd_user_id'])) {
        echo json_encode(['status' => 'error', 'message' => 'BD User ID is required']);
        return;
    }
    
    $bd_user_id = resolveBdUserId($conn, intval($_GET['bd_user_id']));
    if ($bd_user_id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'BD user not found']);
        return;
    }
    
    $sql = "SELECT 
                ba.id as assignment_id,
                ba.assigned_at,
                a.id as agency_id,
                a.agency_name,
                a.agency_code,
                a.user_id as agency_owner_id,
                u.username as agency_owner_name
            FROM bd_developers bd
            JOIN bd_agencies ba ON bd.id = ba.bd_id
            JOIN agencies a ON ba.agency_id = a.id
            LEFT JOIN users u ON a.user_id = u.id
            WHERE bd.user_id = ? AND bd.is_bd = 1
            UNION
            SELECT
                0 as assignment_id,
                a.created_at as assigned_at,
                a.id as agency_id,
                a.agency_name,
                a.agency_code,
                a.user_id as agency_owner_id,
                u.username as agency_owner_name
            FROM bd_developers bd
            JOIN agencies a ON a.created_by_admin_id = bd.user_id
              AND LOWER(TRIM(IFNULL(a.created_by_role, ''))) LIKE 'bd%'
            LEFT JOIN users u ON a.user_id = u.id
            WHERE bd.user_id = ? AND bd.is_bd = 1
              AND NOT EXISTS (
                  SELECT 1 FROM bd_agencies ba2
                  WHERE ba2.agency_id = a.id AND ba2.bd_id = bd.id
              )
            ORDER BY assigned_at DESC";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ii", $bd_user_id, $bd_user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $agencies = [];
    while ($row = $result->fetch_assoc()) {
        $agencies[] = $row;
    }
    
    echo json_encode([
        'status' => 'success',
        'total_agencies' => count($agencies),
        'agencies' => $agencies
    ]);
    
    $stmt->close();
}

function getAgencyMembersWithDiamonds($agency_id) {
    global $conn;

    $agency_id = intval($agency_id);
    if ($agency_id <= 0) {
        return [
            'owner' => null,
            'members' => [],
            'total_users' => 0,
            'total_member_diamonds' => 0,
            'total_diamond_coins' => 0,
        ];
    }

    $agencyStmt = $conn->prepare("
        SELECT id, agency_name, agency_code, user_id AS owner_id, created_at
        FROM agencies
        WHERE id = ?
        LIMIT 1
    ");
    $agencyStmt->bind_param("i", $agency_id);
    $agencyStmt->execute();
    $agency = $agencyStmt->get_result()->fetch_assoc();
    $agencyStmt->close();

    if (!$agency) {
        return [
            'owner' => null,
            'members' => [],
            'total_users' => 0,
            'total_member_diamonds' => 0,
            'total_diamond_coins' => 0,
        ];
    }

    $owner = null;
    $members = [];
    $seenUsers = [];
    $totalMemberDiamonds = 0.0;
    $totalDiamondCoins = 0.0;

    if (!empty($agency['owner_id'])) {
        $ownerId = intval($agency['owner_id']);
        $ownerJoinedAt = $agency['created_at'];
        $ownerStmt = $conn->prepare("
            SELECT
                u.id,
                COALESCE(NULLIF(u.name, ''), u.username, CONCAT('User ', u.id)) AS user_name,
                u.username,
                u.email,
                u.country,
                u.gender,
                ? AS joined_at,
                'owner' AS member_role,
                COALESCE(uc.diamond_coins, 0) AS diamond_coins,
                (
                    SELECT COALESCE(SUM(gt.gift_price * COALESCE(gt.quantity, 1)), 0)
                    FROM gift_transactions gt
                    WHERE gt.receiver_id = u.id
                      AND gt.created_at >= ?
                ) + (
                    SELECT COALESCE(SUM(ct.diamond_coins_received), 0)
                    FROM coin_transactions ct
                    WHERE ct.receiver_id = u.id
                      AND ct.diamond_coins_received > 0
                      AND LOWER(TRIM(IFNULL(ct.transaction_type, ''))) IN ('user_to_user', 'lucky_gift_split')
                      AND ct.created_at >= ?
                ) AS earned_diamonds_after_join
            FROM users u
            LEFT JOIN user_coins uc ON uc.user_id = u.id
            WHERE u.id = ?
            LIMIT 1
        ");
        $ownerStmt->bind_param("sssi", $ownerJoinedAt, $ownerJoinedAt, $ownerJoinedAt, $ownerId);
        $ownerStmt->execute();
        $owner = $ownerStmt->get_result()->fetch_assoc();
        $ownerStmt->close();

        if ($owner) {
            $owner['id'] = intval($owner['id']);
            $owner['diamond_coins'] = (float)$owner['diamond_coins'];
            $owner['earned_diamonds_after_join'] = (float)$owner['earned_diamonds_after_join'];
            $totalMemberDiamonds += $owner['diamond_coins'];
            $totalDiamondCoins += $owner['earned_diamonds_after_join'];
            $seenUsers[$owner['id']] = true;
        }
    }

    $membersStmt = $conn->prepare("
        SELECT
            u.id,
            COALESCE(NULLIF(u.name, ''), u.username, CONCAT('User ', u.id)) AS user_name,
            u.username,
            u.email,
            u.country,
            u.gender,
            am.joined_at,
            'member' AS member_role,
            COALESCE(uc.diamond_coins, 0) AS diamond_coins,
            (
                SELECT COALESCE(SUM(gt.gift_price * COALESCE(gt.quantity, 1)), 0)
                FROM gift_transactions gt
                WHERE gt.receiver_id = u.id
                  AND gt.created_at >= am.joined_at
            ) + (
                SELECT COALESCE(SUM(ct.diamond_coins_received), 0)
                FROM coin_transactions ct
                WHERE ct.receiver_id = u.id
                  AND ct.diamond_coins_received > 0
                  AND LOWER(TRIM(IFNULL(ct.transaction_type, ''))) IN ('user_to_user', 'lucky_gift_split')
                  AND ct.created_at >= am.joined_at
            ) AS earned_diamonds_after_join
        FROM agency_members am
        JOIN users u ON u.id = am.user_id
        LEFT JOIN user_coins uc ON uc.user_id = u.id
        WHERE am.agency_id = ?
        ORDER BY am.joined_at DESC
    ");
    $membersStmt->bind_param("i", $agency_id);
    $membersStmt->execute();
    $memberRows = $membersStmt->get_result();

    while ($member = $memberRows->fetch_assoc()) {
        $uid = intval($member['id']);
        if (isset($seenUsers[$uid])) {
            continue;
        }

        $member['id'] = $uid;
        $member['diamond_coins'] = (float)$member['diamond_coins'];
        $member['earned_diamonds_after_join'] = (float)$member['earned_diamonds_after_join'];
        $members[] = $member;
        $totalMemberDiamonds += $member['diamond_coins'];
        $totalDiamondCoins += $member['earned_diamonds_after_join'];
        $seenUsers[$uid] = true;
    }
    $membersStmt->close();

    return [
        'owner' => $owner,
        'members' => $members,
        'total_users' => count($seenUsers),
        'total_member_diamonds' => $totalMemberDiamonds,
        'total_diamond_coins' => $totalDiamondCoins,
    ];
}

function getBDTree() {
    global $conn;

    if (!isset($_GET['bd_user_id'])) {
        echo json_encode(['status' => 'error', 'message' => 'BD User ID is required']);
        return;
    }

    $bd_user_id = resolveBdUserId($conn, intval($_GET['bd_user_id']));
    if ($bd_user_id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'BD user not found']);
        return;
    }

    $bdStmt = $conn->prepare("
        SELECT
            bd.id AS bd_id,
            bd.user_id,
            bd.created_at AS bd_since,
            u.username,
            u.email,
            u.country,
            u.phone
        FROM bd_developers bd
        JOIN users u ON u.id = bd.user_id
        WHERE bd.user_id = ? AND bd.is_bd = 1
        LIMIT 1
    ");
    $bdStmt->bind_param("i", $bd_user_id);
    $bdStmt->execute();
    $bd = $bdStmt->get_result()->fetch_assoc();
    $bdStmt->close();

    if (!$bd) {
        echo json_encode([
            'status' => 'error',
            'message' => 'User is not a BD developer',
        ]);
        return;
    }

    $agencyStmt = $conn->prepare("
        SELECT
            ba.id AS assignment_id,
            ba.assigned_at,
            a.id AS agency_id,
            a.agency_name,
            a.agency_code,
            a.logo_url,
            a.created_at AS agency_created_at,
            a.user_id AS agency_owner_id,
            u.username AS agency_owner_name,
            u.email AS agency_owner_email
        FROM bd_agencies ba
        JOIN agencies a ON a.id = ba.agency_id
        LEFT JOIN users u ON u.id = a.user_id
        WHERE ba.bd_id = ?
        UNION
        SELECT
            0 AS assignment_id,
            a.created_at AS assigned_at,
            a.id AS agency_id,
            a.agency_name,
            a.agency_code,
            a.logo_url,
            a.created_at AS agency_created_at,
            a.user_id AS agency_owner_id,
            u.username AS agency_owner_name,
            u.email AS agency_owner_email
        FROM agencies a
        LEFT JOIN users u ON u.id = a.user_id
        WHERE a.created_by_admin_id = ?
          AND LOWER(TRIM(IFNULL(a.created_by_role, ''))) LIKE 'bd%'
          AND NOT EXISTS (
              SELECT 1 FROM bd_agencies ba2
              WHERE ba2.agency_id = a.id AND ba2.bd_id = ?
          )
        ORDER BY assigned_at DESC
    ");
    $bdId = intval($bd['bd_id']);
    $bdUserId = intval($bd['user_id'] ?? $bd_user_id);
    $agencyStmt->bind_param("iii", $bdId, $bdUserId, $bdId);
    $agencyStmt->execute();
    $agencyRows = $agencyStmt->get_result();

    $agencies = [];
    $totalUsers = 0;
    $totalMemberDiamonds = 0.0;
    $totalDiamondCoins = 0.0;

    while ($agency = $agencyRows->fetch_assoc()) {
        $memberData = getAgencyMembersWithDiamonds((int)$agency['agency_id']);
        $agency['assignment_id'] = (int)$agency['assignment_id'];
        $agency['agency_id'] = (int)$agency['agency_id'];
        $agency['agency_owner_id'] = (int)$agency['agency_owner_id'];
        $agency['owner'] = $memberData['owner'];
        $agency['members'] = $memberData['members'];
        $agency['total_users'] = $memberData['total_users'];
        $agency['total_member_diamonds'] = $memberData['total_member_diamonds'];
        $agency['total_diamond_coins'] = $memberData['total_diamond_coins'];

        $totalUsers += (int)$agency['total_users'];
        $totalMemberDiamonds += (float)$agency['total_member_diamonds'];
        $totalDiamondCoins += (float)$agency['total_diamond_coins'];
        $agencies[] = $agency;
    }
    $agencyStmt->close();

    echo json_encode([
        'status' => 'success',
        'message' => 'BD agencies report retrieved successfully',
        'data' => [
            'bd' => [
                'bd_id' => (int)$bd['bd_id'],
                'user_id' => (int)$bd['user_id'],
                'username' => $bd['username'],
                'email' => $bd['email'],
                'country' => $bd['country'],
                'phone' => $bd['phone'],
                'bd_since' => $bd['bd_since'],
            ],
            'total_agencies' => count($agencies),
            'total_users' => $totalUsers,
            'total_member_diamonds' => $totalMemberDiamonds,
            'total_diamond_coins' => $totalDiamondCoins,
            'agencies' => $agencies,
        ],
    ]);
}

// Function to check BD status
function checkBDStatus() {
    global $conn;
    
    if (!isset($_GET['user_id'])) {
        echo json_encode(['status' => 'error', 'message' => 'User ID is required']);
        return;
    }
    
    $user_id = resolveBdUserId($conn, intval($_GET['user_id']));
    if ($user_id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'User not found']);
        return;
    }
    
    $sql = "SELECT 
                bd.*,
                (SELECT COUNT(*) FROM bd_agencies WHERE bd_id = bd.id)
                +
                (SELECT COUNT(*) FROM agencies a
                 WHERE a.created_by_admin_id = bd.user_id
                   AND LOWER(TRIM(IFNULL(a.created_by_role,''))) LIKE 'bd%'
                   AND NOT EXISTS (
                       SELECT 1 FROM bd_agencies ba
                       WHERE ba.agency_id = a.id AND ba.bd_id = bd.id
                   )
                ) as total_assigned_agencies
            FROM bd_developers bd
            WHERE bd.user_id = ? AND bd.is_bd = 1";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $bdData = $result->fetch_assoc();
        echo json_encode([
            'status' => 'success',
            'is_bd' => true,
            'bd_data' => $bdData
        ]);
    } else {
        echo json_encode([
            'status' => 'success',
            'is_bd' => false,
            'message' => 'User is not a BD developer'
        ]);
    }
    
    $stmt->close();
}

$conn->close();


