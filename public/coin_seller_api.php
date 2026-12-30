<?php
/**
 * Coin Seller System API
 * Endpoint: coin_seller_api.php
 *
 * Auth: Bearer $API_TOKEN (same as other admin/client APIs)
 *
 * Actions (POST/GET `action`):
 *  Admin:
 *    list | create | update | delete | suspend | activate | change_type | add_coins
 *    seller_history | user_history | report | transactions
 *  Seller / App:
 *    list_public | my_profile | give_coins (screenshot required for users)
 *    my_credits | user_credits | my_transactions
 */

include __DIR__ . '/config.php';
include_once __DIR__ . '/coin_seller_helpers.php';
$fcm_config = __DIR__ . '/fcm_config.php';
if (is_file($fcm_config)) {
    include_once $fcm_config;
}
include_once __DIR__ . '/fcm_send_helper.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Authorization, Content-Type, X-Requested-With');
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = [];
}
$input = array_merge($_GET, $_POST, $input);

$headers = function_exists('apache_request_headers') ? apache_request_headers() : [];
if (!is_array($headers)) {
    $headers = [];
}
$headers_lc = [];
foreach ($headers as $hk => $hv) {
    $headers_lc[strtolower((string)$hk)] = $hv;
}

$token = $headers_lc['authorization']
    ?? ($_SERVER['HTTP_AUTHORIZATION'] ?? '')
    ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '')
    ?? '';

if ($token === '') {
    $rawTok = trim((string)($input['token'] ?? $input['api_token'] ?? ''));
    if ($rawTok !== '') {
        $token = (stripos($rawTok, 'Bearer ') === 0) ? $rawTok : 'Bearer ' . $rawTok;
    }
}

$action = strtolower(trim((string)($input['action'] ?? 'list')));
$is_public_action = in_array($action, ['list_public', 'get_sellers'], true);

if (!$is_public_action && $token !== "Bearer $API_TOKEN" && $token !== $API_TOKEN) {
    if (session_status() === PHP_SESSION_NONE) {
        @session_start();
    }
    $is_admin_session = !empty($_SESSION['user_id']) && (
        ($_SESSION['role'] ?? '') === 'admin'
        || ($_SESSION['role'] ?? '') === 'subadmin'
        || !empty($_SESSION['permissions'])
        || !empty($_SESSION['admin_id'])
    );
    if (!$is_admin_session) {
        echo json_encode(['status' => 'error', 'message' => 'Unauthorized access']);
        exit;
    }
}

coin_seller_ensure_schema($conn);

try {
    switch ($action) {
        case 'list':
        case 'list_sellers':
            handle_list_sellers($conn, $input, false);
            break;
        case 'list_public':
        case 'get_sellers':
            handle_list_sellers($conn, $input, true);
            break;
        case 'get':
        case 'my_profile':
            handle_get_seller($conn, $input);
            break;
        case 'create':
        case 'create_seller':
            handle_create_seller($conn, $input);
            break;
        case 'update':
        case 'edit':
            handle_update_seller($conn, $input);
            break;
        case 'delete':
        case 'remove':
            handle_delete_seller($conn, $input);
            break;
        case 'suspend':
            handle_set_status($conn, $input, 'suspended');
            break;
        case 'activate':
            handle_set_status($conn, $input, 'active');
            break;
        case 'change_type':
        case 'set_type':
            handle_change_type($conn, $input);
            break;
        case 'add_coins':
        case 'admin_to_seller':
            handle_add_coins($conn, $input);
            break;
        case 'refund_coins':
        case 'admin_refund_seller':
            handle_refund_coins($conn, $input);
            break;
        case 'give_coins':
        case 'seller_to_user':
            handle_give_coins($conn, $input);
            break;
        case 'check_receiver':
        case 'lookup_receiver':
        case 'confirm_receiver':
            handle_check_receiver($conn, $input);
            break;
        case 'transactions':
        case 'my_transactions':
            handle_transactions($conn, $input);
            break;
        case 'seller_history':
            handle_seller_history($conn, $input);
            break;
        case 'user_history':
            handle_user_history($conn, $input);
            break;
        case 'my_credits':
        case 'user_credits':
            handle_user_credits($conn, $input);
            break;
        case 'report':
            handle_report($conn, $input);
            break;
        case 'admin_recharge_by_country':
        case 'admin_seller_recharge':
            handle_admin_recharge_by_country($conn, $input);
            break;
        case 'dashboard':
        case 'seller_dashboard':
            handle_seller_dashboard($conn, $input);
            break;
        case 'create_sub_seller':
        case 'dashboard_create_seller':
            handle_create_sub_seller($conn, $input);
            break;
        case 'my_team':
        case 'my_sub_sellers':
        case 'dashboard_team':
            handle_my_team($conn, $input);
            break;
        case 'exchange_status':
            handle_exchange_status($conn, $input);
            break;
        case 'set_exchange_pin':
            handle_set_exchange_pin($conn, $input);
            break;
        case 'exchange_pending_coins':
            handle_exchange_pending_coins($conn, $input);
            break;
        case 'exchange_history':
            handle_exchange_history($conn, $input);
            break;
        case 'admin_reset_exchange_pin':
            handle_admin_reset_exchange_pin($conn, $input);
            break;
        default:
            echo json_encode([
                'status' => 'error',
                'message' => 'Unknown action',
                'allowed' => [
                    'list', 'list_public', 'get', 'create', 'update', 'delete',
                    'suspend', 'activate', 'change_type', 'add_coins', 'refund_coins', 'give_coins',
                    'check_receiver', 'lookup_receiver', 'confirm_receiver',
                    'transactions', 'seller_history', 'user_history', 'my_credits', 'report',
                    'admin_recharge_by_country', 'admin_seller_recharge',
                    'dashboard', 'create_sub_seller', 'my_team',
                    'exchange_status', 'set_exchange_pin', 'exchange_pending_coins', 'exchange_history',
                    'admin_reset_exchange_pin',
                ],
            ]);
    }
} catch (Throwable $e) {
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}

// ---------------------------------------------------------------------------

function handle_list_sellers(mysqli $conn, array $in, bool $public_only): void
{
    $country = trim((string)($in['country'] ?? ''));
    $sellerRaw = trim((string)($in['seller_id'] ?? $in['merchant_id'] ?? ''));
    // A numeric seller_id is the viewer. CEO-style Unique IDs are a search, not the viewer.
    $viewerSource = $in['viewer_user_id'] ?? $in['viewer_id'] ?? 0;
    if (($viewerSource === 0 || $viewerSource === '' || $viewerSource === null) && $sellerRaw !== '' && ctype_digit($sellerRaw)) {
        $viewerSource = $sellerRaw;
    }
    $viewer_id = coin_seller_resolve_user_id($conn, $viewerSource);
    $type = trim((string)($in['seller_type'] ?? $in['type'] ?? ''));
    $status = trim((string)($in['seller_status'] ?? $in['status'] ?? ''));
    // Mobile may send the ID as q/search/keyword/id/unique_user_id/user_id.
    $q = trim((string)(
        $in['q']
        ?? $in['search']
        ?? $in['keyword']
        ?? $in['query']
        ?? $in['unique_user_id']
        ?? $in['unique_id']
        ?? $in['search_id']
        ?? $in['id']
        ?? ''
    ));
    // If app put the typed ID only in user_id / target_id (and seller_id is separate).
    // Mobile often sends seller_id=<me>&user_id=<typed search id>.
    if ($q === '') {
        $maybeName = trim((string)($in['name'] ?? $in['seller_name'] ?? ''));
        $maybeTarget = trim((string)($in['target_id'] ?? $in['receiver_id'] ?? $in['search_user_id'] ?? ''));
        if ($sellerRaw !== '' && !ctype_digit($sellerRaw)) {
            $q = $sellerRaw;
        } elseif ($maybeName !== '') {
            $q = $maybeName;
        } elseif ($maybeTarget !== '') {
            $q = $maybeTarget;
        } elseif (!empty($in['user_id'])) {
            $typed = trim((string)$in['user_id']);
            $viewerRaw = trim((string)($in['seller_id'] ?? $in['viewer_user_id'] ?? $in['merchant_id'] ?? $in['viewer_id'] ?? ''));
            // Use user_id as search when it is not the viewer id itself.
            if ($typed !== '' && ($viewerRaw === '' || strcasecmp($typed, $viewerRaw) !== 0)) {
                $q = $typed;
            }
        }
    }
    $admin_cf = function_exists('admin_country_filter') ? admin_country_filter() : null;
    if ($admin_cf !== null && $admin_cf !== '' && strcasecmp($admin_cf, 'Global') !== 0) {
        $country = $admin_cf;
    }

    // ID lookup must not collapse onto one resolved users.id. A display Unique ID
    // can equal another account's users.id; locking the list to the Unique ID
    // owner then hides the seller whose account id was typed.
    $resolvedId = 0;
    $idSearch = false;
    if ($q !== '') {
        require_once __DIR__ . '/unique_id_history_helpers.php';
        $resolvedId = unique_id_resolve_user_id($conn, $q);
        $idSearch = ctype_digit($q) || $resolvedId > 0;
    }

    $sql = "
        SELECT u.id, u.unique_user_id, u.username, u.name, u.email, u.phone, u.country, u.merchant,
               u.merchant_coins, u.seller_type, u.seller_whatsapp, u.seller_status,
               u.diamonds_locked, u.coins_locked, u.withdraw_suspended,
               u.seller_parent_id, u.profile_url, u.created_at
        FROM users u
        WHERE u.merchant = 1
    ";
    $types = '';
    $params = [];

    if ($public_only) {
        $sql .= " AND u.seller_status = 'active'";
    }

    // Exact ID search: return that seller even if outside viewer country.
    $skipCountryScope = $idSearch;
    $scope = coin_seller_viewer_list_scope($conn, $viewer_id, $country);
    if (!$skipCountryScope && $scope['mode'] === 'country') {
        $aliases = coin_seller_country_aliases($scope['country']);
        if (!empty($aliases)) {
            $placeholders = implode(',', array_fill(0, count($aliases), '?'));
            $sql .= " AND (u.country IN ($placeholders) OR u.seller_type = 'global')";
            $types .= str_repeat('s', count($aliases));
            foreach ($aliases as $al) {
                $params[] = $al;
            }
        } else {
            $sql .= " AND (u.country = ? OR u.seller_type = 'global')";
            $types .= 's';
            $params[] = $scope['country'];
        }
    }
    if ($type !== '' && in_array(strtolower($type), ['normal', 'super', 'global', 'merchant'], true)) {
        $sql .= " AND u.seller_type = ?";
        $types .= 's';
        $params[] = strtolower($type);
    }
    if ($status !== '' && in_array(strtolower($status), ['active', 'suspended'], true)) {
        $sql .= " AND u.seller_status = ?";
        $types .= 's';
        $params[] = strtolower($status);
    }
    if ($q !== '') {
        $like = '%' . $q . '%';
        $match = [];
        if ($idSearch) {
            $match[] = 'u.unique_user_id = ?';
            $match[] = 'CAST(u.id AS CHAR) = ?';
            $types .= 'ss';
            array_push($params, $q, $q);
            if ($resolvedId > 0) {
                $match[] = 'u.id = ?';
                $types .= 'i';
                $params[] = $resolvedId;
            }
            if (ctype_digit($q)) {
                $typedId = (int) $q;
                if ($typedId > 0 && $typedId !== $resolvedId) {
                    $match[] = 'u.id = ?';
                    $types .= 'i';
                    $params[] = $typedId;
                }
            }
        }
        // Name, username, and the other text fields stay available even when the
        // same string is also an account id or a Unique ID.
        $nameMatch = '(u.name LIKE ? OR u.username LIKE ? OR u.email LIKE ? OR CAST(u.id AS CHAR) LIKE ? OR u.seller_whatsapp LIKE ? OR u.phone LIKE ? OR u.unique_user_id LIKE ?)';
        $types .= 'sssssss';
        array_push($params, $like, $like, $like, $like, $like, $like, $like);
        if ($idSearch && $scope['mode'] === 'country') {
            $aliases = coin_seller_country_aliases($scope['country']);
            if (!empty($aliases)) {
                $placeholders = implode(',', array_fill(0, count($aliases), '?'));
                $nameMatch = '(' . $nameMatch . " AND (u.country IN ($placeholders) OR u.seller_type = 'global'))";
                $types .= str_repeat('s', count($aliases));
                foreach ($aliases as $al) {
                    $params[] = $al;
                }
            } else {
                $nameMatch = '(' . $nameMatch . " AND (u.country = ? OR u.seller_type = 'global'))";
                $types .= 's';
                $params[] = $scope['country'];
            }
        }
        $match[] = $nameMatch;
        $sql .= ' AND (' . implode(' OR ', $match) . ')';
    }

    if ($public_only || strtolower((string)($in['sort'] ?? '')) === 'balance') {
        // Highest agency stock (coins_wallet_balance) first per specification
        $sql .= " ORDER BY u.merchant_coins DESC, u.id DESC";
    } else {
        $sql .= " ORDER BY FIELD(u.seller_type,'global','merchant','super','normal'), u.merchant_coins DESC, u.id DESC";
    }

    $stmt = $conn->prepare($sql);
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $res = $stmt->get_result();
    $sellers = [];
    while ($row = $res->fetch_assoc()) {
        $sellers[] = coin_seller_public_row($row);
    }
    $stmt->close();

    $stats = [
        'total' => count($sellers),
        'normal' => 0,
        'super' => 0,
        'global' => 0,
        'merchant' => 0,
        'active' => 0,
        'suspended' => 0,
        'total_stock' => 0.0,
    ];
    foreach ($sellers as $s) {
        $stKey = $s['seller_type'] ?? 'normal';
        $stats[$stKey] = ($stats[$stKey] ?? 0) + 1;
        $stats[$s['seller_status']] = ($stats[$s['seller_status']] ?? 0) + 1;
        $stats['total_stock'] += (float)$s['merchant_coins'];
    }

    $recharge = coin_seller_admin_recharge_by_country($conn, $country);
    $stats['admin_recharge_coins'] = $recharge['total_coins'];
    $stats['admin_recharge_usd'] = $recharge['total_usd'];

    echo json_encode([
        'status' => 'success',
        'sellers' => $sellers,
        'merchants' => $sellers, // alias for Flutter/merchant clients
        'stats' => $stats,
        'admin_recharge' => $recharge,
        'country_filter' => $country !== '' ? $country : null,
    ]);
}

