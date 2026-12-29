<?php
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-cache, must-revalidate');

// Gracefully read user parameter if provided (supports user_id, uid, userId, id, vanity, unique_user_id)
$rawUserId = trim((string) ($_GET['user_id'] ?? $_GET['uid'] ?? $_GET['userId'] ?? $_GET['id'] ?? $_GET['vanity'] ?? $_GET['unique_user_id'] ?? ''));
if ($rawUserId === '' || preg_match('~^\{.*\}$~', $rawUserId) || strcasecmp($rawUserId, 'null') === 0 || strcasecmp($rawUserId, 'undefined') === 0) {
    $userId = '';
} else {
    $userId = $rawUserId;
}

$viewer = null;
$configFile = __DIR__ . '/config.php';
if (file_exists($configFile)) {
    try {
        if (!defined('SKIP_SESSION')) {
            define('SKIP_SESSION', true);
        }
        if (!defined('SKIP_JSON_HEADER')) {
            define('SKIP_JSON_HEADER', true);
        }
        include_once $configFile;
    } catch (Throwable $e) {
        $conn = null;
    }
}

if (is_file(__DIR__ . '/unique_id_history_helpers.php')) {
    require_once __DIR__ . '/unique_id_history_helpers.php';
}
if (is_file(__DIR__ . '/banner_redirect_helper.php')) {
    require_once __DIR__ . '/banner_redirect_helper.php';
}

