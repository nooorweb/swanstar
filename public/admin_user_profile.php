<?php
/**
 * ADMIN USER PROFILE API - WITH ID UPDATE FUNCTIONALITY (FIXED VERSION)
 * Get and update user profile information including user ID
 * Endpoint: admin_user_profile.php
 * Method: GET/POST
 * Parameters: user_id, [action, id, name, email, phone, country, etc.]
 * 
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

try {
include 'config.php';
require_once __DIR__ . '/admin_staff_access_helper.php';
require_once __DIR__ . '/flutter_staff_helper.php';
require_once __DIR__ . '/user_profile_image_moderation_helper.php';

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

$raw = file_get_contents('php://input');
$json = (array) json_decode($raw ?: '{}', true);
$req = array_merge($_GET, $_POST, $json);

if (!function_exists('aup_country_aliases')) {
    /** @return array<string, string> */
    function aup_country_aliases(): array
    {
        return [
            'pk' => 'PK', 'pakistan' => 'PK',
            'in' => 'IN', 'india' => 'IN',
            'ph' => 'PH', 'philippines' => 'PH',
            'ae' => 'AE', 'uae' => 'AE', 'united arab emirates' => 'AE',
            'sa' => 'SA', 'saudi arabia' => 'SA',
            'us' => 'US', 'usa' => 'US', 'united states' => 'US',
            'gb' => 'GB', 'uk' => 'GB', 'united kingdom' => 'GB',
            'bd' => 'BD', 'bangladesh' => 'BD',
            'af' => 'AF', 'afghanistan' => 'AF',
            'tr' => 'TR', 'turkey' => 'TR', 'türkiye' => 'TR',
            'eg' => 'EG', 'egypt' => 'EG',
            'id' => 'ID', 'indonesia' => 'ID',
            'my' => 'MY', 'malaysia' => 'MY',
        ];
    }

    function aup_normalize_country(?string $country): string
    {
        $c = trim((string) $country);
        if ($c === '' || strcasecmp($c, 'global') === 0 || strcasecmp($c, 'all') === 0) {
            return '';
        }
        $lower = strtolower($c);
        $map = aup_country_aliases();
        if (isset($map[$lower])) {
            return $map[$lower];
        }
        if (preg_match('/^[A-Za-z]{2}$/', $c)) {
            return strtoupper($c);
        }

        return $lower;
    }

    function aup_countries_match(?string $a, ?string $b): bool
    {
        $na = aup_normalize_country($a);
        $nb = aup_normalize_country($b);
        if ($na === '' || $nb === '') {
            return false;
        }

        return $na === $nb;
    }

    function aup_resolve_target_user_id(mysqli $conn, array $req): int
    {
        $raw = trim((string) ($req['target_user_id'] ?? $req['user_id'] ?? $req['userId'] ?? ''));
        if ($raw === '' || $raw === '0') {
            return 0;
        }
        if (function_exists('flutter_staff_find_user_by_any_id')) {
            $row = flutter_staff_find_user_by_any_id($conn, $raw);
            if ($row) {
                return (int) $row['id'];
            }
        }

        return ctype_digit($raw) ? (int) $raw : 0;
    }

    function aup_actor_role_key(?array $actorAdmin, ?array $flutterActor): string
    {
        if (is_array($flutterActor) && !empty($flutterActor['staff_key'])) {
            return strtolower(trim((string) $flutterActor['staff_key']));
        }
        if (is_array($actorAdmin) && function_exists('admin_staff_role')) {
            return strtolower(trim((string) admin_staff_role($actorAdmin)));
        }

        return '';
    }

    /**
     * AM country transfer: target must currently be in AM country; destination must differ.
     *
     * @throws Exception
     */
    function aup_validate_am_country_transfer(mysqli $conn, int $targetUserId, string $destinationRaw, ?array $actorAdmin, ?array $flutterActor): string
    {
        if (!in_array(aup_actor_role_key($actorAdmin, $flutterActor), ['assistant_manager', 'manager'], true)) {
            return trim($destinationRaw);
        }

        $dest = trim($destinationRaw);
        if ($dest === '' || aup_normalize_country($dest) === '') {
            throw new Exception('Invalid country');
        }

        $amCountry = '';
        if (is_array($flutterActor) && !empty($flutterActor['country'])) {
            $amCountry = trim((string) $flutterActor['country']);
        } elseif (is_array($actorAdmin) && !empty($actorAdmin['country'])) {
            $amCountry = trim((string) $actorAdmin['country']);
        }
        if ($amCountry === '' || strcasecmp($amCountry, 'Global') === 0) {
            throw new Exception('Invalid country');
        }

        $targetStmt = $conn->prepare('SELECT country FROM users WHERE id = ? LIMIT 1');
        if (!$targetStmt) {
            throw new Exception('Invalid country');
        }
        $targetStmt->bind_param('i', $targetUserId);
        $targetStmt->execute();
        $targetRow = $targetStmt->get_result()->fetch_assoc();
        $targetStmt->close();

        $targetCountry = trim((string) ($targetRow['country'] ?? ''));
        if ($targetCountry === '' || strcasecmp($targetCountry, 'Global') === 0) {
            throw new Exception('Target user is not in your country');
        }
        if (!aup_countries_match($targetCountry, $amCountry)) {
            throw new Exception('Target user is not in your country');
        }
        if (aup_countries_match($dest, $targetCountry)) {
            throw new Exception('Cannot transfer to the same country');
        }

        return $dest;
    }
}

