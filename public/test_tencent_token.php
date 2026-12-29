<?php
/**
 * ===================================================================
 * Tencent RTC Token Tester & Validator
 * ===================================================================
 * 
 * This file tests if generated tokens are working correctly
 * 
 * USAGE:
 * 1. GET Request: Shows test interface
 *    URL: https://swanstarvoice.online/test_tencent_token.php
 * 
 * 2. POST Request: Validates a token
 *    URL: https://swanstarvoice.online/test_tencent_token.php
 *    Body: { "token": "your_token_here", "user_id": "00100152" }
 * 
 * ===================================================================
 */

header('Content-Type: text/html; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// SDK Configuration
$SDK_APP_ID = 20031293;
$SDK_SECRET_KEY = '79baf4431773236b6759d288243e9330331a279fb7be5cecb3bf3ca9bcbe9d2e';

/**
 * Validate Tencent RTC Token
 */
function validateToken($token, $userId, $secretKey) {
    try {
        // Make token URL safe to normal base64
        $token = str_replace(['-', '_'], ['+', '/'], $token);
        
        // Decode the token
        $decoded = base64_decode($token);
        if (!$decoded) {
            return [
                'valid' => false,
                'error' => 'Invalid base64 encoding'
            ];
        }
        
        $tokenData = json_decode($decoded, true);
        if (!$tokenData) {
            return [
                'valid' => false,
                'error' => 'Invalid JSON structure'
            ];
        }
        
        // Check required fields
        if (!isset($tokenData['TLS.identifier']) || 
            !isset($tokenData['TLS.sig']) || 
            !isset($tokenData['TLS.time']) || 
            !isset($tokenData['TLS.expire'])) {
            return [
                'valid' => false,
                'error' => 'Missing required token fields'
            ];
        }
        
        // Check if user matches
        if ($tokenData['TLS.identifier'] !== $userId) {
            return [
                'valid' => false,
                'error' => 'User ID mismatch',
                'token_user' => $tokenData['TLS.identifier'],
                'provided_user' => $userId
            ];
        }
        
        // Check if token is expired
        $createdAt = $tokenData['TLS.time'];
        $expiresIn = $tokenData['TLS.expire'];
        $expiresAt = $createdAt + $expiresIn;
        $currentTime = time();
        
        if ($currentTime > $expiresAt) {
            return [
                'valid' => false,
                'error' => 'Token has expired',
                'created_at' => date('Y-m-d H:i:s', $createdAt),
                'expires_at' => date('Y-m-d H:i:s', $expiresAt),
                'current_time' => date('Y-m-d H:i:s', $currentTime)
            ];
        }
        
        // Calculate time remaining
        $timeRemaining = $expiresAt - $currentTime;
        $hoursRemaining = floor($timeRemaining / 3600);
        $minutesRemaining = floor(($timeRemaining % 3600) / 60);
        
        return [
            'valid' => true,
            'user_id' => $tokenData['TLS.identifier'],
            'sdk_app_id' => $tokenData['TLS.sdkappid'] ?? 'N/A',
            'created_at' => date('Y-m-d H:i:s', $createdAt),
            'expires_at' => date('Y-m-d H:i:s', $expiresAt),
            'time_remaining' => "$hoursRemaining hours, $minutesRemaining minutes",
            'token_length' => strlen($token),
            'version' => $tokenData['TLS.ver'] ?? 'N/A'
        ];
        
    } catch (Exception $e) {
        return [
            'valid' => false,
            'error' => 'Exception: ' . $e->getMessage()
        ];
    }
}

// Handle POST request (JSON API)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!isset($input['token']) || !isset($input['user_id'])) {
        http_response_code(400);
        echo json_encode([
            'error' => 'Missing required parameters: token, user_id'
        ]);
        exit;
    }
    
    $result = validateToken($input['token'], $input['user_id'], $SDK_SECRET_KEY);
    
    if ($result['valid']) {
        http_response_code(200);
    } else {
        http_response_code(400);
    }
    
    echo json_encode($result);
    exit;
}

