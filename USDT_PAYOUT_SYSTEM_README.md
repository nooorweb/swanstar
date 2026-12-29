# USDT Crypto Payout & Dynamic Company Fee System

> **Swan Star Backend Technical & Operational Handbook**  
> Complete technical documentation for USDT Cryptocurrency Withdrawals (TRC20 / BEP20) and Dynamic Company Fee Architecture on Swan Star (`swanstarvoice.online`).

---

## 1. Overview & Business Context

The **USDT Crypto Payout System** allows contracted hosts, users, and coin sellers on Swan Star to withdraw accumulated diamond earnings directly into cryptocurrency wallets in **Tether (USDT)**.

### Key Objectives
1. **Dynamic Company Fee**: Replaced legacy fixed 5% fee with an administrator-controlled dynamic rate (`payment_methods.fee_percent`).
2. **Transparent Fee Splits**: Both the coin seller and company admin see the exact same financial breakdown (`gross_amount_usd`, `fee_percent`, `company_fee_usd`, `net_amount_usd`).
3. **Zero Balance Leakage**: User diamond balances are debited in full for the gross USD withdrawal amount. The company fee is deducted from the fiat/crypto payout, never discounted from the user's debited diamonds.
4. **Server-Side Authoritative Recalculation**: The mobile app and web clients show a preview, but the server authoritatively recalculates the split from the database to prevent client tampering.

---

## 2. Mathematical Model & Currency Rates

### Host Diamond Conversion Rate
- **Base Rate**: `800,000 diamonds = $0.60 USD`
- **Exchange Rate**: `1 USD = 1,333,333.3333 diamonds`
- **Minimum Withdrawal**: `$100.00 USD` (equivalent to `133,333,333.33` diamonds, rounded to `133,333,334`)

### Fee Calculation Logic
For any withdrawal with gross USD amount $G$ and company fee percentage $F\%$:

$$\text{Company Fee (USD)} = G \times \left(\frac{F}{100}\right)$$
$$\text{Net Payout to User (USD)} = G - \text{Company Fee}$$
$$\text{Diamonds Debited} = \text{round}\left(G \times 1,333,333.3333\right)$$

### Fee Percentage Examples
- **`fee_percent = 3` (3%)**:  
  Gross `$100.00` $\rightarrow$ User receives `$97.00 USDT`, Company fee `$3.00 USD`. Debited: `133,333,334` diamonds.
- **`fee_percent = 7.5` (7.5%)**:  
  Gross `$200.00` $\rightarrow$ User receives `$185.00 USDT`, Company fee `$15.00 USD`. Debited: `266,666,667` diamonds.
- **`fee_percent = 0` (0% - No Fee)**:  
  Gross `$100.00` $\rightarrow$ User receives `$100.00 USDT`, Company fee `$0.00 USD`. Debited: `133,333,334` diamonds.

> [!IMPORTANT]
> `fee_percent` is strictly encoded as a **number** (e.g. `3` or `7.5`), never as a string label (`"3%"`). If `fee_percent` is missing, the client does not guess 5% and blocks the transaction until refreshed from the catalog.

---

## 3. Payment Method Catalog

### Endpoints
- `POST/GET /public/withdrawal_system.php?action=get_payment_methods`
- `POST/GET /public/withdrawal_system.php?action=get_banks`

### USDT Catalog Item Specification (ID 12)
```json
{
  "id": 12,
  "bank_id": 0,
  "payment_method_id": 12,
  "name": "USDT",
  "payment_method_name": "USDT",
  "type": "crypto",
  "is_active": 1,
  "logo": "https://swanstarvoice.online/uploads/payment_methods/usdt.png",
  "min_amount_usd": 100,
  "fee_percent": 3,
  "networks": [
    {
      "code": "TRC20",
      "address_hint": "T + 33 Base58 characters",
      "address_regex": "^T[1-9A-HJ-NP-Za-km-z]{33}$"
    },
    {
      "code": "BEP20",
      "address_hint": "0x + 40 hexadecimal characters",
      "address_regex": "^0x[0-9a-fA-F]{40}$"
    }
  ],
  "country": "Global",
  "source": "payment_methods"
}
```

### Supported Networks & Address Validation
| Network Code | Protocol | Validation Specification | Example Address |
|---|---|---|---|
| `TRC20` | TRON | Starts with `T`, followed by 33 Base58 characters (34 total). Excludes `0`, `O`, `I`, `l`. | `TMuA6YqfCeX8EhbfYEg5y7S4DqzSJireY9` |
| `BEP20` | Binance Smart Chain | Starts with `0x`, followed by 40 hexadecimal characters (case-insensitive or EIP-55 checksum). | `0x5aAeb6053F3E94C9b9A09f33669435E7Ef1BeAed` |
| `ERC20` | Ethereum | `0x` + 40 hex characters. | `0xd8dA6BF26964aF9D7eEd9e03E53415D37aA96045` |
| `POLYGON` | Polygon (MATIC) | `0x` + 40 hex characters. | `0x71C7656EC7ab88b098defB751B7401B5f6d8976F` |
| `SOL` | Solana | Base58 string, 32 to 44 characters. | `7EYnhQoR9YM3N7UoaKRoA44Uy8Jeaici3MmJh254GF8A` |

