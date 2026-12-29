
<?php
/**
 * TAG MANAGEMENT API
 * Actions: add_tag, remove_tag, get_tags
 */

include 'config.php';

header('Content-Type: application/json');
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST");
header("Access-Control-Allow-Headers: Content-Type");

// 1. Capture Input
$input = json_decode(file_get_contents('php://input'), true);
$action = $input['action'] ?? $_POST['action'] ?? '';
$user_id = $input['user_id'] ?? $_POST['user_id'] ?? 0;
$tag_name = $input['tag_name'] ?? $_POST['tag_name'] ?? '';

if (empty($action)) {
    echo json_encode(["status" => "error", "message" => "Missing action"]);
    exit;
}

try {
    switch ($action) {
        case 'add_tag':
            // ✅ ADD TAG
            if ($user_id <= 0 || empty($tag_name)) {
                throw new Exception("User ID and Tag Text are required");
            }

            $check_user = $conn->prepare("SELECT id, unique_user_id, email FROM users WHERE id = ? LIMIT 1");
            $check_user->bind_param("i", $user_id);
            $check_user->execute();
            $user_row = $check_user->get_result()->fetch_assoc();
            if (!$user_row) {
                throw new Exception("User not found");
            }

            $tag_name = trim((string) $tag_name);

            $check_dup = $conn->prepare("SELECT id FROM user_tags WHERE user_id = ? AND tag_name = ?");
            $check_dup->bind_param("is", $user_id, $tag_name);
            $check_dup->execute();
            if ($check_dup->get_result()->num_rows > 0) {
                echo json_encode(["status" => "success", "message" => "Tag already exists"]);
                exit;
            }

            $stmt = $conn->prepare("INSERT INTO user_tags (user_id, tag_name) VALUES (?, ?)");
            $stmt->bind_param("is", $user_id, $tag_name);

            if ($stmt->execute()) {
                $mail_result = ['ok' => false];
                try {
                    require_once __DIR__ . '/account_status_mail.php';
                    $publicId = (string) ($user_row['unique_user_id'] ?: $user_row['id']);
                    $mail_result = sukoon_send_tag_added_email(
                        (string) ($user_row['email'] ?? ''),
                        $publicId,
                        [$tag_name]
                    );
                } catch (Throwable $mail_error) {
                    $mail_result = ['ok' => false, 'message' => $mail_error->getMessage()];
                }

                $message = 'Tag added successfully';
                if (!empty($mail_result['ok'])) {
                    $message .= '. Email sent to user Gmail.';
                } elseif (trim((string) ($user_row['email'] ?? '')) === '') {
                    $message .= '. User has no Gmail/email.';
                }

                echo json_encode([
                    "status" => "success",
                    "message" => $message,
                    "email_sent" => !empty($mail_result['ok']),
                ]);
            } else {
                throw new Exception("Database error");
            }
            break;

        case 'remove_tag':
            // ✅ REMOVE TAG
            if ($user_id <= 0 || empty($tag_name)) {
                throw new Exception("User ID and Tag Text are required");
            }

            $stmt = $conn->prepare("DELETE FROM user_tags WHERE user_id = ? AND tag_name = ?");
            $stmt->bind_param("is", $user_id, $tag_name);
            
            if ($stmt->execute()) {
                echo json_encode(["status" => "success", "message" => "Tag removed successfully"]);
            } else {
                throw new Exception("Database error");
            }
            break;

        case 'get_tags_admin':
            // ✅ GET TAGS (For Admin View)
            if ($user_id <= 0) {
                throw new Exception("User ID is required");
            }

            $stmt = $conn->prepare("SELECT id, tag_name, created_at FROM user_tags WHERE user_id = ? ORDER BY id DESC");
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $result = $stmt->get_result();

            $tags = [];
            while ($row = $result->fetch_assoc()) {
                $tags[] = $row;
            }

            echo json_encode(["status" => "success", "data" => $tags]);
            break;

        default:
            throw new Exception("Invalid action");
    }

} catch (Exception $e) {
    echo json_encode(["status" => "error", "message" => $e->getMessage()]);
}
?>







