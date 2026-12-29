# CP Gift Flow API — Flutter Integration Doc

**App:** Sukoon / Swan Star  
**Status:** ✅ Live (Aug 2026)  
**Base URL:** `https://swanstarvoice.online` (also `https://swanstarvoice.online`)

---

## Overview

Gift-based CP flow — **gift bhejne se CP auto nahi banta**. Har receiver ko alag pending request milti hai; **pehla accept winner**; baqi auto-close; **1 hour** TTL.

### Requirements vs implementation

| Requirement | Status |
|-------------|--------|
| CP gift send (1 ya multiple users) | ✅ Gift WS + optional `cp_batch_id` |
| Gift normal deliver, CP auto na bane | ✅ |
| Har receiver = alag CP request | ✅ `cp_gift_requests` |
| Swan Star Assistant message | ✅ Chat + FCM metadata |
| Accept / Reject | ✅ `gift_respond` |
| First acceptance wins (atomic) | ✅ `FOR UPDATE` + sibling close |
| 1 hour expiration | ✅ `expires_at` + cron |
| Sender notify on accept / expire | ✅ Assistant messages |
| `batch_id` / `gift_action_id` | ✅ `cp_gift_actions.batch_id` |

---

## Flow diagram

```
User A sends CP gift(s)
        │
        ▼
Gift delivered normally (coins, animation, room broadcast)
        │
        ▼
cp_gift_action created (batch_id groups multi-receiver sends)
        │
        ├── Request → Receiver B  (pending, 1h)
        ├── Request → Receiver C  (pending, 1h)
        └── Request → Receiver D  (pending, 1h)
        │
        ▼
Assistant → each receiver: "User A sent you a CP request..."
        │
        ├── Reject → that request closed
        │
        └── Accept (first winner)
                 ├── CP relationship = active
                 ├── action status = won
                 ├── other pending requests = closed_winner
                 └── Assistant → sender: "Congratulations! [Name] accepted..."
        │
        ▼ (no accept within 1 hour)
Cron expires action + requests
Assistant → sender: "Your CP request has expired..."
```

---

## When does CP gift flow trigger?

Gift must be either:

- `gifts.category = 'cp'`, **or**
- Mapped in admin **CP Relationships → Assign CP Gifts** (`cp_category_gifts`)

Normal / VIP gifts **do not** trigger this flow.

---

## 1. Send CP gift (WebSocket)

**Existing gift WebSocket** — no new URL.

Include optional batch id when sending to **multiple receivers** in one “gift action”:

```json
{
  "action": "send_gift",
  "sender_id": 1001,
  "receiver_id": 1002,
  "gift_id": 42,
  "room_id": 13,
  "seat_number": 1,
  "cp_batch_id": "uuid-v4-from-flutter"
}
```

| Field | Required | Notes |
|-------|----------|-------|
| `sender_id` | Yes | |
| `receiver_id` | Yes | One receiver per WS message |
| `gift_id` | Yes | Must be CP category gift |
| `cp_batch_id` | Multi-send only | **Same UUID** for all receivers in one action |
| `batch_id` | Alt name | Alias of `cp_batch_id` |

- **Single receiver:** omit `cp_batch_id` → server uses `tx_{transaction_id}` as batch.
- **Multiple receivers:** generate one UUID; send N gift WS messages with same `cp_batch_id`.

### Success response (extra field)

```json
{
  "status": "success",
  "data": {
    "transaction_id": 999,
    "cp_gift_flow": {
      "ok": true,
      "request_id": 5,
      "gift_action_id": 2,
      "batch_id": "uuid-v4-from-flutter",
      "created_at": "2026-08-08 20:30:00",
      "expires_at": "2026-08-08 21:30:00",
      "ttl_seconds": 3600
    }
  }
}
```

---

## 2. REST API — `cp_relationship_api.php`

**Endpoint:** `POST/GET https://swanstarvoice.online/cp_relationship_api.php`  
**Content-Type:** `application/json` or `application/x-www-form-urlencoded`

### NEW — Gift flow actions (use these)

#### `gift_requests` — list pending/history

```json
{
  "action": "gift_requests",
  "user_id": 1002,
  "role": "receiver",
  "status": "pending"
}
```

| Param | Values |
|-------|--------|
| `role` | `receiver` (default) \| `sender` |
| `status` | `pending` (default) \| `accepted` \| `rejected` \| `expired` \| `closed_winner` \| `all` |

**Response:**

```json
{
  "status": "success",
  "data": {
    "requests": [
      {
        "request_id": 5,
        "gift_action_id": 2,
        "batch_id": "uuid-...",
        "gift_transaction_id": 999,
        "sender_id": 1001,
        "receiver_id": 1002,
        "category_id": 1,
        "category_name": "Couple",
        "status": "pending",
        "relationship_id": null,
        "created_at": "2026-08-08 20:30:00",
        "expires_at": "2026-08-08 21:30:00",
        "ttl_seconds": 3600,
        "seconds_remaining": 2400,
        "is_expired": false,
        "sender_name": "Ali",
        "receiver_name": "Sara",
        "gift_id": 42,
        "gift_name": "Love Ring"
      }
    ],
    "ttl_seconds": 3600,
    "max_active": 6
  }
}
```

#### `gift_respond` — accept or reject

```json
{
  "action": "gift_respond",
  "user_id": 1002,
  "request_id": 5,
  "accept": true
}
```

| `accept` | Result |
|----------|--------|
| `true` | Create active CP (if first winner) |
| `false` | Close this request only |

**Accept success:**

```json
{
  "status": "success",
  "ok": true,
  "status": "accepted",
  "message": "CP relationship created",
  "relationship_id": 12,
  "request_id": 5,
  "gift_action_id": 2
}
```

