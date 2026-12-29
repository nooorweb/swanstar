<?php
header('Cache-Control: no-store');

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/unique_id_history_helpers.php';
require_once __DIR__ . '/referral_apply_helper.php';
require_once __DIR__ . '/invite_income_helper.php';

$rawUser = trim((string) ($_GET['user_id'] ?? $_GET['uid'] ?? $_GET['userId'] ?? $_GET['id'] ?? $_POST['user_id'] ?? $_POST['uid'] ?? ''));
$userId = referral_resolve_user_id($conn, $rawUser);
$action = strtolower(trim((string) ($_GET['action'] ?? $_POST['action'] ?? '')));

if ($action === 'claim') {
    header('Content-Type: application/json; charset=utf-8');
    $type = strtolower(trim((string) ($_POST['type'] ?? $_GET['type'] ?? '')));
    $rewardDate = trim((string) ($_POST['date'] ?? $_GET['date'] ?? ''));
    $done = invite_income_claim($conn, $userId, $type, $rewardDate);
    echo json_encode([
        'status' => !empty($done['ok']) ? 'success' : 'error',
        'message' => $done['message'],
        'coins' => (int) ($done['coins'] ?? 0),
    ]);
    exit;
}

if ($action === 'apply_code') {
    header('Content-Type: application/json; charset=utf-8');
    $codeIn = trim((string) ($_POST['code'] ?? $_POST['invite_code'] ?? ''));
    if ($userId <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Open this page from the app']);
        exit;
    }
    $done = referral_apply_code($conn, $userId, $codeIn);
    echo json_encode([
        'status' => !empty($done['ok']) ? 'success' : 'error',
        'message' => $done['message'] ?? 'Could not add the code',
    ]);
    exit;
}

header('Content-Type: text/html; charset=utf-8');
$data = invite_income_load($conn, $userId);
$code = (string) $data['code'];
$inviter = $data['inviter'];
$game = $data['game'];
$recharge = $data['recharge'];
$friends = $data['friends'];
$claimed = $data['claimed'];

