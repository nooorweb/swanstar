<?php
/**
 * Room country filtering — Sukoon: same-country only. Oniza/other: all countries (optional ?country=).
 */

function room_app_requires_country_filter(): bool
{
    $base = strtolower(trim((string) (getenv('APP_BASE_URL') ?: '')));
    $host = strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? '')));
    foreach (['swanstarvoice.online', 'swanstarvoice.online'] as $needle) {
        if ($base !== '' && strpos($base, $needle) !== false) {
            return true;
        }
        if ($host !== '' && strpos($host, $needle) !== false) {
            return true;
        }
    }
    // WS CLI workers often lack HTTP_HOST; detect via DB name (websocket_config default: swanstar_api).
    $db = strtolower(trim((string) (getenv('DB_NAME') ?: '')));
    if ($db !== '' && (strpos($db, 'shaheen') !== false || strpos($db, 'sukoon') !== false)) {
        return true;
    }
    // Opt out only for Oniza brand.
    foreach (['swanstarvoice.online'] as $needle) {
        if ($base !== '' && strpos($base, $needle) !== false) {
            return false;
        }
        if ($host !== '' && strpos($host, $needle) !== false) {
            return false;
        }
    }
    return false;
}

/** Whether join/search must enforce same-country. */
function room_country_join_enforced(): bool
{
    if (room_app_requires_country_filter()) {
        return true;
    }
    // Opt out only for Oniza brand (path / host / base URL).
    $dir = strtolower(str_replace('\\', '/', __DIR__));
    if (strpos($dir, 'oniza') !== false) {
        return false;
    }
    $base = strtolower(trim((string) (getenv('APP_BASE_URL') ?: '')));
    $host = strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? '')));
    foreach (['swanstarvoice.online'] as $needle) {
        if ($base !== '' && strpos($base, $needle) !== false) {
            return false;
        }
        if ($host !== '' && strpos($host, $needle) !== false) {
            return false;
        }
    }
    // Fail closed everywhere else (Sukoon/Shaheen, unknown deploy paths, WS CLI).
    return true;
}

/**
 * Alias map → ISO-2. Shared with flexible matching (PK / Pakistan / pak / 🇵🇰).
 * @return array<string, string>
 */
function room_country_alias_map(): array
{
    static $map = null;
    if ($map !== null) {
        return $map;
    }
    if (function_exists('game_win_country_alias_map')) {
        $map = game_win_country_alias_map();
        return $map;
    }
    $map = [
        'pk' => 'PK', 'pak' => 'PK', 'pakistan' => 'PK',
        'ph' => 'PH', 'phil' => 'PH', 'philippines' => 'PH',
        'ng' => 'NG', 'nigeria' => 'NG',
        'in' => 'IN', 'ind' => 'IN', 'india' => 'IN',
        'bd' => 'BD', 'bangladesh' => 'BD',
        'ae' => 'AE', 'uae' => 'UAE', 'united arab emirates' => 'AE',
        'sa' => 'SA', 'saudi' => 'SA', 'saudi arabia' => 'SA',
        'us' => 'US', 'usa' => 'US', 'united states' => 'US', 'united states of america' => 'US',
        'gb' => 'GB', 'uk' => 'GB', 'united kingdom' => 'GB',
        'eg' => 'EG', 'egypt' => 'EG',
        'id' => 'ID', 'indonesia' => 'ID',
        'my' => 'MY', 'malaysia' => 'MY',
        'tr' => 'TR', 'turkey' => 'TR', 'türkiye' => 'TR',
        'ke' => 'KE', 'kenya' => 'KE',
        'gh' => 'GH', 'ghana' => 'GH',
        'za' => 'ZA', 'south africa' => 'ZA',
        'np' => 'NP', 'nepal' => 'NP',
        'lk' => 'LK', 'sri lanka' => 'LK',
        'iq' => 'IQ', 'iraq' => 'IQ',
        'ir' => 'IR', 'iran' => 'IR',
        'af' => 'AF', 'afghanistan' => 'AF',
        'cn' => 'CN', 'china' => 'CN',
        'ma' => 'MA', 'morocco' => 'MA',
        'dz' => 'DZ', 'algeria' => 'DZ',
        'tn' => 'TN', 'tunisia' => 'TN',
        'sd' => 'SD', 'sudan' => 'SD',
        'ye' => 'YE', 'yemen' => 'YE',
        'jo' => 'JO', 'jordan' => 'JO',
        'lb' => 'LB', 'lebanon' => 'LB',
        'kw' => 'KW', 'kuwait' => 'KW',
        'qa' => 'QA', 'qatar' => 'QA',
        'om' => 'OM', 'oman' => 'OM',
        'bh' => 'BH', 'bahrain' => 'BH',
    ];
    return $map;
}

