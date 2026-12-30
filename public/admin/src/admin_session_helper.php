<?php
/**
 * Admin session restore + permission context for sidebar.
 */

$adminStaffHelper = dirname(__DIR__, 2) . '/admin_staff_access_helper.php';
if (is_file($adminStaffHelper)) {
    require_once $adminStaffHelper;
}

if (!function_exists('admin_try_remember_login')) {
    function admin_try_remember_login(mysqli $conn): bool
    {
        if (!empty($_SESSION['user_id'])) {
            return true;
        }

        if (empty($_COOKIE['remember'])) {
            return false;
        }

        $value = (string) $_COOKIE['remember'];
        $parts = explode(':', $value, 2);
        if (count($parts) !== 2) {
            return false;
        }

        [$selector, $token] = $parts;
        if ($selector === '' || $token === '') {
            return false;
        }

        $stmt = $conn->prepare('SELECT admin_id, token_hash, expires_at FROM remember_tokens WHERE selector = ?');
        if (!$stmt) {
            return false;
        }

        $stmt->bind_param('s', $selector);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$res) {
            return false;
        }

        if (new DateTime() > new DateTime($res['expires_at'])) {
            $del = $conn->prepare('DELETE FROM remember_tokens WHERE selector = ?');
            if ($del) {
                $del->bind_param('s', $selector);
                $del->execute();
                $del->close();
            }
            return false;
        }

        if (!hash_equals((string) $res['token_hash'], hash('sha256', $token))) {
            return false;
        }

        $aStmt = $conn->prepare('SELECT id, role, is_active FROM admins WHERE id = ? LIMIT 1');
        if (!$aStmt) {
            return false;
        }

        $aStmt->bind_param('i', $res['admin_id']);
        $aStmt->execute();
        $adminRow = $aStmt->get_result()->fetch_assoc();
        $aStmt->close();

        if (!$adminRow || (int) ($adminRow['is_active'] ?? 1) !== 1) {
            $del = $conn->prepare('DELETE FROM remember_tokens WHERE selector = ?');
            if ($del) {
                $del->bind_param('s', $selector);
                $del->execute();
                $del->close();
            }
            return false;
        }

        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $adminRow['id'];
        $_SESSION['role'] = (string) ($adminRow['role'] ?? '');
        $_SESSION['admin_last_activity'] = time();
        return true;
    }
}

if (!function_exists('admin_idle_timeout_seconds')) {
    /** Auto-logout if admin panel is left idle (10 minutes). */
    function admin_idle_timeout_seconds(): int
    {
        return 10 * 60;
    }
}

