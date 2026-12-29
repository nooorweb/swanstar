<?php
include_once __DIR__ . '/../config.php';
include_once __DIR__ . '/../src/i18n_helper.php';
require_once __DIR__ . '/../src/admin_session_helper.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$login_portal = admin_detect_portal();
$is_sukoon_login = in_array($login_portal, ['swanstar', 'sukoon'], true);
$login_app_name = admin_resolve_app_name();
$login_logo_file = admin_resolve_logo_file();
$login_logo_path = __DIR__ . '/../src/assets/images/' . $login_logo_file;
$login_logo_ver = is_file($login_logo_path) ? (string) filemtime($login_logo_path) : '1';
$login_logo_url = '../src/assets/images/' . rawurlencode($login_logo_file) . '?v=' . $login_logo_ver;
$login_body_class = 'login-page-root' . ($is_sukoon_login ? ' login-portal-sukoon' : '');
$login_page_title = $is_sukoon_login
    ? ($login_app_name . ' — Admin Login')
    : t('Admin Login');

// If already logged in, redirect
if (isset($_SESSION['user_id'])) {
    header("Location: ../src/");
    exit();
}

// Disable cache so the back button does not restore this page
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

// Optionally check remember cookie and auto-login
function try_remember_login($conn) {
    // Ensure is_active for suspension checks
    $col = @$conn->query("SHOW COLUMNS FROM admins LIKE 'is_active'");
    if (!$col || $col->num_rows === 0) {
        @$conn->query("ALTER TABLE admins ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER role");
    }
    if (!empty($_COOKIE['remember'])) {
        $value = $_COOKIE['remember']; // format: selector:token (base64)
        [$selector, $token] = explode(':', $value);
        if (!$selector || !$token) return false;

        $stmt = $conn->prepare("SELECT admin_id, token_hash, expires_at FROM remember_tokens WHERE selector = ?");
        $stmt->bind_param('s', $selector);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($res) {
            if (new DateTime() > new DateTime($res['expires_at'])) {
                // expired
                $stmt = $conn->prepare("DELETE FROM remember_tokens WHERE selector = ?");
                $stmt->bind_param('s', $selector);
                $stmt->execute();
                return false;
            }
            if (hash_equals($res['token_hash'], hash('sha256', $token))) {
                // valid, set session — also check account is active
                $aStmt = $conn->prepare("SELECT id, is_active FROM admins WHERE id = ? LIMIT 1");
                if ($aStmt) {
                    $aStmt->bind_param('i', $res['admin_id']);
                    $aStmt->execute();
                    $adminRow = $aStmt->get_result()->fetch_assoc();
                    $aStmt->close();
                    if (!$adminRow || (int) ($adminRow['is_active'] ?? 1) !== 1) {
                        $stmt = $conn->prepare("DELETE FROM remember_tokens WHERE selector = ?");
                        $stmt->bind_param('s', $selector);
                        $stmt->execute();
                        return false;
                    }
                }
                session_regenerate_id(true);
                $_SESSION['user_id'] = $res['admin_id'];
                return true;
            }
        }
    }
    return false;
}

if (try_remember_login($conn)) {
    header("Location: ../src/");
    exit();
}
?>
<!doctype html>
<html lang="<?php echo htmlspecialchars(admin_lang_attr()); ?>" dir="<?php echo htmlspecialchars(admin_lang_dir()); ?>" class="login-page-root">
<head>
  <meta charset="utf-8">
  <title><?php echo htmlspecialchars($login_page_title); ?></title>
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="<?php echo $is_sukoon_login ? '#0f172a' : '#0f172a'; ?>">
  
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<?php if ($is_sukoon_login): ?>
  <link rel="stylesheet" href="../src/assets/css/admin_sukoon_login.css?v=20261007b">
