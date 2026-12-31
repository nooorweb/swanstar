<?php
if (!defined('SKIP_SESSION')) {
    define('SKIP_SESSION', true);
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-cache, must-revalidate');

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/api_cache_helper.php';
require_once __DIR__ . '/mobile_api_compat_helper.php';
require_once __DIR__ . '/user_verification_helper.php';
require_once __DIR__ . '/user_role_helper.php';
require_once __DIR__ . '/user_follow_helper.php';
require_once __DIR__ . '/user_level_helpers.php';
require_once __DIR__ . '/wealth_level_helper.php';
require_once __DIR__ . '/unique_id_history_helpers.php';
require_once __DIR__ . '/flutter_staff_helper.php';
require_once __DIR__ . '/agency_user_info_helper.php';
require_once __DIR__ . '/user_wallet_helper.php';
require_once __DIR__ . '/user_exchange_helper.php';
require_once __DIR__ . '/vip_user_level_helper.php';
require_once __DIR__ . '/svip_equipment_helper.php';
require_once __DIR__ . '/backpack_equip_broadcast_helper.php';
require_once __DIR__ . '/family_profile_helper.php';
require_once __DIR__ . '/user_album_helper.php';

function profile_read_user_ref(): int
{
    $json = [];
    if (isset($GLOBALS['__profile_json_input']) && is_array($GLOBALS['__profile_json_input'])) {
        $json = $GLOBALS['__profile_json_input'];
    } else {
        $raw = file_get_contents('php://input');
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $json = $decoded;
            }
        }
    }
    $ref = $_GET['user_id'] ?? $_POST['user_id'] ?? ($json['user_id'] ?? null);
    if ($ref === null || $ref === '') {
        $ref = $_GET['userId'] ?? $_POST['userId'] ?? ($json['userId'] ?? null);
    }
    if ($ref === null || $ref === '') {
        $ref = $_GET['unique_user_id'] ?? $_POST['unique_user_id'] ?? ($json['unique_user_id'] ?? null);
    }
    if ($ref === null || $ref === '') {
        $ref = $_GET['unique_id'] ?? $_POST['unique_id'] ?? ($json['unique_id'] ?? null);
    }
    if ($ref === null || $ref === '') {
        $ref = $_GET['id'] ?? $_POST['id'] ?? ($json['id'] ?? null);
    }
    if ($ref === null || $ref === '') {
        return 0;
    }
    global $conn;
    if (isset($conn) && $conn instanceof mysqli) {
        if (function_exists('unique_id_resolve_user_id')) {
            return unique_id_resolve_user_id($conn, $ref);
        }
        $resolved = user_follow_resolve_id($conn, $ref);
        return $resolved ?? 0;
    }
    return is_numeric($ref) ? (int) $ref : 0;
}

function profile_read_viewer_ref(): ?int
{
    $json = $GLOBALS['__profile_json_input'] ?? [];
    if (!is_array($json)) {
        $json = [];
    }
    $ref = $_GET['viewer_id'] ?? $_POST['viewer_id'] ?? ($json['viewer_id'] ?? null);
    if ($ref === null || $ref === '') {
        return null;
    }
    global $conn;
    if (isset($conn) && $conn instanceof mysqli) {
        return user_follow_resolve_id($conn, $ref);
    }
    return is_numeric($ref) ? (int) $ref : null;
}

function profile_sanitize_user_row(array $row): array
{
    unset(
        $row['password'],
        $row['admin_visible_password'],
        $row['otp'],
        $row['otp_expires_at'],
        $row['remember_token']
    );
    return $row;
}

/* ---------------------------
| INPUTS
|--------------------------- */
$user_id = profile_read_user_ref();
$viewer_id = profile_read_viewer_ref();
$detailed = $_GET['detailed'] ?? 'false';
$noCache = isset($_GET['nocache']) && ($_GET['nocache'] === '1' || $_GET['nocache'] === 'true');
$includeReferrals = isset($_GET['include_referrals']) && ($_GET['include_referrals'] === '1' || $_GET['include_referrals'] === 'true');
$jsonLite = $GLOBALS['__profile_json_input']['lite'] ?? null;
$lite = isset($_GET['lite']) || isset($_POST['lite'])
    || in_array((string) ($_GET['session_check'] ?? $_POST['session_check'] ?? ''), ['1', 'true'], true)
    || in_array((string) $jsonLite, ['1', 'true'], true);
