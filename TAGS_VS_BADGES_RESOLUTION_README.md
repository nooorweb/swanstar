# Tags vs Badges Resolution & Architecture Guide

> **Document Status**: Production Complete & Verified  
> **Target Platform**: Swan Star (`swanstarvoice.online`)  
> **Associated Commit**: Resolving Tags vs Badges separation for Android client  
> **Reference Issue**: Client voice note & profile screenshot regarding circular medallions appearing in Tags and staff role shield appearing under Follow/Fan stats.

---

## 1. Executive Summary & Background

### 1.1 The Client Voice Note & Reported Issue
The client reported two distinct visual discrepancies on the user profile screen:
> *"دونوں میرے پاس بطور ٹیگز آ رہی ہیں۔ یہ نیچے جو بڑی سی وی جا رہی ہے نا، 25 ویوز، 0 فالوورز اور 0 فینز کے نیچے، وہ بیج (Badge) کا سیکشن ہے، جبکہ اوپر ٹیگز (Tags) کا سیکشن ہے۔ تو یہ دونوں مجھے ٹیگز میں آ رہی ہیں۔ علی کہہ رہا ہے کہ یہ بیجز ہیں، لیکن مجھے یہ بیک اینڈ (Backend) سے بطور ٹیگز موصول ہو رہی ہیں۔ یار یہ۔۔۔"*

**Key Observations from the Screenshot:**
1. **Top Profile Row (Tags Section)**:
   - User `80069130` showed **two circular medallion icons** (`role_badge_8_1791654306_52f790.svga` - green laurel wreath coins seller badge, and `agency_badge.svga` - purple winged diamond medallion).
   - They were placed in the horizontal **Tags row** (where staff title ribbons belong), causing visual clutter and layout misalignment.
2. **Lower Profile Section (Honor Badges Section)**:
   - Under `25 Visitors | 0 Follow | 0 Fans`, there was a gold crowned lion head shield (`badge_12_1791979557.svga` / `role_super_admin.png` for Super Admin).
   - The lower section is strictly reserved for **Honor Medals** (e.g. Recharge $500 Medal, Top 3, Weekly Star), **not** administrative staff roles.

---

## 2. Architectural Distinction: Tags vs Badges

To permanently prevent cross-contamination between administrative staff roles and user honor achievements, the Swan Star platform enforces strict separation:

| Dimension | Tags (`tag_items` / `roles`) | Badges (`user_badges`) |
|---|---|---|
| **Location on App** | Top row directly under user ID and level badges | Horizontal scrolling row below `Visitors / Follow / Fans` |
| **Purpose** | Identity, staff hierarchy, official positions (Super Admin, BD, Manager, Coins Seller, Agency) | Merit, achievements, recharge milestones ($10, $500, Top 3) |
| **API Endpoint** | `get_user_details.php` (`user.tag_items[]`, `roles[]`) & `role_api.php?action=user_roles` | `badge_api.php?action=user_badges&user_id={id}` |
| **Visual Format** | Horizontal uniform ribbon PNG (or horizontal SVGA tag banner) | Circular or decorative honor medals / trophies (PNG or SVGA) |
| **Role Assets Used** | `tag_url` (SVGA tag ribbon) and `png_url` (PNG ribbon) | `admin_badges.badge_url` (Medals table) |

---

## 3. Root Cause Analysis

