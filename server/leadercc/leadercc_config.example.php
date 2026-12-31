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
    'game_list_url' => 'https://xd00x1xya.leadercc.com/games/prod_game_list.json',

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
    ],

    // Friendly display name overrides (optional)
    'game_names' => [
        '101' => 'Teen Patti',
        '102' => 'Happy Ferris Wheel',
        '103' => 'Lucky 77 2.0',
        '104' => 'Fruit Frenzy',
        '105' => 'Food Frenzy',
        '106' => 'Conquer All Stages',
        '107' => 'Lion Ferris Wheel',
        '108' => 'Gold Rush Frenzy',
        '109' => 'Arabic Restaurant',
        '110' => 'Three Color Chair 2.0',
        '111' => 'Gates of Olympus',
        '112' => 'Ferris Wheel Space Edition',
        '113' => 'Fruit 77 Carnival',
        '114' => 'Monopoly',
        '115' => 'Red Lion',
    ],

    // Fallback only if remote list is unreachable.
    'games' => [],
];