// Handle GET request (HTML Interface)
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tencent RTC Token Tester</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 20px;
        }
        
        .container {
            max-width: 1000px;
            margin: 0 auto;
            background: white;
            border-radius: 15px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            overflow: hidden;
        }
        
        .header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 30px;
            text-align: center;
        }
        
        .header h1 {
            font-size: 2em;
            margin-bottom: 10px;
        }
        
        .header p {
            opacity: 0.9;
            font-size: 1.1em;
        }
        
        .content {
            padding: 40px;
        }
        
        .test-section {
            margin-bottom: 40px;
        }
        
        .test-section h2 {
            color: #667eea;
            margin-bottom: 20px;
            font-size: 1.5em;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .step {
            background: #f8f9fa;
            border-left: 4px solid #667eea;
            padding: 20px;
            margin-bottom: 20px;
            border-radius: 8px;
        }
        
        .step h3 {
            color: #764ba2;
            margin-bottom: 15px;
            font-size: 1.2em;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #333;
        }
        
        .form-group input,
        .form-group textarea {
            width: 100%;
            padding: 12px;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            font-size: 14px;
            font-family: 'Courier New', monospace;
            transition: border-color 0.3s;
        }
        
        .form-group input:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: #667eea;
        }
        
        .form-group textarea {
            min-height: 120px;
            resize: vertical;
        }
        
        .btn {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 14px 30px;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: transform 0.2s, box-shadow 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 10px;
        }
        
        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(102, 126, 234, 0.4);
        }
        
        .btn:active {
            transform: translateY(0);
        }
        
        .btn-success {
            background: linear-gradient(135deg, #4caf50 0%, #45a049 100%);
        }
        
        .btn-success:hover {
            box-shadow: 0 10px 20px rgba(76, 175, 80, 0.4);
        }
        
        .result {
            margin-top: 30px;
            padding: 25px;
            border-radius: 12px;
            display: none;
            animation: slideIn 0.5s ease;
        }
        
        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateY(-20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .result.success {
            background: #e8f5e9;
            border: 2px solid #4caf50;
        }
        
        .result.error {
            background: #ffebee;
            border: 2px solid #f44336;
        }
        
        .result.loading {
            background: #e3f2fd;
            border: 2px solid #2196f3;
            display: block;
        }
        
        .result h3 {
            margin-bottom: 15px;
            font-size: 1.3em;
        }
        
        .result.success h3 {
            color: #4caf50;
        }
        
        .result.error h3 {
            color: #f44336;
        }
        
        .result.loading h3 {
            color: #2196f3;
        }
        
        .result-details {
            background: white;
            padding: 20px;
            border-radius: 8px;
            margin-top: 15px;
        }
        
        .result-row {
            display: flex;
            padding: 10px 0;
            border-bottom: 1px solid #e0e0e0;
        }
        
        .result-row:last-child {
            border-bottom: none;
        }
        
        .result-label {
            font-weight: 600;
            color: #666;
            width: 180px;
            flex-shrink: 0;
        }
        
        .result-value {
            color: #333;
            word-break: break-all;
        }
        
        .info-box {
            background: #fff3cd;
            border: 2px solid #ffc107;
            border-radius: 8px;
            padding: 20px;
            margin: 20px 0;
        }
        
        .info-box h4 {
            color: #ff6f00;
            margin-bottom: 10px;
        }
        
        .code {
            background: #2d2d2d;
            color: #f8f8f2;
            padding: 15px;
            border-radius: 8px;
            overflow-x: auto;
            font-family: 'Courier New', monospace;
            font-size: 13px;
            margin: 10px 0;
        }
        
        .spinner {
            border: 3px solid #f3f3f3;
            border-top: 3px solid #667eea;
            border-radius: 50%;
            width: 30px;
            height: 30px;
            animation: spin 1s linear infinite;
            display: inline-block;
            margin-right: 10px;
        }
        
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        
        .badge {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 600;
            margin-left: 10px;
        }
        
        .badge-success {
            background: #4caf50;
            color: white;
        }
        
        .badge-error {
            background: #f44336;
            color: white;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>🧪 Tencent RTC Token Tester</h1>
            <p>Test and validate your Tencent RTC tokens</p>
        </div>
        
        <div class="content">
            <!-- Step 1: Generate Token -->
            <div class="test-section">
                <h2>
                    <span>📝</span>
                    Step 1: Generate a Token
                </h2>
                <div class="step">
                    <h3>Generate New Token</h3>
                    <p style="margin-bottom: 20px;">First, let's generate a fresh token from the API:</p>
                    
                    <div class="form-group">
                        <label>Room ID:</label>
                        <input type="text" id="genRoomId" value="12345" placeholder="Enter room ID">
                    </div>
                    
                    <div class="form-group">
                        <label>User ID:</label>
                        <input type="text" id="genUserId" value="100152" placeholder="Enter user ID">
                    </div>
                    
                    <button class="btn" onclick="generateToken()">
                        🚀 Generate Token
                    </button>
                    
                    <div id="generateResult" class="result"></div>
                </div>
            </div>
            
            <!-- Step 2: Test Token -->
            <div class="test-section">
                <h2>
                    <span>✅</span>
                    Step 2: Test & Validate Token
                </h2>
                <div class="step">
                    <h3>Validate Token</h3>
                    <p style="margin-bottom: 20px;">Paste your token here to validate it:</p>
                    
                    <div class="form-group">
                        <label>Token:</label>
                        <textarea id="testToken" placeholder="Paste your token here..."></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label>User ID:</label>
                        <input type="text" id="testUserId" value="100152" placeholder="Enter user ID">
                    </div>
                    
                    <button class="btn btn-success" onclick="validateTokenNow()">
                        ✓ Validate Token
                    </button>
                    
                    <div id="validateResult" class="result"></div>
                </div>
            </div>
            
            <!-- Info Box -->
            <div class="info-box">
                <h4>💡 How It Works:</h4>
                <ol style="margin-left: 20px; line-height: 1.8;">
                    <li><strong>Generate Token:</strong> Calls the token generation API</li>
                    <li><strong>Validate Token:</strong> Decodes and checks token structure, expiration, and user ID</li>
                    <li><strong>Results:</strong> Shows if token is valid and displays all token details</li>
                </ol>
            </div>
        </div>
    </div>
    
    <script>
        // Generate Token
        async function generateToken() {
            const roomId = document.getElementById('genRoomId').value;
            const userId = document.getElementById('genUserId').value;
            const resultDiv = document.getElementById('generateResult');
            
            if (!roomId || !userId) {
                showResult(resultDiv, 'error', 'Please fill in all fields');
                return;
            }
            
            // Show loading
            resultDiv.className = 'result loading';
            resultDiv.style.display = 'block';
            resultDiv.innerHTML = `
                <h3><span class="spinner"></span>Generating token...</h3>
            `;
            
            try {
                const response = await fetch('https://swanstarvoice.online/tencent_rtc_token.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Authorization': 'bearer<CHANGE_ME>'
                    },
                    body: JSON.stringify({
                        sdk_app_id: 20031293,
                        room_id: roomId,
                        user_id: userId
                    })
                });
                
                const data = await response.json();
                
                if (response.ok) {
                    resultDiv.className = 'result success';
                    resultDiv.innerHTML = `
                        <h3>✅ Token Generated Successfully!</h3>
                        <div class="result-details">
                            <div class="result-row">
                                <div class="result-label">Token:</div>
                                <div class="result-value" style="word-break: break-all; font-family: monospace; font-size: 12px;">${data.token}</div>
                            </div>
                            <div class="result-row">
                                <div class="result-label">User ID:</div>
                                <div class="result-value">${data.user_id}</div>
                            </div>
                            <div class="result-row">
                                <div class="result-label">Room ID:</div>
                                <div class="result-value">${data.room_id}</div>
                            </div>
                            <div class="result-row">
                                <div class="result-label">Expires In:</div>
                                <div class="result-value">${data.expires_in} seconds (${Math.floor(data.expires_in / 3600)} hours)</div>
                            </div>
                            <div class="result-row">
                                <div class="result-label">Token Length:</div>
                                <div class="result-value">${data.token.length} characters</div>
                            </div>
                        </div>
                        <button class="btn" style="margin-top: 15px;" onclick="copyAndTest('${data.token}', '${userId}')">
                            📋 Copy & Test This Token
                        </button>
                    `;
                } else {
                    resultDiv.className = 'result error';
                    resultDiv.innerHTML = `
                        <h3>❌ Error Generating Token</h3>
                        <div class="result-details">
                            <div class="result-row">
                                <div class="result-label">Error:</div>
                                <div class="result-value">${data.error || 'Unknown error'}</div>
                            </div>
                            <div class="result-row">
                                <div class="result-label">Error Code:</div>
                                <div class="result-value">${data.error_code || 'N/A'}</div>
                            </div>
                        </div>
                    `;
                }
            } catch (error) {
                resultDiv.className = 'result error';
                resultDiv.innerHTML = `
                    <h3>❌ Network Error</h3>
                    <div class="result-details">
                        <div class="result-row">
                            <div class="result-label">Error:</div>
                            <div class="result-value">${error.message}</div>
                        </div>
                    </div>
                `;
            }
        }
        
        // Validate Token
        async function validateTokenNow() {
            const token = document.getElementById('testToken').value.trim();
            const userId = document.getElementById('testUserId').value.trim();
            const resultDiv = document.getElementById('validateResult');
            
            if (!token || !userId) {
                showResult(resultDiv, 'error', 'Please fill in all fields');
                return;
            }
            
            // Show loading
            resultDiv.className = 'result loading';
            resultDiv.style.display = 'block';
            resultDiv.innerHTML = `
                <h3><span class="spinner"></span>Validating token...</h3>
            `;
            
            try {
                const response = await fetch(window.location.href, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify({
                        token: token,
                        user_id: userId
                    })
                });
                
                const data = await response.json();
                
                if (data.valid) {
                    resultDiv.className = 'result success';
                    resultDiv.innerHTML = `
                        <h3>✅ Token is Valid! <span class="badge badge-success">VALID</span></h3>
                        <div class="result-details">
                            <div class="result-row">
                                <div class="result-label">User ID:</div>
                                <div class="result-value">${data.user_id}</div>
                            </div>
                            <div class="result-row">
                                <div class="result-label">SDK App ID:</div>
                                <div class="result-value">${data.sdk_app_id}</div>
                            </div>
                            <div class="result-row">
                                <div class="result-label">Created At:</div>
                                <div class="result-value">${data.created_at}</div>
                            </div>
                            <div class="result-row">
                                <div class="result-label">Expires At:</div>
                                <div class="result-value">${data.expires_at}</div>
                            </div>
                            <div class="result-row">
                                <div class="result-label">Time Remaining:</div>
                                <div class="result-value">${data.time_remaining}</div>
                            </div>
                            <div class="result-row">
                                <div class="result-label">Token Length:</div>
                                <div class="result-value">${data.token_length} characters</div>
                            </div>
                            <div class="result-row">
                                <div class="result-label">Version:</div>
                                <div class="result-value">${data.version}</div>
                            </div>
                        </div>
                    `;
                } else {
                    resultDiv.className = 'result error';
                    resultDiv.innerHTML = `
                        <h3>❌ Token is Invalid <span class="badge badge-error">INVALID</span></h3>
                        <div class="result-details">
                            <div class="result-row">
                                <div class="result-label">Error:</div>
                                <div class="result-value">${data.error}</div>
                            </div>
                            ${data.token_user ? `
                            <div class="result-row">
                                <div class="result-label">Token User ID:</div>
                                <div class="result-value">${data.token_user}</div>
                            </div>
                            <div class="result-row">
                                <div class="result-label">Provided User ID:</div>
                                <div class="result-value">${data.provided_user}</div>
                            </div>
                            ` : ''}
                            ${data.created_at ? `
                            <div class="result-row">
                                <div class="result-label">Created At:</div>
                                <div class="result-value">${data.created_at}</div>
                            </div>
                            <div class="result-row">
                                <div class="result-label">Expired At:</div>
                                <div class="result-value">${data.expires_at}</div>
                            </div>
                            ` : ''}
                        </div>
                    `;
                }
            } catch (error) {
                resultDiv.className = 'result error';
                resultDiv.innerHTML = `
                    <h3>❌ Network Error</h3>
                    <div class="result-details">
                        <div class="result-row">
                            <div class="result-label">Error:</div>
                            <div class="result-value">${error.message}</div>
                        </div>
                    </div>
                `;
            }
        }
        
        // Helper function to copy token and move to test section
        function copyAndTest(token, userId) {
            document.getElementById('testToken').value = token;
            document.getElementById('testUserId').value = userId;
            
            // Scroll to test section
            document.getElementById('testToken').scrollIntoView({ 
                behavior: 'smooth', 
                block: 'center' 
            });
            
            // Highlight the textarea
            document.getElementById('testToken').focus();
            document.getElementById('testToken').select();
        }
        
        function showResult(div, type, message) {
            div.className = `result ${type}`;
            div.style.display = 'block';
            div.innerHTML = `
                <h3>${type === 'error' ? '❌' : '✅'} ${message}</h3>
            `;
        }
    </script>
</body>
</html>