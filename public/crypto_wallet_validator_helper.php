<?php
/**
 * Cryptographic Wallet Validator & USD/Diamond Financial Helper
 * Supports TRC20 (Tron), BEP20 (BSC), ERC20 (Ethereum), Polygon, and Solana.
 * Handles host salary rate conversion: 1,000,000 diamonds = $0.60 USD ($1 = 1,666,666.67 diamonds).
 *
 * @author Antigravity
 */

if (!function_exists('crypto_diamonds_per_usd')) {
    /**
     * Rate: 1,000,000 diamonds = $0.60 USD
     * 1 USD = 1,000,000 / 0.60 = 1,666,666.6666666667 diamonds
     */
    function crypto_diamonds_per_usd(): float
    {
        return 1000000.0 / 0.60;
    }
}

if (!function_exists('crypto_diamonds_to_usd')) {
    function crypto_diamonds_to_usd(float $diamonds): float
    {
        if ($diamonds <= 0) {
            return 0.0;
        }
        return round(($diamonds * 0.60) / 1000000.0, 2);
    }
}

if (!function_exists('crypto_usd_to_diamonds')) {
    function crypto_usd_to_diamonds(float $usd): float
    {
        if ($usd <= 0) {
            return 0.0;
        }
        return round($usd * crypto_diamonds_per_usd(), 2);
    }
}

if (!function_exists('crypto_base58_decode')) {
    /**
     * Decode Base58 string to raw binary string
     */
    function crypto_base58_decode(string $base58): ?string
    {
        $alphabet = '123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';
        $indexes = array_flip(str_split($alphabet));
        $len = strlen($base58);
        $bytes = [0];

        for ($i = 0; $i < $len; $i++) {
            $char = $base58[$i];
            if (!isset($indexes[$char])) {
                return null;
            }
            $carry = $indexes[$char];
            for ($j = 0; $j < count($bytes); $j++) {
                $carry += $bytes[$j] * 58;
                $bytes[$j] = $carry & 0xFF;
                $carry >>= 8;
            }
            while ($carry > 0) {
                $bytes[] = $carry & 0xFF;
                $carry >>= 8;
            }
        }

        // Deal with leading zeros in Base58 ('1')
        for ($i = 0; $i < $len && $base58[$i] === '1'; $i++) {
            $bytes[] = 0;
        }

        $bytes = array_reverse($bytes);
        $result = '';
        foreach ($bytes as $b) {
            $result .= chr($b);
        }
        return $result;
    }
}

