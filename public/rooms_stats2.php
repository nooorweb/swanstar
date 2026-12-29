<?php
/**
 * Room Statistics API for Dashboard
 * Compatible with your existing database structure
 */

// Set headers for JSON response
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET');
header('Access-Control-Allow-Headers: Content-Type');

// Database connection
$host = 'localhost';
$username = getenv('DB_USER') ?: 'swanstar';
$password = '';
$database = 'swanstar_api';

$conn = new mysqli($host, $username, $password, $database);

if ($conn->connect_error) {
    echo json_encode([
        'status' => 'error',
        'message' => 'Database connection failed: ' . $conn->connect_error
    ]);
    exit;
}

// Get query parameters
$time_period = isset($_GET['time_period']) ? $_GET['time_period'] : 'weekly';
$status = isset($_GET['status']) ? $_GET['status'] : '';
$is_private = isset($_GET['is_private']) ? $_GET['is_private'] : '';
$sort_by = isset($_GET['sort_by']) ? $_GET['sort_by'] : 'total_gifts_sent';
$sort_order = isset($_GET['sort_order']) ? $_GET['sort_order'] : 'DESC';
$page = isset($_GET['page']) ? intval($_GET['page']) : 1;
$limit = isset($_GET['limit']) ? intval($_GET['limit']) : 20;
$offset = ($page - 1) * $limit;
$search = isset($_GET['search']) ? $_GET['search'] : '';

// Build WHERE conditions
$whereConditions = [];
$params = [];
$paramTypes = '';

if (!empty($status)) {
    $whereConditions[] = "r.status = ?";
    $params[] = $status;
    $paramTypes .= 's';
}

if ($is_private !== '') {
    $whereConditions[] = "r.is_private = ?";
    $params[] = $is_private;
    $paramTypes .= 'i';
}

if (!empty($search)) {
    $whereConditions[] = "(r.name LIKE ? OR r.room_code LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $paramTypes .= 'ss';
}

$whereClause = empty($whereConditions) ? '' : 'WHERE ' . implode(' AND ', $whereConditions);

// Calculate date ranges based on time_period
$dateCondition = '';
$weeklyDateCondition = 'gt.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)';
$monthlyDateCondition = 'gt.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)';

// Build the main query
$query = "
    SELECT 
        r.id as room_id,
        r.room_code,
        r.name as room_name,
        r.creator_id,
        COALESCE(u.username, 'Unknown') as creator_username,
        r.is_private,
        r.status,
        r.created_at,
        r.room_profile,
        
        -- Total gift statistics
        COALESCE((
            SELECT COUNT(*) 
            FROM gift_transactions gt 
            WHERE gt.room_id = r.id
        ), 0) as total_gifts_sent,
        
        COALESCE((
            SELECT SUM(gt.gift_price) 
            FROM gift_transactions gt 
            WHERE gt.room_id = r.id
        ), 0) as total_gift_value,
        
        -- Weekly statistics (last 7 days)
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
            AND gt.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
        ), 0) as weekly_gift_value,
        
        -- Monthly statistics (last 30 days)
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
            AND gt.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
        ), 0) as monthly_gift_value,
        
        -- Today's statistics
        COALESCE((
            SELECT COUNT(*) 
            FROM gift_transactions gt 
            WHERE gt.room_id = r.id
            AND DATE(gt.created_at) = CURDATE()
        ), 0) as today_gifts_sent,
        
        -- Unique senders
        COALESCE((
            SELECT COUNT(DISTINCT sender_id) 
            FROM gift_transactions gt 
            WHERE gt.room_id = r.id
        ), 0) as unique_senders,
        
        -- Last gift time
        (
            SELECT MAX(created_at) 
            FROM gift_transactions gt 
            WHERE gt.room_id = r.id
        ) as last_gift_time
        
    FROM rooms r
    LEFT JOIN users u ON r.creator_id = u.id
    $whereClause
    ORDER BY $sort_by $sort_order
    LIMIT ? OFFSET ?
";

// Add pagination parameters
$params[] = $limit;
$params[] = $offset;
$paramTypes .= 'ii';

