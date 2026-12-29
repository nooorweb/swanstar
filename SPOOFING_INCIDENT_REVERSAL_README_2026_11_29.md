# Big Star spoofing incident: executed response and before/after report

Production: `<CHANGE_ME_HOST>`, `newapp_api`, `newapp.online`. Reversal committed **2026-11-29 17:21:39 UTC / 22:21:39 Asia/Karachi**; completion audit row `3478`.

## December 1 update: Noor refunded; other accounts reviewed only

The owner subsequently authorized returning Noor's retained disputed diamonds. **271,194,779.07 diamonds were credited to 10051792 at 15:22:18 Pakistan time on December 1**, leaving **132,474,135.93 diamonds** of supported incident recovery deducted. The old uncollected 2,400,000-diamond claim was cancelled without another wallet credit. Transaction wallet: 4,800,000.00 → **275,994,779.07 diamonds**, with gold unchanged at 101,748.30. Incident adjustments 2619/2620 and admin coin receipt 769 record the correction.

The [current refund review README](INCIDENT_REFUND_REVIEW_README_2026_12_01.md) preserves the complete calculation, backup and audit references, and **437,117,554.28 diamonds across 11 other accounts** for possible future owner review. No other account was refunded in this follow-up. The return of a disputed deduction does not certify that its entire source was genuine. Overall personal deductions now retained are 1,074,275,499.36 gold and 986,784,420.87 diamonds; the remaining uncollected owner claim is x's 2,800,759 diamonds.

The November 30 and earlier December 1 PDFs and the historical sections below describe their original snapshots. Their Noor deduction of 403,668,915.00 is superseded by this correction; use the current README for the latest state.

## November 30 owner instruction: retain original personal deductions

On November30 the owner explicitly superseded the restitution policy: retain the original Admin/Codex deductions for the14 named personal accounts. The owner separately confirmed **personal accounts only**, excluding the four seller exchange pools. This is an owner-directed administrative decision, **not new evidence that the previously unsupported amounts are fraudulent**.

Before applying it, a fresh full backup completed at **2026-11-30 12:30:37 UTC /17:30:37 PKT**: `/var/www/newapp_backups/reaudit_owner_20261130T122953Z/newapp_api.sql`, **1,615,843,630 bytes**, SHA256 `fce21c60e64eeb99d080f72212b95d5c401b51d9b6e36434aa8e381782727b9e`. Temporary MySQL fixture commit/repeat tests and a production rollback passed before the audited live commit.

The new step reversed only outstanding net personal restitution: earlier reclaims were subtracted, and newly missed proceeds already recovered were not charged again. **17 asset-level adjustments across13 accounts** collected **588,153,140.69 gold /708,312,333.35 diamonds**. Black Wolf required no further reversal because its earlier restitution had already been reclaimed. Balances were capped at available native funds; **5,200,759 diamonds remain pending**: Noor10051792 **2,400,000**, x60062249 **2,800,759**. These are `owner_policy_shortfall` records, not automatic external-cash debt or future wallet debits.

| Current personal-wallet reconciliation | Gold | Diamonds |
| --- | ---: | ---: |
| Retained after the evidence re-audit, before new owner policy | 486,122,358.67 | 549,666,866.59 |
| Additional owner-directed reinstatement actually collected | 588,153,140.69 | 708,312,333.35 |
| **Total personal deductions now retained** | **1,074,275,499.36** | **1,257,979,199.94** |
| Pending reinstatement, not collected | 0.00 | 5,200,759.00 |

Seller pools, merchant stock and account restrictions were preserved. MR AWAN and HUSSAIN personal gold/diamonds are0/0 after this step; Arham was not in the14-account reinstatement list and remains unchanged by it. No new bans or holds were imposed. The rows in `incident_reconciliation_adjustments` use `owner_policy_deduction` /`owner_policy_shortfall` to keep this instruction distinct from evidence-supported recovery.

The client-ready [complete incident and independent re-audit PDF](reports/incidents/2026-11-30/Big_Star_Spoofing_Incident_and_Reaudit_2026-11-30.pdf) contains root-cause/sender-identity limits, custody-flow diagrams, before/after wallets, original/new deductions, agencies, withdrawals, dollar/ranking snapshots, security controls and unresolved findings. Complete sanitized schedules are embedded in the PDF. [Report verification](reports/incidents/2026-11-30/verification.json) records its hash and financial totals. Latest live50+50 ranking rows were again matched independently to SQL after the policy step.

The final PDF has37 pages and includes279 user-asset rows,91 agencies,62 withdrawal requests and46 root gift records. Its SHA256 is `3245fdea5d82813458036ca71fb49dbe64d5a7793836da11099607d5f6a8505e`. PDF layout, embedded archive integrity and financial totals were checked. Current verification passed11 incident-earnings checks,67 Agency PK workflow checks and17 Official Ranking API checks. The older Official Ranking workflow suite fails a pre-existing dollar-boundary fixture after8 successful checks; the same failure was reproduced using the unchanged Git HEAD helper. It is not reported as passed, and no eligibility behavior was changed to satisfy that fixture.

The sections below preserve the earlier policy and snapshot history. Their restitution totals and balances are not the latest owner-policy state. **Complete fraud/source and external-cash reconciliation remains unresolved**; the higher administratively retained totals must not be described as wholly proven fraud or verified bank recoveries.

## November 30 independent re-audit: current corrections

This section supersedes the historical wallet totals below. The recorded corrections reconcile; **complete source and external-cash reconciliation remains open**. The source replay ends at the fresh snapshot cutoff **2026-11-30 08:26:58 UTC / 13:26:58 Pakistan time**; new deductions additionally require evidence that those funds survived until execution.

