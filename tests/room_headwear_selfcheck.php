<?php
/**
 * Tiny self-check for room headwear purchase/category helpers.
 * Run: php tests/room_headwear_selfcheck.php
 */
require_once __DIR__ . '/../public/room_headwear_helper.php';

$fail = 0;
$assert = static function (bool $ok, string $msg) use (&$fail): void {
    if ($ok) {
        echo "OK  {$msg}\n";
        return;
    }
    $fail++;
    echo "FAIL {$msg}\n";
};

$assert(mall_is_room_headwear('room_headwear'), 'exact room_headwear matches');
$assert(!mall_is_room_headwear('headwear'), 'avatar headwear is not room_headwear');
$assert(!mall_is_room_headwear('room_headwear_extra'), 'partial category does not match');

$tierItem = [
    'category' => 'headwear',
    'is_free' => 0,
    'price' => null,
    'validity_days' => null,
    'price_7_days' => '5000.00',
    'price_30_days' => '30000.00',
];
$r7 = mall_resolve_purchase($tierItem, 7);
$assert($r7['ok'] && $r7['cost'] == 5000.0 && !$r7['free'], '7-day tier price');
$bad = mall_resolve_purchase($tierItem, 15);
$assert(!$bad['ok'], 'reject days the item does not offer');

$fixed = [
    'category' => 'room_headwear',
    'is_free' => 0,
    'price' => '300000.00',
    'validity_days' => 15,
    'price_7_days' => null,
    'price_30_days' => null,
];
$rf = mall_resolve_purchase($fixed, 15);
$assert($rf['ok'] && $rf['cost'] == 300000.0 && $rf['days'] === 15, 'fixed period room headwear');

$free = $fixed;
$free['is_free'] = 1;
$rfree = mall_resolve_purchase($free, 15);
$assert($rfree['ok'] && $rfree['free'] && $rfree['cost'] == 0.0, 'is_free claims cost 0');

$zeroOther = $tierItem;
$zeroOther['price_7_days'] = '0.00';
$rz = mall_resolve_purchase($zeroOther, 7);
$assert(!$rz['ok'], 'other categories stay unpurchasable at price 0 unless is_free');

$zeroRoom = $fixed;
$zeroRoom['price'] = '0.00';
$rzero = mall_resolve_purchase($zeroRoom, 15);
$assert($rzero['ok'] && $rzero['free'], 'room_headwear price 0 counts as free');

$iso = mall_iso_expires('2027-01-14 10:00:00');
$assert(is_string($iso) && str_contains($iso, '2027-01-14'), 'expires_at formats as ISO-like datetime');

if ($fail > 0) {
    fwrite(STDERR, "{$fail} check(s) failed\n");
    exit(1);
}
echo "All checks passed\n";