function invite_h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function invite_panel(string $kind, array $period, bool $claimed, string $dayLabel): string
{
    $noun = $kind === 'recharge' ? 'recharge' : 'game';
    $history = is_array($period['history'] ?? null) ? $period['history'] : [];
    $days = '';
    foreach ($history as $day) {
        $canClaim = !empty($day['can_claim']);
        $isClaimed = !empty($day['claimed']);
        $disabled = $canClaim ? '' : ' disabled';
        if ($isClaimed) {
            $button = 'Collected';
        } elseif (($day['label'] ?? '') === 'Today') {
            $button = 'Midnight';
        } elseif ($canClaim) {
            $button = 'Done';
        } else {
            $button = 'Done';
        }
        $days .= '
          <div class="day-row">
            <div>
              <div class="reward-label">' . invite_h((string) ($day['label'] ?? '')) . ' ' . $noun . ' reward</div>
              <div class="reward-value"><i class="coin"></i> ' . invite_h((string) ($day['formula'] ?? '0')) . '</div>
            </div>
            <button class="done" type="button" data-claim="' . $kind . '" data-date="' . invite_h((string) ($day['date'] ?? '')) . '"' . $disabled . '>' . $button . '</button>
          </div>';
    }
    return '
      <section class="panel" data-panel="' . $kind . '">
        <div class="stat-card">
          <div class="stat-line">
            <span>Invited friends today\'s ' . ($kind === 'game' ? 'winning' : $noun) . ':</span>
            <strong><i class="coin"></i> ' . number_format((int) $period['today']) . '</strong>
          </div>
          <div class="bar"><span style="width:' . invite_h($period['progress']) . '%"></span></div>
          <div class="tiers">
            <span><i class="coin"></i> 0(0.1%)</span>
            <span><i class="coin"></i> 100,000,000(0.1%)</span>
          </div>
          <div class="reward-total">Total reward collected: <i class="coin"></i> ' . number_format((int) ($period['collected_total'] ?? 0)) . '</div>
          <div class="day-list">' . $days . '</div>
          <p class="note">The Done button turns green at midnight (' . invite_h($dayLabel) . '). Collect that day once. The next day starts a new reward. One user ID can invite many friends.</p>
        </div>
      </section>';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#090912">
  <title>Invitation to register</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@500;600;700;800&display=swap" rel="stylesheet">
  <style>
    * { box-sizing: border-box; }
    html, body { margin: 0; padding: 0; background: #100c22; }
    body { font-family: Inter, system-ui, sans-serif; color: #fff9e9; }
    .phone {
      width: min(430px, 100%);
      margin: 0 auto;
      background: #120e28;
      min-height: 100vh;
      padding-bottom: calc(18px + env(safe-area-inset-bottom));
    }
    .hero { position: relative; line-height: 0; }
    .hero img { width: 100%; height: auto; display: block; }
    .hit {
      position: absolute; border: 0; padding: 0; background: transparent; color: transparent; cursor: pointer;
    }
    .topbar {
      height: 56px;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
      padding: 0 14px;
      background: #07060f;
      color: #fff;
    }
    .me-photo {
      width: 36px;
      height: 36px;
      border-radius: 50%;
      object-fit: cover;
      background: #2a2150;
      border: 1.5px solid #e7c577;
    }
    .me-photo.ph { display: grid; place-items: center; color: #d7c8ff; font-size: 16px; }
    .me-name {
      min-width: 0;
      font-size: 16px;
      font-weight: 700;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    .rules { right: 4%; top: 39%; width: 22%; height: 9%; }
    .code-wrap { margin: 8px 14px 0; }
    .code-card {
      position: relative;
      background: url("/invite_friends/assets/invite_card.png") center / 100% 100% no-repeat;
      aspect-ratio: 748 / 358;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      padding: 18% 12% 14%;
      text-align: center;
    }
    .code-card h2 { margin: 0; font-size: 20px; font-weight: 700; }
    .code-note { margin: 4px 0 0; color: #efe7ff; font-size: 12px; font-weight: 700; }
    .code-line {
      margin-top: 8px;
      display: flex;
      align-items: center;
      gap: 8px;
      color: #f6d27a;
      font-size: 22px;
      font-weight: 800;
      letter-spacing: 1px;
    }
    .copy-btn { width: 22px; height: 22px; border: 0; padding: 0; background: transparent; cursor: pointer; }
    .copy-btn img { width: 22px; height: 22px; display: block; }
    .invite-btn {
      margin-top: 12px;
      min-width: 168px;
      height: 36px;
      border: 0;
      border-radius: 18px;
      color: #fff;
      font-weight: 800;
      font-size: 15px;
      cursor: pointer;
      background: linear-gradient(#ffb15a, #ff2d55 55%, #ff7a3c);
      box-shadow: 0 0 0 2px rgba(255, 214, 120, 0.7);
    }
    .who {
      margin: 16px 16px 0;
      border: 1.5px solid #e7c577;
      border-radius: 16px;
      background: linear-gradient(180deg, #1a1038 0%, #241448 100%);
      padding: 14px 14px 16px;
    }
    .who h3 { margin: 0 0 12px; text-align: center; font-size: 18px; }
    .who-row { display: flex; align-items: center; gap: 12px; min-height: 64px; }
    .avatar {
      width: 64px; height: 64px; border-radius: 50%;
      border: 2px solid #e7c577; object-fit: cover; background: #2a2150;
    }
    .avatar.ph { display: grid; place-items: center; color: #d7c8ff; font-size: 22px; }
    .who-name { font-size: 20px; font-weight: 800; }
    .who-id { margin-top: 4px; color: #67e7ef; font-weight: 700; }
    .who-empty { color: #d9d0ea; font-size: 14px; margin-bottom: 10px; }
    .who-form { display: flex; gap: 8px; }
    .who-form input {
      flex: 1; min-width: 0; height: 42px; border-radius: 12px;
      border: 1.5px solid #e7c577; background: #120c28; color: #fff;
      font-weight: 800; font-size: 15px; letter-spacing: 0.4px;
      text-transform: uppercase; padding: 0 12px; outline: none;
    }
    .who-form button {
      flex: 0 0 76px; height: 42px; border: 0; border-radius: 12px;
      color: #fff; font-weight: 800; cursor: pointer;
      background: linear-gradient(#ffb15a, #ff2d55 55%, #ff7a3c);
    }
    .who-form button:disabled { opacity: 0.6; cursor: default; }
    .tabs { display: flex; gap: 10px; margin: 16px 16px 0; }
    .tab {
      flex: 1; height: 42px; border-radius: 21px; border: 2px solid #e7c577;
      color: #fff; font-weight: 800; font-size: 14px; cursor: pointer;
      background: linear-gradient(#3a2468, #24143f);
    }
    .tab.on { background: linear-gradient(#ff9a4a, #ff2a55 60%, #ff7a3a); }
    .panel { display: none; margin: 12px 16px 0; }
    .panel.on { display: block; }
    .stat-card {
      border: 1.5px solid #e7c577;
      border-radius: 16px;
      padding: 14px 12px 12px;
      background: linear-gradient(180deg, #24143f, #1a2748);
    }
    .stat-line, .tiers, .reward-row { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
    .stat-line { font-size: 14px; font-weight: 700; }
    .coin {
      display: inline-block; width: 16px; height: 16px; border-radius: 50%;
      vertical-align: -2px; margin-right: 3px;
      background: radial-gradient(circle at 35% 35%, #ffe38a, #e2a322 55%, #a86a09);
      box-shadow: inset 0 0 0 1px #fff1b8;
    }
    .bar { margin: 10px 0 8px; height: 12px; border-radius: 8px; border: 1.5px solid #67e7ef; overflow: hidden; }
    .bar span { display: block; height: 100%; width: 0; background: linear-gradient(90deg, #1fd2de, #8ff6fb); }
    .tiers { color: #67e7ef; font-size: 12px; font-weight: 700; }
    .reward-row { margin-top: 10px; align-items: center; justify-content: flex-start; }
    .reward-icon {
      width: 42px;
      height: 36px;
      flex: 0 0 42px;
      object-fit: contain;
    }
    .reward-label { font-weight: 800; font-size: 14px; }
    .reward-value { margin-top: 3px; color: #ffe08a; font-weight: 700; font-size: 13px; }
    .done {
      margin-left: auto; min-width: 72px; height: 32px; border: 0; border-radius: 16px;
      color: #fff; font-weight: 800; background: #8d8d98;
    }
    .done:not(:disabled) { background: linear-gradient(#3ddc84, #14924a); cursor: pointer; }
    .reward-total { margin-top: 12px; font-weight: 800; color: #ffe08a; font-size: 14px; }
    .day-list { margin-top: 8px; display: flex; flex-direction: column; gap: 8px; }
    .day-row { display: flex; align-items: center; gap: 8px; }
    .note { margin: 12px 0 0; color: #efe7ff; font-size: 13px; line-height: 1.4; }
    .ribbon-wrap { margin: 18px 28px 0; }
    .ribbon {
      height: 54px;
      background: url("/invite_friends/assets/ribbon.png") center / 100% 100% no-repeat;
      display: grid; place-items: center;
      font-weight: 800; letter-spacing: 0.3px;
    }
    .table-card {
      margin: -8px 16px 0;
      border: 1.5px solid #e7c577;
      border-radius: 16px;
      overflow: hidden;
      background: linear-gradient(180deg, #3a1760, #12344a);
    }
    table { width: 100%; border-collapse: collapse; font-size: 12px; }
    th { color: #67e7ef; font-weight: 800; padding: 16px 6px 10px; }
    td { padding: 8px 6px 12px; text-align: center; vertical-align: middle; }
    .user-cell { display: flex; align-items: center; gap: 6px; text-align: left; }
    .user-cell img, .mini {
      width: 28px; height: 28px; border-radius: 50%; object-fit: cover; background: #2a2150;
    }
    .empty { padding: 18px 12px 22px; text-align: center; color: #efe7ff; }
    .friend {
      display: flex; flex-direction: column; gap: 10px;
      padding: 12px; border-top: 1px solid rgba(231, 197, 119, 0.28);
    }
    .friend:first-child { border-top: 0; }
    .friend-name { font-weight: 800; font-size: 14px; }
    .friend-id, .friend-joined { margin-top: 2px; color: #67e7ef; font-size: 12px; font-weight: 700; }
    .friend-stats { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
    .friend-stats div {
      background: rgba(8, 6, 24, 0.35); border-radius: 10px; padding: 8px;
    }
    .friend-stats span { display: block; color: #d9d0ea; font-size: 11px; font-weight: 700; }
    .friend-stats b { display: block; margin-top: 3px; color: #ffe08a; font-size: 13px; }
    .sheet {
      position: fixed; inset: 0; background: rgba(6, 4, 16, 0.72);
      display: none; align-items: flex-end; justify-content: center; z-index: 20;
    }
    .sheet.open { display: flex; }
    .sheet-card {
      width: min(430px, 100%);
      background: linear-gradient(160deg, #3b143b 0%, #0f2636 78%);
      border: 1.5px solid #e7c577; border-bottom: 0; border-radius: 18px 18px 0 0;
      padding: 18px 18px calc(22px + env(safe-area-inset-bottom));
    }
    .sheet-card h2 { margin: 0 0 10px; text-align: center; font-size: 18px; }
    .sheet-card li { margin: 0 0 8px; font-size: 13px; line-height: 1.45; }
    .sheet-close {
      display: block; width: 100%; margin-top: 12px; height: 40px; border: 0; border-radius: 20px;
      color: #fff; font-weight: 800;
      background: linear-gradient(#ff9a51, #f00446 45%, #ff9a51);
    }
    .toast {
      position: fixed; left: 50%; bottom: 28px; transform: translateX(-50%);
      background: rgba(9, 9, 18, 0.92); border: 1px solid #e5bc69; color: #fff9e9;
      border-radius: 16px; padding: 8px 14px; font-size: 13px; display: none; z-index: 30;
    }
    .toast.show { display: block; }
  </style>
</head>
<body>
  <div class="phone">
    <header class="topbar">
      <div class="me-name"><?php echo invite_h($data['viewer']['name'] ?? 'Invite Friends'); ?></div>
      <?php if (!empty($data['viewer']['profile_url'])): ?>
        <img class="me-photo" src="<?php echo invite_h($data['viewer']['profile_url']); ?>" alt="">
      <?php else: ?>
        <div class="me-photo ph">☺</div>
      <?php endif; ?>
    </header>
    <section class="hero">
      <img src="/invite_friends/assets/source_hero.jpg?v=2" alt="Invite friends rewards">
      <button class="hit rules" type="button" id="rulesBtn" aria-label="Rules"></button>
    </section>

    <div class="code-wrap">
      <div class="code-card">
        <h2>My invitation code</h2>
        <p class="code-note">Your user ID. Many friends can use it.</p>
        <div class="code-line">
          <span id="codeText"><?php echo $code !== '' ? invite_h($code) : '------'; ?></span>
          <button class="copy-btn" type="button" id="copyBtn" aria-label="Copy invitation code">
            <img src="/invite_friends/assets/copy_icon.svg" alt="">
          </button>
        </div>
        <button class="invite-btn" type="button" id="inviteBtn">Invite Friends</button>
      </div>
    </div>

    <section class="who">
      <h3>Who invited me</h3>
      <?php if ($inviter): ?>
        <div class="who-row">
          <?php if ($inviter['profile_url'] !== ''): ?>
            <img class="avatar" src="<?php echo invite_h($inviter['profile_url']); ?>" alt="">
          <?php else: ?>
            <div class="avatar ph">☺</div>
          <?php endif; ?>
          <div>
            <div class="who-name"><?php echo invite_h($inviter['name']); ?></div>
            <div class="who-id">ID: <?php echo invite_h($inviter['unique_id']); ?></div>
          </div>
        </div>
      <?php else: ?>
        <div class="who-empty">No one invited you yet.</div>
        <form class="who-form" id="applyForm">
          <input id="applyCode" type="text" maxlength="32" autocomplete="off" autocapitalize="characters" placeholder="Enter user ID or invite code" aria-label="Invite code">
          <button id="applyBtn" type="submit">Add</button>
        </form>
      <?php endif; ?>
    </section>

    <div class="tabs">
      <button class="tab on" type="button" data-tab="game">Game income</button>
      <button class="tab" type="button" data-tab="recharge">Recharge income</button>
    </div>
    <?php
      $dayLabel = (string) ($data['day_label'] ?? '00:00 UTC');
      echo invite_panel('game', $game, !empty($claimed['game']), $dayLabel);
      echo invite_panel('recharge', $recharge, !empty($claimed['recharge']), $dayLabel);
    ?>

    <div class="ribbon-wrap"><div class="ribbon">Invited friends</div></div>
    <div class="table-card">
      <?php if (!$friends): ?>
        <div class="empty"><?php echo $userId > 0 ? 'No invited friends yet.' : 'Open this page from the app to see your code.'; ?></div>
      <?php else: ?>
        <?php foreach ($friends as $friend): ?>
          <article class="friend">
            <div class="user-cell">
              <?php if ($friend['profile_url'] !== ''): ?>
                <img src="<?php echo invite_h($friend['profile_url']); ?>" alt="">
              <?php else: ?>
                <span class="mini"></span>
              <?php endif; ?>
              <div>
                <div class="friend-name"><?php echo invite_h($friend['name']); ?></div>
                <div class="friend-id">ID: <?php echo invite_h($friend['unique_id']); ?></div>
                <div class="friend-joined">Joined <?php echo invite_h($friend['invited_at']); ?></div>
              </div>
            </div>
            <div class="friend-stats">
              <div><span>Today's winning</span><b><?php echo number_format((int) $friend['game_today']); ?></b></div>
              <div><span>Yesterday's winning</span><b><?php echo number_format((int) $friend['game_yesterday']); ?></b></div>
              <div><span>Today's recharge</span><b><?php echo number_format((int) $friend['recharge_today']); ?></b></div>
              <div><span>Yesterday's recharge</span><b><?php echo number_format((int) $friend['recharge_yesterday']); ?></b></div>
            </div>
          </article>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>

  <div class="sheet" id="rulesSheet">
    <div class="sheet-card">
      <h2>Rules</h2>
      <ol>
        <li>Your invitation code is your user ID. Many friends can join with that same ID. Older invitation codes still count.</li>
        <li>One person can have only one inviter. You cannot invite yourself.</li>
        <li>Game income is 0.1% of the coins your invited friends win.</li>
        <li>Recharge income is 0.1% of the coins those friends recharge.</li>
        <li>Yesterday’s reward can be collected once. The day changes at <?php echo invite_h($data['day_label'] ?? '00:00 UTC'); ?>, using your country time. Today’s reward stays on the screen until then.</li>
      </ol>
      <button class="sheet-close" type="button" id="rulesClose">Close</button>
    </div>
  </div>
  <div class="toast" id="toast"></div>
  <script>
    var userId = <?php echo json_encode($rawUser); ?>;
    var inviteCode = <?php echo json_encode($code); ?>;

    function toast(text) {
      var el = document.getElementById('toast');
      el.textContent = text;
      el.classList.add('show');
      clearTimeout(toast._t);
      toast._t = setTimeout(function () { el.classList.remove('show'); }, 1800);
    }
    function callApp(name, payload) {
      try {
        if (window.flutter_inappwebview && window.flutter_inappwebview.callHandler) {
          return window.flutter_inappwebview.callHandler(name, payload || {});
        }
      } catch (e) {}
      return null;
    }
    function showTab(name) {
      document.querySelectorAll('.tab').forEach(function (btn) {
        btn.classList.toggle('on', btn.getAttribute('data-tab') === name);
      });
      document.querySelectorAll('.panel').forEach(function (panel) {
        panel.classList.toggle('on', panel.getAttribute('data-panel') === name);
      });
      var todayLabel = name === 'game' ? "Today's" : "Today's";
      document.querySelectorAll('.col-today').forEach(function (cell) {
        cell.innerHTML = (name === 'game' ? "Today's<br>game" : "Today's<br>recharge");
      });
      document.querySelectorAll('.col-yday').forEach(function (cell) {
        cell.innerHTML = (name === 'game' ? "Yesterday's<br>game" : "Yesterday's<br>recharge");
      });
      document.querySelectorAll('.num-today, .num-yday').forEach(function (cell) {
        var value = Number(cell.getAttribute(name === 'game' ? 'data-game' : 'data-recharge') || 0);
        cell.textContent = value.toLocaleString('en-US');
      });
    }
    document.querySelector('[data-panel="game"]').classList.add('on');
    document.querySelectorAll('.tab').forEach(function (btn) {
      btn.addEventListener('click', function () { showTab(btn.getAttribute('data-tab')); });
    });
    document.getElementById('rulesBtn').addEventListener('click', function () {
      document.getElementById('rulesSheet').classList.add('open');
    });
    document.getElementById('rulesClose').addEventListener('click', function () {
      document.getElementById('rulesSheet').classList.remove('open');
    });
    document.getElementById('rulesSheet').addEventListener('click', function (e) {
      if (e.target === this) this.classList.remove('open');
    });
    document.getElementById('copyBtn').addEventListener('click', function () {
      if (!inviteCode) { toast('Open this page from the app'); return; }
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(inviteCode).then(function () { toast('Code copied'); });
      } else {
        toast(inviteCode);
      }
    });
    var applyForm = document.getElementById('applyForm');
    if (applyForm) {
      applyForm.addEventListener('submit', function (e) {
        e.preventDefault();
        var input = document.getElementById('applyCode');
        var btn = document.getElementById('applyBtn');
        var code = (input.value || '').trim();
        if (!userId) { toast('Open this page from the app'); return; }
        if (!code) { toast('Enter an invite code'); return; }
        btn.disabled = true;
        var body = new URLSearchParams();
        body.set('action', 'apply_code');
        body.set('code', code);
        body.set('user_id', userId);
        fetch('invite_friends.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: body.toString() })
          .then(function (res) { return res.json(); })
          .then(function (data) {
            toast((data && data.message) || 'Could not add the code');
            if (data && data.status === 'success') {
              setTimeout(function () { location.reload(); }, 700);
              return;
            }
            btn.disabled = false;
          })
          .catch(function () {
            btn.disabled = false;
            toast('Could not add the code');
          });
      });
    }
    document.getElementById('inviteBtn').addEventListener('click', function () {
      if (!inviteCode) { toast('Open this page from the app'); return; }
      var shared = callApp('shareInvite', { code: inviteCode, user_id: userId });
      if (!shared && navigator.share) {
        navigator.share({ text: 'Join me on Swan Star. Invitation code: ' + inviteCode }).catch(function () {});
        return;
      }
      if (!shared) toast('Invite code ' + inviteCode);
    });
    document.querySelectorAll('[data-claim]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        if (btn.disabled) return;
        btn.disabled = true;
        var body = new URLSearchParams();
        body.set('action', 'claim');
        body.set('type', btn.getAttribute('data-claim'));
        body.set('date', btn.getAttribute('data-date') || '');
        body.set('user_id', userId);
        fetch('invite_friends.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: body.toString() })
          .then(function (res) { return res.json(); })
          .then(function (data) {
            toast((data && data.message) || 'Collected');
            if (data && data.status === 'success') {
              setTimeout(function () { location.reload(); }, 700);
              return;
            }
            btn.disabled = false;
          })
          .catch(function () {
            btn.disabled = false;
            toast('Could not collect the reward');
          });
      });
    });
    if (!userId && window.flutter_inappwebview && window.flutter_inappwebview.callHandler) {
      window.flutter_inappwebview.callHandler('getUserId').then(function (id) {
        if (!id) return;
        var url = new URL(location.href);
        url.searchParams.set('user_id', id);
        location.replace(url.toString());
      }).catch(function () {});
    }
  </script>
</body>
</html>
