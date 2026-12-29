(function () {
  'use strict';

  function t(key) {
    if (!key) return '';
    if (window.ADMIN_I18N && Object.prototype.hasOwnProperty.call(window.ADMIN_I18N, key)) {
      return window.ADMIN_I18N[key];
    }
    return key;
  }

  window.adminT = t;

  function applyDataI18n(root) {
    var scope = root || document;
    scope.querySelectorAll('[data-i18n]').forEach(function (el) {
      var key = el.getAttribute('data-i18n');
      if (!key) return;
      var val = t(key);
      if (el.tagName === 'INPUT' || el.tagName === 'TEXTAREA') {
        if (el.hasAttribute('placeholder')) el.setAttribute('placeholder', val);
        else el.value = val;
      } else {
        el.textContent = val;
      }
    });
    scope.querySelectorAll('[data-i18n-placeholder]').forEach(function (el) {
      el.setAttribute('placeholder', t(el.getAttribute('data-i18n-placeholder')));
    });
    scope.querySelectorAll('[data-i18n-title]').forEach(function (el) {
      el.setAttribute('title', t(el.getAttribute('data-i18n-title')));
    });
  }

  function autoTranslateContent(scope) {
    if (!window.ADMIN_I18N || (window.ADMIN_LANG || 'zh') === 'en') return;
    var root = scope || document.querySelector('.content-wrapper') || document.body;
    if (!root) return;

    var skipTags = { SCRIPT: 1, STYLE: 1, NOSCRIPT: 1, CODE: 1, PRE: 1 };
    var selectors = 'h1,h2,h3,h4,h5,h6,label,th,td,button,a.btn,.btn,option,.stat-label,.card-title,.card-header,.alert,.badge,.nav-link,.menu-title,.form-label,p,span,small,strong,div';
    root.querySelectorAll(selectors).forEach(function (el) {
      if (el.closest('.admin-lang-switcher')) return;
      if (el.children.length === 0) {
        var txt = (el.textContent || '').trim();
        if (txt && window.ADMIN_I18N[txt]) {
          el.textContent = t(txt);
        }
        return;
      }
      // single text child only
      if (el.childNodes.length === 1 && el.childNodes[0].nodeType === 3) {
        var only = el.childNodes[0].textContent.trim();
        if (only && window.ADMIN_I18N[only]) {
          el.childNodes[0].textContent = t(only);
        }
      }
    });

    // placeholder attributes
    root.querySelectorAll('[placeholder]').forEach(function (el) {
      var ph = el.getAttribute('placeholder');
      if (ph && window.ADMIN_I18N[ph]) {
        el.setAttribute('placeholder', t(ph));
      }
    });
  }

  function patchConfirm() {
    var original = window.confirm;
    window.confirm = function (msg) {
      return original.call(window, t(msg));
    };
  }

  function patchAlert() {
    var original = window.alert;
    window.alert = function (msg) {
      return original.call(window, t(msg));
    };
  }

  function initLangSelect() {
    var sel = document.getElementById('adminLangSelect');
    if (!sel) return;
    sel.addEventListener('change', function () {
      var url = new URL(window.location.href);
      url.searchParams.set('set_lang', sel.value);
      window.location.href = url.toString();
    });
  }

  function initDataTablesI18n() {
    if (!window.jQuery || !jQuery.fn.dataTable) return;
    var lang = window.ADMIN_LANG || 'zh';
    if (lang === 'en') return;
    jQuery.extend(true, jQuery.fn.dataTable.defaults, {
      language: {
        search: t('Search') + ':',
        lengthMenu: t('Show') + ' _MENU_ ' + t('entries'),
        info: t('Showing') + ' _START_ ' + t('to') + ' _END_ ' + t('of') + ' _TOTAL_ ' + t('entries'),
        infoEmpty: t('Showing 0 to 0 of 0 entries'),
        infoFiltered: '(' + t('filtered from') + ' _MAX_ ' + t('total entries') + ')',
        zeroRecords: t('No matching records found'),
        emptyTable: t('No data available in table'),
        paginate: {
          first: t('First'),
          last: t('Last'),
          next: t('Next'),
          previous: t('Previous')
        }
      }
    });
  }

  document.addEventListener('DOMContentLoaded', function () {
    if (window.ADMIN_LANG_DIR === 'rtl') {
      document.documentElement.setAttribute('dir', 'rtl');
    }
    applyDataI18n(document);
    autoTranslateContent(document);
    patchConfirm();
    patchAlert();
    initLangSelect();
    initDataTablesI18n();
  });
})();
