<?php
/**
 * Test script for Private Red Envelope feature
 */

require_once __DIR__ . '/../public/config.php';
require_once __DIR__ . '/../public/private_red_envelope_helper.php';

echo "=== Private Red Envelope Verification Suite ===\n";

// 1. Ensure schema
private_red_envelope_ensure_schema($conn);
echo "✔ Schema ensured\n";

// Check if test users exist or create mock test users
$user1Id = 999901;
$user2Id = 999902;
$otherId = 999903;

foreach ([$user1Id => 'Alice Sender', $user2Id => 'Bob Receiver', $otherId => 'Charlie Imposter'] as $uid => $uname) {
    $conn->query("
        INSERT INTO users (id, name, username, unique_user_id, gold_coins, created_at, updated_at)
        VALUES ({$uid}, '{$uname}', 'user_{$uid}', '{$uid}', 50000.00, NOW(), NOW())
        ON DUPLICATE KEY UPDATE name = '{$uname}', updated_at = NOW()
    ");
    $conn->query("
        INSERT INTO user_coins (user_id, gold_coins, diamond_coins, created_at, updated_at)
        VALUES ({$uid}, 50000.00, 0.00, NOW(), NOW())
        ON DUPLICATE KEY UPDATE gold_coins = 50000.00, updated_at = NOW()
    ");
}
echo "✔ Test users seeded with 50,000 coins\n";

// Test A: Minimum send check
$resMin = private_red_envelope_send($conn, $user1Id, $user2Id, 400);
assert($resMin['ok'] === false && strpos($resMin['message'], '500') !== false);
echo "✔ Test A passed: Minimum send amount enforced (<500 rejected)\n";

// Test B: Insufficient balance check
$resPoor = private_red_envelope_send($conn, $user1Id, $user2Id, 100000);
assert($resPoor['ok'] === false && $resPoor['message'] === 'Not enough gold coins');
echo "✔ Test B passed: Insufficient balance rejected ('Not enough gold coins')\n";

// Test C: Valid send (1,000 coins)
$initSenderBal = user_wallet_live_balances($conn, $user1Id)['gold_coins'];
$resSend = private_red_envelope_send($conn, $user1Id, $user2Id, 1000);
assert($resSend['ok'] === true);
$env = $resSend['data']['envelope'];
assert($env['amount'] === 1000);
assert($env['receiver_amount'] === 800);
assert($env['fee_percent'] === 20);
assert($env['status'] === 'pending');
assert(count($resSend['data']['messages']) === 1);
assert($resSend['data']['messages'][0]['message_type'] === 'red_envelope');

$newSenderBal = user_wallet_live_balances($conn, $user1Id)['gold_coins'];
assert((int)round($newSenderBal) === (int)round($initSenderBal - 1000));
echo "✔ Test C passed: Valid send deducted full amount into escrow (1,000 sent, 800 receiver amount, 200 platform fee)\n";

$envelopeId1 = $env['envelope_id'];

// Test D: Unauthorized accept
$resUnauth = private_red_envelope_accept($conn, $otherId, $envelopeId1);
assert($resUnauth['ok'] === false && strpos($resUnauth['message'], 'Only the recipient') !== false);
echo "✔ Test D passed: Unauthorized accept by third party rejected\n";

// Test E: Authorized accept by receiver
$initReceiverBal = user_wallet_live_balances($conn, $user2Id)['gold_coins'];
$resAccept = private_red_envelope_accept($conn, $user2Id, $envelopeId1);
assert($resAccept['ok'] === true);
assert($resAccept['data']['envelope']['status'] === 'accepted');
assert(count($resAccept['data']['messages']) === 1);
assert($resAccept['data']['messages'][0]['message_type'] === 'red_envelope_notice');

$newReceiverBal = user_wallet_live_balances($conn, $user2Id)['gold_coins'];
assert((int)round($newReceiverBal) === (int)round($initReceiverBal + 800));
echo "✔ Test E passed: Receiver accepted and credited 800 coins (80% payout)\n";

// Test F: Idempotent accept
$resAccept2 = private_red_envelope_accept($conn, $user2Id, $envelopeId1);
assert($resAccept2['ok'] === true);
assert($resAccept2['data']['envelope']['status'] === 'accepted');
$receiverBalAfter2 = user_wallet_live_balances($conn, $user2Id)['gold_coins'];
assert((int)round($receiverBalAfter2) === (int)round($newReceiverBal));
echo "✔ Test F passed: Second accept call is idempotent (no extra coins moved)\n";

// Test G: Decline flow
$resSend2 = private_red_envelope_send($conn, $user1Id, $user2Id, 500);
assert($resSend2['ok'] === true);
$envelopeId2 = $resSend2['data']['envelope']['envelope_id'];

$balBeforeDecline = user_wallet_live_balances($conn, $user1Id)['gold_coins'];
$resDecline = private_red_envelope_decline($conn, $user2Id, $envelopeId2);
assert($resDecline['ok'] === true);
assert($resDecline['data']['envelope']['status'] === 'declined');

$balAfterDecline = user_wallet_live_balances($conn, $user1Id)['gold_coins'];
assert((int)round($balAfterDecline) === (int)round($balBeforeDecline + 500));
echo "✔ Test G passed: Decline refunded 100% (500 coins) to sender\n";

// Test H: Idempotent decline
$resDecline2 = private_red_envelope_decline($conn, $user2Id, $envelopeId2);
assert($resDecline2['ok'] === true);
$balAfterDecline2 = user_wallet_live_balances($conn, $user1Id)['gold_coins'];
assert((int)round($balAfterDecline2) === (int)round($balAfterDecline));
echo "✔ Test H passed: Second decline call is idempotent (no extra coins moved)\n";

// Test I: Expiry Cron flow
$resSend3 = private_red_envelope_send($conn, $user1Id, $user2Id, 700);
assert($resSend3['ok'] === true);
$envelopeId3 = $resSend3['data']['envelope']['envelope_id'];

// Artificially expire the envelope
$conn->query("UPDATE private_red_envelopes SET expires_at = NOW() - INTERVAL 1 HOUR WHERE id = {$envelopeId3}");

$balBeforeExpire = user_wallet_live_balances($conn, $user1Id)['gold_coins'];
$cronRes = private_red_envelope_expire_pending($conn, 10);
assert($cronRes['ok'] === true && $cronRes['processed'] >= 1);

$balAfterExpire = user_wallet_live_balances($conn, $user1Id)['gold_coins'];
assert((int)round($balAfterExpire) === (int)round($balBeforeExpire + 700));

$checkEnv = $conn->query("SELECT status FROM private_red_envelopes WHERE id = {$envelopeId3}")->fetch_assoc();
assert($checkEnv['status'] === 'expired');
echo "✔ Test I passed: Expiry cron refunded 100% (700 coins) and marked status = 'expired'\n";

// Clean up test data
$conn->query("DELETE FROM private_red_envelopes WHERE sender_id IN ({$user1Id}, {$user2Id}, {$otherId})");
$conn->query("DELETE FROM chat_messages WHERE sender_id IN ({$user1Id}, {$user2Id}, {$otherId}) OR receiver_id IN ({$user1Id}, {$user2Id}, {$otherId})");
$conn->query("DELETE FROM coin_transactions WHERE sender_id IN ({$user1Id}, {$user2Id}, {$otherId}) OR receiver_id IN ({$user1Id}, {$user2Id}, {$otherId})");
$conn->query("DELETE FROM user_coins WHERE user_id IN ({$user1Id}, {$user2Id}, {$otherId})");
$conn->query("DELETE FROM users WHERE id IN ({$user1Id}, {$user2Id}, {$otherId})");

echo "\nALL 9 TESTS PASSED SUCCESSFULLY! 🎯\n";

