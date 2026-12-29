<?php
declare(strict_types=1);

// Execute the real relay method without opening a room or starting the daemon.
$source = file_get_contents(__DIR__ . '/../public/seat_websocket.php');
$start = strpos($source, '    private function handleBackpackEquipped(');
$end = strpos($source, '    private function buildUserJoinedPayload(', $start);
$method = substr($source, $start, $end - $start);
$method = substr($method, 0, strrpos($method, '    /**'));
$method = str_replace('private function handleBackpackEquipped', 'public function handleBackpackEquipped', $method);
$method = str_replace('ConnectionInterface $conn', 'object $conn', $method);
eval('class CosmeticRelayHarness {
    private $db = null;
    private array $userConnections = [1 => ["user_id" => 42, "room_id" => 123]];
    public array $messages = [];
    private function getConnectionId($conn) { return 1; }
    private function broadcastToRoom($id, $data) { $this->messages[] = $data; }
    private function encodeSeatJson($data) { return json_encode($data); }
' . $method . '}');
$conn = new class {
    public array $messages = [];
    public function send($message): void { $this->messages[] = json_decode($message, true); }
};
$checks = 0;
foreach (['backpack:equipped', 'vip:equipped', 'svip:equipped'] as $event) {
    foreach ([false, true] as $nested) {
        $relay = new CosmeticRelayHarness();
        $look = ['has_frame' => false, 'frame' => null, 'has_entry' => true, 'entry_svga' => 'test/entry.svga'];
        $payload = ['user_id' => 42, 'room_id' => 123, 'equipped' => false, 'live_look' => $look];
        $input = $nested ? ['event' => $event, 'data' => $payload] : ['event' => $event] + $payload;
        ob_start();
        $relay->handleBackpackEquipped($conn, $input, $event);
        ob_end_clean();
        $message = $relay->messages[0] ?? [];
        if (($message['event'] ?? '') !== $event || ($message['data']['live_look'] ?? null) !== $look || ($message['data']['equipped'] ?? null) !== false) {
            throw new RuntimeException("Relay changed $event payload");
        }
        $checks++;
    }
}
echo "Cosmetic socket relays: $checks checks passed\n";
