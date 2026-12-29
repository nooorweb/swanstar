# Firebase Push Notifications (FCM) Setup

## 1. Database

Run once:

```bash
mysql -u root -p swanstar_api < public/fcm_setup_schema.sql
```

This adds `fcm_token` column to `users` table.

## 2. Firebase / FCM config

1. In [Firebase Console](https://console.firebase.google.com/) → your project → **Project settings** → **Cloud Messaging**.
2. Copy the **Server key** (Legacy).
3. Copy `fcm_config.sample.php` to `fcm_config.php` and set the key:

```php
define('FCM_SERVER_KEY', 'YOUR_SERVER_KEY_HERE');
```

Do not commit `fcm_config.php` (add to .gitignore if needed).

## 3. App: FCM token on login

**Login API** (`login.php`) accepts an optional `fcm_token` in the same POST as login.

- **Normal login:** POST `identifier`, `password`, and optionally `fcm_token`.
- **Google login:** POST `google_id`, `name`, `email`, and optionally `fcm_token`.

If `fcm_token` is sent with a successful login, it is saved to `users.fcm_token` automatically. No separate API call needed.

**Optional:** For refreshing the token without re-login (e.g. when Firebase renews the token), you can still call **POST** `save_fcm_token.php` with `user_id` and `fcm_token`. To clear on logout, call it with `fcm_token: ""`.

## 4. Send push from backend

**POST** `https://yoursite.com/send_push_notification.php`

- **Headers:** `Authorization: Bearer YOUR_API_TOKEN` (same as main API token).
- **JSON body:**
  - `user_id` (int) – target user
  - `title` (string) – notification title
  - `body` (string) – notification body
  - `data` (object, optional) – custom key-value payload for the app

Example:

```json
{
  "user_id": 12345,
  "title": "New message",
  "body": "You have a new gift!",
  "data": { "type": "gift", "id": "99" }
}
```

## 5. From PHP code (e.g. after a gift)

```php
include_once __DIR__ . '/fcm_config.php';  // if not already loaded
include_once __DIR__ . '/fcm_send_helper.php';

$result = send_fcm_to_user($conn, $user_id, 'Title', 'Body', ['key' => 'value']);
if ($result['sent']) {
    // notification sent
}
```

## Files

| File | Purpose |
|------|--------|
| `fcm_setup_schema.sql` | Adds `fcm_token` to `users` |
| `fcm_config.sample.php` | Sample config; copy to `fcm_config.php` and set key |
| `fcm_send_helper.php` | `send_fcm_to_token()`, `send_fcm_to_user()` |
| `save_fcm_token.php` | API to save/update token for a user |
| `send_push_notification.php` | API to send push to a user by `user_id` |
