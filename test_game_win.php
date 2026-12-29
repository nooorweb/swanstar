<?php
require "public/config.php";
require "public/game_win_helper.php";

$data = [
    'user_id' => 786,
    'user_name' => 'Tester',
    'profile_url' => '',
    'country' => 'Pakistan',
    'country_code' => 'PK',
    'game_id' => 'Greedy',
    'game_name' => 'Greedy Game',
    'game_image' => '',
    'win_coins' => 60000,
    'round_id' => '1',
    'order_id' => '1',
    'created_at' => date('Y-m-d H:i:s'),
];
$ann = game_win_build_announcement_payload($data);
$res = game_win_push_event('game_win:announcement', $ann, 'PK');
var_dump($res);
