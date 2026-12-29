<?php
include 'config.php';
require_once __DIR__ . '/user_id_helper.php';
require_once __DIR__ . '/family_helper.php';
require_once 'review-config.php';
require_once __DIR__ . '/ip_ban_helper.php';
require_once __DIR__ . '/device_accounts_helper.php';
require_once __DIR__ . '/session_auth_helper.php';
require_once __DIR__ . '/ban_enforcement_helper.php';
require_once __DIR__ . '/user_verification_helper.php';
require_once __DIR__ . '/user_role_helper.php';
require_once __DIR__ . '/user_level_helpers.php';
require_once __DIR__ . '/unique_id_history_helpers.php';
require_once __DIR__ . '/agency_user_info_helper.php';
require_once __DIR__ . '/flutter_staff_helper.php';
require_once __DIR__ . '/user_profile_image_moderation_helper.php';
header('Content-Type: application/json');

$logFile = __DIR__ . '/login.log';

function api_log($title, $data = null) {
    if (getenv('API_DEBUG_LOG') !== '1') {
        return;
    }
    global $logFile;
    $entry  = "\n=============================\n";
    $entry .= date('Y-m-d H:i:s') . " | $title\n";
    if ($data !== null) {
        $entry .= print_r($data, true);
    }
    file_put_contents($logFile, $entry, FILE_APPEND);
}

api_log("REQUEST URI", $_SERVER['REQUEST_URI']);
api_log("REQUEST METHOD", $_SERVER['REQUEST_METHOD']);
if (function_exists('apache_request_headers')) {
    api_log("HEADERS", apache_request_headers());
}
api_log("POST DATA", $_POST);

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("Expires: 0");

// Allow JSON body (e.g. {"user_id": "123", "password": "xxx"}) in addition to POST form
$json_input = [];
if (($raw = file_get_contents('php://input')) !== false && trim($raw) !== '') {
    $decoded = json_decode($raw, true);
    if (is_array($decoded)) {
        $json_input = $decoded;
        foreach ($decoded as $k => $v) {
            if (!isset($_POST[$k])) {
                $_POST[$k] = $v;
            }
        }
    }
}
// POST body wins over JSON; query params accepted for Postman/testing (Params tab)
$req = array_merge($_GET, $json_input, $_POST);

// Inputs (identifier can be email, username, or user_id – accept identifier, user_id, or email for login)
$identifier = trim($req['identifier'] ?? $req['user_id'] ?? $req['email'] ?? '');
$password   = function_exists('login_typed_password')
    ? login_typed_password($req, is_string($raw) ? $raw : '')
    : (string) ($req['password'] ?? '');
$google_id  = $req['google_id'] ?? '';
$name       = $req['name'] ?? '';
$email      = $req['email'] ?? '';
$fcm_token  = trim($req['fcm_token'] ?? '');
$mac_address = trim($req['mac_address'] ?? '');
$device_id = function_exists('ipban_client_device_id') ? ipban_client_device_id($req) : '';
$device_platform = function_exists('ipban_client_device_platform') ? ipban_client_device_platform($req) : '';

