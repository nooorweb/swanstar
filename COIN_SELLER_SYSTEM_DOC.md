# Coin Seller System

Sukoon, Oniza, Foorparty — teeno pe live hai.

---

## Wallets — naam aur DB

| App pe naam | DB field | Kaun |
|-------------|----------|------|
| **User Wallet** | `user_coins.gold_coins` | Normal app user |
| **Normal Coins Wallet** | `users.merchant_coins` + `seller_type=normal` | Normal coin seller stock |
| **Super Coins Wallet** | `users.merchant_coins` + `seller_type=super` | Super coin seller stock |
| **Merchant Coins Wallet** | `users.merchant_coins` + `seller_type=merchant` | Merchant coin seller stock (country-locked) |
| **Global Coins Wallet** | `users.merchant_coins` + `seller_type=global` | Global coin seller stock (worldwide) |

Har seller ka balance **ek hi field** `merchant_coins` mein hai. Type se pata chalta hai wallet ka naam kya dikhega.

API ab ye fields bhi deti hai:
- `coins_wallet_key` — `normal_coins_wallet` / `super_coins_wallet` / `merchant_coins_wallet` / `global_coins_wallet`
- `coins_wallet_label` — screen pe title
- `coins_wallet_balance` — balance (same as `merchant_coins`)

---

## Poora flow

```
ADMIN
  │
  ├─ Global Coin Seller banata hai (sirf admin)
  │     ├─ stock → Global Coins Wallet
  │     ├─ coins de → Super / Normal seller ke wallet mein (worldwide)
  │     ├─ Super seller create ✅
  │     ├─ Normal seller create ✅
  │     ├─ Merchant create ❌ (sirf Admin)
  │     └─ Global create ❌ (sirf Admin)
  │
  ├─ Merchant Coin Seller banata hai (sirf admin)
  │     ├─ stock → Merchant Coins Wallet
  │     ├─ country locked (server source of truth, e.g. PK / Pakistan aliases)
  │     ├─ same country user → User Wallet
  │     ├─ same country Normal seller → Normal Coins Wallet ✅
  │     ├─ same country Super seller → Super Coins Wallet ✅
  │     ├─ Merchant ya Global ko send ❌
  │     ├─ Super seller create ✅ (same country)
  │     ├─ Normal seller create ✅ (same country)
  │     ├─ Merchant create ❌ (sirf Admin)
  │     ├─ Global create ❌ (sirf Admin)
  │     └─ withdrawal ❌ (cannot process withdrawals)
  │
  ├─ Super Coin Seller
  │     ├─ stock → Super Coins Wallet
  │     ├─ same country user → User Wallet
  │     ├─ same country seller → unka seller wallet
  │     ├─ Normal seller create ✅
  │     ├─ Merchant create ❌ (sirf Admin)
  │     └─ withdrawal same country ✅
  │
  └─ Normal Coin Seller (country wise)
        ├─ stock → Normal Coins Wallet
        ├─ same country user → User Wallet
        ├─ same country Normal seller → Normal Coins Wallet ✅
        ├─ same country Super seller → Super Coins Wallet ✅
        ├─ Merchant ya Global seller ko ❌
        ├─ sub-seller create ❌
        └─ withdrawal ❌
```

### Kaun kisko bhej sakta hai (seller → seller)

| Bhejne wala | Bhej sakta hai |
|-------------|----------------|
| **Normal** | Normal + Super seller (same country) |
| **Super** | Normal + Super + Global seller (same country) |
| **Merchant** | Normal + Super seller (strictly same country only) |
| **Global** | Normal + Super + Global (worldwide) |

### Category rule (seller ko coins bhejte waqt)

App pe receiver category select karo — `target_seller_type` API mein bhejo.

| App pe click | Receiver asal mein | Result |
|--------------|-------------------|--------|
| Normal | Normal seller | ✅ coins jayenge |
| Super | Super seller | ✅ coins jayenge |
| Global | Global seller | ✅ coins jayenge |
| Normal | Super seller | ❌ Category galat hai |
| Super | Normal seller | ❌ Category galat hai |
| Merchant | Normal seller | ✅ coins jayenge (same country) |
| Merchant | Super seller | ✅ coins jayenge (same country) |
| Merchant | Merchant / Global | ❌ Denied |
| Koi bhi | Merchant seller | ❌ Sellers cannot top up Merchants |

Normal **user** ko bhejna = simple send, category ki zaroorat nahi (lekin Merchant ke liye target user lazmi same country ka hona chahiye).
Target seller na hone par exact errors:
- Normal category mangi par user seller nahi: `"This user is not a Normal coin seller."`
- Super category mangi par user super seller nahi: `"This user is not a Super coin seller."`

### Coins kahan jate hain

