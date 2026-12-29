<?php
include 'config.php';
require_once __DIR__ . '/agency_approval_helper.php';
agency_approval_ensure_schema($conn);

// ✅ Token validation
$headers = apache_request_headers();
$token = $headers['Authorization'] ?? '';

if ($token !== "Bearer $API_TOKEN") {
    echo json_encode(["status" => "error", "message" => "Unauthorized access"]);
    exit;
}

$user_id = $_POST['user_id'] ?? '';
$agency_name = $_POST['agency_name'] ?? '';

// ✅ Validate user_id
if (!$user_id) {
    echo json_encode(["status" => "error", "message" => "Missing user_id"]);
    exit;
}

// ✅ Function to generate unique 8-digit random code
function generateUniqueCode($conn) {
    do {
        $code = str_pad(rand(0, 99999999), 8, '0', STR_PAD_LEFT);
        $check = $conn->query("SELECT id FROM agencies WHERE agency_code='$code'");
        $taken = $check && $check->num_rows > 0;
        if (!$taken) {
            $pending = @$conn->query("SELECT id FROM agency_creation_requests WHERE agency_code='$code' AND status IN ('pending','pending_owner','pending_admin')");
            $taken = $pending && $pending->num_rows > 0;
        }
    } while ($taken);
    return $code;
}

// ✅ Check if record exists for this user_id
$check = $conn->query("SELECT * FROM agencies WHERE user_id='$user_id'");

if ($check->num_rows > 0) {
    // Record exists
    $existing = $check->fetch_assoc();

    // ✅ Case 1: Only user_id given, return data
    if (!$agency_name) {
        echo json_encode(["status" => "success", "message" => "User agency found", "agency" => $existing]);
        exit;
    }

    // ✅ Case 2: Name given and different, update it
    if ($existing['agency_name'] !== $agency_name) {
        $update = "UPDATE agencies SET agency_name='$agency_name' WHERE user_id='$user_id'";
        if ($conn->query($update)) {
            $updated = $conn->query("SELECT * FROM agencies WHERE user_id='$user_id'")->fetch_assoc();
            echo json_encode(["status" => "success", "message" => "Agency updated", "agency" => $updated]);
        } else {
            echo json_encode(["status" => "error", "message" => "Failed to update agency"]);
        }
    } else {
        // ✅ Case 3: Name same hai, kuch change nahi hua
        echo json_encode(["status" => "success", "message" => "Agency already up to date", "agency" => $existing]);
    }

} else {
    // ✅ Case 4: New user_id, create new record
    if (!$agency_name) {
        echo json_encode(["status" => "error", "message" => "Missing agency_name for new record"]);
        exit;
    }

    $agency_code = generateUniqueCode($conn);
    $createdBy = (int) ($_POST['created_by'] ?? $_POST['created_by_admin_id'] ?? $_POST['actor_user_id'] ?? $_POST['admin_id'] ?? $_POST['staff_user_id'] ?? 0);
    $createdByRole = strtolower(trim((string) ($_POST['created_by_role'] ?? $_POST['actor_role'] ?? $_POST['staff_role'] ?? '')));
    if ($createdBy > 0 && $createdBy !== (int) $user_id) {
        $queued = agency_queue_owner_approval($conn, [
            'user_id' => (int) $user_id,
            'agency_name' => $agency_name,
            'country' => $_POST['country'] ?? 'Global',
            'created_by' => $createdBy,
            'created_by_role' => $createdByRole,
            'agency_code' => $agency_code,
        ]);
        echo json_encode([
            'status' => $queued['ok'] ? 'success' : 'error',
            'message' => $queued['message'],
            'data' => $queued['data'],
            'pending' => true,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $insert = "INSERT INTO agencies (user_id, agency_name, agency_code) VALUES ('$user_id', '$agency_name', '$agency_code')";
    if ($conn->query($insert)) {
        $new = [
            "id" => $conn->insert_id,
            "user_id" => $user_id,
            "agency_name" => $agency_name,
            "agency_code" => $agency_code
        ];
        echo json_encode(["status" => "success", "message" => "New agency created", "agency" => $new]);
    } else {
        echo json_encode(["status" => "error", "message" => "Failed to insert agency"]);
    }
}
