<?php
/**
 * AGENCY REQUESTS API
 * Handles Join and Quit requests for Agencies
 * Endpoint: agency_requests_api.php
 * Method: POST
 */

if (!isset($conn) || !($conn instanceof mysqli)) {
    require_once __DIR__ . '/config.php';
}
require_once __DIR__ . '/api_portal_cors_helper.php';
require_once __DIR__ . '/db_connection_helper.php';
if (function_exists('ensure_db_connection')) {
    $conn = ensure_db_connection();
}
require_once __DIR__ . '/unique_id_history_helpers.php';
require_once __DIR__ . '/agency_approval_helper.php';
header('Content-Type: application/json');

$jsonInput = json_decode((string) file_get_contents('php://input'), true);
if (is_array($jsonInput)) {
    foreach ($jsonInput as $k => $v) {
        if (!isset($_POST[$k])) {
            $_POST[$k] = is_bool($v) || is_array($v) ? $v : (string) $v;
        }
    }
}

function agency_request_param(array $keys, $default = '') {
    foreach ($keys as $k) {
        foreach ([$_POST, $_GET] as $src) {
            if (!isset($src[$k]) || is_array($src[$k])) {
                continue;
            }
            $val = trim((string) $src[$k]);
            if ($val !== '') {
                return $val;
            }
        }
    }
    return $default;
}

function normalizeAgencyRequestAction($action) {
    $a = preg_replace('/([a-z])([A-Z])/', '$1_$2', trim((string) $action));
    $a = strtolower(str_replace(['-', ' ', '/'], '_', (string) $a));
    $a = preg_replace('/_+/', '_', (string) $a);
    $map = [
        'join_request' => 'create_join_request',
        'create_join' => 'create_join_request',
        'createjoinrequest' => 'create_join_request',
        'send_join_request' => 'create_join_request',
        'send_request' => 'create_join_request',
        'join' => 'create_join_request',
        'apply_join' => 'create_join_request',
        'apply' => 'create_join_request',
        'host_request' => 'create_join_request',
        'host_join' => 'create_join_request',
        'request_join' => 'create_join_request',
        'list_join_requests' => 'get_join_requests',
        'getjoinrequests' => 'get_join_requests',
        'join_requests' => 'get_join_requests',
        'pending_joins' => 'get_join_requests',
        'pending_requests' => 'get_join_requests',
        'get_requests' => 'get_join_requests',
        'accept_join' => 'accept_join_request',
        'approve_join_request' => 'accept_join_request',
        'approve' => 'accept_join_request',
        'decline_join' => 'decline_join_request',
        'reject_join_request' => 'decline_join_request',
        'reject' => 'decline_join_request',
        'approve_agency_creation' => 'approve_agency_creation',
        'approve_agency' => 'approve_agency_creation',
        'reject_agency_creation' => 'reject_agency_creation',
        'reject_agency' => 'reject_agency_creation',
        'get_pending_agency' => 'get_pending_agency',
        'pending_agency' => 'get_pending_agency',
    ];
    return $map[$a] ?? $a;
}

$action = normalizeAgencyRequestAction(agency_request_param(['action', 'type', 'cmd']));
$user_id_raw = agency_request_param(['user_id', 'userId', 'host_id', 'host_user_id', 'uid', 'unique_user_id']);
$agency_id_raw = agency_request_param(['agency_id', 'agencyId', 'agency_code', 'agencyCode', 'agency_unique_id', 'agency_unique_code']);
$request_id = intval(agency_request_param(['request_id', 'requestId'], '0')) ?: null;
if ($agency_id_raw === '') {
    $agency_id_raw = agency_request_param(['id']);
}
$user_id = $user_id_raw;
$agency_id = $agency_id_raw;

// ✅ Validate required action
if (empty($action)) {
    echo json_encode(["status" => "error", "message" => "Action parameter is required"]);
    exit;
}