function handle_get_seller(mysqli $conn, array $in): void
{
    $id = coin_seller_resolve_user_id($conn, $in['seller_id'] ?? $in['merchant_id'] ?? $in['user_id'] ?? 0);
    if ($id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'seller_id required']);
        return;
    }
    $row = coin_seller_fetch($conn, $id);
    if (!$row || intval($row['merchant']) !== 1) {
        echo json_encode(['status' => 'error', 'message' => 'Seller not found']);
        return;
    }
    if (!coin_seller_is_active($row)) {
        echo json_encode(coin_seller_suspended_response($row));
        return;
    }

    $seller_row = coin_seller_public_row($row);
    $perms = coin_seller_dashboard_permissions($row);
    $wallet = coin_seller_wallet_fields($row);
    $create_options = array_values(array_filter([
        $perms['can_create_normal'] ? 'normal' : null,
        $perms['can_create_super'] ? 'super' : null,
    ]));

    $rawExBal = (float)($row['exchange_balance'] ?? 0);
    $exBal = (floor($rawExBal) == $rawExBal) ? (int)$rawExBal : $rawExBal;
    $pinSet = !empty($row['exchange_pin_hash']);

    echo json_encode([
        'status' => 'success',
        'seller' => $seller_row,
        'wallet' => $wallet,
        'permissions' => $perms,
        'create_options' => $create_options,
        'coins_wallet_key' => $wallet['coins_wallet_key'],
        'coins_wallet_label' => $wallet['coins_wallet_label'],
        'coins_wallet_balance' => $wallet['coins_wallet_balance'],
        'exchange_balance' => $exBal,
        'exchange_pin_set' => $pinSet,
        'pin_set' => $pinSet,
        'country' => $row['country'] ?? '',
    ]);
}

function handle_create_seller(mysqli $conn, array $in): void
{
    $user_id = intval($in['user_id'] ?? $in['seller_id'] ?? 0);
    $type = coin_seller_normalize_type($in['seller_type'] ?? $in['type'] ?? 'normal');
    $whatsapp = coin_seller_normalize_whatsapp($in['whatsapp'] ?? $in['seller_whatsapp'] ?? '');
    $country = trim((string)($in['country'] ?? ''));

    if ($user_id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'user_id required']);
        return;
    }
    if (function_exists('admin_can_access_user') && !admin_can_access_user($conn, $user_id)) {
        if (function_exists('deny_admin_country_access')) {
            deny_admin_country_access();
        }
        echo json_encode(['status' => 'error', 'message' => 'Country access denied']);
        return;
    }

    $user = coin_seller_fetch($conn, $user_id);
    if (!$user) {
        echo json_encode(['status' => 'error', 'message' => 'User not found']);
        return;
    }
    if (intval($user['merchant']) === 1 && coin_seller_normalize_status($user['seller_status']) === 'active') {
        echo json_encode(['status' => 'error', 'message' => 'User is already an active coin seller']);
        return;
    }

    if ($country === '') {
        $country = trim((string)($user['country'] ?? ''));
    }

    // Merchant sellers MUST have a real registered country (cannot be empty or Global)
    if ($type === 'merchant') {
        if ($country === '' || strcasecmp($country, 'Global') === 0) {
            echo json_encode([
                'status' => 'error',
                'message' => 'Merchant seller requires a valid country (cannot be empty or Global)',
            ]);
            return;
        }
    }

    $stmt = $conn->prepare("
        UPDATE users
        SET merchant = 1,
            seller_type = ?,
            seller_whatsapp = ?,
            seller_status = 'active',
            merchant_coins = 0,
            country = IF(? <> '', ?, country),
            updated_at = NOW()
        WHERE id = ?
    ");
    $stmt->bind_param('ssssi', $type, $whatsapp, $country, $country, $user_id);
    $stmt->execute();
    $stmt->close();

    $updated = coin_seller_fetch($conn, $user_id);
    echo json_encode([
        'status' => 'success',
        'message' => 'Coin seller created',
        'seller' => coin_seller_public_row($updated),
    ]);
}

