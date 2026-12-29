# Big Star Backend Clone Inventory

Read-only audit of `D:\Big star` for cloning this backend into a second application.

- Inspected: 2026-12-29
- Scope: repository files, configs, docs, endpoints, integrations, database files, hardcoded Big Star coupling
- Secrets: passwords, API keys, tokens, and private key contents are shown as `<REDACTED>`
- This document does not deploy, migrate, or change production

---

## 1. Repository & Git Overview

| Item | Observed value |
|---|---|
| Root | `D:\Big star` |
| Layout | Single backend repo. Web root is `public/`. Game/provider code lives in `server/`. Admin UI lives in `public/admin/`. |
| Branch | `main` tracking `origin/main` at `da88938` |
| Remote | `https://github.com/Hamzarashid/bigstar.git` |
| Visibility | Unauthenticated GitHub API returned **404**, consistent with a **private** repo |
| Submodules | None (`.gitmodules` absent) |
| Tracked files | 3411 |
| Working tree at audit time | Modified: `README.md`, `reports/incidents/2026-11-30/Big_Star_Spoofing_Incident_and_Reaudit_2026-11-30.pdf`. Untracked: `AGENCY_COMMISSION_FLOW_README.md` |
| Local vs production PHP | Audit machine had PHP **8.4.23**. Production docs specify PHP **8.3** |

This tree is a multi-brand clone of Shaheen/Sukoon/Oniza/Foorparty/Kingstar/Love Star code. Many files still contain sister-app names, paths, and credentials.

### `.gitignore` rules that hide runtime/server files

From `D:\Big star\.gitignore`:

- Dependencies: `/vendor`, `/public/vendor`
- Secrets/configs: `/public/config.php`, `/public/config.local.php`, `/public/fcm_config.php`, `/public/firebase_service_account.json`, `/public/firebase_service_account.sukoon.json`, `/public/admin/src/config.local.php`, `/public/admin/config.local.php`, `/server/fahswe/config.local.php`, `/server/hiveplay/config.local.php`, `/server/wavegames/wavegames_config.local.php`, `/server/leadercc/leadercc_config.local.php`, `.env`, `.env.*`, `deploy/credentials.local.txt`, `VAULT_SECRET*`
- Runtime data: `public/logs/`, `public/uploads/`, `public/uploads/apk/`
- Ops tooling: `scripts/`, `tools/`, `server_security/`, `CLOUDFLARE_CDN_SETUP.txt`
- Agent/docs: `CURRENT_TASK.md`, `AGENTS.md`, `GEMINI.md`, `SERVER_CONTEXT.md`, `db_schema_snapshot.md`
- Broad ignores: `*.txt`, `*.csv`, `*.zip`

Also excluded via `.git/info/exclude`: `.incident-private/`, several `artifacts/` folders, `.antigravityignore`, `TASK_HISTORY.md`.

**Clone impact:** a fresh `git clone` will **not** include `public/config.php`, Firebase keys, `scripts/deploy.ps1`, `scripts/db.ps1`, `scripts/ssh.ps1`, uploads, or logs.

---

## 2. Complete Directory & File Tree

Collapsed generated/private trees:

| Path | Status |
|---|---|
| `.git/` | Present, collapsed |
| `vendor/` | **Missing locally**. Reproduced by root `composer.json` + `composer.lock` (`cboden/ratchet`) |
| `public/vendor/` | **Missing locally**. Reproduced by `public/composer.json` + `public/composer.lock` (Ratchet, Tencent TLS, Firebase PHP, PHPMailer) |
| `node_modules/` | Missing at repo root, `server/livekit-music-bot/`, `realtime-gateway/`. Music bot has `package.json` only, **no lockfile**. Realtime gateway has `package.json` only, **no lockfile**. Admin has `public/admin/package.json` + `package-lock.json` |
| `tools/figma-mcp-bridge/node_modules/` | Present locally, gitignored via `tools/` |
| `graphify-out/` | Present, gitignored |
| `.incident-private/` | Present (~9932 files), excluded |
| `scripts/room-reward-20261207-qa/python-libs/` | Present locally, gitignored via `scripts/` |

### Top-level tree

```
D:\Big star\
  .agent\README.md
  .agents\Archive\...
  .codex\hooks.json
  .codex-worktrees\                  [EMPTY]
  .git\                              [COLLAPSED]
  .incident-private\                 [COLLAPSED, excluded]
  .tmp_icons\
  artifacts\
  bigstar icon\                      [26 PNGs]
  deploy\                            [EMPTY]
  docker\
  graphify-out\                      [COLLAPSED]
  migrations\
  new game icon\                     [7 PNGs]
  ops\
  pakistan_top_rechargers_dps\       [EMPTY]
  public\                            [3540 files]
  realtime-gateway\
  rechage event\
  reports\
  scratch\
  scripts\                           [mostly gitignored]
  server\
  sql\
  tests\
  tools\                             [gitignored]
  .antigravityignore .gitattributes .gitignore .graphifyignore
  composer.json composer.lock
  bigstarvoice.conf nginx.conf
  credentials.local.txt              [local, gitignored]
  README.md + many *.md docs
```

### `public/` layout

```
public/
  .well-known/assetlinks.json
  admin/                 [1839 files: login/, src/, dist/, config.php]
  api/                   [6 PHP files]
  api-h5/
  apk/index.php          [no APK binary present]
  assets/                agency, agency_pk, coins_seller, game-king, games, official_ranking, recharge, weekly_stars
  dashboard/
  docs/
  invite_friends/assets/
  logs/                  [runtime; gitignored; currently mall_management.log]
  oniza-web/             [sister-app marketing site leftover]
  reports/
  tests/Antiban_API.postman_collection.json
  uploads/               [runtime; gitignored]
  wave/game/{userInfo,submitFlow}/
  zego_sdk/  zego_token/
  .htaccess  .user.ini  index.php
  634 PHP files at public root
```

### Runtime directories

| Path | Present locally | Notes |
|---|---|---|
| `public/uploads/` | Yes, 296 files | Subdirs: `agency_assets` (6), `gifts` (121), `mall` (91), `payment_methods` (1), `stickers` (38), `user_tags` (39) |
| `public/uploads/apk/` | **Missing** | Gitignored |
| `public/uploads/logos/` | **Missing** | Referenced by OTP/mail/logo URLs |
| `public/logs/` | Yes | Gitignored |
| `public/apk/` | Yes | Only `index.php`; no APK file |
| `public/cosmetics/` | **Missing** | `nginx.conf` serves `/cosmetics/` |
| `deploy/` | Empty | README mentions `deploy/bigstarvoice.conf` and `deploy/bootstrap-server.sh`; those files are **not** in this tree |
| `/var/www/bigstar_backups/` | Production path only | Not in repo |

### Complete `public/` root PHP files (634)

