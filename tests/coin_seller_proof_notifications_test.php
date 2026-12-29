<?php
require_once __DIR__ . '/../public/coin_seller_helpers.php';
require_once __DIR__ . '/../public/withdrawal_seller_credit_helper.php';
require_once __DIR__ . '/../public/withdrawal_coin_seller_helper.php';

function proof_assert(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    echo "PASS: {$message}\n";
}

$helper = file_get_contents(__DIR__ . '/../public/withdrawal_coin_seller_helper.php');
$system = file_get_contents(__DIR__ . '/../public/withdrawal_system.php');
$cron = file_get_contents(__DIR__ . '/../public/cron_withdrawal_expire.php');

proof_assert(strpos($helper, 'proof_reminder_12h_sent_at') !== false, '12-hour reminder marker is defined');
proof_assert(strpos($helper, 'proof_reminder_24h_sent_at') !== false, '24-hour reminder marker is defined');
proof_assert(strpos($helper, 'proof_reminder_36h_sent_at') !== false, '36-hour reminder marker is defined');
proof_assert(strpos($helper, "WHERE request_type = 'coin_seller'") !== false, 'Reminders are scoped to coin-seller withdrawals');
proof_assert(strpos($helper, 'withdrawal_proof_reminder') !== false, 'Reminder Assistant type is implemented');
proof_assert(strpos($helper, 'AND proof_status = \'required\'') !== false, 'Reminders stop when proof is uploaded or overdue');
proof_assert(strpos($system, "'withdrawal_proof_received'") !== false, 'Requester proof-received message is implemented');
proof_assert(strpos($system, "'image_path' => " . '$proofUrl') !== false, 'Requester proof metadata includes screenshot URL');
proof_assert(strpos($system, 'payment_proof_url = ?') !== false, 'Upload stores payment_proof_url');
proof_assert(strpos($system, "'withdrawal_proof_uploaded'") !== false, 'Existing seller upload confirmation remains');
proof_assert(strpos($cron, 'withdrawal_cs_send_due_proof_reminders') !== false, 'Cron executes due reminder processing');

$_SERVER['HTTP_HOST'] = 'swanstarvoice.online';
$_SERVER['HTTPS'] = 'on';
proof_assert(withdrawal_cs_proof_url('uploads/withdrawal_proofs/proof.jpg') === 'https://swanstarvoice.online/uploads/withdrawal_proofs/proof.jpg', 'Stored proof URLs use HTTPS');

$expires = date('Y-m-d H:i:s', time() + 3 * 3600);
proof_assert(withdrawal_cs_proof_remaining_seconds($expires, 'required') >= 10790, 'Remaining-seconds calculation is positive');
proof_assert(withdrawal_cs_proof_remaining_seconds($expires, 'uploaded') === 0, 'Uploaded proof has zero remaining time');

fwrite(STDOUT, "Coin-seller proof notification checks passed.\n");
