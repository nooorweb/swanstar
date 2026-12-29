<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

head();

$hasWithdrawAccess = check_access('withdraw_user');
$apiBase = function_exists('admin_portal_api_base_url') ? admin_portal_api_base_url() : admin_api_base_url();
$currentAdminId = (int) ($_SESSION['user_id'] ?? 0);
?>

<?php if (!$hasWithdrawAccess): ?>
<div class="alert alert-danger"><i class="mdi mdi-lock"></i> You do not have permission to access User Withdrawal Requests.</div>
<?php else: ?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="mb-0">User Withdrawal Requests</h1>
    <a href="<?php echo htmlspecialchars(BASE_URL . 'pages/profile/withdrawals.php'); ?>" class="btn btn-outline-success btn-sm">
        <i class="mdi mdi-tune me-1"></i> Withdrawal Settings
    </a>
</div>

<div class="card shadow-sm">
    <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center">
        <h5 class="mb-0"><i class="mdi mdi-cash-multiple me-2"></i>User Withdrawal Requests</h5>
        <div>
            <select class="form-select form-select-sm d-inline-block w-auto" id="filterStatus">
                <option value="all">All</option>
                <option value="pending" selected>Review (Pending)</option>
                <option value="approved">Approved</option>
                <option value="rejected">Rejected</option>
                <option value="expired">Expired</option>
            </select>
            <button class="btn btn-light btn-sm ms-2" id="refreshRequestsBtn">
                <i class="mdi mdi-refresh"></i> Refresh
            </button>
        </div>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-striped table-hover">
                <thead class="table-dark">
                    <tr>
                        <th>ID</th>
                        <th>User</th>
                        <th>Amount</th>
                        <th>Account name</th>
                        <th>Account details</th>
                        <th>Reseller</th>
                        <th>Status</th>
                        <th>Payment Proof</th>
                        <th>Date</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="withdrawalRequestsTableBody">
                    <tr><td colspan="10" class="text-center">Loading withdrawal requests...</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="withdrawalActionModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header" id="withdrawalActionModalHeader">
                <h5 class="modal-title" id="withdrawalActionModalTitle">Process Withdrawal</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="withdrawalActionInfo" class="mb-3 p-3 bg-light rounded"></div>
                <form id="withdrawalActionForm">
                    <input type="hidden" id="actionRequestId" name="request_id">
                    <input type="hidden" id="actionStatus" name="status">
                    <input type="hidden" name="admin_id" value="<?php echo $currentAdminId; ?>">
                    <div class="mb-3">
                        <label class="form-label"><strong>Admin Notes</strong></label>
                        <textarea class="form-control" id="actionNotes" name="admin_notes" rows="2" placeholder="Optional notes..."></textarea>
                    </div>
                    <div class="mb-3" id="txHashContainer">
                        <label class="form-label"><strong>Blockchain Transaction ID / Hash (TxID)</strong> <small class="text-muted">(For crypto payouts)</small></label>
                        <input type="text" class="form-control font-monospace" id="actionTxHash" name="tx_hash" placeholder="e.g. TRC20 / BEP20 Tx Hash...">
                    </div>
                </form>
                <div id="withdrawalActionResult" class="mt-3" style="display:none;"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" id="confirmRejectBtn">
                    <i class="mdi mdi-close me-1"></i> Reject
                </button>
                <button type="button" class="btn btn-success" id="confirmApproveBtn">
                    <i class="mdi mdi-check me-1"></i> Approve
                </button>
            </div>
        </div>
    </div>
</div>

<style>
.card { border: none; box-shadow: 0 0.125rem 0.25rem rgba(0,0,0,0.075); }
.table td { vertical-align: middle; }
</style>

<script>
const API_BASE = <?php echo json_encode(rtrim($apiBase, '/')); ?>;
const AUTH_TOKEN = '<CHANGE_ME>';
const ADMIN_ID = <?php echo $currentAdminId; ?>;

function userLabel(req) {
    const name = (req.user_name && req.user_name !== 'null') ? req.user_name : '';
    const username = (req.username && req.username !== 'null') ? req.username : '';
    return name || username || ('User ' + (req.user_id || ''));
}

function statusMeta(status) {
    const s = String(status || '').toLowerCase();
    if (s === 'pending') return { label: 'Review', cls: 'bg-warning text-dark' };
    if (s === 'approved') return { label: 'Approved', cls: 'bg-success' };
    if (s === 'expired') return { label: 'Expired', cls: 'bg-secondary' };
    return { label: 'Rejected', cls: 'bg-danger' };
}

function accountName(req) {
    return req.account_holder_name || req.payee_name || '—';
}