The verified full pre-correction backup is `/var/www/newapp_backups/reaudit_20261130T082659Z/newapp_api.sql`, 1,608,593,651 bytes, SHA256 `bf7f71a01b50e4856332eb478840e7763a68b2dcfa8297569a474e21f0b2f4f1`. Both full restores were tested in isolated MySQL instances with networking/event scheduling disabled. Original November 29 evidence is preserved.

| Personal-wallet accounting | Gold | Diamonds |
| --- | ---: | ---: |
| Previous incident deductions, including user-confirmed manual records665–669 | 1,073,001,115.30 | 1,254,408,873.00 |
| Gross restitution credits during re-audit | 588,153,140.69 | 749,876,390.32 |
| Re-audit debits, including reclaims of earlier restitution | 1,274,384.06 | 45,134,383.91 |
| **Net recovery retained after all corrections** | **486,122,358.67** | **549,666,866.59** |

The gross credits went back to the same14 personal accounts from which unsupported amounts had been deducted. They are not current balances or findings that entire accounts are innocent. Later evidence supported reclaiming parts of those credits. Newly missed surviving proceeds recovered separately were Stone50081137 **1,263,890.87 gold**, Mariyam20096139 **10,493.19 gold**, and Black Wolf70036713 **8,771,085.94 diamonds**. Existing victim refunds of **39,556,700,000 gold** are a separate category and do not establish equivalent seizures from attackers.

Nine earlier seller exchange-pool seizures totaling **462,800,000 exchange units** were unsupported as surviving illicit pool stock and were restored to MARK20012331, Duaa20035532, Killer30064475 and CEO60019630. Those credits are neither personal gold nor external cash. The original withdrawal credits, conversions, spending and unresolved payout reservations remain traced; do not sum successive custodians' turnover as debt.

**MR AWAN90098581, Arham70298341 and HUSSAIN10034105 remain unbanned and without wallet/withdrawal holds.** At the checked correction MR AWAN has144,708,955 gold /230,000,150 diamonds, Arham50,010,000 /150,000,000, and HUSSAIN10,834,796.64 /13,101,971.12. There were no new caps or holds, and removed staff roles were not restored.

The re-audit restored196 exact non-root gift records, archived/removed72 proven duplicate copies, and restored deleted commission280 as history **without replaying its wallet credit**. It also corrected1,151 backdated timestamps. Forty-three evidence-backed earnings exclusions now adjust agency work, settled commission quotas and event rankings together. All corrections have unique ledger keys and before/after evidence in `incident_reconciliation_adjustments`; isolated rollback, commit and repeat checks passed, including unchanged wallet sums during history repair.

Four PHP helpers were deployed with backups at `/var/www/newapp_backups/backup_20261130_165115/`. The monthly and pending-commission calculations were exercised against the isolated MySQL restore; agency993's pending commission is0 after accounting for recorded payments. Independent SQL/decimal calculations matched all574 officials and1,269 agencies in the restore, plus the actual50+50 live page rows, USD values, counts, timestamps, qualification and ordering. **Both public screenshots show Global Top50**: the Agency PK response explicitly reportsGLOBAL even when its URL/viewer country isPakistan. Earlier wording calling that public board Pakistan-only was inaccurate. Current captured leaders are **$10,735.21 Official Ranking** and **$4,255.66 Agency PK**, displayed$4.26K. Ranking conversion is1,000,000 coins/$1; commission salary uses a separate contract.

The reviewed116 daily/weekly awards included one proven unearned250,000-gold award (payout640). Three source-tainted withdrawal reservations and that award are registered as unresolved exposures, **not automatic additive debt or new clean-wallet deductions**. No external bank/mobile-wallet/USDT recovery has been independently verified. Rejected statuses and autogenerated payment references do not prove cash was returned.

The local/private deliverables are [the HTML audit report](artifacts/independent-reaudit-2026-11-30/audit-report.html), [complete CSV schedules and screenshots ZIP](artifacts/independent-reaudit-2026-11-30/audit-schedules.zip), [Official screenshot](artifacts/independent-reaudit-2026-11-30/official-ranking.png), and [Agency PK screenshot](artifacts/independent-reaudit-2026-11-30/agency-pk.png). They contain279 account-asset rows,91 agency rows,11,704 chain records and62 potentially linked withdrawal requests. Raw dumps, credentials and execution SQL remain private and Git-excluded.

Remaining gaps include already-tampered pre-attack history, unavailable binlogs, ambiguous same-second cross-ledger ordering, mixed-game/share allocations, suspect but unproved fabricated history, and external settlement evidence. The model explicitly discards uncertain attribution rather than inventing ordering or taking clean balances. Forty-two suspect gift rows34848–34889 remain undeleted; known5M gift34103 is registered with unresolved chronology and is not propagated as a timed recovery source. A zero proven minimum is not proof that funds are clean, and these gaps prevent certification that every fraudulent unit has been recovered.

## Evidence qualification after the user's account-by-account question

The deductions and selected gift receipts are documented, but earlier descriptions below calling every selected downstream gift or retained balance "verified" or "clean" overstate the completed provenance review. Some deductions classified selected gifts from incident-linked wallets as illicit proceeds without a complete independent chronological allocation of legitimate and illicit funds in those source wallets. A receipt establishes that funds arrived; it does not by itself establish that every received coin was scam-funded or that the recipient participated in fraud. Direct spoof receipts, exchange records, and the backdoor's duplicate-account insertion provide more specific evidence for the primary cases, but do not eliminate all mixed-fund uncertainty. The historical amounts below describe the deductions actually executed, not a finding that every amount has been conclusively proven illicit. This follow-up makes no financial adjustment or account restriction. Detailed account and gift manifests remain private in `.incident-private/recovery-basis-13-accounts.csv` and `.incident-private/recovery-basis-gift-records.csv`.

