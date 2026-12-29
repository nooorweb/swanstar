<?php
header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);

include 'config.php';
include_once __DIR__ . '/coin_seller_helpers.php';
if (function_exists('coin_seller_ensure_schema') && isset($conn) && $conn instanceof mysqli) {
    coin_seller_ensure_schema($conn);
}

/* ---------------------------
 | AUTH TOKEN (SAFE)
 |--------------------------- */
if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

require_once __DIR__ . '/wallet_auth_helper.php';
require_once __DIR__ . '/admin_staff_access_helper.php';

$headers = function_exists('getallheaders') ? getallheaders() : (function_exists('apache_request_headers') ? apache_request_headers() : []);
$token = $headers['Authorization'] ?? $headers['authorization'] ?? '';
if ($token === '' && isset($_GET['token'])) {
    $token = 'Bearer ' . trim((string)$_GET['token']);
}
if ($token === '' && isset($_GET['auth_token'])) {
    $token = 'Bearer ' . trim((string)$_GET['auth_token']);
}
if ($token === '' && isset($_POST['token'])) {
    $token = 'Bearer ' . trim((string)$_POST['token']);
}
if ($token === '' && isset($_POST['auth_token'])) {
    $token = 'Bearer ' . trim((string)$_POST['auth_token']);
}
if ($token === '' && isset($_SERVER['HTTP_AUTHORIZATION'])) {
    $token = trim((string)$_SERVER['HTTP_AUTHORIZATION']);
}
if ($token === '' && isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
    $token = trim((string)$_SERVER['REDIRECT_HTTP_AUTHORIZATION']);
}

$rawToken = preg_replace('/^Bearer\s+/i', '', trim($token));
$configuredToken = (string) ($API_TOKEN ?? (defined('API_TOKEN') ? API_TOKEN : 'starchat_token_2026'));
$isTokenValid = ($rawToken !== '' && (
    hash_equals($configuredToken, $rawToken)
    || hash_equals('starchat_token_2026', $rawToken)
    || hash_equals('<CHANGE_ME>', $rawToken)
    || hash_equals('change-me-in-production', $rawToken)
));

$isAdminSession = (function_exists('wallet_is_admin_session') && wallet_is_admin_session())
    || !empty($_SESSION['user_id'])
    || !empty($_SESSION['admin_id']);

if (!$isTokenValid && !$isAdminSession) {
    http_response_code(401);
    echo json_encode([
        "status" => "error",
        "message" => "Unauthorized access",
        "debug" => [
            "received_token" => $token,
            "session_active" => !empty($_SESSION['user_id'])
        ]
    ]);
    exit;
}

/* ---------------------------
 | INPUTS
 |--------------------------- */
$json_input = [];
$raw_body = file_get_contents('php://input');
if (is_string($raw_body) && $raw_body !== '') {
    $decoded = json_decode($raw_body, true);
    if (is_array($decoded)) {
        $json_input = $decoded;
    }
}
$request = array_merge($_GET, $_POST, $json_input);
$country = $request['country'] ?? null;
$my_referral_code = $request['my_referral_code'] ?? null;
$isCP = $request['is_cp'] ?? null;
$merchant = $request['merchant'] ?? null;
if ($merchant === true || $merchant === 'true') {
    $merchant = 1;
}
$viewer_user_id = intval($request['viewer_user_id'] ?? $request['user_id'] ?? $request['current_user_id'] ?? 0);
$api_token = trim((string)($request['api_token'] ?? ''));

// Auto-detect country from viewer_user_id
if ($viewer_user_id > 0 && empty($country)) {
    $viewer_stmt = $conn->prepare("SELECT country FROM users WHERE id = ?");
    if ($viewer_stmt) {
        $viewer_stmt->bind_param("i", $viewer_user_id);
        $viewer_stmt->execute();
        $viewer_data = $viewer_stmt->get_result()->fetch_assoc();
        $viewer_stmt->close();

        if (!empty($viewer_data['country'])) {
            $country = $viewer_data['country'];
        }
    }
}

// Auto-detect country from api_token if viewer_user_id not provided
if (empty($country) && !empty($api_token)) {
    $token_stmt = $conn->prepare("SELECT country FROM users WHERE api_token = ?");
    if ($token_stmt) {
        $token_stmt->bind_param("s", $api_token);
        $token_stmt->execute();
        $token_data = $token_stmt->get_result()->fetch_assoc();
        $token_stmt->close();

        if (!empty($token_data['country'])) {
            $country = $token_data['country'];
        }
    }
}