function accountDetails(req) {
    const isCrypto = Boolean(req.network || (req.payment_method_detail && req.payment_method_detail.is_crypto) || String(req.payout_method_name || req.payment_method_name || '').toUpperCase().includes('USDT'));
    if (isCrypto) {
        const net = req.network || 'TRC20';
        const addr = req.wallet_address || req.user_account || '—';
        const tx = req.tx_hash ? `<div class="mt-1"><span class="badge bg-light text-dark border">Tx: <code title="${req.tx_hash}">${req.tx_hash.substring(0, 12)}...</code></span></div>` : '';
        return `<div><span class="badge bg-success"><i class="mdi mdi-currency-usd me-1"></i>USDT (${net})</span></div>
                <div class="small font-monospace text-break user-select-all">${addr}</div>${tx}`;
    }
    const method = req.payout_method_name || req.bank_name || req.payment_method_name || '—';
    const acc = req.user_account || req.account_number || '—';
    const country = req.payout_country || req.bank_country || req.user_country || req.country || '';
    return `<div><strong>${method}</strong></div><div>${acc}</div>${country ? `<small class="text-muted">${country}</small>` : ''}`;
}

function amountCell(req) {
    const diamonds = parseFloat(req.amount || 0).toLocaleString();
    if (parseFloat(req.gross_amount_usd || 0) > 0) {
        const gross = parseFloat(req.gross_amount_usd).toFixed(2);
        const feePct = (req.fee_percent !== undefined && req.fee_percent !== null) ? parseFloat(req.fee_percent) : 3.0;
        const fee = parseFloat(req.company_fee_usd || req.fee_amount_usd || (req.gross_amount_usd * (feePct / 100.0))).toFixed(2);
        const net = parseFloat(req.payout_to_user_usd || req.net_amount_usd || (req.gross_amount_usd - fee)).toFixed(2);
        return `<div><strong>${diamonds}</strong> <small class="text-muted">💎</small></div>
                <div><span class="badge bg-light text-dark border">Gross: $${gross}</span></div>
                <div class="small text-success fw-bold">User: $${net} USDT</div>
                <div class="small text-muted">Fee (${feePct}%): $${fee} USD</div>`;
    }
    return `<strong>${diamonds}</strong>`;
}

function resellerCell(req) {
    const id = req.merchant_id || req.reseller_id || '';
    const name = req.merchant_name || req.merchant_username || '';
    if (!id && !name) return '<span class="text-muted">—</span>';
    return `${name || 'Reseller'}<br><small class="text-muted">ID: ${id || '—'}</small>`;
}

function proofCell(req) {
    const ps = String(req.proof_status || 'none').toLowerCase();
    const url = req.payment_proof_url || '';
    const badges = [];
    if (ps === 'uploaded' && url) {
        badges.push(`<span class="badge bg-success mb-1">Uploaded</span>`);
        badges.push(`<div><a href="${url}" target="_blank" rel="noopener"><img src="${url}" alt="Proof" style="max-width:56px;max-height:56px;border-radius:4px;border:1px solid #ddd;object-fit:cover;"></a></div>`);
    } else if (ps === 'required') {
        const exp = req.proof_expires_at ? `<div class="small text-muted">Due: ${new Date(req.proof_expires_at).toLocaleString()}</div>` : '';
        badges.push(`<span class="badge bg-warning text-dark">Required</span>${exp}`);
    } else if (ps === 'overdue') {
        badges.push(`<span class="badge bg-danger">Overdue</span>`);
    } else {
        badges.push(`<span class="text-muted small">None</span>`);
    }
    if (parseInt(req.diamonds_locked || 0, 10) === 1) {
        badges.push(`<div class="mt-1"><span class="badge bg-danger">Diamonds Locked</span></div>`);
    }
    if (parseInt(req.withdraw_suspended || 0, 10) === 1) {
        badges.push(`<div class="mt-1"><span class="badge bg-dark">Withdraw Suspended</span></div>`);
    }
    return badges.join('');
}