## Latest user policy — accounts released with balances unchanged

The user subsequently rescinded the three account bans and requested balances be left as they are. `90098581`, `70298341`, and `10034105` were unbanned at **17:45:45 UTC**. All incident exchange, wallet, and withdrawal blocks for these three were cleared by **17:50:37 UTC / 22:50:37 Asia/Karachi**. This follow-up changed no wallet balances and applied no additional caps or deductions.

| Account | Gold at release | Diamonds at release | Verified recovery from this account |
| --- | ---: | ---: | --- |
| MR AWAN — 90098581 | 103,441,500.00 | 230,000,150.00 | No additional deduction; remaining disputed proceeds not fully reconciled |
| Arham — 70298341 | 100,000,000.00 | 150,000,000.00 | No additional deduction; remaining disputed proceeds not fully reconciled |
| HUSSAIN — 10034105 | 9,393,414.70 | 2,810,369.00 | Previously recovered 21,534,999.90 gold and 35,349,999 diamonds |

Therefore, the earlier global recovery totals must not be interpreted as complete recovery from MR AWAN and Arham. Their current mixed balances have not been fully proven clean or illicit. The user was informed of this distinction before requesting release as-is. Follow-up row backups and manifests are in `/var/www/newapp_backups/coins_only_policy_20261129T174427Z/`; policy changes are audited in `admin_logs`. The original reversal tables below retain the historical 17:21:39 snapshot.

## Result and approved policy

Subsequent read-only display verification at **2026-11-29 18:02:53 UTC / 23:02:53 PKT** independently recalculated all 50 displayed Global officials and all 50 displayed Pakistan agencies from the database. Exact coin totals, transaction counts, latest transaction timestamps, USD conversion, displayed labels, qualifications, and ranking order matched; official agency counts matched as well. The top Official Ranking was **$9,473.87** and top Agency PK was **$3,660.06**, compactly displayed **$3.66K**. The rate is **1,000,000 coins = $1**. The 128 removed gift IDs remain absent. This verifies the current ledger calculations, not completion of the remaining disputed-fund recovery.

Screenshots: [Official Ranking](artifacts/ranking-check-2026-11-29/official-ranking.png), [Agency PK](artifacts/ranking-check-2026-11-29/agency-pk.png). Full-page versions and the machine-readable verification are in `artifacts/ranking-check-2026-11-29/`. The live public pages/helper contain USD display fixes absent from the local versions; those production files were preserved during this check.

The subsequent Git synchronization fast-forwarded the checkout to existing remote commit `0523197` (`agency and official pages`), bringing those production USD/page fixes into the local source without overwriting the incident security changes. Screenshots and verification JSON are included with this report; private database dumps, execution SQL, credentials, and raw forensic logs remain excluded.

The user originally approved permanent bans for `90098581`, `70298341`, and `10034105`, removal of `90098581` staff roles, **exact proven refunds**, and recovery of proven illicit proceeds while preserving legitimate funds. The verified reversal is committed and deployed. The subsequent user instruction above supersedes the three bans and financial holds; further recovery from the two mixed balances was not completed.

| Adjustment | Gold | Diamonds |
| --- | ---: | ---: |
| Refunds | 39,556,700,000.00 | 0.00 |
| Recovered | 487,346,516.80 | 656,235,938.00 |

Sixteen wallet adjustments have entries in `admin_coin_transactions`, signed system entries in `coin_transactions`, and before/after `admin_logs`. All 18 touched `users` mirrors matched canonical `user_coins` in the post-reversal check.

## Investigation and corrections to the proposed runbook

The incident combined client-supplied sender IDs accepted by the gifts WebSocket, unauthenticated moment gift/withdrawal operations, and seven PHP backdoors under `public/assets`. The preserved backdoor audit confirms creation of admin `4/test`, fabricated transfers, deleted history, account duplication, and wallet/stat edits. The supplied network/device attribution remains in the private evidence; this report does not treat a spoofed sender ID as proof that the victim operated the attacking connection.

The audit contains 1,642 events. Its 195 gift-deletion events contain **187 unique gift IDs**. Repeated audit events must be deduplicated: otherwise the same 25-billion gift is counted twice. Worker logs independently confirm the four QA spoofed gifts, including deleted gift `34103`, which is absent from the backdoor deletion audit.

The verified CEO refund is **39,336,700,000 gold**: 33,386,600,000 in deduplicated deleted gifts to MR AWAN, 5,350,000,000 in deleted gifts to the moved Sheru account, and surviving direct spoofs of 500,000,000 + 100,000,000 + 100,000. The proposed additional approximately 1 billion was not established and was not credited. QA received 215,000,000; `30064475` received 5,000,000.

The backdated records were shifted by **90 days**, not three calendar months. Restoring three months would place the four withdrawals two days late. The corrected dates agree with their expiry and merchant-processing timestamps.

The existing HivePlay callback did not check account bans. Token rotation and logout events alone would not stop an existing game session, so a ban check was added before new negative balance changes. Existing stake settlements retain their normal token validation.

## Evidence, backups, and containment

Evidence and the database backup are outside the web root, under root-only directory `/var/www/newapp_backups/incident_20261129T164904Z/`.