### Cause 1: `agency_badge.svga` & `host_tag.svga` Injected into `tag_items`
In [`public/get_user_details.php`](file:///d:/Big%20star/public/get_user_details.php), the backend previously added `agency_badge.svga` (a 440×440 circular medallion) and `host_tag.svga` (a 413×413 circular medallion) into the `tag_items` array. The Android mobile client parses `user.tag_items[]` to render the top Tags row, thereby drawing the circular medallions in the Tags section.

### Cause 2: `user_role_pick_png()` Prioritized Badges Over Tags
In [`public/user_role_helper.php`](file:///d:/Big%20star/public/user_role_helper.php), when a role lacked an explicit `png_url`, the helper checked `['png_url', 'badge_url', 'tag_url', 'frame_url']`. Because `badge_url` was checked before `tag_url`, it picked the circular medallion `role_badge_8_...svga` instead of the horizontal ribbon `role_tag_8_...svga`. This set `role_image_url` to the badge, causing Android to render the green laurel medallion in the Tags row.

### Cause 3: Staff Role Assigned in `user_admin_badges` Table
In the admin database, a "Super Admin" entry was stored in `admin_badges` and assigned to user `80069130` in `user_admin_badges`. When the Android app called `badge_api.php?action=user_badges`, it returned this Super Admin badge, displaying the crowned lion shield in the Honor Badges section under `25 Visitors`.

---

## 4. Summary of Code Changes

### 4.1 `public/badge_api.php`
- **Staff Role Exclusion Filter**: Updated `case 'user_badges'` query to filter out staff role banners:
  ```sql
  WHERE ub.user_id = $uid
    AND (b.badge_url NOT LIKE '%uploads/roles/%' AND b.badge_url NOT LIKE '%role_super_admin%')
    AND LOWER(REPLACE(REPLACE(b.name, ' ', ''), '_', '')) NOT IN (
        'superadmin', 'countryhead', 'countryheadmanager', 'manager', 'assistantmanager', 'bd', 'bdleader', 'customerservice'
    )
  ```
- **Absolute HTTPS URLs**: Normalized all badge URLs to full `https://swanstarvoice.online/...` addresses.
- **Contract Fulfillment**: Guaranteed response strictly contains genuine honor medals (e.g. Recharge 500$ Medal).

### 4.2 `public/get_user_details.php`
- **Cleaned `tag_items`**:
  - Removed circular `agency_badge.svga` and `host_tag.svga` from `user.tag_items[]`.
  - Added the official horizontal animated tag `agency_tag.svga` (310×110) for agency owners with standard keys (`name`, `role_name`, `tag_name`, `tag_url`, `image_url`, `tag_image`).
  - Standardized role items in `tag_items` so that `role_image_url` and `image_url` prioritize the horizontal tag SVGA or PNG ribbon over circular badges.
- **Backwards Compatibility**: Preserved `user.agency_badges` and `agency_info` payloads with `agency_tag_url`, `agency_badge_url`, `host_tag_url`, and `host_badge_url`.

### 4.3 `public/role_api.php`
- **Agency Role Ingestion**: In `action=user_roles`, if the user is an agency owner, the `Agency` role is dynamically included in `roles[]`:
  ```php
  $roles[] = [
      'id' => 999901,
      'role_id' => 999901,
      'name' => 'Agency',
      'role_name' => 'Agency',
      'role_image_url' => $tagUrl,
      'role_png' => null,
      'tag_url' => $tagUrl,
      'badge_url' => null,
      'frame_url' => null,
      'assets' => [
          ['asset_type' => 'tag', 'asset_url' => $tagUrl]
      ],
  ];
  ```

### 4.4 `public/user_role_helper.php`
- **Prioritize Tag Over Badge**: Changed fallback order in `user_role_pick_png()` to check `tag_url` before `badge_url`:
  ```php
  // 1. If explicit png_url exists, return it
  $png = trim((string) ($row['png_url'] ?? ''));
  if ($png !== '') return $png;
  // 2. For tag UI, prefer tag_url (the horizontal tag asset) before circular badge_url
  foreach (['tag_url', 'badge_url', 'frame_url'] as $key) { ... }
  ```
- **Strict `role_png` Contract**: `role_png` is now strictly assigned to genuine PNG images or `null`, allowing Android to cleanly fall back to `tag_url` SVGA without misinterpreting an SVGA badge as a PNG ribbon.

### 4.5 `public/seat_websocket.php`
- Included CP6 pair-on-mic room broadcast deduplication and anti-spam cooldown, with state reconciliation when seats are vacated.

---

## 5. API Contracts for Android Mobile App

### 5.1 Tags (Roles Section - Top of Profile)
- **Endpoint**: `GET /role_api.php?action=user_roles&user_id={id}` or `GET /get_user_details.php?user_id={id}&detailed=true` (`user.tag_items[]`)
- **JSON Structure**:
  ```json
  {
    "name": "coins saller",
    "role_name": "coins saller",
    "tag_name": "coins saller",
    "role_image_url": "https://swanstarvoice.online/uploads/roles/role_tag_8_1791654306_f53bfa.svga",
    "role_png": null,
    "tag_url": "https://swanstarvoice.online/uploads/roles/role_tag_8_1791654306_f53bfa.svga",
    "image_url": "https://swanstarvoice.online/uploads/roles/role_tag_8_1791654306_f53bfa.svga"
  }
  ```
- **Display Rule**:
  - Prefer `role_png` / `role_image_url` if pointing to a uniform ribbon PNG.
  - Fall back to `tag_url` SVGA if PNG is missing.
  - Displays as a horizontal ribbon tag. Circular badge medallions are never provided here.

### 5.2 Badges (Honor Medals Section - Below Followers)
- **Endpoint**: `GET /badge_api.php?action=user_badges&user_id={id}`
- **JSON Structure**:
  ```json
  {
    "status": "success",
    "message": "OK",
    "badges": [
      {
        "id": "35",
        "assignment_id": "35",
        "user_id": "80069130",
        "badge_id": "22",
        "name": "Recharge 500$ Medal",
        "badge_url": "https://swanstarvoice.online/assets/recharge/svga/medal_tier_500.svga"
      }
    ]
  }
  ```
- **Display Rule**:
  - Rendered in the horizontal scrolling row under `Visitors / Follow / Fans`.
  - Exclusively displays genuine honor achievements. Staff role banners (Super Admin, Manager, etc.) are filtered out.

---

## 6. Verification and Deployment Checklist

- [x] Syntax verification on all modified files (`php -l`).
- [x] Verification of `tag_items` output (circular badges excluded; horizontal tags supplied).
- [x] Verification of `user_badges` output (Super Admin role badge excluded; Recharge 500$ Medal returned).
- [x] Deployed updated files to production server (`<CHANGE_ME_HOST>:/var/www/swanstar/public/`).
- [x] Live API verification on production endpoints (`https://swanstarvoice.online`).
- [x] Committed and pushed to Git repository (`origin/main`).

