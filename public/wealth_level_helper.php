<?php
/**
 * WEALTH LEVEL HELPER
 * Calculates and updates user wealth level based on total gold coins sent
 * Level system: Lv.0 to Lv.100 (1M coins = 1 USD)
 * Lv.1 requires 0.2M (200,000) total gold sent; Lv.100 = 130B
 */

/**
 * Get wealth level table data
 * Returns array of levels with total_wealth and next_level_required
 */
function getWealthLevelTable() {
    return [
        ['level' => 0, 'total_wealth' => 0, 'next_required' => 200000],
        ['level' => 1, 'total_wealth' => 200000, 'next_required' => 300000],
        ['level' => 2, 'total_wealth' => 500000, 'next_required' => 300000],
        ['level' => 3, 'total_wealth' => 800000, 'next_required' => 400000],
        ['level' => 4, 'total_wealth' => 1200000, 'next_required' => 600000],
        ['level' => 5, 'total_wealth' => 1800000, 'next_required' => 700000],
        ['level' => 6, 'total_wealth' => 2500000, 'next_required' => 1000000],
        ['level' => 7, 'total_wealth' => 3500000, 'next_required' => 1300000],
        ['level' => 8, 'total_wealth' => 4800000, 'next_required' => 1700000],
        ['level' => 9, 'total_wealth' => 6500000, 'next_required' => 2000000],
        ['level' => 10, 'total_wealth' => 8500000, 'next_required' => 2500000],
        ['level' => 11, 'total_wealth' => 11000000, 'next_required' => 3000000],
        ['level' => 12, 'total_wealth' => 14000000, 'next_required' => 4000000],
        ['level' => 13, 'total_wealth' => 18000000, 'next_required' => 5000000],
        ['level' => 14, 'total_wealth' => 23000000, 'next_required' => 6000000],
        ['level' => 15, 'total_wealth' => 29000000, 'next_required' => 7000000],
        ['level' => 16, 'total_wealth' => 36000000, 'next_required' => 8000000],
        ['level' => 17, 'total_wealth' => 44000000, 'next_required' => 9000000],
        ['level' => 18, 'total_wealth' => 53000000, 'next_required' => 10000000],
        ['level' => 19, 'total_wealth' => 63000000, 'next_required' => 12000000],
        ['level' => 20, 'total_wealth' => 75000000, 'next_required' => 21000000],
        ['level' => 21, 'total_wealth' => 96000000, 'next_required' => 21000000],
        ['level' => 22, 'total_wealth' => 117000000, 'next_required' => 21000000],
        ['level' => 23, 'total_wealth' => 138000000, 'next_required' => 21000000],
        ['level' => 24, 'total_wealth' => 159000000, 'next_required' => 21000000],
        ['level' => 25, 'total_wealth' => 180000000, 'next_required' => 48000000],
        ['level' => 26, 'total_wealth' => 228000000, 'next_required' => 48000000],
        ['level' => 27, 'total_wealth' => 276000000, 'next_required' => 48000000],
        ['level' => 28, 'total_wealth' => 324000000, 'next_required' => 48000000],
        ['level' => 29, 'total_wealth' => 372000000, 'next_required' => 48000000],
        ['level' => 30, 'total_wealth' => 420000000, 'next_required' => 86000000],
        ['level' => 31, 'total_wealth' => 506000000, 'next_required' => 86000000],
        ['level' => 32, 'total_wealth' => 592000000, 'next_required' => 86000000],
        ['level' => 33, 'total_wealth' => 678000000, 'next_required' => 86000000],
        ['level' => 34, 'total_wealth' => 764000000, 'next_required' => 86000000],
        ['level' => 35, 'total_wealth' => 850000000, 'next_required' => 130000000],
        ['level' => 36, 'total_wealth' => 980000000, 'next_required' => 130000000],
        ['level' => 37, 'total_wealth' => 1110000000, 'next_required' => 130000000],
        ['level' => 38, 'total_wealth' => 1240000000, 'next_required' => 130000000],
        ['level' => 39, 'total_wealth' => 1370000000, 'next_required' => 130000000],
        ['level' => 40, 'total_wealth' => 1500000000, 'next_required' => 200000000],
        ['level' => 41, 'total_wealth' => 1700000000, 'next_required' => 200000000],
        ['level' => 42, 'total_wealth' => 1900000000, 'next_required' => 200000000],
        ['level' => 43, 'total_wealth' => 2100000000, 'next_required' => 200000000],
        ['level' => 44, 'total_wealth' => 2300000000, 'next_required' => 200000000],
        ['level' => 45, 'total_wealth' => 2500000000, 'next_required' => 300000000],
        ['level' => 46, 'total_wealth' => 2800000000, 'next_required' => 300000000],
        ['level' => 47, 'total_wealth' => 3100000000, 'next_required' => 300000000],
        ['level' => 48, 'total_wealth' => 3400000000, 'next_required' => 300000000],
        ['level' => 49, 'total_wealth' => 3700000000, 'next_required' => 300000000],
        ['level' => 50, 'total_wealth' => 4000000000, 'next_required' => 400000000],
        ['level' => 51, 'total_wealth' => 4400000000, 'next_required' => 400000000],
        ['level' => 52, 'total_wealth' => 4800000000, 'next_required' => 400000000],
        ['level' => 53, 'total_wealth' => 5200000000, 'next_required' => 400000000],
        ['level' => 54, 'total_wealth' => 5600000000, 'next_required' => 400000000],
        ['level' => 55, 'total_wealth' => 6000000000, 'next_required' => 600000000],
        ['level' => 56, 'total_wealth' => 6600000000, 'next_required' => 600000000],
        ['level' => 57, 'total_wealth' => 7200000000, 'next_required' => 600000000],
        ['level' => 58, 'total_wealth' => 7800000000, 'next_required' => 600000000],
        ['level' => 59, 'total_wealth' => 8400000000, 'next_required' => 600000000],
        ['level' => 60, 'total_wealth' => 9000000000, 'next_required' => 800000000],
        ['level' => 61, 'total_wealth' => 9800000000, 'next_required' => 800000000],
        ['level' => 62, 'total_wealth' => 10600000000, 'next_required' => 800000000],
        ['level' => 63, 'total_wealth' => 11400000000, 'next_required' => 800000000],
        ['level' => 64, 'total_wealth' => 12200000000, 'next_required' => 800000000],
        ['level' => 65, 'total_wealth' => 13000000000, 'next_required' => 1000000000],
        ['level' => 66, 'total_wealth' => 14000000000, 'next_required' => 1000000000],
        ['level' => 67, 'total_wealth' => 15000000000, 'next_required' => 1000000000],
        ['level' => 68, 'total_wealth' => 16000000000, 'next_required' => 1000000000],
        ['level' => 69, 'total_wealth' => 17000000000, 'next_required' => 1000000000],
        ['level' => 70, 'total_wealth' => 18000000000, 'next_required' => 1400000000],
        ['level' => 71, 'total_wealth' => 19400000000, 'next_required' => 1400000000],
        ['level' => 72, 'total_wealth' => 20800000000, 'next_required' => 1400000000],
        ['level' => 73, 'total_wealth' => 22200000000, 'next_required' => 1400000000],
        ['level' => 74, 'total_wealth' => 23600000000, 'next_required' => 1400000000],
        ['level' => 75, 'total_wealth' => 25000000000, 'next_required' => 2000000000],
        ['level' => 76, 'total_wealth' => 27000000000, 'next_required' => 2000000000],
        ['level' => 77, 'total_wealth' => 29000000000, 'next_required' => 2000000000],
        ['level' => 78, 'total_wealth' => 31000000000, 'next_required' => 2000000000],
        ['level' => 79, 'total_wealth' => 33000000000, 'next_required' => 2000000000],
        ['level' => 80, 'total_wealth' => 35000000000, 'next_required' => 3000000000],
        ['level' => 81, 'total_wealth' => 38000000000, 'next_required' => 3000000000],
        ['level' => 82, 'total_wealth' => 41000000000, 'next_required' => 3000000000],
        ['level' => 83, 'total_wealth' => 44000000000, 'next_required' => 3000000000],
        ['level' => 84, 'total_wealth' => 47000000000, 'next_required' => 3000000000],
        ['level' => 85, 'total_wealth' => 50000000000, 'next_required' => 4000000000],
        ['level' => 86, 'total_wealth' => 54000000000, 'next_required' => 4000000000],
        ['level' => 87, 'total_wealth' => 58000000000, 'next_required' => 4000000000],
        ['level' => 88, 'total_wealth' => 62000000000, 'next_required' => 4000000000],
        ['level' => 89, 'total_wealth' => 66000000000, 'next_required' => 4000000000],
        ['level' => 90, 'total_wealth' => 70000000000, 'next_required' => 5000000000],
        ['level' => 91, 'total_wealth' => 75000000000, 'next_required' => 5000000000],
        ['level' => 92, 'total_wealth' => 80000000000, 'next_required' => 5000000000],
        ['level' => 93, 'total_wealth' => 85000000000, 'next_required' => 5000000000],
        ['level' => 94, 'total_wealth' => 90000000000, 'next_required' => 5000000000],
        ['level' => 95, 'total_wealth' => 95000000000, 'next_required' => 7000000000],
        ['level' => 96, 'total_wealth' => 102000000000, 'next_required' => 7000000000],
        ['level' => 97, 'total_wealth' => 109000000000, 'next_required' => 7000000000],
        ['level' => 98, 'total_wealth' => 116000000000, 'next_required' => 7000000000],
        ['level' => 99, 'total_wealth' => 123000000000, 'next_required' => 7000000000],
        ['level' => 100, 'total_wealth' => 130000000000, 'next_required' => 0],

    ];
}

