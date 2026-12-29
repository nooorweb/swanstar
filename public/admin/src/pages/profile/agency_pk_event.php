<?php
/**
 * Admin Portal — Agency PK / Agency Activity Event Management
 * Permission: agency_manage (super-admins can edit global config & finalize; country admins are scoped to their country)
 */
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['user_id']) || (int) $_SESSION['user_id'] <= 0) {
    header('Location: ' . BASE_URL . '../login/');
    exit;
}
if (!check_access('agency_manage') && !admin_is_super_admin()) {
    head();
    echo '<div class="alert alert-danger m-4"><i class="mdi mdi-lock"></i> Access denied.</div>';
    foot();
    exit;
}

$isSuperAdmin = admin_is_super_admin();
$adminCountry = admin_get_country();
$lockedCountry = (!$isSuperAdmin && $adminCountry !== '' && strcasecmp($adminCountry, 'Global') !== 0)
    ? $adminCountry : '';
if (empty($_SESSION['agency_pk_csrf_token'])) {
    $_SESSION['agency_pk_csrf_token'] = bin2hex(random_bytes(32));
}
header('Cache-Control: no-store');

head();
?>
<style>
.apk-card { border-radius: 12px; border: 1px solid #e5e7eb; background: #fff; box-shadow: 0 2px 10px rgba(0,0,0,0.04); }
.apk-stat-label { font-size: 11px; text-transform: uppercase; letter-spacing: .04em; color: #6b7280; }
.apk-stat-val { font-size: 1.35rem; font-weight: 700; color: #0f172a; }
.apk-badge-status { font-size: 0.78rem; padding: 4px 10px; border-radius: 999px; font-weight: 600; }
</style>

<div class="container-fluid pb-5">
  <div class="d-flex justify-content-between align-items-start flex-wrap mb-3">
    <div>
      <h2 class="mb-1"><i class="mdi mdi-trophy-award text-warning"></i> Agency PK Event Management</h2>
      <p class="text-muted mb-0">
        Country-isolated agency rankings and reward distribution.
        Scope: <strong><?= $isSuperAdmin ? 'All Countries (Super Admin)' : htmlspecialchars($adminCountry ?: 'Assigned Country') ?></strong>
      </p>
    </div>
    <div class="d-flex gap-2 mt-2">
      <a href="/agency_pk.php" target="_blank" rel="noopener" class="btn btn-outline-primary btn-sm">
        <i class="mdi mdi-open-in-new"></i> Preview H5 Page
      </a>
      <button type="button" class="btn btn-dark btn-sm" id="btnRefreshAll">
        <i class="mdi mdi-refresh"></i> Refresh
      </button>
    </div>
  </div>

  <div id="alertHost"></div>

  <!-- Summary Cards -->
  <div class="row g-3 mb-4">
    <div class="col-md-3 col-6">
      <div class="apk-card p-3 h-100">
        <div class="apk-stat-label">Event Status</div>
        <div class="apk-stat-val mt-1" id="statStatus">—</div>
        <div class="small text-muted" id="statCountdown">—</div>
      </div>
    </div>
    <div class="col-md-3 col-6">
      <div class="apk-card p-3 h-100">
        <div class="apk-stat-label">Qualifying Target</div>
        <div class="apk-stat-val mt-1" id="statTarget">—</div>
        <div class="small text-muted" id="statMetric">—</div>
      </div>
    </div>
    <div class="col-md-3 col-6">
      <div class="apk-card p-3 h-100">
        <div class="apk-stat-label">Event Rewards</div>
        <div class="apk-stat-val mt-1" id="statReward">—</div>
        <div class="small text-muted" id="statWinnerMode">—</div>
      </div>
    </div>
    <div class="col-md-3 col-6">
      <div class="apk-card p-3 h-100">
        <div class="apk-stat-label">Reward Claims</div>
        <div class="apk-stat-val mt-1" id="statClaims">0</div>
        <div class="small text-muted" id="statFrozenAt">Live tracking</div>
      </div>
    </div>
  </div>

  <?php if ($isSuperAdmin): ?>
  <!-- Event Configuration Card -->
  <div class="apk-card mb-4">
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap py-3 px-4 border-bottom">
      <strong><i class="mdi mdi-cog-outline me-1"></i> Event Configuration <small class="text-muted">(locked after finalization)</small></strong>
      <button type="button" class="btn btn-warning btn-sm fw-semibold" id="btnFinalizeNow">
        <i class="mdi mdi-lock-check"></i> Finalize &amp; Freeze Standings Now
      </button>
    </div>
    <div class="p-4">
      <form id="configForm" class="row g-3">
        <div class="col-md-3">
          <label class="form-label">Start Date/Time (Local TZ)</label>
          <input type="text" class="form-control form-control-sm" id="cfgStartLocal" required placeholder="2026-11-26 00:00:00">
        </div>
        <div class="col-md-3">
          <label class="form-label">End Date/Time (Local TZ, optional)</label>
          <input type="text" class="form-control form-control-sm" id="cfgEndLocal" placeholder="Leave blank for no end date">
        </div>
        <div class="col-md-2">
          <label class="form-label">Timezone</label>
          <input type="text" class="form-control form-control-sm" id="cfgTimezone" required value="Asia/Karachi">
        </div>
        <div class="col-md-2">
          <label class="form-label">Ranking Metric</label>
          <select class="form-select form-select-sm" id="cfgMetric">
            <option value="agency_earnings">Agency Work (Diamonds)</option>
            <option value="coin_sales">Coin Sales (Transfers)</option>
          </select>
        </div>
        <div class="col-md-2">
          <label class="form-label">Winner Rule</label>
          <select class="form-select form-select-sm" id="cfgRewardMode">
            <option value="top_qualifying_only">#1 Qualifying Only</option>
            <option value="all_qualifying">All Qualifying Agencies</option>
          </select>
        </div>
        <div class="col-md-2">
          <label class="form-label">Target ($ USD)</label>
          <input type="number" step="0.01" class="form-control form-control-sm" id="cfgTargetUsd" min="0.01" required>
        </div>
        <div class="col-md-2">
          <label class="form-label">Coins / $1 USD</label>
          <input type="number" step="0.01" class="form-control form-control-sm" id="cfgCoinsPerUsd" min="0.01" required>
        </div>
        <div class="col-md-2">
          <label class="form-label">Reward Coins</label>
          <input type="number" step="0.01" class="form-control form-control-sm" id="cfgRewardCoins" min="0" required>
        </div>
        <div class="col-md-3">
          <label class="form-label">Physical Reward</label>
          <input type="text" class="form-control form-control-sm" id="cfgRewardItem" maxlength="120" required>
        </div>
        <div class="col-md-3 d-flex align-items-end gap-2">
          <div class="form-check me-2"><input class="form-check-input" type="checkbox" id="cfgActive"><label class="form-check-label small" for="cfgActive">Active</label></div>
          <button type="submit" class="btn btn-primary btn-sm px-3">Save Config</button>
        </div>
      </form>
    </div>
  </div>
  <?php endif; ?>

  <!-- Country Leaderboard Inspector -->
  <div class="apk-card mb-4">
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap py-3 px-4 border-bottom">
      <strong><i class="mdi mdi-podium-gold me-1"></i> Country Leaderboard</strong>
      <div class="d-flex align-items-center gap-2">
        <label class="small text-muted mb-0">Country:</label>
        <select id="countrySelect" class="form-select form-select-sm" style="width: 170px;" <?= $lockedCountry !== '' ? 'disabled' : '' ?>></select>
      </div>
    </div>
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead class="table-dark">
          <tr>
            <th>Rank</th>
            <th>Agency</th>
            <th>Code</th>
            <th>Owner ID</th>
            <th class="text-end">Eligible Coins</th>
            <th class="text-end">USD Value</th>
            <th id="qualifyingHeading">Qualifying</th>
            <th>Reward Eligible</th>
          </tr>
        </thead>
        <tbody id="rankingsBody">
          <tr><td colspan="8" class="text-center text-muted py-4">Loading...</td></tr>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Reward Claims & Fulfillment (Separated Approval & Payout) -->
  <div class="apk-card">
    <div class="card-header bg-white py-3 px-4 border-bottom">
      <strong><i class="mdi mdi-gift-outline me-1"></i> Reward Eligibility, Approval &amp; Distribution Ledger</strong>
      <div class="small text-muted">Eligibility is separated from Admin Approval and Coin/iPhone Fulfillment. Duplicate payouts are blocked atomically.</div>
    </div>
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th>Claim #</th>
            <th>Country</th>
            <th>Agency</th>
            <th>Owner</th>
            <th>Rank</th>
            <th class="text-end">Eligible Coins</th>
            <th>Claim Status</th>
            <th id="physicalRewardHeading">Physical Reward</th>
            <th>Coin Tx ID</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody id="claimsBody">
          <tr><td colspan="10" class="text-center text-muted py-4">Loading...</td></tr>
        </tbody>
      </table>
    </div>
  </div>
</div>

<script>
(function () {
  const API = '/agency_pk_api.php';
  const IS_SUPER = <?= $isSuperAdmin ? 'true' : 'false' ?>;
  const CSRF = <?= json_encode($_SESSION['agency_pk_csrf_token'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  let currentEvent = {};
  let overviewRequest = 0;
  let mutationInProgress = false;
  const el = id => document.getElementById(id);
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  function fmtExact(value) {
    const raw = String(value ?? '0');
    if (!/^[+-]?\d+(?:\.\d+)?$/.test(raw)) return '--';
    const parts = raw.split('.');
    return parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, ',') + (parts[1] ? '.' + parts[1] : '');
  }

  function showAlert(msg, type) {
    el('alertHost').innerHTML = `<div class="alert alert-${type}" role="alert">${esc(msg)}</div>`;
  }

  function badgeForStatus(status) {
    const styles = {eligible:'bg-warning text-dark', approved:'bg-info text-dark', fulfilled:'bg-success text-white', rejected:'bg-danger text-white'};
    return `<span class="apk-badge-status ${styles[status] || 'bg-secondary text-white'}">${esc(status)}</span>`;
  }

  async function request(body) {
    const options = {credentials:'same-origin', cache:'no-store', headers:{'Accept':'application/json'}};
    let url = API;
    if (body.action === 'admin_overview') {
      url += '?' + new URLSearchParams(body).toString();
    } else {
      options.method = 'POST';
      options.headers['Content-Type'] = 'application/json';
      options.headers['X-Agency-PK-CSRF'] = CSRF;
      options.body = JSON.stringify(body);
    }
    const response = await fetch(url, options);
    let data;
    try { data = await response.json(); }
    catch (_) { throw new Error('The server returned an unexpected response. Refresh and try again.'); }
    if (!response.ok || !data || !data.success) throw new Error(data?.message || 'Request failed. Please try again.');
    return data;
  }

  async function loadOverview() {
    const requestId = ++overviewRequest;
    try {
      const data = await request({action:'admin_overview', country:el('countrySelect').value || ''});
      if (requestId !== overviewRequest) return;
      const ev = currentEvent = data.event || {};
      el('statStatus').textContent = (ev.status || '').toUpperCase() + (ev.is_frozen ? ' (FROZEN)' : '');
      el('statCountdown').textContent = ev.is_ongoing
        ? `Started ${ev.start_at_local} ${ev.timezone} (no end date)`
        : ev.is_ended
        ? `Ended (${ev.end_at_local} ${ev.timezone})`
        : `${Math.floor((ev.seconds_remaining || 0) / 86400)}d remaining (Deadline: ${ev.end_at_local} ${ev.timezone})`;
      el('statTarget').textContent = `$${fmtExact(ev.target_usd_raw ?? ev.target_usd)} (${fmtExact(ev.target_coins_raw ?? ev.target_coins)})`;
      el('statMetric').textContent = `Metric: ${ev.ranking_metric} / Rate: ${fmtExact(ev.coins_per_usd_raw ?? ev.coins_per_usd)}/$1`;
      el('statReward').textContent = `${ev.reward_item_name || 'iPhone 17'} + ${fmtExact(ev.reward_coins_raw ?? ev.reward_coins)} Coins`;
      el('statWinnerMode').textContent = `Winner rule: ${ev.reward_mode}`;
      el('statClaims').textContent = String((data.claims || []).length);
      el('statFrozenAt').textContent = ev.finalized_at_utc ? `Frozen UTC: ${ev.finalized_at_utc}` : 'Live calculation';
      el('qualifyingHeading').textContent = `Qualifying ($${fmtExact(ev.target_usd_raw ?? ev.target_usd)})`;
      el('physicalRewardHeading').textContent = ev.reward_item_name || 'Physical Reward';
      if (IS_SUPER && el('cfgStartLocal')) {
        const fields = {cfgStartLocal:'start_at_local', cfgEndLocal:'end_at_local', cfgTimezone:'timezone', cfgMetric:'ranking_metric', cfgRewardMode:'reward_mode', cfgTargetUsd:'target_usd', cfgCoinsPerUsd:'coins_per_usd', cfgRewardCoins:'reward_coins', cfgRewardItem:'reward_item_name'};
        Object.entries(fields).forEach(([id,key]) => { el(id).value = ev[key + '_raw'] ?? ev[key] ?? ''; });
        el('cfgActive').checked = !!ev.is_active;
        el('configForm').querySelectorAll('input, select, button').forEach(field => { field.disabled = !!ev.is_frozen; });
        el('btnFinalizeNow').disabled = !!ev.is_frozen || !!ev.is_ongoing;
      }
      const countries = Array.isArray(data.countries) && data.countries.length ? data.countries : [data.selected_country || 'PK'];
      if (data.selected_country && !countries.includes(data.selected_country)) countries.push(data.selected_country);
      el('countrySelect').innerHTML = countries.map(c => `<option value="${esc(c)}" ${c === data.selected_country ? 'selected' : ''}>${esc(c)}</option>`).join('');
      const ranks = data.rankings || [];
      el('rankingsBody').innerHTML = ranks.length ? ranks.map(r => `<tr>
        <td><strong>#${esc(r.rank)}</strong></td><td>${esc(r.agency_name)}</td><td><code>${esc(r.agency_code || '-')}</code></td>
        <td>${esc(r.owner_unique_id || r.owner_user_id)}</td><td class="text-end">${fmtExact(r.eligible_coins_raw ?? r.eligible_coins)} <small class="text-muted">(${esc(r.eligible_coins_formatted)})</small></td>
        <td class="text-end">$${Number(r.eligible_usd || 0).toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2})}</td>
        <td><span class="badge ${r.qualified ? 'bg-success' : 'bg-secondary'}">${r.qualified ? 'Qualified' : 'Below Target'}</span></td>
        <td>${r.reward_eligible ? '<span class="badge bg-warning text-dark">Winner Eligible</span>' : '&mdash;'}</td></tr>`).join('')
        : `<tr><td colspan="8" class="text-center text-muted py-4">No agencies found for ${esc(data.selected_country)}.</td></tr>`;
      const claims = data.claims || [];
      el('claimsBody').innerHTML = claims.length ? claims.map(c => {
        const id = Number(c.id);
        if (!Number.isSafeInteger(id) || id <= 0) return '';
        const buttons = [];
        const button = (action,label,style) => `<button type="button" class="btn btn-sm ${style}" data-claim-id="${id}" data-action="${action}">${esc(label)}</button>`;
        if (c.status === 'eligible') buttons.push(button('approve','Approve','btn-info'));
        if (c.status === 'approved') buttons.push(button('fulfill',`Fulfill ${fmtExact(ev.reward_coins_raw ?? ev.reward_coins)} Coins`,'btn-success'));
        if ((c.status === 'eligible' || c.status === 'approved') && c.physical_reward_status !== 'delivered') buttons.push(button('reject','Reject','btn-outline-danger'));
        if ((c.status === 'approved' || c.status === 'fulfilled') && c.physical_reward_status !== 'delivered') buttons.push(button('mark_delivered',`Mark ${ev.reward_item_name || 'Reward'} Delivered`,'btn-outline-dark'));
        return `<tr><td>#${id}</td><td>${esc(c.country_code)}</td><td>${esc(c.agency_name || ('Agency #' + c.agency_id))}</td>
          <td>${esc(c.owner_name || c.owner_user_id)}</td><td>#${esc(c.rank_position)}</td><td class="text-end">${fmtExact(c.eligible_coins_raw ?? c.eligible_coins)}</td>
          <td>${badgeForStatus(c.status)}</td><td><span class="badge bg-light text-dark border">${esc(c.physical_reward_status)}</span></td>
          <td>${c.coin_transaction_id ? '#' + esc(c.coin_transaction_id) : '&mdash;'}</td><td class="d-flex gap-1 flex-wrap">${buttons.join('') || '<span class="text-muted small">Completed</span>'}</td></tr>`;
      }).join('') : '<tr><td colspan="10" class="text-center text-muted py-4">No reward claims yet. Claims are generated when standings freeze.</td></tr>';
    } catch (error) {
      if (requestId === overviewRequest) {
        showAlert(error.message, 'danger');
        el('rankingsBody').innerHTML = '<tr><td colspan="8" class="text-center text-muted py-4">Unable to load rankings. Use Refresh to retry.</td></tr>';
        el('claimsBody').innerHTML = '<tr><td colspan="10" class="text-center text-muted py-4">Unable to load claims.</td></tr>';
      }
    }
  }

  async function mutate(body) {
    if (mutationInProgress) return;
    mutationInProgress = true;
    const buttons = Array.from(document.querySelectorAll('button'));
    const states = buttons.map(button => button.disabled);
    buttons.forEach(button => { button.disabled = true; });
    try {
      const data = await request(body);
      showAlert(data.message || 'Updated', 'success');
      await loadOverview();
    } catch (error) { showAlert(error.message, 'danger'); }
    finally {
      buttons.forEach((button,i) => { button.disabled = states[i]; });
      if (el('btnFinalizeNow')) el('btnFinalizeNow').disabled = !!currentEvent.is_frozen;
      if (el('configForm')) el('configForm').querySelectorAll('input, select, button').forEach(field => { field.disabled = !!currentEvent.is_frozen; });
      mutationInProgress = false;
    }
  }

  el('claimsBody').addEventListener('click', event => {
    const button = event.target.closest('button[data-claim-id]');
    if (!button || mutationInProgress) return;
    const id = Number(button.dataset.claimId), action = button.dataset.action;
    if (confirm(`${button.textContent} for Claim #${id}?`)) mutate({action:'admin_claim_action', claim_id:id, claim_action:action});
  });
  if (IS_SUPER) {
    el('configForm').addEventListener('submit', event => {
      event.preventDefault();
      mutate({action:'admin_update_config', start_at_local:el('cfgStartLocal').value.trim(), end_at_local:el('cfgEndLocal').value.trim(), timezone:el('cfgTimezone').value.trim(),
        ranking_metric:el('cfgMetric').value, reward_mode:el('cfgRewardMode').value, target_usd:el('cfgTargetUsd').value,
        coins_per_usd:el('cfgCoinsPerUsd').value, reward_coins:el('cfgRewardCoins').value, reward_item_name:el('cfgRewardItem').value.trim(),
        is_active:el('cfgActive').checked ? 1 : 0});
    });
    el('btnFinalizeNow').addEventListener('click', () => {
      if (confirm('Freeze standings across all countries and generate reward claims now? This ends live ranking for the event.')) mutate({action:'admin_finalize_event'});
    });
  }
  el('countrySelect').addEventListener('change', loadOverview);
  el('btnRefreshAll').addEventListener('click', loadOverview);
  loadOverview();
})();
</script>

<?php foot(); ?>