$includeAgency = isset($_GET['include_agency']) && in_array((string) $_GET['include_agency'], ['1', 'true'], true);

/* ---------------------------
 | VALIDATION
 |--------------------------- */
if ($user_id <= 0) {
    http_response_code(400);
    echo json_encode([
        "status" => "error",
        "message" => "Valid user_id is required"
    ]);
    exit;
}

$requested_user_ref = $user_id;
$isDetailed = ($detailed === 'true' || $detailed === '1');

// Fast path for app session / token validation (avoid tags, agency, level under load).
if ($lite && !$isDetailed) {
    try {
        $stmt = $conn->prepare('SELECT u.id, u.unique_user_id, u.username, u.name, u.profile_url, u.album_photos, u.country,
            u.is_banned, u.ban_reason, u.ban_expires_at, u.api_token,
            u.merchant, u.merchant_coins, u.seller_type, u.seller_status
            FROM users u WHERE u.id = ? LIMIT 1');
        $lookupId = (int) $requested_user_ref;
        $stmt->bind_param('i', $lookupId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) {
            http_response_code(404);
            echo json_encode(['status' => 'error', 'message' => 'User not found']);
            exit;
        }
        $user_data = profile_sanitize_user_row($row);
        unique_id_attach_display_fields($user_data, $conn);
        if (!empty($user_data['profile_url'])) {
            $user_data['profile_url'] = mobile_absolutize_url($user_data['profile_url']);
        }
        user_album_attach_to_user($conn, $user_data);
        user_wallet_attach_to_user($conn, $user_data);
        user_exchange_attach_to_user($conn, $user_data);
        $response = [
            'status' => 'success',
            'user' => $user_data,
            'lite' => true,
        ];
        family_profile_attach_to_response($conn, $response);
        echo json_encode($response, JSON_UNESCAPED_UNICODE);
        exit;
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Server error occurred']);
        exit;
    }
}

if (!$noCache && !$isDetailed) {
    $cacheKey = api_cache_key('user_info', [
        'user' => $requested_user_ref,
        'viewer' => $viewer_id ?? 0,
        'host' => $_SERVER['HTTP_HOST'] ?? '',
        'v' => 'level_follow_tags_id_ban_agency_wallet_vip_v5',
    ]);
    $cached = api_cache_get($cacheKey);
    if ($cached !== null) {
        // Profile cache is 180s; overlay live wallet so coins never flash empty.
        if (isset($cached['user']) && is_array($cached['user'])) {
            $liveId = (int) ($cached['user']['id'] ?? $user_id);
            if ($liveId > 0) {
                $cached['user']['id'] = $liveId;
                user_wallet_attach_to_user($conn, $cached['user']);
                user_exchange_attach_to_user($conn, $cached['user']);
                // Overlay live VIP from user_vips (users.vip_level can lag).
                vip_user_attach_to_user($conn, $cached['user'], true);
                $cached['user']['svip'] = svip_equipment_payload($conn, $liveId);
                $cached['user']['svip_level'] = $cached['user']['svip']['svip_level'];
                $cached['user']['vip'] = room_effects_get_user_vip_cosmetics($conn, $liveId);
                $cached['user']['cosmetics'] = backpack_build_live_look($conn, $liveId);
            }
        }
        if (isset($cached['user']) && is_array($cached['user'])) {
            $liveId = (int) ($cached['user']['id'] ?? $user_id);
            $banLive = $conn->prepare('SELECT is_banned, ban_reason, ban_expires_at, banned_at, banned_by FROM users WHERE id = ? LIMIT 1');
            if ($banLive) {
                $banLive->bind_param('i', $liveId);
                if ($banLive->execute()) {
                    $banRow = $banLive->get_result()->fetch_assoc();
                    if ($banRow) {
                        $cached['user'] = array_merge($cached['user'], $banRow);
                    }
                }
                $banLive->close();
            }
            flutter_staff_attach_account_ban($conn, $cached['user']);
            if ($includeAgency) {
                $agencyInfo = agency_user_info($conn, $liveId);
                $cached['user']['agency'] = $agencyInfo['agency'] ?? null;
                $cached['agency_info'] = $agencyInfo;
            }
            user_album_attach_to_user($conn, $cached['user'], true);
        }
        // Membership and role can change during the profile cache's 180s lifetime.
        family_profile_attach_to_response($conn, $cached);
        echo json_encode($cached, JSON_UNESCAPED_UNICODE);
        exit;
    }
}

/* ---------------------------
 | MAIN QUERY
 |--------------------------- */
try {
    $sql = "SELECT u.* FROM users u WHERE u.id = ? LIMIT 1";
    
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new Exception("Query preparation failed: " . $conn->error);
    }
    
    $lookupId = (int) $requested_user_ref;
    $stmt->bind_param('i', $lookupId);
    
    if (!$stmt->execute()) {
        throw new Exception("Query execution failed: " . $stmt->error);
    }
    
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        http_response_code(404);
        echo json_encode([
            "status" => "error",
            "message" => "User not found"
        ]);
        exit;
    }
    
    $user_data = profile_sanitize_user_row($result->fetch_assoc());
    $stmt->close();
    unique_id_attach_display_fields($user_data, $conn);
    flutter_staff_attach_account_ban($conn, $user_data);
    user_verification_ensure_schema($conn);
    user_verification_attach_to_user_array($user_data);
    user_role_attach_to_user($conn, $user_data);
    if (!empty($user_data['profile_url'])) {
        $user_data['profile_url'] = mobile_absolutize_url($user_data['profile_url']);
    }
    user_album_attach_to_user($conn, $user_data);
    $user_id = (int) ($user_data['id'] ?? 0);
    if ($user_id <= 0) {
        http_response_code(404);
        echo json_encode([
            "status" => "error",
            "message" => "User not found"
        ]);
        exit;
    }

    // Canonical Coin wallet = user_coins (same source as Fahswe / gifts / settlements)
    user_wallet_attach_to_user($conn, $user_data);
    user_exchange_attach_to_user($conn, $user_data);
    // Live VIP from user_vips (keeps vip_level in sync with vip_status / vip_system_api).
    vip_user_attach_to_user($conn, $user_data, true);
    $user_data['svip'] = svip_equipment_payload($conn, $user_id);
    $user_data['svip_level'] = $user_data['svip']['svip_level'];
    $user_data['vip'] = room_effects_get_user_vip_cosmetics($conn, $user_id);
    $user_data['cosmetics'] = backpack_build_live_look($conn, $user_id);

    $user_data['total_referrals'] = 0;
    if ($includeReferrals) {
        $referralCode = trim((string) ($user_data['my_referral_code'] ?? ''));
        if ($referralCode !== '') {
            $refStmt = $conn->prepare("SELECT COUNT(*) AS total_referrals FROM users WHERE user_referral_code = ?");
            if ($refStmt) {
                $refStmt->bind_param('s', $referralCode);
                if ($refStmt->execute()) {
                    $refRow = $refStmt->get_result()->fetch_assoc();
                    $user_data['total_referrals'] = (int) ($refRow['total_referrals'] ?? 0);
                }
                $refStmt->close();
            }
        }
    }

    user_follow_attach_to_profile($conn, $user_data, $viewer_id);
    user_level_attach_to_profile($conn, $user_data, true);

    $agencyInfo = agency_user_info($conn, (int) $user_id);
    $user_data['agency'] = $agencyInfo['agency'] ?? null;
    $user_data['agency_badges'] = [
        'is_agency_owner' => !empty($agencyInfo['has_agency']),
        'is_agency_host' => !empty($agencyInfo['is_member_of_agency']),
        'agency_tag_url' => !empty($agencyInfo['has_agency']) ? ($agencyInfo['agency_tag_url'] ?? null) : null,
        'agency_badge_url' => !empty($agencyInfo['has_agency']) ? ($agencyInfo['agency_badge_url'] ?? null) : null,
        'host_tag_url' => !empty($agencyInfo['is_member_of_agency']) ? ($agencyInfo['host_tag_url'] ?? null) : null,
        'host_badge_url' => !empty($agencyInfo['is_member_of_agency']) ? ($agencyInfo['host_badge_url'] ?? null) : null,
    ];

    $user_data['tags'] = [];
    $user_data['tag_items'] = [];
    if ($isDetailed) {
        if (is_file(__DIR__ . '/user_tag_helper.php')) {
            require_once __DIR__ . '/user_tag_helper.php';
            user_tag_ensure_image_column($conn);
        }
        $normTagKey = static function (string $s): string {
            $n = strtolower(trim((string) preg_replace('/[_\-\s]+/', ' ', $s)));
            return $n === 'manger' ? 'manager' : $n;
        };
        $seenTagKeys = [];
        $tagStmt = $conn->prepare('SELECT tag_name, tag_image FROM user_tags WHERE user_id = ? ORDER BY id DESC');
        if (!$tagStmt) {
            $tagStmt = $conn->prepare('SELECT tag_name FROM user_tags WHERE user_id = ? ORDER BY id DESC');
        }
        if ($tagStmt) {
            $tagStmt->bind_param('i', $user_id);
            if ($tagStmt->execute()) {
                $tagRes = $tagStmt->get_result();
                while ($tagRow = $tagRes->fetch_assoc()) {
                    $name = (string) ($tagRow['tag_name'] ?? '');
                    $k = $normTagKey($name);
                    if ($k !== '') {
                        $seenTagKeys[$k] = true;
                    }
                    $user_data['tags'][] = $name;
                    $rawImg = trim((string) ($tagRow['tag_image'] ?? ''));
                    if ($rawImg === '' && function_exists('user_tag_get_default_image')) {
                        $rawImg = user_tag_get_default_image($conn, $name);
                    }
                    $img = function_exists('user_tag_public_url')
                        ? user_tag_public_url($rawImg)
                        : '';
                    $user_data['tag_items'][] = [
                        'tag_name' => $name,
                        'image_url' => $img,
                        'tag_image' => $img,
                    ];
                }
            }
            $tagStmt->close();
        }

        // Also add Role tags to tag_items so they show directly on user profile
        if (isset($user_data['roles']) && is_array($user_data['roles'])) {
            foreach ($user_data['roles'] as $role) {
                $rolePng = $role['role_image_url'] ?? $role['role_png'] ?? $role['png_url'] ?? null;
                $tagUrl = $role['tag_url'] ?? null;
                $chosenImg = $rolePng ?? $tagUrl;
                if ($chosenImg) {
                    $rName = (string)($role['name'] ?? 'Role');
                    $rk = $normTagKey($rName);
                    if ($rk !== '' && !isset($seenTagKeys[$rk])) {
                        $seenTagKeys[$rk] = true;
                        $user_data['tags'][] = $rName;
                        $user_data['tag_items'][] = [
                            'name' => $rName,
                            'role_name' => $rName,
                            'tag_name' => $rName,
                            'role_image_url' => $rolePng,
                            'role_png' => $rolePng,
                            'tag_url' => $tagUrl,
                            'image_url' => $chosenImg,
                            'tag_image' => $chosenImg,
                        ];
                    }
                }
            }
        }

        // Also add Agency Tag (horizontal animated tag) to tag_items if user owns an agency
        if (!empty($agencyInfo['has_agency']) && !empty($agencyInfo['agency_tag_url'])) {
            if (!isset($seenTagKeys['agency'])) {
                $seenTagKeys['agency'] = true;
                $user_data['tags'][] = 'Agency';
                $user_data['tag_items'][] = [
                    'name' => 'Agency',
                    'role_name' => 'Agency',
                    'tag_name' => 'Agency',
                    'tag_type' => 'agency_tag',
                    'tag_url' => $agencyInfo['agency_tag_url'],
                    'image_url' => $agencyInfo['agency_tag_url'],
                    'tag_image' => $agencyInfo['agency_tag_url'],
                    'is_svga' => true,
                ];
            }
        }
    }
    
    $response = [
        "status" => "success",
        "user" => $user_data,
        "agency_info" => $agencyInfo,
        "panels" => flutter_staff_panels_for_user($conn, $user_id),
    ];
    family_profile_attach_to_response($conn, $response);
    
    /* ---------------------------
     | DETAILED INFORMATION - صرف موجودہ ٹیبلز
     |--------------------------- */
    if ($isDetailed) {
        // User transactions - اگر user_transactions ٹیبل موجود ہے
        $transactions = [];
        try {
            // پہلے چیک کریں کہ ٹیبل موجود ہے یا نہیں
            $check_table = $conn->query("SHOW TABLES LIKE 'user_transactions'");
            if ($check_table && $check_table->num_rows > 0) {
                $transactions_sql = "
                    SELECT * FROM user_transactions 
                    WHERE user_id = ? OR receiver_id = ?
                    ORDER BY created_at DESC 
                    LIMIT 50
                ";
                
                $stmt = $conn->prepare($transactions_sql);
                $stmt->bind_param("ii", $user_id, $user_id);
                $stmt->execute();
                $transactions_result = $stmt->get_result();
                
                while ($row = $transactions_result->fetch_assoc()) {
                    $transactions[] = $row;
                }
                $stmt->close();
            }
        } catch (Exception $e) {
            // ٹیبل موجود نہیں ہے، اسے نظر انداز کریں
            $transactions = [];
        }
        
        // Referred users
        $referrals = [];
        try {
            $myCode = trim((string) ($user_data['my_referral_code'] ?? ''));
            if ($myCode !== '') {
                $referrals_sql = "
                    SELECT id, name, email, country, created_at 
                    FROM users 
                    WHERE user_referral_code = ? 
                    ORDER BY id DESC
                ";
                
                $stmt = $conn->prepare($referrals_sql);
                $stmt->bind_param("s", $myCode);
                $stmt->execute();
                $referrals_result = $stmt->get_result();
                
                while ($row = $referrals_result->fetch_assoc()) {
                    $referrals[] = $row;
                }
                $stmt->close();
            }
        } catch (Exception $e) {
            // ایرر ہوا، خالی رکھیں
            $referrals = [];
        }
        
        // CP Weekly Rankings (اگر user is CP اور cp_weekly_ranking ٹیبل موجود ہے)
        $cp_rankings = [];
        if (isset($user_data['is_cp']) && $user_data['is_cp'] == 1) {
            try {
                // پہلے چیک کریں کہ ٹیبل موجود ہے یا نہیں
                $check_table = $conn->query("SHOW TABLES LIKE 'cp_weekly_ranking'");
                if ($check_table && $check_table->num_rows > 0) {
                    $cp_sql = "
                        SELECT * FROM cp_weekly_ranking 
                        WHERE receiver_id = ? 
                        ORDER BY week_start DESC 
                        LIMIT 10
                    ";
                    
                    $stmt = $conn->prepare($cp_sql);
                    $stmt->bind_param("i", $user_id);
                    $stmt->execute();
                    $cp_result = $stmt->get_result();
                    
                    while ($row = $cp_result->fetch_assoc()) {
                        $cp_rankings[] = $row;
                    }
                    $stmt->close();
                }
            } catch (Exception $e) {
                // ٹیبل موجود نہیں ہے، نظر انداز کریں
                $cp_rankings = [];
            }
        }
        
        // Add detailed data to response
        $detailed_data = [
            'referrals' => $referrals,
            'statistics' => [
                'total_referrals' => count($referrals)
            ]
        ];
        
        // صرف تب شامل کریں جب ڈیٹا موجود ہو
        if (!empty($transactions)) {
            $detailed_data['transactions'] = $transactions;
            $detailed_data['statistics']['total_transactions'] = count($transactions);
        }
        
        if (!empty($cp_rankings)) {
            $detailed_data['cp_rankings'] = $cp_rankings;
        }
        
        $response['detailed'] = $detailed_data;
    }
    
    /* ---------------------------
     | SUCCESS RESPONSE
     |--------------------------- */
    if (!$isDetailed && !$noCache) {
        api_cache_set($cacheKey, $response, 180);
    }

    echo json_encode($response, JSON_UNESCAPED_UNICODE);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => "Server error occurred",
        "error" => $e->getMessage()
    ]);
    
    error_log("User Details API Error: " . $e->getMessage());
}

// Do not close shared mysqli — other includes may reuse $conn in same request.
?>























