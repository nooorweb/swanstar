<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';
require_once __DIR__ . '/../../../../cp_relationship_helper.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['user_id'])) {
    header('Location: ../../../login/');
    exit();
}
if (!check_access('cp_relationship_management')) {
    head();
    echo '<div class="alert alert-danger">No permission.</div>';
    foot();
    exit();
}

cp_rel_ensure_schema($conn);
$adminId = (int) ($_SESSION['user_id'] ?? 0);
$message = '';
$messageType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim((string) ($_POST['action'] ?? ''));
    try {
        if ($action === 'save_category') {
            $id = (int) ($_POST['id'] ?? 0);
            $name = trim((string) ($_POST['name'] ?? ''));
            $sort = (int) ($_POST['sort_order'] ?? 0);
            $active = (int) ($_POST['is_active'] ?? 1);
            if ($name === '') {
                throw new Exception('Category name required');
            }
            if ($id > 0) {
                $stmt = $conn->prepare('UPDATE cp_categories SET name=?, sort_order=?, is_active=?, updated_at=NOW() WHERE id=?');
                $stmt->bind_param('siii', $name, $sort, $active, $id);
            } else {
                $slug = strtolower(preg_replace('/[^a-z0-9]+/', '_', $name));
                $stmt = $conn->prepare('INSERT INTO cp_categories (slug, name, sort_order, is_active) VALUES (?,?,?,?)');
                $stmt->bind_param('ssii', $slug, $name, $sort, $active);
            }
            $stmt->execute();
            $stmt->close();
            $message = 'Category saved.';
        } elseif ($action === 'save_level') {
            $catId = (int) ($_POST['category_id'] ?? 0);
            $lvl = (int) ($_POST['level_number'] ?? 0);
            $name = trim((string) ($_POST['name'] ?? ''));
            $minVal = (float) ($_POST['min_cp_value'] ?? 0);
            $rewardType = trim((string) ($_POST['reward_type'] ?? 'none'));
            $rewardAmt = (float) ($_POST['reward_amount'] ?? 0);
            $levelId = (int) ($_POST['level_id'] ?? 0);
            if ($catId <= 0 || $lvl <= 0 || $name === '') {
                throw new Exception('Invalid level data');
            }
            if ($levelId > 0) {
                $stmt = $conn->prepare('UPDATE cp_levels SET level_number=?, name=?, min_cp_value=?, reward_type=?, reward_amount=? WHERE id=? AND category_id=?');
                $stmt->bind_param('isdsdii', $lvl, $name, $minVal, $rewardType, $rewardAmt, $levelId, $catId);
            } else {
                $stmt = $conn->prepare('INSERT INTO cp_levels (category_id, level_number, name, min_cp_value, reward_type, reward_amount) VALUES (?,?,?,?,?,?)');
                $stmt->bind_param('iisdsd', $catId, $lvl, $name, $minVal, $rewardType, $rewardAmt);
            }
            $stmt->execute();
            $stmt->close();
            $message = 'CP level saved.';
        } elseif ($action === 'assign_gift') {
            $catId = (int) ($_POST['category_id'] ?? 0);
            $giftId = (int) ($_POST['gift_id'] ?? 0);
            $mult = (float) ($_POST['cp_points_per_coin'] ?? 1);
            if ($catId <= 0 || $giftId <= 0) {
                throw new Exception('category_id and gift_id required');
            }
            $gchk = $conn->prepare("SELECT id FROM gifts WHERE id = ? AND is_active = 1 AND category = 'cp' LIMIT 1");
            $gchk->bind_param('i', $giftId);
            $gchk->execute();
            $gok = $gchk->get_result()->fetch_assoc();
            $gchk->close();
            if (!$gok) {
                throw new Exception('Only gifts in the CP category can be assigned. On the Gifting page, set category = CP.');
            }
            $deact = $conn->prepare('UPDATE cp_category_gifts SET is_active = 0 WHERE gift_id = ? AND category_id != ?');
            if ($deact) {
                $deact->bind_param('ii', $giftId, $catId);
                $deact->execute();
                $deact->close();
            }
            $stmt = $conn->prepare('INSERT INTO cp_category_gifts (category_id, gift_id, cp_points_per_coin) VALUES (?,?,?) ON DUPLICATE KEY UPDATE cp_points_per_coin=VALUES(cp_points_per_coin), is_active=1');
            $stmt->bind_param('iid', $catId, $giftId, $mult);
            $stmt->execute();
            $stmt->close();
            $message = 'Gift assigned to CP category.';
        } elseif ($action === 'remove_gift') {
            $id = (int) ($_POST['assign_id'] ?? 0);
            $conn->query("UPDATE cp_category_gifts SET is_active=0 WHERE id={$id}");
            $message = 'Gift removed from category.';
        }
    } catch (Exception $e) {
        $message = $e->getMessage();
        $messageType = 'danger';
    }
}