- `evidence.tar.gz`: seven backdoors, the original audit log, Nginx configuration, and relevant production source files. All archived members were read back and matched their SHA-256 manifests before quarantine.
- `newapp_api.sql`: **1,595,623,235 bytes**, SHA-256 `a627de16bb174d1402b4f33a9488d6dea580095dbf5affe26af3a9f198481550`. `mysqldump` exited successfully and its completion marker was verified. An isolated full restore was not performed.
- `reversal_execute.sql`: retained for reproducibility. The script uses a named incident lock, explicit transaction, ordered wallet/account locks, nonnegative-balance checks, an exact gift manifest, audit records, and a completion marker preventing a second application. Dry runs rolled back; a separate query confirmed original balances and no completion marker before the actual commit. All 14 affected application tables were verified as InnoDB.
- Deployment backups: `/var/www/newapp_backups/backup_20261129_215909/`, `/var/www/newapp_backups/backup_20261129_221106/`, and `/var/www/newapp_backups/backup_20261129_223131/`.

Quarantined exactly these seven files, preserving the archived originals:

```text
1795795391_c.php
1795931185_gallery_3d2727ab98b9.php
1795931186_insights_9f2a1e74ee4a.php
1795935237_service_c82925a73256.php
1795935619_service_dc70da4e9649.php
1795939950_service_422ce379bf04.php
1795944565_service_c90c85c8535e.php
```

Nginx now rejects PHP under `/assets/` and `/uploads/`, including PHP PATH_INFO URLs. Its original configuration was backed up; `nginx -t` passed before reload. Both tested malicious/path-info URLs return 403. No `.php` files remained under assets/uploads in the final scan.

At initial containment, the three approved permanent bans and five wallet/withdrawal blocks were applied. The three account bans and their financial blocks were subsequently removed as documented above; the pre-existing restrictions on `60080090` and `30017554` were not part of that release request. MR AWAN's four staff assignments were removed. Admin `4/test` and its remember tokens were removed; a targeted PHP-session scan found no remaining admin-4 sessions. Seven account tokens were randomized and session grace files invalidated; logout events were sent for `60019630`, `80069130`, `90098581`, `70298341`, `60080090`, `30017554`, and `10034105`. No secret values are in this report or new tracked files. The existing `user_bans` table has no device-ban column, so no unsupported device-ban record was invented.

## Database changes and financial safeguards

The atomic reversal restored transfers `3922/4079`, their original coin records `1290810/1300780`, and legitimate SVIP entries `17118/18019`, without replaying their wallet credits. It removed fabricated transfers `4464/4465` and matching fabricated coin rows `1326977/1326978` using account/amount guards.

It restored MR AWAN's account creation date, 72 backdated gift timestamps, and the four verified withdrawal dates. Backdated exchange/SVIP timestamps on that account were also restored by 90 days.

It removed 128 verified gift rows: the six surviving direct/self spoofs; the 68 specified Sheru laundering rows; the 52 specified post-03:56 gifts from `30017554/10034105`; and two verified Nov-24 gifts to `10024980` (`34899/34906`, totaling 1.09 million). ID, sender, recipient, and timestamp restrictions were retained. All 25 rows `34153..34177` were subsequently compared with the original SQL backup and matched exactly.

Closed illicit red envelopes `274/275` were removed with amount, sender, receiver, and accepted-status guards. No sender refund or duplicate receiver debit was issued. Their four-million net gold had circulated through an active wallet; no unproven seizure of unrelated gold was made.

Recipient diamond recovery was reduced for subsequent exchanges, reserved withdrawals, and diamond gifts while the wallets were locked. Existing legitimate balances were retained. For `30017554`, the verified clean gold includes 10,823.70 before the incident receipts, 755,000 from the legitimate diamond portion of exchange `11346`, and 1,500,000 bonus from legitimate later gifts: **2,265,823.70** retained. After that exchange zeroed diamonds, 95,349,999 of later diamond receipts were verified laundering proceeds; **15,000,023** remained. For `10034105`, **9,393,414.70 gold** and **2,810,369 diamonds** were retained. No HivePlay or other game ledger activity or subsequent admin credits was found on these two primary recipients in the verified period.

The counterfeit duplicate `60080090` wallet was recovered. The moved account `70298341` and MR AWAN initially retained their disputed balances on hold; historical legitimate funding and earlier attacker cuts prevented another exact, safe deduction from the available evidence. Those holds were subsequently released at the user's request, without changing the balances. Unrecovered converted/spent secondary gold is not represented as recovered funds.

## Complete touched-wallet comparison

These are the transaction's locked before-state and committed after-state, not the earlier planning estimates. Normal game activity explains changes between the initial evidence snapshot and this table. After columns apply equally to `users` and canonical `user_coins`; mirror corrections are not additional wallet debits.