if (!function_exists('crypto_keccak256')) {
    /**
     * Pure PHP Keccak-256 implementation for EIP-55 EVM checksum validation
     */
    function crypto_keccak256(string $data): string
    {
        // If native Keccak is available via ext-hash or sha3
        if (function_exists('hash') && in_array('keccak-256', hash_algos(), true)) {
            return hash('keccak-256', $data);
        }

        // 32-bit Keccak-f[1600] implementation
        static $RC = [
            [0x00000001, 0x00000000], [0x00008082, 0x00000000], [0x0000808a, 0x80000000],
            [0x80008000, 0x80000000], [0x0000808b, 0x00000000], [0x80000001, 0x00000000],
            [0x80008081, 0x80000000], [0x00008009, 0x80000000], [0x0000008a, 0x00000000],
            [0x00000088, 0x00000000], [0x80008009, 0x00000000], [0x8000000a, 0x00000000],
            [0x8000808b, 0x00000000], [0x0000008b, 0x80000000], [0x00008089, 0x80000000],
            [0x00008003, 0x80000000], [0x00008002, 0x80000000], [0x00000080, 0x80000000],
            [0x0000800a, 0x00000000], [0x8000000a, 0x80000000], [0x80008081, 0x80000000],
            [0x00008080, 0x80000000], [0x80000001, 0x00000000], [0x80008008, 0x80000000]
        ];
        static $rotc = [
            1,  3,  6, 10, 15, 21, 28, 36, 45, 55,  2, 14,
            27, 41, 56,  8, 25, 43, 62, 18, 39, 61, 20, 44
        ];
        static $piln = [
            10,  7, 11, 17, 18,  3,  5, 16,  8, 21, 24,  4,
            15, 23, 19, 13, 12,  2, 20, 14, 22,  9,  6,  1
        ];

        $rate = 136; // 1088 bits
        $rateWords = 34; // 136 / 4

        // Padding
        $padded = $data . "\x01";
        while ((strlen($padded) % $rate) !== ($rate - 1)) {
            $padded .= "\x00";
        }
        $padded .= "\x80";

        $state = array_fill(0, 50, 0); // 25 words of 64 bits = 50 32-bit words
        $len = strlen($padded);

        for ($block = 0; $block < $len; $block += $rate) {
            for ($i = 0; $i < $rateWords; $i++) {
                $idx = $block + ($i * 4);
                $word = ord($padded[$idx]) |
                    (ord($padded[$idx + 1]) << 8) |
                    (ord($padded[$idx + 2]) << 16) |
                    (ord($padded[$idx + 3]) << 24);
                $state[$i] ^= $word;
            }

            // Permutation
            for ($round = 0; $round < 24; $round++) {
                // Theta
                $C = array_fill(0, 10, 0);
                for ($x = 0; $x < 5; $x++) {
                    $C[$x * 2]     = $state[$x * 2] ^ $state[($x + 5) * 2] ^ $state[($x + 10) * 2] ^ $state[($x + 15) * 2] ^ $state[($x + 20) * 2];
                    $C[$x * 2 + 1] = $state[$x * 2 + 1] ^ $state[($x + 5) * 2 + 1] ^ $state[($x + 10) * 2 + 1] ^ $state[($x + 15) * 2 + 1] ^ $state[($x + 20) * 2 + 1];
                }
                for ($x = 0; $x < 5; $x++) {
                    $x1 = ($x + 1) % 5;
                    $x4 = ($x + 4) % 5;
                    // rotl64(C[x1], 1)
                    $rl0 = (($C[$x1 * 2] << 1) | ($C[$x1 * 2 + 1] >> 31)) & 0xFFFFFFFF;
                    $rl1 = (($C[$x1 * 2 + 1] << 1) | ($C[$x1 * 2] >> 31)) & 0xFFFFFFFF;
                    $D0 = $C[$x4 * 2] ^ $rl0;
                    $D1 = $C[$x4 * 2 + 1] ^ $rl1;
                    for ($y = 0; $y < 5; $y++) {
                        $idx = ($x + $y * 5) * 2;
                        $state[$idx] ^= $D0;
                        $state[$idx + 1] ^= $D1;
                    }
                }

                // Rho and Pi
                $bc0 = $state[2];
                $bc1 = $state[3];
                $cur = 1;
                for ($i = 0; $i < 24; $i++) {
                    $j = $piln[$i];
                    $r = $rotc[$i];
                    $tmp0 = $state[$j * 2];
                    $tmp1 = $state[$j * 2 + 1];
                    if ($r < 32) {
                        $state[$j * 2]     = (($bc0 << $r) | ($bc1 >> (32 - $r))) & 0xFFFFFFFF;
                        $state[$j * 2 + 1] = (($bc1 << $r) | ($bc0 >> (32 - $r))) & 0xFFFFFFFF;
                    } else {
                        $r -= 32;
                        $state[$j * 2]     = (($bc1 << $r) | ($bc0 >> (32 - $r))) & 0xFFFFFFFF;
                        $state[$j * 2 + 1] = (($bc0 << $r) | ($bc1 >> (32 - $r))) & 0xFFFFFFFF;
                    }
                    $bc0 = $tmp0;
                    $bc1 = $tmp1;
                }

                // Chi
                for ($y = 0; $y < 5; $y++) {
                    $t = [];
                    for ($x = 0; $x < 5; $x++) {
                        $t[$x * 2]     = $state[($x + $y * 5) * 2];
                        $t[$x * 2 + 1] = $state[($x + $y * 5) * 2 + 1];
                    }
                    for ($x = 0; $x < 5; $x++) {
                        $x1 = ($x + 1) % 5;
                        $x2 = ($x + 2) % 5;
                        $state[($x + $y * 5) * 2]     = $t[$x * 2] ^ ((~$t[$x1 * 2]) & $t[$x2 * 2]);
                        $state[($x + $y * 5) * 2 + 1] = $t[$x * 2 + 1] ^ ((~$t[$x1 * 2 + 1]) & $t[$x2 * 2 + 1]);
                    }
                }

                // Iota
                $state[0] ^= $RC[$round][0];
                $state[1] ^= $RC[$round][1];
            }
        }

        // Squeeze 256 bits = 32 bytes = 8 32-bit words
        $out = '';
        for ($i = 0; $i < 8; $i++) {
            $w = $state[$i];
            $out .= sprintf('%02x%02x%02x%02x', $w & 0xFF, ($w >> 8) & 0xFF, ($w >> 16) & 0xFF, ($w >> 24) & 0xFF);
        }
        return $out;
    }
}

