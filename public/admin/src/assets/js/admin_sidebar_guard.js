/**
 * Sukoon admin sidebar guard — prevents labels/sidebar from disappearing.
 * Loaded only on Sukoon portal (admin-portal-sukoon body class).
 */
(function () {
  'use strict';

  if (!document.body.classList.contains('admin-portal-sukoon')) {
    return;
  }

  var DESKTOP_MQ = '(min-width: 992px)';
  var STORAGE_KEY = 'sukoon_sidebar_compact';

  function isDesktop() {
    return window.matchMedia(DESKTOP_MQ).matches;
  }

  function ensureSidebarVisible() {
    if (!isDesktop()) {
      return;
    }
    document.body.classList.remove('sidebar-hidden', 'sidebar-icon-only', 'sidebar-toggle-display');
  }

  function applyCompactPreference() {
    if (!isDesktop()) {
      document.body.classList.remove('sidebar-sukoon-compact');
      return;
    }
    try {
      if (localStorage.getItem(STORAGE_KEY) === '1') {
        document.body.classList.add('sidebar-sukoon-compact');
      }
    } catch (err) {
      /* ignore */
    }
  }

  function toggleCompact() {
    if (!isDesktop()) {
      return;
    }
    ensureSidebarVisible();
    document.body.classList.toggle('sidebar-sukoon-compact');
    try {
      localStorage.setItem(
        STORAGE_KEY,
        document.body.classList.contains('sidebar-sukoon-compact') ? '1' : '0'
      );
    } catch (err) {
      /* ignore */
    }
  }

  function patchMinimizeButton() {
    var buttons = document.querySelectorAll('[data-bs-toggle="minimize"]');
    buttons.forEach(function (btn) {
      if (btn.__sukoonGuardBound) {
        return;
      }
      btn.__sukoonGuardBound = true;
      btn.addEventListener(
        'click',
        function (e) {
          if (!isDesktop()) {
            return;
          }
          e.preventDefault();
          e.stopImmediatePropagation();
          toggleCompact();
        },
        true
      );
    });

    if (window.jQuery) {
      window.jQuery('[data-bs-toggle="minimize"]').off('click');
    }
  }

  function watchBodyClass() {
    var observer = new MutationObserver(function () {
      if (isDesktop() && (
        document.body.classList.contains('sidebar-hidden') ||
        document.body.classList.contains('sidebar-icon-only')
      )) {
        ensureSidebarVisible();
      }
    });
    observer.observe(document.body, { attributes: true, attributeFilter: ['class'] });
  }

  function init() {
    ensureSidebarVisible();
    applyCompactPreference();
    patchMinimizeButton();
    watchBodyClass();

    window.setTimeout(patchMinimizeButton, 50);
    window.setTimeout(patchMinimizeButton, 300);
    window.setTimeout(patchMinimizeButton, 800);
  }

  window.addEventListener('resize', function () {
    ensureSidebarVisible();
    applyCompactPreference();
  });

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
