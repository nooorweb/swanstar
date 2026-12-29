<?php
/**
 * Gift Transactions API
 * Shows all gift transactions from the database
 * Access via: https://yourdomain.com/gift_102.php
 */

// Set headers for JSON response
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET');
header('Access-Control-Allow-Headers: Content-Type');

// Database configuration
$db_host = 'localhost';
$db_user = 'shaheen'; // Change to your database username
$db_pass = ''; // Change to your database password
$db_name = 'swanstar_api'; // Change to your database name

// Connect to database
try {
    $conn = new mysqli($db_host, $db_user, $db_pass, $db_name);

    if ($conn->connect_error) {
        throw new Exception("Database connection failed: " . $conn->connect_error);
    }

    // Set charset to UTF-8
    $conn->set_charset("utf8mb4");

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => 'Database connection failed',
        'error' => $e->getMessage()
    ]);
    exit;
}

// Handle different API endpoints
$method = $_SERVER['REQUEST_METHOD'];

switch ($method) {
    case 'GET':
        handleGetRequest($conn);
        break;
    default:
        http_response_code(405);
        echo json_encode([
            'status' => 'error',
            'message' => 'Method not allowed'
        ]);
        $conn->close();
}

/**
 * Handle GET requests
 */
function handleGetRequest($conn)
{
    global $conn;

    // Get query parameters
    $room_id = (isset($_GET['room_id']) && $_GET['room_id'] !== '')
        ? intval($_GET['room_id'])
        : null;

    if ($room_id !== null) {
        // Get room transactions with sender and receiver details
        getRoomTransactions($conn, $room_id);
    } else {
        // Get all rooms summary
        getAllRoomsSummary($conn);
    }
}

/**
 * Get all transactions for a specific room with sender/receiver details
 */
