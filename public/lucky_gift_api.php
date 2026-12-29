<?php
/**
 * LUCKY GIFT API
 * Lucky Gift System - Probability-based gift winning system
 * Endpoint: lucky_gift_api.php
 * Method: POST
 * Parameters: sender_id, receiver_id, gift_price, [mode]
 * 
 * Features:
 * - Boost Mode vs Normal Mode (same 60% win / 40% loss per user)
 * - Random multiplier selection based on probability table
 * - Coins deduction and winnings calculation
 * - Daily big win limit and per-user limit
 * - Complete database logging
 */

// Set exception handler for uncaught exceptions
set_exception_handler(function($exception) {
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode([
        "status" => "error",
        "message" => "An unexpected error occurred",
        "error_details" => $exception->getMessage(),
        "error_type" => get_class($exception)
    ]);
    exit;
});

// Set error handler for fatal errors only
set_error_handler(function($errno, $errstr, $errfile, $errline) {
    // Only handle fatal errors, let try-catch handle exceptions
    if (!(error_reporting() & $errno)) {
        return false;
    }
    
    // Convert errors to exceptions for try-catch to handle
    if ($errno === E_ERROR || $errno === E_PARSE || $errno === E_CORE_ERROR || $errno === E_COMPILE_ERROR) {
        http_response_code(500);
        header('Content-Type: application/json');
        echo json_encode([
            "status" => "error",
            "message" => "Fatal error occurred",
            "error_code" => $errno,
            "error_details" => $errstr
        ]);
        exit;
    }
    
    return false; // Let other errors be handled normally
}, E_ALL & ~E_NOTICE & ~E_WARNING);

include 'config.php';
require_once __DIR__ . '/diamond_return_helper.php';
require_once __DIR__ . '/user_wallet_helper.php';
require_once __DIR__ . '/lucky_gift_helpers.php';
require_once __DIR__ . '/websocket_push_helper.php';
require_once __DIR__ . '/wallet_auth_helper.php';
header('Content-Type: application/json');

// Logging setup
$logFile = __DIR__ . '/logs/lucky_gift_api.log';

function api_log($title, $data = null) {
    global $logFile;
    $entry  = "\n=============================\n";
    $entry .= date('Y-m-d H:i:s') . " | $title\n";
    if ($data !== null) {
        $entry .= print_r($data, true);
    }
    file_put_contents($logFile, $entry, FILE_APPEND);
}

/**
 * Check if WebSocket server is running on port 8085
 * Returns true if server is accessible, false otherwise
 */
function checkWebSocketServer($host = 'localhost', $port = 8085) {
    $socket = @socket_create(AF_INET, SOCK_STREAM, SOL_TCP);
    if ($socket === false) {
        return false;
    }
    
    socket_set_option($socket, SOL_SOCKET, SO_RCVTIMEO, array('sec' => 1, 'usec' => 0));
    socket_set_option($socket, SOL_SOCKET, SO_SNDTIMEO, array('sec' => 1, 'usec' => 0));
    
    $connected = @socket_connect($socket, $host, $port);
    socket_close($socket);
    
    return $connected !== false;
}

/**
 * Broadcast lucky gift event via WebSocket
 * Connects directly to WebSocket server on port 8085 and sends event
 * Similar to how get_all_gifts_websocket.php broadcasts events
 */
function broadcastLuckyGiftEvent($conn, $eventData) {
    $websocketHost = 'localhost';
    $websocketPort = 8085;
    
    api_log("WEBSOCKET: Attempting to broadcast event", [
        'host' => $websocketHost,
        'port' => $websocketPort,
        'event_type' => $eventData['event'] ?? 'unknown'
    ]);
    
    // Check if WebSocket server is running
    $serverRunning = checkWebSocketServer($websocketHost, $websocketPort);
    api_log("WEBSOCKET: Server status check", [
        'server_running' => $serverRunning ? 'YES' : 'NO',
        'host' => $websocketHost,
        'port' => $websocketPort
    ]);
    
    if (!$serverRunning) {
        api_log("WEBSOCKET: Server not accessible - skipping broadcast");
        return false;
    }
    
    try {
        // Create TCP socket connection
        $socket = @socket_create(AF_INET, SOCK_STREAM, SOL_TCP);
        if ($socket === false) {
            $error = socket_strerror(socket_last_error());
            throw new Exception("Socket creation failed: " . $error);
        }
        
        api_log("WEBSOCKET: Socket created successfully");
        
        // Set socket options
        socket_set_option($socket, SOL_SOCKET, SO_RCVTIMEO, array('sec' => 2, 'usec' => 0));
        socket_set_option($socket, SOL_SOCKET, SO_SNDTIMEO, array('sec' => 2, 'usec' => 0));
        
        // Connect to WebSocket server
        $connected = @socket_connect($socket, $websocketHost, $websocketPort);
        if ($connected === false) {
            $error = socket_strerror(socket_last_error($socket));
            socket_close($socket);
            throw new Exception("Failed to connect to WebSocket server on port {$websocketPort}: " . $error);
        }
        
        api_log("WEBSOCKET: Connected to server on port {$websocketPort}");
        
        // Extract user_id from event data for connection
        $userId = $eventData['data']['sender_id'] ?? null;
        if (!$userId && isset($eventData['data']['receiver_id'])) {
            $userId = $eventData['data']['receiver_id'];
        }
        
        // Build query string with user_id
        $queryParams = [];
        if ($userId) {
            $queryParams['user_id'] = $userId;
        }
        $queryString = !empty($queryParams) ? '?' . http_build_query($queryParams) : '';
        
        api_log("WEBSOCKET: Connection parameters", [
            'user_id' => $userId,
            'query_string' => $queryString
        ]);
        
        // Perform WebSocket handshake with user_id in query string
        $key = base64_encode(random_bytes(16));
        $handshake = "GET /{$queryString} HTTP/1.1\r\n" .
                     "Host: {$websocketHost}:{$websocketPort}\r\n" .
                     "Upgrade: websocket\r\n" .
                     "Connection: Upgrade\r\n" .
                     "Sec-WebSocket-Key: {$key}\r\n" .
                     "Sec-WebSocket-Version: 13\r\n" .
                     "\r\n";
        
        $bytesWritten = @socket_write($socket, $handshake);
        if ($bytesWritten === false) {
            socket_close($socket);
            throw new Exception("Failed to send WebSocket handshake");
        }
        
        api_log("WEBSOCKET: Handshake sent ({$bytesWritten} bytes)");
        
        // Read handshake response
        $response = @socket_read($socket, 1024);
        if ($response === false) {
            socket_close($socket);
            throw new Exception("Failed to read WebSocket handshake response");
        }
        
        if (strpos($response, '101 Switching Protocols') === false) {
            socket_close($socket);
            api_log("WEBSOCKET: Handshake failed - Response", $response);
            throw new Exception("WebSocket handshake failed - Invalid response");
        }
        
        api_log("WEBSOCKET: Handshake successful - Connection upgraded");
        
        // Prepare message to send
        $message = json_encode($eventData);
        $messageLength = strlen($message);
        
        api_log("WEBSOCKET: Preparing to send message", [
            'message_length' => $messageLength,
            'event_data' => $eventData
        ]);
        
        // Generate masking key (required for client-to-server frames)
        $maskingKey = random_bytes(4);
        
        // Create WebSocket frame
        $frame = chr(0x81); // FIN + text frame opcode
        
        // Encode message length with mask bit set
        if ($messageLength < 126) {
            $frame .= chr(0x80 | $messageLength); // Set mask bit (0x80)
        } elseif ($messageLength < 65536) {
            $frame .= chr(0x80 | 126) . pack('n', $messageLength); // Set mask bit
        } else {
            $frame .= chr(0x80 | 127) . pack('N', 0) . pack('N', $messageLength); // Set mask bit
        }
        
        // Add masking key
        $frame .= $maskingKey;
        
        // Mask and add message payload
        $maskedMessage = '';
        for ($i = 0; $i < $messageLength; $i++) {
            $maskedMessage .= $message[$i] ^ $maskingKey[$i % 4];
        }
        $frame .= $maskedMessage;
        
        // Send frame
        $bytesSent = @socket_write($socket, $frame);
        if ($bytesSent === false) {
            socket_close($socket);
            throw new Exception("Failed to send WebSocket frame");
        }
        
        api_log("WEBSOCKET: Message sent successfully", [
            'bytes_sent' => $bytesSent,
            'frame_size' => strlen($frame),
            'message' => $message
        ]);
        
        // Close socket
        socket_close($socket);
        
        api_log("WEBSOCKET: Broadcast completed successfully");
        return true;
        
    } catch (Exception $e) {
        $errorMsg = "WebSocket broadcast failed: " . $e->getMessage();
        api_log("WEBSOCKET ERROR", [
            'error' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine()
        ]);
        // Log error but don't break the main flow
        error_log($errorMsg);
        return false;
    }
}

