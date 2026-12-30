<?php
include_once __DIR__ . '/config.php';
include_once 'app_config.php';
require_once __DIR__ . '/admin_session_helper.php';
require_once __DIR__ . '/i18n_helper.php';

// --- PERMISSION LOGIC START ---
$user_permissions = [];
$user_role = 'user';
$login_user_name = '';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id']) && $conn instanceof mysqli) {
    admin_try_remember_login($conn);
}

if (!empty($_SESSION['user_id']) && function_exists('admin_touch_activity_or_expire')) {
    admin_touch_activity_or_expire();
}

admin_load_user_context();

// Helper function to check permissions inside the HTML
function check_access($key) {
    global $user_permissions, $user_role;
    if ($key === 'antiban' && !admin_is_super_admin()) return false;
    if ($user_permissions === 'ALL') return true;
    if (admin_is_super_admin()) return true;
    if (empty($user_permissions) || !is_array($user_permissions)) return false;
    return in_array((string) $key, $user_permissions, true);
}

function admin_can_access_lucky_bag(): bool
{
    return check_access('lucky_bag_management');
}
// --- PERMISSION LOGIC END ---

function head()
{
  global $login_user_name, $user_role, $user_permissions;
  admin_require_login();
  admin_enforce_page_permission();

  $app_name = admin_resolve_app_name();
  $portal = admin_detect_portal();
  $is_kingstar = ($portal === 'kingstar');
  $body_class = 'with-welcome-text' . ($is_kingstar ? ' admin-portal-kingstar' : '');
  $logo_url = admin_logo_url();
  $logo_alt = htmlspecialchars($app_name) . ' logo';
  $favicon_url = BASE_URL . 'assets/images/' . admin_favicon_file();
  echo '<!DOCTYPE html>
    <html lang="' . htmlspecialchars(admin_lang_attr()) . '" dir="' . htmlspecialchars(admin_lang_dir()) . '">
  <head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <title>' . htmlspecialchars($app_name) . ' — Admin Panel</title>
    <link rel="stylesheet" href="' . BASE_URL . '/assets/vendors/feather/feather.css">
    <link rel="stylesheet" href="' . BASE_URL . '/assets/vendors/mdi/css/materialdesignicons.min.css">
    <link rel="stylesheet" href="' . BASE_URL . '/assets/vendors/ti-icons/css/themify-icons.css">
    <link rel="stylesheet" href="' . BASE_URL . '/assets/vendors/font-awesome/css/font-awesome.min.css">
    <link rel="stylesheet" href="' . BASE_URL . '/assets/vendors/typicons/typicons.css">
    <link rel="stylesheet" href="' . BASE_URL . '/assets/vendors/simple-line-icons/css/simple-line-icons.css">
    <link rel="stylesheet" href="' . BASE_URL . '/assets/vendors/css/vendor.bundle.base.css">
    <link rel="stylesheet" href="' . BASE_URL . '/assets/vendors/bootstrap-datepicker/bootstrap-datepicker.min.css">
    <link rel="stylesheet" href="' . BASE_URL . '/assets/vendors/datatables.net-bs4/dataTables.bootstrap4.css">
    <link rel="stylesheet" type="text/css" href="' . BASE_URL . '/assets/js/select.dataTables.min.css">
    <link rel="stylesheet" href="' . BASE_URL . '/assets/css/style.css">
    <link rel="stylesheet" href="' . BASE_URL . '/assets/css/admin_polish.css">
    <link rel="stylesheet" href="' . BASE_URL . '/assets/css/admin_user_search.css">
    <link rel="stylesheet" href="' . BASE_URL . '/assets/css/admin_layout_fix.css?v=20260815b">';
    if ($is_kingstar) {
    echo '
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="' . BASE_URL . '/assets/css/admin_kingstar_theme.css?v=20260815b">
    <link rel="stylesheet" href="' . BASE_URL . '/assets/css/admin_kingstar_pages.css?v=20260815b">';
    if (admin_lang_dir() === 'rtl') {
      echo '
    <link rel="stylesheet" href="' . BASE_URL . '/assets/css/admin_rtl.css">';
    }
  }
  echo '
    <link rel="shortcut icon" href="' . $favicon_url . '" />
    ' . render_admin_app_config() . '
    ' . admin_i18n_json_script() . '
    <script>
      window.ADMIN_ROLE_FLAGS = {
        role: ' . json_encode(strtolower(trim((string) $user_role))) . ',
        canSeeEmail: ' . ((!admin_is_country_super_admin()) ? 'true' : 'false') . ',
        canDeleteUser: ' . ((admin_is_super_admin() || strtolower(trim((string) $user_role)) === 'assistant_manager') ? 'true' : 'false') . ',
        canTransferCountry: ' . ((admin_is_super_admin() || strtolower(trim((string) $user_role)) === 'assistant_manager') ? 'true' : 'false') . ',
        canCreateAgency: ' . ((admin_is_super_admin() || admin_is_country_super_admin() || check_access('agency_manage')) ? 'true' : 'false') . '
      };
    </script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="' . BASE_URL . '/assets/js/admin_user_search.js" defer></script>
  </head>
  <body class="' . $body_class . '">
    <div class="container-scroller">
      <nav class="navbar navbar-dark bg-dark default-layout p-0 fixed-top d-flex flex-row flex-nowrap align-items-stretch w-100 border-bottom">
        <div class="text-center navbar-brand-wrapper d-flex align-items-center justify-content-start" style="background-color: #1E283D;">
          <div class="' . ($is_kingstar ? 'me-3 d-lg-none' : 'me-3') . '"> 
            <button class="navbar-toggler navbar-toggler align-self-center" type="button" data-bs-toggle="minimize" data-admin-mobile-sidebar="1" aria-label="Menu">
              <span class="icon-menu" style="color:white;"></span>
            </button>
          </div>
          <div>
            <a class="navbar-brand brand-logo admin-brand-link" href="' . BASE_URL . '">
              <img src="' . $logo_url . '" alt="' . $logo_alt . '" class="admin-brand-logo" />
            </a>
            <a class="navbar-brand brand-logo-mini admin-brand-link-mini" href="' . BASE_URL . '">
              <img src="' . $logo_url . '" alt="' . $logo_alt . '" class="admin-brand-logo-mini" />
            </a>
          </div>
        </div>
        <div class="navbar-menu-wrapper d-flex align-items-top">
          <ul class="navbar-nav">
            <li class="nav-item fw-semibold d-none d-lg-block ms-0">
              <h1 class="welcome-text">Welcome to <span class="text-black fw-bold">' . htmlspecialchars($app_name) . '</span> Admin</h1>
              <h3 class="welcome-sub-text">Manage your application from one place.</h3>
            </li>
            <li class="nav-item d-lg-none ms-1">
              <span class="nav-link text-light py-1 mb-0"><strong>' . htmlspecialchars($app_name) . '</strong> Admin</span>
            </li>
          </ul>
          <ul class="navbar-nav ms-auto">';
  echo '
            <li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/change_admin_password.php">
                <i class="mdi mdi-lock-reset"></i> Change Password
              </a>
            </li>
            <li class="nav-item dropdown d-none d-lg-block user-dropdown">
              <a class="nav-link text-light" id="UserDropdown" href="#" data-bs-toggle="dropdown" aria-expanded="false">
                <img class="img-xs rounded-circle" src="' . BASE_URL . 'assets/images/faces/face8.jpg" alt="Profile image"> </a>
              <div class="dropdown-menu dropdown-menu-right navbar-dropdown" aria-labelledby="UserDropdown">
                <div class="dropdown-header text-center">
                  <img class="img-md rounded-circle" src="' . BASE_URL . 'assets/images/faces/face8.jpg" alt="Profile image">
                  <p class="mb-1 mt-3 fw-semibold">' .  $login_user_name . '</p>
                </div>
                <a href="' . BASE_URL . 'pages/profile/profile.php" class="dropdown-item"><i class="dropdown-item-icon mdi mdi-account-outline text-primary me-2"></i> My Profile </a>
                <a href="' . BASE_URL . 'pages/profile/change_admin_password.php" class="dropdown-item"><i class="dropdown-item-icon mdi mdi-lock-reset text-primary me-2"></i> Change Admin Password </a>
                <a href="' . BASE_URL . '../login/logout.php" class="dropdown-item"><i class="dropdown-item-icon mdi mdi-power text-primary me-2"></i>Sign Out</a>
              </div>
            </li>
          </ul>
          <button class="navbar-toggler navbar-toggler-right d-lg-none align-self-center" type="button" data-admin-toggle="sidebar" aria-label="Open menu">
            <span class="mdi mdi-menu"></span>
          </button>
        </div>
      </nav>
      <div class="container-fluid page-body-wrapper">
        
        <nav class="sidebar sidebar-offcanvas" id="sidebar" style="background-color: #1E283D;">
          <ul class="nav">';

    // --- DASHBOARD ---
    if (check_access('dashboard')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . '">
                <i class="mdi mdi-grid-large menu-icon"></i>
                <span class="menu-title">Dashboard</span>
              </a>
            </li>';
    }

    echo '<li class="nav-item nav-category">Management</li>';

    if (check_access('user_exchange')) {
        echo '<li class="nav-item">
          <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/user_exchange.php">
            <i class="menu-icon mdi mdi-account-cancel"></i>
            <span class="menu-title">Wallet Block</span>
          </a>
        </li>';
    }
    if (check_access('unique_id_delete')) {
        echo '<li class="nav-item">
          <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/unique_id_delete.php">
            <i class="menu-icon mdi mdi-identifier"></i>
            <span class="menu-title">Delete Unique ID</span>
          </a>
        </li>';
    }

    // --- USERS SECTION (each item uses only its own permission key) ---
    if (check_access('user_management')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/user-management.php">
                <i class="menu-icon mdi mdi-account-multiple"></i>
                <span class="menu-title">User Management</span>
                      </a>
            </li>';
        if (admin_is_super_admin() || admin_is_country_super_admin()) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/bulk_user_tools.php">
                <i class="menu-icon mdi mdi-account-convert"></i>
                <span class="menu-title">Bulk User Tools</span>
              </a>
            </li>';
        }
    }
    if (check_access('password_centre')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/password_centre.php">
                <i class="menu-icon mdi mdi-key"></i>
                <span class="menu-title">Password Centre</span>
              </a>
            </li>';
    }
    if (check_access('privacy_policy')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/privacy_policy_management.php">
                <i class="menu-icon mdi mdi-shield-account"></i>
                <span class="menu-title">Privacy Policy Settings</span>
              </a>
            </li>';
    }
    if (check_access('play_billing_settings')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/play_billing_settings.php">
                <i class="menu-icon mdi mdi-google-play"></i>
                <span class="menu-title">Play Billing Settings</span>
              </a>
            </li>';
    }
    if (check_access('app_administrator')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/app_staff_roles.php">
                <i class="menu-icon mdi mdi-account-star"></i>
                <span class="menu-title">App Administrator</span>
              </a>
            </li>';
    }
    if (check_access('role_management')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/role_management.php">
                <i class="menu-icon mdi mdi-shield-account"></i>
                <span class="menu-title">Role Management</span>
              </a>
            </li>';
    }
    if (check_access('badge_management')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/badge_management.php">
                <i class="menu-icon mdi mdi-medal"></i>
                <span class="menu-title">Badge Management</span>
              </a>
            </li>';
    }
    if (check_access('track_activity')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/track_activity.php">
                <i class="menu-icon mdi mdi-history"></i>
                <span class="menu-title">Track Activity</span>
              </a>
            </li>';
    }
    if (check_access('invite_management')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/invite_management.php">
                <i class="menu-icon mdi mdi-account-multiple-plus"></i>
                <span class="menu-title">Invite Management</span>
              </a>
            </li>';
    }
    if (check_access('family_management')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/family_management.php">
                <i class="menu-icon mdi mdi-account-group"></i>
                <span class="menu-title">Family Management</span>
              </a>
            </li>';
    }
    if (check_access('family_level_management')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/family_level_management.php">
                <i class="menu-icon mdi mdi-stairs"></i>
                <span class="menu-title">Family Levels</span>
              </a>
            </li>';
    }
    if (check_access('cp_relationship_management')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/cp_relationship_management.php">
                <i class="menu-icon mdi mdi-heart-multiple"></i>
                <span class="menu-title">CP Relationships</span>
              </a>
            </li>';
    }
    if (check_access('game_providers')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/game_providers.php">
                <i class="menu-icon mdi mdi-toggle-switch"></i>
                <span class="menu-title">Game Providers</span>
              </a>
            </li>';
    }
    if (check_access('sud_games')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/sud_game_visibility.php">
                <i class="menu-icon mdi mdi-controller-classic"></i>
                <span class="menu-title">SUD Games</span>
              </a>
            </li>';
    }
    if (check_access('fahswe_games')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/fahswe_game_visibility.php">
                <i class="menu-icon mdi mdi-gamepad-variant"></i>
                <span class="menu-title">Fahswe Games</span>
              </a>
            </li>';
    }
    if (check_access('hiveplay_games')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/hiveplay_game_visibility.php">
                <i class="menu-icon mdi mdi-cards"></i>
                <span class="menu-title">HivePlay Games</span>
              </a>
            </li>';
    }
    if (check_access('wavegames')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/wavegames_game_visibility.php">
                <i class="menu-icon mdi mdi-waves"></i>
                <span class="menu-title">WaveGames</span>
              </a>
            </li>';
    }
    if (check_access('leadercc_games')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/leadercc_game_visibility.php">
                <i class="menu-icon mdi mdi-poker-chip"></i>
                <span class="menu-title">LeaderCC Games</span>
              </a>
            </li>';
    }
    if (check_access('zego_settings')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/zego_settings.php">
                <i class="menu-icon mdi mdi-video"></i>
                <span class="menu-title">ZEGO Cloud</span>
              </a>
            </li>';
    }
    if (check_access('voice_engine')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/voice_engine_settings.php">
                <i class="menu-icon mdi mdi-toggle-switch"></i>
                <span class="menu-title">Voice Engine</span>
              </a>
            </li>';
    }
    if (check_access('room_weekly_level_management')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/room_weekly_level_management.php">
                <i class="menu-icon mdi mdi-trophy"></i>
                <span class="menu-title">Room Weekly Levels</span>
              </a>
            </li>';
    }
    if (check_access('broadcast_message_management')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/broadcast_message_management.php">
                <i class="menu-icon mdi mdi-broadcast"></i>
                <span class="menu-title">Broadcast Messages</span>
              </a>
            </li>';
    }
    if (function_exists('admin_can_access_lucky_bag') && admin_can_access_lucky_bag()) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/lucky_bag_management.php">
                <i class="menu-icon mdi mdi-gift"></i>
                <span class="menu-title">Lucky Bag History</span>
              </a>
            </li>';
    }
    // --- WALLET (requires wallet permission only) ---
    if (check_access('wallet')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/wallet.php">
                <i class="menu-icon mdi mdi-wallet"></i>
                <span class="menu-title">Wallet</span>
              </a>
            </li>';
    }
    if (check_access('can_manage_play_payments')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/play_payments.php">
                <i class="menu-icon mdi mdi-google-play"></i>
                <span class="menu-title">Play Payments</span>
              </a>
            </li>';
    }
    if (check_access('user_coin_report') || check_access('top_rechargers') || admin_is_super_admin()) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/top_rechargers.php">
                <i class="menu-icon mdi mdi-trophy-award"></i>
                <span class="menu-title">Top Rechargers</span>
              </a>
            </li>';
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/weekly_rankings.php">
                <i class="menu-icon mdi mdi-crown"></i>
                <span class="menu-title">Weekly Rankings</span>
              </a>
            </li>';
    }
    if (check_access('user_coin_report')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/user_coin_report.php">
                <i class="menu-icon mdi mdi-chart-box-outline"></i>
                <span class="menu-title">User Coin Report</span>
              </a>
            </li>';
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/game_win_report.php">
                <i class="menu-icon mdi mdi-gamepad-variant"></i>
                <span class="menu-title">Game Win Report</span>
              </a>
            </li>';
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/simple_coin_summary.php">
                <i class="menu-icon mdi mdi-finance"></i>
                <span class="menu-title">Simple Coin Summary</span>
              </a>
            </li>';
    }
    if (check_access('change_user_id')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/change_user_id.php">
                <i class="menu-icon mdi mdi-account-switch"></i>
                <span class="menu-title">Change User ID</span>
              </a>
            </li>';
    }
    if (check_access('account_deletion_requests')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/account_deletion_requests.php">
                <i class="menu-icon mdi mdi-account-remove"></i>
                <span class="menu-title">Account Deletion Requests</span>
              </a>
            </li>';
    }
    if (check_access('ban_appeals')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/ban_appeals.php">
                <i class="menu-icon mdi mdi-gavel"></i>
                <span class="menu-title">Ban Appeals</span>
              </a>
            </li>';
    }
    if (check_access('mall_send')) {
        echo '<li class="nav-item">
          <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/mall_send.php">
            <i class="menu-icon mdi mdi-gift-outline"></i>
            <span class="menu-title">Mall Send</span>
          </a>
        </li>';
    }
    if (check_access('mall_history')) {
        echo '<li class="nav-item">
          <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/mall_send_history.php">
            <i class="menu-icon mdi mdi-history"></i>
            <span class="menu-title">Mall History</span>
          </a>
        </li>';
    }
    if (check_access('birthday_gifts')) {
        echo '<li class="nav-item">
          <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/birthday_gifts.php">
            <i class="menu-icon mdi mdi-cake-variant"></i>
            <span class="menu-title">Birthday Gifts</span>
          </a>
        </li>';
    }
    if (check_access('gift_trans')) {
        echo '<li class="nav-item">
          <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/gift_trans.php">
        <i class="menu-icon mdi mdi-gift-outline"></i>
            <span class="menu-title">Gift Transactions</span>
          </a>
        </li>';
    }
    if (check_access('bd_center')) {
        echo '<li class="nav-item">
          <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/db_senr.php">
        <i class="menu-icon mdi mdi-database-arrow-right-outline"></i>
            <span class="menu-title">BD Center</span>
          </a>
        </li>';
    }
    if (check_access('bd_agencies')) {
        echo '<li class="nav-item">
          <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/bd_voice_agency.php">
        <i class="menu-icon mdi mdi-briefcase-account"></i>
            <span class="menu-title">BD Agencies</span>
          </a>
        </li>';
    }
    if (check_access('room_sending')) {
        echo '<li class="nav-item">
          <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/room_sending.php">
                   <i class="menu-icon mdi mdi-message-arrow-right"></i>
            <span class="menu-title">Room Sending</span>
          </a>
        </li>';
    }
    if (check_access('room_theme')) {
        echo '<li class="nav-item">
          <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/theme.php">
        <i class="menu-icon mdi mdi-palette-outline"></i>
            <span class="menu-title">Room Theme</span>
          </a>
        </li>';
    }
    if (check_access('admin_room_theme_approve')) {
        echo '<li class="nav-item">
          <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/then.php">
        <i class="menu-icon mdi mdi-check-decagram-outline"></i>
            <span class="menu-title">Room Theme Approval</span>
          </a>
        </li>';
    }
    if (check_access('custom_room_themes')) {
        echo '<li class="nav-item">
                  <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/custom_room_themes.php">
                    <i class="menu-icon mdi mdi-palette-swatch"></i>
                    <span class="menu-title">Custom Room Themes</span>
                  </a>
                </li>';
    }
    if (check_access('mic_themes')) {
        echo '<li class="nav-item">
                  <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/mic_themes.php">
                    <i class="menu-icon mdi mdi-microphone"></i>
                    <span class="menu-title">Mic Themes</span>
                  </a>
                </li>';
    }
    if (check_access('movement')) {
        echo '<li class="nav-item">
          <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/admin_posts_ui_html.php">
        <i class="menu-icon mdi mdi-chart-timeline-variant"></i>
            <span class="menu-title">Moments</span>
          </a>
        </li>';
    }
    if (check_access('user_id_change')) {
        echo '<li class="nav-item">
          <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/userid.php">
        <i class="menu-icon mdi mdi-account-edit-outline"></i>
            <span class="menu-title">User ID Change</span>
          </a>
        </li>';
    }
    if (check_access('merchant_coins_history_2')) {
        echo '<li class="nav-item">
          <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/transaction_history.php">
        <i class="menu-icon mdi mdi-account-edit-outline"></i>
            <span class="menu-title">Merchant Coins History 2</span>
          </a>
        </li>';
    }
    if (check_access('general_ban')) {
        echo '<li class="nav-item">
          <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/3.php">
        <i class="menu-icon mdi mdi-account-edit-outline"></i>
            <span class="menu-title">General Ban</span>
          </a>
        </li>';
    }
    if (check_access('host_to_merchant_send_history')) {
        echo '<li class="nav-item">
          <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/host.php">
        <i class="menu-icon mdi mdi-account-edit-outline"></i>
            <span class="menu-title">Host to Merchant History</span>
          </a>
        </li>';
    }
    if (check_access('merchant_coins_history')) {
        echo '<li class="nav-item">
          <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/2.php">
        <i class="menu-icon mdi mdi-account-edit-outline"></i>
            <span class="menu-title">Merchant Coins History</span>
          </a>
        </li>';
    }
    
    if (check_access('add_remove_merchant')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/add_remove_merchant.php">
                <i class="menu-icon mdi mdi-account-plus"></i>
                <span class="menu-title">Add/Remove Merchant</span>
              </a>
            </li>';
    }

    if (check_access('coin_seller_manage')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/coin_seller_management.php">
                <i class="menu-icon mdi mdi-cash-multiple"></i>
                <span class="menu-title">Coin Seller System</span>
              </a>
            </li>';
    }
    if (check_access('admin_seller_recharge')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/admin_seller_recharge.php">
                <i class="menu-icon mdi mdi-cash-plus"></i>
                <span class="menu-title">Admin Seller Recharge</span>
              </a>
            </li>';
    }

    if (check_access('mastermind')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/mastermind_management.php">
                <i class="menu-icon mdi mdi-incognito"></i>
                <span class="menu-title">Master Mind</span>
              </a>
            </li>';
    }

    if (check_access('user_ban')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/user_ban.php">
                <i class="menu-icon mdi mdi-block-helper"></i>
                <span class="menu-title">User Ban</span>
              </a>
            </li>';
    }
    if (check_access('ip_ban')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/ip_ban_management.php">
                <i class="menu-icon mdi mdi-lan-disconnect"></i>
                <span class="menu-title">IP / MAC Bans</span>
              </a>
            </li>';
    }

    if (check_access('badges')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/badges_management.php">
                <i class="menu-icon mdi mdi-shield-star"></i>
                <span class="menu-title">Badges</span>
              </a>
            </li>';
    }

    if (check_access('merchant_manage')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/merchant.php">
                <i class="menu-icon mdi mdi-store"></i>
                <span class="menu-title">Merchant Manage</span>
              </a>
            </li>';
    }

    if (check_access('user_to_merchant')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/user_to_merchant.php">
                <i class="menu-icon mdi mdi-diamond-stone"></i>
                <span class="menu-title">User to Merchant</span>
              </a>
            </li>';
    }

    if (check_access('vip')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/vip.php">
                <i class="menu-icon mdi mdi-crown"></i>
                <span class="menu-title">VIP Management</span>
              </a>
            </li>';
    }
    if (check_access('vip_system')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/vip_system.php">
                <i class="menu-icon mdi mdi-crown"></i>
                <span class="menu-title">VIP System</span>
              </a>
            </li>';
    }
    if (check_access('svip_system')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/svip_system.php">
                <i class="menu-icon mdi mdi-star-circle"></i>
                <span class="menu-title">SVIP System</span>
              </a>
            </li>';
    }

    if (check_access('level')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/level.php">
                <i class="menu-icon mdi mdi-chart-line"></i>
                <span class="menu-title">Levels</span>
              </a>
            </li>';
    }
    if (check_access('wealth_level_management')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/wealth_level_management.php">
                <i class="menu-icon mdi mdi-shield-account-variant"></i>
                <span class="menu-title">Wealth Level Management</span>
              </a>
            </li>';
    }

    // --- SYSTEM / SETTINGS SECTION ---
    if (check_access('gifting')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/gifting.php">
                <i class="menu-icon mdi mdi-gift"></i>
                <span class="menu-title">Gifting</span>
              </a>
            </li>';
    }
    if (check_access('event_gifting')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/event_gifting.php">
                <i class="menu-icon mdi mdi-party-popper"></i>
                <span class="menu-title">Event Gifting</span>
              </a>
            </li>';
    }
    if (check_access('gift_send_settings')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/gift_send_settings.php">
                <i class="menu-icon mdi mdi-toggle-switch"></i>
                <span class="menu-title">Gift Send Settings</span>
              </a>
            </li>';
    }
    if (check_access('agent_commission_settings')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/agent_commission_settings.php">
                <i class="menu-icon mdi mdi-cash-multiple"></i>
                <span class="menu-title">Agent Commission Collect</span>
              </a>
            </li>';
    }
    if (check_access('lucky_gift_settings')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/lucky_gift_settings.php">
                <i class="menu-icon mdi mdi-gift-outline"></i>
                <span class="menu-title">Lucky Gift Settings</span>
              </a>
            </li>';
    }
    if (check_access('feature_flags')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/feature_flags.php">
                <i class="menu-icon mdi mdi-flag-variant"></i>
                <span class="menu-title">Feature Flags</span>
              </a>
            </li>';
    }

    if (check_access('sticker_management')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/sticker_management.php">
                <i class="menu-icon mdi mdi-sticker-text-outline"></i>
                <span class="menu-title">Sticker Management</span>
              </a>
            </li>';
    }

    if (check_access('mall')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/mal.php">
                <i class="menu-icon mdi mdi-cart"></i>
                <span class="menu-title">Mall</span>
              </a>
            </li>';
    }

    if (check_access('payments')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/paymenets.php">
                <i class="menu-icon mdi mdi-credit-card"></i>
                <span class="menu-title">Payment Methods</span>
              </a>
            </li>';
    }

    if (check_access('rooms')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/rooms.php">
                <i class="menu-icon mdi mdi-door"></i>
                <span class="menu-title">Rooms</span>
              </a>
            </li>';
    }
    if (check_access('pk_mode')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/pk_mode_management.php">
                <i class="menu-icon mdi mdi-sword-cross"></i>
                <span class="menu-title">PK Mode</span>
              </a>
            </li>';
    }
    if (check_access('antiban')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/antiban_kick.php">
                <i class="menu-icon mdi mdi-shield-account"></i>
                <span class="menu-title">Antiban</span>
              </a>
            </li>';
    }
    if (check_access('seat_time')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/seat_time.php">
                <i class="menu-icon mdi mdi-timer-sand"></i>
                <span class="menu-title">Seat Time</span>
              </a>
            </li>';
    }
    if (check_access('user_verification')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/user_verification.php">
                <i class="menu-icon mdi mdi-check-decagram"></i>
                <span class="menu-title">User Verification</span>
              </a>
            </li>';
    }
    if (check_access('customer_service')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/customer_service.php">
                <i class="menu-icon mdi mdi-headset"></i>
                <span class="menu-title">Customer Support Agents</span>
              </a>
            </li>';
    }

    if (check_access('admin_messages')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/adminmessagesend.php">
                <i class="menu-icon mdi mdi-message-text"></i>
                <span class="menu-title">Send Admin Msg</span>
              </a>
            </li>';
    }

    if (check_access('feedback')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/feedback.php">
                <i class="menu-icon mdi mdi-comment-text-outline"></i>
                <span class="menu-title">Feedback</span>
              </a>
            </li>';
    }

    if (check_access('chat_management')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/chats.php">
                <i class="menu-icon mdi mdi-message-text"></i>
                <span class="menu-title">Chat Management</span>
              </a>
            </li>';
    }

    if (check_access('channel_management')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/channel_management.php">
                <i class="menu-icon mdi mdi-forum-outline"></i>
                <span class="menu-title">Channel Management</span>
              </a>
            </li>';
    }

    if (check_access('cp_transactions')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/cp_transactions.php">
                <i class="menu-icon mdi mdi-heart-multiple"></i>
                <span class="menu-title">CP Transactions</span>
              </a>
            </li>';
    }

    if (check_access('user_gold_earnings')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/user_gold_earnings.php">
                <i class="menu-icon mdi mdi-currency-usd"></i>
                <span class="menu-title">User Gold Earnings</span>
              </a>
            </li>';
    }

    if (check_access('daily_reward')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/daily_reward.php">
                <i class="menu-icon mdi mdi-calendar-star"></i>
                <span class="menu-title">Daily Reward</span>
              </a>
            </li>';
    }

    if (check_access('tags')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/tagManagment.php">
                <i class="menu-icon mdi mdi-tag"></i>
                <span class="menu-title">Tags</span>
              </a>
            </li>';
    }
    
    // STAFF APPLICATIONS — Super Admin only (Shaheen)
    $isSuperAdmin = admin_is_super_admin();
    if ($isSuperAdmin) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/staff_applications.php">
                <i class="menu-icon mdi mdi-email"></i>
                <span class="menu-title">Staff Applications</span>
              </a>
            </li>';
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/payment_proofs.php">
                <i class="menu-icon mdi mdi-receipt"></i>
                <span class="menu-title">Payment Proofs</span>
              </a>
            </li>';
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/review_rewards.php">
                <i class="menu-icon mdi mdi-star-circle"></i>
                <span class="menu-title">Review Rewards</span>
              </a>
            </li>';
    }
    // SUB-ADMINS PAGE
    if (check_access('sub_admin_manage')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/created.php">
                <i class="menu-icon mdi mdi-account-key"></i>
                <span class="menu-title">Create Sub Admin</span>
              </a>
            </li>';
    }

    // --- WITHDRAWALS SECTION ---
    if (check_access('withdraw_user')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/user_withdrawal_requests.php">
                <i class="menu-icon mdi mdi-cash-multiple"></i>
                <span class="menu-title">User Withdrawal Requests</span>
              </a>
            </li>';
    }
    if (check_access('withdraw_main')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/withdrawals.php">
                <i class="menu-icon mdi mdi-tune"></i>
                <span class="menu-title">Withdrawal Settings</span>
              </a>
            </li>';
    }

    // --- AGENCIES SECTION ---
    if (check_access('agency_manage')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/AgencyManagment.php">
                <i class="menu-icon mdi mdi-briefcase"></i>
                <span class="menu-title">Agencies</span>
              </a>
            </li>';
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/agency_requests.php">
                <i class="menu-icon mdi mdi-account-check"></i>
                <span class="menu-title">Agency Requests</span>
              </a>
            </li>';
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/agency_pk_event.php">
                <i class="menu-icon mdi mdi-trophy-award text-warning"></i>
                <span class="menu-title">Agency PK Event</span>
              </a>
            </li>';
    }
    if (check_access('agency_view')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/view_agencies.php">
                <i class="menu-icon mdi mdi-eye"></i>
                <span class="menu-title">View Agencies</span>
              </a>
            </li>';
    }
    if (check_access('agency_country_salary')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/agency_country_salary.php">
                <i class="menu-icon mdi mdi-cash-multiple"></i>
                <span class="menu-title">Agency Country Salary</span>
              </a>
            </li>';
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/agency_agent_salary_approval.php">
                <i class="menu-icon mdi mdi-file-document-box-check text-warning"></i>
                <span class="menu-title">Agent Salary Approval PDF</span>
              </a>
            </li>';
    }
    if (check_access('agency_salary_payouts')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/agency_salary_payouts.php">
                <i class="menu-icon mdi mdi-history"></i>
                <span class="menu-title">Agency Salary Payouts</span>
              </a>
            </li>';
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/agency_salary_reversals.php">
                <i class="menu-icon mdi mdi-cash-refund text-warning"></i>
                <span class="menu-title">Agency Salary Reversals</span>
              </a>
            </li>';
    }
    
    if (check_access('agency_host_salary_payouts')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/agency_host_salary_payouts.php">
                <i class="menu-icon mdi mdi-cash-multiple"></i>
                <span class="menu-title">Host Salary Payouts</span>
              </a>
            </li>';
    }
    if (check_access('staff_payouts')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/staff_payouts_approval.php">
                <i class="menu-icon mdi mdi-file-document-box-check text-warning"></i>
                <span class="menu-title">Staff Payout Approval PDF</span>
              </a>
            </li>';
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/staff_payouts.php">
                <i class="menu-icon mdi mdi-account-cash"></i>
                <span class="menu-title">Staff Payout</span>
              </a>
            </li>';
    }
    if (check_access('staff_directory')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/staff_directory.php">
                <i class="menu-icon mdi mdi-account-group"></i>
                <span class="menu-title">Staff Directory</span>
              </a>
            </li>';
    }

    // --- BANNERS SECTION ---
    if (check_access('banners')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" data-bs-toggle="collapse" href="#ui-basic" aria-expanded="false" aria-controls="ui-basic">
                <i class="menu-icon mdi mdi-image-area"></i>
                <span class="menu-title">Banners</span>
                <i class="menu-arrow"></i>
              </a>
              <div class="collapse" id="ui-basic">
                <ul class="nav flex-column sub-menu">
                  <li class="nav-item"> <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/home_scree_banner.php">Banners</a></li>
                  <li class="nav-item"> <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/home_slider_banners.php">Home Screen Slider</a></li>
                  <li class="nav-item"> <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/top_room_frames.php">Top Room Frames</a></li>
                </ul>
              </div>
            </li>';
    }

    // --- APK UPLOAD SECTION ---
    if (check_access('apk_upload')) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/apk_upload.php">
                <i class="menu-icon mdi mdi-upload"></i>
                <span class="menu-title">APK Upload</span>
              </a>
            </li>';
    }

    // --- API HEALTH (super admin only) ---
    if (admin_is_super_admin()) {
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/unified_admin_password.php">
                <i class="menu-icon mdi mdi-shield-key"></i>
                <span class="menu-title">Platform Passwords</span>
              </a>
            </li>';
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/api_health_monitor.php">
                <i class="menu-icon mdi mdi-heart-pulse"></i>
                <span class="menu-title">API Health</span>
              </a>
            </li>';
    }

    // --- SUPER ADMIN SECTION ---
    if (admin_is_super_admin() || admin_is_country_super_admin()) {
        echo '<li class="nav-item nav-category">
                <span class="nav-category-text text-warning" style="padding:10px 20px;display:block;font-size:.7rem;font-weight:700;letter-spacing:.08em;text-transform:uppercase;opacity:.75;">
                  <i class="mdi mdi-shield-crown me-1"></i>Super Admin
                </span>
              </li>';
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/super_admin_dashboard.php">
                <i class="menu-icon mdi mdi-shield-crown"></i>
                <span class="menu-title">SA Dashboard</span>
              </a>
            </li>';
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/super_admin_ban.php">
                <i class="menu-icon mdi mdi-block-helper"></i>
                <span class="menu-title">Country Ban</span>
              </a>
            </li>';
        echo '<li class="nav-item">
              <a class="nav-link text-light" href="' . BASE_URL . 'pages/profile/agency_stats.php">
                <i class="menu-icon mdi mdi-chart-bar"></i>
                <span class="menu-title">Agency Stats</span>
              </a>
            </li>';
    }

    echo '<li class="nav-item" style="margin-top: auto !important; padding-top: 20px;">
        <a class="nav-link text-light" href="#" onclick="
          if(confirm(\'Are you sure you want to logout?\')) {
            localStorage.clear();
            sessionStorage.clear();
            window.location.href=\'' . BASE_URL . '../login/logout.php\';
          }
          return false;
        " style="
          background-color: #dc3545 !important;
          border-radius: 8px;
          margin: 10px;
          padding: 15px;
          text-align: center;
          font-weight: bold;
          color: white !important;
          transition: all 0.3s;
          border: none;
          display: block;
        " 
        onmouseover="this.style.backgroundColor=\'#c82333\'; this.style.transform=\'scale(1.02)\'"
        onmouseout="this.style.backgroundColor=\'#dc3545\'; this.style.transform=\'scale(1)\'">
          <i class="mdi mdi-power me-2" style="vertical-align: middle;"></i>
          Sign Out
        </a>
      </li>';    

    // --- DOCUMENTATION (Always visible) ---
// --- DOCUMENTATION (Always visible) ---
    echo '<li class="nav-item" style="display: none;">
              <a class="nav-link text-light" href="docs/documentation.html">
                <i class="menu-icon mdi mdi-file-document"></i>
                <span class="menu-title">Documentation</span>
              </a>
            </li>
          </ul>
        </nav>
        <div class="main-panel">
        <div class="content-wrapper">
          <div class="row">
            <div class="col-sm-12">
              <div class="home-tab">';
     
 
      
      
}