**Common errors:**

| Message | Meaning |
|---------|---------|
| `Request expired` | Past 1 hour |
| `Another user already accepted this CP gift` | First-wins; too late |
| `Maximum 6 active CP relationships reached` | User at cap |

#### `gift_action` — batch / action status

```json
{
  "action": "gift_action",
  "user_id": 1001,
  "batch_id": "uuid-v4-from-flutter"
}
```

Or `"gift_action_id": 2`

**Response:**

```json
{
  "status": "success",
  "data": {
    "gift_action_id": 2,
    "batch_id": "uuid-...",
    "sender_id": 1001,
    "gift_id": 42,
    "category_id": 1,
    "status": "pending",
    "winner_request_id": null,
    "relationship_id": null,
    "expires_at": "2026-08-08 21:30:00",
    "requests": [ "...array of request objects..." ]
  }
}
```

Action `status`: `pending` \| `won` \| `expired` \| `cancelled`

---

### LEGACY — Manual CP request (still available, NOT gift flow)

| Action | Purpose |
|--------|---------|
| `request` | Manual 1:1 CP request (`user_id`, `partner_id`, `category_id`) |
| `respond` | Accept/reject **relationship_id** (not gift request) |
| `list` | Active CP list |
| `pending` | Manual pending relationships |
| `end` | End active CP |
| `categories` | CP types (Couple, Love, …) |
| `levels` | Levels per category |

**Flutter:** Gift flow ke liye `gift_respond` use karo — `respond` (relationship_id) mat mix karo.

---

## 3. Swan Star Assistant messages

**Chat sender:** `Swan Star Assistant` (`username: sukoon_star_assistant`)

Messages include `metadata` JSON (chat `metadata` column or embedded in message):

### Receiver — new CP gift request

**Text:**  
`{SenderName} sent you a CP request. Accept or reject the request to become their CP.`

```json
{
  "type": "cp_gift_request",
  "request_id": 5,
  "gift_action_id": 2,
  "batch_id": "uuid-...",
  "sender_id": 1001,
  "sender_name": "Ali",
  "created_at": "2026-08-08 20:30:00",
  "expires_at": "2026-08-08 21:30:00",
  "ttl_seconds": 3600,
  "actions": ["accept", "reject"]
}
```

**Flutter UI:** Timer / “time ago” ke liye **`metadata.created_at`** use karo (chat message `created_at` nahi). Countdown = `created_at + ttl_seconds - now`, ya `seconds_remaining` from `gift_requests` API.

**Flutter:** Show Accept / Reject buttons → call `gift_respond`.

### Sender — accepted

**Text:**  
`Congratulations! {Name} accepted your CP request. You are now CPs.`

```json
{
  "type": "cp_gift_accepted",
  "request_id": 5,
  "gift_action_id": 2,
  "relationship_id": 12,
  "partner_id": 1002,
  "partner_name": "Sara"
}
```

### Sender — expired

**Text:**  
`Your CP request has expired. No one accepted it within 1 hour.`

```json
{
  "type": "cp_gift_expired",
  "gift_action_id": 2,
  "batch_id": "uuid-..."
}
```

---

## 4. Database tables

| Table | Purpose |
|-------|---------|
| `cp_gift_actions` | One “gift action” per batch (`batch_id`, sender, gift, TTL, winner) |
| `cp_gift_requests` | Per-receiver request linked to `gift_transaction_id` |
| `cp_relationships` | Active CP after accept |
| `cp_categories` | Couple, Love, Best Friend, … |
| `cp_category_gifts` | Admin: which gifts count + CP points after relationship exists |

---

## 5. CP points after relationship

Jab CP **active** ho jaye, assigned CP gifts se points badhte hain (existing hook):

- `get_all_gifts_websocket.php` → `cp_rel_apply_gift()`
- Sirf gifts in `cp_category_gifts` for that category

Gift-flow request phase mein points **nahi** badhte.

---

## 6. Rules summary

| Rule | Value |
|------|-------|
| Request TTL | **3600 seconds** (1 hour) |
| Max active CP per user | **6** |
| Winners per gift action | **1** (first accept) |
| Expire cron | Every **5 minutes** (`cron_cp_gift_expire.php`) |

---

## 7. Flutter checklist

- [ ] CP gift send → same `cp_batch_id` for multi-receiver
- [ ] Parse `cp_gift_flow` from gift WS response
- [ ] Poll / listen `gift_requests` (`role: receiver`)
- [ ] Assistant chat `metadata.type === cp_gift_request` → Accept/Reject UI
- [ ] Call `gift_respond` with `request_id` (not `relationship_id`)
- [ ] Handle `closed_winner` / expired states in UI
- [ ] After active CP, use `list` for CP tab data
- [ ] Do **not** use legacy `action: request` for gift-based CP

---

## 8. Backend files

| File | Role |
|------|------|
| `cp_gift_flow_helper.php` | Schema, gift hook, accept/reject, expire, assistant |
| `cp_relationship_api.php` | REST actions |
| `cp_relationship_helper.php` | Relationships, levels, CP points |
| `get_all_gifts_websocket.php` | Gift send + CP flow hook |
| `cron_cp_gift_expire.php` | Expire job |

---

## 9. Test sequence

1. Admin: add gift with **Category = CP**
2. Admin: **CP Relationships** → assign gift to category (e.g. Couple)
3. User A sends CP gift to B and C with same `cp_batch_id`
4. B and C get Assistant messages
5. B accepts → CP active; C’s request → `closed_winner`
6. Sender gets congratulations Assistant message
7. Wait 1h (or test expire cron) → pending batch expires

---

**JazakAllah — ready for Flutter integration.**