// Check database connection
if (!isset($conn) || $conn->connect_error) {
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => "Database connection failed",
        "error_details" => isset($conn) ? $conn->connect_error : "Connection object not initialized"
    ]);
    exit;
}

// Kill switch: Lucky Gift spins only (normal gifts / lucky bag unaffected)
if (!lucky_gift_is_enabled($conn)) {
    echo json_encode([
        "status" => "error",
        "code" => "lucky_gift_disabled",
        "message" => lucky_gift_disabled_message($conn),
    ]);
    exit;
}

// Enable mysqli exceptions
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

ensure_lucky_gift_spins_table($conn);
ensure_lucky_gift_share_ledger_table($conn);

$rawInput = @file_get_contents('php://input');
$jsonInput = [];
if (is_string($rawInput) && $rawInput !== '') {
    $decoded = json_decode($rawInput, true);
    if (is_array($decoded)) {
        $jsonInput = $decoded;
    }
}
$reqAll = array_merge($_GET, $_POST, $jsonInput);

// Input validation
$sender_id = isset($reqAll['sender_id']) ? intval($reqAll['sender_id']) : 0;
$receiver_id = isset($reqAll['receiver_id']) ? intval($reqAll['receiver_id']) : 0;
$gift_price = isset($reqAll['gift_price']) ? floatval($reqAll['gift_price']) : 0;
$quantity = isset($reqAll['quantity']) ? max(1, intval($reqAll['quantity'])) : 1;
$mode = isset($reqAll['mode']) ? trim((string) $reqAll['mode']) : 'normal';
$room_id = isset($reqAll['room_id']) ? trim((string) $reqAll['room_id']) : '';
$gift_id = isset($reqAll['gift_id']) ? intval($reqAll['gift_id']) : 0;

$req_seat_number = isset($reqAll['seat_number']) ? intval($reqAll['seat_number']) : 0;
$req_receiver_seat_numbers = [];
if (isset($reqAll['receiver_seat_numbers'])) {
    $rawSeats = $reqAll['receiver_seat_numbers'];
    if (is_string($rawSeats)) {
        $tmp = json_decode($rawSeats, true);
        $rawSeats = is_array($tmp) ? $tmp : preg_split('/\s*,\s*/', $rawSeats);
    }
    if (is_array($rawSeats)) {
        foreach ($rawSeats as $s) {
            $s = (int) $s;
            if ($s >= 1 && $s <= 20) {
                $req_receiver_seat_numbers[] = $s;
            }
        }
    }
}
if ($req_seat_number >= 1 && $req_seat_number <= 20) {
    $req_receiver_seat_numbers[] = $req_seat_number;
}
$req_receiver_seat_numbers = array_values(array_unique($req_receiver_seat_numbers));

$req_receiver_ids = [];
if (isset($reqAll['receiver_ids'])) {
    $rawIds = $reqAll['receiver_ids'];
    if (is_string($rawIds)) {
        $tmp = json_decode($rawIds, true);
        $rawIds = is_array($tmp) ? $tmp : preg_split('/\s*,\s*/', $rawIds);
    }
    if (is_array($rawIds)) {
        foreach ($rawIds as $rid) {
            $rid = (int) $rid;
            if ($rid > 0) {
                $req_receiver_ids[] = $rid;
            }
        }
    }
}
if ($receiver_id > 0) {
    $req_receiver_ids[] = $receiver_id;
}
$req_receiver_ids = array_values(array_unique($req_receiver_ids));
if ($receiver_id <= 0 && !empty($req_receiver_ids)) {
    $receiver_id = (int) $req_receiver_ids[0];
}

// Validate required fields
if ($sender_id <= 0) {
    echo json_encode([
        "status" => "error",
        "message" => "Valid sender_id is required (user who spins)"
    ]);
    exit;
}

if ($receiver_id <= 0) {
    echo json_encode([
        "status" => "error",
        "message" => "Valid receiver_id is required (user who receives gold coins)"
    ]);
    exit;
}

if ($gift_price <= 0) {
    echo json_encode([
        "status" => "error",
        "message" => "Valid gift_price (greater than 0) is required"
    ]);
    exit;
}
if ($quantity <= 0) {
    echo json_encode([
        "status" => "error",
        "message" => "Valid quantity (greater than 0) is required"
    ]);
    exit;
}

// Validate mode
if (!in_array(strtolower($mode), ['boost', 'normal'])) {
    echo json_encode([
        "status" => "error",
        "message" => "Invalid mode. Use 'boost' or 'normal'"
    ]);
    exit;
}

$mode = strtolower($mode);

