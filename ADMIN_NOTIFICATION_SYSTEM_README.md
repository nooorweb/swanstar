# Admin-to-User Notification Message System — Swan Star

> **Official Technical & Operational Documentation**  
> Covers architecture, admin assignment triggers, message types, WebSocket & Firebase FCM delivery pipelines, and developer guidelines for the automated in-app notification engine in **Swan Star** (`swanstarvoice.online`).

---

## 1. Overview & Architecture

Whenever an administrator performs an assignment, approval, or virtual grant in the Swan Star Admin Panel or via administrative APIs, the system automatically sends a personalized in-app notification to the target user.

Rather than introducing redundant database tables or secondary daemons, this system unifies all admin notifications onto Swan Star's existing Assistant messaging architecture:

```mermaid
flowchart TD
    A[Admin Action in Panel / API] --> B[Commit Database Transaction]
    B --> C[admin_notification_helper.php]
    C --> D[assistant_send_notice in assistant_helper.php]
    D --> E[(admin_messages: target_type='user')]
    D --> F[(user_messages: user_id, is_read=0)]
    D --> G[Ratchet WebSocket Push: assistant_message_received via port 28088]
    D --> H[Firebase FCM v1 HTTP Push: send_fcm_to_user]
    
    E -.-> I[Mobile App: get_user_messages.php]
    F -.-> I
    G -.-> J[Live In-App Toast & Unread Badge Counter]
    H -.-> K[Device System Tray Push Notification]
    I --> L[Official Assistant Inbox Card View]
```

### Core Architecture Invariants

1. **Target Isolation**:
   All user-specific award and assignment notices specify `target_type = 'user'`, `is_global = 0`, and are registered in `coin_seller_private_message_types()`. They appear exclusively in the recipient's personal Assistant inbox and never leak into the admin broadcast announcement feed (`adminmessagesend.php` / `Admin_Message_API.php`).

2. **Post-Commit Fail-Open Safety**:
   Notification hooks are executed **after** primary transactions are committed (`$conn->commit()`). All dispatch calls are enclosed in isolated `try/catch` fail-open blocks, ensuring that even if a recipient lacks an FCM token or if WebSockets are temporarily unreachable, the core admin assignment is never rolled back or disrupted.

---

## 2. Central Dispatcher (`public/admin_notification_helper.php`)

All notification triggers flow through `public/admin_notification_helper.php`, which formats user-facing copy, enriches metadata, and delegates delivery to `assistant_send_notice()`.

### Available Helper Functions

| Function | Parameters | Description |
|---|---|---|
| `admin_notify_unique_id_changed()` | `$conn, $userId, $oldId, $newId, $adminId` | Notifies user of an updated Unique ID. |
| `admin_notify_svip_granted()` | `$conn, $userId, $level, $days, $expiresAt, $adminId, $note` | Notifies user of free SVIP grant or extension. |
| `admin_notify_svip_removed()` | `$conn, $userId, $adminId` | Notifies user that SVIP privileges were revoked. |
| `admin_notify_svip_score_adjusted()` | `$conn, $userId, $oldScore, $newScore, $mode, $amount, $adminId` | Informs user of manual SVIP score adjustment. |
| `admin_notify_vip_granted()` | `$conn, $userId, $level, $days, $expiresAt, $adminId, $note` | Notifies user of VIP tier grant or extension. |
| `admin_notify_vip_removed()` | `$conn, $userId, $adminId` | Notifies user that VIP privileges were revoked. |
| `admin_notify_verification_changed()` | `$conn, $userId, $verified, $adminId` | Notifies user of Blue Tick verification grant or revocation. |
| `admin_notify_staff_role_assigned()` | `$conn, $userId, $roleName, $roleId, $adminId` | Informs user of official app staff appointment. |
| `admin_notify_staff_role_unassigned()` | `$conn, $userId, $roleName, $adminId` | Informs user of staff role removal. |
| `admin_notify_user_tags_added()` | `$conn, $userId, $tags, $adminId` | Informs user of profile tag assignments. |
| `admin_notify_badge_awarded()` | `$conn, $userId, $badgeId, $badgeName, $badgeUrl, $adminId` | Informs user of an awarded Honor Medal/Badge. |
| `admin_notify_mall_item_granted()` | `$conn, $userId, $itemId, $itemName, $category, $days, $expiresAt, $adminId, $imagePath` | Notifies user of free Backpack mall gifts (Frames, Rides, etc.). |
| `admin_notify_wealth_level_granted()` | `$conn, $userId, $oldLevel, $newLevel, $adminId` | Informs user of wealth status level upgrade. |
| `admin_notify_host_join_accepted()` | `$conn, $userId, $agencyId, $agencyName` | Informs host user that their agency application was accepted. |
| `admin_notify_host_join_rejected()` | `$conn, $userId, $agencyName` | Informs host user that their agency application was declined. |
| `admin_notify_seller_recharged()` | `$conn, $sellerId, $amount, $txId, $adminId` | Informs coin seller/merchant of credited stock. |
| `admin_notify_antiban_kick_status()` | `$conn, $userId, $protected, $adminId` | Informs user of room kick/ban protection changes. |
| `admin_notify_custom_theme_status()` | `$conn, $userId, $themeId, $themeName, $status, $adminMessage` | Informs creator of custom room theme approval/rejection. |