function handle_update_seller(mysqli $conn, array $in): void
{
    $user_id = intval($in['user_id'] ?? $in['seller_id'] ?? $in['merchant_id'] ?? 0);
    if ($user_id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'seller_id required']);
        return;
    }
    if (function_exists('admin_can_access_user') && !admin_can_access_user($conn, $user_id)) {
        echo json_encode(['status' => 'error', 'message' => 'Country access denied']);
        return;
    }

    $user = coin_seller_fetch($conn, $user_id);
    if (!$user || intval($user['merchant']) !== 1) {
        echo json_encode(['status' => 'error', 'message' => 'Seller not found']);
        return;
    }

    $type = isset($in['seller_type']) || isset($in['type'])
        ? coin_seller_normalize_type($in['seller_type'] ?? $in['type'])
        : coin_seller_normalize_type($user['seller_type']);
    $whatsapp = array_key_exists('whatsapp', $in) || array_key_exists('seller_whatsapp', $in)
        ? coin_seller_normalize_whatsapp($in['whatsapp'] ?? $in['seller_whatsapp'] ?? '')
        : ($user['seller_whatsapp'] ?? null);
    $status = isset($in['seller_status']) || isset($in['status'])
        ? coin_seller_normalize_status($in['seller_status'] ?? $in['status'])
        : coin_seller_normalize_status($user['seller_status']);
    $country = array_key_exists('country', $in) ? trim((string)$in['country']) : ($user['country'] ?? '');

    // Merchant sellers MUST have a real registered country (cannot be empty or Global)
    if ($type === 'merchant') {
        if ($country === '' || strcasecmp($country, 'Global') === 0) {
            echo json_encode([
                'status' => 'error',
                'message' => 'Merchant seller requires a valid country (cannot be empty or Global)',
            ]);
            return;
        }
    }

    if ($status === 'active') {
        $stmt = $conn->prepare("
            UPDATE users
            SET seller_type = ?, seller_whatsapp = ?, seller_status = ?, country = ?,
                diamonds_locked = 0, coins_locked = 0, withdraw_suspended = 0, updated_at = NOW()
            WHERE id = ?
        ");
    } else {
        $stmt = $conn->prepare("
            UPDATE users
            SET seller_type = ?, seller_whatsapp = ?, seller_status = ?, country = ?, updated_at = NOW()
            WHERE id = ?
        ");
    }
    $stmt->bind_param('ssssi', $type, $whatsapp, $status, $country, $user_id);
    $stmt->execute();
    $stmt->close();

    echo json_encode([
        'status' => 'success',
        'message' => 'Seller updated',
        'seller' => coin_seller_public_row(coin_seller_fetch($conn, $user_id)),
    ]);
}

function handle_delete_seller(mysqli $conn, array $in): void
{
    $user_id = intval($in['user_id'] ?? $in['seller_id'] ?? $in['merchant_id'] ?? 0);
    if ($user_id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'seller_id required']);
        return;
    }
    if (function_exists('admin_can_access_user') && !admin_can_access_user($conn, $user_id)) {
        echo json_encode(['status' => 'error', 'message' => 'Country access denied']);
        return;
    }

    $admin_id = intval($_SESSION['user_id'] ?? 0);

    // Fetch existing seller stock before deletion
    $seller = coin_seller_fetch($conn, $user_id);
    $existing_stock = floatval($seller['merchant_coins'] ?? 0);

    $conn->begin_transaction();
    try {
        if ($existing_stock > 0) {
            $tx = $conn->prepare("
                INSERT INTO coin_transactions (sender_id, receiver_id, gold_coins_sent, diamond_coins_received, transaction_type)
                VALUES (?, ?, ?, ?, 'admin_seller_delete_stock_clear')
            ");
            if ($tx) {
                $tx->bind_param('iidd', $user_id, $admin_id, $existing_stock, $existing_stock);
                $tx->execute();
                $tx->close();
            }
        }

        // Reset merchant flag, set status to suspended, and clear merchant_coins stock to 0
        $stmt = $conn->prepare("UPDATE users SET merchant = 0, seller_status = 'suspended', merchant_coins = 0, updated_at = NOW() WHERE id = ?");
        $stmt->bind_param('i', $user_id);
        $stmt->execute();
        $ok = $stmt->affected_rows >= 0;
        $stmt->close();

        $conn->commit();

        echo json_encode([
            'status' => $ok ? 'success' : 'error',
            'message' => $ok ? 'Seller deleted and stock cleared to 0' : 'Failed to delete seller',
            'cleared_stock' => $existing_stock,
        ]);
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
}

function handle_set_status(mysqli $conn, array $in, string $status): void
{
    $user_id = intval($in['user_id'] ?? $in['seller_id'] ?? $in['merchant_id'] ?? 0);
    if ($user_id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'seller_id required']);
        return;
    }
    if (function_exists('admin_can_access_user') && !admin_can_access_user($conn, $user_id)) {
        echo json_encode(['status' => 'error', 'message' => 'Country access denied']);
        return;
    }

    $user = coin_seller_fetch($conn, $user_id);
    if (!$user || intval($user['merchant']) !== 1) {
        echo json_encode(['status' => 'error', 'message' => 'Seller not found']);
        return;
    }

    $status = coin_seller_normalize_status($status);
    if ($status === 'active') {
        $stmt = $conn->prepare("
            UPDATE users
            SET seller_status = 'active',
                diamonds_locked = 0,
                coins_locked = 0,
                withdraw_suspended = 0,
                updated_at = NOW()
            WHERE id = ?
        ");
        $stmt->bind_param('i', $user_id);
    } else {
        $stmt = $conn->prepare("UPDATE users SET seller_status = ?, updated_at = NOW() WHERE id = ?");
        $stmt->bind_param('si', $status, $user_id);
    }
    $stmt->execute();
    $stmt->close();

    echo json_encode([
        'status' => 'success',
        'message' => 'Seller ' . $status,
        'seller' => coin_seller_public_row(coin_seller_fetch($conn, $user_id)),
    ]);
}

function handle_change_type(mysqli $conn, array $in): void
{
    $in['seller_type'] = $in['seller_type'] ?? $in['type'] ?? 'normal';
    handle_update_seller($conn, $in);
}

function handle_add_coins(mysqli $conn, array $in): void
{
    if (!coin_seller_is_admin_session()) {
        echo json_encode(['status' => 'error', 'message' => 'Unauthorized. Admin login required.']);
        return;
    }

    $seller_id = intval($in['seller_id'] ?? $in['merchant_id'] ?? $in['user_id'] ?? 0);
    $admin_id = intval($_SESSION['user_id'] ?? 0);
    $amount = floatval($in['amount'] ?? 0);

    if ($seller_id <= 0 || $amount <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'seller_id and positive amount required']);
        return;
    }

    $seller = coin_seller_fetch($conn, $seller_id);
    if (!$seller || intval($seller['merchant']) !== 1) {
        echo json_encode(['status' => 'error', 'message' => 'Seller not found']);
        return;
    }

    $conn->begin_transaction();
    try {
        $upd = $conn->prepare("UPDATE users SET merchant_coins = merchant_coins + ?, updated_at = NOW() WHERE id = ?");
        $upd->bind_param('di', $amount, $seller_id);
        $upd->execute();
        $upd->close();

        $tx = $conn->prepare("
            INSERT INTO coin_transactions (sender_id, receiver_id, gold_coins_sent, diamond_coins_received, transaction_type)
            VALUES (?, ?, ?, ?, 'admin_to_merchant')
        ");
        $tx->bind_param('iidd', $admin_id, $seller_id, $amount, $amount);
        $tx->execute();
        $tx_id = $tx->insert_id;
        $tx->close();

        $conn->commit();

        try {
            require_once __DIR__ . '/admin_notification_helper.php';
            if (function_exists('admin_notify_seller_recharged')) {
                admin_notify_seller_recharged($conn, $seller_id, (float)$amount, (int)$tx_id, $admin_id);
            }
        } catch (Throwable $notifErr) {
            error_log('coin_seller_api handle_add_coins notification error: ' . $notifErr->getMessage());
        }
        $fresh = coin_seller_fetch($conn, $seller_id);
        echo json_encode([
            'status' => 'success',
            'message' => 'Coins added to seller stock',
            'transaction_id' => $tx_id,
            'seller' => coin_seller_public_row($fresh),
        ]);
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
}

function handle_refund_coins(mysqli $conn, array $in): void
{
    if (!coin_seller_is_admin_session()) {
        echo json_encode(['status' => 'error', 'message' => 'Unauthorized. Admin login required.']);
        return;
    }

    $seller_id = intval($in['seller_id'] ?? $in['merchant_id'] ?? $in['user_id'] ?? 0);
    $admin_id = intval($_SESSION['user_id'] ?? 0);
    $amount = floatval($in['amount'] ?? 0);

    if ($seller_id <= 0 || $amount <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'seller_id and positive amount required']);
        return;
    }

    $seller = coin_seller_fetch($conn, $seller_id);
    if (!$seller || intval($seller['merchant']) !== 1) {
        echo json_encode(['status' => 'error', 'message' => 'Seller not found']);
        return;
    }

    if (floatval($seller['merchant_coins']) < $amount) {
        echo json_encode(['status' => 'error', 'message' => 'Insufficient stock for refund']);
        return;
    }

    $conn->begin_transaction();
    try {
        $upd = $conn->prepare("UPDATE users SET merchant_coins = merchant_coins - ?, updated_at = NOW() WHERE id = ?");
        $upd->bind_param('di', $amount, $seller_id);
        $upd->execute();
        $upd->close();

        $tx = $conn->prepare("
            INSERT INTO coin_transactions (sender_id, receiver_id, gold_coins_sent, diamond_coins_received, transaction_type)
            VALUES (?, ?, ?, ?, 'admin_refund_seller')
        ");
        // Using seller_id as sender and admin_id as receiver conceptually
        $tx->bind_param('iidd', $seller_id, $admin_id, $amount, $amount);
        $tx->execute();
        $tx_id = $tx->insert_id;
        $tx->close();

        $conn->commit();
        $fresh = coin_seller_fetch($conn, $seller_id);
        echo json_encode([
            'status' => 'success',
            'message' => 'Coins refunded from seller stock',
            'transaction_id' => $tx_id,
            'seller' => coin_seller_public_row($fresh),
        ]);
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
}

function format_seller_credit_amount($amount): string
{
    $amount = (float)$amount;
    return fmod($amount, 1.0) === 0.0
        ? number_format($amount, 0, '.', ',')
        : number_format($amount, 2, '.', ',');
}

/**
 * Confirm receiver before send (Freight Forwarding Confirm button).
 */
function handle_check_receiver(mysqli $conn, array $in): void
{
    coin_seller_ensure_schema($conn);

    $seller_id = coin_seller_resolve_user_id($conn, $in['seller_id'] ?? $in['merchant_id'] ?? 0);
    $target_id = coin_seller_resolve_receiver_id($conn, $in);

    if ($seller_id <= 0 || $target_id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'seller_id and user_id required']);
        return;
    }

    $seller = coin_seller_fetch($conn, $seller_id);
    $target = coin_seller_fetch($conn, $target_id);
    if (!$seller) {
        echo json_encode(['status' => 'error', 'message' => 'Seller not found']);
        return;
    }
    if (!$target) {
        echo json_encode(['status' => 'error', 'message' => 'Target user not found']);
        return;
    }

    if (!coin_seller_is_active($seller)) {
        echo json_encode(coin_seller_suspended_response($seller));
        return;
    }

    $targetIsSeller = intval($target['merchant'] ?? 0) === 1;
    if ($targetIsSeller && !coin_seller_is_active($target) && $seller_id !== $target_id) {
        echo json_encode(coin_seller_receiver_suspended_payload($target));
        return;
    }

    $creditTarget = coin_seller_resolve_credit_target($seller_id, $target_id, $target, $in);
    $forceUserWallet = $creditTarget['force_user_wallet'];
    $pickedCategory = $creditTarget['picked_category'];
    $gate = coin_seller_can_give($seller, $target);
    // Self is always allowed for every seller category tab.
    if (!$gate['ok'] && $seller_id === $target_id) {
        $gate = ['ok' => true, 'message' => 'ok', 'mode' => 'user'];
    }
    if (!$gate['ok']) {
        $code = (string)($gate['code'] ?? '');
        if ($code === 'receiver_seller_suspended') {
            echo json_encode(coin_seller_receiver_suspended_payload($target));
            return;
        }
        echo json_encode([
            'status' => 'error',
            'message' => $gate['message'],
            'code' => $code ?: 'send_denied',
            'can_send' => false,
            'receiver' => coin_seller_public_row($target),
        ]);
        return;
    }

    if (!$forceUserWallet && $targetIsSeller) {
        $catGate = coin_seller_validate_receiver_category($seller, $target, $pickedCategory);
        if (!$catGate['ok']) {
            $code = (string)($catGate['code'] ?? '');
            if ($code === 'receiver_seller_suspended') {
                echo json_encode(coin_seller_receiver_suspended_payload($target));
                return;
            }
            echo json_encode([
                'status' => 'error',
                'message' => $catGate['message'],
                'message_ur' => $catGate['message_ur'] ?? null,
                'code' => $code,
                'can_send' => false,
                'receiver' => coin_seller_public_row($target),
                'expected_seller_type' => $catGate['expected_seller_type'] ?? coin_seller_normalize_type($target['seller_type'] ?? 'normal'),
            ]);
            return;
        }
    }

    $mode = $forceUserWallet ? 'user' : ($gate['mode'] ?? 'user');
    echo json_encode([
        'status' => 'success',
        'can_send' => true,
        'send_mode' => $mode,
        'receiver' => coin_seller_public_row($target),
        'receiver_is_seller' => $targetIsSeller,
        'expected_seller_type' => $targetIsSeller ? coin_seller_normalize_type($target['seller_type'] ?? 'normal') : null,
        'selected_seller_type' => $pickedCategory !== '' ? $pickedCategory : null,
        'message' => 'Receiver OK',
    ]);
}

