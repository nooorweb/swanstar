<?php
$uploadDir = "apk/";
$apkFile = $uploadDir . "swanstar.apk";
$message = "";
$messageType = ""; // success, error, info

/* ===== APK UPLOAD LOGIC ===== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['apk'])) {
    // Ensure apk directory exists
    if (!is_dir($uploadDir)) {
        if (!mkdir($uploadDir, 0755, true)) {
            $message = "Failed to create upload directory";
            $messageType = "error";
        }
    }

    if (empty($message)) {
        $fileName = $_FILES['apk']['name'];
        $tmpName  = $_FILES['apk']['tmp_name'];
        $fileSize = $_FILES['apk']['size'];
        $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

        // Validate file type
        if ($ext !== "apk") {
            $message = "Only APK files are allowed";
            $messageType = "error";
        } 
        // Validate file size (100MB limit)
else if ($fileSize > 800 * 1024 * 1024) {
            $message = "File size must be less than 100MB";
            $messageType = "error";
        } 
        // Validate upload errors
        else if ($_FILES['apk']['error'] !== UPLOAD_ERR_OK) {
            $message = "File upload error: " . $_FILES['apk']['error'];
            $messageType = "error";
        }
        // Process upload
        else {
            // Delete old file if exists
            if (file_exists($apkFile)) {
                unlink($apkFile);
            }
            
            // Move uploaded file
            if (move_uploaded_file($tmpName, $apkFile)) {
                chmod($apkFile, 0644);
                $message = "APK uploaded successfully!";
                $messageType = "success";
                
                // Refresh page after 2 seconds to show updated info
                header("Refresh: 2; url=" . $_SERVER['PHP_SELF']);
            } else {
                $message = "Upload failed. Please try again.";
                $messageType = "error";
            }
        }
    }
}

// Get file info if exists
$fileInfo = null;
$formattedSize = "N/A";
$fileDate = "N/A";

if (file_exists($apkFile)) {
    $fileSize = filesize($apkFile);
    $fileDate = date("F d, Y H:i", filemtime($apkFile));
    
    if ($fileSize > 1024 * 1024) {
        $formattedSize = round($fileSize / (1024 * 1024), 2) . " MB";
    } else if ($fileSize > 1024) {
        $formattedSize = round($fileSize / 1024, 2) . " KB";
    } else {
        $formattedSize = $fileSize . " bytes";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Swan Star App Download</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        body {
            background: linear-gradient(135deg, #1a237e 0%, #283593 100%);
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }

        .container {
            width: 100%;
            max-width: 500px;
            animation: fadeIn 0.5s ease-out;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .card {
            background: white;
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.2);
        }

        .header {
            background: linear-gradient(to right, #283593, #1a237e);
            color: white;
            padding: 30px 20px;
            text-align: center;
            position: relative;
        }

        .header::after {
            content: '';
            position: absolute;
            bottom: -10px;
            left: 50%;
            transform: translateX(-50%);
            width: 60px;
            height: 4px;
            background: #ff9800;
            border-radius: 2px;
        }

        .logo {
            font-size: 40px;
            margin-bottom: 10px;
            color: #ff9800;
        }

        .title {
            font-size: 28px;
            font-weight: 700;
            margin-bottom: 5px;
            letter-spacing: 0.5px;
        }

        .subtitle {
            font-size: 16px;
            opacity: 0.9;
            font-weight: 300;
        }

        .content {
            padding: 30px;
        }

        .section {
            margin-bottom: 30px;
        }

        .section-title {
            font-size: 18px;
            color: #283593;
            margin-bottom: 15px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .section-title i {
            color: #ff9800;
        }

        .download-area {
            background: #f8f9fa;
            border-radius: 12px;
            padding: 25px;
            text-align: center;
            border: 2px solid #e0e0e0;
        }

        .apk-info {
            display: flex;
            justify-content: space-between;
            background: white;
            border-radius: 10px;
            padding: 15px;
            margin-top: 20px;
            box-shadow: 0 3px 10px rgba(0, 0, 0, 0.05);
        }

        .info-item {
            text-align: center;
            flex: 1;
        }

        .info-label {
            font-size: 12px;
            color: #777;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 5px;
        }

        .info-value {
            font-size: 16px;
            font-weight: 600;
            color: #283593;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            padding: 15px 30px;
            font-size: 16px;
            font-weight: 600;
            border-radius: 10px;
            border: none;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            min-width: 200px;
        }

        .btn-primary {
            background: linear-gradient(to right, #283593, #1a237e);
            color: white;
        }

        .btn-primary:hover {
            background: linear-gradient(to right, #1a237e, #283593);
            box-shadow: 0 5px 15px rgba(40, 53, 147, 0.3);
            transform: translateY(-2px);
        }

        .btn-secondary {
            background: #f8f9fa;
            color: #283593;
            border: 2px solid #e0e0e0;
        }

        .btn-secondary:hover:not(:disabled) {
            background: #e9ecef;
            border-color: #283593;
        }

        .upload-area {
            background: #f8f9fa;
            border-radius: 12px;
            padding: 25px;
            border: 2px solid #e0e0e0;
        }

        .file-input-wrapper {
            position: relative;
            overflow: hidden;
            display: inline-block;
            margin-bottom: 20px;
            width: 100%;
        }

        .file-input-wrapper input[type=file] {
            position: absolute;
            left: 0;
            top: 0;
            opacity: 0;
            width: 100%;
            height: 100%;
            cursor: pointer;
        }

        .file-label {
            display: block;
            padding: 20px;
            background: white;
            border-radius: 10px;
            border: 2px dashed #bdbdbd;
            text-align: center;
            color: #666;
            font-weight: 500;
            transition: all 0.3s ease;
        }

        .file-label:hover {
            border-color: #283593;
            color: #283593;
        }

        .file-label i {
            font-size: 24px;
            margin-bottom: 10px;
            display: block;
            color: #ff9800;
        }

        .message {
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
            text-align: center;
            font-weight: 500;
            animation: slideIn 0.3s ease-out;
        }

        @keyframes slideIn {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .success {
            background-color: #e8f5e9;
            color: #2e7d32;
            border-left: 4px solid #4caf50;
        }

        .error {
            background-color: #ffebee;
            color: #c62828;
            border-left: 4px solid #f44336;
        }

        .info {
            background-color: #e3f2fd;
            color: #1565c0;
            border-left: 4px solid #2196f3;
        }

        .footer {
            text-align: center;
            margin-top: 20px;
            font-size: 13px;
            color: #888;
        }

        .no-apk {
            padding: 20px;
            background: #ffebee;
            border-radius: 10px;
            color: #c62828;
            text-align: center;
            border-left: 4px solid #f44336;
        }

        .divider {
            height: 1px;
            background: #e0e0e0;
            margin: 30px 0;
            position: relative;
        }

        .divider-text {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            background: white;
            padding: 0 15px;
            color: #888;
            font-size: 14px;
        }

        /* Simple spinner */
        .spinner {
            display: inline-block;
            width: 20px;
            height: 20px;
            border: 3px solid rgba(255,255,255,.3);
            border-radius: 50%;
            border-top-color: #fff;
            animation: spin 1s ease-in-out infinite;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        /* File preview */
        .file-preview {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 15px;
            background: #f1f8e9;
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
            border: 2px solid #4caf50;
        }

        .file-preview-icon {
            font-size: 30px;
            color: #4caf50;
        }

        .file-preview-info {
            text-align: left;
        }

        .file-preview-name {
            font-weight: 600;
            color: #2e7d32;
        }

        .file-preview-size {
            font-size: 14px;
            color: #666;
        }

        @media (max-width: 600px) {
            .content {
                padding: 20px;
            }
            
            .apk-info {
                flex-direction: column;
                gap: 15px;
            }
            
            .btn {
                width: 100%;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="card">
            <div class="header">
                <div class="logo">
                    <i class="fas fa-star"></i>
                </div>
                <h1 class="title">Swan Star</h1>
                <p class="subtitle">Android Application</p>
            </div>
            
            <div class="content">
                <?php if ($message): ?>
                    <div class="message <?= $messageType ?>">
                        <i class="fas <?= $messageType == 'success' ? 'fa-check-circle' : 'fa-exclamation-circle' ?>"></i>
                        <?= htmlspecialchars($message) ?>
                    </div>
                <?php endif; ?>
                
                <div class="section">
                    <div class="section-title">
                        <i class="fas fa-download"></i>
                        Download Latest Version
                    </div>
                    
                    <?php if (file_exists($apkFile)): ?>
                        <div class="download-area">
                            <p style="margin-bottom: 20px; color: #555;">Click the button below to download the latest version of Swan Star app</p>
                            <a class="btn btn-primary" href="<?= $apkFile ?>" download="ShaheenStar.apk">
                                <i class="fas fa-download"></i> Download APK
                            </a>
                            
                            <div class="apk-info">
                                <div class="info-item">
                                    <div class="info-label">File Size</div>
                                    <div class="info-value"><?= $formattedSize ?></div>
                                </div>
                                <div class="info-item">
                                    <div class="info-label">Last Updated</div>
                                    <div class="info-value"><?= $fileDate ?></div>
                                </div>
                                <div class="info-item">
                                    <div class="info-label">Version</div>
                                    <div class="info-value">Latest</div>
                                </div>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="no-apk">
                            <i class="fas fa-exclamation-triangle"></i>
                            <p>APK file not available. Please upload the latest version.</p>
                        </div>
                    <?php endif; ?>
                </div>
                
                <div class="divider">
                    <span class="divider-text">Admin Section</span>
                </div>
                
                <div class="section">
                    <div class="section-title">
                        <i class="fas fa-upload"></i>
                        Upload New APK
                    </div>
                    
                    <div class="upload-area">
                        <form method="post" enctype="multipart/form-data" id="uploadForm">
                            <div class="file-input-wrapper">
                                <input type="file" name="apk" id="apkFile" accept=".apk" required>
                                <label for="apkFile" class="file-label" id="fileLabel">
                                    <i class="fas fa-cloud-upload-alt"></i>
                                    <span>Click to select APK file</span>
                                    <div style="font-size: 12px; margin-top: 5px;">Max size: 800MB</div>
                                </label>
                            </div>
                            
                            <div id="filePreview"></div>
                            
                            <button class="btn btn-secondary" type="submit" id="uploadBtn">
                                <i class="fas fa-upload"></i> Upload APK
                            </button>
                        </form>
                        
                        <div class="footer">
                            <p>Uploading a new APK will replace the existing version</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        // File input label update
        const fileInput = document.getElementById('apkFile');
        const fileLabel = document.getElementById('fileLabel');
        const filePreview = document.getElementById('filePreview');
        const uploadForm = document.getElementById('uploadForm');
        const uploadBtn = document.getElementById('uploadBtn');

        fileInput.addEventListener('change', function(e) {
            if (this.files.length === 0) return;
            
            const file = this.files[0];
            const fileName = file.name;
            const fileSize = file.size;
const maxSize = 800 * 1024 * 1024; // 800MB
            
            // Check file size
            if (fileSize > maxSize) {
                alert('File size must be less than 100MB');
                this.value = '';
                return;
            }
            
            // Format file size
            let formattedSize;
            if (fileSize > 1024 * 1024) {
                formattedSize = (fileSize / (1024 * 1024)).toFixed(2) + " MB";
            } else {
                formattedSize = (fileSize / 1024).toFixed(2) + " KB";
            }
            
            // Update file preview
            filePreview.innerHTML = `
                <div class="file-preview">
                    <div class="file-preview-icon">
                        <i class="fas fa-file-archive"></i>
                    </div>
                    <div class="file-preview-info">
                        <div class="file-preview-name">${fileName}</div>
                        <div class="file-preview-size">Size: ${formattedSize}</div>
                    </div>
                </div>
            `;
            
            // Update label
            fileLabel.innerHTML = `
                <i class="fas fa-check-circle" style="color: #4caf50;"></i>
                <span>File selected</span>
                <div style="font-size: 12px; margin-top: 5px;">${fileName}</div>
            `;
            fileLabel.style.borderColor = "#4caf50";
            fileLabel.style.backgroundColor = "#f1f8e9";
        });

        // Form submission with simple loading
        uploadForm.addEventListener('submit', function(e) {
            if (fileInput.files.length === 0) {
                e.preventDefault();
                alert('Please select a file first');
                return;
            }
            
            const file = fileInput.files[0];
const maxSize = 800 * 1024 * 1024; // 800MB
            
            if (file.size > maxSize) {
                e.preventDefault();
                alert('File size must be less than 100MB');
                return;
            }
            
            // Show loading state
            uploadBtn.disabled = true;
            uploadBtn.innerHTML = '<span class="spinner"></span> Uploading...';
        });
    </script>
</body>
</html>

