if (!function_exists('crypto_supported_networks')) {
    /**
     * Get list of supported cryptocurrency networks.
     * TRC20 and BEP20 are the initial active networks; ERC20, Polygon, and Solana are extensible.
     */
    function crypto_supported_networks(): array
    {
        return [
            'TRC20' => [
                'code' => 'TRC20',
                'name' => 'Tron (TRC20)',
                'address_hint' => 'T + 33 Base58 characters',
                'address_regex' => '^T[1-9A-HJ-NP-Za-km-z]{33}$',
            ],
            'BEP20' => [
                'code' => 'BEP20',
                'name' => 'BNB Smart Chain (BEP20)',
                'address_hint' => '0x + 40 hexadecimal characters',
                'address_regex' => '^0x[0-9a-fA-F]{40}$',
            ],
            'ERC20' => [
                'code' => 'ERC20',
                'name' => 'Ethereum (ERC20)',
                'address_hint' => '0x + 40 hexadecimal characters',
                'address_regex' => '^0x[0-9a-fA-F]{40}$',
            ],
            'POLYGON' => [
                'code' => 'POLYGON',
                'name' => 'Polygon (MATIC)',
                'address_hint' => '0x + 40 hexadecimal characters',
                'address_regex' => '^0x[0-9a-fA-F]{40}$',
            ],
            'SOLANA' => [
                'code' => 'SOLANA',
                'name' => 'Solana (SOL)',
                'address_hint' => '32 to 44 Base58 characters',
                'address_regex' => '^[1-9A-HJ-NP-Za-km-z]{32,44}$',
            ],
        ];
    }
}