| Bhejne wala | Target | Coins kahan |
|-------------|--------|-------------|
| Koi bhi seller | Normal user | **User Wallet** |
| Normal | Normal seller | **Normal Coins Wallet** |
| Normal | Super seller | **Super Coins Wallet** |
| Merchant | Normal seller | **Normal Coins Wallet** (same country) |
| Merchant | Super seller | **Super Coins Wallet** (same country) |
| Super | Normal seller | **Normal Coins Wallet** |
| Super | Super seller | **Super Coins Wallet** |
| Super | Global seller | **Global Coins Wallet** |
| Global | Koi seller | us type ka **Coins Wallet** |

### Country

- **Normal** → sirf apni country ke users
- **Super** → sirf apni country (users + sellers)
- **Merchant** → sirf apni country (users + sellers; strict server-side source of truth using country aliases e.g. PK / Pakistan). Missing ya mismatched country par: `"Merchant sellers can only work with users in {country}."`
- **Global** → bina country limit (worldwide)

---

## Admin panel

- Sukoon: `https://swanstarvoice.online/admin/src/pages/profile/coin_seller_management.php`
- Oniza: `https://swanstarvoice.online/admin/src/pages/profile/coin_seller_management.php`
- Foorparty: `https://foorparty.online/admin/src/pages/profile/coin_seller_management.php`

Sidebar: **Coin Seller System**  
Permission: `coin_seller_manage`

Admin Merchant create/manage kar sakta hai (country required, non-empty, not "Global").
Admin stock add karta hai → seller ke `merchant_coins` (us type ke wallet) mein jata hai.

---

## APIs

```
Authorization: Bearer <CHANGE_ME>
Content-Type: application/json
```

- Sukoon: `https://swanstarvoice.online/coin_seller_api.php`
- Oniza: `https://swanstarvoice.online/coin_seller_api.php`
- Foorparty: `https://foorparty.online/coin_seller_api.php`

### dashboard (seller app home)

```json
{ "action": "dashboard", "seller_id": 90039504 }
```

Response (Merchant seller example):
```json
{
  "wallet": {
    "coins_wallet_key": "merchant_coins_wallet",
    "coins_wallet_label": "Merchant Coins Wallet",
    "coins_wallet_balance": 50000,
    "merchant_coins": 50000,
    "stock": 50000
  },
  "country": "Pakistan",
  "permissions": {
    "can_give_coins": true,
    "can_give_to_sellers": true,
    "can_create_seller": true,
    "can_create_normal": true,
    "can_create_super": true,
    "can_create_global": false,
    "can_process_withdrawals": false
  },
  "create_options": ["normal", "super"]
}
```

Flutter: `wallet.coins_wallet_label` screen title pe, `wallet.coins_wallet_balance` amount pe.

### give_coins

```json
{
  "action": "give_coins",
  "seller_id": 90039504,
  "user_id": 90039510,
  "amount": 1000
}
```

**Seller ko bhejte waqt** category select zaroori (Normal / Super / Global):
```json
{
  "action": "give_coins",
  "seller_id": 90039504,
  "user_id": 90039520,
  "amount": 5000,
  "target_seller_type": "normal"
}
```

### Send rules

1. Normal user → simple send, user wallet (Merchant: same country only)
2. Normal seller → Normal / Super seller (same country, category match)
3. Super seller → Normal / Super / Global seller (same country, category match)
4. Merchant seller → Normal / Super seller (same country strictly, category match)
5. Global → sab sellers ko (category match)
6. Galat category → `Category galat hai` / `"This user is not a Normal coin seller."` / `"This user is not a Super coin seller."`

- Target user → `mode: "user"` → User Wallet
- Target seller → `mode: "seller"` → us seller ka coins wallet

### create_sub_seller

| Creator | Bana sakta hai | Country shart |
|---------|----------------|---------------|
| Super | Normal only | Same country |
| Merchant | Normal + Super | Same country (target inherits merchant country) |
| Global | Normal + Super | Worldwide |
| Koi bhi seller | Merchant ❌ (Admin only) | Global ❌ (Admin only) |

### Friend Recharge list

`POST get_all_users.php` → `{ "merchant": 1 }`

Har seller pe: `seller_type`, `seller_type_label`, `seller_status`, `seller_whatsapp`, `merchant_coins`

List badge text → `seller_type_label`:
- Normal Coins Seller
- Super Coins Seller
- Merchant Coins Seller
- Global Coins Seller

Dashboard balance screen → `wallet.coins_wallet_label` = Normal/Super/Merchant/Global **Coins Wallet**

### Withdrawals

Sirf **Super** aur **Global** — Normal aur Merchant blocked (`normal_seller_withdrawal_denied`, `merchant_seller_withdrawal_denied`)

Host/user withdrawal approve hone pe **processing seller** ke `merchant_coins` (Super/Global Coins Wallet) mein auto-credit hota hai.  
API: `withdrawal_system.php` → `action=merchant_update_withdrawal` (status `approved`)