`101admin_ban_user.php`, `101admin_unban_user.php`, `accept_family_request.php`, `account_ban_room_helper.php`, `account_status_mail.php`, `add_gift.php`, `add_home_banner.php`, `add_home_slider_banner.php`, `add_profile_to_backpack.php`, `add_rooms_launch_banner.php`, `admin_account_deletion_api.php`, `admin_add_remove_merchant.php`, `admin_add_user_tags.php`, `admin_antiban_kick.php`, `admin_ban_ip.php`, `admin_ban_user.php`, `admin_ban_user_g.php`, `admin_center_api.php`, `Admin_Change_User_ID_API.php`, `Admin_Controls_API.php`, `admin_custom_themes_api.php`, `admin_get_user_tags.php`, `admin_manage_tags.php`, `admin_manager.php`, `admin_mastermind_api.php`, `admin_merchant_balance.php`, `admin_merchant_status.php`, `admin_merchant_transactions.php`, `Admin_Message_API.php`, `admin_message_history.php`, `admin_mic_theme_api.php`, `admin_notification_helper.php`, `admin_payment_proofs_api.php`, `admin_play_payment_auth.php`, `admin_play_payment_detail.php`, `admin_play_payment_refund.php`, `admin_play_payments_by_user.php`, `admin_play_payments_list.php`, `admin_posts_api.php`, `admin_remove_user_tags.php`, `admin_room_manager.php`, `admin_room_manager_features.php`, `admin_send_item.php`, `admin_staff_access_helper.php`, `admin_staff_applications_api.php`, `admin_theme_approval_api.php`, `admin_unban_user.php`, `admin_unban_user_g.php`, `admin_unique_id_delete_api.php`, `admin_user_balance.php`, `admin_user_coin_report_api.php`, `admin_user_exchange_api.php`, `admin_user_password.php`, `admin_user_profile.php`, `admin_user_rooms.php`, `admin_user_simple_coin_summary_api.php`, `admin_user_verification_api.php`, `agency.php`, `agency_approval_api.php`, `agency_approval_helper.php`, `agency_country_helper.php`, `agency_follow_api.php`, `agency_follow_helpers.php`, `agency_host_salary_payout_cli.php`, `agency_host_salary_payout_revert_cli.php`, `agency_list_stats_helper.php`, `agency_manager.php`, `agency_pk.php`, `agency_pk_api.php`, `agency_pk_helper.php`, `agency_requests_api.php`, `agency_salary_helper.php`, `agency_salary_payout_cli.php`, `agency_salary_payout_revert_cli.php`, `agency_salary_reversal_helper.php`, `agency_user_info_helper.php`, `agency_websockets.php`, `agora_token.php`, `anti_ban_helper.php`, `antiban_api.php`, `api_1.php`, `api_auth_helper.php`, `api_cache_helper.php`, `api_portal_cors_helper.php`, `apk_manager.php`, `app_search_helper.php`, `app_version_api.php`, `assistant_helper.php`, `assistant_manager_api.php`, `auth_check.php`, `auto_expire_themes.php`, `backend_gate.php`, `backpack_equip_broadcast_helper.php`, `badge_api.php`, `badges_management.php`, `baishun_log_debug.php`, `ban_appeal_api.php`, `ban_enforcement_helper.php`, `ban_user.php`, `Ban_User_ API.php`, `banner.php`, `banner_redirect_helper.php`, `bd_management.php`, `bd_voice_agency_api.php`, `bd_voice_agency_config.php`, `birthday_gift_admin_api.php`, `birthday_gift_api.php`, `birthday_gift_helpers.php`, `block_unblock_user.php`, `broadcast_message_helper.php`, `broadcast_message_websocket.php`, `catalog_remote_api.php`, `change_balance.php`, `change_user_id.php`, `channel_admin_api.php`, `channel_api.php`, `channel_helper.php`, `channel_send_message.php`, `channel_websocket.php`, `chat_database_setup.php`, `chat_realtime_helper.php`, `check_ban.php`, `check_password_status.php`, `check_room_ban.php`, `check_room_kickout.php`, `check_salaries.php`, `check_secret.php`, `check_session.php`, `check_user_ban_status.php`, `check_user_by_email.php`, `check_user_room.php`, `checkUserBanStatus.php`, `coin_conversion_api.php`, `coin_exchange_api.php`, `coin_seller_api.php`, `coin_seller_helpers.php`, `coins_seller.php`, `Complete get_gifts.php`, `config.example.php`, `config.local.php`, `config.php`, `config_1.php`, `config1.php`, `cosmetic_expiry_helper.php`, `country_visibility_helper.php`, `cp_gift_flow_helper.php`, `cp_legacy_schema_helper.php`, `cp_relationship_api.php`, `cp_relationship_helper.php`, `create_family.php`, `create_feedback.php`, `create_room.php`, `cron_cosmetic_expire.php`, `cron_cp_gift_expire.php`, `cron_customer_service_reminders.php`, `cron_play_voided_purchases.php`, `cron_ranking_daily_prizes.php`, `cron_room_trophy_reset_all.php`, `cron_weekly_force_payout.php`, `cron_weekly_stars.php`, `cron_weekly_system.php`, `cron_withdrawal_expire.php`, `crypto_wallet_validator_helper.php`, `cumulative_recharge.php`, `cumulative_recharge_api.php`, `cumulative_recharge_fulfillment_helper.php`, `custom_room_themes_api.php`, `customer_service_api.php`, `customer_service_helper.php`, `daily_seat_activity_helper.php`, `daily_signin_api.php`, `db_connection_helper.php`, `delete_account.php`, `delete_conversation.php`, `delete_family.php`, `delete_gift.php`, `delete_home_banner.php`, `delete_home_slider_banner.php`, `delete_rooms_launch_banner.php`, `delete_user_account.php`, `device_accounts_helper.php`, `diamond_return_helper.php`, `download_app.php`, `drozly_brand_helper.php`, `edit_gift.php`, `edit_home_banner.php`, `edit_home_slider_banner.php`, `edit_rooms_launch_banner.php`, `email_config.php`, `email_config.sample.php`, `email_test.php`, `Event_Banner_API.php`, `exchange_diamond_to_gold.php`, `fahswe_catalog.php`, `fahswe_hmac.php`, `fahswe_session.php`, `fahswe_settlement_callback.php`, `fahswe_user_callback.php`, `fahswe_wallet.php`, `family_helper.php`, `family_profile_helper.php`, `fcm_config.sample.php`, `fcm_send_helper.php`, `firebase_auth_config.php`, `firebase_auth_config.sample.php`, `fix_chat_messages_table.php`, `flutter_staff_helper.php`, `flutter_staff_hierarchy_api.php`, `follow_user.php`, `friend_api.php`, `friend_helpers.php`, `game.php`, `game_king.php`, `game_payout_guard.php`, `game_weekly_winners.php`, `game_win_announcement.php`, `game_win_helper.php`, `game_win_top_winners.php`, `game_win_websocket.php`, `games.php`, `generate_sstoken.php`, `get_account.php`, `get_all_agencies.php`, `get_all_chats.php`, `get_all_feedback.php`, `get_all_gifts.php`, `get_all_gifts_websocket.php`, `get_all_gifts_websocktes backup.php`, `get_all_merchants.php`, `get_all_merchants_v2.php`, `get_all_rooms.php`, `get_all_rooms_websocket.php`, `get_all_transactions2.php`, `get_all_users.php`, `get_all_users_with_backpack.php`, `get_all_users_with_merchant.php`, `get_all_users_with_rooms.php`, `get_backpack.php`, `get_broadcast_message_settings.php`, `get_broadcast_messages.php`, `get_chat_messages_admin.php`, `get_chat_user_status.php`, `get_conversation_messages.php`, `get_conversations.php`, `get_cp_ranking_live.php`, `get_cp_ranking_live_old.php`, `get_cp_transactions.php`, `get_cp_users_ranking.php`, `get_cp_wall.php`, `get_diamond_bills.php`, `get_event_gift_ranking.php`, `get_families.php`, `get_family_levels.php`, `get_family_rankings.php`, `get_family_requests.php`, `get_feedback.php`, `get_game_rooms.php`, `get_game_winner_announcements.php`, `get_gift.php`, `get_gift_categories.php`, `get_gift_details.php`, `get_gifts.php`, `get_gifts_by_category.php`, `get_gifts_statistics.php`, `get_home_banners.php`, `get_host_to_merchant_transactions.php`, `get_livekit_token.php`, `get_merchant_users.php`, `get_merchants.php`, `get_moments.php`, `get_my_family.php`, `get_posts.php`, `get_privacy_policy.php`, `get_profile_visitors.php`, `Get_Roo_ Users_ API.php`, `get_room_by_creator.php`, `Get_Room_Messages_API.php`, `get_room_rankings.php`, `get_room_users.php`, `get_rooms.php`, `get_rooms_launch_banners.php`, `get_schema.php`, `get_score.php`, `get_sstoken.php`, `get_sstoken2.php`, `get_stats.php`, `get_stickers.php`, `get_transactions.php`, `get_user_backpack_profiles.php`, `get_user_banners.php`, `get_user_coins.php`, `get_user_details.php`, `get_user_gold_earnings.php`, `get_user_gold_earnings_details.php`, `get_user_info.php`, `get_user_messages.php`, `get_user_rooms.php`, `get_user_selected_backpack_item.php`, `get_user_selected_backpack_simple.php`, `get_user_tags.php`, `get_user_to_merchant_transactions.php`, `get_voice_token.php`, `get_zego_token.php`, `getCode.php`, `gift_102.php`, `gift_102_backup.php`, `gift_broadcast_helper.php`, `gift_category_helpers.php`, `gift_crud.php`, `gift_management.php`, `gift_transactions_report.php`, `gifts_sockets.php`, `global_gift_helper.php`, `global_id_management.php`, `google_auth.php`, `google_play_purchase_helper.php`, `hiveplay_archive_tx_cli.php`, `hiveplay_catalog.php`, `hiveplay_change_balance.php`, `hiveplay_get_sstoken.php`, `hiveplay_get_user_info.php`, `hiveplay_orphan_refund_cli.php`, `hiveplay_prune_tokens_cli.php`, `hiveplay_session.php`, `hiveplay_status.php`, `home_banner.php`, `home_banner_helpers.php`, `home_weekly_top3.php`, `incident_earnings_helper.php`, `index.php`, `info.php`, `invite_api.php`, `invite_friends.php`, `invite_income_helper.php`, `invite_management_api.php`, `invite_status.php`, `ip_ban_helper.php`, `join_family_request.php`, `join_room.php`, `kickout_user_from_room.php`, `leadercc_catalog.php`, `leadercc_session.php`, `leadercc_status.php`, `leadercc_supply_order.php`, `leadercc_update_coin.php`, `leadercc_user_info.php`, `Leave_Room_API.php`, `level.php`, `list.php`, `livekit_config_helper.php`, `livekit_local_config.example.php`, `livekit_local_config.kingstar.example.php`, `livekit_local_config.php`, `livekit_music_bot_helper.php`, `login.php`, `login1.php`, `login-backup.php`, `logout.php`, `lucky_bag_api.php`, `lucky_bag_helpers.php`, `lucky_bag_room_trait.php`, `lucky_gift_api(backup).php`, `lucky_gift_api.php`, `lucky_gift_helpers.php`, `mail_sent_folder.php`, `mall_api.php`, `mall_history_api.php`, `mall_history_helpers.php`, `mall_management.php`, `mall_management_backup.php`, `manager_api.php`, `manager_merchant.php`, `manager_merchant1212.php`, `mark_as_delivered.php`, `mark_as_read.php`, `mastermind_api.php`, `mastermind_helpers.php`, `Merchant_Coins_Distribution_API.php`, `mic_invite_expire_worker.php`, `mic_invite_helpers.php`, `mic_theme_api.php`, `mic_theme_helpers.php`, `migrate_chat_delivery_receipts.php`, `migrate_chat_last_read_at.php`, `migrate_chat_unique_sessions.php`, `mobile_api_compat_helper.php`, `mobile_user_coin_history_api.php`, `mobile_user_coin_summary_api.php`, `moderation_notification_helper.php`, `moment_gift_system.php`, `moments_management.php`, `newcomer_reward_api.php`, `newcomer_reward_helpers.php`, `notify.php`, `official_ranking.php`, `official_ranking_api.php`, `official_ranking_helper.php`, `oniza_landing_apk.php`, `payment_manager_admin.php`, `payment_manager_user.php`, `payment_methods_api.php`, `payment_proof_submit.php`, `payment_verification_mail.php`, `payment_wallet_helper.php`, `pk_mode_api.php`, `pk_mode_helpers.php`, `platform_admin_password_api.php`, `platform_brands_helper.php`, `play_billing_status.php`, `play_iap_void_handler.php`, `posts_moment_helpers.php`, `posts_websocket.php`, `posts_websocket121.php`, `privacy.php`, `private_red_envelope.php`, `private_red_envelope_cron.php`, `private_red_envelope_helper.php`, `profile_visitor_count.php`, `profile_visitors.php`, `purchase_item)bacjup.php`, `purchase_item.php`, `ranking_daily_prize_helper.php`, `ranking_daily_prizes.php`, `ranking_time_helper.php`, `realtime_emit.php`, `realtime_events.php`, `received_gifts_api.php`, `recharge_legend.php`, `recharge_legend_api.php`, `recharge_legend_helper.php`, `record_profile_visit.php`, `referral_apply_helper.php`, `register.php`, `Register_API_with_Google_Authentication.php`, `register-backup.php`, `reject_family_request.php`, `remove_family_member.php`, `remove_profile_from_backpack.php`, `remove_self_from_cp.php`, `repair_altered_accounts_cli.php`, `repair_cumulative_recharge_banner_url.php`, `report_game_info.php`, `request_game_code.php`, `request_password_otp.php`, `reset_password.php`, `reset_password_with_otp.php`, `reset_users_auto_increment.php`, `restore_user_id.php`, `review_reward_api.php`, `review-config.php`, `review-login.php`, `review-middleware.php`, `role_api.php`, `room.php`, `room_active_game_helper.php`, `room_bootstrap.php`, `room_chat_image_helper.php`, `room_country_helper.php`, `room_creator_moderation_api.php`, `room_effects_api.php`, `room_effects_helpers.php`, `room_kick.php`, `room_mic_seat_api.php`, `room_mic_seat_helpers.php`, `room_moderation_guard.php`, `room_moderation_helpers.php`, `room_music_session_helper.php`, `room_pin_lock_api.php`, `room_profile_moderation_helper.php`, `room_seat_lock_helper.php`, `room_seat_mute_helper.php`, `room_seat_switch_helper.php`, `room_seats.php`, `Room_Seats_Management_API.php`, `room_seats_schema.php`, `room_theme_resolve_helper.php`, `room_trophy_helper.php`, `room_user_interaction_stats_api.php`, `room_user_manager.php`, `room_voice_engine_helper.php`, `room_weekly_level_api.php`, `room_weekly_level_helper.php`, `room_youtube_session_helper.php`, `rooms.php`, `rooms_1.php`, `rooms_launch_banner_helpers.php`, `rooms_stats.php`, `rooms_stats2.php`, `save_fcm_token.php`, `schema_runtime_gate.php`, `search_api.php`, `search_user_rooms.php`, `search_users.php`, `seat_broadcast_helper.php`, `seat_lock_and_invite_api.php`, `seat_saad.php`, `seat_time_status.php`, `seat_websocket(backup).php`, `seat_websocket.php`, `seat_websocket_original_optimized.php`, `Seat-Based_Gifting_API.php`, `seed_gifts_in_clone_project.php`, `seed_lucky_gifts_in_clone_project.php`, `seed_mall_in_clone_project.php`, `seed_stickers.php`, `seed_test_banner.php`, `select_backpack_profile.php`, `Send_ Message _API.php`, `send_broadcast_message.php`, `send_channel_message.php`, `send_chat_message.php`, `Send_Coins_API.php`, `send_email_otp.php`, `send_family_coins.php`, `send_family_request.php`, `send_gift.php`, `Send_Message_API.php`, `send_push_notification.php`, `session_auth_helper.php`, `set_family_admin.php`, `set_family_member.php`, `shaheen_public_url.php`, `signin_password.php`, `socket_server.php`, `staff_app_mail.php`, `staff_application.php`, `staff_application_helper.php`, `staff_application_submit.php`, `staff_commission_helper.php`, `staff_commission_payout_cli.php`, `staff_directory_helper.php`, `staff_role_request_helper.php`, `sticker_management.php`, `sticker_schema.php`, `sud_big_eater_bet.php`, `sud_big_eater_helper.php`, `sud_big_eater_service.php`, `sud_game_visibility_helper.php`, `sud_games_status.php`, `super_admin_api.php`, `super_admin_center_helper.php`, `svip_equipment_helper.php`, `svip_perks_helpers.php`, `svip_score_helper.php`, `svip_system_api.php`, `tag_management.php`, `tencent_rtc_token.php`, `test_chat_queue.php`, `test_fcm_dispatch.php`, `test_mysqli.php`, `test_tencent_token.php`, `test_upload.php`, `top_rechargers_api.php`, `top_rechargers_print.php`, `top1_room_api.php`, `track_activity_api.php`, `transaction.php`, `TransactionHistoryApi.php`, `transfer_diamond_to_merchant.php`, `transfer_diamonds_user_to_user.php`, `unfollow_user.php`, `unique_id_history_api.php`, `unique_id_history_helpers.php`, `update_family.php`, `update_fcm_token.php`, `update_feedback_status.php`, `update_gift.php`, `update_levels.php`, `update_profile.php`, `update_room_name.php`, `update_room_profile.php`, `update_score.php`, `update_sstoken.php`, `update_sud_creds.php`, `update_user_password.php`, `upload_image.php`, `Upload_Room_Chat_Image_API.php`, `upload_room_music.php`, `upload_room_song.php`, `upload_video.php`, `user_album_helper.php`, `user_ban_history_helper.php`, `user_chat.php`, `User_Coins_Balance_API.php`, `user_exchange_api.php`, `user_exchange_helper.php`, `user_follow_helper.php`, `user_id_helper.php`, `user_level_helpers.php`, `user_profile_image_moderation_helper.php`, `user_role_helper.php`, `user_room_presence_helper.php`, `user_room_theme_api.php`, `user_search.php`, `user_search_websocket.php`, `user_tag_helper.php`, `user_theme_api.php`, `user_unique_id.php`, `User_Unique_ID_API.php`, `user_verification_helper.php`, `user_wallet_helper.php`, `User-to-User_Chat_API.php`, `User-to-User_Chat_websockets.php`, `v2_get_all_users.php`, `verify_email_otp.php`, `verify_otp.php`, `verify_play_coin_purchase.php`, `vip_equipment_helper.php`, `vip_mall_management.php`, `vip_management.php`, `vip_purchase_wallet_helper.php`, `vip_svip_membership_helper.php`, `vip_system_api.php`, `vip_user_level_helper.php`, `voice_engine_quota.php`, `wallet_auth_helper.php`, `wavegames_catalog.php`, `wavegames_session.php`, `wavegames_status.php`, `wealth_level_helper.php`, `websocket_config.php`, `websocket_handler.php`, `websocket_keepalive_helper.php`, `websocket_push_helper.php`, `weekly_rankings_api.php`, `weekly_stars_api.php`, `weekly_stars_fulfillment_helper.php`, `weekly_stars_reward.php`, `withdrawal_coin_seller_helper.php`, `withdrawal_seller_credit_helper.php`, `withdrawal_system.php`, `ws-server.php`, `zego_config_helper.php`, `zegocloud_token.php`

