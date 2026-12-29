<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';
require_once __DIR__ . '/../../../../broadcast_message_helper.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header('Location: ../../../login/');
    exit();
}

if (!check_access('broadcast_message_management')) {
    head();
    echo '<div class="alert alert-danger">You do not have permission to access Broadcast Message Management.</div>';
    foot();
    exit();
}

broadcast_message_ensure_schema($conn);

$adminUserId = (int) ($_SESSION['user_id'] ?? 0);
$message = '';
$messageType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $amount = max(0, (float) ($_POST['broadcast_message_coin_deduction'] ?? 0));
        broadcast_message_set_coin_deduction($conn, $amount, $adminUserId);
        $message = 'Broadcast message coin deduction updated successfully.';
    } catch (Exception $e) {
        $message = $e->getMessage();
        $messageType = 'danger';
    }
}

$currentDeduction = broadcast_message_get_coin_deduction($conn);
$broadcasts = broadcast_message_fetch_recent($conn, 100, 0, false);

head();
?>
<div class="main-panel">
  <div class="content-wrapper">
    <div class="row">
      <div class="col-12 grid-margin stretch-card">
        <div class="card">
          <div class="card-body">
            <h4 class="card-title"><i class="mdi mdi-broadcast text-primary"></i> Broadcast Message Management</h4>
            <p class="card-description">Set the gold coin deduction for user broadcast messages and review recent broadcasts.</p>

            <?php if ($message !== ''): ?>
              <div class="alert alert-<?php echo htmlspecialchars($messageType); ?>">
                <?php echo htmlspecialchars($message); ?>
              </div>
            <?php endif; ?>

            <form method="post" class="row g-3">
              <div class="col-md-4">
                <label class="form-label font-weight-bold">Broadcast Message Coin Deduction</label>
                <input type="number" step="0.01" min="0" name="broadcast_message_coin_deduction" class="form-control" value="<?php echo htmlspecialchars(number_format($currentDeduction, 2, '.', '')); ?>" required>
              </div>
              <div class="col-md-2 d-flex align-items-end">
                <button type="submit" class="btn btn-primary w-100">Save</button>
              </div>
            </form>
          </div>
        </div>
      </div>

      <div class="col-12 grid-margin stretch-card">
        <div class="card">
          <div class="card-body">
            <h4 class="card-title">Recent Broadcast Messages</h4>
            <div class="table-responsive">
              <table class="table table-striped">
                <thead>
                  <tr>
                    <th>ID</th>
                    <th>Sender</th>
                    <th>Message</th>
                    <th>Coins Deducted</th>
                    <th>Status</th>
                    <th>Created At</th>
                  </tr>
                </thead>
                <tbody>
                  <?php if (empty($broadcasts)): ?>
                    <tr><td colspan="6" class="text-center text-muted">No broadcast messages found.</td></tr>
                  <?php else: ?>
                    <?php foreach ($broadcasts as $broadcast): ?>
                      <tr>
                        <td><?php echo (int) ($broadcast['id'] ?? 0); ?></td>
                        <td>
                          <div class="font-weight-bold"><?php echo htmlspecialchars($broadcast['sender']['name'] ?: $broadcast['sender']['username'] ?: ('User #' . (int) ($broadcast['sender']['user_id'] ?? 0))); ?></div>
                          <small class="text-muted">User ID: <?php echo (int) ($broadcast['sender']['user_id'] ?? 0); ?></small>
                        </td>
                        <td style="max-width: 420px; white-space: normal;"><?php echo htmlspecialchars($broadcast['message'] ?? ''); ?></td>
                        <td><?php echo htmlspecialchars(number_format((float) ($broadcast['coins_deducted'] ?? 0), 2, '.', '')); ?></td>
                        <td><?php echo htmlspecialchars(ucfirst((string) ($broadcast['status'] ?? 'active'))); ?></td>
                        <td><?php echo htmlspecialchars((string) ($broadcast['created_at'] ?? '')); ?></td>
                      </tr>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>
<?php foot(); ?>

