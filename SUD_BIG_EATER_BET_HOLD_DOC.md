# SUD Big Eater Bet Hold & Settlement Architecture

> **Game ID**: `1641330097642704898`  
> **Platform**: Swan Star ([swanstarvoice.online](https://swanstarvoice.online))  
> **SUD App ID**: `2108123775193014272`  
> **SUD Server Gateway**: `https://in-000-mg-proxy.sudbiz.cloud/v1/app/server/`

---

## 1. Overview & Problem Statement

In previous versions, game bets and settlements were routed through `games.php/update_score`. For the **Big Eater** game (`mg_id: 1641330097642704898`), the mobile client no longer posts food tap bets or wins to `games.php/update_score`. Instead:
1. Every individual food tap calls a dedicated bet hold endpoint (`sud_big_eater_bet.php`).
2. Order completion results arrive asynchronously via SUD webhook (`sud.mg.merchant.order.changed`).
3. Wins are delivered through `games.php/update_score` where the player must be credited the **full winnings** (`remain_score = bet × multiplier`), and **NOT** `score` (`winnings − stake`), because the stake was already held on the food tap.
4. Game service instances require lifecycle management (`game_create`, `delete-game`, and chip reconfiguration).

---

## 2. Architecture & Workflow

```
+-----------------------------------------------------------------------------------+
|                               FOOD TAP BET FLOW                                   |
+-----------------------------------------------------------------------------------+
Player Food Tap
      │
      ▼
POST https://swanstarvoice.online/sud_big_eater_bet.php
      │
      ├─► Idempotency Check: out_order_id exists?
      │     └─► YES: Return current balance immediately (no duplicate debit).
      │
      ├─► Balance Check: gold_coins < value?
      │     └─► YES: Rollback, return ret_code 9000 {"score": current_gold}.
      │
      ├─► Atomic Debit: Lock wallet row FOR UPDATE
      │     ├─► Deduct value from user_coins & users
      │     ├─► Record bet in sud_big_eater_bets (status: DEDUCTED)
      │     └─► Insert ledger into game_transactions (type: consume)
      │
      ▼
Forward to SUD Create Order API (https://in-000-mg-proxy.sudbiz.cloud/v1/app/server/create_order)
      │  (with HMAC-SHA1 Sud-Auth Header)
      │
      ├─► SUD Accepts (ret_code == 0):
      │     ├─► Update sud_big_eater_bets status = 'SUCCESS', sud_order_id
      │     └─► Return { "ret_code": 0, "ret_msg": "success", "data": { "score": new_balance } }
      │
      └─► SUD Rejects / Network Error (ret_code != 0):
            ├─► Immediate Atomic Refund: credit value back to user_coins & users
            ├─► Update sud_big_eater_bets status = 'REFUNDED_CREATE_FAILED'
            ├─► Insert ledger into game_transactions (type: refund)
            └─► Return { "ret_code": 1, "ret_msg": "...", "data": { "score": restored_gold } }

+-----------------------------------------------------------------------------------+
|                             WEBHOOK ORDER RESULT FLOW                             |
+-----------------------------------------------------------------------------------+
SUD Webhook: sud.mg.merchant.order.changed
POST https://swanstarvoice.online/notify.php
      │
      ├─► status == 'EXECUTE_SUCCESS':
      │     ├─► Leave deduction in place
      │     └─► Reply { "ret_code": 0, "ret_msg": "SUCCESS" }
      │
      └─► status == 'EXECUTE_FAIL':
            ├─► Already refunded? (refunded_at IS NOT NULL)
            │     └─► YES: Do nothing, reply { "ret_code": 0, "ret_msg": "SUCCESS" }
            └─► NO: Atomic refund once to user_coins & users, record in game_transactions,
                    reply { "ret_code": 0, "ret_msg": "SUCCESS" }

+-----------------------------------------------------------------------------------+
|                                 WIN SETTLEMENT FLOW                               |
+-----------------------------------------------------------------------------------+
SUD Callback: POST https://swanstarvoice.online/games.php/update_score
      │
      ├─► mg_id == '1641330097642704898' AND type == 1 (Bet):
      │     └─► Ignore deduction! Return { "ret_code": 0, "data": { "score": current_gold } }
      │
      └─► mg_id == '1641330097642704898' AND type == 2 (Win):
            ├─► Credit remain_score (full winnings = bet × multiplier)
            ├─► Do NOT credit score (which is winnings - stake)
            ├─► If score <= 0 (losing bet): do not credit, return current balance
            └─► Idempotent on order_id in game_transactions
```

---

## 3. Endpoints & Modules

| File | Route | Method | Description |
|---|---|---|---|
| `public/sud_big_eater_bet.php` | `/sud_big_eater_bet.php` | `POST` | Called on each food tap. Atomically debits stake and forwards to SUD. |
| `public/notify.php` | `/notify.php` | `POST` | Alias forwarder for SUD notifications (`sud.mg.merchant.order.changed`). |
| `public/games.php` | `/games.php/notify` | `POST` | Primary webhook router for all SUD notifications. |
| `public/games.php` | `/games.php/update_score` | `POST` | Win settlement router with Big Eater `remain_score` credit logic. |
| `public/sud_big_eater_service.php` | `/sud_big_eater_service.php` | `GET`/`POST` / CLI | Game service lifecycle manager (`create`, `delete`, `change_chips`, `status`). |
| `public/sud_big_eater_helper.php` | (Helper include) | - | Shared procedural functions: schema, transactions, SUD HMAC auth, refunds. |
| `public/admin/src/pages/profile/sud_game_visibility.php` | Admin Portal | `GET`/`POST` | Management portal for Big Eater service and chip settings. |

---

## 4. Database Schema: `sud_big_eater_bets`

```sql
CREATE TABLE IF NOT EXISTS sud_big_eater_bets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    out_order_id VARCHAR(64) NOT NULL UNIQUE,
    sud_order_id VARCHAR(128) NULL,
    user_id INT NOT NULL,
    uid VARCHAR(64) NOT NULL,
    mg_id VARCHAR(64) NOT NULL DEFAULT '1641330097642704898',
    room_id VARCHAR(128) NOT NULL,
    cmd VARCHAR(64) NOT NULL DEFAULT 'add_score',
    value BIGINT NOT NULL,
    payload JSON NULL,
    status VARCHAR(32) NOT NULL DEFAULT 'DEDUCTED',
    deducted_balance BIGINT NOT NULL,
    refund_balance BIGINT NULL,
    refunded_at DATETIME NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_user_id (user_id),
    INDEX idx_out_order_id (out_order_id),
    INDEX idx_status (status),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

---

## 5. Security & Authentication

All outbound calls to SUD use the `Sud-Auth` header specified by SUD:
```
Authorization: Sud-Auth app_id="...",timestamp="...",nonce="...",signature="..."
```
- **Sign Content**:
  ```
  app_id\n
  timestamp\n
  nonce\n
  body\n
  ```
- **Signature Algorithm**: `hash_hmac('sha1', $signContent, $secretKey)`
- Inbound callbacks to `games.php/update_score` continue verifying signatures using `verifySudCallbackSignature()` or internal App Key authorization (`tc3esdsto6fawd14dak4dtckdy1dmcly`).

---

## 6. Live Testing Verification Commands

```bash
# 1. Test insufficient balance:
curl -X POST https://swanstarvoice.online/sud_big_eater_bet.php \
  -H "Content-Type: application/json" \
  -d '{"uid":"20038498","from_uid":"20038498","to_uid":"20038498","mg_id":"1641330097642704898","room_id":"r1","cmd":"add_score","value":99999999,"out_order_id":"test_insuf_1","payload":{"betChip":99999999}}'
# Response: {"ret_code":9000,"ret_msg":"insufficient balance","data":{"score":3605650}}

# 2. Test webhook EXECUTE_SUCCESS:
curl -X POST https://swanstarvoice.online/notify.php \
  -H "Content-Type: application/json" \
  -d '{"event_type":"sud.mg.merchant.order.changed","out_order_id":"ord_123","status":"EXECUTE_SUCCESS"}'
# Response: {"ret_code":0,"ret_msg":"SUCCESS"}

# 3. Test game service status:
curl https://swanstarvoice.online/sud_big_eater_service.php
# Response: {"mg_id":"1641330097642704898","mode_id":"...","chips":[100,500,1000,5000],"status":"..."}
```
