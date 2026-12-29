<?php
/**
 * Copy to leadercc_config.local.php on the server.
 * Never commit leadercc_config.local.php (signing key + test token).
 *
 * Independent of Fah Swe / WaveGames / HivePlay — same gold_coins wallet only.
 */
return [
    // App launch: false hides all LeaderCC titles in the client.
    'enabled' => false,

    // MD5 signing secret (never sent in request body).
    'key' => '<CHANGE_ME>',

    // Joint-test credentials shared with LeaderCC.
    'test_uid' => '<CHANGE_ME>',
    'test_token' => '<CHANGE_ME>',

    // Secret used to mint/verify session tokens for non-test users.
    'session_secret' => '',

    // Session token TTL (seconds).
    'session_ttl_seconds' => 86400,

    // Real-time coin mode: supply_order validates + logs only until reviewed.
    'supply_order_credit' => false,

    // Optional allowlist of gameIds (empty = allow all).
    'allowlist_game_ids' => [],

    // Official LeaderCC production game catalog.
    'game_list_url' => 'https://srx70ay.leadercc.com/games/prod_game_list.json',

    'icon_base_url' => 'https://swanstarvoice.online/assets/games/leadercc',
    'icon_urls' => [
        '101' => '101.png',
        '102' => '102.png',
        '103' => '103.png',
        '104' => '104.png',
        '105' => '105.png',
        '106' => '106.png',
        '107' => '107.png',
        '108' => '108.png',
        '109' => '109.png',
        '110' => '110.png',
        '111' => '111.png',
        '112' => '112.png',
        '113' => '113.png',
        '114' => '114.png',
        '115' => '115.png',
        '116' => '116.png',
        '117' => '117.png',
        '118' => '118.png',
        '119' => '119.png',
        '120' => '120.png',
        '121' => '121.png',
        '122' => '122.png',
        '123' => '123.png',
        '124' => '124.png',
        '125' => '125.png',
        '126' => '126.png',
        '127' => '127.png',
        '128' => '128.png',
        '129' => '129.png',
        '130' => '130.png',
    ],

    // Friendly display name overrides (optional)
    'game_names' => [
        '101' => 'Jewel Maze',
        '102' => 'Monkey Ferris Wheel',
        '103' => 'Pyramid Mystery',
        '104' => 'Wheel 2',
        '105' => 'Red Lucky Seven',
        '106' => 'Speed Racing',
        '107' => 'Racing',
        '108' => 'Red Lion',
        '109' => 'Monopoly',
        '110' => 'Fruit 77 Carnival',
        '111' => 'Ferris Wheel Space Edition',
        '112' => 'Gates of Olympus',
        '113' => 'Three Color Chair 2.0',
        '114' => 'Arabic Restaurant',
        '115' => 'Gold Rush Frenzy',
        '116' => 'Lion Ferris Wheel',
        '117' => 'Conquer All Stages',
        '118' => 'Food Frenzy',
        '119' => 'Fruit Frenzy',
        '120' => 'Lucky 77 2.0',
        '121' => 'Happy Ferris Wheel',
        '122' => 'Teen Patti',
        '123' => 'Grassland Ferris Wheel',
        '124' => 'White Cat Ferris Wheel',
        '125' => 'Fruit Machine 1',
        '126' => 'Pizza Ferris Wheel',
        '127' => 'World Cup',
        '128' => 'Wheel of the Gods 2.0',
        '129' => 'Horse Racing 2.0',
        '130' => 'Lucky 777',
    ],

    // Fallback only if remote list is unreachable.
    'games' => [],
];