$categories = $conn->query('SELECT * FROM cp_categories ORDER BY sort_order, id')->fetch_all(MYSQLI_ASSOC);
$gifts = $conn->query("SELECT id, gift_name, gift_price, category FROM gifts WHERE is_active=1 AND category='cp' ORDER BY id DESC LIMIT 200")->fetch_all(MYSQLI_ASSOC);
$relationships = $conn->query("
    SELECT r.*, c.name AS category_name, ua.username AS user_a, ub.username AS user_b
    FROM cp_relationships r
    JOIN cp_categories c ON c.id=r.category_id
    JOIN users ua ON ua.id=r.user_a_id JOIN users ub ON ub.id=r.user_b_id
    ORDER BY r.updated_at DESC LIMIT 100
")->fetch_all(MYSQLI_ASSOC);

head();
?>
<div class="content-wrapper">
  <div class="page-header"><h3 class="page-title">CP Relationship Management</h3></div>
  <?php if ($message): ?><div class="alert alert-<?php echo $messageType; ?>"><?php echo htmlspecialchars($message); ?></div><?php endif; ?>

  <div class="row">
    <div class="col-md-6 grid-margin">
      <div class="card"><div class="card-body">
        <h4>Categories</h4>
        <table class="table table-sm"><thead><tr><th>Name</th><th>Sort</th><th>Active</th><th></th></tr></thead><tbody>
        <?php foreach ($categories as $c): ?>
        <tr>
          <form method="post"><input type="hidden" name="action" value="save_category"><input type="hidden" name="id" value="<?php echo (int)$c['id']; ?>">
          <td><input name="name" class="form-control form-control-sm" value="<?php echo htmlspecialchars($c['name']); ?>"></td>
          <td><input name="sort_order" type="number" class="form-control form-control-sm" value="<?php echo (int)$c['sort_order']; ?>"></td>
          <td><select name="is_active" class="form-control form-control-sm"><option value="1" <?php echo $c['is_active']?'selected':''; ?>>Yes</option><option value="0" <?php echo !$c['is_active']?'selected':''; ?>>No</option></select></td>
          <td><button class="btn btn-sm btn-primary">Save</button></form></td>
        </tr>
        <?php endforeach; ?>
        </tbody></table>
        <form method="post" class="mt-2"><input type="hidden" name="action" value="save_category">
          <div class="form-row"><div class="col"><input name="name" class="form-control" placeholder="New category"></div>
          <div class="col-auto"><button class="btn btn-success">Add</button></div></div>
        </form>
      </div></div>
    </div>

    <div class="col-md-6 grid-margin">
      <div class="card"><div class="card-body">
        <h4>CP Levels</h4>
        <form method="post" class="mb-3">
          <input type="hidden" name="action" value="save_level">
          <div class="form-row">
            <div class="col"><select name="category_id" class="form-control" required><?php foreach ($categories as $c) echo '<option value="'.(int)$c['id'].'">'.htmlspecialchars($c['name']).'</option>'; ?></select></div>
            <div class="col-2"><input name="level_number" type="number" class="form-control" placeholder="Lvl" required></div>
            <div class="col"><input name="name" class="form-control" placeholder="Level name" required></div>
          </div>
          <div class="form-row mt-2">
            <div class="col"><input name="min_cp_value" type="number" step="0.01" class="form-control" placeholder="Min CP value"></div>
            <div class="col"><select name="reward_type" class="form-control"><option value="none">No reward</option><option value="gold">Gold</option><option value="diamond">Diamond</option></select></div>
            <div class="col"><input name="reward_amount" type="number" step="0.01" class="form-control" placeholder="Reward amt"></div>
            <div class="col-auto"><button class="btn btn-primary">Add Level</button></div>
          </div>
        </form>
        <?php
        $lvls = $conn->query('SELECT l.*, c.name AS cat FROM cp_levels l JOIN cp_categories c ON c.id=l.category_id ORDER BY c.sort_order, l.level_number')->fetch_all(MYSQLI_ASSOC);
        ?>
        <table class="table table-sm"><thead><tr><th>Cat</th><th>Lvl</th><th>Name</th><th>Min CP</th><th>Reward</th></tr></thead><tbody>
        <?php foreach ($lvls as $l): ?>
          <tr><td><?php echo htmlspecialchars($l['cat']); ?></td><td><?php echo (int)$l['level_number']; ?></td><td><?php echo htmlspecialchars($l['name']); ?></td><td><?php echo $l['min_cp_value']; ?></td><td><?php echo $l['reward_type'].' '.$l['reward_amount']; ?></td></tr>
        <?php endforeach; ?>
        </tbody></table>
      </div></div>
    </div>
  </div>

  <div class="row">
    <div class="col-md-6 grid-margin">
      <div class="card"><div class="card-body">
        <h4>Assign CP Gifts <small class="text-muted">(only gifts with category = CP)</small></h4>
        <?php if (count($gifts) === 0): ?>
        <div class="alert alert-warning py-2">
          First add a gift on the <a href="<?php echo BASE_URL; ?>pages/profile/gifting.php">Gifting</a> page and
          set <strong>Category = CP (Couple/Relationship)</strong>. Then assign it here.
        </div>
        <?php endif; ?>
        <form method="post">
          <input type="hidden" name="action" value="assign_gift">
          <div class="form-row">
            <div class="col"><select name="category_id" class="form-control"><?php foreach ($categories as $c) echo '<option value="'.(int)$c['id'].'">'.htmlspecialchars($c['name']).'</option>'; ?></select></div>
            <div class="col"><select name="gift_id" class="form-control"><?php foreach ($gifts as $g) echo '<option value="'.(int)$g['id'].'">'.htmlspecialchars($g['gift_name']).' ('.$g['gift_price'].')</option>'; ?></select></div>
            <div class="col-2"><input name="cp_points_per_coin" type="number" step="0.01" value="1" class="form-control" title="CP points per coin"></div>
            <div class="col-auto"><button class="btn btn-primary">Assign</button></div>
          </div>
        </form>
        <?php $ag = $conn->query("SELECT cg.*, c.name AS cat, g.gift_name, g.category AS gift_category FROM cp_category_gifts cg JOIN cp_categories c ON c.id=cg.category_id JOIN gifts g ON g.id=cg.gift_id WHERE cg.is_active=1 ORDER BY cg.id DESC LIMIT 50")->fetch_all(MYSQLI_ASSOC); ?>
        <table class="table table-sm mt-3"><thead><tr><th>Category</th><th>Gift</th><th>Gift Cat</th><th>CP/coin</th><th></th></tr></thead><tbody>
        <?php foreach ($ag as $a): ?>
        <tr><td><?php echo htmlspecialchars($a['cat']); ?></td><td><?php echo htmlspecialchars($a['gift_name']); ?></td>
        <td><?php echo htmlspecialchars($a['gift_category'] ?? ''); ?><?php if (($a['gift_category'] ?? '') !== 'cp') echo ' <span class="text-danger">(not CP)</span>'; ?></td>
        <td><?php echo $a['cp_points_per_coin']; ?></td>
        <td><form method="post" style="display:inline"><input type="hidden" name="action" value="remove_gift"><input type="hidden" name="assign_id" value="<?php echo (int)$a['id']; ?>"><button class="btn btn-xs btn-danger btn-sm">Remove</button></form></td></tr>
        <?php endforeach; ?>
        </tbody></table>
      </div></div>
    </div>
    <div class="col-md-6 grid-margin">
      <div class="card"><div class="card-body">
        <h4>Active / Pending Relationships</h4>
        <p>Max <?php echo cp_rel_max_active(); ?> active per user. Partner must confirm.</p>
        <table class="table table-sm"><thead><tr><th>Users</th><th>Category</th><th>CP</th><th>Lvl</th><th>Status</th></tr></thead><tbody>
        <?php foreach ($relationships as $r): ?>
        <tr><td><?php echo htmlspecialchars($r['user_a'].' & '.$r['user_b']); ?></td><td><?php echo htmlspecialchars($r['category_name']); ?></td><td><?php echo $r['cp_value']; ?></td><td><?php echo (int)$r['current_level']; ?></td><td><?php echo $r['status']; ?></td></tr>
        <?php endforeach; ?>
        </tbody></table>
      </div></div>
    </div>
  </div>
</div>
<?php foot(); ?>
