<?php
/**
 * Mobile user profile — GET/POST user_id (supports users.id OR unique_user_id).
 * SUD game SDK posts only ss_token (no profile user_id) — that still goes to games.php.
 * Mine/profile requests that include user_id must never be hijacked by a leftover ss_token.
 */
if (!defined('SKIP_SESSION')) {
    define('SKIP_SESSION', true);
}

$rawInput = file_get_contents('php://input');
$jsonInput = json_decode($rawInput, true);
$GLOBALS['__profile_json_input'] = is_array($jsonInput) ? $jsonInput : [];

function profile_request_has_user_ref(?array $jsonInput): bool
{
    $keys = ['user_id', 'userId', 'unique_user_id', 'unique_id', 'id'];
    foreach ($keys as $k) {
        foreach ([$_GET, $_POST] as $src) {
            if (isset($src[$k]) && trim((string) $src[$k]) !== '') {
                return true;
            }
        }
        if (is_array($jsonInput) && isset($jsonInput[$k]) && !is_array($jsonInput[$k]) && trim((string) $jsonInput[$k]) !== '') {
            return true;
        }
    }
    return false;
}

$isSudOnly = is_array($jsonInput)
    && !empty($jsonInput['ss_token'])
    && !profile_request_has_user_ref($jsonInput);

if ($isSudOnly) {
    $GLOBALS['__sud_raw_input'] = $rawInput;
    $_SERVER['SUD_ENDPOINT'] = 'get_user_info';
    require __DIR__ . '/games.php';
    exit;
}

// Lightweight ban/status probe — avoid full profile payload for polling.
$fieldsProbe = strtolower(trim((string) (
    $_GET['fields'] ?? $_POST['fields'] ?? ($jsonInput['fields'] ?? '')
)));
if (in_array($fieldsProbe, ['ban', 'status', 'minimal', 'lite', 'light'], true)) {
    require __DIR__ . '/check_user_ban_status.php';
    exit;
}

require __DIR__ . '/get_user_details.php';