/** @return array<string, string> ISO => display name */
function room_country_labels(): array
{
    static $labels = null;
    if ($labels !== null) {
        return $labels;
    }
    if (function_exists('game_win_country_labels')) {
        $labels = game_win_country_labels();
        return $labels;
    }
    $labels = [
        'PK' => 'Pakistan',
        'PH' => 'Philippines',
        'NG' => 'Nigeria',
        'IN' => 'India',
        'BD' => 'Bangladesh',
        'AE' => 'United Arab Emirates',
        'SA' => 'Saudi Arabia',
        'US' => 'United States',
        'GB' => 'United Kingdom',
        'EG' => 'Egypt',
        'ID' => 'Indonesia',
        'MY' => 'Malaysia',
        'TR' => 'Turkey',
        'KE' => 'Kenya',
        'GH' => 'Ghana',
        'ZA' => 'South Africa',
        'NP' => 'Nepal',
        'LK' => 'Sri Lanka',
        'IQ' => 'Iraq',
        'IR' => 'Iran',
        'AF' => 'Afghanistan',
        'CN' => 'China',
        'MA' => 'Morocco',
        'DZ' => 'Algeria',
        'TN' => 'Tunisia',
        'SD' => 'Sudan',
        'YE' => 'Yemen',
        'JO' => 'Jordan',
        'LB' => 'Lebanon',
        'KW' => 'Kuwait',
        'QA' => 'Qatar',
        'OM' => 'Oman',
        'BH' => 'Bahrain',
    ];
    return $labels;
}

/** Convert 🇵🇰-style flag emoji to ISO-2, or null. */
function room_country_flag_to_iso(?string $value): ?string
{
    $value = (string) $value;
    if ($value === '' || !preg_match('/[\x{1F1E6}-\x{1F1FF}]{2}/u', $value, $m)) {
        return null;
    }
    $chars = preg_split('//u', $m[0], -1, PREG_SPLIT_NO_EMPTY);
    if (!is_array($chars) || count($chars) < 2) {
        return null;
    }
    $a = room_utf8_ord($chars[0]);
    $b = room_utf8_ord($chars[1]);
    if ($a === null || $b === null) {
        return null;
    }
    $base = 0x1F1E6;
    $c1 = $a - $base;
    $c2 = $b - $base;
    if ($c1 < 0 || $c1 > 25 || $c2 < 0 || $c2 > 25) {
        return null;
    }
    return chr(ord('A') + $c1) . chr(ord('A') + $c2);
}

/** @return int|null */
function room_utf8_ord(string $ch): ?int
{
    if (function_exists('mb_ord')) {
        $n = mb_ord($ch, 'UTF-8');
        return $n === false ? null : (int) $n;
    }
    $u = unpack('N', mb_convert_encoding($ch, 'UCS-4BE', 'UTF-8'));
    return $u ? (int) $u[1] : null;
}

/** ISO-2 / GLOBAL / '' — comparison key for flexible country matching. */
function room_country_match_key(?string $country): string
{
    $c = trim((string) $country);
    if ($c === '') {
        return '';
    }
    $fromFlag = room_country_flag_to_iso($c);
    if ($fromFlag !== null) {
        $c = $fromFlag;
    }
    // Strip trailing flag / emoji noise: "Pakistan 🇵🇰"
    if (preg_match('/^(.+?)\s*[\x{1F1E6}-\x{1F1FF}]{2}\s*$/u', $c, $m)) {
        $c = trim($m[1]);
    }
    if (strcasecmp($c, 'global') === 0 || strcasecmp($c, 'all') === 0 || strcasecmp($c, 'null') === 0) {
        return 'GLOBAL';
    }
    if (function_exists('game_win_normalize_country')) {
        $iso = game_win_normalize_country($c);
        if ($iso !== '') {
            return $iso;
        }
    }
    $lower = strtolower($c);
    $map = room_country_alias_map();
    if (isset($map[$lower])) {
        return $map[$lower];
    }
    if (preg_match('/^[A-Za-z]{2}$/', $c)) {
        return strtoupper($c);
    }
    return strtoupper($c);
}

if (!function_exists('room_country_iso_upper')) {
    function room_country_iso_upper(?string $country): ?string
    {
        $c = trim((string) $country);
        if ($c === '') {
            return null;
        }
        $key = room_country_match_key($c);
        if ($key === '' || $key === 'GLOBAL') {
            return null;
        }
        return strtoupper($key);
    }
}

function room_is_global_country(?string $country): bool
{
    return room_country_match_key($country) === 'GLOBAL';
}

function room_same_country($a, $b): bool
{
    $ka = room_country_match_key((string) $a);
    $kb = room_country_match_key((string) $b);
    if ($ka === '' || $kb === '' || $ka === 'GLOBAL' || $kb === 'GLOBAL') {
        return false;
    }
    return $ka === $kb;
}

/** Map short/alias/flag country codes to canonical display names used in room lists. */
function room_normalize_country(?string $country): ?string
{
    $c = trim((string) $country);
    if ($c === '') {
        return null;
    }
    $key = room_country_match_key($c);
    if ($key === '' || $key === 'GLOBAL') {
        return null;
    }
    $labels = room_country_labels();
    if (isset($labels[$key])) {
        return $labels[$key];
    }
    // Prefer original readable name over raw ISO when unknown
    if (strlen($c) > 2 && room_country_flag_to_iso($c) === null) {
        return preg_replace('/\s*[\x{1F1E6}-\x{1F1FF}]{2}\s*/u', '', $c) ?: $c;
    }
    return $key;
}

