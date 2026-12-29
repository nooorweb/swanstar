(function () {
  'use strict';

  var MOBILE_MQ = '(max-width: 991.98px)';

  function isMobile() {
    return window.matchMedia(MOBILE_MQ).matches;
  }

  function sidebarEl() {
    return document.getElementById('sidebar');
  }

  function isOpen() {
    return document.body.classList.contains('admin-sidebar-open');
  }

  function openSidebar() {
    var el = sidebarEl();
    document.body.classList.add('admin-sidebar-open', 'sidebar-open');
    if (el) el.classList.add('active');
  }

  function closeSidebar() {
    var el = sidebarEl();
    document.body.classList.remove('admin-sidebar-open', 'sidebar-open');
    if (el) el.classList.remove('active');
  }

  function toggleSidebar() {
    if (isOpen()) {
      closeSidebar();
    } else {
      openSidebar();
    }
  }

  function resetMobileBodyClasses() {
    if (!isMobile()) return;
    document.body.classList.remove(
      'sidebar-icon-only',
      'sidebar-hidden',
      'sidebar-mini',
      'sidebar-fixed'
    );
  }

  function onToggleClick(e) {
    if (!isMobile()) return;
    e.preventDefault();
    e.stopPropagation();
    resetMobileBodyClasses();
    toggleSidebar();
  }

  function bindToggleButtons() {
    document.addEventListener('click', function (e) {
      var btn = e.target.closest(
        '[data-admin-toggle="sidebar"], [data-admin-mobile-sidebar], .navbar-toggler-right'
      );
      if (!btn || !isMobile()) return;
      onToggleClick(e);
    });
  }

  function bindBackdrop() {
    if (document.querySelector('.admin-sidebar-backdrop')) return;
    var backdrop = document.createElement('div');
    backdrop.className = 'admin-sidebar-backdrop';
    backdrop.setAttribute('aria-hidden', 'true');
    document.body.appendChild(backdrop);
    backdrop.addEventListener('click', closeSidebar);
  }

  function bindNavLinks() {
    var el = sidebarEl();
    if (!el) return;
    el.addEventListener('click', function (e) {
      if (!isMobile()) return;
      if (e.target.closest('a.nav-link')) closeSidebar();
    });
  }

  function bindResize() {
    window.addEventListener('resize', function () {
      if (!isMobile()) {
        closeSidebar();
      } else {
        resetMobileBodyClasses();
      }
    });
  }

  function bindEscape() {
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') closeSidebar();
    });
  }

  function init() {
    bindBackdrop();
    bindToggleButtons();
    bindNavLinks();
    bindResize();
    bindEscape();
    resetMobileBodyClasses();
    closeSidebar();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
