<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';
require_once __DIR__ . '/../../../../family_helper.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header('Location: ../../../login/');
    exit();
}

if (!check_access('family_level_management')) {
    head();
    echo '<div class="alert alert-danger">You do not have permission to access Family Levels.</div>';
    foot();
    exit();
}

family_ensure_schema($conn);

$adminUserId = (int) ($_SESSION['user_id'] ?? 0);
$message = '';
$messageType = 'success';

function family_levels_sync_all(mysqli $conn): void
{
    $result = $conn->query("SELECT family_id FROM families WHERE approval_status = 'approved'");
    if (!($result instanceof mysqli_result)) {
        return;
    }

    while ($row = $result->fetch_assoc()) {
        $familyId = (string) ($row['family_id'] ?? '');
        if ($familyId !== '') {
            family_sync_level($conn, $familyId);
        }
    }
}

function family_levels_has_overlap(mysqli $conn, float $minCoins, float $maxCoins, int $excludeId = 0): bool
{
    $sql = "
        SELECT id
        FROM family_levels
        WHERE is_active = 1
          AND NOT (? < min_coins OR ? > max_coins)
    ";

    if ($excludeId > 0) {
        $sql .= " AND id != ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('ddi', $maxCoins, $minCoins, $excludeId);
    } else {
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('dd', $maxCoins, $minCoins);
    }

    $stmt->execute();
    $result = $stmt->get_result();
    $hasOverlap = $result->num_rows > 0;
    $stmt->close();

    return $hasOverlap;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim((string) ($_POST['action'] ?? ''));

    try {
        if ($action === 'create' || $action === 'update') {
            $name = trim((string) ($_POST['name'] ?? ''));
            $minCoins = (float) ($_POST['min_coins'] ?? 0);
            $maxCoins = (float) ($_POST['max_coins'] ?? 0);
            $levelId = (int) ($_POST['level_id'] ?? 0);

            if ($name === '') {
                throw new Exception('Level name is required.');
            }
            if ($minCoins < 0 || $maxCoins < 0) {
                throw new Exception('Min and max coins must be zero or greater.');
            }
            if ($maxCoins < $minCoins) {
                throw new Exception('Max coins must be greater than or equal to min coins.');
            }
            if (family_levels_has_overlap($conn, $minCoins, $maxCoins, $action === 'update' ? $levelId : 0)) {
                throw new Exception('This range overlaps with another active family level.');
            }

            if ($action === 'create') {
                $nextLevelNumber = 1;
                $nextResult = $conn->query("SELECT COALESCE(MAX(level_number), 0) + 1 AS next_level_number FROM family_levels");
                if ($nextResult instanceof mysqli_result) {
                    $nextLevelNumber = (int) (($nextResult->fetch_assoc()['next_level_number'] ?? 1));
                }

                $stmt = $conn->prepare("
                    INSERT INTO family_levels (level_number, name, min_coins, max_coins, is_active, created_by, updated_by)
                    VALUES (?, ?, ?, ?, 1, ?, ?)
                ");
                $stmt->bind_param('isddii', $nextLevelNumber, $name, $minCoins, $maxCoins, $adminUserId, $adminUserId);
                $stmt->execute();
                $stmt->close();
                $message = 'Family level created successfully.';
            } else {
                if ($levelId <= 0) {
                    throw new Exception('Invalid level selected for update.');
                }
                $stmt = $conn->prepare("
                    UPDATE family_levels
                    SET name = ?, min_coins = ?, max_coins = ?, updated_by = ?, updated_at = NOW()
                    WHERE id = ?
                ");
                $stmt->bind_param('sddii', $name, $minCoins, $maxCoins, $adminUserId, $levelId);
                $stmt->execute();
                $stmt->close();
                $message = 'Family level updated successfully.';
            }

            family_levels_sync_all($conn);
        } elseif ($action === 'toggle_active') {
            $levelId = (int) ($_POST['level_id'] ?? 0);
            $newState = (int) ($_POST['new_state'] ?? 0);
            if ($levelId <= 0) {
                throw new Exception('Invalid level selected.');
            }

            $stmt = $conn->prepare("
                UPDATE family_levels
                SET is_active = ?, updated_by = ?, updated_at = NOW()
                WHERE id = ?
            ");
            $stmt->bind_param('iii', $newState, $adminUserId, $levelId);
            $stmt->execute();
            $stmt->close();

            family_levels_sync_all($conn);
            $message = $newState === 1 ? 'Family level activated successfully.' : 'Family level disabled successfully.';
        } else {
            throw new Exception('Unsupported action.');
        }
    } catch (Exception $e) {
        $message = $e->getMessage();
        $messageType = 'danger';
    }
}

$levels = [];
$levelResult = $conn->query("
    SELECT id, level_number, name, min_coins, max_coins, is_active, created_at, updated_at
    FROM family_levels
    ORDER BY level_number ASC, id ASC
");
if ($levelResult instanceof mysqli_result) {
    while ($row = $levelResult->fetch_assoc()) {
        $levels[] = $row;
    }
}

head();
?>

<h1 class="mb-4">Family Levels</h1>

<?php if ($message !== '') { ?>
    <div class="alert alert-<?php echo htmlspecialchars($messageType, ENT_QUOTES, 'UTF-8'); ?>">
        <?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?>
    </div>
<?php } ?>

<div class="row g-4">
    <div class="col-lg-4">
        <div class="card shadow-sm">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0">Add Family Level</h5>
            </div>
            <div class="card-body">
                <form method="post">
                    <input type="hidden" name="action" value="create">
                    <div class="mb-3">
                        <label class="form-label"><strong>Level Name</strong></label>
                        <input type="text" name="name" class="form-control" placeholder="Level 1" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label"><strong>Min Coins</strong></label>
                        <input type="number" step="0.01" min="0" name="min_coins" class="form-control" placeholder="0" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label"><strong>Max Coins</strong></label>
                        <input type="number" step="0.01" min="0" name="max_coins" class="form-control" placeholder="100000" required>
                    </div>
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="fa fa-plus me-1"></i> Add Level
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card shadow-sm">
            <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center">
                <h5 class="mb-0">Configured Levels</h5>
                <span class="badge bg-light text-dark"><?php echo number_format(count($levels)); ?> levels</span>
            </div>
            <div class="card-body">
                <?php if (empty($levels)) { ?>
                    <div class="alert alert-info mb-0">No family levels yet.</div>
                <?php } else { ?>
                    <div class="table-responsive">
                        <table class="table table-bordered align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th>#</th>
                                    <th>Name</th>
                                    <th>Min Coins</th>
                                    <th>Max Coins</th>
                                    <th>Status</th>
                                    <th style="min-width: 260px;">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($levels as $level) { ?>
                                    <tr>
                                        <td><?php echo (int) $level['level_number']; ?></td>
                                        <td><?php echo htmlspecialchars((string) $level['name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?php echo number_format((float) $level['min_coins'], 2); ?></td>
                                        <td><?php echo number_format((float) $level['max_coins'], 2); ?></td>
                                        <td>
                                            <?php if ((int) $level['is_active'] === 1) { ?>
                                                <span class="badge bg-success">Active</span>
                                            <?php } else { ?>
                                                <span class="badge bg-secondary">Disabled</span>
                                            <?php } ?>
                                        </td>
                                        <td>
                                            <form method="post" class="row g-2 align-items-end mb-2">
                                                <input type="hidden" name="action" value="update">
                                                <input type="hidden" name="level_id" value="<?php echo (int) $level['id']; ?>">
                                                <div class="col-md-4">
                                                    <input type="text" name="name" class="form-control form-control-sm" value="<?php echo htmlspecialchars((string) $level['name'], ENT_QUOTES, 'UTF-8'); ?>" required>
                                                </div>
                                                <div class="col-md-3">
                                                    <input type="number" step="0.01" min="0" name="min_coins" class="form-control form-control-sm" value="<?php echo htmlspecialchars((string) $level['min_coins'], ENT_QUOTES, 'UTF-8'); ?>" required>
                                                </div>
                                                <div class="col-md-3">
                                                    <input type="number" step="0.01" min="0" name="max_coins" class="form-control form-control-sm" value="<?php echo htmlspecialchars((string) $level['max_coins'], ENT_QUOTES, 'UTF-8'); ?>" required>
                                                </div>
                                                <div class="col-md-2">
                                                    <button type="submit" class="btn btn-sm btn-outline-primary w-100">Save</button>
                                                </div>
                                            </form>
                                            <form method="post" class="d-inline">
                                                <input type="hidden" name="action" value="toggle_active">
                                                <input type="hidden" name="level_id" value="<?php echo (int) $level['id']; ?>">
                                                <input type="hidden" name="new_state" value="<?php echo (int) $level['is_active'] === 1 ? 0 : 1; ?>">
                                                <button type="submit" class="btn btn-sm <?php echo (int) $level['is_active'] === 1 ? 'btn-outline-danger' : 'btn-outline-success'; ?>">
                                                    <?php echo (int) $level['is_active'] === 1 ? 'Disable' : 'Activate'; ?>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php } ?>
                            </tbody>
                        </table>
                    </div>
                <?php } ?>
            </div>
        </div>
    </div>
</div>

<?php foot(); ?>