---

## 4. Alias Resolution Order

When processing incoming requests, helper functions extract the fee percent using this exact precedence hierarchy:
1. `fee_percent` *(Preferred standard)*
2. `fee_percentage`
3. `usdt_fee_percent`
4. `company_fee_percent`
5. Database Catalog Rate fallback (`payment_methods.fee_percent` $\rightarrow$ default `3.0`)

Implemented in `crypto_extract_fee_percent(array $data, ?float $fallback = null)`:
```php
function crypto_extract_fee_percent(array $data, ?float $fallback = null): ?float {
    $keys = ['fee_percent', 'fee_percentage', 'usdt_fee_percent', 'company_fee_percent'];
    foreach ($keys as $k) {
        if (isset($data[$k]) && is_numeric($data[$k])) {
            return (float) $data[$k];
        }
    }
    return $fallback;
}
```

---

## 5. Database Schema & Persistence

Withdrawal requests are stored in the `withdrawal_requests` table with dedicated crypto audit columns:

```sql
ALTER TABLE withdrawal_requests
  ADD COLUMN IF NOT EXISTS network VARCHAR(32) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS currency VARCHAR(16) DEFAULT 'USDT',
  ADD COLUMN IF NOT EXISTS wallet_address VARCHAR(128) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS gross_amount_usd DECIMAL(12,2) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS net_amount_usd DECIMAL(12,2) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS payout_to_user_usd DECIMAL(12,2) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS fee_percent DECIMAL(5,2) DEFAULT 3.00,
  ADD COLUMN IF NOT EXISTS fee_amount_usd DECIMAL(12,2) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS company_fee_usd DECIMAL(12,2) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS payout_to_company_usd DECIMAL(12,2) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS min_amount_usd DECIMAL(12,2) DEFAULT 100.00,
  ADD COLUMN IF NOT EXISTS tx_hash VARCHAR(128) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS payment_method_detail LONGTEXT DEFAULT NULL;
```

---

## 6. Admin Panel Management

