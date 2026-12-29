<?php
include 'config.php';
require_once __DIR__ . '/family_helper.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

$content_type = $_SERVER['CONTENT_TYPE'] ?? '';
$raw_input = file_get_contents('php://input');
$json_input = null;

if (strpos($content_type, 'application/json') !== false || strpos($content_type, 'text/json') !== false) {
    if (!empty($raw_input)) {
        $json_input = json_decode($raw_input, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $json_input = null;
        }
    }
}

function getParam($key, $default = null)
{
    global $json_input;
    if ($json_input !== null && isset($json_input[$key])) {
        return $json_input[$key];
    }
    return $_POST[$key] ?? $_GET[$key] ?? $default;
}

family_ensure_schema($conn);

$userId = (int) getParam('user_id', 0);
if ($userId <= 0) {
    echo json_encode([
        'status' => 'error',
        'message' => 'Missing required parameter: user_id',
    ]);
    exit;
}

try {
    $approvedFamily = family_get_user_family_row($conn, $userId, true);
    $pendingFamily = family_get_pending_led_family($conn, $userId);

    if (!$approvedFamily && !$pendingFamily) {
        echo json_encode([
            'status' => 'success',
            'message' => 'User is not part of any family',
            'data' => [
                'is_family' => 0,
                'family' => null,
                'members' => [],
                'requests' => [],
                'pending_family' => null,
            ],
        ], JSON_PRETTY_PRINT);
        $conn->close();
        exit;
    }

    $familyPayload = null;
    $members = [];
    $requests = [];

    if ($approvedFamily) {
        $familyPayload = family_build_response($conn, $approvedFamily, $userId);
        $familyId = (string) ($approvedFamily['family_id'] ?? '');

        $membersStmt = $conn->prepare("
            SELECT
                fm.role,
                fm.joined_at,
                u.id,
                u.username,
                u.name,
                u.profile_url,
                u.country,
                COALESCE((
                    SELECT SUM(coins_amount) 
                    FROM family_gift_transactions 
                    WHERE family_id = fm.family_id AND sender_id = fm.user_id
                ), 0.00) AS sending_coins
            FROM family_members fm
            JOIN users u ON u.id = fm.user_id
            WHERE fm.family_id = ?
            ORDER BY CASE fm.role WHEN 'leader' THEN 0 ELSE 1 END, sending_coins DESC, fm.joined_at ASC
        ");
        $membersStmt->bind_param('s', $familyId);
        $membersStmt->execute();
        $membersResult = $membersStmt->get_result();
        while ($row = $membersResult->fetch_assoc()) {
            $members[] = [
                'user_id' => (int) ($row['id'] ?? 0),
                'username' => (string) ($row['username'] ?? ''),
                'name' => (string) ($row['name'] ?? ''),
                'profile_url' => family_format_logo_url($row['profile_url'] ?? null) ?? '',
                'country' => (string) ($row['country'] ?? ''),
                'role' => (string) ($row['role'] ?? 'member'),
                'sending_coins' => (float) ($row['sending_coins'] ?? 0.0),
                'joined_at' => $row['joined_at'] ?? null,
            ];
        }
        $membersStmt->close();

        if (($approvedFamily['role'] ?? 'member') === 'leader') {
            $requestStmt = $conn->prepare("
                SELECT
                    fr.id,
                    fr.status,
                    fr.requested_at,
                    fr.responded_at,
                    u.id AS user_id,
                    u.username,
                    u.name,
                    u.profile_url
                FROM family_requests fr
                JOIN users u ON u.id = fr.user_id
                WHERE fr.family_id = ?
                ORDER BY fr.requested_at DESC
            ");
            $requestStmt->bind_param('s', $familyId);
            $requestStmt->execute();
            $requestResult = $requestStmt->get_result();
            while ($row = $requestResult->fetch_assoc()) {
                $requests[] = [
                    'request_id' => (int) ($row['id'] ?? 0),
                    'status' => (string) ($row['status'] ?? 'pending'),
                    'requested_at' => $row['requested_at'] ?? null,
                    'responded_at' => $row['responded_at'] ?? null,
                    'user' => [
                        'user_id' => (int) ($row['user_id'] ?? 0),
                        'username' => (string) ($row['username'] ?? ''),
                        'name' => (string) ($row['name'] ?? ''),
                        'profile_url' => family_format_logo_url($row['profile_url'] ?? null) ?? '',
                    ],
                ];
            }
            $requestStmt->close();
        }
    }

    $pendingPayload = null;
    if ($pendingFamily) {
        $pendingPayload = [
            'family_id' => (int) ($pendingFamily['id'] ?? 0),
            'family_code' => (string) ($pendingFamily['family_id'] ?? ''),
            'name' => (string) ($pendingFamily['name'] ?? ''),
            'logo' => family_format_logo_url($pendingFamily['logo'] ?? null),
            'description' => (string) ($pendingFamily['description'] ?? ''),
            'approval_status' => (string) ($pendingFamily['approval_status'] ?? 'pending'),
            'rejection_reason' => $pendingFamily['rejection_reason'] ?? null,
            'created_at' => $pendingFamily['created_at'] ?? null,
            'updated_at' => $pendingFamily['updated_at'] ?? null,
        ];
    }

    echo json_encode([
        'status' => 'success',
        'message' => 'Family details retrieved successfully',
        'data' => [
            'is_family' => $familyPayload ? 1 : 0,
            'family' => $familyPayload,
            'members' => $members,
            'requests' => $requests,
            'pending_family' => $pendingPayload,
        ],
    ], JSON_PRETTY_PRINT);
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'status' => 'error',
        'message' => $e->getMessage(),
    ]);
}

$conn->close();
?>
