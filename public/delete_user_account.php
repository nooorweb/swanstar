<?php
/**
 * USER ACCOUNT DELETION REQUEST PAGE
 * 
 * Displays a form where users can request account deletion.
 * Submits deletion request to be reviewed by admin.
 */

// Check request method first
$isPostRequest = $_SERVER['REQUEST_METHOD'] === 'POST';

// For POST requests, we need config and JSON header
if ($isPostRequest) {
    define('SKIP_SESSION', true);
    require __DIR__ . '/config.php';

    header('Content-Type: application/json; charset=utf-8');
    
    // Get and sanitize inputs
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $reason = trim($_POST['reason'] ?? '');
    
    // Validate required fields
    if (empty($name)) {
        http_response_code(400);
        echo json_encode([
            "status" => "error",
            "message" => "Name is required"
        ]);
        exit;
    }
    
    if (empty($email)) {
        http_response_code(400);
        echo json_encode([
            "status" => "error",
            "message" => "Email is required"
        ]);
        exit;
    }
    
    if (empty($reason)) {
        http_response_code(400);
        echo json_encode([
            "status" => "error",
            "message" => "Reason for deletion is required"
        ]);
        exit;
    }
    
    // Validate email format
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        http_response_code(400);
        echo json_encode([
            "status" => "error",
            "message" => "Invalid email format"
        ]);
        exit;
    }
    
    // Sanitize inputs
    $name = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
    $email = filter_var($email, FILTER_SANITIZE_EMAIL);
    $reason = htmlspecialchars($reason, ENT_QUOTES, 'UTF-8');
    
    // Limit reason length
    if (strlen($reason) > 1000) {
        $reason = substr($reason, 0, 1000);
    }
    
    try {
        // Verify user exists (case-insensitive check)
        $stmt = $conn->prepare("SELECT id, name, email, username FROM users WHERE LOWER(email) = LOWER(?)");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 0) {
            throw new Exception("No account found with this email address");
        }
        
        $user = $result->fetch_assoc();
        $user_id = $user['id'];
        
        // Normalize the name: use user's database name/username if the input name is not an exact match
        $db_name = trim($user['name'] ?? '');
        $db_username = trim($user['username'] ?? '');
        if (!empty($db_name)) {
            $name = $db_name;
        } elseif (!empty($db_username)) {
            $name = $db_username;
        }
        
        // Create account_deletion_requests table if it doesn't exist
        $create_table = "
            CREATE TABLE IF NOT EXISTS account_deletion_requests (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                user_name VARCHAR(255),
                user_email VARCHAR(255),
                deletion_reason TEXT,
                status ENUM('pending', 'approved', 'rejected') DEFAULT 'pending',
                requested_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                processed_at TIMESTAMP NULL,
                processed_by INT NULL,
                ip_address VARCHAR(45),
                INDEX idx_user_id (user_id),
                INDEX idx_status (status),
                INDEX idx_requested_at (requested_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ";
        $conn->query($create_table);
        
        // Check if user already has a pending request
        $check_stmt = $conn->prepare("SELECT id FROM account_deletion_requests WHERE user_id = ? AND status = 'pending'");
        $check_stmt->bind_param("i", $user_id);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        
        if ($check_result->num_rows > 0) {
            $check_stmt->close();
            echo json_encode([
                "status" => "error",
                "message" => "You already have a pending deletion request. Please wait for admin approval."
            ]);
            exit;
        }
        $check_stmt->close();
        
        // Save deletion request
        $ip_address = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $insert_stmt = $conn->prepare("
            INSERT INTO account_deletion_requests (user_id, user_name, user_email, deletion_reason, ip_address) 
            VALUES (?, ?, ?, ?, ?)
        ");
        $insert_stmt->bind_param("issss", $user_id, $name, $email, $reason, $ip_address);
        
        if ($insert_stmt->execute()) {
            echo json_encode([
                "status" => "success",
                "message" => "Your account deletion request has been submitted successfully. An admin will review it shortly."
            ]);
        } else {
            throw new Exception("Failed to submit deletion request. Please try again.");
        }
        
        $insert_stmt->close();
        $stmt->close();
        $conn->close();
        
    } catch (Exception $e) {
        http_response_code(400);
        echo json_encode([
            "status" => "error",
            "message" => $e->getMessage()
        ]);
    }
    exit;
}

// Display form (GET request)
$isOniza = strpos(__DIR__, 'oniza-voice') !== false
    || stripos((string) ($_SERVER['HTTP_HOST'] ?? ''), 'drozlychat') !== false
    || stripos((string) ($_SERVER['HTTP_HOST'] ?? ''), 'oniza') !== false;
$brandName = $isOniza ? 'Swan Star' : 'Swan Star';
$brandLogo = $isOniza ? 'admin/src/assets/images/logo-drozly.png' : 'dashboard/assets/logo.jpeg';
$privacyUrl = $isOniza ? 'api-h5/privacy-policy.html' : 'api-h5/privacy-policy.html';
$childSafetyUrl = 'api-h5/child-safety.html';
header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Delete My Account | <?php echo htmlspecialchars($brandName); ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;600;700&family=Inter:wght@300;400;500;600&display=swap" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            background: #160e05;
            min-height: 100vh;
            color: #fff;
            padding-top: 80px;
        }
        /* Header */
        .site-header {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            z-index: 50;
            background: rgba(22, 14, 5, 0.95);
            backdrop-filter: blur(20px);
            border-bottom: 1px solid rgba(255,255,255,0.1);
        }
        .header-inner {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 1rem;
            height: 64px;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        .logo-link {
            display: flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
            color: inherit;
        }
        .logo-icon {
            width: 32px;
            height: 32px;
            background: linear-gradient(135deg, #eab308, #ca8a04);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            font-size: 14px;
            color: #fff;
        }
        .logo-text {
            font-family: 'Playfair Display', serif;
            font-size: 1.25rem;
            font-weight: 700;
            background: linear-gradient(135deg, #d49a37, #f4d03f);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        .nav-links {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.5rem 1.5rem;
        }
        .nav-links a {
            color: rgba(255,255,255,0.9);
            text-decoration: none;
            font-size: 0.9375rem;
            transition: color 0.2s;
        }
        .nav-links a:hover, .nav-links a.active {
            color: #eab308;
        }
        @media (max-width: 768px) {
            .nav-links { display: none; }
        }
        /* Footer */
        .site-footer {
            margin-top: 3rem;
            padding: 3rem 1rem;
            border-top: 1px solid rgba(255,255,255,0.1);
            text-align: center;
        }
        .footer-inner {
            max-width: 1200px;
            margin: 0 auto;
        }
        .footer-logo {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 1rem;
        }
        .footer-logo .logo-icon { width: 32px; height: 32px; font-size: 14px; }
        .footer-links {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 1rem 1.5rem;
            margin-bottom: 1rem;
        }
        .footer-links a {
            color: rgba(255,255,255,0.6);
            text-decoration: none;
            font-size: 0.875rem;
        }
        .footer-links a:hover { color: #eab308; }
        .footer-copy { color: rgba(255,255,255,0.5); font-size: 0.875rem; }
        .footer-address { color: rgba(255,255,255,0.4); font-size: 0.75rem; margin-top: 0.5rem; }
        .container {
            max-width: 600px;
            width: 100%;
            margin: 0 auto;
            padding: 20px;
        }
        .card {
            background: rgba(255,255,255,0.05);
            border-radius: 15px;
            border: 1px solid rgba(255,255,255,0.1);
            box-shadow: 0 10px 40px rgba(0,0,0,0.3);
            overflow: hidden;
        }
        .card-header {
            background: linear-gradient(135deg, #2b1b0b 0%, #160e05 100%);
            color: white;
            padding: 30px;
            text-align: center;
            border: 1px solid rgba(255,255,255,0.1);
        }
        .card-header h1 {
            font-size: 28px;
            margin-bottom: 10px;
        }
        .card-header p {
            opacity: 0.9;
            font-size: 14px;
        }
        .card-body {
            padding: 30px;
        }
        .form-group {
            margin-bottom: 20px;
        }
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: rgba(255,255,255,0.9);
        }
        .form-group input,
        .form-group textarea {
            width: 100%;
            padding: 12px;
            border: 2px solid rgba(255,255,255,0.2);
            border-radius: 8px;
            font-size: 14px;
            background: rgba(255,255,255,0.05);
            color: #fff;
            transition: border-color 0.3s;
        }
        .form-group input::placeholder,
        .form-group textarea::placeholder { color: rgba(255,255,255,0.4); }
        .form-group input:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: #eab308;
        }
        .form-group textarea {
            resize: vertical;
            min-height: 120px;
        }
        .form-group small {
            display: block;
            margin-top: 5px;
            color: rgba(255,255,255,0.5);
            font-size: 12px;
        }
        .btn {
            width: 100%;
            padding: 14px;
            background: linear-gradient(135deg, #eab308 0%, #ca8a04 100%);
            color: #160e05;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: transform 0.2s, box-shadow 0.2s;
        }
        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 20px rgba(234, 179, 8, 0.4);
        }
        .btn:active {
            transform: translateY(0);
        }
        .btn:disabled {
            opacity: 0.6;
            cursor: not-allowed;
            transform: none;
        }
        .alert {
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            display: none;
        }
        .alert-success {
            background: rgba(34, 197, 94, 0.2);
            color: #86efac;
            border: 1px solid rgba(34, 197, 94, 0.4);
        }
        .alert-error {
            background: rgba(239, 68, 68, 0.2);
            color: #fca5a5;
            border: 1px solid rgba(239, 68, 68, 0.4);
        }
        .warning-box {
            background: rgba(234, 179, 8, 0.15);
            border: 1px solid rgba(234, 179, 8, 0.4);
            color: #fef08a;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        .warning-box strong {
            display: block;
            margin-bottom: 5px;
        }
        .spinner {
            display: none;
            text-align: center;
            margin: 10px 0;
        }
        .spinner-border {
            border: 3px solid rgba(255,255,255,0.2);
            border-top: 3px solid #eab308;
            border-radius: 50%;
            width: 30px;
            height: 30px;
            animation: spin 1s linear infinite;
            margin: 0 auto;
        }
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        </style>
</head>
<body>
    <header class="site-header">
        <div class="header-inner">
            <a href="dashboard/index.html" class="logo-link">
                <img src="<?php echo htmlspecialchars($brandLogo); ?>" alt="<?php echo htmlspecialchars($brandName); ?> Logo" style="width: 32px; height: 32px; border-radius: 50%; object-fit: cover;">
                <span class="logo-text"><?php echo htmlspecialchars($brandName); ?></span>
            </a>
            <nav class="nav-links">
                <a href="dashboard/index.html">Home</a>
                <a href="dashboard/about.html">About</a>
                <a href="dashboard/features.html">Features</a>
                <a href="dashboard/download.html">Download</a>
                <a href="dashboard/contact.html">Contact</a>
                <a href="dashboard/admin.html">Admin</a>
                <a href="delete_user_account.php" class="active">Delete Account</a>
                <a href="dashboard/terms.html">Terms</a>
                <a href="<?php echo htmlspecialchars($privacyUrl); ?>">Privacy</a>
                <a href="<?php echo htmlspecialchars($childSafetyUrl); ?>">Child Safety</a>
            </nav>
        </div>
    </header>

    <div class="container">
        <div class="card">
            <div class="card-header">
                <h1>🗑️ Delete My Account</h1>
                <p>Request account deletion</p>
            </div>
            <div class="card-body">
                <div class="warning-box">
                    <strong>⚠️ Important Notice</strong>
                    <p>Once your account is deleted, all your data including messages, coins, and profile information will be permanently removed and cannot be recovered.</p>
                </div>
                
                <div id="alert" class="alert"></div>
                
                <form id="deleteAccountForm">
                    <div class="form-group">
                        <label for="name">Full Name or Username *</label>
                        <input type="text" id="name" name="name" required placeholder="Enter your full name or username">
                        <small>Enter the exact name or username associated with your account</small>
                    </div>
                    
                    <div class="form-group">
                        <label for="email">Email Address *</label>
                        <input type="email" id="email" name="email" required placeholder="Enter your email address">
                        <small>Enter the email address associated with your account</small>
                    </div>
                    
                    <div class="form-group">
                        <label for="reason">Reason for Deletion *</label>
                        <textarea id="reason" name="reason" required placeholder="Please tell us why you want to delete your account..."></textarea>
                        <small>Your feedback helps us improve our service</small>
                    </div>
                    
                    <div class="spinner" id="spinner">
                        <div class="spinner-border"></div>
                    </div>
                    
                    <button type="submit" class="btn" id="submitBtn">
                        Submit Deletion Request
                    </button>
                </form>
            </div>
        </div>
    </div>

    <footer class="site-footer">
        <div class="footer-inner">
            <div class="footer-logo">
                <img src="<?php echo htmlspecialchars($brandLogo); ?>" alt="<?php echo htmlspecialchars($brandName); ?> Logo" style="width: 32px; height: 32px; border-radius: 50%; object-fit: cover;">
                <span class="logo-text"><?php echo htmlspecialchars($brandName); ?></span>
            </div>
            <nav class="footer-links">
                <a href="delete_user_account.php">Delete User Account</a>
                <a href="dashboard/terms.html">Terms and Conditions</a>
                <a href="<?php echo htmlspecialchars($privacyUrl); ?>">Privacy Policy</a>
                <a href="<?php echo htmlspecialchars($childSafetyUrl); ?>">Child Safety Standards</a>
            </nav>
            <p class="footer-copy">© 2025 Sky Logic Solutions. All rights reserved.</p>
            <p class="footer-address">Room 1208, Building 3, Jing'an International Plaza, No. 88 West Nanjing Road, Shanghai, China</p>
        </div>
    </footer>
    
    <script>
        document.getElementById('deleteAccountForm').addEventListener('submit', async function(e) {
            e.preventDefault();
            
            const form = e.target;
            const submitBtn = document.getElementById('submitBtn');
            const spinner = document.getElementById('spinner');
            const alert = document.getElementById('alert');
            
            // Get form data
            const formData = new FormData(form);
            
            // Disable submit button and show spinner
            submitBtn.disabled = true;
            spinner.style.display = 'block';
            alert.style.display = 'none';
            
            try {
                const response = await fetch('delete_user_account.php', {
                    method: 'POST',
                    body: formData
                });
                
                const data = await response.json();
                
                // Hide spinner
                spinner.style.display = 'none';
                
                // Show alert
                alert.style.display = 'block';
                
                if (!response.ok && !data.message) {
                    throw new Error('Server error (' + response.status + ')');
                }
                
                if (data.status === 'success') {
                    alert.className = 'alert alert-success';
                    alert.textContent = data.message;
                    form.reset();
                    
                    // Disable form after success
                    form.querySelectorAll('input, textarea').forEach(input => {
                        input.disabled = true;
                    });
                    submitBtn.disabled = true;
                } else {
                    alert.className = 'alert alert-error';
                    alert.textContent = data.message;
                    submitBtn.disabled = false;
                }
            } catch (error) {
                spinner.style.display = 'none';
                alert.style.display = 'block';
                alert.className = 'alert alert-error';
                alert.textContent = 'An error occurred. Please try again.';
                submitBtn.disabled = false;
            }
        });
    </script>
</body>
</html>