/** Flag emoji for a country name/code (e.g. Pakistan → 🇵🇰). */
function room_country_to_flag(?string $country): string
{
    $key = room_country_match_key($country);
    if ($key === '' || $key === 'GLOBAL' || strlen($key) !== 2) {
        return '';
    }
    $a = ord($key[0]) - ord('A');
    $b = ord($key[1]) - ord('A');
    if ($a < 0 || $a > 25 || $b < 0 || $b > 25) {
        return '';
    }
    $cp1 = 0x1F1E6 + $a;
    $cp2 = 0x1F1E6 + $b;
    if (function_exists('mb_chr')) {
        return (string) mb_chr($cp1, 'UTF-8') . (string) mb_chr($cp2, 'UTF-8');
    }
    return html_entity_decode('&#' . $cp1 . ';&#' . $cp2 . ';', ENT_NOQUOTES, 'UTF-8');
}

/**
 * All lowercase strings that should match a country in SQL IN (...).
 * @return list<string>
 */
function room_country_sql_aliases(string $country): array
{
    $key = room_country_match_key($country);
    if ($key === '' || $key === 'GLOBAL') {
        $norm = strtolower(trim($country));
        return $norm !== '' ? [$norm] : ['__none__'];
    }
    $out = [strtolower($key)];
    $labels = room_country_labels();
    if (isset($labels[$key])) {
        $out[] = strtolower($labels[$key]);
    }
    foreach (room_country_alias_map() as $alias => $iso) {
        if (strcasecmp((string) $iso, $key) === 0) {
            $out[] = strtolower((string) $alias);
        }
    }
    $flag = room_country_to_flag($key);
    if ($flag !== '') {
        $out[] = $flag;
    }
    return array_values(array_unique(array_filter($out, static fn($v) => $v !== '')));
}

function room_country_mismatch_payload(): array
{
    return [
        'status' => 'error',
        'code' => 'country_mismatch',
        'message' => 'You can only enter rooms from your country.',
    ];
}

/**
 * Resolve room country from rooms row / host / creator.
 * @return array{country:string,owner_id:int,creator_id:int,host_user_id:int,is_global:bool}
 */
