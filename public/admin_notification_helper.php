<?php
/**
 * ADMIN-TO-USER NOTIFICATION HELPER
 * Dispatches automated, structured notifications to users when administrators assign
 * roles, permissions, or benefits (Approval, Unique ID, SVIP, VIP, Verification, Badges, etc.)
 *
 * Reuses Swan Star's existing Assistant messaging pipeline:
 *  - admin_messages (target_type = 'user')
 *  - user_messages (for get_user_messages.php)
 *  - Ratchet WebSocket push (assistant_message_received on chat channel)
 *  - Firebase FCM v1 push notification
 */
declare(strict_types=1);

require_once __DIR__ . '/assistant_helper.php';

if (!function_exists('admin_notify_unique_id_changed')) {
    /**
     * Notify user when their Unique ID is changed by an administrator.
     */
    function admin_notify_unique_id_changed(
        mysqli $conn,
        int $userId,
        string $oldId,
        string $newId,
        int $adminId = 0
    ): array {
        if ($userId <= 0 || trim($newId) === '') {
            return ['ok' => false, 'error' => 'invalid user_id or new_id'];
        }

        $title = '🆔 Unique ID Updated';
        $content = "Your Swan Star ID has been successfully updated to #{$newId} by system administration.";
        $metadata = [
            'action' => 'unique_id_changed',
            'old_unique_id' => $oldId,
            'new_unique_id' => $newId,
            'admin_id' => $adminId,
            'timestamp' => date('Y-m-d H:i:s'),
        ];

        return assistant_send_notice($conn, $userId, $title, $content, 'unique_id_changed', $metadata);
    }
}

if (!function_exists('admin_notify_svip_granted')) {
    /**
     * Notify user when SVIP is granted or extended by an administrator.
     */
    function admin_notify_svip_granted(
        mysqli $conn,
        int $userId,
        int $level,
        int $days,
        string $expiresAt,
        int $adminId = 0,
        string $note = ''
    ): array {
        if ($userId <= 0 || $level < 1) {
            return ['ok' => false, 'error' => 'invalid user_id or level'];
        }

        $expiryFormatted = $expiresAt !== '' ? date('Y-m-d', strtotime($expiresAt)) : 'Permanent';
        $title = "⭐ SVIP {$level} Granted";
        $content = "Congratulations! You have received SVIP {$level} privileges for {$days} days (valid until {$expiryFormatted}) from Swan Star Administration.";
        if ($note !== '') {
            $content .= " Note: {$note}";
        }

        $metadata = [
            'action' => 'svip_granted',
            'svip_level' => $level,
            'duration_days' => $days,
            'expires_at' => $expiresAt,
            'admin_id' => $adminId,
            'timestamp' => date('Y-m-d H:i:s'),
        ];

        return assistant_send_notice($conn, $userId, $title, $content, 'svip_granted', $metadata);
    }
}

if (!function_exists('admin_notify_svip_removed')) {
    /**
     * Notify user when SVIP privileges are removed by an administrator.
     */
    function admin_notify_svip_removed(mysqli $conn, int $userId, int $adminId = 0): array
    {
        if ($userId <= 0) {
            return ['ok' => false, 'error' => 'invalid user_id'];
        }

        $title = '⭐ SVIP Status Update';
        $content = 'Your SVIP privileges have been updated and removed by Swan Star Administration.';
        $metadata = [
            'action' => 'svip_removed',
            'admin_id' => $adminId,
            'timestamp' => date('Y-m-d H:i:s'),
        ];

        return assistant_send_notice($conn, $userId, $title, $content, 'svip_removed', $metadata);
    }
}

