# Swan Star — User ID Security & Vanity ID Reassignment Fixes

## 1. Executive Summary

This release resolves the critical database primary key mutation issue where administrators previously attempted to set vanity/display IDs via internal database ID fields, which led to silent user re-creation and orphaned child table records (affecting accounts `60059786 -> 999` and `80015817 -> 1000`).

Additionally, this release resolves the issue where deleting or clearing a unique/vanity ID previously prevented that ID from being reassigned to another user due to historical ownership conflicts.

---

## 2. Root Cause Analysis

1. **Destructive User ID Mutation**:
   - `public/admin_user_profile.php` previously permitted modifications to `users.id` by inserting a new record with the new ID, copying only `user_coins` and `room_participants`, and issuing `DELETE FROM users WHERE id = :old_id`.
   - 40+ database tables (e.g., `backpack`, `gift_transactions`, `rooms`, `chat_messages`, `unique_id_change_history`) retain foreign keys pointing to `users.id`. Those records remained attached to the deleted ID numbers, leaving them orphaned.
2. **Confusing Admin UI**:
   - `public/admin/src/pages/profile/user-management.php` had an editable `User ID` input in the "Update User Profile" modal.
   - `public/admin/src/pages/profile/change_user_id.php` contained a retired legacy card ("Change User ID") alongside "Change Unique User ID".
3. **Vanity ID Reassignment Blocking**:
   - In `public/unique_id_history_helpers.php`, `unique_id_find_owner()` checked `unique_id_change_history` even if the vanity ID was no longer active on any user in `users.unique_user_id`.
   - Consequently, when an admin removed or cleared a vanity ID from a user, attempting to assign that freed ID to another user failed with `"Already assigned. This unique ID belongs to another user"`.

---

## 3. Code Modifications & Fixes

### A. Core Backend & Security Protection
- **`public/admin_user_profile.php`**:
  - Replaced the user deletion and re-creation block with an explicit exception:
    ```php
    if ($new_id > 0 && $new_id != $user_id) {
        throw new Exception("Direct editing of internal database User ID is disabled. To set a vanity ID, use 'Change Unique User ID'.");
    }
    ```
- **`public/change_user_id.php` & `public/restore_user_id.php`**:
  - Retired endpoints returning `HTTP 410 Gone`.

### B. Admin UI Hardening
- **`public/admin/src/pages/profile/user-management.php`**:
  - Made the `User ID` field permanently `readonly disabled` with helper text `"Permanent database ID (cannot be changed)."`.
  - Removed legacy restore actions and obsolete endpoint references.
- **`public/admin/src/pages/profile/change_user_id.php`**:
  - Removed Card 1 ("Change User ID") and its legacy JavaScript handlers.
  - Page is now dedicated solely to "Change Unique User ID" (vanity assignment via `Admin_Change_User_ID_API.php`) and "Unique ID Change History".
- **`public/admin/src/pages/profile/userid.php`**:
  - Configured with an HTTP 302 redirect to `change_user_id.php`.

### C. Unique/Vanity ID Reassignment & Duplicate Prevention Rules
- **Can a user's unique ID be changed to a new unique ID?**
  - **YES**. An admin can change a user's unique ID from `A` to `B` (provided `B` is not in use).
- **Can an already-assigned unique ID be assigned to another user?**
  - **NO**. The system strictly blocks duplicate unique IDs and returns:
    `"Duplicate unique ID not allowed: Unique ID {X} is already assigned to User #{id} ({name})."`
- **Can the exact same unique ID be re-assigned to the same user?**
  - **NO**. The system blocks the redundant request with:
    `"Duplicate unique ID not allowed: This user is already assigned unique ID {X}."`
- **Can a unique ID collide with another user's permanent database ID (`users.id`)?**
  - **NO**. The system returns:
    `"Duplicate unique ID not allowed: ID {X} is already in use as another user's permanent database ID (User #{id})."`
- **Freed / Released IDs**:
  - If an admin deletes or clears an ID from User A, that ID becomes freed and can now be cleanly assigned to User B without "Already assigned" history errors.
  - When assigned to User B, any prior historical records for that ID are automatically retired (`deleted_at = NOW()`), so the ID belongs cleanly and exclusively to the new owner.

---

## 4. Database Repair Tools for Damaged Accounts

To reconnect orphaned records from previous manual edits (`60059786 -> 999` and `80015817 -> 1000`), two tools are provided:

1. **MySQL Migration Script**: `public/repair_altered_user_ids_999_1000.sql`
   - Pre-repair diagnostics.
   - Transactional migration across all related tables (`unique_id_change_history`, `backpack`, `gift_transactions`, `rooms`, `room_messages`, `room_participants`, `coin_transactions`, `cp_weekly_ranking`, `chat_messages`, `moments`, etc.).
   - Post-repair verification queries.
   - Run via MySQL CLI:
     ```bash
     mysql -u root -p swanstar_api < public/repair_altered_user_ids_999_1000.sql
     ```

2. **PHP CLI Maintenance Tool**: `public/repair_altered_accounts_cli.php`
   - Dry run / preview mode:
     ```bash
     php public/repair_altered_accounts_cli.php
     ```
   - Execute mode:
     ```bash
     php public/repair_altered_accounts_cli.php --run
     ```