function loadWithdrawalRequests(status = 'pending') {
    const formData = new FormData();
    formData.append('action', 'get_all_withdrawal_requests');
    formData.append('status', status);

    fetch(`${API_BASE}/withdrawal_system.php`, {
        method: 'POST',
        headers: { 'Authorization': `Bearer ${AUTH_TOKEN}` },
        body: formData
    })
    .then(r => r.json())
    .then(data => {
        const tbody = document.getElementById('withdrawalRequestsTableBody');
        if (data.status === 'success' && data.data.requests.length > 0) {
            tbody.innerHTML = data.data.requests.map(req => {
                const meta = statusMeta(req.status);
                const actions = req.status === 'pending' ? `
                    <button class="btn btn-sm btn-success" onclick="openWithdrawalAction(${req.id}, 'approved')" title="Approve">
                        <i class="mdi mdi-check"></i>
                    </button>
                    <button class="btn btn-sm btn-danger" onclick="openWithdrawalAction(${req.id}, 'rejected')" title="Reject">
                        <i class="mdi mdi-close"></i>
                    </button>
                ` : `<span class="text-muted small">${meta.label}</span>`;
                return `
                <tr>
                    <td><strong>#${req.id}</strong></td>
                    <td>${userLabel(req)}<br><small class="text-muted">ID: ${req.user_id}</small></td>
                    <td>${amountCell(req)}</td>
                    <td>${accountName(req)}</td>
                    <td>${accountDetails(req)}</td>
                    <td>${resellerCell(req)}</td>
                    <td><span class="badge ${meta.cls}">${meta.label}</span></td>
                    <td>${proofCell(req)}</td>
                    <td><small>${new Date(req.created_at).toLocaleString()}</small></td>
                    <td>${actions}</td>
                </tr>`;
            }).join('');
        } else {
            tbody.innerHTML = '<tr><td colspan="10" class="text-center text-muted">No withdrawal requests found.</td></tr>';
        }
    });
}

function openWithdrawalAction(requestId, status) {
    document.getElementById('actionRequestId').value = requestId;
    document.getElementById('actionStatus').value = status;
    document.getElementById('actionNotes').value = '';
    document.getElementById('actionTxHash').value = '';
    document.getElementById('withdrawalActionResult').style.display = 'none';

    const headerEl = document.getElementById('withdrawalActionModalHeader');
    const titleEl = document.getElementById('withdrawalActionModalTitle');
    const txContainer = document.getElementById('txHashContainer');

    if (status === 'approved') {
        headerEl.className = 'modal-header bg-success text-white';
        titleEl.innerHTML = '<i class="mdi mdi-check-circle me-2"></i>Approve Withdrawal';
        document.getElementById('confirmApproveBtn').style.display = '';
        document.getElementById('confirmRejectBtn').style.display = 'none';
        if (txContainer) txContainer.style.display = '';
    } else {
        headerEl.className = 'modal-header bg-danger text-white';
        titleEl.innerHTML = '<i class="mdi mdi-close-circle me-2"></i>Reject Withdrawal';
        document.getElementById('confirmApproveBtn').style.display = 'none';
        document.getElementById('confirmRejectBtn').style.display = '';
        if (txContainer) txContainer.style.display = 'none';
    }

    const formData = new FormData();
    formData.append('action', 'get_all_withdrawal_requests');
    formData.append('status', 'all');
    fetch(`${API_BASE}/withdrawal_system.php`, {
        method: 'POST',
        headers: { 'Authorization': `Bearer ${AUTH_TOKEN}` },
        body: formData
    })
    .then(r => r.json())
    .then(data => {
        const req = (data.data.requests || []).find(r => r.id == requestId);
        if (req) {
            let cryptoBlock = '';
            if (parseFloat(req.gross_amount_usd || 0) > 0 || req.network) {
                const gross = parseFloat(req.gross_amount_usd || 0).toFixed(2);
                const feePct = (req.fee_percent !== undefined && req.fee_percent !== null) ? parseFloat(req.fee_percent) : 3.0;
                const fee = parseFloat(req.company_fee_usd || req.fee_amount_usd || (req.gross_amount_usd * (feePct / 100.0))).toFixed(2);
                const net = parseFloat(req.payout_to_user_usd || req.net_amount_usd || (req.gross_amount_usd - fee)).toFixed(2);
                cryptoBlock = `
                    <div class="mt-2 p-2 bg-white rounded border">
                        <div class="text-success fw-bold"><i class="mdi mdi-wallet me-1"></i>Pay to User: <u>$${net} USDT</u> (${req.network || 'TRC20'})</div>
                        <div class="text-secondary small font-monospace user-select-all">${req.wallet_address || req.user_account || ''}</div>
                        <div class="text-warning small mt-1"><strong>Company Fee (${feePct}%):</strong> $${fee} USD</div>
                        <div class="text-muted small"><strong>Gross Payout:</strong> $${gross} USD</div>
                    </div>
                `;
            }
            let proofBlock = '';
            const ps = String(req.proof_status || 'none').toLowerCase();
            if (ps !== 'none' || req.payment_proof_url) {
                const imgHtml = req.payment_proof_url
                    ? `<div class="mt-1"><a href="${req.payment_proof_url}" target="_blank" rel="noopener"><img src="${req.payment_proof_url}" alt="Payment Proof" style="max-width:100%;max-height:220px;border-radius:6px;border:1px solid #ddd;"></a></div>`
                    : '';
                const lockHtml = (parseInt(req.diamonds_locked || 0, 10) === 1 || parseInt(req.withdraw_suspended || 0, 10) === 1 || req.seller_status === 'suspended')
                    ? `<div class="mt-1 text-danger small fw-bold">Seller Locked / Suspended (Diamonds Locked: ${req.diamonds_locked || 0}, Withdraw Suspended: ${req.withdraw_suspended || 0})</div>`
                    : '';
                proofBlock = `<div class="mt-2 p-2 bg-white rounded border"><strong>Payment Proof:</strong> ${proofCell(req)}${imgHtml}${lockHtml}</div>`;
            }
            document.getElementById('withdrawalActionInfo').innerHTML = `
                <strong>User:</strong> ${userLabel(req)} (ID: ${req.user_id})<br>
                <strong>Diamonds debited:</strong> <b>${parseFloat(req.amount || 0).toLocaleString()}</b> 💎<br>
                <strong>Account name:</strong> ${accountName(req)}<br>
                <strong>Account details:</strong> ${(req.payout_method_name || req.bank_name || req.payment_method_name || '—')} / ${req.user_account || '—'}<br>
                <strong>Reseller:</strong> ${req.merchant_name || '—'} (ID: ${req.merchant_id || '—'})<br>
                <strong>Status:</strong> ${statusMeta(req.status).label}<br>
                <strong>Date:</strong> ${new Date(req.created_at).toLocaleString()}
                ${cryptoBlock}
                ${proofBlock}
            `;
            if (req.tx_hash) {
                document.getElementById('actionTxHash').value = req.tx_hash;
            }
        }
    });

    new bootstrap.Modal(document.getElementById('withdrawalActionModal')).show();
}