function foot()
{
  $app_name = admin_resolve_app_name();
  $is_kingstar = (admin_detect_portal() === 'kingstar');
  $asset = BASE_URL . 'assets/';
  $load_dashboard_js = (basename($_SERVER['SCRIPT_NAME'] ?? '') === 'index.php');
  if ($is_kingstar) {
    $footer_left = '<span class="sk-footer-brand">' . htmlspecialchars($app_name) . ' <span class="sk-footer-gold">Admin Panel</span></span>';
  } else {
    $footer_left = '<span class="text-muted text-center text-sm-left d-block d-sm-inline-block">Premium <a href="https://www.bootstrapdash.com/" target="_blank">Bootstrap admin template</a> from BootstrapDash.</span>';
  }
  echo '  
                
              </div>
            </div>
          </div>
        </div>
        <footer class="footer">
          <div class="d-sm-flex justify-content-center justify-content-sm-between">
            ' . $footer_left . '
            <span class="float-none float-sm-end d-block mt-1 mt-sm-0 text-center">© ' . date('Y') . ' ' . htmlspecialchars($app_name) . '. All rights reserved.</span>
          </div>
        </footer>
        </div>
      </div>
    </div>
  <script src="' . $asset . 'vendors/js/vendor.bundle.base.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>';
  if ($is_kingstar) {
    echo '
  <script src="' . $asset . 'js/admin_bootstrap_compat.js?v=20260805b"></script>';
  }
  echo '
  <script src="' . $asset . 'vendors/bootstrap-datepicker/bootstrap-datepicker.min.js"></script>
  <script src="' . $asset . 'vendors/chart.js/chart.umd.js"></script>
  <script src="' . $asset . 'vendors/progressbar.js/progressbar.min.js"></script>
  <script src="' . $asset . 'js/off-canvas.js"></script>
  <script src="' . $asset . 'js/admin_responsive.js?v=20260805a"></script>
  <script src="' . $asset . 'js/template.js"></script>';
  if ($is_kingstar) {
    echo '
  <script src="' . $asset . 'js/admin_sidebar_guard.js?v=20260805a"></script>';
  }
  echo '
  <script src="' . $asset . 'js/admin_i18n.js"></script>
  <script src="' . $asset . 'js/settings.js"></script>
  <script src="' . $asset . 'js/hoverable-collapse.js"></script>
  <script src="' . $asset . 'js/todolist.js"></script>
  <script src="' . $asset . 'js/jquery.cookie.js" type="text/javascript"></script>';
  if ($load_dashboard_js) {
    echo '
  <script src="' . $asset . 'js/dashboard.js"></script>';
  }
  if ($is_kingstar) {
    echo '
  <script src="' . $asset . 'js/admin_navbar_fix.js?v=20260806b"></script>
  <script src="' . $asset . 'vendors/datatables.net/jquery.dataTables.js"></script>
  <script src="' . $asset . 'vendors/datatables.net-bs4/dataTables.bootstrap4.js"></script>
  <script src="' . $asset . 'js/admin_datatable_init.js?v=20260815b"></script>';
  }
  $idleLogoutUrl = BASE_URL . '../login/logout.php?reason=idle';
  $idleMs = 10 * 60 * 1000;
  echo '
  <script>
  (function () {
    var IDLE_MS = ' . (int) $idleMs . ';
    var logoutUrl = ' . json_encode($idleLogoutUrl) . ';
    var timer = null;
    function goLogout() {
      try { localStorage.clear(); sessionStorage.clear(); } catch (e) {}
      window.location.href = logoutUrl;
    }
    function bump() {
      if (timer) clearTimeout(timer);
      timer = setTimeout(goLogout, IDLE_MS);
    }
    ["mousemove","mousedown","keydown","scroll","touchstart","click"].forEach(function (ev) {
      document.addEventListener(ev, bump, { passive: true });
    });
    document.addEventListener("visibilitychange", function () {
      if (!document.hidden) bump();
    });
    bump();
  })();
  </script>
  </body>
    </html>';
}
?>

