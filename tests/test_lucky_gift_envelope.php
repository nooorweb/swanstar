<?php
declare(strict_types=1);

if (file_exists('/var/www/swanstar/public/gift_broadcast_helper.php')) {
    require_once '/var/www/swanstar/public/gift_broadcast_helper.php';
} else {
    require_once __DIR__ . '/../public/gift_broadcast_helper.php';
}

echo "=== QA TEST: Lucky Gift Broadcast & SVGA Win Mapping ===\n\n";

$testsPassed = 0;
$totalTests = 0;

function assertCondition(bool $cond, string $name): void {
    global $testsPassed, $totalTests;
    $totalTests++;
    if ($cond) {
        $testsPassed++;
        echo " [PASS] $name\n";
    } else {
        echo " [FAIL] $name\n";
    }
}

// Test 1: Win payload enrichment
$winPayload = [
    'sender_id' => 101,
    'receiver_id' => 202,
    'room_id' => 55,
    'is_lucky' => 1,
    'is_win' => 1,
    'multiplier' => 10,
    'win_coins' => 1000,
    'gift_id' => 45,
    'gift_name' => 'Lucky Crown',
    'gift_image' => 'https://example.com/crown.png'
];

$winEnvelope = gift_broadcast_ws_envelope('lucky_gift:result', $winPayload);

assertCondition($winEnvelope !== null, 'Envelope generated for lucky_gift:result (win)');
assertCondition($winEnvelope['is_win'] === true, 'is_win is strictly boolean true on win');
assertCondition($winEnvelope['is_win_int'] === 1, 'is_win_int is integer 1 on win');
assertCondition($winEnvelope['win_coins'] === 1000, 'win_coins is integer 1000');
assertCondition($winEnvelope['multiplier'] === 10, 'multiplier is integer 10');
assertCondition($winEnvelope['lucky_num_points'] === 1000, 'lucky_num_points matches win_coins (1000) for SVGA dynamic text');
assertCondition(!empty($winEnvelope['spin_id']), 'spin_id is non-empty string');
assertCondition($winEnvelope['room_id'] === 55, 'room_id is present at root level');
assertCondition(isset($winEnvelope['data']) && is_array($winEnvelope['data']), 'data envelope is present');
assertCondition($winEnvelope['data']['lucky_num_points'] === 1000, 'data.lucky_num_points matches win_coins (1000)');

// Test 2: Lose payload enrichment
$losePayload = [
    'sender_id' => 101,
    'receiver_id' => 202,
    'room_id' => 55,
    'is_lucky' => 1,
    'is_win' => 0,
    'multiplier' => 0,
    'win_coins' => 0,
    'gift_id' => 45,
    'gift_name' => 'Lucky Crown'
];

$loseEnvelope = gift_broadcast_ws_envelope('lucky_gift:result', $losePayload);

assertCondition($loseEnvelope !== null, 'Envelope generated for lucky_gift:result (lose)');
assertCondition($loseEnvelope['is_win'] === false, 'is_win is strictly boolean false on lose');
assertCondition($loseEnvelope['is_win_int'] === 0, 'is_win_int is integer 0 on lose');
assertCondition($loseEnvelope['win_coins'] === 0, 'win_coins is integer 0 on lose');
assertCondition($loseEnvelope['multiplier'] === 0, 'multiplier is integer 0 on lose');
assertCondition($loseEnvelope['lucky_num_points'] === 0, 'lucky_num_points is integer 0 on lose');

// Test 3: gift:sent envelope with lucky gift
$giftSentPayload = [
    'sender_id' => 101,
    'receiver_id' => 202,
    'room_id' => 55,
    'is_lucky' => true,
    'is_win' => 1,
    'multiplier' => 5,
    'win_coins' => 500,
    'gift_id' => 45
];

$giftSentEnvelope = gift_broadcast_ws_envelope('gift:sent', $giftSentPayload);

assertCondition($giftSentEnvelope !== null, 'Envelope generated for gift:sent');
assertCondition($giftSentEnvelope['is_win'] === true, 'gift:sent preserves boolean is_win');
assertCondition($giftSentEnvelope['lucky_num_points'] === 500, 'gift:sent contains lucky_num_points');

// Test 4: lucky_gift:spin envelope
$spinEnvelope = gift_broadcast_ws_envelope('lucky_gift:spin', $winPayload);
assertCondition($spinEnvelope !== null, 'Envelope generated for lucky_gift:spin');
assertCondition($spinEnvelope['event'] === 'lucky_gift:spin', 'Event name is lucky_gift:spin');
assertCondition($spinEnvelope['lucky_num_points'] === 1000, 'lucky_gift:spin contains lucky_num_points');

echo "\nSummary: $testsPassed / $totalTests tests passed.\n";

if ($testsPassed === $totalTests) {
    echo "=== ALL QA CHECKS PASSED ===\n";
    exit(0);
} else {
    echo "=== SOME CHECKS FAILED ===\n";
    exit(1);
}
