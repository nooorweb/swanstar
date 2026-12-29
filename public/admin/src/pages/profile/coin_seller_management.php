<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

head();
?>

<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h2 class="mb-1">Coin Seller System</h2>
            <p class="text-muted mb-0">Categories → Seller click = history → User click = coins + withdrawals</p>
        </div>
        <div class="d-flex gap-2">
            <button class="btn btn-outline-secondary btn-sm" id="btnRefresh"><i class="fas fa-sync-alt"></i> Refresh</button>
            <button class="btn btn-primary btn-sm" id="btnCreate"><i class="fas fa-plus"></i> Create Seller</button>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-md-2 col-xl"><div class="card"><div class="card-body py-3"><div class="text-muted small">Total</div><div class="fs-4" id="stTotal">0</div></div></div></div>
        <div class="col-md-2 col-xl"><div class="card border-secondary"><div class="card-body py-3"><div class="text-muted small">Normal</div><div class="fs-4" id="stNormal">0</div></div></div></div>
        <div class="col-md-2 col-xl"><div class="card border-warning"><div class="card-body py-3"><div class="text-muted small">Super</div><div class="fs-4" id="stSuper">0</div></div></div></div>
        <div class="col-md-2 col-xl"><div class="card border-info"><div class="card-body py-3"><div class="text-muted small">Merchant</div><div class="fs-4" id="stMerchant">0</div></div></div></div>
        <div class="col-md-2 col-xl"><div class="card border-success"><div class="card-body py-3"><div class="text-muted small">Global</div><div class="fs-4" id="stGlobal">0</div></div></div></div>
        <div class="col-md-2 col-xl"><div class="card"><div class="card-body py-3"><div class="text-muted small">Suspended</div><div class="fs-4" id="stSusp">0</div></div></div></div>
        <div class="col-md-2 col-xl"><div class="card"><div class="card-body py-3"><div class="text-muted small">Stock</div><div class="fs-4" id="stStock">0</div></div></div></div>
    </div>

    <!-- Category tabs -->
    <ul class="nav nav-pills mb-3" id="catTabs">
        <li class="nav-item"><button class="nav-link active" data-type="">All</button></li>
        <li class="nav-item"><button class="nav-link" data-type="normal">Normal</button></li>
        <li class="nav-item"><button class="nav-link" data-type="super">Super</button></li>
        <li class="nav-item"><button class="nav-link" data-type="merchant">Merchant</button></li>
        <li class="nav-item"><button class="nav-link" data-type="global">Global</button></li>
    </ul>

    <div class="card mb-3">
        <div class="card-body">
            <div class="row g-2 align-items-end">
                <div class="col-md-4">
                    <label class="form-label">Search</label>
                    <input type="text" id="fSearch" class="form-control" placeholder="ID, name, WhatsApp…">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Country</label>
                    <input type="text" id="fCountry" class="form-control" placeholder="All">
                </div>
                <div class="col-md-2">
                    <label class="form-label">Status</label>
                    <select id="fStatus" class="form-select">
                        <option value="">All</option>
                        <option value="active">Active</option>
                        <option value="suspended">Suspended</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <button class="btn btn-secondary w-100" id="btnFilter">Apply</button>
                </div>
            </div>
            <div class="small text-muted mt-2">
                Withdrawal: <b>Super/Global only</b> · Normal blocked · History opens only on seller click
            </div>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header d-flex justify-content-between">
            <span>Coin Sellers <span class="text-muted" id="catLabel">(All)</span></span>
            <span id="apiStatus" class="small text-muted">…</span>
        </div>
        <div class="card-body table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th>ID</th><th>Name</th><th>Country</th><th>Type</th>
                        <th>WhatsApp</th><th>Status</th><th>Stock</th><th>Actions</th>
                    </tr>
                </thead>
                <tbody id="sellersBody">
                    <tr><td colspan="8" class="text-center text-muted">Loading…</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Seller History Modal -->
