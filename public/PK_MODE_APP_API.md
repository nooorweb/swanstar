# PK Mode — Complete App / Backend Document (Sukoon)

**App:** Sukoon  
**Live base:** `https://swanstarvoice.online/pk_mode_api.php`  
**Method:** `POST`  
**Content-Type:** `application/json`  
**Auth note:** Room **owner** ya **room admin** hi enable / invite / start / stop / accept / reject kar sakte hain.

Har request mein `action` required hai.

```http
POST https://swanstarvoice.online/pk_mode_api.php
Content-Type: application/json
```

Common response wrapper:

```json
{
  "status": "success",
  "message": "...",
  "data": { }
}
```

Error:

```json
{
  "status": "error",
  "message": "..."
}
```

---

## 1. Rules (important)

1. **PK enable pehle** — invite list tabhi dikhegi jab room pe `enable_pk` ho chuka ho.
2. **Kaun enable kare** — room owner **ya** room admin.  
   Jo user `enable_pk` chalata hai, **usi** ka `name` / `display_id` / `profile_url` dusri rooms ki invite list mein aata hai (room title / random participant nahi).
3. **Same country** — opponents list same country filter karti hai.
4. **Invite timeout** ≈ **30 seconds**. Accept se pehle timer fight start nahi hota.
5. **Accept ke baad** dono rooms combined PK session — timer tab start.
6. **Durations** admin se (default **5 / 10 / 15** minutes → `300 / 600 / 900` seconds). App `duration_options` use kare.
7. **Gift bar totals** = har room mein **receiver coins** (win_coins / diamonds received). `side_a` = from/inviter room, `side_b` = target/invitee room. Totals sirf upar jate hain.
8. **Ranking / top3** = senders (har row pe `room_id`) — left/right split ke liye.
9. End ke baad result screen **`result_display_seconds = 15`**. `pk:ended` pe **wahi** `scores` / `side_a_score` / `side_b_score` jo live bar pe the (0 mat bhejo agar gifts hue).
10. Coming soon (abhi API reject / placeholder): Special PK, Game PK, Random match.
11. Backend kabhi real users pe auto-enable nahi karega — sirf user app se khud enable kare.

---

## 2. Full app flow (2-room invite PK)

```
1. Owner/Admin → enable_pk (apni room)
2. list_pk_opponents → dusri rooms jahan kisi ne PK enable kiya
3. invite_pk → target_user_id + target_room_id (+ optional duration)
4. Opponent room pe socket pk:invite (~30s wait)
5. accept_pk → dono rooms pe PK active (timer start)
   OR reject_pk / timeout → invite khatam
6. Gifts → live ranking (pk:updated)
7. Timer end OR stop_pk → pk:ended + Top 3 (15 sec result)
8. disable_pk (optional) → list se hat jao
```

Single-room shortcut (bina invite): `start_pk` / `stop_pk` bhi available hai.

---

## 3. Actions overview

| Action | Required fields | Optional |
|--------|-----------------|----------|
| `enable_pk` | `user_id`, `room_id` | — |
| `disable_pk` | `user_id`, `room_id` | — |
| `set_pk_enabled` | `user_id`, `room_id`, `enabled` | — |
| `list_pk_opponents` | `user_id`, `room_id` | `country` |
| `invite_pk` | `user_id`, `room_id`, `target_user_id`, `target_room_id` | `duration_seconds` |
| `accept_pk` | `user_id`, `room_id`, `session_id` | `invite_id` (alias) |
| `reject_pk` | `user_id`, `room_id`, `session_id` | `invite_id` (alias) |
| `start_pk` | `user_id`, `room_id` | `duration_seconds` |
| `stop_pk` | `user_id`, `room_id` | — |
| `get_pk_status` | `room_id` | `user_id` |
| `get_pk_ranking` | `room_id` **or** `session_id` | `limit` |
| `list_active_pks` | — | `limit` |

`user_id` public/display ID bhi ho sakta hai (unique ID resolve hota hai).