---

## 3. Audited Admin Actions & Hook Mapping

| Action | Admin Trigger File | Trigger Point | Notification Type | Notification Title & Copy |
|---|---|---|---|---|
| **Unique ID Change** | `public/Admin_Change_User_ID_API.php` | Post-commit | `unique_id_changed` | 🆔 **Unique ID Updated**: "Your Swan Star ID has been successfully updated to #{new_id} by system administration." |
| **SVIP Grant / Assign** | `public/svip_system_api.php` | Post-upsert | `svip_granted` | ⭐ **SVIP {level} Granted**: "Congratulations! You have received SVIP {level} privileges for {days} days (valid until {expires_at}) from Swan Star Administration." |
| **SVIP Revoke** | `public/svip_system_api.php` | Post-update | `svip_removed` | ⭐ **SVIP Status Update**: "Your SVIP privileges have been updated and removed by Swan Star Administration." |
| **SVIP Score Edit** | `public/svip_system_api.php` | Post-adjustment | `svip_score_adjusted` | ⭐ **SVIP Score Adjusted**: "Your SVIP score has been {added/deducted} {amount} points by Swan Star Administration. New score: {new_score} points." |
| **VIP Grant / Assign** | `public/vip_system_api.php` & `public/vip_management.php` | Post-upsert | `vip_granted` | 👑 **VIP {level} Granted**: "Congratulations! You have been granted VIP {level} privileges for {days} days (valid until {expires_at}) by Swan Star Administration. Enjoy your VIP perks!" |
| **VIP Revoke** | `public/vip_system_api.php` | Post-update | `vip_removed` | 👑 **VIP Status Update**: "Your VIP privileges have been updated and removed by Swan Star Administration." |
| **Verification Tick** | `public/user_verification_helper.php` | Post-update | `verification_granted` / `verification_revoked` | 🛡️ **Official Verification Granted**: "Congratulations! Your Swan Star account has been officially verified by administration. Your profile now features the Official Verification Badge!" |
| **App Staff Roles** | `public/role_api.php` | Post-insert | `staff_role_assigned` / `staff_role_unassigned` | 🎖️ **Staff Role Assigned: {Role}**: "You have been appointed to the official role of {Role} on Swan Star. Please review your administrative privileges." |
| **Profile Tags** | `public/admin_add_user_tags.php` | Post-insert | `user_tags_added` | 🏷️ **Profile Tags Updated**: "You have been assigned the following profile tag(s) by Swan Star Administration: {tags}." |
| **Honor Medals** | `public/badge_api.php` | Post-insert | `badge_awarded` | 🏅 **New Badge Awarded: {name}**: "Congratulations! You have been awarded the \"{name}\" honor badge by Swan Star Administration. Wear it with pride on your profile!" |
| **Mall Gifts** | `public/admin/src/pages/profile/admin_send_item.php` | Post-commit | `mall_item_granted` | 🎁 **Gift Received: {name}**: "You have received a special gift from Swan Star Administration! Item: {name} ({category}) valid for {days} days (until {expires_at}). Go to your Backpack to equip it now!" |
| **Wealth Level** | `public/admin/src/pages/profile/give_wealth_level_api.php` | Post-commit | `wealth_level_granted` | 💎 **Wealth Level Upgraded: Level {level}**: "Congratulations! Your Swan Star wealth status has been upgraded to Level {level} by administration." |
| **Host Join Accept** | `public/agency_requests_api.php` | Post-accept | `agency_join_approved` | 🎉 **Agency Application Approved**: "Congratulations! Your application to join agency \"{agency_name}\" has been approved by administration. You are now an official agency host!" |
| **Host Join Decline** | `public/agency_requests_api.php` | Post-reject | `agency_join_rejected` | 📋 **Agency Application Update**: "Your request to join agency \"{agency_name}\" was reviewed and declined by administration." |
| **Seller Stock** | `public/coin_seller_api.php` | Post-commit | `coin_seller_credit` | 💰 **Seller Coins Credited**: "Swan Star Administration has credited {coins} coins to your seller stock balance." |
| **Kick/Ban Protect** | `public/room_moderation_helpers.php` | Post-update | `protection_status_updated` | 🛡️ **Account Protection Status Updated**: "Your Room Kick & Ban protection status has been {enabled/disabled} by administration." |
| **Custom Themes** | `public/admin_custom_themes_api.php` | Post-review | `room_theme_approved` / `room_theme_rejected` | 🎨 **Custom Theme Approved**: "Your custom room theme \"{name}\" has been approved by administration and is now active!" |