function room_lookup_room_country_info(mysqli $conn, int $roomId): array
{
    $empty = [
        'country' => '',
        'owner_id' => 0,
        'creator_id' => 0,
        'host_user_id' => 0,
        'is_global' => false,
    ];
    if ($roomId <= 0) {
        return $empty;
    }
    $stmt = $conn->prepare(
        'SELECT r.creator_id, r.host_user_id,
                COALESCE(NULLIF(TRIM(hu.country), \'\'), NULLIF(TRIM(cu.country), \'\'), \'\') AS country
         FROM rooms r
         LEFT JOIN users hu ON hu.id = NULLIF(r.host_user_id, 0)
         LEFT JOIN users cu ON cu.id = r.creator_id
         WHERE r.id = ?
         LIMIT 1'
    );
    if (!$stmt) {
        return $empty;
    }
    $stmt->bind_param('i', $roomId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        return $empty;
    }
    $creatorId = (int) ($row['creator_id'] ?? 0);
    $hostId = (int) ($row['host_user_id'] ?? 0);
    $ownerId = $hostId > 0 ? $hostId : $creatorId;
    $country = trim((string) ($row['country'] ?? ''));
    return [
        'country' => $country,
        'owner_id' => $ownerId,
        'creator_id' => $creatorId,
        'host_user_id' => $hostId,
        'is_global' => room_is_global_country($country),
    ];
}

/**
 * Allow join if owner, Global room, or same country. Returns error payload or null if OK.
 * Owner/creator/host may always join their own room.
 */
function room_join_country_deny_payload(mysqli $conn, int $userId, int $roomId): ?array
{
    if ($userId <= 0 || $roomId <= 0) {
        return null;
    }
    if (!room_country_join_enforced()) {
        return null;
    }
    if (room_user_has_global_access($conn, $userId)) {
        return null;
    }
    $info = room_lookup_room_country_info($conn, $roomId);
    if ($info['owner_id'] > 0 && $userId === $info['owner_id']) {
        return null;
    }
    if ($info['creator_id'] > 0 && $userId === $info['creator_id']) {
        return null;
    }
    if ($info['host_user_id'] > 0 && $userId === $info['host_user_id']) {
        return null;
    }
    if ($info['is_global']) {
        return null;
    }
    $userCountry = room_lookup_user_country($conn, $userId);
    $roomCountry = trim((string) ($info['country'] ?? ''));
    if ($userCountry !== null && $userCountry !== '' && $roomCountry !== ''
        && room_same_country($userCountry, $roomCountry)) {
        return null;
    }
    // Fail closed when room/user country missing or mismatch
    return room_country_mismatch_payload();
}

/**
 * Viewer country for search_user_rooms — never treat target user_id as the viewer.
 * Prefer authenticated / viewer_* id profile over spoofable ?country=.
 */
function room_resolve_search_viewer_country(mysqli $conn, array $req = []): ?string
{
    if ($req === []) {
        $req = room_request_params();
    }
    $viewerId = (int) (
        $req['viewer_id'] ?? $req['viewer_user_id'] ?? $req['current_user_id']
        ?? $req['for_user_id'] ?? $req['me'] ?? 0
    );
    if ($viewerId <= 0) {
        global $API_TOKEN;
        $staticToken = trim((string) ($API_TOKEN ?? ''));
        $tokenCandidates = [
            trim((string) ($req['api_token'] ?? '')),
            trim((string) ($req['token'] ?? '')),
            trim((string) ($req['login_token'] ?? '')),
            trim((string) ($req['auth_token'] ?? '')),
        ];
        $headers = function_exists('getallheaders') ? getallheaders() : [];
        $auth = trim((string) ($headers['Authorization'] ?? $headers['authorization'] ?? $_SERVER['HTTP_AUTHORIZATION'] ?? ''));
        if (preg_match('/Bearer\s+(\S+)/i', $auth, $m)) {
            $tokenCandidates[] = trim($m[1]);
        }
        foreach ($tokenCandidates as $token) {
            if ($token === '' || ($staticToken !== '' && hash_equals($staticToken, $token))) {
                continue;
            }
            $stmt = $conn->prepare('SELECT id, country FROM users WHERE api_token = ? LIMIT 1');
            if (!$stmt) {
                continue;
            }
            $stmt->bind_param('s', $token);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($row) {
                $viewerId = (int) $row['id'];
                $fromToken = room_normalize_country($row['country'] ?? '');
                if ($fromToken !== null && $fromToken !== '') {
                    return $fromToken;
                }
                break;
            }
        }
    }
    if ($viewerId > 0) {
        $fromUser = room_lookup_user_country($conn, $viewerId);
        if ($fromUser !== null && $fromUser !== '') {
            return $fromUser;
        }
    }
    return room_normalize_country($req['country'] ?? '');
}

function room_lookup_user_country(mysqli $conn, int $userId): ?string
{
    if ($userId <= 0) {
        return null;
    }
    $stmt = $conn->prepare('SELECT country FROM users WHERE id = ? LIMIT 1');
    if ($stmt) {
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $country = room_normalize_country($row['country'] ?? '');
        if ($country !== null && $country !== '') {
            return $country;
        }
    }
    $stmt = $conn->prepare('SELECT country FROM users WHERE unique_user_id = ? LIMIT 1');
    if ($stmt) {
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $country = room_normalize_country($row['country'] ?? '');
        if ($country !== null && $country !== '') {
            return $country;
        }
    }
    return null;
}

function room_request_params(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $cache = array_merge($_GET, $_POST);
    $raw = file_get_contents('php://input');
    if (is_string($raw) && trim($raw) !== '') {
        $json = json_decode($raw, true);
        if (is_array($json)) {
            $cache = array_merge($cache, $json);
        }
    }
    return $cache;
}

function room_resolve_viewer_user_id(mysqli $conn): int
{
    global $API_TOKEN;
    $p = room_request_params();
    $id = intval(
        $p['user_id'] ?? $p['viewer_user_id'] ?? $p['current_user_id']
        ?? $p['userId'] ?? $p['uid'] ?? $p['id'] ?? 0
    );
    if ($id > 0) {
        return $id;
    }
    $staticToken = trim((string) ($API_TOKEN ?? ''));
    $tokenCandidates = [
        trim((string) ($p['api_token'] ?? '')),
        trim((string) ($p['token'] ?? '')),
        trim((string) ($p['login_token'] ?? '')),
        trim((string) ($p['auth_token'] ?? '')),
    ];
    $headers = function_exists('getallheaders') ? getallheaders() : [];
    $auth = trim((string) ($headers['Authorization'] ?? $headers['authorization'] ?? $_SERVER['HTTP_AUTHORIZATION'] ?? ''));
    if (preg_match('/Bearer\s+(\S+)/i', $auth, $m)) {
        $tokenCandidates[] = trim($m[1]);
    }
    foreach ($tokenCandidates as $token) {
        if ($token === '' || ($staticToken !== '' && hash_equals($staticToken, $token))) {
            continue;
        }
        $stmt = $conn->prepare('SELECT id FROM users WHERE api_token = ? LIMIT 1');
        if (!$stmt) {
            continue;
        }
        $stmt->bind_param('s', $token);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($row) {
            return (int) $row['id'];
        }
    }
    return 0;
}

function room_viewer_user_id(): int
{
    global $conn;
    if (isset($conn) && $conn instanceof mysqli) {
        return room_resolve_viewer_user_id($conn);
    }
    $p = room_request_params();
    return intval($p['user_id'] ?? $p['viewer_user_id'] ?? $p['current_user_id'] ?? 0);
}

function room_user_has_global_access(mysqli $conn, int $userId): bool
{
    if ($userId <= 0) return false;
    $stmt = $conn->prepare('SELECT is_global_id FROM users WHERE id = ? LIMIT 1');
    if (!$stmt) return false;
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return !empty($row['is_global_id']);
}

/**
 * Resolve country filter: prefer authenticated viewer profile (not spoofable ?country=).
 */
function resolve_room_country_filter(mysqli $conn, bool $allowProfileDefault = true): ?string
{
    $userId = room_resolve_viewer_user_id($conn);
    if ($userId > 0) {
        if (room_user_has_global_access($conn, $userId)) {
            return null;
        }
        $userCountry = room_lookup_user_country($conn, $userId);
        if ($userCountry !== null && $userCountry !== '') {
            return $userCountry;
        }
    }
    $p = room_request_params();
    $queryCountry = room_normalize_country($p['country'] ?? '');
    if ($queryCountry !== null && $queryCountry !== '') {
        return $queryCountry;
    }
    if ($allowProfileDefault && room_app_requires_country_filter()) {
        return 'Pakistan';
    }
    return null;
}

function room_country_used_profile_default(mysqli $conn): bool
{
    if (!room_app_requires_country_filter()) {
        return false;
    }
    $p = room_request_params();
    $queryCountry = trim((string) ($p['country'] ?? ''));
    if ($queryCountry !== '') {
        return false;
    }
    $userId = room_resolve_viewer_user_id($conn);
    if ($userId > 0) {
        $userCountry = room_lookup_user_country($conn, $userId);
        if ($userCountry !== null && $userCountry !== '') {
            return false;
        }
        return true;
    }
    return true;
}

/**
 * Country filter for room lists: same country (+ aliases) + Global + viewer's own rooms.
 *
 * @return array{sql:string,types:string,aliases:list<string>}
 */
function room_country_list_filter_sql(int $viewerId = 0, string $filterCountry = ''): array
{
    $aliases = room_country_sql_aliases($filterCountry !== '' ? $filterCountry : '__none__');
    $n = max(1, count($aliases));
    $placeholders = implode(',', array_fill(0, $n, '?'));
    $countrySql = 'LOWER(TRIM(u.country)) IN (' . $placeholders . ')';
    $globalSql = "LOWER(TRIM(COALESCE(u.country, ''))) = 'global'";
    $types = str_repeat('s', $n);
    if ($viewerId > 0) {
        return [
            'sql' => " AND ({$countrySql} OR {$globalSql} OR r.creator_id = ? OR COALESCE(r.host_user_id, 0) = ?)",
            'types' => $types . 'ii',
            'aliases' => $aliases,
        ];
    }
    return [
        'sql' => " AND ({$countrySql} OR {$globalSql})",
        'types' => $types,
        'aliases' => $aliases,
    ];
}

function room_bind_country_list_filter(mysqli_stmt $stmt, string $types, string $filterCountry, int $viewerId, ?array $aliases = null): void
{
    // Prefer aliases from the same filter build as $types/SQL placeholders.
    if ($aliases === null) {
        $aliases = room_country_sql_aliases($filterCountry !== '' ? $filterCountry : '__none__');
    }
    $stringSlots = substr_count($types, 's');
    if ($stringSlots > 0) {
        if (count($aliases) > $stringSlots) {
            $aliases = array_slice(array_values($aliases), 0, $stringSlots);
        } elseif (count($aliases) < $stringSlots) {
            $fill = $aliases[0] ?? '__none__';
            while (count($aliases) < $stringSlots) {
                $aliases[] = $fill;
            }
        }
    }
    $params = array_values($aliases);
    $intSlots = substr_count($types, 'i');
    if ($intSlots >= 2) {
        $params[] = $viewerId;
        $params[] = $viewerId;
    }
    $bindTypes = $types !== '' ? $types : (str_repeat('s', count($aliases)) . ($intSlots >= 2 ? 'ii' : ''));
    if (strlen($bindTypes) !== count($params)) {
        // Last-resort align: never call bind_param with a mismatch.
        $bindTypes = str_repeat('s', max(0, count($params) - ($intSlots >= 2 ? 2 : 0))) . ($intSlots >= 2 ? 'ii' : '');
        if (strlen($bindTypes) !== count($params)) {
            return;
        }
    }
    $refs = [];
    foreach ($params as $i => $_) {
        $refs[$i] = &$params[$i];
    }
    array_unshift($refs, $bindTypes);
    call_user_func_array([$stmt, 'bind_param'], $refs);
}

/** Save country on user profile when missing (room create / list). */
function room_ensure_user_country(mysqli $conn, int $userId, string $country): void
{
    $country = room_normalize_country($country) ?? '';
    if ($userId <= 0 || $country === '') {
        return;
    }
    $stmt = $conn->prepare("UPDATE users SET country = ? WHERE id = ? AND (country IS NULL OR TRIM(country) = '')");
    if ($stmt) {
        $stmt->bind_param('si', $country, $userId);
        $stmt->execute();
        $stmt->close();
    }
}


/** Case-insensitive country match in SQL (users.country) — single bind value. */
function room_sql_country_equals(string $userAlias = 'u'): string
{
    $alias = preg_replace('/[^a-zA-Z0-9_]/', '', $userAlias) ?: 'u';
    return "LOWER(TRIM({$alias}.country)) = LOWER(TRIM(?))";
}

/** Attach country + country_flag onto a room/user row for API responses. */
function room_attach_country_fields(array $row, ?string $countryField = null): array
{
    $country = $countryField;
    if ($country === null) {
        $country = (string) ($row['country'] ?? '');
    }
    $normalized = room_normalize_country($country);
    $display = $normalized ?? (room_is_global_country($country) ? 'Global' : trim($country));
    $row['country'] = $display !== '' ? $display : ($row['country'] ?? null);
    $row['country_flag'] = room_country_to_flag($country !== '' ? $country : (string) ($row['country'] ?? ''));
    return $row;
}

/**
 * Fetch active open rooms owned by viewer (creator or host).
 */
function room_fetch_viewer_open_rooms(mysqli $conn, int $userId): array
{
    if ($userId <= 0) {
        return [];
    }
    $primary = room_find_primary_open_room($conn, $userId);
    return $primary ? [$primary] : [];
}

/** Put viewer's own rooms first; dedupe by room id. */
function room_merge_viewer_own_rooms(array $rooms, array $ownRooms): array
{
    if ($ownRooms === []) {
        return $rooms;
    }
    $ownIds = [];
    foreach ($ownRooms as $own) {
        $oid = (int) ($own['id'] ?? 0);
        if ($oid > 0) {
            $ownIds[$oid] = true;
        }
    }
    $seen = [];
    $merged = [];
    foreach (array_merge($ownRooms, $rooms) as $room) {
        $rid = (int) ($room['id'] ?? 0);
        if ($rid <= 0 || isset($seen[$rid])) {
            continue;
        }
        $seen[$rid] = true;
        $room['is_my_room'] = isset($ownIds[$rid]);
        $merged[] = $room;
    }
    // Pinned room must stay TOP 1 even above viewer's own room.
    return room_sort_pinned_first($merged);
}

/**
 * Sticky pin: is_pin DESC, then participant_count DESC, then newer id.
 * Empty pinned rooms still win TOP 1.
 */
function room_sort_pinned_first(array $rooms): array
{
    usort($rooms, static function (array $a, array $b): int {
        $pinA = (int) ($a['is_pin'] ?? 0);
        $pinB = (int) ($b['is_pin'] ?? 0);
        if ($pinA !== $pinB) {
            return $pinB <=> $pinA;
        }
        $countA = (int) ($a['participant_count'] ?? 0);
        $countB = (int) ($b['participant_count'] ?? 0);
        if ($countA !== $countB) {
            return $countB <=> $countA;
        }
        return ((int) ($b['id'] ?? 0)) <=> ((int) ($a['id'] ?? 0));
    });
    return array_values($rooms);
}

/**
 * When pinning a room, clear other pins in the same host country
 * so only one TOP 1 pin exists per country.
 */
function room_pin_clear_others_same_country(mysqli $conn, int $roomId): void
{
    if ($roomId <= 0) {
        return;
    }
    $stmt = $conn->prepare(
        'SELECT COALESCE(u.country, \'\') AS country
         FROM rooms r
         LEFT JOIN users u ON u.id = COALESCE(NULLIF(r.host_user_id, 0), r.creator_id)
         WHERE r.id = ?
         LIMIT 1'
    );
    if (!$stmt) {
        return;
    }
    $stmt->bind_param('i', $roomId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        return;
    }
    $country = trim((string) ($row['country'] ?? ''));
    if ($country === '' || strcasecmp($country, 'Global') === 0) {
        $clear = $conn->prepare('UPDATE rooms SET is_pin = 0 WHERE is_pin = 1 AND id <> ?');
        if ($clear) {
            $clear->bind_param('i', $roomId);
            $clear->execute();
            $clear->close();
        }
        return;
    }
    $clear = $conn->prepare(
        'UPDATE rooms
         SET is_pin = 0
         WHERE is_pin = 1
           AND id <> ?
           AND COALESCE(NULLIF(host_user_id, 0), creator_id) IN (
               SELECT id FROM users WHERE country = ?
           )'
    );
    if ($clear) {
        $clear->bind_param('is', $roomId, $country);
        $clear->execute();
        $clear->close();
    }
}

function room_format_profile_urls(array &$rooms): void
{
    $host = $_SERVER['HTTP_HOST'] ?? 'swanstarvoice.online';
    foreach ($rooms as &$room) {
        if (!empty($room['room_profile']) && strpos($room['room_profile'], 'http') !== 0) {
            $room['room_profile'] = 'https://' . $host . '/' . ltrim($room['room_profile'], '/');
        }
    }
    unset($room);
}

function room_list_active_where_sql(string $alias = 'r'): string
{
    $a = preg_replace('/[^a-zA-Z0-9_]/', '', $alias) ?: 'r';
    return "({$a}.status = 'open' OR {$a}.room_status = 'active')";
}

function room_list_host_join_sql(string $roomAlias = 'r', string $userAlias = 'u'): string
{
    $r = preg_replace('/[^a-zA-Z0-9_]/', '', $roomAlias) ?: 'r';
    $u = preg_replace('/[^a-zA-Z0-9_]/', '', $userAlias) ?: 'u';
    return "LEFT JOIN users {$u} ON {$u}.id = COALESCE(NULLIF({$r}.host_user_id, 0), {$r}.creator_id)";
}

/** Host/creator id for one room row (list or DB). */
function room_creator_id_from_row(array $room): int
{
    $host = (int)($room['host_user_id'] ?? 0);
    if ($host > 0) {
        return $host;
    }
    return (int)($room['creator_id'] ?? 0);
}

/** Stable host key — must match room_host_key_sql() / room_sql_one_per_host_join. */
function room_host_key_from_row(array $room): int
{
    $host = (int)($room['host_user_id'] ?? 0);
    if ($host > 0) {
        return $host;
    }
    return (int)($room['creator_id'] ?? 0);
}

/** Attach host_key for mobile dedupe (HTTP + WS lists). */
function room_attach_host_key(array $room): array
{
    $room['host_key'] = room_host_key_from_row($room);
    return $room;
}

/** Dedupe room list by primary key (fixes duplicate rows from JOINs). */
function room_dedupe_list_by_room_id(array $rooms): array
{
    $seen = [];
    $out = [];
    foreach ($rooms as $room) {
        $rid = (int) ($room['id'] ?? $room['room_id'] ?? 0);
        if ($rid <= 0 || isset($seen[$rid])) {
            continue;
        }
        $seen[$rid] = true;
        $out[] = $room;
    }
    return $out;
}

/**
 * One open room per creator on listings — keep busiest, then newest.
 */
function room_dedupe_list_by_creator(array $rooms): array
{
    $best = [];
    foreach ($rooms as $room) {
        $hostKey = room_host_key_from_row($room);
        if ($hostKey <= 0) {
            $best['room_' . (int)($room['id'] ?? 0)] = room_attach_host_key($room);
            continue;
        }
        if (!isset($best[$hostKey])) {
            $best[$hostKey] = room_attach_host_key($room);
            continue;
        }
        $cur = $best[$hostKey];
        $curPin = (int) ($cur['is_pin'] ?? 0);
        $newPin = (int) ($room['is_pin'] ?? 0);
        if ($newPin !== $curPin) {
            if ($newPin > $curPin) {
                $best[$hostKey] = room_attach_host_key($room);
            }
            continue;
        }
        $curCount = (int)($cur['participant_count'] ?? 0);
        $newCount = (int)($room['participant_count'] ?? 0);
        $curId = (int)($cur['id'] ?? 0);
        $newId = (int)($room['id'] ?? 0);
        if ($newCount > $curCount || ($newCount === $curCount && $newId > $curId)) {
            $best[$hostKey] = room_attach_host_key($room);
        }
    }
    return array_values($best);
}

/** Rate-limited DB cleanup of empty duplicate open rooms (safe for seats). */
function room_maybe_cleanup_duplicate_open_rooms(mysqli $conn): void
{
    if (!function_exists('api_cache_get')) {
        require_once __DIR__ . '/api_cache_helper.php';
    }
    if (api_cache_get('room_dup_cleanup_v1')) {
        return;
    }
    api_cache_set('room_dup_cleanup_v1', ['done' => 1], 300);
    room_close_all_duplicate_open_rooms($conn);
}

/** Primary open room for a user (most participants, then newest). */
function room_find_primary_open_room(mysqli $conn, int $userId): ?array
{
    if ($userId <= 0) {
        return null;
    }
    $activeWhere = room_list_active_where_sql('r');
    $sql = "
        SELECT r.*, COUNT(DISTINCT rp.user_id) AS participant_count
        FROM rooms r
        LEFT JOIN room_participants rp ON rp.room_id = r.id
        WHERE {$activeWhere}
          AND (r.creator_id = ? OR r.host_user_id = ?)
        GROUP BY r.id
        ORDER BY participant_count DESC, r.id DESC
        LIMIT 1
    ";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('ii', $userId, $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

/** Close other open rooms for same host — keep one primary room. Never closes rooms with participants or seated users. */
function room_close_duplicate_open_rooms(mysqli $conn, int $userId, int $keepRoomId): int
{
    if ($userId <= 0 || $keepRoomId <= 0) {
        return 0;
    }
    $activeWhere = room_list_active_where_sql('r');
    $sql = "
        UPDATE rooms r
        SET r.status = 'closed',
            r.room_status = 'closed',
            r.updated_at = NOW()
        WHERE {$activeWhere}
          AND (r.creator_id = ? OR r.host_user_id = ?)
          AND r.id <> ?
          AND NOT EXISTS (SELECT 1 FROM room_participants rp WHERE rp.room_id = r.id LIMIT 1)
          AND NOT EXISTS (
            SELECT 1 FROM room_seats rs
            WHERE rs.room_id = r.id AND COALESCE(rs.is_occupied, 0) <> 0
            LIMIT 1
          )
    ";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return 0;
    }
    $stmt->bind_param('iii', $userId, $userId, $keepRoomId);
    $stmt->execute();
    $closed = $stmt->affected_rows;
    $stmt->close();
    return $closed;
}

/** SQL expr: one host key per room (host_user_id or creator_id). */
function room_host_key_sql(string $alias = 'r'): string
{
    $a = preg_replace('/[^a-zA-Z0-9_]/', '', $alias);
    $prefix = $a !== '' ? $a . '.' : '';
    return "COALESCE(NULLIF({$prefix}host_user_id, 0), {$prefix}creator_id)";
}

/**
 * SQL JOIN: only one open/active room per host (newest id wins).
 * Use in room list queries so duplicates never reach the client.
 */
function room_sql_one_per_host_join(string $roomAlias = 'r'): string
{
    $r = preg_replace('/[^a-zA-Z0-9_]/', '', $roomAlias) ?: 'r';
    $active = room_list_active_where_sql('x');
    $hostKey = room_host_key_sql('x');
    return "INNER JOIN (
        SELECT {$hostKey} AS host_key, MAX(x.id) AS keep_id
        FROM rooms x
        WHERE {$active}
        GROUP BY {$hostKey}
    ) room_one ON room_one.keep_id = {$r}.id";
}

/** Close every duplicate open room in DB — keep newest per host. Only closes EMPTY rooms (no participants, no seated users). */
function room_close_all_duplicate_open_rooms(mysqli $conn): int
{
    $hostKey = room_host_key_sql('');
    $pickSql = "
        SELECT r.id
        FROM rooms r
        WHERE (r.status = 'open' OR r.room_status = 'active')
          AND r.id NOT IN (
            SELECT keep_id FROM (
                SELECT MAX(id) AS keep_id
                FROM rooms
                WHERE status = 'open' OR room_status = 'active'
                GROUP BY {$hostKey}
            ) room_keep
          )
          AND NOT EXISTS (
            SELECT 1 FROM room_participants rp WHERE rp.room_id = r.id LIMIT 1
          )
          AND NOT EXISTS (
            SELECT 1 FROM room_seats rs
            WHERE rs.room_id = r.id AND COALESCE(rs.is_occupied, 0) <> 0
            LIMIT 1
          )
    ";
    $ids = [];
    $pick = $conn->query($pickSql);
    if ($pick) {
        while ($row = $pick->fetch_assoc()) {
            $id = (int) ($row['id'] ?? 0);
            if ($id > 0) {
                $ids[] = $id;
            }
        }
        $pick->free();
    }
    if ($ids === []) {
        return 0;
    }

    $idList = implode(',', $ids);
    // Safety: clear any stale seat rows in empty duplicate rooms only.
    $conn->query("
        UPDATE room_seats
        SET user_id = NULL,
            is_occupied = 0,
            receiving_value = 0,
            occupied_at = NULL,
            updated_at = NOW()
        WHERE room_id IN ({$idList})
          AND COALESCE(is_occupied, 0) <> 0
    ");

    $sql = "
        UPDATE rooms
        SET status = 'closed',
            room_status = 'closed',
            updated_at = NOW()
        WHERE id IN ({$idList})
    ";
    if (!$conn->query($sql)) {
        return 0;
    }
    return (int) $conn->affected_rows;
}

if (!function_exists('room_list_absolute_media')) {
    function room_list_absolute_media(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        if (preg_match('#^https?://#i', $url)) {
            return preg_replace('#^http://#i', 'https://', $url) ?: $url;
        }
        $host = trim((string) ($_SERVER['HTTP_HOST'] ?? 'swanstarvoice.online'));
        if ($host === '') {
            $host = 'swanstarvoice.online';
        }
        return 'https://' . $host . '/' . ltrim($url, '/');
    }
}

if (!function_exists('room_list_shape_public_card')) {
    /**
     * Public room card. Lock secrets stay off the list; is_locked / has_password remain.
     *
     * @param array<string,mixed> $row
     * @param array<string,mixed>|null $creator
     * @return array<string,mixed>
     */
    function room_list_shape_public_card(array $row, ?array $creator = null): array
    {
        $locked = !empty($row['password']) || !empty($row['lock_pin_code']) || !empty($row['lock_password_hash']);
        foreach (['password', 'lock_pin_code', 'lock_password_hash', 'admin_visible_password'] as $secret) {
            unset($row[$secret]);
        }
        $row['is_locked'] = $locked ? 1 : 0;
        $row['has_password'] = $locked ? 1 : 0;

        $level = (int) ($row['room_level'] ?? 0);
        if ($level < 1) {
            $level = (int) ($row['weekly_level'] ?? 0);
        }
        if ($level < 1) {
            $level = 1;
        }
        $row['room_level'] = $level;
        $row['weekly_level'] = $level;

        $cover = room_list_absolute_media((string) ($row['room_profile'] ?? ''));
        if ($cover === '') {
            $cover = room_list_absolute_media((string) ($row['cover_image'] ?? $row['cover'] ?? ''));
        }
        $row['room_profile'] = $cover !== '' ? $cover : null;
        $row['cover_image'] = $row['room_profile'];
        $row['cover'] = $row['room_profile'];

        $photo = '';
        $svip = (int) ($row['creator_svip_level'] ?? 0);
        $publicId = (string) ($row['unique_user_id'] ?? '');
        if (is_array($creator)) {
            $photo = (string) ($creator['profile_url'] ?? '');
            $svip = (int) ($creator['svip_level'] ?? 0);
            $publicId = (string) ($creator['unique_user_id'] ?? $publicId);
        }
        $photo = room_list_absolute_media($photo);
        $row['creator_profile_url'] = $photo !== '' ? $photo : null;
        $row['creator_photo'] = $row['creator_profile_url'];
        $row['creator_svip_level'] = $svip;

        if (function_exists('unique_id_display_fields')) {
            $fields = unique_id_display_fields((int) ($row['creator_id'] ?? 0), $publicId);
            $row['unique_user_id'] = $fields['unique_user_id'];
            $row['is_id_changed'] = $fields['is_id_changed'];
            $row['id_banner_type'] = $fields['id_banner_type'];
        }

        return room_attach_country_fields($row);
    }
}

if (!function_exists('room_list_attach_creator_cards')) {
    /**
     * @param array<int,array<string,mixed>> $rooms
     * @return array<int,array<string,mixed>>
     */
    function room_list_attach_creator_cards(mysqli $conn, array $rooms): array
    {
        $ids = [];
        foreach ($rooms as $room) {
            $id = (int) ($room['creator_id'] ?? 0);
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        $creators = [];
        if ($ids !== []) {
            $res = $conn->query(
                'SELECT id, profile_url, svip_level, unique_user_id FROM users WHERE id IN (' . implode(',', $ids) . ')'
            );
            if ($res) {
                while ($creator = $res->fetch_assoc()) {
                    $creators[(int) $creator['id']] = $creator;
                }
                $res->free();
            }
        }
        foreach ($rooms as $i => $room) {
            $cid = (int) ($room['creator_id'] ?? 0);
            $rooms[$i] = room_list_shape_public_card($room, $creators[$cid] ?? null);
        }
        return $rooms;
    }
}
