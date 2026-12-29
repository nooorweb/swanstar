<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';
require_once __DIR__ . '/../../../../family_helper.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header('Location: ../../../login/');
    exit();
}

if (!check_access('family_management')) {
    head();
    echo '<div class="alert alert-danger">You do not have permission to access Family Management.</div>';
    foot();
    exit();
}

family_ensure_schema($conn);

$adminUserId = (int) ($_SESSION['user_id'] ?? 0);
$message = '';
$messageType = 'success';

if (isset($_GET['action']) && $_GET['action'] === 'get_members') {
    header('Content-Type: application/json; charset=UTF-8');
    $familyCode = trim((string) ($_GET['family_id'] ?? ''));

    if ($familyCode === '') {
        echo json_encode(['status' => 'error', 'message' => 'Family ID is required.']);
        exit();
    }

    $familyStmt = $conn->prepare("
        SELECT 
            f.*,
            u.username AS leader_username,
            u.name AS leader_name,
            u.profile_url AS leader_profile_url,
            COALESCE(s.total_sending, 0.00) AS total_sending,
            COALESCE(s.monthly_sending, 0.00) AS monthly_sending
        FROM families f
        LEFT JOIN users u ON u.id = f.leader_id
        LEFT JOIN family_sending_stats s ON s.family_id = f.family_id
        WHERE f.family_id = ?
        LIMIT 1
    ");
    $familyStmt->bind_param('s', $familyCode);
    $familyStmt->execute();
    $familyResult = $familyStmt->get_result();
    $familyRow = $familyResult->fetch_assoc();
    $familyStmt->close();

    if (!$familyRow) {
        echo json_encode(['status' => 'error', 'message' => 'Family not found.']);
        exit();
    }

    $membersStmt = $conn->prepare("
        SELECT 
            fm.id AS membership_id,
            fm.family_id,
            fm.role,
            fm.joined_at,
            u.id AS user_id,
            u.username,
            u.name,
            u.profile_url,
            u.country,
            u.phone,
            u.wealth_level,
            u.svip_level,
            u.is_banned,
            u.created_at AS user_created_at,
            COALESCE((
                SELECT SUM(coins_amount) 
                FROM family_gift_transactions 
                WHERE family_id = fm.family_id AND sender_id = fm.user_id
            ), 0.00) AS sending_coins
        FROM family_members fm
        LEFT JOIN users u ON u.id = fm.user_id
        WHERE fm.family_id = ?
        ORDER BY CASE fm.role WHEN 'leader' THEN 0 ELSE 1 END, sending_coins DESC, fm.joined_at ASC
    ");
    $membersStmt->bind_param('s', $familyCode);
    $membersStmt->execute();
    $membersResult = $membersStmt->get_result();
    $members = [];
    while ($m = $membersResult->fetch_assoc()) {
        $members[] = [
            'membership_id' => (int) $m['membership_id'],
            'user_id' => (int) $m['user_id'],
            'username' => (string) ($m['username'] ?? ''),
            'name' => (string) ($m['name'] ?? ''),
            'profile_url' => (string) ($m['profile_url'] ?? ''),
            'country' => (string) ($m['country'] ?? ''),
            'phone' => (string) ($m['phone'] ?? ''),
            'wealth_level' => (int) ($m['wealth_level'] ?? 0),
            'svip_level' => (int) ($m['svip_level'] ?? 0),
            'is_banned' => (int) ($m['is_banned'] ?? 0),
            'role' => (string) ($m['role'] ?? 'member'),
            'sending_coins' => (float) ($m['sending_coins'] ?? 0.0),
            'joined_at' => !empty($m['joined_at']) ? date('Y-m-d H:i:s', strtotime($m['joined_at'])) : null,
            'user_created_at' => !empty($m['user_created_at']) ? date('Y-m-d H:i:s', strtotime($m['user_created_at'])) : null,
        ];
    }
    $membersStmt->close();

    echo json_encode([
        'status' => 'success',
        'family' => [
            'family_id' => $familyRow['family_id'],
            'name' => $familyRow['name'],
            'logo' => $familyRow['logo'],
            'approval_status' => $familyRow['approval_status'],
            'total_sending' => (float) $familyRow['total_sending'],
            'level' => (int) ($familyRow['level'] ?? 0),
            'leader_id' => (int) $familyRow['leader_id'],
            'leader_name' => (string) ($familyRow['leader_name'] !== '' ? $familyRow['leader_name'] : $familyRow['leader_username']),
            'leader_username' => (string) $familyRow['leader_username'],
            'leader_profile_url' => (string) $familyRow['leader_profile_url'],
            'member_count' => count($members),
        ],
        'members' => $members,
    ]);
    exit();
}

function family_management_reset_user_flags(mysqli $conn, string $familyId): void
{
    $memberStmt = $conn->prepare("SELECT user_id FROM family_members WHERE family_id = ?");
    $memberStmt->bind_param('s', $familyId);
    $memberStmt->execute();
    $result = $memberStmt->get_result();
    $userIds = [];
    while ($row = $result->fetch_assoc()) {
        $userIds[] = (int) ($row['user_id'] ?? 0);
    }
    $memberStmt->close();

    if (!empty($userIds)) {
        $placeholders = implode(',', array_fill(0, count($userIds), '?'));
        $types = str_repeat('i', count($userIds));
        $update = $conn->prepare("UPDATE users SET is_family = 0 WHERE id IN ({$placeholders})");
        $update->bind_param($types, ...$userIds);
        $update->execute();
        $update->close();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim((string) ($_POST['action'] ?? ''));
    $familyCode = trim((string) ($_POST['family_id'] ?? ''));

    if ($action === 'remove_member') {
        $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') || isset($_POST['ajax']);
        $targetUserId = (int) ($_POST['target_user_id'] ?? 0);
        try {
            if ($familyCode === '' || $targetUserId <= 0) {
                throw new Exception('Family ID and User ID are required.');
            }

            $leaderCheck = $conn->prepare("SELECT leader_id FROM families WHERE family_id = ? LIMIT 1");
            $leaderCheck->bind_param('s', $familyCode);
            $leaderCheck->execute();
            $leaderRes = $leaderCheck->get_result()->fetch_assoc();
            $leaderCheck->close();

            if (!$leaderRes) {
                throw new Exception('Family not found.');
            }
            if ((int) ($leaderRes['leader_id'] ?? 0) === $targetUserId) {
                throw new Exception('Cannot remove the family leader. Transfer leadership or delete the family instead.');
            }

            $conn->begin_transaction();

            $delStmt = $conn->prepare("DELETE FROM family_members WHERE family_id = ? AND user_id = ?");
            $delStmt->bind_param('si', $familyCode, $targetUserId);
            $delStmt->execute();
            $affected = $delStmt->affected_rows;
            $delStmt->close();

            if ($affected === 0) {
                throw new Exception('User is not a member of this family.');
            }

            // Remove member gift transactions for this family
            $delTx = $conn->prepare("DELETE FROM family_gift_transactions WHERE family_id = ? AND sender_id = ?");
            $delTx->bind_param('si', $familyCode, $targetUserId);
            $delTx->execute();
            $delTx->close();

            // Recalculate family sending stats & sync level
            $newStats = family_recalculate_stats($conn, $familyCode);

            $otherStmt = $conn->prepare("SELECT COUNT(*) AS total FROM family_members WHERE user_id = ?");
            $otherStmt->bind_param('i', $targetUserId);
            $otherStmt->execute();
            $otherCount = (int) ($otherStmt->get_result()->fetch_assoc()['total'] ?? 0);
            $otherStmt->close();

            if ($otherCount === 0) {
                $userUpdate = $conn->prepare("UPDATE users SET is_family = 0 WHERE id = ?");
                $userUpdate->bind_param('i', $targetUserId);
                $userUpdate->execute();
                $userUpdate->close();
            }

            $conn->commit();

            if ($isAjax) {
                header('Content-Type: application/json; charset=UTF-8');
                echo json_encode([
                    'status' => 'success',
                    'message' => 'Member removed successfully and family total sending updated.',
                    'user_id' => $targetUserId,
                    'family_id' => $familyCode,
                    'updated_total_sending' => (float) ($newStats['total_sending'] ?? 0),
                    'updated_monthly_sending' => (float) ($newStats['monthly_sending'] ?? 0),
                    'updated_level' => $newStats['current_level'] ?? null,
                ]);
                exit();
            }
            $message = 'Member removed successfully from family.';
        } catch (Exception $e) {
            @$conn->rollback();
            if ($isAjax) {
                header('Content-Type: application/json; charset=UTF-8');
                echo json_encode([
                    'status' => 'error',
                    'message' => $e->getMessage(),
                ]);
                exit();
            }
            $message = $e->getMessage();
            $messageType = 'danger';
        }
    } elseif ($action === 'add_member') {
        $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') || isset($_POST['ajax']);
        $targetUserId = (int) ($_POST['target_user_id'] ?? 0);
        try {
            if ($familyCode === '' || $targetUserId <= 0) {
                throw new Exception('Family ID and a valid User ID are required.');
            }

            $fCheck = $conn->prepare("SELECT family_id, approval_status FROM families WHERE family_id = ? LIMIT 1");
            $fCheck->bind_param('s', $familyCode);
            $fCheck->execute();
            $fRow = $fCheck->get_result()->fetch_assoc();
            $fCheck->close();
            if (!$fRow) {
                throw new Exception('Family not found.');
            }

            $uCheck = $conn->prepare("SELECT id, username, name, profile_url, country, phone, wealth_level, svip_level, is_banned FROM users WHERE id = ? LIMIT 1");
            $uCheck->bind_param('i', $targetUserId);
            $uCheck->execute();
            $userRow = $uCheck->get_result()->fetch_assoc();
            $uCheck->close();
            if (!$userRow) {
                throw new Exception("User ID {$targetUserId} not found in system.");
            }

            $mCheck = $conn->prepare("SELECT id FROM family_members WHERE family_id = ? AND user_id = ? LIMIT 1");
            $mCheck->bind_param('si', $familyCode, $targetUserId);
            $mCheck->execute();
            $alreadyInFamily = $mCheck->get_result()->num_rows > 0;
            $mCheck->close();
            if ($alreadyInFamily) {
                throw new Exception("User is already a member of this family.");
            }

            $leadCheck = $conn->prepare("SELECT family_id, name FROM families WHERE leader_id = ? AND family_id != ? LIMIT 1");
            $leadCheck->bind_param('is', $targetUserId, $familyCode);
            $leadCheck->execute();
            $leadOther = $leadCheck->get_result()->fetch_assoc();
            $leadCheck->close();
            if ($leadOther) {
                throw new Exception("User is the leader of another family ({$leadOther['name']} - {$leadOther['family_id']}). Cannot add as member.");
            }

            $conn->begin_transaction();

            $insStmt = $conn->prepare("INSERT INTO family_members (family_id, user_id, role, joined_at) VALUES (?, ?, 'member', NOW())");
            $insStmt->bind_param('si', $familyCode, $targetUserId);
            $insStmt->execute();
            $insMembershipId = (int) $conn->insert_id;
            $insStmt->close();

            $uFlag = $conn->prepare("UPDATE users SET is_family = 1 WHERE id = ?");
            $uFlag->bind_param('i', $targetUserId);
            $uFlag->execute();
            $uFlag->close();

            $reqStmt = $conn->prepare("UPDATE family_requests SET status = 'accepted', responded_at = NOW() WHERE family_id = ? AND user_id = ? AND status = 'pending'");
            $reqStmt->bind_param('si', $familyCode, $targetUserId);
            $reqStmt->execute();
            $reqStmt->close();

            $newStats = family_recalculate_stats($conn, $familyCode);

            $mSendStmt = $conn->prepare("SELECT COALESCE(SUM(coins_amount), 0.00) AS s FROM family_gift_transactions WHERE family_id = ? AND sender_id = ?");
            $mSendStmt->bind_param('si', $familyCode, $targetUserId);
            $mSendStmt->execute();
            $memberSending = (float) ($mSendStmt->get_result()->fetch_assoc()['s'] ?? 0.0);
            $mSendStmt->close();

            $conn->commit();

            if ($isAjax) {
                header('Content-Type: application/json; charset=UTF-8');
                echo json_encode([
                    'status' => 'success',
                    'message' => 'Member added successfully to family.',
                    'family_id' => $familyCode,
                    'member' => [
                        'membership_id' => $insMembershipId,
                        'user_id' => (int) $userRow['id'],
                        'username' => (string) ($userRow['username'] ?? ''),
                        'name' => (string) ($userRow['name'] ?? ''),
                        'profile_url' => (string) ($userRow['profile_url'] ?? ''),
                        'country' => (string) ($userRow['country'] ?? ''),
                        'phone' => (string) ($userRow['phone'] ?? ''),
                        'wealth_level' => (int) ($userRow['wealth_level'] ?? 0),
                        'svip_level' => (int) ($userRow['svip_level'] ?? 0),
                        'is_banned' => (int) ($userRow['is_banned'] ?? 0),
                        'role' => 'member',
                        'sending_coins' => $memberSending,
                        'joined_at' => date('Y-m-d H:i:s'),
                        'user_created_at' => null,
                    ],
                    'updated_total_sending' => (float) ($newStats['total_sending'] ?? 0),
                    'updated_monthly_sending' => (float) ($newStats['monthly_sending'] ?? 0),
                    'updated_level' => $newStats['current_level'] ?? null,
                ]);
                exit();
            }
            $message = 'Member added successfully to family.';
        } catch (Exception $e) {
            @$conn->rollback();
            if ($isAjax) {
                header('Content-Type: application/json; charset=UTF-8');
                echo json_encode([
                    'status' => 'error',
                    'message' => $e->getMessage(),
                ]);
                exit();
            }
            $message = $e->getMessage();
            $messageType = 'danger';
        }
    } elseif ($action === 'update_deduction') {
        try {
            $amount = max(0, (float) ($_POST['family_creation_deduction'] ?? 0));
            family_set_creation_deduction($conn, $amount, $adminUserId);
            $message = 'Family creation deduction updated successfully.';
        } catch (Exception $e) {
            $message = $e->getMessage();
            $messageType = 'danger';
        }
    } else {

        try {
            if ($familyCode === '') {
                throw new Exception('Family ID is required.');
            }

            if ($action === 'approve') {
                $conn->begin_transaction();

                $familyStmt = $conn->prepare("SELECT family_id, leader_id FROM families WHERE family_id = ? LIMIT 1");
                $familyStmt->bind_param('s', $familyCode);
                $familyStmt->execute();
                $familyResult = $familyStmt->get_result();
                if ($familyResult->num_rows === 0) {
                    throw new Exception('Family not found.');
                }
                $familyRow = $familyResult->fetch_assoc();
                $familyStmt->close();

                $approveStmt = $conn->prepare("
                    UPDATE families
                    SET approval_status = 'approved',
                        approved_at = NOW(),
                        approved_by = ?,
                        rejected_at = NULL,
                        rejected_by = NULL,
                        rejection_reason = NULL,
                        updated_at = NOW()
                    WHERE family_id = ?
                ");
                $approveStmt->bind_param('is', $adminUserId, $familyCode);
                $approveStmt->execute();
                $approveStmt->close();

                $memberIds = [];
                $memberStmt = $conn->prepare("SELECT user_id FROM family_members WHERE family_id = ?");
                $memberStmt->bind_param('s', $familyCode);
                $memberStmt->execute();
                $memberResult = $memberStmt->get_result();
                while ($member = $memberResult->fetch_assoc()) {
                    $memberIds[] = (int) ($member['user_id'] ?? 0);
                }
                $memberStmt->close();

                if (empty($memberIds)) {
                    $memberIds[] = (int) ($familyRow['leader_id'] ?? 0);
                }

                $memberIds = array_values(array_filter(array_unique($memberIds)));
                if (!empty($memberIds)) {
                    $placeholders = implode(',', array_fill(0, count($memberIds), '?'));
                    $types = str_repeat('i', count($memberIds));
                    $setFlags = $conn->prepare("UPDATE users SET is_family = 1 WHERE id IN ({$placeholders})");
                    $setFlags->bind_param($types, ...$memberIds);
                    $setFlags->execute();
                    $setFlags->close();
                }

                family_sync_level($conn, $familyCode);

                $conn->commit();
                $message = 'Family approved successfully.';
            } elseif ($action === 'reject') {
                $reason = trim((string) ($_POST['rejection_reason'] ?? ''));
                $conn->begin_transaction();

                $familyStmt = $conn->prepare("
                    SELECT leader_id, deducted_coins, deduction_refunded_at
                    FROM families
                    WHERE family_id = ?
                    LIMIT 1
                ");
                $familyStmt->bind_param('s', $familyCode);
                $familyStmt->execute();
                $familyResult = $familyStmt->get_result();
                if ($familyResult->num_rows === 0) {
                    throw new Exception('Family not found.');
                }
                $familyRow = $familyResult->fetch_assoc();
                $familyStmt->close();

                $leaderId = (int) ($familyRow['leader_id'] ?? 0);
                $deductedCoins = (float) ($familyRow['deducted_coins'] ?? 0);
                $alreadyRefunded = !empty($familyRow['deduction_refunded_at']);

                if ($deductedCoins > 0 && !$alreadyRefunded && $leaderId > 0) {
                    $coinLock = $conn->prepare("SELECT gold_coins FROM user_coins WHERE user_id = ? FOR UPDATE");
                    $coinLock->bind_param('i', $leaderId);
                    $coinLock->execute();
                    $coinResult = $coinLock->get_result();
                    if ($coinResult->num_rows === 0) {
                        $createCoins = $conn->prepare("
                            INSERT INTO user_coins (user_id, gold_coins, diamond_coins)
                            VALUES (?, 0, 0)
                        ");
                        $createCoins->bind_param('i', $leaderId);
                        $createCoins->execute();
                        $createCoins->close();
                    }
                    $coinLock->close();

                    $refundCoins = $conn->prepare("
                        UPDATE user_coins
                        SET gold_coins = gold_coins + ?, updated_at = NOW()
                        WHERE user_id = ?
                    ");
                    $refundCoins->bind_param('di', $deductedCoins, $leaderId);
                    $refundCoins->execute();
                    $refundCoins->close();
                }

                $rejectStmt = $conn->prepare("
                    UPDATE families
                    SET approval_status = 'rejected',
                        rejected_at = NOW(),
                        rejected_by = ?,
                        rejection_reason = ?,
                        deduction_refunded_at = CASE
                            WHEN deducted_coins > 0 AND deduction_refunded_at IS NULL THEN NOW()
                            ELSE deduction_refunded_at
                        END,
                        deduction_refunded_by = CASE
                            WHEN deducted_coins > 0 AND deduction_refunded_at IS NULL THEN ?
                            ELSE deduction_refunded_by
                        END,
                        updated_at = NOW()
                    WHERE family_id = ?
                ");
                $rejectStmt->bind_param('isis', $adminUserId, $reason, $adminUserId, $familyCode);
                $rejectStmt->execute();
                $rejectStmt->close();

                $rejectRequests = $conn->prepare("
                    UPDATE family_requests
                    SET status = 'rejected', responded_at = NOW()
                    WHERE family_id = ? AND status = 'pending'
                ");
                $rejectRequests->bind_param('s', $familyCode);
                $rejectRequests->execute();
                $rejectRequests->close();

                family_management_reset_user_flags($conn, $familyCode);

                $deleteMembers = $conn->prepare("DELETE FROM family_members WHERE family_id = ?");
                $deleteMembers->bind_param('s', $familyCode);
                $deleteMembers->execute();
                $deleteMembers->close();

                $conn->commit();
                $message = 'Family rejected successfully and deducted coins were refunded.';
            } elseif ($action === 'delete') {
                $conn->begin_transaction();
                family_management_reset_user_flags($conn, $familyCode);

                foreach ([
                    'DELETE FROM family_members WHERE family_id = ?',
                    'DELETE FROM family_requests WHERE family_id = ?',
                    'DELETE FROM family_sending_stats WHERE family_id = ?',
                    'DELETE FROM family_gift_transactions WHERE family_id = ?',
                    'DELETE FROM families WHERE family_id = ?',
                ] as $sql) {
                    $stmt = $conn->prepare($sql);
                    $stmt->bind_param('s', $familyCode);
                    $stmt->execute();
                    $stmt->close();
                }

                $conn->commit();
                $message = 'Family deleted successfully.';
            } else {
                throw new Exception('Unsupported action.');
            }
        } catch (Exception $e) {
            @$conn->rollback();
            $message = $e->getMessage();
            $messageType = 'danger';
        }
    }
}

$search = trim((string) ($_GET['search'] ?? ''));
$status = trim((string) ($_GET['status'] ?? ''));
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 30;
$offset = ($page - 1) * $perPage;
$allowedStatuses = ['pending', 'approved', 'rejected'];

$where = [];
$params = [];
$types = '';

if ($search !== '') {
    $where[] = "(f.family_id LIKE ? OR f.name LIKE ? OR u.username LIKE ? OR u.name LIKE ?)";
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like);
    $types .= 'ssss';
}

if ($status !== '' && in_array($status, $allowedStatuses, true)) {
    $where[] = "f.approval_status = ?";
    $params[] = $status;
    $types .= 's';
}

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$countSql = "
    SELECT COUNT(*) AS total
    FROM families f
    LEFT JOIN users u ON u.id = f.leader_id
    {$whereSql}
";
$countStmt = $conn->prepare($countSql);
if ($types !== '') {
    $countStmt->bind_param($types, ...$params);
}
$countStmt->execute();
$totalRows = (int) (($countStmt->get_result()->fetch_assoc()['total'] ?? 0));
$countStmt->close();

$sql = "
    SELECT
        f.*,
        u.username AS leader_username,
        u.name AS leader_name,
        u.profile_url AS leader_profile_url,
        COALESCE(s.total_sending, 0.00) AS total_sending,
        COALESCE(s.monthly_sending, 0.00) AS monthly_sending,
        (SELECT COUNT(*) FROM family_members fm WHERE fm.family_id = f.family_id) AS member_count
    FROM families f
    LEFT JOIN users u ON u.id = f.leader_id
    LEFT JOIN family_sending_stats s ON s.family_id = f.family_id
    {$whereSql}
    ORDER BY
        CASE f.approval_status
            WHEN 'pending' THEN 0
            WHEN 'approved' THEN 1
            ELSE 2
        END,
        f.id DESC
    LIMIT ? OFFSET ?
";

$stmt = $conn->prepare($sql);
$bindTypes = $types . 'ii';
$bindParams = $params;
$bindParams[] = $perPage;
$bindParams[] = $offset;
$stmt->bind_param($bindTypes, ...$bindParams);
$stmt->execute();
$result = $stmt->get_result();

$families = [];
while ($row = $result->fetch_assoc()) {
    $families[] = family_build_response($conn, $row);
}
$stmt->close();

$totalPages = max(1, (int) ceil(max($totalRows, 1) / $perPage));
$currentDeduction = family_get_creation_deduction($conn);

head();
?>

<h1 class="mb-4">Family Management</h1>

<?php if ($message !== '') { ?>
    <div class="alert alert-<?php echo htmlspecialchars($messageType, ENT_QUOTES, 'UTF-8'); ?>">
        <?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?>
    </div>
<?php } ?>

<div class="card shadow-sm mb-4">
    <div class="card-header bg-primary text-white">
        <h5 class="mb-0">Families</h5>
    </div>
    <div class="card-body">
        <div class="card border mb-3">
            <div class="card-body">
                <form method="post" class="row g-2 align-items-end">
                    <input type="hidden" name="action" value="update_deduction">
                    <div class="col-md-4">
                        <label class="form-label"><strong>Family Creation Deduction</strong></label>
                        <input
                            type="number"
                            name="family_creation_deduction"
                            min="0"
                            step="0.01"
                            class="form-control"
                            value="<?php echo htmlspecialchars(number_format((float) $currentDeduction, 2, '.', ''), ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                    <div class="col-md-auto">
                        <button type="submit" class="btn btn-outline-primary">
                            <i class="fa fa-save me-1"></i> Update Deduction
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <form method="get" class="row g-2 align-items-end mb-3">
            <div class="col-md-4">
                <label class="form-label"><strong>Search</strong></label>
                <input type="text" name="search" class="form-control" value="<?php echo htmlspecialchars($search, ENT_QUOTES, 'UTF-8'); ?>" placeholder="Family ID, family name, leader">
            </div>
            <div class="col-md-3">
                <label class="form-label"><strong>Status</strong></label>
                <select name="status" class="form-select">
                    <option value="">All</option>
                    <?php foreach ($allowedStatuses as $statusOption) { ?>
                        <option value="<?php echo htmlspecialchars($statusOption, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $status === $statusOption ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars(ucfirst($statusOption), ENT_QUOTES, 'UTF-8'); ?>
                        </option>
                    <?php } ?>
                </select>
            </div>
            <div class="col-md-auto">
                <button type="submit" class="btn btn-primary">
                    <i class="fa fa-search me-1"></i> Search
                </button>
            </div>
            <div class="col-md-auto">
                <a href="family_management.php" class="btn btn-outline-secondary">
                    <i class="fa fa-refresh me-1"></i> Reset
                </a>
            </div>
        </form>

        <div class="table-responsive">
            <table class="table table-bordered align-middle">
                <thead class="table-light">
                    <tr>
                        <th>Family</th>
                        <th>Leader</th>
                        <th>Status</th>
                        <th>Members</th>
                        <th>Level</th>
                        <th>Total Sending</th>
                        <th style="min-width: 320px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($families)) { ?>
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">No families found.</td>
                        </tr>
                    <?php } ?>
                    <?php foreach ($families as $family) { ?>
                        <?php
                        $statusBadge = 'secondary';
                        if ($family['approval_status'] === 'pending') {
                            $statusBadge = 'warning';
                        } elseif ($family['approval_status'] === 'approved') {
                            $statusBadge = 'success';
                        } elseif ($family['approval_status'] === 'rejected') {
                            $statusBadge = 'danger';
                        }
                        ?>
                        <tr>
                            <td>
                                <div class="fw-bold"><?php echo htmlspecialchars($family['name'], ENT_QUOTES, 'UTF-8'); ?></div>
                                <div class="small text-muted"><?php echo htmlspecialchars($family['family_id'], ENT_QUOTES, 'UTF-8'); ?></div>
                            </td>
                            <td>
                                <div><?php echo htmlspecialchars($family['leader']['name'] !== '' ? $family['leader']['name'] : $family['leader']['username'], ENT_QUOTES, 'UTF-8'); ?></div>
                                <div class="small text-muted">ID: <?php echo (int) $family['leader']['user_id']; ?></div>
                            </td>
                            <td>
                                <span class="badge bg-<?php echo $statusBadge; ?>">
                                    <?php echo htmlspecialchars(ucfirst($family['approval_status']), ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                                <?php if (!empty($family['rejection_reason'])) { ?>
                                    <div class="small text-danger mt-1"><?php echo htmlspecialchars((string) $family['rejection_reason'], ENT_QUOTES, 'UTF-8'); ?></div>
                                <?php } ?>
                            </td>
                            <td>
                                <button type="button" 
                                        class="btn btn-sm btn-outline-primary view-family-members-btn" 
                                        data-family-id="<?php echo htmlspecialchars($family['family_id'], ENT_QUOTES, 'UTF-8'); ?>" 
                                        data-family-name="<?php echo htmlspecialchars($family['name'], ENT_QUOTES, 'UTF-8'); ?>"
                                        title="Click to view all family members">
                                    <i class="fa fa-users me-1"></i><?php echo number_format((int) $family['member_count']); ?>
                                </button>
                            </td>
                            <td>
                                <?php if (!empty($family['level'])) { ?>
                                    <div class="fw-bold"><?php echo htmlspecialchars((string) $family['level']['name'], ENT_QUOTES, 'UTF-8'); ?></div>
                                    <div class="small text-muted">#<?php echo (int) $family['level']['level_number']; ?></div>
                                <?php } else { ?>
                                    <span class="text-muted">No level</span>
                                <?php } ?>
                            </td>
                            <td><?php echo number_format((float) $family['total_sending'], 2); ?></td>
                            <td>
                                <?php if ($family['approval_status'] === 'pending') { ?>
                                    <form method="post" class="d-inline">
                                        <input type="hidden" name="action" value="approve">
                                        <input type="hidden" name="family_id" value="<?php echo htmlspecialchars($family['family_id'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <button type="submit" class="btn btn-sm btn-success">Approve</button>
                                    </form>
                                    <form method="post" class="d-inline-flex align-items-center gap-2 mt-2 mt-md-0">
                                        <input type="hidden" name="action" value="reject">
                                        <input type="hidden" name="family_id" value="<?php echo htmlspecialchars($family['family_id'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <input type="text" name="rejection_reason" class="form-control form-control-sm" placeholder="Reject reason (optional)" style="width: 180px;">
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Reject</button>
                                    </form>
                                <?php } else { ?>
                                    <span class="text-muted me-2">No approval action</span>
                                <?php } ?>
                                <form method="post" class="d-inline ms-2" onsubmit="return confirm('Delete this family permanently?');">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="family_id" value="<?php echo htmlspecialchars($family['family_id'], ENT_QUOTES, 'UTF-8'); ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-dark">Delete</button>
                                </form>
                            </td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1) { ?>
            <nav aria-label="Family pagination" class="mt-3">
                <ul class="pagination mb-0">
                    <?php for ($pageNumber = 1; $pageNumber <= $totalPages; $pageNumber++) { ?>
                        <?php
                        $query = ['page' => $pageNumber];
                        if ($search !== '') {
                            $query['search'] = $search;
                        }
                        if ($status !== '') {
                            $query['status'] = $status;
                        }
                        ?>
                        <li class="page-item <?php echo $pageNumber === $page ? 'active' : ''; ?>">
                            <a class="page-link" href="?<?php echo htmlspecialchars(http_build_query($query), ENT_QUOTES, 'UTF-8'); ?>">
                                <?php echo $pageNumber; ?>
                            </a>
                        </li>
                    <?php } ?>
                </ul>
            </nav>
        <?php } ?>
    </div>
</div>

<!-- Family Members Modal -->
<div class="modal fade" id="familyMembersModal" tabindex="-1" aria-labelledby="familyMembersModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content shadow border-0">
            <div class="modal-header bg-primary text-white">
                <div class="d-flex align-items-center gap-2">
                    <i class="fa fa-users fs-4"></i>
                    <div>
                        <h5 class="modal-title mb-0" id="familyMembersModalTitle">Family Members</h5>
                        <div class="small text-white-50" id="familyMembersModalSubtitle">Loading...</div>
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3">
                <!-- Family Summary Banner -->
                <div id="familySummaryCard" class="card bg-light border-0 mb-3 shadow-none" style="display: none;">
                    <div class="card-body p-3">
                        <div class="row align-items-center gy-2">
                            <div class="col-md-auto d-flex align-items-center gap-3">
                                <div id="familyLogoContainer" class="family-avatar-box">
                                    <span class="family-avatar-fallback">F</span>
                                </div>
                                <div>
                                    <h6 class="mb-0 fw-bold fs-6" id="familySummaryName">—</h6>
                                    <div class="text-muted small">Family ID: <span class="badge bg-secondary font-monospace" id="familySummaryId">—</span></div>
                                </div>
                            </div>
                            <div class="col-md-auto ms-md-auto d-flex flex-wrap align-items-center gap-3">
                                <div>
                                    <div class="small text-muted">Family Leader</div>
                                    <div class="fw-bold d-flex align-items-center gap-1" id="familySummaryLeader">—</div>
                                </div>
                                <div class="border-start ps-3">
                                    <div class="small text-muted">Total Members</div>
                                    <div class="fw-bold text-primary fs-5" id="familySummaryTotalMembers">0</div>
                                </div>
                                <div class="border-start ps-3">
                                    <div class="small text-muted">Total Sending</div>
                                    <div class="fw-bold text-success" id="familySummaryTotalSending">0.00</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Search / Filter & Actions Bar -->
                <div class="row g-2 mb-3 align-items-center" id="familyMembersFilterBar" style="display: none;">
                    <div class="col-md-5">
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-white"><i class="fa fa-search text-muted"></i></span>
                            <input type="text" id="memberFilterInput" class="form-control" placeholder="Search by ID, name, username, country, or role...">
                            <button class="btn btn-outline-secondary" type="button" id="clearMemberFilterBtn" title="Clear filter">
                                <i class="fa fa-times"></i>
                            </button>
                        </div>
                    </div>
                    <div class="col-md-7 d-flex flex-wrap align-items-center justify-content-md-end gap-2">
                        <form id="familyAddMemberForm" class="d-flex align-items-center gap-1 my-1">
                            <div class="input-group input-group-sm" style="width: 250px;">
                                <span class="input-group-text bg-white"><i class="fa fa-user-plus text-primary"></i></span>
                                <input type="number" id="addMemberUserIdInput" class="form-control" placeholder="User ID to add..." min="1" required>
                                <button type="submit" class="btn btn-primary" id="addMemberSubmitBtn">
                                    <i class="fa fa-plus me-1"></i>Add
                                </button>
                            </div>
                        </form>
                        <span id="filteredMembersCountText" class="text-muted small">Showing all members</span>
                    </div>
                </div>

                <!-- Loading State -->
                <div id="familyMembersLoading" class="text-center py-5">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <div class="mt-2 text-muted">Loading family members...</div>
                </div>

                <!-- Error State -->
                <div id="familyMembersError" class="alert alert-danger mb-0" style="display: none;"></div>

                <!-- Empty State -->
                <div id="familyMembersEmpty" class="text-center py-5" style="display: none;">
                    <i class="fa fa-user-times fs-1 text-muted mb-2"></i>
                    <p class="text-muted mb-0">No members found in this family.</p>
                </div>

                <!-- Members Table Container -->
                <div class="table-responsive" id="familyMembersTableContainer" style="display: none;">
                    <table class="table table-hover table-bordered align-middle mb-0" id="familyMembersTable">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 45px;" class="text-center">#</th>
                                <th style="width: 55px;" class="text-center">Avatar</th>
                                <th style="width: 130px;">User ID</th>
                                <th>Name &amp; Username</th>
                                <th style="width: 100px;">Role</th>
                                <th style="width: 140px;" class="text-end">Sending</th>
                                <th style="width: 110px;">Country</th>
                                <th style="width: 120px;">Levels</th>
                                <th style="width: 150px;">Joined Date</th>
                                <th style="width: 90px;" class="text-center">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="familyMembersTableBody">
                            <!-- Populated via JavaScript -->
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer bg-light py-2">
                <span class="text-muted small me-auto" id="familyMembersFooterInfo"></span>
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<style>
.family-avatar-box {
    width: 44px;
    height: 44px;
    border-radius: 50%;
    overflow: hidden;
    background: #e9ecef;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-weight: bold;
    color: #495057;
    border: 2px solid #dee2e6;
    flex-shrink: 0;
}
.family-avatar-fallback {
    font-size: 18px;
    font-weight: bold;
    color: #6c757d;
}
.member-avatar-box {
    width: 38px;
    height: 38px;
    border-radius: 50%;
    overflow: hidden;
    background: #e9ecef;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-weight: bold;
    font-size: 14px;
    color: #495057;
    border: 1px solid #ced4da;
    flex-shrink: 0;
}
.member-avatar-img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}
.member-avatar-fallback {
    font-size: 14px;
    font-weight: bold;
    color: #6c757d;
}
.copy-id-btn:hover {
    color: #0d6efd !important;
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const modalEl = document.getElementById('familyMembersModal');
    if (!modalEl) return;
    const membersModal = new bootstrap.Modal(modalEl);

    const modalTitle = document.getElementById('familyMembersModalTitle');
    const modalSubtitle = document.getElementById('familyMembersModalSubtitle');
    const summaryCard = document.getElementById('familySummaryCard');
    const filterBar = document.getElementById('familyMembersFilterBar');
    const filterInput = document.getElementById('memberFilterInput');
    const clearFilterBtn = document.getElementById('clearMemberFilterBtn');
    const filteredCountText = document.getElementById('filteredMembersCountText');
    const loadingEl = document.getElementById('familyMembersLoading');
    const errorEl = document.getElementById('familyMembersError');
    const emptyEl = document.getElementById('familyMembersEmpty');
    const tableContainer = document.getElementById('familyMembersTableContainer');
    const tableBody = document.getElementById('familyMembersTableBody');
    const footerInfo = document.getElementById('familyMembersFooterInfo');

    let currentFamilyId = '';
    let currentMembersList = [];

    function escapeHtml(str) {
        if (str === null || str === undefined) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function formatAvatarUrl(url) {
        const val = String(url || '').trim();
        if (!val) return '';
        if (val.startsWith('http://') || val.startsWith('https://')) return val;
        return window.location.origin + '/' + val.replace(/^\/+/, '');
    }

    function renderMembers(members) {
        tableBody.innerHTML = '';
        if (!members || members.length === 0) {
            tableContainer.style.display = 'none';
            emptyEl.style.display = 'block';
            filteredCountText.textContent = 'Showing 0 members';
            return;
        }

        emptyEl.style.display = 'none';
        tableContainer.style.display = 'block';
        filteredCountText.textContent = `Showing ${members.length} of ${currentMembersList.length} members`;

        members.forEach((m, index) => {
            const tr = document.createElement('tr');
            tr.id = `member-row-${m.user_id}`;
            tr.dataset.userId = m.user_id;

            const isLeader = (m.role === 'leader');
            const initial = (m.name || m.username || 'U').charAt(0).toUpperCase();
            const avatarUrl = formatAvatarUrl(m.profile_url);

            const avatarHtml = `
                <div class="member-avatar-box" title="${escapeHtml(m.name || m.username)}">
                    ${avatarUrl ? `<img src="${escapeHtml(avatarUrl)}" class="member-avatar-img" alt="avatar" onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';"><span class="member-avatar-fallback" style="display:none;">${escapeHtml(initial)}</span>` : `<span class="member-avatar-fallback">${escapeHtml(initial)}</span>`}
                </div>
            `;

            const roleHtml = isLeader 
                ? '<span class="badge bg-warning text-dark"><i class="fa fa-crown me-1"></i>Leader</span>'
                : '<span class="badge bg-primary"><i class="fa fa-user me-1"></i>Member</span>';

            const sendingVal = Number(m.sending_coins || 0);
            const formattedSending = sendingVal.toLocaleString(undefined, {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            });
            const sendingBadge = `
                <div class="text-end">
                    <span class="badge ${sendingVal > 0 ? 'bg-success text-white' : 'bg-light text-muted border'} font-monospace px-2 py-1" title="Family gift sending: ${formattedSending}">
                        <i class="fa fa-coins me-1 ${sendingVal > 0 ? 'text-warning' : 'text-secondary'}"></i>${formattedSending}
                    </span>
                </div>
            `;

            const wealthBadge = m.wealth_level > 0 ? `<span class="badge bg-secondary me-1" title="Wealth Level">Lv ${m.wealth_level}</span>` : '';
            const svipBadge = m.svip_level > 0 ? `<span class="badge bg-danger text-white" title="SVIP Level">SVIP ${m.svip_level}</span>` : '';
            const bannedBadge = m.is_banned == 1 ? `<span class="badge bg-dark text-white ms-1">Banned</span>` : '';

            const removeBtnHtml = !isLeader ? `
                <button type="button" class="btn btn-sm btn-outline-danger remove-member-btn" 
                        data-user-id="${m.user_id}" 
                        data-display-name="${escapeHtml(m.name || m.username)}" 
                        title="Remove member from family">
                    <i class="fa fa-user-times"></i>
                </button>
            ` : '';

            tr.innerHTML = `
                <td class="text-center text-muted small">${index + 1}</td>
                <td class="text-center">${avatarHtml}</td>
                <td>
                    <div class="d-flex align-items-center gap-1">
                        <span class="fw-bold font-monospace">${m.user_id}</span>
                        <button type="button" class="btn btn-link btn-sm text-secondary p-0 copy-id-btn" data-id="${m.user_id}" title="Copy User ID">
                            <i class="fa fa-copy"></i>
                        </button>
                    </div>
                    ${bannedBadge}
                </td>
                <td>
                    <div class="fw-bold">${escapeHtml(m.name || '—')}</div>
                    <div class="small text-muted">@${escapeHtml(m.username || '—')}</div>
                </td>
                <td>${roleHtml}</td>
                <td>${sendingBadge}</td>
                <td>${escapeHtml(m.country || '—')}</td>
                <td>${wealthBadge || svipBadge ? `${wealthBadge}${svipBadge}` : '<span class="text-muted small">—</span>'}</td>
                <td class="small text-muted">${escapeHtml(m.joined_at || '—')}</td>
                <td class="text-center">
                    <div class="d-inline-flex gap-1">
                        <a href="user-management.php?search=${encodeURIComponent(m.user_id)}" target="_blank" class="btn btn-sm btn-outline-secondary" title="View in User Management">
                            <i class="fa fa-external-link"></i>
                        </a>
                        ${removeBtnHtml}
                    </div>
                </td>
            `;

            tableBody.appendChild(tr);
        });
    }

    function filterMembersList() {
        const query = (filterInput.value || '').trim().toLowerCase();
        if (!query) {
            renderMembers(currentMembersList);
            return;
        }
        const filtered = currentMembersList.filter(m => {
            const haystack = `${m.user_id} ${m.username || ''} ${m.name || ''} ${m.country || ''} ${m.role || ''} ${m.sending_coins || ''}`.toLowerCase();
            return haystack.includes(query);
        });
        renderMembers(filtered);
    }

    filterInput.addEventListener('input', filterMembersList);
    clearFilterBtn.addEventListener('click', function() {
        filterInput.value = '';
        filterMembersList();
    });

    function loadFamilyMembers(familyId, familyName) {
        currentFamilyId = familyId;
        currentMembersList = [];
        filterInput.value = '';

        modalTitle.textContent = `${familyName || 'Family'} [${familyId}]`;
        modalSubtitle.textContent = 'Loading member records...';
        summaryCard.style.display = 'none';
        filterBar.style.display = 'none';
        tableContainer.style.display = 'none';
        emptyEl.style.display = 'none';
        errorEl.style.display = 'none';
        loadingEl.style.display = 'block';
        footerInfo.textContent = '';

        membersModal.show();

        const endpointUrl = window.location.pathname;
        fetch(`${endpointUrl}?action=get_members&family_id=${encodeURIComponent(familyId)}`)
            .then(res => {
                if (!res.ok) {
                    throw new Error(`HTTP ${res.status} ${res.statusText}`);
                }
                return res.json();
            })
            .then(data => {
                loadingEl.style.display = 'none';
                if (!data || data.status !== 'success') {
                    errorEl.textContent = (data && data.message) ? data.message : 'Failed to load family members.';
                    errorEl.style.display = 'block';
                    modalSubtitle.textContent = 'Error loading records';
                    return;
                }

                const fam = data.family || {};
                modalTitle.textContent = `${fam.name || familyName || 'Family'} [${fam.family_id || familyId}]`;
                modalSubtitle.textContent = `${data.members ? data.members.length : 0} Total Members`;

                // Summary
                document.getElementById('familySummaryName').textContent = fam.name || '—';
                document.getElementById('familySummaryId').textContent = fam.family_id || familyId;
                document.getElementById('familySummaryLeader').textContent = `${fam.leader_name || '—'} (ID: ${fam.leader_id || 0})`;
                document.getElementById('familySummaryTotalMembers').textContent = fam.member_count || (data.members ? data.members.length : 0);
                document.getElementById('familySummaryTotalSending').textContent = Number(fam.total_sending || 0).toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});

                const logoBox = document.getElementById('familyLogoContainer');
                if (fam.logo) {
                    logoBox.innerHTML = `<img src="${escapeHtml(formatAvatarUrl(fam.logo))}" class="member-avatar-img" onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';"><span class="family-avatar-fallback" style="display:none;">${escapeHtml((fam.name || 'F').charAt(0).toUpperCase())}</span>`;
                } else {
                    logoBox.innerHTML = `<span class="family-avatar-fallback">${escapeHtml((fam.name || 'F').charAt(0).toUpperCase())}</span>`;
                }

                summaryCard.style.display = 'block';
                filterBar.style.display = 'flex';

                currentMembersList = Array.isArray(data.members) ? data.members : [];
                renderMembers(currentMembersList);
                footerInfo.textContent = `Family ID: ${familyId} • Total Members: ${currentMembersList.length}`;
            })
            .catch(err => {
                console.error('Family members fetch error:', err);
                loadingEl.style.display = 'none';
                errorEl.textContent = 'Error loading family members: ' + (err.message || 'Network error');
                errorEl.style.display = 'block';
                modalSubtitle.textContent = 'Failed to load records';
            });
    }

    document.querySelectorAll('.view-family-members-btn').forEach(btn => {
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            const fid = this.dataset.familyId;
            const fname = this.dataset.familyName;
            if (fid) {
                loadFamilyMembers(fid, fname);
            }
        });
    });

    // Event delegation for copy ID and remove member
    tableBody.addEventListener('click', function(e) {
        const copyBtn = e.target.closest('.copy-id-btn');
        if (copyBtn) {
            const id = copyBtn.dataset.id;
            if (id && navigator.clipboard) {
                navigator.clipboard.writeText(id).then(() => {
                    const icon = copyBtn.querySelector('i');
                    if (icon) {
                        icon.className = 'fa fa-check text-success';
                        setTimeout(() => { icon.className = 'fa fa-copy'; }, 1500);
                    }
                });
            }
            return;
        }

        const removeBtn = e.target.closest('.remove-member-btn');
        if (removeBtn) {
            const userId = removeBtn.dataset.userId;
            const displayName = removeBtn.dataset.displayName || ('User ' + userId);
            if (!confirm(`Are you sure you want to remove ${displayName} (ID: ${userId}) from this family?`)) {
                return;
            }

            removeBtn.disabled = true;
            removeBtn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status"></span>';

            const formData = new FormData();
            formData.append('action', 'remove_member');
            formData.append('ajax', '1');
            formData.append('family_id', currentFamilyId);
            formData.append('target_user_id', userId);

            const postEndpoint = window.location.pathname;
            fetch(postEndpoint, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: formData
            })
            .then(res => {
                if (!res.ok) {
                    throw new Error(`HTTP ${res.status} ${res.statusText}`);
                }
                return res.json();
            })
            .then(data => {
                if (data && data.status === 'success') {
                    currentMembersList = currentMembersList.filter(m => String(m.user_id) !== String(userId));
                    filterMembersList();
                    document.getElementById('familySummaryTotalMembers').textContent = currentMembersList.length;
                    modalSubtitle.textContent = `${currentMembersList.length} Total Members`;
                    footerInfo.textContent = `Family ID: ${currentFamilyId} • Total Members: ${currentMembersList.length}`;

                    document.querySelectorAll(`.view-family-members-btn[data-family-id="${currentFamilyId}"]`).forEach(btn => {
                        if (btn.classList.contains('btn-outline-primary')) {
                            btn.innerHTML = `<i class="fa fa-users me-1"></i>${currentMembersList.length.toLocaleString()}`;
                        }
                    });

                    // Update Modal Total Sending
                    if (data.updated_total_sending !== undefined) {
                        const newTotalFormatted = Number(data.updated_total_sending).toLocaleString(undefined, {
                            minimumFractionDigits: 2,
                            maximumFractionDigits: 2
                        });
                        const summarySendingEl = document.getElementById('familySummaryTotalSending');
                        if (summarySendingEl) {
                            summarySendingEl.textContent = newTotalFormatted;
                        }
                        updateMainTableRow(currentFamilyId, currentMembersList.length, newTotalFormatted, data.updated_level);
                    }
                } else {
                    alert((data && data.message) ? data.message : 'Failed to remove member.');
                    removeBtn.disabled = false;
                    removeBtn.innerHTML = '<i class="fa fa-user-times"></i>';
                }
            })
            .catch(() => {
                alert('Network or server error while removing member.');
                removeBtn.disabled = false;
                removeBtn.innerHTML = '<i class="fa fa-user-times"></i>';
            });
        }
    });

    function updateMainTableRow(familyId, memberCount, totalSendingFormatted, updatedLevel) {
        document.querySelectorAll(`.view-family-members-btn[data-family-id="${familyId}"]`).forEach(btn => {
            const tr = btn.closest('tr');
            if (!tr) return;
            const cells = tr.querySelectorAll('td');
            if (cells.length >= 7) {
                cells[4].textContent = Number(memberCount).toLocaleString();
                if (totalSendingFormatted !== undefined) {
                    cells[6].textContent = totalSendingFormatted;
                }
                if (updatedLevel && updatedLevel.name) {
                    cells[5].innerHTML = `
                        <div class="fw-bold">${escapeHtml(updatedLevel.name)}</div>
                        <div class="small text-muted">#${Number(updatedLevel.level_number || 0)}</div>
                    `;
                }
            }
        });
    }

    const addMemberForm = document.getElementById('familyAddMemberForm');
    const addMemberInput = document.getElementById('addMemberUserIdInput');
    const addMemberBtn = document.getElementById('addMemberSubmitBtn');

    if (addMemberForm && addMemberInput) {
        addMemberForm.addEventListener('submit', function(e) {
            e.preventDefault();
            const targetUserId = (addMemberInput.value || '').trim();
            if (!targetUserId || !currentFamilyId) {
                return;
            }

            addMemberBtn.disabled = true;
            addMemberBtn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status"></span>';

            const formData = new FormData();
            formData.append('action', 'add_member');
            formData.append('ajax', '1');
            formData.append('family_id', currentFamilyId);
            formData.append('target_user_id', targetUserId);

            const postEndpoint = window.location.pathname;
            fetch(postEndpoint, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: formData
            })
            .then(res => {
                if (!res.ok) {
                    throw new Error(`HTTP ${res.status} ${res.statusText}`);
                }
                return res.json();
            })
            .then(data => {
                addMemberBtn.disabled = false;
                addMemberBtn.innerHTML = '<i class="fa fa-plus me-1"></i>Add';
                if (data && data.status === 'success') {
                    addMemberInput.value = '';
                    if (data.member) {
                        currentMembersList.push(data.member);
                        filterMembersList();
                    }
                    document.getElementById('familySummaryTotalMembers').textContent = currentMembersList.length;
                    modalSubtitle.textContent = `${currentMembersList.length} Total Members`;
                    footerInfo.textContent = `Family ID: ${currentFamilyId} • Total Members: ${currentMembersList.length}`;

                    if (data.updated_total_sending !== undefined) {
                        const newTotalFormatted = Number(data.updated_total_sending).toLocaleString(undefined, {
                            minimumFractionDigits: 2,
                            maximumFractionDigits: 2
                        });
                        const summarySendingEl = document.getElementById('familySummaryTotalSending');
                        if (summarySendingEl) {
                            summarySendingEl.textContent = newTotalFormatted;
                        }
                        updateMainTableRow(currentFamilyId, currentMembersList.length, newTotalFormatted, data.updated_level);
                    }

                    document.querySelectorAll(`.view-family-members-btn[data-family-id="${currentFamilyId}"]`).forEach(btn => {
                        if (btn.classList.contains('btn-outline-primary')) {
                            btn.innerHTML = `<i class="fa fa-users me-1"></i>${currentMembersList.length.toLocaleString()}`;
                        }
                    });

                    alert(data.message || 'Member added successfully.');
                } else {
                    alert((data && data.message) ? data.message : 'Failed to add member.');
                }
            })
            .catch(err => {
                addMemberBtn.disabled = false;
                addMemberBtn.innerHTML = '<i class="fa fa-plus me-1"></i>Add';
                alert('Network or server error while adding member: ' + (err.message || ''));
            });
        });
    }

    // Deep link: ?family_id=XYZ
    const urlParams = new URLSearchParams(window.location.search);
    const deepFamilyId = urlParams.get('family_id');
    if (deepFamilyId) {
        const matched = document.querySelector(`.view-family-members-btn[data-family-id="${deepFamilyId}"]`);
        if (matched) {
            matched.click();
        } else {
            loadFamilyMembers(deepFamilyId, 'Family ' + deepFamilyId);
        }
    }
});
</script>

<?php foot(); ?>
