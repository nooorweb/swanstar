# Admin Verification Tick API — Sukoon Integration Doc

**App:** Swan Star  
**Status:** Live (Aug 2026)  
**Base URL:** `https://swanstarvoice.online`

---

## Overview

Admin can grant or remove a **verified tick (blue tick)** on any user. The backend stores `users.is_verified` and exposes it on profile, login, room list, and voice-room seat payloads. Flutter shows/hides the tick based on this field.

### Requirements vs implementation

| Requirement | Status |
|-------------|--------|
| Admin verifies user → tick appears | ✅ `verify_user` |
| Admin unverifies → tick disappears | ✅ `unverify_user` |
| DB field `is_verified: true/false` | ✅ `users.is_verified` |
| Tick on profile / username / voice room | ✅ APIs return `is_verified` (Flutter UI) |
| Admin Panel Verify / Unverify controls | ✅ User Verification page |
| Backend ↔ app sync | ✅ All main user APIs |

---

## Flow diagram

```
Admin Panel → User Verification
        │
        ├── Verify user
        │        └── UPDATE users SET is_verified=1, verified_at=NOW(), verified_by=admin_id
        │
        └── Unverify user
                 └── UPDATE users SET is_verified=0, verified_at=NULL, verified_by=NULL
        │
        ▼
Mobile reads is_verified from:
  • login.php
  • get_user_details.php
  • get_rooms.php / get_all_rooms.php (host)
  • seat list / seat WebSocket (:8083)
        │
        ▼
Flutter: is_verified == 1 → show blue tick
         is_verified == 0 → hide tick
```

---

## Database

**Table:** `users`

| Column | Type | Description |
|--------|------|-------------|
| `is_verified` | TINYINT(1) | `1` = verified tick ON, `0` = OFF |
| `verified_at` | DATETIME NULL | When admin verified |
| `verified_by` | INT NULL | Admin id who verified |

Schema is auto-created on first API call via `user_verification_helper.php`.

---

## Field contract (Flutter)

Use this everywhere you show a user name or avatar:

```json
{
  "is_verified": 1
}
```

| Value | Meaning | UI |
|-------|---------|-----|
| `1` | Verified | Show blue tick |
| `0` | Not verified | Hide tick |

Also accepts boolean `true`/`false` on write; API responses always use `0` or `1`.

---

## 1. Admin API

**Endpoint:** `POST https://swanstarvoice.online/admin_user_verification_api.php`  
**Content-Type:** `application/x-www-form-urlencoded` or form POST  
**Docs (GET):** `GET https://swanstarvoice.online/admin_user_verification_api.php` (no `action`)

**Write actions** require `admin_id` of a platform admin (`admins.role = 'admin'`).

### 1.1 List users

| Field | Required | Notes |
|-------|----------|-------|
| `action` | Yes | `get_all_users` |
| `search` | No | Username, name, email, or numeric user id |
| `limit` | No | Default `50`, max `200` |
| `offset` | No | Default `0` |
| `verification_filter` | No | `all` \| `verified` \| `unverified` |

**Example request**

```
POST /admin_user_verification_api.php
action=get_all_users&search=ali&verification_filter=unverified&limit=50&offset=0
```

**Success response**

```json
{
  "status": "success",
  "message": "Users loaded",
  "data": {
    "users": [
      {
        "user_id": 90086022,
        "username": "ali_khan",
        "name": "Ali Khan",
        "email": "ali@example.com",
        "profile_url": "uploads/...",
        "is_verified": 0,
        "verified_at": null,
        "verified_by": null
      }
    ],
    "total": 120,
    "limit": 50,
    "offset": 0
  }
}
```

### 1.2 Get one user status

| Field | Required |
|-------|----------|
| `action` | `get_verification_status` |
| `target_user_id` | Yes |

**Success response**

```json
{
  "status": "success",
  "message": "Verification status",
  "data": {
    "ok": true,
    "user_id": 90086022,
    "username": "ali_khan",
    "name": "Ali Khan",
    "email": "ali@example.com",
    "is_verified": 1,
    "verified_at": "2026-08-09 17:30:00",
    "verified_by": 1
  }
}
```

### 1.3 Verify user

| Field | Required |
|-------|----------|
| `action` | `verify_user` |
| `admin_id` | Yes |
| `target_user_id` | Yes |

**Success response**

```json
{
  "status": "success",
  "message": "User verified successfully",
  "data": {
    "ok": true,
    "user_id": 90086022,
    "is_verified": 1,
    "verified_at": "2026-08-09 17:30:00",
    "verified_by": 1
  }
}
```

### 1.4 Unverify user

| Field | Required |
|-------|----------|
| `action` | `unverify_user` |
| `admin_id` | Yes |
| `target_user_id` | Yes |

**Success response**