// Chances are percents and sum to 100. A client boost flag does not raise the table.
// New accounts (created within 7 days) win on about 5.8% of sends and get about 0.40 of the stake back.
// Older accounts win on about 2.5% of sends and get about 0.17 back.
function getProbabilityTable($mode, $isNewSender = false) {
    unset($mode);
    if ($isNewSender) {
        return [
            ['multiplier' => 0, 'chance' => 94.20],
            ['multiplier' => 5, 'chance' => 4.80],
            ['multiplier' => 10, 'chance' => 0.80],
            ['multiplier' => 20, 'chance' => 0.16],
            ['multiplier' => 50, 'chance' => 0.03],
            ['multiplier' => 100, 'chance' => 0.008],
            ['multiplier' => 500, 'chance' => 0.0012],
            ['multiplier' => 1000, 'chance' => 0.0005],
            ['multiplier' => 5000, 'chance' => 0.0003],
        ];
    }
    return [
        ['multiplier' => 0, 'chance' => 97.55],
        ['multiplier' => 5, 'chance' => 2.00],
        ['multiplier' => 10, 'chance' => 0.35],
        ['multiplier' => 20, 'chance' => 0.08],
        ['multiplier' => 50, 'chance' => 0.015],
        ['multiplier' => 100, 'chance' => 0.004],
        ['multiplier' => 500, 'chance' => 0.0008],
        ['multiplier' => 1000, 'chance' => 0.00015],
        ['multiplier' => 5000, 'chance' => 0.00005],
    ];
}

function luckyGiftSenderIsNew($createdAt): bool
{
    if ($createdAt === null) {
        return false;
    }
    $raw = trim((string) $createdAt);
    if ($raw === '' || $raw === '0000-00-00 00:00:00') {
        return false;
    }
    $created = strtotime($raw);
    if ($created === false) {
        return false;
    }
    $age = time() - $created;
    return $age >= 0 && $age <= 7 * 86400;
}

function luckyGiftChanceWeight(float $chance): int
{
    return (int) round($chance * 100000000);
}

function selectWinMultiplier(array $probabilityTable): int
{
    $winTable = array_values(array_filter($probabilityTable, static function ($item) {
        return (int) ($item['multiplier'] ?? 0) >= 2;
    }));
    if ($winTable === []) {
        return 20;
    }

    $totalWeight = 0;
    foreach ($winTable as $item) {
        $totalWeight += luckyGiftChanceWeight((float) $item['chance']);
    }
    if ($totalWeight <= 0) {
        return 20;
    }

    $random = random_int(1, $totalWeight);
    $cumulative = 0;
    foreach ($winTable as $item) {
        $cumulative += luckyGiftChanceWeight((float) $item['chance']);
        if ($random <= $cumulative) {
            return (int) $item['multiplier'];
        }
    }

    return 20;
}