if (!function_exists('crypto_validate_wallet_address')) {
    /**
     * Validate cryptocurrency wallet address by network.
     *
     * @return array{ok:bool,valid:bool,message:string,network:string,address:string}
     */
    function crypto_validate_wallet_address(string $network, string $address, ?string $customRegex = null): array
    {
        $network = strtoupper(trim($network));
        $address = trim($address);

        $ret = function(bool $ok, string $msg, string $net, string $addr) {
            return [
                'ok' => $ok,
                'valid' => $ok,
                'message' => $msg,
                'network' => $net,
                'address' => $addr,
            ];
        };

        if ($address === '') {
            return $ret(false, 'Wallet address cannot be empty.', $network, $address);
        }

        // Custom regex provided
        if ($customRegex !== null && $customRegex !== '') {
            $pattern = '/' . trim($customRegex, '/') . '/';
            if (!@preg_match($pattern, $address)) {
                return $ret(false, "Invalid {$network} wallet address format.", $network, $address);
            }
            return $ret(true, "Valid {$network} wallet address.", $network, $address);
        }

        // TRC20: starts with T, 34 chars, Base58
        if ($network === 'TRC20' || $network === 'TRON') {
            if (strlen($address) !== 34 || $address[0] !== 'T') {
                return $ret(false, 'Invalid TRC20 wallet address. TRC20 address must start with T and be exactly 34 characters.', 'TRC20', $address);
            }
            if (!preg_match('/^T[1-9A-HJ-NP-Za-km-z]{33}$/', $address)) {
                return $ret(false, 'Invalid TRC20 wallet address. Address contains invalid Base58 characters.', 'TRC20', $address);
            }
            // Base58Check verification: 25 bytes total (1 prefix 0x41 + 20 hash + 4 checksum)
            $decoded = crypto_base58_decode($address);
            if ($decoded !== null && strlen($decoded) === 25) {
                if (ord($decoded[0]) !== 0x41) {
                    return $ret(false, 'Invalid TRC20 wallet address. Incorrect network prefix.', 'TRC20', $address);
                }
                $payload = substr($decoded, 0, 21);
                $checksum = substr($decoded, 21, 4);
                $expected = substr(hash('sha256', hash('sha256', $payload, true), true), 0, 4);
                if ($checksum !== $expected) {
                    return $ret(false, 'Invalid TRC20 wallet address. Checksum verification failed.', 'TRC20', $address);
                }
            }
            return $ret(true, 'Valid TRC20 wallet address.', 'TRC20', $address);
        }

        // BEP20, ERC20, POLYGON (EVM networks): 0x + 40 hex characters
        if (in_array($network, ['BEP20', 'ERC20', 'POLYGON', 'BSC', 'ETH', 'MATIC'], true)) {
            $netLabel = ($network === 'BSC') ? 'BEP20' : (($network === 'ETH') ? 'ERC20' : $network);
            if (strlen($address) !== 42 || substr($address, 0, 2) !== '0x') {
                return $ret(false, "Invalid {$netLabel} wallet address. Address must start with 0x and be 42 characters total.", $netLabel, $address);
            }
            if (!preg_match('/^0x[0-9a-fA-F]{40}$/', $address)) {
                return $ret(false, "Invalid {$netLabel} wallet address. Address must consist of 40 hexadecimal characters.", $netLabel, $address);
            }
            // EIP-55 Checksum verification for mixed case
            $hexPart = substr($address, 2);
            $lowerHex = strtolower($hexPart);
            $upperHex = strtoupper($hexPart);
            if ($hexPart !== $lowerHex && $hexPart !== $upperHex) {
                $hash = crypto_keccak256($lowerHex);
                for ($i = 0; $i < 40; $i++) {
                    $hashNibble = hexdec($hash[$i]);
                    $char = $hexPart[$i];
                    if ($hashNibble >= 8) {
                        if (ctype_alpha($char) && !ctype_upper($char)) {
                            return $ret(false, "Invalid {$netLabel} wallet address. EIP-55 checksum validation failed.", $netLabel, $address);
                        }
                    } else {
                        if (ctype_alpha($char) && !ctype_lower($char)) {
                            return $ret(false, "Invalid {$netLabel} wallet address. EIP-55 checksum validation failed.", $netLabel, $address);
                        }
                    }
                }
            }
            return $ret(true, "Valid {$netLabel} wallet address.", $netLabel, $address);
        }

        // SOL (Solana): 32 to 44 Base58 characters
        if ($network === 'SOL' || $network === 'SOLANA') {
            if (!preg_match('/^[1-9A-HJ-NP-Za-km-z]{32,44}$/', $address)) {
                return $ret(false, 'Invalid SOL wallet address. Address must be 32 to 44 Base58 characters.', 'SOL', $address);
            }
            return $ret(true, 'Valid SOL wallet address.', 'SOL', $address);
        }

        // Unknown network: fallback check
        if (!preg_match('/^[a-zA-Z0-9]{20,80}$/', $address)) {
            return $ret(false, "Invalid {$network} wallet address format.", $network, $address);
        }

        return $ret(true, "Valid {$network} wallet address.", $network, $address);
    }
}

if (!function_exists('crypto_extract_fee_percent')) {
    /**
     * Extract fee_percent from payload respecting strict alias order:
     * 1. fee_percent
     * 2. fee_percentage
     * 3. usdt_fee_percent
     * 4. company_fee_percent
     */
    function crypto_extract_fee_percent(array $data, ?float $fallback = null): ?float
    {
        $aliases = ['fee_percent', 'fee_percentage', 'usdt_fee_percent', 'company_fee_percent'];
        foreach ($aliases as $alias) {
            if (isset($data[$alias]) && is_numeric($data[$alias])) {
                return (float) $data[$alias];
            }
        }
        return $fallback;
    }
}

