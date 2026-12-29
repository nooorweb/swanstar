<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: ' . BASE_URL);
    exit;
}

head();
$publicFormUrl = admin_staff_form_url();
$apiBase = admin_site_origin();
?>

<h1 class="mb-3"><i class="mdi mdi-file-document-box-check"></i> Staff Applications</h1>
<p class="text-muted mb-4">Super Admin only — review ID photos and approve or reject staff requests.</p>

<div class="alert alert-info d-flex flex-wrap align-items-center justify-content-between gap-2">
    <div>
        <strong>Public form link:</strong>
        <a href="<?php echo htmlspecialchars($publicFormUrl); ?>" target="_blank" rel="noopener"><?php echo htmlspecialchars($publicFormUrl); ?></a>
    </div>
    <button class="btn btn-sm btn-outline-primary" type="button" onclick="copyFormLink()">Copy link</button>
</div>

<div class="row mb-3" id="countCards">
    <div class="col-md-3 col-6 mb-2"><div class="card text-center p-3 border-warning"><div class="text-muted small">Pending</div><h4 class="mb-0" id="cntPending">0</h4></div></div>
    <div class="col-md-3 col-6 mb-2"><div class="card text-center p-3 border-success"><div class="text-muted small">Approved</div><h4 class="mb-0" id="cntApproved">0</h4></div></div>
    <div class="col-md-3 col-6 mb-2"><div class="card text-center p-3 border-danger"><div class="text-muted small">Rejected</div><h4 class="mb-0" id="cntRejected">0</h4></div></div>
    <div class="col-md-3 col-6 mb-2"><div class="card text-center p-3"><div class="text-muted small">Total</div><h4 class="mb-0" id="cntTotal">0</h4></div></div>
</div>

<div class="card shadow-sm mb-3">
    <div class="card-body d-flex flex-wrap gap-2 align-items-center">
        <label class="mb-0 me-2"><strong>Filter:</strong></label>
        <select class="form-control form-control-sm" style="max-width:180px" id="statusFilter">
            <option value="all">All</option>
            <option value="pending" selected>Pending</option>
            <option value="approved">Approved</option>
            <option value="rejected">Rejected</option>
        </select>
        <button class="btn btn-sm btn-dark" id="refreshBtn"><i class="mdi mdi-refresh"></i> Refresh</button>
    </div>
</div>

<div class="card shadow-sm">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead class="table-dark">
                    <tr>
                        <th>#</th>
                        <th>Name</th>
                        <th>User ID</th>
                        <th>Country</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th>Submitted</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody id="appsBody">
                    <tr><td colspan="8" class="text-center p-4 text-muted">Loading...</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Detail modal -->
<div class="modal fade" id="detailModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title">Application Details</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="detailBody"></div>
            <div class="modal-footer" id="detailFooter"></div>
        </div>
    </div>
</div>

<script>
const API = '<?php echo htmlspecialchars($apiBase); ?>/admin_staff_applications_api.php';
let currentApp = null;

function copyFormLink() {
    const url = '<?php echo htmlspecialchars($publicFormUrl); ?>';
    navigator.clipboard.writeText(url).then(() => alert('Link copied!')).catch(() => prompt('Copy link:', url));
}

function badgeStatus(s) {
    const m = { pending: 'warning', approved: 'success', rejected: 'danger' };
    return `<span class="badge bg-${m[s] || 'secondary'}">${s}</span>`;
}

function loadApps() {
    const status = document.getElementById('statusFilter').value;
    const body = document.getElementById('appsBody');
    body.innerHTML = '<tr><td colspan="8" class="text-center p-4"><span class="spinner-border spinner-border-sm"></span></td></tr>';

    fetch(`${API}?action=list&status=${encodeURIComponent(status)}`, { credentials: 'same-origin' })
        .then(r => r.json())
        .then(data => {
            if (data.status !== 'success') throw new Error(data.message || 'Failed');
            const c = data.data.counts || {};
            document.getElementById('cntPending').textContent = c.pending || 0;
            document.getElementById('cntApproved').textContent = c.approved || 0;
            document.getElementById('cntRejected').textContent = c.rejected || 0;
            document.getElementById('cntTotal').textContent = c.total || 0;

            const apps = data.data.applications || [];
            if (!apps.length) {
                body.innerHTML = '<tr><td colspan="8" class="text-center p-4 text-muted">No applications found.</td></tr>';
                return;
            }
            body.innerHTML = apps.map(a => `
                <tr>
                    <td>${a.id}</td>
                    <td>${escapeHtml(a.applicant_name)}</td>
                    <td>${escapeHtml(a.app_user_id)}</td>
                    <td>${escapeHtml(a.country)}</td>
                    <td>${escapeHtml(a.role_label)}</td>
                    <td>${badgeStatus(a.status)}</td>
                    <td><small>${formatDate(a.created_at)}</small></td>
                    <td><button class="btn btn-sm btn-outline-primary" onclick="viewApp(${a.id})">View</button></td>
                </tr>
            `).join('');
        })
        .catch(err => {
            body.innerHTML = `<tr><td colspan="8" class="text-center text-danger p-4">${escapeHtml(err.message)}</td></tr>`;
        });
}

