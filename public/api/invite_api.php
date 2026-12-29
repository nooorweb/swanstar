<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../referral_apply_helper.php';

$raw = file_get_contents('php://input');
$json = json_decode((string) $raw, true);
if (is_array($json)) {
    foreach ($json as $k => $v) {
        if (!isset($_POST[$k]) && !isset($_GET[$k])) {
            $_POST[$k] = $v;
        }
    }
}

$action = strtolower(trim((string) ($_GET['action'] ?? $_POST['action'] ?? '')));

function invite_api_user_id(mysqli $conn): int
{
    $raw = $_GET['user_id'] ?? $_POST['user_id'] ?? $_POST['id'] ?? 0;
    return referral_resolve_user_id($conn, $raw);
}

// Status for mobile app (always available so UI can hide invite feature)
if ($action === 'status' || $action === 'get_status') {
    $enabled = referral_invite_enabled($conn);
    echo json_encode([
        'status' => 'success',
        'enabled' => $enabled,
        'message' => $enabled
            ? 'Invite feature is available.'
            : referral_invite_disabled_message($conn),
    ]);
    exit;
}

// Kill switch — block all invite actions when admin disables Invite Management
if ($action !== '' && !referral_invite_enabled($conn)) {
    echo json_encode([
        'status' => 'error',
        'code' => 'disabled',
        'enabled' => false,
        'message' => referral_invite_disabled_message($conn),
    ]);
    exit;
}

// ============================================
// GENERATE INVITE CODE (or return existing)
// ============================================
if ($action === 'generate_code') {
    $user_id = invite_api_user_id($conn);
    if ($user_id <= 0) {
        echo json_encode(["status" => "error", "message" => "Valid user_id required"]);
        exit;
    }

    $stmt = $conn->prepare("SELECT my_referral_code FROM users WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        echo json_encode(["status" => "error", "message" => "User not found"]);
        exit;
    }

    $user = $result->fetch_assoc();
    $code = $user['my_referral_code'];

    // If no code exists, generate one
    if (empty($code)) {
        do {
            $code = strtoupper(substr(bin2hex(random_bytes(5)), 0, 8));
            $check = $conn->prepare("SELECT 1 FROM users WHERE my_referral_code = ?");
            $check->bind_param("s", $code);
            $check->execute();
            $exists = $check->get_result()->num_rows;
        } while ($exists);

        $update = $conn->prepare("UPDATE users SET my_referral_code = ? WHERE id = ?");
        $update->bind_param("si", $code, $user_id);
        $update->execute();
        $update->close();
    }

    echo json_encode([
        "status" => "success",
        "invite_code" => $code,
        "message" => "Invite code ready"
    ]);
    exit;
}

// ============================================
// VALIDATE / USE INVITE CODE
// ============================================
if ($action === 'use_invite' || $action === 'apply_invite' || $action === 'apply_code' || $action === 'bind_code') {
    $code = trim((string) ($_GET['code'] ?? $_POST['code'] ?? $_POST['invite_code'] ?? $_POST['referral_code'] ?? $_POST['user_referral_code'] ?? ''));
    $user_id = invite_api_user_id($conn);

    if ($code === '') {
        echo json_encode(["status" => "error", "message" => "Invite code required"]);
        exit;
    }

    // Profile apply: user_id + code → bind + pay referrer 50,000 gold
    if ($user_id > 0) {
        $done = referral_apply_code($conn, $user_id, $code);
        if (empty($done['ok'])) {
            echo json_encode(["status" => "error", "message" => $done['message']]);
            exit;
        }
        $inv = $done['inviter'] ?? [];
        echo json_encode([
            "status" => "success",
            "valid" => true,
            "applied" => empty($done['already']),
            "already" => !empty($done['already']),
            "coins_awarded" => (float) ($done['coins'] ?? 0),
            "inviter" => [
                "id" => $inv['id'] ?? null,
                "username" => $inv['username'] ?? null,
                "name" => $inv['name'] ?? null,
            ],
            "message" => $done['message'],
        ]);
        exit;
    }

    $inviter = referral_find_inviter($conn, $code);
    if (!$inviter) {
        echo json_encode(["status" => "error", "message" => "Invalid invite code"]);
        exit;
    }
    echo json_encode([
        "status" => "success",
        "valid" => true,
        "inviter" => [
            "id" => $inviter['id'],
            "username" => $inviter['username'],
            "name" => $inviter['name'],
        ],
        "message" => "Valid invite code",
    ]);
    exit;
}

