<?php
// APK Download Page
// Start output buffering to prevent any output issues
ob_start();

// Error reporting - disable display, enable logging
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

// Include config.php
$configPath = __DIR__ . '/../config.php';
if (file_exists($configPath)) {
    // Capture any output from config.php
    ob_start();
    
    // Include config - it will set up $conn
    // Note: config.php may die() if DB connection fails, so we need to handle that
    try {
        include_once $configPath;
        
        // Clear any output from config.php (like JSON error messages)
        ob_end_clean();
        
        // Remove the JSON content-type header that config.php sets
        if (function_exists('header_remove')) {
            header_remove('Content-Type');
        }
        
        // Set proper HTML content type (only if headers haven't been sent)
        if (!headers_sent()) {
            header('Content-Type: text/html; charset=UTF-8', true);
        }
    } catch (Exception $e) {
        // If config.php throws an exception, continue without database
        ob_end_clean();
        $conn = null;
        error_log("APK Download - Error including config.php: " . $e->getMessage());
        
        if (!headers_sent()) {
            header('Content-Type: text/html; charset=UTF-8', true);
        }
    }
} else {
    // Fallback if config doesn't exist
    $conn = null;
    error_log("APK Download - config.php not found at: " . $configPath);
}

// Ensure $conn is set (in case config.php didn't set it or connection failed)
if (!isset($conn) || !$conn) {
    $conn = null;
}

$apkFileName = 'swanstar.apk';
// The APK is stored in uploads/apk/ folder (relative to public folder)
$apkPath = __DIR__ . '/../uploads/apk/' . $apkFileName;
$apkExists = file_exists($apkPath);

// Try to get info from database if available
$dbRecord = null;
if ($apkExists && isset($conn) && $conn) {
    try {
        $dbQuery = "SELECT * FROM apk_uploads WHERE is_active = 1 ORDER BY created_at DESC LIMIT 1";
        $dbResult = $conn->query($dbQuery);
        if ($dbResult && $dbResult->num_rows > 0) {
            $dbRecord = $dbResult->fetch_assoc();
        }
    } catch (Exception $e) {
        // Database error - continue without database info
        error_log("APK Download - Database error: " . $e->getMessage());
    }
}

// Get file info if exists
$fileSize = 0;
$fileDate = "N/A";
$formattedSize = "N/A";

if ($apkExists) {
    $fileSize = filesize($apkPath);
    $fileDate = date("F d, Y H:i:s", filemtime($apkPath));
    
    if ($fileSize > 1024 * 1024) {
        $formattedSize = round($fileSize / (1024 * 1024), 2) . " MB";
    } else if ($fileSize > 1024) {
        $formattedSize = round($fileSize / 1024, 2) . " KB";
    } else {
        $formattedSize = $fileSize . " bytes";
    }
}

