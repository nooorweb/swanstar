# Private Red Envelope API & Integration Guide

### Endpoint
`POST https://swanstarvoice.online/private_red_envelope.php`

**Headers**:
```http
Authorization: Bearer <TOKEN>
Content-Type: application/json
```
*(Accepts JSON or Form-URLencoded)*

---

## 1. Quick Rules
- **Minimum amount**: 500 gold coins.
- **Escrow**: Sender pays 100% upfront; receiver gets `floor(amount * 0.80)` (80%), platform fee is 20%.
- **Expiry**: 24 hours. Decline or expiration refunds 100% to sender.

---

## 2. API Actions

### Action: `send`
Send a red envelope in a DM.

**Request**:
```json
{
  "action": "send",
  "user_id": 1001,
  "receiver_id": 2002,
  "amount": 1000,
  "chatroom_id": 45
}
```

**Response**:
```json
{
  "status": "success",
  "push_sent": true,
  "data": {
    "my_balance": 49000,
    "envelope": {
      "envelope_id": 7,
      "sender_id": 1001,
      "receiver_id": 2002,
      "amount": 1000,
      "receiver_amount": 800,
      "fee_percent": 20,
      "status": "pending",
      "created_at": "2026-11-10 18:50:00",
      "expires_at": "2026-11-11 18:50:00",
      "seconds_remaining": 86400
    },
    "messages": [
      {
        "message_id": 501,
        "id": 501,
        "chatroom_id": 45,
        "sender_id": 1001,
        "receiver_id": 2002,
        "message_type": "red_envelope",
        "message": "Private red envelope",
        "metadata": {
          "type": "red_envelope",
          "envelope_id": 7,
          "sender_id": 1001,
          "receiver_id": 2002,
          "amount": 1000,
          "receiver_amount": 800,
          "fee_percent": 20,
          "platform_fee": 200,
          "status": "pending",
          "created_at": "2026-11-10 18:50:00",
          "expires_at": "2026-11-11 18:50:00",
          "seconds_remaining": 86400
        },
        "created_at": "2026-11-10 18:50:00"
      }
    ]
  }
}
```

---

### Action: `accept`
Receiver opens and accepts the payout.

**Request**:
```json
{
  "action": "accept",
  "user_id": 2002,
  "envelope_id": 7,
  "chatroom_id": 45
}
```

**Response**:
```json
{
  "status": "success",
  "push_sent": true,
  "data": {
    "my_balance": 50800,
    "envelope": {
      "envelope_id": 7,
      "sender_id": 1001,
      "receiver_id": 2002,
      "amount": 1000,
      "receiver_amount": 800,
      "fee_percent": 20,
      "status": "accepted",
      "created_at": "2026-11-10 18:50:00",
      "expires_at": "2026-11-11 18:50:00",
      "seconds_remaining": 86120
    },
    "messages": [
      {
        "message_id": 503,
        "id": 503,
        "chatroom_id": 45,
        "sender_id": 1001,
        "receiver_id": 2002,
        "message_type": "red_envelope_notice",
        "message": "You accepted the red envelope and received 800 gold coins.",
        "metadata": {
          "type": "red_envelope_notice",
          "envelope_id": 7,
          "audience_user_id": 2002
        },
        "created_at": "2026-11-10 18:55:00"
      }
    ]
  }
}
```

---

### Action: `decline`
Receiver declines the envelope (100% refunded to sender).

**Request**:
```json
{
  "action": "decline",
  "user_id": 2002,
  "envelope_id": 7,
  "chatroom_id": 45
}
```

**Response**:
```json
{
  "status": "success",
  "push_sent": true,
  "data": {
    "my_balance": 50000,
    "envelope": {
      "envelope_id": 7,
      "sender_id": 1001,
      "receiver_id": 2002,
      "amount": 1000,
      "receiver_amount": 800,
      "fee_percent": 20,
      "status": "declined",
      "created_at": "2026-11-10 18:50:00",
      "expires_at": "2026-11-11 18:50:00",
      "seconds_remaining": 86100
    },
    "messages": [
      {
        "message_id": 504,
        "id": 504,
        "chatroom_id": 45,
        "sender_id": 1001,
        "receiver_id": 2002,
        "message_type": "red_envelope_notice",
        "message": "You declined the red envelope. 1000 gold coins were returned to Alice.",
        "metadata": {
          "type": "red_envelope_notice",
          "envelope_id": 7,
          "audience_user_id": 2002
        },
        "created_at": "2026-11-10 18:56:00"
      }
    ]
  }
}
```

---

### Error Format
Returns `status: "error"` with error text in `message`:
```json
{
  "status": "error",
  "message": "Not enough gold coins"
}
```

---

## 3. In-Chat Message Handling (`get_conversation_messages.php`)

The app loads messages from `get_conversation_messages.php`. Two message types are used:

### 1. `message_type: "red_envelope"` (Envelope Card)
- Render as an interactive card.
- If current user == `receiver_id` AND `metadata.status == "pending"` AND `metadata.seconds_remaining > 0`:
  - Show **Open/Accept** and **Decline** buttons.
- Otherwise:
  - Show resolved state (`accepted`, `declined`, or `expired`).
- `metadata.seconds_remaining` provides live seconds left until expiry.

### 2. `message_type: "red_envelope_notice"` (System Notice Bubble)
- Render as a centered muted system bubble.
- **CRITICAL**: If `metadata.audience_user_id` is present and does **NOT** equal the logged-in user, **hide this line completely**:
```dart
if (metadata['audience_user_id'] != null && metadata['audience_user_id'] != currentUserId) {
  return const SizedBox.shrink(); // Hide notice meant for the other user
}
```

---

## 4. Push Notifications (FCM)

Payload `data` values are strings. Tapping opens the DM chatroom.

```json
{
  "title": "Private red envelope",
  "body": "{sender} sent you a red envelope of {amount} gold coins",
  "data": {
    "type": "red_envelope",
    "action": "sent",
    "sender_id": "1001",
    "receiver_id": "2002",
    "chatroom_id": "45",
    "envelope_id": "7",
    "sender_name": "Alice"
  }
}
```
*`action` can be: `sent`, `accepted`, `declined`, or `expired`.*
