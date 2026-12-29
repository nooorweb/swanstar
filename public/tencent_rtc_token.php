<?php
/**
 * =====================================================================
 * TENCENT RTC TOKEN API - SECRET KEY FIX FOR ERROR -100018
 * =====================================================================
 * 
 * ✅ User ID format preserved (leading zeros)
 * ⚠️ ACTION REQUIRED: Update SDK_SECRET_KEY below with your actual key
 * 
 * HOW TO GET YOUR SECRET KEY:
 * 1. Go to: https://console.cloud.tencent.com/trtc
 * 2. Click on your App (SDK App ID: 20031293)
 * 3. Go to "Application Info" or "Quick Start"
 * 4. Find "Secret Key" - it's a 64-character hex string
 * 5. Copy it EXACTLY and replace the value below
 * 
 * =====================================================================
 */

// Database configuration
require_once 'config.php';

// CORS Headers
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Content-Type: application/json; charset=utf-8');

// Handle preflight
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// =====================================================================
// ⚠️ CRITICAL CONFIGURATION - UPDATE SECRET KEY HERE
// =====================================================================

define('SDK_APP_ID', 20031293);

// ⚠️ REPLACE THIS WITH YOUR ACTUAL SECRET KEY FROM TENCENT CONSOLE
// It should be a 64-character hexadecimal string
define('SDK_SECRET_KEY', '79baf4431773236b6759d288243e9330331a279fb7be5cecb3bf3ca9bcbe9d2e');

define('TOKEN_EXPIRE', 86400); // 24 hours
define('AUTH_TOKEN', 'bearer<CHANGE_ME>');

// =====================================================================
// VALIDATION: Check if Secret Key has been updated
// =====================================================================
if (!SDK_SECRET_KEY || strlen(SDK_SECRET_KEY) !== 64 || !ctype_xdigit(SDK_SECRET_KEY)) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Invalid Secret Key',
        'error_code' => 500,
        'message' => 'SDK_SECRET_KEY is missing or has the wrong format.'
    ]);
    exit;
}


// Validate Secret Key format (should be 64 hex characters)
if (strlen(SDK_SECRET_KEY) !== 64 || !ctype_xdigit(SDK_SECRET_KEY)) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Configuration Error',
        'error_code' => 500,
        'message' => 'SDK_SECRET_KEY has invalid format. It should be exactly 64 hexadecimal characters.',
        'current_length' => strlen(SDK_SECRET_KEY),
        'is_hex' => ctype_xdigit(SDK_SECRET_KEY)
    ]);
    exit;
}

// =====================================================================
// OFFICIAL TENCENT USERSIG GENERATION
// =====================================================================

/**
 * Generate Tencent RTC UserSig
 * 
 * @param string $userId User identifier (PRESERVED AS-IS with leading zeros)
 * @param int $sdkAppId SDK Application ID
 * @param string $secretKey SDK Secret Key
 * @param int $expire Token expiration in seconds
 * @return string Base64URL encoded UserSig token
 */
function generateTencentUserSig($userId, $sdkAppId, $secretKey, $expire) {
    $currentTime = time();
    
    // CRITICAL: Keep userId as string to preserve leading zeros
    $sigDoc = [
        'TLS.ver' => '2.0',
        'TLS.identifier' => strval($userId),
        'TLS.sdkappid' => intval($sdkAppId),
        'TLS.expire' => intval($expire),
        'TLS.time' => intval($currentTime)
    ];
    
    // Generate HMAC-SHA256 signature
    $jsonDoc = json_encode($sigDoc);
    $signature = hash_hmac('sha256', $jsonDoc, $secretKey, true);
    $base64Sig = base64_encode($signature);
    
    // Add signature to document
    $sigDoc['TLS.sig'] = $base64Sig;
    
    // Compress with zlib
    $finalJson = json_encode($sigDoc);
    $compressed = gzcompress($finalJson);
    
    // Base64URL encode
    $base64 = base64_encode($compressed);
    $userSig = str_replace(['+', '/', '='], ['-', '_', ''], $base64);
    
    return $userSig;
}

