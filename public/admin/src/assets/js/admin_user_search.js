(function () {
  'use strict';

  window.__adminUserSearchQuery = '';

  window.adminSetUserSearchQuery = function (value) {
    window.__adminUserSearchQuery = String(value || '').trim();
  };

  window.adminClearUserSearch = function () {
    window.__adminUserSearchQuery = '';
  };

  window.adminAppendUserSearchParams = function (url) {
    const q = window.__adminUserSearchQuery || '';
    if (!q) {
      return url;
    }
    const sep = url.indexOf('?') >= 0 ? '&' : '?';
    return url + sep + 'search=' + encodeURIComponent(q);
  };

  function triggerUserListReload() {
    const fns = ['loadUsers', 'fetchUsers', 'loadAllUsers', 'refreshUsers'];
    for (let i = 0; i < fns.length; i++) {
      const fn = window[fns[i]];
      if (typeof fn === 'function') {
        fn();
        return true;
      }
    }
    return false;
  }

  function filterTableRows(tbody, query) {
    const needle = String(query || '').trim().toLowerCase();
    const rows = tbody.querySelectorAll('tr');
    rows.forEach(function (row) {
      if (!needle) {
        row.style.display = '';
        return;
      }
      const dataId = (row.getAttribute('data-user-id') || '').toLowerCase();
      const dataSearch = (row.getAttribute('data-user-search') || row.textContent || '').toLowerCase();
      const match = dataId === needle || dataSearch.indexOf(needle) >= 0;
      row.style.display = match ? '' : 'none';
    });
  }

  function injectSearchBar() {
    const tbody = document.getElementById('usersTableBody');
    if (!tbody || document.getElementById('adminUserIdSearchBar')) {
      return;
    }

    const tableResponsive = tbody.closest('.table-responsive');
    const host = tableResponsive ? tableResponsive.parentElement : tbody.parentElement;
    if (!host) {
      return;
    }

    const bar = document.createElement('div');
    bar.id = 'adminUserIdSearchBar';
    bar.className = 'admin-user-id-search-bar row g-2 align-items-end mb-3';
    bar.innerHTML =
      '<div class="col-md-4 col-lg-3">' +
      '<label class="form-label small mb-1"><strong>Search User (ID)</strong></label>' +
      '<input type="text" class="form-control" id="adminUserIdSearchInput" placeholder="User ID, public ID, email, name...">' +
      '</div>' +
      '<div class="col-md-auto">' +
      '<button type="button" class="btn btn-primary btn-sm" id="adminUserIdSearchBtn"><i class="mdi mdi-magnify"></i> Search</button> ' +
      '<button type="button" class="btn btn-outline-secondary btn-sm" id="adminUserIdSearchClearBtn">Clear</button>' +
      '</div>' +
      '<div class="col-md small text-muted" id="adminUserSearchHint">Find user by internal ID or public ID</div>';

    if (tableResponsive) {
      host.insertBefore(bar, tableResponsive);
    } else {
      host.insertBefore(bar, host.firstChild);
    }

    const input = bar.querySelector('#adminUserIdSearchInput');
    const runSearch = function () {
      window.adminSetUserSearchQuery(input.value);
      if (!triggerUserListReload()) {
        filterTableRows(tbody, input.value);
      }
    };

    bar.querySelector('#adminUserIdSearchBtn').addEventListener('click', runSearch);
    bar.querySelector('#adminUserIdSearchClearBtn').addEventListener('click', function () {
      input.value = '';
      window.adminClearUserSearch();
      if (!triggerUserListReload()) {
        filterTableRows(tbody, '');
      }
    });
    input.addEventListener('keypress', function (e) {
      if (e.key === 'Enter') {
        runSearch();
      }
    });
  }

  const originalFetch = window.fetch;
  if (typeof originalFetch === 'function') {
    window.fetch = function (input, init) {
      let url = typeof input === 'string' ? input : (input && input.url ? input.url : '');
      if (window.__adminUserSearchQuery && /get_all_users(?:_with_merchant)?\.php/i.test(url)) {
        url = window.adminAppendUserSearchParams(url);
        if (typeof input === 'string') {
          input = url;
        } else if (input && typeof Request !== 'undefined') {
          input = new Request(url, input);
        }
      }
      return originalFetch.call(this, input, init);
    };
  }

  document.addEventListener('DOMContentLoaded', injectSearchBar);
})();