| User ID | Before users gold | Before users diamonds | Before wallet gold | Before wallet diamonds | After both gold | After both diamonds |
| --- | --- | --- | --- | --- | --- | --- |
| 10024980 | 715,459.00 | 0.00 | 715,459.00 | 80,184,399.00 | 715,459.00 | 78,994,399.00 |
| 10034105 | 30,928,414.60 | 0.00 | 30,928,414.60 | 38,160,368.00 | 9,393,414.70 | 2,810,369.00 |
| 10051792 | 16,382,248.00 | 61,970,238.00 | 16,282,247.70 | 285,208,917.00 | 16,282,247.70 | 165,508,919.00 |
| 20080167 | 18,746.37 | 0.00 | 18,746.37 | 36,689,116.00 | 18,746.37 | 15,689,116.00 |
| 20096139 | 210,459.00 | 0.00 | 210,459.00 | 2,052,751.00 | 210,459.00 | 52,751.00 |
| 30017554 | 149,600,828.60 | 0.00 | 149,600,828.60 | 110,350,022.00 | 2,265,823.70 | 15,000,023.00 |
| 30064475 | 8,270.00 | 832,129,055.00 | 8,270.00 | 464,413.00 | 5,008,270.00 | 464,413.00 |
| 50081137 | 9,957,046.68 | 58,639,871.05 | 9,957,046.68 | 70,726,375.05 | 9,957,046.68 | 14,926,391.05 |
| 50089646 | 80,088.43 | 4,284,524.00 | 81,088.43 | 25,487,907.00 | 81,088.43 | 10,487,907.00 |
| 60019630 | 7,960,250,299,900.00 | 720,900,738.00 | 7,960,250,299,900.00 | 709,801,429.00 | 7,999,586,999,900.00 | 709,801,429.00 |
| 60062249 | 302,813.50 | 0.00 | 302,813.50 | 3,069,241.00 | 302,813.50 | 249,241.00 |
| 60080090 | 318,476,512.00 | 168,204,000.00 | 318,476,512.00 | 168,204,000.00 | 0.00 | 0.00 |
| 60096887 | 426,099.90 | 0.00 | 426,099.90 | 2,102,999.00 | 426,099.90 | 102,999.00 |
| 70036713 | 292,846,391.00 | 162,573,000.00 | 292,846,391.00 | 162,573,000.00 | 292,846,391.00 | 50,551,026.00 |
| 70298341 | 100,000,000.00 | 150,000,000.00 | 100,000,000.00 | 150,000,000.00 | 100,000,000.00 | 150,000,000.00 |
| 80069130 | 280,823,151.30 | 5,001,033,333.33 | 280,823,151.30 | 5,002,662,252.33 | 495,823,151.30 | 5,002,662,252.33 |
| 90098058 | 108,087.00 | 25,702,338.89 | 108,087.00 | 80,488,152.89 | 108,087.00 | 54,688,168.89 |
| 90098581 | 103,441,500.00 | 730,000,000.00 | 103,441,500.00 | 230,000,150.00 | 103,441,500.00 | 230,000,150.00 |

In particular, `30064475`'s spendable diamond wallet remained 464,413; the stale 832,129,055 `users` mirror was aligned with it. Its approved diamond withdrawals and recent exchange history were inspected before this mirror repair. MR AWAN's 730-million mirror likewise included the already-exchanged 500 million; the actual 230,000,150 diamond wallet was preserved.

## Withdrawals and restored dates

| Withdrawal | Before creation date / status | After creation date / status | Treatment |
| --- | --- | --- | --- |
| 618 | 2026-08-26 17:07:14 | 2026-11-24 17:07:14 | 90-day timestamp restoration only |
| 629 | 2026-08-27 02:56:42 | 2026-11-25 02:56:42 | 90-day timestamp restoration only |
| 645 | 2026-08-27 13:55:48 | 2026-11-25 13:55:48 | 90-day timestamp restoration only |
| 647 | 2026-08-27 14:21:55 | 2026-11-25 14:21:55 | 90-day timestamp restoration only |
| 804 | approved, 120,000,000 diamonds | approved, unchanged | Already paid by merchant 20035532 |
| 805 | approved, 24,000,000 diamonds | approved, unchanged | Already paid by merchant 20035532 |
| 806 | expired, 16,000,000 diamonds | expired, unchanged | No new payout or merchant credit |

The 144-million already-approved external withdrawals remain recorded as paid. Duplicate-wallet recovery is recorded separately; no external cash refund, second payout, or additional merchant credit was claimed. A separate reconciliation entry was added to `admin_logs`.

Follow-up read-only withdrawal verification found nine approved requests dated November 24 onward among the involved accounts: MR AWAN `90098581` — 256,000,000 diamonds (`618/629/645/647`, Easypasia); Sheru `60080090` — 144,000,000 (`804/805`, Jazz Cash); Stone `50081137` — 128,000,000 (`755`, Easypasia); Fairy `20080167` — 42,500,000 (`728`, Easypasia); Jam/currently Black Wolf `70036713` — 8,000,000 (`667`, Easypasia). These are withdrawal records belonging to involved accounts, not a finding that all those payouts were funded by the scam. Earlier payouts cannot be automatically attributed to the identified November-29 receipts.

All nine have zero recorded USD amounts and no stored crypto wallet address or network. Their `currency=USDT` field alone is not evidence of an actual USDT transfer. Approval and merchant-processing timestamps are database records; external bank/mobile-wallet/blockchain settlement was not independently verified. **No external cash, bank/mobile-wallet funds, or USDT was recovered by this response.** Internal wallet deductions and separate victim refunds must not be described as reversal of external payments. Current read-only evidence is in `.incident-private/recovery_withdrawals_explanation.tsv`.

## Weekly room totals

All 11 affected room records were reconciled, including the six named in the runbook and five additional rooms reached by the same gift manifest. The specified interval is `[2026-11-23 00:00:00, 2026-11-30 00:00:00)` in stored gift timestamps, matching the helper's date-string summation convention.

