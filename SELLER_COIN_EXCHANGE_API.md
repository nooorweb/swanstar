# Seller Coin Exchange API Documentation

> **Base URL**: `https://swanstarvoice.online/coin_seller_api.php`  
> **Method**: `POST`  
> **Content-Type**: `application/json`  
> **Authentication**: `Authorization: Bearer <API_TOKEN>` (or session cookie)

---

## 1. Overview & Workflow

The **Seller Coin Exchange** mechanism routes incoming seller coins into an isolated pending pool (`exchange_balance`) rather than the seller's active spendable stock (`merchant_coins`). The seller can then exchange these pending coins into their spendable wallet by verifying a 4-digit security PIN.

### Eligibility Rules
- **Eligible Sellers**: `super`, `global`, and `merchant` sellers only.
- **Unchanged**: `normal` sellers and normal app users bypass exchange pools completely (coins go directly to spendable wallet with zero fee).

### Fee Formula
- Company exchange fee (dynamically configured via Admin Panel $\to$ **Withdrawal Settings**, default: 175,000 fee per 800,000 coins = 218,750 fee per 1,000,000 coins = 21.875%):
  $$\text{fee} = \left\lfloor \frac{\text{amount} \times \text{fee\_per\_800k}}{800000} \right\rfloor$$
- Net credited to spendable wallet:
  $$\text{credited} = \text{amount} - \text{fee}$$
- The company retains the fee. Any positive integer coin amount is supported.
- **Default Reference Benchmarks**:
  - **800,000 coins**: Fee = `175,000`, Credited = `625,000`
  - **1,000,000 coins**: Fee = `218,750`, Credited = `781,250`
- **Admin Configuration**:
  - Controlled under Admin Panel $\to$ `pages/profile/withdrawals.php` via `Seller Exchange Fee (per 800k)`.
  - Setting stored in `app_settings` (`seller_exchange_fee_per_800k`). Updates take effect immediately with zero downtime.

---

## 2. API Endpoints & Actions

### 1) Check Exchange Status (`exchange_status`)
Retrieves the seller's unexchanged coin balance, PIN setup status, and current exchange rates.

#### Request
```http
POST /coin_seller_api.php HTTP/1.1
Host: swanstarvoice.online
Authorization: Bearer <API_TOKEN>
Content-Type: application/json

{
  "action": "exchange_status",
  "seller_id": "10039960"
}
```

#### Response (`200 OK`)
```json
{
  "status": "success",
  "data": {
    "exchange_balance": 2500000,
    "pin_set": false,
    "fee_per_million": 218750,
    "fee_per_800k": 218750,
    "exchange_unit": 1000000,
    "exchange_base_unit": 1000000
  }
}
```

---

### 2) Set or Change PIN (`set_exchange_pin`)
Configures a 4-digit PIN for first-time use or changes an existing PIN. PINs are stored securely as bcrypt hashes.

#### A. First-Time Setup
```http
POST /coin_seller_api.php HTTP/1.1
Host: swanstarvoice.online
Authorization: Bearer <API_TOKEN>
Content-Type: application/json

{
  "action": "set_exchange_pin",
  "seller_id": "10039960",
  "pin": "1234"
}
```

#### Response (`200 OK`)
```json
{
  "status": "success",
  "message": "Exchange PIN set successfully",
  "data": {
    "seller_id": "10039960",
    "pin_set": true
  }
}
```

> **Note**: If a PIN already exists and `set_exchange_pin` is called without `old_pin`, the API rejects the request and returns `"pin_set": true` so the client UI prompts the user to enter their current PIN.

#### B. Change Existing PIN
```http
POST /coin_seller_api.php HTTP/1.1
Host: swanstarvoice.online
Authorization: Bearer <API_TOKEN>
Content-Type: application/json

{
  "action": "set_exchange_pin",
  "seller_id": "10039960",
  "old_pin": "1234",
  "pin": "5678"
}
```

#### Response (`200 OK`)
```json
{
  "status": "success",
  "message": "Exchange PIN changed successfully",
  "data": {
    "seller_id": "10039960",
    "pin_set": true
  }
}
```

---

### 3) Exchange Pending Coins (`exchange_pending_coins`)
Converts pending coins from `exchange_balance` to the seller's active spendable stock (`merchant_coins`) with fee deduction.

