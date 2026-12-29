<?php
/**
 * GET /weekly_stars_api.php?user_id={USER_REF}&period={this_week|last_week}
 *
 * Weekly Stars API:
 * 1. Dynamic Event Gifts configured by admin (gifts WHERE category = 'event')
 * 2. Weekly Top 6 Gifters Ranking from actual gift_transactions
 * 3. Country-based filtering matching viewer's country (following Game King logic)
 * 4. Viewer profile, rank, and weekly points
 */

if (!defined('SKIP_SESSION')) {
    define('SKIP_SESSION', true);
}
require_once __DIR__ . '/game_win_helper.php';
require_once __DIR__ . '/unique_id_history_helpers.php';
require_once __DIR__ . '/weekly_stars_fulfillment_helper.php';

$dbUp = false;
$probe = @fsockopen('127.0.0.1', 3306, $errno, $errstr, 0.1);
if ($probe) {
    fclose($probe);
    $dbUp = true;
} elseif (file_exists('/var/run/mysqld/mysqld.sock') || file_exists('/run/mysqld/mysqld.sock')) {
    $dbUp = true;
}

if ($dbUp && file_exists(__DIR__ . '/config.php')) {
    require_once __DIR__ . '/config.php';
}

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Method not allowed']);
    exit;
}

$userRef = trim((string) ($_GET['user_id'] ?? $_GET['uid'] ?? $_GET['userId'] ?? $_GET['id'] ?? $_GET['vanity'] ?? $_GET['unique_user_id'] ?? ''));
if (preg_match('~^\{.*\}$~', $userRef) || strcasecmp($userRef, 'null') === 0 || strcasecmp($userRef, 'undefined') === 0) {
    $userRef = '';
}

$period = strtolower(trim((string) ($_GET['period'] ?? 'this_week')));
$period = $period === 'last_week' ? 'last_week' : 'this_week';

function formatWeeklyCoins($val): string
{
    $num = (float) $val;
    if ($num >= 1e9) {
        return round($num / 1e9, 2) . 'B';
    } elseif ($num >= 1e6) {
        return round($num / 1e6, 2) . 'M';
    } elseif ($num >= 1e3) {
        return round($num / 1e3, 2) . 'K';
    }
    return number_format($num);
}