// Handle download
if (isset($_GET['download']) && $apkExists) {
    // Clear any output buffering
    ob_clean();
    
    // Update download count in database if record exists
    if ($dbRecord && isset($conn) && $conn) {
        try {
            $updateQuery = "UPDATE apk_uploads SET download_count = download_count + 1 WHERE id = ?";
            $stmt = $conn->prepare($updateQuery);
            if ($stmt) {
                $stmt->bind_param("i", $dbRecord['id']);
                $stmt->execute();
                $stmt->close();
            }
        } catch (Exception $e) {
            // Continue even if database update fails
            error_log("APK Download - Database update error: " . $e->getMessage());
        }
    }
    
    // Set headers for file download
    header('Content-Type: application/vnd.android.package-archive');
    header('Content-Disposition: attachment; filename="' . $apkFileName . '"');
    header('Content-Length: ' . $fileSize);
    header('Cache-Control: must-revalidate');
    header('Pragma: public');
    
    // Output file
    readfile($apkPath);
    ob_end_flush();
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Download Swan Star APK</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, Cantarell, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        
        .container {
            background: white;
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            max-width: 600px;
            width: 100%;
            padding: 40px;
            text-align: center;
        }
        
        .app-icon {
            width: 120px;
            height: 120px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border-radius: 25px;
            margin: 0 auto 30px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 60px;
            color: white;
            box-shadow: 0 10px 30px rgba(102, 126, 234, 0.4);
        }
        
        h1 {
            color: #333;
            font-size: 32px;
            margin-bottom: 10px;
            font-weight: 700;
        }
        
        .subtitle {
            color: #666;
            font-size: 16px;
            margin-bottom: 30px;
        }
        
        .file-info {
            background: #f8f9fa;
            border-radius: 12px;
            padding: 20px;
            margin: 30px 0;
            text-align: left;
        }
        
        .file-info-item {
            display: flex;
            justify-content: space-between;
            padding: 10px 0;
            border-bottom: 1px solid #e9ecef;
        }
        
        .file-info-item:last-child {
            border-bottom: none;
        }
        
        .file-info-label {
            color: #666;
            font-weight: 500;
        }
        
        .file-info-value {
            color: #333;
            font-weight: 600;
        }
        
        .download-btn {
            display: inline-block;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 18px 40px;
            border-radius: 12px;
            text-decoration: none;
            font-size: 18px;
            font-weight: 600;
            margin-top: 20px;
            transition: all 0.3s ease;
            box-shadow: 0 4px 15px rgba(102, 126, 234, 0.4);
            border: none;
            cursor: pointer;
        }
        
        .download-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(102, 126, 234, 0.6);
        }
        
        .download-btn:active {
            transform: translateY(0);
        }
        
        .download-btn:disabled {
            background: #ccc;
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }
        
        .error-message {
            background: #fee;
            color: #c33;
            padding: 20px;
            border-radius: 12px;
            margin: 20px 0;
            border: 1px solid #fcc;
        }
        
        .success-message {
            background: #efe;
            color: #3c3;
            padding: 20px;
            border-radius: 12px;
            margin: 20px 0;
            border: 1px solid #cfc;
        }
        
        .loading {
            display: inline-block;
            width: 20px;
            height: 20px;
            border: 3px solid rgba(255, 255, 255, 0.3);
            border-radius: 50%;
            border-top-color: white;
            animation: spin 1s ease-in-out infinite;
            margin-right: 10px;
            vertical-align: middle;
        }
        
        @keyframes spin {
            to { transform: rotate(360deg); }
        }
        
        .instructions {
            margin-top: 30px;
            padding: 20px;
            background: #f8f9fa;
            border-radius: 12px;
            text-align: left;
        }
        
        .instructions h3 {
            color: #333;
            margin-bottom: 15px;
            font-size: 18px;
        }
        
        .instructions ol {
            color: #666;
            padding-left: 20px;
        }
        
        .instructions li {
            margin-bottom: 10px;
            line-height: 1.6;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="app-icon">📱</div>
        <h1>Swan Star</h1>
        <p class="subtitle">Download the latest version of our app</p>
        
        <?php if ($apkExists): ?>
            <div class="file-info">
                <div class="file-info-item">
                    <span class="file-info-label">File Name:</span>
                    <span class="file-info-value"><?= htmlspecialchars($apkFileName) ?></span>
                </div>
                <div class="file-info-item">
                    <span class="file-info-label">File Size:</span>
                    <span class="file-info-value"><?= $formattedSize ?></span>
                </div>
                <div class="file-info-item">
                    <span class="file-info-label">Last Updated:</span>
                    <span class="file-info-value"><?= $fileDate ?></span>
                </div>
            </div>
            
            <a href="?download=1" class="download-btn" id="downloadBtn">
                <span id="downloadText">Download APK</span>
            </a>
            
            <div class="instructions">
                <h3>Installation Instructions:</h3>
                <ol>
                    <li>Tap the download button above to download the APK file</li>
                    <li>Once downloaded, open the file from your device's Downloads folder</li>
                    <li>If prompted, allow installation from "Unknown Sources" in your device settings</li>
                    <li>Follow the on-screen instructions to complete the installation</li>
                    <li>Enjoy using Swan Star!</li>
                </ol>
            </div>
        <?php else: ?>
            <div class="error-message">
                <strong>APK Not Available</strong><br>
                The APK file is currently not available for download. Please contact the administrator.
            </div>
        <?php endif; ?>
    </div>
    
    <script>
        const downloadBtn = document.getElementById('downloadBtn');
        const downloadText = document.getElementById('downloadText');
        
        if (downloadBtn) {
            downloadBtn.addEventListener('click', function(e) {
                downloadText.innerHTML = '<span class="loading"></span>Preparing download...';
                downloadBtn.style.pointerEvents = 'none';
                
                // Reset after a delay (in case download doesn't start)
                setTimeout(function() {
                    downloadText.textContent = 'Download APK';
                    downloadBtn.style.pointerEvents = 'auto';
                }, 5000);
            });
        }
    </script>
</body>
</html>
