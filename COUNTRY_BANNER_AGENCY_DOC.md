# Country-Based Banner & Agency Management — API Doc

**App:** Swan Star (aur same backend wale apps)  
**Base URL:** `https://swanstarvoice.online`  
**Last updated:** Aug 2026

---

## Summary (Roman Urdu)

- Har banner / agency par **Location (Country)** set hoti hai.
- **`Global`** = sab users / hosts ko dikhega.
- **Country name** (e.g. `Pakistan`) = sirf us country ke users ko + **Global** items bhi hamesha dikhenge.
- Host registration par `country` save hoti hai (`users.country`).
- Host ko agencies list karte waqt sirf **apni country + Global** agencies milengi.

---

## Visibility Rules

| Location value | Kaun dekhega? |
|----------------|---------------|
| `Global` (ya empty) | Sab countries |
| `Pakistan` | Pakistan users + Global |
| `India` | India users + Global |

**Important:** Registration, banner, aur agency mein country **same spelling** use karo (e.g. hamesha `Pakistan`, kabhi `pakistan` kabhi `PAK` nahi).

---

## Response Fields (common)

| Field | Type | Meaning |
|-------|------|---------|
| `country` | string | DB value — `Global` ya country name |
| `location` | string | Same as `country` (mobile-friendly alias) |
| `visibility` | string | `global` ya `country` |

---

# 1. Home Screen Banners

Do alag systems hain:

| System | Table | Mobile API | Admin page |
|--------|-------|------------|------------|
| **App Banners** | `banners` | `get_user_banners.php` | Admin → Banners |
| **Home Slider** | `home_banners` | `get_home_banners.php` | Admin → Home Screen Slider |

---

## 1.1 App Banners — `get_user_banners.php`

Staff forms, payment links, promo banners, etc.

### Request

```
GET /get_user_banners.php
GET /get_user_banners.php?user_id=90039504
GET /get_user_banners.php?country=Pakistan
GET /get_user_banners.php?location=Pakistan
GET /get_user_banners.php?user_id=90039504&nocache=1
```

| Param | Required | Description |
|-------|----------|-------------|
| `user_id` | Optional | User ki `users.country` se auto-filter |
| `country` / `location` | Optional | Direct country filter |
| `nocache` | Optional | `1` = cache skip |

**Filter logic:** Agar `user_id` ya `country` diya ho → `Global` + matching country banners.  
Agar kuch na ho → saari banners (admin/testing).

Token **nahi** chahiye.

### Success response

```json
{
  "status": "success",
  "message": "Banners found",
  "total": 1,
  "banners": [
    {
      "id": 2,
      "country": "Global",
      "location": "Global",
      "visibility": "global",
      "image_path": "https://swanstarvoice.online/admin/src/assets/banners/xxx.jpg",
      "redirect_url": "https://example.com/page"
    }
  ]
}
```

### Empty

```json
{
  "status": "error",
  "message": "No banners found."
}
```

---

## 1.2 Home Slider — `get_home_banners.php`

Home screen carousel images.

### Request

```
GET /get_home_banners.php
GET /get_home_banners.php?user_id=90039504
GET /get_home_banners.php?country=Pakistan
GET /get_home_banners.php?nocache=1
```

**Alias:** `/home_banner.php`

| Param | Required | Description |
|-------|----------|-------------|
| `user_id` | Optional | `users.country` resolve karke filter |
| `country` | Optional | Direct filter |
| `nocache` | Optional | Cache skip |

### Success response

```json
{
  "status": "success",
  "message": "Home banners loaded",
  "total": 2,
  "banners": [
    {
      "id": 1,
      "country": "Global",
      "location": "Global",
      "visibility": "global",
      "image_url": "https://swanstarvoice.online/admin/src/assets/banners/slide1.png",
      "image_path": "https://swanstarvoice.online/admin/src/assets/banners/slide1.png",
      "redirect_url": "",
      "link": "",
      "created_at": "2026-08-01 12:00:00"
    }
  ],
  "data": {
    "banners": [],
    "images": ["https://..."],
    "slider": ["https://..."]
  }
}
```

### Flutter (slider URLs)

```dart
final slider = (json['data']?['slider'] as List?)?.cast<String>() ?? [];
```

---

## 1.3 Admin — Banner upload (token required)

**Token:** `Authorization: Bearer <CHANGE_ME>`

### App Banner

| Action | Endpoint | Fields |
|--------|----------|--------|
| Add | `POST /add_home_banner.php` | `country` or `location`, `image` (file), `redirect_url` (optional) |
| Edit | `POST /edit_home_banner.php` | `id`, `country`, optional `image`, `redirect_url` |
| Delete | `POST /delete_home_banner.php` | `id` |

