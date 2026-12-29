/**
 * Sukoon admin — keep top navbar pinned (dashboard.js proBanner logic is a no-op without #proBanner).
 */
(function () {
  'use strict';

  if (!document.body.classList.contains('admin-portal-sukoon')) {
    return;
  }

  function fixNavbar() {
    var navbar = document.querySelector('.navbar.default-layout');
    var pageBody = document.querySelector('.page-body-wrapper');
    var proBanner = document.querySelector('#proBanner');
    if (!navbar) {
      return;
    }

    var bannerVisible = proBanner && proBanner.classList.contains('d-flex') && !proBanner.classList.contains('d-none');
    if (!bannerVisible) {
      navbar.classList.add('fixed-top');
      navbar.classList.remove('pt-5', 'mt-3');
      if (pageBody) {
        pageBody.classList.remove('pt-0');
      }
    }
  }

  function scheduleFix() {
    fixNavbar();
    window.setTimeout(fixNavbar, 0);
    window.setTimeout(fixNavbar, 120);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', scheduleFix);
  } else {
    scheduleFix();
  }
})();