// ✅ Helper Function: Check if user owns the agency
function isAgencyOwner($conn, $agency_id, $user_id) {
    $agency_id = (int) $agency_id;
    $ownerId = resolveAgencyRequestUserId($conn, $user_id);
    if ($agency_id <= 0 || $ownerId <= 0) {
        return false;
    }
    $stmt = $conn->prepare("
        SELECT a.id
        FROM agencies a
        LEFT JOIN users u ON u.id = a.user_id OR CAST(u.unique_user_id AS CHAR) = CAST(a.user_id AS CHAR)
        WHERE a.id = ?
          AND (a.user_id = ? OR u.id = ?)
        LIMIT 1
    ");
    $stmt->bind_param("iii", $agency_id, $ownerId, $ownerId);
    $stmt->execute();
    return $stmt->get_result()->num_rows > 0;
}

/** Agency owner or the staff user who created it (created_by_admin_id). */
function canManageAgencyRequests($conn, $agency_id, $user_id) {
    if (isAgencyOwner($conn, $agency_id, $user_id)) {
        return true;
    }
    $agency_id = (int) $agency_id;
    $staffId = resolveAgencyRequestUserId($conn, $user_id);
    if ($agency_id <= 0 || $staffId <= 0) {
        return false;
    }
    $stmt = $conn->prepare("SELECT id FROM agencies WHERE id = ? AND created_by_admin_id = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("ii", $agency_id, $staffId);
        $stmt->execute();
        $ok = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        if ($ok) {
            return true;
        }
    }
    $stmt = @$conn->prepare("SELECT id FROM bd_agencies WHERE agency_id = ? AND bd_id = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("ii", $agency_id, $staffId);
        $stmt->execute();
        $ok = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        if ($ok) {
            return true;
        }
    }
    $stmt = @$conn->prepare("SELECT ba.id FROM bd_agencies ba INNER JOIN bd b ON b.id = ba.bd_id WHERE ba.agency_id = ? AND b.user_id = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("ii", $agency_id, $staffId);
        $stmt->execute();
        $ok = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        if ($ok) {
            return true;
        }
    }
    return false;
}

function resolveAgencyRequestUserId($conn, $user_id) {
    // App may send users.id OR live unique OR old unique after ID change.
    if (function_exists('unique_id_resolve_user_id')) {
        return unique_id_resolve_user_id($conn, $user_id);
    }
    $raw = trim((string) $user_id);
    if ($raw === '' || $raw === '0') {
        return 0;
    }
    if (ctype_digit($raw)) {
        $nid = (int) $raw;
        $stmt = $conn->prepare("SELECT id FROM users WHERE id = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param("i", $nid);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($row) {
                return (int) $row['id'];
            }
        }
    }
    $stmt = $conn->prepare("SELECT id FROM users WHERE CAST(unique_user_id AS CHAR) = ? LIMIT 1");
    if (!$stmt) {
        return ctype_digit($raw) ? (int) $raw : 0;
    }
    $stmt->bind_param("s", $raw);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ? (int) $row['id'] : 0;
}

function agency_requests_ensure_schema(mysqli $conn): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    $col = @$conn->query("SHOW COLUMNS FROM agency_requests LIKE 'updated_at'");
    if (!$col || $col->num_rows === 0) {
        @$conn->query("ALTER TABLE agency_requests ADD COLUMN updated_at DATETIME NULL");
    }
}

function agency_request_is_panel_admin(): bool
{
    global $conn, $API_TOKEN;
    if (session_status() === PHP_SESSION_NONE) {
        @session_start();
    }
    if ((int) ($_SESSION['user_id'] ?? 0) > 0) {
        return true;
    }
    $helper = __DIR__ . '/admin/src/admin_session_helper.php';
    if (is_file($helper)) {
        require_once $helper;
        if (isset($conn) && $conn instanceof mysqli && function_exists('admin_try_remember_login')) {
            admin_try_remember_login($conn);
        }
    }
    if ((int) ($_SESSION['user_id'] ?? 0) > 0) {
        return true;
    }
    $headers = function_exists('getallheaders') ? getallheaders() : [];
    $auth = (string) ($headers['Authorization'] ?? $headers['authorization'] ?? $_SERVER['HTTP_AUTHORIZATION'] ?? '');
    $token = (string) ($API_TOKEN ?? '');
    return $token !== '' && ($auth === ('Bearer ' . $token) || $auth === ('Bearer' . $token));
}

