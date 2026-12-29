# Weekly Stars Reward — Integration & Developer Guide

**App:** Swan Star  
**Status:** Live & Deployed  
**Base URL:** `https://swanstarvoice.online`

---

## 1. Quick URLs

| Resource | URL |
|---|---|
| **Event Webview** | `https://swanstarvoice.online/weekly_stars_reward.php?user_id={user_id}` |
| **Backend API** | `https://swanstarvoice.online/weekly_stars_api.php?user_id={user_id}&period=this_week` |

> In the mobile app, replace `{user_id}` with the authenticated user ID.

---

## 2. Dynamic Event Gifts (How it Works)

When admins create or update gifts in **Admin Panel → Gifting → Add / Edit Gift**:
- Set the gift **Category** to `event` (or `events`).
- The system automatically detects and displays them on the webview:
```sql
SELECT id, gift_name, gift_price, coin_type, category,
       COALESCE(NULLIF(gift_image, ''), NULLIF(gift_svg, ''), NULLIF(gift_file, '')) AS image
FROM gifts
WHERE (category = 'event' OR category = 'events')
  AND is_active = 1
ORDER BY gift_price ASC
LIMIT 3;
```
- **Fallback**: If fewer than 3 event gifts exist in the database, it safely falls back to standard tiers (500, 100K, 1M).

---

## 3. Country-Based Weekly Ranking

- **Source**: Aggregates real gifting transactions from `gift_transactions` for the active weekly window (Monday 00:00:00 UTC to next Monday 00:00:00 UTC).
- **Country Filter**: Filtered by the viewer's registered country in `users.country` (reusing `game_win_helper.php` logic from Game King; default `PK`).
- **Top 6**: Returns the top 6 gifters (`winners`).
- **Viewer Rank**: Returns the logged-in user's rank (`#1` to `#6`, or `99+`) and total weekly coins gifted (`score`).
- **Period Switcher**: Supports `this_week` (current live week) and `last_week` (previous week).

---

## 4. Admin Banner Buttons

Preset quick-fill buttons added to Add/Edit Banner modals in:
1. `public/admin/src/pages/profile/home_scree_banner.php`
2. `public/admin/src/pages/profile/home_slider_banners.php`
3. `public/admin/src/pages/profile/rooms_launch_banners.php`

- **Button**: `+ Weekly Stars URL ({user_id})`
- **Injected Value**: `https://swanstarvoice.online/weekly_stars_reward.php?user_id={user_id}`

---

## 5. UI Changes

- **Navbar**: Standardized with `cumulative_recharge.php` (User 40px avatar with gold border + username).
- **Back Button**: Removed across all three event pages:
  - `weekly_stars_reward.php`
  - `cumulative_recharge.php`
  - `game_king.php`
- **Dynamic Assets**: Generated clean background frames (`countdown_box_*.png`, `rank_row_*.png`) without baked-in demo numbers or mock avatars.

---

## 6. API Reference

### `GET /weekly_stars_api.php`

#### Query Parameters
- `user_id` (string/int, required): Viewer user ID or unique vanity ID.
- `period` (string, optional): `this_week` (default) or `last_week`.

#### JSON Response Structure
```json
{
  "status": "success",
  "period": "this_week",
  "country": "PK",
  "country_label": "Pakistan",
  "starts_at": "2026-10-19 00:00:00",
  "ends_at": "2026-10-26 00:00:00",
  "event_gifts": [
    {
      "id": 1,
      "name": "500 Special Gift",
      "price": 500,
      "price_formatted": "500",
      "coin_type": "gold",
      "category": "event",
      "image": "assets/weekly_stars/reward_card_1.png"
    }
  ],
  "winners": [
    {
      "rank": 1,
      "user_id": 10023456,
      "unique_user_id": "998877",
      "user_name": "Flex",
      "profile_url": "uploads/profiles/...",
      "country": "PK",
      "score": "47.18M",
      "score_raw": 47182900
    }
  ],
  "viewer": {
    "user_id": 10039960,
    "unique_user_id": "10039960",
    "user_name": "Noor",
    "profile_url": "uploads/profiles/...",
    "country": "PK",
    "rank": "99+",
    "score": "0",
    "score_raw": 0
  }
}
```
