<?php
/**
 * Room User Interaction Stats API v1
 * Shows detailed interaction statistics between users in a room
 * Shows sending/receiving statistics for each user in the room
 * Access via: https://yourdomain.com/room_user_interaction_stats_api.php
 */

// Set headers for JSON response
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET');
header('Access-Control-Allow-Headers: Content-Type');

if (!defined('SKIP_SESSION')) {
    define('SKIP_SESSION', true);
}
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/api_cache_helper.php';
require_once __DIR__ . '/ranking_time_helper.php';
require_once __DIR__ . '/room_trophy_helper.php';
room_trophy_ensure_schema($conn);

$method = $_SERVER['REQUEST_METHOD'];

switch ($method) {
    case 'GET':
        handleGetRequest();
        break;
    default:
        http_response_code(405);
        echo json_encode([
            'status' => 'error',
            'message' => 'Method not allowed'
        ]);
}

/**
 * Handle GET requests
 */
function handleGetRequest() {
    global $conn;
    
    // Required parameter
    if (!isset($_GET['room_id'])) {
        http_response_code(400);
        echo json_encode([
            'status' => 'error',
            'message' => 'room_id parameter is required'
        ]);
        return;
    }
    
    $room_id = intval($_GET['room_id']);
    $user_id = isset($_GET['user_id']) ? intval($_GET['user_id']) : null;
    $time_period = isset($_GET['time_period']) ? $_GET['time_period'] : 'all'; // all, weekly, monthly, today
    $sort_by = isset($_GET['sort_by']) ? $_GET['sort_by'] : 'total_interaction_value';
    $sort_order = isset($_GET['sort_order']) && strtoupper($_GET['sort_order']) === 'ASC' ? 'ASC' : 'DESC';
    
    // Date range filters
    $start_date = isset($_GET['start_date']) ? $_GET['start_date'] : null;
    $end_date = isset($_GET['end_date']) ? $_GET['end_date'] : null;

    $statsCacheKey = api_cache_key('room_stats', [
        'r' => $room_id,
        'u' => $user_id,
        'p' => $time_period,
        'sb' => $sort_by,
        'so' => $sort_order,
        'sd' => $start_date,
        'ed' => $end_date,
    ]);
    $cachedStats = api_cache_get($statsCacheKey);
    if (is_array($cachedStats)) {
        echo json_encode($cachedStats, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return;
    }
    
    try {
        // First, verify room exists
        $room_query = "SELECT * FROM rooms WHERE id = ?";
        $room_stmt = $conn->prepare($room_query);
        $room_stmt->bind_param('i', $room_id);
        $room_stmt->execute();
        $room_result = $room_stmt->get_result();
        
        if ($room_result->num_rows === 0) {
            http_response_code(404);
            echo json_encode([
                'status' => 'error',
                'message' => 'Room not found'
            ]);
            return;
        }
        
        $room_data = $room_result->fetch_assoc();
        $room_stmt->close();
        
        // Time period conditions
        $time_condition = "";
        $time_params = [];
        $time_param_types = "";
        
        switch ($time_period) {
            case 'today':
                $todayRange = ranking_today_range_utc();
                $time_condition = "AND gift_transactions.created_at >= ? AND gift_transactions.created_at < ?";
                $time_params = [$todayRange['start'], $todayRange['end']];
                $time_param_types = "ss";
                break;
            case 'weekly':
                $time_condition = "AND gift_transactions.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)";
                break;
            case 'monthly':
                $time_condition = "AND gift_transactions.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
                break;
            case 'custom':
                $customRange = ranking_calendar_range_utc($start_date, $end_date);
                if ($customRange) {
                    $time_condition = "AND gift_transactions.created_at >= ? AND gift_transactions.created_at < ?";
                    $time_params = [$customRange['start'], $customRange['end']];
                    $time_param_types = "ss";
                }
                break;
            default: // 'all'
                $time_condition = "";
        }
        
        // Get all users who have interacted in this room (as sender or receiver)
        // Note: The users table structure might be different. We'll use the most common pattern.
        $users_query = "
            SELECT DISTINCT u.id, u.username, 
                   u.gender, u.country, u.created_at as join_date,
                   u.gold_coins, u.diamond_coins
            FROM users u
            WHERE u.id IN (
                SELECT DISTINCT sender_id FROM gift_transactions WHERE room_id = ?
                UNION
                SELECT DISTINCT receiver_id FROM gift_transactions WHERE room_id = ?
            )
            LIMIT 50
        ";
        
        $users_stmt = $conn->prepare($users_query);
        $users_stmt->bind_param('ii', $room_id, $room_id);
        $users_stmt->execute();
        $users_result = $users_stmt->get_result();
        
        $user_stats = [];
        
        while ($user = $users_result->fetch_assoc()) {
            $user_id_val = $user['id'];
            
            // Get sending statistics for this user
            $send_query = "
                SELECT 
                    COUNT(*) as total_sent,
                    SUM(gift_price) as total_sent_value,
                    SUM(CASE WHEN coin_type = 'gold' THEN gift_price ELSE 0 END) as gold_sent,
                    SUM(CASE WHEN coin_type = 'diamond' THEN gift_price ELSE 0 END) as diamond_sent,
                    COUNT(DISTINCT receiver_id) as unique_receivers,
                    MIN(created_at) as first_sent_date,
                    MAX(created_at) as last_sent_date
                FROM gift_transactions
                WHERE sender_id = ? AND room_id = ?
                $time_condition
            ";
            
            $send_stmt = $conn->prepare($send_query);
            if (!empty($time_params)) {
                $send_stmt->bind_param('iiss', $user_id_val, $room_id, $time_params[0], $time_params[1]);
            } else {
                $send_stmt->bind_param('ii', $user_id_val, $room_id);
            }
            $send_stmt->execute();
            $send_stats = $send_stmt->get_result()->fetch_assoc();
            $send_stmt->close();
            
            // Get receiving statistics for this user
            $receive_query = "
                SELECT 
                    COUNT(*) as total_received,
                    SUM(gift_price) as total_received_value,
                    SUM(CASE WHEN coin_type = 'gold' THEN gift_price ELSE 0 END) as gold_received,
                    SUM(CASE WHEN coin_type = 'diamond' THEN gift_price ELSE 0 END) as diamond_received,
                    COUNT(DISTINCT sender_id) as unique_senders,
                    MIN(created_at) as first_received_date,
                    MAX(created_at) as last_received_date
                FROM gift_transactions
                WHERE receiver_id = ? AND room_id = ?
                $time_condition
            ";
            
            $receive_stmt = $conn->prepare($receive_query);
            if (!empty($time_params)) {
                $receive_stmt->bind_param('iiss', $user_id_val, $room_id, $time_params[0], $time_params[1]);
            } else {
                $receive_stmt->bind_param('ii', $user_id_val, $room_id);
            }
            $receive_stmt->execute();
            $receive_stats = $receive_stmt->get_result()->fetch_assoc();
            $receive_stmt->close();
            
            // Get user's most frequent interactions
            $top_receiver_query = "
                SELECT 
                    u2.username as receiver_name,
                    COUNT(*) as gift_count,
                    SUM(gt.gift_price) as total_value
                FROM gift_transactions gt
                JOIN users u2 ON gt.receiver_id = u2.id
                WHERE gt.sender_id = ? AND gt.room_id = ?
                $time_condition
                GROUP BY gt.receiver_id
                ORDER BY total_value DESC
                LIMIT 3
            ";
            
            $top_receiver_stmt = $conn->prepare($top_receiver_query);
            if (!empty($time_params)) {
                $top_receiver_stmt->bind_param('iiss', $user_id_val, $room_id, $time_params[0], $time_params[1]);
            } else {
                $top_receiver_stmt->bind_param('ii', $user_id_val, $room_id);
            }
            $top_receiver_stmt->execute();
            $top_receivers = $top_receiver_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $top_receiver_stmt->close();
            
            $top_sender_query = "
                SELECT 
                    u2.username as sender_name,
                    COUNT(*) as gift_count,
                    SUM(gt.gift_price) as total_value
                FROM gift_transactions gt
                JOIN users u2 ON gt.sender_id = u2.id
                WHERE gt.receiver_id = ? AND gt.room_id = ?
                $time_condition
                GROUP BY gt.sender_id
                ORDER BY total_value DESC
                LIMIT 3
            ";
            
            $top_sender_stmt = $conn->prepare($top_sender_query);
            if (!empty($time_params)) {
                $top_sender_stmt->bind_param('iiss', $user_id_val, $room_id, $time_params[0], $time_params[1]);
            } else {
                $top_sender_stmt->bind_param('ii', $user_id_val, $room_id);
            }
            $top_sender_stmt->execute();
            $top_senders = $top_sender_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $top_sender_stmt->close();
            
            // Calculate totals
            $total_value = ($send_stats['total_sent_value'] ?? 0) + ($receive_stats['total_received_value'] ?? 0);
            
            $user_stats[] = [
                'user_id' => (int)$user['id'],
                'username' => $user['username'],
                'gender' => $user['gender'] ?? null,
                'country' => $user['country'] ?? null,
                'join_date' => $user['join_date'] ?? null,
                'gold_coins' => (float)$user['gold_coins'] ?? 0,
                'diamond_coins' => (float)$user['diamond_coins'] ?? 0,
                
                'sending_stats' => [
                    'total_gifts_sent' => (int)($send_stats['total_sent'] ?? 0),
                    'total_sent_value' => (float)($send_stats['total_sent_value'] ?? 0),
                    'gold_sent' => (float)($send_stats['gold_sent'] ?? 0),
                    'diamond_sent' => (float)($send_stats['diamond_sent'] ?? 0),
                    'unique_receivers' => (int)($send_stats['unique_receivers'] ?? 0),
                    'first_sent_date' => $send_stats['first_sent_date'] ?? null,
                    'last_sent_date' => $send_stats['last_sent_date'] ?? null,
                    'avg_gift_value_sent' => ($send_stats['total_sent'] ?? 0) > 0 ? 
                        round(($send_stats['total_sent_value'] ?? 0) / $send_stats['total_sent'], 2) : 0
                ],
                
                'receiving_stats' => [
                    'total_gifts_received' => (int)($receive_stats['total_received'] ?? 0),
                    'total_received_value' => (float)($receive_stats['total_received_value'] ?? 0),
                    'gold_received' => (float)($receive_stats['gold_received'] ?? 0),
                    'diamond_received' => (float)($receive_stats['diamond_received'] ?? 0),
                    'unique_senders' => (int)($receive_stats['unique_senders'] ?? 0),
                    'first_received_date' => $receive_stats['first_received_date'] ?? null,
                    'last_received_date' => $receive_stats['last_received_date'] ?? null,
                    'avg_gift_value_received' => ($receive_stats['total_received'] ?? 0) > 0 ? 
                        round(($receive_stats['total_received_value'] ?? 0) / $receive_stats['total_received'], 2) : 0
                ],
                
                'summary_stats' => [
                    'total_interaction_value' => (float)$total_value,
                    'net_balance' => (float)(($receive_stats['total_received_value'] ?? 0) - ($send_stats['total_sent_value'] ?? 0)),
                    'total_gifts_exchanged' => (int)(($send_stats['total_sent'] ?? 0) + ($receive_stats['total_received'] ?? 0)),
                    'total_unique_connections' => (int)(($send_stats['unique_receivers'] ?? 0) + ($receive_stats['unique_senders'] ?? 0))
                ],
                
                'top_connections' => [
                    'top_receivers' => $top_receivers,
                    'top_senders' => $top_senders
                ],
                
                'activity_status' => [
                    'is_active_sender' => ($send_stats['total_sent'] ?? 0) > 0,
                    'is_active_receiver' => ($receive_stats['total_received'] ?? 0) > 0,
                    'days_since_last_sent' => $send_stats['last_sent_date'] ? 
                        round((time() - strtotime($send_stats['last_sent_date'])) / (60 * 60 * 24), 1) : null,
                    'days_since_last_received' => $receive_stats['last_received_date'] ? 
                        round((time() - strtotime($receive_stats['last_received_date'])) / (60 * 60 * 24), 1) : null
                ]
            ];
        }
        
        $users_stmt->close();

        // Trophy / room header totals: only gifts after last weekly trophy reset.
        $trophySince = room_trophy_sql_since($conn, $room_id, 'created_at');

        // Get total sent value for the room
$total_sent_query = "
    SELECT 
        SUM(gift_price) as total_sent_value
    FROM gift_transactions
    WHERE room_id = ?
    $time_condition
    $trophySince
";

$total_sent_stmt = $conn->prepare($total_sent_query);
if (!empty($time_params)) {
    $total_sent_stmt->bind_param('iss', $room_id, $time_params[0], $time_params[1]);
} else {
    $total_sent_stmt->bind_param('i', $room_id);
}
$total_sent_stmt->execute();
$total_sent_result = $total_sent_stmt->get_result()->fetch_assoc();
$total_sent_stmt->close();
        // Get room-wide statistics
        $room_total_query = "
            SELECT 
                COUNT(*) as total_gifts_in_room,
                SUM(gift_price) as total_value_in_room,
                COUNT(DISTINCT sender_id) as total_unique_senders,
                COUNT(DISTINCT receiver_id) as total_unique_receivers,
                MIN(created_at) as first_gift_date,
                MAX(created_at) as last_gift_date
            FROM gift_transactions
            WHERE room_id = ?
            $time_condition
            $trophySince
        ";
        
        $room_total_stmt = $conn->prepare($room_total_query);
        if (!empty($time_params)) {
            $room_total_stmt->bind_param('iss', $room_id, $time_params[0], $time_params[1]);
        } else {
            $room_total_stmt->bind_param('i', $room_id);
        }
        $room_total_stmt->execute();
        $room_total_stats = $room_total_stmt->get_result()->fetch_assoc();
        $room_total_stmt->close();
        
        // Get top gifts in this room
        $top_gifts_query = "
            SELECT 
                g.gift_name,
                COUNT(*) as gift_count,
                SUM(gt.gift_price) as total_value
            FROM gift_transactions gt
            JOIN gifts g ON gt.gift_id = g.id
            WHERE gt.room_id = ?
            $time_condition
            " . room_trophy_sql_since($conn, $room_id, 'gt.created_at') . "
            GROUP BY gt.gift_id
            ORDER BY total_value DESC
            LIMIT 5
        ";
        
        $top_gifts_stmt = $conn->prepare($top_gifts_query);
        if (!empty($time_params)) {
            $top_gifts_stmt->bind_param('iss', $room_id, $time_params[0], $time_params[1]);
        } else {
            $top_gifts_stmt->bind_param('i', $room_id);
        }
        $top_gifts_stmt->execute();
        $top_gifts = $top_gifts_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $top_gifts_stmt->close();
        
        // Get daily trends
        $daily_trends_query = "
            SELECT 
                DATE(created_at) as date,
                COUNT(*) as gifts_sent,
                SUM(gift_price) as total_value,
                COUNT(DISTINCT sender_id) as unique_senders
            FROM gift_transactions
            WHERE room_id = ?
            GROUP BY DATE(created_at)
            ORDER BY date DESC
            LIMIT 30
        ";
        
        $daily_trends_stmt = $conn->prepare($daily_trends_query);
        $daily_trends_stmt->bind_param('i', $room_id);
        $daily_trends_stmt->execute();
        $daily_trends = $daily_trends_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $daily_trends_stmt->close();
        
        // Sort user stats based on sort_by parameter
        usort($user_stats, function($a, $b) use ($sort_by, $sort_order) {
            $a_val = 0;
            $b_val = 0;
            
            switch ($sort_by) {
                case 'total_sent_value':
                    $a_val = $a['sending_stats']['total_sent_value'];
                    $b_val = $b['sending_stats']['total_sent_value'];
                    break;
                case 'total_received_value':
                    $a_val = $a['receiving_stats']['total_received_value'];
                    $b_val = $b['receiving_stats']['total_received_value'];
                    break;
                case 'total_gifts_sent':
                    $a_val = $a['sending_stats']['total_gifts_sent'];
                    $b_val = $b['sending_stats']['total_gifts_sent'];
                    break;
                case 'total_gifts_received':
                    $a_val = $a['receiving_stats']['total_gifts_received'];
                    $b_val = $b['receiving_stats']['total_gifts_received'];
                    break;
                case 'net_balance':
                    $a_val = $a['summary_stats']['net_balance'];
                    $b_val = $b['summary_stats']['net_balance'];
                    break;
                default: // 'total_interaction_value'
                    $a_val = $a['summary_stats']['total_interaction_value'];
                    $b_val = $b['summary_stats']['total_interaction_value'];
            }
            
            if ($sort_order === 'ASC') {
                return $a_val <=> $b_val;
            } else {
                return $b_val <=> $a_val;
            }
        });
        
        // Filter by specific user if requested
        if ($user_id !== null) {
            $user_stats = array_filter($user_stats, function($user) use ($user_id) {
                return $user['user_id'] === $user_id;
            });
            $user_stats = array_values($user_stats); // Re-index array
        }
        
        // Prepare response
        $response = [
            'status' => 'success',
            'message' => 'Room user interaction statistics retrieved successfully',
            'data' => [
                'room_info' => [
                    'room_id' => (int)$room_data['id'],
                    'room_name' => $room_data['name'],
                    'room_code' => $room_data['room_code'],
                    'creator_id' => (int)$room_data['creator_id'],
                    'status' => $room_data['status'],
                    'created_at' => $room_data['created_at'],
                    'room_age_days' => round((time() - strtotime($room_data['created_at'])) / (60 * 60 * 24), 1)
                ],
                
                'time_period_info' => [
                    'period' => $time_period,
                    'start_date' => $start_date,
                    'end_date' => $end_date,
                    'current_date' => date('Y-m-d')
                ],
                
'room_summary' => [
    'total_gifts_exchanged' => (int)($room_total_stats['total_gifts_in_room'] ?? 0),
    'total_value_exchanged' => (float)($room_total_stats['total_value_in_room'] ?? 0),
    'total_sent_value' => (float)($total_sent_result['total_sent_value'] ?? 0), // New field
    'total_received_value' => (float)($room_total_stats['total_value_in_room'] ?? 0), // This is actually the total exchanged value
    'total_unique_participants' => (int)($room_total_stats['total_unique_senders'] ?? 0) + 
                                 (int)($room_total_stats['total_unique_receivers'] ?? 0),
    'total_unique_senders' => (int)($room_total_stats['total_unique_senders'] ?? 0),
    'total_unique_receivers' => (int)($room_total_stats['total_unique_receivers'] ?? 0),
    'first_gift_date' => $room_total_stats['first_gift_date'] ?? null,
    'last_gift_date' => $room_total_stats['last_gift_date'] ?? null,
    'days_since_last_gift' => $room_total_stats['last_gift_date'] ? 
        round((time() - strtotime($room_total_stats['last_gift_date'])) / (60 * 60 * 24), 1) : null,
    'avg_gifts_per_day' => $room_data['created_at'] ? 
        round(($room_total_stats['total_gifts_in_room'] ?? 0) / 
              max(1, round((time() - strtotime($room_data['created_at'])) / (60 * 60 * 24), 1)), 2) : 0
],
                
                'top_gifts' => $top_gifts,
                
                'daily_trends' => $daily_trends,
                
                'user_statistics' => $user_stats,
                
                'leaderboards' => [
                    'top_senders_by_value' => array_slice(array_filter($user_stats, function($user) {
                        return $user['sending_stats']['total_sent_value'] > 0;
                    }), 0, 5),
                    
                    'top_receivers_by_value' => array_slice(array_filter($user_stats, function($user) {
                        return $user['receiving_stats']['total_received_value'] > 0;
                    }), 0, 5),
                    
                    'most_active_users' => array_slice(array_filter($user_stats, function($user) {
                        return $user['summary_stats']['total_gifts_exchanged'] > 0;
                    }), 0, 5),
                    
                    'best_net_balance' => array_slice(array_filter($user_stats, function($user) {
                        return $user['summary_stats']['net_balance'] > 0;
                    }), 0, 5)
                ],
                
                'filters_applied' => [
                    'room_id' => $room_id,
                    'user_id' => $user_id,
                    'time_period' => $time_period,
                    'sort_by' => $sort_by,
                    'sort_order' => $sort_order,
                    'start_date' => $start_date,
                    'end_date' => $end_date
                ],
                
                'metadata' => [
                    'total_users_analyzed' => count($user_stats),
                    'timestamp' => date('Y-m-d H:i:s'),
                    'api_version' => 'v1.0'
                ]
            ]
        ];
        
        api_cache_set($statsCacheKey, $response, 30);
        echo json_encode($response, JSON_UNESCAPED_UNICODE);
        
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode([
            'status' => 'error',
            'message' => 'Failed to fetch interaction statistics',
            'error' => $e->getMessage()
        ]);
    }
}












































































