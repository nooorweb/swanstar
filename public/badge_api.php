<?php
if (!defined('SKIP_SESSION')) {
    define('SKIP_SESSION', true);
}

include 'config.php';
header('Content-Type: application/json');
$action = $_GET['action'] ?? $_POST['action'] ?? '';

function jok($m, $x=[]) { return json_encode(['status'=>'success','message'=>$m]+$x); }
function jerr($m) { return json_encode(['status'=>'error','message'=>$m]); }

try {
    switch ($action) {
        case 'create':
            $name = trim($_POST['name'] ?? '');
            if ($name === '') exit(jerr('Name required'));
            $conn->begin_transaction();
            $conn->query("INSERT INTO admin_badges (name) VALUES ('".$conn->real_escape_string($name)."')");
            $bid = $conn->insert_id;
            if (isset($_FILES['badge']) && $_FILES['badge']['error'] === UPLOAD_ERR_OK) {
                $ext = strtolower(pathinfo($_FILES['badge']['name'], PATHINFO_EXTENSION));
                if (!in_array($ext, ['png','jpg','jpeg','gif','svg','svga','webp'])) { $conn->rollback(); exit(jerr('Invalid file type')); }
                $fn = 'badge_'.$bid.'_'.time().'.'.$ext;
                $ud = __DIR__.'/uploads/badges/';
                if (!is_dir($ud)) mkdir($ud, 0777, true);
                if (move_uploaded_file($_FILES['badge']['tmp_name'], $ud.$fn)) {
                    $url = 'uploads/badges/'.$fn;
                    $conn->query("UPDATE admin_badges SET badge_url = '".$conn->real_escape_string($url)."' WHERE id = $bid");
                }
            }
            $conn->commit();
            echo jok('Created', ['id'=>$bid,'name'=>$name]); break;

        case 'update':
            $id = intval($_POST['id'] ?? 0); $name = trim($_POST['name'] ?? '');
            if ($id <= 0 || $name === '') exit(jerr('Required'));
            $conn->query("UPDATE admin_badges SET name = '".$conn->real_escape_string($name)."' WHERE id = $id");
            if (isset($_FILES['badge']) && $_FILES['badge']['error'] === UPLOAD_ERR_OK) {
                $old = $conn->query("SELECT badge_url FROM admin_badges WHERE id = $id")->fetch_assoc();
                if ($old && $old['badge_url']) { $p = __DIR__.'/'.$old['badge_url']; if (file_exists($p)) unlink($p); }
                $ext = strtolower(pathinfo($_FILES['badge']['name'], PATHINFO_EXTENSION));
                $fn = 'badge_'.$id.'_'.time().'.'.$ext;
                $ud = __DIR__.'/uploads/badges/';
                if (!is_dir($ud)) mkdir($ud, 0777, true);
                if (move_uploaded_file($_FILES['badge']['tmp_name'], $ud.$fn)) {
                    $url = 'uploads/badges/'.$fn;
                    $conn->query("UPDATE admin_badges SET badge_url = '".$conn->real_escape_string($url)."' WHERE id = $id");
                }
            }
            echo jok('Updated'); break;

        case 'delete':
            $id = intval($_POST['id'] ?? 0); if ($id <= 0) exit(jerr('Required'));
            $r = $conn->query("SELECT badge_url FROM admin_badges WHERE id = $id")->fetch_assoc();
            if ($r && $r['badge_url']) { $p = __DIR__.'/'.$r['badge_url']; if (file_exists($p)) unlink($p); }
            $conn->query("DELETE FROM admin_badges WHERE id = $id");
            echo jok('Deleted'); break;

        case 'list':
            $res = $conn->query("SELECT b.*, (SELECT COUNT(*) FROM user_admin_badges WHERE badge_id = b.id) as assigned_users FROM admin_badges b ORDER BY b.id DESC");
            $list = []; while ($row = $res->fetch_assoc()) $list[] = $row;
            echo jok('OK', ['badges'=>$list]); break;

        case 'get':
            $id = intval($_GET['id'] ?? 0); if ($id <= 0) exit(jerr('Required'));
            $r = $conn->query("SELECT * FROM admin_badges WHERE id = $id")->fetch_assoc();
            if (!$r) exit(jerr('Not found'));
            echo jok('OK', ['badge'=>$r]); break;

        case 'assign':
            $uid = intval($_POST['user_id'] ?? 0); $bid = intval($_POST['badge_id'] ?? 0);
            if ($uid <= 0 || $bid <= 0) exit(jerr('Required'));
            $conn->query("INSERT IGNORE INTO user_admin_badges (user_id, badge_id) VALUES ($uid, $bid)");
            $assigned = $conn->affected_rows > 0;
            if ($assigned) {
                try {
                    require_once __DIR__ . '/admin_notification_helper.php';
                    $badgeName = 'Honor Medal';
                    $badgeUrl = '';
                    $bStmt = $conn->prepare("SELECT name, badge_url FROM admin_badges WHERE id = ? LIMIT 1");
                    if ($bStmt) {
                        $bStmt->bind_param("i", $bid);
                        $bStmt->execute();
                        if ($bRow = $bStmt->get_result()->fetch_assoc()) {
                            $badgeName = (string)($bRow['name'] ?? 'Honor Medal');
                            $badgeUrl = (string)($bRow['badge_url'] ?? '');
                        }
                        $bStmt->close();
                    }
                    if (function_exists('admin_notify_badge_awarded')) {
                        admin_notify_badge_awarded($conn, $uid, $bid, $badgeName, $badgeUrl, (int)($_SESSION['user_id'] ?? 0));
                    }
                } catch (Throwable $notifErr) {
                    error_log('badge_api assign notification error: ' . $notifErr->getMessage());
                }
            }
            echo $assigned ? jok('Assigned') : jerr('Already assigned'); break;

        case 'unassign':
            $uid = intval($_POST['user_id'] ?? 0); $bid = intval($_POST['badge_id'] ?? 0);
            if ($uid <= 0 || $bid <= 0) exit(jerr('Required'));
            $conn->query("DELETE FROM user_admin_badges WHERE user_id = $uid AND badge_id = $bid");
            echo jok('Unassigned'); break;

        case 'user_badges':
            $uid = intval($_GET['user_id'] ?? 0); if ($uid <= 0) exit(jerr('Required'));
            // Filter out staff role banners (e.g. role_super_admin.png) so only genuine honor medals display in badges
            $res = $conn->query("
                SELECT ub.id AS assignment_id, ub.user_id, ub.badge_id, b.id, b.name, b.badge_url 
                FROM user_admin_badges ub 
                JOIN admin_badges b ON ub.badge_id = b.id 
                WHERE ub.user_id = $uid
                  AND (b.badge_url NOT LIKE '%uploads/roles/%' AND b.badge_url NOT LIKE '%role_super_admin%')
                  AND LOWER(REPLACE(REPLACE(b.name, ' ', ''), '_', '')) NOT IN (
                      'superadmin', 'countryhead', 'countryheadmanager', 'manager', 'assistantmanager', 'bd', 'bdleader', 'customerservice'
                  )
                ORDER BY ub.id DESC
            ");
            $list = [];
            if ($res) {
                $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                $host = $_SERVER['HTTP_HOST'] ?? 'swanstarvoice.online';
                if ($host === 'swanstarvoice.online' || stripos($host, 'swanstarvoice.online') !== false) {
                    $scheme = 'https';
                }
                $base = $scheme . '://' . $host;
                while ($row = $res->fetch_assoc()) {
                    $url = trim((string)($row['badge_url'] ?? ''));
                    if ($url !== '') {
                        if (!preg_match('~^https?://~i', $url)) {
                            $url = $base . '/' . ltrim($url, '/');
                        }
                        $row['badge_url'] = $url;
                        $list[] = $row;
                    }
                }
            }
            echo jok('OK', ['badges'=>$list]); break;

        case 'users_list':
            $s = $conn->real_escape_string($_GET['search'] ?? '');
            $wh = $s ? "WHERE u.id LIKE '%$s%' OR u.username LIKE '%$s%' OR u.name LIKE '%$s%' OR u.unique_user_id LIKE '%$s%'" : '';
            $res = $conn->query("SELECT u.id, u.username, u.name, u.unique_user_id, u.profile_url, u.country, (SELECT GROUP_CONCAT(b.name SEPARATOR ', ') FROM user_admin_badges ub JOIN admin_badges b ON ub.badge_id = b.id WHERE ub.user_id = u.id) as assigned_badges FROM users u $wh ORDER BY u.id DESC LIMIT 100");
            $users = []; while ($row = $res->fetch_assoc()) $users[] = $row;
            echo jok('OK', ['users'=>$users]); break;

        default: echo jerr('Invalid action');
    }
} catch (Exception $e) { echo jerr($e->getMessage()); }
?>