function handle_give_coins(mysqli $conn, array $in): void
{
    coin_seller_ensure_schema($conn);

    $seller_id = coin_seller_resolve_user_id($conn, $in['seller_id'] ?? $in['merchant_id'] ?? 0);
    $target_id = coin_seller_resolve_receiver_id($conn, $in);
    $amount = floatval($in['amount'] ?? 0);
    $admin_id = intval($in['admin_id'] ?? 0);
    $note = trim((string)($in['note'] ?? ''));
    // Optional client-provided release time; default = now
    $released_at = trim((string)($in['released_at'] ?? $in['datetime'] ?? ''));
    if ($released_at === '' || strtotime($released_at) === false) {
        $released_at = date('Y-m-d H:i:s');
    } else {
        $released_at = date('Y-m-d H:i:s', strtotime($released_at));
    }

    if ($seller_id <= 0 || $target_id <= 0 || $amount <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'seller_id, user_id and positive amount required']);
        return;
    }

    if (!coin_seller_is_admin_session()) {
        if (!function_exists('ban_enforce_client_device_id') && is_file(__DIR__ . '/ban_enforcement_helper.php')) {
            require_once __DIR__ . '/ban_enforcement_helper.php';
        }
        if (!function_exists('session_account_device_allowed') && is_file(__DIR__ . '/session_auth_helper.php')) {
            require_once __DIR__ . '/session_auth_helper.php';
        }
        $deviceId = function_exists('ban_enforce_client_device_id') ? ban_enforce_client_device_id($in) : '';
        $allowed = function_exists('session_account_device_allowed')
            && session_account_device_allowed($conn, $seller_id, $deviceId);
        if (!$allowed) {
            echo json_encode([
                'status' => 'error',
                'code' => 'device_not_allowed',
                'message' => 'Coins can only be sent from the phone linked to this account.',
            ]);
            return;
        }
    }

    $seller = coin_seller_fetch($conn, $seller_id);
    $target = coin_seller_fetch($conn, $target_id);
    if (!$seller) {
        echo json_encode(['status' => 'error', 'message' => 'Seller not found']);
        return;
    }
    if (!$target) {
        echo json_encode(['status' => 'error', 'message' => 'Target user not found']);
        return;
    }

    if (!coin_seller_is_active($seller)) {
        echo json_encode(coin_seller_suspended_response($seller));
        return;
    }

    $gate = coin_seller_can_give($seller, $target);
    // Self is always allowed for every seller category tab (normal/super/global).
    if (!$gate['ok'] && $seller_id === $target_id) {
        $gate = ['ok' => true, 'message' => 'ok', 'mode' => 'user'];
    }
    if (!$gate['ok']) {
        $code = (string)($gate['code'] ?? '');
        if ($code === 'receiver_seller_suspended') {
            echo json_encode(coin_seller_receiver_suspended_payload($target));
            return;
        }
        echo json_encode(['status' => 'error', 'message' => $gate['message'], 'code' => $code ?: 'send_denied', 'access' => $gate]);
        return;
    }

    $creditTarget = coin_seller_resolve_credit_target($seller_id, $target_id, $target, $in);
    $forceUserWallet = $creditTarget['force_user_wallet'];
    $pickedCategory = $creditTarget['picked_category'];
    if ($forceUserWallet) {
        $catGate = ['ok' => true, 'message' => 'ok'];
    } else {
        $catGate = coin_seller_validate_receiver_category($seller, $target, $pickedCategory);
    }
    if (!$catGate['ok']) {
        $code = (string)($catGate['code'] ?? 'receiver_category_mismatch');
        if ($code === 'receiver_seller_suspended') {
            echo json_encode(coin_seller_receiver_suspended_payload($target));
            return;
        }
        echo json_encode([
            'status' => 'error',
            'message' => $catGate['message'],
            'message_ur' => $catGate['message_ur'] ?? null,
            'code' => $code,
            'expected_seller_type' => $catGate['expected_seller_type'] ?? null,
            'selected_seller_type' => $catGate['selected_seller_type'] ?? null,
        ]);
        return;
    }

    if ((float)$seller['merchant_coins'] < $amount) {
        echo json_encode([
            'status' => 'error',
            'message' => 'Insufficient seller stock. Available: ' . $seller['merchant_coins'],
        ]);
        return;
    }

    $mode = $forceUserWallet ? 'user' : $gate['mode']; // user | seller
    $target_type = coin_seller_normalize_type($target['seller_type'] ?? 'normal');
    $is_exchange_receiver = ($mode === 'seller') && in_array($target_type, ['super', 'global', 'merchant'], true);
    $tx_type = $is_exchange_receiver ? 'merchant_to_exchange_pool' : ($mode === 'seller' ? 'merchant_to_merchant' : 'merchant_to_user');
    $credited_to = $is_exchange_receiver ? 'exchange_pool' : ($mode === 'seller' ? 'seller_coins_wallet' : 'user_wallet');

    // Screenshot optional — app shows receipt; user can screenshot/share there
    $screenshot_path = '';
    try {
        $uploaded = coin_seller_save_screenshot('screenshot');
        if ($uploaded) {
            $screenshot_path = $uploaded;
        } elseif (!empty($in['screenshot_url'])) {
            $screenshot_path = trim((string)$in['screenshot_url']);
        }
    } catch (Throwable $e) {
        // Optional upload only — ignore bad optional file, continue transfer
        $screenshot_path = '';
    }

    $conn->begin_transaction();
    try {
        $deduct = $conn->prepare("UPDATE users SET merchant_coins = merchant_coins - ?, updated_at = NOW() WHERE id = ? AND merchant_coins >= ?");
        $deduct->bind_param('did', $amount, $seller_id, $amount);
        $deduct->execute();
        if ($deduct->affected_rows === 0) {
            throw new Exception('Insufficient seller stock');
        }
        $deduct->close();

        if ($is_exchange_receiver) {
            $credit = $conn->prepare("UPDATE users SET exchange_balance = COALESCE(exchange_balance, 0) + ?, updated_at = NOW() WHERE id = ?");
            $credit->bind_param('di', $amount, $target_id);
            $credit->execute();
            $credit->close();
        } elseif ($mode === 'seller') {
            $credit = $conn->prepare("UPDATE users SET merchant_coins = merchant_coins + ?, updated_at = NOW() WHERE id = ?");
            $credit->bind_param('di', $amount, $target_id);
            $credit->execute();
            $credit->close();
        } else {
            $chk = $conn->prepare("SELECT user_id FROM user_coins WHERE user_id = ? FOR UPDATE");
            $chk->bind_param('i', $target_id);
            $chk->execute();
            $exists = $chk->get_result()->num_rows > 0;
            $chk->close();
            if (!$exists) {
                $ins = $conn->prepare("INSERT INTO user_coins (user_id, gold_coins, diamond_coins) VALUES (?, ?, 0)");
                $ins->bind_param('id', $target_id, $amount);
                $ins->execute();
                $ins->close();
            } else {
                $upd = $conn->prepare("UPDATE user_coins SET gold_coins = gold_coins + ?, updated_at = NOW() WHERE user_id = ?");
                $upd->bind_param('di', $amount, $target_id);
                $upd->execute();
                $upd->close();
            }
        }

        $tx = $conn->prepare("
            INSERT INTO coin_transactions (sender_id, receiver_id, gold_coins_sent, diamond_coins_received, transaction_type)
            VALUES (?, ?, ?, ?, ?)
        ");
        $tx->bind_param('iidds', $seller_id, $target_id, $amount, $amount, $tx_type);
        $tx->execute();
        $tx_id = $tx->insert_id;
        $tx->close();

        $tr = $conn->prepare("
            INSERT INTO coin_seller_transfers
            (seller_id, user_id, amount, transfer_type, screenshot_path, coin_transaction_id, note, released_at, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        $tr->bind_param('iidssiss', $seller_id, $target_id, $amount, $tx_type, $screenshot_path, $tx_id, $note, $released_at);
        if (!$tr->execute()) {
            throw new Exception('Failed to save transfer proof: ' . $tr->error);
        }
        $transfer_id = $tr->insert_id;
        $tr->close();

        $conn->commit();

        $notification = null;
        if ($mode === 'user') {
            try {
                $seller_name = trim((string)($seller['name'] ?: $seller['username'] ?: 'Coin Seller'));
                $shot = coin_seller_screenshot_url($screenshot_path) ?: '';
                $notification = coin_seller_notify_receiver_credit(
                    $conn,
                    (int) $target_id,
                    (float) $amount,
                    $seller_name,
                    (int) $seller_id,
                    (string) $released_at,
                    (string) $shot,
                    (int) $transfer_id,
                    (int) $tx_id
                );
            } catch (Throwable $ignore) {
                // non-fatal
            }
            try {
                require_once __DIR__ . '/recharge_legend_helper.php';
                recharge_legend_sync_user($conn, (int) $target_id);
            } catch (Throwable $ignoreLegend) {
                error_log('recharge_legend: ' . $ignoreLegend->getMessage());
            }
            try {
                require_once __DIR__ . '/svip_score_helper.php';
                svip_score_add(
                    $conn, 
                    (int) $target_id, 
                    (int) floor($amount), 
                    'coin_seller_transfer', 
                    (string) $transfer_id, 
                    "Merchant transfer from seller {$seller_id}"
                );
            } catch (Throwable $ignoreScore) {
                error_log('svip_score_add seller: ' . $ignoreScore->getMessage());
            }
        }

        $proof = [
            'transfer_id' => $transfer_id,
            'released_at' => $released_at,
            'date' => substr($released_at, 0, 10),
            'time' => substr($released_at, 11, 8),
            'screenshot' => coin_seller_screenshot_url($screenshot_path),
        ];

        echo json_encode([
            'status' => 'success',
            'message' => $is_exchange_receiver
                ? 'Coins transferred to seller exchange pool (pending exchange)'
                : ($mode === 'seller' ? 'Coins transferred to seller stock' : 'Coins transferred to user'),
            'data' => [
                'transaction_id' => $tx_id,
                'transfer_id' => $transfer_id,
                'transaction_type' => $tx_type,
                'mode' => $mode,
                'credited_to' => $credited_to,
                'seller_id' => $seller_id,
                'target_id' => $target_id,
                'amount' => (int) $amount,
                'seller_new_balance' => (float)coin_seller_fetch($conn, $seller_id)['merchant_coins'],
                'proof' => $proof,
                'notification' => $notification,
                'admin_id' => $admin_id,
            ],
        ]);
    } catch (Throwable $e) {
        $conn->rollback();
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
}

function handle_seller_history(mysqli $conn, array $in): void
{
    coin_seller_ensure_schema($conn);
    $seller_id = intval($in['seller_id'] ?? $in['merchant_id'] ?? 0);
    $limit = max(1, min(500, intval($in['limit'] ?? 100)));
    if ($seller_id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'seller_id required']);
        return;
    }

    $seller = coin_seller_fetch($conn, $seller_id);
    if (!$seller || intval($seller['merchant']) !== 1) {
        echo json_encode(['status' => 'error', 'message' => 'Seller not found']);
        return;
    }

    $stmt = $conn->prepare("
        SELECT t.*,
               u.username AS user_username, u.name AS user_name, u.country AS user_country,
               s.username AS seller_username, s.name AS seller_name, s.seller_type, s.seller_whatsapp
        FROM coin_seller_transfers t
        LEFT JOIN users u ON u.id = t.user_id
        LEFT JOIN users s ON s.id = t.seller_id
        WHERE t.seller_id = ?
        ORDER BY t.released_at DESC, t.id DESC
        LIMIT ?
    ");
    $stmt->bind_param('ii', $seller_id, $limit);
    $stmt->execute();
    $res = $stmt->get_result();
    $rows = [];
    while ($row = $res->fetch_assoc()) {
        $rows[] = coin_seller_transfer_row($row);
    }
    $stmt->close();

    echo json_encode([
        'status' => 'success',
        'seller' => coin_seller_public_row($seller),
        'history' => $rows,
        'total' => count($rows),
    ]);
}

function handle_user_credits(mysqli $conn, array $in): void
{
    coin_seller_ensure_schema($conn);
    $user_id = coin_seller_resolve_receiver_id($conn, $in);
    $limit = max(1, min(500, intval($in['limit'] ?? 100)));
    if ($user_id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'user_id required']);
        return;
    }

    $stmt = $conn->prepare("
        SELECT t.*,
               s.username AS seller_username, s.name AS seller_name, s.seller_type, s.seller_whatsapp,
               u.username AS user_username, u.name AS user_name, u.country AS user_country
        FROM coin_seller_transfers t
        LEFT JOIN users s ON s.id = t.seller_id
        LEFT JOIN users u ON u.id = t.user_id
        WHERE t.user_id = ? AND t.transfer_type = 'merchant_to_user'
        ORDER BY t.released_at DESC, t.id DESC
        LIMIT ?
    ");
    $stmt->bind_param('ii', $user_id, $limit);
    $stmt->execute();
    $res = $stmt->get_result();
    $rows = [];
    while ($row = $res->fetch_assoc()) {
        $rows[] = coin_seller_transfer_row($row);
    }
    $stmt->close();

    echo json_encode([
        'status' => 'success',
        'user_id' => $user_id,
        'credits' => $rows,
        'total' => count($rows),
    ]);
}

function handle_user_history(mysqli $conn, array $in): void
{
    coin_seller_ensure_schema($conn);
    $user_id = coin_seller_resolve_receiver_id($conn, $in);
    $limit = max(1, min(500, intval($in['limit'] ?? 100)));
    if ($user_id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'user_id required']);
        return;
    }

    $user = coin_seller_fetch($conn, $user_id);
    if (!$user) {
        echo json_encode(['status' => 'error', 'message' => 'User not found']);
        return;
    }

    // Coins received from sellers
    $stmt = $conn->prepare("
        SELECT t.*,
               s.username AS seller_username, s.name AS seller_name, s.seller_type, s.seller_whatsapp,
               u.username AS user_username, u.name AS user_name, u.country AS user_country
        FROM coin_seller_transfers t
        LEFT JOIN users s ON s.id = t.seller_id
        LEFT JOIN users u ON u.id = t.user_id
        WHERE t.user_id = ?
        ORDER BY t.released_at DESC, t.id DESC
        LIMIT ?
    ");
    $stmt->bind_param('ii', $user_id, $limit);
    $stmt->execute();
    $res = $stmt->get_result();
    $coins = [];
    while ($row = $res->fetch_assoc()) {
        $coins[] = coin_seller_transfer_row($row);
    }
    $stmt->close();

    // Withdrawals for this user
    $withdrawals = [];
    $hasWr = $conn->query("SHOW TABLES LIKE 'withdrawal_requests'");
    if ($hasWr && $hasWr->num_rows > 0) {
        $w = $conn->prepare("
            SELECT wr.id, wr.user_id, wr.amount, wr.status, wr.created_at, wr.merchant_id,
                   wr.merchant_notes, wr.merchant_txn_id, wr.merchant_processed_at, wr.payment_method,
                   b.name AS bank_name, b.country AS bank_country,
                   m.username AS seller_username, m.name AS seller_name, m.seller_type
            FROM withdrawal_requests wr
            LEFT JOIN banks b ON b.id = wr.bank_id
            LEFT JOIN users m ON m.id = wr.merchant_id
            WHERE wr.user_id = ? OR wr.user_id = (SELECT unique_user_id FROM users WHERE id = ? LIMIT 1)
            ORDER BY wr.id DESC
            LIMIT ?
        ");
        if ($w) {
            $w->bind_param('iii', $user_id, $user_id, $limit);
            $w->execute();
            $wr = $w->get_result();
            while ($row = $wr->fetch_assoc()) {
                if (!function_exists('withdrawal_seller_credit_calculate')) {
                    require_once __DIR__ . '/withdrawal_seller_credit_helper.php';
                }
                $amt = (float) ($row['amount'] ?? 0);
                if ($amt > 0) {
                    $row['expected_seller_credit'] = withdrawal_seller_credit_calculate($amt);
                    $row['seller_credit_amount'] = $row['expected_seller_credit'];
                    $row['seller_credit_rate'] = withdrawal_detect_app_brand($conn) === 'oniza'
                        ? round(96000 / 180000, 6)
                        : 0.6;
                }
                $withdrawals[] = $row;
            }
            $w->close();
        }
    }

    echo json_encode([
        'status' => 'success',
        'user' => [
            'id' => (int)$user['id'],
            'username' => $user['username'] ?? '',
            'name' => $user['name'] ?? '',
            'country' => $user['country'] ?? '',
            'merchant' => (int)($user['merchant'] ?? 0),
            'seller_type' => coin_seller_normalize_type($user['seller_type'] ?? 'normal'),
        ],
        'coins_from_sellers' => $coins,
        'withdrawals' => $withdrawals,
        'totals' => [
            'coins_count' => count($coins),
            'coins_amount' => array_sum(array_map(static fn($r) => (float)$r['amount'], $coins)),
            'withdrawals_count' => count($withdrawals),
        ],
    ]);
}

function handle_transactions(mysqli $conn, array $in): void
{
    $seller_id = intval($in['seller_id'] ?? $in['merchant_id'] ?? $in['user_id'] ?? 0);
    $limit = max(1, min(500, intval($in['limit'] ?? 100)));
    $type = trim((string)($in['transaction_type'] ?? ''));

    $sql = "
        SELECT ct.*, 
               s.username AS sender_username, s.name AS sender_name, s.seller_type AS sender_seller_type,
               r.username AS receiver_username, r.name AS receiver_name, r.merchant AS receiver_merchant
        FROM coin_transactions ct
        LEFT JOIN users s ON s.id = ct.sender_id
        LEFT JOIN users r ON r.id = ct.receiver_id
        WHERE ct.transaction_type IN ('admin_to_merchant','merchant_to_user','merchant_to_merchant','user_to_merchant','seller_exchange_credit','merchant_to_exchange_pool')
    ";
    $types = '';
    $params = [];

    if ($seller_id > 0) {
        $sql .= " AND (ct.sender_id = ? OR ct.receiver_id = ?)";
        $types .= 'ii';
        $params[] = $seller_id;
        $params[] = $seller_id;
    }
    if ($type !== '') {
        $sql .= " AND ct.transaction_type = ?";
        $types .= 's';
        $params[] = $type;
    }

    $sql .= " ORDER BY ct.id DESC LIMIT ?";
    $types .= 'i';
    $params[] = $limit;

    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    $rows = [];
    while ($row = $res->fetch_assoc()) {
        $rows[] = $row;
    }
    $stmt->close();

    echo json_encode(['status' => 'success', 'transactions' => $rows, 'total' => count($rows)]);
}

function handle_report(mysqli $conn, array $in): void
{
    $country = trim((string)($in['country'] ?? ''));
    $from = trim((string)($in['from'] ?? $in['date_from'] ?? ''));
    $to = trim((string)($in['to'] ?? $in['date_to'] ?? ''));

    $where = "WHERE ct.transaction_type IN ('admin_to_merchant','merchant_to_user','merchant_to_merchant')";
    $types = '';
    $params = [];

    if ($country !== '' && strcasecmp($country, 'Global') !== 0) {
        $where .= " AND s.country = ?";
        $types .= 's';
        $params[] = $country;
    }
    if ($from !== '') {
        $where .= " AND ct.created_at >= ?";
        $types .= 's';
        $params[] = $from . (strlen($from) === 10 ? ' 00:00:00' : '');
    }
    if ($to !== '') {
        $where .= " AND ct.created_at <= ?";
        $types .= 's';
        $params[] = $to . (strlen($to) === 10 ? ' 23:59:59' : '');
    }

    $sql = "
        SELECT ct.transaction_type,
               COUNT(*) AS txn_count,
               COALESCE(SUM(ct.gold_coins_sent),0) AS total_amount
        FROM coin_transactions ct
        LEFT JOIN users s ON s.id = ct.sender_id
        $where
        GROUP BY ct.transaction_type
    ";
    $stmt = $conn->prepare($sql);
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $res = $stmt->get_result();
    $by_type = [];
    while ($row = $res->fetch_assoc()) {
        $by_type[$row['transaction_type']] = [
            'count' => (int)$row['txn_count'],
            'amount' => (float)$row['total_amount'],
        ];
    }
    $stmt->close();

    $sellers_sql = "SELECT COUNT(*) c FROM users WHERE merchant = 1";
    if ($country !== '' && strcasecmp($country, 'Global') !== 0) {
        $sellers_sql .= " AND country = '" . $conn->real_escape_string($country) . "'";
    }
    $total_sellers = (int)($conn->query($sellers_sql)->fetch_assoc()['c'] ?? 0);

    echo json_encode([
        'status' => 'success',
        'report' => [
            'total_sellers' => $total_sellers,
            'by_type' => $by_type,
            'country' => $country !== '' ? $country : null,
            'from' => $from !== '' ? $from : null,
            'to' => $to !== '' ? $to : null,
        ],
    ]);
}

function handle_admin_recharge_by_country(mysqli $conn, array $in): void
{
    coin_seller_ensure_schema($conn);
    $country = trim((string) ($in['country'] ?? ''));
    $admin_cf = function_exists('admin_country_filter') ? admin_country_filter() : null;
    if ($admin_cf !== null && $admin_cf !== '' && strcasecmp($admin_cf, 'Global') !== 0) {
        $country = $admin_cf;
    }

    $data = coin_seller_admin_recharge_by_country($conn, $country);

    $sql = "
        SELECT
            u.id,
            u.username,
            u.name,
            COALESCE(NULLIF(TRIM(u.country), ''), 'Unknown') AS country,
            COUNT(*) AS tx_count,
            COALESCE(SUM(ct.gold_coins_sent), 0) AS coins
        FROM coin_transactions ct
        INNER JOIN users u ON u.id = ct.receiver_id
        WHERE ct.transaction_type = 'admin_to_merchant'
    ";
    $types = '';
    $params = [];
    if ($country !== '' && strcasecmp($country, 'Global') !== 0) {
        $sql .= ' AND u.country = ?';
        $types .= 's';
        $params[] = $country;
    }
    $sql .= ' GROUP BY u.id, u.username, u.name, u.country ORDER BY coins DESC LIMIT 500';
    $sellers = [];
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        if ($types !== '') {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $coins = (float) ($row['coins'] ?? 0);
            $sellers[] = [
                'id' => (int) $row['id'],
                'username' => (string) ($row['username'] ?? ''),
                'name' => (string) ($row['name'] ?? ''),
                'country' => (string) $row['country'],
                'tx_count' => (int) ($row['tx_count'] ?? 0),
                'coins' => $coins,
                'usd' => coin_seller_coins_to_usd($coins),
            ];
        }
        $stmt->close();
    }

    $countryOptions = [];
    $optSql = "
        SELECT DISTINCT country FROM (
            SELECT COALESCE(NULLIF(TRIM(u.country), ''), 'Unknown') AS country
            FROM coin_transactions ct
            INNER JOIN users u ON u.id = ct.receiver_id
            WHERE ct.transaction_type = 'admin_to_merchant'
            UNION
            SELECT COALESCE(NULLIF(TRIM(u.country), ''), 'Unknown') AS country
            FROM users u
            WHERE u.merchant = 1 AND u.country IS NOT NULL AND TRIM(u.country) <> ''
        ) x
        ORDER BY country ASC
    ";
    $optRes = $conn->query($optSql);
    if ($optRes) {
        while ($row = $optRes->fetch_assoc()) {
            $name = trim((string) ($row['country'] ?? ''));
            if ($name === '') {
                continue;
            }
            if ($admin_cf !== null && $admin_cf !== '' && strcasecmp($admin_cf, 'Global') !== 0 && strcasecmp($name, $admin_cf) !== 0) {
                continue;
            }
            $countryOptions[] = $name;
        }
    }

    echo json_encode([
        'status' => 'success',
        'rate' => $data['rate'],
        'total_coins' => $data['total_coins'],
        'total_usd' => $data['total_usd'],
        'countries' => $data['countries'],
        'country_options' => $countryOptions,
        'sellers' => $sellers,
        'country_filter' => $country !== '' ? $country : null,
    ]);
}

