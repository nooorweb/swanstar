<?php
/**
 * BD Agency System API
 * Create Agency, Target Update, Report, List, Edit, Delete, Suspend/Activate
 * Usage: POST/GET with action param or path /api/bd/agency/create etc.
 */

error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

function _apiJsonError($message, $code = 500) {
    if (!headers_sent()) { http_response_code($code); }
    echo json_encode(['status' => 'error', 'message' => $message]);
    exit;
}
set_exception_handler(function (Throwable $e) {
    _apiJsonError('Uncaught: ' . $e->getMessage() . ' in ' . basename($e->getFile()) . ':' . $e->getLine());
});
set_error_handler(function ($severity, $message, $file, $line) {
    if (error_reporting() & $severity) {
        _apiJsonError('Error: ' . $message . ' in ' . basename($file) . ':' . $line);
    }
    return false;
});

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Optional: require Bearer token for API (same as bd_management). Omit to allow admin-panel-only use.
$requireAuth = false; // set true to enforce Bearer token
if ($requireAuth && $_SERVER['REQUEST_METHOD'] !== 'OPTIONS') {
    $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if ($auth !== 'Bearer <CHANGE_ME>') {
        http_response_code(401);
        echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
        exit();
    }
}

try {
    require __DIR__ . '/bd_voice_agency_config.php';
    if (!isset($conn) || !$conn) {
        throw new Exception('Database connection not available');
    }
} catch (Throwable $e) {
    _apiJsonError($e->getMessage());
}

$method = $_SERVER['REQUEST_METHOD'];

// Resolve action from path (e.g. /api/bd/agency/create -> create) or from param
$action = $_GET['action'] ?? $_POST['action'] ?? null;
if (!$action && !empty($_GET['path'])) {
    $path = trim($_GET['path'], '/');
    if (preg_match('#bd/agency/(\w+)#', $path, $m)) {
        $action = $m[1];
    }
}

if ($method === 'POST') {
    handlePost($action);
} elseif ($method === 'GET') {
    handleGet($action);
} else {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Method not allowed']);
}

function getInput() {
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    if (strpos($contentType, 'application/json') !== false) {
        $raw = file_get_contents('php://input');
        $data = json_decode($raw, true);
        return $data ?: [];
    }
    return array_merge($_GET, $_POST);
}

function generateAgencyId($conn) {
    $year = date('Y');
    $likePrefix = "BD{$year}%";
    $stmt = $conn->prepare("SELECT agency_id FROM bd_voice_agencies WHERE agency_id LIKE ? ORDER BY id DESC LIMIT 1");
    $stmt->bind_param('s', $likePrefix);
    $stmt->execute();
    $res = $stmt->get_result();
    $next = 1;
    if ($row = $res->fetch_assoc()) {
        if (preg_match('/BD\d{4}(\d+)/', $row['agency_id'], $m)) {
            $next = (int)$m[1] + 1;
        }
    }
    $stmt->close();
    return sprintf('BD%s%03d', $year, $next);
}

function getCurrentYearMonth() {
    return date('Y-m');
}

function ensureMonthlyRow($conn, $agencyPkId, $agencyIdCode, $yearMonth = null) {
    if ($yearMonth === null) {
        $yearMonth = getCurrentYearMonth();
    }
    $stmt = $conn->prepare("SELECT id, monthly_target, achieved_target, revenue FROM bd_voice_agency_monthly WHERE agency_id = ? AND `year_month` = ?");
    $stmt->bind_param('is', $agencyPkId, $yearMonth);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res->fetch_assoc();
    $stmt->close();
    if ($row) {
        return $row;
    }
    $ins = $conn->prepare("INSERT INTO bd_voice_agency_monthly (agency_id, `year_month`, monthly_target, achieved_target, revenue) VALUES (?, ?, 0, 0, 0)");
    $ins->bind_param('is', $agencyPkId, $yearMonth);
    $ins->execute();
    $ins->close();
    return ['id' => $conn->insert_id, 'monthly_target' => 0, 'achieved_target' => 0, 'revenue' => 0];
}

