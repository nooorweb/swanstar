<?php
/**
 * API: Home Weekly Top 3 (Hot Tab)
 * Endpoint: /home_weekly_top3.php?period=weekly
 * Auth: Bearer Token required
 * Returns the top 3 families and top 3 gift senders (users) for the rolling last 7 days.
 */

if (!defined('SKIP_SESSION')) {
    define('SKIP_SESSION', true);
}
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/verify_token.php';
require_once __DIR__ . '/family_helper.php';
require_once __DIR__ . '/ranking_time_helper.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

try {
    // Quantity expression for gift_transactions
    $qtyExpr = '1';
    $qcol = $conn->query("SHOW COLUMNS FROM gift_transactions LIKE 'quantity'");
    if ($qcol && $qcol->num_rows > 0) {
        $qtyExpr = 'GREATEST(COALESCE(g.quantity, 1), 1)';
    }

    $tz = new DateTimeZone(function_exists('ranking_app_timezone') ? ranking_app_timezone() : 'Asia/Karachi');
    $now = new DateTime('now', $tz);
    $todayDate = $now->format('Y-m-d');
    $now->modify('Monday this week');
    $mondayDate = $now->format('Y-m-d');
    
    $utcStart = null;
    $utcEnd = null;
    if (function_exists('ranking_calendar_range_utc')) {
        $range = ranking_calendar_range_utc($mondayDate, $todayDate);
        if ($range) {
            $utcStart = $range['start'];
            $utcEnd = $range['end'];
        }
    }
    if (!$utcStart) {
        $utcStart = gmdate('Y-m-d H:i:s', strtotime('Monday this week 00:00:00'));
        $utcEnd = gmdate('Y-m-d H:i:s', strtotime('+1 day 00:00:00'));
    }

    $familyTop3 = [];
    $rankingTop3 = [];

    // 1. Top 3 Families (by weekly sending)
    if ($conn->query("SHOW TABLES LIKE 'families'")->num_rows > 0 && $conn->query("SHOW TABLES LIKE 'family_members'")->num_rows > 0) {
        $famSql = "
            SELECT f.family_id, f.name, f.logo, COALESCE(SUM(g.gift_price * $qtyExpr), 0) AS score
            FROM families f
            JOIN family_members fm ON fm.family_id = f.family_id
            JOIN gift_transactions g ON g.sender_id = fm.user_id
            WHERE g.created_at >= '$utcStart' AND g.created_at < '$utcEnd'
              AND f.approval_status = 'approved'
            GROUP BY f.family_id
            ORDER BY score DESC, f.created_at DESC
            LIMIT 3
        ";
        $res = $conn->query($famSql);
        if ($res) {
            $rank = 1;
            while ($row = $res->fetch_assoc()) {
                $familyTop3[] = [
                    'rank' => $rank++,
                    'id' => (string)$row['family_id'],
                    'name' => (string)$row['name'],
                    'logo' => family_format_logo_url($row['logo']),
                    'score' => floatval($row['score'])
                ];
            }
        }
    }

    // 2. Top 3 Users (by weekly sending / Wealth)
    $usrSql = "
        SELECT u.id, u.username, u.profile_url, COALESCE(SUM(g.gift_price * $qtyExpr), 0) AS score
        FROM users u
        JOIN gift_transactions g ON g.sender_id = u.id
        WHERE g.created_at >= '$utcStart' AND g.created_at < '$utcEnd'
        GROUP BY u.id
        ORDER BY score DESC, u.id ASC
        LIMIT 3
    ";
    $res = $conn->query($usrSql);
    if ($res) {
        $rank = 1;
        while ($row = $res->fetch_assoc()) {
            $rankingTop3[] = [
                'rank' => $rank++,
                'user_id' => (int)$row['id'],
                'username' => (string)$row['username'],
                'profile_url' => function_exists('mobile_absolutize_url') ? mobile_absolutize_url($row['profile_url']) : (string)$row['profile_url'],
                'score' => floatval($row['score'])
            ];
        }
    }

    echo json_encode([
        'status' => 'success',
        'data' => [
            'period' => 'weekly',
            'family' => $familyTop3,
            'ranking' => $rankingTop3
        ]
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => 'Internal server error',
        'detail' => $e->getMessage()
    ]);
}