function escapeHtml(t) {
    const d = document.createElement('div');
    d.textContent = t == null ? '' : String(t);
    return d.innerHTML;
}

function formatDate(s) {
    if (!s) return '—';
    try { return new Date(s).toLocaleString(); } catch (e) { return s; }
}

function viewApp(id) {
    fetch(`${API}?action=get&id=${id}`, { credentials: 'same-origin' })
        .then(r => r.json())
        .then(data => {
            if (data.status !== 'success') throw new Error(data.message);
            const app = data.data;
            currentApp = app;
    const img = (url, label) => url
        ? `<div class="col-md-4 mb-3"><div class="small text-muted mb-1">${label}</div><a href="${url}" target="_blank"><img src="${url}" class="img-fluid rounded border" alt="${label}"></a></div>`
        : '';

    document.getElementById('detailBody').innerHTML = `
        <div class="row mb-3">
            <div class="col-md-6"><strong>Name:</strong> ${escapeHtml(app.applicant_name)}</div>
            <div class="col-md-6"><strong>User ID:</strong> ${escapeHtml(app.app_user_id)}</div>
            <div class="col-md-6 mt-2"><strong>Email:</strong> ${escapeHtml(app.applicant_email || '')}</div>
            <div class="col-md-6 mt-2"><strong>Country:</strong> ${escapeHtml(app.country)}</div>
            <div class="col-md-6 mt-2"><strong>WhatsApp:</strong> ${escapeHtml(app.whatsapp)}</div>
            <div class="col-md-6 mt-2"><strong>Role:</strong> ${escapeHtml(app.role_label)}</div>
            <div class="col-md-6 mt-2"><strong>Status:</strong> ${badgeStatus(app.status)}</div>
            ${app.form_issue_details ? `<div class="col-12 mt-2"><strong>Issue reported:</strong> ${escapeHtml(app.form_issue_details)}</div>` : ''}
        </div>
        <h6>Verification Photos</h6>
        <div class="row">${img(app.id_front_url, 'ID Front')}${img(app.id_back_url, 'ID Back')}${img(app.photo_verification_url, 'Photo Verification')}</div>
        ${app.review_note ? `<div class="alert alert-secondary mt-3"><strong>Review note:</strong> ${escapeHtml(app.review_note)}</div>` : ''}
    `;

    const footer = document.getElementById('detailFooter');
    if (app.status === 'pending') {
        footer.innerHTML = `
            <input type="text" class="form-control form-control-sm me-2" id="reviewNote" placeholder="Optional note" style="max-width:240px">
            <button class="btn btn-success" onclick="reviewApp('approved')">Approve</button>
            <button class="btn btn-danger" onclick="reviewApp('rejected')">Reject</button>
        `;
    } else {
        footer.innerHTML = `<span class="text-muted">Reviewed ${app.reviewed_at ? formatDate(app.reviewed_at) : ''}</span>`;
    }

    new bootstrap.Modal(document.getElementById('detailModal')).show();
        })
        .catch(err => alert(err.message));
}

function reviewApp(decision) {
    if (!currentApp) return;
    const note = document.getElementById('reviewNote')?.value || '';
    fetch(API, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'review', id: currentApp.id, decision, review_note: note })
    })
    .then(r => r.json())
    .then(data => {
        if (data.status !== 'success') throw new Error(data.message || 'Review failed');
        bootstrap.Modal.getInstance(document.getElementById('detailModal'))?.hide();
        loadApps();
        alert(data.message || ('Application ' + decision));
    })
    .catch(err => alert(err && err.message ? err.message : 'Review failed'));
}

document.getElementById('statusFilter').addEventListener('change', loadApps);
document.getElementById('refreshBtn').addEventListener('click', loadApps);
loadApps();
</script>

<?php foot(); ?>