**Location values:** `Global` ya country name (`Pakistan`, `India`, …)

### Home Slider

| Action | Endpoint | Fields |
|--------|----------|--------|
| Upload | `POST /add_home_slider_banner.php` | `image` (file), `country` or `location` (default: `Global`), `redirect_url` (optional) |
| Replace image | `POST /edit_home_slider_banner.php` | `id`, `image` (file) |
| Delete | `POST /delete_home_slider_banner.php` | `id` |

**Admin UI:** Banners → Home Screen Slider → upload modal mein **Location (Country)** field.

---

# 2. Agency Management

## 2.1 Database

Table: `agencies`

| Column | Type | Default | Notes |
|--------|------|---------|-------|
| `country` | VARCHAR(100) | `Global` | Auto-added on first API hit |

---

## 2.2 Host / Mobile listing — `get_all_agencies.php`

Host registration ya join flow mein yeh API use karo.

### Request

```
GET /get_all_agencies.php?user_id=90039504
GET /get_all_agencies.php?country=Pakistan
POST /get_all_agencies.php  (JSON or form: user_id, country)
```

| Param | Required | Description |
|-------|----------|-------------|
| `user_id` | Recommended | Host ki country `users` table se resolve |
| `country` / `location` | Optional | Direct filter (agar `user_id` na ho) |

**Filter:** Sirf `Global` + user ki country wali agencies.

Token **nahi** chahiye.

### Success response

```json
{
  "status": "success",
  "total_agencies": 3,
  "agencies": [
    {
      "id": 7,
      "agency_name": "My Agency",
      "agency_code": "28085660",
      "country": "Pakistan",
      "location": "Pakistan",
      "visibility": "country",
      "owner_id": 90039504,
      "owner_name": "host_user",
      "owner_email": "host@example.com",
      "created_at": "2026-08-01 10:00:00"
    }
  ],
  "filter": {
    "country": "Pakistan",
    "user_id": "90039504"
  }
}
```

---

## 2.3 Full agency API — `agency_manager.php`

**Method:** `POST`  
**Content-Type:** `application/x-www-form-urlencoded` or `multipart/form-data`

### Create agency (admin)

```
action=create
user_id=90039504
agency_name=Star Agency
country=Pakistan
```

| Field | Required | Notes |
|-------|----------|-------|
| `action` | Yes | `create` |
| `user_id` | Yes | Owner user ID |
| `agency_name` | Yes | |
| `country` / `location` | No | Default: owner ki country; warna `Global` |
| `agency_logo` | No | File upload |

### Update agency

```
action=update
agency_id=7
user_id=90039504
agency_name=New Name
country=Global
```

### List for host (filtered)

```
action=get_all
filter_for_host=1
user_id=90039504
limit=50
offset=0
```

| Field | Description |
|-------|-------------|
| `filter_for_host=1` | Host country filter ON |
| `host_user_id` / `for_user_id` | Alternative user ID fields |
| `country` / `location` | Direct country (optional) |

**Admin panel list** (sab agencies): `action=get_all` **without** `filter_for_host` → no country filter.

### Response (get_all)

```json
{
  "status": "success",
  "message": "Agencies retrieved successfully",
  "data": {
    "total_agencies": 10,
    "agencies": [
      {
        "id": 7,
        "agency_name": "Star Agency",
        "agency_code": "12345678",
        "country": "Pakistan",
        "location": "Pakistan",
        "visibility": "country",
        "user_id": 90039504,
        "owner_username": "host_user",
        "member_count": 5
      }
    ],
    "filter": {
      "country": "Pakistan",
      "filter_for_host": true
    }
  }
}
```

---

## 2.4 WebSocket — `agency_websockets.php`

Action: `get_all_agencies`

```json
{
  "action": "get_all_agencies",
  "user_id": 90039504,
  "filter_for_host": 1,
  "limit": 50,
  "offset": 0
}
```

Same country filter logic as HTTP API.

---

## 2.5 Admin UI

**Path:** Admin → Agencies → Agency Management (`AgencyManagment.php`)

- Create form: **Location (Country)** field
- Edit modal: country update
- Agency card par location dikhti hai

---

# 3. Host Registration

**Endpoint:** `POST /register.php`  
**Auth:** `Authorization: Bearer <CHANGE_ME>`

### Request (relevant fields)

```json
{
  "email": "host@example.com",
  "name": "Host Name",
  "country": "Pakistan",
  "host": 1
}
```

`country` → `users.country` mein save hoti hai.

### Success (extra fields)

```json
{
  "status": "success",
  "message": "User registered successfully",
  "user": {
    "id": 90039504,
    "country": "Pakistan",
    "host": 1
  },
  "country_saved": true,
  "agency_visibility": {
    "note": "Hosts see Global agencies plus agencies matching their registered country.",
    "country": "Pakistan",
    "agencies_api": "get_all_agencies.php?user_id={user_id}"
  }
}
```

