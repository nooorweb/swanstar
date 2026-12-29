<?php
header('Content-Type: application/json');
require_once __DIR__ . '/config.php';

$action = $_GET['action'] ?? $_POST['action'] ?? '';

// Fetch all referral/invite records
if ($action === 'fetch_invites') {
    $page = max(1, intval($_POST['page'] ?? $_GET['page'] ?? 1));
    $limit = 25;
    $offset = ($page - 1) * $limit;

    // Optional filters
    $search = trim($_POST['search'] ?? $_GET['search'] ?? '');
    $date_from = trim($_POST['date_from'] ?? $_GET['date_from'] ?? '');
    $date_to = trim($_POST['date_to'] ?? $_GET['date_to'] ?? '');

    $where = "invitee.user_referral_code IS NOT NULL AND invitee.user_referral_code != '' AND inviter.my_referral_code IS NOT NULL AND inviter.my_referral_code != ''";
    $countParams = [];
    $countTypes = "";

    if (!empty($search)) {
        $where .= " AND (inviter.username LIKE ? OR invitee.username LIKE ? OR invitee.user_referral_code LIKE ? OR inviter.my_referral_code LIKE ?)";
        $s = "%$search%";
        $countParams = [$s, $s, $s, $s];
        $countTypes = "ssss";
    }
    if (!empty($date_from)) {
        $where .= " AND DATE(invitee.created_at) >= ?";
        $countParams[] = $date_from;
        $countTypes .= "s";
    }
    if (!empty($date_to)) {
        $where .= " AND DATE(invitee.created_at) <= ?";
        $countParams[] = $date_to;
        $countTypes .= "s";
    }

    // Count total
    $countSql = "
        SELECT COUNT(*) as total
        FROM users invitee
        JOIN users inviter ON inviter.my_referral_code = invitee.user_referral_code
        WHERE $where
    ";
    $countStmt = $conn->prepare($countSql);
    if ($countStmt) {
        if (!empty($countParams)) {
            $countStmt->bind_param($countTypes, ...$countParams);
        }
        $countStmt->execute();
        $total = (int)($countStmt->get_result()->fetch_assoc()['total'] ?? 0);
        $countStmt->close();
    } else {
        $total = 0;
    }

    // Fetch data
    $sql = "
        SELECT
            inviter.id AS inviter_id,
            inviter.username AS inviter_username,
            inviter.name AS inviter_name,
            inviter.my_referral_code AS inviter_code,
            invitee.id AS invitee_id,
            invitee.username AS invitee_username,
            invitee.name AS invitee_name,
            invitee.user_referral_code AS used_referral_code,
            invitee.created_at AS joined_at
        FROM users invitee
        JOIN users inviter ON inviter.my_referral_code = invitee.user_referral_code
        WHERE $where
        ORDER BY invitee.created_at DESC
        LIMIT $limit OFFSET $offset
    ";

    $stmt = $conn->prepare($sql);
    if ($stmt) {
        if (!empty($countParams)) {
            $stmt->bind_param($countTypes, ...$countParams);
        }
        $stmt->execute();
        $result = $stmt->get_result();
        $invites = [];
        while ($row = $result->fetch_assoc()) {
            $row['coins_disbursed'] = 1000; // Fixed reward per invite
            $invites[] = $row;
        }
        $stmt->close();
    } else {
        $invites = [];
    }

    // Summary stats
    $statsSql = "
        SELECT
            COUNT(*) as total_invites,
            COUNT(DISTINCT inviter.id) as total_inviters,
            COALESCE(SUM(1000), 0) as total_coins_disbursed
        FROM users invitee
        JOIN users inviter ON inviter.my_referral_code = invitee.user_referral_code
        WHERE $where
    ";
    $statsStmt = $conn->prepare($statsSql);
    $stats = ['total_invites' => 0, 'total_inviters' => 0, 'total_coins_disbursed' => 0];
    if ($statsStmt) {
        if (!empty($countParams)) {
            $statsStmt->bind_param($countTypes, ...$countParams);
        }
        $statsStmt->execute();
        $statsData = $statsStmt->get_result()->fetch_assoc();
        if ($statsData) {
            $stats['total_invites'] = (int)($statsData['total_invites'] ?? 0);
            $stats['total_inviters'] = (int)($statsData['total_inviters'] ?? 0);
            $stats['total_coins_disbursed'] = (float)($statsData['total_coins_disbursed'] ?? 0);
        }
        $statsStmt->close();
    }

    echo json_encode([
        "status" => "success",
        "data" => $invites,
        "stats" => $stats,
        "pagination" => [
            "page" => $page,
            "limit" => $limit,
            "total" => $total,
            "total_pages" => ceil($total / $limit)
        ]
    ]);
    exit;
}

// Get summary stats only
if ($action === 'fetch_stats') {
    $statsSql = "
        SELECT
            COUNT(*) as total_invites,
            COUNT(DISTINCT inviter.id) as total_inviters,
            COALESCE(SUM(1000), 0) as total_coins_disbursed
        FROM users invitee
        JOIN users inviter ON inviter.my_referral_code = invitee.user_referral_code
        WHERE invitee.user_referral_code IS NOT NULL AND invitee.user_referral_code != ''
    ";
    $result = $conn->query($statsSql);
    $stats = $result->fetch_assoc();

    // Today's stats
    $todaySql = "
        SELECT COUNT(*) as today_invites
        FROM users invitee
        JOIN users inviter ON inviter.my_referral_code = invitee.user_referral_code
        WHERE invitee.user_referral_code IS NOT NULL
          AND invitee.user_referral_code != ''
          AND DATE(invitee.created_at) = CURDATE()
    ";
    $todayResult = $conn->query($todaySql);
    $today = $todayResult->fetch_assoc();
    $stats['today_invites'] = (int)($today['today_invites'] ?? 0);

    echo json_encode([
        "status" => "success",
        "stats" => $stats
    ]);
    exit;
}

echo json_encode(["status" => "error", "message" => "Invalid action"]);
