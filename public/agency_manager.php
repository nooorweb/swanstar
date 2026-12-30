<?php
/**
 * ENHANCED AGENCY MANAGEMENT API
 * Complete agency management system with CRUD operations, member management, and user management
 * Endpoint: agency_manager.php
 * Method: POST
 * 
 */

include 'config.php';
// Optional: config.php already sends portal CORS. A hard require 500s the
// whole Agency Centre if this file was not deployed with the script.
$agencyCorsHelper = __DIR__ . '/api_portal_cors_helper.php';
if (is_file($agencyCorsHelper)) {
    require_once $agencyCorsHelper;
}
require_once __DIR__ . '/db_connection_helper.php';
if (function_exists('ensure_db_connection')) {
    $conn = ensure_db_connection();
}
require_once __DIR__ . '/agency_country_helper.php';
require_once __DIR__ . '/admin_staff_access_helper.php';
require_once __DIR__ . '/flutter_staff_helper.php';
require_once __DIR__ . '/agency_list_stats_helper.php';
require_once __DIR__ . '/agency_salary_helper.php';
require_once __DIR__ . '/api_cache_helper.php';
require_once __DIR__ . '/agency_approval_helper.php';
require_once __DIR__ . '/agency_user_info_helper.php';
agency_country_ensure_schema($conn);
agency_approval_ensure_schema($conn);
agency_salary_ensure_schema($conn);

/**
 * Code expects bd_agencies as BD↔agency junction (bd_id, agency_id).
 * Some DBs still have an unused entity-shaped table (agency_name, owner_user_id).
 * Migrate safely when empty / wrong columns so Transfer does not fail.
 */
function agency_ensure_bd_agencies_junction(mysqli $conn): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    $cols = [];
    $res = @$conn->query('SHOW COLUMNS FROM bd_agencies');
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $cols[strtolower((string) $row['Field'])] = true;
        }
    }

    $isJunction = isset($cols['bd_id']) && isset($cols['agency_id']);
    if ($isJunction) {
        return;
    }

    $count = 0;
    $cntRes = @$conn->query('SELECT COUNT(*) AS c FROM bd_agencies');
    if ($cntRes && ($row = $cntRes->fetch_assoc())) {
        $count = (int) ($row['c'] ?? 0);
    }

    if ($res && $count > 0) {
        // Preserve unexpected data under a legacy name, then create junction table.
        @$conn->query('RENAME TABLE bd_agencies TO bd_agencies_legacy_entity');
    } elseif ($res) {
        @$conn->query('DROP TABLE bd_agencies');
    }

    $conn->query("
        CREATE TABLE IF NOT EXISTS bd_agencies (
            id INT NOT NULL AUTO_INCREMENT,
            bd_id INT NOT NULL,
            agency_id INT NOT NULL,
            assigned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uk_bd_agency (bd_id, agency_id),
            KEY idx_agency_id (agency_id),
            KEY idx_bd_id (bd_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
}

agency_ensure_bd_agencies_junction($conn);

/**
 * Resolve / create BD developer row and link agency into bd_agencies.
 * Fixes BD panel showing 0 when create only set created_by_admin_id / created_by_role.
 */
function agency_link_to_bd(mysqli $conn, int $agencyId, int $createdByUserId, string $createdByRole = '', int $explicitBdId = 0): int
{
    if ($agencyId <= 0 && $explicitBdId <= 0 && $createdByUserId <= 0) {
        return 0;
    }
    agency_ensure_bd_agencies_junction($conn);
    $bdId = $explicitBdId > 0 ? $explicitBdId : 0;
    $role = strtolower(trim($createdByRole));
    $role = str_replace(['-', ' '], '_', $role);
    if (function_exists('agency_approval_staff_role_key')) {
        $role = agency_approval_staff_role_key($role);
    }
    $isBdRole = ($role === 'bd' || $role === 'business_developer' || strpos($role, 'bd') === 0);

    // Only attach under BD when this create/transfer is under the BD hat.
    // Multi-role staff must not leak Manager/Admin agencies into bd_agencies.
    if (!$isBdRole && $explicitBdId <= 0) {
        return 0;
    }

    if ($bdId <= 0 && $createdByUserId > 0 && $isBdRole) {
        $stmt = $conn->prepare('SELECT id FROM bd_developers WHERE is_bd = 1 AND (id = ? OR user_id = ?) LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('ii', $createdByUserId, $createdByUserId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            $bdId = (int) ($row['id'] ?? 0);
        }
    }
    if ($bdId <= 0 && $createdByUserId > 0 && $isBdRole) {
        @$conn->query(
            'INSERT INTO bd_developers (user_id, is_bd, created_at) VALUES ('
            . (int) $createdByUserId . ', 1, NOW())'
        );
        $stmt = $conn->prepare('SELECT id FROM bd_developers WHERE is_bd = 1 AND user_id = ? LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('i', $createdByUserId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            $bdId = (int) ($row['id'] ?? 0);
        }
    }
    if ($bdId <= 0 || $agencyId <= 0) {
        return $bdId;
    }
    $assign = $conn->prepare(
        'INSERT INTO bd_agencies (bd_id, agency_id) VALUES (?, ?) ON DUPLICATE KEY UPDATE bd_id = bd_id'
    );
    if ($assign) {
        $assign->bind_param('ii', $bdId, $agencyId);
        @$assign->execute();
        $assign->close();
    }
    return $bdId;
}

/** Safe backfill: BD-created agencies → bd_agencies (+ missing bd_developers rows). */
function agency_backfill_bd_agency_links(mysqli $conn): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    agency_ensure_bd_agencies_junction($conn);

    $res = @$conn->query("
        SELECT DISTINCT a.created_by_admin_id AS uid
        FROM agencies a
        WHERE a.created_by_admin_id > 0
          AND LOWER(TRIM(IFNULL(a.created_by_role, ''))) LIKE 'bd%'
          AND NOT EXISTS (
              SELECT 1 FROM bd_developers bd WHERE bd.user_id = a.created_by_admin_id AND bd.is_bd = 1
          )
    ");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $uid = (int) ($row['uid'] ?? 0);
            if ($uid > 0) {
                @$conn->query(
                    'INSERT INTO bd_developers (user_id, is_bd, created_at) VALUES (' . $uid . ', 1, NOW())'
                );
            }
        }
    }
    @$conn->query("
        INSERT IGNORE INTO bd_agencies (bd_id, agency_id)
        SELECT bd.id, a.id
        FROM agencies a
        INNER JOIN bd_developers bd ON bd.user_id = a.created_by_admin_id AND bd.is_bd = 1
        WHERE LOWER(TRIM(IFNULL(a.created_by_role, ''))) LIKE 'bd%'
    ");
}

header('Content-Type: application/json; charset=utf-8');
if (function_exists('ob_get_level') && ob_get_level() === 0) {
    ob_start();
}

$jsonInput = json_decode(file_get_contents('php://input'), true);
if (is_array($jsonInput)) {
    foreach ($jsonInput as $k => $v) {
        if (!isset($_POST[$k])) {
            $_POST[$k] = $v;
        }
    }
}

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

function ensure_agency_creator_column(mysqli $conn): void {
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    $res = @$conn->query("SHOW COLUMNS FROM agencies LIKE 'created_by_admin_id'");
    if (!$res || $res->num_rows === 0) {
        @$conn->query("ALTER TABLE agencies ADD COLUMN created_by_admin_id INT NULL AFTER user_id");
    }
    $roleCol = @$conn->query("SHOW COLUMNS FROM agencies LIKE 'created_by_role'");
    if (!$roleCol || $roleCol->num_rows === 0) {
        @$conn->query("ALTER TABLE agencies ADD COLUMN created_by_role VARCHAR(64) NULL AFTER created_by_admin_id");
    }
}

ensure_agency_creator_column($conn);

if (!function_exists('agency_role_aliases')) {
    function agency_role_aliases(string $role): array
    {
        $canonical = function_exists('agency_approval_staff_role_key')
            ? agency_approval_staff_role_key($role)
            : strtolower(trim($role));
        switch ($canonical) {
            case 'manager':
                return ['manager', 'mgr', 'general_manager', 'generalmanager'];
            case 'assistant_manager':
                return ['assistant_manager', 'assistantmanager', 'assistant', 'am'];
            case 'super_admin':
                return ['super_admin', 'superadmin'];
            case 'admin':
                return ['admin', 'sub_admin', 'subadmin', 'subadminuser', 'countryhead'];
            case 'bd':
                return ['bd', 'business_developer', 'bdadmin'];
            default:
                return array_filter([$canonical, $role]);
        }
    }
}

if (!function_exists('agency_panel_role_limited')) {
    function agency_panel_role_limited(?array $actor): bool
    {
        if (!$actor || !function_exists('admin_staff_role')) {
            return false;
        }
        return in_array(admin_staff_role($actor), ['bd', 'sub_admin'], true);
    }
}

if (!function_exists('agency_creator_owns_row')) {
    function agency_creator_owns_row(mysqli $conn, int $agencyId, int $creatorId, string $role): bool
    {
        if ($agencyId <= 0 || $creatorId <= 0 || $role === '') {
            return false;
        }
        if (function_exists('agency_approval_staff_role_key')) {
            $role = agency_approval_staff_role_key($role);
        }
        $aliases = function_exists('agency_role_aliases') ? agency_role_aliases($role) : [$role];
        $aliases = array_values(array_unique(array_filter(array_map(static function ($alias) {
            return strtolower(trim((string) $alias));
        }, $aliases))));
        if ($aliases === []) {
            return false;
        }
        $in = implode(',', array_fill(0, count($aliases), '?'));
        $sql = "SELECT 1 FROM agencies WHERE id = ? AND created_by_admin_id = ? AND LOWER(TRIM(IFNULL(created_by_role, ''))) IN ($in) LIMIT 1";
        $st = $conn->prepare($sql);
        if (!$st) {
            return false;
        }
        $types = 'ii' . str_repeat('s', count($aliases));
        $params = array_merge([$agencyId, $creatorId], $aliases);
        $st->bind_param($types, ...$params);
        $st->execute();
        $ok = (bool) $st->get_result()->fetch_row();
        $st->close();
        return $ok;
    }
}

function agency_resolve_creator_role(?array $flutterAgencyActor, array $req = []): string
{
    foreach (['created_by_role', 'actor_role', 'staff_key'] as $k) {
        if (isset($req[$k]) && is_string($req[$k])) {
            $role = strtolower(trim($req[$k]));
            if ($role !== '') {
                return function_exists('agency_approval_staff_role_key')
                    ? agency_approval_staff_role_key($role)
                    : $role;
            }
        }
    }
    if (is_array($flutterAgencyActor) && !empty($flutterAgencyActor['staff_key'])) {
        $role = strtolower(trim((string) $flutterAgencyActor['staff_key']));
        if ($role !== '') {
            return function_exists('agency_approval_staff_role_key')
                ? agency_approval_staff_role_key($role)
                : $role;
        }
    }

    return '';
}

/** BD hat: posted role normalizes to bd, or this user actually holds the BD role. */
function agency_actor_is_bd(mysqli $conn, int $actorId, array $req = []): bool
{
    foreach (['created_by_role', 'actor_role', 'staff_key'] as $k) {
        $raw = '';
        if (isset($req[$k]) && is_string($req[$k])) {
            $raw = $req[$k];
        } elseif (isset($_POST[$k]) && is_string($_POST[$k])) {
            $raw = $_POST[$k];
        }
        $role = strtolower(trim($raw));
        if ($role === '') {
            continue;
        }
        if (function_exists('agency_approval_staff_role_key')) {
            $role = agency_approval_staff_role_key($role);
        }
        if ($role === 'bd') {
            return true;
        }
    }
    if ($actorId > 0 && function_exists('flutter_staff_role_keys')) {
        foreach (flutter_staff_role_keys($conn, $actorId) as $key) {
            $key = strtolower(trim((string) $key));
            if (function_exists('agency_approval_staff_role_key')) {
                $key = agency_approval_staff_role_key($key);
            }
            if ($key === 'bd') {
                return true;
            }
        }
    }
    return false;
}

function agency_resolve_staff_id(mysqli $conn, $raw): int
{
    $raw = trim((string) $raw);
    if ($raw === '' || $raw === '0') {
        return 0;
    }
    // Numeric values are internal users.id (or a stored created_by_admin_id).
    // Do not remap "1" via unique_user_id — that belongs to a different user.
    if (ctype_digit($raw)) {
        return (int) $raw;
    }
    if (function_exists('flutter_staff_resolve_user_id')) {
        $id = flutter_staff_resolve_user_id($conn, $raw);
        if ($id > 0) {
            return $id;
        }
    }
    return 0;
}

/** Staff who created the agency — never the agency owner unless they are also staff. */
function agency_posted_creator_id(mysqli $conn, bool $allowUserIdAsStaff): int
{
    foreach (['created_by_admin_id', 'created_by', 'actor_user_id', 'admin_id', 'staff_user_id', 'super_admin_user_id'] as $k) {
        if (!isset($_POST[$k])) {
            continue;
        }
        $id = agency_resolve_staff_id($conn, $_POST[$k]);
        if ($id > 0) {
            return $id;
        }
    }
    if ($allowUserIdAsStaff && isset($_POST['user_id'])) {
        $id = agency_resolve_staff_id($conn, $_POST['user_id']);
        if ($id > 0 && function_exists('flutter_staff_role_keys') && flutter_staff_role_keys($conn, $id) !== []) {
            return $id;
        }
    }
    return 0;
}

// ✅ Input validation
$action = $_POST['action'] ?? $_GET['action'] ?? ''; // 'create', 'update', 'delete', 'get', 'get_all', 'add_member', 'remove_member', 'get_members', 'get_all_users', 'get_user', 'get_stats'
$agencyReq = array_merge($_GET, $_POST);
$agency_id = isset($_POST['agency_id']) ? intval($_POST['agency_id']) : null;
$user_id = isset($_POST['user_id']) ? intval($_POST['user_id']) : null;

if (empty($agency_id) && !empty($user_id) && isset($conn)) {
    $owner_check = $conn->prepare("SELECT id FROM agencies WHERE user_id = ?");
    $owner_check->bind_param("i", $user_id);
    $owner_check->execute();
    $owner_res = $owner_check->get_result();
    if ($owner_row = $owner_res->fetch_assoc()) {
        $agency_id = (int)$owner_row['id'];
    } else {
        $member_check = $conn->prepare("SELECT agency_id FROM agency_members WHERE user_id = ?");
        $member_check->bind_param("i", $user_id);
        $member_check->execute();
        $member_res = $member_check->get_result();
        if ($member_row = $member_res->fetch_assoc()) {
            $agency_id = (int)$member_row['agency_id'];
        }
    }
}

$agency_name = $_POST['agency_name'] ?? '';
$member_user_id = isset($_POST['member_user_id']) ? intval($_POST['member_user_id']) : null;
$bd_user_id = isset($_POST['bd_user_id']) ? intval($_POST['bd_user_id']) : null;
$bd_id = isset($_POST['bd_id']) ? intval($_POST['bd_id']) : null;
$bd_voice_agency_id = isset($_POST['bd_agency_id'])
    ? intval($_POST['bd_agency_id'])
    : (isset($_POST['bd_voice_agency_id']) ? intval($_POST['bd_voice_agency_id']) : null);
$bd_voice_agency_code = trim($_POST['bd_voice_agency_code'] ?? ($_POST['bd_agency_code'] ?? ''));
$agency_country = agency_country_normalize($_POST['country'] ?? $_POST['location'] ?? '');

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}
$agencyActorId = (int) ($_SESSION['user_id'] ?? 0);
$agencyActor = $agencyActorId > 0 ? admin_staff_fetch($conn, $agencyActorId) : null;
// Admin UI on swanstarvoice.online cannot share PHP session cookies with swanstarvoice.online
// (cross-site SameSite). Accept posted admin id when Origin is a known portal host.
if (!$agencyActor) {
    $corsOrigin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
    $corsHost = strtolower((string) (parse_url($corsOrigin, PHP_URL_HOST) ?? ''));
    $portalHost = $corsHost === 'swanstarvoice.online'
        || str_ends_with($corsHost, '.swanstarvoice.online')
        || $corsHost === 'swanstarvoice.online'
        || str_ends_with($corsHost, '.swanstarvoice.online')
        || $corsHost === 'swanstarvoice.online'
        || str_ends_with($corsHost, '.swanstarvoice.online');
    if ($portalHost) {
        $postedAdminId = agency_posted_creator_id($conn, false);
        if ($postedAdminId > 0) {
            $postedAdmin = admin_staff_fetch($conn, $postedAdminId);
            if ($postedAdmin) {
                $agencyActor = $postedAdmin;
                $agencyActorId = $postedAdminId;
            }
        }
    }
}
$flutterAgencyActor = null;
if (!$agencyActor && flutter_staff_bearer_ok()) {
    $req = array_merge($_GET, $_POST);
    $agencyReq = array_merge($agencyReq, $req);
    $req['actor_user_id'] = (int) ($req['actor_user_id'] ?? $req['admin_id'] ?? $req['super_admin_user_id'] ?? $req['staff_user_id'] ?? 0);
    if ((int) $req['actor_user_id'] <= 0) {
        $fromCreator = agency_posted_creator_id($conn, false);
        if ($fromCreator > 0) {
            // Include get_all so actor + hat resolve for role-isolated lists.
            $req['actor_user_id'] = $fromCreator;
        }
    }
    if ((int) $req['actor_user_id'] <= 0 && (int) ($req['user_id'] ?? 0) > 0 && empty($req['agency_name'])) {
        $req['actor_user_id'] = (int) $req['user_id'];
    }
    if ((int) ($req['actor_user_id'] ?? 0) > 0 || (int) ($req['admin_id'] ?? 0) > 0) {
        $flutterAgencyActor = flutter_staff_require_actor($conn, $req, ['manager', 'super_admin', 'admin', 'assistant_manager', 'bd'], '');
        $scopeCountry = trim((string) ($flutterAgencyActor['country'] ?? ''));
        if ($scopeCountry !== '' && strcasecmp($scopeCountry, 'Global') !== 0) {
            if (in_array($action, ['create', 'create_under_bd', 'update'], true)) {
                $agency_country = $scopeCountry;
            }
            $ownerId = (int) ($user_id ?? 0);
            if ($ownerId > 0) {
                flutter_staff_require_target_country($conn, $scopeCountry, $ownerId);
            }
        }
    }
}
if ($agencyActor && admin_staff_is_country_super($agencyActor)) {
    $scopeCountry = admin_staff_country($agencyActor);
    if ($scopeCountry !== null) {
        if (in_array($action, ['create', 'create_under_bd', 'update'], true)) {
            $agency_country = $scopeCountry;
        }
        if ($user_id > 0 && !admin_staff_user_in_scope($conn, $agencyActor, $user_id)) {
            echo json_encode(['status' => 'error', 'message' => 'Access denied for this country']);
            exit;
        }
    }
}

