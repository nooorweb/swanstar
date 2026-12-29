# Swan Star — Staff Salary Payout Documentation (October 2026)

## 1. System & Execution Overview
- **Project:** Swan Star Official
- **Production URL:** `https://swanstarvoice.online`
- **Server IP:** `<CHANGE_ME_HOST>`
- **Database:** `swanstar_api` (MariaDB/MySQL)
- **Settlement Period:** October 2026 (`2026-10` / Full Month: `2026-09-30 19:00:00 UTC` – `2026-10-31 18:59:59 UTC`)
- **Execution Date:** November 6, 2026
- **Execution Status:** **100% Completed (`ok = 61`, `fail = 0`)**

---

## 2. Platform Financial Formulas

### A. Base Agency Salary
Agency salary is calculated based on total diamonds earned by all agencies in the staff member's hierarchy:
$$\text{Agency Salary (\$)} = \frac{\text{Tree Period Diamonds} \times 0.80}{1,000,000}$$

### B. Staff Commission Rate Policy
Commission is computed on the Base Agency Salary according to staff role:
$$\text{Commission (\$)} = \text{Agency Salary (\$)} \times \text{Commission Rate \%}$$

| Staff Role | Commission Rate | Calculation Basis |
|---|---|---|
| **Manager** | **12%** | Flat percentage on hierarchy agency salary |
| **Assistant Manager** | **10%** | Flat percentage on hierarchy agency salary |
| **Super Admin** | **3%** | Flat percentage on hierarchy agency salary |
| **BD** | **5%** | Flat percentage on hierarchy agency salary |
| **Admin** | **3.5% – 10%** | Tiered based on total tree Agency Salary ($):<br>• \$0 – \$3,000: **3.5%**<br>• \$3,001 – \$5,000: **5.0%**<br>• \$5,001 – \$10,000: **7.5%**<br>• Above \$10,000: **10.0%** |

### C. Diamond Wallet Conversion (Diamonds to Send)
Staff commissions are disbursed as diamonds directly into each staff member's diamond wallet using the platform conversion rate of **\$0.60 USD = 1,000,000 Diamonds**:
$$\text{Diamonds to Send} = \text{Commission (\$) } \times \frac{1,000,000}{0.60}$$

---

## 3. October 2026 Audit & Payout Totals

| Metric | Verified Value |
|---|---|
| **Total Staff Members Paid** | **61 staff members** |
| **Total Active Agencies in Trees** | **518 agencies** |
| **Total Base Agency Salary** | **\$6,728.20 USD** |
| **Total Commission Disbursed** | **\$541.29 USD** |
| **Total Diamonds Credited** | **902,150,000 diamonds** |
| **In-App Notifications Dispatched** | **61 / 61 (`message_ok = 1`)** |
| **Payout Execution Failures** | **0** |

### Breakdown by Staff Role:
| Role | Staff Count | Base Agency Salary ($) | Commission ($) | Diamonds Credited |
|---|---|---|---|---|
| **Manager** | 4 | \$3,250.15 | \$390.02 | 650,033,333 |
| **BD** | 35 | \$2,082.85 | \$104.14 | 173,566,667 |
| **Admin** | 12 | \$1,057.17 | \$37.00 | 61,666,667 |
| **Super Admin** | 10 | \$338.03 | \$10.13 | 16,883,333 |
| **Total** | **61** | **\$6,728.20** | **\$541.29** | **902,150,000** |

---

## 4. Technical Architecture & Data Safety

### 1. Settled Agency Performance Preservation
When monthly agent payouts execute, each agency's pending performance counter is reset (`salary_work_zeroed_until`). To ensure staff payouts accurately reflect the historical month's performance, `staff_commission_helper.php` loads immutable performance data directly from the completed agent payout ledger:
```sql
SELECT agency_id, MAX(this_month_diamonds) AS period_diamonds
FROM agency_salary_payouts
WHERE period_ym = '2026-10' AND dry_run = 0
GROUP BY agency_id;
```
Agencies not yet present in the ledger are dynamically calculated via `agency_month_stats_batch()`.

### 2. Transaction Atomicity & Concurrency Protection
Each payout runs in a dedicated database transaction:
- **Row-Level Lock:** `SELECT id FROM users WHERE id=? FOR UPDATE` prevents concurrent balance adjustments.
- **Idempotency Check:** `SELECT id FROM staff_commission_payouts WHERE staff_user_id=? AND staff_role=? AND period_ym=? AND dry_run=0 LIMIT 1` ensures no user can ever be credited twice for the same period.
- **Rollback Guarantee:** Any database or credit exception triggers an immediate transaction rollback with zero balance alteration.

