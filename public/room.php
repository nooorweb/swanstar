<?php
// Include config for DB access
require_once __DIR__ . '/config.php';

$roomId = isset($_GET['id']) ? preg_replace('/\D/', '', (string) $_GET['id']) : '';
if ($roomId === '' && !empty($_SERVER['REQUEST_URI'])) {
    if (preg_match('#/room(?:/[^/]+)?/(\d+)#', $_SERVER['REQUEST_URI'], $m)) {
        $roomId = $m[1];
    } elseif (preg_match('#/room(?:\.php)?/(\d+)#', $_SERVER['REQUEST_URI'], $m)) {
        $roomId = $m[1];
    }
}

// Determine protocol and host
$protocol = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https') ? 'https' : 'http';
$host = strtolower(preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'swanstarvoice.online')));
if ($host === '') {
    $host = 'swanstarvoice.online';
}
$uri = (string) ($_SERVER['REQUEST_URI'] ?? '/room/' . $roomId);
$fullUrl = $protocol . '://' . $host . $uri;

// Determine brand and package based on domain
if (strpos($host, 'sukoon') !== false) {
    $appName = 'Sukoon Star';
    $package = 'com.pakbyte.sukoonapp';
    $defaultLogo = 'https://sukoonstar.online/logo.png';
} else {
    $appName = 'Swan Star';
    $package = 'com.company.swanstar';
    $defaultLogo = 'https://swanstarvoice.online/uploads/logos/logo.png';
}

// Extract fallback query params
$fallbackName = isset($_GET['name']) ? trim($_GET['name']) : '';
$fallbackImg = isset($_GET['img']) ? trim($_GET['img']) : '';

$roomName = $fallbackName ?: ($appName . ($roomId !== '' ? " Room #{$roomId}" : ' Voice Room'));
$roomImage = $fallbackImg ?: $defaultLogo;
$roomDesc = 'Join live audio room, voice chat with friends, and enjoy interactive entertainment on ' . $appName . '!';

if ($roomId !== '' && isset($conn) && $conn instanceof mysqli) {
    $stmt = $conn->prepare("SELECT name, room_profile FROM rooms WHERE id = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("i", $roomId);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($row = $res->fetch_assoc()) {
            if (!empty($row['name'])) {
                $roomName = (string) $row['name'];
            }
            if (!empty($row['room_profile'])) {
                $imgPath = (string) $row['room_profile'];
                if (preg_match('/^https?:\/\//i', $imgPath)) {
                    $roomImage = $imgPath;
                } else {
                    $roomImage = $protocol . '://' . $host . '/' . ltrim($imgPath, '/');
                }
            }
        }
        $stmt->close();
    }
}

$play = 'https://play.google.com/store/apps/details?id=' . rawurlencode($package);

