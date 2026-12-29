<?php
include 'config.php';
require_once __DIR__ . '/unique_id_history_helpers.php';
require_once __DIR__ . '/referral_apply_helper.php';
require_once __DIR__ . '/user_album_helper.php';
require_once __DIR__ . '/user_profile_image_moderation_helper.php';
header('Content-Type: application/json');

$jsonIn = json_decode((string) file_get_contents('php://input'), true);
if (is_array($jsonIn)) {
    foreach ($jsonIn as $k => $v) {
        if (!isset($_POST[$k])) {
            $_POST[$k] = $v;
        }
    }
}

// ✅ Get user ID (accept users.id OR unique_user_id OR old unique from history)
$user_id = 0;
if (function_exists('unique_id_resolve_user_id')) {
    $user_id = unique_id_resolve_user_id($conn, $_POST['id'] ?? $_POST['user_id'] ?? '');
} elseif (function_exists('referral_resolve_user_id')) {
    $user_id = referral_resolve_user_id($conn, $_POST['id'] ?? $_POST['user_id'] ?? 0);
}

if ($user_id <= 0) {
    echo json_encode(["status" => "error", "message" => "Missing or invalid user ID"]);
    exit;
}

// ✅ Check if user exists
$check = $conn->prepare("SELECT * FROM users WHERE id = ?");
$check->bind_param("i", $user_id);
$check->execute();
$result = $check->get_result();

if ($result->num_rows === 0) {
    echo json_encode(["status" => "error", "message" => "User not found"]);
    exit;
}

// ✅ Handle Profile Image Upload
$profile_url = null;
$new_profile_absolute_path = null;
if (isset($_FILES['profile_image']) && !empty($_FILES['profile_image']['name'])) {
    $dpBan = user_profile_is_user_dp_banned($conn, $user_id);
    if ($dpBan['is_banned']) {
        echo json_encode(["status" => "error", "message" => "Your profile picture privileges have been suspended. You cannot upload a new profile picture."]);
        exit;
    }
    if ($_FILES['profile_image']['error'] === UPLOAD_ERR_OK) {
        $uploadResult = user_profile_store_upload($conn, $user_id, $_FILES['profile_image']);
        if (!$uploadResult['ok']) {
            echo json_encode(["status" => "error", "message" => $uploadResult['message']]);
            exit;
        }
        $profile_url = $uploadResult['path'];
        $new_profile_absolute_path = $uploadResult['absolute_path'];
    }
}

// ✅ Get input fields (optional)
$name = $_POST['name'] ?? '';
$email = $_POST['email'] ?? '';
$phone = $_POST['phone'] ?? '';
$country = $_POST['country'] ?? '';
$gender = $_POST['gender'] ?? '';
$dob = $_POST['dob'] ?? '';
$username = $_POST['username'] ?? '';
$password = $_POST['password'] ?? '';
$host = isset($_POST['host']) ? intval($_POST['host']) : null;
// Coin-seller flag is not a profile field. Client merchant=1 must not turn a normal user into a seller.

// ✅ Prepare update query dynamically (safe for quotes/special chars)
$update_fields = [];
$update_values = [];
$update_types = '';

function add_update_field(&$fields, &$values, &$types, $column, $value, $type = 's') {
    $fields[] = "$column = ?";
    $values[] = $value;
    $types .= $type;
}

if ($name !== '') add_update_field($update_fields, $update_values, $update_types, 'name', $name);
if ($email !== '') add_update_field($update_fields, $update_values, $update_types, 'email', $email);
if ($phone !== '') add_update_field($update_fields, $update_values, $update_types, 'phone', $phone);
if ($country !== '') add_update_field($update_fields, $update_values, $update_types, 'country', $country);
if ($gender !== '') add_update_field($update_fields, $update_values, $update_types, 'gender', $gender);
if ($dob !== '') add_update_field($update_fields, $update_values, $update_types, 'dob', $dob);
if ($username !== '') add_update_field($update_fields, $update_values, $update_types, 'username', $username);
if ($host !== null) add_update_field($update_fields, $update_values, $update_types, 'host', $host, 'i');

$currentUser = $conn->query("SELECT * FROM users WHERE id = $user_id limit 1");
$currentUser = $currentUser->fetch_assoc();
$albumUpdateRequested = user_album_request_present();
$albumNewFiles = [];
$previousAlbumPhotos = $currentUser['album_photos'] ?? null;
if ($albumUpdateRequested) {
    $albumResult = user_album_build_from_request($user_id, $previousAlbumPhotos);
    if (empty($albumResult['ok'])) {
        echo json_encode(["status" => "error", "message" => $albumResult['message'] ?? 'Invalid album photos']);
        exit;
    }
    $albumNewFiles = $albumResult['new_files'] ?? [];
    $albumJson = json_encode($albumResult['photos'] ?? [], JSON_UNESCAPED_SLASHES);
    if ($albumJson === false) {
        user_album_cleanup_new_files($albumNewFiles);
        echo json_encode(["status" => "error", "message" => "Failed to encode album photos"]);
        exit;
    }
    add_update_field($update_fields, $update_values, $update_types, 'album_photos', $albumJson);
}
$myReferralCode = $currentUser['my_referral_code'] ?? null;
if(empty($myReferralCode)){
    /* ---------- GENERATE MY REFERRAL CODE ---------- */
    do {
        $my_referral_code = strtoupper(substr(bin2hex(random_bytes(5)), 0, 8));
        $check = $conn->prepare("SELECT 1 FROM users WHERE my_referral_code = ?");
        $check->bind_param("s", $my_referral_code);
        $check->execute();
        $exists = $check->get_result()->num_rows;
    } while ($exists);

    add_update_field($update_fields, $update_values, $update_types, 'my_referral_code', $my_referral_code);
}