function agency_request_mark_status(mysqli $conn, int $requestId, string $status): bool
{
    $stmt = $conn->prepare("UPDATE agency_requests SET status = ?, updated_at = NOW() WHERE id = ?");
    if (!$stmt) {
        $stmt = $conn->prepare("UPDATE agency_requests SET status = ? WHERE id = ?");
        if (!$stmt) {
            return false;
        }
    }
    $stmt->bind_param("si", $status, $requestId);
    $ok = $stmt->execute();
    $stmt->close();
    return $ok;
}

function agency_request_accept_join(mysqli $conn, array $request): array
{
    $agencyId = (int) ($request['agency_id'] ?? 0);
    $memberId = resolveAgencyRequestUserId($conn, $request['user_id'] ?? 0);
    if ($memberId <= 0) {
        $memberId = (int) ($request['user_id'] ?? 0);
    }
    if ($agencyId <= 0 || $memberId <= 0) {
        return ['ok' => false, 'message' => 'Invalid request'];
    }

    $already = $conn->prepare("SELECT id FROM agency_members WHERE user_id = ? LIMIT 1");
    $already->bind_param("i", $memberId);
    $already->execute();
    if ($already->get_result()->num_rows > 0) {
        agency_request_mark_status($conn, (int) $request['id'], 'accepted');
        return ['ok' => true, 'message' => 'User is already in an agency'];
    }

    $add = $conn->prepare("INSERT INTO agency_members (agency_id, user_id, joined_at) VALUES (?, ?, NOW())");
    $add->bind_param("ii", $agencyId, $memberId);
    if (!$add->execute()) {
        return ['ok' => false, 'message' => 'Failed to add member'];
    }
    if (!function_exists('user_tag_assign') && is_file(__DIR__ . '/user_tag_helper.php')) {
        require_once __DIR__ . '/user_tag_helper.php';
    }
    if (function_exists('user_tag_assign')) {
        user_tag_assign($conn, $memberId, 'Host');
    }

    $rid = (int) $request['id'];
    agency_request_mark_status($conn, $rid, 'accepted');
    $cancel = $conn->prepare("UPDATE agency_requests SET status = 'rejected', updated_at = NOW() WHERE user_id = ? AND type = 'join' AND status = 'pending' AND id != ?");
    if ($cancel) {
        $cancel->bind_param("ii", $memberId, $rid);
        $cancel->execute();
        $cancel->close();
    }

    try {
        require_once __DIR__ . '/admin_notification_helper.php';
        $agencyName = 'Agency';
        $agStmt = $conn->prepare("SELECT agency_name FROM agencies WHERE id = ? LIMIT 1");
        if ($agStmt) {
            $agStmt->bind_param("i", $agencyId);
            $agStmt->execute();
            if ($agRow = $agStmt->get_result()->fetch_assoc()) {
                $agencyName = (string)($agRow['agency_name'] ?? 'Agency');
            }
            $agStmt->close();
        }
        if (function_exists('admin_notify_host_join_accepted')) {
            admin_notify_host_join_accepted($conn, $memberId, $agencyId, $agencyName);
        }
    } catch (Throwable $notifErr) {
        error_log('agency_request_accept_join notification error: ' . $notifErr->getMessage());
    }

    return ['ok' => true, 'message' => 'Host accepted into agency'];
}

function agency_request_accept_quit(mysqli $conn, array $request): array
{
    $agencyId = (int) ($request['agency_id'] ?? 0);
    $memberId = resolveAgencyRequestUserId($conn, $request['user_id'] ?? 0);
    if ($memberId <= 0) {
        $memberId = (int) ($request['user_id'] ?? 0);
    }
    $del = $conn->prepare("DELETE FROM agency_members WHERE agency_id = ? AND user_id = ?");
    $del->bind_param("ii", $agencyId, $memberId);
    $del->execute();
    agency_request_mark_status($conn, (int) $request['id'], 'accepted');
    return ['ok' => true, 'message' => 'Host removed from agency'];
}

