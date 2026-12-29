<?php
/**
 * Room Gift Analytics API
 * Shows gift transaction analytics for each room with weekly and monthly data
 * Access via: https://yourdomain.com/room_gift_analytics_api.php
 */

// Set headers for JSON response
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET');
header('Access-Control-Allow-Headers: Content-Type');

require_once __DIR__ . '/config.php';

// Handle different API endpoints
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
    
    // Get query parameters
    $room_id = isset($_GET['room_id']) ? intval($_GET['room_id']) : null;
    $creator_id = isset($_GET['creator_id']) ? intval($_GET['creator_id']) : null;
    $status = isset($_GET['status']) ? $_GET['status'] : null;
    $is_private = isset($_GET['is_private']) ? intval($_GET['is_private']) : null;
    $page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
    $limit = isset($_GET['limit']) ? min(max(1, intval($_GET['limit'])), 100) : 20;
    $offset = ($page - 1) * $limit;
    
    $time_period = isset($_GET['time_period']) ? $_GET['time_period'] : 'all'; // all, weekly, monthly
    $start_date = isset($_GET['start_date']) ? $_GET['start_date'] : null;
    $end_date = isset($_GET['end_date']) ? $_GET['end_date'] : null;
    
    $sort_by = isset($_GET['sort_by']) ? $_GET['sort_by'] : 'total_gifts_sent';
    $sort_order = isset($_GET['sort_order']) && strtoupper($_GET['sort_order']) === 'ASC' ? 'ASC' : 'DESC';
    
    try {
        // Build WHERE clause for rooms
        $room_conditions = [];
        $room_params = [];
        $room_param_types = '';
        
        if ($room_id !== null) {
            $room_conditions[] = "r.id = ?";
            $room_params[] = $room_id;
            $room_param_types .= 'i';
        }
        
        if ($creator_id !== null) {
            $room_conditions[] = "r.creator_id = ?";
            $room_params[] = $creator_id;
            $room_param_types .= 'i';
        }
        
        if ($status !== null && in_array($status, ['open', 'closed', 'ended'])) {
            $room_conditions[] = "r.status = ?";
            $room_params[] = $status;
            $room_param_types .= 's';
        }
        
        if ($is_private !== null) {
            $room_conditions[] = "r.is_private = ?";
            $room_params[] = $is_private;
            $room_param_types .= 'i';
        }
        
        $room_where_clause = empty($room_conditions) ? '' : 'WHERE ' . implode(' AND ', $room_conditions);
        
        // Build WHERE clause for time periods
        $time_conditions = [];
        
        if ($time_period === 'weekly') {
            $time_conditions[] = "gt.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)";
        } elseif ($time_period === 'monthly') {
            $time_conditions[] = "gt.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
        } elseif ($start_date !== null && $end_date !== null) {
            $time_conditions[] = "DATE(gt.created_at) BETWEEN ? AND ?";
        } elseif ($start_date !== null) {
            $time_conditions[] = "DATE(gt.created_at) >= ?";
        } elseif ($end_date !== null) {
            $time_conditions[] = "DATE(gt.created_at) <= ?";
        }
        
        $time_where_clause = empty($time_conditions) ? '' : 'WHERE ' . implode(' AND ', $time_conditions);
        
        // Get total count of rooms
        $count_query = "SELECT COUNT(*) as total FROM rooms r $room_where_clause";
        
        if (!empty($room_params)) {
            $count_stmt = $conn->prepare($count_query);
            $count_stmt->bind_param($room_param_types, ...$room_params);
            $count_stmt->execute();
            $count_result = $count_stmt->get_result();
        } else {
            $count_result = $conn->query($count_query);
        }
        
        $total_row = $count_result->fetch_assoc();
        $total_rooms = $total_row['total'];
        
        if (isset($count_stmt)) {
            $count_stmt->close();
        }
        
        // Get rooms with their gift analytics
        $query = "
            SELECT 
                r.id as room_id,
                r.room_code,
                r.name as room_name,
                r.topic,
                r.creator_id,
                uc.username as creator_username,
                r.is_private,
                r.max_participants,
                r.participant_count,
                r.status,
                r.created_at as room_created_at,
                r.updated_at as room_updated_at,
                r.room_profile,
                
                -- Total Gift Statistics
                COALESCE((
                    SELECT COUNT(*) 
                    FROM gift_transactions gt 
                    WHERE gt.room_id = r.id
                    " . (!empty($time_conditions) ? " AND " . implode(' AND ', $time_conditions) : "") . "
                ), 0) as total_gifts_sent,
                
                COALESCE((
                    SELECT SUM(gt.gift_price) 
                    FROM gift_transactions gt 
                    WHERE gt.room_id = r.id
                    AND gt.coin_type = 'gold'
                    " . (!empty($time_conditions) ? " AND " . implode(' AND ', $time_conditions) : "") . "
                ), 0) as total_gold_value,
                
                COALESCE((
                    SELECT SUM(gt.gift_price) 
                    FROM gift_transactions gt 
                    WHERE gt.room_id = r.id
                    AND gt.coin_type = 'diamond'
                    " . (!empty($time_conditions) ? " AND " . implode(' AND ', $time_conditions) : "") . "
                ), 0) as total_diamond_value,
                
                COALESCE((
                    SELECT COUNT(DISTINCT gt.sender_id) 
                    FROM gift_transactions gt 
                    WHERE gt.room_id = r.id
                    " . (!empty($time_conditions) ? " AND " . implode(' AND ', $time_conditions) : "") . "
                ), 0) as unique_senders,
                
                COALESCE((
                    SELECT COUNT(DISTINCT gt.receiver_id) 
                    FROM gift_transactions gt 
                    WHERE gt.room_id = r.id
                    " . (!empty($time_conditions) ? " AND " . implode(' AND ', $time_conditions) : "") . "
                ), 0) as unique_receivers,
                
                -- Weekly Statistics (Last 7 days)
                COALESCE((
                    SELECT COUNT(*) 
                    FROM gift_transactions gt 
                    WHERE gt.room_id = r.id
                    AND gt.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
                ), 0) as weekly_gifts_sent,
                
                COALESCE((
                    SELECT SUM(gt.gift_price) 
                    FROM gift_transactions gt 
                    WHERE gt.room_id = r.id
                    AND gt.coin_type = 'gold'
                    AND gt.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
                ), 0) as weekly_gold_value,
                
                COALESCE((
                    SELECT SUM(gt.gift_price) 
                    FROM gift_transactions gt 
                    WHERE gt.room_id = r.id
                    AND gt.coin_type = 'diamond'
                    AND gt.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
                ), 0) as weekly_diamond_value,
                
                COALESCE((
                    SELECT COUNT(DISTINCT gt.sender_id) 
                    FROM gift_transactions gt 
                    WHERE gt.room_id = r.id
                    AND gt.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
                ), 0) as weekly_unique_senders,
                
                -- Monthly Statistics (Last 30 days)
                COALESCE((
                    SELECT COUNT(*) 
                    FROM gift_transactions gt 
                    WHERE gt.room_id = r.id
                    AND gt.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
                ), 0) as monthly_gifts_sent,
                
                COALESCE((
                    SELECT SUM(gt.gift_price) 
                    FROM gift_transactions gt 
                    WHERE gt.room_id = r.id
                    AND gt.coin_type = 'gold'
                    AND gt.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
                ), 0) as monthly_gold_value,
                
                COALESCE((
                    SELECT SUM(gt.gift_price) 
                    FROM gift_transactions gt 
                    WHERE gt.room_id = r.id
                    AND gt.coin_type = 'diamond'
                    AND gt.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
                ), 0) as monthly_diamond_value,
                
                COALESCE((
                    SELECT COUNT(DISTINCT gt.sender_id) 
                    FROM gift_transactions gt 
                    WHERE gt.room_id = r.id
                    AND gt.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
                ), 0) as monthly_unique_senders,
                
                -- Today's Statistics
                COALESCE((
                    SELECT COUNT(*) 
                    FROM gift_transactions gt 
                    WHERE gt.room_id = r.id
                    AND DATE(gt.created_at) = CURDATE()
                ), 0) as today_gifts_sent,
                
                COALESCE((
                    SELECT SUM(gt.gift_price) 
                    FROM gift_transactions gt 
                    WHERE gt.room_id = r.id
                    AND gt.coin_type = 'gold'
                    AND DATE(gt.created_at) = CURDATE()
                ), 0) as today_gold_value,
                
                -- Top Sender in this room
                (
                    SELECT s.username 
                    FROM gift_transactions gt 
                    JOIN users s ON gt.sender_id = s.id
                    WHERE gt.room_id = r.id
                    " . (!empty($time_conditions) ? " AND " . implode(' AND ', $time_conditions) : "") . "
                    GROUP BY gt.sender_id 
                    ORDER BY SUM(gt.gift_price) DESC 
                    LIMIT 1
                ) as top_sender,
                
                -- Top Receiver in this room
                (
                    SELECT rec.username 
                    FROM gift_transactions gt 
                    JOIN users rec ON gt.receiver_id = rec.id
                    WHERE gt.room_id = r.id
                    " . (!empty($time_conditions) ? " AND " . implode(' AND ', $time_conditions) : "") . "
                    GROUP BY gt.receiver_id 
                    ORDER BY SUM(gt.gift_price) DESC 
                    LIMIT 1
                ) as top_receiver,
                
                -- Most Popular Gift in this room
                (
                    SELECT g.gift_name 
                    FROM gift_transactions gt 
                    JOIN gifts g ON gt.gift_id = g.id
                    WHERE gt.room_id = r.id
                    " . (!empty($time_conditions) ? " AND " . implode(' AND ', $time_conditions) : "") . "
                    GROUP BY gt.gift_id 
                    ORDER BY COUNT(*) DESC 
                    LIMIT 1
                ) as most_popular_gift,
                
                -- Last Gift Transaction
                (
                    SELECT MAX(gt.created_at) 
                    FROM gift_transactions gt 
                    WHERE gt.room_id = r.id
                    " . (!empty($time_conditions) ? " AND " . implode(' AND ', $time_conditions) : "") . "
                ) as last_gift_time
            
            FROM rooms r
            LEFT JOIN users uc ON r.creator_id = uc.id
            $room_where_clause
            GROUP BY r.id
            ORDER BY $sort_by $sort_order
            LIMIT ? OFFSET ?
        ";
        
        $stmt = $conn->prepare($query);
        
        // Combine parameters
        $all_params = $room_params;
        $all_param_types = $room_param_types . 'ii';
        $all_params[] = $limit;
        $all_params[] = $offset;
        
        $stmt->bind_param($all_param_types, ...$all_params);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $rooms = [];
        $total_analytics = [
            'total_rooms' => 0,
            'total_gifts_sent' => 0,
            'total_gold_value' => 0,
            'total_diamond_value' => 0,
            'weekly_gifts_sent' => 0,
            'monthly_gifts_sent' => 0,
            'today_gifts_sent' => 0
        ];
        
        while ($row = $result->fetch_assoc()) {
            // Calculate total value
            $total_value = $row['total_gold_value'] + $row['total_diamond_value'];
            $weekly_value = $row['weekly_gold_value'] + $row['weekly_diamond_value'];
            $monthly_value = $row['monthly_gold_value'] + $row['monthly_diamond_value'];
            $today_value = $row['today_gold_value'];
            
            // Calculate average gifts per sender
            $avg_gifts_per_sender = $row['unique_senders'] > 0 ? 
                round($row['total_gifts_sent'] / $row['unique_senders'], 2) : 0;
            $room_age_days = round((time() - strtotime($row['room_created_at'])) / (60 * 60 * 24), 1);
            
            $room = [
                'room_id' => (int)$row['room_id'],
                'room_code' => $row['room_code'],
                'room_name' => $row['room_name'],
                'topic' => $row['topic'],
                'creator' => [
                    'id' => (int)$row['creator_id'],
                    'username' => $row['creator_username'] ?? 'Unknown'
                ],
                'is_private' => (bool)$row['is_private'],
                'capacity' => [
                    'max_participants' => (int)$row['max_participants'],
                    'current_participants' => (int)$row['participant_count'],
                    'occupancy_rate' => $row['max_participants'] > 0 ? 
                        round(($row['participant_count'] / $row['max_participants']) * 100, 2) : 0
                ],
                'status' => $row['status'],
                'room_profile' => $row['room_profile'] ? 
                    (strpos($row['room_profile'], 'http') === 0 ? $row['room_profile'] : 'https://swanstarvoice.online/' . $row['room_profile']) : '',
                'created_at' => $row['room_created_at'],
                'updated_at' => $row['room_updated_at'],
                'room_age_days' => $room_age_days,
                
                // Gift Analytics
                'gift_analytics' => [
                    'total' => [
                        'gifts_sent' => (int)$row['total_gifts_sent'],
                        'gold_value' => (float)$row['total_gold_value'],
                        'diamond_value' => (float)$row['total_diamond_value'],
                        'total_value' => (float)$total_value,
                        'unique_senders' => (int)$row['unique_senders'],
                        'unique_receivers' => (int)$row['unique_receivers'],
                        'avg_gifts_per_sender' => $avg_gifts_per_sender,
                        'gifts_per_day' => $room_age_days > 0 ? 
                            round($row['total_gifts_sent'] / $room_age_days, 2) : 0
                    ],
                    'weekly' => [
                        'gifts_sent' => (int)$row['weekly_gifts_sent'],
                        'gold_value' => (float)$row['weekly_gold_value'],
                        'diamond_value' => (float)$row['weekly_diamond_value'],
                        'total_value' => (float)$weekly_value,
                        'unique_senders' => (int)$row['weekly_unique_senders'],
                        'gifts_per_day_avg' => $row['weekly_gifts_sent'] > 0 ? 
                            round($row['weekly_gifts_sent'] / 7, 2) : 0
                    ],
                    'monthly' => [
                        'gifts_sent' => (int)$row['monthly_gifts_sent'],
                        'gold_value' => (float)$row['monthly_gold_value'],
                        'diamond_value' => (float)$row['monthly_diamond_value'],
                        'total_value' => (float)$monthly_value,
                        'unique_senders' => (int)$row['monthly_unique_senders'],
                        'gifts_per_day_avg' => $row['monthly_gifts_sent'] > 0 ? 
                            round($row['monthly_gifts_sent'] / 30, 2) : 0
                    ],
                    'today' => [
                        'gifts_sent' => (int)$row['today_gifts_sent'],
                        'gold_value' => (float)$row['today_gold_value'],
                        'total_value' => (float)$today_value
                    ]
                ],
                
                // Top Performers
                'top_performers' => [
                    'top_sender' => $row['top_sender'] ?? 'None',
                    'top_receiver' => $row['top_receiver'] ?? 'None',
                    'most_popular_gift' => $row['most_popular_gift'] ?? 'None'
                ],
                
                // Activity Indicators
                'activity_indicators' => [
                    'is_active_today' => $row['today_gifts_sent'] > 0,
                    'is_active_weekly' => $row['weekly_gifts_sent'] > 0,
                    'is_active_monthly' => $row['monthly_gifts_sent'] > 0,
                    'last_gift_time' => $row['last_gift_time'] ?? 'Never',
                    'days_since_last_gift' => $row['last_gift_time'] ? 
                        round((time() - strtotime($row['last_gift_time'])) / (60 * 60 * 24), 1) : null
                ],
                
                // Performance Scores (1-100)
                'performance_scores' => [
                    'gift_volume_score' => calculatePerformanceScore($row['total_gifts_sent'], 1000, 10),
                    'value_score' => calculatePerformanceScore($total_value, 1000000, 10000),
                    'engagement_score' => calculatePerformanceScore($row['unique_senders'], 50, 5),
                    'recent_activity_score' => calculatePerformanceScore($row['weekly_gifts_sent'], 100, 10)
                ]
            ];
            
            $rooms[] = $room;
            
            // Update total analytics
            $total_analytics['total_rooms']++;
            $total_analytics['total_gifts_sent'] += $row['total_gifts_sent'];
            $total_analytics['total_gold_value'] += $row['total_gold_value'];
            $total_analytics['total_diamond_value'] += $row['total_diamond_value'];
            $total_analytics['weekly_gifts_sent'] += $row['weekly_gifts_sent'];
            $total_analytics['monthly_gifts_sent'] += $row['monthly_gifts_sent'];
            $total_analytics['today_gifts_sent'] += $row['today_gifts_sent'];
        }
        
        $stmt->close();
        
        // Calculate additional statistics
        $total_analytics['total_value'] = $total_analytics['total_gold_value'] + $total_analytics['total_diamond_value'];
        $total_analytics['avg_gifts_per_room'] = $total_analytics['total_rooms'] > 0 ? 
            round($total_analytics['total_gifts_sent'] / $total_analytics['total_rooms'], 2) : 0;
        
        // Get top rooms by different metrics
        $top_rooms = getTopRooms($conn, $time_period, $start_date, $end_date);
        
        // Get gift trends by day
        $gift_trends = getGiftTrends($conn, $time_period);
        
        // Prepare response
        $response = [
            'status' => 'success',
            'message' => 'Room gift analytics retrieved successfully',
            'data' => [
                'rooms' => $rooms,
                'summary' => [
                    'total_analytics' => $total_analytics,
                    'time_period' => $time_period,
                    'active_rooms_count' => count(array_filter($rooms, function($room) {
                        return $room['activity_indicators']['is_active_monthly'];
                    })),
                    'high_performance_rooms' => count(array_filter($rooms, function($room) {
                        return $room['performance_scores']['value_score'] >= 70;
                    })),
                    'new_rooms_this_month' => count(array_filter($rooms, function($room) {
                        return $room['room_age_days'] <= 30;
                    }))
                ],
                'leaderboards' => $top_rooms,
                'trends' => $gift_trends,
                'pagination' => [
                    'current_page' => $page,
                    'total_pages' => ceil($total_rooms / $limit),
                    'total_rooms' => (int)$total_rooms,
                    'rooms_per_page' => $limit,
                    'has_next_page' => $page < ceil($total_rooms / $limit),
                    'has_previous_page' => $page > 1
                ],
                'filters_applied' => [
                    'room_id' => $room_id,
                    'creator_id' => $creator_id,
                    'status' => $status,
                    'is_private' => $is_private,
                    'time_period' => $time_period,
                    'start_date' => $start_date,
                    'end_date' => $end_date,
                    'sort_by' => $sort_by,
                    'sort_order' => $sort_order
                ],
                'metadata' => [
                    'timestamp' => date('Y-m-d H:i:s'),
                    'server_timezone' => date_default_timezone_get(),
                    'api_version' => '1.0',
                    'rooms_returned' => count($rooms)
                ]
            ]
        ];
        
        echo json_encode($response, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode([
            'status' => 'error',
            'message' => 'Failed to fetch room analytics',
            'error' => $e->getMessage()
        ]);
    }
}