function getAgencyMembersWithDiamonds($conn, $agencyId) {
    $agencyId = (int)$agencyId;
    if ($agencyId <= 0) {
        return [
            'owner' => null,
            'members' => [],
            'total_users' => 0,
            'total_diamonds' => 0,
        ];
    }

    $agencyStmt = $conn->prepare("
        SELECT id, user_id AS owner_id, created_at
        FROM agencies
        WHERE id = ?
        LIMIT 1
    ");
    $agencyStmt->bind_param('i', $agencyId);
    $agencyStmt->execute();
    $agency = $agencyStmt->get_result()->fetch_assoc();
    $agencyStmt->close();

    if (!$agency) {
        return [
            'owner' => null,
            'members' => [],
            'total_users' => 0,
            'total_diamonds' => 0,
        ];
    }

    $owner = null;
    $members = [];
    $seenUsers = [];
    $totalDiamonds = 0.0;

    if (!empty($agency['owner_id'])) {
        $ownerId = (int)$agency['owner_id'];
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
                COALESCE(uc.diamond_coins, 0) AS diamond_coins
            FROM users u
            LEFT JOIN user_coins uc ON uc.user_id = u.id
            WHERE u.id = ?
            LIMIT 1
        ");
        $ownerJoinedAt = $agency['created_at'];
        $ownerStmt->bind_param('si', $ownerJoinedAt, $ownerId);
        $ownerStmt->execute();
        $owner = $ownerStmt->get_result()->fetch_assoc();
        $ownerStmt->close();

        if ($owner) {
            $owner['id'] = (int)$owner['id'];
            $owner['diamond_coins'] = (float)$owner['diamond_coins'];
            $totalDiamonds += $owner['diamond_coins'];
            $seenUsers[$owner['id']] = true;
        }
    }

    $memberStmt = $conn->prepare("
        SELECT
            u.id,
            COALESCE(NULLIF(u.name, ''), u.username, CONCAT('User ', u.id)) AS user_name,
            u.username,
            u.email,
            u.country,
            u.gender,
            am.joined_at,
            'member' AS member_role,
            COALESCE(uc.diamond_coins, 0) AS diamond_coins
        FROM agency_members am
        JOIN users u ON u.id = am.user_id
        LEFT JOIN user_coins uc ON uc.user_id = u.id
        WHERE am.agency_id = ?
        ORDER BY am.joined_at DESC
    ");
    $memberStmt->bind_param('i', $agencyId);
    $memberStmt->execute();
    $memberRows = $memberStmt->get_result();
    while ($member = $memberRows->fetch_assoc()) {
        $uid = (int)$member['id'];
        if (isset($seenUsers[$uid])) {
            continue;
        }
        $member['id'] = $uid;
        $member['diamond_coins'] = (float)$member['diamond_coins'];
        $members[] = $member;
        $totalDiamonds += $member['diamond_coins'];
        $seenUsers[$uid] = true;
    }
    $memberStmt->close();

    return [
        'owner' => $owner,
        'members' => $members,
        'total_users' => count($seenUsers),
        'total_diamonds' => $totalDiamonds,
    ];
}

function getAssignedAgenciesForBDAgency($conn, $bdVoiceAgencyId, $includeMembers = false) {
    $bdVoiceAgencyId = (int)$bdVoiceAgencyId;
    if ($bdVoiceAgencyId <= 0) {
        return [];
    }

    $stmt = $conn->prepare("
        SELECT
            bvaa.id AS assignment_id,
            bvaa.assigned_at,
            a.id AS agency_id,
            a.agency_name,
            a.agency_code,
            a.user_id AS agency_owner_id,
            u.username AS agency_owner_name,
            u.email AS agency_owner_email
        FROM bd_voice_agency_agencies bvaa
        JOIN agencies a ON a.id = bvaa.agency_id
        LEFT JOIN users u ON u.id = a.user_id
        WHERE bvaa.bd_voice_agency_id = ?
        ORDER BY bvaa.assigned_at DESC
    ");
    $stmt->bind_param('i', $bdVoiceAgencyId);
    $stmt->execute();
    $res = $stmt->get_result();
    $agencies = [];
    while ($row = $res->fetch_assoc()) {
        $row['assignment_id'] = (int)$row['assignment_id'];
        $row['agency_id'] = (int)$row['agency_id'];
        $row['agency_owner_id'] = (int)$row['agency_owner_id'];

        if ($includeMembers) {
            $memberData = getAgencyMembersWithDiamonds($conn, $row['agency_id']);
            $row['owner'] = $memberData['owner'];
            $row['members'] = $memberData['members'];
            $row['total_users'] = $memberData['total_users'];
            $row['total_diamonds'] = $memberData['total_diamonds'];
        }

        $agencies[] = $row;
    }
    $stmt->close();
    return $agencies;
}

function handlePost($action) {
    global $conn;
    $input = getInput();
    $action = $action ?? $input['action'] ?? '';

    switch ($action) {
        case 'create':
            createAgency($conn, $input);
            break;
        case 'target-update':
        case 'target_update':
            targetUpdate($conn, $input);
            break;
        case 'edit':
        case 'update':
            editAgency($conn, $input);
            break;
        case 'delete':
            deleteAgency($conn, $input);
            break;
        case 'suspend':
            setStatus($conn, $input, 'suspended');
            break;
        case 'activate':
            setStatus($conn, $input, 'active');
            break;
        case 'update_achieved':
            updateAchieved($conn, $input);
            break;
        default:
            echo json_encode(['status' => 'error', 'message' => 'Invalid action']);
    }
}

function handleGet($action) {
    global $conn;
    $action = $action ?? $_GET['action'] ?? '';

    switch ($action) {
        case 'report':
            getReport($conn);
            break;
        case 'list':
        case 'get_all':
            listAgencies($conn);
            break;
        case 'dashboard':
            getDashboard($conn);
            break;
        case 'detail':
        case 'details':
        case 'tree':
        case 'get_agencies_under_bd':
            getBDAgencyTree($conn);
            break;
        case 'export_monthly':
            exportMonthly($conn);
            break;
        case 'monthly_cleanup':
            monthlyCleanup($conn);
            break;
        default:
            echo json_encode(['status' => 'error', 'message' => 'Invalid action']);
    }
}

function createAgency($conn, $input) {
    $name = trim($input['agency_name'] ?? '');
    $ownerId = (int)($input['owner_id'] ?? 0);
    $logoUrl = trim($input['logo_url'] ?? '');

    if ($name === '') {
        echo json_encode(['status' => 'error', 'message' => 'agency_name is required']);
        return;
    }

    $agencyIdCode = generateAgencyId($conn);
    $stmt = $conn->prepare("INSERT INTO bd_voice_agencies (agency_id, agency_name, logo_url, owner_id, status) VALUES (?, ?, ?, ?, 'active')");
    $stmt->bind_param('sssi', $agencyIdCode, $name, $logoUrl, $ownerId);
    if (!$stmt->execute()) {
        echo json_encode(['status' => 'error', 'message' => 'Failed to create agency: ' . $conn->error]);
        $stmt->close();
        return;
    }
    $stmt->close();

    echo json_encode([
        'status' => 'success',
        'agency_id' => $agencyIdCode,
    ]);
}

function targetUpdate($conn, $input) {
    $agencyId = trim($input['agency_id'] ?? '');
    $monthlyTarget = (float)($input['monthly_target'] ?? 0);

    if ($agencyId === '') {
        echo json_encode(['status' => 'error', 'message' => 'agency_id is required']);
        return;
    }

    $stmt = $conn->prepare("SELECT id FROM bd_voice_agencies WHERE agency_id = ? LIMIT 1");
    $stmt->bind_param('s', $agencyId);
    $stmt->execute();
    $res = $stmt->get_result();
    $agency = $res->fetch_assoc();
    $stmt->close();
    if (!$agency) {
        echo json_encode(['status' => 'error', 'message' => 'Agency not found']);
        return;
    }

    $yearMonth = getCurrentYearMonth();
    $ensure = ensureMonthlyRow($conn, $agency['id'], $agencyId, $yearMonth);
    $up = $conn->prepare("UPDATE bd_voice_agency_monthly SET monthly_target = ?, updated_at = NOW() WHERE agency_id = ? AND `year_month` = ?");
    $up->bind_param('dis', $monthlyTarget, $agency['id'], $yearMonth);
    $up->execute();
    $up->close();

    echo json_encode([
        'status' => 'success',
        'agency_id' => $agencyId,
        'year_month' => $yearMonth,
        'monthly_target' => $monthlyTarget,
    ]);
}

function getReport($conn) {
    $agencyId = trim($_GET['agency_id'] ?? '');

    if ($agencyId === '') {
        echo json_encode(['status' => 'error', 'message' => 'agency_id is required']);
        return;
    }

    $stmt = $conn->prepare("SELECT id, agency_id, agency_name, logo_url, owner_id, status, created_at FROM bd_voice_agencies WHERE agency_id = ? LIMIT 1");
    $stmt->bind_param('s', $agencyId);
    $stmt->execute();
    $res = $stmt->get_result();
    $agency = $res->fetch_assoc();
    $stmt->close();
    if (!$agency) {
        echo json_encode(['status' => 'error', 'message' => 'Agency not found']);
        return;
    }

    $membersCount = 0;
    $mc = $conn->prepare("SELECT COUNT(*) AS c FROM bd_voice_agency_members WHERE agency_id = ?");
    $mc->bind_param('i', $agency['id']);
    $mc->execute();
    $mr = $mc->get_result()->fetch_assoc();
    $membersCount = (int)$mr['c'];
    $mc->close();

    $yearMonth = getCurrentYearMonth();
    $monthly = ensureMonthlyRow($conn, $agency['id'], $agencyId, $yearMonth);
    $target = (float)$monthly['monthly_target'];
    $achieved = (float)$monthly['achieved_target'];
    $revenue = (float)$monthly['revenue'];
    $remaining = max(0, $target - $achieved);
    $assignedAgencies = getAssignedAgenciesForBDAgency($conn, $agency['id']);

    // Last 12 months history for admin
    $history = [];
    $hist = $conn->prepare("SELECT `year_month`, monthly_target, achieved_target, revenue FROM bd_voice_agency_monthly WHERE agency_id = ? ORDER BY `year_month` DESC LIMIT 12");
    $hist->bind_param('i', $agency['id']);
    $hist->execute();
    $hr = $hist->get_result();
    while ($row = $hr->fetch_assoc()) {
        $history[] = $row;
    }
    $hist->close();

    echo json_encode([
        'status' => 'success',
        'data' => [
            'agency_id' => $agency['agency_id'],
            'agency_name' => $agency['agency_name'],
            'logo_url' => $agency['logo_url'],
            'owner_id' => (int)$agency['owner_id'],
            'status' => $agency['status'],
            'created_at' => $agency['created_at'],
            'total_members' => $membersCount,
            'total_agencies' => count($assignedAgencies),
            'assigned_agencies' => $assignedAgencies,
            'current_month' => $yearMonth,
            'monthly_target' => $target,
            'achieved_target' => $achieved,
            'remaining_target' => $remaining,
            'revenue' => $revenue,
            'history' => $history,
        ],
    ]);
}

function getBDAgencyTree($conn) {
    $agencyCode = trim($_GET['agency_id'] ?? ($_GET['bd_agency_code'] ?? ''));
    $bdPkId = (int)($_GET['id'] ?? ($_GET['bd_agency_id'] ?? ($_GET['bd_voice_agency_id'] ?? 0)));

    if ($agencyCode === '' && $bdPkId <= 0) {
        echo json_encode([
            'status' => 'error',
            'message' => 'agency_id or bd_agency_id is required',
        ]);
        return;
    }

    if ($bdPkId > 0) {
        $stmt = $conn->prepare("
            SELECT bva.id, bva.agency_id, bva.agency_name, bva.logo_url, bva.owner_id, bva.status, bva.created_at,
                   u.username AS owner_username, u.email AS owner_email
            FROM bd_voice_agencies bva
            LEFT JOIN users u ON u.id = bva.owner_id
            WHERE bva.id = ?
            LIMIT 1
        ");
        $stmt->bind_param('i', $bdPkId);
    } else {
        $stmt = $conn->prepare("
            SELECT bva.id, bva.agency_id, bva.agency_name, bva.logo_url, bva.owner_id, bva.status, bva.created_at,
                   u.username AS owner_username, u.email AS owner_email
            FROM bd_voice_agencies bva
            LEFT JOIN users u ON u.id = bva.owner_id
            WHERE bva.agency_id = ?
            LIMIT 1
        ");
        $stmt->bind_param('s', $agencyCode);
    }

    $stmt->execute();
    $bdAgency = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$bdAgency) {
        echo json_encode(['status' => 'error', 'message' => 'BD agency not found']);
        return;
    }

    $assignedAgencies = getAssignedAgenciesForBDAgency($conn, (int)$bdAgency['id'], true);
    $totalUsers = 0;
    $totalDiamonds = 0.0;
    foreach ($assignedAgencies as $agency) {
        $totalUsers += (int)($agency['total_users'] ?? 0);
        $totalDiamonds += (float)($agency['total_diamonds'] ?? 0);
    }

    echo json_encode([
        'status' => 'success',
        'message' => 'BD agency tree retrieved successfully',
        'data' => [
            'bd_agency' => [
                'id' => (int)$bdAgency['id'],
                'agency_id' => $bdAgency['agency_id'],
                'agency_name' => $bdAgency['agency_name'],
                'logo_url' => $bdAgency['logo_url'],
                'owner_id' => (int)$bdAgency['owner_id'],
                'owner_username' => $bdAgency['owner_username'],
                'owner_email' => $bdAgency['owner_email'],
                'status' => $bdAgency['status'],
                'created_at' => $bdAgency['created_at'],
            ],
            'total_agencies_under_bd' => count($assignedAgencies),
            'total_users_under_bd' => $totalUsers,
            'total_diamonds_under_bd' => $totalDiamonds,
            'agencies' => $assignedAgencies,
        ],
    ]);
}

function listAgencies($conn) {
    $status = $_GET['status'] ?? '';
    $yearMonth = $_GET['year_month'] ?? getCurrentYearMonth();

    $sql = "SELECT a.id, a.agency_id, a.agency_name, a.logo_url, a.owner_id, a.status, a.created_at,
            (SELECT COUNT(*) FROM bd_voice_agency_members m WHERE m.agency_id = a.id) AS total_members,
            (SELECT COUNT(*) FROM bd_voice_agency_agencies bvaa WHERE bvaa.bd_voice_agency_id = a.id) AS total_agencies
            FROM bd_voice_agencies a";
    $params = [];
    $types = '';
    if ($status !== '') {
        $sql .= " WHERE a.status = ?";
        $params[] = $status;
        $types .= 's';
    }
    $sql .= " ORDER BY a.created_at DESC";

    if (count($params) > 0) {
        $stmt = $conn->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
    } else {
        $res = $conn->query($sql);
    }

    $list = [];
    while ($row = $res->fetch_assoc()) {
        $aid = $row['agency_id'];
        $monthly = ensureMonthlyRow($conn, $row['id'], $aid, $yearMonth);
        $row['monthly_target'] = (float)$monthly['monthly_target'];
        $row['achieved_target'] = (float)$monthly['achieved_target'];
        $row['revenue'] = (float)$monthly['revenue'];
        $row['remaining_target'] = max(0, $row['monthly_target'] - $row['achieved_target']);
        $list[] = $row;
    }
    if (isset($stmt)) {
        $stmt->close();
    }

    echo json_encode(['status' => 'success', 'data' => $list]);
}

function getDashboard($conn) {
    try {
        $yearMonth = getCurrentYearMonth();
        $total = 0;
        $active = 0;
        $totalRevenue = 0;
        $totalTarget = 0;
        $totalAchieved = 0;

        $r = @$conn->query("SELECT COUNT(*) AS c FROM bd_voice_agencies");
        if ($r && ($row = $r->fetch_assoc())) {
            $total = (int)$row['c'];
        }

        $r = @$conn->query("SELECT COUNT(*) AS c FROM bd_voice_agencies WHERE status = 'active'");
        if ($r && ($row = $r->fetch_assoc())) {
            $active = (int)$row['c'];
        }

        $stmt = $conn->prepare("SELECT COALESCE(SUM(revenue), 0) AS total FROM bd_voice_agency_monthly WHERE `year_month` = ?");
        if ($stmt) {
            $stmt->bind_param('s', $yearMonth);
            if ($stmt->execute() && ($res = $stmt->get_result()) && ($row = $res->fetch_assoc())) {
                $totalRevenue = (float)$row['total'];
            }
            $stmt->close();
        }

        $stmt = $conn->prepare("SELECT COALESCE(SUM(monthly_target), 0) AS t, COALESCE(SUM(achieved_target), 0) AS a FROM bd_voice_agency_monthly WHERE `year_month` = ?");
        if ($stmt) {
            $stmt->bind_param('s', $yearMonth);
            if ($stmt->execute() && ($res = $stmt->get_result()) && ($row = $res->fetch_assoc())) {
                $totalTarget = (float)$row['t'];
                $totalAchieved = (float)$row['a'];
            }
            $stmt->close();
        }

        $targetPct = $totalTarget > 0 ? round(100 * $totalAchieved / $totalTarget, 1) : 0;

        echo json_encode([
            'status' => 'success',
            'data' => [
                'total_agencies' => $total,
                'active_agencies' => $active,
                'current_month' => $yearMonth,
                'total_monthly_revenue' => $totalRevenue,
                'total_monthly_target' => $totalTarget,
                'total_achieved' => $totalAchieved,
                'target_achieved_percent' => $targetPct,
            ],
        ]);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode([
            'status' => 'error',
            'message' => 'Dashboard error: ' . $e->getMessage(),
        ]);
    }
}

function editAgency($conn, $input) {
    $agencyId = trim($input['agency_id'] ?? '');
    $name = trim($input['agency_name'] ?? '');
    $ownerId = isset($input['owner_id']) ? (int)$input['owner_id'] : null;
    $logoUrl = array_key_exists('logo_url', $input) ? trim($input['logo_url']) : null;

    if ($agencyId === '') {
        echo json_encode(['status' => 'error', 'message' => 'agency_id is required']);
        return;
    }

    $stmt = $conn->prepare("SELECT id FROM bd_voice_agencies WHERE agency_id = ? LIMIT 1");
    $stmt->bind_param('s', $agencyId);
    $stmt->execute();
    $res = $stmt->get_result();
    $agency = $res->fetch_assoc();
    $stmt->close();
    if (!$agency) {
        echo json_encode(['status' => 'error', 'message' => 'Agency not found']);
        return;
    }

    $updates = [];
    $params = [];
    $types = '';
    if ($name !== '') {
        $updates[] = 'agency_name = ?';
        $params[] = $name;
        $types .= 's';
    }
    if ($ownerId !== null && $ownerId > 0) {
        $updates[] = 'owner_id = ?';
        $params[] = $ownerId;
        $types .= 'i';
    }
    if ($logoUrl !== null) {
        $updates[] = 'logo_url = ?';
        $params[] = $logoUrl;
        $types .= 's';
    }
    if (empty($updates)) {
        echo json_encode(['status' => 'success', 'message' => 'Nothing to update']);
        return;
    }
    $params[] = $agency['id'];
    $types .= 'i';
    $sql = "UPDATE bd_voice_agencies SET " . implode(', ', $updates) . " WHERE id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $stmt->close();

    echo json_encode(['status' => 'success', 'agency_id' => $agencyId]);
}

function deleteAgency($conn, $input) {
    $agencyId = trim($input['agency_id'] ?? '');

    if ($agencyId === '') {
        echo json_encode(['status' => 'error', 'message' => 'agency_id is required']);
        return;
    }

    $stmt = $conn->prepare("SELECT id FROM bd_voice_agencies WHERE agency_id = ? LIMIT 1");
    $stmt->bind_param('s', $agencyId);
    $stmt->execute();
    $res = $stmt->get_result();
    $agency = $res->fetch_assoc();
    $stmt->close();
    if (!$agency) {
        echo json_encode(['status' => 'error', 'message' => 'Agency not found']);
        return;
    }

    $conn->query("DELETE FROM bd_voice_agency_members WHERE agency_id = " . (int)$agency['id']);
    $conn->query("DELETE FROM bd_voice_agency_monthly WHERE agency_id = " . (int)$agency['id']);
    $del = $conn->prepare("DELETE FROM bd_voice_agencies WHERE id = ?");
    $del->bind_param('i', $agency['id']);
    $del->execute();
    $del->close();

    echo json_encode(['status' => 'success', 'message' => 'Agency deleted']);
}

function setStatus($conn, $input, $status) {
    $agencyId = trim($input['agency_id'] ?? '');

    if ($agencyId === '') {
        echo json_encode(['status' => 'error', 'message' => 'agency_id is required']);
        return;
    }

    $stmt = $conn->prepare("UPDATE bd_voice_agencies SET status = ? WHERE agency_id = ?");
    $stmt->bind_param('ss', $status, $agencyId);
    $stmt->execute();
    if ($stmt->affected_rows === 0) {
        $stmt->close();
        echo json_encode(['status' => 'error', 'message' => 'Agency not found']);
        return;
    }
    $stmt->close();
    echo json_encode(['status' => 'success', 'agency_id' => $agencyId, 'status' => $status]);
}

function updateAchieved($conn, $input) {
    $agencyId = trim($input['agency_id'] ?? '');
    $achieved = (float)($input['achieved_target'] ?? 0);
    $revenue = array_key_exists('revenue', $input) ? (float)$input['revenue'] : null;

    if ($agencyId === '') {
        echo json_encode(['status' => 'error', 'message' => 'agency_id is required']);
        return;
    }

    $stmt = $conn->prepare("SELECT id FROM bd_voice_agencies WHERE agency_id = ? LIMIT 1");
    $stmt->bind_param('s', $agencyId);
    $stmt->execute();
    $res = $stmt->get_result();
    $agency = $res->fetch_assoc();
    $stmt->close();
    if (!$agency) {
        echo json_encode(['status' => 'error', 'message' => 'Agency not found']);
        return;
    }

    $yearMonth = getCurrentYearMonth();
    ensureMonthlyRow($conn, $agency['id'], $agencyId, $yearMonth);
    if ($revenue !== null) {
        $up = $conn->prepare("UPDATE bd_voice_agency_monthly SET achieved_target = ?, revenue = ?, updated_at = NOW() WHERE agency_id = ? AND `year_month` = ?");
        $up->bind_param('ddis', $achieved, $revenue, $agency['id'], $yearMonth);
    } else {
        $up = $conn->prepare("UPDATE bd_voice_agency_monthly SET achieved_target = ?, updated_at = NOW() WHERE agency_id = ? AND `year_month` = ?");
        $up->bind_param('dis', $achieved, $agency['id'], $yearMonth);
    }
    $up->execute();
    $up->close();
    echo json_encode(['status' => 'success', 'agency_id' => $agencyId, 'achieved_target' => $achieved]);
}

function exportMonthly($conn) {
    $yearMonth = $_GET['year_month'] ?? getCurrentYearMonth();
    $format = strtolower($_GET['format'] ?? 'csv');

    $stmt = $conn->prepare("
        SELECT a.agency_id, a.agency_name, a.owner_id, a.status,
               m.monthly_target, m.achieved_target, m.revenue,
               (SELECT COUNT(*) FROM bd_voice_agency_members mem WHERE mem.agency_id = a.id) AS total_members
        FROM bd_voice_agencies a
        LEFT JOIN bd_voice_agency_monthly m ON m.agency_id = a.id AND m.`year_month` = ?
        ORDER BY a.agency_id
    ");
    $stmt->bind_param('s', $yearMonth);
    $stmt->execute();
    $res = $stmt->get_result();
    $rows = [];
    while ($row = $res->fetch_assoc()) {
        $rows[] = $row;
    }
    $stmt->close();

    if ($format === 'excel' || $format === 'xlsx') {
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="bd_agency_monthly_' . $yearMonth . '.xlsx"');
        // Simple CSV for Excel compatibility if no PHPExcel
        $out = fopen('php://output', 'w');
        if (count($rows) > 0) {
            fputcsv($out, array_keys($rows[0]));
            foreach ($rows as $r) {
                fputcsv($out, $r);
            }
        }
        fclose($out);
        return;
    }

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="bd_agency_monthly_' . $yearMonth . '.csv"');
    $out = fopen('php://output', 'w');
    if (count($rows) > 0) {
        fputcsv($out, array_keys($rows[0]));
        foreach ($rows as $r) {
            fputcsv($out, $r);
        }
    }
    fclose($out);
}

/** Keep only 1 year of history. Call via cron: GET ...?action=monthly_cleanup */
function monthlyCleanup($conn) {
    $cutoff = date('Y-m', strtotime('-12 months'));
    $stmt = $conn->prepare("DELETE FROM bd_voice_agency_monthly WHERE `year_month` < ?");
    $stmt->bind_param('s', $cutoff);
    $stmt->execute();
    $deleted = $stmt->affected_rows;
    $stmt->close();
    echo json_encode(['status' => 'success', 'message' => 'Cleanup done', 'deleted_rows' => $deleted, 'cutoff_before' => $cutoff]);
}
