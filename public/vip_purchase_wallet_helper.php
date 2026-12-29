<?php
/**
 * Charge App Coin wallet for VIP/SVIP purchase. No free grant on buy_* actions.
 */
declare(strict_types=1);

class VipWalletException extends RuntimeException
{
    /** @var array<string, mixed> */
    public array $payload;

    public function __construct(string $message, array $payload = [])
    {
        parent::__construct($message);
        $this->payload = $payload;
    }
}

function vip_purchase_bust_gold_cache(int $userId): void
{
    $helper = __DIR__ . '/api_cache_helper.php';
    if (!is_readable($helper)) {
        return;
    }
    require_once $helper;
    if (!function_exists('api_cache_delete') || !function_exists('api_cache_key')) {
        return;
    }
    $hosts = [
        'swanstarvoice.online',
        'swanstarvoice.online',
        'www.swanstarvoice.online',
        'www.swanstarvoice.online',
        strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')),
    ];
    $orig = $_SERVER['HTTP_HOST'] ?? null;
    foreach (array_unique(array_filter($hosts)) as $host) {
        $_SERVER['HTTP_HOST'] = $host;
        api_cache_delete(api_cache_key('user_coins', ['u' => $userId]));
        if (function_exists('api_cache_bust_prefix')) {
            api_cache_bust_prefix('user_info:' . $userId . ':');
        }
    }
    if ($orig !== null && $orig !== '') {
        $_SERVER['HTTP_HOST'] = $orig;
    } else {
        unset($_SERVER['HTTP_HOST']);
    }
}

function vip_purchase_gold_string(mysqli $conn, int $userId): string
{
    $stmt = $conn->prepare('SELECT gold_coins FROM user_coins WHERE user_id = ? LIMIT 1');
    if (!$stmt) {
        return '0.00';
    }
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return number_format((float) ($row['gold_coins'] ?? 0), 2, '.', '');
}

/**
 * Deduct gold_coins inside an open transaction.
 *
 * @throws VipWalletException
 */
function vip_purchase_debit_gold(mysqli $conn, int $userId, float $price, string $label = 'VIP'): void
{
    if (is_file(__DIR__ . '/user_exchange_helper.php')) {
        require_once __DIR__ . '/user_exchange_helper.php';
        $deny = user_feature_block_deny($conn, $userId, 'wallet');
        if ($deny !== null) {
            throw new VipWalletException($deny['message'], $deny);
        }
    }

    if ($price <= 0) {
        throw new VipWalletException($label . ' price is not set — cannot purchase for free');
    }

    $priceStr = number_format($price, 2, '.', '');

    $ensure = $conn->prepare(
        'INSERT INTO user_coins (user_id, gold_coins, diamond_coins, created_at, updated_at)
         SELECT id, COALESCE(gold_coins, 0), COALESCE(diamond_coins, 0), NOW(), NOW()
         FROM users WHERE id = ?
         ON DUPLICATE KEY UPDATE updated_at = VALUES(updated_at)'
    );
    if (!$ensure) {
        throw new VipWalletException('Wallet unavailable');
    }
    $ensure->bind_param('i', $userId);
    if (!$ensure->execute()) {
        $ensure->close();
        throw new VipWalletException('Wallet unavailable');
    }
    $ensure->close();

    $lock = $conn->prepare('SELECT gold_coins FROM user_coins WHERE user_id = ? LIMIT 1 FOR UPDATE');
    if (!$lock) {
        throw new VipWalletException('Wallet unavailable');
    }
    $lock->bind_param('i', $userId);
    $lock->execute();
    $coinRow = $lock->get_result()->fetch_assoc();
    $lock->close();
    if (!$coinRow) {
        throw new VipWalletException('Wallet not found');
    }

    $walletGold = (float) $coinRow['gold_coins'];
    $gold = $walletGold;
    $goldStr = number_format($gold, 2, '.', '');

    if ($gold + 0.00001 < $price) {
        throw new VipWalletException('Insufficient gold coins', [
            'gold_coins' => $gold,
            'price' => $price,
            'required' => $price,
            'available' => $gold,
        ]);
    }

    $newGold = function_exists('bcsub')
        ? bcsub($goldStr, $priceStr, 2)
        : number_format($gold - $price, 2, '.', '');
    if (!is_numeric($newGold) || (float) $newGold < -0.00001) {
        throw new VipWalletException('Insufficient gold coins', [
            'gold_coins' => $gold,
            'price' => $price,
            'available' => $gold,
        ]);
    }
    $newGold = number_format((float) $newGold, 2, '.', '');

    $upd = $conn->prepare('UPDATE user_coins SET gold_coins = ?, updated_at = NOW() WHERE user_id = ?');
    if (!$upd) {
        throw new VipWalletException('Failed to deduct gold');
    }
    $upd->bind_param('si', $newGold, $userId);
    if (!$upd->execute()) {
        $upd->close();
        throw new VipWalletException('Failed to deduct gold');
    }
    $upd->close();

    $u = $conn->prepare('UPDATE users SET gold_coins = ? WHERE id = ?');
    if ($u) {
        $u->bind_param('si', $newGold, $userId);
        $u->execute();
        $u->close();
    }
}
