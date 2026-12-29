# Swan Star Config Setup

Temporary identity: **Swan Star** / `swanstar` / `swanstarvoice.online`. Update these values when the final name is chosen.

## Required local files (never commit)

1. Copy `public/config.example.php` to `public/config.php` and set DB credentials plus `API_TOKEN`.
2. Copy `public/livekit_local_config.example.php` to `public/livekit_local_config.php` **or** export `LIVEKIT_*` env vars.
3. Copy `public/email_config.php` values via `SMTP_*` env vars. Do not reuse another app's mailbox password.
4. Place `public/firebase_service_account.json` and create `public/fcm_config.php` from `public/fcm_config.sample.php`.
5. Place `public/google_play_service_account.json` for Play Billing.
6. Copy provider examples to local files:
   - `server/hiveplay/config.example.php` → `server/hiveplay/config.local.php`
   - `server/fahswe/config.example.php` → `server/fahswe/config.local.php`
   - `server/wavegames/wavegames_config.example.php` → `server/wavegames/wavegames_config.local.php`
   - `server/leadercc/leadercc_config.example.php` → `server/leadercc/leadercc_config.local.php`
7. Set Zego credentials in admin `app_settings` (`zego_app_id`, `zego_server_secret`). Code fallbacks are empty on purpose.

## Environment

See `.env.example`. WebSocket workers read `DB_*`, `APP_CODE`, `APP_BASE_URL`, and `*_WS_PORT`.

## Kill switch

Disabled for this clone. `public/.user.ini` does not prepend `backend_gate.php`. Do not point this app at another product's gist.
