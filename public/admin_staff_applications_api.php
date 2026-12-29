<?php
/**
 * Super Admin — list / approve / reject staff applications.
 */
include 'config.php';
require_once __DIR__ . '/staff_application_helper.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

staff_app_require_super_admin();
ensure_staff_applications_schema($conn);

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = $_POST;
}

$action = trim((string) ($_REQUEST['action'] ?? ($input['action'] ?? 'list')));
$adminId = (int) ($_SESSION['user_id'] ?? 0);

if ($action === 'list') {
    $status = trim($_GET['status'] ?? 'all');
    $sql = "SELECT * FROM staff_applications";
    $params = [];
    $types = '';
    if (in_array($status, ['pending', 'approved', 'rejected'], true)) {
        $sql .= " WHERE status = ?";
        $params[] = $status;
        $types .= 's';
    }
    $sql .= " ORDER BY created_at DESC LIMIT 200";

    $stmt = $conn->prepare($sql);
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $res = $stmt->get_result();
    $rows = [];
    while ($row = $res->fetch_assoc()) {
        $rows[] = staff_app_map_row($row);
    }
    $stmt->close();

    $counts = ['pending' => 0, 'approved' => 0, 'rejected' => 0, 'total' => 0];
    $cr = $conn->query("SELECT status, COUNT(*) AS c FROM staff_applications GROUP BY status");
    while ($c = $cr->fetch_assoc()) {
        $counts[$c['status']] = (int) $c['c'];
        $counts['total'] += (int) $c['c'];
    }

    staff_app_json(200, [
        'status' => 'success',
        'data' => ['applications' => $rows, 'counts' => $counts],
    ]);
}

if ($action === 'get') {
    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0) {
        staff_app_json(400, ['status' => 'error', 'message' => 'id required']);
    }
    $stmt = $conn->prepare('SELECT * FROM staff_applications WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        staff_app_json(404, ['status' => 'error', 'message' => 'Application not found']);
    }
    staff_app_json(200, ['status' => 'success', 'data' => staff_app_map_row($row)]);
}

if ($action === 'review') {
    $id = (int) ($input['id'] ?? 0);
    $decision = strtolower(trim($input['decision'] ?? ''));
    $note = trim($input['review_note'] ?? '');

    if ($id <= 0 || !in_array($decision, ['approved', 'rejected'], true)) {
        staff_app_json(400, ['status' => 'error', 'message' => 'id and decision (approved/rejected) required']);
    }

    $stmt = $conn->prepare("
        UPDATE staff_applications
        SET status = ?, reviewed_by = ?, review_note = ?, reviewed_at = NOW()
        WHERE id = ? AND status = 'pending'
    ");
    $stmt->bind_param('sisi', $decision, $adminId, $note, $id);
    $stmt->execute();
    $ok = $stmt->affected_rows > 0;
    $stmt->close();

    if (!$ok) {
        staff_app_json(400, ['status' => 'error', 'message' => 'Application not found or already reviewed']);
    }

    $appStmt = $conn->prepare("
        SELECT applicant_name, applicant_email, role_requested, reviewed_at
        FROM staff_applications
        WHERE id = ?
        LIMIT 1
    ");
    $appStmt->bind_param('i', $id);
    $appStmt->execute();
    $application = $appStmt->get_result()->fetch_assoc();
    $appStmt->close();

    $mailResult = ['ok' => false, 'message' => 'applicant_email_missing'];
    if ($application && filter_var($application['applicant_email'] ?? '', FILTER_VALIDATE_EMAIL)) {
        try {
            require_once __DIR__ . '/staff_app_mail.php';
            $roleLabel = STAFF_APP_ROLES[$application['role_requested']] ?? $application['role_requested'];
            $mailResult = staff_app_send_review_email(
                $application['applicant_email'],
                $application['applicant_name'],
                $decision,
                $roleLabel,
                $note,
                (string) ($application['reviewed_at'] ?? '')
            );
        } catch (Throwable $e) {
            $mailResult = ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    staff_app_json(200, [
        'status' => 'success',
        'message' => 'Application ' . $decision,
        'data' => [
            'id' => $id,
            'status' => $decision,
            'email_sent' => !empty($mailResult['ok']),
        ],
    ]);
}

staff_app_json(400, ['status' => 'error', 'message' => 'Invalid action']);