---

## 4. Enable / Disable PK

### 4.1 `enable_pk`

**Kab:** Owner/Admin apni room pe PK mode ON karta hai — tabhi dusri rooms ki invite list mein dikhega.

```json
{
  "action": "enable_pk",
  "user_id": 900,
  "room_id": 6
}
```

**Success `data` (sample):**

```json
{
  "room_id": 6,
  "pk_enabled": true,
  "enabled_by": {
    "user_id": "900",
    "display_id": "90027931",
    "name": "ali",
    "owner_name": "ali",
    "user_name": "ali",
    "profile_url": "https://swanstarvoice.online/uploads/profiles/...."
  },
  "duration_options": [300, 600, 900]
}
```

- DB: `room_pk_settings.pk_enabled = 1`, `updated_by =` jisne enable kiya (owner **ya** admin).
- List mein **yahi user** dikhega — room name / room DP nahi.

### 4.2 `disable_pk`

```json
{
  "action": "disable_pk",
  "user_id": 900,
  "room_id": 6
}
```

`pk_enabled: false` → invite list se hat jaata hai.

### 4.3 `set_pk_enabled`

```json
{
  "action": "set_pk_enabled",
  "user_id": 900,
  "room_id": 6,
  "enabled": true
}
```

`enabled`: `true` / `false` (boolean).

---

## 5. Invite list — `list_pk_opponents`

**Kab:** PK invite screen. Sirf owner/admin call kare.

```json
{
  "action": "list_pk_opponents",
  "user_id": 900,
  "room_id": 6
}
```

Optional: `"country": "Pakistan"` (warna room host country use hoti hai).

### Filters

- Dusri rooms jahan `pk_enabled = 1`
- Apni room exclude
- Prefer live rooms; busy (active PK / pending invite) skip
- Same country (strict)
- Row = **jisne `enable_pk` kiya** (`updated_by`), aur woh ab bhi us room ka owner/admin ho

### Success sample

```json
{
  "status": "success",
  "message": "PK opponents",
  "data": {
    "room_id": "6",
    "country": "PAKISTAN",
    "count": 1,
    "duration_options": [300, 600, 900],
    "opponents": [
      {
        "user_id": "900",
        "display_id": "90027931",
        "uid": "90027931",
        "name": "ali",
        "owner_name": "ali",
        "user_name": "ali",
        "username": "ali",
        "profile_url": "https://swanstarvoice.online/uploads/profiles/....",
        "room_id": "6",
        "pk_enabled": true,
        "country": "PAKISTAN"
      }
    ]
  }
}
```

### Opponent object — fields for UI

| Field | Use |
|-------|-----|
| `user_id` | Internal id — invite / API calls |
| `display_id` / `uid` | Public ID UI pe |
| `name` / `owner_name` / `user_name` | Display name (same person) |
| `profile_url` | Us user ki DP |
| `room_id` | Target room for invite |

**Mat dikhao as person:** room title / room profile. Backend person fields user profile se aate hain.

---

## 6. Invite / Accept / Reject

### 6.1 `invite_pk`

```json
{
  "action": "invite_pk",
  "user_id": 900,
  "room_id": 6,
  "target_user_id": 12345,
  "target_room_id": 99,
  "duration_seconds": 300
}
```

**Checks:**
- Dono rooms pe PK enabled
- Same country (jab dono known hon)
- Koi room pehle se PK/invite busy na ho
- Caller owner/admin of own room

**Socket `pk:invite` / `pk:status` — alag payload per room (same object dono ko mat bhejo):**

**Inviter room** (`role: "inviter"`):

```json
{
  "incoming": false,
  "can_accept": false,
  "role": "inviter",
  "from_room_id": 6,
  "target_room_id": 99,
  "invite_id": 55,
  "session_id": 55,
  "invite_remaining_seconds": 30,
  "status": "invited",
  "badge_label": "PK Invite Sent"
}
```

**Invitee room** (`role: "invitee"`):

