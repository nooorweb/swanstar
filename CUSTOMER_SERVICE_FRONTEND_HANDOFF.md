# Swan Star Customer Service — Flutter Frontend Handoff

**Production status:** Deployed on 13 October 2026
**API endpoint:** `https://swanstarvoice.online/customer_service_api.php`

This document is the complete mobile integration contract. Customer Service is a separate support channel. Do not place its queries or messages in room chat, `get_conversations`, user-to-user chat, or the regular Messages inbox.

## 1. Authentication and response envelope

Send this header with every mobile request:

```http
Authorization: Bearer <CUSTOMER_SERVICE_API_TOKEN>
Accept: application/json
```

Successful response:

```json
{
  "status": "success",
  "data": {}
}
```

Error response:

```json
{
  "status": "error",
  "code": "error_code",
  "message": "Human-readable message"
}
```

Always check both the HTTP status code and the JSON `status` field.

Obtain `CUSTOMER_SERVICE_API_TOKEN` through the team's secure credential channel. Do not commit the real token to source control.

## 2. Required app flow

### Normal customer

1. Open the Customer Service screen.
2. Call `session`.
3. A `null` query and empty messages are valid before the first message.
4. Call `send` when the customer submits text, an image, or a voice note.
5. Store the returned query ID and render the returned messages.
6. While the support screen is visible, refresh with `session` every 8–10 seconds.
7. Call `mark_read` after displaying newly received agent messages.
8. Keep this conversation entirely separate from normal chat state and UI.

### Customer Support Agent

1. Call `me` after login and when the app resumes.
2. Only show the agent support UI when `is_agent` is `true`.
3. Send `heartbeat` immediately on foreground/resume and every approximately 45 seconds while foregrounded.
4. Stop the heartbeat timer when the app is backgrounded, paused, or closed.
5. Load `agent_inbox` while the agent inbox is visible, refreshing every 8–10 seconds.
6. Open a conversation using `query`.
7. Call `mark_read` after displaying customer messages.
8. An agent reply must include `query_id` and `sender_role=agent`.
9. If the API returns `query_taken`, stop sending, reload the query, and show the assigned agent.

Availability means the app user is assigned as a Customer Support Agent by the web admin and has sent a heartbeat in the preceding two minutes.

## 3. Check current role and availability

```http
GET /customer_service_api.php?action=me&user_id=55
```

Example:

```json
{
  "status": "success",
  "data": {
    "is_agent": true,
    "agents_available": true,
    "available_agent_count": 2
  }
}
```

Use `agents_available` to tell customers whether an agent is currently online. Customers may still send text, image, or voice messages when it is `false`.

## 4. Load the customer's current session

```http
GET /customer_service_api.php?action=session&user_id=1001
```

Before the first message:

```json
{
  "status": "success",
  "data": {
    "is_agent": false,
    "agents_available": true,
    "available_agent_count": 2,
    "query": null,
    "messages": []
  }
}
```

The backend creates no query until the first successful `send`. There is one open query per customer. If an old query has been closed, the next customer send creates a new query automatically.

## 5. Send text, image, or voice

Endpoint:

```http
POST /customer_service_api.php
Content-Type: multipart/form-data
```

Multipart fields:

| Field | Required | Value |
|---|---:|---|
| `action` | Yes | `send` |
| `user_id` | Yes | Logged-in app user ID |
| `sender_role` | Yes | `user` or `agent` |
| `message_type` | Yes | `text`, `image`, or `voice` |
| `message` | For text | Text body or optional media caption |
| `query_id` | Agent only | Required for an agent; optional for a customer |
| `duration` | Voice only | Voice length in seconds |
| `image` | Image only | Uploaded image file |
| `voice` | Voice only | Uploaded M4A/AAC file |

Upload constraints:

- Images: JPEG, PNG, WebP, or GIF; maximum 10 MB.
- Voice notes: M4A/AAC; maximum 25 MB.
- Do not base64-encode attachments.
- Do not send image/voice requests as JSON.
- The returned `attachment_url` is already a public HTTPS URL.

Text example fields:

```text
action=send
user_id=1001
sender_role=user
message_type=text
message=I need help
```

Agent reply example fields:

```text
action=send
user_id=55
sender_role=agent
message_type=text
message=How can I help you?
query_id=12
```

The response contains the updated `query`, its complete `messages` array, `agents_available`, and `available_agent_count`. Replace or reconcile the displayed state using the returned IDs; do not blindly append and create duplicate bubbles.

## 6. Agent heartbeat

```http
POST /customer_service_api.php
Content-Type: application/json

{
  "action": "heartbeat",
  "user_id": 55
}
```

Example response:

```json
{
  "status": "success",
  "data": {
    "is_agent": true,
    "is_available": true,
    "last_support_heartbeat_at": "2026-10-13T13:00:00Z"
  }
}
```

Do not send background heartbeats. The backend automatically treats the agent as unavailable after two minutes without a heartbeat.

## 7. Agent inbox

```http
GET /customer_service_api.php?action=agent_inbox&user_id=55
```

Example:

```json
{
  "status": "success",
  "data": {
    "queries": [
      {
        "id": 12,
        "user_id": 1001,
        "user_name": "Ali",
        "user_avatar": "https://swanstarvoice.online/uploads/profile.jpg",
        "status": "waiting",
        "assigned_agent_id": null,
        "assigned_agent_name": "",
        "last_message": "I need help",
        "unread_count": 1,
        "created_at": "2026-10-13T13:00:00Z",
        "updated_at": "2026-10-13T13:00:00Z"
      }
    ]
  }
}
```

`last_message` is `Photo` for an image and `Voice note` for voice. Show both `waiting` and `in_progress` items. If an item is assigned to another agent, show that agent's name and disable the reply composer.

