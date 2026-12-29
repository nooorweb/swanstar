<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';
require_once __DIR__ . '/../../../../lucky_bag_helpers.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header('Location: ../../../login/');
    exit();
}

if (!lucky_bag_is_sukoon()) {
    head();
    echo '<div class="alert alert-warning">Lucky Bag management is only available on Sukoon.</div>';
    foot();
    exit();
}

lucky_bag_ensure_schema($conn);

$selectedBagId = trim((string) ($_GET['bag_id'] ?? ''));
$bags = [];
$claims = [];
try {
    $bags = lucky_bag_admin_list($conn, 100, 0);
    $claims = $selectedBagId !== '' ? lucky_bag_admin_claims($conn, $selectedBagId) : [];
} catch (Throwable $e) {
    head();
    echo '<div class="alert alert-danger">Could not load lucky bag history: ' . htmlspecialchars($e->getMessage()) . '</div>';
    foot();
    exit();
}

head();
?>
<div class="main-panel">
  <div class="content-wrapper">
    <div class="card">
      <div class="card-body">
        <h4 class="card-title"><i class="mdi mdi-gift text-warning"></i> Lucky Bag History (Sukoon)</h4>
        <p class="text-muted">Who sent a bag, when, and how much each user received — full claim log.</p>

        <div class="table-responsive mb-4">
          <table class="table table-striped table-sm">
            <thead>
              <tr>
                <th>Bag ID</th>
                <th>Type</th>
                <th>Room</th>
                <th>Sender</th>
                <th>Total</th>
                <th>Company 20%</th>
                <th>Remaining</th>
                <th>Status</th>
                <th>Started</th>
                <th>Expire</th>
                <th>Claims</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($bags as $b): ?>
              <tr>
                <td><code><?php echo htmlspecialchars($b['public_bag_id']); ?></code></td>
                <td><?php echo htmlspecialchars($b['bag_type'] ?? 'room'); ?></td>
                <td><?php echo (int) $b['room_id']; ?></td>
                <td><?php echo htmlspecialchars($b['sender_username'] ?? $b['owner_user_id']); ?></td>
                <td><?php echo number_format((float) $b['amount'], 0); ?> / <?php echo (int) $b['max_participants']; ?> pcs</td>
                <td><?php echo number_format((float) ($b['platform_retained'] ?? ((float) $b['amount'] * 0.2)), 0); ?></td>
                <td><?php echo number_format((float) ($b['remaining_coins'] ?? 0), 0); ?> / <?php echo (int) ($b['remaining_pieces'] ?? 0); ?></td>
                <td><span class="badge bg-<?php echo ($b['status'] ?? '') === 'active' ? 'success' : 'secondary'; ?>"><?php echo htmlspecialchars($b['status']); ?></span></td>
                <td><?php echo htmlspecialchars($b['started_at'] ?? ''); ?></td>
                <td><?php echo htmlspecialchars($b['expire_time'] ?? ''); ?></td>
                <td><?php echo (int) ($b['claims_count'] ?? 0); ?></td>
                <td><a class="btn btn-sm btn-outline-primary" href="?bag_id=<?php echo urlencode($b['public_bag_id']); ?>">Claims</a></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

        <?php if ($selectedBagId !== ''): ?>
        <h5>Claims for <code><?php echo htmlspecialchars($selectedBagId); ?></code></h5>
        <div class="table-responsive">
          <table class="table table-bordered table-sm">
            <thead>
              <tr>
                <th>User ID</th>
                <th>Username</th>
                <th>Coins Received</th>
                <th>Claimed At</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($claims)): ?>
              <tr><td colspan="4" class="text-muted">No claims yet.</td></tr>
              <?php else: foreach ($claims as $c): ?>
              <tr>
                <td><?php echo (int) ($c['unique_user_id'] ?? $c['user_id']); ?></td>
                <td><?php echo htmlspecialchars($c['username'] ?? ''); ?></td>
                <td><strong><?php echo number_format((float) $c['gold_awarded'], 2); ?></strong></td>
                <td><?php echo htmlspecialchars($c['claimed_at'] ?? $c['created_at'] ?? ''); ?></td>
              </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>
<?php foot(); ?>
