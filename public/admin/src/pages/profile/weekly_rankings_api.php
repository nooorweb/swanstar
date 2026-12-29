<?php
/**
 * Weekly Rankings API — Swan Star Admin Dashboard.
 * Dual leaderboards for Game King (King Gaming) & Weekly Stars.
 * Supports:
 *  - Periods: this_week, last_week (Monday to Monday standard)
 *  - Country filtering (Global or specific country)
 *  - Weekly Star category filter (Event gifts or All gifts)
 *  - Top 10, 20, 50 limits
 *  - Individual DP avatar download
 */
ob_start();
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';
require_once __DIR__ . '/../../../../game_win_helper.php';
require_once __DIR__ . '/../../../../unique_id_history_helpers.php';

if (ob_get_length()) {
    ob_end_clean();
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id']) || (int) $_SESSION['user_id'] <= 0) {
    http_response_code(401);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

$hasAccess = check_access('user_coin_report') || check_access('top_rechargers') || admin_is_super_admin() || admin_is_country_super_admin();
if (!$hasAccess) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['status' => 'error', 'message' => 'Access denied']);
    exit;
}

$action = trim((string) ($_GET['action'] ?? $_POST['action'] ?? 'game_king'));

function resolve_avatar_meta(?string $profileUrl): array
{
    $publicDir = realpath(__DIR__ . '/../../../../');
    $u = trim((string) $profileUrl);
    
    if ($u === '' || $u === 'logo.png' || $u === '/logo.png') {
        return [
            'web_url' => '/logo.png',
            'abs_path' => $publicDir ? $publicDir . DIRECTORY_SEPARATOR . 'logo.png' : '',
            'is_default' => true,
        ];
    }
    
    if (str_starts_with($u, 'http://') || str_starts_with($u, 'https://')) {
        return [
            'web_url' => $u,
            'abs_path' => '',
            'is_default' => false,
        ];
    }
    
    $cleanRel = ltrim($u, '/\\');
    $abs = $publicDir ? $publicDir . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $cleanRel) : '';
    
    return [
        'web_url' => '/' . str_replace('\\', '/', $cleanRel),
        'abs_path' => ($abs !== '' && file_exists($abs)) ? $abs : '',
        'is_default' => false,
    ];
}

function formatCoinsAbbr($val): string
{
    $num = (float) $val;
    if ($num >= 1e12) {
        return round($num / 1e12, 2) . 'T';
    } elseif ($num >= 1e9) {
        return round($num / 1e9, 2) . 'B';
    } elseif ($num >= 1e6) {
        return round($num / 1e6, 2) . 'M';
    } elseif ($num >= 1e3) {
        return round($num / 1e3, 2) . 'K';
    }
    return number_format($num);
}

// -------------------------------------------------------------
// ACTION: download_dp
// -------------------------------------------------------------
if ($action === 'download_dp') {
    $targetUserId = (int) ($_GET['user_id'] ?? 0);
    if ($targetUserId <= 0) {
        http_response_code(400);
        exit('Invalid user_id');
    }
    
    $stmt = $conn->prepare("SELECT profile_url, unique_user_id, COALESCE(NULLIF(name, ''), NULLIF(username, ''), 'user') AS display_name FROM users WHERE id = ? LIMIT 1");
    if (!$stmt) {
        http_response_code(500);
        exit('Database error');
    }
    $stmt->bind_param('i', $targetUserId);
    $stmt->execute();
    $userRow = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    
    if (!$userRow) {
        http_response_code(404);
        exit('User not found');
    }
    
    $avatar = resolve_avatar_meta($userRow['profile_url'] ?? '');
    $filename = 'dp_' . ($userRow['unique_user_id'] ?: $targetUserId) . '.jpg';
    
    if ($avatar['abs_path'] !== '' && file_exists($avatar['abs_path'])) {
        $mime = mime_content_type($avatar['abs_path']) ?: 'image/jpeg';
        header('Content-Type: ' . $mime);
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . filesize($avatar['abs_path']));
        readfile($avatar['abs_path']);
        exit;
    }
    
    if ($avatar['web_url'] !== '') {
        $dest = str_starts_with($avatar['web_url'], 'http') ? $avatar['web_url'] : 'https://swanstarvoice.online' . $avatar['web_url'];
        header("Location: " . $dest);
        exit;
    }
    
    http_response_code(404);
    exit('DP not found');
}

