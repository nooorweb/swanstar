# Swan Star Customer Service

Customer Service is a standalone support channel. Its queries, messages, read state, uploads, and notifications are isolated from room chat, user-to-user conversations, and the regular Messages inbox.

## Endpoint and authentication

Endpoint: `https://swanstarvoice.online/customer_service_api.php`

- Mobile actions require `Authorization: Bearer <API_TOKEN>` and the logged-in app `user_id`.
- Admin actions require the authenticated website admin session plus the `customer_service` page permission. A Bearer token cannot authorize an admin action.
- Successful responses use `{ "status": "success", "data": ... }`.
- Errors use `{ "status": "error", "code": "...", "message": "..." }`.

Mobile actions: `me`, `session`, `send`, `agent_inbox`, `query`, `mark_read`, and `heartbeat`.

Admin actions: `admin_users`, `assign_agent`, `unassign_agent`, and `admin_overview`.

The admin page is `/admin/src/pages/profile/customer_service.php`.

## Storage and concurrency

- `users.is_customer_support_agent` is changed only by the admin actions.
- `users.last_support_heartbeat_at` is refreshed only by an assigned agent's heartbeat.
- Availability requires an assigned agent and a heartbeat within the preceding two minutes.
- `customer_service_queries` permits one application-level open query (`waiting` or `in_progress`) per user.
- The sending user's row is locked while finding or creating their open query, preventing concurrent first messages from creating duplicate open queries.
- An agent's first reply locks the query row and atomically assigns the agent, moves the query to `in_progress`, and cancels its reminder. A competing agent receives `query_taken`.
- Removing agent status preserves all of that agent's replies and releases their unfinished assignments; the next active agent can take over atomically without changing the query back to `waiting`.
- Read cursors are stored per query and viewer in `customer_service_query_reads`, so each agent has an independent unread count.
- Image and voice files are stored under ignored `public/uploads/customer_service/YYYY/MM/` paths and returned as public HTTPS URLs.

## Database deployment

Apply `public/customer_service_schema_2026_10_13.sql` to the active `swanstar_api` schema. The API also defensively creates missing Customer Service tables and fields for clone environments.

The migration targets MySQL 8.x and checks fields/indexes before adding them, so it can be reapplied safely.

## Five-minute reminder worker

Install `ops/swanstar-customer-service-reminders.cron` as `/etc/cron.d/swanstar-customer-service-reminders`, then ensure the file is owned by root and has mode `0644`.

The worker runs once per minute with `flock`. It atomically stamps each due waiting query before sending FCM, so a waiting state cannot produce a second reminder. It rechecks availability at send time and never writes a normal chat message.

Manual smoke run:

```bash
php /var/www/swanstar/public/cron_customer_service_reminders.php
```

## Verification checklist

1. Assign a user from the Customer Support Agents admin page.
2. Call `heartbeat` as that app user and confirm `me.available_agent_count` increases.
3. Send a customer text without `query_id`; confirm one waiting query is created and no normal conversation row appears.
4. Race two agent replies; confirm one succeeds and the other returns `query_taken`.
5. Create a waiting query with no reply, run the reminder worker after five minutes, and confirm only currently available agents are notified once.
6. Send JPEG/PNG/WebP/GIF and M4A/AAC samples and confirm their returned URLs use HTTPS.