$action = strtolower(trim((string) ($req['action'] ?? 'get')));
if ($action === 'am_transfer_country') {
    $action = 'update';
}

// ✅ Resolve target (users.id or unique_user_id)
$user_id = aup_resolve_target_user_id($conn, $req);

// ✅ Validate user_id
if ($user_id <= 0) {
    echo json_encode([
        "status" => "error",
        "message" => "Valid user_id is required"
    ]);
    exit;
}

$actorAdminId = (int) ($_SESSION['user_id'] ?? 0);
$actorAdmin = $actorAdminId > 0 ? admin_staff_fetch($conn, $actorAdminId) : null;
$flutterActor = null;

// Flutter AM/SA/Admin country transfer / profile update
if ($actorAdmin === null && flutter_staff_bearer_ok()) {
    $actorApp = (int) ($req['actor_user_id'] ?? $req['admin_id'] ?? $req['sent_by_admin_id'] ?? 0);
    if ($actorApp > 0) {
        $flutterActor = flutter_staff_require_actor(
            $conn,
            ['actor_user_id' => $actorApp, 'admin_id' => $actorApp],
            ['manager', 'assistant_manager', 'super_admin', 'admin'],
            ''
        );
        $canProfile = flutter_staff_has_perm($flutterActor['staff_key'], 'user_management')
            || flutter_staff_has_perm($flutterActor['staff_key'], 'change_user_id');
        if (!$canProfile) {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'Permission denied']);
            exit;
        }
        flutter_staff_require_target_country(
            $conn,
            $flutterActor['country'],
            (string) ($req['target_user_id'] ?? $req['user_id'] ?? $user_id)
        );
        $user_id = aup_resolve_target_user_id($conn, $req);
        // Fake panel actor shape for downstream country transfer helper
        $actorAdmin = [
            'id' => (int) $flutterActor['user']['id'],
            'role' => $flutterActor['staff_key'] === 'assistant_manager'
                ? 'assistant_manager'
                : ($flutterActor['staff_key'] === 'manager'
                    ? 'manager'
                    : ($flutterActor['staff_key'] === 'super_admin' ? 'super_admin' : 'sub_admin')),
            'country' => $flutterActor['country'],
            'is_active' => 1,
        ];
        $actorAdminId = (int) $flutterActor['user']['id'];
    } else {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'actor_user_id (or admin_id) is required']);
        exit;
    }
}

