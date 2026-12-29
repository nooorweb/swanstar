<?php
/**
 * World / Room Lucky Bag — Sukoon + Oniza (Drozly). Disabled on Foorparty.
 * Guide flow: send → global/room broadcast → open claim → one claim per user → 15s expire.
 *
 * Coin split (on send):
 *   - 20% company cut → platform_retained (not claimable, not refunded)
 *   - 80% user pool → remaining_coins, pre-split into descending pieces (1st clicker gets most)
 */

if (!function_exists('lucky_bag_is_sukoon')) {
    function lucky_bag_is_sukoon(): bool
    {
        if (strpos(__DIR__, 'foorparty-voice') !== false) {
            return false;
        }
        $appCode = strtolower((string) (getenv('APP_CODE') ?: ''));
        if ($appCode === 'foorparty') {
            return false;
        }
        $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
        if ($host !== '' && str_contains($host, 'foorparty')) {
            return false;
        }
        return true;
    }
}

if (!function_exists('lucky_bag_duration_seconds')) {
    function lucky_bag_duration_seconds(): int
    {
        return 15;
    }
}

if (!function_exists('lucky_bag_company_cut_ratio')) {
    /** Company / platform share of total bag coins (0.20 = 20%). */
    function lucky_bag_company_cut_ratio(): float
    {
        return 0.20;
    }
}

if (!function_exists('lucky_bag_min_piece_coins')) {
    function lucky_bag_min_piece_coins(): float
    {
        return 1.0;
    }
}

if (!function_exists('lucky_bag_allowed_room_amounts')) {
    /** @return int[] Room Lucky preset coin amounts */
    function lucky_bag_allowed_room_amounts(): array
    {
        return [2999, 16999, 89999, 99999];
    }
}

if (!function_exists('lucky_bag_allowed_world_amounts')) {
    /** @return int[] World Lucky preset coin amounts */
    function lucky_bag_allowed_world_amounts(): array
    {
        return [199999, 299999, 399999, 499999];
    }
}

if (!function_exists('lucky_bag_allowed_amounts')) {
    /**
     * Allowed coin amounts for bag type.
     *
     * @return int[]
     */
    function lucky_bag_allowed_amounts(?string $bagType = null): array
    {
        $bagType = strtolower(trim((string) ($bagType ?? '')));
        if ($bagType === 'world') {
            return lucky_bag_allowed_world_amounts();
        }
        if ($bagType === 'room') {
            return lucky_bag_allowed_room_amounts();
        }
        return array_values(array_unique(array_merge(
            lucky_bag_allowed_room_amounts(),
            lucky_bag_allowed_world_amounts()
        )));
    }
}

if (!function_exists('lucky_bag_allowed_pieces')) {
    /** @return int[] */
    function lucky_bag_allowed_pieces(): array
    {
        return [4, 5, 10, 20, 40, 60];
    }
}

if (!function_exists('lucky_bag_split_company_and_pool')) {
    /**
     * @return array{total:float,company:float,pool:float}
     */
    function lucky_bag_split_company_and_pool(float $totalCoins): array
    {
        $totalCents = (int) round($totalCoins * 100);
        $companyCents = (int) round($totalCents * lucky_bag_company_cut_ratio());
        // Keep remainder with users so total is exact
        if ($companyCents < 0) {
            $companyCents = 0;
        }
        if ($companyCents > $totalCents) {
            $companyCents = $totalCents;
        }
        $poolCents = $totalCents - $companyCents;
        return [
            'total' => round($totalCents / 100.0, 2),
            'company' => round($companyCents / 100.0, 2),
            'pool' => round($poolCents / 100.0, 2),
        ];
    }
}

if (!function_exists('lucky_bag_build_descending_pieces')) {
    /**
     * Build N descending piece amounts that sum exactly to $pool.
     * Index 0 = first clicker (largest), last = smallest.
     *
     * @return float[]
     */
    function lucky_bag_build_descending_pieces(float $pool, int $n): array
    {
        $n = (int) $n;
        $poolCents = (int) round($pool * 100);
        $minCents = (int) round(lucky_bag_min_piece_coins() * 100);
        if ($minCents < 1) {
            $minCents = 1;
        }

        if ($n <= 0 || $poolCents <= 0) {
            return [];
        }
        if ($poolCents < $n * $minCents) {
            throw new InvalidArgumentException('Pool too small for the number of pieces');
        }
        if ($n === 1) {
            return [round($poolCents / 100.0, 2)];
        }

        // Weights: earlier claim slots get higher weight (with light jitter for luck).
        $weights = [];
        for ($i = 0; $i < $n; $i++) {
            $base = ($n - $i) * ($n - $i); // n², (n-1)², ...
            $weights[] = $base * 1000 + random_int(0, 250);
        }
        // Guarantee strictly descending weight order → claim order
        for ($i = 0; $i < $n - 1; $i++) {
            if ($weights[$i] <= $weights[$i + 1]) {
                $weights[$i] = $weights[$i + 1] + random_int(50, 200);
            }
        }

        $sumW = array_sum($weights);
        $cents = array_fill(0, $n, $minCents);
        $left = $poolCents - ($n * $minCents);
        $assigned = 0;
        for ($i = 0; $i < $n - 1; $i++) {
            $share = (int) floor($left * ($weights[$i] / $sumW));
            $cents[$i] += $share;
            $assigned += $share;
        }
        $cents[$n - 1] += ($left - $assigned);

        // Enforce non-increasing: piece[i] >= piece[i+1]
        for ($pass = 0; $pass < $n; $pass++) {
            for ($i = 0; $i < $n - 1; $i++) {
                if ($cents[$i] < $cents[$i + 1]) {
                    $diff = $cents[$i + 1] - $cents[$i];
                    $move = intdiv($diff + 1, 2);
                    $cents[$i] += $move;
                    $cents[$i + 1] -= $move;
                }
            }
        }

        // Fix exact sum on first piece (largest)
        $diff = $poolCents - array_sum($cents);
        $cents[0] += $diff;
        if ($cents[0] < $minCents) {
            $cents[0] = $minCents;
        }

        // Re-enforce descending after sum fix
        for ($i = 0; $i < $n - 1; $i++) {
            if ($cents[$i] < $cents[$i + 1]) {
                $tmp = $cents[$i];
                $cents[$i] = $cents[$i + 1];
                $cents[$i + 1] = $tmp;
            }
        }
        $diff = $poolCents - array_sum($cents);
        if ($diff !== 0) {
            $cents[0] += $diff;
        }

        $out = [];
        foreach ($cents as $c) {
            $out[] = round(((int) $c) / 100.0, 2);
        }
        return $out;
    }
}

