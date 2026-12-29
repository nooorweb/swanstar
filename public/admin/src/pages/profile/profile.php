<?php
session_start();

include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../app_config.php';
include_once __DIR__ . '/../../function.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../../../login/');
    exit();
}

$user_id = (int) $_SESSION['user_id'];
$hasEmail = false;
$colRes = $conn->query("SHOW COLUMNS FROM admins LIKE 'email'");
if ($colRes && $colRes->num_rows > 0) {
    $hasEmail = true;
}

if ($hasEmail) {
    $stmt = $conn->prepare("SELECT username, email FROM admins WHERE id = ?");
} else {
    $stmt = $conn->prepare("SELECT username FROM admins WHERE id = ?");
}
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc() ?: [];
$stmt->close();

$username = (string) ($user['username'] ?? '');
$email = $hasEmail ? (string) ($user['email'] ?? '') : '';

head();
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Profile</title>
</head>

<body>

  <div class="card card-profile">
    <div class="card-body">
      <h1 class="mb-3">Admin Profile</h1>

      <form id="profileForm" method="POST" action="update_profile.php" autocomplete="off">
        <div class="row">
          <div class="mb-3 col-md-4 col-lg-4 col-sm-6">
            <label class="form-label">Username</label>
            <input type="text" name="username" class="form-control" value="<?php echo htmlspecialchars($username); ?>" disabled required>
          </div>

          <div class="mb-3 col-md-4 col-lg-4 col-sm-6">
            <label class="form-label">Email</label>
            <input type="email" name="email" class="form-control" value="<?php echo htmlspecialchars($email); ?>" <?php echo $hasEmail ? '' : 'placeholder="Optional"'; ?> disabled>
            <?php if (!$hasEmail): ?>
              <div class="form-text">Email field will be saved when available.</div>
            <?php endif; ?>
          </div>

          <div class="mb-3 col-md-4 col-lg-4 col-sm-6">
            <label class="form-label">New Password</label>
            <input type="password" name="password" class="form-control" placeholder="Leave empty to keep current password" disabled>
            <div class="form-text">Password will be saved encrypted.</div>
          </div>
          <div class="d-flex gap-2">
            <button type="button" id="editBtn" class="btn btn-primary text-white" onclick="enableEdit()">Edit</button>
            <button type="button" id="cancelBtn" class="btn btn-secondary d-none" onclick="cancelEdit()">Cancel</button>
            <button type="submit" id="updateBtn" class="btn btn-success d-none">Update</button>
          </div>
        </div>
      </form>
    </div>
  </div>

  <script>
    function enableEdit() {
      document.querySelectorAll('#profileForm input').forEach(i => i.disabled = false);
      document.getElementById('editBtn').classList.add('d-none');
      document.getElementById('cancelBtn').classList.remove('d-none');
      document.getElementById('updateBtn').classList.remove('d-none');
    }

    function cancelEdit() {
      document.querySelectorAll('#profileForm input').forEach(i => i.disabled = true);
      document.getElementById('editBtn').classList.remove('d-none');
      document.getElementById('cancelBtn').classList.add('d-none');
      document.getElementById('updateBtn').classList.add('d-none');
    }
  </script>

</body>

</html>
<?php
foot();
