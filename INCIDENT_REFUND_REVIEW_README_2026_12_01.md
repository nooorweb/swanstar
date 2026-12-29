# Incident refund review: Noor and other accounts

Updated 1 December 2026. **Noor’s refund is posted. Every other account below is analysis only; no refund has been posted to those accounts in this follow-up.**

## Current instruction and what it means

The owner authorized returning Noor’s retained disputed diamonds after confirming the evidence-supported recovery. This supersedes the earlier instruction to retain all original deductions **for Noor’s diamonds only**. The owner also requested a review of other accounts for possible future refunds if clients object.

A refund here reverses a deduction whose full spoofed source was not established. It is **not a certificate that every refunded unit was genuine**, or that an account was innocent. Conversely, a receipt or agency connection alone does not establish knowing participation in spoofing. The retained recovery figures below are the supported minimum from the available transaction reconstruction, subject to the original history gaps and settlement limitations.

## Noor — account 10051792, app display ID ROSE1

| Item | Diamonds |
| --- | ---: |
| Net deduction retained immediately before this refund | 403,668,915.00 |
| **Refund actually credited on 1 December** | **271,194,779.07** |
| **Supported recovery still deducted** | **132,474,135.93** |
| Old uncollected owner-policy claim cancelled without wallet credit | 2,400,000.00 |
| Additional refund against that uncollected claim | 0.00 |

The retained supported amount comprises 119,699,998.00 diamonds against original deduction 636 and 12,774,137.93 against deduction 665. The newly refunded amount reverses collected owner-policy deduction 755 / incident adjustment 2588. The old 2,400,000 claim was not a completed deduction; cancelling it must not create another wallet credit.

### Exact wallet transaction

Posted **1 December 2026, 15:22:18 Pakistan time /10:22:18 UTC**.

| Wallet | Before | Change | After |
| --- | ---: | ---: | ---: |
| Gold | 101,748.30 | 0.00 | **101,748.30** |
| Diamonds | 4,800,000.00 | +271,194,779.07 | **275,994,779.07** |

These are transaction snapshots; normal user activity can change later balances. Both live wallet and profile endpoints returned the resulting native gold/diamond amounts after the transaction.

| Audit record | Reference |
| --- | --- |
| Incident refund adjustment | 2619 / `owner20261201:refund_unsupported:10051792:diamond` |
| Uncollected-claim cancellation | 2620 / `owner20261201:cancel_shortfall:10051792:diamond` |
| Admin coin receipt | 769, operation `add`, action `incident_refund_review` |
| Coin ledger receipt | 1345072, type `admin_incident_reaudit` |
| Admin audit | 5679, action `incident_20261201_noor_refund` |

Admin ID 1 is recorded by the owner-authorized Codex correction script. This is not attribution to a separate person manually operating that login. No new ban, hold, staff-role change, seller-pool change, earnings exclusion or external cash adjustment was applied.

### Why the earlier 2.4 million and pre-incident balance are not credited again

Earlier audit credits 295,673,801.47 minus restitution reclaims 22,079,022.40 left 273,594,779.07 diamonds. Noor exchanged 2,400,000 of these for 1,200,000 gold in transactions 11988/11989 on 30 November at 16:42 Pakistan time. The remaining 271,194,779.07 was re-deducted under the owner’s previous retention policy; **that collected amount is what is now refunded**.

The documented pre-exposure balance 38,453 diamonds and the earlier clean-first comparison were a limited historical check, not proof that all later wallet earnings were clean. The latest owner instruction explicitly returns the disputed collected deduction; it is not limited to 38,453. Neither the existing 4.8 million wallet balance nor the previously converted 2.4 million is added again. Noor’s cancelled claim must not later be re-collected.

## Other users: potential diamond refunds for future owner review

All 15 originally deducted accounts were cross-checked against the sealed source analysis, separately recovered missed proceeds and fresh live incident ledger. Earlier credits and reclaims were included before calculating the following still-retained amounts. No intervening separate manual refund was found in these records. These figures are **possible returns under the same return-unsupported-deductions policy**, not already approved refunds or proven-genuine balances.

Amounts below are **diamonds**, not gold, agency scores or cash. “Still deducted” is the incident deduction total, not the current wallet balance. An uncollected claim is excluded from the refund figure.

| Account | User ID | Still deducted | Supported recovery to retain | Potential diamond refund | Uncollected claim, not credited |
| --- | --- | ---: | ---: | ---: | ---: |
| MR AWAN | 90098581 | 230,000,150.00 | 0.00 | **230,000,150.00** | 0.00 |
| Rohi | 10024980 | 80,183,499.00 | 100,000.00 | **80,083,499.00** | 0.00 |
| Stone | 50081137 | 55,799,984.00 | 15,166,691.26 | **40,633,292.74** | 0.00 |
| Bebo | 90098058 | 25,799,984.00 | 3,372,418.00 | **22,427,566.00** | 0.00 |
| Fairy | 20080167 | 21,000,000.00 | 0.00 | **21,000,000.00** | 0.00 |
| Naaz | 50089646 | 15,000,000.00 | 0.00 | **15,000,000.00** | 0.00 |
| HUSSAIN | 10034105 | 38,160,368.00 | 25,058,396.88 | **13,101,971.12** | 0.00 |
| V 7R | 30017554 | 95,349,999.00 | 84,393,232.51 | **10,956,766.49** | 0.00 |
| LEO / DIAMOND | 60096887 | 2,000,000.00 | 0.00 | **2,000,000.00** | 0.00 |
| Mariyam | 20096139 | 2,000,000.00 | 104,932.07 | **1,895,067.93** | 0.00 |
| x | 60062249 | 19,241.00 | 0.00 | **19,241.00** | 2,800,759.00 |
| **TOTAL potential diamond refunds — other users only** | | | | **437,117,554.28** | **2,800,759.00** |

