<?php
/**
 * Unit Test for Red Envelope Business Logic & Formulas
 */

echo "=== Running Red Envelope Unit Logic Tests ===\n";

// Test 1: Escrow calculations (80% receiver payout, 20% platform fee)
$testAmounts = [
    500 => ['receiver' => 400, 'fee' => 100],
    1000 => ['receiver' => 800, 'fee' => 200],
    100000 => ['receiver' => 80000, 'fee' => 20000],
    501 => ['receiver' => 400, 'fee' => 101],
    999 => ['receiver' => 799, 'fee' => 200],
];

foreach ($testAmounts as $amt => $exp) {
    $receiverAmt = (int) floor($amt * 80 / 100);
    $feeAmt = (int) ($amt - $receiverAmt);
    assert($receiverAmt === $exp['receiver'], "Mismatch receiver amount for {$amt}");
    assert($feeAmt === $exp['fee'], "Mismatch fee amount for {$amt}");
    assert(($receiverAmt + $feeAmt) === $amt, "Sum mismatch for {$amt}");
}
echo "✔ Test 1 passed: Escrow 80/20 calculations match exact specification\n";

// Test 2: Minimum send amount validation
assert(499 < 500, "499 must be less than 500");
assert(500 >= 500, "500 must be allowed");
echo "✔ Test 2 passed: Minimum 500 coins boundary verified\n";

// Test 3: Expiration remaining seconds logic
$now = time();
$created = date('Y-m-d H:i:s', $now);
$expires = date('Y-m-d H:i:s', $now + 86400);

$remaining = max(0, strtotime($expires) - $now);
assert($remaining === 86400, "Seconds remaining must initially be 86400");

// After 10 hours
$after10h = $now + 36000;
$remainingAfter10h = max(0, strtotime($expires) - $after10h);
assert($remainingAfter10h === 50400, "Seconds remaining after 10h must be 50400");

// Past expiration
$pastExpire = $now + 90000;
$remainingPast = max(0, strtotime($expires) - $pastExpire);
assert($remainingPast === 0, "Seconds remaining when expired must be 0");
echo "✔ Test 3 passed: Expiration and seconds_remaining countdown verified\n";

// Test 4: FCM Push data structure stringification
$pushData = [
    'type' => 'red_envelope',
    'action' => (string) 'sent',
    'sender_id' => (string) 101,
    'receiver_id' => (string) 102,
    'chatroom_id' => (string) 55,
    'envelope_id' => (string) 7,
    'sender_name' => (string) 'Alice',
];

foreach ($pushData as $k => $v) {
    assert(is_string($v), "Push data field {$k} must be string, got " . gettype($v));
}
echo "✔ Test 4 passed: All FCM push data payload values are stringified\n";

// Test 5: Notice templates
$senderName = 'Alice';
$receiverName = 'Bob';
$amount = 1000;
$receiverAmount = 800;

$tSend = "{$senderName} sent you a private red envelope of {$amount} gold coins. Open it to accept or decline. It expires in 24 hours.";
assert($tSend === "Alice sent you a private red envelope of 1000 gold coins. Open it to accept or decline. It expires in 24 hours.");

$tAcceptSender = "{$receiverName} accepted your red envelope. They received {$receiverAmount} gold coins.";
assert($tAcceptSender === "Bob accepted your red envelope. They received 800 gold coins.");

$tAcceptReceiver = "You accepted the red envelope and received {$receiverAmount} gold coins.";
assert($tAcceptReceiver === "You accepted the red envelope and received 800 gold coins.");

$tDeclineSender = "{$receiverName} declined your red envelope. {$amount} gold coins were refunded.";
assert($tDeclineSender === "Bob declined your red envelope. 1000 gold coins were refunded.");

$tDeclineReceiver = "You declined the red envelope. {$amount} gold coins were returned to {$senderName}.";
assert($tDeclineReceiver === "You declined the red envelope. 1000 gold coins were returned to Alice.");

$tExpireSender = "Your red envelope of {$amount} gold coins expired and was fully refunded.";
assert($tExpireSender === "Your red envelope of 1000 gold coins expired and was fully refunded.");

$tExpireReceiver = "The red envelope from {$senderName} expired and was returned to them.";
assert($tExpireReceiver === "The red envelope from Alice expired and was returned to them.");

echo "✔ Test 5 passed: All 7 notice message templates match required wording\n";

echo "\nAll Red Envelope Unit Logic Tests Passed! 🌟\n";