| Progress ID | Room | Before gift coins | After gift coins |
| --- | --- | --- | --- |
| 7581 | 1477 | 40,280,436,312.00 | 412,674,559.00 |
| 7585 | 188 | 289,302,929.00 | 208,402,959.00 |
| 8081 | 594 | 354,018,878.00 | 313,718,879.00 |
| 8390 | 968 | 514,394,965.00 | 154,044,972.00 |
| 8455 | 1541 | 2,000,000.00 | 0.00 |
| 8639 | 1280 | 5,289,998.00 | 2,289,998.00 |
| 8985 | 1631 | 815,060,000.00 | 60,000.00 |
| 9049 | 60080090 | 65,000,000.00 | 0.00 |
| 9053 | 90098581 | 130,000,000.00 | 25,000,000.00 |
| 9103 | 50091919 | 130,000,000.00 | 0.00 |
| 9104 | 90099450 | 50,000,000.00 | 0.00 |

## Levels and SVIP

Sending/receiving EXP and wealth tiers were rebuilt from surviving gift/coin sources using the production wealth cutoff `2026-08-13 08:42:39`. Illicit exchange SVIP entries were removed, the two legitimate deleted entries restored, and current scores recomputed from the surviving ledger. Unauthorized admin-4 SVIP grants `80/82` were disabled. SVIP tiers follow remaining active entitlements; MR AWAN's legitimate admin-2 tier remains 2. Fabricated game-winning fields on `60080090/70298341` are now lifetime 0, current 0, level 1. Agency `1141` has no orphan members.

| User ID | Wealth before → after | Sending EXP before → after | Receiving EXP before → after | SVIP score before → after | SVIP tier before → after |
| --- | --- | --- | --- | --- | --- |
| 10024980 | 9 → 9 | 8,013,997 → 8,013,997 | 80,174,980 → 78,984,980 | 0 → 0 | 0 → 0 |
| 10034105 | 26 → 25 | 251,429,985 → 209,429,985 | 138,159,996 → 2,809,997 | 70,000,000 → 20,000,000 | 0 → 0 |
| 10051792 | 22 → 22 | 134,709,184 → 134,709,184 | 318,632,967 → 198,932,969 | 53,300,000 → 53,300,000 | 0 → 0 |
| 20080167 | 17 → 17 | 51,185,427 → 51,185,427 | 80,502,991 → 59,502,991 | 660,000 → 660,000 | 0 → 0 |
| 20096139 | 0 → 0 | 0 → 0 | 2,050,000 → 50,000 | 0 → 0 | 0 → 0 |
| 30017554 | 30 → 27 | 466,089,489 → 300,539,494 | 641,084,996 → 31,734,997 | 275,367,499 → 17,612,499 | 0 → 0 |
| 30064475 | 72 → 72 | 20,872,055,940 → 20,867,055,940 | 4,157,534,890 → 4,157,534,890 | 6,051,901,438 → 6,051,901,438 | 0 → 0 |
| 50081137 | 30 → 30 | 462,208,040 → 462,208,040 | 216,519,720 → 160,719,736 | 255,036,000 → 255,036,000 | 1 → 1 |
| 50089646 | 8 → 8 | 5,977,992 → 5,977,992 | 21,417,992 → 6,417,992 | 110,000 → 110,000 | 0 → 0 |
| 60019630 | 57 → 37 | 7,763,429,620 → 1,233,319,620 | 141,699,998 → 141,699,998 | 810,000 → 810,000 | 8 → 8 |
| 60062249 | 9 → 9 | 7,640,086 → 7,640,086 | 9,479,995 → 6,479,995 | 3,210,090 → 3,210,090 | 0 → 0 |
| 60080090 | 50 → 49 | 4,272,747,711 → 3,971,885,768 | 14,054,997 → 8,054,997 | 3,197,640,014 → 0 | 6 → 0 |
| 60096887 | 1 → 1 | 290,000 → 290,000 | 2,102,999 → 102,999 | 0 → 0 | 0 → 0 |
| 70036713 | 30 → 30 | 462,195,939 → 462,195,939 | 144,131,962 → 32,109,988 | 169,729,491 → 169,729,491 | 1 → 1 |
| 70298341 | 28 → 28 | 324,000,000 → 324,000,000 | 180,000,000 → 180,000,000 | 0 → 2,400,015 | 0 → 0 |
| 80069130 | 27 → 20 | 305,998,393 → 90,998,393 | 2,474,993 → 2,474,993 | 500,732,600 → 500,732,600 | 0 → 0 |
| 90098058 | 14 → 14 | 25,664,996 → 25,664,996 | 80,938,960 → 55,138,976 | 4,000,000 → 4,000,000 | 0 → 0 |
| 90098581 | 37 → 35 | 1,159,523,786 → 853,523,786 | 710,438,579 → 399,138,579 | 739,255,007 → 183,391,007 | 2 → 2 |

## Official Ranking and Agency PK comparisons

The HTTP baseline was captured **after emergency containment/role removal**, before the reversal. These are complete comparisons of the displayed Top-50 snapshots, not a reconstructed pre-containment board or all 1,255 Pakistan agencies. A dash means absent from that snapshot's displayed page. Live legitimate gifts, new agencies, and ordinary staff changes continued between captures, so differences are not presented as a pure fraud-loss calculation. The private raw JSON snapshots preserve every returned field.

### Official Ranking: Global Top 50

Before: 2026-11-29 16:54:06 UTC. After: 2026-11-29 17:22:56 UTC.