/**
 * Calculate performance score (1-100)
 */
function calculatePerformanceScore($value, $max_benchmark, $min_benchmark) {
    if ($value <= $min_benchmark) return 1;
    if ($value >= $max_benchmark) return 100;
    
    $score = round(($value - $min_benchmark) / ($max_benchmark - $min_benchmark) * 99) + 1;
    return min(100, max(1, $score));
}

/**
 * Get top rooms by different metrics
 */
function getTopRooms($conn, $time_period, $start_date, $end_date) {
    $time_condition = '';
    
    if ($time_period === 'weekly') {
        $time_condition = "AND gt.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)";
    } elseif ($time_period === 'monthly') {
        $time_condition = "AND gt.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
    } elseif ($start_date && $end_date) {
        $time_condition = "AND DATE(gt.created_at) BETWEEN '$start_date' AND '$end_date'";
    }
    
    $queries = [
        'by_total_gifts' => "
            SELECT r.id, r.name, COUNT(*) as count
            FROM rooms r
            JOIN gift_transactions gt ON r.id = gt.room_id
            WHERE 1=1 $time_condition
            GROUP BY r.id
            ORDER BY count DESC
            LIMIT 5
        ",
        'by_total_value' => "
            SELECT r.id, r.name, SUM(gt.gift_price) as value
            FROM rooms r
            JOIN gift_transactions gt ON r.id = gt.room_id
            WHERE 1=1 $time_condition
            GROUP BY r.id
            ORDER BY value DESC
            LIMIT 5
        ",
        'by_unique_senders' => "
            SELECT r.id, r.name, COUNT(DISTINCT gt.sender_id) as senders
            FROM rooms r
            JOIN gift_transactions gt ON r.id = gt.room_id
            WHERE 1=1 $time_condition
            GROUP BY r.id
            ORDER BY senders DESC
            LIMIT 5
        ",
        'by_weekly_growth' => "
            SELECT r.id, r.name,
                COUNT(CASE WHEN gt.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 END) as current_week,
                COUNT(CASE WHEN gt.created_at BETWEEN DATE_SUB(NOW(), INTERVAL 14 DAY) AND DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 END) as previous_week,
                CASE 
                    WHEN COUNT(CASE WHEN gt.created_at BETWEEN DATE_SUB(NOW(), INTERVAL 14 DAY) AND DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 END) = 0 THEN 100
                    ELSE ROUND((COUNT(CASE WHEN gt.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 END) - 
                             COUNT(CASE WHEN gt.created_at BETWEEN DATE_SUB(NOW(), INTERVAL 14 DAY) AND DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 END)) / 
                             COUNT(CASE WHEN gt.created_at BETWEEN DATE_SUB(NOW(), INTERVAL 14 DAY) AND DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 END) * 100, 2)
                END as growth_percentage
            FROM rooms r
            JOIN gift_transactions gt ON r.id = gt.room_id
            WHERE gt.created_at >= DATE_SUB(NOW(), INTERVAL 14 DAY)
            GROUP BY r.id
            HAVING current_week > 0
            ORDER BY growth_percentage DESC
            LIMIT 5
        "
    ];
    
    $top_rooms = [];
    
    foreach ($queries as $category => $query) {
        $result = $conn->query($query);
        $rows = [];
        
        while ($row = $result->fetch_assoc()) {
            $rows[] = $row;
        }
        
        $top_rooms[$category] = $rows;
    }
    
    return $top_rooms;
}

