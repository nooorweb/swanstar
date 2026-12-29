# SVIP Score System Documentation

Comprehensive architecture, API specifications, and operational guide for the **SVIP Score System** on Swan Star (`swanstarvoice.online`).

---

## 1. Overview & Core Invariants

The **SVIP Score System** decouples SVIP progression entirely from the spendable gold wallet (`users.gold_coins`). The server acts as the **single source of truth** for all score calculations, thresholds, additions, and deductions.

### Core Invariants:
1. **1:1 Recharge Rule**: **1 eligible recharge coin = 1 SVIP score point**.
2. **Permanent Ledger Independence**: Spending gold coins on room gifts, games, or user transfers **never** reduces the user's SVIP score.
3. **Recharge-Only Inflow**: Only authentic coin recharge sources increase the score. Game and gift winnings are strictly excluded.
4. **Exchange Flow**: Exchanging an SVIP tier deducts only that level's `points_required` from the score ledger, leaves the score remainder intact, and leaves `gold_coins` **completely untouched**.
5. **No Double-Exchange**: A user cannot re-exchange an SVIP level that is already active.

---

## 2. Inflow Sources (What Increases the Score)

Score is credited automatically via `svip_score_add()` across 4 verified recharge sources:

| Source | Hook / Location | Ledger `source_type` | Description |
|---|---|---|---|
| **Admin Coin Grants** | `public/admin_user_balance.php` | `admin_grant` | Manual coin additions by admins in Admin Panel (single & bulk `add_all`). |
| **Coin Seller Transfers** | `public/coin_seller_api.php` | `coin_seller_transfer` | Stock transfers from authorized coin merchants/sellers to users. |
| **Google Play IAP** | `public/verify_play_coin_purchase.php` | `google_play_purchase` | In-app coin package purchases via Google Play billing. |
| **Diamond-to-Gold Exchange** | `public/user_exchange_helper.php` | `diamond_exchange` | When users exchange diamond balance into spendable gold coins. |

### Strictly Excluded from Score:
- ❌ **Lucky Gift multipliers/winnings** (e.g. 50x, 500x multipliers)
- ❌ **Game winnings** (Greedy, Teen Patti, Fruit Roulette, SUD games)
- ❌ **Daily check-ins / Task rewards**
- ❌ **Regular room gifts received**

---

## 3. Database Schema

### `users` Table
```sql
ALTER TABLE users ADD COLUMN svip_score BIGINT UNSIGNED NOT NULL DEFAULT 0;
```