if (!function_exists('admin_notify_svip_score_adjusted')) {
    /**
     * Notify user when their SVIP score points are adjusted by an administrator.
     */
    function admin_notify_svip_score_adjusted(
        mysqli $conn,
        int $userId,
        int $oldScore,
        int $newScore,
        string $mode,
        int $amount,
        int $adminId = 0
    ): array {
        if ($userId <= 0) {
            return ['ok' => false, 'error' => 'invalid user_id'];
        }

        $modeLabel = $mode === 'add' ? 'added' : ($mode === 'deduct' ? 'deducted' : 'adjusted to');
        $title = '⭐ SVIP Score Adjusted';
        $content = "Your SVIP score has been {$modeLabel} " . number_format($amount) . " points by Swan Star Administration. New score: " . number_format($newScore) . " points.";

        $metadata = [
            'action' => 'svip_score_adjusted',
            'mode' => $mode,
            'amount' => $amount,
            'old_score' => $oldScore,
            'new_score' => $newScore,
            'admin_id' => $adminId,
            'timestamp' => date('Y-m-d H:i:s'),
        ];

        return assistant_send_notice($conn, $userId, $title, $content, 'svip_score_adjusted', $metadata);
    }
}

if (!function_exists('admin_notify_vip_granted')) {
    /**
     * Notify user when VIP is granted or extended by an administrator.
     */
    function admin_notify_vip_granted(
        mysqli $conn,
        int $userId,
        int $level,
        int $days,
        string $expiresAt,
        int $adminId = 0,
        string $note = ''
    ): array {
        if ($userId <= 0 || $level < 1) {
            return ['ok' => false, 'error' => 'invalid user_id or level'];
        }

        $expiryFormatted = $expiresAt !== '' ? date('Y-m-d', strtotime($expiresAt)) : 'Permanent';
        $title = "👑 VIP {$level} Granted";
        $content = "Congratulations! You have been granted VIP {$level} privileges for {$days} days (valid until {$expiryFormatted}) by Swan Star Administration. Enjoy your VIP perks!";
        if ($note !== '') {
            $content .= " Note: {$note}";
        }

        $metadata = [
            'action' => 'vip_granted',
            'vip_level' => $level,
            'duration_days' => $days,
            'expires_at' => $expiresAt,
            'admin_id' => $adminId,
            'timestamp' => date('Y-m-d H:i:s'),
        ];

        return assistant_send_notice($conn, $userId, $title, $content, 'vip_granted', $metadata);
    }
}

if (!function_exists('admin_notify_vip_removed')) {
    /**
     * Notify user when VIP privileges are removed by an administrator.
     */
    function admin_notify_vip_removed(mysqli $conn, int $userId, int $adminId = 0): array
    {
        if ($userId <= 0) {
            return ['ok' => false, 'error' => 'invalid user_id'];
        }

        $title = '👑 VIP Status Update';
        $content = 'Your VIP privileges have been updated and removed by Swan Star Administration.';
        $metadata = [
            'action' => 'vip_removed',
            'admin_id' => $adminId,
            'timestamp' => date('Y-m-d H:i:s'),
        ];

        return assistant_send_notice($conn, $userId, $title, $content, 'vip_removed', $metadata);
    }
}

if (!function_exists('admin_notify_verification_changed')) {
    /**
     * Notify user when official verification tick is granted or revoked.
     */
    function admin_notify_verification_changed(
        mysqli $conn,
        int $userId,
        int $verified,
        int $adminId = 0
    ): array {
        if ($userId <= 0) {
            return ['ok' => false, 'error' => 'invalid user_id'];
        }

        if ($verified === 1) {
            $title = '🛡️ Official Verification Granted';
            $content = 'Congratulations! Your Swan Star account has been officially verified by administration. Your profile now features the Official Verification Badge!';
            $msgType = 'verification_granted';
        } else {
            $title = '🛡️ Verification Status Update';
            $content = 'The official verification badge on your Swan Star profile has been removed by administration.';
            $msgType = 'verification_revoked';
        }

        $metadata = [
            'action' => $verified === 1 ? 'verification_granted' : 'verification_revoked',
            'is_verified' => $verified,
            'admin_id' => $adminId,
            'timestamp' => date('Y-m-d H:i:s'),
        ];

        return assistant_send_notice($conn, $userId, $title, $content, $msgType, $metadata);
    }
}