try {
    $viewerId = 0;
    $viewerRow = null;

    if ($userRef !== '' && isset($conn) && $conn instanceof mysqli && !$conn->connect_error) {
        $viewerId = unique_id_resolve_user_id($conn, $userRef);
        if ($viewerId <= 0 && ctype_digit($userRef)) {
            $viewerId = (int) $userRef;
        }
        if ($viewerId > 0) {
            $uStmt = $conn->prepare("
                SELECT id, unique_user_id,
                       COALESCE(NULLIF(name, ''), NULLIF(username, ''), 'User') AS user_name,
                       profile_url, country
                FROM users
                WHERE id = ?
                LIMIT 1
            ");
            if ($uStmt) {
                $uStmt->bind_param('i', $viewerId);
                $uStmt->execute();
                $viewerRow = $uStmt->get_result()->fetch_assoc();
                $uStmt->close();
            }
        }
    }

    // Country resolution (Game King standard with ?country= override support)
    $countryParam = trim((string) ($_GET['country'] ?? $_GET['c'] ?? ''));
    if ($countryParam !== '') {
        $countryCode = game_win_normalize_country($countryParam);
    } else {
        $rawCountry = (string) ($viewerRow['country'] ?? '');
        $countryCode = game_win_normalize_country($rawCountry);
    }
    if ($countryCode === '') {
        $countryCode = 'PK'; // Default country fallback in Swan Star ecosystem
    }
    $countryLabel = game_win_country_label($countryCode);

    // Week date window (Monday to Monday standard from Game King)
    $window = game_win_week_window($period);
    $rangeSql = "SELECT {$window['start_sql']} AS starts_at, {$window['end_sql']} AS ends_at";
    $range = [];
    if (isset($conn) && $conn instanceof mysqli && !$conn->connect_error) {
        $rangeResult = $conn->query($rangeSql);
        if ($rangeResult) {
            $range = $rangeResult->fetch_assoc() ?: [];
        }
    }

    // 1. Dynamic Event Gifts (configured by admin under Dashboard -> Gifting -> Events)
    $eventGifts = [];
    $hasEventGifts = false;
    if (isset($conn) && $conn instanceof mysqli && !$conn->connect_error) {
        $gStmt = $conn->prepare("
            SELECT id, gift_name, gift_price, coin_type, category,
                   COALESCE(NULLIF(gift_image, ''), NULLIF(gift_svg, ''), NULLIF(gift_file, '')) AS image
            FROM gifts
            WHERE (category = 'event' OR category = 'events')
              AND is_active = 1
            ORDER BY gift_price ASC
            LIMIT 3
        ");
        if ($gStmt) {
            $gStmt->execute();
            $gRes = $gStmt->get_result();
            while ($gRow = $gRes->fetch_assoc()) {
                $hasEventGifts = true;
                $rawPrice = (float) $gRow['gift_price'];
                $eventGifts[] = [
                    'id' => (int) $gRow['id'],
                    'name' => (string) $gRow['gift_name'],
                    'price' => $rawPrice,
                    'price_formatted' => formatWeeklyCoins($rawPrice),
                    'coin_type' => (string) ($gRow['coin_type'] ?? 'gold'),
                    'category' => (string) ($gRow['category'] ?? 'event'),
                    'image' => (string) ($gRow['image'] ?? ''),
                    'is_custom' => true,
                ];
            }
            $gStmt->close();
        }
    }

    // 2. Weekly Top 6 Ranking from actual gift_transactions (sender_id = user sending event gifts)
    // Filtered by selected/viewer country and ranked by highest event gift value sent
    $winners = [];
    $viewerRank = '99+';
    $viewerScore = '0';
    $viewerScoreRaw = 0.0;

    if (isset($conn) && $conn instanceof mysqli && !$conn->connect_error) {
        // Quantity expression safe check
        $qtyExpr = '1';
        $qcol = @$conn->query("SHOW COLUMNS FROM gift_transactions LIKE 'quantity'");
        if ($qcol && $qcol->num_rows > 0) {
            $qtyExpr = 'GREATEST(COALESCE(gt.quantity, 1), 1)';
        }

        // Country match condition
        [$countrySqlPart, $countryParams] = game_win_country_match_sql('u.country', $countryCode);

        // Strictly count gifts from event category only
        $rankSql = "
            SELECT gt.sender_id AS user_id,
                   u.unique_user_id,
                   COALESCE(NULLIF(u.name, ''), NULLIF(u.username, ''), 'User') AS user_name,
                   u.profile_url,
                   u.country,
                   COALESCE(SUM(gt.gift_price * {$qtyExpr}), 0) AS total_score
            FROM gift_transactions gt
            INNER JOIN users u ON u.id = gt.sender_id
            INNER JOIN gifts g ON g.id = gt.gift_id
            WHERE gt.created_at >= {$window['start_sql']}
              AND gt.created_at < {$window['end_sql']}
              AND (g.category = 'event' OR g.category = 'events')
              AND {$countrySqlPart}
            GROUP BY gt.sender_id, u.unique_user_id, u.name, u.username, u.profile_url, u.country
            ORDER BY total_score DESC, gt.sender_id ASC
            LIMIT 6
        ";

        $rStmt = $conn->prepare($rankSql);
        if ($rStmt) {
            $types = str_repeat('s', count($countryParams));
            $rStmt->bind_param($types, ...$countryParams);
            $rStmt->execute();
            $rRes = $rStmt->get_result();
            $rankIdx = 1;
            while ($rRow = $rRes->fetch_assoc()) {
                $scoreRaw = (float) $rRow['total_score'];
                $wItem = [
                    'rank' => $rankIdx,
                    'user_id' => (int) $rRow['user_id'],
                    'unique_user_id' => (string) ($rRow['unique_user_id'] ?? ''),
                    'name' => (string) $rRow['user_name'],
                    'profile_url' => (string) ($rRow['profile_url'] ?? ''),
                    'country' => $countryCode,
                    'score_raw' => $scoreRaw,
                    'score' => formatWeeklyCoins($scoreRaw),
                ];
                $winners[] = $wItem;

                if ($viewerId > 0 && (int) $rRow['user_id'] === $viewerId) {
                    $viewerRank = 'Rank ' . $rankIdx;
                    $viewerScoreRaw = $scoreRaw;
                    $viewerScore = formatWeeklyCoins($scoreRaw);
                }
                $rankIdx++;
            }
            $rStmt->close();
        }

        // If viewer is logged in but not in Top 6, compute their personal score & rank for event gifts
        if ($viewerId > 0 && $viewerRank === '99+') {
            $vSql = "
                SELECT COALESCE(SUM(gt.gift_price * {$qtyExpr}), 0) AS my_score
                FROM gift_transactions gt
                INNER JOIN gifts g ON g.id = gt.gift_id
                WHERE gt.sender_id = ?
                  AND gt.created_at >= {$window['start_sql']}
                  AND gt.created_at < {$window['end_sql']}
                  AND (g.category = 'event' OR g.category = 'events')
            ";
            $vStmt = $conn->prepare($vSql);
            if ($vStmt) {
                $vStmt->bind_param('i', $viewerId);
                $vStmt->execute();
                $vRow = $vStmt->get_result()->fetch_assoc();
                $vStmt->close();
                if ($vRow && (float) $vRow['my_score'] > 0) {
                    $viewerScoreRaw = (float) $vRow['my_score'];
                    $viewerScore = formatWeeklyCoins($viewerScoreRaw);

                    // Count users in same country with higher event gifts score
                    $cSql = "
                        SELECT COUNT(*) AS higher_count FROM (
                            SELECT gt.sender_id
                            FROM gift_transactions gt
                            INNER JOIN users u ON u.id = gt.sender_id
                            INNER JOIN gifts g ON g.id = gt.gift_id
                            WHERE gt.created_at >= {$window['start_sql']}
                              AND gt.created_at < {$window['end_sql']}
                              AND (g.category = 'event' OR g.category = 'events')
                              AND {$countrySqlPart}
                            GROUP BY gt.sender_id
                            HAVING SUM(gt.gift_price * {$qtyExpr}) > ?
                        ) AS sub
                    ";
                    $cStmt = $conn->prepare($cSql);
                    if ($cStmt) {
                        $cTypes = str_repeat('s', count($countryParams)) . 'd';
                        $cParams = array_merge($countryParams, [$viewerScoreRaw]);
                        $cStmt->bind_param($cTypes, ...$cParams);
                        $cStmt->execute();
                        $cRow = $cStmt->get_result()->fetch_assoc();
                        $higher = (int) ($cRow['higher_count'] ?? 0);
                        $cStmt->close();
                        $viewerRank = 'Rank ' . ($higher + 1);
                    }
                }
            }
        }
    }

    $viewerData = [
        'user_id' => $viewerId,
        'unique_user_id' => (string) ($viewerRow['unique_user_id'] ?? ''),
        'user_name' => (string) ($viewerRow['user_name'] ?? ($viewerId > 0 ? 'User' : 'Guest')),
        'profile_url' => (string) ($viewerRow['profile_url'] ?? ''),
        'country' => $countryCode,
        'country_name' => $countryLabel,
        'rank' => $viewerRank,
        'score' => $viewerScore,
        'score_raw' => $viewerScoreRaw,
    ];

    $top1Fulfillment = null;
    if (isset($conn) && $conn instanceof mysqli && !$conn->connect_error && !empty($range['starts_at'])) {
        try {
            $top1Fulfillment = weekly_stars_get_payout_status($conn, $countryCode, (string) $range['starts_at']);
        } catch (Throwable $e) {
            $top1Fulfillment = null;
        }
    }

    echo json_encode([
        'status' => 'success',
        'message' => 'Weekly stars data loaded',
        'data' => [
            'viewer' => $viewerData,
            'country' => $countryLabel,
            'country_code' => $countryCode,
            'period' => $period,
            'starts_at' => (string) ($range['starts_at'] ?? ''),
            'ends_at' => (string) ($range['ends_at'] ?? ''),
            'event_gifts' => $eventGifts,
            'winners' => $winners,
            'total_winners' => count($winners),
            'top1_reward_fulfillment' => $top1Fulfillment,
        ],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => 'Failed to fetch weekly stars data: ' . $e->getMessage(),
    ]);
}
