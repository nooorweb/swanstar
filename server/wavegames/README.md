# WaveGames PRODUCTION

Independent provider — do **not** modify HivePlay, SUD, or Fahswe.

## Credentials

| Key | Value |
|-----|-------|
| Production App Key | `<CHANGE_ME>` |
| Testing App Key | `<CHANGE_ME>` (rollback only) |
| Dashboard | https://admin.wavegames.online |
| Org base URL | https://swanstarvoice.online |
| Listing API | `https://my.wavegames.online/admin/game/list?appKey=<CHANGE_ME>` |
| Game frontend | https://wavegames.online |

Never put `jwt_secret` in the mobile app.

## 1) Config

```bash
cp server/wavegames/wavegames_config.example.php server/wavegames/wavegames_config.local.php
```

Set in `wavegames_config.local.php`:

- `is_test`: `false`
- `production_app_key`: `<CHANGE_ME>`
- `jwt_secret`: strong random hex (e.g. `openssl rand -hex 32`)
- `enabled`: `false` until smoke tests pass, then `true`

## 2) Upload / paths

Document root is `public/` on https://swanstarvoice.online.

| Public URL | File |
|------------|------|
| `/wavegames_status.php` | `public/wavegames_status.php` → `server/wavegames/status_handler.php` |
| `/wavegames_catalog.php` | `public/wavegames_catalog.php` → `server/wavegames/catalog_handler.php` |
| `/wavegames_session.php` | `public/wavegames_session.php` → `server/wavegames/session_handler.php` |
| `/wave/game/userInfo` | `public/wave/game/userInfo/index.php` |
| `/wave/game/submitFlow` | `public/wave/game/submitFlow/index.php` |

Also upload:

- `server/wavegames/wavegames_common.php`
- `server/wavegames/wavegames_config.local.php`
- handlers under `server/wavegames/`

Uses same DB as Fah Swe / HivePlay via `public/config.php` (`gold_coins` Coin wallet).

Register in WaveGames admin:

- GET  `https://swanstarvoice.online/wave/game/userInfo`
- POST `https://swanstarvoice.online/wave/game/submitFlow`

## 3) Smoke tests

```bash
curl -sS 'https://swanstarvoice.online/wavegames_status.php'

curl -sS -X POST 'https://swanstarvoice.online/wavegames_catalog.php' \
  -H 'Content-Type: application/json' -d '{}'

curl -sS -X POST 'https://swanstarvoice.online/wavegames_session.php' \
  -H 'Content-Type: application/json' \
  -d '{"user_id":"TEST_USER_ID","game_id":"16","slug":"teenpatti","embed":"half"}'
```

Wallet (after session JWT):

```bash
TOKEN='...'   # from launch_url token=

curl -sS 'https://swanstarvoice.online/wave/game/userInfo' \
  -H "Authorization: Bearer $TOKEN"

curl -sS -X POST 'https://swanstarvoice.online/wave/game/submitFlow' \
  -H "Authorization: Bearer $TOKEN" \
  -H 'Content-Type: application/json' \
  -d '{"betAmount":1,"type":2}'
```

## 4) Go live

1. Confirm catalog returns expected games.
2. Confirm userInfo / submitFlow use `gold_coins`.
3. Turn WaveGames **ON** from Admin → **Game Providers** (or WaveGames detail page).
4. Notify mobile: Games tab, launch, balance / bet / win.

## Admin switches

- **Game Providers** — one page to ON/OFF SUD, HivePlay, and WaveGames independently
- **WaveGames** — global switch + per-game Enable/Disable + Sync catalog
- Existing **SUD Games** / **HivePlay Games** pages unchanged in behavior

## Production games

| gameId | Name | slug | Half |
|--------|------|------|------|
| 1 | Greedy | greedy | No (full only) |
| 8 | Fruit Blast Jackpot | fruitblast | Yes |
| 16 | Teen Patti | teenpatti | Yes |
| 54 | Crazy Fruit | crazyfruit | Yes |
| 77 | Lucky 77 | lucky77 | Yes |
| 80 | Greedy King | greedyking | Yes |
| 81 | Teen Patti Pro | teenpattipro | Yes |

Hide a title: add its id to `disabled_game_ids`, or remove from `allowlist_game_ids`.
