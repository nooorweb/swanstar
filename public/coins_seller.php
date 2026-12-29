<?php
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-cache, must-revalidate');

function coins_seller_format_amount(float $num): string
{
    if ($num >= 1e9) {
        return number_format($num / 1e9, 1, '.', '') . 'B';
    }
    if ($num >= 1e6) {
        return number_format($num / 1e6, 1, '.', '') . 'M';
    }
    if ($num >= 1e3) {
        return number_format($num / 1e3, 1, '.', '') . 'K';
    }
    if (floor($num) == $num) {
        return number_format($num, 0, '.', ',');
    }
    return number_format($num, 1, '.', '');
}

function coins_seller_format_phone(string $raw): string
{
    $digits = preg_replace('/\D+/', '', $raw);
    if ($digits === '') {
        return '';
    }
    if (strlen($digits) > 10) {
        return '+' . substr($digits, 0, 2) . ' ' . substr($digits, 2);
    }
    return '+' . $digits;
}

function coins_seller_phone_digits(string $raw): string
{
    return preg_replace('/\D+/', '', $raw) ?? '';
}

$rawUser = trim((string) ($_GET['user_id'] ?? $_GET['uid'] ?? $_GET['userId'] ?? $_GET['id'] ?? $_GET['vanity'] ?? $_GET['unique_user_id'] ?? ''));
if (preg_match('~^\{.*\}$~', $rawUser) || strcasecmp($rawUser, 'null') === 0 || strcasecmp($rawUser, 'undefined') === 0) {
    $rawUser = '';
}

$sellers = [];
$countryCode = '';
$countryLabel = '';
$bannerAudioUrl = '';