/**
 * Get gift trends by day
 */
function getGiftTrends($conn, $time_period) {
    $days = $time_period === 'weekly' ? 7 : ($time_period === 'monthly' ? 30 : 90);
    
    $query = "
        SELECT 
            DATE(created_at) as date,
            COUNT(*) as gifts_sent,
            SUM(CASE WHEN coin_type = 'gold' THEN gift_price ELSE 0 END) as gold_value,
            SUM(CASE WHEN coin_type = 'diamond' THEN gift_price ELSE 0 END) as diamond_value,
            COUNT(DISTINCT sender_id) as unique_senders,
            COUNT(DISTINCT room_id) as active_rooms
        FROM gift_transactions
        WHERE created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
        GROUP BY DATE(created_at)
        ORDER BY date DESC
    ";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param('i', $days);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $trends = [];
    while ($row = $result->fetch_assoc()) {
        $trends[] = [
            'date' => $row['date'],
            'gifts_sent' => (int)$row['gifts_sent'],
            'total_value' => (float)($row['gold_value'] + $row['diamond_value']),
            'unique_senders' => (int)$row['unique_senders'],
            'active_rooms' => (int)$row['active_rooms']
        ];
    }
    
    $stmt->close();
    
    // Calculate moving averages
    if (count($trends) >= 7) {
        for ($i = 0; $i < count($trends); $i++) {
            $sum = 0;
            $count = 0;
            
            for ($j = max(0, $i - 6); $j <= $i; $j++) {
                $sum += $trends[$j]['gifts_sent'];
                $count++;
            }
            
            $trends[$i]['moving_avg_7_days'] = round($sum / $count, 2);
        }
    }
    
    return $trends;
}

// Close database connection
$conn->close();
?>