### Host flow (recommended)

1. `register.php` → `country` bhejo  
2. Agencies load: `GET get_all_agencies.php?user_id={new_user_id}`  
3. User sirf apni country + Global agencies dekhega  

---

# 4. Flutter Integration Checklist

### Banners (home)

```dart
// Option A: user_id se auto country
final url = '$base/get_home_banners.php?user_id=$userId';

// Option B: direct country
final url = '$base/get_user_banners.php?country=$userCountry';
```

### Agencies (host join)

```dart
final url = '$base/get_all_agencies.php?user_id=$userId';
```

### After registration

```dart
final country = registerResponse['user']['country'];
// Store locally; use same string for banner/agency calls if needed
```

---

# 5. Helper Files (backend)

| File | Role |
|------|------|
| `country_visibility_helper.php` | Global vs country filter logic |
| `agency_country_helper.php` | `agencies.country` schema + row format |
| `home_banner_helpers.php` | Slider fetch + location fields |
| `banner_redirect_helper.php` | Banner URL normalize + `location` on rows |

---

# 6. Quick Test (cURL)

```bash
# Banners for Pakistan user
curl "https://swanstarvoice.online/get_user_banners.php?user_id=90039504&nocache=1"

# Home slider
curl "https://swanstarvoice.online/get_home_banners.php?user_id=90039504&nocache=1"

# Agencies for host
curl "https://swanstarvoice.online/get_all_agencies.php?user_id=90039504"

# Agency manager (host filter)
curl -X POST "https://swanstarvoice.online/agency_manager.php" \
  -d "action=get_all&filter_for_host=1&user_id=90039504"
```

---

# 7. Admin Location Cheat Sheet

| Feature | Global | Country-specific |
|---------|--------|------------------|
| App Banner | `country=Global` | `country=Pakistan` |
| Home Slider | `country=Global` | `country=Pakistan` |
| Agency | `country=Global` | `country=Pakistan` |

**Rule:** Global items **hamesha** sab ko dikhte hain. Country-specific items sirf matching users ko.

---

## Support

Agar banner/agency nahi dikh raha:

1. User ki `country` registration mein save hai? → `get_user_info.php?user_id=X`
2. Banner/agency ki `location` sahi spelling hai?
3. Test with `nocache=1` on banner APIs
4. Admin panel se item ki Location check karo

---

# 8. Agency & Host Animated SVGA Badges / Tags

Swan Star and Sukoon Star support high-definition animated SVGA identity badges and title tags for Agency Owners and contracted Hosts.

### 8.1 Asset Inventory

| Asset Name | Canonical Path | Dimensions | Type | Assigned To | UI Display |
|---|---|---|---|---|---|
| `agency_tag.svga` | `assets/agency/agency_tag.svga` | 310 × 110 | Horizontal Tag | Agency Owner | Next to username in profile, floating user card, and room chat prefix |
| `agency_badge.svga` | `assets/agency/agency_badge.svga` | 440 × 440 | Round Medallion | Agency Owner | Profile Badges/Honor wall & Agency Centre header |
| `host_tag.svga` | `assets/agency/host_tag.svga` | 413 × 413 | Round Medallion | Contracted Host | Profile Badges, mic seat avatar corner, & Agency member list |

### 8.2 API Integration (`get_user_details.php`)

`GET /get_user_details.php?user_id=12345` automatically returns:

```json
{
  "status": "success",
  "user": {
    "agency_badges": {
      "is_agency_owner": true,
      "is_agency_host": false,
      "agency_tag_url": "https://swanstarvoice.online/assets/agency/agency_tag.svga",
      "agency_badge_url": "https://swanstarvoice.online/assets/agency/agency_badge.svga",
      "host_tag_url": null,
      "host_badge_url": null
    },
    "tag_items": [
      {
        "tag_name": "Agency",
        "tag_type": "agency_tag",
        "image_url": "https://swanstarvoice.online/assets/agency/agency_tag.svga",
        "tag_image": "https://swanstarvoice.online/assets/agency/agency_tag.svga",
        "badge_url": "https://swanstarvoice.online/assets/agency/agency_badge.svga",
        "is_svga": true
      }
    ]
  }
}
```

### 8.3 Automatic Assignment Rules
- **Agency Owner**: When a user owns an agency (`agencies.user_id = user_id`), they automatically receive the Agency Tag & Badge.
- **Agency Host**: When a user is accepted into an agency (`agency_members`), they automatically receive `host_tag_url`.
- **Revocation**: Removing a host from an agency automatically revokes their host tag without manual database edits.

