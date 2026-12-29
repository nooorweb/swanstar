# User search repair — 18 November 2026

The existing app can keep its current build. These fixes use the existing PHP endpoints and request/response envelopes.

## Confirmed production failure

`CEO` is the current `users.unique_user_id` of user `60019630`, an active global coin seller. Another user (`30044227`) has the username `ceo`.

Nginx access logs show the Dart client calling `get_user_info.php?user_id=CEO` and `get_user_details.php?user_id=CEO&detailed=true`, returning HTTP 500. The error log identifies the cause:

```text
Call to undefined function svip_equipment_payload()
in /var/www/swanstar/public/get_user_details.php:261
```

The production profile includes `svip_equipment_helper.php`, but the deployed helper does not define that function. This shared profile failure affects all roles, including Coin Agency and BD Center, for numeric and alphanumeric identifiers.

The screenshot's Freight Forwarding screen also has an existing dedicated validation API: `coin_seller_api.php?action=check_receiver` (aliases: `lookup_receiver`, `confirm_receiver`). The request logs establish that profile lookup is failing; the screenshot alone cannot establish which requests a particular button sent.

## Existing paths and repairs

| Path | Result |
|---|---|
| `get_user_info.php` → `get_user_details.php` | Implement the missing SVIP payload helper; align the local profile with production's SVIP call and refresh equipment on cached profiles. Existing string ID resolution remains in place. |
| `coin_seller_api.php` receiver validation and coin transfer | Normalize ID references and deterministically prefer an exact Unique ID over a matching username. Preserve username/history fallback. Reject references that do not resolve to an existing user. |
| `coin_seller_api.php` seller lists | Include `unique_user_id` in existing search predicates. |
| `search_api.php`, `user_search.php` | Existing shared HTTP helper already supports both identifiers, without a role restriction; covered by regression tests and live QA. |
| `search_users.php` | Set the default action to `search_users`; previously a request with only `q` returned API help instead of users. |
| `user_search_websocket.php` | Correct 19 parameter bindings to use 19 matching type characters. |
| `admin_room_manager.php`, `room_user_manager.php` | Extend existing user search predicates to include internal User ID and Unique ID. |
| `manager_merchant.php` | Include both IDs and apply identical bound search/country predicates to pagination counts. |
| BD/agency confirmation and staff lookup helpers | Existing lookup paths accept string Unique IDs; no new API or app routing is required for the shared profile repair. |

Coin transfer permissions, category/country checks, suspended seller restrictions, and role authorization remain in force. Finding an account does not grant permission to transfer coins to it.

## Verification

- PHP syntax checks and `git diff --check` passed.
- `tests/user_search_regression_test.php` passed against an isolated local MariaDB instance using PHP 8.4. It covers CEO/numeric lookup, case/whitespace normalization, a conflicting username, historical IDs, unknown/malformed IDs, HTTP helpers, WebSocket bindings, room membership exclusions, seller suspension filtering, merchant pagination, and active/expired/inactive SVIP equipment.
- Existing `tests/unique_id_validation_test.php` and `tests/unit_test_seller_coin_exchange.php` passed.
- Production PHP 8.3 lint passed for all eight deployed files.
- Live HTTP QA passed 31 checks: both ID formats across full/lite/cached profiles, receiver-confirmation aliases, user/room/seller/merchant searches, legacy aliases, canonical QA badges and roles, and additional numeric/short Unique IDs.
- Internal WS and public `wss://swanstarvoice.online/ws/search` passed CEO, numeric ID, and no-match queries (six checks). Only the search worker was reloaded through the existing watchdog; the other seven workers stayed running.
- Both services are active, all eight worker ports are listening, and `scripts/db.ps1` returned a successful health probe and the expected CEO account.
- SHA-256 checks matched all eight deployed files and confirmed the production profile file remained unchanged.

## Production deployment

Deployment was explicitly authorized and completed on Swan Star (`<CHANGE_ME_HOST>`) on 18 November 2026. PHP-FPM was gracefully reloaded. No coin-transfer actions were used for QA.

The production `get_user_details.php` already has the SVIP calls and differs from the checkout in album, agency, and tag handling. Its contents were preserved; the missing payload definition was deployed in `svip_equipment_helper.php`. The local profile integration is retained in Git for checkouts of this branch.

The production `coin_seller_api.php` also differs from Git in its pre-existing coin-transfer authorization block. Deployment applied only the seller-search predicate change to that production file. No authorization behavior was changed by this release.

Backups:

- `/var/www/swanstar_backups/backup_20261118_203612` — seven PHP files.
- `/var/www/swanstar_backups/backup_20261118_204157` — legacy search alias.

No Flutter rebuild, APK release, dependency build, or new database migration is needed.
