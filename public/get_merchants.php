<?php
include 'config.php';
include_once __DIR__ . '/coin_seller_helpers.php';
header('Content-Type: application/json');
coin_seller_ensure_schema($conn);

try {
    $viewer_user_id = intval($_REQUEST['viewer_user_id'] ?? $_REQUEST['user_id'] ?? $_REQUEST['current_user_id'] ?? 0);
    $api_token = trim($_REQUEST['api_token'] ?? '');
    $country_filter = trim($_REQUEST['country'] ?? '');
    $admin_country_filter = admin_country_filter();

    // Auto-detect viewer's country from viewer_user_id
    $viewer_seller_type = '';
    if ($viewer_user_id > 0) {
        $viewer_stmt = $conn->prepare("SELECT country, seller_type, merchant, seller_status FROM users WHERE id = ?");
        $viewer_stmt->bind_param("i", $viewer_user_id);
        $viewer_stmt->execute();
        $viewer = $viewer_stmt->get_result()->fetch_assoc();
        $viewer_stmt->close();

        if (!empty($viewer['country'])) {
            $country_filter = $viewer['country'];
        }
        if (intval($viewer['merchant'] ?? 0) === 1
            && coin_seller_normalize_status($viewer['seller_status'] ?? 'active') === 'active') {
            $viewer_seller_type = coin_seller_normalize_type($viewer['seller_type'] ?? 'normal');
        }
    }

    // Alternative: identify viewer via api_token
    if (empty($country_filter) && !empty($api_token)) {
        $token_stmt = $conn->prepare("SELECT country FROM users WHERE api_token = ?");
        $token_stmt->bind_param("s", $api_token);
        $token_stmt->execute();
        $token_user = $token_stmt->get_result()->fetch_assoc();
        $token_stmt->close();

        if (!empty($token_user['country'])) {
            $country_filter = $token_user['country'];
        }
    }

    // Admin country filter overrides
    if ($admin_country_filter !== null) {
        $country_filter = $admin_country_filter;
    }

    $has_country_filter = $country_filter !== '' && strcasecmp($country_filter, 'Global') !== 0;
    if ($viewer_seller_type === 'global') {
        $has_country_filter = false;
    }

    // Build query — include WhatsApp + seller type; only active sellers for app list
    $query = "
        SELECT id, username, name, email, phone, country, merchant_coins, created_at,
               seller_type, seller_whatsapp, seller_status, profile_url
        FROM users
        WHERE merchant = 1 AND seller_status = 'active'
    ";

    $aliases = $has_country_filter ? coin_seller_country_aliases($country_filter) : [];
    $country_clause = '';
    $country_types = '';
    $country_params = [];
    if ($has_country_filter) {
        if (!empty($aliases)) {
            $placeholders = implode(',', array_fill(0, count($aliases), '?'));
            $country_clause = " AND (country IN ($placeholders) OR seller_type = 'global')";
            $country_types = str_repeat('s', count($aliases));
            $country_params = $aliases;
        } else {
            $country_clause = " AND (country = ? OR seller_type = 'global')";
            $country_types = 's';
            $country_params = [$country_filter];
        }
    }

    if ($has_country_filter) {
        $query .= $country_clause;
    }

    $query .= " ORDER BY FIELD(seller_type,'global','merchant','super','normal'), merchant_coins DESC";

    $stmt = $conn->prepare($query);
    if ($has_country_filter && $country_types !== '') {
        $stmt->bind_param($country_types, ...$country_params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    
    $merchants = [];
    while ($row = $result->fetch_assoc()) {
        $row['whatsapp'] = $row['seller_whatsapp'] ?? '';
        $row['seller_type'] = coin_seller_normalize_type($row['seller_type'] ?? 'normal');
        $merchants[] = $row;
    }
    
    // Get stats
    $stats_query = "
        SELECT 
            COUNT(*) as total_merchants,
            SUM(merchant_coins) as total_merchant_coins
        FROM users 
        WHERE merchant = 1 AND seller_status = 'active'
    ";

    if ($has_country_filter) {
        $stats_query .= $country_clause;
    }

    $stats_stmt = $conn->prepare($stats_query);
    if ($has_country_filter && $country_types !== '') {
        $stats_stmt->bind_param($country_types, ...$country_params);
    }
    $stats_stmt->execute();
    $stats = $stats_stmt->get_result()->fetch_assoc();
    
    // Get total coins distributed
    $distributed_query = "
        SELECT SUM(ct.gold_coins_sent) as total_coins_distributed
        FROM coin_transactions ct
        LEFT JOIN users m ON m.id = ct.sender_id
        WHERE ct.transaction_type = 'merchant_to_user'
    ";

    if ($has_country_filter) {
        $distributed_query .= " AND m.country = ?";
    }

    $distributed_stmt = $conn->prepare($distributed_query);
    if ($has_country_filter) {
        $distributed_stmt->bind_param("s", $country_filter);
    }
    $distributed_stmt->execute();
    $distributed = $distributed_stmt->get_result()->fetch_assoc();
    
    echo json_encode([
        "status" => "success",
        "merchants" => $merchants,
        "sellers" => $merchants,
        "country_filter" => $has_country_filter ? $country_filter : null,
        "stats" => [
            "total_merchants" => $stats['total_merchants'],
            "total_merchant_coins" => $stats['total_merchant_coins'] ?? 0,
            "total_coins_distributed" => $distributed['total_coins_distributed'] ?? 0,
            "total_transactions" => getTotalTransactions($conn)
        ]
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        "status" => "error", 
        "message" => $e->getMessage()
    ]);
}

function getTotalTransactions($conn) {
    $stmt = $conn->prepare("SELECT COUNT(*) as total FROM coin_transactions");
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    return $result['total'] ?? 0;
}
?>