<div class="modal fade" id="sellerHistModal" tabindex="-1">
  <div class="modal-dialog modal-xl modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="sellerHistTitle">Seller History</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div id="sellerHistMeta" class="mb-3 small text-muted"></div>
        <div class="table-responsive">
          <table class="table table-sm table-hover">
            <thead>
              <tr>
                <th>Date</th><th>Time</th><th>User</th><th>Amount</th><th>Type</th><th>Screenshot</th><th></th>
              </tr>
            </thead>
            <tbody id="sellerHistBody"></tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- User History Modal -->
<div class="modal fade" id="userHistModal" tabindex="-1">
  <div class="modal-dialog modal-xl modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="userHistTitle">User History</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div id="userHistMeta" class="mb-3"></div>
        <h6>Coins from Coin Sellers</h6>
        <div class="table-responsive mb-4">
          <table class="table table-sm">
            <thead><tr><th>Date</th><th>Time</th><th>Seller</th><th>Amount</th><th>Screenshot</th></tr></thead>
            <tbody id="userCoinsBody"></tbody>
          </table>
        </div>
        <h6>Withdrawals</h6>
        <div class="table-responsive">
          <table class="table table-sm">
            <thead><tr><th>ID</th><th>Amount</th><th>Status</th><th>Bank</th><th>Processed by</th><th>Created</th></tr></thead>
            <tbody id="userWdBody"></tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Create / Edit Modal -->
<div class="modal fade" id="sellerModal" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="sellerModalTitle">Create Coin Seller</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" id="mMode" value="create">
        <div class="mb-3"><label class="form-label">User ID</label><input type="number" class="form-control" id="mUserId"></div>
        <div class="mb-3">
          <label class="form-label">Seller Type</label>
          <select class="form-select" id="mType">
            <option value="normal">Normal — users only, no withdrawals</option>
            <option value="super">Super — users+sellers, local withdrawals</option>
            <option value="merchant">Merchant — country only, no withdrawals</option>
            <option value="global">Global — worldwide</option>
          </select>
        </div>
        <div class="mb-3"><label class="form-label">WhatsApp</label><input type="text" class="form-control" id="mWhatsapp" placeholder="+923001234567"></div>
        <div class="mb-3"><label class="form-label">Country</label><input type="text" class="form-control" id="mCountry"></div>
        <div class="mb-3" id="mCoinsWrap" style="display:none"><label class="form-label">Add Stock (optional)</label><input type="number" class="form-control" id="mCoins" value="0"></div>
        <div id="mResult" class="small"></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-primary" id="mSave">Save</button>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="coinsModal" tabindex="-1">
  <div class="modal-dialog modal-sm">
    <div class="modal-content">
      <div class="modal-header"><h5 class="modal-title">Add Seller Stock</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <input type="hidden" id="cSellerId">
        <label class="form-label">Amount</label>
        <input type="number" id="cAmount" class="form-control" min="1" value="1000">
      </div>
      <div class="modal-footer"><button class="btn btn-primary" id="cSave">Add Coins</button></div>
    </div>
  </div>
</div>

<div class="modal fade" id="refundModal" tabindex="-1">
  <div class="modal-dialog modal-sm">
    <div class="modal-content">
      <div class="modal-header"><h5 class="modal-title text-danger">Refund Seller Stock</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <input type="hidden" id="rSellerId">
        <label class="form-label">Amount to Refund</label>
        <input type="number" id="rAmount" class="form-control" min="1" value="1000">
      </div>
      <div class="modal-footer"><button class="btn btn-danger" id="rSave">Refund Coins</button></div>
    </div>
  </div>
</div>

<!-- Screenshot preview -->
<div class="modal fade" id="shotModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header"><h5 class="modal-title">Screenshot Proof</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body text-center"><img id="shotImg" src="" class="img-fluid" alt="proof"></div>
    </div>
  </div>
</div>