if ($password === '' && $google_id === '' && $identifier !== ''
    && strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) === 'GET'
) {
    $lookupId = 0;
    if (function_exists('unique_id_resolve_user_id')) {
        $lookupId = (int) unique_id_resolve_user_id($conn, $identifier);
    }
    if ($lookupId <= 0 && ctype_digit($identifier)) {
        $lookupId = (int) $identifier;
    }
    if ($lookupId <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'User not found']);
        exit;
    }
    $u = $conn->prepare('SELECT id, unique_user_id, username, name FROM users WHERE id = ? LIMIT 1');
    $urow = null;
    if ($u) {
        $u->bind_param('i', $lookupId);
        $u->execute();
        $urow = $u->get_result()->fetch_assoc();
        $u->close();
    }
    echo json_encode([
        'status' => 'success',
        'message' => 'Agency info',
        'user_id' => $lookupId,
        'unique_user_id' => (string) ($urow['unique_user_id'] ?? ''),
        'agency_info' => agency_user_info($conn, $lookupId),
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

function google_profile_from_request(array $req): array
{
    $name = trim((string) (
        $req['name']
        ?? $req['google_name']
        ?? $req['display_name']
        ?? $req['full_name']
        ?? ''
    ));
    $email = trim((string) (
        $req['email']
        ?? $req['google_email']
        ?? ''
    ));
    $profile_url = trim((string) (
        $req['profile_url']
        ?? $req['google_photo']
        ?? $req['photo']
        ?? $req['picture']
        ?? $req['avatar']
        ?? $req['profile_image']
        ?? ''
    ));

    return [
        'name' => $name,
        'email' => $email,
        'profile_url' => $profile_url !== '' ? $profile_url : null,
    ];
}

function google_field_is_empty($value): bool
{
    return $value === null || trim((string) $value) === '';
}

function google_sync_user_profile(mysqli $conn, array $user, array $googleProfile): array
{
    $sets = [];
    $types = '';
    $vals = [];

    if (google_field_is_empty($user['name'] ?? null) && !google_field_is_empty($googleProfile['name'] ?? null)) {
        $sets[] = 'name = ?';
        $types .= 's';
        $vals[] = $googleProfile['name'];
        $user['name'] = $googleProfile['name'];
    }
    if (google_field_is_empty($user['email'] ?? null) && !google_field_is_empty($googleProfile['email'] ?? null)) {
        $sets[] = 'email = ?';
        $types .= 's';
        $vals[] = $googleProfile['email'];
        $user['email'] = $googleProfile['email'];
    }
    if (empty($user['is_profile_dp_banned'])
        && google_field_is_empty($user['profile_url'] ?? null)
        && !google_field_is_empty($googleProfile['profile_url'] ?? null)
        && user_profile_reference_allowed($conn, (string) $googleProfile['profile_url'])) {
        $sets[] = 'profile_url = ?';
        $types .= 's';
        $vals[] = $googleProfile['profile_url'];
        $user['profile_url'] = $googleProfile['profile_url'];
    }

    if ($sets === []) {
        return $user;
    }

    $vals[] = (int) $user['id'];
    $types .= 'i';
    $sql = 'UPDATE users SET ' . implode(', ', $sets) . ' WHERE id = ?';
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param($types, ...$vals);
        $stmt->execute();
        $stmt->close();
    }

    $refetch = $conn->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
    if ($refetch) {
        $uid = (int) $user['id'];
        $refetch->bind_param('i', $uid);
        $refetch->execute();
        $row = $refetch->get_result()->fetch_assoc();
        $refetch->close();
        if (is_array($row)) {
            return $row;
        }
    }

    return $user;
}

function google_fetch_user_by_email(mysqli $conn, string $email): ?array
{
    $email = trim($email);
    if ($email === '') {
        return null;
    }
    $stmt = $conn->prepare('SELECT * FROM users WHERE LOWER(TRIM(email)) = LOWER(?) LIMIT 1');
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}







function isUserBd($conn, $user_id) {
    $stmt = $conn->prepare("SELECT 1 FROM bd_developers WHERE user_id = ? AND is_bd = 1 LIMIT 1");
    if (!$stmt) return false;
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $r = $stmt->get_result();
    $is = $r && $r->num_rows > 0;
    $stmt->close();
    return $is;
}

function isUserBanned($conn, $user_id, $room_id = null) {
    $stmt = $conn->prepare("
        SELECT is_banned, ban_reason, ban_expires_at, banned_at, banned_by
        FROM users
        WHERE id = ?
        LIMIT 1
    ");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result && $result->num_rows > 0) {
        $ban = $result->fetch_assoc();
        api_log("BAN CHECK RESULT", $ban); // 👈 log what DB returns

        // Check if user is banned
        $is_banned = (bool)$ban['is_banned'];
        
        // If banned, check if ban has expired
        if ($is_banned && $ban['ban_expires_at']) {
            $ban_expires = new DateTime($ban['ban_expires_at']);
            $now = new DateTime();
            
            // If ban has expired, user is no longer banned
            if ($ban_expires < $now) {
                // Auto-unban expired bans
                $unban_stmt = $conn->prepare("
                    UPDATE users 
                    SET is_banned = 0, 
                        ban_reason = NULL, 
                        banned_by = NULL, 
                        banned_at = NULL, 
                        ban_expires_at = NULL,
                        last_unban_at = NOW()
                    WHERE id = ?
                ");
                $unban_stmt->bind_param("i", $user_id);
                $unban_stmt->execute();
                
                $is_banned = false;
            }
        }

        return [
            'is_banned' => $is_banned,
            'ban_type'  => $is_banned ? 'account_ban' : null,
            'ban_details' => [
                'room'        => 'All Rooms',
                'ban_reason'  => $ban['ban_reason'],
                'banned_until'=> $ban['ban_expires_at'],
                'banned_at'   => $ban['banned_at'],
                'banned_by'   => $ban['banned_by']
            ]
        ];
    }

    return [
        'is_banned' => false,
        'ban_type'  => null,
        'ban_details' => [
            'room'        => null,
            'ban_reason'  => null,
            'banned_until'=> null,
            'banned_at'   => null,
            'banned_by'   => null
        ]
    ];
}










function getUserAgencyInfo($conn, $user_id) {
    return agency_user_info($conn, (int) $user_id);
}

function getUserFamilyInfo($conn, $user_id) {
    $family_info = [
        'is_family' => 0,
        'family_details' => null,
        'role' => null,
        'pending_family' => null,
    ];

    try {
        static $familySchemaReady = false;
        if (!$familySchemaReady) {
            family_ensure_schema($conn);
            $familySchemaReady = true;
        }

        $family = family_get_user_family_row($conn, (int) $user_id, true);
        if ($family) {
            $familyPayload = family_build_response($conn, $family, (int) $user_id);
            $family_info['is_family'] = 1;
            $family_info['role'] = (string) ($family['role'] ?? 'member');
            $family_info['family_details'] = [
                'family_id' => $familyPayload['id'],
                'family_code' => $familyPayload['family_id'],
                'name' => $familyPayload['name'],
                'logo' => $familyPayload['logo'],
                'level' => (int) (($familyPayload['level']['level_number'] ?? 0)),
                'current_level' => $familyPayload['level'],
                'description' => $familyPayload['description'],
                'member_count' => $familyPayload['member_count'],
                'total_sending' => $familyPayload['total_sending'],
                'monthly_sending' => $familyPayload['monthly_sending'],
                'created_at' => $familyPayload['created_at'],
                'updated_at' => $familyPayload['updated_at'],
            ];
        } else {
            $pending = family_get_pending_led_family($conn, (int) $user_id);
            if ($pending) {
                $family_info['pending_family'] = [
                    'family_id' => (int) ($pending['id'] ?? 0),
                    'family_code' => (string) ($pending['family_id'] ?? ''),
                    'name' => (string) ($pending['name'] ?? ''),
                    'logo' => family_format_logo_url($pending['logo'] ?? null),
                    'description' => (string) ($pending['description'] ?? ''),
                    'approval_status' => (string) ($pending['approval_status'] ?? 'pending'),
                    'rejection_reason' => $pending['rejection_reason'] ?? null,
                    'created_at' => $pending['created_at'] ?? null,
                    'updated_at' => $pending['updated_at'] ?? null,
                ];
            }
        }

    } catch (Exception $e) {
        error_log("Family info error: " . $e->getMessage());
    }

    return $family_info;
}

// Case 1: Continue with Google
if (!empty($google_id)) {
    $google_id = trim((string) $google_id);
    $googleProfile = google_profile_from_request($req);
    if ($googleProfile['name'] !== '') {
        $name = $googleProfile['name'];
    }
    if ($googleProfile['email'] !== '') {
        $email = $googleProfile['email'];
    }

    $stmt = $conn->prepare("SELECT * FROM users WHERE google_id = ?");
    $stmt->bind_param("s", $google_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $user = $result->fetch_assoc();
        $user = google_sync_user_profile($conn, $user, $googleProfile);
    } else {
        $linkedUser = null;
        if (!google_field_is_empty($googleProfile['email'])) {
            $existingByEmail = google_fetch_user_by_email($conn, $googleProfile['email']);
            if ($existingByEmail) {
                $existingGoogleId = trim((string) ($existingByEmail['google_id'] ?? ''));
                if ($existingGoogleId === '' || $existingGoogleId === $google_id) {
                    $link = $conn->prepare('UPDATE users SET google_id = ? WHERE id = ?');
                    if ($link) {
                        $existingId = (int) $existingByEmail['id'];
                        $link->bind_param('si', $google_id, $existingId);
                        $link->execute();
                        $link->close();
                    }
                    $existingByEmail['google_id'] = $google_id;
                    $linkedUser = google_sync_user_profile($conn, $existingByEmail, $googleProfile);
                }
            }
        }

        if ($linkedUser) {
            $user = $linkedUser;
        } else {
        // Email already taken by a different Google account — do not fatal on unique key
        if (!google_field_is_empty($googleProfile['email'] ?? null)) {
            $emailOwner = google_fetch_user_by_email($conn, (string) $googleProfile['email']);
            if ($emailOwner) {
                $ownerGid = trim((string) ($emailOwner['google_id'] ?? ''));
                if ($ownerGid !== '' && $ownerGid !== $google_id) {
                    echo json_encode([
                        "status" => "error",
                        "message" => "This email is already registered with another Google account",
                    ]);
                    exit;
                }
            }
        }

        // 📱 New Google signup = registration — enforce device account limit (not on existing login)
        $deviceLimit = device_accounts_check_register($conn, $device_id, 'login.php:google_signup');
        if ($deviceLimit !== null) {
            http_response_code(403);
            echo json_encode($deviceLimit);
            exit;
        }

        $assigned_user_id = generate_formatted_user_id($conn);
        if ($assigned_user_id === false) {
            echo json_encode(["status" => "error", "message" => "Failed to generate user id"]);
            exit;
        }

        $profile_url = (string) ($googleProfile['profile_url'] ?? '');
        if ($profile_url !== '' && !user_profile_reference_allowed($conn, $profile_url)) {
            $profile_url = '';
        }
        // UNIQUE(email): empty string '' collides — store NULL when email missing
        $emailForInsert = trim((string) ($email ?? ''));
        if ($emailForInsert === '') {
            $emailForInsert = null;
        }
        $nameForInsert = trim((string) ($name ?? ''));
        if ($nameForInsert === '') {
            $nameForInsert = 'User';
        }
        $uniqueIdStr = (string) $assigned_user_id;

        try {
            if ($emailForInsert === null) {
                $insert = $conn->prepare("INSERT INTO users (id, google_id, name, email, unique_user_id, profile_url) VALUES (?, ?, ?, NULL, ?, ?)");
                if (!$insert) {
                    echo json_encode(["status" => "error", "message" => "Failed to create Google user"]);
                    exit;
                }
                $insert->bind_param("issss", $assigned_user_id, $google_id, $nameForInsert, $uniqueIdStr, $profile_url);
            } else {
                $insert = $conn->prepare("INSERT INTO users (id, google_id, name, email, unique_user_id, profile_url) VALUES (?, ?, ?, ?, ?, ?)");
                if (!$insert) {
                    echo json_encode(["status" => "error", "message" => "Failed to create Google user"]);
                    exit;
                }
                $insert->bind_param("isssss", $assigned_user_id, $google_id, $nameForInsert, $emailForInsert, $uniqueIdStr, $profile_url);
            }
            if (!$insert->execute()) {
                echo json_encode(["status" => "error", "message" => "Failed to create Google user"]);
                exit;
            }
            $insert->close();
            device_accounts_record($conn, $device_id, (int) $assigned_user_id, $device_platform, $req);
            if (function_exists('ban_enforce_store_session_device')) {
                ban_enforce_store_session_device($conn, (int) $assigned_user_id, $device_id);
            }
        } catch (Throwable $e) {
            // e.g. duplicate email unique key — return JSON, never blank HTTP 500
            $msg = $e->getMessage();
            if (stripos($msg, 'uk_users_email') !== false || stripos($msg, 'Duplicate') !== false) {
                // Race: email appeared — try link/login by email once more
                if ($emailForInsert) {
                    $raceUser = google_fetch_user_by_email($conn, $emailForInsert);
                    if ($raceUser) {
                        $raceGid = trim((string) ($raceUser['google_id'] ?? ''));
                        if ($raceGid === '' || $raceGid === $google_id) {
                            $link = $conn->prepare('UPDATE users SET google_id = ? WHERE id = ?');
                            if ($link) {
                                $rid = (int) $raceUser['id'];
                                $link->bind_param('si', $google_id, $rid);
                                $link->execute();
                                $link->close();
                            }
                            $raceUser['google_id'] = $google_id;
                            $user = google_sync_user_profile($conn, $raceUser, $googleProfile);
                            // jump to ban checks below — skip coin create for existing
                            goto google_login_after_user;
                        }
                    }
                }
                echo json_encode([
                    "status" => "error",
                    "message" => "This email is already registered",
                ]);
                exit;
            }
            echo json_encode(["status" => "error", "message" => "Failed to create Google user"]);
            exit;
        }
        $user_id = $assigned_user_id;
        sync_users_auto_increment($conn, $assigned_user_id);
        
        // ✅ Create user_coins entry with 500 gold coins for new user
        $create_coins = $conn->prepare("
            INSERT INTO user_coins (user_id, gold_coins, diamond_coins, created_at, updated_at) 
            VALUES (?, 500.00, 0.00, NOW(), NOW())
            ON DUPLICATE KEY UPDATE gold_coins = gold_coins + 500.00, updated_at = NOW()
        ");
        if ($create_coins) {
            $create_coins->bind_param("i", $user_id);
            $create_coins->execute();
            $create_coins->close();
        }
        
        
        $stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        }
    }

    google_login_after_user:

    if (empty($user) || empty($user['id'])) {
        echo json_encode(["status" => "error", "message" => "Google login failed"]);
        exit;
    }

    // 🔒 CHECK IF USER IS BANNED
    $banCheck = isUserBanned($conn, $user['id']);

    if ($banCheck['is_banned'] === true) {
        echo json_encode([
            "status" => "banned",
            "message" => "Your account has been banned. Please contact admin.",
            "ban_type" => $banCheck['ban_type'],
            "ban_details" => $banCheck['ban_details']
        ]);
        exit;
    }

    // 🌐 IP / MAC / DEVICE BAN CHECK
    $client_ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $ipmac_ban = ipban_check($conn, $client_ip, $mac_address, $device_id);
    if ($ipmac_ban !== null) {
        echo json_encode(ipban_deny_payload($ipmac_ban));
        exit;
    }

    $agency_info = getUserAgencyInfo($conn, $user['id']);
    $family_info = getUserFamilyInfo($conn, $user['id']);
    
    // Get is_family from user table or family_info
    $is_family = isset($user['is_family']) ? (int)$user['is_family'] : ($family_info['is_family'] ? 1 : 0);
    
    $levelFields = user_level_attach_login_fields($conn, (int) $user['id']);
    
    // Single-device: rotate token + notify previous device
    $session = session_deny_shared_device(session_issue_new_token($conn, (int) $user['id'], $fcm_token, $device_id));
    $token = $session['token'];

    // 📝 Record login IP & MAC for future IP bans
    ipban_record_login(
        $conn,
        $user['id'],
        $client_ip,
        $mac_address,
        $_SERVER['HTTP_USER_AGENT'] ?? null,
        ipban_client_device_name($req),
        $device_id,
        $device_platform
    );

    // 📱 Refresh device↔user binding (does not enforce limit on login)
    device_accounts_record($conn, $device_id, (int) $user['id'], $device_platform, $req);
    ban_enforce_store_session_device($conn, (int) $user['id'], $device_id);

    echo json_encode([
        "status" => "success",
        "message" => "Google login successful",
        "token" => $token,
        "user" => unique_id_with_display_fields([
            "id" => $user['id'],
            "user_id" => $user['id'],
            "google_id" => $user['google_id'],
            "username" => $user['username'],
            "name" => $user['name'],
            "email" => $user['email'],
            "phone" => $user['phone'],
            "country" => $user['country'],
            "gender" => $user['gender'],
            "dob" => $user['dob'],
            "host" => $user['host'],
            "merchant" => $user['merchant'],
            "merchant_coins" => $user['merchant_coins'],
            "profile_url" => $user['profile_url'],
            "is_family" => $is_family,
            "my_referral_code" => $user['my_referral_code'] ?? null,
            "unique_user_id" => $user['unique_user_id'] ?? null,
            "is_verified" => user_verification_normalize($user['is_verified'] ?? 0)
        ], $conn) + $levelFields + user_role_fields_for_user($conn, (int) $user['id']),
        "agency_info" => $agency_info,
        "family_info" => $family_info,
        "ban_info" => $banCheck,
        "is_bd" => isUserBd($conn, $user['id']),
        "panels" => flutter_staff_panels_for_user($conn, (int) $user['id'])
    ]);
    exit;
}

// Case 2: Normal login (identifier can be: email, username, or user_id (id / unique_user_id))
if ($identifier === '' || $password === '') {
    echo json_encode(["status" => "error", "message" => "Missing identifier or password"]);
    exit;
}

// Accept identifier as: email, username, or user_id (numeric id / unique_user_id)
$isEmail = filter_var($identifier, FILTER_VALIDATE_EMAIL);
$isNumericId = preg_match('/^\d+$/', $identifier);

// Check if review mode is enabled and email matches review account
if ($isEmail && isReviewModeEnabled() && isReviewEmail($identifier)) {
    // This is a review account - authenticate using review system
    if (verifyReviewPassword($password)) {
        // Start session if not started
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        
        // Regenerate session ID for security
        session_regenerate_id(true);
        
        // Set review session variables
        $_SESSION['user_id'] = abs(crc32($identifier)) % 1000000; // Generate consistent ID from email
        $_SESSION['role'] = 'review';
        $_SESSION['is_review'] = true;
        $_SESSION['review_email'] = $identifier;
        $_SESSION['login_time'] = time();
        
        // Generate API token for consistency with normal login
        $token = bin2hex(random_bytes(16));
        
        // Return success response with review account info
        echo json_encode([
            "status" => "success",
            "message" => "Review login successful",
            "token" => $token,
            "user" => [
                "id" => $_SESSION['user_id'],
                "user_id" => $_SESSION['user_id'],
                "email" => $identifier,
                "username" => "review_user",
                "name" => "Review Account",
                "role" => "review",
                "is_review" => true
            ],
            "agency_info" => [
                "has_agency" => 0,
                "agency_details" => null,
                "is_member_of_agency" => 0,
                "member_agencies" => []
            ],
            "family_info" => [
                "is_family" => 0,
                "family_details" => null,
                "role" => null
            ],
            "ban_info" => [
                "is_banned" => false,
                "ban_type" => null,
                "ban_details" => []
            ],
            "is_bd" => false
        ]);
        exit;
    } else {
        // Review account but wrong password
        echo json_encode(["status" => "error", "message" => "Invalid email or password"]);
        exit;
    }
}

// ============================================
// NORMAL DATABASE AUTHENTICATION
// ============================================
// Resolve user: by email, by username, or by user_id (id / unique_user_id)
if ($isEmail) {
    $stmt = $conn->prepare("SELECT * FROM users WHERE email = ?");
    $stmt->bind_param("s", $identifier);
} elseif ($isNumericId) {
    // Public unique id wins over users.id. OR + LIMIT 1 could load the other
    // account and reject a correct password as "Invalid password".
    $resolvedId = function_exists('unique_id_resolve_user_id')
        ? unique_id_resolve_user_id($conn, $identifier)
        : (int) $identifier;
    if ($resolvedId <= 0) {
        echo json_encode(["status" => "error", "message" => "User not found"]);
        exit;
    }
    $stmt = $conn->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
    $stmt->bind_param("i", $resolvedId);
} else {
    $stmt = $conn->prepare("SELECT * FROM users WHERE username = ? OR unique_user_id = ? LIMIT 1");
    $stmt->bind_param("ss", $identifier, $identifier);
}
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo json_encode(["status" => "error", "message" => "User not found"]);
    exit;
}

$user = $result->fetch_assoc();

if (empty($user['password'])) {
    echo json_encode(["status" => "error", "message" => "This account is linked with Google. Use 'Continue with Google' to login."]);
    exit;
}

if (!password_verify((string) $password, (string) $user['password'])) {
    echo json_encode(["status" => "error", "message" => "Invalid password"]);
    exit;
}

// 🔒 CHECK IF USER IS BANNED
$banCheck = isUserBanned($conn, $user['id']);

if ($banCheck['is_banned'] === true) {
    echo json_encode([
        "status" => "error",
        "message" => "Your account has been banned. Please contact admin.",
        "ban_type" => $banCheck['ban_type'],
        "ban_details" => $banCheck['ban_details']
    ]);
    exit;
}

// 🌐 IP / MAC / DEVICE BAN CHECK
$client_ip = $_SERVER['REMOTE_ADDR'] ?? '';
$ipmac_ban = ipban_check($conn, $client_ip, $mac_address, $device_id);
if ($ipmac_ban !== null) {
    echo json_encode(ipban_deny_payload($ipmac_ban));
    exit;
}

$agency_info = getUserAgencyInfo($conn, $user['id']);
$family_info = getUserFamilyInfo($conn, $user['id']);

// Get is_family from user table or family_info
$is_family = isset($user['is_family']) ? (int)$user['is_family'] : ($family_info['is_family'] ? 1 : 0);

$levelFields = user_level_attach_login_fields($conn, (int) $user['id']);

// Single-device: rotate token + notify previous device
$session = session_deny_shared_device(session_issue_new_token($conn, (int) $user['id'], $fcm_token, $device_id));
$token = $session['token'];

// 📝 Record login IP & MAC for future IP bans
ipban_record_login(
    $conn,
    $user['id'],
    $client_ip,
    $mac_address,
    $_SERVER['HTTP_USER_AGENT'] ?? null,
    ipban_client_device_name($req),
    $device_id,
    $device_platform
);

// 📱 Refresh device↔user binding (does not enforce limit on login)
device_accounts_record($conn, $device_id, (int) $user['id'], $device_platform, $req);
ban_enforce_store_session_device($conn, (int) $user['id'], $device_id);

echo json_encode([
    "status" => "success",
    "message" => "Login successful",
    "token" => $token,
    "user" => unique_id_with_display_fields([
        "id" => $user['id'],
        "user_id" => $user['id'],
        "google_id" => $user['google_id'],
        "username" => $user['username'],
        "name" => $user['name'],
        "email" => $user['email'],
        "phone" => $user['phone'],
        "country" => $user['country'],
        "gender" => $user['gender'],
        "dob" => $user['dob'],
        "host" => $user['host'],
        "merchant" => $user['merchant'],
        "merchant_coins" => $user['merchant_coins'],
        "profile_url" => $user['profile_url'],
        "is_family" => $is_family,
        "my_referral_code" => $user['my_referral_code'] ?? null,
        "unique_user_id" => $user['unique_user_id'] ?? null,
        "is_verified" => user_verification_normalize($user['is_verified'] ?? 0)
    ], $conn) + $levelFields + user_role_fields_for_user($conn, (int) $user['id']),
    "agency_info" => $agency_info,
    "family_info" => $family_info,
    "ban_info" => $banCheck,
    "is_bd" => isUserBd($conn, $user['id']),
    "panels" => flutter_staff_panels_for_user($conn, (int) $user['id'])
]);

?>
