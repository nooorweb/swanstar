# Swan Star Setup Guide

Temporary identity until the final name is chosen:

| Item | Placeholder |
|---|---|
| Display name | Swan Star |
| Slug / APP_CODE | `swanstar` |
| Domain / API | `swanstarvoice.online` / `swanstarvoice.online` |
| LiveKit | `wss://livekit.swanstarvoice.online`, rooms `swanstar_room_*` |
| Android package | `com.company.swanstar` |
| Support email | `support@swanstarvoice.online` |
| Hosting assumption | Same VPS isolation defaults (unique ports/paths/locks) |
| App / web root | `/var/www/swanstar` / `/var/www/swanstar/public` |
| Database | new separate schema `swanstar_api` |
| Kill switch | Disabled |

Do not deploy, migrate, or query production from this guide until credentials and DNS exist.

## 1. Dependencies

```bash
composer install
cd public && composer install
cd ../server/livekit-music-bot && npm install
cd ../../realtime-gateway && npm install
```

## 2. SQL bootstrap and migration sequence

Run against the empty `swanstar_api` database, in this order:

1. `public/shaheen_api_full_schema.sql`
2. `public/bigstar_schema_repair_2026_10_07.sql` (filename kept; DB name inside is `swanstar_api`)
3. `public/vip_system_schema.sql`
4. `public/svip_system_schema.sql`
5. `public/svip_equipment_schema_2026_10_13.sql`
6. `public/svip_score_schema.sql`
7. `public/customer_service_schema_2026_10_13.sql`
8. `public/fcm_setup_schema.sql`
9. `public/game_win_tables.sql`
10. `public/lucky_bag_schema.sql`
11. `public/mic_themes_schema.sql`
12. `public/mic_theme_duration_prices_schema.sql`
13. `public/custom_room_themes_schema.sql`
14. `public/rooms_launch_banners_schema.sql`
15. `public/review_rewards_schema.sql`
16. `public/user_ban_history_schema.sql`
17. `public/bd_voice_agency_schema.sql`
18. `public/create_room_kickouts_table.sql`
19. `public/seat_sending_schema.sql`
20. `public/add_banner_audio_support.sql`
21. `public/bigstar_profile_album_migration_2026_10_28.sql`
22. `public/user_dp_ban_lock_migration_2026_10_29.sql`
23. `public/room_dp_ban_lock_migration_2026_10_29.sql`
24. `public/user_profile_image_bans_migration_2026_10_29.sql`
25. `public/room_profile_image_bans_migration_2026_10_29.sql`
26. `sql/agency_pk_schema.sql`
27. `sql/official_ranking_schema.sql`
28. `sql/private_red_envelopes_schema.sql`
29. `sql/tag_management_schema.sql`
30. `sql/anti_ban_2026_11_24.sql`
31. `sql/staff_role_requests_2026_11_24.sql`
32. `sql/ranking_ongoing_2026_12.sql`
33. `sql/ranking_deadline_2026_12.sql`
34. `sql/room_weekly_gift_indexes_2026_12.sql`
35. `family_profile_admin_role_2026_11_24.sql`
36. `migrations/2026_12_23_rooms_effect_flags.sql`
37. `migrations/20261223_global_gifts.php`

**Do not run on a fresh clone:**

- `public/repair_altered_user_ids_999_1000.sql` (Swan Star incident repair)
- `sql/weekly_room_reward_correction_batch.sql` (operational correction template)
- `migrations/20261130_incident_reconciliation.sql` (incident ledger)

After import, **immediately rotate the seeded `admin` password**. The schema dump inserts username `admin` with a bcrypt hash from the source project.

Optional catalog seeds after media is in place: `public/seed_gifts_in_clone_project.php`, `public/seed_mall_in_clone_project.php`, `public/seed_lucky_gifts_in_clone_project.php`, `public/seed_stickers.php`. Those seeders may still try to download missing media from an older sister host; prefer the copied `public/uploads/` catalog.

## 3. Port map (same-VPS isolation)

| Role | Port |
|---|---|
| Posts WS | 58079 |
| Seat WS | 58083 |
| Rooms WS | 58084 |
| Gifts WS | 58085 |
| Search WS | 58087 |
| Chat WS | 58088 |
| Game-win WS | 58098 |
| Channel WS | 59094 |
| Broadcast WS | 18197 |
| Music bot | 58110 |
| Realtime public / emit | 6101 / 6102 |
| Optional Docker API | 9181 if you add a compose service later |

## 4. Nginx

Install `swanstar.conf` as the site config. It denies public access to `*.sql`, `*.md`, `*.log`, `*.bak`, `*.sh`, `composer.json`, `composer.lock`, `.user.ini`, `.htaccess`, `*service_account*.json`, and PHP execution under `uploads/`.

Issue certificates with Certbot for `swanstarvoice.online`, `www.swanstarvoice.online`, and `swanstarvoice.online` after DNS points at the host. Update SSL paths if the final domain changes.