/**
 * Mobile seller dashboard summary + permissions.
 */
function handle_seller_dashboard(mysqli $conn, array $in): void
{
    coin_seller_ensure_schema($conn);
    $seller_id = intval($in['seller_id'] ?? $in['merchant_id'] ?? $in['user_id'] ?? 0);
    if ($seller_id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'seller_id required']);
        return;
    }
    $seller = coin_seller_fetch($conn, $seller_id);
    if (!$seller || intval($seller['merchant']) !== 1) {
        echo json_encode(['status' => 'error', 'message' => 'Seller not found']);
        return;
    }

    if (!coin_seller_is_active($seller)) {
        echo json_encode(coin_seller_suspended_response($seller));
        return;
    }

    $perms = coin_seller_dashboard_permissions($seller);

    $team_count = 0;
    $st = $conn->prepare("SELECT COUNT(*) c FROM users WHERE merchant = 1 AND seller_parent_id = ?");
    $st->bind_param('i', $seller_id);
    $st->execute();
    $team_count = (int)($st->get_result()->fetch_assoc()['c'] ?? 0);
    $st->close();

    $given_today = 0.0;
    $given_count = 0;
    $tq = $conn->prepare("
        SELECT COUNT(*) c, COALESCE(SUM(amount),0) s
        FROM coin_seller_transfers
        WHERE seller_id = ? AND DATE(released_at) = CURDATE()
    ");
    if ($tq) {
        $tq->bind_param('i', $seller_id);
        $tq->execute();
        $tr = $tq->get_result()->fetch_assoc();
        $given_count = (int)($tr['c'] ?? 0);
        $given_today = (float)($tr['s'] ?? 0);
        $tq->close();
    }

    $wallet = coin_seller_wallet_fields($seller);
    $proof_required_count = 0;
    $proof_overdue_count = 0;
    $pq = @$conn->prepare("
        SELECT
            SUM(CASE WHEN proof_status = 'required' THEN 1 ELSE 0 END) AS req_cnt,
            SUM(CASE WHEN proof_status = 'overdue' THEN 1 ELSE 0 END) AS over_cnt
        FROM withdrawal_requests
        WHERE merchant_id = ? AND request_type = 'coin_seller'
    ");
    if ($pq) {
        $pq->bind_param('i', $seller_id);
        $pq->execute();
        $pr = $pq->get_result()->fetch_assoc();
        $proof_required_count = (int)($pr['req_cnt'] ?? 0);
        $proof_overdue_count = (int)($pr['over_cnt'] ?? 0);
        $pq->close();
    }

    echo json_encode([
        'status' => 'success',
        'seller' => coin_seller_public_row($seller),
        'seller_status' => coin_seller_normalize_status($seller['seller_status'] ?? 'active'),
        'diamonds_locked' => intval($seller['diamonds_locked'] ?? 0),
        'coins_locked' => intval($seller['coins_locked'] ?? 0),
        'withdraw_suspended' => intval($seller['withdraw_suspended'] ?? 0),
        'permissions' => $perms,
        'wallet' => $wallet,
        'coins_wallet_key' => $wallet['coins_wallet_key'],
        'coins_wallet_label' => $wallet['coins_wallet_label'],
        'coins_wallet_balance' => $wallet['coins_wallet_balance'],
        'exchange_balance' => $wallet['exchange_balance'] ?? 0,
        'exchange_pin_set' => !empty($wallet['exchange_pin_set']),
        'pin_set' => !empty($wallet['pin_set']),
        'country' => $seller['country'] ?? '',
        'stats' => [
            'stock' => (float)($seller['merchant_coins'] ?? 0),
            'team_count' => $team_count,
            'given_today_count' => $given_count,
            'given_today_amount' => $given_today,
            'proof_required_count' => $proof_required_count,
            'proof_overdue_count' => $proof_overdue_count,
        ],
        'create_options' => array_values(array_filter([
            $perms['can_create_normal'] ? 'normal' : null,
            $perms['can_create_super'] ? 'super' : null,
        ])),
    ]);
}

/**
 * Super → create Normal; Merchant → create Normal or Super (same country); Global → create Normal or Super.
 */
function handle_create_sub_seller(mysqli $conn, array $in): void
{
    coin_seller_ensure_schema($conn);

    $parent_id = coin_seller_resolve_user_id($conn, $in['seller_id'] ?? $in['merchant_id'] ?? $in['parent_seller_id'] ?? 0);
    $user_id = coin_seller_resolve_receiver_id($conn, $in);
    $raw_type = strtolower(trim((string)($in['seller_type'] ?? $in['type'] ?? 'normal')));
    $type = coin_seller_normalize_type($raw_type);
    $whatsapp = coin_seller_normalize_whatsapp($in['whatsapp'] ?? $in['seller_whatsapp'] ?? '');
    $country = trim((string)($in['country'] ?? ''));

    if ($parent_id <= 0 || $user_id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'seller_id (creator) and user_id required']);
        return;
    }
    if ($parent_id === $user_id) {
        echo json_encode(['status' => 'error', 'message' => 'Cannot create yourself as sub-seller']);
        return;
    }

    // Sellers can NEVER create Global or Merchant
    if (in_array($raw_type, ['global', 'merchant'], true) || in_array($type, ['global', 'merchant'], true)) {
        echo json_encode([
            'status' => 'error',
            'message' => 'You cannot create this seller type.',
            'code' => 'cannot_create_seller_type',
        ]);
        return;
    }

    $parent = coin_seller_fetch($conn, $parent_id);
    if (!$parent || intval($parent['merchant']) !== 1) {
        echo json_encode(['status' => 'error', 'message' => 'Creator seller not found']);
        return;
    }
    if (!coin_seller_is_active($parent)) {
        echo json_encode(coin_seller_suspended_response($parent));
        return;
    }

    $user = coin_seller_fetch($conn, $user_id);
    if (!$user) {
        echo json_encode(['status' => 'error', 'message' => 'Target user not found']);
        return;
    }

    $gate = coin_seller_can_create_seller($parent, $type, $user);
    if (!$gate['ok']) {
        echo json_encode([
            'status' => 'error',
            'message' => $gate['message'],
            'code' => $gate['code'] ?? 'create_denied',
        ]);
        return;
    }

    if (intval($user['merchant']) === 1 && coin_seller_normalize_status($user['seller_status'] ?? 'active') === 'active') {
        echo json_encode(['status' => 'error', 'message' => 'User is already an active coin seller']);
        return;
    }

    $parent_type = coin_seller_normalize_type($parent['seller_type'] ?? 'normal');
    if ($parent_type === 'merchant') {
        // Merchant forces its stored country (ignoring client-sent value)
        $parent_country = trim((string)($parent['country'] ?? ''));
        $user_country = trim((string)($user['country'] ?? ''));
        if (!coin_seller_same_country_strict($parent_country, $user_country)) {
            echo json_encode([
                'status' => 'error',
                'message' => "Merchant sellers can only work with users in {$parent_country}.",
                'code' => 'country_mismatch',
            ]);
            return;
        }
        $country = $parent_country;
    } elseif ($parent_type === 'super') {
        $country = $parent['country'] ?? ($user['country'] ?? '');
    } elseif ($country === '') {
        $country = $user['country'] ?? ($parent['country'] ?? '');
    }

    $stmt = $conn->prepare("
        UPDATE users
        SET merchant = 1,
            seller_type = ?,
            seller_whatsapp = ?,
            seller_status = 'active',
            seller_parent_id = ?,
            country = IF(? <> '', ?, country),
            updated_at = NOW()
        WHERE id = ?
    ");
    $stmt->bind_param('ssissi', $type, $whatsapp, $parent_id, $country, $country, $user_id);
    if (!$stmt->execute()) {
        echo json_encode(['status' => 'error', 'message' => 'Failed to create sub-seller']);
        $stmt->close();
        return;
    }
    $stmt->close();

    $created = coin_seller_fetch($conn, $user_id);
    echo json_encode([
        'status' => 'success',
        'message' => 'Coin seller created under your account',
        'seller' => coin_seller_public_row($created),
        'created_by' => $parent_id,
    ]);
}

