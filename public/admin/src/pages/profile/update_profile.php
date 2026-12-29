<?php
session_start();
include '../../config.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../../../login/");
    exit();
}

$user_id = (int) $_SESSION['user_id'];
$username = trim($_POST['username'] ?? '');
$email = trim($_POST['email'] ?? '');
$password = $_POST['password'] ?? '';

if ($username === '') {
    echo "<script>alert('Username is required.'); window.location.href='profile.php';</script>";
    exit();
}

$hasEmail = false;
$colRes = $conn->query("SHOW COLUMNS FROM admins LIKE 'email'");
if ($colRes && $colRes->num_rows > 0) {
    $hasEmail = true;
}

$stmt = $conn->prepare("SELECT id FROM admins WHERE username = ? AND id != ?");
$stmt->bind_param('si', $username, $user_id);
$stmt->execute();
$exists = $stmt->get_result()->fetch_assoc();
$stmt->close();
if ($exists) {
    echo "<script>alert('Username already taken.'); window.location.href='profile.php';</script>";
    exit();
}

$ok = false;
$err = '';

if (trim($password) !== '') {
    $pwHash = password_hash($password, PASSWORD_DEFAULT);
    if ($hasEmail) {
        $stmt = $conn->prepare("UPDATE admins SET username = ?, email = ?, password = ? WHERE id = ?");
        $stmt->bind_param('sssi', $username, $email, $pwHash, $user_id);
    } else {
        $stmt = $conn->prepare("UPDATE admins SET username = ?, password = ? WHERE id = ?");
        $stmt->bind_param('ssi', $username, $pwHash, $user_id);
    }
} else {
    if ($hasEmail) {
        $stmt = $conn->prepare("UPDATE admins SET username = ?, email = ? WHERE id = ?");
        $stmt->bind_param('ssi', $username, $email, $user_id);
    } else {
        $stmt = $conn->prepare("UPDATE admins SET username = ? WHERE id = ?");
        $stmt->bind_param('si', $username, $user_id);
    }
}

if ($stmt->execute()) {
    if (isset($_SESSION['username'])) {
        $_SESSION['username'] = $username;
    }
    $stmt->close();
    echo "<script>alert('Profile updated successfully.'); window.location.href='profile.php';</script>";
    exit();
}

$err = $stmt->error;
$stmt->close();
echo "<script>alert('Error updating profile: " . addslashes($err) . "'); window.location.href='profile.php';</script>";
exit();