if (!function_exists('lucky_bag_validate_send_inputs')) {
    /**
     * @return array{ok:bool,message?:string,code?:string,split?:array,pieces?:float[],bag_type?:string}
     */
    function lucky_bag_validate_send_inputs(float $totalCoins, int $totalPieces, string $bagType = 'room'): array
    {
        $totalCoins = round($totalCoins, 2);
        $totalPieces = (int) $totalPieces;
        $bagType = strtolower($bagType) === 'world' ? 'world' : 'room';
        $allowedAmounts = lucky_bag_allowed_amounts($bagType);
        $allowedPieces = lucky_bag_allowed_pieces();

        if ($totalCoins < 100 || $totalPieces < 1) {
            return ['ok' => false, 'code' => 'invalid_amount_or_pieces', 'message' => 'Invalid coin amount or pieces'];
        }
        if ($totalPieces > 100) {
            return ['ok' => false, 'code' => 'pieces_too_many', 'message' => 'Maximum 100 pieces per bag'];
        }
        if (!in_array((int) $totalCoins, $allowedAmounts, true)) {
            $label = $bagType === 'world' ? 'World Lucky' : 'Room Lucky';
            return [
                'ok' => false,
                'code' => 'amount_not_allowed',
                'message' => "{$label} coin amount must be one of: " . implode(', ', $allowedAmounts),
                'bag_type' => $bagType,
                'allowed_amounts' => $allowedAmounts,
            ];
        }
        if (!in_array($totalPieces, $allowedPieces, true)) {
            return [
                'ok' => false,
                'code' => 'pieces_not_allowed',
                'message' => 'Pieces must be one of: ' . implode(', ', $allowedPieces),
                'allowed_pieces' => $allowedPieces,
            ];
        }

        $split = lucky_bag_split_company_and_pool($totalCoins);
        $minPiece = lucky_bag_min_piece_coins();
        if ($split['pool'] < $totalPieces * $minPiece) {
            return [
                'ok' => false,
                'code' => 'pool_too_small',
                'message' => 'After 20% company cut, not enough coins to split among pieces',
                'split' => $split,
            ];
        }

        try {
            $pieces = lucky_bag_build_descending_pieces($split['pool'], $totalPieces);
        } catch (Throwable $e) {
            return ['ok' => false, 'code' => 'piece_build_failed', 'message' => $e->getMessage()];
        }

        $sumPieces = round(array_sum($pieces), 2);
        if (abs($sumPieces - $split['pool']) > 0.01) {
            return ['ok' => false, 'code' => 'piece_sum_mismatch', 'message' => 'Internal piece split validation failed'];
        }
        for ($i = 0; $i < count($pieces) - 1; $i++) {
            if ($pieces[$i] + 0.0001 < $pieces[$i + 1]) {
                return ['ok' => false, 'code' => 'piece_order_invalid', 'message' => 'Internal descending order validation failed'];
            }
        }

        return ['ok' => true, 'split' => $split, 'pieces' => $pieces, 'bag_type' => $bagType];
    }
}