// Intent URL builder for Android deep links
$roomPath = $roomId !== '' ? 'room/' . rawurlencode($roomId) : 'room';
$intent = 'intent://' . $host . '/' . $roomPath
    . '#Intent;scheme=https;package=' . rawurlencode($package)
    . ';S.browser_fallback_url=' . rawurlencode($play)
    . ';end';

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title><?php echo htmlspecialchars($roomName, ENT_QUOTES, 'UTF-8'); ?> — <?php echo htmlspecialchars($appName, ENT_QUOTES, 'UTF-8'); ?></title>
  
  <!-- Open Graph Meta Tags for WhatsApp/Social Previews -->
  <meta property="og:title" content="<?php echo htmlspecialchars($roomName, ENT_QUOTES, 'UTF-8'); ?>" />
  <meta property="og:description" content="<?php echo htmlspecialchars($roomDesc, ENT_QUOTES, 'UTF-8'); ?>" />
  <meta property="og:image" content="<?php echo htmlspecialchars($roomImage, ENT_QUOTES, 'UTF-8'); ?>" />
  <meta property="og:url" content="<?php echo htmlspecialchars($fullUrl, ENT_QUOTES, 'UTF-8'); ?>" />
  <meta property="og:type" content="website" />
  <meta property="og:site_name" content="<?php echo htmlspecialchars($appName, ENT_QUOTES, 'UTF-8'); ?>" />
  
  <meta name="twitter:card" content="summary_large_image" />
  <meta name="twitter:title" content="<?php echo htmlspecialchars($roomName, ENT_QUOTES, 'UTF-8'); ?>" />
  <meta name="twitter:description" content="<?php echo htmlspecialchars($roomDesc, ENT_QUOTES, 'UTF-8'); ?>" />
  <meta name="twitter:image" content="<?php echo htmlspecialchars($roomImage, ENT_QUOTES, 'UTF-8'); ?>" />

  <style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body {
      font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
      background: linear-gradient(135deg, #120b24 0%, #1a1235 50%, #0d0718 100%);
      color: #ffffff;
      min-height: 100vh;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      padding: 24px;
      text-align: center;
    }
    .card {
      background: rgba(255, 255, 255, 0.06);
      backdrop-filter: blur(12px);
      -webkit-backdrop-filter: blur(12px);
      border: 1px solid rgba(255, 255, 255, 0.12);
      border-radius: 20px;
      padding: 36px 28px;
      max-width: 440px;
      width: 100%;
      box-shadow: 0 20px 40px rgba(0,0,0,0.4);
    }
    .avatar {
      width: 110px;
      height: 110px;
      border-radius: 50%;
      object-fit: cover;
      margin: 0 auto 20px auto;
      border: 3px solid #ff4b72;
      box-shadow: 0 8px 24px rgba(255, 75, 114, 0.35);
      background: #25163f;
    }
    h1 {
      font-size: 22px;
      font-weight: 700;
      margin-bottom: 10px;
      color: #ffffff;
      word-break: break-word;
    }
    p.desc {
      font-size: 14px;
      color: #c9c1df;
      margin-bottom: 28px;
      line-height: 1.5;
    }
    .btn {
      display: block;
      width: 100%;
      padding: 14px 20px;
      border-radius: 12px;
      font-size: 16px;
      font-weight: 600;
      text-decoration: none;
      transition: transform 0.15s ease, background 0.15s ease;
      cursor: pointer;
      margin-bottom: 12px;
    }
    .btn-primary {
      background: linear-gradient(135deg, #ff4b72 0%, #ff7343 100%);
      color: #ffffff;
      box-shadow: 0 8px 20px rgba(255, 75, 114, 0.35);
    }
    .btn-primary:hover {
      transform: translateY(-2px);
      background: linear-gradient(135deg, #ff3661 0%, #ff622e 100%);
    }
    .btn-secondary {
      background: rgba(255, 255, 255, 0.08);
      color: #e5e0f5;
      border: 1px solid rgba(255, 255, 255, 0.15);
    }
    .btn-secondary:hover {
      background: rgba(255, 255, 255, 0.14);
      color: #ffffff;
    }
    .hint {
      font-size: 12px;
      color: #8c82a8;
      margin-top: 18px;
    }
  </style>
</head>
<body>
  <div class="card">
    <img class="avatar" src="<?php echo htmlspecialchars($roomImage, ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars($roomName, ENT_QUOTES, 'UTF-8'); ?>" onerror="this.src='https://swanstarvoice.online/uploads/logos/logo.png'" />
    <h1><?php echo htmlspecialchars($roomName, ENT_QUOTES, 'UTF-8'); ?></h1>
    <p class="desc"><?php echo htmlspecialchars($roomDesc, ENT_QUOTES, 'UTF-8'); ?></p>
    <a href="<?php echo htmlspecialchars($intent, ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-primary" id="openAppBtn">Open in App</a>
    <a href="<?php echo htmlspecialchars($play, ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-secondary">Get it on Google Play</a>
    <div class="hint">Opening room in <?php echo htmlspecialchars($appName, ENT_QUOTES, 'UTF-8'); ?> app…</div>
  </div>

  <script>
    (function () {
      var intent = <?php echo json_encode($intent); ?>;
      var play = <?php echo json_encode($play); ?>;
      var hasFocus = true;

      window.addEventListener('blur', function() {
        hasFocus = false;
      });

      // Attempt to launch the Android app
      try {
        window.location.href = intent;
      } catch (e) {}

      // Fallback redirect to Google Play after 2.5 seconds if app did not open
      setTimeout(function () {
        if (hasFocus) {
          window.location.href = play;
        }
      }, 2500);
    })();
  </script>
</body>
</html>