$admin_country_filter = function_exists('admin_country_filter') ? admin_country_filter($conn) : null;
if ($admin_country_filter !== null) {
    $country = $admin_country_filter;
}

$search = trim((string)($request['search'] ?? $request['q'] ?? ''));
if ($search === '' && isset($request['user_id']) && trim((string)$request['user_id']) !== '') {
    $search = trim((string)$request['user_id']);
}

/* ---------------------------
 | DEBUG INFO (MAX PRINT)
 |--------------------------- */
$debug_info = [
    "request_time" => date('Y-m-d H:i:s'),
    "query_params" => $request,
    "authorization_header" => $token,
    "api_token_expected" => $API_TOKEN,
    "is_cp_value" => $isCP,
    "admin_country_filter" => $admin_country_filter,
    "search" => $search,
];

/* ---------------------------
 | QUERY LOGIC
 |--------------------------- */
try {
    // Check if old_user_id column exists, if not add it
    $check_column = $conn->query("SHOW COLUMNS FROM users LIKE 'old_user_id'");
    $has_old_user_id = ($check_column && $check_column->num_rows > 0);

    $check_password_column = $conn->query("SHOW COLUMNS FROM users LIKE 'admin_visible_password'");
    $has_admin_visible_password = ($check_password_column && $check_password_column->num_rows > 0);
    $check_unique_column = $conn->query("SHOW COLUMNS FROM users LIKE 'unique_user_id'");
    $has_unique_user_id = ($check_unique_column && $check_unique_column->num_rows > 0);
    
    // Ensure is_global_id column exists
    $check_global_id = $conn->query("SHOW COLUMNS FROM users LIKE 'is_global_id'");
    if ($check_global_id && $check_global_id->num_rows == 0) {
        $conn->query("ALTER TABLE users ADD COLUMN is_global_id TINYINT(1) DEFAULT 0");
    }

    $password_select = $has_admin_visible_password
        ? "CASE WHEN u.password IS NOT NULL AND u.password != '' THEN 1 ELSE 0 END AS has_password, u.admin_visible_password,"
        : "CASE WHEN u.password IS NOT NULL AND u.password != '' THEN 1 ELSE 0 END AS has_password, NULL AS admin_visible_password,";
    
    $stmt = null;
    $query_type = "default";
    
    if ($search !== '') {
        $query_type = "user_search";
        $debug_info["search_by"] = "search: " . $search;

        $country_condition = '';
        $search_like = '%' . $search . '%';
        $search_int = ctype_digit($search) ? (int) $search : 0;

        $where_parts = [
            'CAST(u.id AS CHAR) LIKE ?',
            'u.email LIKE ?',
            'u.name LIKE ?',
            'u.phone LIKE ?',
        ];
        $params = [$search_like, $search_like, $search_like, $search_like];
        $types = 'ssss';

        if ($has_old_user_id) {
            $where_parts[] = 'CAST(u.old_user_id AS CHAR) LIKE ?';
            $params[] = $search_like;
            $types .= 's';
        }
        if ($has_unique_user_id) {
            $where_parts[] = 'CAST(u.unique_user_id AS CHAR) LIKE ?';
            $params[] = $search_like;
            $types .= 's';
        }

        if ($search_int > 0) {
            $where_parts[] = 'u.id = ?';
            $params[] = $search_int;
            $types .= 'i';
            if ($has_old_user_id) {
                $where_parts[] = 'u.old_user_id = ?';
                $params[] = $search_int;
                $types .= 'i';
            }
            if ($has_unique_user_id) {
                $where_parts[] = 'u.unique_user_id = ?';
                $params[] = $search_int;
                $types .= 'i';
            }
        }

        $effectiveCountry = $admin_country_filter ?? (!empty($country) && strcasecmp($country, 'Global') !== 0 ? $country : null);
        if ($effectiveCountry !== null) {
            $country_condition = ' AND u.country = ?';
            $params[] = $effectiveCountry;
            $types .= 's';
        }

        $unique_select = $has_unique_user_id ? 'u.unique_user_id,' : 'NULL AS unique_user_id,';
        $old_user_id_col = $has_old_user_id ? 'u.old_user_id,' : 'NULL AS old_user_id,';

        $sql = "
            SELECT u.id, {$old_user_id_col} {$unique_select} u.google_id, u.name, u.email, u.phone, u.country, u.gender, u.created_at, u.is_global_id,
                   {$password_select}
                   u.merchant, u.profile_url,
                   u.is_banned, u.ban_reason, u.banned_at, u.ban_expires_at,
                   IF(bd.id IS NOT NULL, 1, 0) AS is_bd
            FROM users u
            LEFT JOIN bd_developers bd ON bd.user_id = u.id AND bd.is_bd = 1
            WHERE (" . implode(' OR ', $where_parts) . ")" . $country_condition . "
            ORDER BY u.id DESC
            LIMIT 200
        ";

        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("User search query preparation failed: " . $conn->error);
        }
        $stmt->bind_param($types, ...$params);

    } elseif ($isCP == 'true' || $isCP == '1' || $isCP === true || $isCP === 1) {
        $isCP = 1;
        $query_type = "cp_weekly_ranking";
        
        $weekStart = date('Y-m-d', strtotime('monday this week'));
        $weekEnd   = date('Y-m-d', strtotime('sunday this week'));
        
        $debug_info["week_range"] = [
            "week_start" => $weekStart,
            "week_end" => $weekEnd
        ];

        $old_user_id_col = $has_old_user_id ? 'u.old_user_id,' : '';
        $sql = "
            SELECT 
                u.id,
                " . ($has_old_user_id ? "u.old_user_id, " : "") . "
                u.google_id,
                u.name,
                u.email,
                u.phone,
                u.country,
                u.gender,
                u.created_at,
                u.is_global_id,
                " . ($has_admin_visible_password
                    ? "CASE WHEN u.password IS NOT NULL AND u.password != '' THEN 1 ELSE 0 END AS has_password, u.admin_visible_password,"
                    : "CASE WHEN u.password IS NOT NULL AND u.password != '' THEN 1 ELSE 0 END AS has_password, NULL AS admin_visible_password,") . "
                u.merchant,
                u.profile_url,
                u.is_cp,
                u.cp_since,
                u.is_banned,
                u.ban_reason,
                u.banned_at,
                u.ban_expires_at,

                COALESCE(r.total_diamond, 0) AS total_diamond,
                r.week_start,
                r.week_end

            FROM users u
            LEFT JOIN cp_weekly_ranking r
                ON r.receiver_id = u.id
               AND r.week_start = ?
               AND r.week_end = ?

            WHERE is_cp = ?
            ORDER BY total_diamond DESC, u.id DESC
        ";

        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("CP ranking query preparation failed: " . $conn->error);
        }
        $stmt->bind_param("ssi", $weekStart, $weekEnd, $isCP);
        
    } elseif (!empty($my_referral_code)) {
        $query_type = "referral_code";
        $debug_info["search_by"] = "referral_code: " . $my_referral_code;
        
        if ($has_old_user_id) {
            $sql = "SELECT id, old_user_id, google_id, name, email, phone, country, gender, created_at, is_global_id,
                           CASE WHEN password IS NOT NULL AND password != '' THEN 1 ELSE 0 END AS has_password,
                           " . ($has_admin_visible_password ? "admin_visible_password" : "NULL AS admin_visible_password") . ",
                           merchant, profile_url,
                           is_banned, ban_reason, banned_at, ban_expires_at
                    FROM users
                    WHERE user_referral_code = ?
                    ORDER BY id DESC";
        } else {
            $sql = "SELECT id, NULL as old_user_id, google_id, name, email, phone, country, gender, created_at, is_global_id,
                           CASE WHEN password IS NOT NULL AND password != '' THEN 1 ELSE 0 END AS has_password,
                           " . ($has_admin_visible_password ? "admin_visible_password" : "NULL AS admin_visible_password") . ",
                           merchant, profile_url,
                           is_banned, ban_reason, banned_at, ban_expires_at
                    FROM users
                    WHERE user_referral_code = ?
                    ORDER BY id DESC";
        }

        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Referral code query preparation failed: " . $conn->error);
        }
        $stmt->bind_param("s", $my_referral_code);

    } elseif ($merchant !== null && $merchant !== '') {
        $merchant_value = intval($merchant);
        $scope = coin_seller_viewer_list_scope($conn, $viewer_user_id, trim((string)($country ?? '')));
        $has_country_filter = ($scope['mode'] === 'country');
        $query_type = "merchant";
        $debug_info["search_by"] = "merchant: " . $merchant_value;
        if ($has_country_filter) {
            $debug_info["country_filter"] = $scope['country'];
        }

        $aliases = $has_country_filter ? coin_seller_country_aliases($scope['country']) : [];
        if ($has_country_filter) {
            if (!empty($aliases)) {
                $placeholders = implode(',', array_fill(0, count($aliases), '?'));
                $country_condition = " AND (u.country IN ($placeholders) OR u.seller_type = 'global')";
            } else {
                $country_condition = " AND (u.country = ? OR u.seller_type = 'global')";
            }
        } else {
            $country_condition = "";
        }

        $order_clause = " ORDER BY FIELD(COALESCE(u.seller_type, 'normal'), 'global', 'merchant', 'super', 'normal'), u.merchant_coins DESC, u.id DESC";

        if ($has_old_user_id) {
            $sql = "SELECT u.id, u.old_user_id, u.google_id, u.name, u.email, u.phone, u.country, u.gender, u.created_at, u.is_global_id,
                           {$password_select}
                           u.merchant, u.merchant_coins, u.profile_url,
                           COALESCE(u.seller_type, 'normal') AS seller_type,
                           COALESCE(u.seller_status, 'active') AS seller_status,
                           u.seller_whatsapp,
                           u.seller_whatsapp AS whatsapp,
                           u.is_banned, u.ban_reason, u.banned_at, u.ban_expires_at,
                           IF(bd.id IS NOT NULL, 1, 0) AS is_bd
                    FROM users u
                    LEFT JOIN bd_developers bd ON bd.user_id = u.id AND bd.is_bd = 1
                    WHERE u.merchant = ? AND COALESCE(u.seller_status, 'active') = 'active'" . $country_condition . $order_clause;
        } else {
            $sql = "SELECT u.id, NULL as old_user_id, u.google_id, u.name, u.email, u.phone, u.country, u.gender, u.created_at, u.is_global_id,
                           {$password_select}
                           u.merchant, u.merchant_coins, u.profile_url,
                           COALESCE(u.seller_type, 'normal') AS seller_type,
                           COALESCE(u.seller_status, 'active') AS seller_status,
                           u.seller_whatsapp,
                           u.seller_whatsapp AS whatsapp,
                           u.is_banned, u.ban_reason, u.banned_at, u.ban_expires_at,
                           IF(bd.id IS NOT NULL, 1, 0) AS is_bd
                    FROM users u
                    LEFT JOIN bd_developers bd ON bd.user_id = u.id AND bd.is_bd = 1
                    WHERE u.merchant = ? AND COALESCE(u.seller_status, 'active') = 'active'" . $country_condition . $order_clause;
        }

        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Merchant query preparation failed: " . $conn->error);
        }
        if ($has_country_filter) {
            $types = 'i' . (empty($aliases) ? 's' : str_repeat('s', count($aliases)));
            $params = array_merge([$merchant_value], empty($aliases) ? [$scope['country']] : $aliases);
            $stmt->bind_param($types, ...$params);
        } else {
            $stmt->bind_param("i", $merchant_value);
        }
        
    } elseif (!empty($country)) {
        $query_type = "country";
        $debug_info["search_by"] = "country: " . $country;
        
        if ($has_old_user_id) {
            $sql = "SELECT id, old_user_id, google_id, name, email, phone, country, gender, created_at, is_global_id,
                           CASE WHEN password IS NOT NULL AND password != '' THEN 1 ELSE 0 END AS has_password,
                           " . ($has_admin_visible_password ? "admin_visible_password" : "NULL AS admin_visible_password") . ",
                           merchant, profile_url,
                           is_banned, ban_reason, banned_at, ban_expires_at
                    FROM users
                    WHERE country = ?
                    ORDER BY id DESC";
        } else {
            $sql = "SELECT id, NULL as old_user_id, google_id, name, email, phone, country, gender, created_at, is_global_id,
                           CASE WHEN password IS NOT NULL AND password != '' THEN 1 ELSE 0 END AS has_password,
                           " . ($has_admin_visible_password ? "admin_visible_password" : "NULL AS admin_visible_password") . ",
                           merchant, profile_url,
                           is_banned, ban_reason, banned_at, ban_expires_at
                    FROM users
                    WHERE country = ?
                    ORDER BY id DESC";
        }

        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Country query preparation failed: " . $conn->error);
        }
        $stmt->bind_param("s", $country);
        
    } else {
        $query_type = "all_users";
        $debug_info["search_by"] = "all_users";
        
        if ($has_old_user_id) {
            $sql = "SELECT u.id, u.old_user_id, " . ($has_unique_user_id ? "u.unique_user_id, " : "NULL AS unique_user_id, ") . "u.google_id, u.name, u.email, u.phone, u.country, u.gender, u.created_at, u.is_global_id,
                           {$password_select}
                           u.merchant, u.profile_url,
                           u.is_banned, u.ban_reason, u.banned_at, u.ban_expires_at,
                           IF(bd.id IS NOT NULL, 1, 0) AS is_bd
                    FROM users u
                    LEFT JOIN bd_developers bd ON bd.user_id = u.id AND bd.is_bd = 1
                    ORDER BY u.id DESC";
        } else {
            $sql = "SELECT u.id, NULL as old_user_id, " . ($has_unique_user_id ? "u.unique_user_id, " : "NULL AS unique_user_id, ") . "u.google_id, u.name, u.email, u.phone, u.country, u.gender, u.created_at, u.is_global_id,
                           {$password_select}
                           u.merchant, u.profile_url,
                           u.is_banned, u.ban_reason, u.banned_at, u.ban_expires_at,
                           IF(bd.id IS NOT NULL, 1, 0) AS is_bd
                    FROM users u
                    LEFT JOIN bd_developers bd ON bd.user_id = u.id AND bd.is_bd = 1
                    ORDER BY u.id DESC";
        }

        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("All users query preparation failed: " . $conn->error);
        }
    }

    $debug_info["query_type"] = $query_type;
    $debug_info["sql_statement"] = $sql;
    
    /* ---------------------------
     | EXECUTION
     |--------------------------- */
    if (!$stmt) {
        throw new Exception("Statement preparation failed");
    }
    
    $execution_result = $stmt->execute();
    
    if (!$execution_result) {
        throw new Exception("Query execution failed: " . $stmt->error);
    }
    
    $result = $stmt->get_result();
    
    if (!$result) {
        throw new Exception("Failed to get result set: " . $stmt->error);
    }
    
    $users = [];
    $count = 0;
    
    while ($row = $result->fetch_assoc()) {
        // Coin-seller fields for Friend Recharge / merchant list (same as coin_seller_api list_public)
        if ($query_type === 'merchant' || (isset($row['merchant']) && intval($row['merchant']) === 1)) {
            $row['seller_type'] = coin_seller_normalize_type($row['seller_type'] ?? 'normal');
            $row['seller_status'] = coin_seller_normalize_status($row['seller_status'] ?? 'active');
            $row['seller_whatsapp'] = coin_seller_normalize_whatsapp($row['seller_whatsapp'] ?? null);
            $row['whatsapp'] = $row['seller_whatsapp'];
            $wallet = coin_seller_list_fields($row);
            $row['seller_type_label'] = $wallet['seller_type_label'];
            $row['coins_wallet_key'] = coin_seller_wallet_key($row['seller_type']);
            $row['coins_wallet_label'] = $wallet['coins_wallet_label'];
            $row['coins_wallet_name'] = $wallet['coins_wallet_name'];
            $row['coins_wallet_balance'] = $wallet['coins_wallet_balance'];
            $row['stock'] = $wallet['stock'];
        }
        $users[] = $row;
        $count++;
        
        // Limit for debugging - remove in production
        if ($count > 1000 && $query_type === "all_users") {
            $debug_info["warning"] = "Limited to 1000 records for performance";
            break;
        }
    }
    
    $debug_info["records_found"] = $count;
    
    // Close statement
    $stmt->close();
    
    /* ---------------------------
     | SUCCESS RESPONSE
     |--------------------------- */
    $response = [
        "status" => "success",
        "count" => $count,
        "query_type" => $query_type,
        "users" => $users
    ];
    
    // Add debug info for development
    if (isset($_GET['debug']) && $_GET['debug'] == 'true') {
        $response["debug"] = $debug_info;
    }
    
    echo json_encode($response, JSON_PRETTY_PRINT);

} catch (Exception $e) {
    /* ---------------------------
     | ERROR RESPONSE
     |--------------------------- */
    http_response_code(500);
    
    $error_response = [
        "status" => "error",
        "message" => "Server error occurred",
        "error_details" => $e->getMessage(),
        "query_type" => $query_type ?? "unknown"
    ];
    
    // Add debug info for development
    if (isset($_GET['debug']) && $_GET['debug'] == 'true') {
        $error_response["debug"] = array_merge($debug_info, [
            "error_trace" => $e->getTraceAsString(),
            "mysql_error" => $conn->error ?? "No connection error"
        ]);
    }
    
    echo json_encode($error_response, JSON_PRETTY_PRINT);
    
    // Log error for server-side debugging
    error_log("User API Error: " . $e->getMessage() . " | Query Type: " . ($query_type ?? "unknown"));
}

// Close connection
if (isset($conn) && $conn) {
    $conn->close();
}






























