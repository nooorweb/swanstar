/**
 * Sukoon admin — Bootstrap 4/5 compatibility (keeps buttons, modals, tabs working).
 * Many pages use jQuery .modal() + data-toggle; footer loads Bootstrap 5.
 */
(function () {
  'use strict';

  if (!document.body.classList.contains('admin-portal-sukoon')) {
    return;
  }

  function migrateAttributes() {
    document.querySelectorAll('[data-toggle]').forEach(function (el) {
      var toggle = el.getAttribute('data-toggle');
      if (toggle && !el.hasAttribute('data-bs-toggle')) {
        el.setAttribute('data-bs-toggle', toggle);
      }
      if (el.dataset.target && !el.hasAttribute('data-bs-target')) {
        el.setAttribute('data-bs-target', el.dataset.target);
      }
      var href = el.getAttribute('href');
      if (href && href.charAt(0) === '#' && !el.hasAttribute('data-bs-target')) {
        el.setAttribute('data-bs-target', href);
      }
    });

    document.querySelectorAll('[data-dismiss]').forEach(function (el) {
      if (!el.hasAttribute('data-bs-dismiss')) {
        el.setAttribute('data-bs-dismiss', el.getAttribute('data-dismiss'));
      }
    });

    document.querySelectorAll('[data-target]').forEach(function (el) {
      if (!el.hasAttribute('data-bs-target') && el.getAttribute('data-target').charAt(0) === '#') {
        el.setAttribute('data-bs-target', el.getAttribute('data-target'));
      }
    });
  }

  function patchJqueryModal() {
    if (!window.jQuery || !window.bootstrap || !window.bootstrap.Modal) {
      return;
    }

    var $ = window.jQuery;

    $.fn.modal = function (option) {
      return this.each(function () {
        var el = this;
        var instance = window.bootstrap.Modal.getOrCreateInstance(el);

        if (option === 'show') {
          instance.show();
        } else if (option === 'hide') {
          instance.hide();
        } else if (option === 'toggle') {
          instance.toggle();
        } else if (option === 'dispose') {
          instance.dispose();
        } else if (option && typeof option === 'object') {
          window.bootstrap.Modal.getOrCreateInstance(el, option);
        }
      });
    };

    // Legacy static helpers some pages may call
    $.fn.modal.Constructor = window.bootstrap.Modal;
  }

  function patchJqueryTab() {
    if (!window.jQuery || !window.bootstrap || !window.bootstrap.Tab) {
      return;
    }
    var $ = window.jQuery;
    if ($.fn.tab) {
      return;
    }
    $.fn.tab = function (option) {
      return this.each(function () {
        var tab = window.bootstrap.Tab.getOrCreateInstance(this);
        if (option === 'show') {
          tab.show();
        }
      });
    };
  }

  function ensureClickable() {
    document.querySelectorAll('button, .btn, a.btn, [role="button"]').forEach(function (el) {
      if (el.disabled || el.getAttribute('aria-disabled') === 'true') {
        return;
      }
      el.style.pointerEvents = '';
    });
  }

  function init() {
    migrateAttributes();
    patchJqueryModal();
    patchJqueryTab();
    ensureClickable();

    // Pages that inject HTML after load
    if (window.MutationObserver) {
      var timer = null;
      var obs = new MutationObserver(function () {
        clearTimeout(timer);
        timer = setTimeout(function () {
          migrateAttributes();
          ensureClickable();
        }, 120);
      });
      var root = document.querySelector('.content-wrapper') || document.body;
      obs.observe(root, { childList: true, subtree: true });
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