if (!function_exists('admin_notify_staff_role_assigned')) {
    /**
     * Notify user when an App Staff role is assigned.
     */
    function admin_notify_staff_role_assigned(
        mysqli $conn,
        int $userId,
        string $roleName,
        int $roleId = 0,
        int $adminId = 0
    ): array {
        if ($userId <= 0 || trim($roleName) === '') {
            return ['ok' => false, 'error' => 'invalid user_id or role'];
        }

        $roleLabel = ucwords(str_replace('_', ' ', trim($roleName)));
        $title = "🎖️ Staff Role Assigned: {$roleLabel}";
        $content = "You have been appointed to the official role of {$roleLabel} on Swan Star. Please review your administrative privileges.";

        $metadata = [
            'action' => 'staff_role_assigned',
            'role_id' => $roleId,
            'role_name' => $roleName,
            'role_label' => $roleLabel,
            'admin_id' => $adminId,
            'timestamp' => date('Y-m-d H:i:s'),
        ];

        return assistant_send_notice($conn, $userId, $title, $content, 'staff_role_assigned', $metadata);
    }
}

if (!function_exists('admin_notify_staff_role_unassigned')) {
    /**
     * Notify user when an App Staff role is removed.
     */
    function admin_notify_staff_role_unassigned(
        mysqli $conn,
        int $userId,
        string $roleName,
        int $adminId = 0
    ): array {
        if ($userId <= 0) {
            return ['ok' => false, 'error' => 'invalid user_id'];
        }

        $roleLabel = ucwords(str_replace('_', ' ', trim($roleName)));
        $title = "🎖️ Staff Role Update";
        $content = "Your {$roleLabel} staff role has been removed by Swan Star Administration.";

        $metadata = [
            'action' => 'staff_role_unassigned',
            'role_name' => $roleName,
            'role_label' => $roleLabel,
            'admin_id' => $adminId,
            'timestamp' => date('Y-m-d H:i:s'),
        ];

        return assistant_send_notice($conn, $userId, $title, $content, 'staff_role_unassigned', $metadata);
    }
}

if (!function_exists('admin_notify_user_tags_added')) {
    /**
     * Notify user when profile tags are added by administration.
     */
    function admin_notify_user_tags_added(
        mysqli $conn,
        int $userId,
        array $tags,
        int $adminId = 0
    ): array {
        if ($userId <= 0 || empty($tags)) {
            return ['ok' => false, 'error' => 'invalid user_id or empty tags'];
        }

        $tagsStr = implode(', ', $tags);
        $title = '🏷️ Profile Tags Updated';
        $content = "You have been assigned the following profile tag(s) by Swan Star Administration: {$tagsStr}.";

        $metadata = [
            'action' => 'user_tags_added',
            'tags' => $tags,
            'admin_id' => $adminId,
            'timestamp' => date('Y-m-d H:i:s'),
        ];

        return assistant_send_notice($conn, $userId, $title, $content, 'user_tags_added', $metadata);
    }
}

if (!function_exists('admin_notify_badge_awarded')) {
    /**
     * Notify user when an Honor Medal / Admin Badge is awarded.
     */
    function admin_notify_badge_awarded(
        mysqli $conn,
        int $userId,
        int $badgeId,
        string $badgeName,
        string $badgeUrl = '',
        int $adminId = 0
    ): array {
        if ($userId <= 0 || $badgeId <= 0) {
            return ['ok' => false, 'error' => 'invalid user_id or badge_id'];
        }

        $badgeName = trim($badgeName) !== '' ? trim($badgeName) : 'Honor Medal';
        $title = "🏅 New Badge Awarded: {$badgeName}";
        $content = "Congratulations! You have been awarded the \"{$badgeName}\" honor badge by Swan Star Administration. Wear it with pride on your profile!";

        $metadata = [
            'action' => 'badge_awarded',
            'badge_id' => $badgeId,
            'badge_name' => $badgeName,
            'badge_url' => $badgeUrl,
            'admin_id' => $adminId,
            'timestamp' => date('Y-m-d H:i:s'),
        ];

        return assistant_send_notice($conn, $userId, $title, $content, 'badge_awarded', $metadata, $badgeUrl);
    }
}