// ============================================
// GET USER INVITE STATS
// ============================================
if ($action === 'get_user_stats') {
    $user_id = invite_api_user_id($conn);
    if ($user_id <= 0) {
        echo json_encode(["status" => "error", "message" => "Valid user_id required"]);
        exit;
    }

    // Get user's invite code
    $stmt = $conn->prepare("SELECT my_referral_code FROM users WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        echo json_encode(["status" => "error", "message" => "User not found"]);
        exit;
    }

    $user = $result->fetch_assoc();
    $my_code = $user['my_referral_code'];

    // Total invites (users who registered with this code)
    $total_invites = 0;
    if (!empty($my_code)) {
        $stmt = $conn->prepare("SELECT COUNT(*) as total FROM users WHERE UPPER(TRIM(user_referral_code)) = UPPER(TRIM(?))");
        $stmt->bind_param("s", $my_code);
        $stmt->execute();
        $res = $stmt->get_result();
        $total_invites = (int)($res->fetch_assoc()['total'] ?? 0);
    }

    // Today's invites
    $today_invites = 0;
    if (!empty($my_code)) {
        $stmt = $conn->prepare("SELECT COUNT(*) as total FROM users WHERE UPPER(TRIM(user_referral_code)) = UPPER(TRIM(?)) AND DATE(created_at) = CURDATE()");
        $stmt->bind_param("s", $my_code);
        $stmt->execute();
        $res = $stmt->get_result();
        $today_invites = (int)($res->fetch_assoc()['total'] ?? 0);
    }

    // Total coins earned from referrals (1,000 per invite)
    $total_coins_earned = $total_invites * 1000;

    echo json_encode([
        "status" => "success",
        "invite_code" => $my_code,
        "stats" => [
            "today_invites" => $today_invites,
            "total_invites" => $total_invites,
            "total_coins_earned" => $total_coins_earned
        ]
    ]);
    exit;
}

// ============================================
// GET INVITE HISTORY
// ============================================
if ($action === 'get_invite_history') {
    $user_id = invite_api_user_id($conn);
    if ($user_id <= 0) {
        echo json_encode(["status" => "error", "message" => "Valid user_id required"]);
        exit;
    }

    // Get user's invite code
    $stmt = $conn->prepare("SELECT my_referral_code FROM users WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        echo json_encode(["status" => "error", "message" => "User not found"]);
        exit;
    }

    $user = $result->fetch_assoc();
    $my_code = $user['my_referral_code'];

    if (empty($my_code)) {
        echo json_encode([
            "status" => "success",
            "invited_users" => [],
            "total" => 0
        ]);
        exit;
    }

    // Get paginated list of invited users
    $page = max(1, intval($_GET['page'] ?? $_POST['page'] ?? 1));
    $limit = 20;
    $offset = ($page - 1) * $limit;

    // Count total
    $countStmt = $conn->prepare("SELECT COUNT(*) as total FROM users WHERE UPPER(TRIM(user_referral_code)) = UPPER(TRIM(?))");
    $countStmt->bind_param("s", $my_code);
    $countStmt->execute();
    $total = (int)($countStmt->get_result()->fetch_assoc()['total'] ?? 0);
    $countStmt->close();

    // Fetch invited users
    $stmt = $conn->prepare("
        SELECT id, username, name, email, country, created_at
        FROM users
        WHERE UPPER(TRIM(user_referral_code)) = UPPER(TRIM(?))
        ORDER BY created_at DESC
        LIMIT $limit OFFSET $offset
    ");
    $stmt->bind_param("s", $my_code);
    $stmt->execute();
    $result = $stmt->get_result();

    $invited_users = [];
    while ($row = $result->fetch_assoc()) {
        $invited_users[] = $row;
    }

    echo json_encode([
        "status" => "success",
        "invited_users" => $invited_users,
        "pagination" => [
            "page" => $page,
            "limit" => $limit,
            "total" => $total,
            "total_pages" => ceil($total / $limit)
        ]
    ]);
    exit;
}

// Invalid action
echo json_encode(["status" => "error", "message" => "Invalid action. Use: status, generate_code, use_invite, apply_invite, get_user_stats, get_invite_history"]);
