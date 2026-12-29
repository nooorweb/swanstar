<?php
/**
 * Lucky Bag – room feature (used by SeatWebSocket)
 * Delegates to lucky_bag_helpers.php — same rules as HTTP API:
 *   20% company cut, 80% pool, descending pieces by claim order.
 */

use Ratchet\ConnectionInterface;

trait LuckyBagRoomTrait
{
    /** @var array<int, array<string, mixed>> legacy in-memory (unused when DB flow active) */
    protected $roomLuckyBags = [];

    protected $luckyBagSeq = 0;

    private function luckyBagFeatureEnabled(): bool
    {
        if (!function_exists('lucky_bag_is_sukoon')) {
            @require_once __DIR__ . '/lucky_bag_helpers.php';
        }
        return function_exists('lucky_bag_is_sukoon') && lucky_bag_is_sukoon();
    }

    public function tickLuckyBags(): void
    {
        $this->tickLuckyBagDbExpire();
    }

    /** Expire HTTP/API lucky bags stored in DB (every ~1s on Sukoon seat worker). */
    public function tickLuckyBagDbExpire(): void
    {
        static $lastRun = 0.0;
        $now = microtime(true);
        if ($now - $lastRun < 0.25) {
            return;
        }
        $lastRun = $now;
        if (!$this->luckyBagFeatureEnabled()) {
            return;
        }
        @require_once __DIR__ . '/lucky_bag_helpers.php';
        $this->checkDatabaseConnection();
        if (!$this->db) {
            return;
        }
        if (lucky_bag_should_run_global_expire(2)) {
            lucky_bag_expire_all_stale($this->db, 25);
        }
    }

    private function luckyBagConnectionContext(ConnectionInterface $conn): ?array
    {
        $connId = $this->getConnectionId($conn);
        if (empty($this->userConnections[$connId])) {
            return null;
        }
        $u = $this->userConnections[$connId];
        if (empty($u['room_id']) || !isset($u['user_id'])) {
            return null;
        }
        return $u;
    }

    private function userInRoomParticipantsForLuckyBag(int $roomId, int $userId): bool
    {
        if (!$this->db) {
            return false;
        }
        try {
            $stmt = $this->db->prepare(
                'SELECT 1 FROM room_participants WHERE room_id = ? AND user_id = ? LIMIT 1'
            );
            if (!$stmt) {
                return false;
            }
            $stmt->bind_param('ii', $roomId, $userId);
            $stmt->execute();
            $ok = $stmt->get_result()->num_rows > 0;
            $stmt->close();
            return $ok;
        } catch (Exception $e) {
            echo "⚠️ lucky_bag room_participants check: " . $e->getMessage() . "\n";
            return false;
        }
    }

    private function userMayUseLuckyBagInRoom(int $roomId, int $userId): bool
    {
        if ($this->userInRoomParticipantsForLuckyBag($roomId, $userId)) {
            return true;
        }
        foreach ($this->userConnections as $u) {
            if (!empty($u['room_id']) && (int) $u['room_id'] === $roomId
                && isset($u['user_id']) && (int) $u['user_id'] === $userId) {
                return true;
            }
        }
        return false;
    }

    private function handleLuckyBagSend(ConnectionInterface $conn, array $data): void
    {
        if (!$this->luckyBagFeatureEnabled()) {
            $this->sendError($conn, 'Lucky Bag is not available.');
            return;
        }
        $ctx = $this->luckyBagConnectionContext($conn);
        if (!$ctx) {
            $this->sendError($conn, 'Join a room first (room_id + user_id on connect or join_room).');
            return;
        }
        $roomId = isset($data['room_id']) ? (int) $data['room_id'] : 0;
        $senderId = (int) $ctx['user_id'];
        if ($roomId <= 0 || $roomId !== (int) $ctx['room_id']) {
            $this->sendError($conn, 'room_id must match your current room.');
            return;
        }
        if (!$this->userMayUseLuckyBagInRoom($roomId, $senderId)) {
            $this->sendError($conn, 'You must be a participant of this room to send a lucky bag.');
            return;
        }

        @require_once __DIR__ . '/lucky_bag_helpers.php';
        $this->checkDatabaseConnection();
        if (!$this->db) {
            $this->sendError($conn, 'Database unavailable.');
            return;
        }

        $totalCoins = (float) ($data['total_coins'] ?? $data['amount'] ?? 0);
        $totalPieces = (int) ($data['total_pieces'] ?? $data['max_participants'] ?? 0);
        $bagType = strtolower((string) ($data['bag_type'] ?? 'room'));

        $result = lucky_bag_send($this->db, $roomId, $senderId, $bagType, $totalCoins, $totalPieces);
        if (empty($result['ok'])) {
            $this->sendError($conn, $result['message'] ?? 'Send failed');
            return;
        }

        $payload = $result['data'] ?? [];
        $this->sendSuccess($conn, 'Lucky bag sent', $payload);
        echo "🎁 Lucky bag {$payload['lucky_bag_id']} sent in room {$roomId} by user {$senderId}\n";
    }

    /**
     * Open / claim — 1st clicker gets largest piece, then descending.
     * WS event: lucky_bag:click (legacy name) or lucky_bag:open
     */
    private function handleLuckyBagClick(ConnectionInterface $conn, array $data): void
    {
        if (!$this->luckyBagFeatureEnabled()) {
            $this->sendError($conn, 'Lucky Bag is not available.');
            return;
        }
        $ctx = $this->luckyBagConnectionContext($conn);
        if (!$ctx) {
            $this->sendError($conn, 'Join a room first.');
            return;
        }
        $roomId = isset($data['room_id']) ? (int) $data['room_id'] : 0;
        $userId = (int) $ctx['user_id'];
        $bagId = trim((string) ($data['lucky_bag_id'] ?? $data['bag_id'] ?? ''));
        if ($roomId <= 0 || $roomId !== (int) $ctx['room_id']) {
            $this->sendError($conn, 'room_id must match your current room.');
            return;
        }
        if ($bagId === '') {
            $this->sendError($conn, 'lucky_bag_id (bag_id) is required.');
            return;
        }
        if (!$this->userMayUseLuckyBagInRoom($roomId, $userId)) {
            $this->sendError($conn, 'You must be a room participant to open the lucky bag.');
            return;
        }

        @require_once __DIR__ . '/lucky_bag_helpers.php';
        $this->checkDatabaseConnection();
        if (!$this->db) {
            $this->sendError($conn, 'Database unavailable.');
            return;
        }

        $result = lucky_bag_claim($this->db, $bagId, $userId, $roomId);
        if (empty($result['ok'])) {
            $this->sendError($conn, $result['message'] ?? 'Claim failed');
            return;
        }

        $claimData = $result['data'] ?? [];
        $this->sendSuccess($conn, 'Coins received', $claimData);
        echo "🎁 Lucky bag {$bagId} claim by user {$userId}: {$claimData['coins_received']} coins (order {$claimData['claim_order']})\n";
    }
}