<?php endif; ?>

  <script src="https://cdnjs.cloudflare.com/ajax/libs/gsap/3.12.2/gsap.min.js"></script>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/three.js/r128/three.min.js"></script>
  <?php echo admin_i18n_json_script(); ?>
  <script src="../src/assets/js/admin_i18n.js"></script>
  <script>window.LOGIN_PORTAL = <?php echo json_encode($login_portal); ?>;</script>

  <style>
    :root {
      --primary: #6366f1;
      --primary-hover: #4f46e5;
      --bg-dark: #0f172a;
      --card-bg: rgba(30, 41, 59, 0.4);
      --card-border: rgba(255, 255, 255, 0.1);
      --text-main: #f8fafc;
      --text-muted: #94a3b8;
      --card-width: 380px;
      --particle-color: rgba(99, 102, 241, 0.8);
      --particle-line-color: rgba(99, 102, 241, 0.1);
    }

    * { box-sizing: border-box; }

    html, body {
      min-height: 100%;
      min-height: 100dvh;
      margin: 0;
      padding: 0;
      font-family: 'Inter', system-ui, -apple-system, sans-serif;
      background: var(--bg-dark);
      overflow-x: hidden;
      overflow-y: auto;
      color: var(--text-main);
      -webkit-text-size-adjust: 100%;
    }

    /* 3D Canvas Background */
    #three-container {
      position: fixed;
      top: 0;
      left: 0;
      width: 100%;
      height: 100%;
      z-index: -1;
    }

    /* Overlay for better readability */
    .overlay {
      position: fixed;
      inset: 0;
      background: linear-gradient(135deg, rgba(15, 23, 42, 0.7) 0%, rgba(15, 23, 42, 0.3) 100%);
      backdrop-filter: blur(8px);
      z-index: 0;
    }

    .wrap {
      min-height: 100dvh;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: max(24px, env(safe-area-inset-top)) max(24px, env(safe-area-inset-right))
        max(24px, env(safe-area-inset-bottom)) max(24px, env(safe-area-inset-left));
      position: relative;
      z-index: 1;
    }

    /* Modern UI Card */
    .card {
      width: var(--card-width);
      background: var(--card-bg);
      border-radius: 24px;
      padding: 40px 32px;
      box-shadow: 
        0 20px 60px rgba(0, 0, 0, 0.3),
        0 0 0 1px rgba(255, 255, 255, 0.05),
        inset 0 1px 0 rgba(255, 255, 255, 0.1);
      border: 1px solid var(--card-border);
      backdrop-filter: blur(20px);
      -webkit-backdrop-filter: blur(20px);
      position: relative;
      overflow: hidden;
      opacity: 0;
      transform: translateY(20px) scale(0.95);
    }

    /* Animated gradient border */
    .card::before {
      content: '';
      position: absolute;
      inset: -1px;
      border-radius: 25px;
      background: linear-gradient(
        135deg,
        rgba(99, 102, 241, 0.5),
        rgba(168, 85, 247, 0.5),
        rgba(6, 182, 212, 0.5),
        rgba(236, 72, 153, 0.5)
      );
      z-index: -1;
      animation: rotate 10s linear infinite;
      opacity: 0.7;
    }

    /* Inner background to hide gradient */
    .card::after {
      content: '';
      position: absolute;
      inset: 1px;
      border-radius: 23px;
      background: var(--card-bg);
      z-index: -1;
    }

    @keyframes rotate {
      0% { transform: rotate(0deg); }
      100% { transform: rotate(360deg); }
    }

    .card h2 {
      margin: 0 0 12px 0;
      font-size: 28px;
      font-weight: 600;
      text-align: center;
      background: linear-gradient(135deg, #fff 0%, #a5b4fc 100%);
      -webkit-background-clip: text;
      -webkit-text-fill-color: transparent;
      background-clip: text;
      opacity: 0;
      transform: translateY(10px);
    }

    .subtitle {
      text-align: center;
      color: var(--text-muted);
      font-size: 14px;
      margin-bottom: 32px;
      opacity: 0;
      transform: translateY(10px);
    }

    .form-group {
      margin-bottom: 24px;
      opacity: 0;
      transform: translateX(-10px);
    }

    label {
      display: block;
      font-size: 13px;
      font-weight: 500;
      margin-bottom: 8px;
      color: var(--text-muted);
      text-transform: uppercase;
      letter-spacing: 0.5px;
    }

    .input-wrapper {
      position: relative;
    }

    input[type="text"], input[type="password"] {
      width: 100%;
      padding: 14px 16px 14px 44px;
      border-radius: 12px;
      border: 1px solid transparent;
      background: rgba(0, 0, 0, 0.3);
      color: #fff;
      font-size: 15px;
      outline: none;
      transition: all 0.3s ease;
    }

    .input-icon {
      position: absolute;
      left: 16px;
      top: 50%;
      transform: translateY(-50%);
      color: var(--text-muted);
      transition: color 0.3s ease;
    }

    input:focus {
      border-color: var(--primary);
      background: rgba(0, 0, 0, 0.5);
      box-shadow: 
        0 0 0 4px rgba(99, 102, 241, 0.1),
        inset 0 0 20px rgba(99, 102, 241, 0.05);
    }

    input:focus + .input-icon {
      color: var(--primary);
    }

    .row {
      display: flex;
      align-items: center;
      justify-content: space-between;
      margin-bottom: 32px;
      opacity: 0;
      transform: translateY(10px);
    }

    .remember {
      display: flex;
      align-items: center;
      gap: 10px;
      font-size: 13px;
      color: var(--text-muted);
      cursor: pointer;
      user-select: none;
      transition: color 0.3s ease;
    }

    .remember:hover {
      color: #fff;
    }

    input[type="checkbox"] {
      width: 18px;
      height: 18px;
      border-radius: 4px;
      border: 2px solid rgba(255, 255, 255, 0.2);
      background: transparent;
      appearance: none;
      cursor: pointer;
      transition: all 0.3s ease;
      position: relative;
    }

    input[type="checkbox"]:checked {
      background: var(--primary);
      border-color: var(--primary);
    }

    input[type="checkbox"]:checked::after {
      content: '✓';
      position: absolute;
      color: white;
      font-size: 12px;
      top: 50%;
      left: 50%;
      transform: translate(-50%, -50%);
    }

    .btn {
      width: 100%;
      padding: 15px;
      border-radius: 12px;
      border: none;
      background: linear-gradient(135deg, var(--primary), var(--primary-hover));
      color: #fff;
      font-weight: 600;
      font-size: 16px;
      cursor: pointer;
      transition: all 0.3s ease;
      position: relative;
      overflow: hidden;
      opacity: 0;
      transform: translateY(10px);
    }

    .btn::before {
      content: '';
      position: absolute;
      top: 0;
      left: -100%;
      width: 100%;
      height: 100%;
      background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
      transition: left 0.7s ease;
    }

    .btn:hover::before {
      left: 100%;
    }

    .btn:hover {
      transform: translateY(-2px);
      box-shadow: 
        0 10px 25px -5px rgba(99, 102, 241, 0.5),
        0 0 0 1px rgba(99, 102, 241, 0.2);
    }

    .btn:active {
      transform: translateY(0);
    }

    .error {
      background: linear-gradient(135deg, rgba(239, 68, 68, 0.15), rgba(239, 68, 68, 0.05));
      border: 1px solid rgba(239, 68, 68, 0.3);
      color: #fca5a5;
      padding: 12px;
      border-radius: 12px;
      font-size: 14px;
      margin-bottom: 20px;
      text-align: center;
      opacity: 0;
      backdrop-filter: blur(10px);
    }

    @media (max-width: 575.98px) {
      .card {
        width: 100%;
        padding: 28px 20px;
        border-radius: 18px;
      }
      .card::before { border-radius: 19px; }
      .card h2, #loginTitle { font-size: 1.35rem; }
      input[type="text"], input[type="password"] { font-size: 16px; }
    }

    /* Loading overlay */
    .loading {
      display: none;
      position: absolute;
      top: 0;
      left: 0;
      right: 0;
      bottom: 0;
      background: rgba(30, 41, 59, 0.9);
      border-radius: 24px;
      backdrop-filter: blur(20px);
      z-index: 10;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      opacity: 0;
    }

    .loading-spinner {
      width: 48px;
      height: 48px;
      border: 3px solid transparent;
      border-radius: 50%;
      border-top-color: var(--primary);
      border-right-color: var(--primary);
      animation: spin 1s linear infinite;
      margin-bottom: 16px;
    }

    .loading-text {
      color: var(--text-muted);
      font-size: 14px;
      letter-spacing: 1px;
    }

    @keyframes spin {
      0% { transform: rotate(0deg); }
      100% { transform: rotate(360deg); }
    }

    /* Floating particles effect */
    .floating-particles {
      position: absolute;
      width: 100%;
      height: 100%;
      top: 0;
      left: 0;
      pointer-events: none;
      z-index: -1;
    }

    .floating-particle {
      position: absolute;
      width: 2px;
      height: 2px;
      background: rgba(99, 102, 241, 0.6);
      border-radius: 50%;
      box-shadow: 
        0 0 10px 2px rgba(99, 102, 241, 0.3),
        0 0 20px 4px rgba(99, 102, 241, 0.2);
      animation: float 15s infinite linear;
    }

    @keyframes float {
      0%, 100% {
        transform: translate(0, 0) scale(1);
        opacity: 0.6;
      }
      25% {
        transform: translate(20px, -20px) scale(1.2);
        opacity: 1;
      }
      50% {
        transform: translate(-15px, 15px) scale(0.8);
        opacity: 0.4;
      }
      75% {
        transform: translate(10px, 25px) scale(1.1);
        opacity: 0.8;
      }
    }
  </style>
</head>
<body class="<?php echo htmlspecialchars($login_body_class); ?>">

  <div id="three-container"></div>
  <div class="overlay"></div>
  <div class="floating-particles" id="floatingParticles"></div>

  <?php if (count(admin_supported_langs()) > 1): ?>
  <div class="login-lang-bar">
    <select class="login-lang-switch" id="adminLangSelect" aria-label="<?php echo t('Language'); ?>">
      <?php foreach (admin_supported_langs() as $code => $meta): ?>
        <option value="<?php echo htmlspecialchars($code); ?>"<?php echo $code === admin_lang() ? ' selected' : ''; ?>><?php echo htmlspecialchars($meta['native']); ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <?php endif; ?>

  <div class="wrap">
    <div class="card" role="main">
      <div class="loading" id="loading">
        <div class="loading-spinner"></div>
        <div class="loading-text"><?php echo strtoupper(t('Sign In')); ?>...</div>
      </div>
      <div class="login-logo-wrap">
        <img src="<?php echo htmlspecialchars($login_logo_url); ?>" alt="<?php echo htmlspecialchars($login_app_name); ?>">
      </div>
      <p class="login-welcome-title">
        <?php echo t('Welcome to'); ?> <?php echo htmlspecialchars($login_app_name); ?> <?php echo t('Admin Panel'); ?>
      </p>
      <h2 id="loginTitle"><?php echo strtoupper(t('Welcome back')); ?></h2>
      <p class="subtitle"><?php echo t('Sign in to your admin account'); ?></p>

      <?php
      if (!empty($_GET['error'])) {
          echo '<div class="error" id="errorMessage">' . htmlspecialchars($_GET['error']) . '</div>';
      }
      ?>

      <form method="post" action="process_login.php" autocomplete="off" id="loginForm">
        <div class="form-group">
          <label for="username"><?php echo t('Username'); ?></label>
          <div class="input-wrapper">
            <svg class="input-icon" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
              <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
              <circle cx="12" cy="7" r="4"></circle>
            </svg>
            <input id="username" type="text" name="username" placeholder="<?php echo t('Username'); ?>" required autofocus>
          </div>
        </div>

        <div class="form-group">
          <label for="password"><?php echo t('Password'); ?></label>
          <div class="input-wrapper">
            <svg class="input-icon" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
              <path d="M12 15v2m-6 4h12a2 2 0 0 0 2-2v-6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2Zm10-10V7a4 4 0 0 0-8 0v4h8Z"></path>
            </svg>
            <input id="password" type="password" name="password" placeholder="••••••••" required>
          </div>
        </div>

        <div class="row">
            <label class="remember">
                <input type="checkbox" name="remember" value="1"> <?php echo t('Remember me'); ?>
            </label>
        </div>
          
        <button type="submit" class="btn"><?php echo strtoupper(t('Sign In')); ?></button>
      </form>
<?php if ($is_sukoon_login): ?>
      <p class="login-footer-note">Swan Star &middot; Secure Admin Access</p>
<?php endif; ?>
    </div>
  </div>

  <script>
    const IS_SUKOON_LOGIN = window.LOGIN_PORTAL === 'sukoon';
    const IS_MOBILE_LOGIN = window.matchMedia('(max-width: 767.98px)').matches;

    // 3D Background with Three.js
    function init3DBackground() {
      const container = document.getElementById('three-container');
      
      // Scene setup
      const scene = new THREE.Scene();
      const camera = new THREE.PerspectiveCamera(75, window.innerWidth / window.innerHeight, 0.1, 1000);
      const renderer = new THREE.WebGLRenderer({ 
        antialias: true,
        alpha: true 
      });
      
      renderer.setSize(window.innerWidth, window.innerHeight);
      renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2));
      container.appendChild(renderer.domElement);
      
      // Create floating particles (lighter on mobile)
      const particleCount = IS_MOBILE_LOGIN ? 180 : (IS_SUKOON_LOGIN ? 320 : 500);
      const particles = new THREE.BufferGeometry();
      const positions = new Float32Array(particleCount * 3);
      const colors = new Float32Array(particleCount * 3);
      const sizes = new Float32Array(particleCount);
      
      const colorPalette = IS_SUKOON_LOGIN ? [
        new THREE.Color(0xd4a853), // Gold
        new THREE.Color(0xf0c96e), // Light gold
        new THREE.Color(0x1a2332), // Navy
        new THREE.Color(0x94a3b8)  // Slate
      ] : [
        new THREE.Color(0x6366f1),
        new THREE.Color(0x8b5cf6),
        new THREE.Color(0x06b6d4),
        new THREE.Color(0xec4899)
      ];
      
      for (let i = 0; i < particleCount; i++) {
        const i3 = i * 3;
        
        // Random positions in a sphere
        const radius = Math.random() * 20 + 5;
        const theta = Math.random() * Math.PI * 2;
        const phi = Math.acos(2 * Math.random() - 1);
        
        positions[i3] = radius * Math.sin(phi) * Math.cos(theta);
        positions[i3 + 1] = radius * Math.sin(phi) * Math.sin(theta);
        positions[i3 + 2] = radius * Math.cos(phi);
        
        // Random colors
        const color = colorPalette[Math.floor(Math.random() * colorPalette.length)];
        colors[i3] = color.r;
        colors[i3 + 1] = color.g;
        colors[i3 + 2] = color.b;
        
        // Random sizes
        sizes[i] = Math.random() * 0.2 + 0.1;
      }
      
      particles.setAttribute('position', new THREE.BufferAttribute(positions, 3));
      particles.setAttribute('color', new THREE.BufferAttribute(colors, 3));
      particles.setAttribute('size', new THREE.BufferAttribute(sizes, 1));
      
      const particleMaterial = new THREE.PointsMaterial({
        size: 0.2,
        vertexColors: true,
        transparent: true,
        opacity: 0.8,
        sizeAttenuation: true
      });
      
      const particleSystem = new THREE.Points(particles, particleMaterial);
      scene.add(particleSystem);
      
      // Create connections between particles
      const lineGeometry = new THREE.BufferGeometry();
      const linePositions = new Float32Array(particleCount * 6);
      lineGeometry.setAttribute('position', new THREE.BufferAttribute(linePositions, 3));
      
      const lineMaterial = new THREE.LineBasicMaterial({
        color: IS_SUKOON_LOGIN ? 0xd4a853 : 0x6366f1,
        transparent: true,
        opacity: 0.1
      });
      
      const lines = new THREE.LineSegments(lineGeometry, lineMaterial);
      scene.add(lines);
      
      // Add ambient light
      const ambientLight = new THREE.AmbientLight(0x404040, 0.5);
      scene.add(ambientLight);
      
      // Add directional light
      const directionalLight = new THREE.DirectionalLight(IS_SUKOON_LOGIN ? 0xd4a853 : 0x6366f1, 0.5);
      directionalLight.position.set(5, 5, 5);
      scene.add(directionalLight);
      
      // Mouse interaction
      const mouse = new THREE.Vector2();
      window.addEventListener('mousemove', (event) => {
        mouse.x = (event.clientX / window.innerWidth) * 2 - 1;
        mouse.y = -(event.clientY / window.innerHeight) * 2 + 1;
      });
      
      // Camera position
      camera.position.z = 15;
      
      // Animation variables
      const clock = new THREE.Clock();
      let time = 0;
      
      // Create floating particles for 2D effect
      function createFloatingParticles() {
        const container = document.getElementById('floatingParticles');
        const particleCount = IS_MOBILE_LOGIN ? 20 : 50;
        
        for (let i = 0; i < particleCount; i++) {
          const particle = document.createElement('div');
          particle.className = 'floating-particle';
          
          // Random position
          const left = Math.random() * 100;
          const top = Math.random() * 100;
          
          // Random size and color
          const size = Math.random() * 3 + 1;
          const color = colorPalette[Math.floor(Math.random() * colorPalette.length)];
          const delay = Math.random() * 15;
          
          particle.style.left = `${left}%`;
          particle.style.top = `${top}%`;
          particle.style.width = `${size}px`;
          particle.style.height = `${size}px`;
          particle.style.background = `rgba(${Math.round(color.r * 255)}, ${Math.round(color.g * 255)}, ${Math.round(color.b * 255)}, 0.6)`;
          particle.style.animationDelay = `${delay}s`;
          particle.style.boxShadow = `
            0 0 ${size * 5}px ${size * 2}px rgba(${Math.round(color.r * 255)}, ${Math.round(color.g * 255)}, ${Math.round(color.b * 255)}, 0.2),
            0 0 ${size * 10}px ${size * 4}px rgba(${Math.round(color.r * 255)}, ${Math.round(color.g * 255)}, ${Math.round(color.b * 255)}, 0.1)
          `;
          
          container.appendChild(particle);
        }
      }
      
      // Create 2D floating particles
      createFloatingParticles();
      
      // Animation loop
      function animate() {
        requestAnimationFrame(animate);
        
        const delta = clock.getDelta();
        time += delta;
        
        // Rotate particle system
        particleSystem.rotation.y += 0.002;
        particleSystem.rotation.x = Math.sin(time * 0.5) * 0.1;
        
        // Update particle positions with wave animation
        const positions = particleSystem.geometry.attributes.position.array;
        for (let i = 0; i < positions.length; i += 3) {
          const x = positions[i];
          const y = positions[i + 1];
          const z = positions[i + 2];
          
          // Create wave motion
          const wave = Math.sin(time + x * 0.1 + y * 0.1) * 0.3;
          positions[i + 2] = z + wave * 0.1;
          
          // Add subtle floating motion
          positions[i] = x + Math.sin(time + y * 0.05) * 0.02;
          positions[i + 1] = y + Math.cos(time + x * 0.05) * 0.02;
        }
        particleSystem.geometry.attributes.position.needsUpdate = true;
        
        // Update connections
        const linePositions = lines.geometry.attributes.position.array;
        let lineIndex = 0;
        
        for (let i = 0; i < positions.length; i += 3) {
          for (let j = i + 3; j < positions.length; j += 3) {
            const dx = positions[i] - positions[j];
            const dy = positions[i + 1] - positions[j + 1];
            const dz = positions[i + 2] - positions[j + 2];
            const distance = Math.sqrt(dx * dx + dy * dy + dz * dz);
            
            if (distance < 4) {
              linePositions[lineIndex++] = positions[i];
              linePositions[lineIndex++] = positions[i + 1];
              linePositions[lineIndex++] = positions[i + 2];
              linePositions[lineIndex++] = positions[j];
              linePositions[lineIndex++] = positions[j + 1];
              linePositions[lineIndex++] = positions[j + 2];
              
              if (lineIndex >= linePositions.length) break;
            }
          }
        }
        
        // Fill remaining positions
        for (let i = lineIndex; i < linePositions.length; i++) {
          linePositions[i] = 0;
        }
        
        lines.geometry.attributes.position.needsUpdate = true;
        
        // Mouse interaction
        particleSystem.rotation.y += mouse.x * 0.0005;
        particleSystem.rotation.x += mouse.y * 0.0005;
        
        // Smooth camera movement
        camera.position.x += (mouse.x * 2 - camera.position.x) * 0.05;
        camera.position.y += (-mouse.y * 2 - camera.position.y) * 0.05;
        camera.lookAt(scene.position);
        
        renderer.render(scene, camera);
      }
      
      // Handle window resize
      window.addEventListener('resize', () => {
        camera.aspect = window.innerWidth / window.innerHeight;
        camera.updateProjectionMatrix();
        renderer.setSize(window.innerWidth, window.innerHeight);
        renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2));
      });
      
      // Start animation
      animate();
    }
    
    // GSAP Animations for UI
    document.addEventListener("DOMContentLoaded", () => {
      // Initialize 3D background
      init3DBackground();
      
      // Animate card entrance
      function animateCard() {
        const tl = gsap.timeline();
        
        tl.to(".card", {
          y: 0,
          scale: 1,
          opacity: 1,
          duration: 1.2,
          ease: "elastic.out(1, 0.5)"
        })
        .to("#loginTitle", {
          y: 0,
          opacity: 1,
          duration: 0.8,
          ease: "power3.out"
        }, "-=0.5")
        .to(".subtitle", {
          y: 0,
          opacity: 1,
          duration: 0.8,
          ease: "power3.out"
        }, "-=0.6")
        .to(".error", {
          opacity: 1,
          duration: 0.6,
          ease: "power2.out"
        }, "-=0.4")
        .to(".form-group", {
          x: 0,
          opacity: 1,
          duration: 0.6,
          stagger: 0.15,
          ease: "power3.out"
        }, "-=0.3")
        .to(".row", {
          y: 0,
          opacity: 1,
          duration: 0.6,
          ease: "power3.out"
        }, "-=0.2")
        .to(".btn", {
          y: 0,
          opacity: 1,
          duration: 0.8,
          ease: "power3.out"
        }, "-=0.2");
      }
      
      // Form submission handling
      function setupFormAnimation() {
        const form = document.getElementById('loginForm');
        const loading = document.getElementById('loading');
        
        form.addEventListener('submit', function(e) {
          e.preventDefault();
          
          // Show loading animation
          gsap.to(loading, {
            display: "flex",
            opacity: 1,
            duration: 0.4
          });
          
          // Animate form elements out
          gsap.to("#loginTitle, .subtitle, .form-group, .row, .btn", {
            opacity: 0,
            y: -20,
            duration: 0.3,
            stagger: 0.05
          });
          
          // Animate card pulse
          gsap.to(".card::before", {
            opacity: 1,
            duration: 0.5,
            repeat: 2,
            yoyo: true,
            ease: "power2.inOut"
          });
          
          // Submit form after animation
          setTimeout(() => {
            form.submit();
          }, 1000);
        });
      }
      
      // Input focus animations
      function setupInputAnimations() {
        const inputs = document.querySelectorAll('input[type="text"], input[type="password"]');
        
        inputs.forEach(input => {
          input.addEventListener('focus', () => {
            gsap.to(input, {
              boxShadow: IS_SUKOON_LOGIN ? "0 0 0 4px rgba(212, 168, 83, 0.2)" : "0 0 0 4px rgba(99, 102, 241, 0.2)",
              background: "rgba(0, 0, 0, 0.6)",
              duration: 0.3
            });
            
            // Animate icon
            const icon = input.previousElementSibling;
            gsap.to(icon, {
              scale: 1.2,
              duration: 0.3,
              yoyo: true,
              repeat: 1
            });
          });
          
          input.addEventListener('blur', () => {
            gsap.to(input, {
              boxShadow: IS_SUKOON_LOGIN ? "0 0 0 0px rgba(212, 168, 83, 0.2)" : "0 0 0 0px rgba(99, 102, 241, 0.2)",
              background: "rgba(0, 0, 0, 0.3)",
              duration: 0.3
            });
          });
        });
      }
      
      // Button hover animation
      function setupButtonAnimations() {
        const button = document.querySelector('.btn');
        
        button.addEventListener('mouseenter', () => {
          gsap.to(button, {
            scale: 1.03,
            duration: 0.2
          });
          
          // Animate card border
          gsap.to(".card::before", {
            opacity: 1,
            duration: 0.3
          });
        });
        
        button.addEventListener('mouseleave', () => {
          gsap.to(button, {
            scale: 1,
            duration: 0.2
          });
          
          gsap.to(".card::before", {
            opacity: 0.7,
            duration: 0.3
          });
        });
      }
      
      // Error message animation
      function animateError() {
        const error = document.getElementById('errorMessage');
        if (error) {
          gsap.fromTo(error,
            { scale: 0, opacity: 0 },
            { 
              scale: 1, 
              opacity: 1, 
              duration: 0.8, 
              ease: "back.out(1.7)" 
            }
          );
          
          // Pulse error message
          gsap.to(error, {
            boxShadow: "0 0 20px rgba(239, 68, 68, 0.3)",
            duration: 1.5,
            repeat: 3,
            yoyo: true,
            ease: "power1.inOut"
          });
        }
      }
      
      // Initialize all animations
      function initAnimations() {
        animateCard();
        setupFormAnimation();
        setupInputAnimations();
        setupButtonAnimations();
        animateError();
        
        // Continuous subtle animations
        gsap.to(".card", {
          y: "+=5",
          duration: 3,
          repeat: -1,
          yoyo: true,
          ease: "sine.inOut"
        });
        
        // Title glow effect
        setInterval(() => {
          gsap.to("#loginTitle", {
            textShadow: IS_SUKOON_LOGIN ? "0 0 20px rgba(212, 168, 83, 0.45)" : "0 0 20px rgba(99, 102, 241, 0.5)",
            duration: 1,
            yoyo: true,
            repeat: 1,
            ease: "power2.inOut"
          });
        }, 3000);
      }
      
      // Start animations
      initAnimations();
    });
  </script>
</body>
</html>