/**
 * Verify token format
 */
function verifyTokenFormat($token) {
    return strlen($token) > 10 && substr($token, 0, 3) === 'eJw';
}

/**
 * Log error to file
 */
function logError($message, $context = []) {
    $logFile = __DIR__ . '/tencent_rtc_errors.log';
    $timestamp = date('Y-m-d H:i:s');
    $contextStr = !empty($context) ? json_encode($context) : '';
    $logMessage = "[$timestamp] $message $contextStr\n";
    error_log($logMessage, 3, $logFile);
}

// =====================================================================
// GET REQUEST - API DOCUMENTATION & SECRET KEY STATUS
// =====================================================================

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    header('Content-Type: text/html; charset=utf-8');
    
    $secretKeyConfigured = SDK_SECRET_KEY !== 'YOUR_SECRET_KEY_HERE_64_CHARACTERS_FROM_TENCENT_CONSOLE';
    $secretKeyLength = strlen(SDK_SECRET_KEY);
    $secretKeyIsHex = ctype_xdigit(SDK_SECRET_KEY);
    $secretKeyValid = $secretKeyConfigured && $secretKeyLength === 64 && $secretKeyIsHex;
    
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Tencent RTC Token API - Secret Key Configuration</title>
        <style>
            * { margin: 0; padding: 0; box-sizing: border-box; }
            body {
                font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
                background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
                padding: 20px;
                min-height: 100vh;
            }
            .container {
                max-width: 1200px;
                margin: 0 auto;
                background: white;
                border-radius: 12px;
                box-shadow: 0 20px 60px rgba(0,0,0,0.3);
                overflow: hidden;
            }
            .header {
                background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
                color: white;
                padding: 40px;
                text-align: center;
            }
            .header h1 {
                font-size: 32px;
                margin-bottom: 10px;
            }
            .badge {
                display: inline-block;
                padding: 6px 12px;
                border-radius: 20px;
                font-size: 14px;
                font-weight: bold;
                margin-top: 10px;
            }
            .badge-success {
                background: #4caf50;
                color: white;
            }
            .badge-error {
                background: #f44336;
                color: white;
            }
            .content {
                padding: 40px;
            }
            h2 {
                color: #667eea;
                margin: 30px 0 15px 0;
                padding-bottom: 10px;
                border-bottom: 2px solid #f0f0f0;
            }
            .info-box {
                background: #f8f9fa;
                border-left: 4px solid #667eea;
                padding: 20px;
                margin: 15px 0;
                border-radius: 4px;
            }
            .success-box {
                background: #e8f5e9;
                border-left: 4px solid #4caf50;
                padding: 20px;
                margin: 15px 0;
                border-radius: 4px;
            }
            .warning-box {
                background: #fff3e0;
                border-left: 4px solid #ff9800;
                padding: 20px;
                margin: 15px 0;
                border-radius: 4px;
            }
            .error-box {
                background: #ffebee;
                border-left: 4px solid #f44336;
                padding: 20px;
                margin: 15px 0;
                border-radius: 4px;
            }
            pre {
                background: #2d2d2d;
                color: #f8f8f2;
                padding: 20px;
                border-radius: 6px;
                overflow-x: auto;
                font-size: 14px;
                line-height: 1.6;
            }
            code {
                background: #f5f5f5;
                padding: 3px 8px;
                border-radius: 4px;
                font-family: 'Courier New', monospace;
                color: #e91e63;
                font-size: 14px;
            }
            table {
                width: 100%;
                border-collapse: collapse;
                margin: 20px 0;
            }
            th {
                background: #667eea;
                color: white;
                padding: 15px;
                text-align: left;
                font-weight: 600;
            }
            td {
                padding: 15px;
                border-bottom: 1px solid #e0e0e0;
            }
            tr:hover {
                background: #f5f5f5;
            }
            .status-indicator {
                display: inline-block;
                width: 12px;
                height: 12px;
                border-radius: 50%;
                margin-right: 8px;
            }
            .status-ok {
                background: #4caf50;
            }
            .status-error {
                background: #f44336;
            }
            ol {
                margin: 15px 0;
                padding-left: 25px;
            }
            ol li {
                margin: 10px 0;
                line-height: 1.6;
            }
        </style>
    </head>
    <body>
        <div class="container">
            <div class="header">
                <h1>🎙️ Tencent RTC Token API</h1>
                <?php if ($secretKeyValid): ?>
                    <div class="badge badge-success">✅ SECRET KEY CONFIGURED</div>
                <?php else: ?>
                    <div class="badge badge-error">⚠️ SECRET KEY NOT CONFIGURED</div>
                <?php endif; ?>
            </div>
            
            <div class="content">
                <h2>🔐 Secret Key Configuration Status</h2>
                <table>
                    <tr>
                        <th>Check</th>
                        <th>Status</th>
                        <th>Details</th>
                    </tr>
                    <tr>
                        <td><strong>Secret Key Set</strong></td>
                        <td>
                            <span class="status-indicator <?php echo $secretKeyConfigured ? 'status-ok' : 'status-error'; ?>"></span>
                            <?php echo $secretKeyConfigured ? 'Yes' : 'No'; ?>
                        </td>
                        <td><?php echo $secretKeyConfigured ? 'Secret key has been updated' : 'Still using placeholder value'; ?></td>
                    </tr>
                    <tr>
                        <td><strong>Key Length</strong></td>
                        <td>
                            <span class="status-indicator <?php echo $secretKeyLength === 64 ? 'status-ok' : 'status-error'; ?>"></span>
                            <?php echo $secretKeyLength; ?> characters
                        </td>
                        <td>Should be exactly 64 characters</td>
                    </tr>
                    <tr>
                        <td><strong>Key Format</strong></td>
                        <td>
                            <span class="status-indicator <?php echo $secretKeyIsHex ? 'status-ok' : 'status-error'; ?>"></span>
                            <?php echo $secretKeyIsHex ? 'Valid Hex' : 'Invalid'; ?>
                        </td>
                        <td>Should be hexadecimal (0-9, a-f)</td>
                    </tr>
                    <tr>
                        <td><strong>Overall Status</strong></td>
                        <td>
                            <span class="status-indicator <?php echo $secretKeyValid ? 'status-ok' : 'status-error'; ?>"></span>
                            <strong><?php echo $secretKeyValid ? 'READY' : 'NOT READY'; ?></strong>
                        </td>
                        <td><?php echo $secretKeyValid ? 'API is ready to generate tokens' : 'Configuration required'; ?></td>
                    </tr>
                </table>

                <?php if (!$secretKeyValid): ?>
                <div class="error-box">
                    <h3>⚠️ Action Required: Update Secret Key</h3>
                    <p><strong>The API cannot generate valid tokens until the Secret Key is configured.</strong></p>
                    <p>Follow these steps to fix the -100018 error:</p>
                    
                    <ol>
                        <li>
                            <strong>Go to Tencent Cloud Console:</strong><br>
                            <a href="https://console.cloud.tencent.com/trtc" target="_blank" style="color: #667eea;">https://console.cloud.tencent.com/trtc</a>
                        </li>
                        <li>
                            <strong>Select Your Application:</strong><br>
                            Click on the app with <code>SDK App ID: <?php echo SDK_APP_ID; ?></code>
                        </li>
                        <li>
                            <strong>Find the Secret Key:</strong><br>
                            Go to "Application Info" or "Quick Start" section<br>
                            Look for "Secret Key" or "密钥" (if Chinese interface)
                        </li>
                        <li>
                            <strong>Copy the Secret Key:</strong><br>
                            It should be a 64-character hexadecimal string<br>
                            Example format: <code>a1b2c3d4e5f6...</code> (64 chars total)
                        </li>
                        <li>
                            <strong>Update the PHP File:</strong><br>
                            Open <code>tencent_rtc_token.php</code><br>
                            Find line: <code>define('SDK_SECRET_KEY', 'YOUR_SECRET_KEY_HERE...');</code><br>
                            Replace the placeholder with your actual Secret Key
                        </li>
                        <li>
                            <strong>Save and Test:</strong><br>
                            Save the file and refresh this page<br>
                            All status checks should show green checkmarks
                        </li>
                    </ol>
                </div>

                <div class="warning-box">
                    <h3>🔍 How to Verify Secret Key in Tencent Console</h3>
                    <p><strong>Current backend key (first 20 chars):</strong></p>
                    <pre><?php echo substr(SDK_SECRET_KEY, 0, 20); ?>...</pre>
                    
                    <p style="margin-top: 15px;"><strong>Compare with Console:</strong></p>
                    <ol>
                        <li>Login to Tencent Cloud Console</li>
                        <li>Navigate to TRTC → Applications</li>
                        <li>Click on App ID <?php echo SDK_APP_ID; ?></li>
                        <li>Copy the Secret Key shown there</li>
                        <li>Paste it to replace the value in the PHP file</li>
                    </ol>
                </div>
                <?php else: ?>
                <div class="success-box">
                    <h3>✅ Secret Key Configured Successfully!</h3>
                    <p>Your API is ready to generate tokens. The Secret Key:</p>
                    <ul style="margin: 10px 0; padding-left: 25px;">
                        <li>✓ Has been set (not using placeholder)</li>
                        <li>✓ Is exactly 64 characters long</li>
                        <li>✓ Uses valid hexadecimal format</li>
                    </ul>
                    <p style="margin-top: 15px;"><strong>Secret Key Preview (first 20 chars):</strong></p>
                    <pre><?php echo substr(SDK_SECRET_KEY, 0, 20); ?>...</pre>
                    <p style="margin-top: 10px; color: #666;">If you're still getting error -100018, verify this matches your Tencent Console exactly.</p>
                </div>

                <h2>🧪 Test Token Generation</h2>
                <div class="info-box">
                    <p>Test the API with your actual user credentials:</p>
                    <form id="testForm" style="margin-top: 20px;">
                        <table>
                            <tr>
                                <td width="30%"><strong>Room ID:</strong></td>
                                <td><input type="text" id="roomId" value="73" required style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;"></td>
                            </tr>
                            <tr>
                                <td><strong>User ID (with zeros):</strong></td>
                                <td><input type="text" id="userId" value="00100623" required placeholder="e.g., 00100623" style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;"></td>
                            </tr>
                        </table>
                        <button type="submit" style="background: #667eea; color: white; padding: 12px 30px; border: none; border-radius: 6px; font-size: 16px; cursor: pointer; margin-top: 15px;">🚀 Generate Token</button>
                    </form>
                    <div id="testResult" style="margin-top: 20px; display: none;"></div>
                </div>
                <?php endif; ?>

                <h2>📋 Current Configuration</h2>
                <table>
                    <tr>
                        <th>Parameter</th>
                        <th>Value</th>
                    </tr>
                    <tr>
                        <td><strong>SDK App ID</strong></td>
                        <td><code><?php echo SDK_APP_ID; ?></code></td>
                    </tr>
                    <tr>
                        <td><strong>Token Expiry</strong></td>
                        <td><code><?php echo TOKEN_EXPIRE; ?> seconds (<?php echo TOKEN_EXPIRE/3600; ?> hours)</code></td>
                    </tr>
                    <tr>
                        <td><strong>User ID Format</strong></td>
                        <td><code>Preserved with leading zeros ✅</code></td>
                    </tr>
                    <tr>
                        <td><strong>Secret Key Status</strong></td>
                        <td>
                            <?php if ($secretKeyValid): ?>
                                <code style="color: #4caf50;">✅ Configured</code>
                            <?php else: ?>
                                <code style="color: #f44336;">⚠️ Not Configured</code>
                            <?php endif; ?>
                        </td>
                    </tr>
                </table>

                <h2>📤 API Usage</h2>
                <div class="info-box">
                    <strong>Endpoint:</strong>
                    <pre>POST <?php echo 'https://' . $_SERVER['HTTP_HOST'] . $_SERVER['SCRIPT_NAME']; ?></pre>
                    
                    <strong>Headers:</strong>
                    <pre>Content-Type: application/json