```json
{
  "incoming": true,
  "can_accept": true,
  "role": "invitee",
  "from_room_id": 6,
  "target_room_id": 99,
  "invite_id": 55,
  "session_id": 55,
  "invite_remaining_seconds": 30,
  "status": "invited",
  "user_id": "900",
  "display_id": "90027931",
  "user_name": "ali",
  "name": "ali",
  "profile_url": "https://...",
  "inviter": {
    "user_id": "900",
    "display_id": "90027931",
    "user_name": "ali",
    "name": "ali",
    "profile_url": "https://..."
  },
  "badge_label": "PK Invite Incoming"
}
```

`get_pk_status` jab `status=invited` ho → **usi room ke hisaab se** same `incoming` / `role` / inviter fields milte hain.

Status = `invited`. Fight timer **abhi start nahi**.  
`invite_remaining_seconds` ≈ 30.

### 6.2 `accept_pk`

```json
{
  "action": "accept_pk",
  "user_id": 12345,
  "room_id": 99,
  "session_id": 55
}
```

(`invite_id` = `session_id` same.)

**Socket:** `pk:accepted`, `pk:started`, `pk:status`  
Status → `active`, `ends_at` = now + duration.

### 6.3 `reject_pk`

```json
{
  "action": "reject_pk",
  "user_id": 12345,
  "room_id": 99,
  "session_id": 55
}
```

**Socket:** `pk:rejected`, `pk:status`  
Timeout pe: `pk:invite_timeout`.

---

## 7. Start / Stop (single-room ya active fight)

### 7.1 `start_pk`

Bina invite, seedha apni room pe PK start (legacy / single-room).

```json
{
  "action": "start_pk",
  "user_id": 900,
  "room_id": 6,
  "duration_seconds": 300
}
```

### 7.2 `stop_pk`

```json
{
  "action": "stop_pk",
  "user_id": 900,
  "room_id": 6
}
```

Pending invite ho to cancel; active fight ho to end (`end_reason: manual`).

---

## 8. Status / Ranking / Active list

### 8.1 `get_pk_status`

Room join, resume, Fresh Friends backup.

```json
{
  "action": "get_pk_status",
  "room_id": 6
}
```

`data` mein: `pk_enabled`, `pk_active`, `status` (`none` / `invited` / `active` / `ended`), timers, ranking, `duration_options`, sides, etc.

### 8.2 `get_pk_ranking`

```json
{
  "action": "get_pk_ranking",
  "room_id": 6,
  "limit": 50
}
```

Ya `session_id` directly.

**Rank row:**

```json
{
  "rank": 1,
  "user_id": 55,
  "name": "Ali",
  "username": "ali123",
  "profile_url": "https://...",
  "coins_sent": 1200,
  "gift_count": 8,
  "room_id": 6
}
```

### 8.3 `list_active_pks`

Room list / Fresh Friends badges.

```json
{
  "action": "list_active_pks",
  "limit": 50
}
```

Har item: `session_id`, `room_id`, `opponent_room_id`, `pk_active`, `badge`, `badge_label`, `remaining_seconds`, …

---

## 9. Session payload (shared shape)

Invite accept / status / start / stop / sockets — aksar yehi fields:

| Field | Meaning |
|-------|---------|
| `pk_active` | Fight chal raha hai |
| `session_id` / `invite_id` | Same id |
| `room_id` | Receiving / viewing room (status + sockets pe relative) |
| `opponent_room_id` | Dusri room |
| `my_room_score` | **Is room** ka score (receiving room relative) |
| `opponent_room_score` | Dusri side ka score |
| `side_a` | Host/inviter room: `room_id`, `score`, `top3[]`, `ranking[]`, `seats[]` (max 12 occupied mics) |
| `side_b` | Opponent room: same shape |
| `ranking` / `top3` | Har row mein `room_id` — Top 3 side split ke liye |
| `status` | `invited` \| `active` \| `ended` \| … |
| `remaining_seconds` | Fight countdown |
| `invite_remaining_seconds` | Invite countdown |
| `result_display_seconds` | `15` |