if (!function_exists('crypto_calculate_withdrawal_split')) {
    /**
     * Calculate financial split for crypto withdrawal:
     * - Rate: 1,000,000 diamonds = $0.60 USD (166,666,666.67 diamonds = $100 USD)
     * - User balance is debited by the full diamond amount (diamonds not reduced by company fee).
     * - USD Payout has dynamic company fee deducted:
     *   Example (fee_percent: 3, Gross: 100.00 USD):
     *     payout_to_user_usd = 97.00 USD
     *     company_fee_usd = 3.00 USD
     *   Example (fee_percent: 0, Gross: 100.00 USD):
     *     payout_to_user_usd = 100.00 USD
     *     company_fee_usd = 0.00 USD
     *
     * @return array
     */
    function crypto_calculate_withdrawal_split(
        float $grossUsd = 0.0,
        float $amountDiamonds = 0.0,
        ?float $feePercent = 3.0,
        float $minAmountUsd = 100.0,
        string $network = 'TRC20',
        string $walletAddress = ''
    ): array {
        if ($feePercent === null || $feePercent < 0) {
            $feePercent = 3.0;
        } else {
            $feePercent = (float) $feePercent;
        }
        if ($minAmountUsd <= 0) {
            $minAmountUsd = 100.0;
        }

        // If gross USD not provided, calculate from diamonds
        if ($grossUsd <= 0 && $amountDiamonds > 0) {
            $grossUsd = crypto_diamonds_to_usd($amountDiamonds);
        }

        // If diamonds not provided, calculate from gross USD
        if ($amountDiamonds <= 0 && $grossUsd > 0) {
            $amountDiamonds = crypto_usd_to_diamonds($grossUsd);
        }

        $grossUsd = round($grossUsd, 2);
        $amountDiamonds = (floor($amountDiamonds) == $amountDiamonds) ? (int) $amountDiamonds : round($amountDiamonds, 2);

        $feeAmountUsd = round($grossUsd * ($feePercent / 100.0), 2);
        $netAmountUsd = round($grossUsd - $feeAmountUsd, 2);
        $companyFeeUsd = $feeAmountUsd;

        $isValidMin = ($grossUsd >= $minAmountUsd);
        $minDiamonds = crypto_usd_to_diamonds($minAmountUsd);

        // Format short wallet
        $shortWallet = $walletAddress;
        if (strlen($walletAddress) > 10) {
            $shortWallet = substr($walletAddress, 0, 4) . '...' . substr($walletAddress, -4);
        }

        $feeFormatted = rtrim(rtrim(number_format($feePercent, 2), '0'), '.');
        $paymentMethodDetail = sprintf(
            'USDT %s · %s · Gross %.2f USD · Send %.2f USD to user · Company fee %.2f USD (%s%%)',
            $network !== '' ? $network : 'TRC20',
            $shortWallet !== '' ? $shortWallet : 'Wallet',
            $grossUsd,
            $netAmountUsd,
            $companyFeeUsd,
            $feeFormatted
        );

        return [
            'gross_amount_usd' => $grossUsd,
            'net_amount_usd' => $netAmountUsd,
            'payout_to_user_usd' => $netAmountUsd,
            'fee_percent' => $feePercent,
            'fee_amount_usd' => $feeAmountUsd,
            'company_fee_usd' => $companyFeeUsd,
            'payout_to_company_usd' => $companyFeeUsd,
            'min_amount_usd' => $minAmountUsd,
            'min_diamonds' => $minDiamonds,
            'amount_diamonds' => $amountDiamonds,
            'diamonds_debited' => $amountDiamonds,
            'is_valid_min' => $isValidMin,
            'network' => $network !== '' ? $network : 'TRC20',
            'crypto_network' => $network !== '' ? $network : 'TRC20',
            'currency' => 'USDT',
            'asset' => 'USDT',
            'wallet_address' => $walletAddress,
            'user_account' => $walletAddress,
            'notify_coin_seller' => 1,
            'notify_company_admin' => 1,
            'payment_method_detail' => $paymentMethodDetail,
        ];
    }
}

if (!function_exists('crypto_client_usd_mismatch')) {
    /**
     * Reject client USDT dollar fields that do not match the current diamond rate.
     * Missing fields are allowed; the server prices from diamonds.
     */
    function crypto_client_usd_mismatch(array $input, array $split): ?string
    {
        $checks = [
            'gross_amount_usd' => 'gross_amount_usd',
            'net_amount_usd' => 'net_amount_usd',
            'payout_to_user_usd' => 'payout_to_user_usd',
            'fee_amount_usd' => 'fee_amount_usd',
            'company_fee_usd' => 'company_fee_usd',
            'payout_to_company_usd' => 'payout_to_company_usd',
        ];
        foreach ($checks as $key => $splitKey) {
            if (!isset($input[$key]) || $input[$key] === '' || !is_numeric($input[$key])) {
                continue;
            }
            if (abs((float) $input[$key] - (float) ($split[$splitKey] ?? 0)) > 0.011) {
                return $key;
            }
        }
        return null;
    }
}