function getRoomTransactions($conn, $room_id)
{
    try {
        // Get query parameters
        $page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
        $limit = isset($_GET['limit']) ? min(max(1, intval($_GET['limit'])), 100) : 50;
        $offset = ($page - 1) * $limit;

        $sender_id = isset($_GET['sender_id']) ? intval($_GET['sender_id']) : null;
        $receiver_id = isset($_GET['receiver_id']) ? intval($_GET['receiver_id']) : null;
        $gift_id = isset($_GET['gift_id']) ? intval($_GET['gift_id']) : null;
        $coin_type = isset($_GET['coin_type']) ? $_GET['coin_type'] : null;

        $start_date = isset($_GET['start_date']) ? $_GET['start_date'] : null;
        $end_date = isset($_GET['end_date']) ? $_GET['end_date'] : null;

        $sort_by = isset($_GET['sort_by']) ? $_GET['sort_by'] : 'gt.created_at';
        $sort_order = isset($_GET['sort_order']) && strtoupper($_GET['sort_order']) === 'ASC' ? 'ASC' : 'DESC';

        // Build WHERE clause
        $where_conditions = ["gt.room_id = ?"];
        $params = [$room_id];
        $param_types = 'i';

        if ($sender_id !== null) {
            $where_conditions[] = "gt.sender_id = ?";
            $params[] = $sender_id;
            $param_types .= 'i';
        }

        if ($receiver_id !== null) {
            $where_conditions[] = "gt.receiver_id = ?";
            $params[] = $receiver_id;
            $param_types .= 'i';
        }

        if ($gift_id !== null) {
            $where_conditions[] = "gt.gift_id = ?";
            $params[] = $gift_id;
            $param_types .= 'i';
        }

        if ($coin_type !== null && in_array($coin_type, ['gold', 'diamond'])) {
            $where_conditions[] = "gt.coin_type = ?";
            $params[] = $coin_type;
            $param_types .= 's';
        }

        if ($start_date !== null) {
            $where_conditions[] = "DATE(gt.created_at) >= ?";
            $params[] = $start_date;
            $param_types .= 's';
        }

        if ($end_date !== null) {
            $where_conditions[] = "DATE(gt.created_at) <= ?";
            $params[] = $end_date;
            $param_types .= 's';
        }

        $where_clause = 'WHERE ' . implode(' AND ', $where_conditions);

        // Get total count for this room
        $count_query = "SELECT COUNT(*) as total FROM gift_transactions gt $where_clause";
        $count_stmt = $conn->prepare($count_query);
        $count_stmt->bind_param($param_types, ...$params);
        $count_stmt->execute();
        $count_result = $count_stmt->get_result();
        $total_row = $count_result->fetch_assoc();
        $total_transactions = $total_row['total'];
        $count_stmt->close();

        // Get room info
        $room_stmt = $conn->prepare("SELECT id, name FROM rooms WHERE id = ?");
        $room_stmt->bind_param("i", $room_id);
        $room_stmt->execute();
        $room_result = $room_stmt->get_result();
        $room_info = $room_result->fetch_assoc();
        $room_stmt->close();

        if (!$room_info) {
            http_response_code(404);
            echo json_encode([
                'status' => 'error',
                'message' => 'Room not found'
            ]);
            $conn->close();
            return;
        }

        // Get transactions with details
        $query = "
            SELECT 
                gt.*,
                s.username as sender_username,

                r.username as receiver_username,
           
                g.gift_name,
                g.gift_image,
                rm.name as room_name
            FROM gift_transactions gt
            LEFT JOIN users s ON gt.sender_id = s.id
            LEFT JOIN users r ON gt.receiver_id = r.id
            LEFT JOIN gifts g ON gt.gift_id = g.id
            LEFT JOIN rooms rm ON gt.room_id = rm.id
            $where_clause
            ORDER BY $sort_by $sort_order
            LIMIT ? OFFSET ?
        ";

        $stmt = $conn->prepare($query);

        // Bind parameters
        $all_params = $params;
        $all_param_types = $param_types . 'ii';
        $all_params[] = $limit;
        $all_params[] = $offset;

        $stmt->bind_param($all_param_types, ...$all_params);
        $stmt->execute();
        $result = $stmt->get_result();

        $transactions = [];
        while ($row = $result->fetch_assoc()) {
            // Format the transaction data
            $transaction = [
                'id' => (int) $row['id'],
                'transaction_id' => (int) $row['id'],
                'sender_id' => (int) $row['sender_id'],
                'sender_username' => $row['sender_username'] ?? 'Unknown',
                'receiver_id' => (int) $row['receiver_id'],
                'receiver_username' => $row['receiver_username'] ?? 'Unknown',
                'gift_id' => (int) $row['gift_id'],
                'gift_name' => $row['gift_name'] ?? 'Unknown Gift',
                'gift_image' => $row['gift_image'] ?? '',
                'gift_price' => (float) $row['gift_price'],
                'coin_type' => $row['coin_type'],
                'room_id' => (int) $row['room_id'],
                'room_name' => $row['room_name'] ?? 'Unknown Room',
                'seat_number' => $row['seat_number'] ? (int) $row['seat_number'] : null,
                'created_at' => $row['created_at']
            ];


            // Add message format
            $transaction['message'] = "🎁 " . $transaction['sender_username'] .
                " sent a " . $transaction['gift_name'] .
                " gift to " . $transaction['receiver_username'] .
                "!";

            $transactions[] = $transaction;
        }

        $stmt->close();

        // Calculate pagination info
        $total_pages = ceil($total_transactions / $limit);

        // Get room statistics
        $room_stats_query = "
            SELECT 
                COUNT(*) as total_transactions,
                SUM(gift_price) as total_value,
                coin_type,
                COUNT(DISTINCT sender_id) as unique_senders,
                COUNT(DISTINCT receiver_id) as unique_receivers,
                COUNT(DISTINCT gift_id) as unique_gifts
            FROM gift_transactions
            WHERE room_id = ?
            GROUP BY coin_type
        ";

        $room_stats_stmt = $conn->prepare($room_stats_query);
        $room_stats_stmt->bind_param("i", $room_id);
        $room_stats_stmt->execute();
        $room_stats_result = $room_stats_stmt->get_result();

        $room_stats = [
            'total_transactions' => $total_transactions,
            'by_coin_type' => [],
            'unique_senders' => 0,
            'unique_receivers' => 0,
            'unique_gifts' => 0,
            'total_value' => 0
        ];

        while ($stat_row = $room_stats_result->fetch_assoc()) {
            $room_stats['by_coin_type'][] = [
                'coin_type' => $stat_row['coin_type'],
                'count' => (int) $stat_row['total_transactions'],
                'total_value' => (float) $stat_row['total_value']
            ];

            $room_stats['unique_senders'] += (int) $stat_row['unique_senders'];
            $room_stats['unique_receivers'] += (int) $stat_row['unique_receivers'];
            $room_stats['unique_gifts'] += (int) $stat_row['unique_gifts'];
            $room_stats['total_value'] += (float) $stat_row['total_value'];
        }
        $room_stats_stmt->close();

        // Get ALL senders in this room (not just top 10)
        $all_senders_stmt = $conn->prepare("
            SELECT 
                gt.sender_id,
                u.username,

                COUNT(gt.id) as total_gifts_sent,
                SUM(gt.gift_price) as total_value_sent,
                COUNT(DISTINCT gt.receiver_id) as unique_receivers_sent_to,
                MIN(gt.created_at) as first_gift_time,
                MAX(gt.created_at) as last_gift_time
            FROM gift_transactions gt
            LEFT JOIN users u ON gt.sender_id = u.id
            WHERE gt.room_id = ?
            GROUP BY gt.sender_id
            ORDER BY total_value_sent DESC
        ");
        $all_senders_stmt->bind_param("i", $room_id);
        $all_senders_stmt->execute();
        $all_senders_result = $all_senders_stmt->get_result();

        $all_senders = [];
        while ($sender_row = $all_senders_result->fetch_assoc()) {
            $all_senders[] = [
                'sender_id' => (int) $sender_row['sender_id'],
                'username' => $sender_row['username'] ?? 'Unknown',
                'profile_pic' => $sender_row['profile_pic'] ?
                    (strpos($sender_row['profile_pic'], 'http') === 0 ? $sender_row['profile_pic'] : 'https://swanstarvoice.online/' . $sender_row['profile_pic']) : '',
                'total_gifts_sent' => (int) $sender_row['total_gifts_sent'],
                'total_value_sent' => (float) $sender_row['total_value_sent'],
                'unique_receivers_sent_to' => (int) $sender_row['unique_receivers_sent_to'],
                'first_gift_time' => $sender_row['first_gift_time'] ? date('Y-m-d H:i:s', strtotime($sender_row['first_gift_time'])) : null,
                'last_gift_time' => $sender_row['last_gift_time'] ? date('Y-m-d H:i:s', strtotime($sender_row['last_gift_time'])) : null,
                'api_endpoint' => "?room_id=" . $room_id . "&sender_id=" . (int) $sender_row['sender_id']
            ];
        }
        $all_senders_stmt->close();

        // Get ALL receivers in this room (not just top 10)
        $all_receivers_stmt = $conn->prepare("
            SELECT 
                gt.receiver_id,
                u.username,
             
                COUNT(gt.id) as total_gifts_received,
                SUM(gt.gift_price) as total_value_received,
                COUNT(DISTINCT gt.sender_id) as unique_senders_received_from,
                MIN(gt.created_at) as first_gift_time,
                MAX(gt.created_at) as last_gift_time
            FROM gift_transactions gt
            LEFT JOIN users u ON gt.receiver_id = u.id
            WHERE gt.room_id = ?
            GROUP BY gt.receiver_id
            ORDER BY total_value_received DESC
        ");
        $all_receivers_stmt->bind_param("i", $room_id);
        $all_receivers_stmt->execute();
        $all_receivers_result = $all_receivers_stmt->get_result();

        $all_receivers = [];
        while ($receiver_row = $all_receivers_result->fetch_assoc()) {
            $all_receivers[] = [
                'receiver_id' => (int) $receiver_row['receiver_id'],
                'username' => $receiver_row['username'] ?? 'Unknown',
                'profile_pic' => $receiver_row['profile_pic'] ?
                    (strpos($receiver_row['profile_pic'], 'http') === 0 ? $receiver_row['profile_pic'] : 'https://swanstarvoice.online/' . $receiver_row['profile_pic']) : '',
                'total_gifts_received' => (int) $receiver_row['total_gifts_received'],
                'total_value_received' => (float) $receiver_row['total_value_received'],
                'unique_senders_received_from' => (int) $receiver_row['unique_senders_received_from'],
                'first_gift_time' => $receiver_row['first_gift_time'] ? date('Y-m-d H:i:s', strtotime($receiver_row['first_gift_time'])) : null,
                'last_gift_time' => $receiver_row['last_gift_time'] ? date('Y-m-d H:i:s', strtotime($receiver_row['last_gift_time'])) : null,
                'api_endpoint' => "?room_id=" . $room_id . "&receiver_id=" . (int) $receiver_row['receiver_id']
            ];
        }
        $all_receivers_stmt->close();

        // Get summary of senders and receivers
        $sender_receiver_summary = [
            'total_senders' => count($all_senders),
            'total_receivers' => count($all_receivers),
            'total_users_involved' => count(array_unique(
                array_merge(
                    array_column($all_senders, 'sender_id'),
                    array_column($all_receivers, 'receiver_id')
                )
            ))
        ];

        // Prepare response
        $response = [
            'status' => 'success',
            'message' => 'Room gift transactions retrieved successfully',
            'data' => [
                'room_info' => [
                    'room_id' => (int) $room_info['id'],
                    'room_name' => $room_info['name'],
                    'description' => $room_info['description'] ?? ''
                ],
                'transactions' => $transactions,
                'room_statistics' => $room_stats,
                'all_senders' => [
                    'summary' => [
                        'total_senders' => $sender_receiver_summary['total_senders'],
                        'total_gifts_sent' => array_sum(array_column($all_senders, 'total_gifts_sent')),
                        'total_value_sent' => array_sum(array_column($all_senders, 'total_value_sent'))
                    ],
                    'list' => $all_senders
                ],
                'all_receivers' => [
                    'summary' => [
                        'total_receivers' => $sender_receiver_summary['total_receivers'],
                        'total_gifts_received' => array_sum(array_column($all_receivers, 'total_gifts_received')),
                        'total_value_received' => array_sum(array_column($all_receivers, 'total_value_received'))
                    ],
                    'list' => $all_receivers
                ],
                'user_summary' => $sender_receiver_summary,
                'pagination' => [
                    'current_page' => $page,
                    'total_pages' => $total_pages,
                    'total_transactions' => (int) $total_transactions,
                    'transactions_per_page' => $limit,
                    'has_next_page' => $page < $total_pages,
                    'has_previous_page' => $page > 1
                ],
                'filters_applied' => [
                    'room_id' => $room_id,
                    'sender_id' => $sender_id,
                    'receiver_id' => $receiver_id,
                    'gift_id' => $gift_id,
                    'coin_type' => $coin_type,
                    'start_date' => $start_date,
                    'end_date' => $end_date,
                    'sort_by' => $sort_by,
                    'sort_order' => $sort_order
                ],
                'metadata' => [
                    'timestamp' => date('Y-m-d H:i:s'),
                    'server_timezone' => date_default_timezone_get(),
                    'api_version' => '1.0',
                    'total_returned' => count($transactions),
                    'note' => 'This endpoint now shows ALL senders and receivers in the room, not just top 10'
                ]
            ]
        ];

        echo json_encode($response, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode([
            'status' => 'error',
            'message' => 'Failed to fetch room transactions',
            'error' => $e->getMessage()
        ]);
    }

    $conn->close();
}

/**
 * Get summary of all rooms
 */
function getAllRoomsSummary($conn)
{
    try {
        // Get page parameters
        $page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
        $limit = isset($_GET['limit']) ? min(max(1, intval($_GET['limit'])), 50) : 20;
        $offset = ($page - 1) * $limit;

        // Get total rooms count
        $count_query = "SELECT COUNT(*) as total FROM rooms";
        $count_result = $conn->query($count_query);
        $total_row = $count_result->fetch_assoc();
        $total_rooms = $total_row['total'];
        $count_result->free();

        // Get rooms with transaction summaries
        $query = "
            SELECT 
                r.id as room_id,
                r.name as room_name,
                r.created_at as room_created_at,
                COUNT(gt.id) as total_transactions,
                SUM(gt.gift_price) as total_gift_value,
                COUNT(DISTINCT gt.sender_id) as unique_senders,
                COUNT(DISTINCT gt.receiver_id) as unique_receivers,
                MAX(gt.created_at) as last_gift_time
            FROM rooms r
            LEFT JOIN gift_transactions gt ON r.id = gt.room_id
            GROUP BY r.id
            ORDER BY total_gift_value DESC
            LIMIT ? OFFSET ?
        ";

        $stmt = $conn->prepare($query);
        $stmt->bind_param("ii", $limit, $offset);
        $stmt->execute();
        $result = $stmt->get_result();

        $rooms = [];
        while ($row = $result->fetch_assoc()) {
            $room = [
                'room_id' => (int) $row['room_id'],
                'room_name' => $row['room_name'],
                'room_created_at' => $row['room_created_at'],
                'statistics' => [
                    'total_transactions' => (int) $row['total_transactions'],
                    'total_gift_value' => (float) $row['total_gift_value'],
                    'unique_senders' => (int) $row['unique_senders'],
                    'unique_receivers' => (int) $row['unique_receivers'],
                    'last_gift_time' => $row['last_gift_time'] ? date('Y-m-d H:i:s', strtotime($row['last_gift_time'])) : null
                ],
                'api_endpoint' => "?room_id=" . (int) $row['room_id']
            ];

            $rooms[] = $room;
        }

        $stmt->close();

        // Calculate pagination info
        $total_pages = ceil($total_rooms / $limit);

        // Get overall statistics
        $overall_query = "
            SELECT 
                COUNT(DISTINCT r.id) as total_rooms,
                COUNT(gt.id) as total_transactions,
                SUM(gt.gift_price) as total_gift_value,
                COUNT(DISTINCT gt.sender_id) as total_unique_senders,
                COUNT(DISTINCT gt.receiver_id) as total_unique_receivers,
                COUNT(DISTINCT gt.gift_id) as total_unique_gifts
            FROM rooms r
            LEFT JOIN gift_transactions gt ON r.id = gt.room_id
        ";

        $overall_result = $conn->query($overall_query);
        $overall_row = $overall_result->fetch_assoc();

        $overall_stats = [
            'total_rooms' => (int) $overall_row['total_rooms'],
            'total_transactions' => (int) $overall_row['total_transactions'],
            'total_gift_value' => (float) $overall_row['total_gift_value'],
            'total_unique_senders' => (int) $overall_row['total_unique_senders'],
            'total_unique_receivers' => (int) $overall_row['total_unique_receivers'],
            'total_unique_gifts' => (int) $overall_row['total_unique_gifts']
        ];

        // Get top rooms by gift value
        $top_rooms_query = "
            SELECT 
                r.id as room_id,
                r.name as room_name,
                SUM(gt.gift_price) as total_value
            FROM rooms r
            LEFT JOIN gift_transactions gt ON r.id = gt.room_id
            GROUP BY r.id
            ORDER BY total_value DESC
            LIMIT 5
        ";

        $top_rooms_result = $conn->query($top_rooms_query);
        $top_rooms = [];
        while ($top_room_row = $top_rooms_result->fetch_assoc()) {
            $top_rooms[] = [
                'room_id' => (int) $top_room_row['room_id'],
                'room_name' => $top_room_row['room_name'],
                'total_gift_value' => (float) $top_room_row['total_value']
            ];
        }

        // Prepare response
        $response = [
            'status' => 'success',
            'message' => 'Rooms summary retrieved successfully',
            'data' => [
                'overall_statistics' => $overall_stats,
                'rooms' => $rooms,
                'top_rooms_by_value' => $top_rooms,
                'pagination' => [
                    'current_page' => $page,
                    'total_pages' => $total_pages,
                    'total_rooms' => (int) $total_rooms,
                    'rooms_per_page' => $limit,
                    'has_next_page' => $page < $total_pages,
                    'has_previous_page' => $page > 1
                ],
                'metadata' => [
                    'timestamp' => date('Y-m-d H:i:s'),
                    'server_timezone' => date_default_timezone_get(),
                    'api_version' => '1.0',
                    'total_returned' => count($rooms),
                    'endpoint_description' => 'Pass room_id parameter to get detailed transactions for a specific room'
                ]
            ]
        ];

        echo json_encode($response, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode([
            'status' => 'error',
            'message' => 'Failed to fetch rooms summary',
            'error' => $e->getMessage()
        ]);
    }

    $conn->close();
}