Helper: `withdrawal_seller_credit_helper.php`

#### App-wise seller credit (live)

| App | Kaun process kare | Formula | Example |
|-----|-------------------|---------|---------|
| **Oniza** | Super / Global seller | `Seller Coins = (X ÷ 180,000) × 96,000` | 180,000 withdraw → **96,000** seller coins |
| **Sukoon** | Reseller (Super / Global) | `Seller Coins = X × 0.6` | 1,000,000 withdraw → **600,000** seller coins |

`X` = host withdrawal amount (`withdrawal_requests.amount` — demand units / diamonds)

#### Backend steps (approve)

```
1. Host withdrawal request (amount = X)
2. Super/Global seller approve kare (merchant_update_withdrawal)
3. USD/value math (Oniza) ya direct ratio (Sukoon)
4. Host balance se X deduct (agar pehle reserve nahi hua)
5. Seller merchant_coins += calculated credit
6. Ledger: coin_transactions + coin_seller_transfers (type: withdrawal_seller_credit)
```

**Reject** pe host ko diamonds wapas (`withdrawal_refund_user_balance_on_reject`).

#### Payment proof for coin-seller withdrawals

After a seller confirms a coin-seller withdrawal, the seller must upload payment proof within 48 hours. The screenshot remains attached to the withdrawal for admin review. The withdrawal requester receives a Swan Star Assistant message with the screenshot when proof is uploaded; the seller receives the existing upload confirmation.

The withdrawal expiry cron sends one reminder to the seller at 12, 24, and 36 hours after confirmation while proof is still required. If proof is not uploaded by 48 hours, the existing overdue flow locks the seller's diamonds and coins and suspends the seller's withdrawals. These proof notifications and reminders apply only when `request_type = 'coin_seller'`; official/company withdrawals are excluded.

#### Examples

**Oniza**

| Host withdrawal (X) | Seller credit |
|---------------------|---------------|
| 180,000 | 96,000 |
| 90,000 | 48,000 |
| 360,000 | 192,000 |

**Sukoon**

| Host withdrawal (X) | Seller credit |
|---------------------|---------------|
| 1,000,000 | 600,000 |
| 500,000 | 300,000 |
| 2,000,000 | 1,200,000 |

#### merchant_update_withdrawal

```json
{
  "action": "merchant_update_withdrawal",
  "merchant_id": 90039504,
  "request_id": 123,
  "status": "approved",
  "notes": "paid via bank",
  "payment_method": "bank",
  "merchant_txn_id": "TXN-001"
}
```

Approve response mein `data.seller_credit` aata hai:

```json
{
  "status": "success",
  "message": "Withdrawal approved by merchant. Seller credited 600000 coins",
  "data": {
    "request_id": 123,
    "merchant_id": 90039504,
    "withdrawal_amount": 1000000,
    "seller_credit": {
      "credit": 600000,
      "brand": "sukoon",
      "seller_new_balance": 650000,
      "withdrawal_amount": 1000000
    }
  }
}
```

---

## Flutter quick ref

| Screen | Kya dikhao | API field |
|--------|------------|-----------|
| Seller balance title | Normal / Super / Global Coins Wallet | `coins_wallet_label` |
| Seller balance amount | stock | `coins_wallet_balance` |
| User balance | User Wallet | `user_coins` (alag API) |
| Create team button | permissions | `can_create_normal` / `can_create_super` |
| Withdrawal button | permissions | `can_process_withdrawals` |

---

## DB

`users`: `merchant`, `merchant_coins`, `seller_type`, `seller_whatsapp`, `seller_status`, `seller_parent_id`

`coin_seller_transfers`: har transfer ka record (`transfer_type=withdrawal_seller_credit` withdrawal approve pe)

`withdrawal_requests`: host withdrawal + `merchant_id` jis seller ne process kiya

`withdrawal_seller_credit_helper.php`: Oniza/Sukoon credit formulas

---

## Errors

- `normal_cannot_create_seller`
- `super_create_normal_only`
- `merchant_create_normal_super_only`
- `global_create_normal_super_only`
- `merchant_cannot_be_created_by_seller`
- `global_cannot_be_created_by_seller`
- `merchant_country_required`
- `merchant_same_country_only` ("Merchant sellers can only work with users in {country}.")
- `target_not_normal_seller` ("This user is not a Normal coin seller.")
- `target_not_super_seller` ("This user is not a Super coin seller.")
- `normal_seller_withdrawal_denied`
- `merchant_seller_withdrawal_denied`
- `receiver_category_required`
- `receiver_category_mismatch`
- `normal_to_global_denied`
- `merchant_to_merchant_denied`
- `merchant_to_global_denied`
- `merchant_receive_from_seller_denied`