Authorization: bearer<CHANGE_ME></pre>
                    
                    <strong>Body:</strong>
                    <pre>{
  "sdk_app_id": <?php echo SDK_APP_ID; ?>,
  "room_id": "73",
  "user_id": "00100623"
}</pre>
                </div>

                <h2>💻 cURL Example</h2>
                <pre>curl -X POST <?php echo 'https://' . $_SERVER['HTTP_HOST'] . $_SERVER['SCRIPT_NAME']; ?> \
  -H "Content-Type: application/json" \
  -H "Authorization: bearer<CHANGE_ME>" \
  -d '{
    "sdk_app_id": <?php echo SDK_APP_ID; ?>,
    "room_id": "73",
    "user_id": "00100623"
  }'</pre>
            </div>
        </div>

        <script>
            document.getElementById('testForm')?.addEventListener('submit', async (e) => {
                e.preventDefault();
                
                const roomId = document.getElementById('roomId').value;
                const userId = document.getElementById('userId').value;
                const resultDiv = document.getElementById('testResult');
                
                resultDiv.style.display = 'block';
                resultDiv.style.background = '#f0f4ff';
                resultDiv.style.border = '2px solid #667eea';
                resultDiv.style.padding = '20px';
                resultDiv.style.borderRadius = '6px';
                resultDiv.innerHTML = '<p style="text-align: center;">⏳ Generating token...</p>';
                
                try {
                    const response = await fetch(window.location.href, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Authorization': 'bearer<CHANGE_ME>'
                        },
                        body: JSON.stringify({
                            sdk_app_id: <?php echo SDK_APP_ID; ?>,
                            room_id: roomId,
                            user_id: userId
                        })
                    });
                    
                    const data = await response.json();
                    
                    if (response.ok && data.success) {
                        const isValidFormat = data.token.startsWith('eJw');
                        const formatMatch = data.user_id === userId;
                        
                        resultDiv.style.background = '#e8f5e9';
                        resultDiv.style.border = '2px solid #4caf50';
                        resultDiv.innerHTML = `
                            <h3 style="color: #4caf50; margin-bottom: 15px;">✅ Token Generated Successfully!</h3>
                            <pre style="background: #2d2d2d; color: #f8f8f2; padding: 15px; border-radius: 6px; overflow-x: auto;">${JSON.stringify(data, null, 2)}</pre>
                            <div style="margin-top: 15px;">
                                <p><strong>Token Length:</strong> ${data.token.length} characters</p>
                                <p><strong>Format Check:</strong> ${isValidFormat ? '✅ Valid (starts with eJw)' : '⚠️ Invalid format'}</p>
                                <p><strong>User ID Match:</strong> ${formatMatch ? '✅ Preserved correctly' : '⚠️ Mismatch!'}</p>
                            </div>
                        `;
                    } else {
                        resultDiv.style.background = '#ffebee';
                        resultDiv.style.border = '2px solid #f44336';
                        resultDiv.innerHTML = `
                            <h3 style="color: #f44336; margin-bottom: 15px;">❌ Error</h3>
                            <pre style="background: #2d2d2d; color: #f8f8f2; padding: 15px; border-radius: 6px;">${JSON.stringify(data, null, 2)}</pre>
                        `;
                    }
                } catch (error) {
                    resultDiv.style.background = '#ffebee';
                    resultDiv.style.border = '2px solid #f44336';
                    resultDiv.innerHTML = `
                        <h3 style="color: #f44336; margin-bottom: 15px;">❌ Network Error</h3>
                        <p>${error.message}</p>
                    `;
                }
            });
        </script>
    </body>
    </html>
    <?php
    exit;
}

