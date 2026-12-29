(function () {
  var host = (location.hostname || '').toLowerCase();
  var isDrozly = /drozlychat|onizavoice|oniza/.test(host);
  var isKingstar = /kingstarvoice|kingstar/.test(host);

  window.LEGAL_BRAND = isDrozly
    ? {
        isDrozly: true,
        name: 'Swan Star',
        desc: 'Voice Chat Room',
        legalEyebrow: 'Swan Star Legal',
        accountEyebrow: 'Swan Star Account',
        paymentsEyebrow: 'Swan Star Payments',
        support: 'support@swanstarvoice.online',
        logo: 'https://www.swanstarvoice.online/static/logo1.png?v=5',
        apiBase: 'https://swanstarvoice.online',
      }
    : isKingstar
    ? {
        isDrozly: false,
        isKingstar: true,
        name: 'Swan Star',
        desc: 'Voice Chat Room',
        legalEyebrow: 'Swan Star Legal',
        accountEyebrow: 'Swan Star Account',
        paymentsEyebrow: 'Swan Star Payments',
        support: 'support@swanstarvoice.online',
        logo: 'https://swanstarvoice.online/uploads/logos/logo.jpeg',
        apiBase: 'https://swanstarvoice.online',
      }
    : {
        isDrozly: false,
        name: 'Swan Star',
        desc: 'Voice Chat Room',
        legalEyebrow: 'Swan Star Legal',
        accountEyebrow: 'Swan Star Account',
        paymentsEyebrow: 'Swan Star Payments',
        support: 'support@swanstarvoice.online',
        logo: 'https://swanstarvoice.online/uploads/logos/logo.jpeg',
        apiBase: 'https://swanstarvoice.online',
      };

  function replaceBrandText(html, from, to) {
    return html.split(from).join(to);
  }

  window.applyLegalBrand = function () {
    var b = window.LEGAL_BRAND;
    if (!b) return;

    var favicon = document.querySelector('link[rel="icon"]');
    if (favicon) favicon.href = b.logo;

    document.querySelectorAll('.legal-brand-icon').forEach(function (img) {
      img.src = b.logo;
      img.alt = b.name;
      img.onerror = null;
    });

    document.querySelectorAll('.legal-brand-name').forEach(function (el) {
      el.textContent = b.name;
    });

    document.querySelectorAll('.legal-brand-desc').forEach(function (el) {
      el.textContent = b.desc;
    });

    var eyebrowMap = {
      'Swan Star Legal': b.legalEyebrow,
      'Swan Star Account': b.accountEyebrow,
      'Swan Star Payments': b.paymentsEyebrow,
    };
    document.querySelectorAll('.legal-eyebrow').forEach(function (el) {
      var t = (el.textContent || '').trim();
      if (eyebrowMap[t]) el.textContent = eyebrowMap[t];
    });

    if (b.isDrozly || b.isKingstar) {
      document.querySelectorAll('.legal-body, .pay-body, .legal-panel, .pay-support').forEach(function (el) {
        var html = el.innerHTML;
        var next = replaceBrandText(html, 'Swan Star', b.name);
        next = replaceBrandText(next, 'support@swanstarvoice.online', b.support);
        if (next !== html) el.innerHTML = next;
      });
      var delTitle = document.querySelector('#delete-account-page iframe');
      if (delTitle) delTitle.title = b.name + ' Account Deletion Request';
    }

    var meta = document.querySelector('meta[name="description"]');
    if (meta && (b.isDrozly || b.isKingstar)) {
      meta.content = b.name + ' Privacy Policy';
    }
    if (b.isDrozly || b.isKingstar) {
      document.title = document.title.replace(/Swan Star/g, b.name);
      if (!new RegExp(b.name.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).test(document.title)) {
        document.title = b.name + "'s Privacy Policy";
      }
    }
  };
})();