## 8. Load one query

```http
GET /customer_service_api.php?action=query&user_id=55&query_id=12
```

Response data:

```json
{
  "query": {
    "id": 12,
    "user_id": 1001,
    "user_name": "Ali",
    "user_avatar": "https://swanstarvoice.online/uploads/profile.jpg",
    "status": "in_progress",
    "assigned_agent_id": 55,
    "assigned_agent_name": "Sara",
    "last_message": "How can I help you?",
    "unread_count": 0,
    "created_at": "2026-10-13T13:00:00Z",
    "updated_at": "2026-10-13T13:01:00Z"
  },
  "messages": []
}
```

A customer may access only their own query. An assigned support agent may access support queries through the agent inbox.

## 9. Mark a query read

```http
POST /customer_service_api.php
Content-Type: application/json

{
  "action": "mark_read",
  "user_id": 55,
  "query_id": 12
}
```

Call this only after the message list is successfully displayed.

## 10. Data models

Query:

```json
{
  "id": 12,
  "user_id": 1001,
  "user_name": "Ali",
  "user_avatar": "https://...",
  "status": "waiting",
  "assigned_agent_id": null,
  "assigned_agent_name": "",
  "last_message": "I need help",
  "unread_count": 1,
  "created_at": "2026-10-13T13:00:00Z",
  "updated_at": "2026-10-13T13:00:00Z"
}
```

Valid query statuses:

- `waiting`: no agent has replied.
- `in_progress`: an agent has replied or is handling the query.
- `closed`: the query is finished; a later customer send starts a new query.

Message:

```json
{
  "id": 1,
  "query_id": 12,
  "sender_id": 1001,
  "sender_name": "Ali",
  "sender_role": "user",
  "message_type": "text",
  "body": "I need help",
  "attachment_url": "",
  "duration": 0,
  "created_at": "2026-10-13T13:00:00Z"
}
```

Valid sender roles are `user`, `agent`, and `system`. Valid message types are `text`, `image`, and `voice`.

## 11. Agent assignment race

The first successful agent reply atomically claims a waiting query. Another agent attempting to reply receives:

```json
{
  "status": "error",
  "code": "query_taken",
  "message": "Another agent is already handling this query."
}
```

Handle this as expected state, not as an application crash:

1. Stop the sending/loading state.
2. Reload `query`.
3. Show `assigned_agent_name`.
4. Disable the reply composer for the other agent.

## 12. Important error codes

| HTTP | Code | Frontend handling |
|---:|---|---|
| 401 | `unauthorized` | Configuration/authentication error; do not retry continuously |
| 403 | `agent_required` | Hide agent-only UI and refresh `me` |
| 403 | `query_forbidden` | Close the screen and reload the correct session/inbox |
| 403 | `origin_forbidden` | Web-admin-only protection; mobile should not receive this |
| 404 | `user_not_found` | Logged-in user is invalid; return to authentication flow |
| 404 | `query_not_found` | Remove stale local query state and reload |
| 409 | `query_taken` | Reload and display the assigned agent |
| 409 | `query_closed` | Reload the customer's session |
| 422 | `message_required` | Ask the user to enter text |
| 422 | `image_required` / `voice_required` | Rebuild the multipart request with the correct file field |
| 422 | `image_size_invalid` / `voice_size_invalid` | Show the upload size limit |
| 422 | `image_type_invalid` / `voice_type_invalid` | Ask the user to select a supported file |
| 500 | `server_error` | Show a retry action; do not duplicate an already returned message |

## 13. Push notification routing

New waiting query sent to available agents:

```json
{
  "type": "customer_service",
  "audience": "agent",
  "query_id": "12"
}
```

Five-minute waiting reminder:

```json
{
  "type": "customer_service_reminder",
  "audience": "agent",
  "query_id": "12"
}
```

Agent reply notification sent to the customer:

```json
{
  "type": "customer_service",
  "audience": "user",
  "query_id": "12"
}
```

Routing rules:

- `audience=agent`: open the agent Customer Service query screen.
- `audience=user`: open the customer's Customer Service session.
- Do not route either payload into normal chat.
- Treat `query_id` as a string in FCM data and convert it safely when constructing the API request.

**Current production limitation:** the Firebase service-account credential is missing/unreadable on the server. API polling works, but these push notifications will not be delivered until server FCM credentials are installed. The frontend should still implement this routing now.

## 14. UI requirements

- Customer Service must have its own navigation entry and state/store.
- Do not merge support messages with personal conversations.
- Show an online/available message using `agents_available`.
- Allow sending even when no agent is available.
- Show upload progress for image and voice messages.
- Prevent double-submit while a send request is running.
- Render message identity from `sender_role`, not by guessing from the user ID.
- Display UTC timestamps in the device's local timezone.
- Use stable message/query IDs for list keys and reconciliation.
- Show unread badges from `unread_count`.
- Disable agent replying when `assigned_agent_id` belongs to another agent.

## 15. Production verification already completed

- The endpoint is live over HTTPS.
- Valid Bearer `me` and `session` requests return HTTP 200.
- A missing Bearer token returns HTTP 401.
- A non-agent calling `agent_inbox` returns HTTP 403.
- The admin endpoint rejects requests without an authenticated admin session.
- The admin page redirects unauthenticated requests to the admin login.
- The schema, indexes, upload-directory permissions, and reminder worker were verified.
- The reminder cron is running every minute.
- Nginx and PHP logs showed no Customer Service errors.
- No production user role, query, message, heartbeat, or normal-chat row was changed during verification.

The full write flow—real agent assignment, text/media sends, atomic two-agent racing, and live FCM delivery—was intentionally not performed against real production users. Doing so would mutate production data, and production testing was required to remain non-destructive.
