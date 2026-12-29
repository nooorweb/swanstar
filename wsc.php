<?php
$sock = stream_socket_client("ssl://swanstarvoice.online:443", $err, $errstr, 5);
if (!$sock) die("Failed");
$key = base64_encode(random_bytes(16));
$req = "GET /ws/game-win HTTP/1.1\r\nHost: swanstarvoice.online\r\nUpgrade: websocket\r\nConnection: Upgrade\r\nSec-WebSocket-Key: $key\r\nSec-WebSocket-Version: 13\r\n\r\n";
fwrite($sock, $req);
$headers = '';
while (!feof($sock)) {
    $line = fgets($sock);
    if ($line === "\r\n") break;
    $headers .= $line;
}
$frame = fread($sock, 2);
$len = ord($frame[1]) & 127;
if ($len === 126) $len = unpack('n', fread($sock, 2))[1];
elseif ($len === 127) $len = unpack('J', fread($sock, 8))[1];
echo fread($sock, $len) . "\n";