$configFile = __DIR__ . '/config.php';
$dbUp = false;
$probe = @fsockopen('127.0.0.1', 3306, $errno, $errstr, 0.15);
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
        require_once __DIR__ . '/coin_seller_helpers.php';
        if (is_file(__DIR__ . '/unique_id_history_helpers.php')) {
            require_once __DIR__ . '/unique_id_history_helpers.php';
        }
        if (is_file(__DIR__ . '/game_win_helper.php')) {
            require_once __DIR__ . '/game_win_helper.php';
        }

        if (isset($conn) && $conn instanceof mysqli && !$conn->connect_error) {
            coin_seller_ensure_schema($conn);

            $viewerCountry = '';
            if ($rawUser !== '') {
                $resolvedId = function_exists('unique_id_resolve_user_id') ? unique_id_resolve_user_id($conn, $rawUser) : 0;
                if ($resolvedId <= 0 && function_exists('coin_seller_resolve_user_id')) {
                    $resolvedId = coin_seller_resolve_user_id($conn, $rawUser);
                }
                if ($resolvedId <= 0 && ctype_digit($rawUser)) {
                    $resolvedId = (int) $rawUser;
                }
                if ($resolvedId > 0) {
                    $uStmt = $conn->prepare('SELECT country FROM users WHERE id = ? LIMIT 1');
                    if ($uStmt) {
                        $uStmt->bind_param('i', $resolvedId);
                        $uStmt->execute();
                        $viewer = $uStmt->get_result()->fetch_assoc();
                        $uStmt->close();
                        $viewerCountry = trim((string) ($viewer['country'] ?? ''));
                    }
                }
            }

            $rawCountryParam = trim((string) ($_GET['country'] ?? $_GET['c'] ?? ''));
            $countrySource = $rawCountryParam !== '' ? $rawCountryParam : $viewerCountry;
            if ($countrySource !== '' && function_exists('game_win_normalize_country')) {
                $countryCode = game_win_normalize_country($countrySource) ?: '';
            } elseif ($countrySource !== '' && function_exists('coin_seller_country_key')) {
                $countryCode = coin_seller_country_key($countrySource);
            }
            if ($countryCode !== '' && function_exists('game_win_country_label')) {
                $countryLabel = game_win_country_label($countryCode);
            } elseif ($countrySource !== '') {
                $countryLabel = $countrySource;
            }

            $sql = "
                SELECT u.id, u.unique_user_id, u.username, u.name, u.email, u.phone, u.country, u.merchant,
                       u.merchant_coins, u.seller_type, u.seller_whatsapp, u.seller_status,
                       u.seller_parent_id, u.profile_url, u.created_at
                FROM users u
                WHERE u.merchant = 1 AND u.seller_status = 'active'
            ";
            $types = '';
            $params = [];
            $aliases = [];
            if ($countryCode !== '' && strcasecmp($countryCode, 'Global') !== 0 && function_exists('coin_seller_country_aliases')) {
                $aliases = coin_seller_country_aliases($countryLabel !== '' ? $countryLabel : $countryCode);
            }
            if (!empty($aliases)) {
                $placeholders = implode(',', array_fill(0, count($aliases), '?'));
                $sql .= " AND (u.country IN ($placeholders) OR u.seller_type = 'global')";
                $types .= str_repeat('s', count($aliases));
                foreach ($aliases as $alias) {
                    $params[] = $alias;
                }
            }
            $sql .= ' ORDER BY u.merchant_coins DESC, u.id DESC';

            $stmt = $conn->prepare($sql);
            if ($stmt) {
                if ($types !== '') {
                    $stmt->bind_param($types, ...$params);
                }
                $stmt->execute();
                $res = $stmt->get_result();
                while ($row = $res->fetch_assoc()) {
                    $public = coin_seller_public_row($row);
                    $phoneRaw = (string) ($public['whatsapp'] ?? '');
                    $digits = coins_seller_phone_digits($phoneRaw);
                    $sellerCountry = (string) ($public['country'] ?? '');
                    $sellerLabel = $sellerCountry;
                    if ($sellerCountry !== '' && function_exists('game_win_country_label')) {
                        $sellerLabel = game_win_country_label($sellerCountry);
                    }
                    $name = trim((string) ($public['name'] ?? ''));
                    $type = function_exists('coin_seller_normalize_type')
                        ? coin_seller_normalize_type($public['seller_type'] ?? 'normal')
                        : 'normal';
                    $typeShort = [
                        'normal' => 'Normal',
                        'super' => 'Super',
                        'merchant' => 'Merchant',
                        'global' => 'Global',
                    ];
                    $sellers[] = [
                        'name' => $name !== '' ? $name : 'Seller',
                        'initial' => $name !== '' ? mb_strtoupper(mb_substr($name, 0, 1)) : 'S',
                        'country' => $sellerLabel,
                        'type' => $type,
                        'type_short' => $typeShort[$type] ?? 'Normal',
                        'type_label' => (string) ($public['seller_type_label'] ?? ($typeShort[$type] ?? 'Coin Seller') . ' Coins Seller'),
                        'id' => (string) ($public['unique_user_id'] ?? $public['id'] ?? ''),
                        'coins' => coins_seller_format_amount((float) ($public['merchant_coins'] ?? 0)),
                        'phone' => coins_seller_format_phone($phoneRaw),
                        'digits' => $digits,
                        'photo' => (string) ($public['profile_url'] ?? ''),
                    ];
                }
                $stmt->close();
            }

            if (is_file(__DIR__ . '/banner_redirect_helper.php')) {
                require_once __DIR__ . '/banner_redirect_helper.php';
            }
            if (function_exists('cumulative_recharge_resolve_banner_music')) {
                $musicCountry = $viewerCountry !== '' ? $viewerCountry : $countryLabel;
                $bannerId = (int) ($_GET['banner_id'] ?? $_GET['bid'] ?? 0);
                $bannerAudioUrl = cumulative_recharge_resolve_banner_music($conn, $musicCountry, $bannerId, 'coins_seller');
                if ($bannerAudioUrl === '' && $countryLabel !== '' && strcasecmp($countryLabel, $musicCountry) !== 0) {
                    $bannerAudioUrl = cumulative_recharge_resolve_banner_music($conn, $countryLabel, $bannerId, 'coins_seller');
                }
            }
        }
    } catch (Throwable $e) {
        $sellers = [];
    }
}