### Other complete source trees

**`server/`:** `fahswe/*`, `hiveplay/*`, `leadercc/*`, `wavegames/*`, `livekit-music-bot/{bot.mjs,package.json,bigstar-music-bot.service}`, plus `leadercc_catalog.php`, `leadercc_session.php`, `leadercc_status.php`, `ranking_daily_prizes.php`

**`public/api/`:** `get_user_selected_backpack_item.php`, `invite_api.php`, `login.php`, `register.php`, `game-win/top-winners.php`, `game-win/weekly-winners.php`

**`realtime-gateway/`:** `CLIENT_NOTES.md`, `package.json`, `server.js`

**`tests/`:** 35 files under `D:\Big star\tests\`

**`sql/`:** 10 files listed in section 8

**`migrations/`:** 3 files listed in section 8

**Admin pages:** 159 files under `public/admin/src/pages/profile/`

Admin profile pages observed:

`1.php`, `2.php`, `3.php`, `account_deletion_requests.php`, `add_remove_merchant.php`, `adminmessagesend.php`, `admin_posts_ui_html.php`, `admin_seller_recharge.php`, `admin_send_item.php`, `AgencyManagment.php`, `agency_agent_salary_approval.php`, `agency_agent_salary_approval_print.php`, `agency_agent_salary_approval_report_helper.php`, `agency_country_salary.php`, `agency_country_salary_api.php`, `agency_country_salary_print.php`, `agency_pk_event.php`, `agency_requests.php`, `agency_salary_payouts.php`, `agency_salary_payouts_api.php`, `agency_salary_payouts_print.php`, `agency_salary_reversal.php`, `agency_salary_reversals.php`, `agency_salary_reversals_api.php`, `agency_salary_reversals_print.php`, `agency_salary_reversal_api.php`, `agency_salary_reversal_print.php`, `agency_stats.php`, `agent_commission_settings.php`, `antiban_kick.php`, `api_health_monitor.php`, `apk_upload.php`, `app_staff_overview_api.php`, `app_staff_overview_print.php`, `app_staff_roles.php`, `badges_management.php`, `badge_management.php`, `ban_appeals.php`, `ban_status.php`, `basic_elements.html`, `bd_voice_agency.php`, `birthday_gifts.php`, `broadcast_message_management.php`, `bulk_user_tools.php`, `bulk_user_tools_api.php`, `calculate_level_preview.php`, `change_admin_password.php`, `change_user_id.php`, `channel_management.php`, `chats.php`, `check_php_upload_settings.php`, `coin_seller_management.php`, `config.php`, `cp_relationship_management.php`, `cp_transactions.php`, `created.php`, `create_user.php`, `customer_service.php`, `custom_room_themes.php`, `daily_reward.php`, `db_senr.php`, `event_gifting.php`, `fahswe_game_visibility.php`, `family_level_management.php`, `family_management.php`, `feature_flags.php`, `feedback.php`, `game_providers.php`, `game_win_report.php`, `get_user_info.php`, `gifting.php`, `gift_send_settings.php`, `gift_trans.php`, `give_wealth_level_api.php`, `hiveplay_game_visibility.php`, `home_scree_banner.php`, `home_slider_banners.php`, `host.php`, `invite_management.php`, `ip_ban_management.php`, `leadercc_game_visibility.php`, `level.php`, `lucky_bag_management.php`, `lucky_gift_settings.php`, `mal.php`, `mall_send.php`, `mall_send_history.php`, `mastermind_management.php`, `merchant.php`, `mic_themes.php`, `password_centre.php`, `paymenets.php`, `payment_proofs.php`, `pk_mode_management.php`, `play_billing_settings.php`, `play_payments.php`, `privacy_policy_management.php`, `profile.php`, `review_rewards.php`, `role_management.php`, `rooms.php`, `rooms_launch_banners.php`, `room_sending.php`, `room_weekly_level_management.php`, `seat_time.php`, `simple_coin_summary.php`, `staff_applications.php`, `staff_directory.php`, `staff_directory_api.php`, `staff_directory_print.php`, `staff_payouts.php`, `staff_payouts_api.php`, `staff_payouts_approval.php`, `staff_payouts_approval_print.php`, `staff_payouts_print.php`, `staff_salary_approval.php`, `staff_salary_approval_print.php`, `staff_salary_approval_report_helper.php`, `sticker_management.php`, `sud_game_visibility.php`, `super_admin_ban.php`, `super_admin_dashboard.php`, `svip_system.php`, `tagManagment.php`, `theme.php`, `themeerp.php`, `then.php`, `top_rechargers.php`, `top_rechargers_api.php`, `top_rechargers_print.php`, `track_activity.php`, `transaction_history.php`, `unified_admin_password.php`, `unified_catalog.php`, `unique_id_delete.php`, `update_profile.php`, `user-management.php`, `userid.php`, `user_ban.php`, `user_coin_report.php`, `user_exchange.php`, `user_gold_earnings.php`, `user_to_merchant.php`, `user_verification.php`, `user_withdrawal_requests.php`, `view_admin_activity.php`, `view_agencies.php`, `vip.php`, `vip_system.php`, `voice_engine_settings.php`, `wallet.php`, `wavegames_game_visibility.php`, `wealth_level_management.php`, `weekly_rankings.php`, `weekly_rankings_api.php`, `widthdrwa.php`, `withdrawals.php`, `withram.php`, `zego_settings.php`

---

## 3. Server, Hosting & Deployment Files

| Path | Purpose |
|---|---|
| `public/index.php` | Host router: `api.bigstarvoice.online` serves `api-h5`; `/room*` -> `room.php`; `/api/game-win/top-winners` alias; else redirect `/dashboard/` |
| `public/.htaccess` | Apache rewrite, room deep link `/room/{id}`, auth header pass-through, upload limits |
| `public/.user.ini` | PHP limits; `auto_prepend_file=/var/www/bigstar/public/backend_gate.php` |
| `public/dashboard/.htaccess` | Marketing SPA fallback |
| `bigstarvoice.conf` | Production-style Nginx site: SSL, PHP 8.3 FPM, WS proxies, upload PHP deny |
| `nginx.conf` | Similar Nginx site; adds `/cosmetics/` |
| `docker/docker-compose.yml` | Parallel Docker APIs on `9081/9082/9083` for shaheen/oniza/foorparty; mounts `/var/www/bigstar/public` |
| `docker/php-nginx/Dockerfile` | PHP 8.3 FPM + nginx + mysqli/gd/zip/redis/apcu |
| `docker/php-nginx/nginx-default.conf` | Container nginx |
| `docker/php-nginx/docker-php.ini` | Container PHP limits |
| `docker/php-nginx/entrypoint.sh` | Starts php-fpm + nginx |
| `docker/nginx-mobile-api-aliases.conf` | `/rooms` -> `/rooms.php` |
| `docker/nginx-slow-net-tuning.conf` | Timeout tuning |
| `docker/nginx-websocket-mobile-plain.conf` | Plain `ws://` proxies on 8083+ for multiple brands |
| `public/bigstar-websockets.service` | systemd watchdog for 8 Big Star WS workers |
| `public/run_websockets.sh` | Starts workers on 28079-29094; hardcodes DB env |
| `public/oniza-voice-websockets.service` | Sister-app unit still pointing at `/var/www/bigstar/public` |
| `public/run_websockets_oniza.sh` | Oniza WS watchdog, ports 18xxx |
| `public/foorparty-voice-websockets.service` | Foorparty unit, `/var/www/foorparty-voice/public` |
| `public/run_websockets_foorparty.sh` | Foorparty WS watchdog |
| `public/sukoon_stability_guardian.sh` | Restarts nginx/php/redis/WS |
| `public/api_guardian.sh` | Restarts nginx/php/mysql and probes `get_rooms.php` |
| `public/ws_ensure.sh` | Foorparty WS ensure |
| `public/start_broadcast_message_websocket.sh` | Extra WS on 8097 using **php8.2** |
| `scripts/bigstar-cosmetic-expiry.service` + `.timer` | 1-second cosmetic expiry |
| `ops/bigstar-weekly-rewards.cron` | Hourly weekly room rewards |
| `ops/bigstar-customer-service-reminders.cron` | Every-minute CS reminders |
| `server/livekit-music-bot/bigstar-music-bot.service` | Node music bot on 28110 |
| `scripts/deploy.ps1` | Local deploy helper; gitignored |
| `scripts/ssh.ps1` | SSH helper to `64.227.156.190`; gitignored |
| `scripts/qa_check.ps1` | Production QA; gitignored |
| `.github/workflows/` | **Absent** |
| `Procfile` / PM2 / Supervisor | **Absent** |
| LiveKit nginx/site config | **Absent** from repo |