| Official user ID | Before rank | Before USD | After rank | After USD |
| --- | --- | --- | --- | --- |
| 10039960 | 1 | $10,226.38 | 1 | $9,453.04 |
| 80030246 | 2 | $10,226.38 | 2 | $9,453.04 |
| 30064475 | 3 | $4,604.14 | 3 | $4,601.14 |
| 60037053 | 4 | $4,450.46 | 4 | $4,450.46 |
| 90079779 | 5 | $3,659.98 | 5 | $3,659.98 |
| 90068155 | 6 | $1,637.10 | 6 | $1,637.10 |
| 30039374 | 7 | $1,375.95 | 7 | $1,375.95 |
| 30086807 | 8 | $869.60 | 8 | $869.60 |
| 60064514 | 9 | $630.98 | 21 | $22.83 |
| 30039249 | 10 | $479.87 | 9 | $479.87 |
| 50081137 | 11 | $288.29 | 12 | $153.59 |
| 10070071 | 12 | $273.50 | 10 | $275.00 |
| 30069101 | 13 | $259.50 | 11 | $259.50 |
| 80049506 | 14 | $120.00 | 13 | $120.00 |
| 20048668 | 15 | $78.03 | 14 | $78.03 |
| 80054077 | 16 | $47.89 | 22 | $22.09 |
| 70024683 | 17 | $44.11 | 15 | $44.11 |
| 20062222 | 18 | $41.80 | 16 | $41.80 |
| 20025475 | 19 | $36.39 | 17 | $36.39 |
| 20014324 | 20 | $33.05 | 18 | $33.05 |
| 80010182 | 21 | $27.76 | 19 | $28.56 |
| 90039448 | 22 | $23.75 | 20 | $23.75 |
| 80034260 | 23 | $20.03 | 23 | $20.03 |
| 60019236 | 24 | $16.18 | 24 | $16.18 |
| 30079125 | 25 | $15.40 | 25 | $15.40 |
| 20094356 | 26 | $12.82 | 26 | $12.82 |
| 90082986 | 27 | $11.80 | 27 | $11.80 |
| 50073708 | 28 | $11.45 | 28 | $11.45 |
| 10046659 | 29 | $11.02 | 29 | $11.02 |
| 70075880 | 30 | $9.61 | 30 | $9.61 |
| 50068146 | 31 | $9.39 | 31 | $9.39 |
| 10080324 | 32 | $8.56 | 36 | $6.56 |
| 80022478 | 33 | $8.50 | 32 | $8.50 |
| 30026551 | 34 | $7.82 | 33 | $7.82 |
| 60081191 | 35 | $7.77 | 34 | $7.77 |
| 10011363 | 36 | $7.12 | 35 | $7.12 |
| 70044688 | 37 | $6.27 | 37 | $6.27 |
| 50052740 | 38 | $5.20 | 38 | $5.20 |
| 80096240 | 39 | $4.91 | 39 | $4.91 |
| 60014622 | 40 | $4.70 | 40 | $4.70 |
| 10051792 | 41 | $4.37 | 41 | $4.37 |
| 80043123 | 42 | $4.13 | 42 | $4.13 |
| 20040932 | 43 | $3.55 | 43 | $3.55 |
| 90072997 | 44 | $3.45 | 44 | $3.45 |
| 30028793 | 45 | $2.90 | 45 | $2.90 |
| 80051538 | 46 | $2.75 | 46 | $2.75 |
| 60026361 | 47 | $2.04 | — | — |
| 80092646 | 48 | $2.00 | 47 | $2.00 |
| 70024337 | 49 | $1.78 | 48 | $1.78 |
| 30078798 | 50 | $1.33 | 49 | $1.33 |
| 60053666 | — | — | 50 | $1.16 |

### Agency PK: Pakistan displayed Top 50

Before: 2026-11-29 16:54:08 UTC. After: 2026-11-29 17:22:58 UTC.

| Agency ID | Before rank | Before USD | After rank | After USD |
| --- | --- | --- | --- | --- |
| 662 | 1 | $3,660.06 | 1 | $3,660.06 |
| 1189 | 2 | $2,609.70 | 2 | $2,609.70 |
| 290 | 3 | $1,669.04 | 3 | $1,669.04 |
| 3 | 4 | $1,375.95 | 4 | $1,375.95 |
| 8 | 5 | $1,374.40 | 5 | $1,374.40 |
| 664 | 6 | $963.94 | 6 | $963.94 |
| 724 | 7 | $869.60 | 7 | $869.60 |
| 993 | 8 | $663.49 | 9 | $352.19 |
| 1195 | 9 | $629.08 | 33 | $19.73 |
| 850 | 10 | $478.49 | 8 | $478.49 |
| 667 | 11 | $308.08 | 10 | $308.08 |
| 1209 | 12 | $293.90 | 11 | $293.90 |
| 725 | 13 | $269.60 | 12 | $269.60 |
| 15 | 14 | $262.70 | 13 | $262.70 |
| 291 | 15 | $254.35 | 14 | $254.35 |
| 18 | 16 | $240.00 | 15 | $240.00 |
| 608 | 17 | $230.55 | 17 | $110.85 |
| 1197 | 18 | $138.16 | — | — |
| 1015 | 19 | $133.14 | 31 | $21.12 |
| 425 | 20 | $120.00 | 16 | $120.00 |
| 1056 | 21 | $95.75 | 18 | $95.75 |
| 261 | 22 | $83.17 | 27 | $27.37 |
| 1087 | 23 | $77.11 | 19 | $77.11 |
| 511 | 24 | $64.61 | 20 | $43.61 |
| 504 | 25 | $47.89 | 30 | $22.09 |
| 683 | 26 | $38.80 | 21 | $38.80 |
| 963 | 27 | $34.79 | 22 | $34.79 |
| 151 | 28 | $33.95 | 23 | $33.95 |
| 1004 | 29 | $31.19 | 24 | $31.19 |
| 442 | 30 | $30.60 | 25 | $30.60 |
| 846 | 31 | $29.06 | 26 | $29.06 |
| 918 | 32 | $24.47 | 28 | $24.47 |
| 643 | 33 | $22.34 | 29 | $22.34 |
| 390 | 34 | $20.00 | 32 | $20.00 |
| 24 | 35 | $19.50 | 34 | $19.50 |
| 1077 | 36 | $17.20 | — | — |
| 1063 | 37 | $16.60 | 35 | $16.60 |
| 1153 | 38 | $16.18 | 36 | $16.18 |
| 685 | 39 | $15.40 | 37 | $15.40 |
| 415 | 40 | $13.00 | 38 | $13.00 |
| 961 | 41 | $12.82 | 39 | $12.82 |
| 1131 | 42 | $12.55 | 40 | $12.55 |
| 1164 | 43 | $11.40 | 41 | $11.40 |
| 209 | 44 | $10.40 | 42 | $10.40 |
| 1144 | 45 | $10.28 | 43 | $10.28 |
| 370 | 46 | $9.85 | 44 | $9.85 |
| 93 | 47 | $9.61 | 45 | $9.61 |
| 1152 | 48 | $9.41 | 46 | $9.41 |
| 1193 | 49 | $9.31 | 47 | $9.31 |
| 985 | 50 | $9.01 | 49 | $9.01 |
| 828 | — | — | 48 | $9.25 |
| 776 | — | — | 50 | $9.00 |