// ✅ Validate required action
if (empty($action)) {
    echo json_encode([
        "status" => "error", 
        "message" => "Action parameter is required"
    ]);
    exit;
}

// ✅ Validate action types
$valid_actions = [
    'create', 'create_under_bd', 'create_bulk', 'update', 'delete', 'get', 'get_all', 
    'add_member', 'remove_member', 'get_members', 
    'get_all_users', 'get_user', 'confirm_user', 'check_user', 'get_stats', 'get_agencies_report', 'transfer_under', 'transfer_under_bulk',
    'get_pending_creations', 'approve_agency_creation', 'reject_agency_creation', 'get_pending_agency',
    'preview_agent_commission', 'collect_agent_commission'
];

if (in_array($action, ['preview_agent_commission', 'collect_agent_commission'], true)) {
    if (!agency_commission_is_enabled($conn)) {
        echo json_encode([
            "status" => "error",
            "message" => "Commission collection is off",
            "enabled" => false
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

if (!in_array($action, $valid_actions)) {
    echo json_encode([
        "status" => "error", 
        "message" => "Invalid action. Use: " . implode(', ', $valid_actions)
    ]);
    exit;
}

/**
 * Generate unique 8-digit agency code
 */
function agency_resolve_owner_id(mysqli $conn, $ref): int
{
    $raw = trim((string) $ref);
    if ($raw === '') {
        return 0;
    }

    // Prefer indexed single-column lookups (OR on large users table is slow).
    if (ctype_digit($raw)) {
        $id = (int) $raw;
        if ($id > 0) {
            $stmt = $conn->prepare('SELECT id FROM users WHERE id = ? LIMIT 1');
            if ($stmt) {
                $stmt->bind_param('i', $id);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($row) {
                    return (int) $row['id'];
                }
            }
        }
        $stmt = $conn->prepare('SELECT id FROM users WHERE unique_user_id = ? LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('s', $raw);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($row) {
                return (int) $row['id'];
            }
        }
        $stmt = $conn->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('s', $raw);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($row) {
                return (int) $row['id'];
            }
        }
        return 0;
    }

    $stmt = $conn->prepare('SELECT id FROM users WHERE unique_user_id = ? LIMIT 1');
    if ($stmt) {
        $stmt->bind_param('s', $raw);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($row) {
            return (int) $row['id'];
        }
    }
    $stmt = $conn->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
    if (!$stmt) {
        return 0;
    }
    $stmt->bind_param('s', $raw);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ? (int) $row['id'] : 0;
}

function agency_posted_country_is_all($raw): bool
{
    $c = strtolower(trim((string) $raw));
    $c = str_replace(['_', '-'], ' ', $c);
    // Empty = "not provided" (use actor ownership / country), NOT "dump every agency".
    return $c === 'all' || $c === '*' || $c === 'all countries' || $c === 'allcountries';
}

/**
 * Confirm target user before creating an agency.
 * actor_user_id = Super Admin / Manager login
 * user_id = host who will OWN the agency (not the Super Admin)
 *
 * @return array{ok:bool,message:string,data:?array}
 */
function agency_confirm_target_user(mysqli $conn, $ref, int $actorId = 0, array $actorReq = []): array
{
    $raw = trim((string) $ref);
    $userId = agency_resolve_owner_id($conn, $raw);
    if ($userId <= 0) {
        return ['ok' => false, 'message' => 'User not found: ' . ($raw !== '' ? $raw : 'empty'), 'data' => null];
    }

    $stmt = $conn->prepare(
        'SELECT id, username, name, unique_user_id, email, country, profile_url
         FROM users WHERE id = ? LIMIT 1'
    );
    if (!$stmt) {
        return ['ok' => false, 'message' => 'Database error', 'data' => null];
    }
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$user) {
        return ['ok' => false, 'message' => 'User not found', 'data' => null];
    }

    $agencyId = 0;
    $agencyName = '';
    $ag = $conn->prepare('SELECT id, agency_name FROM agencies WHERE user_id = ? LIMIT 1');
    if ($ag) {
        $ag->bind_param('i', $userId);
        $ag->execute();
        $row = $ag->get_result()->fetch_assoc();
        $ag->close();
        if ($row) {
            $agencyId = (int) ($row['id'] ?? 0);
            $agencyName = (string) ($row['agency_name'] ?? '');
        }
    }

    $pendingReq = function_exists('agency_approval_find_pending') ? agency_approval_find_pending($conn, $userId) : null;
    $hasPending = is_array($pendingReq);

    // Role-key lookup only when the target is the actor, so other confirms stay fast.
    $isSelf = $actorId > 0 && $actorId === $userId;
    $allowSelf = $isSelf && agency_actor_is_bd($conn, $actorId, $actorReq);
    $hasAgency = $agencyId > 0;
    $canAssign = !$hasAgency && !$hasPending && (!$isSelf || $allowSelf);

    $message = 'Confirm: agency will be created on this user (owner ID ' . $userId . ')';
    if ($allowSelf && !$hasAgency && !$hasPending) {
        $message = 'Agency will be created on your own ID under the BD role.';
    } elseif ($isSelf && !$allowSelf) {
        $message = 'This is your own Super Admin / staff ID. Put the HOST user ID — agency is given to that user, not to you.';
    } elseif ($hasAgency) {
        $message = 'This user already has an agency: ' . ($agencyName !== '' ? $agencyName : ('#' . $agencyId));
    } elseif ($hasPending) {
        $message = 'This user already has a pending agency approval: ' . (string) ($pendingReq['agency_name'] ?? '');
    }

    return [
        'ok' => $canAssign,
        'message' => $message,
        'data' => [
            'can_assign' => $canAssign,
            'already_has_agency' => $hasAgency,
            'already_has_pending' => $hasPending,
            'pending_request_id' => $hasPending ? (int) ($pendingReq['id'] ?? 0) : null,
            'is_self' => $isSelf,
            'allow_self' => $allowSelf,
            'is_staff' => false,
            'staff_keys' => [],
            'agency_id' => $agencyId > 0 ? $agencyId : null,
            'agency_name' => $agencyName !== '' ? $agencyName : null,
            'owner_user_id' => $userId,
            'actor_user_id' => $actorId > 0 ? $actorId : null,
            'user' => [
                'id' => (int) $user['id'],
                'username' => (string) ($user['username'] ?? ''),
                'name' => (string) ($user['name'] ?? ''),
                'unique_user_id' => (string) ($user['unique_user_id'] ?? ''),
                'email' => (string) ($user['email'] ?? ''),
                'country' => (string) ($user['country'] ?? ''),
                'profile_url' => (string) ($user['profile_url'] ?? ''),
            ],
        ],
    ];
}

/**
 * @return array{ok:bool,message:string,data:?array}
 */
function agency_create_one(mysqli $conn, array $opts): array
{
    $ref = trim((string) ($opts['user_id'] ?? ''));
    $user_id = agency_resolve_owner_id($conn, $opts['user_id'] ?? 0);
    $agency_name = trim((string) ($opts['agency_name'] ?? ''));
    $agency_country = agency_country_normalize((string) ($opts['country'] ?? 'Global'));
    $logo_url = $opts['logo_url'] ?? '';
    if (!is_string($logo_url) || $logo_url === '' || !filter_var($logo_url, FILTER_VALIDATE_URL)) {
        $logo_url = '';
    }
    $created_by = (int) ($opts['created_by'] ?? 0);
    $created_by_role = strtolower(trim((string) ($opts['created_by_role'] ?? '')));
    if (function_exists('agency_approval_staff_role_key') && $created_by_role !== '') {
        $created_by_role = agency_approval_staff_role_key($created_by_role);
    }
    // Only infer role when none was provided (admin panel). Never overwrite an explicit hat.
    if ($created_by_role === '' && function_exists('agency_approval_infer_role')) {
        $created_by_role = agency_approval_infer_role($conn, $created_by, '');
    }

    if ($agency_name === '') {
        return ['ok' => false, 'message' => 'Agency name required', 'data' => null];
    }
    if ($user_id <= 0) {
        return ['ok' => false, 'message' => 'User not found: ' . ($ref !== '' ? $ref : 'empty'), 'data' => null];
    }

    $check_agency = $conn->prepare('SELECT id FROM agencies WHERE user_id = ? LIMIT 1');
    $check_agency->bind_param('i', $user_id);
    $check_agency->execute();
    if ($check_agency->get_result()->num_rows > 0) {
        $check_agency->close();
        return ['ok' => false, 'message' => 'User ' . $ref . ' already has an agency', 'data' => null];
    }
    $check_agency->close();

    // Admin panel create is instant. Owner still gets a private Super Assistant notice.
    $panelDirect = !empty($opts['finalize']) || !empty($opts['from_panel']);
    if (!$panelDirect) {
        return agency_queue_owner_approval($conn, [
            'user_id' => $user_id,
            'agency_name' => $agency_name,
            'country' => $agency_country,
            'logo_url' => $logo_url,
            'created_by' => $created_by,
            'created_by_role' => $created_by_role,
            'bd_id' => $opts['bd_id'] ?? 0,
            'bd_voice_id' => $opts['bd_voice_id'] ?? 0,
            'category' => $opts['category'] ?? '',
            'agency_code' => $opts['agency_code'] ?? '',
            'from_panel' => false,
        ]);
    }

    $created = agency_insert_approved_row($conn, [
        'user_id' => $user_id,
        'agency_name' => $agency_name,
        'country' => $agency_country,
        'logo_url' => $logo_url,
        'created_by' => $created_by,
        'created_by_role' => $created_by_role,
        'bd_id' => $opts['bd_id'] ?? 0,
        'bd_voice_id' => $opts['bd_voice_id'] ?? 0,
        'category' => $opts['category'] ?? '',
        'agency_code' => $opts['agency_code'] ?? '',
    ]);
    if (!empty($created['ok']) && (int) ($created['data']['id'] ?? 0) > 0 && function_exists('agency_approval_notify')) {
        $row = [
            'agency_name' => $agency_name,
            'agency_code' => (string) ($created['data']['agency_code'] ?? ''),
            'owner_user_id' => $user_id,
            'user_id' => $user_id,
            'created_by_role' => $created_by_role,
            'category' => (string) ($opts['category'] ?? ''),
            'id' => (int) $created['data']['id'],
            'agency_id' => (int) $created['data']['id'],
        ];
        $success = function_exists('agency_approval_success_copy')
            ? agency_approval_success_copy($row)
            : ['title' => 'Agency Created Successfully!', 'content' => 'Your agency has been created.'];
        $meta = function_exists('agency_approval_shared_fields')
            ? agency_approval_shared_fields($row, 'agency_created', $success)
            : [];
        $meta['notice_type'] = 'agency_created';
        $meta['agency_id'] = (int) $created['data']['id'];
        $meta['owner_user_id'] = $user_id;
        $meta['status'] = 'approved';
        agency_approval_notify($conn, $user_id, 'agency_created', $success['title'], $success['content'], $meta);
    }
    return $created;
}

function generateUniqueAgencyCode($conn) {
    agency_approval_ensure_schema($conn);
    do {
        $code = str_pad(rand(0, 99999999), 8, '0', STR_PAD_LEFT);
        $taken = false;
        $check = $conn->prepare("SELECT id FROM agencies WHERE agency_code = ?");
        if ($check) {
            $check->bind_param("s", $code);
            $check->execute();
            $taken = $check->get_result()->num_rows > 0;
            $check->close();
        }
        if (!$taken) {
            $pending = $conn->prepare("SELECT id FROM agency_creation_requests WHERE agency_code = ? AND status IN ('pending','pending_owner','pending_admin')");
            if ($pending) {
                $pending->bind_param("s", $code);
                $pending->execute();
                $taken = $pending->get_result()->num_rows > 0;
                $pending->close();
            }
        }
    } while ($taken);
    return $code;
}

function agency_normalize_transfer_role(string $role): string
{
    $role = strtolower(trim($role));
    $allowed = ['assistant_manager', 'manager', 'admin', 'super_admin', 'bd'];
    return in_array($role, $allowed, true) ? $role : '';
}

function agency_resolve_bd_developer_id(mysqli $conn, int $targetId): int
{
    if ($targetId <= 0) {
        return 0;
    }
    $stmt = $conn->prepare("SELECT id FROM bd_developers WHERE is_bd = 1 AND (id = ? OR user_id = ?) LIMIT 1");
    if (!$stmt) {
        return 0;
    }
    $stmt->bind_param('ii', $targetId, $targetId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return (int) ($row['id'] ?? 0);
}

/**
 * Transfer one agency under target staff/role. Caller owns the transaction.
 */
function agency_transfer_under_one(mysqli $conn, int $agencyId, int $targetStaffId, string $targetRole): void
{
    if ($agencyId <= 0 || $targetStaffId <= 0 || $targetRole === '') {
        throw new InvalidArgumentException('agency_id, target_staff_id, and valid target_role are required');
    }

    agency_ensure_bd_agencies_junction($conn);

    $clearBd = $conn->prepare('DELETE FROM bd_agencies WHERE agency_id = ?');
    if ($clearBd) {
        $clearBd->bind_param('i', $agencyId);
        $clearBd->execute();
        $clearBd->close();
    }

    $clearBdVoice = $conn->prepare('DELETE FROM bd_voice_agency_agencies WHERE agency_id = ?');
    if ($clearBdVoice) {
        $clearBdVoice->bind_param('i', $agencyId);
        $clearBdVoice->execute();
        $clearBdVoice->close();
    }

    if ($targetRole === 'bd') {
        $bdDeveloperId = agency_resolve_bd_developer_id($conn, $targetStaffId);
        if ($bdDeveloperId > 0) {
            $assignBd = $conn->prepare('INSERT INTO bd_agencies (bd_id, agency_id) VALUES (?, ?) ON DUPLICATE KEY UPDATE assigned_at = assigned_at');
            if ($assignBd) {
                $assignBd->bind_param('ii', $bdDeveloperId, $agencyId);
                $assignBd->execute();
                $assignBd->close();
            }
        }
    }

    $transferStmt = $conn->prepare('
        UPDATE agencies
        SET created_by_admin_id = ?, created_by_role = ?, updated_at = NOW()
        WHERE id = ?
    ');
    if (!$transferStmt) {
        throw new RuntimeException('Failed to prepare agency transfer');
    }
    $transferStmt->bind_param('isi', $targetStaffId, $targetRole, $agencyId);
    if (!$transferStmt->execute()) {
        throw new RuntimeException('Failed to transfer agency #' . $agencyId);
    }
    if ($transferStmt->affected_rows < 0) {
        throw new RuntimeException('Failed to transfer agency #' . $agencyId);
    }
    $transferStmt->close();
}

function agency_list_countries(mysqli $conn): array
{
    $out = [];
    $res = $conn->query("SELECT DISTINCT country FROM agencies WHERE country IS NOT NULL AND TRIM(country) <> '' ORDER BY country ASC");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $c = trim((string) ($row['country'] ?? ''));
            if ($c !== '') {
                $out[] = $c;
            }
        }
    }
    return $out;
}

/**
 * Check if user is agency owner
 */
function isAgencyOwner($conn, $agency_id, $user_id) {
    $check = $conn->prepare("
        SELECT a.id FROM agencies a
        LEFT JOIN users u ON (u.id = a.user_id OR u.unique_user_id = CAST(a.user_id AS CHAR) COLLATE utf8mb4_unicode_ci)
        WHERE a.id = ?
          AND (a.user_id = ? OR u.id = ? OR u.unique_user_id = ?)
        LIMIT 1
    ");
    $check->bind_param("iiis", $agency_id, $user_id, $user_id, $user_id);
    $check->execute();
    $result = $check->get_result();
    return $result->num_rows > 0;
}

/**
 * Resolve agencies.user_id (may be users.id or unique_user_id) to users.id
 */
function resolveAgencyOwnerUsersId($conn, $agency_user_ref) {
    $ref = (int)$agency_user_ref;
    if ($ref <= 0) {
        return 0;
    }
    $stmt = $conn->prepare("SELECT id FROM users WHERE id = ? OR unique_user_id = ? LIMIT 1");
    $stmt->bind_param("is", $ref, $ref);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ? (int)$row['id'] : $ref;
}

/**
 * Get agency total diamond coins and 15-day period diamond coins
 * Only counts diamonds earned AFTER joining the agency
 * Returns: ['total_diamond_coins' => sum, 'period_15_days_diamond_coins' => sum, 'period_start' => date, 'period_end' => date]
 */
function getAgencyDiamondCoins($conn, $agency_id) {
    // Host and agent salary both use the full calendar month.
    $monthBounds = function_exists('agency_month_bounds_utc')
        ? agency_month_bounds_utc('Asia/Karachi')
        : null;
    if ($monthBounds) {
        $periodStart = $monthBounds['this_start'];
        $periodEnd = $monthBounds['this_end'];
    } else {
        $periodStart = date('Y-m-01 00:00:00');
        $periodEnd = date('Y-m-t 23:59:59');
    }
    $countAfter = function_exists('agency_salary_count_after_for_agency')
        ? agency_salary_count_after_for_agency($conn, (int) $agency_id)
        : '';
    
    // Get agency owner user ID and created date (owner's join date)
    $owner_stmt = $conn->prepare("SELECT user_id, created_at FROM agencies WHERE id = ?");
    $owner_stmt->bind_param("i", $agency_id);
    $owner_stmt->execute();
    $owner_result = $owner_stmt->get_result();
    $owner_data = $owner_result->fetch_assoc();
    $owner_id = $owner_data ? $owner_data['user_id'] : null;
    $owner_join_date = $owner_data ? $owner_data['created_at'] : null;
    $owner_stmt->close();
    
    // Get all members with their join dates
    $members_stmt = $conn->prepare("SELECT user_id, joined_at FROM agency_members WHERE agency_id = ?");
    $members_stmt->bind_param("i", $agency_id);
    $members_stmt->execute();
    $members_result = $members_stmt->get_result();
    
    // Build array of user_id => join_date
    $member_join_dates = [];
    
    // Add owner with agency created_at as join date
    if ($owner_id && $owner_join_date) {
        $member_join_dates[$owner_id] = $owner_join_date;
    }
    
    // Add all members with their joined_at dates
    while ($row = $members_result->fetch_assoc()) {
        $user_id = $row['user_id'];
        $joined_at = $row['joined_at'];
        // Use the earliest join date if user appears multiple times
        if (!isset($member_join_dates[$user_id]) || $joined_at < $member_join_dates[$user_id]) {
            $member_join_dates[$user_id] = $joined_at;
        }
    }
    $members_stmt->close();
    
    // If no members (including owner), return zeros
    if (empty($member_join_dates)) {
        return [
            'total_diamond_coins' => 0,
            'period_15_days_diamond_coins' => 0,
            'period_start' => $periodStart,
            'period_end' => $periodEnd
        ];
    }
    
    $member_ids = array_keys($member_join_dates);
    $total_diamond_coins = 0;
    $period_15_days_diamond_coins = 0;
    
    // Calculate for each member individually (respect join date). Target = gift coins only.
    foreach ($member_join_dates as $user_id => $join_date) {
        $user_total = 0.0;
        $gift_stmt = $conn->prepare("
            SELECT COALESCE(SUM(gift_price * COALESCE(quantity, 1)), 0) AS total_gifts
            FROM gift_transactions
            WHERE receiver_id = ?
              AND created_at >= ?
        ");
        if ($gift_stmt) {
            $gift_stmt->bind_param("is", $user_id, $join_date);
            $gift_stmt->execute();
            $user_total += (float) ($gift_stmt->get_result()->fetch_assoc()['total_gifts'] ?? 0);
            $gift_stmt->close();
        }

        $total_stmt = $conn->prepare("
            SELECT COALESCE(SUM(diamond_coins_received), 0) as total_diamonds 
            FROM coin_transactions 
            WHERE receiver_id = ?
              AND diamond_coins_received > 0
              AND LOWER(TRIM(IFNULL(transaction_type, ''))) IN ('user_to_user', 'lucky_gift_split')
              AND created_at >= ?
        ");
        $total_stmt->bind_param("is", $user_id, $join_date);
        $total_stmt->execute();
        $total_result = $total_stmt->get_result();
        $user_total += (float) ($total_result->fetch_assoc()['total_diamonds'] ?? 0);
        $total_diamond_coins += $user_total;
        $total_stmt->close();
        
        // Diamonds in the current calendar month, after join and after any salary cutoff.
        $effective_start = max($join_date, $periodStart);
        if ($countAfter !== '' && $countAfter > $effective_start) {
            $effective_start = $countAfter;
        }
        
        if ($effective_start <= $periodEnd) {
            $user_period = 0.0;
            $pg = $conn->prepare("
                SELECT COALESCE(SUM(gift_price * COALESCE(quantity, 1)), 0) AS period_gifts
                FROM gift_transactions
                WHERE receiver_id = ?
                  AND created_at >= ?
                  AND created_at <= ?
            ");
            if ($pg) {
                $pg->bind_param("iss", $user_id, $effective_start, $periodEnd);
                $pg->execute();
                $user_period += (float) ($pg->get_result()->fetch_assoc()['period_gifts'] ?? 0);
                $pg->close();
            }
            $period_stmt = $conn->prepare("
                SELECT COALESCE(SUM(diamond_coins_received), 0) as period_diamonds 
                FROM coin_transactions 
                WHERE receiver_id = ?
                  AND diamond_coins_received > 0
                  AND LOWER(TRIM(IFNULL(transaction_type, ''))) IN ('user_to_user', 'lucky_gift_split')
                  AND created_at >= ?
                  AND created_at <= ?
            ");
            $period_stmt->bind_param("iss", $user_id, $effective_start, $periodEnd);
            $period_stmt->execute();
            $period_result = $period_stmt->get_result();
            $user_period += (float) ($period_result->fetch_assoc()['period_diamonds'] ?? 0);
            $period_15_days_diamond_coins += $user_period;
            $period_stmt->close();
        }
    }
    
    return [
        'total_diamond_coins' => $total_diamond_coins,
        'period_15_days_diamond_coins' => $period_15_days_diamond_coins,
        'period_start' => $periodStart,
        'period_end' => $periodEnd
    ];
}

/**
 * Sum current diamond balance for agency owner + all members (from user_coins).
 */
function getAgencyMembersDiamondBalance($conn, $agency_id) {
    $stmt = $conn->prepare("
        SELECT COALESCE(SUM(COALESCE(uc.diamond_coins, 0)), 0) AS total_diamonds
        FROM (
            SELECT user_id AS uid FROM agency_members WHERE agency_id = ?
            UNION
            SELECT user_id AS uid FROM agencies WHERE id = ?
        ) agency_users
        LEFT JOIN user_coins uc ON uc.user_id = agency_users.uid
    ");
    $stmt->bind_param("ii", $agency_id, $agency_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return (float)($row['total_diamonds'] ?? 0);
}

// agencyListPeriodBounds + getAgenciesListStatsBatch → agency_list_stats_helper.php

if (!function_exists('agency_resolve_user_timezone')) {
    /**
     * Resolve IANA timezone for Host/Agent Centre day/month resets.
     * Priority: users.timezone → country map → UTC (documented fallback when missing/invalid).
     */
    function agency_resolve_user_timezone(?string $country, ?string $explicitTz = null): string
    {
        if ($explicitTz !== null && trim($explicitTz) !== '') {
            try {
                new DateTimeZone(trim($explicitTz));
                return trim($explicitTz);
            } catch (Throwable $e) {
                // Ignore invalid timezone strings; fall through to country / UTC.
            }
        }
        $c = strtoupper(trim((string) $country));
        $map = [
            'PK' => 'Asia/Karachi',
            'PAKISTAN' => 'Asia/Karachi',
            'SA' => 'Asia/Riyadh',
            'SAUDI ARABIA' => 'Asia/Riyadh',
            'KSA' => 'Asia/Riyadh',
            'AE' => 'Asia/Dubai',
            'UAE' => 'Asia/Dubai',
            'UNITED ARAB EMIRATES' => 'Asia/Dubai',
            'EG' => 'Africa/Cairo',
            'EGYPT' => 'Africa/Cairo',
            'BD' => 'Asia/Dhaka',
            'BANGLADESH' => 'Asia/Dhaka',
            'IN' => 'Asia/Kolkata',
            'INDIA' => 'Asia/Kolkata',
            'IQ' => 'Asia/Baghdad',
            'IRAQ' => 'Asia/Baghdad',
            'TR' => 'Europe/Istanbul',
            'TURKEY' => 'Europe/Istanbul',
            'US' => 'America/New_York',
            'UNITED STATES' => 'America/New_York',
            'GB' => 'Europe/London',
            'UK' => 'Europe/London',
        ];

        // Missing / unmapped country → UTC (not a single server timezone).
        return $map[$c] ?? 'UTC';
    }
}

if (!function_exists('agency_host_salary_usd')) {
    /** Policy $ / host payout: diamonds * 0.60 / 1_000_000 */
    function agency_host_salary_usd(int $diamonds): float
    {
        return round($diamonds * 0.60 / 1000000.0, 2);
    }
}

if (!function_exists('agency_format_joined_at_iso')) {
    /**
     * Format joined_at for the app. DB stores UTC DATETIME; emit ISO-8601 in the user's timezone.
     */
    function agency_format_joined_at_iso(string $joinedAtUtc, string $tzName): string
    {
        $raw = trim($joinedAtUtc);
        if ($raw === '') {
            return '';
        }
        try {
            $utc = new DateTimeZone('UTC');
            $dt = DateTime::createFromFormat('Y-m-d H:i:s', $raw, $utc)
                ?: new DateTime($raw, $utc);
            $dt->setTimezone(new DateTimeZone($tzName));
            return $dt->format('c');
        } catch (Throwable $e) {
            return $raw;
        }
    }
}

if (!function_exists('agency_member_is_active')) {
    /**
     * True if the user is currently an active host (on seat / broadcasting / seated presence).
     * Audience-only room presence or last_activity alone do NOT count.
     */
    function agency_member_is_active(mysqli $conn, int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }

        // 1. Occupying a mic seat
        $st3 = @$conn->prepare("SELECT seat_number FROM room_seats WHERE user_id = ? AND COALESCE(is_occupied, 0) <> 0 LIMIT 1");
        if ($st3) {
            $st3->bind_param("i", $userId);
            $st3->execute();
            $r3 = $st3->get_result()->fetch_assoc();
            $st3->close();
            if ($r3) {
                return true;
            }
        }

        // 2. Fresh seated presence (broadcasting)
        $st = @$conn->prepare("SELECT is_seated, updated_at FROM user_room_presence WHERE user_id = ? LIMIT 1");
        if ($st) {
            $st->bind_param("i", $userId);
            $st->execute();
            $r = $st->get_result()->fetch_assoc();
            $st->close();
            if ($r && !empty($r['is_seated']) && !empty($r['updated_at']) && strtotime($r['updated_at']) >= (time() - 900)) {
                return true;
            }
        }

        // 3. Listed as room host in room_participants
        $st2 = @$conn->prepare("SELECT room_id FROM room_participants WHERE user_id = ? AND COALESCE(is_host, 0) <> 0 LIMIT 1");
        if ($st2) {
            $st2->bind_param("i", $userId);
            $st2->execute();
            $r2 = $st2->get_result()->fetch_assoc();
            $st2->close();
            if ($r2) {
                return true;
            }
        }

        return false;
    }
}

/**
 * Fetch agency row + all members (owner/agent included) with Host/Agent Centre diamond counters.
 *
 * Per member (after THIS agency joined_at only — never previous-agency or wallet lifetime):
 *   - agency_tenure_diamonds  (no monthly reset; Host/Agent Wallet diamonds)
 *   - this_month_agency_diamonds  (calendar month; 00:00:00 1st in that user's IANA tz)
 *   - today_agency_diamonds  (calendar day; 00:00:00 in that user's IANA tz)
 *   - host_salary / host_salary_usd  (THIS MONTH diamonds × $0.60 / 1M; respects salary_host_zeroed)
 *
 * Agency totals:
 *   - host_salary  (THIS MONTH total × $0.60 / 1M — Policy Host(Salary) on Agent Centre)
 *   - agency_salary_usd  (THIS MONTH total × $0.20 / 1M — Agent salary; respects salary_agent_zeroed)
 *
 * Gift/coin created_at and joined_at are UTC DATETIME. Month/day starts are computed in the
 * member's timezone then converted to UTC for queries. Missing timezone → UTC.
 *
 * Do NOT expose wallet_balance / diamond_coins / coins / lifetime wallet on these screens.
 */
function fetchAgencyMembersData($conn, $agency_id) {
    static $userTzChecked = false;
    if (!$userTzChecked && $conn instanceof mysqli) {
        $col = @$conn->query("SHOW COLUMNS FROM users LIKE 'timezone'");
        if (!$col || $col->num_rows === 0) {
            @$conn->query("ALTER TABLE users ADD COLUMN timezone VARCHAR(64) NULL DEFAULT NULL AFTER country");
        }
        $userTzChecked = true;
    }

    $agency_stmt = $conn->prepare("
        SELECT a.id, a.agency_name, a.agency_code, a.country, a.user_id AS owner_id, a.created_at AS agency_created_at
        FROM agencies a
        WHERE a.id = ?
        LIMIT 1
    ");
    $agency_stmt->bind_param("i", $agency_id);
    $agency_stmt->execute();
    $agency_row = $agency_stmt->get_result()->fetch_assoc();
    $agency_stmt->close();

    if (!$agency_row) {
        return null;
    }

    $salaryFlags = agency_salary_flags($conn, (int) $agency_id);
    $hostZeroed = !empty($salaryFlags['host_zeroed']);
    $agentZeroed = !empty($salaryFlags['agent_zeroed']);
    $diamondsZeroed = !empty($salaryFlags['diamonds_zeroed']);
    if (agency_salary_country_is_pakistan((string) ($agency_row['country'] ?? ''))) {
        $hostZeroed = true;
        $agentZeroed = true;
        $diamondsZeroed = true;
    }

    $raw_members = [];
    $seen_user_ids = [];

    $hasTzCol = false;
    try {
        $tzRes = @$conn->query("SHOW COLUMNS FROM users LIKE 'timezone'");
        $hasTzCol = $tzRes instanceof mysqli_result && $tzRes->num_rows > 0;
    } catch (Throwable $e) {}
    $tzSql = $hasTzCol ? "COALESCE(u.timezone, '') AS timezone," : "'' AS timezone,";

    if (!empty($agency_row['owner_id'])) {
        $owner_ref = (int)$agency_row['owner_id'];
        $owner_stmt = $conn->prepare("
            SELECT
                u.id,
                COALESCE(NULLIF(u.name, ''), u.username, CONCAT('User ', u.id)) AS user_name,
                u.username,
                u.email,
                u.country,
                {$tzSql}
                u.gender,
                u.created_at AS user_created,
                ? AS joined_at,
                'owner' AS member_role,
                u.unique_user_id
            FROM users u
            WHERE u.id = ? OR u.unique_user_id = ?
            LIMIT 1
        ");
        $owner_joined = $agency_row['agency_created_at'];
        $owner_stmt->bind_param("sis", $owner_joined, $owner_ref, $owner_ref);
        $owner_stmt->execute();
        $owner = $owner_stmt->get_result()->fetch_assoc();
        $owner_stmt->close();
        if ($owner) {
            $raw_members[] = $owner;
            $seen_user_ids[(int)$owner['id']] = true;
        }
    }

    $get_members_stmt = $conn->prepare("
        SELECT 
            u.id,
            COALESCE(NULLIF(u.name, ''), u.username, CONCAT('User ', u.id)) AS user_name,
            u.username,
            u.email,
            u.country,
            {$tzSql}
            u.gender,
            u.created_at AS user_created,
            am.joined_at,
            'member' AS member_role,
            u.unique_user_id
        FROM agency_members am 
        JOIN users u ON u.id = am.user_id
        WHERE am.agency_id = ? 
        ORDER BY am.joined_at DESC
    ");
    $get_members_stmt->bind_param("i", $agency_id);
    $get_members_stmt->execute();
    $result = $get_members_stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $uid = (int)$row['id'];
        if (isset($seen_user_ids[$uid])) {
            continue;
        }
        $raw_members[] = $row;
        $seen_user_ids[$uid] = true;
    }
    $get_members_stmt->close();

    // Fallback check for any members whose agency_members.user_id matched unique_user_id instead of id
    $fallback_stmt = $conn->prepare("
        SELECT 
            u.id,
            COALESCE(NULLIF(u.name, ''), u.username, CONCAT('User ', u.id)) AS user_name,
            u.username,
            u.email,
            u.country,
            {$tzSql}
            u.gender,
            u.created_at AS user_created,
            am.joined_at,
            'member' AS member_role,
            u.unique_user_id
        FROM agency_members am 
        JOIN users u ON u.unique_user_id = CAST(am.user_id AS CHAR) COLLATE utf8mb4_unicode_ci
        WHERE am.agency_id = ? 
        ORDER BY am.joined_at DESC
    ");
    if ($fallback_stmt) {
        $fallback_stmt->bind_param("i", $agency_id);
        $fallback_stmt->execute();
        $resFallback = $fallback_stmt->get_result();
        while ($row = $resFallback->fetch_assoc()) {
            $uid = (int)$row['id'];
            if (isset($seen_user_ids[$uid])) {
                continue;
            }
            $raw_members[] = $row;
            $seen_user_ids[$uid] = true;
        }
        $fallback_stmt->close();
    }

    $members = [];
    $salaryCountAfter = function_exists('agency_salary_count_after_for_agency')
        ? agency_salary_count_after_for_agency($conn, (int) $agency_id)
        : '';
    $totalAgencyTenureDiamonds = 0;
    $totalThisMonthAgencyDiamonds = 0;
    $totalTodayAgencyDiamonds = 0;
    $activeHostsCount = 0;

    foreach ($raw_members as $raw) {
        $uid = (int)$raw['id'];
        $joinedAtRaw = trim((string)($raw['joined_at'] ?? '1970-01-01 00:00:00'));
        // Normalize to UTC DATETIME string (gift/coin created_at are UTC).
        try {
            $joinedDt = DateTime::createFromFormat('Y-m-d H:i:s', $joinedAtRaw, new DateTimeZone('UTC'))
                ?: new DateTime($joinedAtRaw, new DateTimeZone('UTC'));
            $joinedAtStr = $joinedDt->format('Y-m-d H:i:s');
        } catch (Throwable $e) {
            $joinedAtStr = preg_match('/^\d{4}-\d{2}-\d{2}/', $joinedAtRaw) ? $joinedAtRaw : '1970-01-01 00:00:00';
        }
        $country = (string)($raw['country'] ?? '');
        $explicitTz = (string)($raw['timezone'] ?? '');

        $tzName = agency_resolve_user_timezone($country, $explicitTz);
        try {
            $userTz = new DateTimeZone($tzName);
        } catch (Throwable $e) {
            $tzName = 'UTC';
            $userTz = new DateTimeZone($tzName);
        }

        // Host and agent salary both use the full calendar month in Asia/Karachi.
        $periodBounds = function_exists('agency_salary_period_bounds_utc')
            ? agency_salary_period_bounds_utc('Asia/Karachi')
            : null;
        if ($periodBounds) {
            $monthStartUtcStr = $periodBounds['this_start'];
            $monthEndUtcStr = $periodBounds['this_end'];
        } else {
            $localMonthStart = new DateTime('first day of this month 00:00:00', $userTz);
            $localMonthStartUtc = clone $localMonthStart;
            $localMonthStartUtc->setTimezone(new DateTimeZone('UTC'));
            $monthStartUtcStr = $localMonthStartUtc->format('Y-m-d H:i:s');
            $localMonthEnd = new DateTime('last day of this month 23:59:59', $userTz);
            $localMonthEndUtc = clone $localMonthEnd;
            $localMonthEndUtc->setTimezone(new DateTimeZone('UTC'));
            $monthEndUtcStr = $localMonthEndUtc->format('Y-m-d H:i:s');
        }

        // 2. Today start (00:00:00 today in user's country timezone → UTC)
        $localTodayStart = new DateTime('today 00:00:00', $userTz);
        $localTodayStartUtc = clone $localTodayStart;
        $localTodayStartUtc->setTimezone(new DateTimeZone('UTC'));
        $todayStartUtcStr = $localTodayStartUtc->format('Y-m-d H:i:s');

        // Effective starts (never before joined_at of THIS agency)
        $effectiveMonthStartStr = $joinedAtStr > $monthStartUtcStr ? $joinedAtStr : $monthStartUtcStr;
        if ($salaryCountAfter !== '' && $salaryCountAfter > $effectiveMonthStartStr) {
            $effectiveMonthStartStr = $salaryCountAfter;
        }
        $effectiveTodayStartStr = $joinedAtStr > $todayStartUtcStr ? $joinedAtStr : $todayStartUtcStr;

        // Target is gift coins: gift_transactions, plus seat gifts and lucky-gift splits.
        // Merchant and admin transfers are not target.
        $uniqIdStr = (string)($raw['unique_user_id'] ?? '');

        $giftTenure = 0.0; $giftMonth = 0.0; $giftToday = 0.0;
        if ($uniqIdStr !== '') {
            $diamondsStmt = $conn->prepare("
                SELECT 
                    COALESCE(SUM(CASE WHEN created_at >= ? THEN gift_price * COALESCE(quantity, 1) ELSE 0 END), 0) AS tenure_diamonds,
                    COALESCE(SUM(CASE WHEN created_at >= ? AND created_at <= ? THEN gift_price * COALESCE(quantity, 1) ELSE 0 END), 0) AS month_diamonds,
                    COALESCE(SUM(CASE WHEN created_at >= ? THEN gift_price * COALESCE(quantity, 1) ELSE 0 END), 0) AS today_diamonds
                FROM gift_transactions
                WHERE (receiver_id = ? OR receiver_id = ?) AND created_at >= ?
            ");
            if ($diamondsStmt) {
                $diamondsStmt->bind_param("ssssiss", $joinedAtStr, $effectiveMonthStartStr, $monthEndUtcStr, $effectiveTodayStartStr, $uid, $uniqIdStr, $joinedAtStr);
                $diamondsStmt->execute();
                $dRow = $diamondsStmt->get_result()->fetch_assoc();
                $giftTenure = (float)($dRow['tenure_diamonds'] ?? 0);
                $giftMonth = (float)($dRow['month_diamonds'] ?? 0);
                $giftToday = (float)($dRow['today_diamonds'] ?? 0);
                $diamondsStmt->close();
            }
        } else {
            $diamondsStmt = $conn->prepare("
                SELECT 
                    COALESCE(SUM(CASE WHEN created_at >= ? THEN gift_price * COALESCE(quantity, 1) ELSE 0 END), 0) AS tenure_diamonds,
                    COALESCE(SUM(CASE WHEN created_at >= ? AND created_at <= ? THEN gift_price * COALESCE(quantity, 1) ELSE 0 END), 0) AS month_diamonds,
                    COALESCE(SUM(CASE WHEN created_at >= ? THEN gift_price * COALESCE(quantity, 1) ELSE 0 END), 0) AS today_diamonds
                FROM gift_transactions
                WHERE receiver_id = ? AND created_at >= ?
            ");
            if ($diamondsStmt) {
                $diamondsStmt->bind_param("ssssis", $joinedAtStr, $effectiveMonthStartStr, $monthEndUtcStr, $effectiveTodayStartStr, $uid, $joinedAtStr);
                $diamondsStmt->execute();
                $dRow = $diamondsStmt->get_result()->fetch_assoc();
                $giftTenure = (float)($dRow['tenure_diamonds'] ?? 0);
                $giftMonth = (float)($dRow['month_diamonds'] ?? 0);
                $giftToday = (float)($dRow['today_diamonds'] ?? 0);
                $diamondsStmt->close();
            }
        }

        $coinTenure = 0.0; $coinMonth = 0.0; $coinToday = 0.0;
        if ($uniqIdStr !== '') {
            $coinsStmt = $conn->prepare("
                SELECT 
                    COALESCE(SUM(CASE WHEN created_at >= ? THEN diamond_coins_received ELSE 0 END), 0) AS tenure_diamonds,
                    COALESCE(SUM(CASE WHEN created_at >= ? AND created_at <= ? THEN diamond_coins_received ELSE 0 END), 0) AS month_diamonds,
                    COALESCE(SUM(CASE WHEN created_at >= ? THEN diamond_coins_received ELSE 0 END), 0) AS today_diamonds
                FROM coin_transactions
                WHERE (receiver_id = ? OR receiver_id = ?) AND diamond_coins_received > 0
                  AND LOWER(TRIM(IFNULL(transaction_type, ''))) IN ('user_to_user', 'lucky_gift_split')
                  AND created_at >= ?
            ");
            if ($coinsStmt) {
                $coinsStmt->bind_param("ssssiss", $joinedAtStr, $effectiveMonthStartStr, $monthEndUtcStr, $effectiveTodayStartStr, $uid, $uniqIdStr, $joinedAtStr);
                $coinsStmt->execute();
                $cRow = $coinsStmt->get_result()->fetch_assoc();
                $coinTenure = (float)($cRow['tenure_diamonds'] ?? 0);
                $coinMonth = (float)($cRow['month_diamonds'] ?? 0);
                $coinToday = (float)($cRow['today_diamonds'] ?? 0);
                $coinsStmt->close();
            }
        } else {
            $coinsStmt = $conn->prepare("
                SELECT 
                    COALESCE(SUM(CASE WHEN created_at >= ? THEN diamond_coins_received ELSE 0 END), 0) AS tenure_diamonds,
                    COALESCE(SUM(CASE WHEN created_at >= ? AND created_at <= ? THEN diamond_coins_received ELSE 0 END), 0) AS month_diamonds,
                    COALESCE(SUM(CASE WHEN created_at >= ? THEN diamond_coins_received ELSE 0 END), 0) AS today_diamonds
                FROM coin_transactions
                WHERE receiver_id = ? AND diamond_coins_received > 0
                  AND LOWER(TRIM(IFNULL(transaction_type, ''))) IN ('user_to_user', 'lucky_gift_split')
                  AND created_at >= ?
            ");
            if ($coinsStmt) {
                $coinsStmt->bind_param("ssssis", $joinedAtStr, $effectiveMonthStartStr, $monthEndUtcStr, $effectiveTodayStartStr, $uid, $joinedAtStr);
                $coinsStmt->execute();
                $cRow = $coinsStmt->get_result()->fetch_assoc();
                $coinTenure = (float)($cRow['tenure_diamonds'] ?? 0);
                $coinMonth = (float)($cRow['month_diamonds'] ?? 0);
                $coinToday = (float)($cRow['today_diamonds'] ?? 0);
                $coinsStmt->close();
            }
        }

        $agencyTenureDiamonds = (int)round($giftTenure + $coinTenure);
        $thisMonthAgencyDiamonds = agency_salary_apply_diamonds(
            (int) round($giftMonth + $coinMonth),
            $diamondsZeroed
        );
        $todayAgencyDiamonds = (int)round($giftToday + $coinToday);
        // Policy Host $ follows THIS MONTH work (same period as Work tab), not wallet/tenure.
        $hostSalary = agency_salary_apply_host(
            agency_host_salary_usd($thisMonthAgencyDiamonds),
            $hostZeroed
        );

        $isActive = agency_member_is_active($conn, $uid);
        if ($isActive) {
            $activeHostsCount++;
        }

        $totalAgencyTenureDiamonds += $agencyTenureDiamonds;
        $totalThisMonthAgencyDiamonds += $thisMonthAgencyDiamonds;
        $totalTodayAgencyDiamonds += $todayAgencyDiamonds;

        $isOwner = ($raw['member_role'] === 'owner');
        $members[] = [
            'user_id' => $uid,
            'id' => $uid,
            'name' => $raw['user_name'],
            'user_name' => $raw['user_name'],
            'username' => $raw['username'],
            'email' => $raw['email'],
            // Agent Centre owner is the agent; Team Members hosts are role=host.
            'role' => $isOwner ? 'agent' : 'host',
            'member_role' => $raw['member_role'],
            'joined_at' => agency_format_joined_at_iso($joinedAtStr, $tzName),
            'joined_at_utc' => $joinedAtStr,
            'country' => $country !== '' ? $country : null,
            'timezone' => $tzName,
            'is_active' => $isActive,
            'is_online' => $isActive,
            'broadcasting' => $isActive,
            'agency_tenure_diamonds' => $agencyTenureDiamonds,
            'this_month_agency_diamonds' => $thisMonthAgencyDiamonds,
            'today_agency_diamonds' => $todayAgencyDiamonds,
            'host_salary' => $hostSalary,
            'host_salary_usd' => $hostSalary,
            'host_tag_url' => function_exists('agency_asset_urls') ? agency_asset_urls()['host_tag_url'] : null,
            'host_badge_url' => function_exists('agency_asset_urls') ? agency_asset_urls()['host_badge_url'] : null,
            'user_created' => $raw['user_created'],
            'gender' => $raw['gender'],
        ];
    }

    // Agent Centre Policy / Teamwork salaries = THIS MONTH work (matches Work tab diamonds).
    $hostSalaryAgency = agency_salary_apply_host(
        agency_host_salary_usd($totalThisMonthAgencyDiamonds),
        $hostZeroed
    );
    $agencySalaryUsd = agency_salary_apply_agent(
        agency_agent_salary_usd($totalThisMonthAgencyDiamonds),
        $agentZeroed
    );

    $agencyAssets = function_exists('agency_asset_urls') ? agency_asset_urls() : [];

    return [
        'agency_id' => (int)$agency_id,
        'agency_name' => $agency_row['agency_name'],
        'agency_code' => $agency_row['agency_code'],
        'owner_id' => (int)$agency_row['owner_id'],
        'agency_tag_url' => $agencyAssets['agency_tag_url'] ?? null,
        'agency_badge_url' => $agencyAssets['agency_badge_url'] ?? null,
        'host_tag_url' => $agencyAssets['host_tag_url'] ?? null,
        'total_members' => count($members),
        'active_hosts' => $activeHostsCount,
        'total_agency_tenure_diamonds' => $totalAgencyTenureDiamonds,
        'total_this_month_agency_diamonds' => $totalThisMonthAgencyDiamonds,
        'total_today_agency_diamonds' => $totalTodayAgencyDiamonds,
        // Alias kept for older admin screens — same as tenure total (NOT wallet lifetime).
        'total_member_diamonds' => $totalAgencyTenureDiamonds,
        'host_salary' => $hostSalaryAgency,
        'agency_salary_usd' => $agencySalaryUsd,
        'salary_host_zeroed' => $hostZeroed,
        'salary_agent_zeroed' => $agentZeroed,
        'salary_diamonds_zeroed' => $diamondsZeroed,
        'members' => $members,
    ];
}

try {
    switch ($action) {
       case 'create':
       case 'create_under_bd':
    require_once __DIR__ . '/admin_staff_access_helper.php';
    if ($agencyActor && !admin_staff_can_create_agency($conn, $agencyActor)) {
        echo json_encode([
            "status" => "error",
            "message" => "Access denied. Your role can view agencies but cannot create them."
        ]);
        exit;
    }
    if ($flutterAgencyActor && !flutter_staff_has_perm((string) ($flutterAgencyActor['staff_key'] ?? ''), 'agency_manage')) {
        echo json_encode([
            "status" => "error",
            "message" => "Access denied. Your role can view agencies but cannot create them."
        ]);
        exit;
    }
    $actorCreateId = 0;
    if ($flutterAgencyActor && !empty($flutterAgencyActor['user']['id'])) {
        $actorCreateId = (int) $flutterAgencyActor['user']['id'];
    } elseif ($agencyActor && !empty($agencyActor['id'])) {
        $actorCreateId = (int) $agencyActor['id'];
    }
    $resolvedOwner = agency_resolve_owner_id($conn, $_POST['user_id'] ?? $user_id ?? 0);
    if ($resolvedOwner > 0) {
        $user_id = $resolvedOwner;
    }
    $isSelfCreate = $actorCreateId > 0 && $user_id > 0 && $actorCreateId === (int) $user_id;
    $bdSelfCreate = $isSelfCreate && agency_actor_is_bd($conn, $actorCreateId, $agencyReq);
    if ($isSelfCreate && !$bdSelfCreate) {
        echo json_encode([
            'status' => 'error',
            'message' => 'This is your own Super Admin / staff ID. Put the HOST user ID. Agency is given to that user, not to you.',
            'code' => 'cannot_assign_self',
        ]);
        exit;
    }
    // Validate required fields
    if (empty($user_id) || empty($agency_name)) {
        echo json_encode([
            "status" => "error", 
            "message" => "user_id and agency_name are required"
        ]);
        exit;
    }

    // Check if user exists
    $check_user_exists = $conn->prepare("SELECT id, username, email FROM users WHERE id = ?");
    $check_user_exists->bind_param("i", $user_id);
    $check_user_exists->execute();
    $user_result = $check_user_exists->get_result();

    if ($user_result->num_rows === 0) {
        echo json_encode([
            "status" => "error", 
            "message" => "User not found"
        ]);
        exit;
    }

    // Check if user already has an agency
    $check_user = $conn->prepare("SELECT id FROM agencies WHERE user_id = ?");
    $check_user->bind_param("i", $user_id);
    $check_user->execute();

    if ($check_user->get_result()->num_rows > 0) {
        echo json_encode([
            "status" => "error", 
            "message" => "User already has an agency"
        ]);
        exit;
    }
    if ($bdSelfCreate && function_exists('agency_approval_find_pending')) {
        $pendingSelf = agency_approval_find_pending($conn, (int) $user_id);
        if (is_array($pendingSelf)) {
            echo json_encode([
                'status' => 'error',
                'message' => 'User already has an agency',
            ]);
            exit;
        }
    }

    $target_bd_id = null;
    $target_bd_voice_agency_id = null;

    if (!empty($bd_voice_agency_id) || $bd_voice_agency_code !== '') {
        if (!empty($bd_voice_agency_id)) {
            $bd_voice_stmt = $conn->prepare("SELECT id FROM bd_voice_agencies WHERE id = ? AND status = 'active' LIMIT 1");
            $bd_voice_stmt->bind_param("i", $bd_voice_agency_id);
        } else {
            $bd_voice_stmt = $conn->prepare("SELECT id FROM bd_voice_agencies WHERE agency_id = ? AND status = 'active' LIMIT 1");
            $bd_voice_stmt->bind_param("s", $bd_voice_agency_code);
        }
        $bd_voice_stmt->execute();
        $bd_voice_row = $bd_voice_stmt->get_result()->fetch_assoc();
        $bd_voice_stmt->close();

        if (!$bd_voice_row) {
            echo json_encode([
                "status" => "error",
                "message" => "BD agency not found or inactive"
            ]);
            exit;
        }

        $target_bd_voice_agency_id = (int)$bd_voice_row['id'];
    }

    if (empty($target_bd_voice_agency_id) && (!empty($bd_user_id) || !empty($bd_id))) {
        if (!empty($bd_id)) {
            $bd_stmt = $conn->prepare("SELECT id, user_id FROM bd_developers WHERE id = ? AND is_bd = 1 LIMIT 1");
            $bd_stmt->bind_param("i", $bd_id);
        } else {
            $bd_stmt = $conn->prepare("SELECT id, user_id FROM bd_developers WHERE user_id = ? AND is_bd = 1 LIMIT 1");
            $bd_stmt->bind_param("i", $bd_user_id);
        }
        $bd_stmt->execute();
        $bd_row = $bd_stmt->get_result()->fetch_assoc();
        $bd_stmt->close();

        if (!$bd_row) {
            echo json_encode([
                "status" => "error",
                "message" => "BD not found or inactive"
            ]);
            exit;
        }

        $target_bd_id = (int)$bd_row['id'];
    }

    // Generate unique agency code
    $agency_code = generateUniqueAgencyCode($conn);

    // ===================================
    // ✅ Handle Logo Upload
    // ===================================
    $logo_url = null;

    if (isset($_FILES['agency_logo']) && $_FILES['agency_logo']['error'] == UPLOAD_ERR_OK) {
        $upload_dir = __DIR__ . '/../swanstarvoice.online/uploads/agency_logos/';

        if (!is_dir($upload_dir)) {
            if (!mkdir($upload_dir, 0777, true)) {
                echo json_encode([
                    "status" => "error",
                    "message" => "Failed to create upload directory. Please check permissions."
                ]);
                exit;
            }
        }

        $file_extension = pathinfo($_FILES['agency_logo']['name'], PATHINFO_EXTENSION);
        $unique_filename = 'logo_' . time() . '_' . uniqid() . '.' . strtolower($file_extension);
        $upload_path = $upload_dir . $unique_filename;

        $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

        if (!in_array(strtolower($file_extension), $allowed_extensions)) {
            echo json_encode([
                "status" => "error",
                "message" => "Invalid file type. Only JPG, PNG, GIF, and WebP are allowed"
            ]);
            exit;
        }

        if ($_FILES['agency_logo']['size'] > 5 * 1024 * 1024) {
            echo json_encode([
                "status" => "error",
                "message" => "Logo file is too large (max 5MB)"
            ]);
            exit;
        }

        if (!move_uploaded_file($_FILES['agency_logo']['tmp_name'], $upload_path)) {
            echo json_encode([
                "status" => "error",
                "message" => "Failed to upload logo file"
            ]);
            exit;
        }

        // Public URL of the uploaded logo
        $logo_url = "https://swanstarvoice.online/uploads/agency_logos/" . $unique_filename;

    } elseif (!empty($_POST['logo_url'])) {
        // If a manual URL is provided
        $logo_url = filter_var($_POST['logo_url'], FILTER_VALIDATE_URL);

        if (!$logo_url) {
            $logo_url = null;
        }
    }

    // ===================================
    // ✅ Insert Agency Record
    // ===================================
    if (country_visibility_is_global($agency_country) && empty($_POST['country']) && empty($_POST['location'])) {
        $owner_country_stmt = $conn->prepare('SELECT country FROM users WHERE id = ? LIMIT 1');
        if ($owner_country_stmt) {
            $owner_country_stmt->bind_param('i', $user_id);
            $owner_country_stmt->execute();
            $owner_country_row = $owner_country_stmt->get_result()->fetch_assoc();
            $owner_country_stmt->close();
            if (!empty($owner_country_row['country'])) {
                $agency_country = agency_country_normalize((string) $owner_country_row['country']);
            }
        }
    }

    $created_by_admin_id = agency_posted_creator_id($conn, false);
    if ($created_by_admin_id <= 0 && !empty($flutterAgencyActor['user']['id'])) {
        $created_by_admin_id = (int) $flutterAgencyActor['user']['id'];
    }
    if ($created_by_admin_id <= 0 && !empty($_SESSION['user_id'])) {
        $created_by_admin_id = (int) $_SESSION['user_id'];
    }
    $created_by_role = agency_resolve_creator_role($flutterAgencyActor, $agencyReq);
    if ($created_by_role === '' && !empty($flutterAgencyActor['staff_key'])) {
        $created_by_role = strtolower(trim((string) $flutterAgencyActor['staff_key']));
    }
    if ($created_by_role === '' && $agencyActor && function_exists('admin_staff_role')) {
        $created_by_role = admin_staff_role($agencyActor);
    }
    if (function_exists('agency_approval_staff_role_key') && $created_by_role !== '') {
        $created_by_role = agency_approval_staff_role_key($created_by_role);
    }
    // Own-ID create stays under BD even if another hat was posted.
    if ($bdSelfCreate) {
        $created_by_admin_id = $actorCreateId;
        $created_by_role = 'bd';
    }
    // Flutter staff creates must stamp both creator id and active hat — no role inference that prefers BD.
    if ($flutterAgencyActor && ($created_by_admin_id <= 0 || $created_by_role === '')) {
        echo json_encode([
            'status' => 'error',
            'message' => 'created_by_admin_id and actor_role / created_by_role are required',
        ], JSON_UNESCAPED_UNICODE);
        break;
    }
    // If BD is creating and no bd_id was posted, attach agency under that BD automatically.
    if (empty($target_bd_id) && $created_by_admin_id > 0) {
        $roleKey = strtolower(trim((string) $created_by_role));
        if ($roleKey === 'bd' || strpos($roleKey, 'bd') === 0) {
            $resolvedBd = function_exists('agency_resolve_bd_developer_id')
                ? agency_resolve_bd_developer_id($conn, (int) $created_by_admin_id)
                : 0;
            if ($resolvedBd > 0) {
                $target_bd_id = $resolvedBd;
            }
        }
    }
    $panelDirect = (bool) $agencyActor || $bdSelfCreate;
    $created = agency_create_one($conn, [
        'user_id' => $user_id,
        'agency_name' => $agency_name,
        'country' => $agency_country,
        'logo_url' => $logo_url,
        'created_by' => $created_by_admin_id,
        'created_by_role' => $created_by_role,
        'bd_id' => $target_bd_id,
        'bd_voice_id' => $target_bd_voice_agency_id,
        'agency_code' => $agency_code,
        'category' => $created_by_role !== '' ? $created_by_role : $agency_country,
        'finalize' => $panelDirect,
        'from_panel' => $panelDirect,
    ]);
    if ($created['ok'] && function_exists('api_cache_bust_prefix')) {
        api_cache_bust_prefix('agency_get_all');
    }
    echo json_encode([
        'status' => $created['ok'] ? 'success' : 'error',
        'message' => $created['message'],
        'data' => $created['data'],
    ], JSON_UNESCAPED_UNICODE);
    break;

    case 'create_bulk':
    if ($agencyActor && !admin_staff_can_create_agency($conn, $agencyActor)) {
        echo json_encode(['status' => 'error', 'message' => 'Access denied. Your role can view agencies but cannot create them.']);
        break;
    }
    $bulkCountry = agency_country_normalize($_POST['country'] ?? $_POST['location'] ?? 'Global');
    $items = $_POST['agencies'] ?? [];
    if (is_string($items)) {
        $decoded = json_decode($items, true);
        $items = is_array($decoded) ? $decoded : [];
    }
    if (!is_array($items)) {
        $items = [];
    }
    $created_by_admin_id = agency_posted_creator_id($conn, false);
    if ($created_by_admin_id <= 0 && !empty($flutterAgencyActor['user']['id'])) {
        $created_by_admin_id = (int) $flutterAgencyActor['user']['id'];
    }
    if ($created_by_admin_id <= 0) {
        $created_by_admin_id = (int) ($_SESSION['user_id'] ?? 0);
    }
    $panelDirect = (bool) $agencyActor;
    $bulkRole = agency_resolve_creator_role($flutterAgencyActor, $agencyReq);
    if ($bulkRole === '' && !empty($flutterAgencyActor['staff_key'])) {
        $bulkRole = strtolower(trim((string) $flutterAgencyActor['staff_key']));
    }
    if ($bulkRole === '' && $agencyActor && function_exists('admin_staff_role')) {
        $bulkRole = admin_staff_role($agencyActor);
    }
    if (function_exists('agency_approval_staff_role_key') && $bulkRole !== '') {
        $bulkRole = agency_approval_staff_role_key($bulkRole);
    }
    if ($flutterAgencyActor && ($created_by_admin_id <= 0 || $bulkRole === '')) {
        echo json_encode([
            'status' => 'error',
            'message' => 'created_by_admin_id and actor_role / created_by_role are required',
        ], JSON_UNESCAPED_UNICODE);
        break;
    }
    $okList = [];
    $failList = [];
    foreach ($items as $row) {
        if (!is_array($row)) {
            continue;
        }
        $name = trim((string) ($row['agency_name'] ?? $row['name'] ?? ''));
        $uid = trim((string) ($row['user_id'] ?? $row['owner_id'] ?? ''));
        if ($uid === '' && $name === '') {
            continue;
        }
        try {
            $one = agency_create_one($conn, [
                'user_id' => $uid,
                'agency_name' => $name,
                'country' => $bulkCountry,
                'created_by' => $created_by_admin_id,
                'created_by_role' => $bulkRole,
                'category' => $bulkRole !== '' ? $bulkRole : $bulkCountry,
                'finalize' => $panelDirect,
                'from_panel' => $panelDirect,
            ]);
        } catch (Throwable $rowEx) {
            $one = ['ok' => false, 'message' => $rowEx->getMessage(), 'data' => null];
        }
        if ($one['ok']) {
            $okList[] = $one['data'];
        } else {
            $failList[] = ['user_id' => $uid, 'agency_name' => $name, 'message' => $one['message']];
        }
    }
    if ($okList === [] && $failList === []) {
        echo json_encode(['status' => 'error', 'message' => 'Add at least one User ID and Agency Name'], JSON_UNESCAPED_UNICODE);
        break;
    }
    $msg = $agencyActor
        ? (count($okList) . ' agencies created')
        : (count($okList) . ' agency approval request sent');
    if ($failList) {
        $msg .= ', ' . count($failList) . ' failed';
    }
    echo json_encode([
        'status' => $okList ? 'success' : 'error',
        'message' => $msg,
        'data' => ['created' => $okList, 'failed' => $failList, 'country' => $bulkCountry],
    ], JSON_UNESCAPED_UNICODE);
    break;

        case 'get_pending_creations':
            $statusFilter = strtolower(trim((string) ($_POST['status'] ?? $_GET['status'] ?? 'pending')));
            if (!in_array($statusFilter, ['pending', 'approved', 'rejected', 'all'], true)) {
                $statusFilter = 'pending';
            }
            $createdByFilter = 0;
            $isGodPanel = $agencyActor && function_exists('admin_staff_is_god') && admin_staff_is_god($agencyActor);
            $isPanelSession = $agencyActor && (int) ($agencyActor['id'] ?? 0) > 0;
            if (!$isGodPanel && !$isPanelSession) {
                $createdByFilter = agency_posted_creator_id($conn, true);
                if ($createdByFilter <= 0 && !empty($flutterAgencyActor['user']['id'])) {
                    $createdByFilter = (int) $flutterAgencyActor['user']['id'];
                }
            }
            $rows = agency_approval_list($conn, $statusFilter === 'all' ? '' : $statusFilter, $createdByFilter);
            echo json_encode([
                'status' => 'success',
                'message' => 'Pending agency approvals loaded',
                'data' => $rows,
                'count' => count($rows),
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'get_pending_agency':
            echo json_encode([
                'status' => 'error',
                'message' => 'Use POST /agency_approval_api.php with action get_pending, or admin panel approve_agency_creation',
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'approve_agency_creation':
        case 'reject_agency_creation':
            if (!$agencyActor || !admin_staff_can_create_agency($conn, $agencyActor)) {
                echo json_encode([
                    'status' => 'error',
                    'message' => 'Access denied. Login to the admin panel to approve agency requests.',
                ], JSON_UNESCAPED_UNICODE);
                break;
            }
            $requestId = (int) ($_POST['request_id'] ?? $_GET['request_id'] ?? 0);
            if ($requestId <= 0) {
                echo json_encode(['status' => 'error', 'message' => 'request_id is required'], JSON_UNESCAPED_UNICODE);
                break;
            }
            $reqRow = agency_approval_get_request($conn, $requestId);
            if (!$reqRow) {
                echo json_encode(['status' => 'error', 'message' => 'Request not found'], JSON_UNESCAPED_UNICODE);
                break;
            }
            $ownerId = (int) ($reqRow['owner_user_id'] ?? 0);
            $done = $action === 'approve_agency_creation'
                ? agency_approval_approve($conn, $requestId, $ownerId, true, true)
                : agency_approval_reject($conn, $requestId, $ownerId, true, true);
            echo json_encode([
                'status' => $done['ok'] ? 'success' : 'error',
                'message' => $done['message'],
                'data' => $done['data'],
            ], JSON_UNESCAPED_UNICODE);
            break;


      case 'update':
    // Validate required fields
    if (empty($agency_id) || empty($agency_name) || empty($user_id)) {
        echo json_encode([
            "status" => "error",
            "message" => "agency_id, agency_name, and user_id are required"
        ]);
        exit;
    }

    // Get current logo before updating
    $get_logo_stmt = $conn->prepare("SELECT logo_url FROM agencies WHERE id = ?");
    $get_logo_stmt->bind_param("i", $agency_id);
    $get_logo_stmt->execute();
    $current_data = $get_logo_stmt->get_result()->fetch_assoc();

    if (!$current_data) {
        echo json_encode([
            "status" => "error",
            "message" => "Agency not found"
        ]);
        exit;
    }

    $current_logo = $current_data['logo_url'];
    $logo_url = null;

    // ============================================================
    // ✅ Handle Logo Upload (optional)
    // ============================================================
    if (isset($_FILES['agency_logo']) && $_FILES['agency_logo']['error'] == UPLOAD_ERR_OK) {

        // Create directory
        $upload_dir = __DIR__ . '/../swanstarvoice.online/uploads/agency_logos/';
        if (!is_dir($upload_dir)) {
            if (!mkdir($upload_dir, 0777, true)) {
                echo json_encode([
                    "status" => "error",
                    "message" => "Failed to create upload directory. Please check permissions."
                ]);
                exit;
            }
        }

        // File details
        $file_extension = pathinfo($_FILES['agency_logo']['name'], PATHINFO_EXTENSION);
        $unique_filename = 'logo_' . time() . '_' . uniqid() . '.' . strtolower($file_extension);
        $upload_path = $upload_dir . $unique_filename;

        // Allowed types
        $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

        if (!in_array(strtolower($file_extension), $allowed_extensions)) {
            echo json_encode([
                "status" => "error",
                "message" => "Invalid file type. Only JPG, PNG, GIF, and WebP are allowed"
            ]);
            exit;
        }

        // Max size 5MB
        if ($_FILES['agency_logo']['size'] > 5 * 1024 * 1024) {
            echo json_encode([
                "status" => "error",
                "message" => "Logo file too large (max 5MB)"
            ]);
            exit;
        }

        // Upload file
        if (!move_uploaded_file($_FILES['agency_logo']['tmp_name'], $upload_path)) {
            echo json_encode([
                "status" => "error",
                "message" => "Failed to upload logo"
            ]);
            exit;
        }

        // New uploaded logo URL
        $logo_url = "https://swanstarvoice.online/uploads/agency_logos/" . $unique_filename;

    } elseif (!empty($_POST['logo_url'])) {

        // Validate manual URL
        $logo_url = filter_var($_POST['logo_url'], FILTER_VALIDATE_URL);

        if (!$logo_url) {
            echo json_encode([
                "status" => "error",
                "message" => "Invalid custom logo URL"
            ]);
            exit;
        }

    } else {
        // Keep old logo
        $logo_url = $current_logo;
    }

    // ============================================================
    // ✅ Update Query (Name + Logo + optional Country)
    // ============================================================
    if (isset($_POST['country']) || isset($_POST['location'])) {
        $update_country = agency_country_normalize($_POST['country'] ?? $_POST['location'] ?? '');
        $update_stmt = $conn->prepare("
            UPDATE agencies 
            SET agency_name = ?, logo_url = ?, country = ?, updated_at = NOW() 
            WHERE id = ?
        ");
        $update_stmt->bind_param("sssi", $agency_name, $logo_url, $update_country, $agency_id);
    } else {
        $update_stmt = $conn->prepare("
            UPDATE agencies 
            SET agency_name = ?, logo_url = ?, updated_at = NOW() 
            WHERE id = ?
        ");
        $update_stmt->bind_param("ssi", $agency_name, $logo_url, $agency_id);
    }

    if ($update_stmt->execute()) {

        // Get updated agency details
        $get_agency = $conn->prepare("
            SELECT a.*, u.username as owner_username, u.email as owner_email
            FROM agencies a
            JOIN users u ON (a.user_id = u.id OR CAST(a.user_id AS CHAR) COLLATE utf8mb4_unicode_ci = u.unique_user_id)
            WHERE a.id = ?
        ");
        $get_agency->bind_param("i", $agency_id);
        $get_agency->execute();
        $agency_data = $get_agency->get_result()->fetch_assoc();
        if (is_array($agency_data)) {
            $agency_data = agency_country_format_row($agency_data);
        }

        echo json_encode([
            "status" => "success",
            "message" => "Agency updated successfully",
            "data" => $agency_data
        ]);

    } else {
        echo json_encode([
            "status" => "error",
            "message" => "Failed to update agency"
        ]);
    }

    break;

        case 'transfer_under':
            if (session_status() === PHP_SESSION_NONE) {
                @session_start();
            }
            if ((int) ($_SESSION['user_id'] ?? 0) <= 0) {
                echo json_encode([
                    "status" => "error",
                    "message" => "Admin panel login required"
                ]);
                exit;
            }
            if (agency_panel_role_limited($agencyActor)) {
                echo json_encode([
                    "status" => "error",
                    "message" => "Transfer is not available for this role"
                ]);
                exit;
            }

            $target_staff_id = isset($_POST['target_staff_id']) ? (int) $_POST['target_staff_id'] : 0;
            $target_role = agency_normalize_transfer_role((string) ($_POST['target_role'] ?? ''));

            if ($agency_id <= 0 || $target_staff_id <= 0 || $target_role === '') {
                echo json_encode([
                    "status" => "error",
                    "message" => "agency_id, target_staff_id, and valid target_role are required"
                ]);
                exit;
            }

            $agency_stmt = $conn->prepare("
                SELECT a.*, u.username as owner_username
                FROM agencies a
                LEFT JOIN users u ON (u.id = a.user_id OR u.unique_user_id = CAST(a.user_id AS CHAR) COLLATE utf8mb4_unicode_ci)
                WHERE a.id = ?
                LIMIT 1
            ");
            $agency_stmt->bind_param('i', $agency_id);
            $agency_stmt->execute();
            $agency_row = $agency_stmt->get_result()->fetch_assoc();
            $agency_stmt->close();

            if (!$agency_row) {
                echo json_encode([
                    "status" => "error",
                    "message" => "Agency not found"
                ]);
                exit;
            }

            $conn->begin_transaction();
            try {
                agency_transfer_under_one($conn, (int) $agency_id, $target_staff_id, $target_role);
                $conn->commit();
            } catch (Throwable $e) {
                $conn->rollback();
                echo json_encode([
                    "status" => "error",
                    "message" => "Transfer failed: " . $e->getMessage()
                ]);
                exit;
            }

            echo json_encode([
                "status" => "success",
                "message" => "Agency moved under new role/user successfully",
                "data" => [
                    "agency_id" => (int) $agency_row['id'],
                    "agency_name" => (string) ($agency_row['agency_name'] ?? ''),
                    "owner_user_id" => (int) ($agency_row['user_id'] ?? 0),
                    "owner_username" => (string) ($agency_row['owner_username'] ?? ''),
                    "from_created_by_admin_id" => (int) ($agency_row['created_by_admin_id'] ?? 0),
                    "from_created_by_role" => (string) ($agency_row['created_by_role'] ?? ''),
                    "to_created_by_admin_id" => $target_staff_id,
                    "to_created_by_role" => $target_role
                ]
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'transfer_under_bulk':
            if (session_status() === PHP_SESSION_NONE) {
                @session_start();
            }
            if ((int) ($_SESSION['user_id'] ?? 0) <= 0) {
                echo json_encode([
                    "status" => "error",
                    "message" => "Admin panel login required"
                ]);
                exit;
            }
            if (agency_panel_role_limited($agencyActor)) {
                echo json_encode([
                    "status" => "error",
                    "message" => "Transfer is not available for this role"
                ]);
                exit;
            }

            $target_staff_id = isset($_POST['target_staff_id']) ? (int) $_POST['target_staff_id'] : 0;
            $target_role = agency_normalize_transfer_role((string) ($_POST['target_role'] ?? ''));
            if ($target_staff_id <= 0 || $target_role === '') {
                echo json_encode([
                    "status" => "error",
                    "message" => "target_staff_id and valid target_role are required"
                ]);
                exit;
            }

            $idsRaw = $_POST['agency_ids'] ?? '';
            $agencyIds = [];
            if (is_array($idsRaw)) {
                foreach ($idsRaw as $id) {
                    $id = (int) $id;
                    if ($id > 0) {
                        $agencyIds[$id] = $id;
                    }
                }
            } else {
                $decoded = json_decode((string) $idsRaw, true);
                if (is_array($decoded)) {
                    foreach ($decoded as $id) {
                        $id = (int) $id;
                        if ($id > 0) {
                            $agencyIds[$id] = $id;
                        }
                    }
                } else {
                    foreach (preg_split('/[\s,]+/', (string) $idsRaw) as $part) {
                        $id = (int) trim($part);
                        if ($id > 0) {
                            $agencyIds[$id] = $id;
                        }
                    }
                }
            }
            $agencyIds = array_values($agencyIds);

            if ($agencyIds === []) {
                echo json_encode([
                    "status" => "error",
                    "message" => "agency_ids required (one or more)"
                ]);
                exit;
            }

            $transferred = [];
            $failed = [];
            $conn->begin_transaction();
            try {
                foreach ($agencyIds as $oneId) {
                    $chk = $conn->prepare('SELECT id, agency_name FROM agencies WHERE id = ? LIMIT 1');
                    $chk->bind_param('i', $oneId);
                    $chk->execute();
                    $row = $chk->get_result()->fetch_assoc();
                    $chk->close();
                    if (!$row) {
                        $failed[] = ['agency_id' => $oneId, 'error' => 'not found'];
                        continue;
                    }
                    agency_transfer_under_one($conn, $oneId, $target_staff_id, $target_role);
                    $transferred[] = [
                        'agency_id' => (int) $row['id'],
                        'agency_name' => (string) ($row['agency_name'] ?? ''),
                    ];
                }
                if ($transferred === []) {
                    throw new RuntimeException('No agencies transferred');
                }
                $conn->commit();
            } catch (Throwable $e) {
                $conn->rollback();
                echo json_encode([
                    "status" => "error",
                    "message" => "Bulk transfer failed: " . $e->getMessage(),
                    "data" => [
                        "failed" => $failed,
                    ]
                ]);
                exit;
            }

            echo json_encode([
                "status" => "success",
                "message" => count($transferred) . " agencies moved under {$target_role} ({$target_staff_id})",
                "data" => [
                    "transferred_count" => count($transferred),
                    "failed_count" => count($failed),
                    "to_created_by_admin_id" => $target_staff_id,
                    "to_created_by_role" => $target_role,
                    "transferred" => $transferred,
                    "failed" => $failed,
                ]
            ], JSON_UNESCAPED_UNICODE);
            break;


        case 'delete':
            // ✅ Delete agency
            if (empty($agency_id) || empty($user_id)) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "agency_id and user_id are required"
                ]);
                exit;
            }
            if (agency_panel_role_limited($agencyActor)) {
                $owns = agency_creator_owns_row(
                    $conn,
                    (int) $agency_id,
                    (int) ($agencyActor['id'] ?? 0),
                    admin_staff_role($agencyActor)
                );
                if (!$owns) {
                    echo json_encode([
                        "status" => "error",
                        "message" => "You can only delete agencies created in your own panel"
                    ]);
                    exit;
                }
            } elseif ($flutterAgencyActor) {
                $owns = agency_creator_owns_row(
                    $conn,
                    (int) $agency_id,
                    (int) ($flutterAgencyActor['user']['id'] ?? 0),
                    (string) ($flutterAgencyActor['staff_key'] ?? '')
                );
                if (!$owns) {
                    echo json_encode([
                        "status" => "error",
                        "message" => "You can only delete agencies created in your own panel"
                    ]);
                    exit;
                }
            }

            // // Verify user owns the agency
            // if (!isAgencyOwner($conn, $agency_id, $user_id)) {
            //     echo json_encode([
            //         "status" => "error", 
            //         "message" => "Only agency owner can delete agency"
            //     ]);
            //     exit;
            // }

            // Start transaction
            $conn->begin_transaction();

            try {
                // Remove all agency members first
                $remove_members = $conn->prepare("DELETE FROM agency_members WHERE agency_id = ?");
                $remove_members->bind_param("i", $agency_id);
                $remove_members->execute();

                // Delete agency
                $delete_stmt = $conn->prepare("DELETE FROM agencies WHERE id = ?");
                $delete_stmt->bind_param("i", $agency_id);
                
                if ($delete_stmt->execute()) {
                    $conn->commit();
                    echo json_encode([
                        "status" => "success",
                        "message" => "Agency deleted successfully"
                    ]);
                } else {
                    $conn->rollback();
                    echo json_encode([
                        "status" => "error", 
                        "message" => "Failed to delete agency"
                    ]);
                }
            } catch (Exception $e) {
                $conn->rollback();
                echo json_encode([
                    "status" => "error", 
                    "message" => "Database error: " . $e->getMessage()
                ]);
            }
            break;

        case 'get':
            // ✅ Get specific agency
            if (empty($agency_id)) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "agency_id is required"
                ]);
                exit;
            }

            $get_stmt = $conn->prepare("
                SELECT a.*, u.username as owner_username, u.email as owner_email 
                FROM agencies a 
            JOIN users u ON (a.user_id = u.id OR CAST(a.user_id AS CHAR) COLLATE utf8mb4_unicode_ci = u.unique_user_id)
                WHERE a.id = ?
            ");
            $get_stmt->bind_param("i", $agency_id);
            $get_stmt->execute();
            $result = $get_stmt->get_result();
            
            if ($result->num_rows > 0) {
                $agency_data = $result->fetch_assoc();
                
                // Get member count (consistent with get_members)
                $members_payload = fetchAgencyMembersData($conn, $agency_id);
                $agency_data['member_count'] = $members_payload ? $members_payload['total_members'] : 0;
                $broadcasting = $members_payload ? (int) $members_payload['active_hosts'] : 0;
                $agency_data['currently_broadcasting'] = $broadcasting;
                $agency_data['active_hosts'] = $broadcasting;
                
                // Get agency diamond coins (total and 15-day period)
                $diamond_coins_data = getAgencyDiamondCoins($conn, $agency_id);
                $agency_data['total_diamond_coins'] = $diamond_coins_data['total_diamond_coins'];
                $agency_data['period_15_days_diamond_coins'] = $diamond_coins_data['period_15_days_diamond_coins'];
                $agency_data['period_start'] = $diamond_coins_data['period_start'];
                $agency_data['period_end'] = $diamond_coins_data['period_end'];
                
                echo json_encode([
                    "status" => "success",
                    "message" => "Agency retrieved successfully",
                    "data" => $agency_data
                ]);
            } else {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Agency not found"
                ]);
            }
            break;

        case 'get_all':
            // ✅ Get all agencies with owner info (optional host country filter)
            if (function_exists('agency_backfill_bd_agency_links')) {
                agency_backfill_bd_agency_links($conn);
            }
            $limit = isset($_POST['limit']) ? intval($_POST['limit']) : 10;
            $page = isset($_POST['page']) ? max(1, intval($_POST['page'])) : 1;
            $offset = isset($_POST['offset']) ? intval($_POST['offset']) : ($page - 1) * $limit;
            $filterForHost = !empty($_POST['filter_for_host']) || !empty($_POST['host_user_id']) || !empty($_POST['for_user_id']);
            $viewerCountry = null;
            $postedCountry = trim((string) ($_POST['country'] ?? $_POST['location'] ?? $_POST['filter_country'] ?? ''));
            $countryIsAll = agency_posted_country_is_all($postedCountry);
            $skipOwnedBy = false;

            if ($filterForHost) {
                $viewerCountry = country_visibility_resolve_filter($conn, [
                    'country' => $_POST['country'] ?? $_POST['location'] ?? '',
                    'user_id' => $_POST['host_user_id'] ?? $_POST['for_user_id'] ?? $_POST['user_id'] ?? '',
                ]);
            } elseif ($flutterAgencyActor) {
                $staffKey = strtolower(trim((string) ($flutterAgencyActor['staff_key'] ?? '')));
                $actorCountry = trim((string) ($flutterAgencyActor['country'] ?? ''));
                $actorIsGlobal = ($actorCountry === '' || strcasecmp($actorCountry, 'Global') === 0);
                // Staff must always stay on their owned/under agencies.
                // country=all only widens country scope — never skips ownership
                // (that was inflating Admin "Total work" to whole-country diamonds).
                $skipOwnedBy = false;
                if ($countryIsAll || $postedCountry === '') {
                    if (!$actorIsGlobal && in_array($staffKey, ['super_admin', 'bd', 'admin', 'assistant_manager', 'manager'], true)) {
                        $viewerCountry = country_visibility_normalize($actorCountry);
                    }
                } elseif ($postedCountry !== '') {
                    $viewerCountry = country_visibility_normalize($postedCountry);
                }
            } elseif ($isPanelSession) {
                $panelCountry = ($agencyActor && function_exists('admin_staff_country')) ? admin_staff_country($agencyActor) : null;
                if ($panelCountry !== null) {
                    $viewerCountry = country_visibility_normalize($panelCountry);
                } elseif ($postedCountry !== '' && !$countryIsAll) {
                    $viewerCountry = country_visibility_normalize($postedCountry);
                }
            } elseif ($postedCountry !== '' && !$countryIsAll) {
                $viewerCountry = country_visibility_normalize($postedCountry);
            }

            $where = '1=1';
            $types = '';
            $params = [];
            $exactCountry = !empty($_POST['exact_country']);
            if ($viewerCountry !== null) {
                if ($exactCountry && !$countryIsAll) {
                    $where = 'a.country = ?';
                    $types .= 's';
                    $params[] = $viewerCountry;
                } else {
                    $where = country_visibility_build_where('a.country', $viewerCountry, $types, $params);
                }
            }

            $ownedBy = 0;
            $ownedByRole = '';
            $isGodPanel = $agencyActor && function_exists('admin_staff_is_god') && admin_staff_is_god($agencyActor);
            $isPanelSession = $agencyActor && (int) ($agencyActor['id'] ?? 0) > 0;
            $panelRole = ($agencyActor && function_exists('admin_staff_role')) ? admin_staff_role($agencyActor) : '';
            // Only isolate to creator-owned agencies for Flutter in-app mobile BD actors.
            // Web panel sessions show all agencies within their country scope.
            $isolatePanel = (!$agencyActor && $flutterAgencyActor && in_array(strtolower(trim((string)($flutterAgencyActor['staff_key'] ?? ''))), ['bd', 'super_admin', 'sub_admin'], true));
            if (!$skipOwnedBy && !$filterForHost && !$isGodPanel && (!$isPanelSession || $isolatePanel)) {
                $ownedBy = agency_posted_creator_id($conn, true);
                if ($ownedBy <= 0 && $agencyActor) {
                    $ownedBy = (int) ($agencyActor['id'] ?? 0);
                }
                if ($ownedBy <= 0 && !empty($flutterAgencyActor['user']['id'])) {
                    $ownedBy = (int) $flutterAgencyActor['user']['id'];
                }
                if ($ownedBy <= 0 && $isolatePanel) {
                    $ownedBy = (int) ($agencyActor['id'] ?? 0);
                }
                $ownedByRole = agency_resolve_creator_role($flutterAgencyActor, $agencyReq);
                if ($ownedByRole === '' && $isolatePanel) {
                    $ownedByRole = $panelRole;
                }
                if ($ownedByRole === '' && !empty($flutterAgencyActor['staff_key'])) {
                    $ownedByRole = strtolower(trim((string) $flutterAgencyActor['staff_key']));
                }
            }
            if ($ownedBy > 0) {
                $staffKey = strtolower(trim((string) $ownedByRole));
                if ($staffKey === '' && !empty($flutterAgencyActor['staff_key'])) {
                    $staffKey = strtolower(trim((string) $flutterAgencyActor['staff_key']));
                }
                if (function_exists('agency_approval_staff_role_key') && $staffKey !== '') {
                    $staffKey = agency_approval_staff_role_key($staffKey);
                    $ownedByRole = $staffKey;
                }
                $aliases = agency_role_aliases($staffKey);
                $aliases = array_values(array_unique(array_filter($aliases)));
                if ($staffKey === '' || $aliases === []) {
                    // Role hat is required — never fall back to creator-only or country dump.
                    $where .= ' AND 1=0';
                } else {
                    // Every center (including BD / Super Admin): only agencies created
                    // by this user while wearing this exact role hat. No bd_agencies /
                    // country / cross-role widening.
                    $placeholders = implode(',', array_fill(0, count($aliases), '?'));
                    $where .= " AND a.created_by_admin_id = ? AND LOWER(TRIM(IFNULL(a.created_by_role, ''))) IN ($placeholders)";
                    $types .= 'i' . str_repeat('s', count($aliases));
                    $params[] = $ownedBy;
                    foreach ($aliases as $alias) {
                        $params[] = strtolower($alias);
                    }
                }
            } elseif (!$skipOwnedBy && !$filterForHost && !$isGodPanel && !$isPanelSession) {
                // Do not dump every agency (or country-wide list) when staff id is missing.
                $where .= ' AND 1=0';
            }

            $search = trim((string) ($_POST['search'] ?? $_GET['search'] ?? ''));
            $cleanSearch = ltrim($search, '#');
            if ($cleanSearch !== '') {
                if (ctype_digit($cleanSearch)) {
                    $searchInt = (int) $cleanSearch;
                    $searchLike = '%' . $cleanSearch . '%';
                    $where .= " AND (a.user_id = ? OR u.unique_user_id = ? OR a.id = ? OR a.agency_code = ? OR a.agency_name LIKE ? OR u.username LIKE ?)";
                    $types .= 'isssss';
                    $params[] = $searchInt;
                    $params[] = $cleanSearch;
                    $params[] = $searchInt;
                    $params[] = $cleanSearch;
                    $params[] = $searchLike;
                    $params[] = $searchLike;
                } else {
                    $searchLike = '%' . $cleanSearch . '%';
                    $where .= " AND (a.agency_name LIKE ? OR a.agency_code = ? OR a.agency_code LIKE ? OR u.username LIKE ? OR u.unique_user_id LIKE ?)";
                    $types .= 'sssss';
                    $params[] = $searchLike;
                    $params[] = $cleanSearch;
                    $params[] = $searchLike;
                    $params[] = $searchLike;
                    $params[] = $searchLike;
                }
            }

            $sql = "
                SELECT 
                    a.*, 
                    u.username as owner_username,
                    u.email as owner_email,
                    u.unique_user_id as owner_unique_id,
                    u.profile_url as owner_profile_url,
                    a.logo_url as logo_url,
                    a.logo_url as profile_url,
                    (SELECT COUNT(*) FROM agency_members am WHERE am.agency_id = a.id) + 1 as member_count,
                    (SELECT COUNT(*) FROM agency_members am WHERE am.agency_id = a.id) + 1 as host
                FROM agencies a 
                LEFT JOIN users u ON (u.id = a.user_id OR u.unique_user_id = CAST(a.user_id AS CHAR) COLLATE utf8mb4_unicode_ci)
                WHERE $where
                ORDER BY a.created_at DESC 
                LIMIT ? OFFSET ?
            ";
            $types .= 'ii';
            $params[] = $limit;
            $params[] = $offset;

            $get_all_stmt = $conn->prepare($sql);
            if (!$get_all_stmt) {
                echo json_encode([
                    "status" => "error",
                    "message" => "Database error: " . $conn->error
                ]);
                break;
            }
            $get_all_stmt->bind_param($types, ...$params);
            $get_all_stmt->execute();
            $result = $get_all_stmt->get_result();
            
            $agencies = [];
            $rawRows = [];
            while ($row = $result->fetch_assoc()) {
                $rawRows[] = $row;
            }
            $get_all_stmt->close();
            $stats = getAgenciesListStatsBatch($conn, array_column($rawRows, 'id'));
            $zeroFlags = agency_salary_flags_batch($conn, array_column($rawRows, 'id'));
            foreach ($rawRows as $row) {
                $aid = (int) ($row['id'] ?? 0);
                $diamond_coins_data = $stats[$aid] ?? [
                    'total_diamond_coins' => 0,
                    'period_15_days_diamond_coins' => 0,
                    'period_start' => null,
                    'period_end' => null,
                    'total_member_diamonds' => 0,
                ];
                $agMonthStats = function_exists('flutter_staff_agency_month_stats')
                    ? flutter_staff_agency_month_stats($conn, $aid)
                    : ['this_month_agency_diamonds' => 0, 'last_month_agency_diamonds' => 0, 'active_hosts' => 0];

                $row['total_diamond_coins'] = $diamond_coins_data['total_diamond_coins'];
                $row['period_15_days_diamond_coins'] = $diamond_coins_data['period_15_days_diamond_coins'];
                $row['this_month_agency_diamonds'] = (int) $agMonthStats['this_month_agency_diamonds'];
                $agencyIsPk = agency_salary_country_is_pakistan((string) ($row['country'] ?? ''));
                $hostZ = $agencyIsPk || !empty($zeroFlags[$aid]['host_zeroed']);
                $agentZ = $agencyIsPk || !empty($zeroFlags[$aid]['agent_zeroed']);
                $diamondsZ = $agencyIsPk || !empty($zeroFlags[$aid]['diamonds_zeroed']);
                $row['this_month_agency_diamonds'] = agency_salary_apply_diamonds(
                    (int) $row['this_month_agency_diamonds'],
                    $diamondsZ
                );
                $hostRaw = function_exists('agency_host_salary_usd')
                    ? agency_host_salary_usd((int) $row['this_month_agency_diamonds'])
                    : round(((int) $row['this_month_agency_diamonds']) * 0.60 / 1000000.0, 2);
                $agentRaw = function_exists('agency_agent_salary_usd')
                    ? agency_agent_salary_usd((int) $row['this_month_agency_diamonds'])
                    : round(((int) $row['this_month_agency_diamonds']) * 0.20 / 1000000.0, 2);
                $row['this_month_agency_dollars'] = agency_salary_apply_host($hostRaw, $hostZ);
                $row['this_month_agent_dollars'] = agency_salary_apply_agent($agentRaw, $agentZ);
                $row['salary_host_zeroed'] = $hostZ;
                $row['salary_agent_zeroed'] = $agentZ;
                $row['salary_diamonds_zeroed'] = $diamondsZ;
                $row['period_start'] = $diamond_coins_data['period_start'];
                $row['period_end'] = $diamond_coins_data['period_end'];
                $row['total_member_diamonds'] = $diamond_coins_data['total_member_diamonds'];
                $row['donation'] = (float) ($diamond_coins_data['donation'] ?? $diamond_coins_data['total_diamond_coins'] ?? 0);
                $row['total_donation'] = $row['donation'];
                $row['host'] = (int) ($row['host'] ?? $row['member_count'] ?? 0);
                $row['member_count'] = (int) ($row['member_count'] ?? $row['host'] ?? 0);
                $row['active_hosts'] = (int) ($agMonthStats['active_hosts'] ?? 0);
                $row['currently_broadcasting'] = $row['active_hosts'];
                $row['owner_unique_id'] = (string) ($row['owner_unique_id'] ?? '');
                $row['profile_url'] = (string) ($row['logo_url'] ?? $row['owner_profile_url'] ?? $row['profile_url'] ?? '');
                $row['team_salary'] = isset($row['team_salary']) ? (float) $row['team_salary'] : 0.0;
                $row['recharge'] = isset($row['recharge']) ? (float) $row['recharge'] : 0.0;
                if ($agencyIsPk) {
                    $row['total_diamond_coins'] = 0;
                    $row['period_15_days_diamond_coins'] = 0;
                    $row['total_member_diamonds'] = 0;
                    $row['donation'] = 0;
                    $row['total_donation'] = 0;
                    $row['team_salary'] = 0;
                }
                $agencies[] = agency_country_format_row($row);
            }
            
            // Get total count
            $countSql = "SELECT COUNT(*) as total FROM agencies a LEFT JOIN users u ON (u.id = a.user_id OR u.unique_user_id = CAST(a.user_id AS CHAR) COLLATE utf8mb4_unicode_ci) WHERE $where";
            $countTypes = substr($types, 0, -2);
            $countParams = array_slice($params, 0, -2);
            $count_stmt = $conn->prepare($countSql);
            if ($count_stmt && $countTypes !== '') {
                $count_stmt->bind_param($countTypes, ...$countParams);
                $count_stmt->execute();
                $total_count = (int) $count_stmt->get_result()->fetch_assoc()['total'];
                $count_stmt->close();
            } else {
                $count_result = $conn->query($countSql);
                $total_count = $count_result ? (int) $count_result->fetch_assoc()['total'] : count($agencies);
            }
            
            $treeActorId = $ownedBy > 0 ? $ownedBy : ($agencyActorId > 0 ? $agencyActorId : 0);
            $treeActorRole = $ownedByRole !== '' ? $ownedByRole : $panelRole;
            if ($treeActorRole === '' && !empty($flutterAgencyActor['staff_key'])) {
                $treeActorRole = strtolower(trim((string) $flutterAgencyActor['staff_key']));
            }
            $treeActorCountry = is_array($flutterAgencyActor)
                ? trim((string) ($flutterAgencyActor['country'] ?? ''))
                : '';
            if ($treeActorRole === 'manager' && $treeActorCountry !== '' && function_exists('flutter_staff_country_created_totals')) {
                $tree = flutter_staff_country_created_totals($conn, $treeActorCountry);
            } elseif ($treeActorId > 0 && $treeActorRole !== '' && function_exists('flutter_staff_tree_totals')) {
                $tree = flutter_staff_tree_totals($conn, $treeActorId, $treeActorRole);
            } else {
                $tree = ['tree_this_month_diamonds' => 0, 'tree_last_month_diamonds' => 0, 'tree_active_hosts' => 0];
            }
            if (agency_salary_admin_work_is_zero($treeActorRole, $treeActorCountry)) {
                $tree['tree_this_month_diamonds'] = 0;
                $tree['tree_last_month_diamonds'] = 0;
            }

            $listPayload = [
                "status" => "success",
                "message" => "Agencies retrieved successfully",
                "data" => [
                    "total_agencies" => $total_count,
                    "total_pages" => $limit > 0 ? ceil($total_count / $limit) : 1,
                    "current_page" => $limit > 0 ? floor($offset / $limit) + 1 : 1,
                    "tree_this_month_diamonds" => (int) $tree['tree_this_month_diamonds'],
                    "tree_last_month_diamonds" => (int) $tree['tree_last_month_diamonds'],
                    "tree_active_hosts" => (int) $tree['tree_active_hosts'],
                    "agencies" => $agencies,
                    "filter" => [
                        "country" => $countryIsAll ? 'all' : $viewerCountry,
                        "filter_for_host" => $filterForHost,
                        "created_by_admin_id" => $ownedBy > 0 ? $ownedBy : null,
                        "created_by_role" => $ownedByRole !== '' ? $ownedByRole : null,
                    ],
                    "countries" => agency_list_countries($conn),
                ]
            ];
            echo json_encode($listPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            break;

        case 'add_member':
            // ✅ Add member to agency
            if (empty($agency_id) || empty($member_user_id) || empty($user_id)) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "agency_id, member_user_id, and user_id are required"
                ]);
                exit;
            }

            // // Verify user owns the agency
            // if (!isAgencyOwner($conn, $agency_id, $user_id)) {
            //     echo json_encode([
            //         "status" => "error", 
            //         "message" => "Only agency owner can add members"
            //     ]);
            //     exit;
            // }

            $raw_member_id = trim((string)($_POST['member_user_id'] ?? ''));
            // Check if member exists by ID or unique_user_id
            $check_member = $conn->prepare("SELECT id, username, email FROM users WHERE id = ? OR unique_user_id = ? LIMIT 1");
            $check_member->bind_param("is", $member_user_id, $raw_member_id);
            $check_member->execute();
            $member_result = $check_member->get_result();
            
            if ($member_result->num_rows === 0) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Member user not found"
                ]);
                exit;
            }
            $member_data = $member_result->fetch_assoc();
            $actual_user_id = (int)$member_data['id'];

            // Check if member is already in agency
            $check_existing = $conn->prepare("SELECT id FROM agency_members WHERE agency_id = ? AND user_id = ?");
            $check_existing->bind_param("ii", $agency_id, $actual_user_id);
            $check_existing->execute();
            
            if ($check_existing->get_result()->num_rows > 0) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "User is already a member of this agency"
                ]);
                exit;
            }

            $add_member_stmt = $conn->prepare("
                INSERT INTO agency_members (agency_id, user_id, joined_at) 
                VALUES (?, ?, NOW())
            ");
            $add_member_stmt->bind_param("ii", $agency_id, $actual_user_id);
            
            if ($add_member_stmt->execute()) {
                if (!function_exists('user_tag_assign') && is_file(__DIR__ . '/user_tag_helper.php')) {
                    require_once __DIR__ . '/user_tag_helper.php';
                }
                if (function_exists('user_tag_assign')) {
                    user_tag_assign($conn, $actual_user_id, 'Host');
                }

                echo json_encode([
                    "status" => "success",
                    "message" => "Member added successfully",
                    "data" => $member_data
                ]);
            } else {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Failed to add member"
                ]);
            }
            break;

        case 'remove_member':
            // ✅ Remove member from agency
            if (empty($agency_id) || empty($member_user_id) || empty($user_id)) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "agency_id, member_user_id, and user_id are required"
                ]);
                exit;
            }

            // // Verify user owns the agency
            // if (!isAgencyOwner($conn, $agency_id, $user_id)) {
            //     echo json_encode([
            //         "status" => "error", 
            //         "message" => "Only agency owner can remove members"
            //     ]);
            //     exit;
            // }

            $remove_member_stmt = $conn->prepare("
                DELETE FROM agency_members WHERE agency_id = ? AND user_id = ?
            ");
            $remove_member_stmt->bind_param("ii", $agency_id, $member_user_id);
            
            if ($remove_member_stmt->execute()) {
                echo json_encode([
                    "status" => "success",
                    "message" => "Member removed successfully"
                ]);
            } else {
                echo json_encode([
                    "status" => "error", 
                    "message" => "Failed to remove member"
                ]);
            }
            break;

        case 'get_members':
            if (empty($agency_id)) {
                echo json_encode([
                    "status" => "error", 
                    "message" => "agency_id is required"
                ]);
                exit;
            }

            $memberData = fetchAgencyMembersData($conn, (int)$agency_id);
            if (!$memberData) {
                echo json_encode([
                    "status" => "error",
                    "message" => "Agency not found"
                ]);
                exit;
            }

            // Host panel: a team member who is not the agency owner only sees their own row.
            $viewerId = (int) ($user_id ?? 0);
            if ($viewerId <= 0) {
                $viewerId = (int) ($_POST['host_user_id'] ?? $_POST['for_user_id'] ?? 0);
            }
            $ownerId = (int) ($memberData['owner_id'] ?? 0);
            $viewerIsStaff = $agencyActor || $flutterAgencyActor;
            if ($viewerId > 0 && $viewerId !== $ownerId && !$viewerIsStaff) {
                $own = [];
                foreach ($memberData['members'] as $member) {
                    if ((int) ($member['user_id'] ?? 0) === $viewerId) {
                        $own[] = $member;
                    }
                }
                $memberData['members'] = $own;
                $memberData['total_members'] = count($own);
                $memberData['active_hosts'] = 0;
                $memberData['total_agency_tenure_diamonds'] = 0;
                $memberData['total_this_month_agency_diamonds'] = 0;
                $memberData['total_today_agency_diamonds'] = 0;
                $memberData['host_salary'] = 0;
                foreach ($own as $member) {
                    if (!empty($member['is_active'])) {
                        $memberData['active_hosts']++;
                    }
                    $memberData['total_agency_tenure_diamonds'] += (int) ($member['agency_tenure_diamonds'] ?? 0);
                    $memberData['total_this_month_agency_diamonds'] += (int) ($member['this_month_agency_diamonds'] ?? 0);
                    $memberData['total_today_agency_diamonds'] += (int) ($member['today_agency_diamonds'] ?? 0);
                    $memberData['host_salary'] += (float) ($member['host_salary'] ?? 0);
                }
                $memberData['agency_salary_usd'] = 0;
            }

            echo json_encode([
                "status" => "success",
                "message" => "Agency members retrieved successfully",
                "total_members" => $memberData['total_members'],
                "active_hosts" => $memberData['active_hosts'],
                "total_agency_tenure_diamonds" => $memberData['total_agency_tenure_diamonds'],
                "total_this_month_agency_diamonds" => $memberData['total_this_month_agency_diamonds'],
                "total_today_agency_diamonds" => $memberData['total_today_agency_diamonds'],
                "host_salary" => $memberData['host_salary'],
                "agency_salary_usd" => $memberData['agency_salary_usd'],
                "salary_host_zeroed" => !empty($memberData['salary_host_zeroed']),
                "salary_agent_zeroed" => !empty($memberData['salary_agent_zeroed']),
                "salary_diamonds_zeroed" => !empty($memberData['salary_diamonds_zeroed']),
                // tenure alias only — not wallet / diamond_coins / lifetime balance
                "total_member_diamonds" => $memberData['total_agency_tenure_diamonds'],
                "data" => $memberData['members'],
                "members" => $memberData['members']
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            break;

        case 'get_agencies_report':
            $reportCountryRaw = trim((string) ($_POST['country'] ?? $_POST['location'] ?? $_POST['filter_country'] ?? ''));
            $reportCountry = country_visibility_normalize($reportCountryRaw);
            if ($agencyActor && function_exists('admin_staff_is_country_super') && admin_staff_is_country_super($agencyActor)) {
                $forcedCountry = admin_staff_country($agencyActor);
                if ($forcedCountry) {
                    $reportCountry = $forcedCountry;
                }
            }

            $reportSql = "
                SELECT 
                    a.*,
                    u.username AS owner_username,
                    u.email AS owner_email,
                    (SELECT COUNT(*) FROM agency_members am WHERE am.agency_id = a.id) + 1 AS member_count
                FROM agencies a
                LEFT JOIN users u ON (u.id = a.user_id OR u.unique_user_id = CAST(a.user_id AS CHAR) COLLATE utf8mb4_unicode_ci)
            ";
            $reportTypes = '';
            $reportParams = [];
            $reportPanelCountry = ($agencyActor && function_exists('admin_staff_country')) ? admin_staff_country($agencyActor) : null;
            if ($agencyActor && $reportPanelCountry !== null) {
                $reportCountry = country_visibility_normalize($reportPanelCountry);
            }
            if ($reportCountry !== null && $reportCountry !== '') {
                $reportSql .= ' WHERE a.country = ? ';
                $reportTypes = 's';
                $reportParams[] = $reportCountry;
            }
            $reportPanelRole = ($agencyActor && function_exists('admin_staff_role')) ? admin_staff_role($agencyActor) : '';
            if ($reportPanelRole === '' && !empty($flutterAgencyActor['staff_key'])) {
                $reportPanelRole = strtolower(trim((string) $flutterAgencyActor['staff_key']));
            }
            // Only Flutter in-app actors isolate to creator-owned agencies in PDF exports.
            // Web panel sessions export all agencies in their country scope.
            if (!$agencyActor && $flutterAgencyActor && in_array($reportPanelRole, ['bd', 'super_admin', 'sub_admin'], true)) {
                $reportCreator = (int) ($agencyActor['id'] ?? 0);
                if ($reportCreator <= 0 && !empty($flutterAgencyActor['user']['id'])) {
                    $reportCreator = (int) $flutterAgencyActor['user']['id'];
                }
                $reportRoleKey = function_exists('agency_approval_staff_role_key')
                    ? agency_approval_staff_role_key($reportPanelRole)
                    : $reportPanelRole;
                $reportAliases = function_exists('agency_role_aliases')
                    ? agency_role_aliases($reportRoleKey)
                    : [$reportRoleKey];
                $reportAliases = array_values(array_unique(array_filter($reportAliases)));
                if ($reportCreator > 0 && $reportAliases !== []) {
                    $aliasSql = implode(',', array_fill(0, count($reportAliases), '?'));
                    $reportSql .= ($reportTypes !== '' ? ' AND ' : ' WHERE ')
                        . "a.created_by_admin_id = ? AND LOWER(TRIM(IFNULL(a.created_by_role, ''))) IN ($aliasSql) ";
                    $reportTypes .= 'i' . str_repeat('s', count($reportAliases));
                    $reportParams[] = $reportCreator;
                    foreach ($reportAliases as $alias) {
                        $reportParams[] = strtolower($alias);
                    }
                } else {
                    $reportSql .= ($reportTypes !== '' ? ' AND ' : ' WHERE ') . ' 1=0 ';
                }
            }
            $reportSql .= ' ORDER BY a.created_at DESC';

            $reportStmt = null;
            if ($reportTypes !== '') {
                $reportStmt = $conn->prepare($reportSql);
                if (!$reportStmt) {
                    echo json_encode(['status' => 'error', 'message' => 'Failed to load report']);
                    break;
                }
                $reportStmt->bind_param($reportTypes, ...$reportParams);
                $reportStmt->execute();
                $reportResult = $reportStmt->get_result();
            } else {
                $reportResult = $conn->query($reportSql);
            }

            $agencies = [];
            if ($reportResult) {
                while ($row = $reportResult->fetch_assoc()) {
                    $memberData = fetchAgencyMembersData($conn, (int)$row['id']);
                    $agencies[] = [
                        'id' => (int)$row['id'],
                        'user_id' => (int)$row['user_id'],
                        'agency_name' => $row['agency_name'],
                        'agency_code' => $row['agency_code'],
                        'country' => $row['country'] ?? '',
                        'member_count' => (int)$row['member_count'],
                        'total_member_diamonds' => $memberData ? (float)$memberData['total_member_diamonds'] : getAgencyMembersDiamondBalance($conn, (int)$row['id']),
                        'members' => $memberData ? $memberData['members'] : [],
                    ];
                }
            }
            if ($reportStmt instanceof mysqli_stmt) {
                $reportStmt->close();
            }

            echo json_encode([
                "status" => "success",
                "message" => "Agencies report generated",
                "data" => [
                    "generated_at" => date('Y-m-d H:i:s'),
                    "country" => $reportCountry ?: 'all',
                    "total_agencies" => count($agencies),
                    "agencies" => $agencies,
                ]
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'get_all_users':
            // ✅ Get all users
            $limit = isset($_POST['limit']) ? intval($_POST['limit']) : 100;
            $offset = isset($_POST['offset']) ? intval($_POST['offset']) : 0;
            
            $get_users_stmt = $conn->prepare("
                SELECT id, username, email, country, gender, created_at 
                FROM users 
                ORDER BY created_at DESC 
                LIMIT ? OFFSET ?
            ");
            $get_users_stmt->bind_param("ii", $limit, $offset);
            $get_users_stmt->execute();
            $result = $get_users_stmt->get_result();
            
            $users = [];
            while ($row = $result->fetch_assoc()) {
                $users[] = $row;
            }
            
            // Get total count
            $count_stmt = $conn->prepare("SELECT COUNT(*) as total FROM users");
            $count_stmt->execute();
            $total_count = $count_stmt->get_result()->fetch_assoc()['total'];
            
            echo json_encode([
                "status" => "success",
                "message" => "Users retrieved successfully",
                "data" => [
                    "total_users" => $total_count,
                    "users" => $users
                ]
            ]);
            break;

        case 'get_user':
        case 'confirm_user':
        case 'check_user':
            $lookupRef = $_POST['user_id'] ?? $_POST['target_user_id'] ?? $_POST['owner_user_id'] ?? '';
            $actorId = 0;
            if ($flutterAgencyActor && !empty($flutterAgencyActor['user']['id'])) {
                $actorId = (int) $flutterAgencyActor['user']['id'];
            } elseif ($agencyActor) {
                $actorId = (int) ($agencyActor['id'] ?? 0);
            }
            $confirm = agency_confirm_target_user($conn, $lookupRef, $actorId, $agencyReq);
            if (!$confirm['data']) {
                echo json_encode([
                    'status' => 'error',
                    'message' => $confirm['message'],
                    'can_assign' => false,
                ]);
                break;
            }
            echo json_encode([
                'status' => 'success',
                'message' => $confirm['message'],
                'can_assign' => !empty($confirm['data']['can_assign']),
                'is_self' => !empty($confirm['data']['is_self']),
                'allow_self' => !empty($confirm['data']['allow_self']),
                'data' => $confirm['data']['user'],
                'confirm' => $confirm['data'],
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            break;

  case 'get_stats':
            // Get dashboard statistics
            $targetAgencyId = (int)($_POST['agency_id'] ?? $_GET['agency_id'] ?? $agency_id ?? 0);
            $statsRole = ($agencyActor && function_exists('admin_staff_role')) ? admin_staff_role($agencyActor) : '';
            $statsGod = $agencyActor && function_exists('admin_staff_is_god') && admin_staff_is_god($agencyActor);
            $statsPanelCountry = ($agencyActor && function_exists('admin_staff_country')) ? admin_staff_country($agencyActor) : null;
            $statsIsolate = (!$agencyActor && $flutterAgencyActor);
            $total_agencies = 0;
            $total_members = 0;
            $total_users = 0;

            if ($statsGod || ($agencyActor && $statsPanelCountry === null && !$statsIsolate)) {
                $agencies_stmt = $conn->prepare("SELECT COUNT(*) as total FROM agencies");
                $agencies_stmt->execute();
                $total_agencies = (int)$agencies_stmt->get_result()->fetch_assoc()['total'];
                $agencies_stmt->close();

                $members_stmt = $conn->prepare("SELECT COUNT(*) as total FROM agency_members");
                $members_stmt->execute();
                $total_members = (int)$members_stmt->get_result()->fetch_assoc()['total'];
                $members_stmt->close();

                $users_stmt = $conn->prepare("SELECT COUNT(*) as total FROM users");
                $users_stmt->execute();
                $total_users = (int)$users_stmt->get_result()->fetch_assoc()['total'];
                $users_stmt->close();
            } elseif ($agencyActor && $statsPanelCountry !== null) {
                // Country-scoped Admin / Sub-Admin in Web Panel: count all agencies and members in their country
                $normCountry = country_visibility_normalize($statsPanelCountry);
                $agencies_stmt = $conn->prepare("SELECT COUNT(*) as total FROM agencies WHERE country = ? OR country = 'Global'");
                if ($agencies_stmt) {
                    $agencies_stmt->bind_param("s", $normCountry);
                    $agencies_stmt->execute();
                    $total_agencies = (int)$agencies_stmt->get_result()->fetch_assoc()['total'];
                    $agencies_stmt->close();
                }

                $members_stmt = $conn->prepare("
                    SELECT COUNT(*) as total 
                    FROM agency_members am
                    INNER JOIN agencies a ON a.id = am.agency_id
                    WHERE a.country = ? OR a.country = 'Global'
                ");
                if ($members_stmt) {
                    $members_stmt->bind_param("s", $normCountry);
                    $members_stmt->execute();
                    $total_members = (int)$members_stmt->get_result()->fetch_assoc()['total'];
                    $members_stmt->close();
                }

                $users_stmt = $conn->prepare("SELECT COUNT(*) as total FROM users WHERE country = ?");
                if ($users_stmt) {
                    $users_stmt->bind_param("s", $normCountry);
                    $users_stmt->execute();
                    $total_users = (int)$users_stmt->get_result()->fetch_assoc()['total'];
                    $users_stmt->close();
                }
            } elseif ($statsIsolate) {
                $statsCreator = 0;
                $statsRoleKey = '';
                if ($flutterAgencyActor) {
                    $statsCreator = (int) ($flutterAgencyActor['user']['id'] ?? 0);
                    $statsRoleKey = (string) ($flutterAgencyActor['staff_key'] ?? '');
                } else {
                    $statsCreator = (int) ($agencyActor['id'] ?? 0);
                    $statsRoleKey = $statsRole;
                }
                if (function_exists('agency_approval_staff_role_key') && $statsRoleKey !== '') {
                    $statsRoleKey = agency_approval_staff_role_key($statsRoleKey);
                }
                $statsAliases = function_exists('agency_role_aliases') ? agency_role_aliases($statsRoleKey) : [$statsRoleKey];
                $statsAliases = array_values(array_unique(array_filter($statsAliases)));
                if ($statsCreator > 0 && $statsAliases !== []) {
                    $aliasSql = implode(',', array_fill(0, count($statsAliases), '?'));
                    $types = 'i' . str_repeat('s', count($statsAliases));
                    $params = array_merge([$statsCreator], array_map('strtolower', $statsAliases));
                    $agencies_stmt = $conn->prepare("
                        SELECT COUNT(*) AS total
                        FROM agencies a
                        WHERE a.created_by_admin_id = ?
                          AND LOWER(TRIM(IFNULL(a.created_by_role, ''))) IN ($aliasSql)
                    ");
                    if ($agencies_stmt) {
                        $agencies_stmt->bind_param($types, ...$params);
                        $agencies_stmt->execute();
                        $total_agencies = (int) ($agencies_stmt->get_result()->fetch_assoc()['total'] ?? 0);
                        $agencies_stmt->close();
                    }
                    $members_stmt = $conn->prepare("
                        SELECT COUNT(*) AS total
                        FROM agency_members am
                        INNER JOIN agencies a ON a.id = am.agency_id
                        WHERE a.created_by_admin_id = ?
                          AND LOWER(TRIM(IFNULL(a.created_by_role, ''))) IN ($aliasSql)
                    ");
                    if ($members_stmt) {
                        $members_stmt->bind_param($types, ...$params);
                        $members_stmt->execute();
                        $total_members = (int) ($members_stmt->get_result()->fetch_assoc()['total'] ?? 0);
                        $members_stmt->close();
                    }
                }
            }
            
            $agencyStats = null;
            if ($targetAgencyId > 0) {
                $agencyStats = fetchAgencyMembersData($conn, $targetAgencyId);
            }

            // Only this agency. A platform-wide count was showing every live host (about 1,054) on one Agency Centre.
            $activeHostCount = $agencyStats ? (int) $agencyStats['active_hosts'] : 0;

            $statsData = [
                "total_agencies" => $total_agencies,
                "total_members" => $total_members,
                "total_users" => $total_users,
                "active_today" => $activeHostCount,
                "active_hosts" => $activeHostCount,
                "active_host_count" => $activeHostCount,
                "broadcasting_hosts" => $activeHostCount,
                "currently_broadcasting" => $activeHostCount,
                "online_hosts" => $activeHostCount,
            ];

            if ($agencyStats) {
                $statsData["agency_id"] = $agencyStats['agency_id'];
                $statsData["agency_name"] = $agencyStats['agency_name'];
                $statsData["active_hosts"] = $agencyStats['active_hosts'];
                $statsData["total_agency_tenure_diamonds"] = $agencyStats['total_agency_tenure_diamonds'];
                $statsData["total_this_month_agency_diamonds"] = $agencyStats['total_this_month_agency_diamonds'];
                $statsData["total_today_agency_diamonds"] = $agencyStats['total_today_agency_diamonds'];
                $statsData["host_salary"] = $agencyStats['host_salary'];
                $statsData["agency_salary_usd"] = $agencyStats['agency_salary_usd'];
                $statsData["salary_host_zeroed"] = !empty($agencyStats['salary_host_zeroed']);
                $statsData["salary_agent_zeroed"] = !empty($agencyStats['salary_agent_zeroed']);
                $statsData["salary_diamonds_zeroed"] = !empty($agencyStats['salary_diamonds_zeroed']);
                // tenure alias only — not wallet / diamond_coins / lifetime balance
                $statsData["total_member_diamonds"] = $agencyStats['total_agency_tenure_diamonds'];
            }

            echo json_encode([
                "status" => "success",
                "message" => "Statistics retrieved successfully",
                "data" => $statsData
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            break;

        case 'preview_agent_commission':
            $targetUserId = $user_id ? $user_id : (isset($_POST['user_id']) ? intval($_POST['user_id']) : 0);
            $targetAgencyId = $agency_id ? $agency_id : (isset($_POST['agency_id']) ? intval($_POST['agency_id']) : 0);

            if ($targetUserId <= 0 && isset($_POST['user_id'])) {
                $targetUserId = agency_resolve_owner_id($conn, $_POST['user_id']);
            }

            if ($targetAgencyId <= 0 && $targetUserId > 0) {
                $ownerChk = $conn->prepare("SELECT id FROM agencies WHERE user_id = ? LIMIT 1");
                if ($ownerChk) {
                    $ownerChk->bind_param("i", $targetUserId);
                    $ownerChk->execute();
                    $oRow = $ownerChk->get_result()->fetch_assoc();
                    if ($oRow) {
                        $targetAgencyId = (int) $oRow['id'];
                    }
                    $ownerChk->close();
                }
            }

            if ($targetAgencyId <= 0) {
                echo json_encode([
                    "status" => "error",
                    "message" => "Agency ID is required",
                    "enabled" => true
                ], JSON_UNESCAPED_UNICODE);
                break;
            }

            // Verify owner
            $ownerVerif = $conn->prepare("SELECT id, user_id FROM agencies WHERE id = ? LIMIT 1");
            if ($ownerVerif) {
                $ownerVerif->bind_param("i", $targetAgencyId);
                $ownerVerif->execute();
                $vRow = $ownerVerif->get_result()->fetch_assoc();
                $ownerVerif->close();
                if (!$vRow) {
                    echo json_encode([
                        "status" => "error",
                        "message" => "Agency not found",
                        "enabled" => true
                    ], JSON_UNESCAPED_UNICODE);
                    break;
                }
                if ($targetUserId > 0 && (int) $vRow['user_id'] !== $targetUserId) {
                    echo json_encode([
                        "status" => "error",
                        "message" => "Only the agency owner can view commission",
                        "enabled" => true
                    ], JSON_UNESCAPED_UNICODE);
                    break;
                }
            }

            $calc = agency_calculate_unsettled_host_diamonds($conn, $targetAgencyId);
            if (empty($calc['enabled'])) {
                echo json_encode([
                    "status" => "error",
                    "message" => agency_commission_disabled_message($conn),
                    "enabled" => false
                ], JSON_UNESCAPED_UNICODE);
                break;
            }
            echo json_encode([
                "status" => "success",
                "enabled" => true,
                "data" => [
                    "host_diamonds" => (int) ($calc['host_diamonds'] ?? 0),
                    "commission_usd" => (float) ($calc['commission_usd'] ?? 0.0),
                    "diamonds_credited" => (int) ($calc['diamonds_credited'] ?? 0),
                    "enabled" => true
                ]
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'collect_agent_commission':
            $targetUserId = $user_id ? $user_id : (isset($_POST['user_id']) ? intval($_POST['user_id']) : 0);
            $targetAgencyId = $agency_id ? $agency_id : (isset($_POST['agency_id']) ? intval($_POST['agency_id']) : 0);

            if ($targetUserId <= 0 && isset($_POST['user_id'])) {
                $targetUserId = agency_resolve_owner_id($conn, $_POST['user_id']);
            }

            if ($targetAgencyId <= 0 && $targetUserId > 0) {
                $ownerChk = $conn->prepare("SELECT id FROM agencies WHERE user_id = ? LIMIT 1");
                if ($ownerChk) {
                    $ownerChk->bind_param("i", $targetUserId);
                    $ownerChk->execute();
                    $oRow = $ownerChk->get_result()->fetch_assoc();
                    if ($oRow) {
                        $targetAgencyId = (int) $oRow['id'];
                    }
                    $ownerChk->close();
                }
            }

            if ($targetAgencyId <= 0 || $targetUserId <= 0) {
                echo json_encode([
                    "status" => "error",
                    "message" => "Agency ID and User ID are required",
                    "enabled" => true
                ], JSON_UNESCAPED_UNICODE);
                break;
            }

            $collectRes = agency_collect_agent_commission($conn, $targetAgencyId, $targetUserId);
            echo json_encode($collectRes, JSON_UNESCAPED_UNICODE);
            break;
    }
    
} catch (Throwable $e) {
    echo json_encode([
        "status" => "error", 
        "message" => "Database error: " . $e->getMessage() . " | trace: " . $e->getTraceAsString()
    ], JSON_UNESCAPED_UNICODE);
}














































