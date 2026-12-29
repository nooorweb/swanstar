<?php
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-cache, must-revalidate');

function formatWeeklyCoinsHelper($val): string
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

// Gracefully read user parameter if provided (supports user_id, uid, userId, id, vanity, unique_user_id)
$rawUser = trim((string) ($_GET['user_id'] ?? $_GET['uid'] ?? $_GET['userId'] ?? $_GET['id'] ?? $_GET['vanity'] ?? $_GET['unique_user_id'] ?? ''));
if (preg_match('~^\{.*\}$~', $rawUser) || strcasecmp($rawUser, 'null') === 0 || strcasecmp($rawUser, 'undefined') === 0) {
    $rawUser = '';
}

$viewer = null;
$eventGifts = [];
$initialWinners = [];
$viewerRank = 'Rank 99+';
$viewerScore = '0';
$countryCode = 'PK';
$countryLabel = 'Pakistan';
$endsAtTarget = '';

$configFile = __DIR__ . '/config.php';
$dbUp = false;
$probe = @fsockopen('127.0.0.1', 3306, $errno, $errstr, 0.1);
if ($probe) {
    fclose($probe);
    $dbUp = true;
} elseif (file_exists('/var/run/mysqld/mysqld.sock') || file_exists('/run/mysqld/mysqld.sock')) {
    $dbUp = true;
}

if ($dbUp && file_exists($configFile)) {
    try {
        if (!defined('SKIP_SESSION')) {
            define('SKIP_SESSION', true);
        }
        if (!defined('SKIP_JSON_HEADER')) {
            define('SKIP_JSON_HEADER', true);
        }
        include_once $configFile;
        require_once __DIR__ . '/unique_id_history_helpers.php';
        require_once __DIR__ . '/game_win_helper.php';

        if (isset($conn) && $conn instanceof mysqli && !$conn->connect_error) {
            $resolvedId = 0;
            if ($rawUser !== '') {
                $resolvedId = function_exists('unique_id_resolve_user_id') ? unique_id_resolve_user_id($conn, $rawUser) : 0;
                if ($resolvedId <= 0 && ctype_digit($rawUser)) {
                    $resolvedId = (int) $rawUser;
                }
                if ($resolvedId > 0) {
                    $uStmt = $conn->prepare("SELECT id, unique_user_id, COALESCE(NULLIF(name, ''), NULLIF(username, ''), 'User') AS user_name, profile_url, country FROM users WHERE id = ? LIMIT 1");
                    if ($uStmt) {
                        $uStmt->bind_param('i', $resolvedId);
                        $uStmt->execute();
                        $viewer = $uStmt->get_result()->fetch_assoc();
                        $uStmt->close();
                    }
                }
            }

            // Country resolution: ?country= URL parameter takes priority, then viewer country, fallback to PK
            $rawCountryParam = trim((string) ($_GET['country'] ?? $_GET['c'] ?? ''));
            if ($rawCountryParam !== '' && function_exists('game_win_normalize_country')) {
                $countryCode = game_win_normalize_country($rawCountryParam) ?: 'PK';
            } else {
                $rawCountry = (string) ($viewer['country'] ?? '');
                if (function_exists('game_win_normalize_country')) {
                    $countryCode = game_win_normalize_country($rawCountry) ?: 'PK';
                }
            }
            if (function_exists('game_win_country_label')) {
                $countryLabel = game_win_country_label($countryCode) ?: 'Pakistan';
            }

            $window = function_exists('game_win_week_window') ? game_win_week_window('this_week') : [
                'start_sql' => 'DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY)',
                'end_sql' => 'DATE_ADD(DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY), INTERVAL 7 DAY)',
            ];

            $rangeRes = $conn->query("SELECT {$window['end_sql']} AS ends_at");
            if ($rangeRes && ($rRow = $rangeRes->fetch_assoc())) {
                $endsAtTarget = (string) ($rRow['ends_at'] ?? '');
            }

            // Query dynamic event gifts configured by admin (gifts WHERE category = 'event')
            $hasEventGifts = false;
            $egStmt = $conn->prepare("
                SELECT id, gift_name, gift_price, coin_type, category,
                       COALESCE(NULLIF(gift_image, ''), NULLIF(gift_svg, ''), NULLIF(gift_file, '')) AS image
                FROM gifts
                WHERE (category = 'event' OR category = 'events')
                  AND is_active = 1
                ORDER BY gift_price ASC
                LIMIT 3
            ");
            if ($egStmt) {
                $egStmt->execute();
                $egRes = $egStmt->get_result();
                while ($egRow = $egRes->fetch_assoc()) {
                    $hasEventGifts = true;
                    $rawPrice = (float) $egRow['gift_price'];
                    $eventGifts[] = [
                        'id' => (int) $egRow['id'],
                        'name' => (string) $egRow['gift_name'],
                        'price' => $rawPrice,
                        'price_formatted' => formatWeeklyCoinsHelper($rawPrice),
                        'coin_type' => (string) ($egRow['coin_type'] ?? 'gold'),
                        'category' => (string) ($egRow['category'] ?? 'event'),
                        'image' => (string) ($egRow['image'] ?? ''),
                        'is_custom' => true,
                    ];
                }
                $egStmt->close();
            }

            // Quantity expression safe check
            $qtyExpr = '1';
            $qcol = @$conn->query("SHOW COLUMNS FROM gift_transactions LIKE 'quantity'");
            if ($qcol && $qcol->num_rows > 0) {
                $qtyExpr = 'GREATEST(COALESCE(gt.quantity, 1), 1)';
            }

            // Country matching predicate
            [$countrySqlPart, $countryParams] = function_exists('game_win_country_match_sql')
                ? game_win_country_match_sql('u.country', $countryCode)
                : ["(u.country = ? OR UPPER(u.country) = ? OR u.country = ?)", [$countryCode, $countryCode, $countryLabel]];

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
                    $initialWinners[] = [
                        'rank' => $rankIdx,
                        'user_id' => (int) $rRow['user_id'],
                        'unique_user_id' => (string) ($rRow['unique_user_id'] ?? ''),
                        'name' => (string) $rRow['user_name'],
                        'profile_url' => (string) ($rRow['profile_url'] ?? ''),
                        'country' => $countryCode,
                        'score_raw' => $scoreRaw,
                        'score' => formatWeeklyCoinsHelper($scoreRaw),
                    ];
                    if ($resolvedId > 0 && (int) $rRow['user_id'] === $resolvedId) {
                        $viewerRank = 'Rank ' . $rankIdx;
                        $viewerScore = formatWeeklyCoinsHelper($scoreRaw);
                    }
                    $rankIdx++;
                }
                $rStmt->close();
            }

            // If viewer is logged in but not in Top 6, compute viewer score for event gifts
            if ($resolvedId > 0 && $viewerRank === 'Rank 99+') {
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
                    $vStmt->bind_param('i', $resolvedId);
                    $vStmt->execute();
                    $vRow = $vStmt->get_result()->fetch_assoc();
                    $vStmt->close();
                    if ($vRow && (float) $vRow['my_score'] > 0) {
                        $viewerScore = formatWeeklyCoinsHelper((float) $vRow['my_score']);
                    }
                }
            }
        }
    } catch (Throwable $e) {
        $viewer = null;
    }
}

