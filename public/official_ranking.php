<?php
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-cache, must-revalidate');

$rawUser = '';
foreach (['user_id', 'userid', 'userId', 'uid', 'id', 'vanity', 'unique_user_id'] as $userKey) {
    if (!isset($_GET[$userKey])) {
        continue;
    }
    $candidate = trim((string) $_GET[$userKey]);
    if ($candidate === '' || $candidate === '0' || preg_match('~^\{.*\}$~', $candidate)
        || strcasecmp($candidate, 'null') === 0 || strcasecmp($candidate, 'undefined') === 0
    ) {
        continue;
    }
    $rawUser = $candidate;
    break;
}
$eventKey = trim((string) ($_GET['event_key'] ?? ''));
$scriptJsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE;

$initialPayload = null;
$configFile = __DIR__ . '/config.php';
$dbUp = false;
$probe = @fsockopen('127.0.0.1', 3306, $errno, $errstr, 0.1);
if ($probe) {
    fclose($probe);
    $dbUp = true;
} elseif (file_exists('/var/run/mysqld/mysqld.sock') || file_exists('/run/mysqld/mysqld.sock')) {
    $dbUp = true;
}

if ($dbUp && is_file($configFile)) {
    try {
        if (!defined('SKIP_SESSION')) {
            define('SKIP_SESSION', true);
        }
        if (!defined('SKIP_JSON_HEADER')) {
            define('SKIP_JSON_HEADER', true);
        }
        include_once $configFile;
        require_once __DIR__ . '/official_ranking_helper.php';
        if (isset($conn) && $conn instanceof mysqli && !$conn->connect_error) {
            $initialPayload = official_ranking_get_board_payload($conn, [
                'user_id' => $rawUser,
                'event_key' => $eventKey !== '' ? $eventKey : null,
                'page' => 1,
                'limit' => 50,
            ], false);
        }
    } catch (Throwable $e) {
        $initialPayload = null;
    }
}