function resolveAgencyTableId($conn, $agency_id) {
    $raw = trim((string) $agency_id);
    if ($raw === '' || $raw === '0') {
        return 0;
    }

    if (ctype_digit($raw)) {
        $nid = (int) $raw;
        $stmt = $conn->prepare("SELECT id FROM agencies WHERE id = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param("i", $nid);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($row) {
                return (int) $row['id'];
            }
        }
    }

    foreach ([$raw, str_pad(ltrim($raw, '0') === '' ? '0' : ltrim($raw, '0'), 8, '0', STR_PAD_LEFT)] as $code) {
        $stmt = $conn->prepare("SELECT id FROM agencies WHERE agency_code = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param("s", $code);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($row) {
                return (int) $row['id'];
            }
        }
    }

    $owner = resolveAgencyRequestUserId($conn, $raw);
    if ($owner <= 0) {
        return 0;
    }
    $stmt = $conn->prepare("SELECT id FROM agencies WHERE user_id = ? LIMIT 1");
    if (!$stmt) {
        return 0;
    }
    $stmt->bind_param("i", $owner);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ? (int) $row['id'] : 0;
}

agency_requests_ensure_schema($conn);

try {
    switch ($action) {

        // ==========================================
        // 🚀 JOIN REQUEST LOGIC
        // ==========================================

        case 'create_join_request':
        case 'join_request':
            if (empty($user_id) || empty($agency_id)) {
                echo json_encode(["status" => "error", "message" => "user_id and agency_id required"]);
                exit;
            }

            $request_user_id = resolveAgencyRequestUserId($conn, $user_id);
            if ($request_user_id <= 0) {
                echo json_encode(["status" => "error", "message" => "User not found"]);
                exit;
            }

            $resolved_agency_id = resolveAgencyTableId($conn, $agency_id);
            if ($resolved_agency_id <= 0) {
                echo json_encode(["status" => "error", "message" => "Agency not found"]);
                exit;
            }
            $agency_id = $resolved_agency_id;
            error_log("agency_requests create_join user_in={$user_id_raw} resolved_user={$request_user_id} agency_in={$agency_id_raw} resolved_agency={$agency_id}");

            $check_member = $conn->prepare("SELECT id FROM agency_members WHERE user_id = ? LIMIT 1");
            $check_member->bind_param("i", $request_user_id);
            $check_member->execute();
            if ($check_member->get_result()->num_rows > 0) {
                echo json_encode(["status" => "error", "message" => "You are already in an agency"]);
                exit;
            }

            $check_req = $conn->prepare("SELECT id, agency_id FROM agency_requests WHERE user_id = ? AND type = 'join' AND status = 'pending' ORDER BY id DESC LIMIT 1");
            $check_req->bind_param("i", $request_user_id);
            $check_req->execute();
            $existing = $check_req->get_result()->fetch_assoc();
            $check_req->close();

            if ($existing) {
                $existingId = (int) $existing['id'];
                if ((int) $existing['agency_id'] !== (int) $agency_id) {
                    $move = $conn->prepare("UPDATE agency_requests SET agency_id = ?, updated_at = NOW(), created_at = NOW() WHERE id = ?");
                    if (!$move) {
                        $move = $conn->prepare("UPDATE agency_requests SET agency_id = ? WHERE id = ?");
                    }
                    $move->bind_param("ii", $agency_id, $existingId);
                    $move->execute();
                    $move->close();
                }
                echo json_encode([
                    "status" => "success",
                    "message" => "Join request sent successfully",
                    "data" => [
                        "request_id" => $existingId,
                        "id" => $existingId,
                        "agency_id" => (int) $agency_id,
                        "user_id" => $request_user_id,
                        "type" => "join",
                        "status" => "pending",
                    ],
                ]);
                break;
            }

            $stmt = $conn->prepare("INSERT INTO agency_requests (agency_id, user_id, type, status, created_at) VALUES (?, ?, 'join', 'pending', NOW())");
            $stmt->bind_param("ii", $agency_id, $request_user_id);

            if ($stmt->execute()) {
                $newId = (int) $conn->insert_id;
                echo json_encode([
                    "status" => "success",
                    "message" => "Join request sent successfully",
                    "data" => [
                        "request_id" => $newId,
                        "id" => $newId,
                        "agency_id" => (int) $agency_id,
                        "user_id" => $request_user_id,
                        "type" => "join",
                        "status" => "pending",
                    ],
                ]);
            } else {
                echo json_encode(["status" => "error", "message" => "Failed to send request"]);
            }
            break;

        case 'get_join_requests':
        case 'list_join_requests':
            // Owner or staff creator can list pending join requests.
            if (empty($agency_id) || empty($user_id)) {
                echo json_encode(["status" => "error", "message" => "agency_id and user_id required"]);
                exit;
            }

            $agency_id = resolveAgencyTableId($conn, $agency_id);
            if ($agency_id <= 0) {
                echo json_encode(["status" => "error", "message" => "Agency not found"]);
                exit;
            }

            $owner_user_id = resolveAgencyRequestUserId($conn, $user_id) ?: 0;
            $isManager = $owner_user_id > 0 && canManageAgencyRequests($conn, $agency_id, $owner_user_id);

            $stmt = $conn->prepare("
                SELECT
                    r.id as request_id,
                    r.id as id,
                    r.agency_id,
                    r.type,
                    r.status,
                    r.created_at,
                    r.user_id as request_user_id,
                    r.user_id as host_id,
                    COALESCE(u.id, uu.id) as user_id,
                    COALESCE(u.unique_user_id, uu.unique_user_id) as unique_user_id,
                    COALESCE(u.username, uu.username, CONCAT('User ', r.user_id)) as username,
                    COALESCE(u.email, uu.email, '') as email,
                    COALESCE(u.country, uu.country, '') as country,
                    COALESCE(u.profile_url, uu.profile_url, '') as profile_url
                FROM agency_requests r
                LEFT JOIN users u ON r.user_id = u.id
                LEFT JOIN users uu ON CAST(uu.unique_user_id AS CHAR) = CAST(r.user_id AS CHAR)
                WHERE r.agency_id = ? AND r.type = 'join' AND r.status = 'pending'
                  AND (? = 1 OR r.user_id = ?)
                ORDER BY r.created_at DESC
            ");
            $ownerFlag = $isManager ? 1 : 0;
            $selfId = $owner_user_id > 0 ? $owner_user_id : (int) $user_id;
            $stmt->bind_param("iii", $agency_id, $ownerFlag, $selfId);
            $stmt->execute();
            $result = $stmt->get_result();
            
            $requests = [];
            while ($row = $result->fetch_assoc()) {
                $requests[] = $row;
            }

            echo json_encode(["status" => "success", "data" => $requests]);
            break;

        case 'accept_join_request':
            if (empty($request_id) || empty($user_id)) { // user_id here is the admin accepting it
                echo json_encode(["status" => "error", "message" => "request_id and user_id required"]);
                exit;
            }

            // Get request details to verify ownership
            $req_stmt = $conn->prepare("SELECT * FROM agency_requests WHERE id = ? AND status = 'pending'");
            $req_stmt->bind_param("i", $request_id);
            $req_stmt->execute();
            $req_result = $req_stmt->get_result();

            if ($req_result->num_rows == 0) {
                echo json_encode(["status" => "error", "message" => "Request not found or already processed"]);
                exit;
            }
            $request = $req_result->fetch_assoc();

            // Owner or the staff creator of the agency
            if (!canManageAgencyRequests($conn, $request['agency_id'], $user_id)) {
                echo json_encode(["status" => "error", "message" => "Permission denied"]);
                exit;
            }

            $conn->begin_transaction();
            try {
                $done = agency_request_accept_join($conn, $request);
                if (!$done['ok']) {
                    throw new Exception($done['message']);
                }
                $conn->commit();
                echo json_encode(["status" => "success", "message" => $done['message']]);
            } catch (Exception $e) {
                $conn->rollback();
                echo json_encode(["status" => "error", "message" => "Database error: " . $e->getMessage()]);
            }
            break;

        case 'decline_join_request':
            if (empty($request_id) || empty($user_id)) {
                echo json_encode(["status" => "error", "message" => "request_id and user_id required"]);
                exit;
            }

            // Get request details
            $req_stmt = $conn->prepare("SELECT agency_id FROM agency_requests WHERE id = ?");
            $req_stmt->bind_param("i", $request_id);
            $req_stmt->execute();
            $req_data = $req_stmt->get_result()->fetch_assoc();

            if (!$req_data || !canManageAgencyRequests($conn, $req_data['agency_id'], $user_id)) {
                echo json_encode(["status" => "error", "message" => "Permission denied or request not found"]);
                exit;
            }

            $stmt = $conn->prepare("UPDATE agency_requests SET status = 'rejected', updated_at = NOW() WHERE id = ?");
            $stmt->bind_param("i", $request_id);
            if ($stmt->execute()) {
                echo json_encode(["status" => "success", "message" => "Request declined"]);
            } else {
                echo json_encode(["status" => "error", "message" => "Failed to decline"]);
            }
            break;

        // ==========================================
        // 🚪 QUIT REQUEST LOGIC
        // ==========================================

        case 'create_quit_request':
            if (empty($user_id) || empty($agency_id)) {
                echo json_encode(["status" => "error", "message" => "user_id and agency_id required"]);
                exit;
            }

            $request_user_id = resolveAgencyRequestUserId($conn, $user_id);
            if ($request_user_id <= 0) {
                echo json_encode(["status" => "error", "message" => "User not found"]);
                exit;
            }

            $agency_id = resolveAgencyTableId($conn, $agency_id);
            if ($agency_id <= 0) {
                echo json_encode(["status" => "error", "message" => "Agency not found"]);
                exit;
            }

            // Verify user is actually a member
            $check_mem = $conn->prepare("SELECT id FROM agency_members WHERE agency_id = ? AND user_id = ?");
            $check_mem->bind_param("ii", $agency_id, $request_user_id);
            $check_mem->execute();
            if ($check_mem->get_result()->num_rows == 0) {
                echo json_encode(["status" => "error", "message" => "You are not a member of this agency"]);
                exit;
            }

            // Check if pending quit request exists
            $check_req = $conn->prepare("SELECT id FROM agency_requests WHERE user_id = ? AND type = 'quit' AND status = 'pending'");
            $check_req->bind_param("i", $request_user_id);
            $check_req->execute();
            if ($check_req->get_result()->num_rows > 0) {
                echo json_encode(["status" => "error", "message" => "Quit request already pending"]);
                exit;
            }

            $stmt = $conn->prepare("INSERT INTO agency_requests (agency_id, user_id, type, status, created_at) VALUES (?, ?, 'quit', 'pending', NOW())");
            $stmt->bind_param("ii", $agency_id, $request_user_id);
            if ($stmt->execute()) {
                echo json_encode(["status" => "success", "message" => "Quit request sent"]);
            } else {
                echo json_encode(["status" => "error", "message" => "Failed to send request"]);
            }
            break;

        case 'get_quit_requests':
            if (empty($agency_id) || empty($user_id)) {
                echo json_encode(["status" => "error", "message" => "agency_id and user_id required"]);
                exit;
            }

            $agency_id = resolveAgencyTableId($conn, $agency_id);
            if ($agency_id <= 0) {
                echo json_encode(["status" => "error", "message" => "Agency not found"]);
                exit;
            }

            $owner_user_id = resolveAgencyRequestUserId($conn, $user_id) ?: 0;
            $isManager = $owner_user_id > 0 && canManageAgencyRequests($conn, $agency_id, $owner_user_id);

            $stmt = $conn->prepare("
                SELECT
                    r.id as request_id,
                    r.id as id,
                    r.agency_id,
                    r.type,
                    r.status,
                    r.created_at,
                    r.user_id as request_user_id,
                    r.user_id as host_id,
                    COALESCE(u.id, uu.id) as user_id,
                    COALESCE(u.unique_user_id, uu.unique_user_id) as unique_user_id,
                    COALESCE(u.username, uu.username, CONCAT('User ', r.user_id)) as username,
                    COALESCE(u.profile_url, uu.profile_url, '') as profile_url
                FROM agency_requests r
                LEFT JOIN users u ON r.user_id = u.id
                LEFT JOIN users uu ON CAST(uu.unique_user_id AS CHAR) = CAST(r.user_id AS CHAR)
                WHERE r.agency_id = ? AND r.type = 'quit' AND r.status = 'pending'
                  AND (? = 1 OR r.user_id = ?)
            ");
            $ownerFlag = $isManager ? 1 : 0;
            $selfId = $owner_user_id > 0 ? $owner_user_id : (int) $user_id;
            $stmt->bind_param("iii", $agency_id, $ownerFlag, $selfId);
            $stmt->execute();
            $result = $stmt->get_result();

            $requests = [];
            while ($row = $result->fetch_assoc()) {
                $requests[] = $row;
            }
            echo json_encode(["status" => "success", "data" => $requests]);
            break;

        case 'accept_quit_request':
            if (empty($request_id) || empty($user_id)) {
                echo json_encode(["status" => "error", "message" => "request_id and user_id required"]);
                exit;
            }

            $req_stmt = $conn->prepare("SELECT * FROM agency_requests WHERE id = ? AND type = 'quit' AND status = 'pending'");
            $req_stmt->bind_param("i", $request_id);
            $req_stmt->execute();
            $req_result = $req_stmt->get_result();

            if ($req_result->num_rows == 0) {
                echo json_encode(["status" => "error", "message" => "Request not found"]);
                exit;
            }
            $request = $req_result->fetch_assoc();

            if (!canManageAgencyRequests($conn, $request['agency_id'], $user_id)) {
                echo json_encode(["status" => "error", "message" => "Permission denied"]);
                exit;
            }

            $conn->begin_transaction();
            try {
                $done = agency_request_accept_quit($conn, $request);
                $conn->commit();
                echo json_encode(["status" => "success", "message" => $done['message']]);
            } catch (Exception $e) {
                $conn->rollback();
                echo json_encode(["status" => "error", "message" => "Error: " . $e->getMessage()]);
            }
            break;

        case 'decline_quit_request':
            if (empty($request_id) || empty($user_id)) {
                echo json_encode(["status" => "error", "message" => "request_id and user_id required"]);
                exit;
            }

            $req_stmt = $conn->prepare("SELECT agency_id FROM agency_requests WHERE id = ?");
            $req_stmt->bind_param("i", $request_id);
            $req_stmt->execute();
            $req_data = $req_stmt->get_result()->fetch_assoc();

            if (!$req_data || !canManageAgencyRequests($conn, $req_data['agency_id'], $user_id)) {
                echo json_encode(["status" => "error", "message" => "Permission denied"]);
                exit;
            }

            $stmt = $conn->prepare("UPDATE agency_requests SET status = 'rejected', updated_at = NOW() WHERE id = ?");
            $stmt->bind_param("i", $request_id);
            if ($stmt->execute()) {
                echo json_encode(["status" => "success", "message" => "Quit request declined (User stays in agency)"]);
            } else {
                echo json_encode(["status" => "error", "message" => "Failed to decline"]);
            }
            break;

        case 'admin_list':
            if (!agency_request_is_panel_admin()) {
                echo json_encode(["status" => "error", "message" => "Admin login required"]);
                exit;
            }
            $type = strtolower(trim((string) ($_POST['type'] ?? $_GET['type'] ?? 'all')));
            $status = strtolower(trim((string) ($_POST['status'] ?? $_GET['status'] ?? 'pending')));
            if (!in_array($status, ['pending', 'accepted', 'rejected', 'all'], true)) {
                $status = 'pending';
            }

            $where = '1=1';
            $types = '';
            $params = [];
            if ($type === 'join' || $type === 'quit') {
                $where .= ' AND r.type = ?';
                $types .= 's';
                $params[] = $type;
            }
            if ($status !== 'all') {
                $where .= ' AND r.status = ?';
                $types .= 's';
                $params[] = $status;
            }

            $sql = "
                SELECT
                    r.id AS request_id,
                    r.type,
                    r.status,
                    r.created_at,
                    r.updated_at,
                    r.agency_id,
                    r.user_id AS request_user_id,
                    a.agency_name,
                    a.agency_code,
                    a.user_id AS owner_ref,
                    COALESCE(hu.id, hu2.id) AS host_id,
                    COALESCE(hu.username, hu2.username, CONCAT('User ', r.user_id)) AS host_username,
                    COALESCE(hu.name, hu2.name, '') AS host_name,
                    COALESCE(hu.unique_user_id, hu2.unique_user_id, '') AS host_unique_id,
                    COALESCE(hu.country, hu2.country, '') AS host_country,
                    COALESCE(ou.id, ou2.id) AS owner_id,
                    COALESCE(ou.username, ou2.username, '') AS owner_username,
                    COALESCE(ou.name, ou2.name, '') AS owner_name,
                    COALESCE(ou.unique_user_id, ou2.unique_user_id, '') AS owner_unique_id
                FROM agency_requests r
                LEFT JOIN agencies a ON a.id = r.agency_id
                LEFT JOIN users hu ON hu.id = r.user_id
                LEFT JOIN users hu2 ON CAST(hu2.unique_user_id AS CHAR) = CAST(r.user_id AS CHAR)
                LEFT JOIN users ou ON ou.id = a.user_id
                LEFT JOIN users ou2 ON CAST(ou2.unique_user_id AS CHAR) = CAST(a.user_id AS CHAR)
                WHERE $where
                ORDER BY r.created_at DESC
                LIMIT 300
            ";
            $stmt = $conn->prepare($sql);
            if (!$stmt && function_exists('ensure_db_connection')) {
                $conn = ensure_db_connection();
                $stmt = $conn->prepare($sql);
            }
            if (!$stmt) {
                echo json_encode(["status" => "error", "message" => "Database error: " . $conn->error]);
                break;
            }
            if ($types !== '') {
                $stmt->bind_param($types, ...$params);
            }
            $stmt->execute();
            $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
            echo json_encode(["status" => "success", "data" => $rows, "count" => count($rows)]);
            break;

        case 'admin_accept':
        case 'admin_reject':
            if (!agency_request_is_panel_admin()) {
                echo json_encode(["status" => "error", "message" => "Admin login required"]);
                exit;
            }
            if (empty($request_id)) {
                echo json_encode(["status" => "error", "message" => "request_id required"]);
                exit;
            }
            $req_stmt = $conn->prepare("SELECT * FROM agency_requests WHERE id = ? AND status = 'pending'");
            $req_stmt->bind_param("i", $request_id);
            $req_stmt->execute();
            $request = $req_stmt->get_result()->fetch_assoc();
            $req_stmt->close();
            if (!$request) {
                echo json_encode(["status" => "error", "message" => "Request not found or already processed"]);
                exit;
            }

            if ($action === 'admin_reject') {
                agency_request_mark_status($conn, (int) $request_id, 'rejected');
                if (($request['type'] ?? '') === 'join') {
                    try {
                        require_once __DIR__ . '/admin_notification_helper.php';
                        $agencyName = 'Agency';
                        $agencyId = (int)($request['agency_id'] ?? 0);
                        $memberId = resolveAgencyRequestUserId($conn, $request['user_id'] ?? 0) ?: (int)($request['user_id'] ?? 0);
                        $agStmt = $conn->prepare("SELECT agency_name FROM agencies WHERE id = ? LIMIT 1");
                        if ($agStmt) {
                            $agStmt->bind_param("i", $agencyId);
                            $agStmt->execute();
                            if ($agRow = $agStmt->get_result()->fetch_assoc()) {
                                $agencyName = (string)($agRow['agency_name'] ?? 'Agency');
                            }
                            $agStmt->close();
                        }
                        if (function_exists('admin_notify_host_join_rejected') && $memberId > 0) {
                            admin_notify_host_join_rejected($conn, $memberId, $agencyName);
                        }
                    } catch (Throwable $notifErr) {
                        error_log('agency_requests_api admin_reject notification error: ' . $notifErr->getMessage());
                    }
                }
                echo json_encode(["status" => "success", "message" => "Request rejected"]);
                break;
            }

            $conn->begin_transaction();
            try {
                $done = (($request['type'] ?? '') === 'quit')
                    ? agency_request_accept_quit($conn, $request)
                    : agency_request_accept_join($conn, $request);
                if (!$done['ok']) {
                    throw new Exception($done['message']);
                }
                $conn->commit();
                echo json_encode(["status" => "success", "message" => $done['message']]);
            } catch (Exception $e) {
                $conn->rollback();
                echo json_encode(["status" => "error", "message" => $e->getMessage()]);
            }
            break;

        case 'get_pending_agency':
        case 'approve_agency_creation':
        case 'reject_agency_creation':
            echo json_encode([
                "status" => "error",
                "message" => "Use POST /agency_approval_api.php with action get_pending, approve, or reject",
            ], JSON_UNESCAPED_UNICODE);
            break;

        default:
            echo json_encode(["status" => "error", "message" => "Invalid action"]);
            break;
    }

} catch (Exception $e) {
    echo json_encode(["status" => "error", "message" => "Server error: " . $e->getMessage()]);
}