/**
 * List sellers created by this seller (mobile team list).
 */
function handle_my_team(mysqli $conn, array $in): void
{
    coin_seller_ensure_schema($conn);
    $seller_id = intval($in['seller_id'] ?? $in['merchant_id'] ?? $in['user_id'] ?? 0);
    $type = trim((string)($in['seller_type'] ?? $in['type'] ?? ''));
    if ($seller_id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'seller_id required']);
        return;
    }

    $seller = coin_seller_fetch($conn, $seller_id);
    if (!$seller || intval($seller['merchant']) !== 1) {
        echo json_encode(['status' => 'error', 'message' => 'Seller not found']);
        return;
    }

    $sql = "
        SELECT id, username, name, email, phone, country, merchant, merchant_coins,
               seller_type, seller_whatsapp, seller_status, seller_parent_id, profile_url, created_at
        FROM users
        WHERE merchant = 1 AND seller_parent_id = ?
    ";
    $types = 'i';
    $params = [$seller_id];
    if ($type !== '' && in_array(strtolower($type), ['normal', 'super', 'global'], true)) {
        $sql .= " AND seller_type = ?";
        $types .= 's';
        $params[] = strtolower($type);
    }
    $sql .= " ORDER BY id DESC";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    $team = [];
    while ($row = $res->fetch_assoc()) {
        $team[] = coin_seller_public_row($row);
    }
    $stmt->close();

    echo json_encode([
        'status' => 'success',
        'seller_id' => $seller_id,
        'permissions' => coin_seller_dashboard_permissions($seller),
        'team' => $team,
        'total' => count($team),
    ]);
}

