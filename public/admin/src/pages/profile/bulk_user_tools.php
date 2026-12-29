<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

head();

$can = admin_is_super_admin() || admin_is_country_super_admin();
$isGod = admin_is_super_admin();
$lockedCountry = (!$isGod) ? trim((string) admin_get_country()) : '';
$apiUrl = BASE_URL . 'pages/profile/bulk_user_tools_api.php';
?>

<style>
.but-page { max-width: 100%; }
.but-stat {
  border-radius: 14px; padding: 16px 18px; height: 100%;
  background: #fff; border: 1px solid #e2e8f0;
  box-shadow: 0 4px 14px rgba(15,23,42,.04);
}
.but-stat small { color: #64748b; font-weight: 600; letter-spacing: .04em; text-transform: uppercase; font-size: .7rem; }
.but-stat h3 { margin: 6px 0 0; font-size: 1.35rem; word-break: break-word; color: #0f172a; }
.but-actions { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
.but-actions .btn { margin: 0; }
.but-row-actions { display: flex; flex-wrap: wrap; gap: 4px; }
.but-row-actions .btn { margin: 0; min-height: 30px; padding: .2rem .5rem; font-size: .75rem; }
.but-search-card label { font-weight: 600; }
#butTable_wrapper { overflow-x: auto; }
.but-toolbar { display: flex; flex-wrap: wrap; gap: 10px; align-items: flex-end; }
.but-toolbar .but-field { min-width: 160px; flex: 1; }
#butOverlay {
  display: none; position: fixed; inset: 0; z-index: 200000;
  background: rgba(15,23,42,.55); align-items: center; justify-content: center;
  padding: 16px;
}
#butOverlay.is-open { display: flex; }
#butOverlay .but-box {
  width: 100%; max-width: 460px; background: #fff; border-radius: 12px;
  box-shadow: 0 20px 50px rgba(0,0,0,.28); overflow: hidden;
}
#butOverlay .but-box-h { background: #dc3545; color: #fff; padding: 12px 16px; font-weight: 700; }
#butOverlay .but-box-b { padding: 16px; }
#butOverlay .but-box-f { padding: 12px 16px; display: flex; gap: 8px; justify-content: flex-end; background: #f8fafc; }
@media (max-width: 767px) {
  .but-actions .btn { width: 100%; }
}
</style>

<?php if (!$can): ?>
<div class="alert alert-danger"><i class="mdi mdi-lock"></i> Only Super Admin can use Bulk User Tools.</div>
<?php foot(); exit; endif; ?>

<div class="but-page">
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
  <div>
    <h3 class="mb-1"><i class="mdi mdi-account-cog"></i> Bulk User Tools</h3>
    <p class="text-muted mb-0">Search by user ID, unique ID, name or username. Reset wallet / diamonds, remove VIP, or delete.</p>
  </div>
</div>

<div class="alert alert-warning">
  <strong>Staff / app-role users are never included.</strong>
  Reset is reversible only by giving coins again. <strong>Delete users is permanent.</strong>
</div>

<div class="card shadow-sm mb-3 but-search-card">
  <div class="card-body">
    <div class="but-toolbar mb-3">
      <div class="but-field">
        <label for="butUserId">User ID / Unique ID</label>
        <input type="text" id="butUserId" class="form-control" placeholder="e.g. 10294" inputmode="numeric" autocomplete="off">
      </div>
      <div class="but-field">
        <label for="butNameQ">Name / username</label>
        <input type="text" id="butNameQ" class="form-control" placeholder="Search name or username" autocomplete="off">
      </div>
      <div class="but-field">
        <label for="butCountry">Country</label>
        <select id="butCountry" class="form-control" <?php echo $lockedCountry !== '' && strcasecmp($lockedCountry, 'Global') !== 0 ? 'disabled' : ''; ?>></select>
      </div>
      <div class="but-actions" style="flex:0 0 auto;">
        <button type="button" class="btn btn-info" id="butPreview"><i class="mdi mdi-magnify"></i> <span>Search</span></button>
        <button type="button" class="btn btn-light" id="butClear"><span>Clear</span></button>
      </div>
    </div>
    <div class="but-actions mb-2">
      <button type="button" class="btn btn-success" id="butWallet0" data-ops="wallet"><span>Wallet = 0</span></button>
      <button type="button" class="btn btn-primary" id="butDia0" data-ops="diamonds"><span>Diamonds = 0</span></button>
      <button type="button" class="btn btn-warning" id="butVip0" data-ops="vip"><span>Remove VIP</span></button>
      <button type="button" class="btn btn-danger" id="butDelUsers" data-ops="delete"><span>Delete country users</span></button>
    </div>
    <div class="form-check mt-1">
      <input class="form-check-input" type="checkbox" id="butSelectedOnly">
      <label class="form-check-label" for="butSelectedOnly">Only selected rows in the table (ignore country-all)</label>
    </div>
  </div>
</div>

<div class="row mb-3" id="butStats">
  <div class="col-6 col-md-3 mb-2"><div class="but-stat bg-light border"><small>Users</small><h3 id="stUsers">—</h3></div></div>
  <div class="col-6 col-md-3 mb-2"><div class="but-stat bg-light border"><small>Gold (wallet)</small><h3 id="stGold">—</h3></div></div>
  <div class="col-6 col-md-3 mb-2"><div class="but-stat bg-light border"><small>Diamonds</small><h3 id="stDia">—</h3></div></div>
  <div class="col-6 col-md-3 mb-2"><div class="but-stat bg-light border"><small>VIP / Active VIP</small><h3 id="stVip">—</h3></div></div>
</div>

<div class="card shadow-sm">
  <div class="card-header d-flex justify-content-between align-items-center">
    <h5 class="mb-0">Users</h5>
    <small class="text-muted">Tick rows for selected-only actions</small>
  </div>
  <div class="card-body">
    <div class="table-responsive">
      <table id="butTable" class="table table-striped table-hover no-datatable" style="width:100%">
        <thead class="thead-dark">
          <tr>
            <th><input type="checkbox" id="butCheckAll"></th>
            <th>ID</th>
            <th>Unique</th>
            <th>Name</th>
            <th>Username</th>
            <th>Country</th>
            <th>Gold</th>
            <th>Diamonds</th>
            <th>VIP</th>
            <th>SVIP</th>
            <th>Action</th>
          </tr>
        </thead>
        <tbody id="butTableBody">
          <tr><td colspan="11" class="text-muted text-center">Search to load users…</td></tr>
        </tbody>
      </table>
      <div class="d-flex justify-content-between align-items-center mt-2">
        <small id="butPageInfo" class="text-muted"></small>
        <div>
          <button type="button" class="btn btn-sm btn-light" id="butPrev">Prev</button>
          <button type="button" class="btn btn-sm btn-light" id="butNext">Next</button>
        </div>
      </div>
    </div>
  </div>
</div>

<div id="butOverlay" aria-hidden="true">
  <div class="but-box" role="dialog" aria-modal="true">
    <div class="but-box-h" id="butModalTitle">Confirm</div>
    <div class="but-box-b">
      <p id="butModalText"></p>
      <label class="font-weight-bold">Type <code id="butNeed"></code></label>
      <input type="text" class="form-control" id="butConfirmInput" autocomplete="off">
    </div>
    <div class="but-box-f">
      <button type="button" class="btn btn-secondary" id="butConfirmCancel">Cancel</button>
      <button type="button" class="btn btn-danger" id="butConfirmGo">Run</button>
    </div>
  </div>
</div>
</div>

<script>
(function () {
  var API = <?php echo json_encode($apiUrl, JSON_UNESCAPED_SLASHES); ?>;
  var IS_GOD = <?php echo $isGod ? 'true' : 'false'; ?>;
  var LOCKED = <?php echo json_encode($lockedCountry); ?>;
  var pendingOps = [];
  var pendingUserIds = [];
  var handlersBound = false;
  var pageStart = 0;
  var pageLen = 25;
  var pageTotal = 0;

  function $(sel, root) {
    return (root || document).querySelector(sel);
  }
  function $all(sel, root) {
    return Array.prototype.slice.call((root || document).querySelectorAll(sel));
  }
  function countryVal() {
    var el = $('#butCountry');
    return (el && el.value) ? el.value : 'all';
  }
  function syncDeleteBtn() {
    var btn = document.getElementById('butDelUsers');
    if (!btn) return;
    var c = countryVal();
    var allow = c && String(c).toLowerCase() !== 'all';
    btn.disabled = !allow;
    btn.title = allow ? ('Delete users in ' + c + ' only') : 'Select a country first — delete is disabled for All countries';
    btn.style.opacity = allow ? '1' : '0.45';
  }
  function selectedIds() {
    return $all('.but-row:checked').map(function (el) { return parseInt(el.value, 10); }).filter(function (id) { return id > 0; });
  }
  function setText(id, text) {
    var el = document.getElementById(id);
    if (el) el.textContent = text == null ? '' : String(text);
  }
  function showOverlay() {
    var el = document.getElementById('butOverlay');
    if (!el) return;
    if (el.parentNode !== document.body) document.body.appendChild(el);
    el.classList.add('is-open');
    el.setAttribute('aria-hidden', 'false');
    var input = document.getElementById('butConfirmInput');
    if (input) {
      input.value = '';
      setTimeout(function () { input.focus(); }, 50);
    }
  }
  function hideOverlay() {
    var el = document.getElementById('butOverlay');
    if (!el) return;
    el.classList.remove('is-open');
    el.setAttribute('aria-hidden', 'true');
  }
  function openConfirm(ops, userIds, title, text) {
    pendingOps = ops || [];
    pendingUserIds = userIds || [];
    var del = pendingOps[0] === 'delete';
    var all = countryVal() === 'all' && pendingUserIds.length === 0;
    var need = del ? (all ? 'DELETE ALL USERS' : 'DELETE') : 'RESET';
    setText('butNeed', need);
    setText('butModalTitle', title);
    setText('butModalText', text);
    showOverlay();
  }
  function parseJson(text) {
    try { return JSON.parse(text); } catch (e) { return null; }
  }
  function postForm(data, cb) {
    var body = new URLSearchParams();
    Object.keys(data).forEach(function (k) {
      if (data[k] == null) return;
      body.set(k, String(data[k]));
    });
    fetch(API, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Accept': 'application/json', 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
      body: body.toString()
    }).then(function (res) {
      return res.text().then(function (text) {
        var json = parseJson(text);
        cb(res.ok, json, text, res.status);
      });
    }).catch(function (err) {
      cb(false, null, String(err), 0);
    });
  }
  function preview() {
    postForm({ action: 'preview', country: countryVal() }, function (ok, json, text) {
      if (!ok || !json || json.status === 'error') {
        setText('stUsers', (json && json.message) || 'Preview failed');
        return;
      }
      var d = json.data || {};
      setText('stUsers', d.users || 0);
      setText('stGold', Number(d.gold || 0).toLocaleString());
      setText('stDia', Number(d.diamonds || 0).toLocaleString());
      setText('stVip', (d.vip_users || 0) + ' / ' + (d.active_vip || 0));
    });
  }
    function reloadTable() {
      loadRows();
    }
    function esc(s) {
      return String(s == null ? '' : s)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
    }
    function loadRows() {
      var body = document.getElementById('butTableBody');
      if (body) body.innerHTML = '<tr><td colspan="11" class="text-center text-muted">Loading…</td></tr>';
      postForm({
        action: 'datatable',
        draw: '1',
        start: String(pageStart),
        length: String(pageLen),
        country: countryVal(),
        user_id: ($('#butUserId') && $('#butUserId').value) ? $('#butUserId').value.trim() : '',
        name_q: ($('#butNameQ') && $('#butNameQ').value) ? $('#butNameQ').value.trim() : ''
      }, function (ok, json, text, status) {
        if (!ok || !json) {
          if (body) body.innerHTML = '<tr><td colspan="11" class="text-danger text-center">' + esc((json && json.message) || text.slice(0, 180) || ('Load failed (' + status + ')')) + '</td></tr>';
          return;
        }
        if (json.status === 'error') {
          if (body) body.innerHTML = '<tr><td colspan="11" class="text-danger text-center">' + esc(json.message || 'Load failed') + '</td></tr>';
          return;
        }
        var rows = json.data || [];
        pageTotal = parseInt(json.recordsFiltered || json.recordsTotal || rows.length, 10) || 0;
        if (!rows.length) {
          if (body) body.innerHTML = '<tr><td colspan="11" class="text-muted text-center">No users found</td></tr>';
        } else if (body) {
          body.innerHTML = rows.map(function (r) {
            var id = parseInt(r.id, 10) || 0;
            return '<tr>' +
              '<td><input type="checkbox" class="but-row" value="' + id + '"></td>' +
              '<td>' + id + '</td>' +
              '<td>' + esc(r.unique_user_id) + '</td>' +
              '<td>' + esc(r.name) + '</td>' +
              '<td>' + esc(r.username) + '</td>' +
              '<td>' + esc(r.country) + '</td>' +
              '<td>' + Number(r.gold_coins || 0).toLocaleString() + '</td>' +
              '<td>' + Number(r.diamond_coins || 0).toLocaleString() + '</td>' +
              '<td>' + (r.vip_level || 0) + '</td>' +
              '<td>' + (r.svip_level || 0) + '</td>' +
              '<td><div class="but-row-actions">' +
                '<button type="button" class="btn btn-sm btn-success but-one" data-id="' + id + '" data-ops="wallet"><span>Wallet</span></button>' +
                '<button type="button" class="btn btn-sm btn-primary but-one" data-id="' + id + '" data-ops="diamonds"><span>Diamonds</span></button>' +
                '<button type="button" class="btn btn-sm btn-warning but-one" data-id="' + id + '" data-ops="vip"><span>VIP</span></button>' +
                '<button type="button" class="btn btn-sm btn-danger but-one" data-id="' + id + '" data-ops="delete"><span>Delete</span></button>' +
              '</div></td></tr>';
          }).join('');
        }
        var from = pageTotal ? (pageStart + 1) : 0;
        var to = Math.min(pageStart + pageLen, pageTotal);
        setText('butPageInfo', from + '–' + to + ' of ' + pageTotal);
      });
    }
  function loadCountries() {
    fetch(API + '?action=countries', { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        var sel = document.getElementById('butCountry');
        if (!sel) return;
        sel.innerHTML = '';
        if (IS_GOD) {
          var all = document.createElement('option');
          all.value = 'all';
          all.textContent = 'All countries';
          sel.appendChild(all);
        }
        var list = (res && res.data && res.data.countries) ? res.data.countries : [];
        list.forEach(function (c) {
          var o = document.createElement('option');
          o.value = c.country;
          o.textContent = c.country + ' (' + c.users + ')';
          sel.appendChild(o);
        });
        if (LOCKED && String(LOCKED).toLowerCase() !== 'global') sel.value = LOCKED;
        syncDeleteBtn();
        preview();
        reloadTable();
      })
      .catch(function () {
        syncDeleteBtn();
        preview();
        reloadTable();
      });
  }
  function startAction(ops, userIds) {
    ops = ops || [];
    userIds = userIds || [];
    var selectedOnly = document.getElementById('butSelectedOnly');
    if (selectedOnly && selectedOnly.checked && userIds.length === 0) {
      userIds = selectedIds();
      if (!userIds.length) {
        alert('Select users in the table first, or clear the checkbox.');
        return;
      }
    }
    var searchId = ($('#butUserId') && $('#butUserId').value) ? $('#butUserId').value.trim() : '';
    if (!userIds.length && searchId && /^\d+$/.test(searchId)) {
      userIds = [parseInt(searchId, 10)];
    }
    var op = ops[0];
    if (op === 'delete' && !userIds.length && String(countryVal()).toLowerCase() === 'all') {
      alert('Delete is disabled for All countries. Select a country first, or use row Delete after ticking users in the table.');
      return;
    }
    var scope = userIds.length
      ? (userIds.length + ' user(s): ' + userIds.slice(0, 8).join(', ') + (userIds.length > 8 ? '…' : ''))
      : ('ALL users in ' + countryVal());
    var msg = op === 'delete'
      ? ('DELETE from database?\n' + scope)
      : ((op === 'wallet' ? 'Set GOLD / wallet = 0 in database?\n' : op === 'diamonds' ? 'Set DIAMONDS = 0 in database?\n' : 'Remove VIP in database?\n') + scope);
    if (!window.confirm(msg)) return;
    var confirmWord = op === 'delete' ? 'DELETE' : 'RESET';
    postForm({
      action: 'apply',
      country: countryVal(),
      ops: ops.join(','),
      confirm: confirmWord,
      user_ids: userIds.join(',')
    }, function (ok, json, text) {
      alert((json && json.message) || text.slice(0, 220) || (ok ? 'Done' : 'Failed'));
      preview();
      reloadTable();
    });
  }
  window.butRun = startAction;

  function runApply() {
    startAction(pendingOps, pendingUserIds);
    hideOverlay();
  }

  function bindHandlers() {
    if (handlersBound) return;
    handlersBound = true;
    document.addEventListener('click', function (e) {
      var t = e.target;
      if (!t || !t.closest) return;
      if (t.closest('#butConfirmCancel') || (t.id === 'butOverlay' && t === e.target)) {
        e.preventDefault();
        hideOverlay();
        return;
      }
      if (t.closest('#butConfirmGo')) {
        e.preventDefault();
        runApply();
        return;
      }
      var one = t.closest('.but-one');
      if (one) {
        e.preventDefault();
        var id = parseInt(one.getAttribute('data-id'), 10);
        var ops = [one.getAttribute('data-ops')];
        if (!id || !ops[0]) return;
        startAction(ops, [id]);
        return;
      }
      var bulk = t.closest('button[data-ops]');
      if (bulk && !bulk.classList.contains('but-one')) {
        e.preventDefault();
        startAction([bulk.getAttribute('data-ops')], selectedIds().length && document.getElementById('butSelectedOnly').checked ? selectedIds() : []);
        return;
      }
      if (t.closest('#butPreview')) {
        e.preventDefault();
        pageStart = 0;
        preview();
        reloadTable();
        return;
      }
      if (t.closest('#butClear')) {
        e.preventDefault();
        var uid = document.getElementById('butUserId');
        var nq = document.getElementById('butNameQ');
        if (uid) uid.value = '';
        if (nq) nq.value = '';
        pageStart = 0;
        preview();
        reloadTable();
        return;
      }
      if (t.closest('#butPrev')) {
        e.preventDefault();
        pageStart = Math.max(0, pageStart - pageLen);
        reloadTable();
        return;
      }
      if (t.closest('#butNext')) {
        e.preventDefault();
        if (pageStart + pageLen < pageTotal) pageStart += pageLen;
        reloadTable();
      }
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') hideOverlay();
      var overlay = document.getElementById('butOverlay');
      if (overlay && overlay.classList.contains('is-open') && e.key === 'Enter' && e.target && e.target.id === 'butConfirmInput') {
        e.preventDefault();
        runApply();
      }
      if ((e.key === 'Enter' || e.keyCode === 13) && e.target && (e.target.id === 'butUserId' || e.target.id === 'butNameQ')) {
        e.preventDefault();
        pageStart = 0;
        preview();
        reloadTable();
      }
    });
    var country = document.getElementById('butCountry');
    if (country) country.addEventListener('change', function () { pageStart = 0; syncDeleteBtn(); preview(); reloadTable(); });
    var checkAll = document.getElementById('butCheckAll');
    if (checkAll) checkAll.addEventListener('change', function () {
      $all('.but-row').forEach(function (el) { el.checked = checkAll.checked; });
    });
  }

  bindHandlers();
  syncDeleteBtn();
  loadCountries();
})();
</script>

<?php foot(); ?>