### Ports, SSL, CORS, base URLs

| Surface | Value found in repo |
|---|---|
| Public site | `https://bigstarvoice.online` |
| Admin | `https://bigstarvoice.online/admin/` and `/admin/login/` |
| API H5 | `https://api.bigstarvoice.online` |
| LiveKit | `wss://livekit.bigstarvoice.online`, rooms `bigstar_room_*` |
| SSL cert paths | `/etc/letsencrypt/live/bigstarvoice.online/fullchain.pem` and `privkey.pem` |
| PHP-FPM | `unix:/run/php/php8.3-fpm.sock` |
| Upload limit | 64M |
| CORS | `public/config.example.php` / `api_portal_cors_helper.php` allow `*.bigstarvoice.online` plus leftover sister hosts |

WebSocket map from `SERVER_CONTEXT.md` / `bigstarvoice.conf`:

| Internal | Public path / port | Worker |
|---|---|---|
| 28083 | `/ws/seat` or upgrade fallback; also 33083 / 8083 | `seat_websocket.php` |
| 28084 | `/ws/rooms` | `get_all_rooms_websocket.php` |
| 28085 | `/ws/gifts` | `get_all_gifts_websocket.php` |
| 28079 | `/ws/posts` | `posts_websocket.php` |
| 28087 | `/ws/search` | `user_search_websocket.php` |
| 28088 | `/ws/chat` | `User-to-User_Chat_websockets.php` |
| 29094 | `/ws/channel` | `channel_websocket.php` |
| 28098 | `/ws/game-win` | `game_win_websocket.php` |
| 8097 | not in main nginx site file | `broadcast_message_websocket.php` |
| 28110 | localhost music bot | `server/livekit-music-bot/bot.mjs` |
| 3101 / 3102 | optional Socket.IO gateway | `realtime-gateway/server.js` |

Host IP conflict:

- `README.md`, `credentials.local.txt`, several older docs: `64.227.147.138`
- `AGENTS.md`, `SERVER_CONTEXT.md`, `scripts/ssh.ps1`, `scripts/deploy.ps1`, later incident docs: `64.227.156.190`

---

## 4. README & Documentation Files