/**
 * 1) exchange_status
 * Returns current exchange_balance, pin_set, fee_per_million, and exchange_unit.
 */
function handle_exchange_status(mysqli $conn, array $in): void
{
    coin_seller_ensure_schema($conn);
    $seller_id = coin_seller_resolve_user_id($conn, $in['seller_id'] ?? $in['merchant_id'] ?? $in['user_id'] ?? 0);
    if ($seller_id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'seller_id required']);
        return;
    }

    $seller = coin_seller_fetch($conn, $seller_id);
    if (!$seller || intval($seller['merchant'] ?? 0) !== 1) {
        echo json_encode(['status' => 'error', 'message' => 'Seller not found']);
        return;
    }

    if (!coin_seller_is_active($seller)) {
        echo json_encode(coin_seller_suspended_response($seller));
        return;
    }

    $type = coin_seller_normalize_type($seller['seller_type'] ?? 'normal');
    if (!in_array($type, ['super', 'global', 'merchant'], true)) {
        echo json_encode([
            'status' => 'error',
            'message' => 'Seller coin exchange is only available for Super, Global, and Merchant sellers',
        ]);
        return;
    }

    $rawExBal = (float)($seller['exchange_balance'] ?? 0);
    $exBal = (floor($rawExBal) == $rawExBal) ? (int)$rawExBal : $rawExBal;
    $pinSet = !empty($seller['exchange_pin_hash']);

    $feeMeta = coin_seller_calc_exchange_fee(0, $conn);

    echo json_encode([
        'status' => 'success',
        'data' => [
            'exchange_balance' => $exBal,
            'pin_set' => $pinSet,
            'fee_per_million' => $feeMeta['fee_per_million'],
            'fee_per_800k' => $feeMeta['fee_per_800k'],
            'fee_percent' => $feeMeta['fee_percent'],
            'exchange_unit' => $feeMeta['exchange_unit'],
            'exchange_base_unit' => $feeMeta['exchange_base_unit'],
        ],
    ]);
}

/**
 * 2) set_exchange_pin
 * Sets first-time 4-digit PIN or updates existing PIN when old_pin is verified.
 */
function handle_set_exchange_pin(mysqli $conn, array $in): void
{
    coin_seller_ensure_schema($conn);
    $seller_id = coin_seller_resolve_user_id($conn, $in['seller_id'] ?? $in['merchant_id'] ?? $in['user_id'] ?? 0);
    if ($seller_id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'seller_id required']);
        return;
    }

    $seller = coin_seller_fetch($conn, $seller_id);
    if (!$seller || intval($seller['merchant'] ?? 0) !== 1) {
        echo json_encode(['status' => 'error', 'message' => 'Seller not found']);
        return;
    }

    if (!coin_seller_is_active($seller)) {
        echo json_encode(coin_seller_suspended_response($seller));
        return;
    }

    $type = coin_seller_normalize_type($seller['seller_type'] ?? 'normal');
    if (!in_array($type, ['super', 'global', 'merchant'], true)) {
        echo json_encode([
            'status' => 'error',
            'message' => 'Seller coin exchange is only available for Super, Global, and Merchant sellers',
        ]);
        return;
    }

    // Rate-limiting lock check
    if (!empty($seller['exchange_pin_locked_until']) && strtotime($seller['exchange_pin_locked_until']) > time()) {
        $remaining = max(1, (int) ceil((strtotime($seller['exchange_pin_locked_until']) - time()) / 60));
        echo json_encode([
            'status' => 'error',
            'message' => "Too many incorrect PIN attempts. Please try again in {$remaining} minutes.",
            'pin_set' => true,
            'locked' => true,
        ]);
        return;
    }

    $pin = trim((string)($in['pin'] ?? ''));
    if (!preg_match('/^\d{4}$/', $pin)) {
        echo json_encode(['status' => 'error', 'message' => 'PIN must be exactly 4 digits']);
        return;
    }

    $existingHash = (string)($seller['exchange_pin_hash'] ?? '');
    $pinAlreadySet = ($existingHash !== '');

    if ($pinAlreadySet) {
        // Change PIN: requires old_pin
        if (!isset($in['old_pin']) || trim((string)$in['old_pin']) === '') {
            echo json_encode([
                'status' => 'error',
                'message' => 'PIN is already set. Please provide old_pin to change it.',
                'pin_set' => true,
            ]);
            return;
        }

        $oldPin = trim((string)$in['old_pin']);
        if (!password_verify($oldPin, $existingHash)) {
            $attempts = intval($seller['exchange_pin_failed_attempts'] ?? 0) + 1;
            if ($attempts >= 5) {
                $lockedUntil = date('Y-m-d H:i:s', time() + 15 * 60);
                $upd = $conn->prepare("UPDATE users SET exchange_pin_failed_attempts = ?, exchange_pin_locked_until = ? WHERE id = ?");
                $upd->bind_param('isi', $attempts, $lockedUntil, $seller_id);
                $upd->execute();
                $upd->close();
                echo json_encode([
                    'status' => 'error',
                    'message' => 'Too many incorrect PIN attempts. Locked for 15 minutes.',
                    'pin_set' => true,
                    'locked' => true,
                ]);
            } else {
                $rem = 5 - $attempts;
                $upd = $conn->prepare("UPDATE users SET exchange_pin_failed_attempts = ? WHERE id = ?");
                $upd->bind_param('ii', $attempts, $seller_id);
                $upd->execute();
                $upd->close();
                echo json_encode([
                    'status' => 'error',
                    'message' => "Incorrect old PIN. ({$rem} attempts remaining)",
                    'pin_set' => true,
                ]);
            }
            return;
        }
    }

    // Save hash only (never log or return PIN)
    $hash = password_hash($pin, PASSWORD_BCRYPT);
    $upd = $conn->prepare("UPDATE users SET exchange_pin_hash = ?, exchange_pin_failed_attempts = 0, exchange_pin_locked_until = NULL, updated_at = NOW() WHERE id = ?");
    $upd->bind_param('si', $hash, $seller_id);
    $upd->execute();
    $upd->close();

    echo json_encode([
        'status' => 'success',
        'message' => $pinAlreadySet ? 'Exchange PIN changed successfully' : 'Exchange PIN set successfully',
        'data' => [
            'seller_id' => (string) $seller_id,
            'pin_set' => true,
        ],
    ]);
}

/**
 * admin_reset_exchange_pin
 * Admin action to reset, clear, or set a new 4-digit PIN for any coin seller without requiring old_pin.
 */
function handle_admin_reset_exchange_pin(mysqli $conn, array $in): void
{
    coin_seller_ensure_schema($conn);
    $seller_id = coin_seller_resolve_user_id($conn, $in['seller_id'] ?? $in['merchant_id'] ?? $in['user_id'] ?? 0);
    if ($seller_id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'seller_id required']);
        return;
    }

    $seller = coin_seller_fetch($conn, $seller_id);
    if (!$seller) {
        echo json_encode(['status' => 'error', 'message' => 'Seller not found']);
        return;
    }

    $newPin = trim((string)($in['new_pin'] ?? $in['pin'] ?? ''));
    if ($newPin !== '') {
        if (!preg_match('/^\d{4}$/', $newPin)) {
            echo json_encode(['status' => 'error', 'message' => 'New PIN must be exactly 4 digits']);
            return;
        }
        $hash = password_hash($newPin, PASSWORD_BCRYPT);
        $upd = $conn->prepare("UPDATE users SET exchange_pin_hash = ?, exchange_pin_failed_attempts = 0, exchange_pin_locked_until = NULL, updated_at = NOW() WHERE id = ?");
        $upd->bind_param('si', $hash, $seller_id);
        $upd->execute();
        $upd->close();

        echo json_encode([
            'status' => 'success',
            'message' => 'Exchange PIN has been updated successfully',
            'data' => [
                'seller_id' => (string)$seller_id,
                'pin_set' => true,
            ]
        ]);
    } else {
        // Clear/remove PIN so user can set a new one
        $upd = $conn->prepare("UPDATE users SET exchange_pin_hash = NULL, exchange_pin_failed_attempts = 0, exchange_pin_locked_until = NULL, updated_at = NOW() WHERE id = ?");
        $upd->bind_param('i', $seller_id);
        $upd->execute();
        $upd->close();

        echo json_encode([
            'status' => 'success',
            'message' => 'Exchange PIN has been cleared. The seller can now set a new PIN in the app without entering old PIN.',
            'data' => [
                'seller_id' => (string)$seller_id,
                'pin_set' => false,
            ]
        ]);
    }
}