function luckyGiftPreviousSpinWon(mysqli $conn, int $senderId): bool
{
    if ($senderId <= 0) {
        return false;
    }
    try {
        $stmt = $conn->prepare('SELECT is_win FROM lucky_gift_sender_history WHERE sender_id = ? ORDER BY id DESC LIMIT 1');
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('i', $senderId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row && (int) $row['is_win'] === 1;
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * Pick multiplier for this spin.
 * Boost and normal use the same age table. A win is always followed by a loss.
 */
function selectMultiplierForSender(mysqli $conn, int $senderId, array $probabilityTable, string $mode): int
{
    unset($mode);
    if (luckyGiftPreviousSpinWon($conn, $senderId)) {
        return 0;
    }

    return selectMultiplier($probabilityTable);
}

// Full-table random pick
function selectMultiplier($probabilityTable) {
    $totalWeight = 0;
    foreach ($probabilityTable as $item) {
        $totalWeight += luckyGiftChanceWeight((float) $item['chance']);
    }
    if ($totalWeight <= 0) {
        return 0;
    }
    $random = random_int(1, $totalWeight);
    $cumulative = 0;
    foreach ($probabilityTable as $item) {
        $cumulative += luckyGiftChanceWeight((float) $item['chance']);
        if ($random <= $cumulative) {
            return (int) $item['multiplier'];
        }
    }
    return 0;
}

// ✅ Configuration - Safety Limits (Can be moved to database for admin control)
define('DAILY_BIG_WIN_LIMIT', 500000000); // room for one posted jackpot backup per day
define('PER_USER_DAILY_LIMIT', 100000000); // largest printed combo cell is 88,500,000
define('BIG_WIN_THRESHOLD', 10000); // Wins above this are considered "big wins"

try {
    $sender_id = gift_resolve_user_id($conn, $sender_id);
    $receiver_id = gift_resolve_user_id($conn, $receiver_id);
    if ($sender_id <= 0 || $receiver_id <= 0) {
        echo json_encode([
            "status" => "error",
            "message" => "Sender or receiver user not found"
        ]);
        exit;
    }

    $priceResolved = lucky_gift_resolve_server_price($conn, $gift_id, $gift_price);
    if (empty($priceResolved['ok'])) {
        echo json_encode([
            "status" => "error",
            "message" => $priceResolved['message'] ?? 'Invalid gift',
            "code" => $priceResolved['code'] ?? 'invalid_gift',
        ]);
        exit;
    }
    $gift_price = (float) ($priceResolved['gift_price'] ?? $gift_price);

    require_once __DIR__ . '/user_exchange_helper.php';
    user_feature_block_exit_if($conn, $sender_id, 'wallet');
    // Gifts-WS forwards with X-Lucky-Gift-Skip-Push from 127.0.0.1 (no user token on curl).
    // App HTTP often omits login token → was 401 and lucky FX never broadcast.
    $remoteAddr = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    $isInternalWsForward = !empty($_SERVER['HTTP_X_LUCKY_GIFT_SKIP_PUSH'])
        && (
            $remoteAddr === '127.0.0.1'
            || $remoteAddr === '::1'
            || $remoteAddr === (string) ($_SERVER['SERVER_ADDR'] ?? '')
        );
    if (!$isInternalWsForward) {
        $token = function_exists('wallet_extract_bearer_token')
            ? wallet_extract_bearer_token($reqAll)
            : '';
        if ($token !== '') {
            wallet_require_user_owner($conn, $sender_id, $reqAll);
        }
    }

    // ✅ Start transaction
    $conn->begin_transaction();
    
    // ✅ Check if sender exists (sender = user who spins)
    $sender_check = $conn->prepare("SELECT id, api_token, created_at FROM users WHERE id = ?");
    $sender_check->bind_param("i", $sender_id);
    $sender_check->execute();
    $sender_result = $sender_check->get_result();
    
    if ($sender_result->num_rows === 0) {
        $conn->rollback();
        echo json_encode([
            "status" => "error",
            "message" => "Sender not found"
        ]);
        exit;
    }
    $sender_row = $sender_result->fetch_assoc();
    $sender_created_at = is_array($sender_row) ? ($sender_row['created_at'] ?? null) : null;
    
    // ✅ Check if receiver exists
    $receiver_check = $conn->prepare("SELECT id FROM users WHERE id = ?");
    $receiver_check->bind_param("i", $receiver_id);
    $receiver_check->execute();
    $receiver_result = $receiver_check->get_result();
    
    if ($receiver_result->num_rows === 0) {
        $conn->rollback();
        echo json_encode([
            "status" => "error",
            "message" => "Receiver not found"
        ]);
        exit;
    }
    
    // ✅ Check if sender has sufficient gold coins
    $coins_stmt = $conn->prepare("
        SELECT gold_coins, diamond_coins FROM user_coins WHERE user_id = ? FOR UPDATE
    ");
    $coins_stmt->bind_param("i", $sender_id);
    $coins_stmt->execute();
    $coins_result = $coins_stmt->get_result();
    
    if ($coins_result->num_rows === 0) {
        // Create coins account if doesn't exist
        $create_coins = $conn->prepare("
            INSERT INTO user_coins (user_id, gold_coins, diamond_coins) 
            VALUES (?, 0.00, 0.00)
        ");
        $create_coins->bind_param("i", $sender_id);
        $create_coins->execute();
        $sender_coins = ['gold_coins' => 0, 'diamond_coins' => 0];
    } else {
        $sender_coins = $coins_result->fetch_assoc();
    }
    
    // Calculate total price for all gifts
    $total_gift_price = $gift_price * $quantity;
    if ($sender_coins['gold_coins'] < $total_gift_price) {
        $conn->rollback();
        echo json_encode([
            "status" => "error",
            "message" => "Insufficient gold coins. Required: {$total_gift_price}, Available: {$sender_coins['gold_coins']}"
        ]);
        exit;
    }
    
    // ✅ Check daily big win limit (system-wide)
    // Check if lucky_gift_spins table exists first
    $table_check = true;
    $table_exists = true;
    
    $today = date('Y-m-d');
    $big_win_threshold = BIG_WIN_THRESHOLD;
    $total_big_wins_today = 0;
    $total_sender_wins_today = 0;
    
    if ($table_exists) {
        try {
            $big_wins_query = "
                SELECT COALESCE(SUM(win_coins), 0) as total_big_wins 
                FROM lucky_gift_spins 
                WHERE spin_date >= CURDATE() AND spin_date < CURDATE() + INTERVAL 1 DAY AND win_coins >= ?
            ";
            $big_wins_stmt = $conn->prepare($big_wins_query);
            if ($big_wins_stmt) {
                $big_wins_stmt->bind_param("d", $big_win_threshold);
                $big_wins_stmt->execute();
                $big_wins_result = $big_wins_stmt->get_result();
                $big_wins_data = $big_wins_result->fetch_assoc();
                $total_big_wins_today = floatval($big_wins_data['total_big_wins'] ?? 0);
            }
        } catch (Exception $e) {
            // Table might not exist or have issues, set to 0
            $total_big_wins_today = 0;
        }
        
        // ✅ Check per-user daily limit (sender's wins)
        try {
            $sender_wins_today_stmt = $conn->prepare("
                SELECT COALESCE(SUM(win_coins), 0) as total_sender_wins 
                FROM lucky_gift_spins 
                WHERE sender_id = ? AND DATE(spin_date) = ?
            ");
            if ($sender_wins_today_stmt) {
                $sender_wins_today_stmt->bind_param("is", $sender_id, $today);
                $sender_wins_today_stmt->execute();
                $sender_wins_result = $sender_wins_today_stmt->get_result();
                $sender_wins_data = $sender_wins_result->fetch_assoc();
                $total_sender_wins_today = floatval($sender_wins_data['total_sender_wins'] ?? 0);
            }
        } catch (Exception $e) {
            // Table might not exist or have issues, set to 0
            $total_sender_wins_today = 0;
        }
    }
    
    // Stake = gift price × quantity. Sender gold back = stake × multiplier. 0 = loss.
    $isNewSender = luckyGiftSenderIsNew($sender_created_at);
    $probabilityTable = getProbabilityTable($mode, $isNewSender);
    $multiplier = selectMultiplierForSender($conn, $sender_id, $probabilityTable, $mode);
    $win_coins = $multiplier > 0 ? ((float) $total_gift_price * (float) $multiplier) : 0.0;
    $is_win = ($multiplier > 0);
    
    $original_win = $win_coins;
    $limit_exceeded = false;
    $limit_message = null;

    // Cap daily payouts so company cannot be drained
    $remaining_user = max(0.0, (float) PER_USER_DAILY_LIMIT - (float) $total_sender_wins_today);
    $remaining_system = max(0.0, (float) DAILY_BIG_WIN_LIMIT - (float) $total_big_wins_today);
    if ($win_coins > 0) {
        $capped = $win_coins;
        if ($capped > $remaining_user) {
            $capped = $remaining_user;
            $limit_exceeded = true;
            $limit_message = 'Per-user daily win limit reached';
        }
        if ($win_coins >= BIG_WIN_THRESHOLD && $capped > $remaining_system) {
            $capped = $remaining_system;
            $limit_exceeded = true;
            $limit_message = 'Daily big-win limit reached';
        }
        if ($capped < $win_coins) {
            $win_coins = max(0.0, (float) $capped);
            // If capped below stake, treat as break-even at most (no free bonus beyond remaining)
            if ($win_coins > 0 && $win_coins < $total_gift_price) {
                // keep partial payout as-is; net will still be negative or smaller profit
            }
            if ($win_coins <= 0) {
                $multiplier = 0;
                $is_win = false;
            }
        }
    }
    
    // ✅ Wallet update ONCE: deduct stake, then add ONLY win_coins (no double credit)
    // net = -stake + win  |  loss: -stake  |  1x: 0  |  2x: +stake
    $net_change = round(((float) $win_coins) - ((float) $total_gift_price), 2);
    $update_coins = $conn->prepare("
        UPDATE user_coins 
        SET gold_coins = gold_coins + ?, updated_at = NOW() 
        WHERE user_id = ?
    ");
    $update_coins->bind_param("di", $net_change, $sender_id);
    
    if (!$update_coins->execute()) {
        throw new Exception("Failed to update sender balance: " . $update_coins->error);
    }
    if ($update_coins->affected_rows < 1) {
        throw new Exception("Failed to update sender balance: user_coins row missing");
    }
    // Mirror onto users.gold_coins so concurrent simple gifts / balance polls
    // cannot restore a pre-lucky balance after combo drains user_coins.
    user_wallet_sync_users_gold_from_coins($conn, (int) $sender_id);
    
    // ✅ Per-hit 10/90 ledger split: each unit = one hit.
    // hitValue = unit gift_price (integer). Receiver: floor(10%), Company: remainder (90%+).
    // Do NOT credit full gift_price to receiver; do NOT split once on gift_price*quantity.
    $hitValue = (int) round((float) $gift_price);
    if ($hitValue < 1) {
        throw new Exception('Invalid hit value for lucky gift split');
    }

    $receiver_gold_coins = 0.0;
    $gold_return_bonus = 0.0;
    $gold_return_rate_label = '0%';
    $total_receiver_share = 0;
    $total_company_share = 0;
    $hit_splits = [];

    $receiver_coins_check = $conn->prepare('SELECT user_id FROM user_coins WHERE user_id = ? LIMIT 1');
    $receiver_coins_check->bind_param('i', $receiver_id);
    $receiver_coins_check->execute();
    if ($receiver_coins_check->get_result()->num_rows === 0) {
        $create_receiver = $conn->prepare('INSERT INTO user_coins (user_id, gold_coins, diamond_coins) VALUES (?, 0.00, 0.00)');
        $create_receiver->bind_param('i', $receiver_id);
        $create_receiver->execute();
        $create_receiver->close();
    }
    $receiver_coins_check->close();

    // ensure_lucky_gift_share_ledger_table($conn);

    for ($hitIndex = 1; $hitIndex <= $quantity; $hitIndex++) {
        $receiverShare = intdiv($hitValue * 10, 100);
        $companyShare = $hitValue - $receiverShare;
        $total_receiver_share += $receiverShare;
        $total_company_share += $companyShare;
        $hit_splits[] = [
            'hit_index' => $hitIndex,
            'hit_value' => $hitValue,
            'receiver_share' => $receiverShare,
            'company_share' => $companyShare,
        ];

        $creditAmount = (float) $receiverShare;
        if ($creditAmount > 0 && !user_wallet_credit_diamonds($conn, (int) $receiver_id, $creditAmount)) {
            throw new Exception('Failed to credit receiver diamonds');
        }
    }

    // Keep response field name used by Flutter
    $receiver_diamonds = (float) $total_receiver_share;

    // ✅ Log spin to database (must commit in same transaction)
    $log_sender_id = $sender_id;
    $log_receiver_id = $receiver_id;
    $log_gift_price = $total_gift_price;
    $log_multiplier = $multiplier;
    $log_win_coins = $win_coins;
    $log_mode = $mode;
    $limit_capped = $limit_exceeded ? 1 : 0;
    
    $log_spin = $conn->prepare("
        INSERT INTO lucky_gift_spins 
        (sender_id, receiver_id, gift_price, multiplier, win_coins, mode, limit_capped, spin_date) 
        VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
    ");
    if (!$log_spin) {
        throw new Exception("Failed to prepare lucky gift spin insert: " . $conn->error);
    }
    $log_spin->bind_param("iidddsi", $log_sender_id, $log_receiver_id, $log_gift_price, $log_multiplier, $log_win_coins, $log_mode, $limit_capped);
    if (!$log_spin->execute()) {
        throw new Exception("Failed to record lucky gift spin: " . $log_spin->error);
    }
    $spin_id = (int)$log_spin->insert_id;
    $log_spin->close();
    if ($spin_id <= 0) {
        throw new Exception("Failed to retrieve spin_id after inserting lucky gift spin");
    }

    // Persist every hit's receiver + company share in the same DB transaction
    $roomIdForLedger = is_numeric($room_id) ? (int) $room_id : 0;
    $spinIdForLedger = (int) ($spin_id ?: 0);
    $ins_share = $conn->prepare("
        INSERT INTO lucky_gift_share_ledger
            (spin_id, sender_id, receiver_id, hit_index, hit_value, receiver_share, company_share, room_id, gift_id, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
    ");
    if (!$ins_share) {
        throw new Exception('Failed to prepare lucky gift share ledger insert');
    }
    foreach ($hit_splits as $hitRow) {
        $hi = (int) $hitRow['hit_index'];
        $hv = (int) $hitRow['hit_value'];
        $rs = (int) $hitRow['receiver_share'];
        $cs = (int) $hitRow['company_share'];
        $ins_share->bind_param(
            'iiiiiiiii',
            $spinIdForLedger,
            $sender_id,
            $receiver_id,
            $hi,
            $hv,
            $rs,
            $cs,
            $roomIdForLedger,
            $gift_id
        );
        if (!$ins_share->execute()) {
            throw new Exception('Failed to record lucky gift share: ' . $ins_share->error);
        }
    }
    $ins_share->close();

    // Update room seat receiving counter per hit (authoritative sending_value for Flutter)
    require_once __DIR__ . '/gift_broadcast_helper.php';
    $seat_number = null;
    $sending_value_final = 0;
    if ($roomIdForLedger > 0) {
        foreach ($hit_splits as $idx => $hitRow) {
            $creditThisHit = (float) ((int) $hitRow['receiver_share']);
            [$sendingNow, $seatMaybe] = gift_broadcast_update_seat_receiving(
                $conn,
                $roomIdForLedger,
                (int) $receiver_id,
                $creditThisHit
            );
            if ($seatMaybe !== null) {
                $seat_number = $seatMaybe;
            }
            $sending_value_final = $sendingNow;
            $hit_splits[$idx]['sending_value'] = $sendingNow;
            $hit_splits[$idx]['win_coins'] = (int) $hitRow['receiver_share'];
        }
        if (is_file(__DIR__ . '/api_cache_helper.php')) {
            require_once __DIR__ . '/api_cache_helper.php';
            if (function_exists('api_cache_room_seat_bust')) {
                api_cache_room_seat_bust($roomIdForLedger);
            }
        }
    } else {
        $running = 0;
        foreach ($hit_splits as $idx => $hitRow) {
            $running += (int) $hitRow['receiver_share'];
            $hit_splits[$idx]['sending_value'] = $running;
            $hit_splits[$idx]['win_coins'] = (int) $hitRow['receiver_share'];
            $sending_value_final = $running;
        }
    }
    
    // ✅ Log coin transactions for audit trail (always logged)
    if (true) {
        $transaction_sender_id = $sender_id;
        $transaction_receiver_id = $receiver_id;
        $gold_coins_zero = 0.0;
        $transaction_type = 'lucky_gift_split';
        $description = "Lucky Gift 10/90: gift_price={$hitValue} x{$quantity}; receiver_share={$total_receiver_share}; company_share={$total_company_share}; multiplier={$multiplier}x; win_coins={$win_coins}";

        try {
            $transaction_stmt = $conn->prepare("
                INSERT INTO coin_transactions 
                (sender_id, receiver_id, gold_coins_sent, diamond_coins_received, transaction_type, description) 
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $transaction_stmt->bind_param('iiddss', $transaction_sender_id, $transaction_receiver_id, $gold_coins_zero, $receiver_diamonds, $transaction_type, $description);
            $transaction_stmt->execute();
        } catch (Exception $e) {
            error_log('Failed to log lucky gift win transaction: ' . $e->getMessage());
        }
    }
    
    // ✅ Get updated balance (sender's balance)
    $updated_balance_stmt = $conn->prepare("
        SELECT gold_coins, diamond_coins FROM user_coins WHERE user_id = ?
    ");
    $updated_balance_stmt->bind_param("i", $sender_id);
    $updated_balance_stmt->execute();
    $sender_balance = $updated_balance_stmt->get_result()->fetch_assoc();
    
    // ✅ Get receiver's balance
    $receiver_balance_stmt = $conn->prepare("
        SELECT gold_coins, diamond_coins FROM user_coins WHERE user_id = ?
    ");
    $receiver_balance_stmt->bind_param("i", $receiver_id);
    $receiver_balance_stmt->execute();
    $receiver_balance_result = $receiver_balance_stmt->get_result();
    $receiver_balance = $receiver_balance_result->num_rows > 0 ? $receiver_balance_result->fetch_assoc() : ['gold_coins' => 0, 'diamond_coins' => 0];
    
    // ✅ Commit transaction
    $conn->commit();

    // Remember this result so the next normal spin loses after a win.
    // CREATE TABLE commits implicitly, so this stays outside the spin transaction.
    try {
        if (function_exists('ensure_lucky_gift_dynamic_tables')) {
            ensure_lucky_gift_dynamic_tables($conn);
        }
        if (function_exists('lucky_gift_record_sender_history')) {
            lucky_gift_record_sender_history(
                $conn,
                (int) $sender_id,
                $is_win ? 1 : 0,
                (float) $win_coins,
                (int) $multiplier
            );
        }
    } catch (Throwable $e) {
        error_log('lucky gift history: ' . $e->getMessage());
    }

    $gift_meta = [];
    $giftIdOut = $gift_id > 0 ? $gift_id : 0;
    $giftName = 'Lucky Gift';
    $giftImage = '';
    $giftAnim = '';
    $roomIdForPush = is_numeric($room_id) ? (int) $room_id : 0;
    $seatPack = [
        'seat_number' => $seat_number !== null ? (int) $seat_number : null,
        'receiver_seat_numbers' => $req_receiver_seat_numbers !== []
            ? $req_receiver_seat_numbers
            : ($seat_number !== null ? [(int) $seat_number] : []),
        'receiver_ids' => $req_receiver_ids !== [] ? $req_receiver_ids : [$receiver_id],
    ];
    $websocketResult = false;
    $giftEvents = [];
    $pushData = [];
    $baseSpin = (string) (($spin_id && (string) $spin_id !== '' && (string) $spin_id !== '0')
        ? $spin_id
        : ('lucky_' . time() . '_' . $sender_id . '_' . mt_rand(1000, 9999)));

    try {
        require_once __DIR__ . '/gift_broadcast_helper.php';

        // Never SELECT gifts.gift_animation — that column is not on production.
        $gift_meta = lucky_gift_fetch_gift_meta($conn, $gift_id);
        $giftIdOut = $gift_id > 0 ? $gift_id : (int) ($gift_meta['id'] ?? 0);
        $giftName = (string) ($gift_meta['gift_name'] ?? 'Lucky Gift');
        $giftImage = gift_broadcast_absolutize_url((string) ($gift_meta['gift_image'] ?? ''));
        $giftAnim = (string) ($gift_meta['gift_animation'] ?? '');

        $seatPack = gift_broadcast_resolve_receiver_seats(
            $conn,
            $roomIdForPush,
            $seatPack['receiver_ids'],
            $seatPack['receiver_seat_numbers']
        );
        if ($seat_number === null && $seatPack['seat_number'] !== null) {
            $seat_number = $seatPack['seat_number'];
        }

        $isWinInt = ($is_win && (float) $multiplier > 0 && (float) $win_coins > 0) ? 1 : 0;
        $isWinBool = ($isWinInt === 1);
        $multiplierOut = $isWinInt === 1 ? (int) $multiplier : 0;
        $winCoinsOut = $isWinInt === 1 ? (int) round((float) $win_coins) : 0;
        $spinIdStr = (string) (($spin_id && (string) $spin_id !== '' && (string) $spin_id !== '0')
            ? $spin_id
            : $baseSpin);

        $giftSentData = [
            'room_id' => $roomIdForPush > 0 ? $roomIdForPush : (int) $room_id,
            'gift_id' => $giftIdOut,
            'gift_name' => $giftName,
            'gift_image' => $giftImage,
            'gift_animation' => $giftAnim,
            'animation_file' => $giftAnim,
            'gift_price' => $gift_price,
            'quantity' => max(1, (int) $quantity),
            'is_lucky' => true,
            'sender_id' => $sender_id,
            'receiver_id' => $receiver_id,
            'seat_number' => $seatPack['seat_number'],
            'receiver_seat_numbers' => $seatPack['receiver_seat_numbers'],
            'receiver_ids' => $seatPack['receiver_ids'],
            'spin_id' => $spinIdStr,
            'multiplier' => $multiplierOut,
            'is_win' => $isWinBool,
            'is_win_int' => $isWinInt,
            'win_coins' => $winCoinsOut,
            'lucky_num_points' => $winCoinsOut,
            'sending_value' => $sending_value_final,
            'timestamp' => date('Y-m-d H:i:s'),
        ];
        $resultData = array_merge($giftSentData, [
            'spin_id' => $spinIdStr,
            'is_win' => $isWinBool,
            'is_win_int' => $isWinInt,
            'multiplier' => $multiplierOut,
            'win_coins' => $winCoinsOut,
            'lucky_num_points' => $winCoinsOut,
            'mode' => $mode,
            'hit_value' => $hitValue,
            'hit_splits' => $hit_splits,
            'receiver_share' => $total_receiver_share,
            'company_share' => $total_company_share,
            'limit_capped' => $limit_exceeded,
            'seats' => $seatPack['receiver_seat_numbers'],
        ]);
        $pushData = $resultData;

    // ✅ Prepare response
    $response = [
        "status" => "success",
        "message" => "Gift sent successfully",
        "data" => [
            "is_win" => $isWinBool,
            "is_win_int" => $isWinInt,
            "multiplier" => $multiplierOut,
            "win_coins" => $winCoinsOut,
            "lucky_num_points" => $winCoinsOut,
            "gift_price" => (float) $gift_price,
            "sender_id" => (int) $sender_id,
            "receiver_id" => (int) $receiver_id,
            "gift_id" => (int) $giftIdOut,
            "room_id" => (int) $roomIdForLedger,
            "spin_id" => $spinIdStr,
            "gift_name" => $giftName,
            "gift_image" => $giftImage,
            "gift_animation" => $giftAnim !== '' ? $giftAnim : null,
            "quantity" => (int) $quantity,
            "original_win" => $isWinInt === 1 ? $original_win : 0,
            "receiver_gold_coins" => $receiver_gold_coins,
            "gold_return_bonus" => $gold_return_bonus,
            "gold_return_rate" => $gold_return_rate_label,
            "receiver_diamond_coins" => $receiver_diamonds,
            "receiver_share" => $total_receiver_share,
            "company_share" => $total_company_share,
            "hit_value" => $hitValue,
            "hit_splits" => $hit_splits,
            "sending_value" => $sending_value_final ?? 0,
            "seat_number" => $seatPack['seat_number'] ?? ($seat_number ?? null),
            "receiver_seat_numbers" => $seatPack['receiver_seat_numbers'] ?? [],
            "receiver_ids" => $seatPack['receiver_ids'] ?? [$receiver_id],
            "mode" => $mode,
            "limit_capped" => $limit_exceeded,
            "limit_message" => $limit_exceeded ? $limit_message : null,
            "sender_balance" => [
                "gold_coins" => $sender_balance['gold_coins'],
                "diamond_coins" => $sender_balance['diamond_coins']
            ],
            "receiver_balance" => [
                "gold_coins" => $receiver_balance['gold_coins'],
                "diamond_coins" => $receiver_balance['diamond_coins']
            ],
            "spin_date" => date("Y-m-d H:i:s"),
            "daily_stats" => [
                "sender_wins_today" => $total_sender_wins_today + $winCoinsOut,
                "system_big_wins_today" => $total_big_wins_today + ($isWinInt === 1 && $winCoinsOut >= BIG_WIN_THRESHOLD ? $winCoinsOut : 0)
            ]
        ]
    ];
    
    // Send response to unblock the caller (e.g. seat_websocket.php cURL)
    echo json_encode($response, JSON_PRETTY_PRINT);
    if (function_exists('fastcgi_finish_request')) {
        session_write_close();
        fastcgi_finish_request();
    }

    // ✅ WebSocket broadcast happens in the background now, avoiding deadlocks!
        $skipNestedPush = !empty($_SERVER['HTTP_X_LUCKY_GIFT_SKIP_PUSH']);
        if (!$skipNestedPush) {
            $giftSentData = gift_broadcast_enrich_payload($conn, $giftSentData, (int) $sender_id, (int) $receiver_id);
            $resultData = gift_broadcast_enrich_payload($conn, $resultData, (int) $sender_id, (int) $receiver_id);
            $pushData = $resultData;

            $giftEvents[] = [
                'event' => 'gift:sent',
                'data' => $giftSentData,
                'room_id' => $roomIdForPush > 0 ? $roomIdForPush : null,
            ];
            // Flutter docs / room clients: lucky_gift:spin (full result payload)
            $giftEvents[] = [
                'event' => 'lucky_gift:spin',
                'data' => $resultData,
                'room_id' => $roomIdForPush > 0 ? $roomIdForPush : null,
            ];
            $giftEvents[] = [
                'event' => 'lucky_gift:result',
                'data' => $resultData,
                'room_id' => $roomIdForPush > 0 ? $roomIdForPush : null,
            ];

            $normalizedEvents = [];
            foreach ($giftEvents as $ev) {
                $frame = gift_broadcast_ws_envelope((string) ($ev['event'] ?? ''), is_array($ev['data'] ?? null) ? $ev['data'] : []);
                if (!$frame) {
                    continue;
                }
                $normalizedEvents[] = array_merge($frame, [
                    'event' => $frame['event'],
                    'data' => $frame['data'] ?? $frame,
                    'room_id' => $roomIdForPush > 0 ? $roomIdForPush : null,
                ]);
            }
            $giftEvents = $normalizedEvents;

            $websocketResult = function_exists('ws_push_room_gift_fx')
                ? ws_push_room_gift_fx($giftEvents, $roomIdForPush > 0 ? $roomIdForPush : null)
                : ws_push_gifts_batch($giftEvents, $roomIdForPush > 0 ? $roomIdForPush : null);

            // Optional rooms-list ping (disable via WS_GIFT_FX_MIRROR_ROOMS=0)
            if ($roomIdForPush > 0
                && function_exists('ws_push_rooms')
                && (!function_exists('ws_gift_fx_mirror_to_rooms') || ws_gift_fx_mirror_to_rooms())
            ) {
                try {
                    ws_push_rooms('room:gift', [
                        'room_id' => $roomIdForPush,
                        'sender_id' => (int) $sender_id,
                        'receiver_id' => (int) $receiver_id,
                        'gift_id' => (int) $giftIdOut,
                        'gift_name' => $giftName,
                        'gift_image' => $giftImage,
                        'quantity' => max(1, (int) $quantity),
                        'is_lucky' => true,
                        'seat_number' => $resultData['seat_number'] ?? null,
                        'receiver_seat_numbers' => $resultData['receiver_seat_numbers'] ?? [],
                    ]);
                } catch (Throwable $e) {
                    // ignore
                }
            }
        } else {
            $websocketResult = true;
        }
        api_log('WEBSOCKET BROADCAST RESULT', [
            'success' => $websocketResult,
            'port' => function_exists('ws_port') ? ws_port('gifts') : 0,
            'event_sent' => $websocketResult ? 'YES' : 'NO',
            'gift_events' => count($giftEvents),
            'room_id' => $roomIdForPush,
            'spin_id' => $pushData['spin_id'] ?? $spin_id,
        ]);
    } catch (Throwable $e) {
        error_log('lucky gift post-commit: ' . $e->getMessage());
        $websocketResult = false;
    }

    // PK Mode: credit RECEIVER coins to the gift room side (gift bar totals)
    try {
        $roomIdPk = is_numeric($room_id) ? (int) $room_id : 0;
        if ($roomIdPk > 0 && is_file(__DIR__ . '/pk_mode_helpers.php')) {
            require_once __DIR__ . '/pk_mode_helpers.php';
            if (function_exists('pk_mode_credit_sender')) {
                // Pathan metric: receiver share (win_coins receiver half), not full stake
                $pkCoins = (float) ($total_receiver_share ?? 0);
                if ($pkCoins <= 0) {
                    $pkCoins = (float) ($receiver_diamonds ?? 0);
                }
                if ($pkCoins > 0) {
                    pk_mode_credit_sender($conn, $roomIdPk, (int) $sender_id, $pkCoins, max(1, (int) $quantity));
                }
            }
        }
    } catch (Throwable $e) {
        // never block lucky gift
    }

    // Room weekly level: count lucky spend as room diamond income (not in gift_transactions)
    try {
        $roomIdRwl = is_numeric($room_id) ? (int) $room_id : 0;
        $rwlCoins = (float) $gift_price * max(1, (int) $quantity);
        if ($roomIdRwl > 0 && $rwlCoins > 0) {
            require_once __DIR__ . '/room_weekly_level_helper.php';
            rwl_add_gift_progress($conn, $roomIdRwl, $rwlCoins, null);
        }
    } catch (Throwable $e) {
        // never block lucky gift
    }
    // Response is already sent above
} catch (Throwable $e) {
    // Rollback transaction if it was started
    if (isset($conn) && $conn->in_transaction) {
        try {
            $conn->rollback();
        } catch (Exception $rollback_error) {
            error_log("Rollback failed: " . $rollback_error->getMessage());
        }
    }
    
    http_response_code(500);
    header('Content-Type: application/json');
    
    // Determine error message
    $error_message = "Lucky Gift spin failed";
    $error_details = $e->getMessage();
    
    // Check if it's a database/table error
    if (strpos($error_details, "doesn't exist") !== false || 
        strpos($error_details, "Unknown table") !== false ||
        strpos($error_details, "Table") !== false) {
        $error_message = "Database table error: " . $error_details;
    } elseif (strpos($error_details, "Access denied") !== false) {
        $error_message = "Database access error. Please check database permissions.";
    } elseif (strpos($error_details, "Connection") !== false) {
        $error_message = "Database connection error. Please check database configuration.";
    }
    
    echo json_encode([
        "status" => "error",
        "message" => $error_message,
        "error_details" => $error_details,
        "error_type" => get_class($e)
    ]);
    exit;
}
exit;
?>

<!-- 
HOW TO USE THIS API:

POST Request:
POST https://swanstarvoice.online/lucky_gift_api.php
Content-Type: application/x-www-form-urlencoded

sender_id=123&receiver_id=456&gift_price=100&mode=boost

Parameters:
- sender_id (required): User ID who spins (spends gold_coins, can win gold_coins)
- receiver_id (required): User ID who receives diamond_coins reward (always, win or loss)
- gift_price (required): Price of the gift in gold coins (must be > 0)
- mode (optional): 'normal' (default, 30% loss) or 'boost' (100% win, promo)

Examples:
- If sender spins with gift_price=100 and multiplier=10: sender wins 1000 gold_coins, receiver gets 100 diamond_coins (win_coins/10)
- If sender spins with gift_price=100 and multiplier=0: sender loses 100 gold_coins, receiver gets 10 diamond_coins (gift_price/10)

RESPONSE (Success - Win):
{
    "status": "success",
    "message": "Lucky Gift spin completed successfully - Sender Won!",
    "data": {
        "spin_id": 1,
        "sender_id": 123,
        "receiver_id": 456,
        "gift_price": 100,
        "multiplier": 10,
        "is_win": true,
        "win_coins": 1000,
        "original_win": 1000,
        "receiver_gold_coins": 100,
        "receiver_diamond_coins": 0,
        "mode": "boost",
        "limit_capped": false,
        "limit_message": null,
        "sender_balance": {
            "gold_coins": "900.00",
            "diamond_coins": "0.00"
        },
        "receiver_balance": {
            "gold_coins": "100.00",
            "diamond_coins": "0.00"
        },
        "spin_date": "2025-01-20 15:30:45",
        "daily_stats": {
            "sender_wins_today": 1000,
            "system_big_wins_today": 0
        }
    }
}

RESPONSE (Success - Loss):
{
    "status": "success",
    "message": "Lucky Gift spin completed - Better luck next time!",
    "data": {
        "spin_id": 2,
        "sender_id": 123,
        "receiver_id": 456,
        "gift_price": 100,
        "multiplier": 0,
        "is_win": false,
        "win_coins": 0,
        "original_win": 0,
        "receiver_gold_coins": 10,
        "receiver_diamond_coins": 0,
        "mode": "normal",
        "limit_capped": false,
        "limit_message": null,
        "sender_balance": {
            "gold_coins": "800.00",
            "diamond_coins": "0.00"
        },
        "receiver_balance": {
            "gold_coins": "110.00",
            "diamond_coins": "0.00"
        },
        "spin_date": "2025-01-20 15:31:00",
        "daily_stats": {
            "sender_wins_today": 1000,
            "system_big_wins_today": 0
        }
    }
}

RESPONSE (Error):
{
    "status": "error",
    "message": "Insufficient gold coins. Required: 10, Available: 5"
}

IMPORTANT NOTES:
- sender_id = user who spins (spends gold_coins, can win gold_coins)
- receiver_id = user who receives diamond_coins reward (ALWAYS, win or loss)
- Win calculation: win_coins = gift_price × multiplier
- Receiver diamond_coins reward calculation (OLD flow restored):
  * If sender wins: receiver gets win_coins / 10 diamonds (e.g., 1000 win_coins = 100 diamond_coins)
  * If sender loses: receiver gets gift_price / 10 diamonds (e.g., 100 gift_price = 10 diamond_coins)
- On loss (multiplier = 0): sender loses gift_price gold_coins, receiver gets gift_price/10 diamond_coins
- Lucky Gift does NOT credit 5% gold return (normal gifts still do)
- Transaction type used in coin_transactions: 'merchant_to_user' (logged for all spins, win or loss)
- All spin details (spend + win/loss) are always logged in lucky_gift_spins table with sender_id and receiver_id

DATABASE TABLE REQUIRED:
CREATE TABLE IF NOT EXISTS lucky_gift_spins (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sender_id INT NOT NULL,
    receiver_id INT NOT NULL,
    gift_price DECIMAL(10,2) NOT NULL,
    multiplier INT NOT NULL,
    win_coins DECIMAL(10,2) NOT NULL,
    mode ENUM('boost', 'normal') DEFAULT 'boost',
    limit_capped TINYINT(1) DEFAULT 0,
    spin_date DATETIME NOT NULL,
    INDEX idx_sender_id (sender_id),
    INDEX idx_receiver_id (receiver_id),
    INDEX idx_spin_date (spin_date),
    INDEX idx_sender_date (sender_id, spin_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SAFETY LIMITS (Configurable):
- DAILY_BIG_WIN_LIMIT: 1,000,000 coins per day (system-wide)
- PER_USER_DAILY_LIMIT: 100,000 coins per user per day
- BIG_WIN_THRESHOLD: 10,000 coins (considered "big win")

PROBABILITY (boost = normal): 60% LOSS / 40% WIN
- 0x: 60% (loss — stake wallet se kata)
- 1x: 35% (win animation, EXTRA coins 0)
- 2x: 3.5% | 5x: 1% | 10x: 0.3% | 20x: 0.1% | 50x: 0.05%
- 100x: 0.025% | 250x: 0.012% | 500x: 0.007% | 1000x: 0.004%
- 2500x: 0.0015% | 5000x: 0.0005%
Wallet formula: gold = gold - stake + win_coins (sirf ek dafa)

NOTE: This system is designed for entertainment purposes only.
Guaranteed earning claims should not be made (Play Store policy compliance).
-->