If x’s 19,241-diamond deduction is later refunded under the same policy, its 2,800,759 uncollected claim should also be withdrawn **without crediting that amount again**. Its already-returned funds were partly converted/spent. Do not restore the original 2,820,000 a second time.

No additional diamond refund is presently identified on this basis for Black Wolf 70036713 (120,793,059.94 supported diamonds retained), the replacement account 60080090 (168,204,000.00 supported diamonds retained), or Killer 30064475 (no personal diamond deduction). Noor’s 271,194,779.07 refund is already completed and excluded from the 437,117,554.28 total. Arham 70298341 had no personal diamond deduction in this incident; the replacement 60080090 is a separate account and must not be confused with it.

Zero supported recovery in a row is **not proof the account or all funds were clean**. For example, MR AWAN has recorded direct spoofed-gift receipts, while the full retained personal-wallet amount was not established as surviving illicit funds. This distinction must remain in any client explanation.

### Gold is a separate review; nothing refunded now

The following owner-directed gold deductions also exceed the recorded supported recovery. They are listed only to preserve context if a later objection concerns gold. They are not diamond entitlements and were not refunded in this task.

| Account | User ID | Gold potentially reviewable |
| --- | --- | ---: |
| Killer | 30064475 | 425,263,711.80 |
| MR AWAN | 90098581 | 144,708,955.00 |
| HUSSAIN | 10034105 | 10,834,796.64 |
| Rohi | 10024980 | 6,288,517.00 |
| V 7R | 30017554 | 1,057,160.25 |
| **TOTAL** | | **588,153,140.69** |

Agency work/earnings corrections are not separate wallet principal: no additional agency-wallet refund is calculated here. Agency-owner wallet cases are already in the tables. Corrected source history and evidence-backed earnings/ranking exclusions remain in effect. External bank/mobile-wallet/USDT settlement is still not independently confirmed; none of these native-asset refunds establishes cash recovery.

## Procedure before any future client-objection refund

1. Read this latest section and re-query the live incident ledger and original deduction receipts for that user. Check for later source evidence, manual adjustments, repayments and earlier refunds. The figures above are review ceilings at this snapshot; do not blindly replay them.
2. Obtain the owner’s decision for that specific user. An objection alone does not authorize payment. Retain the available evidence-supported recovery; return only the authorized amount still deducted in that native asset. A spent/converted refund is not a second refund entitlement.
3. Take a fresh database backup. Use a transaction and the incident audit lock; lock the target wallet. Use a unique source-linked action key so retrying cannot credit twice.
4. Add the exact amount to the existing canonical wallet, rather than resetting its balance. Keep gold and diamonds separate. Cancel an associated unsupported uncollected claim with a non-wallet adjustment; never credit a sum that was not collected.
5. Write incident, coin, admin-coin and admin audit records with before/after amounts. Preserve legitimate concurrent balances, seller/merchant funds and account restrictions. Do not erase old audit entries.
6. Verify retained recovery, claim balance and live wallet/profile responses; prove repeat execution credits zero. Update this document and any client report presented as current. For pending claims sum `owner_policy_shortfall` together with `owner_shortfall_cancel`; do not treat the historical original row alone as current debt.

## Backup, verification and current overall accounting

Fresh full backup before this correction: `/var/www/newapp_backups/reaudit_noor_refund_20261201T101631Z/newapp_api.sql`; **1,630,636,371 bytes**; completed **1 December 2026,15:17:18 Pakistan time**. SHA 256: `c6a34a0d05a5c1c1d323fe34a2dd8682ecbc9144198c2f1a80b199d1f5519a0e`.

Temporary-table fixture commit and repeat passed (one credit, then zero); production rollback passed; the live credit and a subsequent live repeat passed. All pre-existing incident rows were preserved; the only two new incident rows concern Noor. Primary and profile wallet values were checked after commit. There was no application-code deployment.

| Overall personal deductions now retained | Amount |
| --- | ---: |
| Gold | 1,074,275,499.36 |
| Diamonds after Noor refund | 986,784,420.87 |
| Remaining uncollected owner claim (x only) | 2,800,759.00 diamonds |

Detailed execution/evidence snapshots remain Git-excluded in `.incident-private/noor-refund-apply-2026-12-01/`. Source-model input hashes were checked against the sealed results. This read-only other-user review is not a new complete source/cash reconciliation.

**Historical PDFs:** the November 30 report and December 1 tables/notices prepared before this refund still show Noor’s 403,668,915 total deduction. Those figures describe their earlier snapshots. For the latest state use this README: Noor now has 132,474,135.93 diamonds of incident deductions retained. Earlier PDFs were not overwritten in this task.
