<?php
// Start session only if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

// Ensure logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: ../../../login/');
    exit();
}

// Helper function to parse PHP size strings (e.g., "8M" to bytes)
function parsePhpSize($size) {
    $size = trim($size);
    $last = strtolower($size[strlen($size)-1]);
    $size = (int)$size;
    switch($last) {
        case 'g': $size *= 1024;
        case 'm': $size *= 1024;
        case 'k': $size *= 1024;
    }
    return $size;
}

// Check PHP upload configuration
$uploadMaxFilesize = ini_get('upload_max_filesize');
$postMaxSize = ini_get('post_max_size');
$uploadMaxFilesizeBytes = parsePhpSize($uploadMaxFilesize);
$postMaxSizeBytes = parsePhpSize($postMaxSize);
error_log("APK Upload - PHP Config - upload_max_filesize: $uploadMaxFilesize ($uploadMaxFilesizeBytes bytes), post_max_size: $postMaxSize ($postMaxSizeBytes bytes)");

// File upload directory (relative to public folder)
// From: public/admin/src/pages/profile/apk_upload.php
// To: public/uploads/apk/
// Need to go up 4 levels: profile -> pages -> src -> admin -> public
$baseDir = dirname(dirname(dirname(dirname(__DIR__)))); // Go up to public folder
$uploadDir = $baseDir . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'apk' . DIRECTORY_SEPARATOR;
$host = strtolower($_SERVER['HTTP_HOST'] ?? '');
$apkFileName = (strpos($host, 'swanstarvoice.online') !== false || strpos($host, 'swanstarvoice.online') !== false || strpos($host, 'oniza') !== false)
    ? 'drozly-chat.apk'
    : 'swanstar.apk';
$apkFilePath = $uploadDir . $apkFileName;
$message = "";
$messageType = ""; // success, error, info

// Ensure apk directory exists
if (!is_dir($uploadDir)) {
    if (!mkdir($uploadDir, 0755, true)) {
        $message = "Failed to create upload directory: " . $uploadDir;
        $messageType = "error";
        error_log("APK Upload - Failed to create directory: $uploadDir");
    } else {
        error_log("APK Upload - Directory created: $uploadDir");
    }
} else {
    // Check if directory is writable
    if (!is_writable($uploadDir)) {
        // Try to make it writable
        @chmod($uploadDir, 0755);
        if (!is_writable($uploadDir)) {
            $message = "Upload directory is not writable: " . $uploadDir;
            $messageType = "error";
            error_log("APK Upload - Directory not writable: $uploadDir");
        } else {
            error_log("APK Upload - Directory permissions fixed: $uploadDir");
        }
    } else {
        error_log("APK Upload - Directory is writable: $uploadDir");
    }
}

