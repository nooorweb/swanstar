<?php
declare(strict_types=1);

// Run with --db on the server: all fixture writes use connection-local temporary tables.
$root = getenv('COSMETIC_TEST_PUBLIC') ?: __DIR__ . '/../public';
require_once $root . '/cosmetic_expiry_helper.php';
$checks = 0;
function check(bool $condition, string $message): void
{
    global $checks;
    if (!$condition) {
        throw new RuntimeException($message);
    }
    $checks++;
}
date_default_timezone_set('UTC');
$noon = strtotime('2026-12-02 12:00:00');
check(!cosmetic_is_expired(null, $noon), 'Permanent item');
check(!cosmetic_is_expired('2026-12-02', $noon), 'Date-only valid all day');
check(cosmetic_is_expired('2026-12-02', strtotime('2026-12-03')), 'Date-only expired next day');
check(cosmetic_is_expired('2026-12-02 11:59:59', $noon), 'MySQL timestamp');
check(cosmetic_is_expired('2026-12-02T12:00:00Z', $noon), 'Exact expiry boundary');
check(!cosmetic_is_expired('2026-12-02T17:00:01+05:00', $noon), 'ISO offset');
check(cosmetic_is_expired('invalid', $noon), 'Invalid date fails closed');

if (in_array('--db', $argv, true)) {
    define('SKIP_SESSION', true);
    require $root . '/config.php';
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $schema = $conn->query('SELECT DATABASE()')->fetch_row()[0];
    foreach (['users', 'backpack', 'mall_items', 'user_vips', 'user_svips', 'user_vip_equipment', 'user_svip_equipment', 'vip_levels_config', 'svip_levels_config', 'svip_perks', 'rooms', 'room_participants', 'room_seats'] as $table) {
        $ddl = $conn->query("SHOW CREATE TABLE `$table`")->fetch_row()[1];
        $conn->query(str_replace('CREATE TABLE', 'CREATE TEMPORARY TABLE', $ddl));
    }
    require_once $root . '/backpack_equip_broadcast_helper.php';
    $conn->query("INSERT INTO users (id, username, name, unique_user_id, vip_level, svip_level) VALUES (42,'expiry-test','Expiry Test','42000',3,0),(43,'svip-test','SVIP Test','43000',0,4),(44,'stale-test','Stale Test','44000',3,4)");
    $conn->query("INSERT INTO user_vips (user_id,vip_level,starts_at,expires_at,is_active) VALUES (42,3,NOW(),DATE_ADD(NOW(),INTERVAL 1 DAY),1)");
    $conn->query("INSERT INTO user_svips (user_id,svip_level,starts_at,expires_at,is_active) VALUES (43,4,NOW(),DATE_ADD(NOW(),INTERVAL 1 DAY),1)");
    $conn->query("INSERT INTO vip_levels_config (vip_level,profile_frame,frames,entry_effect,vehicle_effect,chat_bubble,vip_badge,mic_outer_frame,profile_card_style,profile_header) VALUES (3,'test/frame.svga','test/frame.svga','test/entry.svga','test/car.svga','test/bubble.svga','test/badge.svga','test/mic.svga','test/card.svga','test/header.svga')");
    check(vip_equipment_get($conn,42)['vip_frame'] === true, 'Legacy VIP defaults on');
    foreach (vip_equipment_slots() as $slot) {
        vip_equipment_set($conn,42,$slot,false);
        check(vip_equipment_get($conn,42)[$slot] === false, "VIP saved off $slot");
    }
    $vip = room_effects_get_user_vip_cosmetics($conn,42);
    check(!empty($vip['expires_at']), 'Joined VIP expiry');
    check(count($vip['equipped']) === count(vip_equipment_slots()), 'Joined complete VIP map');
    foreach (['profile_frame_url','frames_url','entry_effect_url','mic_outer_frame_url','vip_badge_url','chat_bubble_url','profile_card_style_url','profile_header_url'] as $key) {
        check($vip[$key] === null, "VIP off suppresses $key");
    }
    vip_equipment_set($conn,42,'vip_frame',true);
    check(!empty(room_effects_get_user_vip_cosmetics($conn,42)['profile_frame_url']), 'VIP on restores frame');
    foreach (svip_equipment_slots() as $slot) {
        svip_equipment_set($conn,43,$slot,false);
        check(svip_equipment_for_level($conn,43,4)[$slot] === false, "SVIP saved off $slot");
    }
    $svip = svip_equipment_payload($conn,43);
    check(count(array_filter($svip['assets'])) === 0, 'All SVIP off means no assets');
    svip_equipment_set($conn,43,'svip_ring',true);
    check(!empty(svip_equipment_payload($conn,43)['assets']['svip_ring']), 'SVIP on restores ring');
    check(svip_equipment_for_level($conn,43,3)['svip_mic'] === false, 'Unavailable mic explicitly false');
    $conn->query("INSERT INTO mall_items (id,item_name,category,image_url,svga_url) VALUES (1,'Fixture frame','headwear','test/frame.png','test/frame.svga'),(2,'Fixture ride','ride','test/car.png','test/car.svga')");
    $conn->query("INSERT INTO backpack (id,user_id,item_id,item_category,purchased_days,expires_at,is_equipped) VALUES (1,42,1,'headwear',1,DATE_SUB(NOW(),INTERVAL 1 SECOND),1),(2,42,2,'ride',1,DATE_ADD(NOW(),INTERVAL 1 DAY),1),(3,43,1,'headwear',1,NULL,0)");
    check(room_effects_equip_ride($conn,42,2)['ok'], 'Equip ride');
    check(room_effects_equip_ride($conn,42,0)['equipped'] === false, 'backpack_id zero clears ride');
    check(room_effects_get_equipped_mall_ride($conn,42) === null, 'Cleared ride stays off');
    $conn->query("UPDATE user_vips SET expires_at=DATE_SUB(NOW(),INTERVAL 1 SECOND) WHERE user_id=42");
    $conn->query("UPDATE user_svips SET expires_at=DATE_SUB(NOW(),INTERVAL 1 SECOND) WHERE user_id=43");
    check(room_effects_get_user_vip_cosmetics($conn,42)['has_active_vip'] === false, 'Expired VIP never displayed before sweep');
    check(count(array_filter(vip_equipment_get($conn,42))) === 0, 'Expired VIP map all false');
    check(count(array_filter(svip_equipment_payload($conn,43)['equipped'])) === 0, 'Expired SVIP map all false');
    check(count(array_filter(svip_equipment_payload($conn,43)['assets'])) === 0, 'Expired SVIP assets cleared');
    $look = backpack_build_live_look($conn,42);
    check(!$look['has_frame'] && !$look['has_entry'], 'Expired backpack and VIP excluded from live look');
    // Restore due flags after eager read cleanup to exercise the offline sweep.
    $conn->query('UPDATE backpack SET is_equipped=1 WHERE id=1');
    $conn->query('UPDATE user_vips SET is_active=1 WHERE user_id=42');
    $conn->query('UPDATE user_svips SET is_active=1 WHERE user_id=43');
    $affected = cosmetic_expire_due($conn);
    sort($affected);
    check($affected === [42,43,44], 'Offline sweep includes stale denormalized users');
    check((int)$conn->query('SELECT is_equipped FROM backpack WHERE id=1')->fetch_row()[0] === 0, 'Expired backpack flag cleared');
    check((int)$conn->query('SELECT SUM(is_active) FROM user_vips')->fetch_row()[0] === 0, 'Expired VIP inactive');
    check((int)$conn->query('SELECT SUM(is_active) FROM user_svips')->fetch_row()[0] === 0, 'Expired SVIP inactive');
    check((int)$conn->query('SELECT SUM(vip_level+svip_level) FROM users')->fetch_row()[0] === 0, 'Offline profile levels cleared');
    check(cosmetic_expire_due($conn) === [], 'Sweep idempotent');
    check((int)$conn->query("SELECT equipped FROM user_vip_equipment WHERE user_id=42 AND slot='vip_frame'")->fetch_row()[0] === 1, 'Saved preference preserved for renewal');
}
echo "Cosmetics: $checks checks passed\n";