if (!function_exists('admin_notify_mall_item_granted')) {
    /**
     * Notify user when a Mall Item (Frame, Bubble, Ride, Theme) is sent to their backpack.
     */
    function admin_notify_mall_item_granted(
        mysqli $conn,
        int $userId,
        int $itemId,
        string $itemName,
        string $category,
        int $days,
        string $expiresAt,
        int $adminId = 0,
        string $imagePath = ''
    ): array {
        if ($userId <= 0 || $itemId <= 0) {
            return ['ok' => false, 'error' => 'invalid user_id or item_id'];
        }

        $categoryLabel = ucfirst($category);
        $expiryFormatted = $expiresAt !== '' ? date('Y-m-d', strtotime($expiresAt)) : 'Permanent';
        $title = "🎁 Gift Received: {$itemName}";
        $content = "You have received a special gift from Swan Star Administration! Item: {$itemName} ({$categoryLabel}) valid for {$days} days (until {$expiryFormatted}). Go to your Backpack to equip it now!";

        $metadata = [
            'action' => 'mall_item_granted',
            'item_id' => $itemId,
            'item_name' => $itemName,
            'category' => $category,
            'duration_days' => $days,
            'expires_at' => $expiresAt,
            'admin_id' => $adminId,
            'timestamp' => date('Y-m-d H:i:s'),
        ];

        return assistant_send_notice($conn, $userId, $title, $content, 'mall_item_granted', $metadata, $imagePath);
    }
}

if (!function_exists('admin_notify_wealth_level_granted')) {
    /**
     * Notify user when a Wealth Level upgrade is granted by administration.
     */
    function admin_notify_wealth_level_granted(
        mysqli $conn,
        int $userId,
        int $oldLevel,
        int $newLevel,
        int $adminId = 0
    ): array {
        if ($userId <= 0 || $newLevel < 1) {
            return ['ok' => false, 'error' => 'invalid user_id or level'];
        }

        $title = "💎 Wealth Level Upgraded: Level {$newLevel}";
        $content = "Congratulations! Your Swan Star wealth status has been upgraded to Level {$newLevel} by administration. Enjoy enhanced recognition across all rooms!";

        $metadata = [
            'action' => 'wealth_level_granted',
            'old_level' => $oldLevel,
            'new_level' => $newLevel,
            'admin_id' => $adminId,
            'timestamp' => date('Y-m-d H:i:s'),
        ];

        return assistant_send_notice($conn, $userId, $title, $content, 'wealth_level_granted', $metadata);
    }
}

if (!function_exists('admin_notify_host_join_accepted')) {
    /**
     * Notify host when their request to join an agency is accepted by administration.
     */
    function admin_notify_host_join_accepted(
        mysqli $conn,
        int $userId,
        int $agencyId,
        string $agencyName
    ): array {
        if ($userId <= 0) {
            return ['ok' => false, 'error' => 'invalid user_id'];
        }

        $agencyName = trim($agencyName) !== '' ? trim($agencyName) : 'the agency';
        $title = '🎉 Agency Application Approved';
        $content = "Congratulations! Your application to join agency \"{$agencyName}\" has been approved by administration. You are now an official agency host!";

        $metadata = [
            'action' => 'agency_join_approved',
            'agency_id' => $agencyId,
            'agency_name' => $agencyName,
            'timestamp' => date('Y-m-d H:i:s'),
        ];

        return assistant_send_notice($conn, $userId, $title, $content, 'agency_join_approved', $metadata);
    }
}

