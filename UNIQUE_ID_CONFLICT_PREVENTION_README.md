# Swan Star — Unique ID Duplication & Cross-User Conflict Prevention

## Overview
This document details the resolution for the Unique ID duplication and cross-user collision issue reported in the voice note on November 5/6, 2026.

---

## 1. Problem Statement & Root Cause

### Reported Symptoms:
1. **Silent Duplicate Assignment**: When an administrator or staff member assigned a Unique ID that was already tied to another user (or held in transition history), the system permitted the change without returning an error (*"error nahi de raha ki ye ID pehle unique ID lagi hui hai"*).
2. **Cross-User Hijacking**: Because historical vanity IDs remained in `unique_id_change_history` without being checked during availability validation, searching, gifting, or moderating that ID in the mobile application resolved to the old user rather than the new owner (*"ek application mein set karte hain, dusri application mein aa jata hai"*).
3. **Unnecessary Account Deletions**: Administrators were deleting user accounts manually in an attempt to break ghost historical references (*"user delete karne padenge bar bar"*).

### Root Cause:
* In [`public/unique_id_history_helpers.php`](file:///d:/Big%20star/public/unique_id_history_helpers.php), `unique_id_find_owner()` checked only active rows in `users.unique_user_id` and permanent database primary keys in `users.id`, but completely bypassed active history reservations in `unique_id_change_history` (`deleted_at IS NULL`).
* As a result, transitional IDs (such as `20` from User `30058465`, and `7000`/`0008` from User `30066238`) appeared as "Available" to the assignment validator, even though [`unique_id_resolve_user_id()`](file:///d:/Big%20star/public/unique_id_history_helpers.php) still mapped those IDs to the previous users.
* Target user ID parsing in [`public/Admin_Change_User_ID_API.php`](file:///d:/Big%20star/public/Admin_Change_User_ID_API.php) previously resolved input via vanity history before verifying permanent primary keys, allowing numeric input to mistakenly resolve to a past vanity owner.

---

## 2. Implemented Fixes (Option B — Smart Upgrade with Strict Protection)

### A. Three-Tier Ownership Enforcement in `unique_id_find_owner()`
Every requested ID is now verified across three distinct layers before it can be assigned:
1. **Live Unique ID**: Checks `SELECT id FROM users WHERE unique_user_id = ?`. If assigned to another user, strictly rejected.
2. **Permanent Database ID**: Checks `SELECT id FROM users WHERE id = ?`. If another account exists with that integer ID, strictly rejected to prevent account collision.
3. **Active History Reservation**: Checks `unique_id_change_history` where `deleted_at IS NULL AND user_id != excludeUserId`. If the ID was previously held by another user and has not been retired/cleared, strictly rejected with:
   > `Duplicate unique ID not allowed: Unique ID {ID} is currently reserved in history for User #{id} ({name}). To reassign, remove it via Delete Unique ID first.`

### B. Strict Resolution Order in `Admin_Change_User_ID_API.php`
* When an admin inputs a numeric target user ID, the system verifies `users.id` first so the target account is always exact and cannot be intercepted by historical vanity records.
* On successful assignment of a new vanity ID, previous historical intermediate records for that user are retired (`deleted_at = NOW()`), preventing ghost references from piling up.

### C. Alphanumeric & History Validation in `User_Unique_ID_API.php`
* `isUserIdUnique()` now calls `unique_id_find_owner()`, guaranteeing unified validation across normal user flows, Web Admin Panel, and App Administration staff centers.

---

## 3. Verification & Live Server Validation

Live verification executed directly on production host `<CHANGE_ME_HOST>`:
* **Reserved History Collision Test**:
  * ID `20` (previously held by User `30058465`):
    * **Before**: Returned `Available` (`ok: true`).
    * **After**: Rejected with `"Duplicate unique ID not allowed: Unique ID 20 is currently reserved in history for User #30058465 (প্রজাপতি🦋)..."` (`already_assigned: true`).
  * ID `7000` (previously held by User `30066238`):
    * **Before**: Returned `Available` (`ok: true`).
    * **After**: Rejected with `"Duplicate unique ID not allowed: Unique ID 7000 is currently reserved in history for User #30066238 (𝙷𝚁 𝚓𝚊𝚊𝚝)..."` (`already_assigned: true`).
* **Active Unique ID Collision Test**:
  * ID `11` (currently owned by User `20096378`):
    * Rejected with `"Duplicate unique ID not allowed: Unique ID 11 is already assigned to User #20096378 (Ra᭄شوٹر سرکا)."`
* **Fresh / Free ID Test**:
  * Unused ID `88887777`:
    * Returned `Available` (`ok: true`).
* **Zero Downtime Reload**:
  * All PHP syntax verified (`php -l`), file permissions set to `www-data:www-data 644`, and `php8.3-fpm` gracefully reloaded.

