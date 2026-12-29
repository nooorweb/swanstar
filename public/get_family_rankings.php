<?php
/**
 * GET FAMILY RANKINGS API
 * Get family rankings based on total sending coins
 * Supports monthly rankings and all-time rankings
 * 
 * Parameters:
 *   - period: 'monthly' (default) or 'alltime'
 *   - month: Optional, format 'YYYY-MM' (default: current month)
 *   - limit: Number of results (default: 50, max: 100)
 *   - offset: Pagination offset (default: 0)
 *   - family_id: Optional, get specific family rank
 */

include 'config.php';
require_once __DIR__ . '/family_helper.php';
require_once __DIR__ . '/mobile_api_compat_helper.php';
if (!function_exists('banner_app_base_url')) {
    require_once __DIR__ . '/banner_redirect_helper.php';
}
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    exit(0);
}

// Read and parse input
$content_type = $_SERVER['CONTENT_TYPE'] ?? '';
$raw_input = file_get_contents('php://input');
$json_input = null;

if (strpos($content_type, 'application/json') !== false || strpos($content_type, 'text/json') !== false) {
    if (!empty($raw_input)) {
        $json_input = json_decode($raw_input, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $json_input = null;
        }
    }
}

function getParam($key, $default = null) {
    global $json_input;
    if ($json_input !== null && isset($json_input[$key])) {
        return $json_input[$key];
    }
    return $_POST[$key] ?? $_GET[$key] ?? $default;
}

family_ensure_schema($conn);

$period = getParam('period', 'alltime'); // 'monthly' or 'alltime'
$month = getParam('month', family_karachi_month()); // Format: YYYY-MM
$limit = getParam('limit', 50);
$offset = getParam('offset', 0);
$family_id = getParam('family_id');

$limit = intval($limit);
$offset = intval($offset);

if ($limit > 100) {
    $limit = 100;
}