if (!function_exists('lucky_bag_ensure_schema')) {
    function lucky_bag_ensure_schema(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }

        $conn->query("
            CREATE TABLE IF NOT EXISTS `lucky_bags` (
              `id` int NOT NULL AUTO_INCREMENT,
              `public_bag_id` varchar(64) NOT NULL,
              `room_id` int NOT NULL,
              `owner_user_id` int NOT NULL,
              `bag_type` enum('room','world') NOT NULL DEFAULT 'room',
              `amount` decimal(20,2) NOT NULL,
              `max_participants` int NOT NULL,
              `remaining_coins` decimal(20,2) NOT NULL DEFAULT 0.00,
              `remaining_pieces` int NOT NULL DEFAULT 0,
              `status` enum('active','finished','expired','completed') NOT NULL DEFAULT 'active',
              `started_at` datetime NOT NULL,
              `expire_time` datetime NOT NULL,
              `ended_at` datetime DEFAULT NULL,
              `click_count` int NOT NULL DEFAULT 0,
              `distributed_gold` decimal(20,2) DEFAULT NULL,
              `platform_retained` decimal(20,2) DEFAULT NULL,
              `piece_plan` text DEFAULT NULL,
              `refund_amount` decimal(20,2) DEFAULT NULL,
              `winner_user_id` int DEFAULT NULL,
              `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              UNIQUE KEY `public_bag_id` (`public_bag_id`),
              KEY `room_id` (`room_id`),
              KEY `owner_user_id` (`owner_user_id`),
              KEY `status_expire` (`status`, `expire_time`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $conn->query("
            CREATE TABLE IF NOT EXISTS `lucky_bag_entries` (
              `id` int NOT NULL AUTO_INCREMENT,
              `lucky_bag_id` int NOT NULL,
              `user_id` int NOT NULL,
              `gold_awarded` decimal(20,2) NOT NULL DEFAULT 0.00,
              `is_announced_winner` tinyint(1) NOT NULL DEFAULT 0,
              `claimed_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
              `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              UNIQUE KEY `bag_user_unique` (`lucky_bag_id`, `user_id`),
              KEY `lucky_bag_id` (`lucky_bag_id`),
              KEY `user_id` (`user_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $alters = [
            'bag_type' => "ALTER TABLE lucky_bags ADD COLUMN bag_type enum('room','world') NOT NULL DEFAULT 'room' AFTER owner_user_id",
            'remaining_coins' => 'ALTER TABLE lucky_bags ADD COLUMN remaining_coins decimal(20,2) NOT NULL DEFAULT 0.00 AFTER max_participants',
            'remaining_pieces' => 'ALTER TABLE lucky_bags ADD COLUMN remaining_pieces int NOT NULL DEFAULT 0 AFTER remaining_coins',
            'expire_time' => 'ALTER TABLE lucky_bags ADD COLUMN expire_time datetime NULL AFTER started_at',
            'platform_retained' => 'ALTER TABLE lucky_bags ADD COLUMN platform_retained decimal(20,2) DEFAULT NULL AFTER distributed_gold',
            'piece_plan' => 'ALTER TABLE lucky_bags ADD COLUMN piece_plan text DEFAULT NULL AFTER platform_retained',
            'claimed_at' => 'ALTER TABLE lucky_bag_entries ADD COLUMN claimed_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER is_announced_winner',
        ];
        foreach ($alters as $col => $sql) {
            $chk = @$conn->query("SHOW COLUMNS FROM lucky_bags LIKE '{$col}'");
            if ($col === 'claimed_at') {
                $chk = @$conn->query("SHOW COLUMNS FROM lucky_bag_entries LIKE 'claimed_at'");
            }
            if (!$chk || $chk->num_rows === 0) {
                @$conn->query($sql);
            }
        }

        $statusCol = @$conn->query("SHOW COLUMNS FROM lucky_bags LIKE 'status'");
        if ($statusCol && ($statusRow = $statusCol->fetch_assoc())) {
            $statusType = strtolower((string) ($statusRow['Type'] ?? ''));
            if (!str_contains($statusType, 'expired') || !str_contains($statusType, 'finished')) {
                @$conn->query("ALTER TABLE lucky_bags MODIFY COLUMN status enum('active','finished','expired','completed') NOT NULL DEFAULT 'active'");
            }
        }

        $done = true;
    }
}

if (!function_exists('lucky_bag_json_response')) {
    function lucky_bag_json_response(string $status, string $message, $data = null, int $http = 200): void
    {
        http_response_code($http);
        $out = ['status' => $status, 'message' => $message];
        if ($data !== null) {
            $out['data'] = $data;
        }
        echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

if (!function_exists('lucky_bag_get_user_row')) {
    function lucky_bag_get_user_row(mysqli $conn, int $userId): ?array
    {
        $stmt = $conn->prepare('SELECT id, username, name, profile_url FROM users WHERE id = ? OR unique_user_id = ? LIMIT 1');
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('ii', $userId, $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }
}

if (!function_exists('lucky_bag_credit_gold')) {
    function lucky_bag_credit_gold(mysqli $conn, int $userId, float $amount): void
    {
        $stmt = $conn->prepare('SELECT user_id FROM user_coins WHERE user_id = ? FOR UPDATE');
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        if ($stmt->get_result()->num_rows === 0) {
            $stmt->close();
            $ins = $conn->prepare('INSERT INTO user_coins (user_id, gold_coins, diamond_coins) VALUES (?, ?, 0)');
            $ins->bind_param('id', $userId, $amount);
            $ins->execute();
            $ins->close();
            return;
        }
        $stmt->close();
        $up = $conn->prepare('UPDATE user_coins SET gold_coins = gold_coins + ?, updated_at = NOW() WHERE user_id = ?');
        $up->bind_param('di', $amount, $userId);
        $up->execute();
        $up->close();
    }
}

if (!function_exists('lucky_bag_deduct_gold')) {
    function lucky_bag_deduct_gold(mysqli $conn, int $userId, float $amount): bool
    {
        if (is_file(__DIR__ . '/user_exchange_helper.php')) {
            require_once __DIR__ . '/user_exchange_helper.php';
            if (user_feature_block_deny($conn, $userId, 'wallet') !== null) {
                return false;
            }
        }
        $sel = $conn->prepare('SELECT gold_coins FROM user_coins WHERE user_id = ? FOR UPDATE');
        $sel->bind_param('i', $userId);
        $sel->execute();
        $row = $sel->get_result()->fetch_assoc();
        $sel->close();
        $balance = $row ? (float) $row['gold_coins'] : 0.0;
        if ($balance < $amount) {
            return false;
        }
        if (!$row) {
            return false;
        }
        $ded = $conn->prepare('UPDATE user_coins SET gold_coins = gold_coins - ?, updated_at = NOW() WHERE user_id = ?');
        $ded->bind_param('di', $amount, $userId);
        $ded->execute();
        $ded->close();
        return true;
    }
}

if (!function_exists('lucky_bag_random_piece')) {
    function lucky_bag_random_piece(float $remainingCoins, int $remainingPieces): float
    {
        if ($remainingPieces <= 0 || $remainingCoins <= 0) {
            return 0.0;
        }
        if ($remainingPieces === 1) {
            return round($remainingCoins, 2);
        }
        $min = 1.0;
        $avg = $remainingCoins / $remainingPieces;
        $max = min($remainingCoins - ($remainingPieces - 1) * $min, $avg * 2);
        $max = max($min, $max);
        $centsMax = (int) round($max * 100);
        $centsMin = (int) round($min * 100);
        $pick = random_int($centsMin, max($centsMin, $centsMax));
        return round($pick / 100.0, 2);
    }
}

if (!function_exists('lucky_bag_absolutize_profile_url')) {
    function lucky_bag_absolutize_profile_url(?string $url): string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return '';
        }
        if (!preg_match('~^https?://~i', $url)) {
            if (function_exists('mobile_absolutize_url')) {
                @require_once __DIR__ . '/mobile_api_compat_helper.php';
                $abs = mobile_absolutize_url($url);
                if (is_string($abs) && $abs !== '') {
                    return $abs;
                }
            }
            $host = $_SERVER['HTTP_HOST'] ?? 'swanstarvoice.online';
            return 'https://' . $host . '/' . ltrim($url, '/');
        }
        return $url;
    }
}

if (!function_exists('lucky_bag_core_fields')) {
    /**
     * Required fields for every Lucky Bag API + WS payload (Flutter contract).
     *
     * @return array{
     *   lucky_bag_id:string,room_id:int,remaining_seconds:int,expire_time:?string,
     *   total_coins:float,total_pieces:int,sender_id:int,sender_name:string,
     *   sender_profile_url:string,bag_type:string
     * }
     */
    function lucky_bag_core_fields(array $payload): array
    {
        $senderName = trim((string) ($payload['sender_name'] ?? ''));
        if ($senderName === '') {
            $senderName = trim((string) ($payload['sender_username'] ?? ''));
        }
        if ($senderName === '') {
            $senderName = 'Someone';
        }
        $bagType = strtolower((string) ($payload['bag_type'] ?? 'room'));
        if ($bagType !== 'world') {
            $bagType = 'room';
        }
        $expireTime = $payload['expire_time'] ?? null;
        $remainingSeconds = (int) ($payload['remaining_seconds'] ?? 0);
        if ($expireTime && $remainingSeconds <= 0) {
            $expireUnix = strtotime((string) $expireTime);
            if ($expireUnix > 0) {
                $remainingSeconds = max(0, $expireUnix - time());
            }
        }

        return [
            'lucky_bag_id' => (string) ($payload['lucky_bag_id'] ?? $payload['public_bag_id'] ?? ''),
            'room_id' => (int) ($payload['room_id'] ?? 0),
            'remaining_seconds' => $remainingSeconds,
            'expire_time' => $expireTime,
            'total_coins' => (float) ($payload['total_coins'] ?? $payload['amount'] ?? 0),
            'total_pieces' => (int) ($payload['total_pieces'] ?? $payload['max_participants'] ?? 0),
            'sender_id' => (int) ($payload['sender_id'] ?? $payload['owner_user_id'] ?? 0),
            'sender_name' => $senderName,
            'sender_profile_url' => lucky_bag_absolutize_profile_url($payload['sender_profile_url'] ?? ''),
            'bag_type' => $bagType,
        ];
    }
}

if (!function_exists('lucky_bag_enrich_ws_payload')) {
    /** Merge core Lucky Bag fields onto WS/API event data (top-level, always present). */
    function lucky_bag_enrich_ws_payload(array $data, ?array $bagPayload = null): array
    {
        if ($bagPayload === null && isset($data['bag']) && is_array($data['bag'])) {
            $bagPayload = $data['bag'];
        }
        if ($bagPayload !== null) {
            $core = lucky_bag_core_fields($bagPayload);
            $bag = array_merge($bagPayload, $core);
            return array_merge($data, $core, ['bag' => $bag]);
        }
        return array_merge(lucky_bag_core_fields($data), $data);
    }
}

if (!function_exists('lucky_bag_row_to_payload')) {
    function lucky_bag_row_to_payload(array $row, ?array $sender = null): array
    {
        $now = time();
        $expireUnix = strtotime((string) ($row['expire_time'] ?? ''));
        $remaining = $expireUnix > 0 ? max(0, $expireUnix - $now) : 0;
        $status = (string) ($row['status'] ?? 'active');
        if ($status === 'active' && $remaining <= 0) {
            $status = 'expired';
        }
        if ($status === 'active' && (int) ($row['remaining_pieces'] ?? 0) <= 0) {
            $status = 'finished';
        }
        $totalCoins = (float) $row['amount'];
        $companyCut = isset($row['platform_retained']) && $row['platform_retained'] !== null
            ? (float) $row['platform_retained']
            : round($totalCoins * lucky_bag_company_cut_ratio(), 2);
        $distributePool = round($totalCoins - $companyCut, 2);
        $senderName = trim((string) ($sender['name'] ?? ''));
        if ($senderName === '') {
            $senderName = trim((string) ($sender['username'] ?? ''));
        }
        $expireTime = $row['expire_time'] ?? null;
        if (($expireTime === null || $expireTime === '') && !empty($row['started_at'])) {
            $expireTime = date('Y-m-d H:i:s', strtotime((string) $row['started_at']) + lucky_bag_duration_seconds());
            $expireUnix = strtotime($expireTime);
            $remaining = $expireUnix > 0 ? max(0, $expireUnix - $now) : 0;
        }
        $bagType = strtolower((string) ($row['bag_type'] ?? 'room'));
        if ($bagType !== 'world') {
            $bagType = 'room';
        }
        $out = [
            'lucky_bag_id' => (string) ($row['public_bag_id'] ?? ''),
            'id' => (int) $row['id'],
            'room_id' => (int) $row['room_id'],
            'sender_id' => (int) $row['owner_user_id'],
            'bag_type' => $bagType,
            'total_coins' => $totalCoins,
            'total_pieces' => (int) $row['max_participants'],
            'company_cut' => $companyCut,
            'company_cut_ratio' => lucky_bag_company_cut_ratio(),
            'distribute_pool' => $distributePool,
            'remaining_coins' => (float) ($row['remaining_coins'] ?? $distributePool),
            'remaining_pieces' => (int) ($row['remaining_pieces'] ?? $row['max_participants']),
            'claims_taken' => (int) ($row['click_count'] ?? 0),
            'status' => $status,
            'expire_time' => $expireTime,
            'remaining_seconds' => $remaining,
            'started_at' => $row['started_at'] ?? null,
            'sender_username' => $sender['username'] ?? '',
            'sender_name' => $senderName !== '' ? $senderName : 'Someone',
            'sender_profile_url' => lucky_bag_absolutize_profile_url($sender['profile_url'] ?? ''),
            'is_finished' => $status === 'finished' || (int) ($row['remaining_pieces'] ?? 0) <= 0,
            'split_rule' => 'company_20_pool_80_descending_by_claim_order',
        ];

        return array_merge($out, lucky_bag_core_fields($out));
    }
}

if (!function_exists('lucky_bag_fetch_by_public_id')) {
    function lucky_bag_fetch_by_public_id(mysqli $conn, string $publicId, bool $forUpdate = false): ?array
    {
        $sql = 'SELECT * FROM lucky_bags WHERE public_bag_id = ? LIMIT 1' . ($forUpdate ? ' FOR UPDATE' : '');
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('s', $publicId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }
}

if (!function_exists('lucky_bag_effective_expire_unix')) {
    function lucky_bag_effective_expire_unix(array $row): int
    {
        $expire = strtotime((string) ($row['expire_time'] ?? ''));
        if ($expire > 0) {
            return $expire;
        }
        $started = strtotime((string) ($row['started_at'] ?? ''));
        if ($started > 0) {
            return $started + lucky_bag_duration_seconds();
        }
        return 0;
    }
}

if (!function_exists('lucky_bag_finalize_row')) {
    /** Expire or finish a single bag row (refund + WS notify when needed). */
    function lucky_bag_finalize_row(mysqli $conn, array $row, bool $broadcast = true): string
    {
        $status = (string) ($row['status'] ?? '');
        if ($status !== 'active') {
            return $status;
        }

        $bagId = (int) ($row['id'] ?? 0);
        $roomId = (int) ($row['room_id'] ?? 0);
        $publicId = (string) ($row['public_bag_id'] ?? '');
        $remainingPieces = (int) ($row['remaining_pieces'] ?? 0);
        $remainingCoins = (float) ($row['remaining_coins'] ?? 0);

        if ($remainingPieces <= 0 || $remainingCoins <= 0) {
            $stmt = $conn->prepare("UPDATE lucky_bags SET status='finished', ended_at=NOW(), remaining_coins=0, remaining_pieces=0 WHERE id=? AND status='active'");
            $stmt->bind_param('i', $bagId);
            $stmt->execute();
            $stmt->close();
            if ($broadcast && $publicId !== '') {
                $fresh = lucky_bag_fetch_by_public_id($conn, $publicId) ?: $row;
                $sender = lucky_bag_get_user_row($conn, (int) ($fresh['owner_user_id'] ?? 0));
                $payload = lucky_bag_row_to_payload(array_merge($fresh, ['status' => 'finished']), $sender);
                lucky_bag_push_room_event('lucky_bag:finished', $payload, $roomId);
            }
            return 'finished';
        }

        $expireAt = lucky_bag_effective_expire_unix($row);
        if ($expireAt > 0 && time() >= $expireAt) {
            $refund = $remainingCoins;
            $ownerId = (int) ($row['owner_user_id'] ?? 0);
            if ($refund > 0 && $ownerId > 0) {
                lucky_bag_credit_gold($conn, $ownerId, $refund);
            }
            $stmt = $conn->prepare("UPDATE lucky_bags SET status='expired', ended_at=NOW(), refund_amount=?, remaining_coins=0, remaining_pieces=0 WHERE id=? AND status='active'");
            $stmt->bind_param('di', $refund, $bagId);
            $stmt->execute();
            $stmt->close();
            if ($broadcast && $publicId !== '') {
                $fresh = lucky_bag_fetch_by_public_id($conn, $publicId) ?: $row;
                $sender = lucky_bag_get_user_row($conn, (int) ($fresh['owner_user_id'] ?? 0));
                $payload = lucky_bag_row_to_payload(array_merge($fresh, ['status' => 'expired', 'remaining_coins' => 0, 'remaining_pieces' => 0]), $sender);
                lucky_bag_push_room_event('lucky_bag:finished', $payload, $roomId);
            }
            return 'expired';
        }

        return 'active';
    }
}

if (!function_exists('lucky_bag_should_run_global_expire')) {
    /** Throttle full-table expire sweeps (HTTP API + WS tick). */
    function lucky_bag_should_run_global_expire(int $minIntervalSecs = 3): bool
    {
        static $lastRun = 0;
        $now = time();
        if ($now - $lastRun < max(1, $minIntervalSecs)) {
            return false;
        }
        $lastRun = $now;
        return true;
    }
}

if (!function_exists('lucky_bag_due_active_sql')) {
    /** Active bags that may need finalize (expired timer or empty pool). */
    function lucky_bag_due_active_sql(): string
    {
        return "status = 'active' AND (expire_time <= NOW() OR remaining_pieces <= 0 OR remaining_coins <= 0)";
    }
}

if (!function_exists('lucky_bag_expire_stale_for_room')) {
    /** Expire/finish overdue active bags in one room. Returns count changed. */
    function lucky_bag_expire_stale_for_room(mysqli $conn, int $roomId): int
    {
        if ($roomId <= 0) {
            return 0;
        }
        lucky_bag_ensure_schema($conn);
        $due = lucky_bag_due_active_sql();
        $stmt = $conn->prepare("SELECT * FROM lucky_bags WHERE room_id = ? AND {$due} ORDER BY id ASC LIMIT 20");
        if (!$stmt) {
            return 0;
        }
        $stmt->bind_param('i', $roomId);
        $stmt->execute();
        $res = $stmt->get_result();
        $changed = 0;
        while ($row = $res->fetch_assoc()) {
            $before = (string) ($row['status'] ?? 'active');
            $after = lucky_bag_finalize_row($conn, $row, true);
            if ($after !== $before) {
                $changed++;
            }
        }
        $stmt->close();
        return $changed;
    }
}

if (!function_exists('lucky_bag_expire_all_stale')) {
    /** Background sweep — expire/finish overdue active bags only (indexed on status+expire_time). */
    function lucky_bag_expire_all_stale(mysqli $conn, int $limit = 100): int
    {
        lucky_bag_ensure_schema($conn);
        $limit = max(1, min(500, $limit));
        $due = lucky_bag_due_active_sql();
        $res = $conn->query("SELECT * FROM lucky_bags WHERE {$due} ORDER BY id ASC LIMIT {$limit}");
        if (!$res) {
            return 0;
        }
        $changed = 0;
        while ($row = $res->fetch_assoc()) {
            $before = 'active';
            $after = lucky_bag_finalize_row($conn, $row, true);
            if ($after !== $before) {
                $changed++;
            }
        }
        return $changed;
    }
}

if (!function_exists('lucky_bag_room_has_active')) {
    function lucky_bag_room_has_active(mysqli $conn, int $roomId, bool $runExpire = true): bool
    {
        if ($runExpire) {
            lucky_bag_expire_stale_for_room($conn, $roomId);
        }
        $stmt = $conn->prepare("SELECT id FROM lucky_bags WHERE room_id = ? AND status = 'active' LIMIT 1");
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('i', $roomId);
        $stmt->execute();
        $has = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return $has;
    }
}

if (!function_exists('lucky_bag_expire_if_needed')) {
    function lucky_bag_expire_if_needed(mysqli $conn, array &$row): void
    {
        $final = lucky_bag_finalize_row($conn, $row, true);
        $row['status'] = $final;
        if ($final !== 'active') {
            $row['remaining_coins'] = 0;
            $row['remaining_pieces'] = 0;
        }
    }
}

if (!function_exists('lucky_bag_broadcast')) {
    function lucky_bag_broadcast(array $payload, string $bagType): void
    {
        if (!function_exists('ws_push_seats_batch') || !function_exists('ws_push_rooms_batch')) {
            @require_once __DIR__ . '/websocket_push_helper.php';
        }
        $bagType = strtolower($bagType) === 'world' ? 'world' : 'room';
        $payload['bag_type'] = $bagType;
        $payload = lucky_bag_enrich_ws_payload($payload);
        $roomId = (int) ($payload['room_id'] ?? 0);
        $core = lucky_bag_core_fields($payload);

        $roomEvents = [];
        $appeared = ['event' => 'lucky_bag:appeared', 'data' => $payload];
        $sent = ['event' => 'lucky_bag:sent', 'data' => $payload];
        if ($bagType === 'world') {
            $roomEvents[] = ['event' => 'lucky_bag:global', 'data' => $payload];
            $roomEvents[] = [
                'event' => 'global_message',
                'data' => array_merge($core, [
                    'type' => 'lucky_bag',
                    'bag_type' => 'world',
                    'event' => 'global_message',
                    'sender_username' => $payload['sender_username'] ?? '',
                    'message' => ($core['sender_name'] ?? 'Someone') . ' sent a World Lucky Bag!',
                    'payload' => $payload,
                ]),
            ];
        }
        $roomEvents[] = $appeared;
        $roomEvents[] = $sent;

        if ($roomEvents !== [] && function_exists('ws_push_rooms_batch')) {
            ws_push_rooms_batch($roomEvents);
        }
        $localEvents = [$appeared, $sent];
        if ($roomId > 0 && function_exists('ws_push_seats_batch')) {
            ws_push_seats_batch($localEvents, $roomId);
        }
        if (function_exists('ws_push_gifts_batch')) {
            ws_push_gifts_batch($localEvents, $roomId > 0 ? $roomId : null);
        } elseif ($roomId > 0 && function_exists('ws_push_gifts')) {
            ws_push_gifts('lucky_bag:appeared', $payload, $roomId);
            ws_push_gifts('lucky_bag:sent', $payload, $roomId);
        }
    }
}

if (!function_exists('lucky_bag_push_room_event')) {
    function lucky_bag_push_room_event(string $event, array $data, int $roomId): void
    {
        lucky_bag_push_room_events([['event' => $event, 'data' => $data]], $roomId);
    }
}

if (!function_exists('lucky_bag_push_room_events')) {
    /** @param array<int, array{event:string,data:array}> $events */
    function lucky_bag_push_room_events(array $events, int $roomId): void
    {
        if ($events === []) {
            return;
        }
        if (!function_exists('ws_push_seats_batch')) {
            @require_once __DIR__ . '/websocket_push_helper.php';
        }
        $seatEvents = [];
        $roomEvents = [];
        foreach ($events as $ev) {
            if (!is_array($ev) || empty($ev['event'])) {
                continue;
            }
            $out = lucky_bag_enrich_ws_payload($ev['data'] ?? []);
            $packed = ['event' => (string) $ev['event'], 'data' => $out];
            $seatEvents[] = $packed;
            $roomEvents[] = $packed;
        }
        if ($seatEvents !== [] && function_exists('ws_push_seats_batch')) {
            ws_push_seats_batch($seatEvents, $roomId);
        }
        if ($roomEvents !== [] && function_exists('ws_push_rooms_batch')) {
            ws_push_rooms_batch($roomEvents);
        }
        if ($roomEvents !== [] && function_exists('ws_push_gifts_batch')) {
            ws_push_gifts_batch($roomEvents, $roomId > 0 ? $roomId : null);
        }
    }
}

if (!function_exists('lucky_bag_send')) {
    /**
     * @return array{ok:bool,message?:string,data?:array,code?:string}
     */
    function lucky_bag_send(mysqli $conn, int $roomId, int $senderId, string $bagType, float $totalCoins, int $totalPieces): array
    {
        if (!lucky_bag_is_sukoon()) {
            return ['ok' => false, 'message' => 'Lucky Bag is not available on this app'];
        }
        lucky_bag_ensure_schema($conn);

        $bagType = strtolower($bagType) === 'world' ? 'world' : 'room';
        $totalCoins = round($totalCoins, 2);
        $totalPieces = (int) $totalPieces;

        if ($roomId <= 0 || $senderId <= 0) {
            return ['ok' => false, 'message' => 'Valid room_id and sender_id are required'];
        }

        $validated = lucky_bag_validate_send_inputs($totalCoins, $totalPieces, $bagType);
        if (empty($validated['ok'])) {
            $out = [
                'ok' => false,
                'message' => $validated['message'] ?? 'Invalid coin amount or pieces',
                'code' => $validated['code'] ?? 'invalid_input',
            ];
            if (!empty($validated['bag_type'])) {
                $out['bag_type'] = $validated['bag_type'];
            }
            if (!empty($validated['allowed_amounts'])) {
                $out['allowed_amounts'] = $validated['allowed_amounts'];
            }
            if (!empty($validated['allowed_pieces'])) {
                $out['allowed_pieces'] = $validated['allowed_pieces'];
            }
            return $out;
        }

        $split = $validated['split'];
        $piecePlan = $validated['pieces'];
        $companyCut = (float) $split['company'];
        $pool = (float) $split['pool'];
        $piecePlanJson = json_encode($piecePlan, JSON_UNESCAPED_UNICODE);

        $roomChk = $conn->prepare("SELECT id FROM rooms WHERE id = ? AND status = 'open' LIMIT 1");
        if (!$roomChk) {
            return ['ok' => false, 'message' => 'Room lookup failed'];
        }
        $roomChk->bind_param('i', $roomId);
        $roomChk->execute();
        if ($roomChk->get_result()->num_rows === 0) {
            $roomChk->close();
            return ['ok' => false, 'message' => 'Room not found or closed'];
        }
        $roomChk->close();

        lucky_bag_expire_stale_for_room($conn, $roomId);
        if (lucky_bag_room_has_active($conn, $roomId, false)) {
            return ['ok' => false, 'message' => 'A lucky bag is already active in this room'];
        }

        $sender = lucky_bag_get_user_row($conn, $senderId);
        if (!$sender) {
            return ['ok' => false, 'message' => 'Sender not found'];
        }
        $storeSenderId = (int) $sender['id'];

        $publicId = 'wlb_' . time() . '_' . bin2hex(random_bytes(4));
        $startedAt = date('Y-m-d H:i:s');
        $expireTime = date('Y-m-d H:i:s', time() + lucky_bag_duration_seconds());

        $conn->begin_transaction();
        try {
            // Sender pays full amount from gold_coins wallet; 20% stays with company, 80% enters claim pool.
            if (!lucky_bag_deduct_gold($conn, $storeSenderId, $totalCoins)) {
                $conn->rollback();
                return ['ok' => false, 'message' => 'Insufficient gold coins', 'code' => 'insufficient_gold_coins'];
            }

            $ins = $conn->prepare("
                INSERT INTO lucky_bags (
                    public_bag_id, room_id, owner_user_id, bag_type, amount, max_participants,
                    remaining_coins, remaining_pieces, status, started_at, expire_time,
                    platform_retained, piece_plan, distributed_gold, click_count
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active', ?, ?, ?, ?, 0, 0)
            ");
            $remainingPieces = $totalPieces;
            $ins->bind_param(
                'siisdidissds',
                $publicId,
                $roomId,
                $storeSenderId,
                $bagType,
                $totalCoins,
                $totalPieces,
                $pool,
                $remainingPieces,
                $startedAt,
                $expireTime,
                $companyCut,
                $piecePlanJson
            );
            $ins->execute();
            $dbId = (int) $conn->insert_id;
            $ins->close();

            $desc = "Lucky bag {$publicId}: company cut {$companyCut} from total {$totalCoins}";
            $tt = 'lucky_bag_company_cut';
            $zero = 0.0;
            $log = $conn->prepare('INSERT INTO coin_transactions (sender_id, receiver_id, gold_coins_sent, diamond_coins_received, transaction_type, description, room_id) VALUES (?, ?, ?, ?, ?, ?, ?)');
            if ($log) {
                $receiverPlatform = 0;
                $log->bind_param('iiddssi', $storeSenderId, $receiverPlatform, $companyCut, $zero, $tt, $desc, $roomId);
                @$log->execute();
                $log->close();
            }

            $conn->commit();
        } catch (Throwable $e) {
            $conn->rollback();
            return ['ok' => false, 'message' => 'Could not create lucky bag: ' . $e->getMessage()];
        }

        $row = lucky_bag_fetch_by_public_id($conn, $publicId);
        $payload = lucky_bag_row_to_payload($row ?: [], $sender);
        $payload['duration_seconds'] = lucky_bag_duration_seconds();
        // Do NOT expose piece_plan to clients (anti-cheat).
        try {
            lucky_bag_broadcast($payload, $bagType);
        } catch (Throwable $e) {
            error_log('lucky_bag broadcast: ' . $e->getMessage());
        }

        return [
            'ok' => true,
            'data' => array_merge($payload, [
                'db_id' => $dbId ?? (int) ($row['id'] ?? 0),
                'company_cut' => $companyCut,
                'distribute_pool' => $pool,
            ]),
        ];
    }
}

if (!function_exists('lucky_bag_claim')) {
    /**
     * @return array{ok:bool,message?:string,data?:array}
     */
    function lucky_bag_claim(mysqli $conn, string $publicBagId, int $userId, int $roomId = 0): array
    {
        if (!lucky_bag_is_sukoon()) {
            return ['ok' => false, 'message' => 'Lucky Bag is not available on this app'];
        }
        lucky_bag_ensure_schema($conn);

        $user = lucky_bag_get_user_row($conn, $userId);
        if (!$user) {
            return ['ok' => false, 'message' => 'User not found'];
        }
        $storeUserId = (int) $user['id'];
        $award = 0.0;
        $claimOrder = 0;
        $newStatus = 'active';
        $bagRoomId = 0;

        $conn->begin_transaction();
        try {
            $row = lucky_bag_fetch_by_public_id($conn, $publicBagId, true);
            if (!$row) {
                $conn->rollback();
                return ['ok' => false, 'message' => 'Lucky bag not found'];
            }
            $bagRoomId = (int) $row['room_id'];
            if ($roomId > 0 && $bagRoomId !== $roomId) {
                $conn->rollback();
                return ['ok' => false, 'message' => 'room_id does not match this lucky bag'];
            }

            lucky_bag_expire_if_needed($conn, $row);
            $status = (string) $row['status'];
            if ($status !== 'active') {
                $conn->rollback();
                $msg = $status === 'finished' ? 'Finished' : ($status === 'expired' ? 'Lucky bag expired' : 'Lucky bag is not active');
                return ['ok' => false, 'message' => $msg, 'data' => lucky_bag_row_to_payload($row)];
            }

            if ((int) $row['owner_user_id'] === $storeUserId) {
                $conn->rollback();
                return ['ok' => false, 'message' => 'Sender cannot open their own lucky bag'];
            }

            $bagDbId = (int) $row['id'];
            $dup = $conn->prepare('SELECT id FROM lucky_bag_entries WHERE lucky_bag_id = ? AND user_id = ? LIMIT 1');
            $dup->bind_param('ii', $bagDbId, $storeUserId);
            $dup->execute();
            if ($dup->get_result()->num_rows > 0) {
                $dup->close();
                $conn->rollback();
                return ['ok' => false, 'message' => 'You already claimed this lucky bag'];
            }
            $dup->close();

            $remainingCoins = (float) $row['remaining_coins'];
            $remainingPieces = (int) $row['remaining_pieces'];
            if ($remainingPieces <= 0 || $remainingCoins <= 0) {
                $fin = $conn->prepare("UPDATE lucky_bags SET status='finished', ended_at=NOW() WHERE id=?");
                $fin->bind_param('i', $bagDbId);
                $fin->execute();
                $fin->close();
                $conn->rollback();
                return ['ok' => false, 'message' => 'Finished', 'data' => ['status' => 'finished']];
            }

            // Claim order: 1st clicker = largest piece, then descending.
            $claimIndex = (int) ($row['click_count'] ?? 0); // 0-based
            $claimOrder = $claimIndex + 1;
            $plan = [];
            if (!empty($row['piece_plan'])) {
                $decoded = json_decode((string) $row['piece_plan'], true);
                if (is_array($decoded)) {
                    $plan = $decoded;
                }
            }

            if (isset($plan[$claimIndex])) {
                $award = round((float) $plan[$claimIndex], 2);
            } else {
                // Legacy bags without piece_plan: fall back to random split of remaining pool.
                $award = lucky_bag_random_piece($remainingCoins, $remainingPieces);
            }

            if ($award <= 0) {
                $conn->rollback();
                return ['ok' => false, 'message' => 'No coins left in this lucky bag'];
            }
            if ($award > $remainingCoins + 0.001) {
                $award = round($remainingCoins, 2);
            }

            $newRemainingCoins = round($remainingCoins - $award, 2);
            if ($newRemainingCoins < 0) {
                $newRemainingCoins = 0.0;
            }
            $newRemainingPieces = $remainingPieces - 1;
            $newStatus = $newRemainingPieces <= 0 ? 'finished' : 'active';
            $endedAt = $newStatus === 'finished' ? date('Y-m-d H:i:s') : null;

            lucky_bag_credit_gold($conn, $storeUserId, $award);

            $eIns = $conn->prepare('INSERT INTO lucky_bag_entries (lucky_bag_id, user_id, gold_awarded, claimed_at) VALUES (?, ?, ?, NOW())');
            $eIns->bind_param('iid', $bagDbId, $storeUserId, $award);
            $eIns->execute();
            $eIns->close();

            $clickCount = $claimIndex + 1;
            $upd = $conn->prepare("
                UPDATE lucky_bags
                SET remaining_coins = ?, remaining_pieces = ?, status = ?, click_count = ?,
                    ended_at = COALESCE(?, ended_at), distributed_gold = COALESCE(distributed_gold, 0) + ?
                WHERE id = ?
            ");
            $upd->bind_param('disisdi', $newRemainingCoins, $newRemainingPieces, $newStatus, $clickCount, $endedAt, $award, $bagDbId);
            $upd->execute();
            $upd->close();

            $desc = "Lucky bag {$publicBagId}: claim #{$claimOrder} by user {$storeUserId}";
            $tt = 'lucky_bag_claim';
            $zero = 0.0;
            $ownerId = (int) $row['owner_user_id'];
            $log = $conn->prepare('INSERT INTO coin_transactions (sender_id, receiver_id, gold_coins_sent, diamond_coins_received, transaction_type, description, room_id) VALUES (?, ?, ?, ?, ?, ?, ?)');
            if ($log) {
                $log->bind_param('iiddssi', $ownerId, $storeUserId, $award, $zero, $tt, $desc, $bagRoomId);
                @$log->execute();
                $log->close();
            }

            $conn->commit();
        } catch (Throwable $e) {
            $conn->rollback();
            return ['ok' => false, 'message' => 'Claim failed: ' . $e->getMessage()];
        }

        $fresh = lucky_bag_fetch_by_public_id($conn, $publicBagId);
        $sender = $fresh ? lucky_bag_get_user_row($conn, (int) ($fresh['owner_user_id'] ?? 0)) : null;
        $payload = lucky_bag_row_to_payload($fresh ?: [], $sender);
        $claimData = lucky_bag_enrich_ws_payload([
            'lucky_bag_id' => $publicBagId,
            'user_id' => $storeUserId,
            'coins_received' => $award,
            'claim_order' => $claimOrder,
            'bag' => $payload,
        ], $payload);

        @require_once __DIR__ . '/websocket_push_helper.php';
        $wsEvents = [
            ['event' => 'lucky_bag:claimed', 'data' => $claimData],
        ];
        if ($newStatus === 'finished') {
            $wsEvents[] = ['event' => 'lucky_bag:finished', 'data' => $payload];
        }
        lucky_bag_push_room_events($wsEvents, $bagRoomId);

        return ['ok' => true, 'data' => $claimData];
    }
}

if (!function_exists('lucky_bag_get_status')) {
    function lucky_bag_get_status(mysqli $conn, string $publicBagId, int $userId = 0): array
    {
        lucky_bag_ensure_schema($conn);
        $row = lucky_bag_fetch_by_public_id($conn, $publicBagId);
        if (!$row) {
            return ['ok' => false, 'message' => 'Lucky bag not found'];
        }
        lucky_bag_expire_if_needed($conn, $row);
        $row = lucky_bag_fetch_by_public_id($conn, $publicBagId) ?: $row;
        $sender = lucky_bag_get_user_row($conn, (int) $row['owner_user_id']);
        $payload = lucky_bag_row_to_payload($row, $sender);
        $payload['user_claimed'] = false;
        $payload['user_coins_received'] = 0.0;
        if ($userId > 0) {
            $user = lucky_bag_get_user_row($conn, $userId);
            if ($user) {
                $stmt = $conn->prepare('SELECT gold_awarded FROM lucky_bag_entries WHERE lucky_bag_id = ? AND user_id = ? LIMIT 1');
                $bagId = (int) $row['id'];
                $uid = (int) $user['id'];
                $stmt->bind_param('ii', $bagId, $uid);
                $stmt->execute();
                $claim = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($claim) {
                    $payload['user_claimed'] = true;
                    $payload['user_coins_received'] = (float) $claim['gold_awarded'];
                }
            }
        }
        return ['ok' => true, 'data' => $payload];
    }
}

if (!function_exists('lucky_bag_admin_list')) {
    function lucky_bag_admin_list(mysqli $conn, int $limit = 50, int $offset = 0): array
    {
        lucky_bag_ensure_schema($conn);
        $limit = max(1, min(200, $limit));
        $offset = max(0, $offset);
        $sql = "
            SELECT lb.*, u.username AS sender_username, u.name AS sender_name,
                   (SELECT COUNT(*) FROM lucky_bag_entries e WHERE e.lucky_bag_id = lb.id) AS claims_count
            FROM lucky_bags lb
            LEFT JOIN users u ON u.id = lb.owner_user_id
            ORDER BY lb.id DESC
            LIMIT {$limit} OFFSET {$offset}
        ";
        $res = $conn->query($sql);
        $bags = [];
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                $bags[] = $r;
            }
        }
        return $bags;
    }
}

if (!function_exists('lucky_bag_fetch_claim_rows')) {
    function lucky_bag_fetch_claim_rows(mysqli $conn, int $bagDbId): array
    {
        $stmt = $conn->prepare("
            SELECT e.id, e.user_id, e.gold_awarded, e.claimed_at, e.created_at,
                   u.username, u.name, u.unique_user_id, u.profile_url
            FROM lucky_bag_entries e
            LEFT JOIN users u ON u.id = e.user_id
            WHERE e.lucky_bag_id = ?
            ORDER BY e.claimed_at ASC, e.id ASC
        ");
        if (!$stmt) {
            return [];
        }
        $stmt->bind_param('i', $bagDbId);
        $stmt->execute();
        $claims = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $claims;
    }
}

if (!function_exists('lucky_bag_format_claim_row')) {
    function lucky_bag_format_claim_row(array $row): array
    {
        $profile = $row['profile_url'] ?? null;
        if ($profile && function_exists('mobile_absolutize_url')) {
            @require_once __DIR__ . '/mobile_api_compat_helper.php';
            $profile = mobile_absolutize_url($profile);
        } elseif ($profile && strpos($profile, 'http') !== 0) {
            $host = $_SERVER['HTTP_HOST'] ?? 'swanstarvoice.online';
            $profile = 'https://' . $host . '/' . ltrim($profile, '/');
        }
        return [
            'user_id' => (int) ($row['unique_user_id'] ?? $row['user_id'] ?? 0),
            'internal_user_id' => (int) ($row['user_id'] ?? 0),
            'username' => $row['username'] ?? '',
            'name' => $row['name'] ?? ($row['username'] ?? ''),
            'profile_url' => $profile,
            'coins_received' => (float) ($row['gold_awarded'] ?? 0),
            'claimed_at' => $row['claimed_at'] ?? $row['created_at'] ?? null,
        ];
    }
}

if (!function_exists('lucky_bag_get_claims')) {
    /**
     * Public claim list for "View receive details" in the app.
     *
     * @return array{ok:bool,message?:string,data?:array}
     */
    function lucky_bag_get_claims(mysqli $conn, string $publicBagId): array
    {
        lucky_bag_ensure_schema($conn);
        $row = lucky_bag_fetch_by_public_id($conn, $publicBagId);
        if (!$row) {
            return ['ok' => false, 'message' => 'Lucky bag not found'];
        }
        lucky_bag_expire_if_needed($conn, $row);
        $row = lucky_bag_fetch_by_public_id($conn, $publicBagId) ?: $row;
        $sender = lucky_bag_get_user_row($conn, (int) $row['owner_user_id']);
        $bag = lucky_bag_row_to_payload($row, $sender);

        $rawClaims = lucky_bag_fetch_claim_rows($conn, (int) $row['id']);
        $claims = [];
        foreach ($rawClaims as $idx => $raw) {
            $formatted = lucky_bag_format_claim_row($raw);
            $formatted['claim_order'] = $idx + 1;
            $claims[] = $formatted;
        }

        $companyCut = isset($row['platform_retained']) && $row['platform_retained'] !== null
            ? (float) $row['platform_retained']
            : round(((float) $row['amount']) * lucky_bag_company_cut_ratio(), 2);

        return [
            'ok' => true,
            'data' => [
                'lucky_bag_id' => $publicBagId,
                'room_id' => (int) $row['room_id'],
                'bag_type' => $row['bag_type'] ?? 'room',
                'status' => $bag['status'],
                'total_coins' => (float) $row['amount'],
                'company_cut' => $companyCut,
                'distribute_pool' => round(((float) $row['amount']) - $companyCut, 2),
                'total_pieces' => (int) $row['max_participants'],
                'remaining_coins' => (float) ($row['remaining_coins'] ?? 0),
                'remaining_pieces' => (int) ($row['remaining_pieces'] ?? 0),
                'remaining_seconds' => (int) ($bag['remaining_seconds'] ?? 0),
                'expire_time' => $row['expire_time'] ?? null,
                'sender_id' => (int) $row['owner_user_id'],
                'sender_name' => $sender['name'] ?? ($sender['username'] ?? null),
                'sender_username' => $sender['username'] ?? null,
                'is_finished' => !empty($bag['is_finished']) || ($bag['status'] ?? '') === 'finished',
                'claims_count' => count($claims),
                'claims' => $claims,
            ],
        ];
    }
}

if (!function_exists('lucky_bag_admin_claims')) {
    function lucky_bag_admin_claims(mysqli $conn, string $publicBagId): array
    {
        lucky_bag_ensure_schema($conn);
        $row = lucky_bag_fetch_by_public_id($conn, $publicBagId);
        if (!$row) {
            return [];
        }
        return lucky_bag_fetch_claim_rows($conn, (int) $row['id']);
    }
}