if (!function_exists('admin_notify_host_join_rejected')) {
    /**
     * Notify host when their request to join an agency is declined by administration.
     */
    function admin_notify_host_join_rejected(
        mysqli $conn,
        int $userId,
        string $agencyName
    ): array {
        if ($userId <= 0) {
            return ['ok' => false, 'error' => 'invalid user_id'];
        }

        $agencyName = trim($agencyName) !== '' ? trim($agencyName) : 'the agency';
        $title = '📋 Agency Application Update';
        $content = "Your request to join agency \"{$agencyName}\" was reviewed and declined by administration.";

        $metadata = [
            'action' => 'agency_join_rejected',
            'agency_name' => $agencyName,
            'timestamp' => date('Y-m-d H:i:s'),
        ];

        return assistant_send_notice($conn, $userId, $title, $content, 'agency_join_rejected', $metadata);
    }
}

if (!function_exists('admin_notify_seller_recharged')) {
    /**
     * Notify coin seller / merchant when admin credits stock to their balance.
     */
    function admin_notify_seller_recharged(
        mysqli $conn,
        int $sellerId,
        float $amount,
        int $txId = 0,
        int $adminId = 0
    ): array {
        if ($sellerId <= 0 || $amount <= 0) {
            return ['ok' => false, 'error' => 'invalid seller_id or amount'];
        }

        $coinsFormatted = number_format($amount, 0, '.', ',');
        $title = '💰 Seller Coins Credited';
        $content = "Swan Star Administration has credited {$coinsFormatted} coins to your seller stock balance.";

        $metadata = [
            'action' => 'seller_stock_recharge',
            'amount' => $amount,
            'transaction_id' => $txId,
            'admin_id' => $adminId,
            'timestamp' => date('Y-m-d H:i:s'),
        ];

        return assistant_send_notice($conn, $sellerId, $title, $content, 'coin_seller_credit', $metadata);
    }
}

if (!function_exists('admin_notify_antiban_kick_status')) {
    /**
     * Notify user when room kick and ban protection is updated by administration.
     */
    function admin_notify_antiban_kick_status(
        mysqli $conn,
        int $userId,
        int $protected,
        int $adminId = 0
    ): array {
        if ($userId <= 0) {
            return ['ok' => false, 'error' => 'invalid user_id'];
        }

        $statusLabel = $protected ? 'enabled' : 'disabled';
        $title = '🛡️ Account Protection Status Updated';
        $content = "Your Room Kick & Ban protection status has been {$statusLabel} by administration.";

        $metadata = [
            'action' => 'antiban_kick_protection_updated',
            'protected' => $protected,
            'admin_id' => $adminId,
            'timestamp' => date('Y-m-d H:i:s'),
        ];

        return assistant_send_notice($conn, $userId, $title, $content, 'protection_status_updated', $metadata);
    }
}

if (!function_exists('admin_notify_custom_theme_status')) {
    /**
     * Notify user when custom room theme is approved or rejected by administration.
     */
    function admin_notify_custom_theme_status(
        mysqli $conn,
        int $userId,
        int $themeId,
        string $themeName,
        string $status,
        string $adminMessage = ''
    ): array {
        if ($userId <= 0 || $themeId <= 0) {
            return ['ok' => false, 'error' => 'invalid user_id or theme_id'];
        }

        $themeName = trim($themeName) !== '' ? trim($themeName) : 'Custom Theme';
        if ($status === 'approved') {
            $title = '🎨 Custom Theme Approved';
            $content = "Your custom room theme \"{$themeName}\" has been approved by administration and is now active!";
            $msgType = 'room_theme_approved';
        } else {
            $title = '🎨 Custom Theme Update';
            $content = "Your custom room theme \"{$themeName}\" was declined by administration.";
            if ($adminMessage !== '') {
                $content .= " Reason: {$adminMessage}";
            }
            $msgType = 'room_theme_rejected';
        }

        $metadata = [
            'action' => $status === 'approved' ? 'theme_approved' : 'theme_rejected',
            'theme_id' => $themeId,
            'theme_name' => $themeName,
            'status' => $status,
            'admin_message' => $adminMessage,
            'timestamp' => date('Y-m-d H:i:s'),
        ];

        return assistant_send_notice($conn, $userId, $title, $content, $msgType, $metadata);
    }
}