$assetBase = '/assets/agency_pk';
$figmaBase = $assetBase . '/figma';
$heroImage = '/assets/official_ranking/palace_hero_official.png';
// config.php may send an API JSON header even when SKIP_JSON_HEADER is defined.
header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <meta name="theme-color" content="#0a1a39">
  <title>Official Ranking — Swan Star</title>
  <style>
    @font-face {
      font-family: 'Roboto';
      font-style: normal;
      font-weight: 400;
      font-display: swap;
      src: url("<?= $assetBase ?>/fonts/Roboto-Regular.woff2") format('woff2');
    }
    @font-face {
      font-family: 'Roboto';
      font-style: normal;
      font-weight: 500;
      font-display: swap;
      src: url("<?= $assetBase ?>/fonts/Roboto-Medium.woff2") format('woff2');
    }
    @font-face {
      font-family: 'Roboto';
      font-style: normal;
      font-weight: 700 900;
      font-display: swap;
      src: url("<?= $assetBase ?>/fonts/Roboto-Bold.woff2") format('woff2');
    }
    :root {
      --bg-navy: #0a1a39;
      --bg-deep: #06112f;
      --gold-text: #ffe39a;
      --gold-border: #dcc475;
      --rail-fill: #aa8750;
      --rail-border: #e9cc83;
    }

    * {
      box-sizing: border-box;
      margin: 0;
      padding: 0;
      -webkit-tap-highlight-color: transparent;
    }

    html, body {
      min-height: 100%;
      background: #060f24;
      color: #ffffff;
      font-family: 'Roboto', -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
      -webkit-text-size-adjust: 100%;
    }

    body {
      display: flex;
      justify-content: center;
      align-items: flex-start;
      overflow-x: hidden;
    }

    button {
      font: inherit;
      color: inherit;
      background: none;
      border: 0;
      cursor: pointer;
    }

    button:focus-visible {
      outline: 2px solid var(--gold-text);
      outline-offset: 3px;
    }

    [hidden] { display: none !important; }

    .board-notice {
      color: #ffe39a;
      font-size: 12px;
      text-align: center;
      line-height: 1.5;
      padding: 10px 6px 0;
    }

    .app-shell {
      width: 100%;
      max-width: 430px;
      min-height: 100vh;
      min-height: 100dvh;
      background: var(--bg-navy);
      position: relative;
      overflow-x: hidden;
      padding-bottom: calc(28px + env(safe-area-inset-bottom));
      box-shadow: 0 0 48px rgba(0, 0, 0, 0.45);
    }

    /* Slim Top Bar ABOVE Palace Banner */
    .top-bar {
      position: sticky;
      top: 0;
      z-index: 40;
      display: grid;
      grid-template-columns: 44px 1fr 44px;
      align-items: center;
      min-height: 46px;
      padding: calc(4px + env(safe-area-inset-top)) 8px 4px;
      background: linear-gradient(180deg, #07132c 0%, #091a3d 100%);
      border-bottom: 1px solid rgba(220, 196, 117, 0.22);
    }

    .back-btn {
      width: 36px;
      height: 36px;
      display: flex;
      align-items: center;
      justify-content: center;
      color: #ffe39a;
      font-size: 19px;
      line-height: 1;
      border-radius: 50%;
      transition: background 0.15s ease;
    }

    .back-btn:active {
      background: rgba(255, 227, 154, 0.14);
    }

    .top-title {
      text-align: center;
      font-size: 17px;
      font-weight: 500;
      letter-spacing: 0.2px;
      color: #f8e8be;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    /* Hero Palace Section */
    .hero-wrap {
      position: relative;
      width: 100%;
      aspect-ratio: 390 / 260;
      overflow: hidden;
      background: #06112f;
    }

    .hero-img {
      width: 100%;
      height: 100%;
      object-fit: cover;
      object-position: center bottom;
      display: block;
    }

    .rules-btn {
      position: absolute;
      right: -2px;
      top: 52%;
      z-index: 5;
      height: 28px;
      padding: 0 14px 0 14px;
      background: #07305c;
      border: 1px solid var(--gold-border);
      border-right: 0;
      border-radius: 14px 0 0 14px;
      color: #ffffff;
      font-size: 14px;
      font-weight: 400;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      box-shadow: 0 3px 10px rgba(0, 0, 0, 0.45);
      transition: transform 0.15s ease, filter 0.15s ease;
    }

    .rules-btn:active {
      transform: scale(0.96);
      filter: brightness(1.1);
    }

    /* Server-Synced Countdown Section */
    .countdown-band {
      position: relative;
      width: 100%;
      background: var(--bg-deep);
      padding: 0 16px 14px;
      display: flex;
      flex-direction: column;
      align-items: center;
    }

    .countdown-box {
      position: relative;
      width: 100%;
      max-width: 316px;
      aspect-ratio: 315.356 / 100.104;
      margin-top: -28px;
      z-index: 6;
      background: url("<?= $figmaBase ?>/countdown_box.png") center / 100% 100% no-repeat;
    }

    .cd-cell,
    .cd-label,
    .cd-colon {
      position: absolute;
      top: 50.8%;
      color: #ffffff;
      text-align: center;
      line-height: 1;
      font-variant-numeric: tabular-nums;
      transform: translateX(-50%);
      text-shadow: 0 1px 4px rgba(0, 0, 0, 0.55);
    }

    .cd-cell {
      font-size: clamp(17px, 4.9vw, 20px);
      font-weight: 500;
      width: 13.2%;
    }
    .cd-days-val { left: 12.48%; }
    .cd-hrs-val  { left: 43.95%; }
    .cd-min-val  { left: 65.68%; }
    .cd-sec-val  { left: 87.52%; }

    .cd-label {
      top: 54.4%;
      left: 27.25%;
      font-size: clamp(12px, 3.6vw, 14.5px);
      font-weight: 400;
      width: 13%;
    }

    .cd-colon {
      font-size: clamp(17px, 4.9vw, 20px);
      font-weight: 500;
      width: 5%;
    }
    .cd-colon-1 { left: 54.86%; }
    .cd-colon-2 { left: 76.89%; }

    .ended-pill {
      margin-top: 6px;
      padding: 4px 12px;
      border-radius: 999px;
      background: rgba(220, 196, 117, 0.14);
      border: 1px solid rgba(220, 196, 117, 0.55);
      color: var(--gold-text);
      font-size: 12px;
      font-weight: 500;
      letter-spacing: 0.3px;
    }

    .ended-pill[hidden] {
      display: none;
    }

    /* Navigation Tabs (Ranking / Reward) */
    .nav-tabs {
      display: flex;
      justify-content: center;
      align-items: center;
      gap: 11px;
      padding: 18px 20px 10px;
    }

    .nav-tab-btn {
      position: relative;
      flex: 1 1 0;
      max-width: 162px;
      aspect-ratio: 156.81 / 34.14;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 15.5px;
      font-weight: 500;
      color: #ffffff;
      transition: transform 0.15s ease, filter 0.15s ease;
    }

    .nav-tab-btn::before {
      content: "";
      position: absolute;
      inset: 0;
      background: url("<?= $figmaBase ?>/tab_ranking_blue.png") center / 100% 100% no-repeat;
      z-index: 0;
    }

    .nav-tab-btn.is-active {
      color: #14101b;
    }

    .nav-tab-btn.is-active::before {
      background-image: url("<?= $figmaBase ?>/tab_reward_gold.png");
    }

    .nav-tab-btn span {
      position: relative;
      z-index: 1;
      line-height: 1;
    }

    .nav-tab-btn:active {
      transform: scale(0.97);
    }

    /* Leaderboard Container */
    .board-section {
      padding: 0 11px;
    }

    .board-section[hidden],
    .reward-section[hidden] {
      display: none;
    }

    .board-top-ornament {
      width: 100%;
      display: block;
      height: auto;
      position: relative;
      z-index: 2;
      pointer-events: none;
    }

    .board-frame-body {
      position: relative;
      margin: -6px 3.5px 0;
      padding: 8px 11px 16px;
      min-height: 360px;
      border-left: 3.5px solid var(--rail-border);
      border-right: 3.5px solid var(--rail-border);
      box-shadow: inset 3px 0 0 var(--rail-fill), inset -3px 0 0 var(--rail-fill);
      background: linear-gradient(180deg, rgba(6, 17, 47, 0.35) 0%, rgba(10, 26, 57, 0) 100%);
    }

    .ranking-list {
      display: flex;
      flex-direction: column;
      gap: 10px;
    }

    /* Ranking Row Cards */
    .rank-row {
      position: relative;
      width: 100%;
      height: 60px;
      display: flex;
      align-items: center;
      padding: 0 14px 0 14px;
      background: url("<?= $figmaBase ?>/rank_row_std.png") center / 100% 100% no-repeat;
    }

    .rank-row.is-top1 {
      height: 75px;
      padding-top: 8px;
      background-image: url("<?= $figmaBase ?>/rank_row_1.png");
    }

    .rank-row.is-top2 {
      height: 75px;
      padding-top: 8px;
      background-image: url("<?= $figmaBase ?>/rank_row_2.png");
    }

    .rank-row.is-top3 {
      height: 75px;
      padding-top: 8px;
      background-image: url("<?= $figmaBase ?>/rank_row_3.png");
    }

    .rank-row-inner {
      width: 100%;
      display: flex;
      align-items: center;
      gap: 8px;
      min-width: 0;
    }

    .rank-pos-slot {
      width: 34px;
      flex: 0 0 34px;
      display: flex;
      align-items: center;
      justify-content: center;
    }

    .rank-circle {
      width: 31px;
      height: 31px;
      border-radius: 50%;
      background: #0e2744;
      border: 1px solid #506b8e;
      color: #ffffff;
      font-size: 13px;
      font-weight: 500;
      display: flex;
      align-items: center;
      justify-content: center;
      font-variant-numeric: tabular-nums;
    }

    .rank-row.is-top1 .rank-pos-slot,
    .rank-row.is-top2 .rank-pos-slot,
    .rank-row.is-top3 .rank-pos-slot {
      width: 36px;
      flex: 0 0 36px;
    }

    .rank-avatar {
      width: 39px;
      height: 39px;
      flex: 0 0 39px;
      border-radius: 50%;
      overflow: hidden;
      background: linear-gradient(135deg, #173b72, #071936);
      border: 1.5px solid rgba(233, 204, 131, 0.72);
      display: flex;
      align-items: center;
      justify-content: center;
      position: relative;
    }

    .rank-avatar img {
      width: 100%;
      height: 100%;
      object-fit: cover;
      display: block;
    }

    .rank-avatar-fallback {
      color: var(--gold-text);
      font-size: 15px;
      font-weight: 700;
      text-transform: uppercase;
    }

    .rank-identity {
      flex: 1 1 auto;
      min-width: 0;
      display: flex;
      flex-direction: column;
      justify-content: center;
      gap: 3px;
    }

    .rank-name-flag {
      min-width: 0;
      display: flex;
      align-items: center;
      gap: 6px;
    }

    .rank-official-name {
      min-width: 0;
      overflow: hidden;
      text-overflow: ellipsis;
      white-space: nowrap;
      color: #ffffff;
      font-size: 13.5px;
      font-weight: 400;
      line-height: 1.2;
    }

    .rank-role-row {
      display: flex;
      align-items: center;
      min-width: 0;
    }

    .rank-role-tag {
      display: inline-flex;
      align-items: center;
      padding: 1.5px 7px;
      border-radius: 999px;
      font-size: 10px;
      font-weight: 600;
      line-height: 1.15;
      letter-spacing: 0.25px;
      white-space: nowrap;
      border: 1px solid rgba(220, 196, 117, 0.5);
      background: rgba(14, 39, 68, 0.85);
      color: #ffe39a;
    }

    .rank-role-tag.role-manager {
      background: rgba(124, 58, 237, 0.32);
      border-color: rgba(196, 181, 253, 0.72);
      color: #ede9fe;
    }

    .rank-role-tag.role-assistant_manager {
      background: rgba(14, 165, 233, 0.26);
      border-color: rgba(125, 211, 252, 0.7);
      color: #e0f2fe;
    }

    .rank-role-tag.role-super_admin {
      background: rgba(245, 158, 11, 0.26);
      border-color: rgba(252, 211, 77, 0.75);
      color: #fef3c7;
    }

    .rank-role-tag.role-admin {
      background: rgba(16, 185, 129, 0.26);
      border-color: rgba(110, 231, 183, 0.7);
      color: #d1fae5;
    }

    .rank-role-tag.role-bd {
      background: rgba(59, 130, 246, 0.28);
      border-color: rgba(147, 197, 253, 0.72);
      color: #dbeafe;
    }

    .rank-flag {
      width: 17px;
      height: 12px;
      flex: 0 0 17px;
      border-radius: 2px;
      object-fit: cover;
      box-shadow: 0 0 0 1px rgba(255, 255, 255, 0.16);
      display: block;
    }

    .rank-score-gift {
      flex: 0 0 auto;
      display: flex;
      align-items: center;
      gap: 6px;
      margin-left: 4px;
    }

    .rank-coins {
      color: var(--gold-text);
      font-size: 14px;
      font-weight: 500;
      font-variant-numeric: tabular-nums;
      text-align: right;
      white-space: nowrap;
      max-width: 78px;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    .gift-btn {
      width: 28px;
      height: 28px;
      flex: 0 0 28px;
      display: flex;
      align-items: center;
      justify-content: center;
      border-radius: 6px;
      transition: transform 0.15s ease;
    }

    .gift-btn:active {
      transform: scale(0.9);
    }

    .gift-btn img {
      width: 18px;
      height: 18px;
      object-fit: contain;
      display: block;
    }

    .load-more-wrap {
      margin-top: 14px;
      display: flex;
      justify-content: center;
    }

    .load-more-btn {
      padding: 8px 22px;
      border-radius: 999px;
      background: #07305c;
      border: 1px solid var(--gold-border);
      color: var(--gold-text);
      font-size: 13px;
      font-weight: 500;
    }

    /* Loading / Empty / Error States */
    .state-box {
      padding: 44px 16px;
      text-align: center;
      color: #c5d3ee;
      font-size: 14px;
      line-height: 1.5;
    }

    .state-box strong {
      display: block;
      color: var(--gold-text);
      font-size: 15px;
      margin-bottom: 6px;
    }

    .retry-btn {
      margin-top: 12px;
      padding: 7px 18px;
      border-radius: 999px;
      background: #07305c;
      border: 1px solid var(--gold-border);
      color: #ffffff;
      font-size: 13px;
    }

    .skeleton-row {
      height: 62px;
      border-radius: 10px;
      background: linear-gradient(90deg, rgba(16, 40, 86, 0.7) 25%, rgba(30, 66, 130, 0.7) 50%, rgba(16, 40, 86, 0.7) 75%);
      background-size: 200% 100%;
      animation: shimmer 1.2s infinite linear;
    }

    @keyframes shimmer {
      0% { background-position: 200% 0; }
      100% { background-position: -200% 0; }
    }

    /* Reward Display Section & Ornate Reward Panel (ONLY iPhone 17 + 60M Coins) */
    .reward-section {
      padding: 8px 14px 20px;
    }

    .reward-ornate-panel {
      position: relative;
      width: 100%;
      aspect-ratio: 361 / 290;
      background: url("<?= $figmaBase ?>/reward_panel.png") center / 100% 100% no-repeat;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      padding: 48px 28px 26px;
    }

    .reward-pair-grid {
      width: 100%;
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 18px;
      align-items: center;
      justify-items: center;
    }

    .reward-tile {
      display: flex;
      flex-direction: column;
      align-items: center;
      gap: 8px;
      width: 100%;
    }

    .reward-art-box {
      width: 92px;
      height: 92px;
      border-radius: 16px;
      background: radial-gradient(circle at center, rgba(18, 60, 136, 0.55) 0%, rgba(5, 20, 48, 0.88) 100%);
      border: 1.5px solid rgba(233, 204, 131, 0.65);
      box-shadow: inset 0 0 14px rgba(34, 125, 249, 0.25), 0 4px 12px rgba(0, 0, 0, 0.45);
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 8px;
    }

    .reward-art-box img {
      width: 100%;
      height: 100%;
      object-fit: contain;
      display: block;
    }

    .reward-tile-label {
      color: #ffffff;
      font-size: 13.5px;
      font-weight: 500;
      text-align: center;
      line-height: 1.2;
      text-shadow: 0 1px 4px rgba(0, 0, 0, 0.65);
    }

    /* Modals (Rules & Gift Icon Reward Popup) */
    .modal-backdrop {
      position: fixed;
      inset: 0;
      z-index: 100;
      background: rgba(3, 9, 24, 0.78);
      backdrop-filter: blur(2px);
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 18px;
      opacity: 0;
      visibility: hidden;
      pointer-events: none;
      transition: opacity 0.18s ease;
    }

    .modal-backdrop.is-open {
      opacity: 1;
      visibility: visible;
      pointer-events: auto;
    }

    .rules-ornate-card {
      position: relative;
      width: 100%;
      max-width: 342px;
      aspect-ratio: 334.45 / 398.68;
      max-height: calc(100dvh - 36px);
      background: url("<?= $figmaBase ?>/rules_panel.png") center / 100% 100% no-repeat;
      display: flex;
      flex-direction: column;
      padding: 16px 24px 20px;
    }

    .rules-modal-title {
      text-align: center;
      font-size: 17px;
      font-weight: 500;
      color: #ffffff;
      line-height: 22px;
      margin-bottom: 18px;
      text-shadow: 0 1px 4px rgba(0, 0, 0, 0.65);
    }

    .rules-scroll {
      flex: 1 1 auto;
      min-height: 0;
      overflow-y: auto;
      -webkit-overflow-scrolling: touch;
      padding-right: 4px;
      display: flex;
      flex-direction: column;
      gap: 7px;
      color: #eef4ff;
      font-size: 12.6px;
      line-height: 1.42;
    }

    .rules-scroll p {
      margin: 0;
    }

    .modal-ok-wrap {
      margin-top: 12px;
      display: flex;
      justify-content: center;
    }

    .ok-ornate-btn {
      min-width: 146px;
      height: 38px;
      border-radius: 19px;
      background: linear-gradient(180deg, #fff4bd 0%, #ffe394 45%, #ffb743 100%);
      border: 2px solid #9f7024;
      box-shadow: 0 3px 10px rgba(0, 0, 0, 0.45), inset 0 1px 0 rgba(255, 255, 255, 0.7);
      color: #14101b;
      font-size: 15px;
      font-weight: 700;
      letter-spacing: 0.4px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
    }

    .reward-modal-card {
      width: 100%;
      max-width: 356px;
      display: flex;
      flex-direction: column;
      align-items: center;
      gap: 12px;
    }

    .reward-modal-card .reward-ornate-panel {
      aspect-ratio: 361 / 280;
    }

    @media (max-width: 375px) {
      .board-frame-body { padding-inline: 6px; }
      .rank-row { padding-inline: 10px; }
      .rank-row-inner { gap: 5px; }
      .rank-pos-slot,
      .rank-row.is-top1 .rank-pos-slot,
      .rank-row.is-top2 .rank-pos-slot,
      .rank-row.is-top3 .rank-pos-slot { width: 29px; flex-basis: 29px; }
      .rank-official-name, .rank-coins { font-size: 12px; }
      .rank-role-tag { font-size: 9.5px; padding: 1px 6px; }
      .rank-score-gift { gap: 3px; margin-left: 0; }
    }

    @media (prefers-reduced-motion: reduce) {
      *, *::before, *::after { animation: none !important; transition: none !important; }
    }
  </style>
</head>
<body>
  <main class="app-shell">
    <!-- Slim Header Above Banner -->
    <header class="top-bar">
      <button type="button" class="back-btn" id="backBtn" aria-label="Back">❮</button>
      <h1 class="top-title" id="pageTitle">Official Ranking</h1>
      <span aria-hidden="true"></span>
    </header>

    <!-- Palace Hero Banner -->
    <section class="hero-wrap">
      <img class="hero-img" src="<?= $heroImage ?>" alt="Official Ranking">
      <button type="button" class="rules-btn" id="rulesBtn">Rules</button>
    </section>

    <!-- Server-Synchronized Countdown -->
    <section class="countdown-band" aria-label="Event Timer">
      <div class="countdown-box">
        <span class="cd-cell cd-days-val" id="cdDays" aria-label="Days">00</span>
        <span class="cd-label">Days</span>
        <span class="cd-cell cd-hrs-val" id="cdHours" aria-label="Hours">00</span>
        <span class="cd-colon cd-colon-1">:</span>
        <span class="cd-cell cd-min-val" id="cdMinutes" aria-label="Minutes">00</span>
        <span class="cd-colon cd-colon-2">:</span>
        <span class="cd-cell cd-sec-val" id="cdSeconds" aria-label="Seconds">00</span>
      </div>
      <div class="ended-pill" id="endedBadge" role="status" hidden>Event Ended</div>
    </section>

    <!-- Ranking / Reward Navigation Buttons -->
    <nav class="nav-tabs" aria-label="Official Ranking Views">
      <button type="button" class="nav-tab-btn is-active" id="tabRanking" aria-pressed="true">
        <span>Ranking</span>
      </button>
      <button type="button" class="nav-tab-btn" id="tabReward" aria-pressed="false">
        <span>Reward</span>
      </button>
    </nav>

    <!-- Ranking View (Top 50 Global Officials) -->
    <section class="board-section" id="rankingSection">
      <img class="board-top-ornament" src="<?= $figmaBase ?>/leaderboard_top_ornament.png" alt="">
      <div class="board-frame-body">
        <div class="ranking-list" id="rankingList" aria-busy="true">
          <div class="skeleton-row"></div>
          <div class="skeleton-row"></div>
          <div class="skeleton-row"></div>
          <div class="skeleton-row"></div>
        </div>
        <p class="board-notice" id="boardNotice" role="status" hidden></p>
        <div class="load-more-wrap" id="loadMoreWrap" hidden>
          <button type="button" class="load-more-btn" id="loadMoreBtn">Load More</button>
        </div>
      </div>
    </section>

    <!-- Reward Tab View (Strictly ONLY iPhone 17 & 60M Coins) -->
    <section class="reward-section" id="rewardSection" hidden>
      <div class="reward-ornate-panel">
        <div class="reward-pair-grid">
          <div class="reward-tile">
            <div class="reward-art-box">
              <img src="<?= $assetBase ?>/reward_iphone17_official.png" alt="iPhone 17">
            </div>
            <div class="reward-tile-label" id="rewardTabItemName">iPhone 17</div>
          </div>
          <div class="reward-tile">
            <div class="reward-art-box">
              <img src="<?= $figmaBase ?>/reward_coins_60m.png" alt="60M Coins">
            </div>
            <div class="reward-tile-label" id="rewardTabCoinsLabel">60M</div>
          </div>
        </div>
      </div>
    </section>
  </main>

  <!-- Rules Modal (Ornate Golden Frame, 7 Official Rules, No Closing Clock Time) -->
  <div class="modal-backdrop" id="rulesModal" role="dialog" aria-modal="true" aria-labelledby="rulesModalTitle" aria-hidden="true">
    <div class="rules-ornate-card" onclick="event.stopPropagation()">
      <h2 class="rules-modal-title" id="rulesModalTitle">Rules</h2>
      <div class="rules-scroll" id="rulesList">
        <p>1. The Official Ranking Event runs from December 1, 2026 until January 1, 2027.</p>
        <p>2. Officials compete globally across all regions based on their work performance and total agency earnings.</p>
        <p>3. The leaderboard displays the top 50 officials globally during the event period.</p>
        <p>4. Only the highest-ranked official globally reaching $35,000 in eligible earnings during the event qualifies for the rewards.</p>
        <p>5. The event rewards include an iPhone 17 and 60 million coins.</p>
        <p>6. Only successful and verified transactions completed during the event period will be considered.</p>
        <p>7. The platform reserves the right to verify event results and make final reward decisions.</p>
      </div>
      <div class="modal-ok-wrap">
        <button type="button" class="ok-ornate-btn" id="rulesOkBtn">OK</button>
      </div>
    </div>
  </div>

  <!-- Gift Icon Reward Modal (Strictly ONLY iPhone 17 & 60M Coins) -->
  <div class="modal-backdrop" id="rewardModal" role="dialog" aria-modal="true" aria-label="Event Reward" aria-hidden="true">
    <div class="reward-modal-card" onclick="event.stopPropagation()">
      <div class="reward-ornate-panel">
        <div class="reward-pair-grid">
          <div class="reward-tile">
            <div class="reward-art-box">
              <img src="<?= $assetBase ?>/reward_iphone17_official.png" alt="iPhone 17">
            </div>
            <div class="reward-tile-label" id="rewardModalItemName">iPhone 17</div>
          </div>
          <div class="reward-tile">
            <div class="reward-art-box">
              <img src="<?= $figmaBase ?>/reward_coins_60m.png" alt="60M Coins">
            </div>
            <div class="reward-tile-label" id="rewardModalCoinsLabel">60M</div>
          </div>
        </div>
      </div>
      <button type="button" class="ok-ornate-btn" id="rewardModalOkBtn">OK</button>
    </div>
  </div>

  <script>
  (function () {
    const ASSET_BASE = <?= json_encode($assetBase, $scriptJsonFlags) ?>;
    const FIGMA_BASE = <?= json_encode($figmaBase, $scriptJsonFlags) ?>;
    const INITIAL_PAYLOAD = <?= $initialPayload ? json_encode($initialPayload, $scriptJsonFlags) : 'null' ?>;
    const EVENT_KEY = <?= json_encode($eventKey, $scriptJsonFlags) ?>;

    const TOP_OFFICIALS_LIMIT = 50;
    let userId = <?= json_encode($rawUser, $scriptJsonFlags) ?>;
    if (!userId) {
      try {
        const sp = new URLSearchParams(window.location.search);
        const keys = ['user_id', 'userid', 'userId', 'uid', 'id', 'vanity', 'unique_user_id'];
        for (let i = 0; i < keys.length; i++) {
          const val = String(sp.get(keys[i]) || '').trim();
          if (val && val !== '0' && !/^\{.*\}$/.test(val) && !/^(null|undefined)$/i.test(val)) {
            userId = val;
            break;
          }
        }
      } catch (e) {}
    }

    let currentPage = 1;
    let currentRows = [];
    let hasMore = false;
    let isLoading = false;
    let pendingRefresh = false;

    // Server-synced countdown state
    let serverRemainingSec = 0;
    let serverElapsedSec = 0;
    let eventOngoing = false;
    let eventRunning = false;
    let syncLocalMs = performance.now();
    let clockReady = false;
    let eventEnded = false;
    let eventFrozen = false;
    let endReloadTriggered = false;

    const cdDaysEl = document.getElementById('cdDays');
    const cdHoursEl = document.getElementById('cdHours');
    const cdMinutesEl = document.getElementById('cdMinutes');
    const cdSecondsEl = document.getElementById('cdSeconds');
    const endedBadgeEl = document.getElementById('endedBadge');

    const tabRanking = document.getElementById('tabRanking');
    const tabReward = document.getElementById('tabReward');
    const rankingSection = document.getElementById('rankingSection');
    const rewardSection = document.getElementById('rewardSection');
    const rankingListEl = document.getElementById('rankingList');
    const boardNotice = document.getElementById('boardNotice');
    const loadMoreWrap = document.getElementById('loadMoreWrap');
    const loadMoreBtn = document.getElementById('loadMoreBtn');

    const rulesBtn = document.getElementById('rulesBtn');
    const rulesModal = document.getElementById('rulesModal');
    const rulesOkBtn = document.getElementById('rulesOkBtn');
    const rewardModal = document.getElementById('rewardModal');
    const rewardModalOkBtn = document.getElementById('rewardModalOkBtn');

    function escapeHtml(str) {
      return String(str ?? '').replace(/[&<>"']/g, function (ch) {
        return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]);
      });
    }

    function pad2(num) {
      return String(Math.max(0, Math.floor(num))).padStart(2, '0');
    }

    function applyServerClock(secondsRemaining, isEnded, isFrozen, status, isOngoing = false, secondsElapsed = 0) {
      eventOngoing = Boolean(isOngoing);
      eventRunning = status === 'active';
      serverElapsedSec = Math.max(0, Number(secondsElapsed) || 0);
      serverRemainingSec = Math.max(0, Number(secondsRemaining) || 0);
      syncLocalMs = performance.now();
      clockReady = true;
      eventEnded = Boolean(isEnded) || (!eventOngoing && serverRemainingSec <= 0);
      eventFrozen = Boolean(isFrozen);
      endedBadgeEl.textContent = eventEnded
        ? (eventFrozen ? 'Event Ended — Final Rankings Frozen' : 'Event Ended')
        : (status === 'upcoming' ? 'Event Starts Soon' : (eventRunning ? (eventOngoing ? 'Time since event started' : 'Time remaining') : 'Event Paused'));
      endedBadgeEl.hidden = false;
      renderCountdown();
    }

    function renderCountdown() {
      if (!clockReady) return;
      const elapsedSec = Math.max(0, Math.floor((performance.now() - syncLocalMs) / 1000));
      const rem = eventOngoing
        ? serverElapsedSec + (eventRunning ? elapsedSec : 0)
        : (eventEnded ? 0 : Math.max(0, serverRemainingSec - elapsedSec));

      const days = Math.floor(rem / 86400);
      const hours = Math.floor((rem % 86400) / 3600);
      const minutes = Math.floor((rem % 3600) / 60);
      const seconds = Math.floor(rem % 60);

      cdDaysEl.textContent = pad2(days);
      cdHoursEl.textContent = pad2(hours);
      cdMinutesEl.textContent = pad2(minutes);
      cdSecondsEl.textContent = pad2(seconds);

      if (!eventOngoing && rem <= 0) {
        endedBadgeEl.hidden = false;
        if (!eventEnded && !endReloadTriggered) {
          eventEnded = true;
          endReloadTriggered = true;
          endedBadgeEl.textContent = 'Event Ended';
          requestBoardRefresh();
        }
      }
    }

    setInterval(renderCountdown, 1000);

    async function resyncServerTime() {
      try {
        const qs = new URLSearchParams({ action: 'time' });
        if (EVENT_KEY) qs.set('event_key', EVENT_KEY);
        const res = await fetch('official_ranking_api.php?' + qs, { cache: 'no-store' });
        if (!res.ok) return;
        const data = await res.json();
        if (data && data.success) {
          const wasEnded = eventEnded;
          applyServerClock(data.seconds_remaining, data.is_ended, data.is_frozen, data.event_status, data.is_ongoing, data.seconds_elapsed);
          if ((!wasEnded && eventEnded) || (eventEnded && !eventFrozen)) requestBoardRefresh();
        }
      } catch (e) {}
    }

    setInterval(resyncServerTime, 30000);
    document.addEventListener('visibilitychange', function () {
      if (!document.hidden) {
        resyncServerTime();
        requestBoardRefresh();
      }
    });

    // Back button (supports Flutter InAppWebView & standard browser history)
    document.getElementById('backBtn').addEventListener('click', function () {
      try {
        if (window.flutter_inappwebview && window.flutter_inappwebview.callHandler) {
          Promise.resolve(window.flutter_inappwebview.callHandler('closeWebView')).catch(function () {
            if (window.history.length > 1) window.history.back();
          });
          return;
        }
      } catch (e) {}
      if (window.history.length > 1) {
        window.history.back();
      }
    });

    // Tab navigation
    function switchTab(mode) {
      const isReward = mode === 'reward';
      tabRanking.classList.toggle('is-active', !isReward);
      tabRanking.setAttribute('aria-pressed', isReward ? 'false' : 'true');
      tabReward.classList.toggle('is-active', isReward);
      tabReward.setAttribute('aria-pressed', isReward ? 'true' : 'false');
      rankingSection.hidden = isReward;
      rewardSection.hidden = !isReward;
    }

    tabRanking.addEventListener('click', function () { switchTab('ranking'); });
    tabReward.addEventListener('click', function () { switchTab('reward'); });

    // Modals
    let modalTrigger = null;
    function openModal(el) {
      modalTrigger = document.activeElement;
      el.classList.add('is-open');
      el.setAttribute('aria-hidden', 'false');
      document.body.style.overflow = 'hidden';
      document.querySelector('.app-shell').inert = true;
      el.querySelector('button').focus();
    }
    function closeModal(el) {
      if (!el.classList.contains('is-open')) return;
      el.classList.remove('is-open');
      el.setAttribute('aria-hidden', 'true');
      document.body.style.overflow = '';
      document.querySelector('.app-shell').inert = false;
      if (modalTrigger && document.contains(modalTrigger)) modalTrigger.focus();
    }

    rulesBtn.addEventListener('click', function () { openModal(rulesModal); });
    rulesOkBtn.addEventListener('click', function () { closeModal(rulesModal); });
    rulesModal.addEventListener('click', function () { closeModal(rulesModal); });

    rewardModalOkBtn.addEventListener('click', function () { closeModal(rewardModal); });
    rewardModal.addEventListener('click', function () { closeModal(rewardModal); });

    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') {
        closeModal(rulesModal);
        closeModal(rewardModal);
      }
      if (e.key === 'Tab') {
        const modal = document.querySelector('.modal-backdrop.is-open');
        if (modal) {
          e.preventDefault();
          modal.querySelector('button').focus();
        }
      }
    });

    function flagSrcForCode(code) {
      const iso = String(code || '').trim().toLowerCase().replace(/[^a-z]/g, '');
      if (iso.length === 2) {
        return ASSET_BASE + '/flags/' + iso + '.svg';
      }
      return ASSET_BASE + '/flags/xx.svg';
    }

    function renderRules(rules) {
      if (!Array.isArray(rules) || rules.length === 0) return;
      const listEl = document.getElementById('rulesList');
      listEl.innerHTML = rules.map(function (line) {
        return '<p>' + escapeHtml(line) + '</p>';
      }).join('');
    }

    function renderRewardMetadata(reward) {
      if (!reward) return;
      const itemName = reward.item_name || 'iPhone 17';
      const coinsLabel = reward.coins_formatted || '60M';
      document.getElementById('rewardTabItemName').textContent = itemName;
      document.getElementById('rewardTabCoinsLabel').textContent = coinsLabel;
      document.getElementById('rewardModalItemName').textContent = itemName;
      document.getElementById('rewardModalCoinsLabel').textContent = coinsLabel;
    }

    function roleTagMeta(roleKey) {
      const key = String(roleKey || '').trim().toLowerCase();
      const map = {
        manager: 'Manager',
        assistant_manager: 'Assistant Manager',
        super_admin: 'Super Admin',
        admin: 'Admin',
        bd: 'BD'
      };
      const label = map[key] || (key ? key.replace(/_/g, ' ').replace(/\b\w/g, function (c) { return c.toUpperCase(); }) : '');
      return { key: key.replace(/[^a-z_]/g, ''), label: label };
    }

    function renderRows(rows) {
      if (!Array.isArray(rows) || rows.length === 0) {
        rankingListEl.innerHTML =
          '<div class="state-box">' +
            '<strong>No Officials Ranked Yet</strong>' +
            '<span>No officials have recorded eligible performance for this event yet.</span>' +
          '</div>';
        loadMoreWrap.hidden = true;
        return;
      }

      rankingListEl.innerHTML = rows.map(function (row) {
        const rank = Number(row.rank || 0);
        const rowClass = rank === 1 ? 'is-top1' : (rank === 2 ? 'is-top2' : (rank === 3 ? 'is-top3' : ''));
        const name = String(row.official_name || 'Official');
        const initial = name.trim().charAt(0).toUpperCase() || 'O';
        const avatarUrl = String(row.official_avatar_url || '').trim();
        const flagSrc = flagSrcForCode(row.country_code);
        const coinsFmt = String(row.eligible_usd_formatted || (row.eligible_usd != null ? ('$' + Number(row.eligible_usd).toLocaleString(undefined, { maximumFractionDigits: 2 })) : '0'));
        const coinsExact = String(row.eligible_usd != null ? row.eligible_usd : '0');
        const roleMeta = roleTagMeta(row.primary_role);

        const posHtml = rank <= 3
          ? '<span aria-label="Rank ' + rank + '"></span>'
          : '<span class="rank-circle">' + rank + '</span>';

        const avatarHtml = avatarUrl !== ''
          ? '<img src="' + escapeHtml(avatarUrl) + '" alt="' + escapeHtml(name) + '" onerror="this.hidden=true;this.nextElementSibling.hidden=false;">' +
            '<span class="rank-avatar-fallback" hidden>' + escapeHtml(initial) + '</span>'
          : '<span class="rank-avatar-fallback">' + escapeHtml(initial) + '</span>';

        const roleHtml = roleMeta.label
          ? '<div class="rank-role-row"><span class="rank-role-tag' + (roleMeta.key ? ' role-' + escapeHtml(roleMeta.key) : '') + '">' + escapeHtml(roleMeta.label) + '</span></div>'
          : '';

        return (
          '<article class="rank-row ' + rowClass + '" data-official-id="' + Number(row.official_user_id || 0) + '">' +
            '<div class="rank-row-inner">' +
              '<div class="rank-pos-slot">' + posHtml + '</div>' +
              '<div class="rank-avatar">' + avatarHtml + '</div>' +
              '<div class="rank-identity">' +
                '<div class="rank-name-flag">' +
                  '<span class="rank-official-name" title="' + escapeHtml(name) + '">' + escapeHtml(name) + '</span>' +
                  '<img class="rank-flag" src="' + escapeHtml(flagSrc) + '" alt="' + escapeHtml(row.country_code || '') + '" onerror="this.onerror=null;this.src=\'' + ASSET_BASE + '/flags/xx.svg\'">' +
                '</div>' +
                roleHtml +
              '</div>' +
              '<div class="rank-score-gift">' +
                '<span class="rank-coins" title="' + escapeHtml(coinsExact) + '">' + escapeHtml(coinsFmt) + '</span>' +
                '<button type="button" class="gift-btn" aria-label="View Event Reward">' +
                  '<img src="' + FIGMA_BASE + '/gift_icon.svg" alt="Reward">' +
                '</button>' +
              '</div>' +
            '</div>' +
          '</article>'
        );
      }).join('');

      loadMoreWrap.hidden = !hasMore;
    }

    // Delegated click handler on gift icon -> opens ONLY iPhone 17 + 60M Coins modal
    rankingListEl.addEventListener('click', function (e) {
      const btn = e.target.closest('.gift-btn');
      if (btn) {
        openModal(rewardModal);
      }
    });

    function applyBoardPayload(payload, append) {
      if (!payload || !payload.success) return;
      if (payload.event) {
        if (payload.event.title) {
          document.getElementById('pageTitle').textContent = payload.event.title;
        }
        applyServerClock(payload.event.seconds_remaining, payload.event.is_ended, payload.event.is_frozen, payload.event.status, payload.event.is_ongoing, payload.event.seconds_elapsed);
      }
      if (payload.rules) {
        renderRules(payload.rules);
      }
      if (payload.reward) {
        renderRewardMetadata(payload.reward);
      }

      const incoming = Array.isArray(payload.rankings) ? payload.rankings : [];
      currentRows = incoming.slice(0, TOP_OFFICIALS_LIMIT);
      hasMore = false;
      renderRows(currentRows);
    }

    function requestBoardRefresh() {
      if (isLoading) { pendingRefresh = true; return; }
      loadBoard(1, false);
    }

    async function loadBoard(page, append) {
      if (isLoading) return;
      isLoading = true;
      const requestedUserId = userId;
      rankingListEl.setAttribute('aria-busy', 'true');
      loadMoreBtn.disabled = true;
      loadMoreBtn.textContent = 'Loading…';
      boardNotice.hidden = true;
      if (!append && currentRows.length === 0) {
        rankingListEl.innerHTML =
          '<div class="skeleton-row"></div>' +
          '<div class="skeleton-row"></div>' +
          '<div class="skeleton-row"></div>' +
          '<div class="skeleton-row"></div>';
      }
      try {
        const qs = new URLSearchParams({
          action: 'board',
          page: '1',
          limit: String(TOP_OFFICIALS_LIMIT)
        });
        if (requestedUserId) qs.set('user_id', requestedUserId);
        if (EVENT_KEY) qs.set('event_key', EVENT_KEY);

        const res = await fetch('official_ranking_api.php?' + qs.toString(), {
          headers: { 'Accept': 'application/json' },
          cache: 'no-store'
        });
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const data = await res.json();
        if (!data || !data.success) throw new Error((data && data.message) || 'API Error');
        if (requestedUserId !== userId) { pendingRefresh = true; return; }
        currentPage = page;
        applyBoardPayload(data, append);
      } catch (err) {
        boardNotice.hidden = false;
        boardNotice.textContent = append ? 'Could not load more officials. Tap Load More to retry.' : 'Could not refresh rankings. Please try again.';
        if (!append && currentRows.length === 0) {
          rankingListEl.innerHTML =
            '<div class="state-box">' +
              '<strong>Unable to Load Rankings</strong>' +
              '<span>Please check your connection and try again.</span><br>' +
              '<button type="button" class="retry-btn" id="retryBoardBtn">Retry</button>' +
            '</div>';
          const retryBtn = document.getElementById('retryBoardBtn');
          if (retryBtn) {
            retryBtn.addEventListener('click', function () { loadBoard(1, false); });
          }
        }
      } finally {
        isLoading = false;
        rankingListEl.setAttribute('aria-busy', 'false');
        loadMoreBtn.disabled = false;
        loadMoreBtn.textContent = 'Load More';
        if (pendingRefresh) { pendingRefresh = false; requestBoardRefresh(); }
      }
    }

    loadMoreBtn.addEventListener('click', function () {
      if (hasMore && !isLoading) {
        loadBoard(currentPage + 1, true);
      }
    });

    setInterval(function () {
      if (!document.hidden && !eventFrozen && !document.querySelector('.modal-backdrop.is-open')) requestBoardRefresh();
    }, 60000);

    // Render server-preloaded state immediately if available, then live sync
    if (INITIAL_PAYLOAD && INITIAL_PAYLOAD.success) {
      applyBoardPayload(INITIAL_PAYLOAD, false);
      rankingListEl.setAttribute('aria-busy', 'false');
    } else {
      loadBoard(1, false);
    }

    // Flutter InAppWebView user_id bridge if opened without query param
    let bridgePending = false;
    function resolveBridgeUser() {
      if (userId || bridgePending || !window.flutter_inappwebview || !window.flutter_inappwebview.callHandler) return;
      bridgePending = true;
      Promise.resolve(window.flutter_inappwebview.callHandler('getUserId')).then(function (uid) {
        const value = String(uid ?? '').trim();
        if (value && value !== '0' && !/^\{.*\}$/.test(value) && !/^(null|undefined)$/i.test(value)) {
          userId = value;
          currentRows = [];
          requestBoardRefresh();
        }
      }).catch(function () {}).finally(function () { bridgePending = false; });
    }
    window.addEventListener('flutterInAppWebViewPlatformReady', resolveBridgeUser);
    try { resolveBridgeUser(); } catch (e) { bridgePending = false; }
  })();
  </script>
</body>
</html>