<!-- Reset Exchange PIN Modal -->
<div class="modal fade" id="pinModal" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header bg-warning text-dark">
        <h5 class="modal-title"><i class="mdi mdi-lock-reset me-1"></i>Reset Exchange PIN</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div id="pinSellerInfo" class="p-2 mb-3 bg-light rounded small"></div>
        <p class="small text-muted mb-3">
          If a seller forgot their 4-digit Exchange PIN, you can set a new 4-digit PIN directly, or clear it so they can set a new PIN in the app.
        </p>
        <div class="mb-3">
          <label class="form-label fw-bold">New 4-Digit PIN (Optional)</label>
          <input type="text" class="form-control" id="pinNewValue" maxlength="4" placeholder="e.g. 1234 (or leave blank to clear)">
          <small class="text-muted">Enter 4 digits to set immediately, or leave empty to clear the PIN.</small>
        </div>
        <div id="pinResult" class="small mt-2"></div>
      </div>
      <div class="modal-footer d-flex justify-content-between">
        <button type="button" class="btn btn-outline-danger btn-sm" id="btnClearPin">
          <i class="mdi mdi-delete-outline me-1"></i>Clear PIN
        </button>
        <div>
          <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
          <button type="button" class="btn btn-primary btn-sm" id="btnSavePin">
            <i class="mdi mdi-content-save me-1"></i>Save New PIN
          </button>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
