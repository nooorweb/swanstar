<?php
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-cache, must-revalidate');

// Gracefully read user parameter if provided (supports user_id, uid, userId, id, vanity, unique_user_id)
$rawUser = trim((string) ($_GET['user_id'] ?? $_GET['uid'] ?? $_GET['userId'] ?? $_GET['id'] ?? $_GET['vanity'] ?? $_GET['unique_user_id'] ?? ''));
if (preg_match('~^\{.*\}$~', $rawUser) || strcasecmp($rawUser, 'null') === 0 || strcasecmp($rawUser, 'undefined') === 0) {
    $rawUser = '';
}

$viewer = null;
if ($rawUser !== '') {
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
            require_once __DIR__ . '/unique_id_history_helpers.php';
            require_once __DIR__ . '/game_win_helper.php';
            if (isset($conn) && $conn instanceof mysqli && !$conn->connect_error) {
                $resolvedId = function_exists('unique_id_resolve_user_id') ? unique_id_resolve_user_id($conn, $rawUser) : 0;
                if ($resolvedId <= 0 && ctype_digit($rawUser)) {
                    $resolvedId = (int) $rawUser;
                }
                if ($resolvedId > 0) {
                    $viewer = game_win_fetch_user($conn, $resolvedId);
                }
            }
        } catch (Throwable $e) {
            $viewer = null;
        }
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
  <meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1,user-scalable=no,viewport-fit=cover">
  <meta name="theme-color" content="#07302c">
  <title>Game King</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
  <style>
    :root {
      --page: #171717;
      --surface: #07302c;
      --timer-text: #fff0b6;
      --score-text: #fff074;
      --period-active: #a3f5db;
      --period-active-text: #123c31;
      --period-idle: #1b514a;
      --period-idle-text: #a4c1bb;
    }

    * { box-sizing: border-box; }

    html, body {
      margin: 0;
      min-height: 100%;
      background: var(--page);
      font-family: Inter, Arial, sans-serif;
      -webkit-text-size-adjust: 100%;
    }

    body {
      display: flex;
      justify-content: center;
      color: #fff;
      overflow-x: hidden;
    }

    button { font: inherit; }

    .game-king {
      width: 100%;
      max-width: 400px;
      min-height: 100vh;
      padding: 0 0 calc(18px + env(safe-area-inset-bottom));
      background: var(--surface);
      overflow: hidden;
      position: relative;
    }

    /* Top Navigation Bar - Exact Love Star (StarChat) cumulative recharge specification */
    .top-nav {
      position: sticky;
      top: 0;
      z-index: 100;
      display: grid;
      grid-template-columns: minmax(0, 1fr) auto;
      align-items: center;
      min-height: 52px;
      padding: calc(8px + env(safe-area-inset-top)) 14px 8px;
      background: linear-gradient(180deg, rgba(7, 48, 44, 0.95), rgba(7, 48, 44, 0));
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
      color: var(--timer-text, #fff0b6);
      font-size: 16px;
      font-weight: 800;
      text-transform: uppercase;
      line-height: 1;
    }

    .hero {
      display: block;
      width: 100%;
      height: auto;
      user-select: none;
      -webkit-user-drag: none;
    }

    .countdown {
      display: flex;
      justify-content: center;
      gap: 14px;
      margin: 7px auto 0;
    }

    .counter {
      width: 61px;
      text-align: center;
      flex: 0 0 61px;
    }

    .counter-frame {
      position: relative;
      width: 61px;
      height: 55px;
      background: url('/assets/game-king/timer-frame.png') center / 61px 55px no-repeat;
    }

    .counter-value {
      position: absolute;
      inset: 0;
      display: flex;
      align-items: center;
      justify-content: center;
      padding-top: 1px;
      color: var(--timer-text);
      font-family: Inter, Arial, sans-serif;
      font-size: 20px;
      font-weight: 600;
      line-height: 1;
      font-variant-numeric: tabular-nums;
      text-shadow: 0 1px 4px rgba(0, 0, 0, .8);
    }

    .counter-label {
      margin-top: 2px;
      color: rgba(225, 244, 233, .88);
      font-size: 11px;
      font-weight: 400;
      line-height: 14px;
    }

    .main-tabs {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 9px;
      margin: 14px 10px 0;
    }

    .art-tab {
      min-width: 0;
      padding: 0;
      border: 0;
      background: transparent;
    }

    .art-tab img {
      display: block;
      width: 100%;
      height: auto;
    }

    .art-tab[aria-disabled="true"] { cursor: default; }

    .period-tabs {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 6px;
      margin: 6px 7px 0;
    }

    .period-tab {
      height: 26px;
      padding: 0 8px;
      border: 0;
      border-radius: 5px;
      color: var(--period-idle-text);
      background: var(--period-idle);
      font-size: 14px;
      font-weight: 400;
      line-height: 26px;
      cursor: pointer;
      -webkit-tap-highlight-color: transparent;
      transition: color .15s ease, background-color .15s ease;
    }

    .period-tab[aria-selected="true"] {
      color: var(--period-active-text);
      background: var(--period-active);
    }

    .period-tab:focus-visible {
      outline: 2px solid var(--score-text);
      outline-offset: 2px;
    }

    .winner-list {
      display: grid;
      gap: 10px;
      margin: 10px 6px 0;
    }

    .winner {
      position: relative;
      width: 100%;
      aspect-ratio: 374 / 78;
      background: url('/assets/game-king/winner-row.png') center / 100% 100% no-repeat;
      overflow: hidden;
    }

    .winner .winner-avatar,
    .winner .avatar-fallback {
      position: absolute;
      left: 25.13%;
      top: 19.23%;
      width: 11.23%;
      aspect-ratio: 1;
      border-radius: 50%;
    }

    .winner .winner-avatar {
      display: block;
      object-fit: cover;
      border: 1px solid rgba(255, 240, 182, .82);
      background: #071d1a;
    }

    .winner .avatar-fallback {
      display: flex;
      align-items: center;
      justify-content: center;
      color: var(--timer-text);
      background: radial-gradient(circle at 35% 30%, #1e7768, #071d1a 72%);
      border: 1px solid rgba(255, 240, 182, .82);
      font-size: clamp(11px, 3.4vw, 15px);
      font-weight: 600;
    }

    .winner .winner-avatar[hidden],
    .winner .avatar-fallback[hidden] { display: none; }

    .winner-name {
      position: absolute;
      left: 37.17%;
      top: 0;
      bottom: 0;
      width: 21.4%;
      display: flex;
      align-items: center;
      gap: 4px;
      min-width: 0;
      color: #f7f1d5;
      font-size: 12px;
      font-weight: 400;
      line-height: 1;
      white-space: nowrap;
    }

    .winner-name-text {
      overflow: hidden;
      text-overflow: ellipsis;
    }

    .winner-name::after {
      content: "";
      width: 2px;
      height: 9px;
      flex: 0 0 2px;
      border-radius: 2px;
      background: #ff303c;
      transform: skew(-8deg);
    }

    .winner-score {
      position: absolute;
      left: 57%;
      right: 13.5%;
      top: 0;
      bottom: 0;
      display: flex;
      align-items: center;
      justify-content: center;
      color: var(--score-text);
      font-family: Inter, Arial, sans-serif;
      font-size: 16px;
      font-weight: 400;
      line-height: 1;
      font-variant-numeric: tabular-nums;
      white-space: nowrap;
      text-shadow: 0 1px 4px rgba(0, 0, 0, .85);
    }

    .state-message {
      margin: 18px 8px;
      color: rgba(255, 240, 182, .8);
      font-size: 13px;
      line-height: 1.5;
      text-align: center;
    }

    .winner.is-loading { opacity: .68; }
    .winner.is-loading .winner-name-text,
    .winner.is-loading .winner-score { color: transparent; }

    @media (min-width: 401px) {
      .game-king { box-shadow: 0 0 34px rgba(0, 0, 0, .6); }
    }

    @media (prefers-reduced-motion: reduce) {
      .period-tab { transition: none; }
    }
  </style>
</head>
<body>
  <main class="game-king" aria-labelledby="page-title">
    <!-- Top Navigation -->
    <header class="top-nav">
      <div class="header-user-name" id="headerUserName"><?= htmlspecialchars($viewerName !== '' ? $viewerName : 'Guest') ?></div>
      <div class="user-avatar" aria-hidden="true">
        <span class="avatar-fallback" id="avatarFallback" <?= !empty($viewerProfile) ? 'hidden' : '' ?>><?= htmlspecialchars($viewerInitials) ?></span>
        <img id="userAvatarImage" src="<?= htmlspecialchars($viewerProfile) ?>" alt="" <?= empty($viewerProfile) ? 'hidden' : '' ?>>
      </div>
    </header>

    <div style="padding: 0 7px;">
    <img class="hero" src="/assets/game-king/hero.png" alt="Game King">

    <section class="countdown" aria-label="Time remaining this week">
      <div class="counter">
        <div class="counter-frame"><span class="counter-value" id="days">0</span></div>
        <div class="counter-label">Days</div>
      </div>
      <div class="counter">
        <div class="counter-frame"><span class="counter-value" id="hours">00</span></div>
        <div class="counter-label">Hours</div>
      </div>
      <div class="counter">
        <div class="counter-frame"><span class="counter-value" id="minutes">00</span></div>
        <div class="counter-label">Minutes</div>
      </div>
      <div class="counter">
        <div class="counter-frame"><span class="counter-value" id="seconds">00</span></div>
        <div class="counter-label">Seconds</div>
      </div>
    </section>

    <div class="main-tabs" role="tablist" aria-label="Game King sections">
      <button class="art-tab" type="button" role="tab" aria-selected="true" aria-label="Ranks">
        <img src="/assets/game-king/tab-ranks.png" alt="">
      </button>
      <button class="art-tab" type="button" role="tab" aria-selected="false" aria-disabled="true" aria-label="Rewards">
        <img src="/assets/game-king/tab-rewards.png" alt="">
      </button>
    </div>

    <div class="period-tabs" role="tablist" aria-label="Ranking period">
      <button class="period-tab" id="this-week-tab" type="button" role="tab" aria-selected="true" data-period="this_week">This week</button>
      <button class="period-tab" id="last-week-tab" type="button" role="tab" aria-selected="false" data-period="last_week">Last week</button>
    </div>

    <section class="winner-list" id="winner-list" aria-live="polite" aria-busy="true"></section>
    </div>
  </main>

  <template id="winner-template">
    <article class="winner">
      <div class="avatar-fallback" aria-hidden="true"></div>
      <img class="winner-avatar" alt="">
      <div class="winner-name"><span class="winner-name-text"></span></div>
      <div class="winner-score"></div>
    </article>
  </template>

  <script>
    (() => {
      'use strict';

      const rawUserFromPhp = <?= json_encode($rawUser) ?>;
      const params = new URLSearchParams(window.location.search);
      let userId = params.get('user_id') || params.get('uid') || params.get('userId') || params.get('id') || params.get('vanity') || params.get('unique_user_id') || rawUserFromPhp || '';
      if (userId === '{user_id}' || userId.toLowerCase() === 'null' || userId.toLowerCase() === 'undefined') {
        userId = '';
      }

      // Attempt to query Flutter InAppWebView user ID if opened inside app without query parameters
      try {
        if (!userId && window.flutter_inappwebview && window.flutter_inappwebview.callHandler) {
          window.flutter_inappwebview.callHandler('getUserId').then(function (uid) {
            if (uid && uid !== '0' && uid !== '{user_id}' && String(uid).toLowerCase() !== 'null') {
              userId = String(uid);
              loadWinners();
            }
          }).catch(function () {});
        }
      } catch (e) {}
      const list = document.getElementById('winner-list');
      const template = document.getElementById('winner-template');
      const periodTabs = Array.from(document.querySelectorAll('.period-tab'));
      let period = params.get('period') === 'last_week' ? 'last_week' : 'this_week';
      let countdownTarget = nextMonday();
      function nextMonday() {
        const now = new Date();
        const target = new Date(now);
        const daysUntilMonday = (8 - now.getDay()) % 7 || 7;
        target.setDate(now.getDate() + daysUntilMonday);
        target.setHours(0, 0, 0, 0);
        return target;
      }

      function setCountdownTarget(value) {
        if (!value) return;
        const parsed = new Date(String(value).replace(' ', 'T'));
        if (!Number.isNaN(parsed.getTime()) && parsed > new Date()) countdownTarget = parsed;
      }

      function updateCountdown() {
        let remaining = Math.max(0, countdownTarget.getTime() - Date.now());
        const days = Math.floor(remaining / 86400000);
        remaining -= days * 86400000;
        const hours = Math.floor(remaining / 3600000);
        remaining -= hours * 3600000;
        const minutes = Math.floor(remaining / 60000);
        remaining -= minutes * 60000;
        const seconds = Math.floor(remaining / 1000);
        document.getElementById('days').textContent = String(days);
        document.getElementById('hours').textContent = String(hours).padStart(2, '0');
        document.getElementById('minutes').textContent = String(minutes).padStart(2, '0');
        document.getElementById('seconds').textContent = String(seconds).padStart(2, '0');
      }

      function initials(name) {
        return String(name || 'U').trim().split(/\s+/).slice(0, 2).map(part => part.charAt(0)).join('').toUpperCase() || 'U';
      }

      function compactCoins(value) {
        const number = Number(value || 0);
        const units = [
          { value: 1e6, suffix: 'M' },
          { value: 1e3, suffix: 'K' }
        ];
        const unit = units.find(item => Math.abs(number) >= item.value);
        if (!unit) return String(Math.round(number));
        return (number / unit.value).toFixed(2).replace(/\.00$/, '') + unit.suffix;
      }

      function renderLoading() {
        list.replaceChildren();
        for (let index = 0; index < 6; index += 1) {
          const row = template.content.firstElementChild.cloneNode(true);
          row.classList.add('is-loading');
          row.querySelector('.avatar-fallback').textContent = '•';
          row.querySelector('.winner-name-text').textContent = 'Loading';
          row.querySelector('.winner-score').textContent = '0';
          row.querySelector('.winner-avatar').hidden = true;
          list.appendChild(row);
        }
        list.setAttribute('aria-busy', 'true');
      }

      function renderMessage(message) {
        list.replaceChildren();
        const state = document.createElement('p');
        state.className = 'state-message';
        state.textContent = message;
        list.appendChild(state);
        list.setAttribute('aria-busy', 'false');
      }

      function renderWinners(winners) {
        list.replaceChildren();
        if (!Array.isArray(winners) || winners.length === 0) {
          renderMessage(period === 'last_week' ? 'No winners recorded last week.' : 'No winners recorded this week.');
          return;
        }

        winners.slice(0, 50).forEach(winner => {
          const row = template.content.firstElementChild.cloneNode(true);
          const name = winner.user_name || 'User';
          const avatar = row.querySelector('.winner-avatar');
          const fallback = row.querySelector('.avatar-fallback');
          fallback.textContent = initials(name);
          row.querySelector('.winner-name-text').textContent = name;
          row.querySelector('.winner-score').textContent = compactCoins(winner.total_win_coins);
          row.setAttribute('aria-label', `Rank ${winner.rank}: ${name}, ${compactCoins(winner.total_win_coins)} coins won in ${winner.wins} winning rounds`);

          if (winner.profile_url) {
            avatar.src = winner.profile_url;
            avatar.alt = `${name} profile picture`;
            avatar.addEventListener('load', () => { fallback.hidden = true; }, { once: true });
            avatar.addEventListener('error', () => { avatar.hidden = true; fallback.hidden = false; }, { once: true });
          } else {
            avatar.hidden = true;
          }
          list.appendChild(row);
        });
        list.setAttribute('aria-busy', 'false');
      }

      function syncTabs() {
        periodTabs.forEach(tab => tab.setAttribute('aria-selected', String(tab.dataset.period === period)));
      }

      function updateHeaderUser(viewer) {
        const name = (viewer && (viewer.user_name || viewer.name || '') || '').trim();
        const profileUrl = (viewer && viewer.profile_url || '').trim();
        const nameEl = document.getElementById('headerUserName');
        const imageEl = document.getElementById('userAvatarImage');
        const fallbackEl = document.getElementById('avatarFallback');

        const displayName = name || 'Guest';
        if (nameEl) {
          nameEl.textContent = displayName;
          if (viewer && viewer.unique_user_id) {
            nameEl.title = displayName + ' (@' + viewer.unique_user_id + ')';
          } else {
            nameEl.title = displayName;
          }
        }
        if (fallbackEl) {
          fallbackEl.textContent = displayName.charAt(0).toUpperCase() || 'G';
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
            imageEl.removeAttribute('src');
            if (fallbackEl) fallbackEl.hidden = false;
          }
        }
      }
      const updateNavUser = updateHeaderUser;

      async function loadWinners() {
        syncTabs();
        if (!userId) {
          updateHeaderUser(null);
          renderMessage('A user ID is required to show your country ranking.');
          return;
        }
        renderLoading();
        try {
          const url = `/game_weekly_winners.php?user_id=${encodeURIComponent(userId)}&period=${encodeURIComponent(period)}&limit=50`;
          const response = await fetch(url, { headers: { Accept: 'application/json' }, cache: 'no-store' });
          const payload = await response.json();
          if (!response.ok || payload.status !== 'success') throw new Error(payload.message || 'Unable to load winners');
          if (payload.data && payload.data.viewer) {
            updateHeaderUser(payload.data.viewer);
          }
          if (period === 'this_week') setCountdownTarget(payload.data.ends_at);
          renderWinners(payload.data.winners);
        } catch (error) {
          renderMessage(error && error.message ? error.message : 'Unable to load winners.');
        }
      }

      periodTabs.forEach(tab => {
        tab.addEventListener('click', () => {
          if (period === tab.dataset.period) return;
          period = tab.dataset.period;
          loadWinners();
        });
      });

      syncTabs();
      updateCountdown();
      window.setInterval(updateCountdown, 1000);
      loadWinners();
    })();
  </script>
</body>
</html>