---

## 4. Multi-Channel Delivery Specs

### 1. Database Storage
- **`admin_messages`**: Master record containing:
  - `message_type`: Message identifier (e.g., `vip_granted`, `verification_granted`)
  - `title`: Short formatted display title with emoji
  - `content` / `message`: Full explanatory body text
  - `image_path`: Asset/badge URL if applicable
  - `target_type`: `'user'` (ensures isolation from broadcast feeds)
  - `target_user_id`: Target recipient's `users.id`
  - `metadata`: JSON payload containing action-specific key-values (IDs, levels, expiry timestamps, admin ID)
  - `created_at`: Current timestamp
- **`user_messages`**: Recipient link record:
  - `user_id`: Target recipient's `users.id`
  - `message_id`: Foreign key reference to `admin_messages.id`
  - `is_read`: `0` (unread) until opened by user

### 2. Client In-App Retrieval (`public/get_user_messages.php`)
- Called by the Flutter mobile client with `user_id`.
- Automatically joins `user_messages` with `admin_messages`, parses `metadata` JSON into structured attributes, returns unread counters, and updates read state on demand.

### 3. Real-Time WebSockets (`public/realtime_events.php`)
- Pushes live event `assistant_message_received` through Swan Star's persistent Ratchet daemon on port `28088` (`chat` channel).
- Enables the mobile app to increment unread badge counters and display floating in-app notice banners without polling.

### 4. Firebase Cloud Messaging (FCM v1)
- Sends OAuth2-authenticated push notifications via `fcm_send_helper.php` (`send_fcm_to_user()`).
- Delivers system tray notifications to mobile devices using `users.fcm_token`.
- Fail-open: If the user is logged out or has no device token, FCM safely logs a skip and allows execution to proceed normally.

---

## 5. Developer Guide: Adding New Admin Notifications

To trigger notifications from a new admin panel endpoint:

1. **Include Helper**:
   ```php
   require_once __DIR__ . '/admin_notification_helper.php';
   ```

2. **Register Message Type for Isolation**:
   In `public/coin_seller_helpers.php`, add your new message type string to `coin_seller_private_message_types()` to ensure it never appears in broadcast announcements.

3. **Dispatch Post-Commit with Fail-Open Handling**:
   ```php
   $conn->commit();

   try {
       require_once __DIR__ . '/admin_notification_helper.php';
       if (function_exists('admin_notify_...')) {
           admin_notify_...($conn, $targetUserId, ...);
       }
   } catch (Throwable $notifErr) {
       error_log('My_Admin_Action notification error: ' . $notifErr->getMessage());
   }
   ```

---

## 6. Verification & Automated Tests

To test notification dispatch against the live schema:
1. All files pass PHP linting:
   ```bash
   php -l public/admin_notification_helper.php
   ```
2. Run automated multi-channel check:
   Verify rows inserted in `admin_messages` with `target_type = 'user'` and linked in `user_messages`.
   Confirm 0 leaks in `Admin_Message_API.php?action=get_all`.