/**
 * 3) exchange_pending_coins
 * Exchanges pending coins from exchange_balance to spendable coins wallet (merchant_coins) with 10% company fee.
 */
function handle_exchange_pending_coins(mysqli $conn, array $in): void
{
    coin_seller_ensure_schema($conn);
    $seller_id = coin_seller_resolve_user_id($conn, $in['seller_id'] ?? $in['merchant_id'] ?? $in['user_id'] ?? 0);
    if ($seller_id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'seller_id required']);
        return;
    }

    $seller = coin_seller_fetch($conn, $seller_id);
    if (!$seller || intval($seller['merchant'] ?? 0) !== 1) {
        echo json_encode(['status' => 'error', 'message' => 'Seller not found']);
        return;
    }

    // Allow only super, global, merchant, and only an active seller
    if (!coin_seller_is_active($seller)) {
        echo json_encode(coin_seller_suspended_response($seller));
        return;
    }

    $type = coin_seller_normalize_type($seller['seller_type'] ?? 'normal');
    if (!in_array($type, ['super', 'global', 'merchant'], true)) {
        echo json_encode([
            'status' => 'error',
            'message' => 'Seller coin exchange is only available for Super, Global, and Merchant sellers',
        ]);
        return;
    }

    $pinHash = (string)($seller['exchange_pin_hash'] ?? '');
    if ($pinHash === '') {
        echo json_encode([
            'status' => 'error',
            'message' => 'Exchange PIN is not set. Please set a PIN first.',
            'pin_set' => false,
        ]);
        return;
    }

    // Rate-limiting lock check
    if (!empty($seller['exchange_pin_locked_until']) && strtotime($seller['exchange_pin_locked_until']) > time()) {
        $remaining = max(1, (int) ceil((strtotime($seller['exchange_pin_locked_until']) - time()) / 60));
        echo json_encode([
            'status' => 'error',
            'message' => "Too many incorrect PIN attempts. Please try again in {$remaining} minutes.",
            'pin_set' => true,
            'locked' => true,
        ]);
        return;
    }

    // Verify PIN
    $pin = trim((string)($in['pin'] ?? ''));
    if (!preg_match('/^\d{4}$/', $pin) || !password_verify($pin, $pinHash)) {
        $attempts = intval($seller['exchange_pin_failed_attempts'] ?? 0) + 1;
        if ($attempts >= 5) {
            $lockedUntil = date('Y-m-d H:i:s', time() + 15 * 60);
            $upd = $conn->prepare("UPDATE users SET exchange_pin_failed_attempts = ?, exchange_pin_locked_until = ? WHERE id = ?");
            $upd->bind_param('isi', $attempts, $lockedUntil, $seller_id);
            $upd->execute();
            $upd->close();
            echo json_encode([
                'status' => 'error',
                'message' => 'Too many incorrect PIN attempts. Locked for 15 minutes.',
                'pin_set' => true,
                'locked' => true,
            ]);
        } else {
            $rem = 5 - $attempts;
            $upd = $conn->prepare("UPDATE users SET exchange_pin_failed_attempts = ? WHERE id = ?");
            $upd->bind_param('ii', $attempts, $seller_id);
            $upd->execute();
            $upd->close();
            echo json_encode([
                'status' => 'error',
                'message' => "Incorrect PIN. ({$rem} attempts remaining)",
                'pin_set' => true,
            ]);
        }
        return;
    }

    // Clear failed attempts counter upon successful PIN verification
    if (intval($seller['exchange_pin_failed_attempts'] ?? 0) > 0) {
        $conn->query("UPDATE users SET exchange_pin_failed_attempts = 0, exchange_pin_locked_until = NULL WHERE id = {$seller_id}");
    }

    // Validate amount
    $rawAmount = floatval($in['amount'] ?? 0);
    $amount = floor($rawAmount);
    if ($amount <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Exchange amount must be greater than zero']);
        return;
    }

    $currentExchange = (float)($seller['exchange_balance'] ?? 0);
    if ($amount > $currentExchange) {
        echo json_encode([
            'status' => 'error',
            'message' => 'Insufficient exchange balance. Available: ' . (int)$currentExchange,
        ]);
        return;
    }

    // Fee calculation (dynamic from admin app_settings)
    $feeData = coin_seller_calc_exchange_fee($amount, $conn);
    $companyFee = $feeData['company_fee'];
    $credited = $feeData['credited'];

    $conn->begin_transaction();
    try {
        // Lock row to prevent concurrency races
        $lock = $conn->prepare("SELECT exchange_balance, merchant_coins FROM users WHERE id = ? FOR UPDATE");
        $lock->bind_param('i', $seller_id);
        $lock->execute();
        $fresh = $lock->get_result()->fetch_assoc();
        $lock->close();

        $freshExchange = (float)($fresh['exchange_balance'] ?? 0);
        if ($amount > $freshExchange) {
            throw new Exception('Insufficient exchange balance. Available: ' . (int)$freshExchange);
        }

        // Debit exchange_balance by full gross amount
        $deb = $conn->prepare("UPDATE users SET exchange_balance = exchange_balance - ?, updated_at = NOW() WHERE id = ? AND exchange_balance >= ?");
        $deb->bind_param('did', $amount, $seller_id, $amount);
        $deb->execute();
        if ($deb->affected_rows === 0) {
            throw new Exception('Failed to deduct from exchange balance');
        }
        $deb->close();

        // Credit spendable coins wallet (merchant_coins) by credited amount only
        $crd = $conn->prepare("UPDATE users SET merchant_coins = merchant_coins + ?, updated_at = NOW() WHERE id = ?");
        $crd->bind_param('di', $credited, $seller_id);
        $crd->execute();
        $crd->close();

        // Spendable wallet ledger row in coin_transactions for credited net amount
        $tx = $conn->prepare("
            INSERT INTO coin_transactions 
            (sender_id, receiver_id, gold_coins_sent, diamond_coins_received, transaction_type, description)
            VALUES (0, ?, ?, ?, 'seller_exchange_credit', ?)
        ");
        $desc = "Seller exchange: Gross " . (int)$amount . ", Fee " . (int)$companyFee . ", Credited " . (int)$credited;
        $tx->bind_param('idds', $seller_id, $credited, $credited, $desc);
        $tx->execute();
        $tx_id = $tx->insert_id;
        $tx->close();

        // Find sender info from latest transfer into this seller's exchange pool
        $sender_id_str = '';
        $sender_name_str = '';
        $findSender = $conn->prepare("
            SELECT t.seller_id,
                   COALESCE(NULLIF(u.username, ''), u.name, CAST(t.seller_id AS CHAR)) AS sender_name,
                   COALESCE(u.unique_user_id, CAST(u.id AS CHAR)) AS sender_display_id
            FROM coin_seller_transfers t
            LEFT JOIN users u ON u.id = t.seller_id
            WHERE t.user_id = ? AND t.transfer_type = 'merchant_to_exchange_pool'
            ORDER BY t.id DESC LIMIT 1
        ");
        if ($findSender) {
            $findSender->bind_param('i', $seller_id);
            $findSender->execute();
            $sRow = $findSender->get_result()->fetch_assoc();
            if ($sRow) {
                $sender_id_str = (string)($sRow['sender_display_id'] ?? $sRow['seller_id']);
                $sender_name_str = (string)($sRow['sender_name'] ?? '');
            }
            $findSender->close();
        }

        $newExchangeBal = $freshExchange - $amount;
        $newWalletBal = (float)$fresh['merchant_coins'] + $credited;

        // Write one history row in coin_seller_exchanges
        $insEx = $conn->prepare("
            INSERT INTO coin_seller_exchanges
            (seller_id, gross, company_fee, credited, exchange_balance_after, wallet_balance_after, coin_transaction_id, sender_id, sender_name, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        $insEx->bind_param('idddddiss', $seller_id, $amount, $companyFee, $credited, $newExchangeBal, $newWalletBal, $tx_id, $sender_id_str, $sender_name_str);
        $insEx->execute();
        $exchange_id = $insEx->insert_id;
        $insEx->close();

        $conn->commit();

        echo json_encode([
            'status' => 'success',
            'message' => 'Exchanged',
            'data' => [
                'transaction_id' => 'ex-' . $exchange_id,
                'gross' => (int) $amount,
                'company_fee' => (int) $companyFee,
                'credited' => (int) $credited,
                'exchange_balance' => (int) $newExchangeBal,
                'coins_wallet_balance' => (int) $newWalletBal,
                'pin_set' => true,
            ],
        ]);
    } catch (Throwable $e) {
        $conn->rollback();
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
}

/**
 * 4) exchange_history
 * Returns the history of pending coins exchanges for a seller.
 */
function handle_exchange_history(mysqli $conn, array $in): void
{
    coin_seller_ensure_schema($conn);
    $seller_id = coin_seller_resolve_user_id($conn, $in['seller_id'] ?? $in['merchant_id'] ?? $in['user_id'] ?? 0);
    if ($seller_id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'seller_id required']);
        return;
    }

    $seller = coin_seller_fetch($conn, $seller_id);
    if (!$seller || intval($seller['merchant'] ?? 0) !== 1) {
        echo json_encode(['status' => 'error', 'message' => 'Seller not found']);
        return;
    }

    $limit = max(1, min(500, intval($in['limit'] ?? 50)));

    $stmt = $conn->prepare("
        SELECT id, gross, company_fee, credited, sender_id, sender_name, created_at
        FROM coin_seller_exchanges
        WHERE seller_id = ?
        ORDER BY id DESC
        LIMIT ?
    ");
    $stmt->bind_param('ii', $seller_id, $limit);
    $stmt->execute();
    $res = $stmt->get_result();
    $history = [];
    while ($row = $res->fetch_assoc()) {
        $history[] = [
            'id' => 'ex-' . $row['id'],
            'gross' => (int) $row['gross'],
            'company_fee' => (int) $row['company_fee'],
            'credited' => (int) $row['credited'],
            'created_at' => (string) $row['created_at'],
            'sender_name' => (string) ($row['sender_name'] ?: 'FLEX'),
            'sender_id' => (string) ($row['sender_id'] ?: ''),
        ];
    }
    $stmt->close();

    echo json_encode([
        'status' => 'success',
        'history' => $history,
    ]);
}