function processWithdrawal() {
    const requestId = document.getElementById('actionRequestId').value;
    const status = document.getElementById('actionStatus').value;
    const notes = document.getElementById('actionNotes').value;
    const txHash = (document.getElementById('actionTxHash')?.value || '').trim();

    const formData = new FormData();
    formData.append('action', 'update_withdrawal_status');
    formData.append('request_id', requestId);
    formData.append('status', status);
    formData.append('admin_id', ADMIN_ID);
    formData.append('admin_notes', notes);
    if (txHash) {
        formData.append('tx_hash', txHash);
    }

    const btn = status === 'approved' ?
        document.getElementById('confirmApproveBtn') :
        document.getElementById('confirmRejectBtn');
    btn.disabled = true;
    btn.innerHTML = '<i class="mdi mdi-loading mdi-spin me-1"></i> Processing...';

    fetch(`${API_BASE}/withdrawal_system.php`, {
        method: 'POST',
        headers: { 'Authorization': `Bearer ${AUTH_TOKEN}` },
        body: formData
    })
    .then(r => r.json())
    .then(data => {
        const resultDiv = document.getElementById('withdrawalActionResult');
        resultDiv.style.display = 'block';
        if (data.status === 'success') {
            resultDiv.className = 'alert alert-success';
            let msg = data.message || `Withdrawal ${status} successfully!`;
            if (data.data && data.data.seller_credit && data.data.seller_credit.credit) {
                msg += ` Seller credited: ${data.data.seller_credit.credit} coins.`;
            }
            resultDiv.innerHTML = `<i class="mdi mdi-check-circle"></i> ${msg}`;
            setTimeout(() => {
                bootstrap.Modal.getInstance(document.getElementById('withdrawalActionModal')).hide();
                loadWithdrawalRequests(document.getElementById('filterStatus').value);
            }, 1000);
        } else {
            resultDiv.className = 'alert alert-danger';
            resultDiv.innerHTML = `<i class="mdi mdi-alert"></i> ${data.message}`;
        }
    })
    .catch(err => alert('Error: ' + err.message))
    .finally(() => {
        btn.disabled = false;
        btn.innerHTML = status === 'approved'
            ? '<i class="mdi mdi-check me-1"></i> Approve'
            : '<i class="mdi mdi-close me-1"></i> Reject';
    });
}

document.addEventListener('DOMContentLoaded', function() {
    loadWithdrawalRequests('pending');
    document.getElementById('refreshRequestsBtn').addEventListener('click', () => {
        loadWithdrawalRequests(document.getElementById('filterStatus').value);
    });
    document.getElementById('filterStatus').addEventListener('change', function() {
        loadWithdrawalRequests(this.value);
    });
    document.getElementById('confirmApproveBtn').addEventListener('click', processWithdrawal);
    document.getElementById('confirmRejectBtn').addEventListener('click', processWithdrawal);
});
</script>

<?php endif; ?>

<?php foot(); ?>