### 3. Dual-Wallet Balance Synchronization
To ensure 100% consistency between the user table and coins table:
1. Ensures wallet row exists: `INSERT IGNORE INTO user_coins (user_id, gold_coins, diamond_coins) VALUES (?, 0.00, 0.00)`.
2. Updates `user_coins.diamond_coins = diamond_coins + ?`.
3. Updates `users.diamond_coins = diamond_coins + ?`.
4. Inserts permanent ledger record in `staff_commission_payouts`.

### 4. Automated Notification Dispatch
After transaction commit, an in-app system notice is sent to each staff member:
```text
Title: Staff Salary Credited
Body: Dear [Role]
Your salary has been successfully credited to your diamond Wallet. Please check your wallet and confirm that the amount has been received.
Thank you for your cooperation.
```
Upon successful dispatch, `staff_commission_payouts.message_ok` is updated to `1`.

---

## 5. Admin Panel & Report Pages

### 1. Staff Salary Statement & Approval (`staff_payouts_approval.php`)
- **URL:** `https://swanstarvoice.online/admin/src/pages/profile/staff_payouts_approval.php`
- **Purpose:** Official pre-payment / statement approval overview for October 2026.
- **Display Rules:**
  - Shows all 61 eligible staff members with their earned tree diamonds, base agency salary, commission rate, and calculated diamonds.
  - Summary cards reflect: **Calculated: \$541.29**, **Remaining: \$0.00**, **Credited: 902,150,000 Diamonds**.
  - **Paid Badge:** Intentionally **not displayed** on this page per client preference (kept clean with standard 11 financial columns).
  - **Download / Save PDF:** Generates official statement via `staff_payouts_approval_print.php`.

### 2. Staff Payouts Transaction Ledger (`staff_payouts.php`)
- **URL:** `https://swanstarvoice.online/admin/src/pages/profile/staff_payouts.php`
- **Purpose:** Permanent transaction records of all completed salary payouts.
- **Display Rules:**
  - Displays every live credit transaction with timestamp, staff ID/UID, role, country, period, commission $, and diamonds credited.
  - **Paid Badge:** Prominently displays the green badge `<span class="badge badge-success"><i class="mdi mdi-check-circle"></i> Paid</span>` on every row.
  - Supports role, period, country, and search filters with pagination.
  - **Download PDF (Country-wise):** Generates country-grouped PDF statement via `staff_payouts_print.php` with Paid status indicated.

---

## 6. Modified Source Files on Swan Star

| File Path | Description of Changes |
|---|---|
| `/var/www/swanstar/public/staff_commission_helper.php` | Integrated `agency_salary_payouts` settled performance into `staff_commission_build_candidates()` to guarantee exact parity with approval calculations. |
| `/var/www/swanstar/public/staff_commission_payout_cli.php` | Payout CLI runner supporting `--dry-run` and `--live` flags with full transaction locking. |
| `/var/www/swanstar/public/admin/src/pages/profile/staff_payouts_approval.php` | Adjusted row filter to retain paid October statement data; clean financial columns without Paid badge. |
| `/var/www/swanstar/public/admin/src/pages/profile/staff_payouts_approval_print.php` | Statement print / PDF template aligned with 11-column statement format. |
| `/var/www/swanstar/public/admin/src/pages/profile/staff_payouts.php` | Added dedicated `Status` column with green `Paid` badge and updated table colspan. |
| `/var/www/swanstar/public/admin/src/pages/profile/staff_payouts_print.php` | Added `Status` column with `Paid` label in country-wise printable PDF. |

---

## 7. Verification & Audit Commands

Run the following commands on the Swan Star server (`<CHANGE_ME_HOST>`) to verify payout records:

```bash
# 1. Total October 2026 Payouts
mysql swanstar_api -e "SELECT COUNT(*) as total_rows, SUM(commission_usd) as total_comm_usd, SUM(diamonds_credited) as total_diamonds, SUM(message_ok) as total_msgs FROM staff_commission_payouts WHERE period_ym = '2026-10' AND dry_run = 0;"

# 2. Payout Breakdown by Role
mysql swanstar_api -e "SELECT staff_role, COUNT(*) as count, SUM(commission_usd) as usd, SUM(diamonds_credited) as diamonds FROM staff_commission_payouts WHERE period_ym = '2026-10' AND dry_run = 0 GROUP BY staff_role;"

# 3. Check Individual User Wallet Balance
mysql swanstar_api -e "SELECT u.id, u.name, u.diamond_coins as user_diamonds, uc.diamond_coins as coin_diamonds FROM users u JOIN user_coins uc ON uc.user_id = u.id WHERE u.id = 60037053;"
```