## 5. systemd

```bash
cp /var/www/swanstar/public/swanstar-websockets.service /etc/systemd/system/
cp /var/www/swanstar/server/livekit-music-bot/swanstar-music-bot.service /etc/systemd/system/
cp /var/www/swanstar/scripts/swanstar-cosmetic-expiry.service /etc/systemd/system/
cp /var/www/swanstar/scripts/swanstar-cosmetic-expiry.timer /etc/systemd/system/
systemctl daemon-reload
systemctl enable --now swanstar-websockets.service
systemctl enable --now swanstar-music-bot.service
systemctl enable --now swanstar-cosmetic-expiry.timer
```

Put real `DB_*`, LiveKit, and `MUSIC_BOT_TOKEN` values in the unit files or an EnvironmentFile. Do not leave `<CHANGE_ME>` in production units.

## 6. Crontab template

```cron
* * * * * www-data /usr/bin/php /var/www/swanstar/public/cron_cosmetic_expire.php
*/5 * * * * www-data /usr/bin/php /var/www/swanstar/public/cron_withdrawal_expire.php
* * * * * www-data /usr/bin/php /var/www/swanstar/public/private_red_envelope_cron.php
*/10 * * * * www-data /usr/bin/php /var/www/swanstar/public/auto_expire_themes.php
5 0 * * * www-data /usr/bin/php /var/www/swanstar/public/cron_ranking_daily_prizes.php
0 0 * * 1 www-data /usr/bin/php /var/www/swanstar/public/cron_room_trophy_reset_all.php
10 * * * * www-data /usr/bin/php /var/www/swanstar/public/cron_weekly_stars.php
0 * * * * root /usr/bin/flock -n /var/lock/swanstar-weekly-rewards.lock /usr/bin/php /var/www/swanstar/public/cron_weekly_system.php
*/15 * * * * www-data /usr/bin/php /var/www/swanstar/public/cron_play_voided_purchases.php
* * * * * root /usr/bin/flock -n /var/lock/swanstar-customer-service-reminders.lock /usr/bin/php /var/www/swanstar/public/cron_customer_service_reminders.php
*/2 * * * * root /bin/bash /var/www/swanstar/public/sukoon_stability_guardian.sh
*/2 * * * * root /bin/bash /var/www/swanstar/public/api_guardian.sh
```

Also install `ops/swanstar-weekly-rewards.cron` and `ops/swanstar-customer-service-reminders.cron` if you prefer the repo copies.

## 7. Public Debug/Utility Scripts Review

These files sit under the web root. Delete or deny them before launch.

| File | Risk | Recommended action |
|---|---|---|
| `public/get_schema.php` | Schema disclosure | Delete before production |
| `public/test_mysqli.php` | DB connectivity probe | Delete before production |
| `public/email_test.php` | Mail/debug output | Delete before production |
| `public/test_fcm_dispatch.php` | Push dispatch test | Delete before production |
| `public/test_upload.php` | Upload test | Delete before production |
| `public/test_chat_queue.php` | Chat queue test | Delete before production |
| `public/test_tencent_token.php` | Token debug page | Delete before production |
| `public/check_secret.php` | Secret/debug helper | Delete before production |
| `public/baishun_log_debug.php` | Game log debug | Delete before production |
| `public/reset_users_auto_increment.php` | Destructive ID reset | Delete before production |
| `public/update_sud_creds.php` | Credential writer | Delete before production |
| `public/info.php` | phpinfo (disabled to 404 in this clone) | Delete before production |
| `public/login-backup.php` | Backup route | Delete or deny |
| `public/register-backup.php` | Backup route | Delete or deny |
| `public/gift_102_backup.php` | Backup route | Delete or deny |
| `public/mall_management_backup.php` | Backup route | Delete or deny |
| `public/lucky_gift_api(backup).php` | Backup route | Delete or deny |
| `public/seat_websocket(backup).php` | Backup worker | Delete or deny |
| `public/get_all_gifts_websocktes backup.php` | Backup worker | Delete or deny |

## 8. Sister-app leftovers (review, not deleted)

| Path | Notes |
|---|---|
| `public/oniza-web/` | Sister marketing site |
| `public/oniza-voice-websockets.service` | Sister systemd unit |
| `public/foorparty-voice-websockets.service` | Sister systemd unit |
| `public/run_websockets_oniza.sh` | Disabled stub in this clone |
| `public/run_websockets_foorparty.sh` | Disabled stub in this clone |
| `public/ws_ensure.sh` | Disabled stub in this clone |
| `public/oniza_landing_apk.php` | Sister APK landing leftover |

## 9. Rename later

When the final name is chosen, replace `Swan Star`, `swanstar`, `swanstarvoice.online`, `swanstar_api`, `swanstar_room_`, `/var/www/swanstar`, and `com.company.swanstar` together, then re-issue SSL and recreate systemd/cron names.