// Create apk_uploads table if it doesn't exist (with error handling)
if (isset($conn) && $conn) {
    $createTableQuery = "
    CREATE TABLE IF NOT EXISTS apk_uploads (
        id INT AUTO_INCREMENT PRIMARY KEY,
        file_name VARCHAR(255) NOT NULL,
        file_path TEXT NOT NULL,
        file_size BIGINT NOT NULL,
        uploaded_by INT NOT NULL,
        version VARCHAR(50) DEFAULT NULL,
        description TEXT DEFAULT NULL,
        is_active TINYINT(1) DEFAULT 1,
        download_count INT DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_uploaded_by (uploaded_by),
        INDEX idx_is_active (is_active),
        INDEX idx_created_at (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ";

    if (!$conn->query($createTableQuery)) {
        error_log("Error creating apk_uploads table: " . $conn->error);
    } else {
        // Try to add foreign key constraint if it doesn't exist (optional, won't fail if admins table doesn't exist)
        // Skip foreign key for now to avoid permission issues
        // Foreign key can be added manually if needed
    }
}

/* ===== APK UPLOAD LOGIC ===== */
// Debug: Log all POST and FILES data
error_log("APK Upload - REQUEST_METHOD: " . $_SERVER['REQUEST_METHOD']);
error_log("APK Upload - POST data: " . print_r($_POST, true));
error_log("APK Upload - FILES data: " . print_r($_FILES, true));
error_log("APK Upload - Content-Type: " . (isset($_SERVER['CONTENT_TYPE']) ? $_SERVER['CONTENT_TYPE'] : 'not set'));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['apk'])) {
    if (empty($message)) {
        $fileName = $_FILES['apk']['name'];
        $tmpName  = $_FILES['apk']['tmp_name'];
        $fileSize = $_FILES['apk']['size'];
        $fileError = $_FILES['apk']['error'];
        $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

        // Debug logging
        error_log("APK Upload Debug - File: $fileName, Size: $fileSize, Error: $fileError, Tmp: $tmpName");
        error_log("APK Upload Debug - Upload Dir: $uploadDir, Target Path: $apkFilePath");

        // Validate file type
        if ($ext !== "apk") {
            $message = "Only APK files are allowed. File extension: " . $ext;
            $messageType = "error";
        } 
        // Validate file size (800MB limit)
        else if ($fileSize > 800 * 1024 * 1024) {
            $message = "File size must be less than 800MB. File size: " . round($fileSize / (1024 * 1024), 2) . " MB";
            $messageType = "error";
        } 
        // Validate upload errors
        else if ($fileError !== UPLOAD_ERR_OK) {
            $uploadErrors = [
                UPLOAD_ERR_INI_SIZE => "File exceeds upload_max_filesize directive",
                UPLOAD_ERR_FORM_SIZE => "File exceeds MAX_FILE_SIZE directive",
                UPLOAD_ERR_PARTIAL => "File was only partially uploaded",
                UPLOAD_ERR_NO_FILE => "No file was uploaded",
                UPLOAD_ERR_NO_TMP_DIR => "Missing temporary folder",
                UPLOAD_ERR_CANT_WRITE => "Failed to write file to disk",
                UPLOAD_ERR_EXTENSION => "File upload stopped by extension"
            ];
            $errorMsg = isset($uploadErrors[$fileError]) ? $uploadErrors[$fileError] : "Unknown upload error";
            $message = "File upload error ($fileError): " . $errorMsg;
            $messageType = "error";
        }
        // Validate tmp file exists
        else if (!file_exists($tmpName)) {
            $message = "Temporary file not found. Please try again.";
            $messageType = "error";
        }
        // Validate upload directory is writable
        else if (!is_writable($uploadDir) && !is_writable(dirname($uploadDir))) {
            $message = "Upload directory is not writable. Please check permissions.";
            $messageType = "error";
        }
        // Process upload
        else {
            // Ensure directory exists and is writable
            if (!is_dir($uploadDir)) {
                if (!mkdir($uploadDir, 0755, true)) {
                    $message = "Failed to create upload directory: " . $uploadDir;
                    $messageType = "error";
                }
            }
            
            // Delete old file if exists (replacement logic)
            if (empty($message) && file_exists($apkFilePath)) {
                if (!unlink($apkFilePath)) {
                    $message = "Failed to delete old file. Please check file permissions.";
                    $messageType = "error";
                }
            }
            
            // Move uploaded file
            if (empty($message)) {
                if (move_uploaded_file($tmpName, $apkFilePath)) {
                    chmod($apkFilePath, 0644);
                    error_log("APK Upload Success - File moved to: $apkFilePath");
                    
                    // Verify file was actually saved
                    if (!file_exists($apkFilePath)) {
                        $message = "File upload appeared successful but file not found at destination.";
                        $messageType = "error";
                    } else {
                        // Update existing record or create new one (if database is available)
                        if (isset($conn) && $conn) {
                            try {
                                // Get relative path for database (from public folder)
                                $relativePath = '/uploads/apk/' . $apkFileName;
                                $uploadedBy = isset($_SESSION['user_id']) ? $_SESSION['user_id'] : 0;
                                
                                // Check if there's an existing active record
                                $checkQuery = "SELECT id FROM apk_uploads WHERE is_active = 1 LIMIT 1";
                                $checkResult = $conn->query($checkQuery);
                                
                                if ($checkResult && $checkResult->num_rows > 0) {
                                    // Update existing record
                                    $existingRecord = $checkResult->fetch_assoc();
                                    $recordId = $existingRecord['id'];
                                    
                                    $updateQuery = "UPDATE apk_uploads SET 
                                                   file_name = ?, 
                                                   file_path = ?, 
                                                   file_size = ?, 
                                                   uploaded_by = ?,
                                                   download_count = 0,
                                                   updated_at = CURRENT_TIMESTAMP
                                                   WHERE id = ?";
                                    $stmt = $conn->prepare($updateQuery);
                                    
                                    if ($stmt) {
                                        $stmt->bind_param("ssiii", $apkFileName, $relativePath, $fileSize, $uploadedBy, $recordId);
                                        if ($stmt->execute()) {
                                            $message = "APK uploaded successfully! Existing record has been updated in database.";
                                            $messageType = "success";
                                            error_log("APK Upload - Database record updated successfully. ID: " . $recordId);
                                        } else {
                                            $message = "APK uploaded but failed to update record in database: " . $stmt->error;
                                            $messageType = "error";
                                            error_log("APK Upload - Database update failed: " . $stmt->error);
                                        }
                                        $stmt->close();
                                    } else {
                                        $message = "APK uploaded but failed to prepare update statement: " . $conn->error;
                                        $messageType = "error";
                                        error_log("APK Upload - Database prepare failed: " . $conn->error);
                                    }
                                } else {
                                    // No existing record, create new one
                                    $insertQuery = "INSERT INTO apk_uploads (file_name, file_path, file_size, uploaded_by, is_active) 
                                                   VALUES (?, ?, ?, ?, 1)";
                                    $stmt = $conn->prepare($insertQuery);
                                    
                                    if ($stmt) {
                                        $stmt->bind_param("ssii", $apkFileName, $relativePath, $fileSize, $uploadedBy);
                                        if ($stmt->execute()) {
                                            $message = "APK uploaded successfully! New record created in database.";
                                            $messageType = "success";
                                            error_log("APK Upload - Database record inserted successfully. ID: " . $stmt->insert_id);
                                        } else {
                                            $message = "APK uploaded but failed to save record to database: " . $stmt->error;
                                            $messageType = "error";
                                            error_log("APK Upload - Database insert failed: " . $stmt->error);
                                        }
                                        $stmt->close();
                                    } else {
                                        $message = "APK uploaded but failed to prepare insert statement: " . $conn->error;
                                        $messageType = "error";
                                        error_log("APK Upload - Database prepare failed: " . $conn->error);
                                    }
                                }
                            } catch (Exception $e) {
                                $message = "APK uploaded successfully but database operation failed: " . $e->getMessage();
                                $messageType = "error";
                                error_log("APK Upload - Database exception: " . $e->getMessage());
                            }
                        } else {
                            $message = "APK uploaded successfully! (Database connection not available)";
                            $messageType = "success";
                        }
                    }
                } else {
                    $message = "Failed to move uploaded file. Source: $tmpName, Destination: $apkFilePath. Error: " . error_get_last()['message'];
                    $messageType = "error";
                    error_log("APK Upload Failed - move_uploaded_file returned false. Last error: " . print_r(error_get_last(), true));
                }
            }
        }
    }
    
    // If this is an AJAX request, return JSON response
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
        header('Content-Type: application/json');
        $response = [
            'status' => $messageType === 'success' ? 'success' : 'error',
            'message' => $message,
            'messageType' => $messageType,
            'debug' => [
                'uploadDir' => $uploadDir,
                'apkFilePath' => $apkFilePath,
                'fileExists' => file_exists($apkFilePath),
                'dirExists' => is_dir($uploadDir),
                'dirWritable' => is_writable($uploadDir)
            ]
        ];
        error_log("APK Upload - AJAX Response: " . json_encode($response));
        echo json_encode($response);
        exit;
    }
} else if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_FILES['apk'])) {
    // File not received - could be due to PHP size limits
    $contentLength = isset($_SERVER['CONTENT_LENGTH']) ? (int)$_SERVER['CONTENT_LENGTH'] : 0;
    $postMaxSize = ini_get('post_max_size');
    $postMaxSizeBytes = parsePhpSize($postMaxSize);
    
    // Check if request was too large
    if ($contentLength > $postMaxSizeBytes) {
        $message = "File too large! Request size ($contentLength bytes) exceeds PHP post_max_size ($postMaxSize). Please increase post_max_size in php.ini.";
        $messageType = "error";
    } else if ($contentLength > 0) {
        $message = "File upload failed. Content-Length: $contentLength bytes. Please check PHP upload settings (upload_max_filesize, post_max_size).";
        $messageType = "error";
    } else {
        $message = "No file received. Please select a file and try again.";
        $messageType = "error";
    }
    
    error_log("APK Upload - No file in FILES array");
    error_log("APK Upload - Content-Type: " . (isset($_SERVER['CONTENT_TYPE']) ? $_SERVER['CONTENT_TYPE'] : 'not set'));
    error_log("APK Upload - Content-Length: " . $contentLength);
    error_log("APK Upload - POST max size: " . $postMaxSize . " (" . $postMaxSizeBytes . " bytes)");
    error_log("APK Upload - FILES array: " . print_r($_FILES, true));
    
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
        header('Content-Type: application/json');
        echo json_encode([
            'status' => 'error',
            'message' => $message,
            'messageType' => $messageType,
            'debug' => [
                'uploadDir' => $uploadDir,
                'apkFilePath' => $apkFilePath,
                'fileExists' => file_exists($apkFilePath),
                'dirExists' => is_dir($uploadDir),
                'dirWritable' => is_writable($uploadDir),
                'files_received' => isset($_FILES) ? array_keys($_FILES) : 'no FILES array',
                'content_type' => isset($_SERVER['CONTENT_TYPE']) ? $_SERVER['CONTENT_TYPE'] : 'not set',
                'content_length' => isset($_SERVER['CONTENT_LENGTH']) ? $_SERVER['CONTENT_LENGTH'] : 'not set',
                'post_max_size' => ini_get('post_max_size'),
                'upload_max_filesize' => ini_get('upload_max_filesize'),
                'post_data_keys' => isset($_POST) ? array_keys($_POST) : 'no POST array'
            ]
        ]);
        exit;
    }
}