| Path | Kind |
|---|---|
| `README.md` | Main backend README |
| `README_INTEGRATION_GUIDE.md` | Tag management integration |
| `AGENTS.md` | Agent operational profile (gitignored) |
| `SERVER_CONTEXT.md` | Ports/wallet/runtime (gitignored) |
| `db_schema_snapshot.md` | Partial schema notes (gitignored) |
| `CURRENT_TASK.md` | Session status (gitignored) |
| `TASK_HISTORY.md` | Older task log (excluded) |
| `walkthrough.md` | Incident walkthrough |
| `AGENCY_COMMISSION_FLOW_README.md` | Untracked commission flow |
| `ADMIN_NOTIFICATION_SYSTEM_README.md` | Admin notifications |
| `ADMIN_PANEL_3_ROLES_DOC.md` | Admin roles |
| `ADMIN_VERIFICATION_TICK_API_DOC.md` | Verification API |
| `AGENCY_SALARY_REVERSAL_AUDIT_RECORD.md` | Salary reversal audit |
| `APP_STAFF_ROLES_VS_PANEL.md` | Staff roles |
| `COIN_SELLER_SYSTEM_DOC.md` | Coin seller |
| `COUNTRY_BANNER_AGENCY_DOC.md` | Country banners/agencies |
| `CP_GIFT_FLOW_API_DOC.md` | CP gifts |
| `CUSTOMER_SERVICE_DOCUMENTATION.md` | Customer service |
| `CUSTOMER_SERVICE_FLUTTER_INTEGRATION_BRIEF.md` | CS Flutter brief |
| `CUSTOMER_SERVICE_FRONTEND_HANDOFF.md` | CS frontend |
| `GAME_KING_FLUTTER_INSTRUCTIONS.md` | Game King |
| `GAME_KING_FLUTTER_INTEGRATION.md` | Game King |
| `INCIDENT_REFUND_REVIEW_README_2026_12_01.md` | Refund review |
| `OCTOBER_2026_AGENT_SALARY_PAYOUT_README.md` | Agent salary |
| `PAYOUT_STATUS_2026_09_H2.md` | Payout status |
| `PRIVATE_RED_ENVELOPE_API_DOC.md` | Red envelopes |
| `SALARY_ARCHITECTURE.md` | Salary architecture |
| `SELLER_COIN_EXCHANGE_API.md` | Seller exchange |
| `SPOOFING_INCIDENT_REVERSAL_README_2026_11_29.md` | Spoofing incident |
| `STAFF_DIRECTORY_FEATURE_DOCUMENTATION.md` | Staff directory |
| `STAFF_PAYOUT_OCTOBER_2026_README.md` | Staff payout |
| `SUD_BIG_EATER_BET_HOLD_DOC.md` | SUD Big Eater |
| `SVIP_SCORE_SYSTEM_DOC.md` | SVIP score |
| `TAGS_VS_BADGES_RESOLUTION_README.md` | Tags vs badges |
| `UNIQUE_ID_CONFLICT_PREVENTION_README.md` | Unique IDs |
| `USDT_PAYOUT_SYSTEM_README.md` | USDT payouts |
| `USER_ID_FIXES_README.md` | User ID fixes |
| `USER_SEARCH_REPAIR_2026_11_18.md` | Search repair |
| `WEEKLY_STARS_REWARD_DOC.md` | Weekly stars |
| `public/CUSTOM_THEMES_README.md` | Custom themes |
| `public/FCM_PUSH_README.md` | FCM setup |
| `public/PK_MODE_APP_API.md` | PK mode |
| `public/docs/CHAT_WEBSOCKET_DOCUMENTATION.md` | Chat WS (mentions port 8089) |
| `public/docs/GAMES_API_DOCUMENTATION.md` | SUD games |
| `public/docs/REVIEW_SYSTEM_INSTRUCTIONS.md` | Review rewards |
| `public/docs/outline.md` | Dark Party marketing outline |
| `public/docs/design.md` | Design notes |
| `public/docs/interaction.md` | Interaction notes |
| `server/wavegames/README.md` | WaveGames |
| `realtime-gateway/CLIENT_NOTES.md` | Realtime gateway notes |
| `.agent/README.md` | Agent pointer |
| `.agents/Archive/**` | Archived agent docs |
| `tools/figma-mcp-bridge/README.md` | Figma bridge |
| `public/tests/Antiban_API.postman_collection.json` | Postman collection |
| OpenAPI/Swagger | **None found** |
| Insomnia | **None found** |

---

## 5. Environment Variables & Config Files (NO SECRET VALUES)

No `.env` or `.env.*` files were found.

### Config / secret-bearing files

| Path | Tracked? | Role |
|---|---|---|
| `public/config.example.php` | Yes | Template DB + CORS + `API_TOKEN` |
| `public/config.php` | No, gitignored; present locally | Live DB connection |
| `public/config.local.php` | No; present locally | Local stub, not a real DB config |
| `public/config1.php`, `public/config_1.php` | Yes | Duplicate DB configs; `$pass` empty in this checkout |
| `public/admin/config.php` | Yes | Admin DB config; `$pass` empty here |
| `public/admin/src/config.php` | Yes | Admin DB + `BASE_URL` |
| `public/admin/src/pages/profile/config.php` | Yes | Nested admin DB config |
| `public/admin/src/app_config.php` | Yes | Hardcoded admin API host |
| `public/websocket_config.php` | Yes | WS DB from env or config.php |
| `public/db_connection_helper.php` | Yes | Shared MySQL helper |
| `public/email_config.php` | **Yes, tracked** | SMTP settings; password present, `<REDACTED>` |
| `public/email_config.sample.php` | Yes | Resend sample |
| `public/livekit_local_config.php` | **Yes, tracked** | LiveKit URL/key/secret `<REDACTED>` |
| `public/livekit_local_config.example.php` | Yes | Same LiveKit values `<REDACTED>` |
| `public/livekit_config_helper.php` | Yes | LiveKit loader; hardcoded fallback key `<REDACTED>` |
| `public/zego_config_helper.php` | Yes | Zego fallbacks `<REDACTED>` |
| `public/firebase_auth_config.php` | Yes | Points at `firebase_service_account.json` |
| `public/firebase_auth_config.sample.php` | Yes | Sample |
| `public/fcm_config.sample.php` | Yes | Sample; `fcm_config.php` **absent** |
| `public/firebase_service_account.json` | Absent | Required for FCM v1 |
| `public/google_play_service_account.json` | Absent | Required for Play IAP |
| `server/hiveplay/config.example.php` | Yes | Contains app key `<REDACTED>`; app_id `100210` |
| `server/hiveplay/config.local.php` | No; present locally | Big Star HivePlay app_id `100158`; key `<REDACTED>` |
| `server/hiveplay/config.oniza.php` | Yes | Oniza HivePlay creds `<REDACTED>` |
| `server/fahswe/config.example.php` | Yes | Fahswe app_id/channel; secret empty |
| `server/fahswe/config.local.php` | Absent | Needed if Fahswe enabled |
| `server/wavegames/wavegames_config.example.php` | Yes | App keys present; jwt_secret empty |
| `server/wavegames/wavegames_config.local.php` | Absent | Required to enable WaveGames |
| `server/leadercc/leadercc_config.example.php` | Yes | Signing key/test token `<REDACTED>` |
| `server/leadercc/leadercc_config.local.php` | Absent | Required for LeaderCC |
| `credentials.local.txt` | Local, gitignored | Keys: `HOST`, `USER`, `PASS`, `DOMAIN`, `SSH_KEY`, `WEB_ROOT`, `DB_NAME` |
| `public/run_websockets.sh` | **Tracked** | Hardcoded `DB_PASS` `<REDACTED>` |
| `public/sukoon_stability_guardian.sh` | Tracked | Same DB password `<REDACTED>` |
| `public/start_broadcast_message_websocket.sh` | Tracked | DB password + internal token `<REDACTED>` |
| `server/livekit-music-bot/bigstar-music-bot.service` | Tracked | Default `MUSIC_BOT_TOKEN` `<REDACTED>` |

### Environment / config keys

| Key | Where used | Flags |
|---|---|---|
| `$host`, `$user`, `$pass`, `$db` | `config.php` and copies | [REQUIRED] [APP-SPECIFIC] |
| `API_TOKEN` | `config.php`, admin configs | [REQUIRED] [APP-SPECIFIC] |
| `DB_HOST`, `DB_USER`, `DB_PASS`, `DB_NAME`, `DB_PORT`, `DB_SOCKET`, `DB_DIRECT` | WS/scripts/`db_connection_helper.php` | [REQUIRED] [APP-SPECIFIC] |
| `APP_CODE` | LiveKit, rooms, gifts, banners | [REQUIRED] [APP-SPECIFIC] expected `bigstar` |
| `APP_BASE_URL` | WS, gifts, chat, music | [REQUIRED] [APP-SPECIFIC] |
| `WS_PORT`, `GIFTS_WS_PORT`, `ROOMS_WS_PORT`, `POSTS_WS_PORT`, `USER_SEARCH_WS_PORT`, `CHAT_WS_PORT`, `CHANNEL_WS_PORT`, `GAME_WIN_WS_PORT`, `BROADCAST_MESSAGE_WS_PORT`, `AGENCY_WS_PORT` | WS workers | [REQUIRED] [SHARED - verify] ports |
| `WS_INTERNAL_TOKEN`, `GAME_WIN_WS_INTERNAL_TOKEN`, `BROADCAST_MESSAGE_WS_INTERNAL_TOKEN` | Internal push | [REQUIRED] [APP-SPECIFIC] |
| `LIVEKIT_URL`, `LIVEKIT_API_KEY`, `LIVEKIT_API_SECRET` | LiveKit helper | [REQUIRED] [APP-SPECIFIC] |
| `MUSIC_BOT_URL`, `MUSIC_BOT_PORT`, `MUSIC_BOT_TOKEN` | Music bot | [REQUIRED] if room music used [APP-SPECIFIC] |
| `API_CACHE_REDIS_HOST`, `API_CACHE_REDIS_PORT` | `api_cache_helper.php` | [OPTIONAL] falls back to APCu/file |
| `SMTP_*`, `OTP_*`, `IMAP_HOST` | `email_config.php` | [REQUIRED] for OTP [APP-SPECIFIC] |
| `RESEND_API_KEY` | sample email config | [OPTIONAL] |
| `FCM_SERVER_KEY`, `FCM_SERVICE_ACCOUNT_PATH` | FCM | [REQUIRED] for push [APP-SPECIFIC] |
| `FIREBASE_SERVICE_ACCOUNT_PATH` | Firebase auth | [REQUIRED] for Google/Firebase login [APP-SPECIFIC] |
| `GOOGLE_PLAY_SERVICE_ACCOUNT_JSON` / `GOOGLE_PLAY_SERVICE_ACCOUNT_PATH` | Play IAP | [REQUIRED] for Play coins [APP-SPECIFIC] |
| `SUD_APP_ID`, `SUD_SECRET_KEY`, `SUD_DEBUG`, `SUD_ENABLED`, `SUD_IS_TEST_ENV`, `SUD_GATEWAY_URL` | `games.php` | [APP-SPECIFIC] |
| `HIVEPLAY_ENABLED`, `HIVEPLAY_SKIP_CALLBACK_VERIFY`, `HIVEPLAY_DEBUG` | HivePlay | [APP-SPECIFIC] |
| `FAHSWE_API_SECRET`, `FAHSWE_APP_ID`, `FAHSWE_CHANNEL`, `FAHSWE_API_BASE`, `FAHSWE_ENABLED`, `FAHSWE_SKIP_CALLBACK_VERIFY` | Fahswe | [APP-SPECIFIC] |
| `WAVEGAMES_ENABLED` | WaveGames | [OPTIONAL] |
| `LEADERCC_ENABLED` | LeaderCC | [OPTIONAL] |
| `BAISHUN_APP_KEY` | `request_game_code.php` | [SHARED - verify] |
| `WEEKLY_CRON_TOKEN` | weekly reward API | [APP-SPECIFIC] |
| `PK_MODE_DURATION_SECONDS`, `PK_MODE_INVITE_TIMEOUT_SECONDS` | PK mode | [OPTIONAL] |
| `CP_ASSISTANT_USER_ID` | CP gifts | [APP-SPECIFIC] |
| `API_DEBUG_LOG` | login logging | [OPTIONAL] |
| `REALTIME_PORT`, `REALTIME_EMIT_PORT`, `REALTIME_EMIT_KEY` | realtime gateway | [OPTIONAL] |
| HivePlay local keys: `app_id`, `app_key`, `env`, `api_base`, `enabled`, `verify_callback_signature`, TTLs | `server/hiveplay/config.local.php` | [REQUIRED] [APP-SPECIFIC] |
| Zego `app_settings`: `zego_app_id`, `zego_server_secret` | admin Zego settings | [REQUIRED] if Zego rooms used [APP-SPECIFIC] |