if (!function_exists('admin_clear_remember_cookie')) {
    function admin_clear_remember_cookie(?mysqli $conn = null): void
    {
        if (!empty($_COOKIE['remember'])) {
            $value = (string) $_COOKIE['remember'];
            $parts = explode(':', $value, 2);
            $selector = $parts[0] ?? '';
            if ($selector !== '' && $conn instanceof mysqli) {
                $del = $conn->prepare('DELETE FROM remember_tokens WHERE selector = ?');
                if ($del) {
                    $del->bind_param('s', $selector);
                    $del->execute();
                    $del->close();
                }
            }
            setcookie('remember', '', [
                'expires' => time() - 3600,
                'path' => '/',
                'domain' => '',
                'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
    }
}

if (!function_exists('admin_force_logout')) {
    function admin_force_logout(string $reason = 'session_expired'): void
    {
        global $conn;
        admin_clear_remember_cookie($conn instanceof mysqli ? $conn : null);
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
        $q = $reason !== '' ? ('?error=' . urlencode($reason === 'idle'
            ? 'Session expired after 10 minutes of inactivity. Please login again.'
            : $reason)) : '';
        header('Location: ' . BASE_URL . '../login/' . $q);
        exit();
    }
}

if (!function_exists('admin_touch_activity_or_expire')) {
    function admin_touch_activity_or_expire(): void
    {
        if (empty($_SESSION['user_id'])) {
            return;
        }
        $now = time();
        $last = (int) ($_SESSION['admin_last_activity'] ?? 0);
        if ($last > 0 && ($now - $last) > admin_idle_timeout_seconds()) {
            admin_force_logout('idle');
        }
        $_SESSION['admin_last_activity'] = $now;
    }
}

if (!function_exists('admin_load_user_context')) {
    function admin_load_user_context(): void
    {
        global $conn, $user_permissions, $user_role, $login_user_name;

        $user_permissions = [];
        $user_role = 'user';
        $login_user_name = '';

        if (!isset($_SESSION['user_id']) || !$conn instanceof mysqli) {
            return;
        }

        $colCheck = @$conn->query('SHOW COLUMNS FROM admins LIKE \'is_active\'');
        if (!$colCheck || $colCheck->num_rows === 0) {
            @$conn->query('ALTER TABLE admins ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER role');
        }

        $suspendMsg = urlencode('Your staff access has been suspended due to a policy violation. For assistance, please contact support.');
        $suspendRedirect = BASE_URL . '../login/?error=' . $suspendMsg;

        $stmt = $conn->prepare('SELECT username, role, country, is_active FROM admins WHERE id = ?');
        if (!$stmt) {
            return;
        }

        $stmt->bind_param('i', $_SESSION['user_id']);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result ? $result->fetch_assoc() : null;
        $stmt->close();

        if (!$row || (int) ($row['is_active'] ?? 1) !== 1) {
            $_SESSION = [];
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_destroy();
            }
            header('Location: ' . $suspendRedirect);
            exit();
        }

        $login_user_name = htmlspecialchars((string) $row['username']);
        $user_role = (string) $row['role'];
        $_SESSION['role'] = $user_role;
        $_SESSION['country'] = $row['country'];

        if (strtolower(trim((string) $user_role)) === 'admin') {
            $user_permissions = 'ALL';
            return;
        }

        // Country Super Admin / AM / sub_admin: load DB perms + mandatory builtin floor
        require_once dirname(__DIR__, 2) . '/admin_staff_access_helper.php';

        $p_stmt = $conn->prepare('SELECT permission_key FROM admin_permissions WHERE admin_id = ?');
        if ($p_stmt) {
            $p_stmt->bind_param('i', $_SESSION['user_id']);
            $p_stmt->execute();
            $p_res = $p_stmt->get_result();
            while ($p_row = $p_res->fetch_assoc()) {
                $user_permissions[] = $p_row['permission_key'];
            }
            $p_stmt->close();
        }

        if (function_exists('admin_staff_builtin_keys')) {
            $builtin = admin_staff_builtin_keys((string) $user_role);
            if (in_array('*', $builtin, true)) {
                $user_permissions = 'ALL';
                return;
            }
            if ($builtin !== []) {
                $user_permissions = array_values(array_unique(array_merge($user_permissions, $builtin)));
            }
        }
    }
}

if (!function_exists('admin_require_login')) {
    function admin_require_login(): void
    {
        global $conn;

        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        if (!isset($_SESSION['user_id']) && $conn instanceof mysqli) {
            admin_try_remember_login($conn);
        }

        if (!isset($_SESSION['user_id'])) {
            header('Location: ' . BASE_URL . '../login/');
            exit();
        }

        admin_touch_activity_or_expire();
        admin_load_user_context();
    }
}

if (!function_exists('admin_site_origin')) {
    function admin_site_origin(): string
    {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        return $scheme . '://' . $host;
    }
}

if (!function_exists('admin_manager_url')) {
    function admin_manager_url(): string
    {
        return admin_site_origin() . '/admin_manager.php';
    }
}

if (!function_exists('admin_staff_form_url')) {
    function admin_staff_form_url(): string
    {
        return admin_site_origin() . '/staff_application.php';
    }
}

if (!function_exists('admin_login_url')) {
    function admin_login_url(): string
    {
        return admin_site_origin() . '/admin/login/';
    }
}

if (!function_exists('admin_is_kingstar_host')) {
    /**
     * Swan Star = one project. Admin UI may be kingstarvoice or shaheenstar domain;
     * public/mobile APIs always run on swanstarvoice.online.
     */
    function admin_is_kingstar_host(?string $host = null): bool
    {
        $host = $host ?? (isset($_SERVER['HTTP_HOST']) ? strtolower($_SERVER['HTTP_HOST']) : '');
        return strpos($host, 'swanstarvoice.online') !== false
            || strpos($host, 'swanstarvoice.online') !== false
            || strpos($host, 'shaheen') !== false;
    }
}

if (!function_exists('admin_detect_portal')) {
    /**
     * Detect portal from HTTP host and server install path (reliable on all vhosts).
     */
    function admin_detect_portal(): string
    {
        $host = isset($_SERVER['HTTP_HOST']) ? strtolower($_SERVER['HTTP_HOST']) : '';
        $host = explode(':', $host)[0];
        $installPath = str_replace('\\', '/', strtolower(__DIR__));

        if (strpos($host, 'swanstarvoice.online') !== false || strpos($installPath, '/swanstar/') !== false) {
            return 'swanstar';
        }
        return 'swanstar';
    }
}

if (!function_exists('admin_resolve_app_name')) {
    /** Display name in admin UI. King Star + Shaheen = one project (Swan Star), Shaheen APIs. */
    function admin_resolve_app_name(): string
    {
        switch (admin_detect_portal()) {
            case 'swanstar':
            case 'kingstar':
                return 'Swan Star';
            case 'oniza':
                return 'Swan Star';
            case 'foorparty':
                return 'FoorParty';
            case 'masat':
                return 'Masat Voice';
            default:
                return 'Admin';
        }
    }
}

if (!function_exists('admin_api_base_url')) {
    /** Shaheen API domain for King Star/Shaheen shared project. */
    function admin_api_base_url(): string
    {
        return 'https://swanstarvoice.online';
    }
}

if (!function_exists('admin_resolve_logo_file')) {
    /**
     * Per-portal logo file under assets/images/.
     */
    function admin_resolve_logo_file(): string
    {
        $exists = function (string $file): bool {
            return is_file(__DIR__ . '/assets/images/' . $file);
        };

        $pick = function (array $candidates) use ($exists): ?string {
            foreach ($candidates as $file) {
                if ($exists($file)) {
                    return $file;
                }
            }
            return null;
        };

        switch (admin_detect_portal()) {
            case 'foorparty':
                $logo = $pick(['logo-foorparty.png', 'logo-foorparty.jpeg', 'logo-foorparty.jpg']);
                if ($logo !== null) {
                    return $logo;
                }
                break;
            case 'oniza':
                $logo = $pick(['logo-drozly.png', 'logo-drozly.jpeg']);
                if ($logo !== null) {
                    return $logo;
                }
                break;
            case 'masat':
                $logo = $pick(['logo-masat.jpeg', 'logo-masat.png', 'logo-shaheen.jpeg']);
                if ($logo !== null) {
                    return $logo;
                }
                break;
            case 'swanstar':
                $logo = $pick(['logo.png', 'logo.jpeg', 'logo.jpg']);
                if ($logo !== null) {
                    return $logo;
                }
                break;
            case 'kingstar':
                $logo = $pick(['logo.png', 'logo.jpeg', 'logo.jpg', 'logo1.jpeg']);
                if ($logo !== null) {
                    return $logo;
                }
                break;
        }

        if (admin_detect_portal() === 'foorparty') {
            return 'logo-foorparty.png';
        }
        if (admin_detect_portal() === 'oniza') {
            return 'logo-drozly.png';
        }

        $generic = $pick(['logo-shaheen.jpeg', 'logo1.jpeg', 'logo.jpeg']);
        return $generic ?? 'logo1.jpeg';
    }
}

if (!function_exists('admin_favicon_file')) {
    function admin_favicon_file(): string
    {
        return admin_resolve_logo_file();
    }
}

if (!function_exists('admin_logo_url')) {
    function admin_logo_url(): string
    {
        $file = admin_resolve_logo_file();
        return BASE_URL . 'assets/images/' . $file;
    }
}

if (!function_exists('admin_is_super_admin')) {
    function admin_is_super_admin(): bool
    {
        global $user_role;
        return strtolower(trim((string) $user_role)) === 'admin';
    }
}

if (!function_exists('admin_is_country_super_admin')) {
    function admin_is_country_super_admin(): bool
    {
        global $user_role;
        return strtolower(trim((string) $user_role)) === 'super_admin';
    }
}

if (!function_exists('admin_get_country')) {
    function admin_get_country(): string
    {
        return trim((string) ($_SESSION['country'] ?? ''));
    }
}

if (!function_exists('admin_country_scope_sql')) {
    /**
     * Returns WHERE clause fragment + types + params to scope a query to the admin's country.
     * God admins (role=admin) get no restriction.
     * Super_admin + sub-admins with a non-Global country get WHERE col = ?
     * 'Global' or empty country = no restriction.
     */
    function admin_country_scope_sql(string $col, string &$types, array &$params): string
    {
        if (admin_is_super_admin()) {
            return '';
        }
        $country = admin_get_country();
        if ($country === '' || strcasecmp($country, 'Global') === 0) {
            return '';
        }
        $types .= 's';
        $params[] = $country;
        return " AND {$col} = ?";
    }
}

if (!function_exists('admin_valid_permission_keys')) {
    /** Whitelist — must match created.php checkboxes and function.php check_access keys. */
    function admin_valid_permission_keys(): array
    {
        return [
            'dashboard', 'user_management', 'role_management', 'badge_management', 'track_activity',
            'invite_management', 'change_user_id', 'account_deletion_requests', 'mall_send', 'gift_trans',
            'bd_center', 'room_sending', 'room_theme', 'admin_room_theme_approve', 'custom_room_themes',
            'movement', 'user_id_change', 'merchant_coins_history_2', 'general_ban',
            'host_to_merchant_send_history', 'merchant_coins_history', 'add_remove_merchant',
            'coin_seller_manage', 'mastermind', 'user_ban', 'badges', 'merchant_manage', 'user_to_merchant',
            'vip', 'level', 'wealth_level_management', 'gifting', 'sticker_management', 'mall', 'payments',
            'rooms', 'admin_messages', 'feedback', 'chat_management', 'channel_management', 'cp_transactions',
            'user_gold_earnings', 'daily_reward', 'tags', 'sub_admin_manage', 'banners', 'family_management',
            'family_level_management', 'broadcast_message_management', 'lucky_bag_management', 'apk_upload',
            'cp_relationship_management', 'room_weekly_level_management', 'ban_appeals',
            'can_manage_play_payments', 'unique_id_delete',
            'wallet', 'user_coin_report', 'user_exchange', 'withdraw_user', 'withdraw_main', 'agency_manage', 'agency_view',
            'play_billing_settings', 'password_centre', 'privacy_policy',
            'game_providers', 'sud_games', 'fahswe_games', 'hiveplay_games', 'wavegames', 'leadercc_games',
            'zego_settings', 'voice_engine',
            'gift_send_settings', 'agent_commission_settings', 'lucky_gift_settings', 'feature_flags', 'event_gifting',
            'pk_mode', 'antiban', 'seat_time', 'user_verification',
            'app_administrator', 'mic_themes', 'bd_agencies', 'ip_ban', 'admin_seller_recharge',
            'customer_service',
            'vip_system', 'svip_system', 'mall_history', 'birthday_gifts',
            'agency_country_salary', 'agency_salary_payouts', 'agency_host_salary_payouts', 'staff_payouts', 'staff_directory',
        ];
    }
}

if (!function_exists('admin_sanitize_permissions')) {
    /** @param mixed $raw */
    function admin_sanitize_permissions($raw): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $allowed = array_flip(admin_valid_permission_keys());
        $out = [];
        foreach ($raw as $perm) {
            $key = strtolower(trim((string) $perm));
            if ($key !== '' && isset($allowed[$key])) {
                $out[$key] = true;
            }
        }
        return array_keys($out);
    }
}

if (!function_exists('admin_permission_catalog')) {
    /** Catalog with titles & labels for sub-admin permission checkboxes. */
    function admin_permission_catalog(): array
    {
        return [
            'Staff & Agency' => [
                'staff_directory' => 'Staff Directory (Export)',
                'staff_payouts' => 'Staff Payouts',
                'app_administrator' => 'App Staff Management',
                'agency_manage' => 'Agency Management',
                'agency_view' => 'Agency View',
                'agency_country_salary' => 'Agency Country Salary',
                'agency_salary_payouts' => 'Agency Salary Payouts',
                'agency_host_salary_payouts' => 'Host Salary Payouts',
                'sub_admin_manage' => 'Sub-Admin Management',
                'bd_agencies' => 'BD Voice Agencies',
                'bd_center' => 'BD Center',
            ],
            'User & Account Management' => [
                'user_management' => 'User Management',
                'customer_service' => 'Customer Support Agents',
                'change_user_id' => 'Change User ID',
                'user_id_change' => 'User ID Change',
                'unique_id_delete' => 'Delete Unique ID',
                'user_verification' => 'User Verification',
                'account_deletion_requests' => 'Account Deletion Requests',
                'user_ban' => 'User Ban',
                'ip_ban' => 'IP Ban',
                'general_ban' => 'General Ban',
                'ban_appeals' => 'Ban Appeals',
                'antiban' => 'Anti-Ban & Kick',
                'role_management' => 'Role Management',
                'badge_management' => 'Badge Management',
                'badges' => 'Badges',
            ],
            'Finance & Economy' => [
                'wallet' => 'Wallet Management',
                'user_exchange' => 'User Exchange',
                'withdraw_main' => 'Withdrawals Main',
                'withdraw_user' => 'User Withdrawal Requests',
                'user_coin_report' => 'User Coin Report',
                'user_gold_earnings' => 'User Gold Earnings',
                'payments' => 'Payments',
                'can_manage_play_payments' => 'Play Payments',
                'play_billing_settings' => 'Play Billing Settings',
                'coin_seller_manage' => 'Coin Sellers',
                'admin_seller_recharge' => 'Admin Seller Recharge',
                'merchant_manage' => 'Merchants',
                'user_to_merchant' => 'User to Merchant',
            ],
            'Social & Rooms' => [
                'rooms' => 'Rooms Management',
                'seat_time' => 'Seat Time',
                'room_sending' => 'Room Sending',
                'room_theme' => 'Room Themes',
                'admin_room_theme_approve' => 'Approve Room Themes',
                'custom_room_themes' => 'Custom Room Themes',
                'mic_themes' => 'Mic Themes',
                'pk_mode' => 'PK Mode',
                'chats' => 'Chat Management',
                'channel_management' => 'Channel Management',
                'cp_relationship_management' => 'CP Relationship Management',
                'cp_transactions' => 'CP Transactions',
            ],
            'Gifts, VIP & Mall' => [
                'gifting' => 'Gifting',
                'gift_send_settings' => 'Gift Send Settings',
                'agent_commission_settings' => 'Agent Commission Collect',
                'lucky_gift_settings' => 'Lucky Gift Settings',
                'event_gifting' => 'Event Gifting',
                'birthday_gifts' => 'Birthday Gifts',
                'gift_trans' => 'Gift Transactions',
                'lucky_bag_management' => 'Lucky Bag Management',
                'mall' => 'Mall',
                'mall_send' => 'Send Mall Items',
                'mall_history' => 'Mall Send History',
                'sticker_management' => 'Sticker Management',
                'vip' => 'VIP',
                'vip_system' => 'VIP System',
                'svip_system' => 'SVIP System',
                'level' => 'Level',
                'wealth_level_management' => 'Wealth Level Management',
            ],
            'System & Content' => [
                'dashboard' => 'Dashboard',
                'track_activity' => 'Track Activity',
                'banners' => 'Banners',
                'broadcast_message_management' => 'Broadcast Messages',
                'apk_upload' => 'APK Upload',
                'admin_messages' => 'Admin Messages',
                'feedback' => 'Feedback',
                'daily_reward' => 'Daily Rewards',
                'tags' => 'Tags',
                'family_management' => 'Family Management',
                'family_level_management' => 'Family Level',
                'game_providers' => 'Game Providers',
                'zego_settings' => 'Zego Settings',
                'voice_engine' => 'Voice Engine',
            ],
        ];
    }
}

if (!function_exists('admin_page_permission_map')) {
    /**
     * Map admin page script => required permission key(s).
     * Sub-admins can only open pages listed here if they have the key.
     */
    function admin_page_permission_map(): array
    {
        return [
            'bulk_user_tools.php' => 'user_management',
            'password_centre.php' => 'password_centre',
            'privacy_policy_management.php' => 'privacy_policy',
            'role_management.php' => 'role_management',
            'app_staff_roles.php' => 'app_administrator',
            'app_staff_overview_api.php' => 'app_administrator',
            'app_staff_overview_print.php' => 'app_administrator',
            'badge_management.php' => 'badge_management',
            'track_activity.php' => 'track_activity',
            'invite_management.php' => 'invite_management',
            'family_management.php' => 'family_management',
            'family_level_management.php' => 'family_level_management',
            'cp_relationship_management.php' => 'cp_relationship_management',
            'room_weekly_level_management.php' => 'room_weekly_level_management',
            'broadcast_message_management.php' => 'broadcast_message_management',
            'lucky_bag_management.php' => 'lucky_bag_management',
            'create_user.php' => 'sub_admin_manage',
            'view_admin_activity.php' => 'track_activity',
            'admin_send_item.php' => 'mall_send',
            'coin_seller_management.php' => 'coin_seller_manage',
            'admin_seller_recharge.php' => 'admin_seller_recharge',
            'top_rechargers.php' => ['user_coin_report', 'top_rechargers', 'coin_seller_manage', 'admin_seller_recharge'],
            'top_rechargers_api.php' => ['user_coin_report', 'top_rechargers', 'coin_seller_manage', 'admin_seller_recharge'],
            'top_rechargers_print.php' => ['user_coin_report', 'top_rechargers', 'coin_seller_manage', 'admin_seller_recharge'],
            'mastermind_management.php' => 'mastermind',
            'mic_themes.php' => 'mic_themes',
            'bd_voice_agency.php' => 'bd_agencies',
            'ip_ban_management.php' => 'ip_ban',
            'event_gifting.php' => 'event_gifting',
            'vip_system.php' => 'vip_system',
            'svip_system.php' => 'svip_system',
            'ban_appeals.php' => 'ban_appeals',
            'antiban_kick.php' => 'antiban',
            'user_verification.php' => 'user_verification',
            'customer_service.php' => 'customer_service',
            'mal.php' => 'mall',
            'wallet.php' => 'wallet',
            'user_coin_report.php' => 'user_coin_report',
            'game_win_report.php' => 'user_coin_report',
            'simple_coin_summary.php' => 'user_coin_report',
            'user_exchange.php' => 'user_exchange',
            'unique_id_delete.php' => 'unique_id_delete',
            'change_user_id.php' => 'change_user_id',
            'account_deletion_requests.php' => 'account_deletion_requests',
            'mall_send.php' => 'mall_send',
            'mall_send_history.php' => 'mall_history',
            'birthday_gifts.php' => 'birthday_gifts',
            'gift_trans.php' => 'gift_trans',
            'db_senr.php' => 'bd_center',
            'room_sending.php' => 'room_sending',
            'theme.php' => 'room_theme',
            'then.php' => 'admin_room_theme_approve',
            'custom_room_themes.php' => 'custom_room_themes',
            'admin_posts_ui_html.php' => 'movement',
            'userid.php' => 'user_id_change',
            'transaction_history.php' => 'merchant_coins_history_2',
            '3.php' => 'general_ban',
            'host.php' => 'host_to_merchant_send_history',
            '2.php' => 'merchant_coins_history',
            'add_remove_merchant.php' => 'add_remove_merchant',
            'user_ban.php' => 'user_ban',
            'badges_management.php' => 'badges',
            'merchant.php' => 'merchant_manage',
            'user_to_merchant.php' => 'user_to_merchant',
            'vip.php' => 'vip',
            'level.php' => 'level',
            'wealth_level_management.php' => 'wealth_level_management',
            'gifting.php' => 'gifting',
            'gift_send_settings.php' => 'gift_send_settings',
            'agent_commission_settings.php' => 'agent_commission_settings',
            'lucky_gift_settings.php' => 'lucky_gift_settings',
            'feature_flags.php' => 'feature_flags',
            'sticker_management.php' => 'sticker_management',
            'paymenets.php' => 'payments',
            'play_payments.php' => 'can_manage_play_payments',
            'play_billing_settings.php' => 'play_billing_settings',
            'rooms.php' => 'rooms',
            'pk_mode_management.php' => 'pk_mode',
            'seat_time.php' => 'seat_time',
            'adminmessagesend.php' => 'admin_messages',
            'feedback.php' => 'feedback',
            'chats.php' => 'chat_management',
            'channel_management.php' => 'channel_management',
            'cp_transactions.php' => 'cp_transactions',
            'user_gold_earnings.php' => 'user_gold_earnings',
            'daily_reward.php' => 'daily_reward',
            'tagManagment.php' => 'tags',
            'created.php' => 'sub_admin_manage',
            'withdrawals.php' => 'withdraw_main',
            'user_withdrawal_requests.php' => 'withdraw_user',
            'AgencyManagment.php' => 'agency_manage',
            'agency_requests.php' => 'agency_manage',
            'agency_pk_event.php' => 'agency_manage',
            'view_agencies.php' => 'agency_view',
            'agency_country_salary.php' => 'agency_country_salary',
            'agency_country_salary_api.php' => 'agency_country_salary',
            'agency_country_salary_print.php' => 'agency_country_salary',
            'agency_agent_salary_approval.php' => 'agency_country_salary',
            'agency_agent_salary_approval_print.php' => 'agency_country_salary',
            'agency_salary_payouts.php' => 'agency_salary_payouts',
            'agency_host_salary_payouts.php' => 'agency_host_salary_payouts', 'agency_host_salary_payouts', 'agency_host_salary_payouts',
            'agency_salary_payouts_api.php' => 'agency_salary_payouts',
            'agency_salary_payouts_print.php' => 'agency_salary_payouts',
            'agency_salary_reversals.php' => 'agency_salary_payouts',
            'agency_salary_reversals_api.php' => 'agency_salary_payouts',
            'agency_salary_reversals_print.php' => 'agency_salary_payouts',
            'agency_salary_reversal.php' => 'agency_salary_payouts',
            'agency_salary_reversal_api.php' => 'agency_salary_payouts',
            'agency_salary_reversal_print.php' => 'agency_salary_payouts',
            'staff_payouts.php' => 'staff_payouts',
            'staff_payouts_api.php' => 'staff_payouts',
            'staff_payouts_print.php' => 'staff_payouts',
            'staff_payouts_approval.php' => 'staff_payouts',
            'staff_payouts_approval_print.php' => 'staff_payouts',
            'staff_salary_approval.php' => 'staff_payouts',
            'staff_salary_approval_print.php' => 'staff_payouts',
            'staff_directory.php' => 'staff_directory',
            'staff_directory_api.php' => 'staff_directory',
            'staff_directory_print.php' => 'staff_directory',
            'home_scree_banner.php' => 'banners',
            'home_slider_banners.php' => 'banners',
            'top_room_frames.php' => 'banners',
            'apk_upload.php' => 'apk_upload',
            'zego_settings.php' => 'zego_settings',
            'voice_engine_settings.php' => 'voice_engine',
            'hiveplay_game_visibility.php' => 'hiveplay_games',
            'fahswe_game_visibility.php' => 'fahswe_games',
            'sud_game_visibility.php' => 'sud_games',
            'wavegames_game_visibility.php' => 'wavegames',
            'leadercc_game_visibility.php' => 'leadercc_games',
            'game_providers.php' => 'game_providers',
            'index.php' => 'dashboard',
            'user-management.php' => 'user_management',
        ];
    }
}

if (!function_exists('admin_permission_denied_page')) {
    function admin_permission_denied_page(): void
    {
        echo '<div class="content-wrapper"><div class="alert alert-danger m-4">'
            . '<i class="mdi mdi-lock"></i> You do not have permission to access this page. '
            . 'Contact the app owner if you need access.</div></div>';
        foot();
        exit;
    }
}

if (!function_exists('admin_enforce_page_permission')) {
    /** Block sub-admins from opening pages via direct URL without permission. */
    function admin_enforce_page_permission(): void
    {
        $script = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        $godOnly = ['staff_applications.php', 'payment_proofs.php', 'api_health_monitor.php', 'review_rewards.php', 'unified_admin_password.php'];

        if (admin_is_super_admin()) {
            return;
        }

        if ($script === '' || in_array($script, ['profile.php', 'update_profile.php', 'change_admin_password.php'], true)) {
            return;
        }

        if (in_array($script, $godOnly, true)) {
            admin_permission_denied_page();
        }

        // God already returned. These stay with the owner and country super admin only.
        $ownerAndCountrySuper = ['super_admin_dashboard.php', 'super_admin_ban.php', 'agency_stats.php'];
        if (in_array($script, $ownerAndCountrySuper, true)) {
            if (!admin_is_country_super_admin()) {
                admin_permission_denied_page();
            }
            return;
        }

        // Country Super Admin no longer bypasses all pages — uses permission floor + extras
        $map = admin_page_permission_map();
        if (!isset($map[$script])) {
            admin_permission_denied_page();
        }

        $required = $map[$script];
        if (is_array($required)) {
            foreach ($required as $key) {
                if (check_access($key)) {
                    return;
                }
            }
            admin_permission_denied_page();
        }

        if (!check_access($required)) {
            admin_permission_denied_page();
        }
    }
}

