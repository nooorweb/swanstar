<?php
/**
 * PHP Upload Settings Checker
 * This file shows current PHP upload configuration
 */

// Helper function to parse PHP size strings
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

$uploadMaxFilesize = ini_get('upload_max_filesize');
$postMaxSize = ini_get('post_max_size');
$maxExecutionTime = ini_get('max_execution_time');
$maxInputTime = ini_get('max_input_time');
$memoryLimit = ini_get('memory_limit');

$uploadMaxFilesizeBytes = parsePhpSize($uploadMaxFilesize);
$postMaxSizeBytes = parsePhpSize($postMaxSize);
$memoryLimitBytes = parsePhpSize($memoryLimit);

?>
<!DOCTYPE html>
<html>
<head>
    <title>PHP Upload Settings Check</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; background: #f5f5f5; }
        .container { max-width: 800px; margin: 0 auto; background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
        h1 { color: #333; }
        .setting { margin: 15px 0; padding: 10px; background: #f9f9f9; border-left: 4px solid #007bff; }
        .setting-name { font-weight: bold; color: #555; }
        .setting-value { color: #333; margin-top: 5px; }
        .warning { background: #fff3cd; border-left-color: #ffc107; }
        .error { background: #f8d7da; border-left-color: #dc3545; }
        .success { background: #d4edda; border-left-color: #28a745; }
        .recommendation { margin-top: 20px; padding: 15px; background: #e7f3ff; border-left: 4px solid #007bff; }
    </style>
</head>
<body>
    <div class="container">
        <h1>PHP Upload Configuration</h1>
        
        <div class="setting <?= $postMaxSizeBytes < 100 * 1024 * 1024 ? 'error' : 'success' ?>">
            <div class="setting-name">post_max_size</div>
            <div class="setting-value">
                <?= $postMaxSize ?> (<?= number_format($postMaxSizeBytes / 1024 / 1024, 2) ?> MB)
                <?php if ($postMaxSizeBytes < 100 * 1024 * 1024): ?>
                    <br><strong style="color: #dc3545;">⚠️ Too small! Should be at least 100M for APK uploads.</strong>
                <?php endif; ?>
            </div>
        </div>
        
        <div class="setting <?= $uploadMaxFilesizeBytes < 100 * 1024 * 1024 ? 'error' : 'success' ?>">
            <div class="setting-name">upload_max_filesize</div>
            <div class="setting-value">
                <?= $uploadMaxFilesize ?> (<?= number_format($uploadMaxFilesizeBytes / 1024 / 1024, 2) ?> MB)
                <?php if ($uploadMaxFilesizeBytes < 100 * 1024 * 1024): ?>
                    <br><strong style="color: #dc3545;">⚠️ Too small! Should be at least 100M for APK uploads.</strong>
                <?php endif; ?>
            </div>
        </div>
        
        <div class="setting">
            <div class="setting-name">max_execution_time</div>
            <div class="setting-value"><?= $maxExecutionTime ?> seconds</div>
        </div>
        
        <div class="setting">
            <div class="setting-name">max_input_time</div>
            <div class="setting-value"><?= $maxInputTime ?> seconds</div>
        </div>
        
        <div class="setting">
            <div class="setting-name">memory_limit</div>
            <div class="setting-value"><?= $memoryLimit ?> (<?= number_format($memoryLimitBytes / 1024 / 1024, 2) ?> MB)</div>
        </div>
        
        <div class="recommendation">
            <h3>Recommended Settings for APK Uploads:</h3>
            <pre style="background: white; padding: 10px; border-radius: 4px; overflow-x: auto;">
post_max_size = 200M
upload_max_filesize = 200M
max_execution_time = 300
max_input_time = 300
memory_limit = 256M
            </pre>
            <p><strong>To fix:</strong> Edit your <code>php.ini</code> file and restart your web server (Apache/Nginx).</p>
            <p><strong>php.ini location:</strong> Usually at <code>/etc/php/7.x/apache2/php.ini</code> or <code>/etc/php/8.x/apache2/php.ini</code> on Linux servers.</p>
        </div>
    </div>
</body>
</html>