Local `public/config.php` currently has `$host='localhost'`, `$user='root'`, empty `$pass`, `$db='bigstar_api'`. That is a local stub, not a documented production secret store.

---

## 6. Core Backend Modules & Endpoints

Architecture: procedural PHP. Each `public/*.php` file is usually both route and controller. Shared logic lives in `*_helper.php`. There is no framework router except `public/index.php` and nginx `try_files`.

Auth helpers:

- `public/session_auth_helper.php` — user `api_token`, optional single-device login
- `public/wallet_auth_helper.php` — wallet mutations
- `public/api_auth_helper.php` — static Bearer `API_TOKEN`
- `public/admin/src/admin_session_helper.php` — admin session/remember token
- Many older mobile endpoints still accept `user_id` in GET/POST. Treat auth as **Needs Manual Review** per endpoint.

### Summary table (core modules)

| Path | Responsibility | Auth Required | DB Tables Touched | External Service |
|---|---|---|---|---|
| `public/login.php`, `register.php`, `google_auth.php` | Account login/register | Issues session token | `users`, `user_coins`, roles/tags | FCM, Firebase/Google |
| `public/get_user_details.php`, `get_user_info.php` | Profile, tags, levels | Mixed | `users`, `user_tags`, backpack/VIP | none |
| `public/app_version_api.php` | Force update | No | `app_settings` | APK URL |
| `public/create_room.php` | Create room + seats | user_id | `rooms`, `room_seats` | LiveKit/Zego later |
| `public/join_room.php` | Join room | user_id + ban/kick checks | `rooms`, `room_participants`, seats | FCM optional |
| `public/room_bootstrap.php` | First-paint room snapshot | user_id | rooms/seats/participants/roles | none |
| `public/Leave_Room_API.php` | Leave room | user_id | rooms/seats | WS push |
| `public/get_rooms.php` | Room list + cache headers | viewer optional | `rooms` | Redis/APCu cache |
| `public/get_voice_token.php` | Zego or LiveKit token | user_id | `rooms`, `app_settings` | Zego / LiveKit |
| `public/get_livekit_token.php` | LiveKit token | user_id | `livekit_tokens` | LiveKit |
| `public/Room_Seats_Management_API.php`, `seat_websocket.php` | Seats/mic | WS session | `room_seats` | LiveKit music bot |
| `public/send_gift.php`, `lucky_gift_api.php` | Gift send / lucky gifts | wallet auth | `gifts`, `gift_transactions`, wallets | WS gifts |
| `public/get_gifts.php`, `get_all_gifts.php`, `mall_api.php` | Catalogs | mostly public | `gifts`, `mall_items` | cache |
| `public/User_Coins_Balance_API.php` | Wallet read | mixed | `users`, `user_coins` | none |
| `public/withdrawal_system.php` | USDT withdrawals | wallet/user | `withdrawal_requests`, payment methods | none on-chain in-repo |
| `public/coin_seller_api.php` | Seller transfers | session/wallet | seller tables, wallets | assistant messages |
| `public/vip_system_api.php`, `svip_system_api.php` | VIP/SVIP | wallet for exchange | VIP/SVIP tables | none |
| `public/agency_manager.php`, `agency_pk_api.php` | Agencies / PK event | mixed/admin | agencies, PK tables | none |
| `public/customer_service_api.php` | Support tickets | user/admin | CS tables | assistant/FCM |
| `public/admin_*.php` | Admin APIs | admin session and/or token | many | none |
| `public/admin/` | Web admin | admin session | `admins`, `admin_permissions` | none |
| `public/games.php`, `sud_big_eater_*.php` | SUD games/webhooks | SUD signature | game tables, wallets | SUD |
| `public/hiveplay_*.php` + `server/hiveplay/` | HivePlay wallet callbacks | HivePlay signature | hiveplay_* , wallets | HivePlay |
| `public/fahswe_*.php` + `server/fahswe/` | Fahswe callbacks | HMAC | fahswe settlements, wallets | Fahswe |
| `public/wavegames_*.php`, `public/wave/game/*` | WaveGames | JWT | wallets | WaveGames |
| `public/leadercc_*.php` + `server/leadercc/` | LeaderCC | signed callbacks | leadercc_* , wallets | LeaderCC |
| `public/verify_play_coin_purchase.php` | Google Play coins | wallet auth | `play_iap_orders`, wallets | Google Play |
| `public/send_email_otp.php`, `verify_email_otp.php` | OTP | public | `email_otp` | SMTP |
| `public/upload_image.php` and upload_* | Media uploads | mixed | none / path fields | local disk `uploads/` |
| `public/backend_gate.php` | Kill switch via gist | prepend | none | GitHub gist |
| `public/api_cache_helper.php` | Response cache | n/a | none | Redis/APCu/file |
| 8 WS workers | Realtime | mixed | corresponding domain tables | nginx WS proxy |

Admin UI entry points: `public/admin/index.php` -> `login/` or `src/`. Feature pages live under `public/admin/src/pages/profile/`.

Backup/legacy copies that should not be treated as live routes: `login-backup.php`, `register-backup.php`, `seat_websocket(backup).php`, `lucky_gift_api(backup).php`, `gift_102_backup.php`, `mall_management_backup.php`, `get_all_gifts_websocktes backup.php`, `Complete get_gifts.php`.

---

## 7. External Services, Bots & Real-Time Integrations

| Integration | Config / code | Big Star coupling |
|---|---|---|
| LiveKit voice | `public/livekit_config_helper.php`, `public/livekit_local_config.php`, `get_livekit_token.php` | URL `wss://livekit.bigstarvoice.online`; rooms `bigstar_room_{id}`; identity = user id |
| LiveKit music bot | `server/livekit-music-bot/bot.mjs`, systemd unit | Joins as `music-bot-{roomId}`; needs Node + ffmpeg; port 28110 |
| ZegoCloud | `zego_config_helper.php`, `zego_sdk/`, `get_zego_token.php` | Fallback App ID is labeled Sukoon/Shaheen unless `app_settings` override; Oniza IDs also hardcoded |
| Agora / Tencent leftovers | `agora_token.php`, `tencent_rtc_token.php` | Present; confirm if still used |
| PHP Ratchet WebSockets | `run_websockets.sh`, 8 workers | Ports 28079-29094; `APP_CODE=bigstar` |
| Optional Socket.IO gateway | `realtime-gateway/server.js` | Health `/health`; default app name `sukoon` |
| Redis | `api_cache_helper.php`, guardian script | Optional cache; default `127.0.0.1:6379` |
| Firebase / FCM | `fcm_send_helper.php`, missing JSON/config | Push disabled until credentials exist |
| SMTP | `email_config.php` | `mail.privateemail.com`, from `support@bigstarvoice.online` |
| Google Play Billing | `google_play_purchase_helper.php` | Package `com.pakbyte.bigstarapp`; products `coins_usd_099/499/999` |
| HivePlay | `server/hiveplay/` | Production local app_id `100158`; callbacks `/hiveplay_get_sstoken.php`, `/hiveplay_get_user_info.php`, `/hiveplay_change_balance.php` |
| Fahswe | `server/fahswe/` | Callbacks `fahswe_user_callback.php`, `fahswe_settlement_callback.php` |
| WaveGames | `server/wavegames/` | Org URL `https://bigstarvoice.online`; wallet `/wave/game/userInfo`, `/wave/game/submitFlow` |
| LeaderCC | `server/leadercc/` | Catalog icons under `https://bigstarvoice.online/assets/games/leadercc` |
| SUD / Baishun | `games.php`, `sud_big_eater_*` | Webhooks `/games.php/update_score`, `/games.php/notify`, `/notify.php` |
| Backend kill switch | `backend_gate.php` | GitHub gist raw URL tied to `Hamzarashid` |
| Gmail Apps Script mail | `staff_app_gmail_apps_script.js`, `oniza_staff_mail_apps_script.gs` | Sister-app mail leftovers |
| APK hosting | `public/apk/`, `app_version_api.php` | Store URL `https://bigstarvoice.online/apk/` |
| Deep links | `public/.well-known/assetlinks.json` | Currently lists Love Star / Sukoon packages, **not** `com.pakbyte.bigstarapp` |

HivePlay example config app_id `100210` does **not** match local Big Star app_id `100158`.

---

## 8. Database Layer

