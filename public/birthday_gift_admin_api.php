<?php
/**
 * Birthday Gift — admin API
 * Actions: list_campaigns, get_campaign, save_campaign, set_active,
 *          list_rewards, save_reward, delete_reward, list_mall_items, list_badges, claims
 */
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/birthday_gift_helpers.php';

$raw = file_get_contents('php://input');
$json = [];
if ($raw) {
    $decoded = json_decode($raw, true);
    if (is_array($decoded)) {
        $json = $decoded;
    }
}
$req = array_merge($_GET, $_POST, $json);
$action = strtolower(trim((string) ($req['action'] ?? '')));

birthday_gift_ensure_schema($conn);

function bg_admin_ok(array $payload, $data = null): void
{
    echo json_encode([
        'status' => 'success',
        'message' => $payload['message'] ?? 'OK',
        'data' => $data,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function bg_admin_err(string $msg): void
{
    echo json_encode(['status' => 'error', 'message' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'list_campaigns') {
    $res = $conn->query('SELECT * FROM birthday_gift_campaigns ORDER BY id DESC');
    $rows = [];
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $rows[] = $r;
        }
    }
    bg_admin_ok(['message' => 'Campaigns'], ['campaigns' => $rows]);
}

if ($action === 'get_campaign') {
    $id = (int) ($req['campaign_id'] ?? $req['id'] ?? 0);
    if ($id <= 0) {
        bg_admin_err('campaign_id required');
    }
    $stmt = $conn->prepare('SELECT * FROM birthday_gift_campaigns WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $camp = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$camp) {
        bg_admin_err('Campaign not found');
    }
    $rewards = birthday_gift_load_rewards($conn, $id, false);
    bg_admin_ok(['message' => 'Campaign'], ['campaign' => $camp, 'rewards' => $rewards]);
}

if ($action === 'save_campaign') {
    $id = (int) ($req['campaign_id'] ?? $req['id'] ?? 0);
    $name = trim((string) ($req['name'] ?? 'Birthday Gift'));
    $type = strtolower(trim((string) ($req['campaign_type'] ?? $req['type'] ?? 'birthday')));
    if (!in_array($type, ['birthday', 'welcome'], true)) {
        $type = 'birthday';
    }
    $title = trim((string) ($req['title'] ?? 'Come and claim your birthday gift now!'));
    $greeting = trim((string) ($req['greeting_template'] ?? 'Dear {name}, Happy Birthday!'));
    $body = trim((string) ($req['body_template'] ?? ''));
    $signoff = trim((string) ($req['signoff'] ?? 'Best regards'));
    $signoffName = trim((string) ($req['signoff_name'] ?? ''));
    $logo = trim((string) ($req['logo_url'] ?? ''));
    $before = (int) ($req['window_days_before'] ?? 0);
    $after = (int) ($req['window_days_after'] ?? 0);
    $once = isset($req['claim_once_per_year']) ? (int) $req['claim_once_per_year'] : 1;
    $active = isset($req['is_active']) ? (int) $req['is_active'] : 1;
    $adminId = (int) ($req['admin_id'] ?? 0);

    if ($id > 0) {
        $stmt = $conn->prepare(
            "UPDATE birthday_gift_campaigns
             SET name=?, campaign_type=?, title=?, greeting_template=?, body_template=?, signoff=?, signoff_name=?,
                 logo_url=?, window_days_before=?, window_days_after=?, claim_once_per_year=?, is_active=?
             WHERE id=?"
        );
        $stmt->bind_param(
            'ssssssssiiiii',
            $name, $type, $title, $greeting, $body, $signoff, $signoffName, $logo,
            $before, $after, $once, $active, $id
        );
        $stmt->execute();
        $stmt->close();
    } else {
        $stmt = $conn->prepare(
            "INSERT INTO birthday_gift_campaigns
             (name, campaign_type, title, greeting_template, body_template, signoff, signoff_name, logo_url,
              window_days_before, window_days_after, claim_once_per_year, is_active, created_by_admin)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)"
        );
        $stmt->bind_param(
            'ssssssssiiiii',
            $name, $type, $title, $greeting, $body, $signoff, $signoffName, $logo,
            $before, $after, $once, $active, $adminId
        );
        $stmt->execute();
        $id = (int) $stmt->insert_id;
        $stmt->close();
    }

    if ($active) {
        $st = $conn->prepare('UPDATE birthday_gift_campaigns SET is_active = 0 WHERE campaign_type = ? AND id <> ?');
        if ($st) {
            $st->bind_param('si', $type, $id);
            $st->execute();
            $st->close();
        }
        $conn->query('UPDATE birthday_gift_campaigns SET is_active = 1 WHERE id = ' . (int) $id);
    }

    bg_admin_ok(['message' => 'Campaign saved'], ['campaign_id' => $id]);
}

if ($action === 'set_active') {
    $id = (int) ($req['campaign_id'] ?? $req['id'] ?? 0);
    $active = (int) ($req['is_active'] ?? 1);
    if ($id <= 0) {
        bg_admin_err('campaign_id required');
    }
    if ($active) {
        $type = 'birthday';
        $q = $conn->prepare('SELECT campaign_type FROM birthday_gift_campaigns WHERE id = ? LIMIT 1');
        if ($q) {
            $q->bind_param('i', $id);
            $q->execute();
            $tr = $q->get_result()->fetch_assoc();
            $q->close();
            if ($tr && trim((string) $tr['campaign_type']) !== '') {
                $type = (string) $tr['campaign_type'];
            }
        }
        $st = $conn->prepare('UPDATE birthday_gift_campaigns SET is_active = 0 WHERE campaign_type = ?');
        if ($st) {
            $st->bind_param('s', $type);
            $st->execute();
            $st->close();
        }
        $conn->query('UPDATE birthday_gift_campaigns SET is_active = 1 WHERE id = ' . (int) $id);
    } else {
        $conn->query('UPDATE birthday_gift_campaigns SET is_active = 0 WHERE id = ' . (int) $id);
    }
    bg_admin_ok(['message' => 'Updated'], ['campaign_id' => $id, 'is_active' => $active]);
}

if ($action === 'list_rewards') {
    $id = (int) ($req['campaign_id'] ?? 0);
    if ($id <= 0) {
        bg_admin_err('campaign_id required');
    }
    bg_admin_ok(['message' => 'Rewards'], [
        'rewards' => birthday_gift_load_rewards($conn, $id, false),
    ]);
}

if ($action === 'save_reward') {
    $id = (int) ($req['reward_id'] ?? $req['id'] ?? 0);
    $campaignId = (int) ($req['campaign_id'] ?? 0);
    $type = strtolower(trim((string) ($req['reward_type'] ?? 'mall_item')));
    if (!in_array($type, ['mall_item', 'vip', 'badge'], true)) {
        bg_admin_err('reward_type must be mall_item, vip, or badge');
    }
    if ($campaignId <= 0 && $id <= 0) {
        bg_admin_err('campaign_id required');
    }
    $label = trim((string) ($req['label'] ?? ''));
    $display = trim((string) ($req['display_value'] ?? ''));
    $image = trim((string) ($req['image_url'] ?? ''));
    $mallId = (int) ($req['mall_item_id'] ?? 0);
    $badgeId = (int) ($req['badge_id'] ?? 0);
    $vipLevel = (int) ($req['vip_level'] ?? 0);
    $days = (int) ($req['duration_days'] ?? 7);
    if ($days <= 0) {
        $days = 7;
    }
    $sort = (int) ($req['sort_order'] ?? 0);
    $active = isset($req['is_active']) ? (int) $req['is_active'] : 1;

    if ($type === 'mall_item' && $mallId <= 0) {
        bg_admin_err('mall_item_id required for mall_item');
    }
    if ($type === 'badge' && $badgeId <= 0) {
        bg_admin_err('badge_id required for badge');
    }
    if ($type === 'vip' && $vipLevel <= 0) {
        bg_admin_err('vip_level required for vip');
    }

    if ($id > 0) {
        $stmt = $conn->prepare(
            "UPDATE birthday_gift_rewards
             SET reward_type=?, label=?, display_value=?, image_url=?, mall_item_id=NULLIF(?,0),
                 badge_id=NULLIF(?,0), vip_level=NULLIF(?,0), duration_days=?, sort_order=?, is_active=?
             WHERE id=?"
        );
        $stmt->bind_param(
            'ssssiiiiiii',
            $type, $label, $display, $image, $mallId, $badgeId, $vipLevel, $days, $sort, $active, $id
        );
        $stmt->execute();
        $stmt->close();
    } else {
        $stmt = $conn->prepare(
            "INSERT INTO birthday_gift_rewards
             (campaign_id, reward_type, label, display_value, image_url, mall_item_id, badge_id, vip_level, duration_days, sort_order, is_active)
             VALUES (?,?,?,?,?,NULLIF(?,0),NULLIF(?,0),NULLIF(?,0),?,?,?)"
        );
        $stmt->bind_param(
            'issssiiiiii',
            $campaignId, $type, $label, $display, $image, $mallId, $badgeId, $vipLevel, $days, $sort, $active
        );
        $stmt->execute();
        $id = (int) $stmt->insert_id;
        $stmt->close();
    }
    bg_admin_ok(['message' => 'Reward saved'], ['reward_id' => $id]);
}

if ($action === 'delete_reward') {
    $id = (int) ($req['reward_id'] ?? $req['id'] ?? 0);
    if ($id <= 0) {
        bg_admin_err('reward_id required');
    }
    $conn->query('DELETE FROM birthday_gift_rewards WHERE id = ' . (int) $id);
    bg_admin_ok(['message' => 'Reward deleted'], ['reward_id' => $id]);
}

if ($action === 'list_mall_items') {
    $cat = trim((string) ($req['category'] ?? ''));
    $sql = "SELECT id, item_name, category, image_url, svga_url, status FROM mall_items WHERE 1=1";
    if ($cat !== '') {
        $sql .= " AND category = '" . $conn->real_escape_string($cat) . "'";
    }
    $sql .= " ORDER BY id DESC LIMIT 500";
    $res = $conn->query($sql);
    $rows = [];
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $rows[] = $r;
        }
    }
    bg_admin_ok(['message' => 'Mall items'], ['items' => $rows]);
}

if ($action === 'list_badges') {
    $res = $conn->query('SELECT id, name, badge_url FROM admin_badges ORDER BY id DESC LIMIT 500');
    $rows = [];
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $rows[] = $r;
        }
    }
    bg_admin_ok(['message' => 'Badges'], ['badges' => $rows]);
}

if ($action === 'claims') {
    $limit = max(1, min(200, (int) ($req['limit'] ?? 50)));
    $res = $conn->query(
        "SELECT c.*, u.name AS user_name, u.unique_user_id
         FROM birthday_gift_claims c
         LEFT JOIN users u ON u.id = c.user_id
         ORDER BY c.id DESC LIMIT {$limit}"
    );
    $rows = [];
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $rows[] = $r;
        }
    }
    bg_admin_ok(['message' => 'Claims'], ['claims' => $rows]);
}

bg_admin_err('Invalid action');