$asset = 'assets/coins_seller';
header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
  <meta name="theme-color" content="#071c39">
  <title>Coins Seller — Swan Star</title>
  <style>
    * { box-sizing: border-box; margin: 0; padding: 0; -webkit-tap-highlight-color: transparent; }
    html, body {
      height: 100%;
      background: #040e20;
      color: #f4fbff;
      font-family: "Liberation Sans", Arial, Helvetica, sans-serif;
      -webkit-text-size-adjust: 100%;
      overflow: hidden;
    }
    body { display: flex; justify-content: center; align-items: flex-start; }
    .screen {
      width: 100%;
      max-width: 390px;
      height: 100vh;
      height: 100dvh;
      background: #071c39;
      display: flex;
      flex-direction: column;
      overflow: hidden;
    }
    .hero {
      position: relative;
      width: 100%;
      flex: 0 0 auto;
      aspect-ratio: 390 / 398.41;
      background: #10345b;
      overflow: hidden;
    }
    .hero img {
      position: absolute;
      inset: 0;
      width: 100%;
      height: 100%;
      object-fit: cover;
      display: block;
    }
    .hero-tint {
      position: absolute;
      inset: 0;
      background: #145b93;
      mix-blend-mode: color;
      -webkit-mask-image: url("<?= $asset ?>/hero_mask.png");
      mask-image: url("<?= $asset ?>/hero_mask.png");
      -webkit-mask-size: 100% 100%;
      mask-size: 100% 100%;
      -webkit-mask-repeat: no-repeat;
      mask-repeat: no-repeat;
      pointer-events: none;
    }
    .list {
      flex: 1 1 auto;
      min-height: 0;
      display: flex;
      flex-direction: column;
      gap: 16px;
      padding: 15px 12px 25px;
      overflow-y: auto;
      -webkit-overflow-scrolling: touch;
      background:
        radial-gradient(circle at 15% 10%, rgba(24, 75, 123, 0.44) 0%, rgba(24, 75, 123, 0) 52%),
        linear-gradient(180deg, #10345b 0%, #071d3b 60%, #05152c 100%);
    }
    .seller-card {
      position: relative;
      flex: 0 0 78px;
      height: 78px;
      width: 100%;
      filter: drop-shadow(0 4px 2.5px rgba(0, 0, 0, 0.27));
    }
    .seller-card-shape {
      position: absolute;
      inset: 0;
      -webkit-mask-image: url("<?= $asset ?>/card_mask.svg");
      mask-image: url("<?= $asset ?>/card_mask.svg");
      -webkit-mask-size: 100% 100%;
      mask-size: 100% 100%;
      -webkit-mask-repeat: no-repeat;
      mask-repeat: no-repeat;
    }
    .seller-card-fill,
    .seller-card-border {
      position: absolute;
      inset: 1.28% 0.27%;
      width: auto;
      height: auto;
      display: block;
    }
    .seller-avatar {
      position: absolute;
      left: 48px;
      top: 13px;
      width: 48px;
      height: 48px;
      border-radius: 24px;
      overflow: hidden;
      box-shadow: 0 0 0 1px rgba(228, 244, 255, 0.7), 0 2px 6px rgba(11, 43, 78, 0.2);
      background: #1a4e86;
      z-index: 2;
    }
    .seller-avatar img {
      width: 100%;
      height: 100%;
      object-fit: cover;
      display: block;
    }
    .seller-avatar span {
      display: flex;
      width: 100%;
      height: 100%;
      align-items: center;
      justify-content: center;
      font-size: 18px;
      font-weight: 700;
      color: #f4fbff;
    }
    .seller-main {
      position: absolute;
      left: 140px;
      right: 76px;
      top: 11px;
      z-index: 2;
    }
    .seller-name-row,
    .seller-id-row,
    .seller-phone-row {
      display: flex;
      align-items: center;
      min-width: 0;
    }
    .seller-name-row { gap: 5px; }
    .seller-id-row { gap: 4px; overflow: hidden; }
    .seller-name {
      max-width: 77px;
      overflow: hidden;
      text-overflow: ellipsis;
      white-space: nowrap;
      color: #f4fbff;
      font-size: 13px;
      line-height: 17px;
    }
    .seller-cat {
      flex: 0 0 auto;
      height: 14px;
      padding: 0 4px;
      border-radius: 7px;
      font-size: 9px;
      font-weight: 700;
      letter-spacing: 0;
      line-height: 14px;
      white-space: nowrap;
    }
    .seller-cat-normal { color: #d7ebff; background: rgba(180, 214, 255, 0.22); }
    .seller-cat-super { color: #ffe58a; background: rgba(255, 214, 74, 0.28); }
    .seller-cat-merchant { color: #b7ecff; background: rgba(90, 196, 255, 0.28); }
    .seller-cat-global { color: #c8ffd8; background: rgba(92, 214, 140, 0.28); }
    .seller-country {
      color: #e1efff;
      font-size: 11.8px;
      line-height: 17px;
      white-space: nowrap;
    }
    .seller-id {
      flex: 0 1 auto;
      min-width: 0;
      overflow: hidden;
      text-overflow: ellipsis;
      color: #d1e9ff;
      font-size: 11px;
      line-height: 16px;
      white-space: nowrap;
    }
    .seller-coins {
      display: flex;
      align-items: center;
      gap: 2px;
      flex: 0 0 auto;
      min-width: 0;
    }
    .seller-coins img { width: 15px; height: 15px; flex-shrink: 0; }
    .seller-coins strong {
      color: #ffdf62;
      font-size: 11px;
      line-height: 16px;
      letter-spacing: -0.3px;
      font-weight: 700;
      white-space: nowrap;
    }
    .seller-phone-row {
      position: absolute;
      left: 140px;
      top: 46px;
      height: 19px;
      gap: 3px;
      z-index: 2;
    }
    .seller-phone-row .wa { width: 15px; height: 15px; flex-shrink: 0; }
    .seller-phone-row a {
      color: #e1f6ff;
      font-size: 11px;
      letter-spacing: -0.3px;
      text-decoration: none;
      white-space: nowrap;
    }
    .copy-btn {
      width: 18px;
      height: 20px;
      border: 0;
      background: transparent;
      padding: 2px 1px;
      display: flex;
      align-items: center;
      justify-content: center;
      cursor: pointer;
    }
    .copy-btn img { width: 16px; height: 16px; }
    .copy-btn.copied { opacity: 0.45; }
    .house-btn {
      position: absolute;
      right: 23px;
      top: 18px;
      width: 39px;
      height: 39px;
      border-radius: 14px;
      border: 1px solid rgba(230, 246, 255, 0.8);
      background: linear-gradient(145deg, #f4fbff 0%, #d3eaff 100%);
      box-shadow: 0 2px 3px rgba(4, 28, 61, 0.2), inset 0 1px 0 #fff;
      display: flex;
      align-items: center;
      justify-content: center;
      z-index: 2;
      text-decoration: none;
    }
    .house-btn img { width: 24px; height: 24px; }
    .empty-state {
      padding: 28px 12px 12px;
      text-align: center;
      color: #d1e9ff;
      font-size: 14px;
      line-height: 1.45;
    }
  </style>
</head>
<body>
  <?php if ($bannerAudioUrl !== ''): ?>
  <audio id="bgMusic" autoplay loop preload="auto" playsinline webkit-playsinline src="<?= htmlspecialchars($bannerAudioUrl) ?>">
    <source src="<?= htmlspecialchars($bannerAudioUrl) ?>">
  </audio>
  <script>
    (function() {
      var a = document.getElementById("bgMusic");
      if (!a || !a.src) return;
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
      function unlock() {
        a.muted = false;
        a.play().catch(function() {});
        document.removeEventListener("touchstart", unlock);
        document.removeEventListener("click", unlock);
      }
      document.addEventListener("touchstart", unlock);
      document.addEventListener("click", unlock);
    })();
  </script>
  <?php endif; ?>
  <div class="screen">
    <header class="hero">
      <img src="<?= $asset ?>/hero.png" alt="Coins Seller">
      <div class="hero-tint" aria-hidden="true"></div>
    </header>
    <section class="list" aria-label="Coin sellers">
      <?php if (empty($sellers)): ?>
        <div class="empty-state">No coin sellers in <?= htmlspecialchars($countryLabel !== '' ? $countryLabel : 'this country') ?> yet.</div>
      <?php else: ?>
        <?php foreach ($sellers as $seller): ?>
          <?php
            $waUrl = $seller['digits'] !== '' ? 'https://wa.me/' . rawurlencode($seller['digits']) : '';
          ?>
          <article class="seller-card">
            <div class="seller-card-shape" aria-hidden="true">
              <img class="seller-card-fill" src="<?= $asset ?>/card_fill.svg" alt="">
              <img class="seller-card-border" src="<?= $asset ?>/card_border.svg" alt="">
            </div>
            <div class="seller-avatar">
              <?php if ($seller['photo'] !== ''): ?>
                <img src="<?= htmlspecialchars($seller['photo']) ?>" alt="" onerror="var box=this.parentNode; this.remove(); var letter=box.querySelector('span'); if(letter) letter.hidden=false;">
                <span hidden><?= htmlspecialchars($seller['initial']) ?></span>
              <?php else: ?>
                <span><?= htmlspecialchars($seller['initial']) ?></span>
              <?php endif; ?>
            </div>
            <div class="seller-main">
              <div class="seller-name-row">
                <div class="seller-name"><?= htmlspecialchars($seller['name']) ?></div>
                <?php if ($seller['country'] !== ''): ?>
                  <div class="seller-country">[ <?= htmlspecialchars($seller['country']) ?> ]</div>
                <?php endif; ?>
              </div>
              <div class="seller-id-row">
                <div class="seller-id">ID:<?= htmlspecialchars($seller['id']) ?></div>
                <span class="seller-cat seller-cat-<?= htmlspecialchars($seller['type']) ?>" title="<?= htmlspecialchars($seller['type_label']) ?>"><?= htmlspecialchars($seller['type_short']) ?></span>
                <div class="seller-coins">
                  <img src="<?= $asset ?>/icon_coin.svg" alt="">
                  <strong><?= htmlspecialchars($seller['coins']) ?></strong>
                </div>
              </div>
            </div>
            <?php if ($seller['phone'] !== ''): ?>
              <div class="seller-phone-row">
                <img class="wa" src="<?= $asset ?>/icon_whatsapp.svg" alt="">
                <a href="<?= htmlspecialchars($waUrl) ?>" target="_blank" rel="noopener"><?= htmlspecialchars($seller['phone']) ?></a>
                <button class="copy-btn" type="button" data-copy="<?= htmlspecialchars($seller['phone']) ?>" aria-label="Copy phone number">
                  <img src="<?= $asset ?>/icon_copy.svg" alt="">
                </button>
              </div>
            <?php endif; ?>
            <?php if ($waUrl !== ''): ?>
              <a class="house-btn" href="<?= htmlspecialchars($waUrl) ?>" target="_blank" rel="noopener" aria-label="Open <?= htmlspecialchars($seller['name']) ?> on WhatsApp">
                <img src="<?= $asset ?>/icon_whatsapp.svg" alt="">
              </a>
            <?php else: ?>
              <span class="house-btn" aria-hidden="true">
                <img src="<?= $asset ?>/icon_whatsapp.svg" alt="">
              </span>
            <?php endif; ?>
          </article>
        <?php endforeach; ?>
      <?php endif; ?>
    </section>
  </div>
  <script>
    document.querySelectorAll('.copy-btn').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var value = btn.getAttribute('data-copy') || '';
        var done = function () {
          btn.classList.add('copied');
          setTimeout(function () { btn.classList.remove('copied'); }, 900);
        };
        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(value).then(done).catch(done);
        } else {
          done();
        }
      });
    });
  </script>
</body>
</html>
