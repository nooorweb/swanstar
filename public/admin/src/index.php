<?php
// database connection
include_once 'config.php';
include_once 'function.php';
require_once __DIR__ . '/i18n_helper.php';
require_once __DIR__ . '/../../api_cache_helper.php';
// session already started in config.php

if (!isset($_SESSION['user_id']) && $conn instanceof mysqli) {
    admin_try_remember_login($conn);
}

// If already logged in, redirect
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login/");
    exit();
}

require_once __DIR__ . '/../../room_weekly_level_helper.php';
$weeklyRewardOn = rwl_weekly_reward_enabled($conn);
$weeklyRewardSaved = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string) ($_POST['action'] ?? '') === 'toggle_weekly_reward') {
    if (!admin_is_super_admin()) {
        http_response_code(403);
        exit('Only the app admin can change the weekly reward.');
    }
    $turnOn = (string) ($_POST['weekly_reward_enabled'] ?? '0') === '1';
    rwl_set_weekly_reward_enabled($conn, $turnOn);
    header('Location: index.php?weekly_reward=saved');
    exit();
}
if ((string) ($_GET['weekly_reward'] ?? '') === 'saved') {
    $weeklyRewardSaved = true;
    $weeklyRewardOn = rwl_weekly_reward_enabled($conn);
}

// Disable cache so the back button does not restore this page
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

// Get statistics
$stats = [];

function dashboard_table_exists(mysqli $conn, string $table): bool
{
    $safeTable = $conn->real_escape_string($table);
    $result = $conn->query("SHOW TABLES LIKE '{$safeTable}'");
    return $result && $result->num_rows > 0;
}

function dashboard_number($value, int $decimals = 0): string
{
    return number_format((float) ($value ?? 0), $decimals);
}

$dashboardCountKey = api_cache_key('admin_dash_counts', ['host' => $_SERVER['HTTP_HOST'] ?? '']);
$cachedDashCounts = api_cache_get($dashboardCountKey);
if (is_array($cachedDashCounts)) {
    $stats = $cachedDashCounts;
} else {

// Total Users
$result = $conn->query("SELECT COUNT(*) as total FROM users");
$stats['total_users'] = $result->fetch_assoc()['total'];

// Total Rooms
$result = $conn->query("SELECT COUNT(*) as total FROM rooms");
$stats['total_rooms'] = $result->fetch_assoc()['total'];

// Active Rooms (open status)
$result = $conn->query("SELECT COUNT(*) as total FROM rooms WHERE status = 'open'");
$stats['active_rooms'] = $result->fetch_assoc()['total'];

// Total Messages
$result = $conn->query("SELECT COUNT(*) as total FROM room_messages");
$stats['total_messages'] = $result->fetch_assoc()['total'];

// Total Agencies
$result = $conn->query("SELECT COUNT(*) as total FROM agencies");
$stats['total_agencies'] = $result->fetch_assoc()['total'];

// Total Banners
$result = $conn->query("SELECT COUNT(*) as total FROM banners");
$stats['total_banners'] = $result->fetch_assoc()['total'];

// Total Admin Messages
$result = $conn->query("SELECT COUNT(*) as total FROM admin_messages");
$stats['total_admin_messages'] = $result->fetch_assoc()['total'];

// Total Coin Transactions
$result = $conn->query("SELECT COUNT(*) as total FROM coin_transactions");
$stats['total_coin_transactions'] = $result->fetch_assoc()['total'];

    api_cache_set($dashboardCountKey, $stats, 45);
}

// Lucky Gift Winning Statistics
$lucky_gift_table_exists = dashboard_table_exists($conn, 'lucky_gift_spins');
$lucky_gift_stats = [
    'total_spins' => 0,
    'total_wins' => 0,
    'total_losses' => 0,
    'total_spent' => 0,
    'total_win_coins' => 0,
    'highest_win' => 0,
    'today_spins' => 0,
    'today_wins' => 0,
    'today_losses' => 0,
    'today_spent' => 0,
    'today_win_coins' => 0,
    'today_highest_win' => 0,
];
$recent_lucky_wins = [];

