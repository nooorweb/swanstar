<?php
/**
 * Change password for the currently logged-in admin account only.
 */
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

head();

$message = '';
$messageType = '';
$adminId = (int) ($_SESSION['user_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_admin_password'])) {
    $current = (string) ($_POST['current_password'] ?? '');
    $new = (string) ($_POST['new_password'] ?? '');
    $confirm = (string) ($_POST['confirm_password'] ?? '');

    if ($adminId <= 0) {
        $message = 'Not logged in.';
        $messageType = 'danger';
    } elseif ($current === '' || $new === '' || $confirm === '') {
        $message = 'Please fill all password fields.';
        $messageType = 'danger';
    } elseif (strlen($new) < 8) {
        $message = 'New password must be at least 8 characters.';
        $messageType = 'danger';
    } elseif ($new !== $confirm) {
        $message = 'New password and confirm password do not match.';
        $messageType = 'danger';
    } else {
        $stmt = $conn->prepare('SELECT id, password FROM admins WHERE id = ? LIMIT 1');
        if (!$stmt) {
            $message = 'Database error.';
            $messageType = 'danger';
        } else {
            $stmt->bind_param('i', $adminId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$row || !password_verify($current, (string) $row['password'])) {
                $message = 'Current password is incorrect.';
                $messageType = 'danger';
            } else {
                $hash = password_hash($new, PASSWORD_DEFAULT);
                $upd = $conn->prepare('UPDATE admins SET password = ? WHERE id = ?');
                if (!$upd) {
                    $message = 'Failed to update password.';
                    $messageType = 'danger';
                } else {
                    $upd->bind_param('si', $hash, $adminId);
                    if ($upd->execute()) {
                        $message = 'Admin password updated successfully. Use the new password next login.';
                        $messageType = 'success';
                        // Kill remember cookies so stolen sessions cannot stay open.
                        if (function_exists('admin_clear_remember_cookie')) {
                            admin_clear_remember_cookie($conn);
                        }
                        $_SESSION['admin_last_activity'] = time();
                    } else {
                        $message = 'Failed to save new password.';
                        $messageType = 'danger';
                    }
                    $upd->close();
                }
            }
        }
    }
}
?>

<h1 class="mb-3"><i class="mdi mdi-lock-reset"></i> Change Admin Password</h1>
<p class="text-muted">Ye sirf <strong>abhi logged-in admin account</strong> ka password change karta hai. App users / Password Centre alag hai.</p>

<?php if ($message !== ''): ?>
<div class="alert alert-<?php echo htmlspecialchars($messageType); ?>">
    <?php echo htmlspecialchars($message); ?>
</div>
<?php endif; ?>

<div class="card shadow-sm" style="max-width: 520px;">
    <div class="card-body">
        <form method="post" autocomplete="off">
            <input type="hidden" name="change_admin_password" value="1">
            <div class="mb-3">
                <label class="form-label">Current password</label>
                <input type="password" name="current_password" class="form-control" required minlength="4">
            </div>
            <div class="mb-3">
                <label class="form-label">New password</label>
                <input type="password" name="new_password" class="form-control" required minlength="8">
            </div>
            <div class="mb-3">
                <label class="form-label">Confirm new password</label>
                <input type="password" name="confirm_password" class="form-control" required minlength="8">
            </div>
            <button type="submit" class="btn btn-primary">
                <i class="mdi mdi-content-save"></i> Update Password
            </button>
        </form>
    </div>
</div>

<div class="alert alert-info mt-4">
    <strong>Security:</strong> Agar admin panel 10 minutes idle (bina use) rahe to auto logout ho jata hai.
</div>

<?php foot(); ?>