// =====================================================================
// POST REQUEST - TOKEN GENERATION
// =====================================================================

// Verify authentication
$authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
if (strtolower($authHeader) !== strtolower(AUTH_TOKEN)) {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'error' => 'Unauthorized',
        'error_code' => 401,
        'message' => 'Invalid or missing authentication token'
    ]);
    exit;
}

// Validate request method
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'error' => 'Method not allowed',
        'error_code' => 405
    ]);
    exit;
}

// Parse request body
$rawInput = file_get_contents('php://input');
$input = json_decode($rawInput, true);

// Validate JSON
if (json_last_error() !== JSON_ERROR_NONE) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => 'Invalid JSON',
        'error_code' => 400,
        'message' => json_last_error_msg()
    ]);
    exit;
}

// Validate required fields
$requiredFields = ['sdk_app_id', 'room_id', 'user_id'];
$missingFields = [];

foreach ($requiredFields as $field) {
    if (!isset($input[$field]) || trim($input[$field]) === '') {
        $missingFields[] = $field;
    }
}

if (!empty($missingFields)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => 'Missing required fields',
        'error_code' => 400,
        'missing_fields' => $missingFields
    ]);
    exit;
}

// Extract and validate parameters
$sdkAppId = intval($input['sdk_app_id']);
$roomId = trim($input['room_id']);
$userId = trim($input['user_id']); // Preserve leading zeros

