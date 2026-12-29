<?php
$host = strtolower(preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')));

// api.*.online/#/privacy must serve the legal SPA, not the marketing dashboard.
if (
    $host === 'api.swanstarvoice.online'
) {
    $file = __DIR__ . '/api-h5/index.html';
    if (is_file($file)) {
        header('Content-Type: text/html; charset=UTF-8');
        $html = (string) file_get_contents($file);
        if ($html !== '' && stripos($html, '<base ') === false) {
            $html = preg_replace('/<head([^>]*)>/i', '<head$1><base href="/api-h5/">', $html, 1) ?? $html;
        }
        echo $html;
        exit;
    }
}

$uri = parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
if ($uri === '/room' || strpos($uri, '/room/') === 0 || $uri === '/room.php') {
    require __DIR__ . '/room.php';
    exit;
}
if ($uri === '/api/game-win/top-winners') {
    require __DIR__ . '/api/game-win/top-winners.php';
    exit;
}

header('Location: /dashboard/');
exit;
