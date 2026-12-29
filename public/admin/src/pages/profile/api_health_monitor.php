<?php
include_once '../../config.php';
include_once '../../function.php';
require_once __DIR__ . '/../../health_monitor_helper.php';

if (!isset($_SESSION['user_id']) || ($user_role ?? '') !== 'admin') {
    header('Location: ' . BASE_URL . '../login/');
    exit;
}

$force = isset($_GET['force']) && $_GET['force'] === '1';
$isAjax = isset($_GET['ajax']) && $_GET['ajax'] === '1';

if ($isAjax) {
    header('Content-Type: application/json');
    echo json_encode(health_monitor_run($force), JSON_UNESCAPED_UNICODE);
    exit;
}

$data = health_monitor_run(false);
head();
?>
<div class="main-panel">
  <div class="content-wrapper">
    <div class="row">
      <div class="col-12">
        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
          <div>
            <h3 class="mb-1">API Health Monitor</h3>
            <p class="text-muted mb-0">Cached checks — no extra load on the server (2 min TTL)</p>
          </div>
          <div class="d-flex gap-2">
            <button class="btn btn-primary btn-sm" id="btnRefresh">Refresh</button>
            <button class="btn btn-outline-secondary btn-sm" id="btnForce">Force Fresh</button>
          </div>
        </div>

        <div id="statusBanner" class="alert alert-info">Loading…</div>
        <div id="appsContainer"></div>

        <div class="card mt-4">
          <div class="card-body">
            <h5 class="card-title">Deploy Rules (to avoid issues)</h5>
            <ul class="text-muted mb-0">
              <li>Deploy one app at a time</li>
              <li>Confirm everything is green before deploy</li>
              <li>After deploy, run Force Fresh check</li>
              <li>Do not kill WebSocket manually — the watchdog manages it</li>
              <li>Local monitor: <code>tools/api_monitor/START_MONITOR.bat</code></li>
            </ul>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>
<script>
function esc(s){return String(s??'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');}
function render(d){
  const s=d.summary||{total:0,ok:0,fail:0};
  const cls=d.status==='ok'?'alert-success':'alert-danger';
  document.getElementById('statusBanner').className='alert '+cls;
  document.getElementById('statusBanner').innerHTML=
    `<strong>${s.ok}/${s.total} OK</strong> · ${esc(d.checked_at)} · ${d.duration_ms}ms`+
    (d.cached?` · cached ${d.cache_age_sec}s`:' · fresh');

  document.getElementById('appsContainer').innerHTML=(d.apps||[]).map(app=>{
    const badge=app.ok?'<span class="badge bg-success">OK</span>':'<span class="badge bg-danger">FAIL</span>';
    const http=(app.http||[]).map(r=>`<tr><td>${esc(r.label)}</td><td>${r.ok?'✅':'❌'} ${esc(r.method||'GET')} ${r.code||''}</td><td>${r.ms}ms</td><td class="text-muted small">${esc(r.detail)}</td></tr>`).join('');
    const ws=(app.ws||[]).map(r=>`<tr><td>WS :${r.port} ${esc(r.label)}</td><td>${r.ok?'✅ OPEN':'❌'}</td><td>${r.ms}ms</td><td class="text-muted small">${esc(r.detail)}</td></tr>`).join('');
    return `<div class="card mb-3"><div class="card-header d-flex justify-content-between"><span><strong>${esc(app.name)}</strong> <small class="text-muted">${esc(app.host)}</small></span>${badge}</div>
      <div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Check</th><th>Status</th><th>Speed</th><th>Detail</th></tr></thead><tbody>${http}${ws}</tbody></table></div></div>`;
  }).join('');
}
async function load(force){
  const r=await fetch('?ajax=1'+(force?'&force=1':''));
  render(await r.json());
}
document.getElementById('btnRefresh').onclick=()=>load(false);
document.getElementById('btnForce').onclick=()=>load(true);
render(<?php echo json_encode($data, JSON_UNESCAPED_UNICODE); ?>);
</script>
<?php foot(); ?>