if ($flutterActor === null && $actorAdmin === null) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

try {
    // ✅ Check if user exists
    $user_check = $conn->prepare("SELECT id, username, email, profile_url FROM users WHERE id = ?");
    $user_check->bind_param("i", $user_id);
    $user_check->execute();
    $user_result = $user_check->get_result();
    
    if ($user_result->num_rows === 0) {
        echo json_encode([
            "status" => "error", 
            "message" => "User not found"
        ]);
        exit;
    }

    if ($flutterActor === null && !admin_can_access_user($conn, $user_id)) {
        deny_admin_country_access();
    }

    if ($action === 'ban_profile_image') {
        $canModerateProfileImage = $flutterActor !== null
            || ($actorAdmin
                && (!isset($actorAdmin['is_active']) || (int) $actorAdmin['is_active'] === 1)
                && admin_staff_has_key($conn, $actorAdmin, 'user_management'));
        if (!$canModerateProfileImage) {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'Active admin with user management permission required']);
            exit;
        }

        $result = user_profile_ban_current(
            $conn,
            $user_id,
            $actorAdminId,
            trim((string) ($req['reason'] ?? ''))
        );
        echo json_encode([
            'status' => $result['ok'] ? 'success' : 'error',
            'message' => $result['message'],
            'data' => $result['ok'] ? [
                'ban_id' => $result['ban_id'],
                'sha256' => $result['sha256'],
                'fingerprint_type' => $result['fingerprint_type'],
                'affected_user_ids' => $result['affected_user_ids'],
            ] : null,
        ]);
        exit;
    }

    if ($action === 'unban_profile_image') {
        $canModerateProfileImage = $flutterActor !== null
            || ($actorAdmin
                && (!isset($actorAdmin['is_active']) || (int) $actorAdmin['is_active'] === 1)
                && admin_staff_has_key($conn, $actorAdmin, 'user_management'));
        if (!$canModerateProfileImage) {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'Active admin with user management permission required']);
            exit;
        }

        $result = user_profile_unban_user(
            $conn,
            $user_id,
            $actorAdminId
        );
        echo json_encode([
            'status' => $result['ok'] ? 'success' : 'error',
            'message' => $result['message'],
        ]);
        exit;
    }
    
    $current_user_data = $user_result->fetch_assoc();
    $current_username = $current_user_data['username'];
    $current_email = $current_user_data['email'];
    
    // ✅ Ensure user_coins record exists (BEFORE any action)
    $ensure_coins = $conn->prepare("
        INSERT IGNORE INTO user_coins (user_id, gold_coins, diamond_coins) 
        VALUES (?, 0.00, 0.00)
    ");
    $ensure_coins->bind_param("i", $user_id);
    $ensure_coins->execute();
    
    if ($action === 'get') {
        // ✅ GET USER PROFILE DATA
        $user_stmt = $conn->prepare("
            SELECT 
                u.*,
                COALESCE(uc.gold_coins, 0.00) as gold_coins,
                COALESCE(uc.diamond_coins, 0.00) as diamond_coins
            FROM users u
            LEFT JOIN user_coins uc ON u.id = uc.user_id
            WHERE u.id = ?
        ");
        $user_stmt->bind_param("i", $user_id);
        $user_stmt->execute();
        $user_result = $user_stmt->get_result();
        
        $user_data = $user_result->fetch_assoc();
        if ($user_data && !admin_staff_can_see_email($actorAdmin)) {
            $user_data['email'] = null;
            $user_data['gmail'] = null;
        }
        
        // ✅ Get user rooms count
        $rooms_stmt = $conn->prepare("
            SELECT 
                COUNT(*) as total_rooms,
                COALESCE(SUM(is_host), 0) as hosted_rooms
            FROM room_participants 
            WHERE user_id = ?
        ");
        $rooms_stmt->bind_param("i", $user_id);
        $rooms_stmt->execute();
        $rooms_data = $rooms_stmt->get_result()->fetch_assoc();
        
        echo json_encode([
            "status" => "success",
            "message" => "User profile retrieved successfully",
            "data" => [
                "profile" => $user_data,
                "statistics" => $rooms_data
            ]
        ]);
        
    } elseif ($action === 'update') {
        // ✅ UPDATE USER PROFILE
        $new_id = isset($req['id']) ? intval($req['id']) : 0;
        $name = $req['name'] ?? '';
        $email = $req['email'] ?? '';
        if ($actorAdmin && !admin_staff_can_see_email($actorAdmin)) {
            $email = ''; // Super Admin cannot view/change gmail
        }
        $phone = $req['phone'] ?? '';
        $country = trim((string) ($req['to_country'] ?? $req['country'] ?? ''));
        $admin_country_filter = admin_country_filter();
        // Super Admin / normal staff: country stays locked to their scope.
        // Assistant Manager + God: can transfer user flag to another country.
        if ($admin_country_filter !== null && !($actorAdmin && admin_staff_can_transfer_country($actorAdmin))) {
            $country = $admin_country_filter;
        }
        $gender = $req['gender'] ?? '';
        $dob = $req['dob'] ?? '';
        $username = $req['username'] ?? '';
        $host = array_key_exists('host', $req) ? intval($req['host']) : null;
        $merchant = array_key_exists('merchant', $req) ? intval($req['merchant']) : null;

        $profileUpload = null;
        if (isset($_FILES['profile_image']) && ($_FILES['profile_image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $canReplaceProfileImage = $flutterActor !== null
                || ($actorAdmin
                    && (!isset($actorAdmin['is_active']) || (int) $actorAdmin['is_active'] === 1)
                    && admin_staff_has_key($conn, $actorAdmin, 'user_management'));
            if (!$canReplaceProfileImage) {
                http_response_code(403);
                throw new Exception('Active admin with user management permission required');
            }
            $profileUpload = user_profile_store_upload($conn, $user_id, $_FILES['profile_image']);
            if (!$profileUpload['ok']) {
                throw new Exception($profileUpload['message']);
            }
        }
        
        // ✅ Start transaction for data consistency
        $conn->begin_transaction();
        
        try {
            // Internal database User ID is immutable. Vanity/public IDs must be assigned via Change Unique User ID.
            if ($new_id > 0 && $new_id != $user_id) {
                throw new Exception("Direct editing of internal database User ID is disabled. To set a vanity ID, use 'Change Unique User ID'.");
            }
            
            // ✅ Build dynamic update query for other fields
            $update_fields = [];
            $params = [];
            $types = "";
            
            if (!empty($name)) {
                $update_fields[] = "name = ?";
                $params[] = $name;
                $types .= "s";
            }
            
            if (!empty($email) && $email !== $current_email) {
                // Check email uniqueness (exclude current user)
                $email_check = $conn->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
                $email_check->bind_param("si", $email, $user_id);
                $email_check->execute();
                
                if ($email_check->get_result()->num_rows > 0) {
                    throw new Exception("Email '$email' already exists");
                }
                
                $update_fields[] = "email = ?";
                $params[] = $email;
                $types .= "s";
            } elseif (!empty($email) && $email === $current_email) {
                // If it hasn't changed, we don't need to update it
                // Or we can add it to update_fields anyway without checking uniqueness
                $update_fields[] = "email = ?";
                $params[] = $email;
                $types .= "s";
            }
            
            if (!empty($phone)) {
                $update_fields[] = "phone = ?";
                $params[] = $phone;
                $types .= "s";
            }
            
            if ($country !== '') {
                $country = aup_validate_am_country_transfer($conn, $user_id, $country, $actorAdmin, $flutterActor);
                $update_fields[] = "country = ?";
                $params[] = $country;
                $types .= "s";
            }
            
            if (!empty($gender)) {
                $update_fields[] = "gender = ?";
                $params[] = $gender;
                $types .= "s";
            }
            
            if (!empty($dob)) {
                $update_fields[] = "dob = ?";
                $params[] = $dob;
                $types .= "s";
            }
            
            if (!empty($username) && $username !== $current_username) {
                // Check username uniqueness (exclude current user)
                $username_check = $conn->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
                $username_check->bind_param("si", $username, $user_id);
                $username_check->execute();
                
                if ($username_check->get_result()->num_rows > 0) {
                    throw new Exception("Username '$username' already exists. Please choose a different username.");
                }
                
                $update_fields[] = "username = ?";
                $params[] = $username;
                $types .= "s";
            } elseif (!empty($username) && $username === $current_username) {
                $update_fields[] = "username = ?";
                $params[] = $username;
                $types .= "s";
            }
            
            if ($host !== null) {
                $update_fields[] = "host = ?";
                $params[] = $host;
                $types .= "i";
            }
            
            if ($merchant !== null) {
                $update_fields[] = "merchant = ?";
                $params[] = $merchant;
                $types .= "i";
            }

            if ($profileUpload !== null) {
                $update_fields[] = "profile_url = ?";
                $params[] = $profileUpload['path'];
                $types .= "s";
            }
            
            // Only update other fields if there are changes
            if (!empty($update_fields)) {
                // Add updated_at field
                $update_fields[] = "updated_at = NOW()";
                
                $params[] = $user_id;
                $types .= "i";
                
                $update_sql = "UPDATE users SET " . implode(", ", $update_fields) . " WHERE id = ?";
                $update_stmt = $conn->prepare($update_sql);
                $update_stmt->bind_param($types, ...$params);
                
                if (!$update_stmt->execute()) {
                    // More detailed error message
                    if (strpos($update_stmt->error, 'Duplicate entry') !== false) {
                        throw new Exception("Duplicate entry found. This username or email may already exist.");
                    }
                    throw new Exception("Failed to update user profile: " . $update_stmt->error);
                }
            }
            
            // ✅ Commit transaction
            if ($profileUpload !== null && !user_profile_admin_log(
                $conn,
                $actorAdminId,
                'replace_user_profile_image',
                $user_id,
                ['path' => $current_user_data['profile_url'] ?? null],
                ['path' => $profileUpload['path'], 'sha256' => $profileUpload['sha256']]
            )) {
                throw new Exception('Failed to record profile picture audit log');
            }

            $conn->commit();
            
            // ✅ Get updated user data
            $get_user = $conn->prepare("
                SELECT 
                    u.*,
                    COALESCE(uc.gold_coins, 0.00) as gold_coins,
                    COALESCE(uc.diamond_coins, 0.00) as diamond_coins
                FROM users u
                LEFT JOIN user_coins uc ON u.id = uc.user_id
                WHERE u.id = ?
            ");
            $get_user->bind_param("i", $user_id);
            $get_user->execute();
            $updated_user = $get_user->get_result()->fetch_assoc();
            
            echo json_encode([
                "status" => "success",
                "message" => "User profile updated successfully" . ($new_id > 0 ? " (ID changed from $user_id to $new_id)" : ""),
                "data" => $updated_user
            ]);
            
        } catch (Exception $e) {
            // ✅ Rollback transaction on error
            $conn->rollback();
            if ($profileUpload !== null && !empty($profileUpload['absolute_path'])) {
                @unlink($profileUpload['absolute_path']);
            }
            throw $e;
        }
    } else {
        echo json_encode([
            "status" => "error", 
            "message" => "Invalid action. Use: get, update, ban_profile_image, or unban_profile_image"
        ]);
    }
    
} catch (Throwable $e) {
    echo json_encode([
        "status" => "error", 
        "message" => "Request failed: " . $e->getMessage()
    ]);
}
} catch (Throwable $e) {
    http_response_code(200);
    echo json_encode(["status" => "error", "message" => "Request failed: " . $e->getMessage()]);
}
?>
