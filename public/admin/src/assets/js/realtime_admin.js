/**
 * Optional admin soft-live helper.
 * Include at bottom of an admin page. Does not change layout/data logic.
 * Refreshes only when realtime events arrive (and page exposes window.__realtimeRefresh).
 */
(function () {
  if (window.__realtimeAdminBound) return;
  window.__realtimeAdminBound = true;

  function appName() {
    var host = (location.hostname || '').toLowerCase();
    if (host.indexOf('oniza') !== -1) return 'oniza';
    return 'sukoon';
  }

  function loadSocketIo(cb) {
    if (window.io) return cb();
    var s = document.createElement('script');
    s.src = 'https://cdn.socket.io/4.8.1/socket.io.min.js';
    s.onload = cb;
    s.onerror = function () {};
    document.head.appendChild(s);
  }

  loadSocketIo(function () {
    if (!window.io) return;
    try {
      var socket = io({
        path: '/realtime/socket.io',
        transports: ['websocket', 'polling'],
        query: {
          app: appName(),
          channels: 'admin,rooms,global'
        },
        reconnection: true,
        reconnectionDelay: 1500
      });

      socket.on('connect', function () {
        // silent
      });

      function bump() {
        if (typeof window.__realtimeRefresh === 'function') {
          try { window.__realtimeRefresh(); } catch (e) {}
        }
      }

      socket.on('realtime:event', bump);
      socket.on('payment_proof:submitted', bump);
      socket.on('payment_proof:reviewed', bump);
      socket.on('room:created', bump);
      socket.on('room:updated', bump);
      socket.on('room:joined', bump);
      socket.on('room:left', bump);
      socket.on('gift:sent', bump);
      socket.on('chat:message', bump);
      window.__realtimeSocket = socket;
    } catch (e) {
      // never break admin UI
    }
  });
})();