### `svip_score_ledger` Table
Audit ledger tracking every score change:
```sql
CREATE TABLE IF NOT EXISTS svip_score_ledger (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    amount BIGINT NOT NULL,
    balance_after BIGINT UNSIGNED NOT NULL,
    source_type VARCHAR(64) NOT NULL,
    source_id VARCHAR(128) NULL,
    description VARCHAR(255) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_user_id (user_id),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

---

## 4. API Endpoints

### 1. `svip_status`
Returns the user's active SVIP tier, privileges, and current score from the score ledger.

- **Endpoints**: `GET /svip_system_api.php?action=svip_status&user_id={id}`  
  *(Also available on `/vip_system_api.php?action=svip_status&user_id={id}`)*
- **Response**:
```json
{
  "status": "success",
  "success": true,
  "message": "SVIP status fetched",
  "data": {
    "user_id": 80069130,
    "has_active_svip": true,
    "svip_level": 8,
    "score": 499932600,
    "has_active_vip": false,
    "expires_at": "2026-11-11 18:27:51",
    "equipped": {
      "svip_frame": true,
      "svip_profile_header": true,
      "svip_entry": true,
      "svip_bubble": true,
      "svip_badge": true,
      "svip_medal": true,
      "svip_ring": true,
      "svip_mic": true
    }
  }
}
```

---

### 2. `svip_catalog`
Returns the dynamically configured points requirement for each SVIP level (configured in Admin Panel).

- **Endpoints**: `GET /vip_system_api.php?action=svip_catalog`  
  *(Also available on `/svip_system_api.php?action=svip_catalog`)*
- **Response**:
```json
{
  "status": "success",
  "success": true,
  "message": "SVIP catalog",
  "data": {
    "levels": [
      { "svip_level": 1, "points_required": 600 },
      { "svip_level": 2, "points_required": 1200 },
      { "svip_level": 3, "points_required": 2400 },
      { "svip_level": 4, "points_required": 4800 },
      { "svip_level": 5, "points_required": 9600 },
      { "svip_level": 6, "points_required": 19200 },
      { "svip_level": 7, "points_required": 38400 },
      { "svip_level": 8, "points_required": 76800 }
    ]
  }
}
```

---

### 3. `exchange_svip`
Exchanges user score points to activate or upgrade an SVIP tier.

- **Endpoints**: `POST /vip_system_api.php?action=exchange_svip`  
  *(Also available on `/svip_system_api.php?action=exchange_svip`)*
- **Request Body**:
  - `user_id` (int)
  - `svip_level` (int, 1–8)
- **Validation Rules**:
  1. Rejects if user has active regular VIP (`"Cannot exchange SVIP while VIP is active"`).
  2. Rejects if user already holds the requested SVIP level (`"SVIP level X is already active"`).
  3. Rejects if user's ledger score is less than `points_required` (`"Insufficient score to exchange SVIP X"`).
- **Execution**:
  - Deducts `points_required` from `users.svip_score` via `svip_score_deduct()`.
  - Leaves `users.gold_coins` untouched.
  - Activates subscription in `user_svips`.
- **Success Response**:
```json
{
  "status": "success",
  "success": true,
  "message": "SVIP1 exchanged",
  "data": {
    "svip_level": 1,
    "score": 400,
    "points_spent": 600
  }
}
```

---

## 5. Admin Panel Operations

**URL**: `https://swanstarvoice.online/admin/src/pages/profile/svip_system.php`

### Features:
1. **Configuring SVIP Levels**:
   - Set required points/coins, daily coins bonus, duration days, min/max EXP, active status, and badge assets for SVIP 1–8.
2. **Send Free SVIP**:
   - Direct complimentary SVIP assignment tool for admins (does NOT give or deduct score).
3. **User Coins & EXP Monitoring Table**:
   - Live table listing `User ID`, `User Name`, `Country`, `Coins`, `EXP`, and `SVIP Score`.
   - Built-in search input (`Search User ID or Name...`).
   - Pagination with custom row count (25, 50, 100).
4. **Edit User SVIP Score**:
   - **From Table**: Click the **Edit** button on any row.
   - **Direct Entry**: Click **+ Edit User Score** and enter any User ID to fetch and edit.
   - **Supported Modes**:
     - `set`: Sets exact new score.
     - `add`: Increments user score (+).
     - `deduct`: Decrements user score (-).
   - Records an audit entry in `svip_score_ledger` with the admin's ID and custom note.

---

## 6. Code Structure

- [public/svip_score_helper.php](file:///d:/Big%20star/public/svip_score_helper.php): Core score helper library (`svip_score_add`, `svip_score_deduct`, `get_user_svip_score`, `svip_score_backfill_user`).
- [public/svip_score_schema.sql](file:///d:/Big%20star/public/svip_score_schema.sql): Database schema migration file.
- [public/vip_system_api.php](file:///d:/Big%20star/public/vip_system_api.php): Client API router for SVIP status, catalog, and exchange.
- [public/svip_system_api.php](file:///d:/Big%20star/public/svip_system_api.php): Admin panel API router and mirror endpoints.
- [public/svip_perks_helpers.php](file:///d:/Big%20star/public/svip_perks_helpers.php): Perks, equipment, and level resolution helpers.
- [public/admin/src/pages/profile/svip_system.php](file:///d:/Big%20star/public/admin/src/pages/profile/svip_system.php): Web admin management interface.
