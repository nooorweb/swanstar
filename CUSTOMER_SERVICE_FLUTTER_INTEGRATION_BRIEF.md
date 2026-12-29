# Customer Service - Required Flutter Integration

## API

```text
https://swanstarvoice.online/customer_service_api.php
```

Send with every request:

```http
Authorization: Bearer <CUSTOMER_SERVICE_API_TOKEN>
Accept: application/json
```

Customer Service is separate from normal chat. Do not add these queries or messages to chat rooms, `get_conversations`, or the regular Messages inbox.

Obtain `CUSTOMER_SERVICE_API_TOKEN` through the team's secure credential channel. Do not commit the real token to source control.

## Response format

Success:

```json
{ "status": "success", "data": {} }
```

Error:

```json
{ "status": "error", "code": "...", "message": "..." }
```

## Required calls

### Check role and agent availability

```http
GET ?action=me&user_id=USER_ID
```

Use `is_agent` to show the agent interface. Use `agents_available` and `available_agent_count` on the customer screen.

### Load the customer's support session

```http
GET ?action=session&user_id=USER_ID
```

`query` is `null` until the customer sends the first message. Poll every 8–10 seconds while the support screen is visible.

### Send text, image, or voice

```http
POST /customer_service_api.php
Content-Type: multipart/form-data
```

Fields:

```text
action=send
user_id
sender_role=user|agent
message_type=text|image|voice
message
query_id
duration
image
voice
```

- `query_id` is required for agents and optional for customers.
- Use multipart field `image` for JPEG, PNG, WebP, or GIF files up to 10 MB.
- Use multipart field `voice` for M4A/AAC files up to 25 MB.
- `message` may be empty for image or voice.
- Use the returned HTTPS `attachment_url` directly.
- The response returns the updated query and complete message list. Reconcile messages by ID to avoid duplicates.

### Agent inbox

```http
GET ?action=agent_inbox&user_id=AGENT_ID
```

Poll every 8–10 seconds while visible. Show `waiting` and `in_progress` queries, `unread_count`, `assigned_agent_id`, and `assigned_agent_name`.

### Load one query

```http
GET ?action=query&user_id=USER_ID&query_id=QUERY_ID
```

If another agent is assigned, show their name and disable the reply composer.

### Mark read

```http
POST /customer_service_api.php
Content-Type: application/json

{
  "action": "mark_read",
  "user_id": 55,
  "query_id": 12
}
```

### Agent heartbeat

```http
POST /customer_service_api.php
Content-Type: application/json

{
  "action": "heartbeat",
  "user_id": 55
}
```

Send immediately when an agent enters the foreground and every approximately 45 seconds afterward. Stop heartbeats when the app is backgrounded or closed. The backend marks an agent unavailable after two minutes without a heartbeat.

## Required error handling

- `query_taken` (HTTP 409): another agent claimed the query. Reload it, show `assigned_agent_name`, and disable replying.
- `agent_required` (HTTP 403): hide the agent interface and refresh `me`.
- `query_forbidden` (HTTP 403): close the incorrect query screen and reload the session/inbox.
- `query_not_found` (HTTP 404): clear the stale local query ID and reload.
- Upload validation errors (HTTP 422): show the API `message` to the user.

## Push routing

For these FCM payloads:

```json
{
  "type": "customer_service",
  "audience": "agent",
  "query_id": "12"
}
```

```json
{
  "type": "customer_service_reminder",
  "audience": "agent",
  "query_id": "12"
}
```

Open the agent Customer Service query. For `audience=user`, open the customer's Customer Service session. Never route these notifications to normal chat.

Production FCM delivery is currently unavailable because the server Firebase service-account credential is missing. Keep polling enabled while the relevant screen is open.

## Current query statuses

- `waiting`: no agent has replied.
- `in_progress`: an agent has replied/claimed the query.
- `closed`: reserved by the API model.

There is currently no mobile `close_query` action because the original task did not define who may close a query or the request format. The Flutter app should not call an undocumented close action.