if ($lucky_gift_table_exists) {
    $result = $conn->query("
        SELECT
            COUNT(*) AS total_spins,
            SUM(CASE WHEN multiplier > 0 THEN 1 ELSE 0 END) AS total_wins,
            SUM(CASE WHEN multiplier = 0 THEN 1 ELSE 0 END) AS total_losses,
            COALESCE(SUM(gift_price), 0) AS total_spent,
            COALESCE(SUM(win_coins), 0) AS total_win_coins,
            COALESCE(MAX(win_coins), 0) AS highest_win
        FROM lucky_gift_spins
    ");
    if ($result && ($row = $result->fetch_assoc())) {
        $lucky_gift_stats = array_merge($lucky_gift_stats, $row);
    }

    $result = $conn->query("
        SELECT
            COUNT(*) AS today_spins,
            SUM(CASE WHEN multiplier > 0 THEN 1 ELSE 0 END) AS today_wins,
            SUM(CASE WHEN multiplier = 0 THEN 1 ELSE 0 END) AS today_losses,
            COALESCE(SUM(gift_price), 0) AS today_spent,
            COALESCE(SUM(win_coins), 0) AS today_win_coins,
            COALESCE(MAX(win_coins), 0) AS today_highest_win
        FROM lucky_gift_spins
        WHERE spin_date >= CURDATE() AND spin_date < CURDATE() + INTERVAL 1 DAY
    ");
    if ($result && ($row = $result->fetch_assoc())) {
        $lucky_gift_stats = array_merge($lucky_gift_stats, $row);
    }

    $result = $conn->query("
        SELECT
            lgs.id,
            lgs.sender_id,
            lgs.receiver_id,
            lgs.gift_price,
            lgs.multiplier,
            lgs.win_coins,
            lgs.mode,
            lgs.spin_date,
            sender.username AS sender_username,
            receiver.username AS receiver_username
        FROM lucky_gift_spins lgs
        LEFT JOIN users sender ON sender.id = lgs.sender_id
        LEFT JOIN users receiver ON receiver.id = lgs.receiver_id
        WHERE lgs.multiplier > 0
        ORDER BY lgs.spin_date DESC
        LIMIT 10
    ");
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $recent_lucky_wins[] = $row;
        }
    }
}

$lucky_win_rate = ((int) $lucky_gift_stats['total_spins'] > 0)
    ? (((int) $lucky_gift_stats['total_wins'] / (int) $lucky_gift_stats['total_spins']) * 100)
    : 0;
$lucky_today_win_rate = ((int) $lucky_gift_stats['today_spins'] > 0)
    ? (((int) $lucky_gift_stats['today_wins'] / (int) $lucky_gift_stats['today_spins']) * 100)
    : 0;

// Get data for charts
$charts = [];

// Users registration by month
$result = $conn->query("
    SELECT DATE_FORMAT(created_at, '%Y-%m') as month, COUNT(*) as count 
    FROM users 
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
    GROUP BY DATE_FORMAT(created_at, '%Y-%m')
    ORDER BY month
");
$users_by_month = [];
while ($row = $result->fetch_assoc()) {
    $users_by_month[] = $row;
}

// Room creation by month
$result = $conn->query("
    SELECT DATE_FORMAT(created_at, '%Y-%m') as month, COUNT(*) as count 
    FROM rooms 
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
    GROUP BY DATE_FORMAT(created_at, '%Y-%m')
    ORDER BY month
");
$rooms_by_month = [];
while ($row = $result->fetch_assoc()) {
    $rooms_by_month[] = $row;
}

// Messages by month
$result = $conn->query("
    SELECT DATE_FORMAT(created_at, '%Y-%m') as month, COUNT(*) as count 
    FROM room_messages 
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
    GROUP BY DATE_FORMAT(created_at, '%Y-%m')
    ORDER BY month
");
$messages_by_month = [];
while ($row = $result->fetch_assoc()) {
    $messages_by_month[] = $row;
}

// Room status distribution
$result = $conn->query("SELECT status, COUNT(*) as count FROM rooms GROUP BY status");
$room_status = [];
while ($row = $result->fetch_assoc()) {
    $room_status[] = $row;
}

// User country distribution
$result = $conn->query("SELECT country, COUNT(*) as count FROM users WHERE country IS NOT NULL AND country != '' GROUP BY country ORDER BY count DESC LIMIT 8");
$user_countries = [];
while ($row = $result->fetch_assoc()) {
    $user_countries[] = $row;
}

// Daily activity (last 7 days)
$result = $conn->query("
    SELECT DATE(created_at) as date, COUNT(*) as count 
    FROM room_messages 
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
    GROUP BY DATE(created_at)
    ORDER BY date
");
$daily_activity = [];
while ($row = $result->fetch_assoc()) {
    $daily_activity[] = $row;
}

// Get recent users
$recent_users = [];
$result = $conn->query("SELECT id, username, email, country, created_at FROM users ORDER BY created_at DESC LIMIT 10");
while ($row = $result->fetch_assoc()) {
    $recent_users[] = $row;
}

// Get recent rooms
$recent_rooms = [];
$result = $conn->query("SELECT r.id, r.name, r.room_code, u.username as creator, r.created_at, r.status 
                       FROM rooms r 
                       JOIN users u ON r.creator_id = u.id 
                       ORDER BY r.created_at DESC LIMIT 10");
while ($row = $result->fetch_assoc()) {
    $recent_rooms[] = $row;
}

// Get recent messages
$recent_messages = [];
$result = $conn->query("SELECT rm.id, r.name as room_name, u.username, rm.message, rm.created_at 
                       FROM room_messages rm 
                       JOIN rooms r ON rm.room_id = r.id 
                       JOIN users u ON rm.user_id = u.id 
                       ORDER BY rm.created_at DESC LIMIT 10");
while ($row = $result->fetch_assoc()) {
    $recent_messages[] = $row;
}

// Get system status
$system_status = [];
$result = $conn->query("SHOW STATUS LIKE 'Threads_connected'");
$system_status['threads_connected'] = $result->fetch_assoc()['Value'];

$result = $conn->query("SHOW STATUS LIKE 'Uptime'");
$uptime_seconds = $result->fetch_assoc()['Value'];
$system_status['uptime'] = gmdate("H:i:s", $uptime_seconds);

head();
?>

<div class="container-fluid mt-3 mt-md-4 px-2 px-md-3">
    <!-- Welcome Section -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card admin-dash-hero text-white">
                <div class="card-body">
                    <h2 class="mb-0">
                        <?php echo t('Welcome to'); ?> <span class="text-warning"><?php echo htmlspecialchars(admin_resolve_app_name()); ?></span> <?php echo t('Admin'); ?>
                    </h2>
                    <p><?php echo t('System overview and quick analytics'); ?></p>
                </div>
            </div>
        </div>
    </div>

    <?php if (admin_is_super_admin()): ?>
    <div class="row mb-4">
        <div class="col-12">
            <div class="card shadow h-100">
                <div class="card-body d-flex flex-wrap align-items-center justify-content-between">
                    <div class="mr-3">
                        <h5 class="mb-1 font-weight-bold">
                            <i class="mdi mdi-gift"></i> Weekly Room Reward
                        </h5>
                        <div class="text-muted small mb-0">
                            10% gold paid to room owners every Monday.
                            <?php if ($weeklyRewardOn): ?>
                                Payouts are <strong class="text-success">on</strong>.
                            <?php else: ?>
                                Payouts are <strong class="text-danger">paused</strong>. Turn this back on to pay the unpaid week on the next run.
                            <?php endif; ?>
                        </div>
                        <?php if ($weeklyRewardSaved): ?>
                            <div class="small text-success mt-1">Saved.</div>
                        <?php endif; ?>
                    </div>
                    <form method="post" class="mb-0">
                        <input type="hidden" name="action" value="toggle_weekly_reward">
                        <input type="hidden" name="weekly_reward_enabled" value="0">
                        <div class="form-check form-switch d-flex align-items-center mb-0">
                            <input class="form-check-input" type="checkbox" role="switch" id="weeklyRewardSwitch"
                                name="weekly_reward_enabled" value="1"
                                style="width: 3.2em; height: 1.6em;"
                                <?php echo $weeklyRewardOn ? 'checked' : ''; ?>
                                onchange="this.form.submit()">
                            <label class="form-check-label ms-2 ml-2 font-weight-bold" for="weeklyRewardSwitch">
                                <?php echo $weeklyRewardOn ? 'On' : 'Off'; ?>
                            </label>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Statistics Cards -->
    <div class="row mb-4">
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card admin-stat-card stat-primary h-100">
                <div class="card-body">
                    <div class="d-flex align-items-center justify-content-between">
                        <div>
                            <div class="stat-label">Total Users</div>
                            <div class="stat-value"><?php echo $stats['total_users']; ?></div>
                        </div>
                        <div class="stat-icon"><i class="mdi mdi-account-multiple"></i></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card admin-stat-card stat-success h-100">
                <div class="card-body">
                    <div class="d-flex align-items-center justify-content-between">
                        <div>
                            <div class="stat-label">Total Rooms</div>
                            <div class="stat-value"><?php echo $stats['total_rooms']; ?></div>
                        </div>
                        <div class="stat-icon"><i class="mdi mdi-door-open"></i></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card admin-stat-card stat-info h-100">
                <div class="card-body">
                    <div class="d-flex align-items-center justify-content-between">
                        <div>
                            <div class="stat-label">Active Rooms</div>
                            <div class="stat-value"><?php echo $stats['active_rooms']; ?></div>
                        </div>
                        <div class="stat-icon"><i class="mdi mdi-comment-multiple"></i></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card admin-stat-card stat-warning h-100">
                <div class="card-body">
                    <div class="d-flex align-items-center justify-content-between">
                        <div>
                            <div class="stat-label">Total Messages</div>
                            <div class="stat-value"><?php echo $stats['total_messages']; ?></div>
                        </div>
                        <div class="stat-icon"><i class="mdi mdi-email"></i></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Additional Stats Row -->
    <div class="row mb-4">
        <div class="col-xl-3 col-md-4 mb-4">
            <div class="card admin-stat-card stat-secondary h-100">
                <div class="card-body">
                    <div class="d-flex align-items-center justify-content-between">
                        <div>
                            <div class="stat-label">Agencies</div>
                            <div class="stat-value"><?php echo $stats['total_agencies']; ?></div>
                        </div>
                        <div class="stat-icon"><i class="mdi mdi-office-building"></i></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-4 mb-4">
            <div class="card admin-stat-card stat-dark h-100">
                <div class="card-body">
                    <div class="d-flex align-items-center justify-content-between">
                        <div>
                            <div class="stat-label">Banners</div>
                            <div class="stat-value"><?php echo $stats['total_banners']; ?></div>
                        </div>
                        <div class="stat-icon"><i class="mdi mdi-image"></i></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-4 mb-4">
            <div class="card admin-stat-card stat-danger h-100">
                <div class="card-body">
                    <div class="d-flex align-items-center justify-content-between">
                        <div>
                            <div class="stat-label">Admin Messages</div>
                            <div class="stat-value"><?php echo $stats['total_admin_messages']; ?></div>
                        </div>
                        <div class="stat-icon"><i class="mdi mdi-bullhorn"></i></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-4 mb-4">
            <div class="card admin-stat-card stat-info h-100">
                <div class="card-body">
                    <div class="d-flex align-items-center justify-content-between">
                        <div>
                            <div class="stat-label">Coin Transactions</div>
                            <div class="stat-value"><?php echo $stats['total_coin_transactions']; ?></div>
                        </div>
                        <div class="stat-icon"><i class="mdi mdi-database"></i></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Lucky Gift Stats -->
    <div class="row mb-4">
        <div class="col-12 mb-3">
            <div class="card shadow border-left-warning">
                <div class="card-body d-flex flex-wrap align-items-center justify-content-between">
                    <div>
                        <h5 class="mb-1 font-weight-bold text-warning">
                            <i class="mdi mdi-trophy"></i> Lucky Gift Winning Dashboard
                        </h5>
                        <div class="text-muted small">
                            <?php echo $lucky_gift_table_exists ? 'Live lucky gift spin, win, loss, and payout statistics.' : 'Lucky gift spin table is not available yet.'; ?>
                        </div>
                    </div>
                    <div class="text-right">
                        <div class="small text-muted">All Time Win Rate</div>
                        <div class="h4 mb-0 font-weight-bold text-success"><?php echo dashboard_number($lucky_win_rate, 2); ?>%</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-primary shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">Lucky Spins</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo dashboard_number($lucky_gift_stats['total_spins']); ?></div>
                            <div class="small text-muted">Today: <?php echo dashboard_number($lucky_gift_stats['today_spins']); ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="mdi mdi-refresh mdi-36px text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-success shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Wins / Losses</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                <?php echo dashboard_number($lucky_gift_stats['total_wins']); ?> / <?php echo dashboard_number($lucky_gift_stats['total_losses']); ?>
                            </div>
                            <div class="small text-muted">Today rate: <?php echo dashboard_number($lucky_today_win_rate, 2); ?>%</div>
                        </div>
                        <div class="col-auto">
                            <i class="mdi mdi-chart-pie mdi-36px text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-warning shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">Win Coins Paid</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo dashboard_number($lucky_gift_stats['total_win_coins'], 2); ?></div>
                            <div class="small text-muted">Today: <?php echo dashboard_number($lucky_gift_stats['today_win_coins'], 2); ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="mdi mdi-coin mdi-36px text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-danger shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-danger text-uppercase mb-1">Highest Win</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo dashboard_number($lucky_gift_stats['highest_win'], 2); ?></div>
                            <div class="small text-muted">Today: <?php echo dashboard_number($lucky_gift_stats['today_highest_win'], 2); ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="mdi mdi-crown mdi-36px text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-4 col-md-6 mb-4">
            <div class="card border-left-info shadow h-100 py-2">
                <div class="card-body">
                    <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Gift Coins Spent</div>
                    <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo dashboard_number($lucky_gift_stats['total_spent'], 2); ?></div>
                    <div class="small text-muted">Today: <?php echo dashboard_number($lucky_gift_stats['today_spent'], 2); ?></div>
                </div>
            </div>
        </div>

        <div class="col-xl-8 col-md-6 mb-4">
            <div class="card shadow h-100">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-warning">Recent Lucky Gift Wins</h6>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>Sender</th>
                                    <th>Receiver</th>
                                    <th>Gift</th>
                                    <th>Multiplier</th>
                                    <th>Won</th>
                                    <th>Time</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($recent_lucky_wins)): ?>
                                    <tr>
                                        <td colspan="6" class="text-center text-muted">No lucky gift wins found.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($recent_lucky_wins as $win): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($win['sender_username'] ?: ('User #' . $win['sender_id'])); ?></td>
                                            <td><?php echo htmlspecialchars($win['receiver_username'] ?: ('User #' . $win['receiver_id'])); ?></td>
                                            <td><?php echo dashboard_number($win['gift_price'], 2); ?></td>
                                            <td><span class="badge badge-warning"><?php echo (int) $win['multiplier']; ?>x</span></td>
                                            <td class="font-weight-bold text-success"><?php echo dashboard_number($win['win_coins'], 2); ?></td>
                                            <td><?php echo date('M j, H:i', strtotime($win['spin_date'])); ?></td>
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

    <!-- Charts Section -->
    <div class="row mb-4">
        <!-- User Growth Chart -->
        <div class="col-xl-6 col-lg-6 mb-4">
            <div class="card shadow">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">User Growth (Last 6 Months)</h6>
                </div>
                <div class="card-body">
                    <div class="chart-bar">
                        <canvas id="userGrowthChart" height="300"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <!-- Room Status Distribution -->
        <div class="col-xl-6 col-lg-6 mb-4">
            <div class="card shadow">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-success">Room Status Distribution</h6>
                </div>
                <div class="card-body">
                    <div class="chart-pie">
                        <canvas id="roomStatusChart" height="300"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <!-- Messages Activity -->
        <div class="col-xl-6 col-lg-6 mb-4">
            <div class="card shadow">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-info">Messages Activity (Last 6 Months)</h6>
                </div>
                <div class="card-body">
                    <div class="chart-bar">
                        <canvas id="messagesChart" height="300"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <!-- User Countries -->
        <div class="col-xl-6 col-lg-6 mb-4">
            <div class="card shadow">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-warning">User Countries Distribution</h6>
                </div>
                <div class="card-body">
                    <div class="chart-pie">
                        <canvas id="userCountriesChart" height="300"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <!-- Daily Activity -->
        <div class="col-xl-6 col-lg-6 mb-4">
            <div class="card shadow">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-danger">Daily Messages (Last 7 Days)</h6>
                </div>
                <div class="card-body">
                    <div class="chart-line">
                        <canvas id="dailyActivityChart" height="300"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <!-- Room Creation -->
        <div class="col-xl-6 col-lg-6 mb-4">
            <div class="card shadow">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-secondary">Room Creation (Last 6 Months)</h6>
                </div>
                <div class="card-body">
                    <div class="chart-bar">
                        <canvas id="roomCreationChart" height="300"></canvas>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Recent Data Section -->
    <div class="row">
        <!-- Recent Users -->
        <div class="col-xl-4 col-lg-6 mb-4">
            <div class="card shadow">
                <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between">
                    <h6 class="m-0 font-weight-bold text-primary">Recent Users</h6>
                    <a href="<?= BASE_URL ?>pages/profile/user-management.php" class="btn btn-sm btn-primary">View All</a>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Username</th>
                                    <th>Country</th>
                                    <th>Joined</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recent_users as $user): ?>
                                    <tr>
                                        <td><?php echo $user['id']; ?></td>
                                        <td><?php echo htmlspecialchars($user['username']); ?></td>
                                        <td><?php echo htmlspecialchars($user['country'] ?? 'N/A'); ?></td>
                                        <td><?php echo date('M j, H:i', strtotime($user['created_at'])); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Recent Rooms -->
        <div class="col-xl-4 col-lg-6 mb-4">
            <div class="card shadow">
                <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between">
                    <h6 class="m-0 font-weight-bold text-success">Recent Rooms</h6>
                    <a href="<?= BASE_URL ?>pages/profile/rooms.php" class="btn btn-sm btn-success">View All</a>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Name</th>
                                    <th>Code</th>
                                    <th>Status</th>
                                    <th>Created</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recent_rooms as $room): ?>
                                    <tr>
                                        <td><?php echo $room['id']; ?></td>
                                        <td><?php echo htmlspecialchars($room['name']); ?></td>
                                        <td><code><?php echo $room['room_code']; ?></code></td>
                                        <td>
                                            <span class="badge badge-<?php echo $room['status'] == 'open' ? 'success' : 'secondary'; ?>">
                                                <?php echo ucfirst($room['status']); ?>
                                            </span>
                                        </td>
                                        <td><?php echo date('M j, H:i', strtotime($room['created_at'])); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Recent Messages -->
        <div class="col-xl-4 col-lg-6 mb-4">
            <div class="card shadow">
                <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between">
                    <h6 class="m-0 font-weight-bold text-info">Recent Messages</h6>
                    <a href="/admin/messages" class="btn btn-sm btn-info">View All</a>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover">
                            <thead>
                                <tr>
                                    <th>Room</th>
                                    <th>User</th>
                                    <th>Message</th>
                                    <th>Time</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recent_messages as $message): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($message['room_name']); ?></td>
                                        <td><?php echo htmlspecialchars($message['username']); ?></td>
                                        <td class="text-truncate" style="max-width: 150px;">
                                            <?php echo htmlspecialchars(substr($message['message'], 0, 30)); ?>...
                                        </td>
                                        <td><?php echo date('H:i', strtotime($message['created_at'])); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Quick Actions -->
    <!-- <div class="row mt-4">
        <div class="col-12">
            <div class="card shadow">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">Quick Actions</h6>
                </div>
                <div class="card-body">
                    <div class="row text-center">
                        <div class="col-md-2 mb-3">
                            <a href="/admin/users" class="btn btn-primary btn-block">
                                <i class="fas fa-users"></i><br>
                                Manage Users
                            </a>
                        </div>
                        <div class="col-md-2 mb-3">
                            <a href="/admin/rooms" class="btn btn-success btn-block">
                                <i class="fas fa-door-open"></i><br>
                                Manage Rooms
                            </a>
                        </div>
                        <div class="col-md-2 mb-3">
                            <a href="/admin/messages" class="btn btn-info btn-block">
                                <i class="fas fa-envelope"></i><br>
                                View Messages
                            </a>
                        </div>
                        <div class="col-md-2 mb-3">
                            <a href="<?php echo BASE_URL; ?>pages/profile/AgencyManagment.php" class="btn btn-warning btn-block">
                                <i class="fas fa-building"></i><br>
                                Agencies
                            </a>
                        </div>
                        <div class="col-md-2 mb-3">
                            <a href="/admin/banners" class="btn btn-secondary btn-block">
                                <i class="fas fa-image"></i><br>
                                Banners
                            </a>
                        </div>
                        <div class="col-md-2 mb-3">
                            <a href="/admin/coins" class="btn btn-dark btn-block">
                                <i class="fas fa-coins"></i><br>
                                Coin System
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div> -->
</div>

<!-- Chart.js Library -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<script>
    // Prepare chart data from PHP
    const userGrowthData = <?php echo json_encode($users_by_month); ?>;
    const roomStatusData = <?php echo json_encode($room_status); ?>;
    const messagesData = <?php echo json_encode($messages_by_month); ?>;
    const userCountriesData = <?php echo json_encode($user_countries); ?>;
    const dailyActivityData = <?php echo json_encode($daily_activity); ?>;
    const roomCreationData = <?php echo json_encode($rooms_by_month); ?>;

    // User Growth Chart
    new Chart(document.getElementById('userGrowthChart'), {
        type: 'bar',
        data: {
            labels: userGrowthData.map(item => item.month),
            datasets: [{
                label: 'New Users',
                data: userGrowthData.map(item => item.count),
                backgroundColor: 'rgba(78, 115, 223, 0.8)',
                borderColor: 'rgba(78, 115, 223, 1)',
                borderWidth: 1
            }]
        },
        options: {
            responsive: true,
            plugins: {
                legend: {
                    display: true
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        stepSize: 1
                    }
                }
            }
        }
    });

    // Room Status Chart
    new Chart(document.getElementById('roomStatusChart'), {
        type: 'doughnut',
        data: {
            labels: roomStatusData.map(item => item.status.toUpperCase()),
            datasets: [{
                data: roomStatusData.map(item => item.count),
                backgroundColor: [
                    'rgba(28, 200, 138, 0.8)',
                    'rgba(108, 117, 125, 0.8)',
                    'rgba(231, 74, 59, 0.8)'
                ],
                borderWidth: 1
            }]
        },
        options: {
            responsive: true,
            plugins: {
                legend: {
                    position: 'bottom'
                }
            }
        }
    });

    // Messages Chart
    new Chart(document.getElementById('messagesChart'), {
        type: 'line',
        data: {
            labels: messagesData.map(item => item.month),
            datasets: [{
                label: 'Messages',
                data: messagesData.map(item => item.count),
                backgroundColor: 'rgba(54, 185, 204, 0.2)',
                borderColor: 'rgba(54, 185, 204, 1)',
                borderWidth: 2,
                tension: 0.3,
                fill: true
            }]
        },
        options: {
            responsive: true,
            plugins: {
                legend: {
                    display: true
                }
            },
            scales: {
                y: {
                    beginAtZero: true
                }
            }
        }
    });

    // User Countries Chart
    new Chart(document.getElementById('userCountriesChart'), {
        type: 'pie',
        data: {
            labels: userCountriesData.map(item => item.country || 'Unknown'),
            datasets: [{
                data: userCountriesData.map(item => item.count),
                backgroundColor: [
                    'rgba(255, 99, 132, 0.8)',
                    'rgba(54, 162, 235, 0.8)',
                    'rgba(255, 206, 86, 0.8)',
                    'rgba(75, 192, 192, 0.8)',
                    'rgba(153, 102, 255, 0.8)',
                    'rgba(255, 159, 64, 0.8)',
                    'rgba(199, 199, 199, 0.8)',
                    'rgba(83, 102, 255, 0.8)'
                ],
                borderWidth: 1
            }]
        },
        options: {
            responsive: true,
            plugins: {
                legend: {
                    position: 'right'
                }
            }
        }
    });

    // Daily Activity Chart
    new Chart(document.getElementById('dailyActivityChart'), {
        type: 'line',
        data: {
            labels: dailyActivityData.map(item => item.date),
            datasets: [{
                label: 'Messages',
                data: dailyActivityData.map(item => item.count),
                backgroundColor: 'rgba(231, 74, 59, 0.2)',
                borderColor: 'rgba(231, 74, 59, 1)',
                borderWidth: 2,
                tension: 0.4,
                fill: true
            }]
        },
        options: {
            responsive: true,
            plugins: {
                legend: {
                    display: true
                }
            },
            scales: {
                y: {
                    beginAtZero: true
                }
            }
        }
    });

    // Room Creation Chart
    new Chart(document.getElementById('roomCreationChart'), {
        type: 'bar',
        data: {
            labels: roomCreationData.map(item => item.month),
            datasets: [{
                label: 'Rooms Created',
                data: roomCreationData.map(item => item.count),
                backgroundColor: 'rgba(133, 135, 150, 0.8)',
                borderColor: 'rgba(133, 135, 150, 1)',
                borderWidth: 1
            }]
        },
        options: {
            responsive: true,
            plugins: {
                legend: {
                    display: true
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        stepSize: 1
                    }
                }
            }
        }
    });
</script>

<style>
    .card {
        border-radius: 10px;
        transition: transform 0.2s;
    }

    .card:hover {
        transform: translateY(-2px);
    }

    .border-left-primary {
        border-left: 4px solid #4e73df !important;
    }

    .border-left-success {
        border-left: 4px solid #1cc88a !important;
    }

    .border-left-info {
        border-left: 4px solid #36b9cc !important;
    }

    .border-left-warning {
        border-left: 4px solid #f6c23e !important;
    }

    .border-left-secondary {
        border-left: 4px solid #858796 !important;
    }

    .border-left-dark {
        border-left: 4px solid #5a5c69 !important;
    }

    .border-left-danger {
        border-left: 4px solid #e74a3b !important;
    }

    /* Chart containers */
    .chart-bar,
    .chart-pie,
    .chart-line {
        position: relative;
        height: 300px;
        width: 100%;
    }
</style>

<?php
foot();
?>