| Item | Value |
|---|---|
| Engine | MySQL 8.x, `utf8mb4` / `utf8mb4_unicode_ci` |
| Schema name | `bigstar_api` |
| Connection files | `public/config.php`, `public/db_connection_helper.php`, `public/websocket_config.php`, admin config copies |
| Query helper | `scripts/db.ps1` (gitignored) |
| Bootstrap dump | `public/shaheen_api_full_schema.sql` — empty schema named Big Star / `bigstar_api` |

### Schema dump tables (`public/shaheen_api_full_schema.sql`)

`users`, `customer_service_queries`, `customer_service_messages`, `customer_service_query_reads`, `unique_id_change_history`, `admins`, `remember_tokens`, `admin_permissions`, `admin_logs`, `room_profile_image_bans`, `user_profile_image_bans`, `bd_developers`, `user_coins`, `coin_transactions`, `coin_conversions`, `admin_coin_transactions`, `gifts`, `gift_transactions`, `lucky_gift_spins`, `cp_weekly_ranking`, `rooms`, `room_mic_seat_options`, `room_participants`, `room_seats`, `room_messages`, `room_blocked_users`, `room_kickouts`, `user_bans`, `daily_seat_activity`, `room_emoji_tabs`, `room_emojis`, `room_songs`, `room_themes`, `room_theme_requests`, `room_theme_applications`, `user_theme_purchases`, `agencies`, `agency_members`, `agency_requests`, `bd_agencies`, `bd_voice_agency_agencies`, `bd_voice_agencies`, `bd_voice_agency_members`, `bd_voice_agency_monthly`, `user_follows`, `user_posts`, `post_likes`, `post_comments`, `post_hashtags`, `moments`, `moment_likes`, `moment_comments`, `profile_visitors`, `user_tags`, `chatrooms`, `chat_messages`, `chat_presence`, `chat_conversations`, `chat_message_status`, `chat_blocked_users`, `admin_messages`, `user_messages`, `channels`, `channel_members`, `channel_messages`, `channel_activity_logs`, `families`, `family_members`, `family_requests`, `family_sending_stats`, `family_levels`, `family_gift_transactions`, `family_settings`, `family_coin_transactions`, `family_vip_rewards`, `vip_levels_config`, `user_vips`, `vip_daily_rewards`, `vip_media_assets`, `svip_levels_config`, `user_svips`, `user_svip_equipment`, `svip_daily_rewards`, `svip_media_assets`, `vip_items`, `user_vip_items`, `mall_items`, `backpack`, `backpack_profile_pictures`, `badges`, `admin_badges`, `user_admin_badges`, `roles`, `role_assets`, `user_roles`, `sticker_categories`, `stickers`, `custom_room_themes`, `room_theme_purchases`, `room_active_themes`, `theme_purchase_history`, `lucky_bags`, `lucky_bag_entries`, `game_tokens`, `game_reports`, `game_transactions`, `game_scores`, `game_notifications`, `game_codes`, `payment_methods`, `banks`, `withdrawal_requests`, `withdrawal_records`, `banners`, `listings`, `email_otp`, `user_login_ips`, `ip_mac_bans`, `ban_appeals`, `daily_signin_state`, `daily_signin_history`, `app_settings`, `feedback`, `apk_uploads`, `account_deletion_requests`, `account_deletions`, `broadcast_message_settings`, `broadcast_messages`, `zegocloud_tokens`, `agora_token_logs`

The dump is **not** a complete live schema. Many later tables are created by SQL files or runtime `CREATE TABLE IF NOT EXISTS` in PHP.

### Migrations / SQL files

| Path | Purpose |
|---|---|
| `public/shaheen_api_full_schema.sql` | Empty bootstrap schema + VIP/SVIP/admin seed |
| `public/bigstar_schema_repair_2026_10_07.sql` | Repair + weekly room / HivePlay / salary tables; stored procedures `bigstar_add_column`, `bigstar_add_index` |
| `public/bigstar_profile_album_migration_2026_10_28.sql` | `users.album_photos` |
| `public/user_dp_ban_lock_migration_2026_10_29.sql` | DP ban columns |
| `public/room_dp_ban_lock_migration_2026_10_29.sql` | Room DP ban procedure |
| `public/user_profile_image_bans_migration_2026_10_29.sql` | Profile image bans |
| `public/room_profile_image_bans_migration_2026_10_29.sql` | Room profile image bans |
| `public/svip_score_schema.sql` | SVIP score column/ledger; procedure `add_svip_score_column` |
| `public/svip_system_schema.sql`, `public/svip_equipment_schema_2026_10_13.sql` | SVIP |
| `public/vip_system_schema.sql` | VIP |
| `public/customer_service_schema_2026_10_13.sql` | CS |
| `public/fcm_setup_schema.sql` | `users.fcm_token` |
| `public/game_win_tables.sql` | Game win announcements |
| `public/lucky_bag_schema.sql` | Lucky bags |
| `public/mic_themes_schema.sql`, `public/mic_theme_duration_prices_schema.sql` | Mic themes |
| `public/custom_room_themes_schema.sql` | Custom themes |
| `public/rooms_launch_banners_schema.sql` | Launch banners |
| `public/review_rewards_schema.sql` | Review rewards |
| `public/user_ban_history_schema.sql` | Ban history |
| `public/bd_voice_agency_schema.sql` | BD voice agency |
| `public/create_room_kickouts_table.sql` | Kickouts |
| `public/seat_sending_schema.sql` | Seat receiving counters |
| `public/add_banner_audio_support.sql` | Banner audio |
| `public/repair_altered_user_ids_999_1000.sql` | Incident repair, not bootstrap |
| `migrations/2026_12_23_rooms_effect_flags.sql` | Room effect flags |
| `migrations/20261223_global_gifts.php` | Global gift columns |
| `migrations/20261130_incident_reconciliation.sql` | Incident ledger |
| `sql/agency_pk_schema.sql` | Agency PK |
| `sql/official_ranking_schema.sql` | Official ranking |
| `sql/private_red_envelopes_schema.sql` | Private red envelopes |
| `sql/tag_management_schema.sql` | Tags catalog + seed |
| `sql/anti_ban_2026_11_24.sql` | Anti-ban columns |
| `sql/staff_role_requests_2026_11_24.sql` | Staff role requests |
| `sql/ranking_ongoing_2026_12.sql`, `sql/ranking_deadline_2026_12.sql` | Ranking event windows |
| `sql/room_weekly_gift_indexes_2026_12.sql` | Indexes |
| `sql/weekly_room_reward_correction_batch.sql` | Operational correction template, not bootstrap |
| `family_profile_admin_role_2026_11_24.sql` | Family admin role enum |

No production views were found. Triggers exist only in tests.

### Seed / default data required for a clone

| Source | Seed |
|---|---|
| `shaheen_api_full_schema.sql` | VIP levels 1-8, SVIP levels 1-8, default admin username `admin` with bcrypt hash; schema comment documents a default password `<REDACTED>` |
| `sql/tag_management_schema.sql` | Tag catalog including `Big Star` |
| `public/user_role_helper.php` / `role_api.php` | Roles created on demand: Manager, Assistant Manager, Super Admin, Admin, BD, coins seller |
| `public/room_weekly_level_helper.php` | Inserts `room_weekly_level_config` at runtime |
| `public/seed_gifts_in_clone_project.php` | Gift catalog; downloads missing media from `https://onizavoice.online/` |
| `public/seed_mall_in_clone_project.php` | Mall catalog; same Oniza download fallback |
| `public/seed_lucky_gifts_in_clone_project.php` | Lucky gifts + `app_settings` |
| `public/seed_stickers.php`, `public/seed_test_banner.php` | Stickers / test banner |
| `public/gifts_live_seed.json`, `lucky_gifts_live_seed.json`, `mall_items_live_seed.json` | Seed JSON present |
| Banners, payment methods, SUD/Zego/HivePlay settings | Not fully seeded in the empty dump; many are admin-managed `app_settings` rows |

There is **no** full production data dump in the repo.

---

## 9. Hardcoded "Big Star" & Environment Coupling Audit

Case-insensitive search across project-owned text files, excluding `vendor/`, `node_modules/`, `.git/`, `graphify-out/`, `.incident-private/`: **363 files** matched `bigstar|big star|big_star|big-star|bigstarvoice`.

### Unique coupling values

| Matched value | Safe to rename? |
|---|---|
| `bigstarvoice.online`, `www.bigstarvoice.online`, `api.bigstarvoice.online` | Needs Manual Review |
| `livekit.bigstarvoice.online` | Needs Manual Review |
| `bigstar_room_*` | Needs Manual Review; must stay unique vs sister apps |
| `bigstar_api` | Needs Manual Review |
| `/var/www/bigstar`, `/var/www/bigstar/public`, `/var/www/bigstar_backups/` | Needs Manual Review |
| `bigstar-websockets.service`, `bigstar-music-bot.service`, cron lock names | Needs Manual Review |
| `APP_CODE=bigstar` | Needs Manual Review |
| `com.pakbyte.bigstarapp` | Needs Manual Review |
| `com.pakbyte.lovestar` in `room.php` / assetlinks | Needs Manual Review; leftover brand |
| `support@bigstarvoice.online`, `info@bigstarvoice.online`, `Big Star.service@gmail.com` | Needs Manual Review |
| `64.227.147.138` and `64.227.156.190` | Needs Manual Review; two different hosts documented |
| HivePlay app_id `100158` | Needs Manual Review |
| Backend gate gist URL | Needs Manual Review |
| Sister brands still in code: Sukoon, Oniza, Drozly, Foorparty, Kingstar, Love Star, Shaheen, Fairy Star, Flex Star | Needs Manual Review |

### Compact operational table

