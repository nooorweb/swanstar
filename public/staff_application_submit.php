<?php
/**
 * POST multipart — public Swan Star staff application submit.
 */
define('SKIP_SESSION', true);
include 'config.php';
require_once __DIR__ . '/staff_application_helper.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    staff_app_json(405, ['status' => 'error', 'message' => 'POST only']);
}

ensure_staff_applications_schema($conn);

$name = trim($_POST['applicant_name'] ?? $_POST['name'] ?? '');
$email = trim($_POST['applicant_email'] ?? $_POST['email'] ?? '');
$appUserId = trim($_POST['app_user_id'] ?? $_POST['id_number'] ?? '');
$country = trim($_POST['country'] ?? '');
$whatsapp = trim($_POST['whatsapp'] ?? '');
$role = trim($_POST['role_requested'] ?? $_POST['select_set'] ?? '');
$agree = $_POST['agree_rules'] ?? '';
$hadIssue = isset($_POST['had_form_issue']) ? (int) $_POST['had_form_issue'] : 0;
$issueDetails = trim($_POST['form_issue_details'] ?? '');

if ($name === '' || $email === '' || $appUserId === '' || $country === '' || $whatsapp === '' || $role === '') {
    staff_app_json(400, ['status' => 'error', 'message' => 'Please fill all required fields']);
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    staff_app_json(400, ['status' => 'error', 'message' => 'Please enter a valid Gmail or email address']);
}

if (!isset(STAFF_APP_ROLES[$role])) {
    staff_app_json(400, ['status' => 'error', 'message' => 'Please select a valid role']);
}

if ($agree !== '1' && $agree !== 'on' && $agree !== 'yes') {
    staff_app_json(400, ['status' => 'error', 'message' => 'You must agree to the administration rules']);
}

foreach (['id_front' => 'National ID front', 'id_back' => 'National ID back', 'photo_verification' => 'Photo verification'] as $field => $label) {
    if (!isset($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) {
        staff_app_json(400, ['status' => 'error', 'message' => $label . ' is required']);
    }
}

$conn->begin_transaction();
try {
    $stmt = $conn->prepare("
        INSERT INTO staff_applications
            (applicant_name, applicant_email, app_user_id, country, whatsapp, role_requested,
             id_front_path, id_back_path, photo_verification_path,
             had_form_issue, form_issue_details, status)
        VALUES (?, ?, ?, ?, ?, ?, '', '', '', ?, ?, 'pending')
    ");
    $stmt->bind_param('ssssssis', $name, $email, $appUserId, $country, $whatsapp, $role, $hadIssue, $issueDetails);
    $stmt->execute();
    $appId = (int) $stmt->insert_id;
    $stmt->close();

    $front = staff_app_save_upload($_FILES['id_front'], $appId, 'id_front');
    $back = staff_app_save_upload($_FILES['id_back'], $appId, 'id_back');
    $photo = staff_app_save_upload($_FILES['photo_verification'], $appId, 'photo_verification');

    $upd = $conn->prepare("
        UPDATE staff_applications
        SET id_front_path = ?, id_back_path = ?, photo_verification_path = ?
        WHERE id = ?
    ");
    $upd->bind_param('sssi', $front, $back, $photo, $appId);
    $upd->execute();
    $upd->close();

    $conn->commit();

    require_once __DIR__ . '/staff_app_mail.php';
    $mailResult = staff_app_send_submitted_email($email, $name);

    staff_app_json(200, [
        'status' => 'success',
        'message' => 'Your form has been submitted successfully and is currently under review. Our team will carefully verify the provided information. If any additional details are required, you will be contacted through the official channel. Thank you for your cooperation and patience.',
        'data' => [
            'application_id' => $appId,
            'status' => 'pending',
            'email_sent' => !empty($mailResult['ok']),
        ],
    ]);
} catch (Exception $e) {
    $conn->rollback();
    staff_app_json(500, ['status' => 'error', 'message' => $e->getMessage()]);
}