// Get file info if exists (from database first, then file system)
$fileInfo = null;
$formattedSize = "N/A";
$fileDate = "N/A";
$fileExists = false;
$dbRecord = null;

// Try to get latest active upload from database
if (isset($conn) && $conn) {
    try {
        $dbQuery = "SELECT * FROM apk_uploads WHERE is_active = 1 ORDER BY created_at DESC LIMIT 1";
        $dbResult = $conn->query($dbQuery);
        if ($dbResult && $dbResult->num_rows > 0) {
            $dbRecord = $dbResult->fetch_assoc();
            $fileExists = true;
            $fileSize = $dbRecord['file_size'];
            $fileDate = date("F d, Y H:i:s", strtotime($dbRecord['created_at']));
            
            if ($fileSize > 1024 * 1024) {
                $formattedSize = round($fileSize / (1024 * 1024), 2) . " MB";
            } else if ($fileSize > 1024) {
                $formattedSize = round($fileSize / 1024, 2) . " KB";
            } else {
                $formattedSize = $fileSize . " bytes";
            }
        }
    } catch (Exception $e) {
        error_log("Error querying apk_uploads table: " . $e->getMessage());
    }
}

// Fallback to file system if no database record
if (!$fileExists && file_exists($apkFilePath)) {
    // Fallback to file system if no database record
    $fileExists = true;
    $fileSize = filesize($apkFilePath);
    $fileDate = date("F d, Y H:i:s", filemtime($apkFilePath));
    
    if ($fileSize > 1024 * 1024) {
        $formattedSize = round($fileSize / (1024 * 1024), 2) . " MB";
    } else if ($fileSize > 1024) {
        $formattedSize = round($fileSize / 1024, 2) . " KB";
    } else {
        $formattedSize = $fileSize . " bytes";
    }
}

