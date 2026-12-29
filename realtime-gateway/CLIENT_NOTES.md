/**
 * Flutter — use EXISTING WebSocket ports (unchanged)
 *
 * Gifts WS:  wss://swanstarvoice.online:8085  (or nginx proxy if configured)
 * Rooms WS:  port 8084
 * Chat WS:   port 8088
 *
 * PHP REST APIs now push events into these same servers when:
 * - send_gift.php / join_room.php / create_room.php / send_chat_message.php
 *
 * Event names (same as before):
 *   gift:sent, room:created, room:updated, room:joined, room:left, chat:message
 *
 * No Socket.IO. No app update required for basic flow.
 * REST + existing WS URLs stay the same.
 */