## Deployed code and verification

- `public/get_all_gifts_websocket.php`: shared authorization before sending gifts, reading balances, or sending global messages; strict explicit-token checks with no fallback after invalid/empty tokens; trusted-loopback proxy IP handling; immutable connection identity across room changes; banned-account rejection; legacy Dart bridge exactly constrained by bound identity, empty Origin, Dart agent, and a recent matching login IP. Internal credentials are accepted only on direct loopback internal connections. Anonymous room listeners remain supported. The production baseline's existing logout fixes were preserved.
- `public/moment_gift_system.php`: owner authorization for gift/withdrawal requests and admin-session authorization for withdrawal administration.
- `server/hiveplay/wallet.php`: account-ban and wallet-hold check before new negative game balance changes; existing settlement processing preserved. The follow-up hold check allows account bans to be removed while any explicit financial restriction remains effective; all three released accounts now have both flags clear. Follow-up deployment backup: `/var/www/newapp_backups/backup_20261129_224910/`.
- `tests/gift_ws_auth_test.php` and `tests/hiveplay_ban_test.php`: **38 authorization/handshake/internal-push scenarios + 4 HivePlay callback scenarios** passed locally and on production PHP 8.3 without real wallet writes. The positive live compatibility check caught an initial plain-IP parsing mismatch; that was corrected and redeployed, with regression coverage for five peer-address formats. Public connections cannot use the internal credential to call gift push actions; direct backend empty-batch requests are verified separately without broadcasting a message.
- Live checks: forged Chrome gift/balance/global-message calls rejected; anonymous listener upgrade/ping works; Dart without matching login IP rejected; all four tested unauthenticated moment gift/withdrawal actions return 401; a trusted-proxy Dart request with QA's verified recent login IP successfully reads its own balance. These test snapshots showed no wallet changes.
- Real gifts continued after the corrected restart: **14 committed transactions** were observed in the worker log, including `35242/35243`. No customer gift was sent for testing.
- `scripts/qa_check.ps1` completed successfully. Nginx, PHP-FPM, and WebSocket services are active. The three deployed source hashes match the local files. All 18 touched wallet mirrors matched in the post-commit check; the completion marker exists once; 128 deletion audit entries exist; restored transfer/coin rows exist; illicit SVIP entries and envelopes are absent; the rogue admin, MR AWAN roles, and agency orphans count zero.

Production `official_ranking_helper.php` was preserved byte-for-byte: SHA-256 `59eeb7377e3b1004af0a4e75292df1eebcc75ba69a6a7ed496fa90cfa61f2aa6`. No Git push was performed, and no credentials were added to tracked files.

## Remaining limitations and follow-up

1. The Dart/IP bridge is a temporary compatibility measure, not cryptographic account authentication. User-Agent is forgeable and users can share IP addresses. The mobile client must send its per-user login token before this legacy branch can be retired safely.
2. MR AWAN and Arham's mixed remaining funds were released unchanged at the user's subsequent request; further recovery from those balances is not complete. The speculative extra CEO billion was not refunded. Spent/converted secondary gold and already-paid external withdrawals are not claimed as recovered.
3. The runbook did not supply a compatible fix for the public read-only `User_Coins_Balance_API.php`; it remains public. Authentication of that HTTP endpoint needs client compatibility validation.
4. Seven account tokens were rotated. Database, integration, and administrator-wide secrets were not rotated. Removal of these seven backdoors and the scoped scans do not establish that a previously compromised host has no other persistence. The prior runbook's cron/SSH-key assertions were not independently re-certified here.
5. The full backup was checksum/completion-verified but not restored into an isolated database. Ranking comparisons cover captured displayed pages; earlier/lower unrecorded positions are not invented. Existing historical ledger gaps outside the verified restoration scope remain evidence for further tracing.

Local private evidence, snapshots, SQL, and live-test outputs are retained in Git-excluded `.incident-private/`. `CURRENT_TASK.md` and `walkthrough.md` point to this report and the remaining work.