head();
?>

<div class="main-panel">
    <div class="content-wrapper">
        <div class="row">
            <div class="col-12 grid-margin stretch-card">
                <div class="card">
                    <div class="card-body">
                        <h4 class="card-title">APK File Upload</h4>
                        <p class="card-description">Upload or replace the APK file for public download</p>
                        
                        <?php if ($message): ?>
                            <div class="alert alert-<?= $messageType == 'success' ? 'success' : 'danger' ?> alert-dismissible fade show" role="alert">
                                <i class="mdi <?= $messageType == 'success' ? 'mdi-check-circle' : 'mdi-alert-circle' ?>"></i>
                                <?= htmlspecialchars($message) ?>
                                <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                                    <span aria-hidden="true">&times;</span>
                                </button>
                            </div>
                        <?php endif; ?>
                        
                        <!-- Current File Info -->
                        <?php if ($fileExists): ?>
                            <div class="card mb-4" style="background-color: #f8f9fa;">
                                <div class="card-body">
                                    <h5 class="card-title">
                                        <i class="mdi mdi-file-document"></i> Current APK File
                                    </h5>
                                    <div class="row mt-3">
                                        <div class="col-md-4">
                                            <p><strong>File Name:</strong> <?= htmlspecialchars($apkFileName) ?></p>
                                        </div>
                                        <div class="col-md-4">
                                            <p><strong>File Size:</strong> <?= $formattedSize ?></p>
                                        </div>
                                        <div class="col-md-4">
                                            <p><strong>Last Updated:</strong> <?= $fileDate ?></p>
                                        </div>
                                    </div>
                                    <div class="mt-3">
                                        <a href="/uploads/apk/<?= $apkFileName ?>" class="btn btn-primary" target="_blank">
                                            <i class="mdi mdi-download"></i> Download Current File
                                        </a>
                                        <a href="/apk/" class="btn btn-info" target="_blank">
                                            <i class="mdi mdi-open-in-new"></i> View Public Download Page
                                        </a>
                                        <?php if ($dbRecord): ?>
                                            <div class="mt-2">
                                                <small class="text-muted">
                                                    <strong>Uploaded by:</strong> Admin ID <?= $dbRecord['uploaded_by'] ?><br>
                                                    <strong>Total Downloads:</strong> <?= $dbRecord['download_count'] ?><br>
                                                    <strong>Database ID:</strong> #<?= $dbRecord['id'] ?>
                                                </small>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="alert alert-warning">
                                <i class="mdi mdi-alert"></i> No APK file currently uploaded. Please upload a file.
                            </div>
                        <?php endif; ?>
                        
                        <!-- Upload Form -->
                        <form method="post" enctype="multipart/form-data" id="uploadForm">
                            <div class="form-group">
                                <label for="apkFile">Select APK File</label>
                                <div class="input-group">
                                    <div class="custom-file">
                                        <input type="file" class="custom-file-input" id="apkFile" name="apk" accept=".apk" required>
                                        <label class="custom-file-label" for="apkFile" id="fileLabel">Choose file...</label>
                                    </div>
                                </div>
                                <small class="form-text text-muted">
                                    <i class="mdi mdi-information"></i> 
                                    Maximum file size: 800MB. Uploading a new file will replace the existing one.
                                </small>
                            </div>
                            
                            <div id="filePreview" class="mt-3"></div>
                            
                            <!-- Upload Progress Bar -->
                            <div id="uploadProgressContainer" class="mt-3" style="display: none;">
                                <div class="card" style="background-color: #f8f9fa;">
                                    <div class="card-body">
                                        <div class="d-flex justify-content-between align-items-center mb-2">
                                            <span class="font-weight-bold">Upload Progress</span>
                                            <span id="uploadPercentage" class="font-weight-bold text-primary">0%</span>
                                        </div>
                                        <div class="progress" style="height: 25px;">
                                            <div id="uploadProgressBar" class="progress-bar progress-bar-striped progress-bar-animated bg-primary" 
                                                 role="progressbar" style="width: 0%" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100">
                                                <span id="uploadProgressText" class="ml-2">0%</span>
                                            </div>
                                        </div>
                                        <div class="mt-2">
                                            <small class="text-muted">
                                                <span id="uploadedSize">0 MB</span> / <span id="totalSize">0 MB</span>
                                            </small>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <button type="submit" class="btn btn-primary mr-2" id="uploadBtn">
                                <i class="mdi mdi-upload"></i> Upload APK
                            </button>
                            <button type="reset" class="btn btn-light" onclick="resetForm()">
                                <i class="mdi mdi-refresh"></i> Reset
                            </button>
                        </form>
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
        if (this.files.length === 0) {
            fileLabel.textContent = 'Choose file...';
            filePreview.innerHTML = '';
            return;
        }
        
        const file = this.files[0];
        const fileName = file.name;
        const fileSize = file.size;
        const maxSize = 800 * 1024 * 1024; // 800MB
        
        // Check file size
        if (fileSize > maxSize) {
            alert('File size must be less than 800MB');
            this.value = '';
            fileLabel.textContent = 'Choose file...';
            filePreview.innerHTML = '';
            return;
        }
        
        // Format file size
        let formattedSize;
        if (fileSize > 1024 * 1024) {
            formattedSize = (fileSize / (1024 * 1024)).toFixed(2) + " MB";
        } else {
            formattedSize = (fileSize / 1024).toFixed(2) + " KB";
        }
        
        // Update file label
        fileLabel.textContent = fileName;
        
        // Update file preview
        filePreview.innerHTML = `
            <div class="alert alert-info">
                <i class="mdi mdi-file-document"></i>
                <strong>Selected File:</strong> ${fileName}<br>
                <strong>Size:</strong> ${formattedSize}
            </div>
        `;
    });

    // Format bytes to human readable
    function formatBytes(bytes) {
        if (bytes === 0) return '0 Bytes';
        const k = 1024;
        const sizes = ['Bytes', 'KB', 'MB', 'GB'];
        const i = Math.floor(Math.log(bytes) / Math.log(k));
        return Math.round((bytes / Math.pow(k, i)) * 100) / 100 + ' ' + sizes[i];
    }

    // Form submission with AJAX and progress tracking
    uploadForm.addEventListener('submit', function(e) {
        e.preventDefault();
        
        if (fileInput.files.length === 0) {
            alert('Please select a file first');
            return;
        }
        
        const file = fileInput.files[0];
        const maxSize = 800 * 1024 * 1024; // 800MB
        
        if (file.size > maxSize) {
            alert('File size must be less than 800MB');
            return;
        }
        
        // Show progress container
        const progressContainer = document.getElementById('uploadProgressContainer');
        const progressBar = document.getElementById('uploadProgressBar');
        const progressText = document.getElementById('uploadProgressText');
        const uploadPercentage = document.getElementById('uploadPercentage');
        const uploadedSize = document.getElementById('uploadedSize');
        const totalSize = document.getElementById('totalSize');
        
        progressContainer.style.display = 'block';
        progressBar.style.width = '0%';
        progressBar.setAttribute('aria-valuenow', '0');
        progressText.textContent = '0%';
        uploadPercentage.textContent = '0%';
        totalSize.textContent = formatBytes(file.size);
        uploadedSize.textContent = '0 Bytes';
        
        // Disable upload button
        uploadBtn.disabled = true;
        uploadBtn.innerHTML = '<span class="spinner-border spinner-border-sm mr-2"></span>Uploading...';
        
        // Create FormData
        const formData = new FormData();
        formData.append('apk', file);
        
        // Debug: Verify file is in FormData
        console.log('File to upload:', file.name, 'Size:', formatBytes(file.size));
        console.log('FormData entries:', Array.from(formData.entries()).map(e => e[0] + ': ' + (e[1] instanceof File ? e[1].name : e[1])));
        
        // Create XMLHttpRequest
        const xhr = new XMLHttpRequest();
        
        // Track upload progress
        xhr.upload.addEventListener('progress', function(e) {
            if (e.lengthComputable) {
                const percentComplete = (e.loaded / e.total) * 100;
                const roundedPercent = Math.round(percentComplete);
                
                // Update progress bar
                progressBar.style.width = percentComplete + '%';
                progressBar.setAttribute('aria-valuenow', roundedPercent);
                progressText.textContent = roundedPercent + '%';
                uploadPercentage.textContent = roundedPercent + '%';
                
                // Update uploaded size
                uploadedSize.textContent = formatBytes(e.loaded);
            }
        });
        
        // Handle upload completion
        xhr.addEventListener('load', function() {
            console.log('Upload response status:', xhr.status);
            console.log('Upload response text:', xhr.responseText);
            
            if (xhr.status === 200) {
                try {
                    const response = JSON.parse(xhr.responseText);
                    console.log('Parsed response:', response);
                    
                    if (response.status === 'success') {
                        // Show success message
                        progressBar.classList.remove('bg-primary');
                        progressBar.classList.add('bg-success');
                        progressText.textContent = '100%';
                        uploadPercentage.textContent = '100%';
                        uploadedSize.textContent = formatBytes(file.size);
                        
                        // Reload page after a short delay to show success message
                        setTimeout(function() {
                            window.location.reload();
                        }, 1500);
                    } else {
                        // Show error from server
                        progressBar.classList.remove('bg-primary');
                        progressBar.classList.add('bg-danger');
                        progressText.textContent = 'Error';
                        uploadPercentage.textContent = 'Error';
                        
                        let errorMsg = response.message || 'Upload failed. Please try again.';
                        if (response.debug) {
                            errorMsg += '\n\nDebug Info:\n';
                            errorMsg += 'Upload Dir: ' + response.debug.uploadDir + '\n';
                            errorMsg += 'File Path: ' + response.debug.apkFilePath + '\n';
                            errorMsg += 'File Exists: ' + response.debug.fileExists + '\n';
                            errorMsg += 'Dir Exists: ' + response.debug.dirExists + '\n';
                            errorMsg += 'Dir Writable: ' + response.debug.dirWritable;
                        }
                        alert(errorMsg);
                        
                        // Reset button
                        uploadBtn.disabled = false;
                        uploadBtn.innerHTML = '<i class="mdi mdi-upload"></i> Upload APK';
                        
                        // Hide progress after error
                        setTimeout(function() {
                            progressContainer.style.display = 'none';
                        }, 3000);
                    }
                } catch (e) {
                    console.error('Error parsing response:', e);
                    console.error('Response text:', xhr.responseText);
                    
                    // If response is not JSON, show error
                    progressBar.classList.remove('bg-primary');
                    progressBar.classList.add('bg-danger');
                    progressText.textContent = 'Error';
                    uploadPercentage.textContent = 'Error';
                    
                    alert('Server returned invalid response. Please check server logs.\n\nResponse: ' + xhr.responseText.substring(0, 200));
                    
                    // Reset button
                    uploadBtn.disabled = false;
                    uploadBtn.innerHTML = '<i class="mdi mdi-upload"></i> Upload APK';
                    
                    // Hide progress after error
                    setTimeout(function() {
                        progressContainer.style.display = 'none';
                    }, 3000);
                }
            } else {
                // Show error
                progressBar.classList.remove('bg-primary');
                progressBar.classList.add('bg-danger');
                progressText.textContent = 'Error';
                uploadPercentage.textContent = 'Error';
                
                alert('Upload failed with status ' + xhr.status + '. Please try again.\n\nResponse: ' + xhr.responseText.substring(0, 200));
                
                // Reset button
                uploadBtn.disabled = false;
                uploadBtn.innerHTML = '<i class="mdi mdi-upload"></i> Upload APK';
                
                // Hide progress after error
                setTimeout(function() {
                    progressContainer.style.display = 'none';
                }, 3000);
            }
        });
        
        // Handle upload errors
        xhr.addEventListener('error', function() {
            progressBar.classList.remove('bg-primary');
            progressBar.classList.add('bg-danger');
            progressText.textContent = 'Error';
            uploadPercentage.textContent = 'Error';
            
            alert('Upload failed due to network error. Please try again.');
            
            // Reset button
            uploadBtn.disabled = false;
            uploadBtn.innerHTML = '<i class="mdi mdi-upload"></i> Upload APK';
            
            // Hide progress after error
            setTimeout(function() {
                progressContainer.style.display = 'none';
            }, 3000);
        });
        
        // Handle upload abort
        xhr.addEventListener('abort', function() {
            progressBar.classList.remove('bg-primary');
            progressBar.classList.add('bg-warning');
            progressText.textContent = 'Cancelled';
            uploadPercentage.textContent = 'Cancelled';
            
            // Reset button
            uploadBtn.disabled = false;
            uploadBtn.innerHTML = '<i class="mdi mdi-upload"></i> Upload APK';
        });
        
        // Send request with AJAX header
        // IMPORTANT: Do NOT set Content-Type header - browser will set it automatically with boundary for FormData
        xhr.open('POST', window.location.href);
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        
        // Log before sending
        console.log('Sending AJAX request...');
        console.log('File in FormData:', file.name, file.size, 'bytes');
        
        xhr.send(formData);
    });
    
    function resetForm() {
        fileInput.value = '';
        fileLabel.textContent = 'Choose file...';
        filePreview.innerHTML = '';
        
        // Hide progress container
        const progressContainer = document.getElementById('uploadProgressContainer');
        if (progressContainer) {
            progressContainer.style.display = 'none';
        }
        
        // Reset button
        uploadBtn.disabled = false;
        uploadBtn.innerHTML = '<i class="mdi mdi-upload"></i> Upload APK';
    }
</script>

<?php
footer();
?>