/**
 * Calculate user level based on total wealth (cumulative gold coins sent)
 * @param float $totalWealth Total gold coins sent by user
 * @return array ['level' => int, 'total_wealth' => float, 'next_required' => float, 'progress' => float]
 */
function calculateWealthLevel($totalWealth) {
    $levels = getWealthLevelTable();
    
    // Find the highest level the user qualifies for
    $userLevel = 0;
    $levelData = $levels[0];
    
    foreach ($levels as $level) {
        if ($totalWealth >= $level['total_wealth']) {
            $userLevel = $level['level'];
            $levelData = $level;
        } else {
            break; // Stop when we find the first level they don't qualify for
        }
    }
    
    // Calculate progress to next level
    $nextLevel = null;
    if ($userLevel < 100) {
        $nextLevel = $levels[$userLevel + 1];
        $progress = 0;
        if ($nextLevel['total_wealth'] > $levelData['total_wealth']) {
            $progress = (($totalWealth - $levelData['total_wealth']) / ($nextLevel['total_wealth'] - $levelData['total_wealth'])) * 100;
            $progress = min(100, max(0, $progress)); // Clamp between 0-100
        }
    } else {
        // Max level reached
        $nextLevel = null;
        $progress = 100;
    }
    
    return [
        'level' => $userLevel,
        'total_wealth' => $levelData['total_wealth'],
        'next_level' => $nextLevel ? $nextLevel['level'] : null,
        'next_level_required' => $nextLevel ? $nextLevel['total_wealth'] : null,
        'progress_percent' => round($progress, 2),
        'current_wealth' => $totalWealth
    ];
}