$inviteCodeIn = trim((string) ($_POST['user_referral_code'] ?? $_POST['invite_code'] ?? $_POST['referral_code'] ?? $_POST['code'] ?? ''));
$referralApplyResult = null;
if ($inviteCodeIn !== '') {
    $referralApplyResult = referral_apply_code($conn, $user_id, $inviteCodeIn);
}

// var_dump( $update_fields);
// die();

// ✅ Add profile URL if image was uploaded
if ($profile_url !== null) {
    add_update_field($update_fields, $update_values, $update_types, 'profile_url', $profile_url);
}

// ✅ Password update (hashed same as registration)
if (!empty($password)) {
    $pwHash = password_hash($password, PASSWORD_DEFAULT);
    add_update_field($update_fields, $update_values, $update_types, 'password', $pwHash);
}

if (empty($update_fields)) {
    if (is_array($referralApplyResult)) {
        $updated_user_result = $conn->query("SELECT * FROM users WHERE id = $user_id");
        $updated_user = $updated_user_result ? $updated_user_result->fetch_assoc() : [];
        if ($updated_user) {
            unset($updated_user['password'], $updated_user['admin_visible_password'], $updated_user['otp'], $updated_user['otp_expires_at'], $updated_user['remember_token']);
            unique_id_attach_display_fields($updated_user, $conn);
            if (!empty($updated_user['profile_url'])) {
                $updated_user['profile_url'] = mobile_absolutize_url($updated_user['profile_url']);
            }
            user_album_attach_to_user($conn, $updated_user);
        }
        echo json_encode([
            "status" => !empty($referralApplyResult['ok']) ? "success" : "error",
            "message" => $referralApplyResult['message'] ?? 'Invite code update',
            "user" => $updated_user,
            "invite" => [
                "status" => !empty($referralApplyResult['ok']) ? "success" : "error",
                "message" => $referralApplyResult['message'] ?? '',
                "coins_awarded" => (float) ($referralApplyResult['coins'] ?? 0),
            ],
        ]);
        exit;
    }
    echo json_encode(["status" => "error", "message" => "No fields provided to update"]);
    exit;
}

$update_sql = "UPDATE users SET " . implode(", ", $update_fields) . " WHERE id = ?";
$update_values[] = $user_id;
$update_types .= 'i';

$update_stmt = $conn->prepare($update_sql);
if (!$update_stmt) {
    user_album_cleanup_new_files($albumNewFiles);
    if ($new_profile_absolute_path) @unlink($new_profile_absolute_path);
    echo json_encode(["status" => "error", "message" => "Failed to prepare profile update: " . $conn->error]);
    exit;
}
$update_stmt->bind_param($update_types, ...$update_values);

if ($update_stmt->execute()) {
    // ✅ Get updated user data
    $updated_user_result = $conn->query("SELECT * FROM users WHERE id = $user_id");
    $updated_user = $updated_user_result->fetch_assoc();
    unset($updated_user['password'], $updated_user['admin_visible_password'], $updated_user['otp'], $updated_user['otp_expires_at'], $updated_user['remember_token']);
    unique_id_attach_display_fields($updated_user, $conn);
    if (!empty($updated_user['profile_url'])) {
        $updated_user['profile_url'] = mobile_absolutize_url($updated_user['profile_url']);
    }
    user_album_attach_to_user($conn, $updated_user);
    if ($albumUpdateRequested) {
        user_album_delete_removed_local_files($user_id, $previousAlbumPhotos, $albumResult['photos'] ?? []);
    }
    
    $payload = [
        "status" => "success",
        "message" => "Profile updated successfully",
        "user" => $updated_user
    ];
    if (is_array($referralApplyResult)) {
        $payload['invite'] = [
            'status' => !empty($referralApplyResult['ok']) ? 'success' : 'error',
            'message' => $referralApplyResult['message'] ?? '',
            'coins_awarded' => (float) ($referralApplyResult['coins'] ?? 0),
        ];
        if (empty($referralApplyResult['ok'])) {
            $payload['message'] = (string) $referralApplyResult['message'];
        }
    }
    echo json_encode($payload);
} else {
    user_album_cleanup_new_files($albumNewFiles);
    if ($new_profile_absolute_path) @unlink($new_profile_absolute_path);
    echo json_encode(["status" => "error", "message" => "Failed to update profile: " . $conn->error]);
}
?>
