const WebSocket = require('ws');
const ws = new WebSocket('wss://swanstarvoice.online/ws/game-win');
ws.on('open', () => console.log('Connected!'));
ws.on('message', (msg) => console.log('MSG:', msg.toString()));
ws.on('error', (err) => console.error('ERR:', err));
setTimeout(() => ws.close(), 5000);