#### Request
```http
POST /coin_seller_api.php HTTP/1.1
Host: swanstarvoice.online
Authorization: Bearer <API_TOKEN>
Content-Type: application/json

{
  "action": "exchange_pending_coins",
  "seller_id": "10039960",
  "amount": 1000000,
  "pin": "5678"
}
```

#### Response (`200 OK`)
```json
{
  "status": "success",
  "message": "Exchanged",
  "data": {
    "transaction_id": "ex-1",
    "gross": 1000000,
    "company_fee": 218750,
    "credited": 781250,
    "exchange_balance": 1500000,
    "coins_wallet_balance": 799981250,
    "pin_set": true
  }
}
```

---

### 4) Exchange History (`exchange_history`)
Returns audit records for conversions previously executed by this seller, including net/gross amounts and depositing sender information.

#### Request
```http
POST /coin_seller_api.php HTTP/1.1
Host: swanstarvoice.online
Authorization: Bearer <API_TOKEN>
Content-Type: application/json

{
  "action": "exchange_history",
  "seller_id": "10039960",
  "limit": 50
}
```

#### Response (`200 OK`)
```json
{
  "status": "success",
  "history": [
    {
      "id": "ex-1",
      "gross": 1000000,
      "company_fee": 100000,
      "credited": 900000,
      "created_at": "2026-11-10 18:00:00",
      "sender_name": "FLEX",
      "sender_id": "10039960"
    }
  ]
}
```

---

## 3. Updates to Existing Endpoints

### `give_coins`
When sending coins to a receiver whose `seller_type` is `super`, `global`, or `merchant`:
- The sender is debited immediately.
- The receiver's spendable stock is not credited.
- The receiver's `exchange_balance` is credited by the full amount.
- **Success payload**:
  ```json
  {
    "status": "success",
    "message": "Coins transferred to seller exchange pool (pending exchange)",
    "data": {
      "transaction_id": 14205,
      "transfer_id": 8901,
      "credited_to": "exchange_pool",
      "amount": 1000000,
      "seller_new_balance": 5000000
    }
  }
  ```

### `my_profile` and `dashboard`
Responses now include `exchange_balance`, `exchange_pin_set`, and `pin_set` at the root and within the `wallet` object:
```json
{
  "status": "success",
  "exchange_balance": 2500000,
  "exchange_pin_set": true,
  "pin_set": true,
  "wallet": {
    "coins_wallet_balance": 500000,
    "exchange_balance": 2500000,
    "exchange_pin_set": true,
    "pin_set": true
  }
}
```

---

### `merchant_update_withdrawal` (Withdrawal Approval)
**Endpoint**: `/withdrawal_system.php`  
**Action**: `merchant_update_withdrawal`  
**When `status` is `"approved"`**:

- If the approving seller's `seller_type` is `super`, `global`, or `merchant`:
  - The seller credit is **not** added to `merchant_coins` (`coins_wallet_balance`).
  - The full credit is added to `exchange_balance` (`credited_to: "exchange_pool"`).
  - No exchange fee is taken upon approval. The standard company exchange fee (`floor(amount * 100000 / 1000000)`) is deducted later when the seller calls `exchange_pending_coins`.
  - The user's diamonds are deducted, and the user completion notification stays as it is.
- If `seller_type` is `normal`:
  - The credit goes directly to their spendable wallet (`merchant_coins` / `coins_wallet_balance`), unchanged.

#### Request
```http
POST /withdrawal_system.php HTTP/1.1
Host: swanstarvoice.online
Content-Type: application/x-www-form-urlencoded

action=merchant_update_withdrawal&merchant_id=10039960&request_id=317&status=approved&notes=Paid+via+bank
```

#### Success Response (Super / Global / Merchant Seller)
```json
{
  "status": "success",
  "message": "Withdrawal approved. Seller credit is waiting in the exchange pool.",
  "data": {
    "request_id": 317,
    "credited_to": "exchange_pool",
    "seller_credit_amount": 480000,
    "exchange_balance": 480000,
    "coins_wallet_balance": 799840000
  }
}
```
- `coins_wallet_balance`: Spendable wallet balance after approval, unchanged by this credit.
- `exchange_balance`: Includes this credit. Both `dashboard` and `my_profile` return the same `exchange_balance`, displaying it in the Freight Forwarding screen as pending exchange.