if ($userId !== '' && isset($conn) && $conn instanceof mysqli && !$conn->connect_error) {
    try {
        $resolvedId = function_exists('unique_id_resolve_user_id') ? unique_id_resolve_user_id($conn, $userId) : 0;
        if ($resolvedId <= 0 && ctype_digit($userId)) {
            $resolvedId = (int) $userId;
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
    } catch (Throwable $e) {
        $viewer = null;
    }
}

$viewerName = (string) ($viewer['user_name'] ?? '');
$viewerProfile = (string) ($viewer['profile_url'] ?? '');
$viewerInitials = $viewerName !== '' ? strtoupper(substr($viewerName, 0, 1)) : 'U';
$userCountry = trim((string) ($viewer['country'] ?? $_GET['country'] ?? $_GET['location'] ?? ''));
$bannerId = (int) ($_GET['banner_id'] ?? $_GET['bid'] ?? 0);

$bannerAudioUrl = '';
if (isset($conn) && $conn instanceof mysqli && !$conn->connect_error && function_exists('cumulative_recharge_resolve_banner_music')) {
    try {
        $bannerAudioUrl = cumulative_recharge_resolve_banner_music($conn, $userCountry, $bannerId);
    } catch (Throwable $e) {
        $bannerAudioUrl = '';
    }
}

$now = new DateTimeImmutable('now');
$activityTimeStr = $now->modify('first day of this month')->format('d/m') . ' - ' . $now->modify('last day of this month')->format('d/m');

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport"
    content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
  <title>Cumulative recharge</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link
    href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&family=Cinzel:wght@700;900&family=Outfit:wght@400;500;600;700;800;900&display=swap"
    rel="stylesheet">
  <script src="assets/recharge/svga.min.js"></script>
  <style>
    :root {
      --bg-dark: #092b35;
      --gold-primary: #f6c869;
      --gold-light: #fff3c4;
      --gold-dark: #b87a22;
      --cyan-border: rgba(0, 229, 255, 0.45);
      --cyan-glow: 0 0 18px rgba(0, 229, 255, 0.22);
      --gold-card-border: rgba(246, 200, 105, 0.5);
    }

    * {
      box-sizing: border-box;
      margin: 0;
      padding: 0;
      -webkit-tap-highlight-color: transparent;
      user-select: none;
    }

    body {
      background-color: #092B35;
      background-image:
        linear-gradient(180deg,
          #092B35 0%,
          #073540 29%,
          #1E2B38 50%,
          #10172A 75%,
          #101428 100%);
      font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
      color: #ffffff;
      min-height: 100vh;
      display: flex;
      justify-content: center;
      align-items: flex-start;
      overflow-x: hidden;
    }

    .app-container {
      width: 100%;
      max-width: 390px;
      min-height: 100vh;
      position: relative;
      display: flex;
      flex-direction: column;
      padding-bottom: calc(28px + env(safe-area-inset-bottom));
    }

    /* Top Navigation Bar */
    .top-nav {
      position: sticky;
      top: 0;
      z-index: 100;
      display: grid;
      grid-template-columns: minmax(0, 1fr) auto;
      align-items: center;
      min-height: 52px;
      padding: calc(8px + env(safe-area-inset-top)) 14px 8px;
      background: linear-gradient(180deg, rgba(4, 23, 34, 0.92), rgba(4, 23, 34, 0));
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
    .avatar-fallback {
      width: 100%;
      height: 100%;
    }

    .user-avatar img {
      display: block;
      object-fit: cover;
    }

    .user-avatar img[hidden],
    .avatar-fallback[hidden] {
      display: none;
    }

    .avatar-fallback {
      display: flex;
      align-items: center;
      justify-content: center;
      color: var(--gold-light, #fff3c4);
      font-size: 16px;
      font-weight: 800;
    }

    /* Hero Banner Area - Exact Figma 1:4 / 1:5 / 1:6 Specification */
    .hero-section {
      position: relative;
      width: 100%;
      max-width: 390px;
      aspect-ratio: 1 / 1;
      margin: 0 auto;
      overflow: hidden;
      display: flex;
      align-items: center;
      justify-content: center;
    }

    .hero-bg-img {
      width: 100%;
      height: 100%;
      object-fit: cover;
      display: block;
      pointer-events: none;
    }

    .hero-title-box {
      position: absolute;
      left: 0;
      width: 100%;
      top: 80.2%;
      height: 11.8%;
      display: flex;
      align-items: center;
      justify-content: center;
      pointer-events: none;
      z-index: 5;
    }

    .hero-title-text {
      font-family: 'Inter', -apple-system, sans-serif;
      font-size: clamp(23px, 6.8vw, 29px);
      font-weight: 700;
      letter-spacing: -1.2px;
      color: #ffe3a1;
      text-transform: uppercase;
      text-shadow:
        0 1px 0 #ba742a,
        0 2px 2px rgba(96, 51, 21, 0.95),
        0 0 16px rgba(255, 227, 161, 0.45);
      line-height: 1;
      text-align: center;
      white-space: nowrap;
    }

    /* Monthly Summary Card - Exact Figma 1:8 / 1:9 Specification */
    .info-card-wrap {
      width: 100%;
      padding: 0 8px;
      margin-top: 4px;
      margin-bottom: 24px;
      display: flex;
      justify-content: center;
    }

    .summary-card {
      position: relative;
      width: 100%;
      max-width: 374px;
      aspect-ratio: 374 / 226;
      background: url('assets/recharge/decorative_gold_and_teal_summary_border_8c1dbd32.png') no-repeat center center / 100% 100%;
      display: flex;
      flex-direction: column;
      align-items: center;
      box-sizing: border-box;
      transition: transform 0.15s ease;
      cursor: pointer;
    }

    .summary-card:active {
      transform: scale(0.99);
    }

    .activity-time {
      margin-top: clamp(38px, 11.5vw, 46px);
      font-family: 'Inter', -apple-system, sans-serif;
      font-size: clamp(13px, 3.8vw, 14.5px);
      font-weight: 600;
      line-height: 18px;
      color: #ffefb3;
      text-align: center;
      letter-spacing: 0;
      text-shadow: 0 1px 4px rgba(0, 0, 0, 0.7);
    }

    .amount-wreath-row {
      margin-top: 5px;
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 12px;
      height: 41px;
    }

    .wreath-icon {
      width: 27px;
      height: 41px;
      object-fit: contain;
      filter: drop-shadow(0 2px 6px rgba(0, 0, 0, 0.6));
      pointer-events: none;
    }

    .total-amount-val {
      font-family: 'Inter', -apple-system, sans-serif;
      font-size: clamp(26px, 7.6vw, 29.5px);
      font-weight: 600;
      line-height: 36px;
      color: #ffd665;
      text-shadow: 0 2px 8px rgba(0, 0, 0, 0.7), 0 0 14px rgba(255, 214, 101, 0.35);
      letter-spacing: -0.5px;
    }

    .total-label {
      margin-top: 5px;
      font-family: 'Inter', -apple-system, sans-serif;
      font-size: clamp(12px, 3.4vw, 13.3px);
      font-weight: 400;
      line-height: 18px;
      color: #b0d6df;
      text-align: center;
    }

    .info-desc {
      margin-top: 9px;
      width: 100%;
      max-width: 278px;
      padding: 0 4px;
      font-family: 'Inter', -apple-system, sans-serif;
      font-size: clamp(11.5px, 3.2vw, 13.1px);
      font-weight: 400;
      line-height: 1.45;
      color: #dcf1f2;
      text-align: center;
      opacity: 0.95;
    }

    /* Tier Cards Container */
    .tiers-list {
      display: flex;
      flex-direction: column;
      gap: 18px;
      padding: 0 16px;
    }

    /* Individual Tier Card */
    .tier-card {
      position: relative;
      width: 100%;
      background: var(--card-art) no-repeat center / 100% 100%;
      aspect-ratio: var(--card-ratio);
      padding: 55px 24px 50px;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: space-between;
      isolation: isolate;
    }

    /* Top Pill Header */
    .tier-pill {
      position: absolute;
      top: 20px;
      left: 16%;
      width: 68%;
      height: 31px;
      display: flex;
      align-items: center;
      justify-content: center;
    }

    .tier-pill span {
      font-size: 13px;
      font-weight: 700;
      color: #fff0bd;
      letter-spacing: 0;
      text-shadow: 0 1px 4px #020718;
    }

    /* Rewards Grid (3 Columns) */
    .rewards-grid {
      width: 100%;
      display: grid;
      grid-template-columns: repeat(3, 1fr);
      gap: 4px 6px;
      margin: 0;
      justify-items: center;
      align-content: center;
      flex: 1;
    }

    .rewards-grid.has-single-last .reward-box:last-child {
      grid-column: 2;
    }

    /* Center row when fewer than 3 items in the row */
    .rewards-grid.grid-row-2 {
      display: flex;
      flex-wrap: wrap;
      justify-content: center;
      gap: 14px 20px;
    }

    .reward-box {
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      position: relative;
      min-width: 0;
    }

    .reward-icon-wrap {
      width: 68px;
      height: 59px;
      display: flex;
      align-items: center;
      justify-content: center;
      position: relative;
      margin-bottom: 0;
    }

    .reward-svga {
      position: relative;
      width: 68px;
      height: 59px;
      display: block;
      overflow: visible;
    }

    .reward-svga-poster {
      position: absolute;
      inset: 0;
      width: 100%;
      height: 100%;
      object-fit: contain;
    }

    .reward-svga-poster {
      filter: drop-shadow(0 4px 10px rgba(0, 0, 0, 0.6));
      transition: opacity 0.18s ease;
    }

    .reward-svga[data-svga-mode="AspectFill"] .reward-svga-poster {
      object-fit: cover;
    }

    .reward-svga.is-playing .reward-svga-poster {
      opacity: 0;
    }

    .reward-svga > canvas {
      pointer-events: none;
    }

    .reward-img {
      width: 66px;
      height: 59px;
      object-fit: contain;
      filter: drop-shadow(0 4px 10px rgba(0, 0, 0, 0.6));
      transition: transform 0.2s ease;
    }

    .reward-img:active {
      transform: scale(1.1);
    }

    .reward-svg {
      width: 44px;
      height: 44px;
      filter: drop-shadow(0 2px 6px rgba(0, 0, 0, 0.5));
    }

    .reward-tag {
      font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
      font-size: 15.3px;
      font-style: normal;
      font-weight: 400;
      line-height: 20px;
      color: #FFF0AF;
      text-align: center;
      vertical-align: middle;
      white-space: nowrap;
      text-shadow: 0 1px 3px rgba(0, 0, 0, 0.9);
      letter-spacing: 0;
    }

    .medal-img {
      width: 66px;
      height: 59px;
      object-fit: contain;
      filter: drop-shadow(0 3px 9px rgba(255, 187, 0, 0.3));
    }

    .medal-score {
      position: absolute;
      top: 48%;
      left: 50%;
      z-index: 2;
      transform: translate(-50%, -50%);
      min-width: 28px;
      color: #FFED9C;
      font-size: 11px;
      font-weight: 900;
      line-height: 1;
      text-align: center;
      letter-spacing: -0.35px;
      text-shadow: 0 1px 0 rgba(255, 238, 174, 0.9), 0 0 3px rgba(255, 211, 95, 0.75);
      pointer-events: none;
    }

    .medal-score.digits-3 {
      font-size: 9.5px;
    }

    .medal-score.digits-4 {
      font-size: 8px;
      letter-spacing: -0.55px;
    }

    .medal-badge-box {
      width: 58px;
      height: 58px;
      filter: drop-shadow(0 0 12px rgba(255, 187, 0, 0.5));
    }

    /* Action Receive Button */
    .action-btn-wrap {
      width: 100%;
      display: flex;
      justify-content: center;
    }

    .receive-btn {
      width: 145px;
      height: 37px;
      border: 0;
      border-radius: 0;
      background: url('assets/recharge/empty_dark_ornamental_button_surface_6f76073e.png') no-repeat center / 100% 100%;
      color: #e3d5c2;
      font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
      font-size: 22.6px;
      font-style: normal;
      font-weight: 400;
      line-height: 38px;
      letter-spacing: 0;
      text-align: center;
      vertical-align: middle;
      cursor: pointer;
      display: flex;
      align-items: center;
      justify-content: center;
      box-shadow: none;
      transition: filter 0.15s ease, transform 0.15s ease;
      text-transform: lowercase;
    }

    /* Active Claimable State */
    .receive-btn.can-claim {
      color: #fff2bb;
      filter: brightness(1.2) saturate(1.2);
    }

    .receive-btn:active {
      transform: scale(.97);
    }

    /* Already Claimed State */
    .receive-btn.claimed {
      color: #766f76;
      filter: saturate(.45) brightness(.75);
      cursor: default;
    }

    /* Activity Rules Card at Bottom */
    .rules-card-wrap {
      padding: 0 16px;
      margin-top: 18px;
    }

    .rules-card {
      min-height: 276px;
      background: url('assets/recharge/empty_ornate_gold_and_teal_rules_panel_88c2ec11.png') no-repeat center / 100% 100%;
      padding: 53px 39px 35px;
      position: relative;
    }

    .rules-title {
      font-size: 14px;
      font-weight: 700;
      color: #ffe8a6;
      margin-bottom: 10px;
    }

    .rules-text {
      font-size: 11px;
      line-height: 1.52;
      color: #d2e5ea;
    }

    .rules-text p {
      margin-bottom: 8px;
    }

    .rules-text p:last-child {
      margin-bottom: 0;
    }

    @media (max-width: 350px) {

      .tiers-list,
      .rules-card-wrap {
        padding-left: 9px;
        padding-right: 9px;
      }

      .tier-card {
        padding-left: 17px;
        padding-right: 17px;
      }

      .reward-icon-wrap,
      .reward-img,
      .medal-img {
        width: 55px;
      }

      .rules-card {
        padding-left: 34px;
        padding-right: 34px;
      }
    }

    @media (prefers-reduced-motion: reduce) {

      *,
      *::before,
      *::after {
        scroll-behavior: auto !important;
        animation: none !important;
        transition: none !important;
      }
    }

    /* Toast Notification */
    .toast-msg {
      position: fixed;
      bottom: 40px;
      left: 50%;
      transform: translateX(-50%) translateY(100px);
      background: rgba(10, 22, 54, 0.96);
      border: 1.5px solid #ffd066;
      color: #ffffff;
      padding: 12px 24px;
      border-radius: 28px;
      font-size: 13.5px;
      font-weight: 700;
      box-shadow: 0 10px 30px rgba(0, 0, 0, 0.8), 0 0 15px rgba(255, 208, 102, 0.35);
      z-index: 1000;
      transition: transform 0.3s cubic-bezier(0.18, 0.89, 0.32, 1.28), opacity 0.3s;
      opacity: 0;
      pointer-events: none;
      white-space: nowrap;
      text-align: center;
    }

    .toast-msg.show {
      transform: translateX(-50%) translateY(0);
      opacity: 1;
    }

  </style>
</head>

<body>

  <div class="app-container">

    <!-- Top Navigation -->
    <header class="top-nav">
      <div class="header-user-name" id="headerUserName"><?= htmlspecialchars($viewerName !== '' ? $viewerName : 'Guest') ?></div>
      <div class="user-avatar" aria-hidden="true">
        <span class="avatar-fallback" id="avatarFallback" <?= !empty($viewerProfile) ? 'hidden' : '' ?>><?= htmlspecialchars($viewerInitials) ?></span>
        <img id="userAvatarImage" src="<?= htmlspecialchars($viewerProfile) ?>" alt="" <?= empty($viewerProfile) ? 'hidden' : '' ?>>
      </div>
    </header>

    <!-- Dynamic Background Audio Loop (Fetched from banner database record) -->
    <?php if ($bannerAudioUrl !== ''): ?>
    <audio id="bgMusic" autoplay loop preload="auto" playsinline webkit-playsinline src="<?= htmlspecialchars($bannerAudioUrl) ?>">
      <source src="<?= htmlspecialchars($bannerAudioUrl) ?>">
    </audio>
    <script>
      (function() {
        var a = document.getElementById("bgMusic");
        if (a && a.src) {
          a.volume = 0.85;
          var p = a.play();
          if (p !== undefined) {
            p.catch(function() {
              a.muted = true;
              a.play().then(function() {
                setTimeout(function() { a.muted = false; }, 80);
              }).catch(function() {});
            });
          }
        }
      })();
    </script>
    <?php endif; ?>

    <!-- Hero artwork exported from Figma -->
    <section class="hero-section">
      <img src="assets/recharge/decorative_treasure_globe_coins_lights_and_em_7cba2a37.png" class="hero-bg-img"
        alt="Recharge rewards">
      <div class="hero-title-box" aria-hidden="true">
        <span class="hero-title-text">Recharge Rewards</span>
      </div>
    </section>

    <!-- Monthly Summary Card -->
    <div class="info-card-wrap">
      <div class="summary-card" role="button" tabindex="0" aria-label="Open recharge" onclick="triggerRecharge()"
        onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();triggerRecharge();}">
        <div class="activity-time" id="activityTime">Activity time: <?= htmlspecialchars($activityTimeStr) ?></div>

        <div class="amount-wreath-row">
          <img src="assets/recharge/separate_decorative_amount_wreath_d0598f89.png" class="wreath-icon" alt="">
          <div class="total-amount-val" id="totalAmount">$0</div>
          <img src="assets/recharge/separate_decorative_amount_wreath_363e6a87.png" class="wreath-icon" alt="">
        </div>

        <div class="total-label">The total amount</div>
        <div class="info-desc">
          During the event, if you accumulatively recharge to the reward level, you can get the reward of that level.
        </div>
      </div>
    </div>

    <!-- Tiers Container (Dynamically rendered with Figma artworks) -->
    <div class="tiers-list" id="tiersContainer"></div>

    <!-- Activity Rules Card -->
    <div class="rules-card-wrap">
      <div class="rules-card">
        <div class="rules-title">Activity Rule:</div>
        <div class="rules-text">
          <p>1. The event follows an automatic monthly cycle, with each new period beginning automatically.</p>
          <p>2. Rewards are determined by the total USD amount recharged during the current month. Users can receive the
            reward corresponding to each qualifying tier, with each tier available to be claimed once per month.</p>
          <p>3. Swan Star reserves the final right to interpret and determine the implementation of this event.</p>
        </div>
      </div>
    </div>

  </div>

  <!-- Toast Notification -->
  <div class="toast-msg" id="toastMsg"></div>

  <!-- HD Vector SVG Fallbacks -->
  <svg style="display: none;">
    <defs>
      <linearGradient id="goldGrad" x1="0" y1="0" x2="1" y2="1">
        <stop offset="0%" stop-color="#fff4b8" />
        <stop offset="50%" stop-color="#f5ba42" />
        <stop offset="100%" stop-color="#a66e14" />
      </linearGradient>
      <linearGradient id="cyanGrad" x1="0" y1="0" x2="1" y2="1">
        <stop offset="0%" stop-color="#bbfaff" />
        <stop offset="60%" stop-color="#00d4ff" />
        <stop offset="100%" stop-color="#0066cc" />
      </linearGradient>
      <linearGradient id="purpleGrad" x1="0" y1="0" x2="1" y2="1">
        <stop offset="0%" stop-color="#f3d1ff" />
        <stop offset="60%" stop-color="#a855f7" />
        <stop offset="100%" stop-color="#581c87" />
      </linearGradient>

      <!-- Frame Fallback -->
      <g id="iconFrame">
        <circle cx="24" cy="24" r="18" fill="none" stroke="url(#goldGrad)" stroke-width="3" />
        <circle cx="24" cy="24" r="14" fill="none" stroke="url(#cyanGrad)" stroke-width="1.8" stroke-dasharray="4 2" />
      </g>
      <!-- Bubble Fallback -->
      <g id="iconBubble">
        <path d="M12 10 C8 10, 5 13, 5 18 C5 24, 10 28, 16 28 L14 34 L21 29 C24 29, 27 27, 27 23" fill="none"
          stroke="url(#purpleGrad)" stroke-width="3" stroke-linecap="round" />
        <circle cx="16" cy="19" r="2" fill="#fff" />
      </g>
      <!-- Coins Fallback -->
      <g id="iconCoins">
        <ellipse cx="24" cy="28" rx="14" ry="7" fill="#b36e05" stroke="#ffeaa7" stroke-width="1.5" />
        <ellipse cx="24" cy="22" rx="14" ry="7" fill="#f5ba42" stroke="#ffeaa7" stroke-width="1.5" />
        <ellipse cx="24" cy="16" rx="14" ry="7" fill="url(#goldGrad)" stroke="#fff5cc" stroke-width="1.5" />
        <text x="24" y="19" font-family="'Outfit', sans-serif" font-weight="900" font-size="9" fill="#593000"
          text-anchor="middle">$</text>
      </g>
      <!-- Vehicle Fallback -->
      <g id="iconVehicle">
        <path d="M8 26 L14 16 L34 16 L40 26 L42 29 L6 29 Z" fill="url(#cyanGrad)" stroke="#ffffff" stroke-width="1.2" />
        <circle cx="14" cy="29" r="4.5" fill="#111" stroke="#ffd066" stroke-width="1.5" />
        <circle cx="34" cy="29" r="4.5" fill="#111" stroke="#ffd066" stroke-width="1.5" />
      </g>
      <!-- Wings Fallback -->
      <g id="iconWings">
        <path d="M24 24 Q18 10, 4 12 Q12 22, 18 28 Q12 30, 8 36 Q18 36, 24 26 Z" fill="url(#goldGrad)" />
        <path d="M24 24 Q30 10, 44 12 Q36 22, 30 28 Q36 30, 40 36 Q30 36, 24 26 Z" fill="url(#goldGrad)" />
      </g>
      <!-- Yacht Fallback -->
      <g id="iconYacht">
        <path d="M6 30 L42 30 L36 36 L12 36 Z" fill="url(#cyanGrad)" stroke="#fff" stroke-width="1.2" />
        <path d="M14 30 L22 18 L32 18 L30 30 Z" fill="#ffffff" />
      </g>
      <!-- VIP Fallback -->
      <g id="iconVip">
        <path d="M24 8 L38 14 L34 32 L24 40 L14 32 L10 14 Z" fill="url(#goldGrad)" stroke="#fff5cc"
          stroke-width="1.5" />
        <text x="24" y="27" font-family="'Outfit', sans-serif" font-weight="900" font-size="11" fill="#4d2c00"
          text-anchor="middle">VIP</text>
      </g>
      <!-- Mount Fallback -->
      <g id="iconMount">
        <path d="M12 36 L18 20 L26 12 L36 12 L34 20 L28 26 L30 36 Z" fill="url(#purpleGrad)" stroke="#ffd066"
          stroke-width="1.5" />
      </g>
      <!-- Crown Fallback -->
      <g id="iconCrown">
        <polygon points="10,32 38,32 42,16 31,24 24,10 17,24 6,16" fill="url(#goldGrad)" stroke="#fff5cc"
          stroke-width="1.5" />
        <circle cx="24" cy="10" r="2.5" fill="#fff" />
      </g>
    </defs>
  </svg>

  <script>
    function isValidUserRef(val) {
      if (!val || typeof val !== "string") return false;
      var s = val.trim();
      if (!s || s === "{user_id}" || s === "0" || s.toLowerCase() === "null" || s.toLowerCase() === "undefined") return false;
      return /^[a-zA-Z0-9_\-\.]{1,64}$/.test(s);
    }

    var rawUserId = "<?= htmlspecialchars($userId, ENT_QUOTES) ?>";
    var currentUserId = isValidUserRef(rawUserId) ? rawUserId : "";
    if (!currentUserId) {
      try {
        var sp = new URLSearchParams(window.location.search);
        var qp = sp.get("user_id") || sp.get("uid") || sp.get("userId") || sp.get("id") || sp.get("vanity") || sp.get("unique_user_id") || "";
        if (isValidUserRef(qp)) {
          currentUserId = qp;
        }
      } catch (e) { }
    }

    // Attempt to query Flutter InAppWebView user ID if opened inside app without query parameters
    try {
      if ((!currentUserId || currentUserId === "") && window.flutter_inappwebview && window.flutter_inappwebview.callHandler) {
        window.flutter_inappwebview.callHandler("getUserId").then(function (uid) {
          if (isValidUserRef(String(uid))) {
            currentUserId = String(uid);
            loadData();
          }
        }).catch(function () { });
      }
    } catch (e) { }

    var rechargeData = null;

    // Toast utility
    function showToast(msg, duration) {
      var t = document.getElementById("toastMsg");
      if (!t) return;
      t.innerText = msg;
      t.classList.add("show");
      var d = duration || (msg && msg.length > 40 ? 4200 : 2800);
      if (window._toastTimer) clearTimeout(window._toastTimer);
      window._toastTimer = setTimeout(function () {
        t.classList.remove("show");
      }, d);
    }

    // Open Mobile Recharge Sheet
    function triggerRecharge() {
      try {
        if (window.flutter_inappwebview && window.flutter_inappwebview.callHandler) {
          window.flutter_inappwebview.callHandler("openRecharge", { user_id: currentUserId || "" });
          return;
        }
      } catch (e) { }
      showToast("Please open recharge in the mobile app");
    }

    // Icon SVG mapper (Fallback)
    function getIconSvg(type) {
      var id = "iconFrame";
      if (type === "bubble") id = "iconBubble";
      else if (type === "coins") id = "iconCoins";
      else if (type === "vehicle") id = "iconVehicle";
      else if (type === "wings") id = "iconWings";
      else if (type === "yacht") id = "iconYacht";
      else if (type === "vip") id = "iconVip";
      else if (type === "mount") id = "iconMount";
      else if (type === "crown") id = "iconCrown";

      return '<svg class="reward-svg" viewBox="0 0 48 48"><use href="#' + id + '"></use></svg>';
    }

    var inlineSvgaEntries = [];
    var inlineSvgaObserver = null;

    function cleanupInlineSvgaPlayers() {
      if (inlineSvgaObserver) {
        inlineSvgaObserver.disconnect();
        inlineSvgaObserver = null;
      }

      inlineSvgaEntries.forEach(function (entry) {
        if (!entry.player) return;
        try {
          entry.player.stopAnimation();
          entry.player.clear();
        } catch (e) { }
      });
      inlineSvgaEntries = [];
    }

    function loadInlineSvga(entry) {
      if (entry.loading || entry.loaded || !entry.element.isConnected) return;
      if (!window.SVGA || !window.SVGA.Player || !window.SVGA.Parser) return;

      entry.loading = true;

      try {
        var player = new SVGA.Player(entry.element);
        var parser = new SVGA.Parser(entry.element);
        player.setContentMode(entry.contentMode);
        player.setClipsToBounds(true);
        player.loops = 0;
        player.clearsAfterStop = false;
        parser.load(entry.url, function (videoItem) {
          if (!entry.element.isConnected) {
            try { player.clear(); } catch (e) { }
            return;
          }
          player.setVideoItem(videoItem);
          player.startAnimation();
          entry.player = player;
          entry.loaded = true;
          entry.loading = false;
          entry.element.classList.add("is-playing");
        }, function (err) {
          entry.loading = false;
          entry.element.querySelectorAll("canvas").forEach(function (canvas) { canvas.remove(); });
          console.warn("Inline SVGA parse error:", entry.url, err);
        });
      } catch (e) {
        entry.loading = false;
        entry.element.querySelectorAll("canvas").forEach(function (canvas) { canvas.remove(); });
        console.warn("Inline SVGA player error:", entry.url, e);
      }
    }

    function startInlineSvgaPlayers(root) {
      if (!root || window.matchMedia("(prefers-reduced-motion: reduce)").matches) return;

      var elements = root.querySelectorAll(".reward-svga[data-svga-url]");
      elements.forEach(function (element) {
        inlineSvgaEntries.push({
          element: element,
          url: element.getAttribute("data-svga-url") || "",
          contentMode: element.getAttribute("data-svga-mode") || "AspectFit",
          player: null,
          loading: false,
          loaded: false
        });
      });

      if (!("IntersectionObserver" in window)) {
        inlineSvgaEntries.forEach(loadInlineSvga);
        return;
      }

      inlineSvgaObserver = new IntersectionObserver(function (observations) {
        observations.forEach(function (observation) {
          var entry = inlineSvgaEntries.find(function (item) {
            return item.element === observation.target;
          });
          if (!entry) return;

          if (observation.isIntersecting) {
            if (!entry.loaded) {
              loadInlineSvga(entry);
            } else if (entry.player) {
              try { entry.player.startAnimation(); } catch (e) { }
              entry.element.classList.add("is-playing");
            }
          } else if (entry.player) {
            try { entry.player.pauseAnimation(); } catch (e) { }
          }
        });
      }, { rootMargin: "160px 0px", threshold: 0.01 });

      inlineSvgaEntries.forEach(function (entry) {
        inlineSvgaObserver.observe(entry.element);
      });
    }

    function escapeAttribute(value) {
      return String(value || "")
        .replace(/&/g, "&amp;")
        .replace(/"/g, "&quot;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;");
    }

    // Render tiers with their animations directly inside each reward card.
    function renderTiers(tiers, totalUsd) {
      var container = document.getElementById("tiersContainer");
      cleanupInlineSvgaPlayers();
      container.innerHTML = "";

      tiers.forEach(function (tier) {
        var card = document.createElement("div");
        card.className = "tier-card";

        var cardArt = tier.rewards.length <= 6
          ? "assets/recharge/empty_gold_teal_and_violet_reward_card_decora_d14ef6ea.png"
          : (tier.target_usd >= 5000
            ? "assets/recharge/empty_gold_teal_and_violet_reward_card_decora_94fd294a.png"
            : "assets/recharge/empty_gold_teal_and_violet_reward_card_decora_8ac39fea.png");
        card.style.setProperty("--card-art", "url('" + cardArt + "')");
        card.style.setProperty("--card-ratio", tier.rewards.length <= 6 ? "651 / 636" : "651 / 793");

        // Pill Header
        var pill = '<div class="tier-pill"><span>' + tier.label + '</span></div>';

        // Rewards Grid HTML with inline SVGA players and PNG loading fallbacks.
        var hasSingleLast = tier.rewards.length % 3 === 1;
        var gridHtml = '<div class="rewards-grid' + (hasSingleLast ? ' has-single-last' : '') + '">';
        tier.rewards.forEach(function (rw) {
          var label = rw.type === "medal" ? rw.name : (rw.days || rw.count || rw.name);
          var imageClass = rw.type === "medal" ? "medal-img" : "reward-img";
          var medalScore = "";
          if (rw.type === "medal") {
            var medalScoreValue = String(Math.max(0, parseInt(rw.level || tier.medal_level || tier.target_usd, 10) || 0));
            medalScore = '<span class="medal-score digits-' + medalScoreValue.length + '" aria-hidden="true">' + medalScoreValue + '</span>';
          }
          var svgaUrl = rw.svga && String(rw.svga).trim() !== '' ? String(rw.svga) : '';
          var imageUrl = rw.image && String(rw.image).trim() !== '' ? String(rw.image) : '';
          var rewardName = escapeAttribute(rw.name || "Reward");
          var svgaMode = ["vehicle", "mount", "yacht"].indexOf(rw.type) !== -1 ? "AspectFill" : "AspectFit";
          var iconContent = "";

          if (svgaUrl) {
            iconContent =
              '<div class="reward-svga" data-svga-url="' + escapeAttribute(svgaUrl) + '" data-svga-mode="' + svgaMode + '" role="img" aria-label="Animated ' + rewardName + '">' +
              (imageUrl ? '<img src="' + escapeAttribute(imageUrl) + '" class="reward-svga-poster" alt="">' : '') +
              '</div>';
          } else if (imageUrl) {
            iconContent =
              '<img src="' + escapeAttribute(imageUrl) + '" class="' + imageClass + '" alt="' + rewardName + '" onerror="this.style.display=&quot;none&quot;;this.nextElementSibling.style.display=&quot;flex&quot;;">' +
              '<div class="reward-svg-fallback" style="display:none;">' + getIconSvg(rw.type) + '</div>';
          } else {
            iconContent = getIconSvg(rw.type);
          }

          gridHtml +=
            '<div class="reward-box">' +
            '<div class="reward-icon-wrap">' + iconContent + medalScore + '</div>' +
            '<div class="reward-tag">' + label + '</div>' +
            '</div>';
        });
        gridHtml += '</div>';

        // Button State
        var btnClass = "receive-btn";
        var btnText = "receive";

        if (tier.is_claimed) {
          btnClass += " claimed";
          btnText = "received";
        } else if (tier.can_claim) {
          btnClass += " can-claim";
          btnText = "receive";
        } else {
          btnText = "receive";
        }

        var btnHtml =
          '<div class="action-btn-wrap">' +
          '<button class="' + btnClass + '" data-tier-id="' + tier.id + '">' + btnText + '</button>' +
          '</div>';

        card.innerHTML = pill + gridHtml + btnHtml;

        // Button Click Event
        var btn = card.querySelector("button");
        btn.onclick = function () {
          handleTierAction(tier);
        };

        container.appendChild(card);
      });

      startInlineSvgaPlayers(container);
    }

    // Handle Receive / Claim Button Click
    function handleTierAction(tier) {
      if (!isValidUserRef(currentUserId)) {
        showToast("Please open from the mobile app while logged in");
        triggerRecharge();
        return;
      }

      if (tier.is_claimed) {
        showToast("You have already claimed this tier for this month");
        return;
      }

      if (!tier.can_claim) {
        showToast("Total recharge has not reached $" + tier.target_usd + " yet");
        return;
      }

      // Submit Claim to Backend API
      fetch("cumulative_recharge_api.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({
          action: "claim",
          user_id: currentUserId,
          tier_id: tier.id
        })
      })
        .then(function (res) { return res.json(); })
        .then(function (data) {
          if (data.status === "success" && data.message) {
            showToast("🎉 " + data.message);
            loadData();
          } else {
            showToast(data.message || "Could not claim reward");
          }
        })
        .catch(function () {
          showToast("Network error. Please try again.");
        });
    }

    function updateHeaderUser(user) {
      var name = user && typeof user.name === "string" ? user.name.trim() : "";
      var profileUrl = user && typeof user.profile_url === "string" ? user.profile_url.trim() : "";
      var nameEl = document.getElementById("headerUserName");
      var imageEl = document.getElementById("userAvatarImage");
      var fallbackEl = document.getElementById("avatarFallback");

      name = name || "Guest";
      if (nameEl) {
        nameEl.innerText = name;
        nameEl.title = name;
      }
      if (fallbackEl) {
        fallbackEl.innerText = name.charAt(0).toUpperCase() || "G";
      }

      if (imageEl) {
        imageEl.onerror = function () {
          imageEl.hidden = true;
          if (fallbackEl) fallbackEl.hidden = false;
        };

        if (profileUrl) {
          if (fallbackEl) fallbackEl.hidden = true;
          imageEl.hidden = false;
          imageEl.src = profileUrl;
        } else {
          imageEl.hidden = true;
          imageEl.removeAttribute("src");
          if (fallbackEl) fallbackEl.hidden = false;
        }
      }
    }

    // Load Data from API
    function loadData() {
      var url = isValidUserRef(currentUserId)
        ? "cumulative_recharge_api.php?user_id=" + encodeURIComponent(currentUserId)
        : "cumulative_recharge_api.php";
      fetch(url)
        .then(function (res) { return res.json(); })
        .then(function (data) {
          if (data && data.status === "success") {
            rechargeData = data;
            if (data.user) {
              updateHeaderUser(data.user);
            }
            document.getElementById("totalAmount").innerText = "$" + (data.total_recharged_usd || 0);
            if (data.activity_time) {
              document.getElementById("activityTime").innerText = "Activity time: " + data.activity_time;
            }
            if (data.banner_audio_url && (!bgMusic || !bgMusic.src)) {
              if (!bgMusic) {
                bgMusic = document.createElement("audio");
                bgMusic.id = "bgMusic";
                bgMusic.loop = true;
                bgMusic.preload = "auto";
                bgMusic.playsInline = true;
                bgMusic.setAttribute("playsinline", "");
                bgMusic.setAttribute("webkit-playsinline", "");
                document.body.appendChild(bgMusic);
              }
              bgMusic.src = data.banner_audio_url;
              attemptPlayAudio();
              attachUnlockListeners();
            }
            renderTiers(data.tiers, data.total_recharged_usd || 0);
          }
        })
        .catch(function (e) {
          console.warn("Could not fetch remote API", e);
        });
    }

    // Dynamic Background Audio Loop (plays on repeat when landing on the page if dynamic music assigned)
    var bgMusic = document.getElementById("bgMusic");
    var isAudioActive = false;

    function attemptPlayAudio() {
      if (!bgMusic || !bgMusic.src) return;
      try {
        bgMusic.volume = 0.85;
        bgMusic.muted = false;

        var promise = bgMusic.play();
        if (promise !== undefined) {
          promise.then(function () {
            isAudioActive = true;
            detachUnlockListeners();
          }).catch(function () {
            // Blocked by browser autoplay policy - wait for user gesture
          });
        }
      } catch (e) {}
    }

    var unlockEvents = ["click", "touchstart", "touchend", "pointerdown", "mousedown", "keydown"];

    function onUserGesture() {
      if (!isAudioActive && bgMusic && bgMusic.src && bgMusic.paused) {
        attemptPlayAudio();
      }
    }

    function attachUnlockListeners() {
      if (!bgMusic || !bgMusic.src) return;
      unlockEvents.forEach(function (evt) {
        document.addEventListener(evt, onUserGesture, { capture: true, passive: true });
        window.addEventListener(evt, onUserGesture, { capture: true, passive: true });
      });
    }

    function detachUnlockListeners() {
      unlockEvents.forEach(function (evt) {
        document.removeEventListener(evt, onUserGesture, { capture: true });
        window.removeEventListener(evt, onUserGesture, { capture: true });
      });
    }

    if (bgMusic && bgMusic.src) {
      bgMusic.addEventListener("playing", function () {
        isAudioActive = true;
        detachUnlockListeners();
      });
      bgMusic.addEventListener("pause", function () {
        if (!document.hidden && !isAudioActive) {
          attachUnlockListeners();
        }
      });

      attachUnlockListeners();

      // Trigger immediate playback attempts upon landing
      attemptPlayAudio();
      if (document.readyState === "complete" || document.readyState === "interactive") {
        attemptPlayAudio();
      } else {
        document.addEventListener("DOMContentLoaded", attemptPlayAudio);
        window.addEventListener("load", attemptPlayAudio);
      }
      window.addEventListener("pageshow", attemptPlayAudio);

      // Continuous polling attempts on initial visit to ensure sound starts
      var initialAutoplayRetries = 0;
      var autoPlayTimer = setInterval(function () {
        initialAutoplayRetries++;
        if (bgMusic && !bgMusic.paused && isAudioActive) {
          clearInterval(autoPlayTimer);
        } else {
          attemptPlayAudio();
          if (initialAutoplayRetries >= 15) {
            clearInterval(autoPlayTimer);
          }
        }
      }, 200);

      // Resume when coming back to page / app focus
      document.addEventListener("visibilitychange", function () {
        if (document.hidden) {
          if (bgMusic && !bgMusic.paused) {
            bgMusic.pause();
          }
        } else {
          if (bgMusic && bgMusic.paused) {
            attemptPlayAudio();
          }
        }
      });
      window.addEventListener("focus", function () {
        if (bgMusic && bgMusic.paused) {
          attemptPlayAudio();
        }
      });
    }

    // Initial load
    loadData();
  </script>
</body>

</html>