```json
{
  "status": "success",
  "message": "User unverified successfully",
  "data": {
    "ok": true,
    "user_id": 90086022,
    "is_verified": 0,
    "verified_at": null,
    "verified_by": null
  }
}
```

### 1.5 Set verification (generic)

| Field | Required |
|-------|----------|
| `action` | `set_verification` |
| `admin_id` | Yes |
| `target_user_id` | Yes |
| `is_verified` | Yes | `0` or `1` |

---

## 2. Admin Panel (web)

| Item | Value |
|------|-------|
| URL | `https://swanstarvoice.online/admin/src/pages/profile/user_verification.php` |
| Menu | Sidebar → **User Verification** |
| Permission | `user_management` |

Actions: search users, filter verified/unverified, **Verify** / **Unverify** buttons.

---

## 3. Mobile / Flutter APIs

All return `is_verified` as `0` or `1`.

### 3.1 Login

**POST** `https://swanstarvoice.online/login.php`

```json
{
  "status": "success",
  "user": {
    "id": 90086022,
    "username": "ali_khan",
    "name": "Ali Khan",
    "is_verified": 1
  }
}
```

Store `is_verified` in local user model after login.

### 3.2 User profile

**GET/POST** `https://swanstarvoice.online/get_user_details.php?user_id=90086022`

```json
{
  "status": "success",
  "user": {
    "id": 90086022,
    "username": "ali_khan",
    "name": "Ali Khan",
    "is_verified": 1
  }
}
```

### 3.3 Room list (host tick)

**GET** `https://swanstarvoice.online/get_rooms.php?user_id=90086022&nocache=1`

Each room in `rooms[]` includes host `is_verified`:

```json
{
  "status": "success",
  "rooms": [
    {
      "id": 6,
      "creator_name": "Ali Khan",
      "is_verified": 1
    }
  ]
}
```

Same field on `get_all_rooms.php` → `data.rooms[].is_verified`.

### 3.4 Voice room — seats (WebSocket :8083)

Seat WebSocket and HTTP seat APIs include `is_verified` on occupied seats:

```json
{
  "event": "seats:update",
  "data": {
    "seats": [
      {
        "seat_number": 1,
        "is_occupied": true,
        "user_id": 90086022,
        "username": "ali_khan",
        "user_name": "Ali Khan",
        "is_verified": 1
      }
    ]
  }
}
```

**HTTP seat API:** `Room_Seats_Management_API.php` (via `room_seat_fetch_room_payload`) — same `is_verified` on each seat row.

---

## 4. Flutter integration checklist

1. Add `int isVerified` (or `bool`) to `UserModel` from JSON key `is_verified`.
2. After login / profile fetch, read `is_verified`.
3. Show tick widget when `isVerified == 1`:
   - Profile screen (avatar / name)
   - Username labels
   - Room list host row
   - Seat/mic tiles in voice room
4. On profile refresh (`get_user_details`), update tick if admin changed status.
5. Optional: poll or refresh room/seat list when returning to room screen.

**Example (Dart)**

```dart
bool get showVerifiedTick =>
    user.isVerified == 1 || user.isVerified == true;
```

---

## 5. Backend files reference

| File | Role |
|------|------|
| `public/user_verification_helper.php` | Schema, get/set, admin list |
| `public/admin_user_verification_api.php` | Admin REST API |
| `public/admin/src/pages/profile/user_verification.php` | Admin UI |
| `public/login.php` | Login response |
| `public/get_user_details.php` | Profile |
| `public/get_rooms.php` | Room list host |
| `public/get_all_rooms.php` | Room list alt |
| `public/seat_websocket.php` | Voice room seats WS |
| `public/room_seat_switch_helper.php` | HTTP seat payload |

---

## 6. Error codes (admin API)

| HTTP | Meaning |
|------|---------|
| `400` | Missing/invalid `action` or `target_user_id` |
| `401` | Invalid or missing `admin_id` on write actions |
| `404` | User not found (`get_verification_status`) |

---

## 7. Test commands

**List API docs**

```bash
curl -sk "https://swanstarvoice.online/admin_user_verification_api.php"
```

**Check user status**

```bash
curl -sk -X POST "https://swanstarvoice.online/admin_user_verification_api.php" \
  -d "action=get_verification_status&target_user_id=90086022"
```

**Verify user (replace admin_id)**

```bash
curl -sk -X POST "https://swanstarvoice.online/admin_user_verification_api.php" \
  -d "action=verify_user&admin_id=1&target_user_id=90086022"
```

**Mobile profile**

```bash
curl -sk "https://swanstarvoice.online/get_user_details.php?user_id=90086022&nocache=1"
```

---

## 8. Notes

- Verification is **admin-only**; users cannot self-verify.
- Unverify immediately sets `is_verified=0`; app should hide tick on next API/WS refresh.
- User profile cache is busted on verify/unverify (`user_info:` cache prefix).
- This is separate from `user_tags` / email OTP verification.
