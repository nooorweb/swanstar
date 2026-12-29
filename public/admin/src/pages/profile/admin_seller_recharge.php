<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

head();
?>

<div class="container-fluid">
  <div class="d-flex justify-content-between align-items-start flex-wrap mb-3">
    <div>
      <h2 class="mb-1"><i class="mdi mdi-cash-plus"></i> Admin Seller Recharge</h2>
      <p class="text-muted mb-0">Coins admin sent to sellers as stock. Rate: 1,000,000 coins = $1. Grouped by country.</p>
    </div>
    <button type="button" class="btn btn-outline-secondary btn-sm" id="btnRefresh"><i class="fas fa-sync-alt"></i> Refresh</button>
  </div>

  <div class="card mb-3">
    <div class="card-body">
      <form class="row g-2 align-items-end" id="filterForm">
        <div class="col-md-4">
          <label class="form-label">Country</label>
          <select id="fCountry" class="form-select">
            <option value="">All countries</option>
          </select>
        </div>
        <div class="col-md-2">
          <button type="submit" class="btn btn-primary w-100">Load</button>
        </div>
      </form>
    </div>
  </div>

  <div class="row g-3 mb-3">
    <div class="col-md-4">
      <div class="card border-primary">
        <div class="card-body py-3">
          <div class="text-muted small">Admin → Seller (coins)</div>
          <div class="fs-3" id="stCoins">0</div>
          <div class="small text-muted" id="stRate">1,000,000 coins = $1</div>
        </div>
      </div>
    </div>
    <div class="col-md-4">
      <div class="card border-success">
        <div class="card-body py-3">
          <div class="text-muted small">Admin → Seller (USD)</div>
          <div class="fs-3" id="stUsd">$0</div>
        </div>
      </div>
    </div>
  </div>

  <div class="card mb-4">
    <div class="card-header">By country</div>
    <div class="card-body table-responsive p-0">
      <table class="table table-hover mb-0">
        <thead class="thead-light">
          <tr>
            <th>Country</th>
            <th>Admin recharge (coins)</th>
            <th>USD</th>
            <th>Transfers</th>
          </tr>
        </thead>
        <tbody id="countryBody">
          <tr><td colspan="4" class="text-center text-muted py-4">Loading…</td></tr>
        </tbody>
      </table>
    </div>
  </div>

  <div class="card mb-4">
    <div class="card-header">By seller</div>
    <div class="card-body table-responsive p-0">
      <table class="table table-hover mb-0">
        <thead class="thead-light">
          <tr>
            <th>Seller ID</th>
            <th>Name</th>
            <th>Country</th>
            <th>Admin recharge (coins)</th>
            <th>USD</th>
            <th>Transfers</th>
          </tr>
        </thead>
        <tbody id="sellerBody">
          <tr><td colspan="6" class="text-center text-muted py-4">Loading…</td></tr>
        </tbody>
      </table>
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

  function moneyUsd(n){
    return '$' + Number(n||0).toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 4});
  }
  function esc(v){
    return String(v ?? '').replace(/[&<>"']/g, function(c){
      return ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]);
    });
  }

  function fillCountryDropdown(options){
    const sel = document.getElementById('fCountry');
    const current = sel.value;
    const names = Array.isArray(options) ? options.filter(Boolean) : [];
    sel.innerHTML = '<option value="">All countries</option>';
    names.forEach(function(name){
      const opt = document.createElement('option');
      opt.value = name;
      opt.textContent = name;
      sel.appendChild(opt);
    });
    if (current && names.indexOf(current) !== -1) {
      sel.value = current;
    }
  }

  async function load(){
    const country = document.getElementById('fCountry').value.trim();
    document.getElementById('countryBody').innerHTML = '<tr><td colspan="4" class="text-center text-muted py-4">Loading…</td></tr>';
    document.getElementById('sellerBody').innerHTML = '<tr><td colspan="6" class="text-center text-muted py-4">Loading…</td></tr>';
    const res = await fetch(API, {
      method: 'POST',
      credentials: 'include',
      headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + TOKEN },
      body: JSON.stringify({ action: 'admin_recharge_by_country', country: country })
    });
    const text = await res.text();
    let data;
    try { data = JSON.parse(text); }
    catch (_) { data = { status: 'error', message: text.slice(0, 180) }; }

    if (data.status !== 'success') {
      const msg = esc(data.message || 'Failed');
      document.getElementById('countryBody').innerHTML = '<tr><td colspan="4" class="text-danger text-center">' + msg + '</td></tr>';
      document.getElementById('sellerBody').innerHTML = '<tr><td colspan="6" class="text-danger text-center">' + msg + '</td></tr>';
      return;
    }

    document.getElementById('stCoins').textContent = Number(data.total_coins||0).toLocaleString();
    document.getElementById('stUsd').textContent = moneyUsd(data.total_usd);
    if (data.rate && data.rate.label) {
      document.getElementById('stRate').textContent = data.rate.label;
    }
    fillCountryDropdown(data.country_options && data.country_options.length ? data.country_options : (data.countries||[]).map(function(c){ return c.country; }));

    const cRows = (data.countries || []).map(function(c){
      return '<tr>' +
        '<td>' + esc(c.country || 'Unknown') + '</td>' +
        '<td>' + Number(c.coins||0).toLocaleString() + '</td>' +
        '<td>' + moneyUsd(c.usd) + '</td>' +
        '<td>' + Number(c.tx_count||0).toLocaleString() + '</td>' +
        '</tr>';
    }).join('');
    document.getElementById('countryBody').innerHTML = cRows || '<tr><td colspan="4" class="text-center text-muted py-4">No admin recharge recorded yet.</td></tr>';

    const sRows = (data.sellers || []).map(function(s){
      const name = s.name || s.username || '—';
      return '<tr>' +
        '<td>' + Number(s.id||0) + '</td>' +
        '<td>' + esc(name) + '<div class="small text-muted">@' + esc(s.username||'') + '</div></td>' +
        '<td>' + esc(s.country || 'Unknown') + '</td>' +
        '<td>' + Number(s.coins||0).toLocaleString() + '</td>' +
        '<td>' + moneyUsd(s.usd) + '</td>' +
        '<td>' + Number(s.tx_count||0).toLocaleString() + '</td>' +
        '</tr>';
    }).join('');
    document.getElementById('sellerBody').innerHTML = sRows || '<tr><td colspan="6" class="text-center text-muted py-4">No admin recharge recorded yet.</td></tr>';
  }

  document.getElementById('filterForm').addEventListener('submit', function(e){
    e.preventDefault();
    load();
  });
  document.getElementById('fCountry').addEventListener('change', load);
  document.getElementById('btnRefresh').addEventListener('click', load);
  load();
})();
</script>

<?php foot(); ?>
