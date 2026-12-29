# Swan Star

Voice chat backend for [swanstarvoice.online](https://swanstarvoice.online/). Procedural PHP 8.3 APIs, Admin Panel, Dashboard, LiveKit Voice, and Ratchet realtime WebSockets.

This repository is the standalone **Swan Star** backend (cloned from BigStar architecture). Production secrets, Firebase keys, Resend keys, and `public/uploads/` are excluded from Git.

---

## Deployment Status (As of 2026-12-29)

### ✅ Completed Work
- **VPS Provisioning & Firewall (`64.227.176.112`):** Fresh Ubuntu 24.04.5 LTS (8 vCPU, 15 GB RAM, 464 GB SSD) configured with Nginx, PHP 8.3 (`php8.3-fpm` + extensions, 64M upload limit), MySQL 8.0, Node.js 20 LTS, Composer, Certbot, `ffmpeg`, and UFW (`22/tcp`, `80/tcp`, `443/tcp`, `7881/tcp`, `50000:60000/udp`).
- **Passwordless SSH & Local Tooling:** SSH key installed on `root@64.227.176.112`; local PowerShell helpers (`scripts/ssh.ps1`, `scripts/db.ps1`, `scripts/deploy.ps1`, `scripts/ship.ps1`, `scripts/qa_check.ps1`) and `AGENTS.md` wired to `swanstar` (`swanstar_api`, `/var/www/swanstar`). Credentials stored locally in gitignored `deploy/credentials.local.txt`.
- **Database (`swanstar_api`):** Created `swanstar_api` (`utf8mb4_unicode_ci`) and dedicated MySQL user `swanstar`, executed the 37-step SQL & PHP migration sequence (**158 tables**), and rotated the seeded `admin` password.
- **Core Backend & Dependencies:** Deployed core backend to `/var/www/swanstar`, installed Composer (`root` & `public/`) and npm (`server/livekit-music-bot` & `realtime-gateway`) dependencies, configured `public/config.php`, `public/config.local.php`, and `public/fcm_config.php`, and removed the 19 public debug/backup scripts.
- **HTTPS / WSS SSL (Let's Encrypt):** Issued and active for `https://swanstarvoice.online`, `https://www.swanstarvoice.online`, and `https://livekit.swanstarvoice.online`.
- **All 8 Realtime WebSockets (`swanstar-websockets.service`):** Active and listening on ports `58079, 58083, 58084, 58085, 58087, 58088, 58098, 59094` behind Nginx `/ws/*` proxies.
- **LiveKit Voice & Music Bot:** Self-hosted `livekit-server` (`v1.14.1`) active on `wss://livekit.swanstarvoice.online` (`public/livekit_local_config.php` wired), plus `swanstar-music-bot.service` active on `127.0.0.1:58110`.
- **Scheduled Jobs:** Installed `/etc/cron.d/swanstar` and enabled `swanstar-cosmetic-expiry.timer`.
- **Admin Panel Static Assets & Version API:** Uploaded `public/admin/src/assets/` (`https://swanstarvoice.online/admin/login/` returns `200 OK`) and updated `app_version_api.php` / `app_settings` to return **Swan Star** and `https://swanstarvoice.online/apk/`.
- **Codebase Rebrand & Server Sync:** Replaced remaining `New App` / `newapp` identity strings across `public/`, `public/admin/`, `public/dashboard/`, `public/api-h5/`, `public/apk/`, `server/`, `realtime-gateway/`, `ops/`, and project docs, then deployed to `/var/www/swanstar` without overwriting server `config.php`, `config.local.php`, `fcm_config.php`, or `livekit_local_config.php`. LiveKit rooms default to `swanstar_room_*`. Historical incident records were left unchanged.
- **Public Static Assets:** Uploaded `public/assets/` (117 MB: `agency`, `agency_pk`, `coins_seller`, `game-king`, `games`, `official_ranking`, `recharge`, `weekly_stars`) to `/var/www/swanstar/public/assets/` owned by `www-data`.
- **Mall & Gift Catalogs:** Uploaded `public/uploads/` (531 MB) and seeded `gifts` (69, including 16 lucky), `mall_items` (50), and stickers (81). Catalog seeders were then moved out of the web root to `/var/www/swanstar/tools/`.

### ⏳ Remaining Work
1. **Client-Provided Third-Party Keys (when ready):**
   - **Firebase:** Upload `public/firebase_service_account.json` and set `FCM_SERVER_KEY` in `public/fcm_config.php` (push notifications & phone auth).
   - **Email OTP (Resend):** Configure `public/email_config.php` with a Resend API key and verified `swanstarvoice.online` DNS records. SMTP password is still `<CHANGE_ME>`.
   - **Android Package & Play IAP:** Replace the placeholder `com.company.swanstar` with the final Android package name and upload `public/google_play_service_account.json`.
   - **Optional Modules:** Configure ZegoCloud (`zego_app_id`, `zego_server_secret` in Admin Settings) and any enabled game provider `config.local.php` files (SUD, Fahswe, HivePlay, LeaderCC, WaveGames).

---

## Layout

| Path | Purpose |
|---|---|
| `public/` | Web root, REST APIs, Admin Panel (`/admin/`), Dashboard (`/dashboard/`), WebSocket workers |
| `public/shaheen_api_full_schema.sql` | Base schema imported into `swanstar_api` (plus 37-step migration sequence in `NEW_APP_SETUP.md`) |
| `server/` | Game provider integrations (`fahswe`, `hiveplay`, `leadercc`, `wavegames`) and `livekit-music-bot` |
| `realtime-gateway/` | Additive Node.js realtime gateway |
| `ops/` | Scheduled cron definitions (`swanstar.cron`, `swanstar-weekly-rewards.cron`, `swanstar-customer-service-reminders.cron`), `systemd/livekit-server.service`, `nginx/livekit-swanstar.conf`, and `livekit.yaml.example` |
| `deploy/credentials.local.txt` | Gitignored local copy of server, DB, LiveKit, and Admin credentials |

## Production Server

| Setting | Value |
|---|---|
| App Name / Slug | `Swan Star` / `swanstar` |
| Domain | `https://swanstarvoice.online` (`www.swanstarvoice.online`) |
| LiveKit Voice Server | `wss://livekit.swanstarvoice.online` (self-hosted LiveKit `v1.14.1`, room prefix `swanstar_room_*`) |
| Admin Panel | `https://swanstarvoice.online/admin/login/` |
| Dashboard | `https://swanstarvoice.online/dashboard/` |
| VPS Host | `64.227.176.112` (Ubuntu 24.04.5 LTS, 8 vCPU, 15 GB RAM, 464 GB SSD) |
| App / Web Root | `/var/www/swanstar` / `/var/www/swanstar/public` |
| Backups Root | `/var/www/swanstar_backups` |
| Database / User | MySQL 8.0 — `swanstar_api` (`utf8mb4_unicode_ci`) / `swanstar` |
| Runtime | Nginx + PHP 8.3 (`php8.3-fpm`) + Node.js 20 LTS |
| WebSocket Service | `swanstar-websockets.service` (`public/run_websockets.sh`) |
| Music Bot Service | `swanstar-music-bot.service` (`127.0.0.1:58110`) |
| LiveKit Service | `livekit-server.service` (`127.0.0.1:7880`, RTC `7881/tcp`, UDP `50000:60000`) |
| Cron Jobs | `/etc/cron.d/swanstar` + `swanstar-cosmetic-expiry.timer` |

## WebSocket & Realtime Ports

All WebSockets are proxied over HTTPS/WSS through Nginx on `swanstarvoice.online`:

| Internal Port | Public WSS Endpoint | Worker Script |
|---|---|---|
| `58083` | `wss://swanstarvoice.online/ws/seat` *(also `/ws/seats`, `/ws/agency`)* | `seat_websocket.php` |
| `58084` | `wss://swanstarvoice.online/ws/rooms` | `get_all_rooms_websocket.php` |
| `58085` | `wss://swanstarvoice.online/ws/gifts` | `get_all_gifts_websocket.php` |
| `58079` | `wss://swanstarvoice.online/ws/posts` | `posts_websocket.php` |
| `58087` | `wss://swanstarvoice.online/ws/search` | `user_search_websocket.php` |
| `58088` | `wss://swanstarvoice.online/ws/chat` | `User-to-User_Chat_websockets.php` |
| `59094` | `wss://swanstarvoice.online/ws/channel` | `channel_websocket.php` |
| `58098` | `wss://swanstarvoice.online/ws/game-win` | `game_win_websocket.php` |
| `58110` | Internal (`127.0.0.1:58110`) | `server/livekit-music-bot/bot.mjs` |
| `7880` / `7881` | `wss://livekit.swanstarvoice.online` (+ UDP `50000–60000`) | `livekit-server` |

## Key API Endpoints & Modules

| Endpoint | Method | Description |
|---|---|---|
| `create_room.php` | POST | Creates voice room with dynamic mic seats (`max_mic_seats`, default 20) and voice engine. |
| `room_bootstrap.php` | POST | Full snapshot of room, participants, mic seats, and user roles. |
| `get_voice_token.php` | POST | Zego / LiveKit room voice tokens with country and moderation validation. |
| `get_livekit_token.php` | POST | Swan Star LiveKit token generator (`wss://livekit.swanstarvoice.online`). |
| `mark_as_delivered.php` | POST | Real-time message delivery receipt tracking for 1-on-1 chat. |
| `remove_self_from_cp.php` | POST | Dissolves CP relationship and clears partnership records. |
| `get_cp_wall.php` & `get_cp_ranking_live.php` | GET | CP Wall & Live CP rankings. |
| `search_user_rooms.php` | GET | User room lookup by user ID. |
| `app_version_api.php` | GET | Version check returning Swan Star store URL (`https://swanstarvoice.online/apk/`). |
| `agency_user_info_helper.php` | HELPER | Provides `agency_asset_urls()` and `agency_user_info()` with SVGA owner/host badges. |
| `bd_voice_agency_api.php` | POST | Agency backend APIs. |
| `mall_api.php` / `mall_management.php` | GET/POST | Mobile mall shop and Admin Panel mall management. |
| `get_gifts.php` | GET/POST | Mobile and panel gift listings with category filtering and media URLs. |
| `sud_big_eater_bet.php` & `sud_big_eater_service.php` | GET/POST | SUD Big Eater bet hold (`mg_id: 1641330097642704898`) and service lifecycle. |
| `svip_status` / `svip_catalog` / `exchange_svip` | GET/POST | Independent SVIP score ledger (`users.svip_score` & `svip_score_ledger`). |
| `cumulative_recharge.php` & `cumulative_recharge_api.php` | GET/POST | Cumulative Recharge Event (`https://swanstarvoice.online/cumulative_recharge.php`) with SVGA rewards & auto-fulfillment. |
| `withdrawal_system.php` | GET/POST | USDT crypto payouts (TRC20/BEP20) with dynamic company fee recalculation. |

## Core Systems Reference

- **USDT Crypto Payouts:** See [USDT_PAYOUT_SYSTEM_README.md](USDT_PAYOUT_SYSTEM_README.md).
- **SVIP Score System:** See [SVIP_SCORE_SYSTEM_DOC.md](SVIP_SCORE_SYSTEM_DOC.md).
- **SUD Big Eater Bet Hold:** See [SUD_BIG_EATER_BET_HOLD_DOC.md](SUD_BIG_EATER_BET_HOLD_DOC.md).
- **Agency Commission Flow:** See [AGENCY_COMMISSION_FLOW_README.md](AGENCY_COMMISSION_FLOW_README.md).
- **Weekly Room Rewards:** Settled hourly via `/etc/cron.d/swanstar` (`cron_weekly_system.php` with `flock` lock `/var/lock/swanstar-weekly-rewards.lock`, logging to `/var/log/swanstar_weekly_rewards.log`). Credits `floor(weekly gift contribution × 10%)` atomically to `user_coins` and mirrors to `users.gold_coins`.
- **Mall & Gift Catalogs:** Managed via `https://swanstarvoice.online/admin/src/pages/profile/mal.php` and `gifting.php`. `public/uploads/` is gitignored and populated on the server via SFTP or `seed_mall_in_clone_project.php` / `seed_gifts_in_clone_project.php`.

## Local Tooling & Deployment Commands (Windows PowerShell)

```powershell
# Remote shell on Swan Star VPS
powershell -NoProfile -File scripts/ssh.ps1 "uptime"

# Base64-safe MySQL queries against swanstar_api
powershell -NoProfile -File scripts/db.ps1 "SELECT COUNT(*) FROM users;"

# Lint & deploy specific files with automatic remote backup
php -l public/example.php
powershell -NoProfile -File scripts/deploy.ps1 -Files "public/example.php"

# Local Graphify codebase search (run before broad file greps)
powershell -NoProfile -File scripts/graphify.ps1 query "<question>" --budget 1200

# Live QA health check
powershell -NoProfile -File scripts/qa_check.ps1
```

### AI Context & Agent Setup

- **Agent Profile & Rules:** [AGENTS.md](AGENTS.md) and [GEMINI.md](GEMINI.md) (project topology, Graphify-first exploration, safe WebSocket restarts, and wallet invariants).
- **Server & Schema Context:** [SERVER_CONTEXT.md](SERVER_CONTEXT.md), [db_schema_snapshot.md](db_schema_snapshot.md), and [CURRENT_TASK.md](CURRENT_TASK.md).
- **Backend Skill & References:** [.agents/skills/swanstar-backend/SKILL.md](.agents/skills/swanstar-backend/SKILL.md).
- **Ponytail Default:** Follow `~/.gemini/config/skills/ponytail/SKILL.md` on every coding task (YAGNI, reuse existing helpers, smallest safe diff).

## Architecture, Safety & Security Invariants

- **Procedural PHP:** Keep APIs in `public/` and `*_helper.php` lightweight procedural PHP 8.3.
- **Wallet Atomicity & Precision:** `user_coins` is the canonical wallet (`users.gold_coins` is a mirror). Keep wallet updates + audit rows atomic and preserve `DECIMAL(20,2)` for prices/currency.
- **Daemon & Process Safety:** Never use persistent `p:` MySQL connections in long-running daemons. Never run `killall -9 php` or `pkill php` — manage WebSockets exclusively via `systemctl restart swanstar-websockets.service`.
- **Secrets Hygiene:** Never commit `.env`, `*.local.php`, `config.php`, `deploy/credentials.local.txt`, or Firebase/Google service account JSON files.