(function(){
  const API_BASE = (window.ADMIN_APP_CONFIG && window.ADMIN_APP_CONFIG.apiBaseUrl)
    ? String(window.ADMIN_APP_CONFIG.apiBaseUrl).replace(/\/$/, '')
    : window.location.origin;
  const API = API_BASE + '/coin_seller_api.php';
  const TOKEN = '<CHANGE_ME>';
  let sellerModal, coinsModal, refundModal, sellerHistModal, userHistModal, shotModal, pinModal;
  let currentPinSellerId = 0;
  let currentType = '';

  function headers(json=true){
    const h = { 'Authorization': 'Bearer ' + TOKEN };
    if (json) h['Content-Type'] = 'application/json';
    return h;
  }
  async function api(action, body={}){
    try {
      const res = await fetch(API, {
        method:'POST', headers: headers(true), credentials:'include',
        body: JSON.stringify(Object.assign({action}, body))
      });
      const text = await res.text();
      try { return JSON.parse(text); }
      catch (_) { return { status:'error', message: 'Bad API response ('+res.status+'): '+text.slice(0,180) }; }
    } catch (err) {
      return { status:'error', message: String(err && err.message ? err.message : err) };
    }
  }
  function ensureModal(el){
    if (!el) return { show(){}, hide(){} };
    if (window.bootstrap && bootstrap.Modal) {
      try {
        if (typeof bootstrap.Modal.getOrCreateInstance === 'function') {
          return bootstrap.Modal.getOrCreateInstance(el);
        }
        return new bootstrap.Modal(el);
      } catch (err) { /* fall through */ }
    }
    if (window.jQuery) {
      return {
        show(){ jQuery(el).modal('show'); },
        hide(){ jQuery(el).modal('hide'); }
      };
    }
    return {
      show(){ el.classList.add('show'); el.style.display='block'; },
      hide(){ el.classList.remove('show'); el.style.display='none'; }
    };
  }
  function typeBadge(t){
    const map = {normal:'secondary', super:'warning', global:'success', merchant:'info'};
    return `<span class="badge bg-${map[t]||'secondary'}">${t}</span>`;
  }
  function statusBadge(s){
    return s==='active' ? '<span class="badge bg-success">active</span>' : '<span class="badge bg-danger">suspended</span>';
  }
  function waLink(wa){
    if(!wa) return '—';
    const n = String(wa).replace(/[^\d]/g,'');
    return `<a href="https://wa.me/${n}" target="_blank" rel="noopener">${wa}</a>`;
  }
  function shotBtn(url){
    if(!url) return '—';
    return `<button class="btn btn-sm btn-outline-info" data-shot="${url}">View</button>`;
  }

  async function loadSellers(){
    document.getElementById('apiStatus').textContent = 'Loading…';
    document.getElementById('catLabel').textContent = currentType ? '('+currentType+')' : '(All)';
    const data = await api('list', {
      q: document.getElementById('fSearch').value.trim(),
      country: document.getElementById('fCountry').value.trim(),
      seller_type: currentType,
      seller_status: document.getElementById('fStatus').value
    });
    if(data.status !== 'success'){
      document.getElementById('apiStatus').textContent = data.message || 'Error';
      document.getElementById('sellersBody').innerHTML = `<tr><td colspan="8" class="text-danger">${data.message||'Failed'}</td></tr>`;
      return;
    }
    const st = data.stats || {};
    document.getElementById('stTotal').textContent = st.total||0;
    document.getElementById('stNormal').textContent = st.normal||0;
    document.getElementById('stSuper').textContent = st.super||0;
    if (document.getElementById('stMerchant')) {
      document.getElementById('stMerchant').textContent = st.merchant||0;
    }
    document.getElementById('stGlobal').textContent = st.global||0;
    document.getElementById('stSusp').textContent = st.suspended||0;
    document.getElementById('stStock').textContent = Number(st.total_stock||0).toLocaleString();
    document.getElementById('apiStatus').textContent = (data.sellers||[]).length + ' sellers';

    const rows = (data.sellers||[]).map(s => {
      const isLocked = parseInt(s.diamonds_locked||0,10)===1 || parseInt(s.coins_locked||0,10)===1 || parseInt(s.withdraw_suspended||0,10)===1;
      const suspendBtn = (s.seller_status==='active' && !isLocked)
        ? `<button type="button" class="btn btn-sm btn-outline-warning" data-act="suspend" data-id="${s.id}">Suspend</button>`
        : `<button type="button" class="btn btn-sm btn-outline-success" data-act="activate" data-id="${s.id}">Activate / Unlock</button>`;
      const lockBadges = [
        parseInt(s.diamonds_locked||0,10)===1 ? '<div class="mt-1"><span class="badge bg-danger">Diamonds Locked</span></div>' : '',
        parseInt(s.withdraw_suspended||0,10)===1 ? '<div class="mt-1"><span class="badge bg-dark">Withdraw Suspended</span></div>' : '',
      ].join('');
      const wa = String(s.whatsapp||s.seller_whatsapp||'').replace(/"/g, '&quot;');
      const country = String(s.country||'').replace(/"/g, '&quot;');
      return `<tr data-seller-id="${s.id}">
        <td><a href="#" class="seller-open" data-act="history" data-id="${s.id}">${s.id}</a></td>
        <td>
          <a href="#" class="seller-open text-decoration-none" data-act="history" data-id="${s.id}">
            <div>${s.name||s.username||'—'}</div>
            <div class="small text-muted">@${s.username||''}</div>
          </a>
        </td>
        <td>${s.country||'—'}</td>
        <td>${typeBadge(s.seller_type)}</td>
        <td>${waLink(s.whatsapp||s.seller_whatsapp)}</td>
        <td>${statusBadge(s.seller_status)}${lockBadges}</td>
        <td>${Number(s.merchant_coins||0).toLocaleString()}</td>
        <td class="text-nowrap">
          <button type="button" class="btn btn-sm btn-primary" data-act="history" data-id="${s.id}">History</button>
          <button type="button" class="btn btn-sm btn-outline-primary" data-act="edit" data-id="${s.id}" data-type="${s.seller_type}" data-wa="${wa}" data-country="${country}">Edit</button>
          <button type="button" class="btn btn-sm btn-outline-info" data-act="coins" data-id="${s.id}">Coins</button>
          <button type="button" class="btn btn-sm btn-outline-warning" data-act="refund" data-id="${s.id}">Refund</button>
          <button type="button" class="btn btn-sm btn-outline-secondary" data-act="pin" data-id="${s.id}" data-name="${String(s.name||s.username||s.id).replace(/"/g, '&quot;')}"><i class="mdi mdi-key-variant"></i> PIN</button>
          ${suspendBtn}
          <button type="button" class="btn btn-sm btn-outline-danger" data-act="delete" data-id="${s.id}">Delete</button>
        </td>
      </tr>`;
    }).join('');
    document.getElementById('sellersBody').innerHTML = rows || '<tr><td colspan="8" class="text-muted text-center">No sellers in this category</td></tr>';
  }

  async function openSellerHistory(id){
    const data = await api('seller_history', {seller_id:id, limit:200});
    if(data.status!=='success'){ alert(data.message||'Failed'); return; }
    const s = data.seller||{};
    document.getElementById('sellerHistTitle').textContent = `Seller #${s.id} History — ${s.name||s.username||''}`;
    document.getElementById('sellerHistMeta').innerHTML =
      `${typeBadge(s.seller_type)} · ${s.country||'—'} · WhatsApp: ${waLink(s.whatsapp||s.seller_whatsapp)} · Stock: ${Number(s.merchant_coins||0).toLocaleString()} · Click a user to open their full history`;
    const rows = (data.history||[]).map(h => `<tr>
      <td>${h.date||'—'}</td>
      <td>${h.time||'—'}</td>
      <td><a href="#" data-user="${h.user_id}" class="user-link">${h.user_id} ${h.user_name||h.user_username||''}</a></td>
      <td>${Number(h.amount||0).toLocaleString()}</td>
      <td>${h.transfer_type||''}</td>
      <td>${shotBtn(h.screenshot)}</td>
      <td><button class="btn btn-sm btn-outline-secondary" data-user="${h.user_id}">User hist</button></td>
    </tr>`).join('');
    document.getElementById('sellerHistBody').innerHTML = rows || '<tr><td colspan="7" class="text-muted">No transfers yet</td></tr>';
    sellerHistModal.show();
  }

  async function openUserHistory(uid){
    const data = await api('user_history', {user_id:uid, limit:200});
    if(data.status!=='success'){ alert(data.message||'Failed'); return; }
    const u = data.user||{};
    const t = data.totals||{};
    document.getElementById('userHistTitle').textContent = `User #${u.id} — ${u.name||u.username||''}`;
    document.getElementById('userHistMeta').innerHTML =
      `<div class="alert alert-light border">Country: <b>${u.country||'—'}</b> · Coins from sellers: <b>${t.coins_count||0}</b> (Σ ${Number(t.coins_amount||0).toLocaleString()}) · Withdrawals: <b>${t.withdrawals_count||0}</b></div>`;
    document.getElementById('userCoinsBody').innerHTML = (data.coins_from_sellers||[]).map(h => `<tr>
      <td>${h.date||'—'}</td><td>${h.time||'—'}</td>
      <td>${h.seller_id} ${h.seller_name||h.seller_username||''} ${typeBadge(h.seller_type||'normal')}</td>
      <td>${Number(h.amount||0).toLocaleString()}</td>
      <td>${shotBtn(h.screenshot)}</td>
    </tr>`).join('') || '<tr><td colspan="5" class="text-muted">No seller credits</td></tr>';
    document.getElementById('userWdBody').innerHTML = (data.withdrawals||[]).map(w => `<tr>
      <td>${w.id}</td>
      <td>${w.amount}</td>
      <td>${w.status}</td>
      <td>${w.bank_name||'—'}</td>
      <td>${w.merchant_id||'—'} ${w.seller_name||w.seller_username||''}</td>
      <td>${w.created_at||''}</td>
    </tr>`).join('') || '<tr><td colspan="6" class="text-muted">No withdrawals</td></tr>';
    userHistModal.show();
  }

  document.getElementById('catTabs').addEventListener('click', (e)=>{
    const btn = e.target.closest('[data-type]');
    if(!btn) return;
    document.querySelectorAll('#catTabs .nav-link').forEach(b=>b.classList.remove('active'));
    btn.classList.add('active');
    currentType = btn.dataset.type || '';
    loadSellers();
  });

  document.getElementById('sellersBody').addEventListener('click', async (e)=>{
    const shot = e.target.closest('[data-shot]');
    if(shot){ e.preventDefault(); document.getElementById('shotImg').src = shot.dataset.shot; shotModal.show(); return; }
    const btn = e.target.closest('[data-act]');
    if(!btn || !document.getElementById('sellersBody').contains(btn)) return;
    e.preventDefault();
    const act = btn.dataset.act;
    const id = parseInt(btn.dataset.id,10);
    if(!id){ alert('Missing seller id'); return; }
    try {
      if(act==='history'){ await openSellerHistory(id); }
      else if(act==='edit'){
        document.getElementById('mMode').value = 'update';
        document.getElementById('sellerModalTitle').textContent = 'Edit Coin Seller #'+id;
        document.getElementById('mUserId').value = id;
        document.getElementById('mUserId').readOnly = true;
        document.getElementById('mType').value = btn.dataset.type || 'normal';
        document.getElementById('mWhatsapp').value = btn.dataset.wa || '';
        document.getElementById('mCountry').value = btn.dataset.country || '';
        document.getElementById('mCoinsWrap').style.display = 'none';
        document.getElementById('mResult').textContent = '';
        sellerModal.show();
      } else if(act==='coins'){
        document.getElementById('cSellerId').value = id; coinsModal.show();
      } else if(act==='refund'){
        document.getElementById('rSellerId').value = id; refundModal.show();
      } else if(act==='suspend' || act==='activate'){
        if(!confirm(act+' seller #'+id+'?')) return;
        const r = await api(act, {seller_id:id}); alert(r.message||r.status); loadSellers();
      } else if(act==='delete'){
        if(!confirm('Delete seller #'+id+'?')) return;
        const r = await api('delete', {seller_id:id}); alert(r.message||r.status); loadSellers();
      } else if(act==='pin'){
        currentPinSellerId = id;
        document.getElementById('pinSellerInfo').innerHTML = `<strong>Seller:</strong> ${btn.dataset.name||id} (ID: ${id})`;
        document.getElementById('pinNewValue').value = '';
        document.getElementById('pinResult').innerHTML = '';
        pinModal.show();
      }
    } catch (err) {
      alert('Action failed: ' + (err && err.message ? err.message : err));
    }
  });

  document.getElementById('sellerHistBody').addEventListener('click', (e)=>{
    const shot = e.target.closest('[data-shot]');
    if(shot){ document.getElementById('shotImg').src = shot.dataset.shot; shotModal.show(); return; }
    const u = e.target.closest('[data-user]');
    if(u){ e.preventDefault(); openUserHistory(parseInt(u.dataset.user,10)); }
  });
  document.getElementById('userCoinsBody').addEventListener('click', (e)=>{
    const shot = e.target.closest('[data-shot]');
    if(shot){ document.getElementById('shotImg').src = shot.dataset.shot; shotModal.show(); }
  });

  document.getElementById('btnCreate').addEventListener('click', ()=>{
    document.getElementById('mMode').value = 'create';
    document.getElementById('sellerModalTitle').textContent = 'Create Coin Seller';
    document.getElementById('mUserId').value = '';
    document.getElementById('mUserId').readOnly = false;
    document.getElementById('mType').value = 'normal';
    document.getElementById('mWhatsapp').value = '';
    document.getElementById('mCountry').value = '';
    document.getElementById('mCoins').value = '0';
    document.getElementById('mCoinsWrap').style.display = '';
    document.getElementById('mResult').textContent = '';
    sellerModal.show();
  });

  document.getElementById('mSave').addEventListener('click', async ()=>{
    const mode = document.getElementById('mMode').value;
    const payload = {
      user_id: parseInt(document.getElementById('mUserId').value,10)||0,
      seller_id: parseInt(document.getElementById('mUserId').value,10)||0,
      seller_type: document.getElementById('mType').value,
      whatsapp: document.getElementById('mWhatsapp').value.trim(),
      country: document.getElementById('mCountry').value.trim()
    };
    const r = await api(mode==='create'?'create':'update', payload);
    document.getElementById('mResult').innerHTML = `<span class="text-${r.status==='success'?'success':'danger'}">${r.message||r.status}</span>`;
    if(r.status==='success'){
      const coins = parseFloat(document.getElementById('mCoins').value)||0;
      if(mode==='create' && coins>0) await api('add_coins', {seller_id: payload.user_id, amount: coins, admin_id: 1});
      sellerModal.hide(); loadSellers();
    }
  });

  document.getElementById('cSave').addEventListener('click', async ()=>{
    const r = await api('add_coins', {
      seller_id: parseInt(document.getElementById('cSellerId').value,10),
      amount: parseFloat(document.getElementById('cAmount').value)||0,
      admin_id: 1
    });
    alert(r.message||r.status);
    if(r.status==='success'){ coinsModal.hide(); loadSellers(); }
  });

  document.getElementById('rSave').addEventListener('click', async ()=>{
    const r = await api('refund_coins', {
      seller_id: parseInt(document.getElementById('rSellerId').value,10),
      amount: parseFloat(document.getElementById('rAmount').value)||0,
      admin_id: 1
    });
    alert(r.message||r.status);
    if(r.status==='success'){ refundModal.hide(); loadSellers(); }
  });

  document.getElementById('btnSavePin').addEventListener('click', async ()=>{
    const pin = document.getElementById('pinNewValue').value.trim();
    if(!pin || !/^\d{4}$/.test(pin)){
      document.getElementById('pinResult').innerHTML = '<div class="alert alert-danger py-1">Please enter a valid 4-digit PIN (numbers only).</div>';
      return;
    }
    const r = await api('admin_reset_exchange_pin', {seller_id: currentPinSellerId, new_pin: pin});
    if(r.status==='success'){
      alert(r.message||'PIN updated successfully');
      pinModal.hide();
    } else {
      document.getElementById('pinResult').innerHTML = `<div class="alert alert-danger py-1">${r.message||'Failed'}</div>`;
    }
  });

  document.getElementById('btnClearPin').addEventListener('click', async ()=>{
    if(!confirm('Clear this seller\'s Exchange PIN? They will be able to set a new PIN in the app without entering the old PIN.')) return;
    const r = await api('admin_reset_exchange_pin', {seller_id: currentPinSellerId, new_pin: ''});
    if(r.status==='success'){
      alert(r.message||'PIN cleared successfully');
      pinModal.hide();
    } else {
      document.getElementById('pinResult').innerHTML = `<div class="alert alert-danger py-1">${r.message||'Failed'}</div>`;
    }
  });

  document.getElementById('btnRefresh').addEventListener('click', loadSellers);
  document.getElementById('btnFilter').addEventListener('click', loadSellers);

  function boot(){
    sellerModal = ensureModal(document.getElementById('sellerModal'));
    coinsModal = ensureModal(document.getElementById('coinsModal'));
    refundModal = ensureModal(document.getElementById('refundModal'));
    sellerHistModal = ensureModal(document.getElementById('sellerHistModal'));
    userHistModal = ensureModal(document.getElementById('userHistModal'));
    shotModal = ensureModal(document.getElementById('shotModal'));
    pinModal = ensureModal(document.getElementById('pinModal'));
    loadSellers();
  }
  // foot() loads Bootstrap 5 after this inline script — wait for window load if needed
  function start(){
    if ((window.bootstrap && bootstrap.Modal) || window.jQuery) boot();
    else window.addEventListener('load', boot, { once:true });
  }
  if(document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
})();
</script>
<?php
if (function_exists('foot')) {
    foot();
}
?>