**Ranking row:**
```json
{
  "rank": 1,
  "user_id": 55,
  "name": "Ali",
  "coins_sent": 1200,
  "gift_count": 8,
  "room_id": 6
}
```

**Side object:**
```json
{
  "room_id": 6,
  "score": 1200,
  "total_coins": 1200,
  "top3": [ /* ranking rows */ ],
  "ranking": [ /* … */ ],
  "seats": [
    {
      "seat_number": 1,
      "user_id": 55,
      "display_id": "90027931",
      "name": "ali",
      "profile_url": "https://..."
    }
  ]
}
```

`get_pk_status` / `pk:started` / `pk:updated` / `pk:status` sab mein ye fields aati hain.

---

## 10. Room list + Fresh Friends badge fields

Room list APIs room object pe ye attach kar sakti hain:

| Field | Meaning |
|-------|---------|
| `pk_enabled` | Room pe PK mode ON |
| `pk_active` | Fight chal raha |
| `pk_badge` | `"PK"` |
| `pk_badge_label` | `"PK Active"` |
| `pk_remaining_seconds` | Time left |
| `pk_ends_at` | End time |
| `pk_session_id` | Session id |

Fresh Friends: friend ki `room_id` pe same fields / `list_active_pks` match.

---

## 11. WebSocket events (Rooms WS)

Same Rooms WebSocket jahan room list / Fresh Friends live updates aati hain.

| Event | Kab |
|-------|-----|
| `pk:invite` | Invite bheja |
| `pk:accepted` | Accept |
| `pk:rejected` | Reject / cancel |
| `pk:invite_timeout` | ~30s no accept |
| `pk:started` | Fight start |
| `pk:updated` | Gift → score/ranking change |
| `pk:ended` | Fight end |
| `pk:status` | Snapshot / sync |

Payload ≈ session payload + `event`, `room_id`.

**Fresh Friends:**  
`pk:started` / `pk:status` → badge ON  
`pk:ended` → badge OFF  
Full ranking Fresh Friends pe zaroori nahi — room andar dikhao.

---

## 12. Gifts → PK gift bar scores (`pk:updated` / `pk:ended`)

Alag PK gift API nahi. Normal / lucky gift send with **`room_id`**.  
Har gift (kisi bhi PK room mein) → dono rooms pe **`pk:updated`** with **absolute** totals:

| Field | Meaning |
|-------|---------|
| `from_room_id` | Inviter room (`side_a`) |
| `target_room_id` | Invitee room (`side_b`) |
| `scores.side_a` / `side_a_score` | From-room **receiver** coins this PK |
| `scores.side_b` / `side_b_score` | Target-room **receiver** coins this PK |
| `side_a` / `side_b` | `{ room_id, score, name, profile_url, display_id, country, top3, seats }` |
| `opponent_seats` | = `side_b.seats` (max 12 mics) |
| `ranking` | Top senders; har row mein `room_id` |

**Metric:** receiver coins (`win_coins` / diamonds / lucky receiver share). Totals only increase.  
Late joiner: `get_pk_status` → current totals (not 0).

**Result:** `pk:ended` + `get_pk_status` / `get_pk_ranking` after stop — **same** `scores` as last live bar (do not omit / zero).

### Sample `pk:updated` (after a gift)