// Prepare and execute query
$stmt = $conn->prepare($query);

if (!empty($params)) {
    $stmt->bind_param($paramTypes, ...$params);
}

$stmt->execute();
$result = $stmt->get_result();

$rooms = [];
$total_rooms = 0;
$total_gifts = 0;
$total_value = 0;
$weekly_gifts = 0;
$active_rooms = 0;

while ($row = $result->fetch_assoc()) {
    // Calculate room age in days
    $room_age_days = floor((time() - strtotime($row['created_at'])) / (60 * 60 * 24));
    
    // Calculate performance scores
    $value_score = calculatePerformanceScore($row['total_gift_value'], 1000000, 10000);
    $gift_volume_score = calculatePerformanceScore($row['total_gifts_sent'], 1000, 10);
    $weekly_activity_score = calculatePerformanceScore($row['weekly_gifts_sent'], 100, 10);
    
    // Determine if room is active today
    $is_active_today = $row['today_gifts_sent'] > 0;
    
    $room_data = [
        'room_id' => (int)$row['room_id'],
        'room_code' => $row['room_code'],
        'room_name' => $row['room_name'],
        'creator' => [
            'id' => (int)$row['creator_id'],
            'username' => $row['creator_username']
        ],
        'is_private' => (bool)$row['is_private'],
        'status' => $row['status'],
        'room_profile' => $row['room_profile'] ? 
            (strpos($row['room_profile'], 'http') === 0 ? $row['room_profile'] : 'https://swanstarvoice.online/' . $row['room_profile']) : 
            'https://swanstarvoice.online/admin/src/assets/default-room.jpg',
        'gift_analytics' => [
            'total' => [
                'gifts_sent' => (int)$row['total_gifts_sent'],
                'total_value' => (float)$row['total_gift_value'],
                'unique_senders' => (int)$row['unique_senders']
            ],
            'weekly' => [
                'gifts_sent' => (int)$row['weekly_gifts_sent'],
                'total_value' => (float)$row['weekly_gift_value']
            ],
            'monthly' => [
                'gifts_sent' => (int)$row['monthly_gifts_sent'],
                'total_value' => (float)$row['monthly_gift_value']
            ],
            'today' => [
                'gifts_sent' => (int)$row['today_gifts_sent']
            ]
        ],
        'activity_indicators' => [
            'is_active_today' => $is_active_today,
            'last_gift_time' => $row['last_gift_time'] ?? 'Never',
            'days_since_last_gift' => $row['last_gift_time'] ? 
                round((time() - strtotime($row['last_gift_time'])) / (60 * 60 * 24), 1) : null
        ],
        'performance_scores' => [
            'value_score' => $value_score,
            'gift_volume_score' => $gift_volume_score,
            'weekly_activity_score' => $weekly_activity_score
        ],
        'room_age_days' => $room_age_days
    ];
    
    $rooms[] = $room_data;
    
    // Update totals
    $total_rooms++;
    $total_gifts += $row['total_gifts_sent'];
    $total_value += $row['total_gift_value'];
    $weekly_gifts += $row['weekly_gifts_sent'];
    
    if ($is_active_today) {
        $active_rooms++;
    }
}

$stmt->close();

// Get count for pagination
$count_query = "SELECT COUNT(*) as total FROM rooms r $whereClause";
$count_stmt = $conn->prepare($count_query);

if (!empty($whereConditions)) {
    $count_params = array_slice($params, 0, count($params) - 2);
    $count_paramTypes = substr($paramTypes, 0, -2);
    $count_stmt->bind_param($count_paramTypes, ...$count_params);
}

$count_stmt->execute();
$count_result = $count_stmt->get_result();
$total_count_row = $count_result->fetch_assoc();
$total_rooms_count = $total_count_row['total'];
$count_stmt->close();

// Get top rooms for leaderboards
$top_rooms = getLeaderboards($conn);