| File Path | Line(s) | Matched Value | Safe to Rename or Needs Manual Review |
|---|---|---|---|
| `README.md` | 3,18,27-33,55,60 | domain, `bigstar_api`, host `64.227.147.138` | Needs Manual Review |
| `AGENTS.md` | 6-9 | domain, LiveKit, `64.227.156.190`, `/var/www/bigstar`, `bigstar_api` | Needs Manual Review |
| `SERVER_CONTEXT.md` | 9-17,39-41 | same production topology, second IP | Needs Manual Review |
| `bigstarvoice.conf` | 7-8,176-198 | domain, app root, Let’s Encrypt paths | Needs Manual Review |
| `nginx.conf` | 7-8,178-200 | domain, app root, cert paths | Needs Manual Review |
| `public/.user.ini` | 5 | `/var/www/bigstar/public/backend_gate.php` | Needs Manual Review |
| `public/index.php` | 6 | `api.bigstarvoice.online` | Needs Manual Review |
| `public/config.example.php` | 8,25-31 | `bigstar_api`, CORS hosts | Needs Manual Review |
| `public/config.php` | 8 | `bigstar_api` | Needs Manual Review |
| `public/db_connection_helper.php` | 42,47,114 | `bigstar_api`, IP `64.227.147.138` | Needs Manual Review |
| `public/livekit_config_helper.php` | 7,27-30,59,124 | LiveKit URL, `bigstar_room_*` | Needs Manual Review |
| `public/livekit_local_config.php` | 6-8 | LiveKit URL + keys `<REDACTED>` | Needs Manual Review |
| `public/run_websockets.sh` | 9,16-17,21-25,98,104 | service paths, DB, domain | Needs Manual Review |
| `public/bigstar-websockets.service` | 8-11 | `/var/www/bigstar/public` | Needs Manual Review |
| `ops/bigstar-weekly-rewards.cron` | 5 | cron path/lock | Needs Manual Review |
| `ops/bigstar-customer-service-reminders.cron` | 1 | cron path/lock | Needs Manual Review |
| `scripts/bigstar-cosmetic-expiry.service` | 9-10 | app path | Needs Manual Review |
| `server/livekit-music-bot/bigstar-music-bot.service` | 7-8 | bot path | Needs Manual Review |
| `public/email_config.php` | 7-20 | support mailbox, logo URL, brand copy | Needs Manual Review |
| `public/google_play_purchase_helper.php` | 23,40 | `com.pakbyte.bigstarapp` | Needs Manual Review |
| `public/app_version_api.php` | 32-33 | APK URL, Big Star update text | Needs Manual Review |
| `public/room.php` | 28-31 | Big Star host mapped to `com.pakbyte.lovestar` | Needs Manual Review |
| `public/.well-known/assetlinks.json` | 6,19,31 | Love Star / Sukoon packages | Needs Manual Review |
| `public/admin/src/app_config.php` | 4,13,36-41 | hardcoded admin API host | Needs Manual Review |
| `public/platform_brands_helper.php` | 17-21 | Sukoon key labeled Big Star, all hosts set to `bigstarvoice.online` | Needs Manual Review |
| `public/backend_gate.php` | 8-9 | gist URL, `/tmp/bigstar-backend-gate.json` | Needs Manual Review |
| `public/api_cache_helper.php` | 19 | `/tmp/bigstar-redis-down.stamp` | Safe to Rename after verifying cache keys |
| `server/hiveplay/config.local.php` | 9 | app_id `100158` | Needs Manual Review |
| `server/hiveplay/config.php` | 161,169-175 | callback base URL | Needs Manual Review |
| `server/wavegames/README.md` | 12,33,53-54 | org/callback URLs | Needs Manual Review |
| `server/leadercc/leadercc_config.example.php` | 34 | icon base URL | Needs Manual Review |
| `docker/docker-compose.yml` | 12,26 | `/var/www/bigstar/public` | Needs Manual Review |
| `credentials.local.txt` | HOST line | `64.227.147.138` | Needs Manual Review |
| `public/privacy.php`, dashboard/legal HTML | many | support email + brand | Needs Manual Review |
| Admin profile pages | many | hardcoded `https://bigstarvoice.online/...` | Needs Manual Review |
| Docs listed in section 4 | many | domain / IP / DB name | Safe to Rename in docs after code is updated |

Tracked files that contain live secrets and must be rotated for a clone: `public/email_config.php`, `public/livekit_local_config.php`, `public/livekit_local_config.example.php`, `public/run_websockets.sh`, `public/sukoon_stability_guardian.sh`, `public/start_broadcast_message_websocket.sh`, `server/hiveplay/config.example.php`, `server/leadercc/leadercc_config.example.php`, `public/zego_config_helper.php`, music-bot/realtime default tokens.

---

## 10. Runtime Requirements & Boot Verification

### Production requirements found in repo docs/configs

| Component | Requirement |
|---|---|
| OS | Linux server |
| Web | Nginx + PHP-FPM |
| PHP | 8.3 (`/usr/bin/php8.3`, `php8.3-fpm`) |
| PHP extensions | mysqli required; Docker image also installs pdo_mysql, gd, zip, opcache, redis, apcu |
| Composer | Root + `public/` installs |
| MySQL | 8.x, schema `bigstar_api` |
| Redis | Optional for API cache; guardian tries to keep `redis-server` up |
| Node | Music bot (`@livekit/rtc-node` 0.13.24); optional realtime gateway |
| ffmpeg | Required by music bot |
| systemd | `bigstar-websockets.service`, music bot, cosmetic expiry timer |
| Certbot/Let’s Encrypt | Referenced by nginx configs |

Local audit machine: PHP 8.4.23, Node v24.11.1, Composer 2.10.2. ffmpeg missing. `vendor/` missing.

### Boot / verify steps documented in-repo

Local/dev minimum, inferred from files actually present:

1. `composer install` in repo root and in `public/`
2. Copy `public/config.example.php` -> `public/config.php` and set DB
3. Import `public/shaheen_api_full_schema.sql`
4. Apply later SQL/migrations in section 8
5. Place uploads/media
6. Start PHP against `public/`

Production steps documented:

1. Nginx site from `bigstarvoice.conf` or `nginx.conf`, document root `/var/www/bigstar/public`
2. `composer install` so `public/vendor/autoload.php` exists
3. Install systemd unit `public/bigstar-websockets.service`
4. Install cron files from `ops/`
5. Install music bot unit + `npm install` in `server/livekit-music-bot`
6. Optional: `scripts/qa_check.ps1`

Health checks found:

| Check | Path |
|---|---|
| Admin health monitor | `public/admin/src/pages/profile/api_health_monitor.php` using `health_monitor_helper.php` |
| Probed APIs | gifts, rooms, login, wallet, mall, banners, `/realtime/health` |
| QA script | `scripts/qa_check.ps1` hits `badge_api.php`, `role_api.php`, `get_user_details.php`, WS service, DB ping |
| Guardian | `public/api_guardian.sh` probes `get_rooms.php` |
| Dedicated public `/health.php` | **Not found** |
| Realtime gateway | `GET /health` on port 3101 |

`public/info.php` is `phpinfo()` and should not be exposed.

---

## 11. Ambiguities / Missing Files Check

A clean clone cannot boot from Git alone. Missing or inconsistent items actually observed:

1. **No `.env.example`**. Runtime uses PHP config files + process env.
2. **`public/config.php` is gitignored**. Only `config.example.php` is tracked.
3. **Firebase/FCM files absent**: `fcm_config.php`, `firebase_service_account.json`.
4. **Google Play service account absent**.
5. **Provider local configs absent**: Fahswe, WaveGames, LeaderCC. HivePlay local config exists only on this machine and is gitignored.
6. **`vendor/` and `public/vendor/` absent locally**.
7. **Music bot and realtime gateway have no lockfiles and no `node_modules`**.
8. **`deploy/` is empty**, but README refers to `deploy/bigstarvoice.conf`, `deploy/bootstrap-server.sh`, `deploy/credentials.local.txt`. Nginx files actually live at repo root.
9. **`scripts/` and `tools/` are gitignored**, except two cosmetic-expiry systemd files. Clone will not get `deploy.ps1` / `db.ps1` / `ssh.ps1`.
10. **Uploads are gitignored**. Local checkout has some media, but logos/APK dirs are incomplete. Seed scripts download from **Oniza**, not Big Star.
11. **`public/cosmetics/` missing** while nginx serves it.
12. **No LiveKit server config** in repo, only client URL/keys.
13. **No crontab dump** covering every cron PHP file. Only two `ops/*.cron` files exist. Other jobs exist as PHP (`cron_cosmetic_expire.php`, `cron_withdrawal_expire.php`, `private_red_envelope_cron.php`, `auto_expire_themes.php`, HivePlay CLIs, salary CLIs) without matching cron files in-repo.
14. **No full production SQL dump**. Bootstrap schema is incomplete versus live tables created at runtime.
15. **Roles/banners/payment methods/admin permissions** are not fully seeded.
16. **Two production IPs** are documented.
17. **HivePlay example app_id `100210` vs local `100158`**.
18. **WebSocket public ports disagree** across `SERVER_CONTEXT.md` (33083+), nginx path proxies, docker plain 8083+, health monitor 8083+, and chat docs 8089.
19. **Sister-app leftovers** remain: Oniza web, Foorparty/Oniza WS units, Sukoon Zego fallback, Love Star package IDs, Shaheen schema filename, Dark Party dashboard docs.
20. **Default admin seed** is in the schema dump; password must be changed for any new app.
21. **Broadcast WS script uses php8.2**, while the rest of production docs use php8.3.
22. **Backend kill switch** depends on an external GitHub gist.
23. **Admin health monitor** expects `/realtime/health`, which is not defined in `bigstarvoice.conf`.
24. Working tree is dirty; clone prompt should decide whether uncommitted README/PDF/commission doc belong in the new app.

Skipped during the original audit: production SSH, live DB queries, and opening secret file contents beyond key names. Risk: several tracked files already contain live credentials; a clone must rotate them rather than reuse them.