```json
{
  "event": "pk:updated",
  "session_id": "1842",
  "status": "active",
  "from_room_id": 111,
  "target_room_id": 222,
  "scores": { "side_a": 21300, "side_b": 0 },
  "side_a_score": 21300,
  "side_b_score": 0,
  "side_a": {
    "room_id": 111,
    "score": 21300,
    "name": "Sara",
    "profile_url": "https://swanstarvoice.online/uploads/…",
    "display_id": "123456",
    "country": "PK",
    "top3": [],
    "seats": []
  },
  "side_b": {
    "room_id": 222,
    "score": 0,
    "name": "Amir Ali",
    "profile_url": "https://swanstarvoice.online/uploads/…",
    "display_id": "654321",
    "country": "PK",
    "top3": [],
    "seats": [],
    "ranking": []
  },
  "opponent_seats": [],
  "ranking": [
    { "rank": 1, "user_id": 99, "name": "Gifter", "coins_sent": 21300, "room_id": 111 }
  ],
  "last_coins_added": 21300,
  "gift_room_id": 111,
  "score_metric": "receiver_coins"
}
```

### Sample `pk:ended` (same finals — do not show 0–0)

```json
{
  "event": "pk:ended",
  "session_id": "1842",
  "status": "ended",
  "from_room_id": 111,
  "target_room_id": 222,
  "scores": { "side_a": 21300, "side_b": 0 },
  "side_a_score": 21300,
  "side_b_score": 0,
  "side_a": {
    "room_id": 111,
    "score": 21300,
    "name": "Sara",
    "profile_url": "https://swanstarvoice.online/uploads/…",
    "display_id": "123456",
    "country": "PK",
    "top3": [ { "rank": 1, "user_id": 99, "name": "Gifter", "coins_sent": 21300, "room_id": 111 } ],
    "seats": []
  },
  "side_b": {
    "room_id": 222,
    "score": 0,
    "name": "Amir Ali",
    "profile_url": "https://swanstarvoice.online/uploads/…",
    "display_id": "654321",
    "country": "PK",
    "top3": [],
    "seats": []
  },
  "opponent_seats": [],
  "ranking": [
    { "rank": 1, "user_id": 99, "name": "Gifter", "coins_sent": 21300, "room_id": 111 }
  ],
  "result_display_seconds": 15
}
```

App: gift patti + result patti **`scores` / `side_a_score` / `side_b_score`** (absolute) se bind karein — `my_room_score` sirf relative helper hai.

---

## 13. Errors (common)

| Case | Typical message / HTTP |
|------|-------------------------|
| Not owner/admin | Only room owner or admin can … → 403 |
| Missing ids | room_id and user_id are required → 400 |
| PK already active | PK already active / Room already in PK → 409 |
| Both must enable | Both rooms must have PK enabled → 400 |
| Country mismatch | Opponent must be same country → 400 |
| Invite gone | Invite not found or expired → 404 |
| No active PK | No active PK on this room → 404 |

---

## 14. Admin

Admin panel: **PK Mode Settings** — sirf duration options (e.g. `5,10,15` minutes).  
Enable / invite / fight app se control hota hai.

---

## 15. Quick copy — all request samples

```json
{"action":"enable_pk","user_id":900,"room_id":6}
```

```json
{"action":"disable_pk","user_id":900,"room_id":6}
```

```json
{"action":"list_pk_opponents","user_id":900,"room_id":6}
```

```json
{"action":"invite_pk","user_id":900,"room_id":6,"target_user_id":12345,"target_room_id":99,"duration_seconds":300}
```

```json
{"action":"accept_pk","user_id":12345,"room_id":99,"session_id":55}
```

```json
{"action":"reject_pk","user_id":12345,"room_id":99,"session_id":55}
```

```json
{"action":"start_pk","user_id":900,"room_id":6,"duration_seconds":300}
```

```json
{"action":"stop_pk","user_id":900,"room_id":6}
```

```json
{"action":"get_pk_status","room_id":6}
```

```json
{"action":"get_pk_ranking","room_id":6,"limit":50}
```

```json
{"action":"list_active_pks","limit":50}
```

---

## 16. Discover endpoint

Browser / GET (no action):

`GET https://swanstarvoice.online/pk_mode_api.php`

→ actions list + socket event names (JSON).

---

**Questions / live:** `https://swanstarvoice.online/pk_mode_api.php`  
**This doc:** `https://swanstarvoice.online/PK_MODE_APP_API.md` (deploy ke baad)