/**
 * Fresh-start cutoff: only gifts sent after this datetime count toward wealth level.
 */
function wealthLevelCountSince(): string
{
    static $since = null;
    if ($since !== null) {
        return $since;
    }
    $file = __DIR__ . '/wealth_level_reset_since.txt';
    if (is_readable($file)) {
        $raw = trim((string) file_get_contents($file));
        if ($raw !== '') {
            $since = $raw;
            return $since;
        }
    }
    $since = '2026-08-11 06:20:00';
    return $since;
}

/**
 * Get total gold coins sent by user since fresh-start cutoff.
 */
function getTotalGoldCoinsSent($conn, $user_id) {
    $totalGoldSent = 0.0;
    $since = wealthLevelCountSince();
    
    try {
        $coin_trans_stmt = $conn->prepare("
            SELECT COALESCE(SUM(gold_coins_sent), 0) as total_gold_sent 
            FROM coin_transactions 
            WHERE sender_id = ? AND gold_coins_sent > 0 AND created_at >= ?
        ");
        $coin_trans_stmt->bind_param('is', $user_id, $since);
        $coin_trans_stmt->execute();
        $coin_result = $coin_trans_stmt->get_result();
        if ($coin_result && $coin_result->num_rows > 0) {
            $coin_data = $coin_result->fetch_assoc();
            $totalGoldSent += floatval($coin_data['total_gold_sent'] ?? 0);
        }
        
        $qtyExpr = 'COALESCE(quantity, 1)';
        $gift_trans_stmt = $conn->prepare("
            SELECT COALESCE(SUM(gift_price * {$qtyExpr}), 0) as total_gold_gifts 
            FROM gift_transactions 
            WHERE sender_id = ? AND coin_type = 'gold' AND created_at >= ?
        ");
        $gift_trans_stmt->bind_param('is', $user_id, $since);
        $gift_trans_stmt->execute();
        $gift_result = $gift_trans_stmt->get_result();
        if ($gift_result && $gift_result->num_rows > 0) {
            $gift_data = $gift_result->fetch_assoc();
            $totalGoldSent += floatval($gift_data['total_gold_gifts'] ?? 0);
        }
    } catch (Exception $e) {
        error_log('Error calculating total gold coins sent: ' . $e->getMessage());
    }
    
    return $totalGoldSent;
}

/**
 * Update user wealth level from gifts sent since fresh-start cutoff.
 * @param mysqli $conn Database connection
 * @param int $user_id User ID
 * @return array Updated level information (new_level = actual saved level; calculated_level = from sending)
 */
function updateUserWealthLevel($conn, $user_id) {
    try {
        // Schema check removed for performance (wealth_level already exists)
        
        // Get total gold coins sent by user
        $totalGoldSent = getTotalGoldCoinsSent($conn, $user_id);
        
        // Calculate level based on total wealth
        $levelInfo = calculateWealthLevel($totalGoldSent);
        $newLevel = $levelInfo['level'];
        
        // Get current level from database (may have been set by admin)
        $current_level_stmt = $conn->prepare("SELECT wealth_level FROM users WHERE id = ?");
        $current_level_stmt->bind_param("i", $user_id);
        $current_level_stmt->execute();
        $current_level_result = $current_level_stmt->get_result();
        $currentLevel = 0;
        if ($current_level_result->num_rows > 0) {
            $current_user = $current_level_result->fetch_assoc();
            $currentLevel = intval($current_user['wealth_level'] ?? 0);
        }
        
        // Sync calculated level (fresh start — only post-reset gifts count).
            $levelToSave = $newLevel;
        if ($levelToSave !== $currentLevel) {
            $update_level = $conn->prepare('UPDATE users SET wealth_level = ? WHERE id = ?');
            $update_level->bind_param('ii', $levelToSave, $user_id);
            $update_level->execute();
        }
        
        return [
            'user_id' => $user_id,
            'old_level' => $currentLevel,
            'new_level' => $levelToSave,
            'calculated_level' => $newLevel,
            'total_gold_sent' => $totalGoldSent,
            'level_info' => $levelInfo,
            'level_changed' => ($levelToSave != $currentLevel)
        ];
        
    } catch (Exception $e) {
        error_log("Error updating wealth level: " . $e->getMessage());
        return [
            'user_id' => $user_id,
            'error' => $e->getMessage()
        ];
    }
}

?>