// -------------------------------------------------------------
// ACTION: countries
// -------------------------------------------------------------
if ($action === 'countries') {
    header('Content-Type: application/json; charset=utf-8');
    
    $countries = [];
    $cRes = $conn->query("
        SELECT DISTINCT country_code 
        FROM game_match_wins 
        WHERE country_code IS NOT NULL AND country_code != '' 
        ORDER BY country_code ASC
    ");
    if ($cRes) {
        while ($row = $cRes->fetch_assoc()) {
            $code = strtoupper(trim((string) $row['country_code']));
            $label = game_win_country_label($code);
            $countries[$code] = $label ?: $code;
        }
    }
    
    // Also include common country names from users
    $uRes = $conn->query("
        SELECT DISTINCT country 
        FROM users 
        WHERE country IS NOT NULL AND country != '' 
        LIMIT 50
    ");
    if ($uRes) {
        while ($row = $uRes->fetch_assoc()) {
            $raw = trim((string) $row['country']);
            $norm = game_win_normalize_country($raw);
            if ($norm !== '') {
                $countries[$norm] = game_win_country_label($norm);
            }
        }
    }
    asort($countries);
    
    $list = [];
    foreach ($countries as $code => $name) {
        $list[] = ['code' => $code, 'name' => $name];
    }
    
    echo json_encode(['status' => 'success', 'data' => $list]);
    exit;
}

// Common Parameters
$period = strtolower(trim((string) ($_GET['period'] ?? 'this_week')));
$period = ($period === 'last_week') ? 'last_week' : 'this_week';
$country = trim((string) ($_GET['country'] ?? 'all'));
$limit = isset($_GET['limit']) ? max(1, min(100, (int) $_GET['limit'])) : 10;

$window = game_win_week_window($period);
$rangeRes = $conn->query("SELECT {$window['start_sql']} AS starts_at, {$window['end_sql']} AS ends_at");
$range = $rangeRes ? ($rangeRes->fetch_assoc() ?: []) : [];
$startsAt = (string) ($range['starts_at'] ?? '');
$endsAt = (string) ($range['ends_at'] ?? '');

// -------------------------------------------------------------
// ACTION: game_king
// -------------------------------------------------------------
if ($action === 'game_king') {
    header('Content-Type: application/json; charset=utf-8');
    
    $whereParts = [
        "w.created_at >= {$window['start_sql']}",
        "w.created_at < {$window['end_sql']}",
    ];
    $params = [];
    $paramTypes = '';
    
    if ($country !== '' && strtolower($country) !== 'all') {
        $normCountry = game_win_normalize_country($country);
        if ($normCountry !== '') {
            $whereParts[] = "(w.country_code = ? OR u.country = ?)";
            $params[] = $normCountry;
            $params[] = game_win_country_label($normCountry);
            $paramTypes .= 'ss';
        }
    }
    
    $whereSql = implode(' AND ', $whereParts);
    
    $sql = "
        SELECT w.user_id,
               u.unique_user_id,
               COALESCE(NULLIF(u.name, ''), NULLIF(u.username, ''), 'User') AS display_name,
               u.profile_url,
               COALESCE(NULLIF(u.country, ''), w.country_code, 'Unknown') AS country,
               COALESCE(u.gender, 'unknown') AS gender,
               COUNT(*) AS winning_rounds,
               COALESCE(SUM(w.win_coins), 0) AS total_win_coins,
               COALESCE(MAX(w.win_coins), 0) AS biggest_win,
               MAX(w.created_at) AS last_win_at
        FROM game_match_wins w
        LEFT JOIN users u ON u.id = w.user_id
        WHERE {$whereSql}
        GROUP BY w.user_id, u.unique_user_id, u.name, u.username, u.profile_url, u.country, w.country_code, u.gender
        ORDER BY total_win_coins DESC, winning_rounds DESC, biggest_win DESC, w.user_id ASC
        LIMIT ?
    ";
    
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        echo json_encode(['status' => 'error', 'message' => 'Query preparation failed: ' . $conn->error]);
        exit;
    }
    
    $paramTypes .= 'i';
    $params[] = $limit;
    $stmt->bind_param($paramTypes, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    
    $rank = 1;
    $leaderboard = [];
    $totalCoinsSum = 0.0;
    $totalRoundsSum = 0;
    
    while ($row = $res->fetch_assoc()) {
        $totalCoins = (float) $row['total_win_coins'];
        $rounds = (int) $row['winning_rounds'];
        $biggest = (float) $row['biggest_win'];
        $totalCoinsSum += $totalCoins;
        $totalRoundsSum += $rounds;
        
        $dpMeta = resolve_avatar_meta($row['profile_url'] ?? '');
        $leaderboard[] = [
            'rank' => $rank++,
            'user_id' => (int) $row['user_id'],
            'unique_user_id' => (string) ($row['unique_user_id'] ?? ''),
            'display_name' => (string) $row['display_name'],
            'country' => (string) $row['country'],
            'gender' => (string) $row['gender'],
            'winning_rounds' => $rounds,
            'total_win_coins' => $totalCoins,
            'total_win_coins_formatted' => number_format($totalCoins),
            'total_win_coins_abbr' => formatCoinsAbbr($totalCoins),
            'biggest_win' => $biggest,
            'biggest_win_formatted' => number_format($biggest),
            'biggest_win_abbr' => formatCoinsAbbr($biggest),
            'last_win_at' => (string) $row['last_win_at'],
            'dp_url' => $dpMeta['web_url'],
        ];
    }
    $stmt->close();
    
    echo json_encode([
        'status' => 'success',
        'type' => 'game_king',
        'period' => $period,
        'country' => $country,
        'starts_at' => $startsAt,
        'ends_at' => $endsAt,
        'total_shown' => count($leaderboard),
        'summary' => [
            'total_coins_shown' => $totalCoinsSum,
            'total_coins_shown_abbr' => formatCoinsAbbr($totalCoinsSum),
            'total_rounds_shown' => $totalRoundsSum,
        ],
        'leaderboard' => $leaderboard,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// -------------------------------------------------------------
// ACTION: weekly_star
// -------------------------------------------------------------
if ($action === 'weekly_star') {
    header('Content-Type: application/json; charset=utf-8');
    
    $categoryFilter = strtolower(trim((string) ($_GET['category'] ?? 'event')));
    
    $qtyExpr = '1';
    $qcol = @$conn->query("SHOW COLUMNS FROM gift_transactions LIKE 'quantity'");
    if ($qcol && $qcol->num_rows > 0) {
        $qtyExpr = 'GREATEST(COALESCE(gt.quantity, 1), 1)';
    }
    
    $whereParts = [
        "gt.created_at >= {$window['start_sql']}",
        "gt.created_at < {$window['end_sql']}",
    ];
    $params = [];
    $paramTypes = '';
    
    if ($categoryFilter === 'event') {
        $whereParts[] = "(g.category = 'event' OR g.category = 'events')";
    }
    
    if ($country !== '' && strtolower($country) !== 'all') {
        $normCountry = game_win_normalize_country($country);
        if ($normCountry !== '') {
            [$countrySqlPart, $countryParams] = game_win_country_match_sql('u.country', $normCountry);
            $whereParts[] = $countrySqlPart;
            foreach ($countryParams as $cp) {
                $params[] = $cp;
                $paramTypes .= 's';
            }
        }
    }
    
    $whereSql = implode(' AND ', $whereParts);
    
    $sql = "
        SELECT gt.sender_id AS user_id,
               u.unique_user_id,
               COALESCE(NULLIF(u.name, ''), NULLIF(u.username, ''), 'User') AS display_name,
               u.profile_url,
               COALESCE(NULLIF(u.country, ''), 'Unknown') AS country,
               COALESCE(u.gender, 'unknown') AS gender,
               COUNT(*) AS gifts_sent,
               COALESCE(SUM(gt.gift_price * {$qtyExpr}), 0) AS total_score,
               MAX(gt.created_at) AS last_gift_at
        FROM gift_transactions gt
        INNER JOIN users u ON u.id = gt.sender_id
        LEFT JOIN gifts g ON g.id = gt.gift_id
        WHERE {$whereSql}
        GROUP BY gt.sender_id, u.unique_user_id, u.name, u.username, u.profile_url, u.country, u.gender
        ORDER BY total_score DESC, gifts_sent DESC, gt.sender_id ASC
        LIMIT ?
    ";
    
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        echo json_encode(['status' => 'error', 'message' => 'Query preparation failed: ' . $conn->error]);
        exit;
    }
    
    $paramTypes .= 'i';
    $params[] = $limit;
    $stmt->bind_param($paramTypes, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    
    $rank = 1;
    $leaderboard = [];
    $totalScoreSum = 0.0;
    $totalGiftsSum = 0;
    
    while ($row = $res->fetch_assoc()) {
        $totalScore = (float) $row['total_score'];
        $giftsCount = (int) $row['gifts_sent'];
        $totalScoreSum += $totalScore;
        $totalGiftsSum += $giftsCount;
        
        $dpMeta = resolve_avatar_meta($row['profile_url'] ?? '');
        $leaderboard[] = [
            'rank' => $rank++,
            'user_id' => (int) $row['user_id'],
            'unique_user_id' => (string) ($row['unique_user_id'] ?? ''),
            'display_name' => (string) $row['display_name'],
            'country' => (string) $row['country'],
            'gender' => (string) $row['gender'],
            'gifts_sent' => $giftsCount,
            'total_score' => $totalScore,
            'total_score_formatted' => number_format($totalScore),
            'total_score_abbr' => formatCoinsAbbr($totalScore),
            'last_gift_at' => (string) $row['last_gift_at'],
            'dp_url' => $dpMeta['web_url'],
        ];
    }
    $stmt->close();
    
    echo json_encode([
        'status' => 'success',
        'type' => 'weekly_star',
        'category' => $categoryFilter,
        'period' => $period,
        'country' => $country,
        'starts_at' => $startsAt,
        'ends_at' => $endsAt,
        'total_shown' => count($leaderboard),
        'summary' => [
            'total_score_shown' => $totalScoreSum,
            'total_score_shown_abbr' => formatCoinsAbbr($totalScoreSum),
            'total_gifts_shown' => $totalGiftsSum,
        ],
        'leaderboard' => $leaderboard,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

http_response_code(400);
header('Content-Type: application/json; charset=utf-8');
echo json_encode(['status' => 'error', 'message' => 'Unknown action']);