// Prepare response
$response = [
    'status' => 'success',
    'data' => [
        'rooms' => $rooms,
        'summary' => [
            'total_rooms' => $total_rooms,
            'active_rooms_count' => $active_rooms,
            'total_analytics' => [
                'total_gifts_sent' => $total_gifts,
                'total_value' => $total_value,
                'weekly_gifts_sent' => $weekly_gifts,
                'today_gifts_sent' => array_sum(array_map(function ($room) {
                    return (int)($room['gift_analytics']['today']['gifts_sent'] ?? 0);
                }, $rooms)),
                'avg_gifts_per_room' => $total_rooms > 0 ? round($total_gifts / $total_rooms, 2) : 0
            ],
            'high_performance_rooms' => count(array_filter($rooms, function($room) {
                return $room['performance_scores']['value_score'] >= 70;
            }))
        ],
        'leaderboards' => $top_rooms,
        'pagination' => [
            'current_page' => $page,
            'total_pages' => ceil($total_rooms_count / $limit),
            'total_rooms' => (int)$total_rooms_count,
            'has_next_page' => $page < ceil($total_rooms_count / $limit),
            'has_previous_page' => $page > 1
        ]
    ]
];

echo json_encode($response);

$conn->close();

function calculatePerformanceScore($value, $max_benchmark, $min_benchmark) {
    if ($value <= $min_benchmark) return 1;
    if ($value >= $max_benchmark) return 100;
    
    $score = round(($value - $min_benchmark) / ($max_benchmark - $min_benchmark) * 99) + 1;
    return min(100, max(1, $score));
}

function getLeaderboards($conn) {
    $leaderboards = [];
    
    // Top by total gifts
    $query = "
        SELECT r.id, r.name, COUNT(*) as count
        FROM rooms r
        JOIN gift_transactions gt ON r.id = gt.room_id
        GROUP BY r.id
        ORDER BY count DESC
        LIMIT 5
    ";
    $result = $conn->query($query);
    $leaderboards['by_total_gifts'] = $result->fetch_all(MYSQLI_ASSOC);
    
    // Top by total value
    $query = "
        SELECT r.id, r.name, SUM(gt.gift_price) as value
        FROM rooms r
        JOIN gift_transactions gt ON r.id = gt.room_id
        GROUP BY r.id
        ORDER BY value DESC
        LIMIT 5
    ";
    $result = $conn->query($query);
    $leaderboards['by_total_value'] = $result->fetch_all(MYSQLI_ASSOC);
    
    // Top by unique senders
    $query = "
        SELECT r.id, r.name, COUNT(DISTINCT gt.sender_id) as senders
        FROM rooms r
        JOIN gift_transactions gt ON r.id = gt.room_id
        GROUP BY r.id
        ORDER BY senders DESC
        LIMIT 5
    ";
    $result = $conn->query($query);
    $leaderboards['by_unique_senders'] = $result->fetch_all(MYSQLI_ASSOC);
    
    // Top by weekly growth
    $query = "
        SELECT r.id, r.name,
            COUNT(CASE WHEN gt.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 END) as current_week,
            COUNT(CASE WHEN gt.created_at BETWEEN DATE_SUB(NOW(), INTERVAL 14 DAY) AND DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 END) as previous_week,
            CASE 
                WHEN COUNT(CASE WHEN gt.created_at BETWEEN DATE_SUB(NOW(), INTERVAL 14 DAY) AND DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 END) = 0 
                THEN 100
                ELSE ROUND((COUNT(CASE WHEN gt.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 END) - 
                         COUNT(CASE WHEN gt.created_at BETWEEN DATE_SUB(NOW(), INTERVAL 14 DAY) AND DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 END)) / 
                         COUNT(CASE WHEN gt.created_at BETWEEN DATE_SUB(NOW(), INTERVAL 14 DAY) AND DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 END) * 100, 2)
            END as growth_percentage
        FROM rooms r
        LEFT JOIN gift_transactions gt ON r.id = gt.room_id
        AND gt.created_at >= DATE_SUB(NOW(), INTERVAL 14 DAY)
        GROUP BY r.id
        HAVING current_week > 0
        ORDER BY growth_percentage DESC
        LIMIT 5
    ";
    $result = $conn->query($query);
    $leaderboards['by_weekly_growth'] = $result->fetch_all(MYSQLI_ASSOC);
    
    return $leaderboards;
}
?>