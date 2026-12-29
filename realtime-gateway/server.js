/**
 * Additive realtime gateway for Swan Star + Oniza Voice.
 * - Does NOT replace PHP APIs
 * - Clients connect via Socket.IO
 * - PHP emits events via localhost HTTP POST /emit (fail-open)
 */
'use strict';

const express = require('express');
const http = require('http');
const { Server } = require('socket.io');

const PUBLIC_PORT = Number(process.env.REALTIME_PORT || 6101);
const EMIT_PORT = Number(process.env.REALTIME_EMIT_PORT || 6102);
const EMIT_KEY = process.env.REALTIME_EMIT_KEY || '<CHANGE_ME>';

const appPublic = express();
const serverPublic = http.createServer(appPublic);
const io = new Server(serverPublic, {
  cors: {
    origin: '*',
    methods: ['GET', 'POST'],
  },
  path: '/socket.io',
  transports: ['websocket', 'polling'],
});

appPublic.get('/health', (_req, res) => {
  res.json({
    status: 'ok',
    service: 'swanstar-realtime',
    clients: io.engine.clientsCount,
    time: new Date().toISOString(),
  });
});

function roomFor(appName, channel) {
  const app = String(appName || 'swanstar').toLowerCase();
  const ch = String(channel || 'global').toLowerCase();
  return `${app}:${ch}`;
}

io.on('connection', (socket) => {
  const appName = String(socket.handshake.query.app || 'swanstar').toLowerCase();
  const channels = String(socket.handshake.query.channels || 'global,rooms,gifts,chat,admin')
    .split(',')
    .map((s) => s.trim())
    .filter(Boolean);

  socket.data.app = appName;
  for (const ch of channels) {
    socket.join(roomFor(appName, ch));
  }
  // Always join app global
  socket.join(roomFor(appName, 'global'));

  socket.emit('realtime:hello', {
    status: 'connected',
    app: appName,
    channels,
    server_time: new Date().toISOString(),
  });

  socket.on('subscribe', (payload = {}) => {
    const list = Array.isArray(payload.channels)
      ? payload.channels
      : String(payload.channels || '')
          .split(',')
          .map((s) => s.trim())
          .filter(Boolean);
    for (const ch of list) {
      socket.join(roomFor(socket.data.app || appName, ch));
    }
    socket.emit('realtime:subscribed', { channels: list });
  });

  socket.on('ping', () => {
    socket.emit('pong', { t: Date.now() });
  });
});

serverPublic.listen(PUBLIC_PORT, '0.0.0.0', () => {
  console.log(`[realtime] public Socket.IO on :${PUBLIC_PORT}`);
});

// Internal emit API (localhost only binding ideally; nginx should not expose this)
const emitApp = express();
emitApp.use(express.json({ limit: '256kb' }));

emitApp.get('/health', (_req, res) => {
  res.json({ status: 'ok', emit: true });
});

emitApp.post('/emit', (req, res) => {
  const key = req.headers['x-realtime-key'] || req.body.key;
  if (key !== EMIT_KEY) {
    return res.status(401).json({ status: 'error', message: 'unauthorized' });
  }

  const appName = String(req.body.app || 'swanstar').toLowerCase();
  const event = String(req.body.event || '').trim();
  const channel = String(req.body.channel || 'global').toLowerCase();
  const data = req.body.data && typeof req.body.data === 'object' ? req.body.data : {};

  if (!event) {
    return res.status(422).json({ status: 'error', message: 'event required' });
  }

  const target = roomFor(appName, channel);
  const packet = {
    event,
    app: appName,
    channel,
    data,
    server_time: new Date().toISOString(),
  };

  io.to(target).emit(event, packet);
  // Also emit generic envelope for simple clients
  io.to(target).emit('realtime:event', packet);

  return res.json({
    status: 'success',
    delivered_to: target,
    clients: io.engine.clientsCount,
  });
});

http.createServer(emitApp).listen(EMIT_PORT, '127.0.0.1', () => {
  console.log(`[realtime] emit API on 127.0.0.1:${EMIT_PORT}`);
});