try {
    // If specific family_id requested, get its rank
    if (!empty($family_id)) {
        $family_id = trim($family_id);
        
        if ($period === 'monthly') {
            // Get monthly ranking
            $query = "
                SELECT 
                    f.family_id,
                    f.name,
                    f.logo,
                    f.level,
                    COALESCE(s.monthly_sending, 0.00) as sending_amount,
                    f.leader_id,
                    u.username as leader_username,
                    u.name as leader_name,
                    u.profile_url as leader_profile_url,
                    (SELECT COUNT(*) FROM family_members WHERE family_id = f.family_id) as member_count,
                    (
                        SELECT COUNT(*) + 1
                        FROM family_sending_stats s2
                        JOIN families f2 ON s2.family_id = f2.family_id
                        WHERE s2.current_month = ? 
                        AND COALESCE(s2.monthly_sending, 0.00) > COALESCE(s.monthly_sending, 0.00)
                    ) as rank_position
                FROM families f
                LEFT JOIN family_sending_stats s ON f.family_id = s.family_id AND s.current_month = ?
                LEFT JOIN users u ON f.leader_id = u.id
                WHERE f.family_id = ? AND f.approval_status = 'approved'
            ";
            
            $stmt = $conn->prepare($query);
            $stmt->bind_param("sss", $month, $month, $family_id);
        } else {
            // Get all-time ranking
            $query = "
                SELECT 
                    f.family_id,
                    f.name,
                    f.logo,
                    f.level,
                    COALESCE(s.total_sending, 0.00) as sending_amount,
                    f.leader_id,
                    u.username as leader_username,
                    u.name as leader_name,
                    u.profile_url as leader_profile_url,
                    (SELECT COUNT(*) FROM family_members WHERE family_id = f.family_id) as member_count,
                    (
                        SELECT COUNT(*) + 1
                        FROM family_sending_stats s2
                        JOIN families f2 ON s2.family_id = f2.family_id
                        WHERE COALESCE(s2.total_sending, 0.00) > COALESCE(s.total_sending, 0.00)
                    ) as rank_position
                FROM families f
                LEFT JOIN family_sending_stats s ON f.family_id = s.family_id
                LEFT JOIN users u ON f.leader_id = u.id
                WHERE f.family_id = ? AND f.approval_status = 'approved'
            ";
            
            $stmt = $conn->prepare($query);
            $stmt->bind_param("s", $family_id);
        }
        
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 0) {
            http_response_code(404);
            echo json_encode([
                "status" => "error",
                "message" => "Family not found"
            ]);
            exit;
        }
        
        $family = $result->fetch_assoc();
        $stmt->close();
        
        // Format logo URL
        $family['logo'] = family_format_logo_url($family['logo'] ?? null);
        
        echo json_encode([
            "status" => "success",
            "message" => "Family ranking retrieved successfully",
            "data" => [
                "period" => $period,
                "month" => $period === 'monthly' ? $month : null,
                "family" => [
                    "family_id" => $family['family_id'],
                    "name" => $family['name'],
                    "logo" => $family['logo'] ?? null,
                    "level" => (int)$family['level'],
                    "sending_amount" => floatval($family['sending_amount']),
                    "rank" => (int)$family['rank_position'],
                    "member_count" => (int)$family['member_count'],
                    "leader" => [
                        "user_id" => (int)$family['leader_id'],
                        "username" => $family['leader_username'] ?? '',
                        "name" => $family['leader_name'] ?? '',
                        "profile_url" => mobile_absolutize_url($family['leader_profile_url'] ?? '')
                    ]
                ]
            ]
        ], JSON_PRETTY_PRINT);
        
    } else {
        // Get rankings list
        if ($period === 'monthly') {
            $query = "
                SELECT 
                    f.family_id,
                    f.name,
                    f.logo,
                    f.level,
                    COALESCE(s.monthly_sending, 0.00) as sending_amount,
                    f.leader_id,
                    u.username as leader_username,
                    u.name as leader_name,
                    u.profile_url as leader_profile_url,
                    (SELECT COUNT(*) FROM family_members WHERE family_id = f.family_id) as member_count
                FROM families f
                LEFT JOIN family_sending_stats s ON f.family_id = s.family_id AND s.current_month = ?
                LEFT JOIN users u ON f.leader_id = u.id
                WHERE f.approval_status = 'approved'
                ORDER BY sending_amount DESC, f.created_at ASC
                LIMIT ? OFFSET ?
            ";
            
            $stmt = $conn->prepare($query);
            $stmt->bind_param("sii", $month, $limit, $offset);
        } else {
            $query = "
                SELECT 
                    f.family_id,
                    f.name,
                    f.logo,
                    f.level,
                    COALESCE(s.total_sending, 0.00) as sending_amount,
                    f.leader_id,
                    u.username as leader_username,
                    u.name as leader_name,
                    u.profile_url as leader_profile_url,
                    (SELECT COUNT(*) FROM family_members WHERE family_id = f.family_id) as member_count
                FROM families f
                LEFT JOIN family_sending_stats s ON f.family_id = s.family_id
                LEFT JOIN users u ON f.leader_id = u.id
                WHERE f.approval_status = 'approved'
                ORDER BY sending_amount DESC, f.created_at ASC
                LIMIT ? OFFSET ?
            ";
            
            $stmt = $conn->prepare($query);
            $stmt->bind_param("ii", $limit, $offset);
        }
        
        $stmt->execute();
        $result = $stmt->get_result();
        
        $rankings = [];
        $rank = $offset + 1;
        
        while ($row = $result->fetch_assoc()) {
            // Format logo URL
            $logo = family_format_logo_url($row['logo'] ?? null);
            
            $rankings[] = [
                "rank" => $rank++,
                "family_id" => $row['family_id'],
                "name" => $row['name'],
                "logo" => $logo ?? null,
                "level" => (int)$row['level'],
                "sending_amount" => floatval($row['sending_amount']),
                "member_count" => (int)$row['member_count'],
                "leader" => [
                    "user_id" => (int)$row['leader_id'],
                    "username" => $row['leader_username'] ?? '',
                    "name" => $row['leader_name'] ?? '',
                    "profile_url" => mobile_absolutize_url($row['leader_profile_url'] ?? '')
                ]
            ];
        }
        
        $stmt->close();
        
        // Get total count
        if ($period === 'monthly') {
            $count_query = $conn->prepare("
                SELECT COUNT(*) as total
                FROM families f
                LEFT JOIN family_sending_stats s ON f.family_id = s.family_id AND s.current_month = ?
                WHERE f.approval_status = 'approved'
            ");
            $count_query->bind_param("s", $month);
        } else {
            $count_query = $conn->prepare("
                SELECT COUNT(*) as total
                FROM families f
                LEFT JOIN family_sending_stats s ON f.family_id = s.family_id
                WHERE f.approval_status = 'approved'
            ");
        }
        
        $count_query->execute();
        $count_result = $count_query->get_result();
        $total_count = $count_result->fetch_assoc()['total'];
        $count_query->close();
        
        echo json_encode([
            "status" => "success",
            "message" => "Family rankings retrieved successfully",
            "data" => [
                "period" => $period,
                "month" => $period === 'monthly' ? $month : null,
                "rankings" => $rankings,
                "pagination" => [
                    "total" => (int)$total_count,
                    "limit" => $limit,
                    "offset" => $offset,
                    "returned" => count($rankings),
                    "has_more" => ($offset + count($rankings)) < $total_count
                ]
            ]
        ], JSON_PRETTY_PRINT);
    }
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => $e->getMessage()
    ]);
}

$conn->close();
?>