// Validate SDK App ID
if ($sdkAppId !== SDK_APP_ID) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => 'Invalid SDK App ID',
        'error_code' => 400,
        'message' => 'Expected: ' . SDK_APP_ID
    ]);
    exit;
}

// Validate user exists in database
if (isset($conn) && $conn instanceof mysqli) {
    try {
        $userIdNumeric = ltrim($userId, '0');
        if (empty($userIdNumeric)) {
            $userIdNumeric = '0';
        }
        
        $stmt = $conn->prepare("SELECT id FROM users WHERE id = ?");
        if ($stmt) {
            $stmt->bind_param("s", $userIdNumeric);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows === 0) {
                http_response_code(404);
                echo json_encode([
                    'success' => false,
                    'error' => 'User not found',
                    'error_code' => 404,
                    'user_id' => $userId
                ]);
                exit;
            }
            $stmt->close();
        }
    } catch (Exception $e) {
        logError('Database error during user validation', [
            'user_id' => $userId,
            'error' => $e->getMessage()
        ]);
    }
}

// =====================================================================
// GENERATE TOKEN
// =====================================================================

try {
    $token = generateTencentUserSig(
        $userId,
        SDK_APP_ID,
        SDK_SECRET_KEY,
        TOKEN_EXPIRE
    );
    
    if (!verifyTokenFormat($token)) {
        logError('Generated token has invalid format', [
            'user_id' => $userId,
            'token_prefix' => substr($token, 0, 10),
            'token_length' => strlen($token)
        ]);
        
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'error' => 'Token generation failed',
            'error_code' => 500,
            'message' => 'Invalid token format - does not start with eJw'
        ]);
        exit;
    }
    
    http_response_code(200);
    echo json_encode([
        'success' => true,
        'token' => $token,
        'expires_in' => TOKEN_EXPIRE,
        'user_id' => $userId,
        'room_id' => $roomId,
        'sdk_app_id' => SDK_APP_ID,
        'generated_at' => time()
    ]);
    
    error_log("Token generated successfully - user_id: $userId, token_length: " . strlen($token));
    
} catch (Exception $e) {
    logError('Token generation exception', [
        'user_id' => $userId,
        'error' => $e->getMessage(),
        'trace' => $e->getTraceAsString()
    ]);
    
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Token generation failed',
        'error_code' => 500,
        'message' => $e->getMessage()
    ]);
}


