### 1. Dynamic Fee Configuration
- **Location**: [public/admin/src/pages/profile/withdrawals.php](file:///d:/Big%20star/public/admin/src/pages/profile/withdrawals.php)
- **Controls**:
  - Minimum withdrawal threshold (diamonds)
  - Seller multiplier
  - **USDT Company Fee (%)**: Direct input with step `0.1` (e.g. `0`, `3`, `7.5`).
- **Effect**: Updates `payment_methods.fee_percent` instantly. The mobile app automatically receives the new fee on its next catalog fetch.

### 2. Request Review & Approval
- **Location**: [public/admin/src/pages/profile/user_withdrawal_requests.php](file:///d:/Big%20star/public/admin/src/pages/profile/user_withdrawal_requests.php)
- **Features**:
  - Displays gross USD, net payout to user, and company fee split.
  - Displays user wallet address with 1-click copy.
  - Allows entering the on-chain **Blockchain Transaction Hash (`tx_hash`)** upon approval.
  - Automatically notifies host and coin seller upon approval/rejection.

---

## 7. Web User Portal

- **Location**: [public/dashboard/user_withdrawals.php](file:///d:/Big%20star/public/dashboard/user_withdrawals.php)
- **Features**:
  - Allows selecting between Bank Account and USDT Crypto Wallet.
  - Real-time client-side calculation preview showing:
    - Gross USD equivalent
    - Dynamic Company Fee deduction
    - Net USDT payout to user wallet
  - Client-side regex format checking for TRC20 and BEP20 addresses.

---

## 8. Multiple Payout Accounts (Side-by-Side per Method)

The system supports keeping multiple saved payout accounts side-by-side for each user (e.g. JazzCash, USDT, Easypaisa):

### 1. `add_bank`
- **Fields Supported**:
  - `allow_multiple = 1`
  - `replace_existing_method_only = 1`
  - `saved_account_id`: When sent, updates that specific row only.
  - `payment_method_id` / `bank_id`: Catalog method id.
- **Rules**:
  - Inserts a new row when the user has no row for that `payment_method_id`.
  - When updating a method, only the row for that method is updated. Other saved methods are never deleted or overwritten.
  - USDT TRC20 and USDT BEP20 belong to the same USDT method (ID 12); switching between TRC20 and BEP20 updates the user's USDT row, preserving other methods (e.g. JazzCash).
  - Returns the user payout row ID in `data.id` and `data.bank_id` (so Flutter models correctly identify the saved account).

### 2. `get_banks`
- Returns every saved account in `data.saved_accounts` (and `data.user_accounts`).
- Enriched with catalog `logo`, `name`, `user_account`, `account_holder_name`, `payee`, and network details.
- Returns catalog methods separately so users can still add unsaved methods.

### 3. `delete_bank`
- Accepts `saved_account_id`, `id`, `account_id`, or `bank_id`.
- Deletes only the targeted row `WHERE id = ? AND user_id = ?`, leaving other methods intact.

### 4. Withdrawal Submission
- `request_coin_seller_withdrawal` and `request_withdrawal_v2` strictly use the submitted request fields (`bank_id`, `user_account`, `account_holder_name`, `network`, `wallet_address`).
- Never overrides submitted request data with an arbitrary database lookup.

---

## 9. Automated Test Suite

Automated test suites verify both the USDT crypto payout flow and the multiple payout accounts feature:

### Commands:
```powershell
php tests/test_usdt_withdrawal_flow.php
php tests/test_multiple_payout_accounts.php
```

### Test Coverage (30 / 30 Tests - 100% Pass)
1. **USDT Crypto Payout Suite** (`tests/test_usdt_withdrawal_flow.php`): 23 tests covering TRC20/BEP20 address regex, conversion rates, 3%/7.5%/0% dynamic fees, alias priority, and field preservation.
2. **Multiple Accounts Suite** (`tests/test_multiple_payout_accounts.php`): 7 tests covering side-by-side account creation (JazzCash, USDT, Easypaisa), method-scoped updates (TRC20 -> BEP20), explicit `saved_account_id` updates, `get_banks` full list with logos, and single-row `delete_bank`.

---

## 10. Codebase File Manifest

| File Path | Role & Purpose |
|---|---|
| [public/crypto_wallet_validator_helper.php](file:///d:/Big%20star/public/crypto_wallet_validator_helper.php) | Address regex validator, dynamic split calculator, alias extractor. |
| [public/withdrawal_coin_seller_helper.php](file:///d:/Big%20star/public/withdrawal_coin_seller_helper.php) | Catalog provider (`withdrawal_cs_get_banks_payload`), multiple account management (`add_bank`, `delete_bank`), request enrichment. |
| [public/withdrawal_system.php](file:///d:/Big%20star/public/withdrawal_system.php) | Public APIs: `get_banks`, `get_payment_methods`, `delete_bank`, `request_withdrawal_v2`, `update_withdrawal_status`. |
| [public/admin/src/pages/profile/withdrawals.php](file:///d:/Big%20star/public/admin/src/pages/profile/withdrawals.php) | Admin interface to configure dynamic USDT company fee. |
| [public/admin/src/pages/profile/user_withdrawal_requests.php](file:///d:/Big%20star/public/admin/src/pages/profile/user_withdrawal_requests.php) | Admin review modal with crypto split preview and `tx_hash` entry. |
| [public/dashboard/user_withdrawals.php](file:///d:/Big%20star/public/dashboard/user_withdrawals.php) | User frontend withdrawal portal with live calculation preview. |
| [tests/test_usdt_withdrawal_flow.php](file:///d:/Big%20star/tests/test_usdt_withdrawal_flow.php) | Comprehensive USDT payout automated test suite (23/23 pass). |
| [tests/test_multiple_payout_accounts.php](file:///d:/Big%20star/tests/test_multiple_payout_accounts.php) | Multiple payout accounts side-by-side test suite (7/7 pass). |

---

## 11. Backend Engineering Audit Resolutions (October 2026)

Following a senior architectural and financial integrity audit of the withdrawal subsystem, the following targeted resolutions were applied and verified:

1. **Direct Official Withdrawal Parameter Alignment (`requestWithdrawalV2`)**:
   - Resolved a fatal PHP 8.3 `ArgumentCountError` in [public/withdrawal_system.php](file:///d:/Big%20star/public/withdrawal_system.php) by aligning the prepared statement types and bound arguments to exactly 20 elements (`"iiiddsssssddddddddss"`), including `payment_method_id` and `min_amount_usd`.
2. **Unified Action Routing for Legacy `request_withdrawal`**:
   - Both `action=request_withdrawal` and `action=request_withdrawal_v2` now route directly to `requestWithdrawalV2()`, ensuring all incoming client requests execute pessimistic diamond locking (`FOR UPDATE`), address validation, and dynamic fee splitting.
3. **Database-Level Composite Unique Constraint Protection**:
   - Added an idempotent schema migration check in `withdrawal_cs_ensure_schema()` within [public/withdrawal_coin_seller_helper.php](file:///d:/Big%20star/public/withdrawal_coin_seller_helper.php) ensuring `UNIQUE KEY unique_user_method (user_id, payment_method_id)` protects against concurrent duplicate account inserts.
4. **Validation & Test Execution**:
   - 100% pass across all 30 automated test cases (23 USDT crypto tests + 7 multiple account tests).


