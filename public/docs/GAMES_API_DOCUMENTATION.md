# SUD Games API Documentation

## Overview

The `games.php` API provides a complete set of callback endpoints for SUD (Short Video Game SDK) integration. This API handles user authentication, game session management, score updates, and game event reporting.

**Base URL:** `https://swanstarvoice.online/public/games.php/`

**Content-Type:** `application/json`

**CORS:** Enabled for all origins

---

## Table of Contents

1. [Authentication System](#authentication-system)
2. [Response Format](#response-format)
3. [Error Codes](#error-codes)
4. [API Endpoints](#api-endpoints)
   - [1. Get SSToken](#1-get-sstoken)
   - [2. Update SSToken](#2-update-sstoken)
   - [3. Get User Info](#3-get-user-info)
   - [4. Report Game Info](#4-report-game-info)
   - [5. Get Account](#5-get-account)
   - [6. Get Score](#6-get-score)
   - [7. Update Score](#7-update-score)

---

## Authentication System

The API uses a JWT-based token system called **SSToken** (Server-Side Token). Tokens are used to authenticate users for protected endpoints.

### Token Lifecycle

1. **Initial Token Generation:** Use `get_sstoken` endpoint with a code from the client
2. **Token Validation:** Tokens are validated against the database and checked for expiration
3. **Token Refresh:** Use `update_sstoken` endpoint when a token expires
4. **Token Expiry:** Tokens expire after 1 hour (3600 seconds)

### Token Format

- **Type:** JWT (JSON Web Token)
- **Algorithm:** HS256
- **Expiry:** 1 hour from generation
- **Storage:** Stored in `game_tokens` table

### Protected Endpoints

The following endpoints require a valid `ss_token`:
- `get_user_info`
- `report_game_info`
- `update_sstoken`

---

## Response Format

All API responses follow a consistent format:

```json
{
  "ret_code": 0,
  "ret_msg": "success",
  "sdk_error_code": 0,
  "data": { ... }
}
```

### Response Fields

- **ret_code** (integer): Return code. `0` = success, non-zero = error
- **ret_msg** (string): Return message describing the result
- **sdk_error_code** (integer): SDK-specific error code (usually same as ret_code)
- **data** (object, optional): Response data payload (only present on success)

---

## Error Codes

| Code | Message | Description |
|------|---------|-------------|
| 0 | (empty or "success") | Success |
| 1 | Various error messages | General error (missing parameters, invalid token, user not found, etc.) |
| 9000 | "insufficient balance" | User doesn't have enough coins/score for the operation |
| 9001 | "duplicate order id" | The order ID has already been processed |

---

## API Endpoints

### 1. Get SSToken

**Purpose:** Obtain a new SSToken (Server-Side Token) based on a code provided by the client. This is the initial authentication step.

**Endpoint:** `POST /games.php/get_sstoken`

**Request Body:**
```json
{
  "code": "jwt_token_from_client"
}
```

**Request Parameters:**
- `code` (string, required): JWT token from the client containing user information

**Response (Success):**
```json
{
  "ret_code": 0,
  "ret_msg": "",
  "sdk_error_code": 0,
  "data": {
    "ss_token": "eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9...",
    "expire_date": 1234567890000,
    "user_info": {
      "uid": "user123",
      "nick_name": "Player1",
      "avatar_url": "https://swanstarvoice.online/uploads/avatar.jpg",
      "gender": "male",
      "score": 10000,
      "is_ai": 0,
      "ai_level": 0
    }
  }
}
```

**Response (Error):**
```json
{
  "ret_code": 1,
  "ret_msg": "Missing code parameter",
  "sdk_error_code": 1
}
```

**Possible Errors:**
- Missing `code` parameter
- Invalid code format (not a valid JWT)
- User not found in database
- Failed to generate token

**Usage Notes:**
- The `code` parameter should be a JWT token containing user ID (`uid`) in its payload
- The API extracts the user ID from the JWT and verifies the user exists
- Returns both the new token and user information
- Token expires in 1 hour (expire_date is in milliseconds)

---

### 2. Update SSToken

**Purpose:** Refresh an expired or soon-to-expire SSToken. Use this when your current token is about to expire or has expired.

**Endpoint:** `POST /games.php/update_sstoken`

**Request Body:**
```json
{
  "ss_token": "old_token_here"
}
```

**Request Parameters:**
- `ss_token` (string, required): The current/old SSToken to refresh

**Response (Success):**
```json
{
  "ret_code": 0,
  "ret_msg": "",
  "sdk_error_code": 0,
  "data": {
    "ss_token": "new_token_here",
    "expire_date": 1234567890000
  }
}
```

**Response (Error):**
```json
{
  "ret_code": 1,
  "ret_msg": "Invalid or expired token",
  "sdk_error_code": 1
}
```

**Possible Errors:**
- Missing `ss_token` parameter
- Invalid or expired token
- Failed to generate new token

**Usage Notes:**
- The old token must still be valid (not expired) to generate a new one
- New token has a fresh 1-hour expiry
- Use this endpoint proactively before token expiration

---

### 3. Get User Info

**Purpose:** Retrieve detailed user information using a valid SSToken. This is useful for displaying user profile in games.

**Endpoint:** `POST /games.php/get_user_info`

**Request Body:**
```json
{
  "ss_token": "valid_token_here"
}
```

**Request Parameters:**
- `ss_token` (string, required): Valid SSToken for authentication

**Response (Success):**
```json
{
  "ret_code": 0,
  "ret_msg": "",
  "sdk_error_code": 0,
  "data": {
    "uid": "user123",
    "nick_name": "Player1",
    "avatar_url": "https://swanstarvoice.online/uploads/avatar.jpg",
    "gender": "male",
    "score": 10000,
    "is_ai": 0,
    "ai_level": 0
  }
}
```

**Response (Error):**
```json
{
  "ret_code": 1,
  "ret_msg": "Invalid or expired token",
  "sdk_error_code": 1
}
```

**Possible Errors:**
- Missing `ss_token` parameter
- Invalid or expired token
- User not found

**Data Fields:**
- `uid`: Unique user identifier
- `nick_name`: User's display name
- `avatar_url`: URL to user's profile picture (defaults to default avatar if not set)
- `gender`: User's gender ("male", "female", or empty string)
- `score`: User's current gold coins/score
- `is_ai`: Always 0 (not an AI player)
- `ai_level`: Always 0 (not an AI player)

---

### 4. Report Game Info

**Purpose:** Report game events (game start, game settle) to the server. This is used for tracking game sessions and analytics.

**Endpoint:** `POST /games.php/report_game_info`

**Request Body:**
```json
{
  "report_type": "game_start",
  "report_msg": {
    "mg_id": "game123",
    "mg_id_str": "game123",
    "room_id": "room456",
    "game_round_id": "round789"
  },
  "uid": "user123",
  "ss_token": "valid_token_here"
}
```

**Request Parameters:**
- `report_type` (string, required): Type of report - either `"game_start"` or `"game_settle"`
- `report_msg` (object, required): Game event details
  - `mg_id` or `mg_id_str` (string): Game/mini-game identifier
  - `room_id` (string): Room identifier
  - `game_round_id` (string): Unique round identifier
- `uid` (string, required): User identifier
- `ss_token` (string, required): Valid SSToken for authentication

**Response (Success):**
```json
{
  "ret_code": 0,
  "ret_msg": "",
  "sdk_error_code": 0
}
```

**Response (Error):**
```json
{
  "ret_code": 1,
  "ret_msg": "Missing required parameters",
  "sdk_error_code": 1
}
```

**Possible Errors:**
- Missing required parameters
- Invalid or expired token

**Usage Notes:**
- This endpoint logs game events to the `game_reports` table
- Use `game_start` when a game round begins
- Use `game_settle` when a game round ends
- All report data is stored in the database for analytics

---

### 5. Get Account

**Purpose:** Retrieve user account information including nickname, avatar, score, and VIP level. This endpoint does not require authentication via token.

**Endpoint:** `POST /games.php/get_account`

**Request Body:**
```json
{
  "uid": "user123"
}
```

**Request Parameters:**
- `uid` (string, required): User identifier (can be unique_user_id, id, or string representation of id)

**Response (Success):**
```json
{
  "ret_code": 0,
  "ret_msg": "success",
  "sdk_error_code": 0,
  "data": {
    "nickname": "Player1",
    "avatar_url": "https://swanstarvoice.online/uploads/avatar.jpg",
    "score": 10000,
    "vip_level": 0
  }
}
```

**Response (Error):**
```json
{
  "ret_code": 1,
  "ret_msg": "User not found",
  "sdk_error_code": 1,
  "data": []
}
```

**Possible Errors:**
- Missing `uid` parameter
- User not found

**Data Fields:**
- `nickname`: User's display name
- `avatar_url`: URL to user's profile picture (defaults to default avatar if not set)
- `score`: User's current gold coins/score
- `vip_level`: User's VIP level (integer, defaults to 0)

**Usage Notes:**
- This endpoint does not require authentication
- Useful for displaying other users' profiles or leaderboards
- Accepts multiple uid formats for flexibility

---

### 6. Get Score

**Purpose:** Get a user's current score (gold coins). This is a deprecated endpoint but still maintained for backward compatibility.

**Endpoint:** `POST /games.php/get_score`

**Request Body:**
```json
{
  "uid": "user123"
}
```

**Request Parameters:**
- `uid` (string, required): User identifier

**Response (Success):**
```json
{
  "ret_code": 0,
  "ret_msg": "success",
  "sdk_error_code": 0,
  "data": {
    "score": 1000000
  }
}
```

**Response (Error):**
```json
{
  "ret_code": 1,
  "ret_msg": "User not found",
  "sdk_error_code": 1,
  "data": {
    "score": 0
  }
}
```

**Possible Errors:**
- Missing `uid` parameter
- User not found (returns score: 0)

**Usage Notes:**
- This endpoint is deprecated but still functional
- Consider using `get_account` or `get_user_info` instead for more comprehensive data
- Returns score as integer

---

### 7. Update Score

**Purpose:** Update a user's score (gold coins) based on game results. This handles both consuming coins (bets) and gaining coins (winnings). Includes duplicate order ID protection and balance validation.

**Endpoint:** `POST /games.php/update_score`

**Request Body:**
```json
{
  "order_id": "order_unique_123",
  "mg_id": "game123",
  "round_id": "round456",
  "uid": "user123",
  "score": 100,
  "type": 1
}
```

**Request Parameters:**
- `order_id` (string, required): Unique order identifier (prevents duplicate processing)
- `mg_id` (string, required): Game/mini-game identifier
- `round_id` (string, required): Game round identifier
- `uid` (string, required): User identifier
- `score` (integer, required): Amount of score to change (positive number)
- `type` (integer, required): Transaction type
  - `1` = Consume (deduct coins - for bets)
  - `2` = Gain (add coins - for winnings)

**Response (Success):**
```json
{
  "ret_code": 0,
  "ret_msg": "success",
  "sdk_error_code": 0,
  "data": {
    "score": 9900
  }
}
```

**Response (Error - Insufficient Balance):**
```json
{
  "ret_code": 9000,
  "ret_msg": "insufficient balance",
  "sdk_error_code": 9000,
  "data": []
}
```

**Response (Error - Duplicate Order):**
```json
{
  "ret_code": 9001,
  "ret_msg": "duplicate order id",
  "sdk_error_code": 9001,
  "data": []
}
```

**Response (Error - Other):**
```json
{
  "ret_code": 1,
  "ret_msg": "Missing required parameters",
  "sdk_error_code": 1
}
```

**Possible Errors:**
- Missing required parameters
- User not found
- Insufficient balance (error code 9000) - when type=1 and user doesn't have enough coins
- Duplicate order ID (error code 9001) - order_id has already been processed
- Transaction failure

**Usage Notes:**
- **Important:** Each `order_id` can only be processed once. The API checks for duplicates and rejects them.
- For type=1 (consume), the API validates that the user has sufficient balance
- The operation is atomic (uses database transactions) - either all updates succeed or none
- Updates both `users.gold_coins` and `game_scores` table
- Creates a record in `game_transactions` table for audit trail
- The response returns the new balance after the update

**Example Scenarios:**

1. **Placing a Bet (Consume):**
   ```json
   {
     "order_id": "bet_12345",
     "mg_id": "poker",
     "round_id": "round_789",
     "uid": "user123",
     "score": 50,
     "type": 1
   }
   ```
   This deducts 50 coins from the user's balance.

2. **Winning a Game (Gain):**
   ```json
   {
     "order_id": "win_12345",
     "mg_id": "poker",
     "round_id": "round_789",
     "uid": "user123",
     "score": 150,
     "type": 2
   }
   ```
   This adds 150 coins to the user's balance.

---

## Database Tables Used

The API interacts with the following database tables:

1. **users** - User accounts and balances
2. **game_tokens** - SSToken storage and validation
3. **game_reports** - Game event logs
4. **game_transactions** - Score update transaction history
5. **game_scores** - User scores per game

---

## Integration Flow

### Typical Game Session Flow

1. **Initial Authentication:**
   - Client sends code → `get_sstoken` → Receive `ss_token` and user info

2. **Start Game:**
   - Send `report_game_info` with `report_type: "game_start"`

3. **Place Bet:**
   - Send `update_score` with `type: 1` (consume) to deduct coins

4. **Game Ends:**
   - Send `report_game_info` with `report_type: "game_settle"`

5. **Process Winnings:**
   - Send `update_score` with `type: 2` (gain) to add coins

6. **Token Refresh (if needed):**
   - If token expires, use `update_sstoken` to get a new one

---

## Important Notes

1. **Token Expiry:** SSTokens expire after 1 hour. Monitor `expire_date` and refresh proactively.

2. **Order ID Uniqueness:** Each `order_id` in `update_score` must be unique. Reusing an order ID will result in error 9001.

3. **Balance Validation:** The API automatically validates sufficient balance for consume operations (type=1).

4. **User ID Flexibility:** Most endpoints accept user identifiers in multiple formats (unique_user_id, numeric id, or string id).

5. **CORS Support:** The API supports CORS for cross-origin requests from web clients.

6. **Error Handling:** Always check `ret_code` in responses. A value of 0 indicates success.

7. **Transaction Safety:** The `update_score` endpoint uses database transactions to ensure data consistency.

---

## Testing

When testing the API:

1. Ensure you have valid user accounts in the database
2. Use proper JWT format for the `code` parameter in `get_sstoken`
3. Store and reuse `ss_token` for authenticated endpoints
4. Generate unique `order_id` values for each `update_score` call
5. Monitor token expiration times
6. Test error scenarios (insufficient balance, duplicate orders, expired tokens)

---

## Support

For issues or questions about this API, refer to the SUD SDK documentation or contact your development team.