$viewerName = (string) ($viewer['user_name'] ?? '');
$viewerProfile = (string) ($viewer['profile_url'] ?? '');
$viewerInitials = $viewerName !== '' ? strtoupper(substr($viewerName, 0, 1)) : 'U';

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
  <meta name="theme-color" content="#090811">
  <title>Weekly Stars Reward — Swan Star</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@700;800;900&family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <style>
    :root {
      --bg-dark: #090811;
      --gold-light: #fff4e0;
      --gold-mid: #ffdfa9;
      --gold-dark: #e2975d;
      --neon-cyan: #5ce1e6;
      --neon-blue: #55b2ff;
      --text-muted: #8da4c4;
    }

    * {
      box-sizing: border-box;
      margin: 0;
      padding: 0;
      -webkit-tap-highlight-color: transparent;
      user-select: none;
    }

    html, body {
      margin: 0;
      min-height: 100%;
      background: var(--bg-dark);
      font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
      color: #eeeeee;
      -webkit-text-size-adjust: 100%;
    }

    body {
      display: flex;
      justify-content: center;
      align-items: flex-start;
      overflow-x: hidden;
    }

    /* 390px Mobile Viewport Container */
    .app-screen {
      width: 100%;
      max-width: 400px;
      min-height: 100vh;
      background: var(--bg-dark);
      position: relative;
      overflow: hidden;
      box-shadow: 0 0 50px rgba(0, 0, 0, 0.9);
      padding-bottom: calc(75px + env(safe-area-inset-bottom));
    }

    /* Top Sticky Navigation Bar (Exact Cumulative Recharge & Game King specification) */
    .top-nav {
      position: sticky;
      top: 0;
      z-index: 100;
      display: grid;
      grid-template-columns: minmax(0, 1fr) auto;
      align-items: center;
      min-height: 52px;
      padding: calc(8px + env(safe-area-inset-top)) 14px 8px;
      background: linear-gradient(180deg, rgba(9, 8, 17, 0.95), rgba(9, 8, 17, 0));
    }

    .header-user-name {
      min-width: 0;
      padding-right: 8px;
      overflow: hidden;
      color: #ffffff;
      font-size: 14px;
      font-weight: 600;
      line-height: 1.2;
      text-overflow: ellipsis;
      text-shadow: 0 2px 6px rgba(0, 0, 0, 0.7);
      white-space: nowrap;
    }

    .user-avatar {
      position: relative;
      justify-self: end;
      width: 40px;
      height: 40px;
      overflow: hidden;
      border: 2px solid rgba(246, 200, 105, 0.85);
      border-radius: 50%;
      background: linear-gradient(135deg, #176477, #35265f);
      box-shadow: 0 0 12px rgba(0, 229, 255, 0.2);
      flex-shrink: 0;
    }

    .user-avatar img,
    .user-avatar .avatar-fallback {
      width: 100%;
      height: 100%;
    }

    .user-avatar img {
      display: block;
      object-fit: cover;
    }

    .user-avatar img[hidden],
    .user-avatar .avatar-fallback[hidden] {
      display: none !important;
    }

    .user-avatar .avatar-fallback {
      display: flex;
      align-items: center;
      justify-content: center;
      color: var(--gold-light, #fff4e0);
      font-size: 16px;
      font-weight: 800;
      text-transform: uppercase;
      line-height: 1;
    }

    /* Hero Banner Area */
    .hero-section {
      position: relative;
      width: 100%;
      height: 410px;
      margin: 0 auto;
    }

    .hero-bg-img {
      position: absolute;
      top: 0;
      left: 0;
      width: 100%;
      height: 410px;
      object-fit: cover;
      pointer-events: none;
    }

    .hero-logo-box {
      position: absolute;
      top: 73px;
      left: 0;
      width: 100%;
      text-align: center;
      pointer-events: none;
    }

    .hero-logo-title {
      font-family: 'Cinzel', serif;
      font-weight: 900;
      font-size: 38px;
      letter-spacing: 2px;
      background: linear-gradient(180deg, var(--gold-light) 0%, var(--gold-mid) 30%, var(--gold-dark) 70%, #9a5323 100%);
      -webkit-background-clip: text;
      -webkit-text-fill-color: transparent;
      filter: drop-shadow(0 2px 14px rgba(255, 175, 90, 0.45));
      line-height: 1.1;
    }

    .hero-logo-sub {
      font-family: 'Inter', sans-serif;
      font-size: 11px;
      font-weight: 600;
      letter-spacing: 7px;
      color: rgba(255, 230, 200, 0.75);
      margin-top: 4px;
      text-indent: 7px;
    }

    .btn-rule {
      position: absolute;
      top: 249px;
      right: 0;
      width: 63px;
      height: 26px;
      background: rgba(12, 19, 44, 0.7);
      border: 1px solid rgba(110, 168, 254, 0.45);
      border-right: none;
      border-radius: 14px 0 0 14px;
      color: #9ac2ff;
      font-size: 11px;
      font-weight: 600;
      display: flex;
      align-items: center;
      justify-content: center;
      cursor: pointer;
      backdrop-filter: blur(8px);
      transition: all 0.2s ease;
      z-index: 10;
    }

    .btn-rule:hover, .btn-rule:active {
      background: rgba(25, 45, 95, 0.85);
      color: #ffffff;
      border-color: #79aeff;
    }

    /* Countdown Section */
    .countdown-section {
      width: 279px;
      height: 79px;
      margin: -27px auto 0;
      position: relative;
      z-index: 10;
      display: flex;
      justify-content: space-between;
      align-items: center;
    }

    .countdown-item {
      display: flex;
      flex-direction: column;
      align-items: center;
      width: 58px;
    }

    .countdown-card {
      width: 54px;
      height: 54px;
      position: relative;
      display: flex;
      align-items: center;
      justify-content: center;
    }

    .countdown-card-bg {
      position: absolute;
      inset: 0;
      width: 100%;
      height: 100%;
      object-fit: contain;
    }

    .countdown-val {
      position: relative;
      font-family: 'Cinzel', serif;
      font-size: 20px;
      font-weight: 700;
      color: #ffffff;
      text-shadow: 0 0 10px rgba(110, 200, 255, 0.9);
      z-index: 2;
    }

    .countdown-label {
      font-size: 11px;
      font-weight: 500;
      color: var(--text-muted);
      margin-top: 5px;
      letter-spacing: -0.2px;
    }

    /* Week Star / Reward Tab Switcher */
    .event-view-nav {
      width: 367px;
      height: 52px;
      margin: 22px auto 0;
      position: relative;
      display: flex;
      align-items: center;
      justify-content: space-between;
      cursor: pointer;
    }

    .event-nav-bg {
      position: absolute;
      inset: 0;
      width: 100%;
      height: 100%;
      object-fit: contain;
      pointer-events: none;
    }

    .tab-half-btn {
      width: 50%;
      height: 100%;
      position: relative;
      z-index: 5;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 15px;
      font-weight: 700;
      cursor: pointer;
      /* Labels are painted in nav_week_star.png. A second text layer
         plus the glow shadow stacked on top and looked blurred. */
      color: transparent;
      -webkit-text-fill-color: transparent;
      text-shadow: none;
      transition: all 0.2s ease;
    }

    .tab-half-btn.active {
      color: transparent;
      -webkit-text-fill-color: transparent;
      text-shadow: none;
    }

    /* Main Content Wrapper (Ranking & Rewards) */
    .ranking-container {
      width: 335px;
      margin: 15px auto 0;
      position: relative;
      min-height: 784px;
    }

    .arch-frame-bg {
      position: absolute;
      top: 0;
      left: 0;
      width: 100%;
      height: 100%;
      object-fit: fill;
      pointer-events: none;
      z-index: 1;
    }

    .ranking-inner-content {
      position: relative;
      z-index: 5;
      padding: 24px 19px 24px;
    }

    /* This Week / Last Week Sub-Tabs */
    .period-tabs {
      display: flex;
      justify-content: space-around;
      align-items: center;
      margin-bottom: 22px;
      padding: 0 10px;
    }

    .period-btn {
      background: none;
      border: none;
      font-size: 15px;
      font-weight: 700;
      color: rgba(255, 255, 255, 0.65);
      cursor: pointer;
      padding: 6px 12px;
      transition: all 0.2s ease;
      position: relative;
    }

    .period-btn.active {
      color: var(--neon-blue);
      text-shadow: 0 0 10px rgba(85, 178, 255, 0.8);
    }

    .period-btn.active::after {
      content: '';
      position: absolute;
      bottom: -2px;
      left: 50%;
      transform: translateX(-50%);
      width: 24px;
      height: 2px;
      background: var(--neon-blue);
      border-radius: 2px;
      box-shadow: 0 0 8px var(--neon-blue);
    }

    /* Top Rewards Preview (3 Cards) */
    .rewards-row {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 28px;
    }

    .reward-card {
      width: 94px;
      height: 135px;
      position: relative;
      cursor: pointer;
      transition: transform 0.2s ease;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: flex-start;
    }

    .reward-card:hover {
      transform: translateY(-3px);
    }

    .reward-card img {
      width: 100%;
      height: 100%;
      object-fit: contain;
      display: block;
    }

    /* Dynamic Event Gifts added by Admin from Dashboard -> Gifting */
    .reward-card.is-dynamic {
      background: radial-gradient(circle at 50% 35%, rgba(25, 45, 90, 0.85) 0%, rgba(8, 12, 28, 0.96) 85%);
      border-radius: 12px;
      padding: 6px 4px 6px;
      justify-content: space-between;
      overflow: hidden;
      box-shadow: 0 4px 15px rgba(0, 0, 0, 0.5);
    }

    .reward-card.is-dynamic.rank-1 {
      border: 1.5px solid #ffdfa9;
      box-shadow: 0 0 12px rgba(255, 215, 0, 0.35), inset 0 0 10px rgba(255, 215, 0, 0.15);
    }

    .reward-card.is-dynamic.rank-2 {
      border: 1.5px solid #a4d8ff;
      box-shadow: 0 0 12px rgba(92, 225, 230, 0.35), inset 0 0 10px rgba(92, 225, 230, 0.15);
    }

    .reward-card.is-dynamic.rank-3 {
      border: 1.5px solid #d8b4fe;
      box-shadow: 0 0 12px rgba(192, 132, 252, 0.35), inset 0 0 10px rgba(192, 132, 252, 0.15);
    }

    .reward-card.is-dynamic .reward-gift-thumb-box {
      width: 100%;
      flex: 1;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 2px;
      min-height: 0;
    }

    .reward-card.is-dynamic .reward-gift-thumb {
      max-width: 62px;
      max-height: 62px;
      width: auto;
      height: auto;
      object-fit: contain;
      filter: drop-shadow(0 4px 8px rgba(0, 0, 0, 0.65));
      animation: giftFloat 3s ease-in-out infinite;
    }

    @keyframes giftFloat {
      0%, 100% { transform: translateY(0); }
      50% { transform: translateY(-3px); }
    }

    .reward-dynamic-price-pill {
      width: calc(100% - 6px);
      background: linear-gradient(90deg, #1b3870 0%, #295aa6 100%);
      border: 1px solid rgba(110, 168, 254, 0.7);
      border-radius: 10px;
      padding: 2px 4px;
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 3px;
      font-family: 'Cinzel', serif;
      font-size: 11px;
      font-weight: 800;
      color: #fff4e0;
      text-shadow: 0 1px 2px rgba(0, 0, 0, 0.8);
      box-shadow: 0 2px 6px rgba(0, 0, 0, 0.4);
    }

    .reward-dynamic-price-pill .coin-icon {
      font-size: 10px;
      line-height: 1;
    }

    .reward-price-pill {
      display: none !important;
    }

    .event-gifts-empty {
      width: 100%;
      padding: 16px 12px;
      background: radial-gradient(circle at 50% 30%, rgba(35, 60, 110, 0.45) 0%, rgba(10, 15, 30, 0.85) 85%);
      border: 1px dashed rgba(110, 168, 254, 0.4);
      border-radius: 14px;
      text-align: center;
      margin-bottom: 24px;
    }

    .event-empty-icon {
      font-size: 26px;
      margin-bottom: 4px;
    }

    .event-empty-title {
      font-family: 'Cinzel', serif;
      font-size: 13px;
      font-weight: 700;
      color: #ffdfa9;
      letter-spacing: 0.5px;
      margin-bottom: 3px;
    }

    .event-empty-sub {
      font-size: 11px;
      color: var(--text-muted);
      line-height: 1.4;
    }

    /* Ranking List Rows */
    .ranking-list {
      display: flex;
      flex-direction: column;
      gap: 18px;
    }

    .ranking-empty-state {
      padding: 36px 16px;
      text-align: center;
      background: rgba(20, 26, 45, 0.45);
      border: 1px dashed rgba(110, 168, 254, 0.25);
      border-radius: 16px;
      margin: 12px 0;
    }

    .ranking-empty-state .empty-icon {
      font-size: 32px;
      margin-bottom: 8px;
    }

    .ranking-empty-state .empty-title {
      font-size: 15px;
      font-weight: 700;
      color: #ffd88a;
      margin-bottom: 4px;
    }

    .ranking-empty-state .empty-desc {
      font-size: 12px;
      color: var(--text-muted);
      line-height: 1.4;
      max-width: 260px;
      margin: 0 auto;
    }

    .rank-row-item {
      width: 297px;
      height: 60px;
      position: relative;
      display: flex;
      align-items: center;
      cursor: pointer;
      transition: transform 0.15s ease;
    }

    .rank-row-item:hover {
      transform: scale(1.02);
    }

    .rank-row-bg {
      position: absolute;
      inset: 0;
      width: 100%;
      height: 100%;
      object-fit: fill;
      pointer-events: none;
      z-index: 1;
    }

    .rank-row-body {
      position: relative;
      z-index: 2;
      width: 100%;
      height: 100%;
      display: flex;
      align-items: center;
      padding: 0 16px;
    }

    .rank-badge-col {
      width: 32px;
      height: 32px;
      display: flex;
      align-items: center;
      justify-content: center;
      margin-right: 18px;
      flex-shrink: 0;
    }

    .rank-badge-img {
      display: none !important;
    }

    .rank-number-text {
      font-family: 'Cinzel', serif;
      font-size: 18px;
      font-weight: 700;
      color: #9cbce5;
      text-shadow: 0 0 8px rgba(100, 160, 240, 0.7);
    }

    .avatar-wrapper {
      position: relative;
      width: 40px;
      height: 40px;
      margin-right: 10px;
      flex-shrink: 0;
    }

    .user-avatar-img {
      width: 40px;
      height: 40px;
      border-radius: 50%;
      object-fit: cover;
      border: 1.5px solid rgba(255, 215, 140, 0.8);
      box-shadow: 0 0 8px rgba(255, 200, 100, 0.4);
      background: #17203b;
      display: block;
    }

    .user-flag {
      position: absolute;
      bottom: -2px;
      left: 1px;
      width: 16px;
      height: 11px;
      border-radius: 2px;
      object-fit: cover;
      box-shadow: 0 1px 3px rgba(0, 0, 0, 0.6);
    }

    .user-name-col {
      flex: 1;
      font-size: 14px;
      font-weight: 600;
      color: #ffffff;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
      letter-spacing: -0.2px;
      text-shadow: 0 1px 3px rgba(0, 0, 0, 0.8);
    }

    .user-score-col {
      font-family: 'Inter', sans-serif;
      font-size: 14px;
      font-weight: 700;
      color: var(--neon-cyan);
      text-shadow: 0 0 10px rgba(92, 225, 230, 0.65);
      margin-left: 8px;
      margin-right: 48px;
      flex-shrink: 0;
      letter-spacing: 0.2px;
    }

    /* Fixed Bottom Sticky Bar ("My Rank" - exact game_king standard) */
    .my-rank-bottom-bar {
      position: fixed;
      bottom: 0;
      left: 50%;
      transform: translateX(-50%);
      width: 100%;
      max-width: 400px;
      height: calc(64px + env(safe-area-inset-bottom));
      padding: 8px 18px env(safe-area-inset-bottom);
      background: linear-gradient(180deg, rgba(16, 21, 38, 0.95) 0%, rgba(10, 13, 24, 0.98) 100%);
      border-top: 1px solid rgba(110, 168, 254, 0.35);
      box-shadow: 0 -4px 20px rgba(0, 0, 0, 0.8);
      backdrop-filter: blur(14px);
      -webkit-backdrop-filter: blur(14px);
      z-index: 90;
      display: flex;
      align-items: center;
      justify-content: space-between;
    }

    .my-rank-left {
      display: flex;
      align-items: center;
      gap: 12px;
      min-width: 0;
      flex: 1;
    }

    .my-rank-badge {
      font-family: 'Cinzel', serif;
      font-size: 14px;
      font-weight: 800;
      color: #ffd88a;
      background: rgba(255, 215, 140, 0.15);
      border: 1px solid rgba(255, 215, 140, 0.4);
      padding: 3px 8px;
      border-radius: 8px;
      white-space: nowrap;
    }

    .my-avatar-box {
      width: 38px;
      height: 38px;
      border-radius: 50%;
      overflow: hidden;
      border: 1.5px solid rgba(255, 215, 140, 0.8);
      background: #17203b;
      flex-shrink: 0;
      display: flex;
      align-items: center;
      justify-content: center;
    }

    .my-avatar-box img {
      width: 100%;
      height: 100%;
      object-fit: cover;
    }

    .my-avatar-box .fallback-letter {
      font-size: 14px;
      font-weight: 700;
      color: #ffd88a;
    }

    .my-name-box {
      min-width: 0;
      flex: 1;
    }

    .my-name-text {
      font-size: 13px;
      font-weight: 600;
      color: #ffffff;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    .my-rank-desc {
      font-size: 11px;
      color: var(--text-muted);
      margin-top: 1px;
    }

    .my-rank-right {
      text-align: right;
      flex-shrink: 0;
      margin-left: 10px;
    }

    .my-score-text {
      font-family: 'Inter', sans-serif;
      font-size: 15px;
      font-weight: 700;
      color: var(--neon-cyan);
      text-shadow: 0 0 10px rgba(92, 225, 230, 0.7);
    }

    .my-score-label {
      font-size: 10px;
      color: var(--text-muted);
      text-transform: uppercase;
      letter-spacing: 0.5px;
    }

    /* Rule Modal */
    .rule-modal-backdrop {
      display: none;
      position: fixed;
      inset: 0;
      background: rgba(0, 0, 0, 0.78);
      backdrop-filter: blur(6px);
      z-index: 1000;
      align-items: center;
      justify-content: center;
      padding: 20px;
    }

    .rule-modal-backdrop.open {
      display: flex;
      animation: fadeIn 0.2s ease-out;
    }

    .rule-modal-card {
      background: linear-gradient(180deg, #12162a 0%, #0a0d1b 100%);
      border: 1px solid rgba(130, 180, 255, 0.4);
      box-shadow: 0 15px 40px rgba(0, 0, 0, 0.85), 0 0 25px rgba(80, 150, 255, 0.25);
      border-radius: 18px;
      width: 100%;
      max-width: 340px;
      padding: 24px 20px;
      color: #e5edff;
      position: relative;
    }

    .rule-modal-title {
      font-family: 'Cinzel', serif;
      font-size: 20px;
      font-weight: 700;
      color: #ffd88a;
      text-align: center;
      margin-bottom: 16px;
      text-shadow: 0 0 10px rgba(255, 216, 138, 0.5);
    }

    .rule-modal-content {
      font-size: 13px;
      line-height: 1.6;
      color: #b0c4de;
      max-height: 350px;
      overflow-y: auto;
      margin-bottom: 20px;
    }

    .rule-modal-content p {
      margin-bottom: 12px;
    }

    .rule-modal-content strong {
      color: #ffffff;
    }

    .btn-modal-close {
      width: 100%;
      padding: 12px;
      background: linear-gradient(90deg, #1b3870 0%, #295aa6 100%);
      border: 1px solid #6ea8fe;
      border-radius: 10px;
      color: #ffffff;
      font-size: 14px;
      font-weight: 700;
      cursor: pointer;
      transition: opacity 0.2s ease;
    }

    .btn-modal-close:active {
      opacity: 0.85;
    }

    @keyframes fadeIn {
      from { opacity: 0; transform: scale(0.95); }
      to { opacity: 1; transform: scale(1); }
    }
  </style>
</head>
<body>

<div class="app-screen">

  <!-- Top Navigation (Aligned with Cumulative Recharge & Game King) -->
  <header class="top-nav">
    <div class="header-user-name" id="headerUserName"><?= htmlspecialchars($viewerName !== '' ? $viewerName : 'Guest') ?></div>
    <div class="user-avatar" aria-hidden="true">
      <span class="avatar-fallback" id="avatarFallback" <?= !empty($viewerProfile) ? 'hidden' : '' ?>><?= htmlspecialchars($viewerInitials) ?></span>
      <img id="userAvatarImage" src="<?= htmlspecialchars($viewerProfile) ?>" alt="" <?= empty($viewerProfile) ? 'hidden' : '' ?>>
    </div>
  </header>

  <!-- Hero Banner -->
  <section class="hero-section">
    <img class="hero-bg-img" src="assets/weekly_stars/hero_bg.png" alt="Swan Star Hero" />
    
    <div class="hero-logo-box">
      <div class="hero-logo-title">SWAN STAR</div>
    </div>

    <button class="btn-rule" id="btnRule">Rule</button>
  </section>

  <!-- Countdown Timer -->
  <div class="countdown-section">
    <div class="countdown-item">
      <div class="countdown-card">
        <img class="countdown-card-bg" src="assets/weekly_stars/countdown_box_1.png" alt="Days Frame" />
        <span class="countdown-val" id="cd-days">0</span>
      </div>
      <span class="countdown-label">Days</span>
    </div>

    <div class="countdown-item">
      <div class="countdown-card">
        <img class="countdown-card-bg" src="assets/weekly_stars/countdown_box_2.png" alt="Hours Frame" />
        <span class="countdown-val" id="cd-hours">00</span>
      </div>
      <span class="countdown-label">Hours</span>
    </div>

    <div class="countdown-item">
      <div class="countdown-card">
        <img class="countdown-card-bg" src="assets/weekly_stars/countdown_box_3.png" alt="Minutes Frame" />
        <span class="countdown-val" id="cd-minutes">00</span>
      </div>
      <span class="countdown-label">Minutes</span>
    </div>

    <div class="countdown-item">
      <div class="countdown-card">
        <img class="countdown-card-bg" src="assets/weekly_stars/countdown_box_4.png" alt="Seconds Frame" />
        <span class="countdown-val" id="cd-seconds">00</span>
      </div>
      <span class="countdown-label">Seconds</span>
    </div>
  </div>

  <!-- Event View Nav: Week Star / Reward -->
  <nav class="event-view-nav" aria-label="Event Views">
    <img class="event-nav-bg" src="assets/weekly_stars/nav_week_star.png" alt="Nav Bar" />
    <div class="tab-half-btn active" id="tab-week-star">
      Week Star
    </div>
    <div class="tab-half-btn" id="tab-reward">
      Reward
    </div>
  </nav>

  <!-- Ranking Container with Cosmic Arch Frame -->
  <div class="ranking-container">
    <img class="arch-frame-bg" src="assets/weekly_stars/ranking_arch_frame.png" alt="Celestial Arch Frame" />

    <div class="ranking-inner-content">
      <!-- Period Sub-Tabs: This Week / Last Week -->
      <div class="period-tabs">
        <button class="period-btn active" id="btn-this-week" data-period="this_week">This Week</button>
        <button class="period-btn" id="btn-last-week" data-period="last_week">Last Week</button>
      </div>

      <!-- Top 3 Rewards Row (Dynamic Event Gifts from Admin) -->
      <div class="rewards-row" id="rewardsRow">
        <?php if (!empty($eventGifts)): ?>
          <?php foreach ($eventGifts as $idx => $g): ?>
            <?php
              $num = $idx + 1;
              $gName = (string) ($g['name'] ?? '');
              $gPrice = (string) ($g['price_formatted'] ?? '');
              $gImg = (string) ($g['image'] ?? '');
              if ($gImg !== '' && strpos($gImg, 'http') !== 0 && strpos($gImg, '/') !== 0) {
                  $gImg = '/' . $gImg;
              }
            ?>
            <div class="reward-card is-dynamic rank-<?= $num ?>" onclick="openRuleModal()" id="rewardCard<?= $num ?>" title="<?= htmlspecialchars($gName . ' (' . $gPrice . ' Coins)') ?>">
              <div class="reward-gift-thumb-box">
                <img class="reward-gift-thumb" id="rewardThumb<?= $num ?>" src="<?= htmlspecialchars($gImg) ?>" alt="<?= htmlspecialchars($gName) ?>" />
              </div>
              <div class="reward-dynamic-price-pill" id="rewardPricePill<?= $num ?>">
                <span class="coin-icon">💎</span>
                <span class="price-val" id="rewardPriceVal<?= $num ?>"><?= htmlspecialchars($gPrice) ?></span>
              </div>
            </div>
          <?php endforeach; ?>
        <?php else: ?>
          <div class="event-gifts-empty">
            <div class="event-empty-icon">🎁</div>
            <div class="event-empty-title">Event Gifts Coming Soon</div>
            <div class="event-empty-sub">Dynamic event gifts will appear here once added in the Admin Dashboard.</div>
          </div>
        <?php endif; ?>
      </div>

      <!-- Leaderboard Ranking List -->
      <div class="ranking-list" id="ranking-list">
        <?php if (!empty($initialWinners)): ?>
          <?php foreach ($initialWinners as $w): ?>
            <?php
              $r = (int) $w['rank'];
              $wName = (string) $w['name'];
              $wScore = (string) $w['score'];
              $wAvatar = (string) $w['profile_url'];
              if ($wAvatar !== '' && strpos($wAvatar, 'uploads/') === 0) {
                  $wAvatar = '/' . $wAvatar;
              }
              if ($wAvatar === '') {
                  $wAvatar = 'assets/weekly_stars/avatar_4.png';
              }
              $flag = 'assets/weekly_stars/flag_pk.png';
              $cardImg = 'assets/weekly_stars/rank_row_4.png';
              if ($r === 1) {
                  $cardImg = 'assets/weekly_stars/rank_row_1.png';
              } elseif ($r === 2) {
                  $cardImg = 'assets/weekly_stars/rank_row_2.png';
              } elseif ($r === 3) {
                  $cardImg = 'assets/weekly_stars/rank_row_3.png';
              } elseif ($r === 5) {
                  $cardImg = 'assets/weekly_stars/rank_row_5.png';
              } elseif ($r === 6) {
                  $cardImg = 'assets/weekly_stars/rank_row_6.png';
              }
            ?>
            <article class="rank-row-item">
              <img class="rank-row-bg" src="<?= $cardImg ?>" alt="Rank <?= $r ?> Card" />
              <div class="rank-row-body">
                <div class="rank-badge-col"></div>
                <div class="avatar-wrapper">
                  <img class="user-avatar-img" src="<?= htmlspecialchars($wAvatar) ?>" alt="<?= htmlspecialchars($wName) ?>" onerror="this.src='assets/weekly_stars/avatar_4.png'" />
                  <img class="user-flag" src="<?= $flag ?>" alt="Flag" />
                </div>
                <div class="user-name-col"><?= htmlspecialchars($wName) ?></div>
                <div class="user-score-col"><?= htmlspecialchars($wScore) ?></div>
              </div>
            </article>
          <?php endforeach; ?>
        <?php else: ?>
          <div class="ranking-empty-state">
            <div class="empty-icon">⭐</div>
            <div class="empty-title">Be the First Weekly Star!</div>
            <div class="empty-desc">No event gifts recorded in <?= htmlspecialchars($countryLabel ?: 'your country') ?> yet this week. Send event gifts in rooms to take Rank 1!</div>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- Sticky Bottom Bar: My Rank -->
  <div class="my-rank-bottom-bar">
    <div class="my-rank-left">
      <div class="my-rank-badge" id="myRankBadge"><?= htmlspecialchars($viewerRank) ?></div>
      <div class="my-avatar-box">
        <span class="fallback-letter" id="myAvatarFallback" <?= !empty($viewerProfile) ? 'style="display:none;"' : '' ?>><?= htmlspecialchars($viewerInitials) ?></span>
        <img id="myAvatarImg" src="<?= htmlspecialchars($viewerProfile) ?>" alt="My Avatar" <?= empty($viewerProfile) ? 'style="display:none;"' : '' ?> onerror="this.style.display='none'; document.getElementById('myAvatarFallback').style.display='block';" />
      </div>
      <div class="my-name-box">
        <div class="my-name-text" id="myNameText"><?= htmlspecialchars($viewerName !== '' ? $viewerName : 'Guest') ?></div>
        <div class="my-rank-desc">Weekly Star Points</div>
      </div>
    </div>
    <div class="my-rank-right">
      <div class="my-score-text" id="myScoreText"><?= htmlspecialchars($viewerScore) ?></div>
      <div class="my-score-label">Points</div>
    </div>
  </div>

</div>

<!-- Rule Modal -->
<div class="rule-modal-backdrop" id="ruleModal" onclick="closeRuleModal(event)">
  <div class="rule-modal-card">
    <div class="rule-modal-title">Weekly Stars Rules</div>
    <div class="rule-modal-content">
      <p><strong>1. Event Schedule:</strong><br>The Weekly Stars event starts every Monday at 00:00:00 and concludes on Sunday at 23:59:59 (GMT+5).</p>
      <p><strong>2. Scoring:</strong><br>Points are calculated from gifts sent and received in voice rooms. 1 Diamond = 1 Star Point.</p>
      <p><strong>3. Rewards:</strong><br>
        • <strong>Top 1:</strong> 500 Special Gift + Astrolabe Luxury Avatar Frame + 1,000,000 Gold Coins.<br>
        • <strong>Top 2:</strong> 100,000 Gold Coins + Celestial Silver Badge.<br>
        • <strong>Top 3:</strong> 50,000 Gold Coins + Bronze Star Badge.<br>
        • <strong>Top 4-10:</strong> Weekly Star Badge for 7 days.
      </p>
      <p><strong>4. Fair Play:</strong><br>Any fraudulent activity, fake accounts, or illicit points generation will lead to disqualification and forfeiture of rewards.</p>
    </div>
    <button class="btn-modal-close" onclick="closeRuleModal()">Got it</button>
  </div>
</div>

<script>
(function() {
  const urlParams = new URLSearchParams(window.location.search);
  let userId = "<?= htmlspecialchars($rawUser, ENT_QUOTES) ?>";
  if (!userId || userId === '{user_id}' || userId.toLowerCase() === 'null' || userId.toLowerCase() === 'undefined') {
    userId = urlParams.get('user_id') || urlParams.get('uid') || urlParams.get('userId') || urlParams.get('id') || urlParams.get('vanity') || urlParams.get('unique_user_id') || '';
    if (userId === '{user_id}' || userId.toLowerCase() === 'null' || userId.toLowerCase() === 'undefined') {
      userId = '';
    }
  }

  let currentPeriod = 'this_week';
  let countdownTarget = nextSundayMidnight();

  function nextSundayMidnight() {
    const now = new Date();
    const dayOfWeek = now.getDay(); // 0 is Sunday
    const daysUntilSunday = (7 - dayOfWeek) % 7;
    const target = new Date(now);
    target.setDate(now.getDate() + daysUntilSunday);
    target.setHours(23, 59, 59, 999);
    return target;
  }

  function setCountdownTarget(dateStr) {
    if (!dateStr) return;
    const parsed = new Date(dateStr.replace(' ', 'T'));
    if (!isNaN(parsed.getTime()) && parsed > new Date()) {
      countdownTarget = parsed;
    }
  }

  function updateCountdown() {
    const now = new Date();
    const diff = Math.max(0, countdownTarget.getTime() - now.getTime());
    const days = Math.floor(diff / (1000 * 60 * 60 * 24));
    const hours = Math.floor((diff / (1000 * 60 * 60)) % 24);
    const minutes = Math.floor((diff / 1000 / 60) % 60);
    const seconds = Math.floor((diff / 1000) % 60);

    document.getElementById('cd-days').textContent = days;
    document.getElementById('cd-hours').textContent = String(hours).padStart(2, '0');
    document.getElementById('cd-minutes').textContent = String(minutes).padStart(2, '0');
    document.getElementById('cd-seconds').textContent = String(seconds).padStart(2, '0');
  }

  setInterval(updateCountdown, 1000);
  updateCountdown();

  // Attempt to query Flutter InAppWebView user ID if opened inside app without query parameters
  try {
    if (!userId && window.flutter_inappwebview && window.flutter_inappwebview.callHandler) {
      window.flutter_inappwebview.callHandler('getUserId').then(function(uid) {
        if (uid && uid !== '0' && uid !== '{user_id}' && String(uid).toLowerCase() !== 'null') {
          userId = String(uid);
          loadRankingData();
        }
      }).catch(function() {});
    }
  } catch (e) {}

  // Tab switching (Week Star vs Reward)
  const tabWeekStar = document.getElementById('tab-week-star');
  const tabReward = document.getElementById('tab-reward');
  if (tabWeekStar && tabReward) {
    tabWeekStar.addEventListener('click', () => {
      tabWeekStar.classList.add('active');
      tabReward.classList.remove('active');
    });
    tabReward.addEventListener('click', () => {
      tabReward.classList.add('active');
      tabWeekStar.classList.remove('active');
      openRuleModal();
    });
  }

  // Period Tabs (This Week vs Last Week)
  const btnThisWeek = document.getElementById('btn-this-week');
  const btnLastWeek = document.getElementById('btn-last-week');
  if (btnThisWeek && btnLastWeek) {
    btnThisWeek.addEventListener('click', () => {
      if (currentPeriod === 'this_week') return;
      currentPeriod = 'this_week';
      btnThisWeek.classList.add('active');
      btnLastWeek.classList.remove('active');
      loadRankingData();
    });
    btnLastWeek.addEventListener('click', () => {
      if (currentPeriod === 'last_week') return;
      currentPeriod = 'last_week';
      btnLastWeek.classList.add('active');
      btnThisWeek.classList.remove('active');
      loadRankingData();
    });
  }

  // Rule Modal
  const btnRule = document.getElementById('btnRule');
  const ruleModal = document.getElementById('ruleModal');
  window.openRuleModal = function() {
    ruleModal.classList.add('open');
  };
  window.closeRuleModal = function(e) {
    if (!e || e.target.id === 'ruleModal' || e.target.classList.contains('btn-modal-close')) {
      ruleModal.classList.remove('open');
    }
  };
  if (btnRule) btnRule.addEventListener('click', openRuleModal);


  // Update Top Navigation Bar (Cumulative Recharge / Game King spec)
  function updateHeaderUser(user) {
    if (!user) return;
    const name = (user.user_name || user.name || 'Guest').trim();
    const profileUrl = (user.profile_url || '').trim();
    const nameEl = document.getElementById('headerUserName');
    const imageEl = document.getElementById('userAvatarImage');
    const fallbackEl = document.getElementById('avatarFallback');

    if (nameEl) {
      nameEl.textContent = name;
      nameEl.title = name;
    }
    if (fallbackEl) {
      fallbackEl.textContent = name.charAt(0).toUpperCase() || 'G';
    }

    if (imageEl) {
      imageEl.onerror = function() {
        imageEl.hidden = true;
        if (fallbackEl) fallbackEl.removeAttribute('hidden');
      };

      if (profileUrl) {
        if (fallbackEl) fallbackEl.setAttribute('hidden', 'hidden');
        imageEl.removeAttribute('hidden');
        imageEl.src = profileUrl;
      } else {
        imageEl.setAttribute('hidden', 'hidden');
        if (fallbackEl) fallbackEl.removeAttribute('hidden');
      }
    }
  }

  // Update Dynamic Event Gifts from Admin
  function updateEventGifts(gifts) {
    const rewardsRow = document.getElementById('rewardsRow');
    if (!rewardsRow) return;
    if (!Array.isArray(gifts) || gifts.length === 0) {
      rewardsRow.innerHTML = `
        <div class="event-gifts-empty">
          <div class="event-empty-icon">🎁</div>
          <div class="event-empty-title">Event Gifts Coming Soon</div>
          <div class="event-empty-sub">Dynamic event gifts will appear here once added in the Admin Dashboard.</div>
        </div>
      `;
      return;
    }
    rewardsRow.innerHTML = '';
    gifts.slice(0, 3).forEach((gift, idx) => {
      const num = idx + 1;
      let giftImg = gift.image || '';
      if (giftImg && !giftImg.startsWith('http') && !giftImg.startsWith('/')) {
        giftImg = '/' + giftImg;
      }
      const cardEl = document.createElement('div');
      cardEl.className = `reward-card is-dynamic rank-${num}`;
      cardEl.id = `rewardCard${num}`;
      cardEl.title = `${gift.name} (${gift.price_formatted} Coins)`;
      cardEl.onclick = openRuleModal;
      cardEl.innerHTML = `
        <div class="reward-gift-thumb-box">
          <img class="reward-gift-thumb" id="rewardThumb${num}" src="${giftImg}" alt="${gift.name}" />
        </div>
        <div class="reward-dynamic-price-pill" id="rewardPricePill${num}">
          <span class="coin-icon">💎</span>
          <span class="price-val" id="rewardPriceVal${num}">${gift.price_formatted}</span>
        </div>
      `;
      rewardsRow.appendChild(cardEl);
    });
  }

  // Update Bottom "My Rank" Bar
  function updateViewerUI(viewer) {
    if (!viewer) return;
    const name = viewer.user_name || viewer.name || 'Guest';
    const profile = viewer.profile_url || '';
    const initial = name.charAt(0).toUpperCase() || 'G';
    const rank = viewer.rank || 'Rank 99+';
    const score = viewer.score || '0';

    const nameEl = document.getElementById('myNameText');
    const rankEl = document.getElementById('myRankBadge');
    const scoreEl = document.getElementById('myScoreText');
    if (nameEl) nameEl.textContent = name;
    if (rankEl) rankEl.textContent = rank.startsWith('Rank ') ? rank : 'Rank ' + rank;
    if (scoreEl) scoreEl.textContent = score;

    const myAvatar = document.getElementById('myAvatarImg');
    const myFallback = document.getElementById('myAvatarFallback');
    if (myAvatar && myFallback) {
      if (profile) {
        myAvatar.src = profile;
        myAvatar.style.display = 'block';
        myFallback.style.display = 'none';
        myAvatar.onerror = () => { myAvatar.style.display = 'none'; myFallback.style.display = 'block'; };
      } else {
        myAvatar.style.display = 'none';
        myFallback.style.display = 'block';
        myFallback.textContent = initial;
      }
    }
  }

  // Render Country-Based Top 6 Winners
  function renderWinners(winners) {
    const list = document.getElementById('ranking-list');
    list.innerHTML = '';
    const items = (Array.isArray(winners) && winners.length > 0) ? winners.slice(0, 6) : [];
    if (items.length === 0) {
      renderEmptyWinners();
      return;
    }

    items.forEach((item, index) => {
      const rank = item.rank || (index + 1);
      const name = item.name || item.user_name || 'User';
      const score = item.score || '0';
      let avatar = item.profile_url || item.avatar || 'assets/weekly_stars/avatar_4.png';
      if (avatar.startsWith('uploads/')) avatar = '/' + avatar;
      const flag = 'assets/weekly_stars/flag_pk.png';
      
      let cardImg = 'assets/weekly_stars/rank_row_4.png';
      if (rank === 1) {
        cardImg = 'assets/weekly_stars/rank_row_1.png';
      } else if (rank === 2) {
        cardImg = 'assets/weekly_stars/rank_row_2.png';
      } else if (rank === 3) {
        cardImg = 'assets/weekly_stars/rank_row_3.png';
      } else if (rank === 5) {
        cardImg = 'assets/weekly_stars/rank_row_5.png';
      } else if (rank === 6) {
        cardImg = 'assets/weekly_stars/rank_row_6.png';
      }

      const row = document.createElement('article');
      row.className = 'rank-row-item';
      row.innerHTML = `
        <img class="rank-row-bg" src="${cardImg}" alt="Rank ${rank} Card" />
        <div class="rank-row-body">
          <div class="rank-badge-col"></div>
          <div class="avatar-wrapper">
            <img class="user-avatar-img" src="${avatar}" alt="${name}" onerror="this.src='assets/weekly_stars/avatar_4.png'" />
            <img class="user-flag" src="${flag}" alt="Flag" />
          </div>
          <div class="user-name-col">${name}</div>
          <div class="user-score-col">${score}</div>
        </div>
      `;
      list.appendChild(row);
    });
  }

  function renderEmptyWinners(countryName) {
    const list = document.getElementById('ranking-list');
    list.innerHTML = `
      <div class="ranking-empty-state">
        <div class="empty-icon">⭐</div>
        <div class="empty-title">Be the First Weekly Star!</div>
        <div class="empty-desc">No event gifts recorded in ${countryName || 'your country'} yet this week. Send event gifts in rooms to take Rank 1!</div>
      </div>
    `;
  }

  // Load dynamic data from weekly_stars_api.php
  async function loadRankingData() {
    try {
      const countryParam = urlParams.get('country') || urlParams.get('c') || '';
      let apiEndpoint = `weekly_stars_api.php?user_id=${encodeURIComponent(userId)}&period=${encodeURIComponent(currentPeriod)}`;
      if (countryParam) {
        apiEndpoint += `&country=${encodeURIComponent(countryParam)}`;
      }
      const res = await fetch(apiEndpoint, { headers: { 'Accept': 'application/json' }, cache: 'no-store' });
      if (res.ok) {
        const payload = await res.json();
        if (payload.status === 'success' && payload.data) {
          if (payload.data.ends_at) {
            setCountdownTarget(payload.data.ends_at);
          }
          if (payload.data.viewer) {
            updateHeaderUser(payload.data.viewer);
            updateViewerUI(payload.data.viewer);
          }
          if (payload.data.event_gifts) {
            updateEventGifts(payload.data.event_gifts);
          }
          if (Array.isArray(payload.data.winners) && payload.data.winners.length > 0) {
            renderWinners(payload.data.winners);
            return;
          } else {
            renderEmptyWinners(payload.data.country || 'your country');
            return;
          }
        }
      }
    } catch (e) {
      console.warn('Weekly Stars API error:', e);
    }
    const list = document.getElementById('ranking-list');
    if (!list || list.children.length === 0) {
      renderEmptyWinners();
    }
  }

  // Apply server-provided countdown target if available
  const serverEndsAt = "<?= htmlspecialchars($endsAtTarget, ENT_QUOTES) ?>";
  if (serverEndsAt) {
    setCountdownTarget(serverEndsAt);
  }

  // Initial load
  loadRankingData();
})();
</script>

</body>
</html>
