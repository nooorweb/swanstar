<?php
require "public/config.php";

$conn->query("INSERT INTO users (name, username, country, password) VALUES ('TestUser', 'testuser_wd', 'PK', '1234')");
$userId = $conn->insert_id;

$conn->query("INSERT INTO user_coins (user_id, diamond_coins, gold_coins) VALUES ($userId, 1500000, 10000)");

$_POST = [
    'action' => 'request_withdrawal_v2',
    'user_id' => $userId,
    'bank_id' => 1,
    'amount' => 1000000,
    'user_account' => '123456789'
];

ob_start();
include "public/withdrawal_system.php";
if (function_exists('requestWithdrawalV2')) {
    requestWithdrawalV2($conn);
}
$out = ob_get_clean();

$res = $conn->query("SELECT diamond_coins, gold_coins FROM user_coins WHERE user_id = $userId")->fetch_assoc();
echo "Output: $out\n";
echo "Diamonds after: " . $res['diamond_coins'] . "\n";
echo "Gold after: " . $res['gold_coins'] . "\n";

$conn->query("DELETE FROM user_coins WHERE user_id = $userId");
$conn->query("DELETE FROM withdrawal_requests WHERE user_id = $userId");
$conn->query("DELETE FROM users WHERE id = $userId");
