# Secrets Rotation Checklist — Swan Star Clone

Every Swan Star / sister-app secret found in the clone was replaced with `getenv(...)` or `<CHANGE_ME>`. Issue **new** credentials. Do not restore values from `D:\Big star`.

| Item | Where it lived | Clone status |
|---|---|---|
| MySQL password | `public/run_websockets.sh`, guardian/broadcast scripts, several PHP files | Removed; set `DB_PASS` / `public/config.php` |
| Static API token | admin/config copies and many admin pages | Replaced with `<CHANGE_ME>` / `API_TOKEN` |
| SMTP password | `public/email_config.php` | `<CHANGE_ME>` |
| LiveKit key/secret | `public/livekit_local_config*.php`, helper fallback | `<CHANGE_ME>` |
| Zego fallback secrets | `public/zego_config_helper.php` | Empty; use `app_settings` |
| HivePlay app keys | `server/hiveplay/config*.php` | `<CHANGE_ME>` |
| LeaderCC signing key / test token | `server/leadercc/leadercc_config.example.php` | `<CHANGE_ME>` |
| WaveGames app keys | WaveGames example/common/README | `<CHANGE_ME>` |
| Fahswe app id/channel | Fahswe configs | `<CHANGE_ME>` |
| Music bot token | music bot unit + `bot.mjs` | `<CHANGE_ME>` |
| WS / broadcast / game-win / realtime internal tokens | helpers, gateway, scripts | `<CHANGE_ME>` |
| Staff mail webhook key | mail helpers / Apps Script | `<CHANGE_ME>` |
| Backend gate gist | `public/backend_gate.php` | Disabled; URL cleared |
| Production IPs / SSH host | `scripts/*.ps1`, docs | `<CHANGE_ME_HOST>` |
| Seeded `admin` password | `public/shaheen_api_full_schema.sql` | Must rotate after import |

After filling real values, re-run a residual scan before the first git commit.
