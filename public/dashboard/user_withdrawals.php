<?php
// Simple user withdrawal page - reads user_id from query param
$user_id = isset($_GET['user_id']) ? intval($_GET['user_id']) : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Withdrawals - Masat Voice</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root { --primary: #1343C7; --dark: #0B1426; --gold: #D4AF37; }
        body { background: var(--dark); color: #fff; min-height: 100vh; font-family: 'Segoe UI', sans-serif; }
        .card { background: #1a2332; border: 1px solid rgba(255,255,255,0.08); border-radius: 16px; }
        .card-header { background: transparent; border-bottom: 1px solid rgba(255,255,255,0.1); }
        .btn-primary { background: var(--primary); border: none; }
        .btn-gold { background: var(--gold); color: #000; border: none; font-weight: 600; }
        .badge-pending { background: #f59e0b; }
        .badge-approved { background: #10b981; }
        .badge-rejected { background: #ef4444; }
        .form-control, .form-select { background: #0B1426; border: 1px solid rgba(255,255,255,0.15); color: #fff; }
        .form-control:focus, .form-select:focus { background: #0B1426; color: #fff; border-color: var(--primary); box-shadow: 0 0 0 0.2rem rgba(19,67,199,0.25); }
        .table { color: #fff; }
        .table-dark { --bs-table-bg: #0B1426; }
        .text-muted { color: #9CA3AF !important; }
    </style>
</head>
<body>

<div class="container py-5">
    <div class="text-center mb-5">
        <h2 class="fw-bold"><i class="fas fa-wallet me-2" style="color: var(--gold);"></i>My Withdrawals</h2>
        <p class="text-muted">Request coin withdrawals and track your status</p>
    </div>

    <div class="row g-4">
        <!-- Withdrawal Request Form -->
        <div class="col-lg-5">
            <div class="card shadow-lg">
                <div class="card-header">
                    <h5 class="mb-0"><i class="fas fa-paper-plane me-2" style="color: var(--gold);"></i>Request Withdrawal</h5>
                </div>
                <div class="card-body">
                    <form id="withdrawalForm">
                        <input type="hidden" id="reqUserId" name="user_id" value="<?php echo $user_id; ?>">

                        <div class="mb-3">
                            <label class="form-label"><strong>Payout Method</strong></label>
                            <select class="form-select" id="payoutMethodSelect" name="payout_method_type">
                                <option value="bank">Traditional Bank / Mobile Account</option>
                                <option value="crypto" selected>USDT Cryptocurrency (TRC20 / BEP20)</option>
                            </select>
                        </div>

                        <!-- Crypto Fields -->
                        <div id="cryptoFieldsGroup">
                            <div class="mb-3">
                                <label class="form-label"><strong>Crypto Network</strong></label>
                                <select class="form-select" id="cryptoNetworkSelect" name="network">
                                    <option value="TRC20" selected>TRC20 (Tron Network - T... 34 chars)</option>
                                    <option value="BEP20">BEP20 (BNB Smart Chain - 0x... 42 chars)</option>
                                </select>
                            </div>

                            <div class="mb-3">
                                <label class="form-label"><strong>Wallet Address</strong></label>
                                <input type="text" class="form-control font-monospace" id="walletAddressInput" name="wallet_address" placeholder="Enter your USDT wallet address">
                                <div id="addressValidationFeedback" class="small mt-1 text-muted">Hint: Starts with T (TRC20) or 0x (BEP20)</div>
                            </div>
                        </div>

                        <!-- Bank Fields (hidden when crypto selected) -->
                        <div id="bankFieldsGroup" style="display: none;">
                            <div class="mb-3">
                                <label class="form-label"><strong>Bank / Account Number</strong></label>
                                <input type="text" class="form-control" id="bankAccountInput" name="user_account" placeholder="Enter bank account or IBAN">
                            </div>
                            <div class="mb-3">
                                <label class="form-label"><strong>Account Holder Name</strong></label>
                                <input type="text" class="form-control" id="accountHolderInput" name="account_holder_name" placeholder="Full legal name">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label"><strong>Amount (Diamonds)</strong></label>
                            <input type="number" class="form-control" id="reqAmount" name="amount" min="166666667" step="1" placeholder="Min 166,666,667 diamonds ($100 USD)" required>
                            <div class="d-flex justify-content-between mt-1">
                                <small class="text-muted" id="balanceDisplay">Loading balance...</small>
                                <small class="text-info cursor-pointer" id="useMaxBtn" style="cursor: pointer;">Withdraw All</small>
                            </div>
                        </div>

                        <!-- Live Payout & Fee Calculation Breakdown -->
                        <div class="p-3 mb-3 rounded" id="payoutCalculationBox" style="background: rgba(255,255,255,0.05); border: 1px dashed rgba(255,255,255,0.2);">
                            <div class="d-flex justify-content-between small text-muted mb-1">
                                <span>Exchange Rate:</span>
                                <span>1,000,000 💎 = $0.60 USD</span>
                            </div>
                            <div class="d-flex justify-content-between small mb-1">
                                <span>Gross Payout:</span>
                                <span class="fw-bold" id="calcGrossUsd">$0.00 USD</span>
                            </div>
                            <div class="d-flex justify-content-between small text-warning mb-1">
                                <span id="feeLabelText">Company Fee (3%):</span>
                                <span id="calcFeeUsd">$0.00 USD</span>
                            </div>
                            <hr class="my-2 border-secondary">
                            <div class="d-flex justify-content-between fw-bold text-success">
                                <span>You Receive:</span>
                                <span class="fs-6" id="calcNetUsdt">$0.00 USDT</span>
                            </div>
                            <div class="small text-danger mt-1" id="minWarning" style="display:none;">
                                <i class="fas fa-exclamation-circle me-1"></i>Minimum payout is $100.00 USD (133,333,334 diamonds).
                            </div>
                        </div>

                        <button type="submit" class="btn btn-gold w-100 py-2" id="submitBtn">
                            <i class="fas fa-paper-plane me-1"></i> Submit Withdrawal Request
                        </button>
                    </form>
                    <div id="formResult" class="mt-3" style="display:none;"></div>
                </div>
            </div>
        </div>

        <!-- Withdrawal History -->
        <div class="col-lg-7">
            <div class="card shadow-lg">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0"><i class="fas fa-history me-2" style="color: var(--gold);"></i>Withdrawal History</h5>
                    <button class="btn btn-sm btn-outline-light" onclick="loadWithdrawals()">
                        <i class="fas fa-sync-alt"></i> Refresh
                    </button>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-dark table-hover">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Diamonds</th>
                                    <th>Method / Payout</th>
                                    <th>Status</th>
                                    <th>Date</th>
                                </tr>
                            </thead>
                            <tbody id="withdrawalHistory">
                                <tr><td colspan="5" class="text-center text-muted">Loading...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
const API_BASE = window.location.origin;
const AUTH_TOKEN = '<CHANGE_ME>';
const USER_ID = <?php echo $user_id; ?>;
let userAvailableBalance = 0;
let currentUsdtFeePercent = 3.0;

// Host rate: 1,000,000 diamonds = $0.60 USD
const DIAMONDS_PER_USD = 1000000 / 0.60; // 1,666,666.6666666667
const MIN_USD = 100.0;
const MIN_DIAMONDS = Math.ceil(MIN_USD * DIAMONDS_PER_USD);

function updateCalculation() {
    const amt = parseFloat(document.getElementById('reqAmount').value || 0);
    const grossUsd = amt / DIAMONDS_PER_USD;
    const feeUsd = grossUsd * (currentUsdtFeePercent / 100.0);
    const netUsd = grossUsd - feeUsd;

    document.getElementById('calcGrossUsd').textContent = '$' + grossUsd.toFixed(2) + ' USD';
    document.getElementById('calcFeeUsd').textContent = '$' + feeUsd.toFixed(2) + ' USD';
    document.getElementById('calcNetUsdt').textContent = '$' + netUsd.toFixed(2) + ' USDT';

    const minWarning = document.getElementById('minWarning');
    const isCrypto = document.getElementById('payoutMethodSelect').value === 'crypto';
    if (isCrypto && amt > 0 && grossUsd < MIN_USD) {
        minWarning.style.display = 'block';
    } else {
        minWarning.style.display = 'none';
    }
}

function validateWalletAddress() {
    const net = document.getElementById('cryptoNetworkSelect').value;
    const addr = document.getElementById('walletAddressInput').value.trim();
    const feedback = document.getElementById('addressValidationFeedback');

    if (!addr) {
        feedback.className = 'small mt-1 text-muted';
        feedback.textContent = net === 'TRC20' ? 'Hint: T + 33 Base58 characters' : 'Hint: 0x + 40 hexadecimal characters';
        return;
    }

    if (net === 'TRC20') {
        const trcRegex = /^T[1-9A-HJ-NP-Za-km-z]{33}$/;
        if (trcRegex.test(addr)) {
            feedback.className = 'small mt-1 text-success';
            feedback.innerHTML = '<i class="fas fa-check-circle me-1"></i>Valid TRC20 Tron address format';
        } else {
            feedback.className = 'small mt-1 text-danger';
            feedback.innerHTML = '<i class="fas fa-times-circle me-1"></i>Invalid TRC20 address. Must start with T and be exactly 34 chars.';
        }
    } else {
        const bepRegex = /^0x[0-9a-fA-F]{40}$/;
        if (bepRegex.test(addr)) {
            feedback.className = 'small mt-1 text-success';
            feedback.innerHTML = '<i class="fas fa-check-circle me-1"></i>Valid BEP20 address format';
        } else {
            feedback.className = 'small mt-1 text-danger';
            feedback.innerHTML = '<i class="fas fa-times-circle me-1"></i>Invalid BEP20 address. Must start with 0x and be 42 characters hex.';
        }
    }
}

// Load user balance
function loadBalance() {
    const formData = new FormData();
    formData.append('action', 'get_user_balance');
    formData.append('user_id', USER_ID);

    fetch(`${API_BASE}/withdrawal_system.php`, {
        method: 'POST',
        headers: { 'Authorization': `Bearer ${AUTH_TOKEN}` },
        body: formData
    })
    .then(r => r.json())
    .then(data => {
        if (data.status === 'success') {
            userAvailableBalance = parseFloat(data.balance || 0);
            document.getElementById('balanceDisplay').textContent =
                `Available: ${userAvailableBalance.toLocaleString()} diamonds`;
        }
    });
}

// Load withdrawal history
function loadWithdrawals() {
    const formData = new FormData();
    formData.append('action', 'get_user_withdrawals');
    formData.append('user_id', USER_ID);

    fetch(`${API_BASE}/withdrawal_system.php`, {
        method: 'POST',
        headers: { 'Authorization': `Bearer ${AUTH_TOKEN}` },
        body: formData
    })
    .then(r => r.json())
    .then(data => {
        const tbody = document.getElementById('withdrawalHistory');
        const requests = data.data || [];

        if (requests.length === 0) {
            tbody.innerHTML = '<tr><td colspan="5" class="text-center text-muted">No withdrawal requests yet</td></tr>';
            return;
        }

        tbody.innerHTML = requests.map(req => {
            const statusClass = req.status === 'pending' ? 'badge-pending' :
                                req.status === 'approved' ? 'badge-approved' : 'badge-rejected';
            let methodCol = '<span>Bank / Official</span>';
            if (req.network || (req.payment_method_detail && req.payment_method_detail.is_crypto)) {
                const net = req.network || 'TRC20';
                const netUsd = parseFloat(req.payout_to_user_usd || req.net_amount_usd || 0).toFixed(2);
                methodCol = `
                    <span class="badge bg-success mb-1">USDT (${net})</span>
                    <div class="small text-success fw-bold">$${netUsd} USDT</div>
                    <div class="small text-muted font-monospace text-truncate" style="max-width: 140px;">${req.wallet_address || req.user_account || ''}</div>
                `;
            } else if (req.payout_method_name || req.bank_name) {
                methodCol = `<div>${req.payout_method_name || req.bank_name}</div><div class="small text-muted">${req.user_account || ''}</div>`;
            }
            return `
                <tr>
                    <td><strong>#${req.id}</strong></td>
                    <td><strong>${parseFloat(req.amount || 0).toLocaleString()}</strong> 💎</td>
                    <td>${methodCol}</td>
                    <td><span class="badge ${statusClass}">${req.status}</span></td>
                    <td><small>${new Date(req.created_at).toLocaleDateString()}</small></td>
                </tr>
            `;
        }).join('');
    });
}

// Event Listeners
document.getElementById('payoutMethodSelect').addEventListener('change', function() {
    const isCrypto = this.value === 'crypto';
    document.getElementById('cryptoFieldsGroup').style.display = isCrypto ? 'block' : 'none';
    document.getElementById('bankFieldsGroup').style.display = isCrypto ? 'none' : 'block';
    document.getElementById('payoutCalculationBox').style.display = isCrypto ? 'block' : 'none';
    if (isCrypto) {
        document.getElementById('reqAmount').min = MIN_DIAMONDS;
    } else {
        document.getElementById('reqAmount').min = 1;
    }
    updateCalculation();
});

document.getElementById('cryptoNetworkSelect').addEventListener('change', validateWalletAddress);
document.getElementById('walletAddressInput').addEventListener('input', validateWalletAddress);
document.getElementById('reqAmount').addEventListener('input', updateCalculation);

document.getElementById('useMaxBtn').addEventListener('click', function() {
    if (userAvailableBalance > 0) {
        document.getElementById('reqAmount').value = Math.floor(userAvailableBalance);
        updateCalculation();
    }
});

// Submit withdrawal request
document.getElementById('withdrawalForm').addEventListener('submit', function(e) {
    e.preventDefault();

    const isCrypto = document.getElementById('payoutMethodSelect').value === 'crypto';
    const amount = parseFloat(document.getElementById('reqAmount').value || 0);

    if (isCrypto) {
        const grossUsd = amount / DIAMONDS_PER_USD;
        if (grossUsd < MIN_USD) {
            alert('Minimum withdrawal amount for USDT is $100.00 USD (' + MIN_DIAMONDS.toLocaleString() + ' diamonds).');
            return;
        }
        const wallet = document.getElementById('walletAddressInput').value.trim();
        if (!wallet) {
            alert('Please enter your USDT wallet address.');
            return;
        }
    }

    const btn = document.getElementById('submitBtn');
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Submitting...';

    const formData = new FormData(this);
    formData.append('action', 'request_withdrawal_v2');
    if (isCrypto) {
        formData.append('bank_id', '12'); // USDT Catalog ID
        formData.append('user_account', document.getElementById('walletAddressInput').value.trim());
        formData.append('wallet_address', document.getElementById('walletAddressInput').value.trim());
        formData.append('network', document.getElementById('cryptoNetworkSelect').value);
        formData.append('crypto_network', document.getElementById('cryptoNetworkSelect').value);
        formData.append('asset', 'USDT');
        formData.append('currency', 'USDT');
        formData.append('gross_amount_usd', (amount / DIAMONDS_PER_USD).toFixed(2));
        formData.append('min_amount_usd', '100');
        formData.append('fee_percent', currentUsdtFeePercent.toString());
    }

    fetch(`${API_BASE}/withdrawal_system.php`, {
        method: 'POST',
        headers: { 'Authorization': `Bearer ${AUTH_TOKEN}` },
        body: formData
    })
    .then(r => r.json())
    .then(data => {
        const resultDiv = document.getElementById('formResult');
        resultDiv.style.display = 'block';
        if (data.status === 'success') {
            resultDiv.className = 'alert alert-success mt-3';
            resultDiv.innerHTML = `<i class="fas fa-check-circle me-1"></i> ${data.message || 'Withdrawal submitted successfully!'}`;
            document.getElementById('withdrawalForm').reset();
            updateCalculation();
            loadWithdrawals();
            loadBalance();
        } else {
            resultDiv.className = 'alert alert-danger mt-3';
            resultDiv.innerHTML = `<i class="fas fa-exclamation-triangle me-1"></i> ${data.message}`;
        }
    })
    .catch(err => {
        const resultDiv = document.getElementById('formResult');
        resultDiv.style.display = 'block';
        resultDiv.className = 'alert alert-danger mt-3';
        resultDiv.innerHTML = 'Network error. Please try again.';
    })
    .finally(() => {
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-paper-plane me-1"></i> Submit Withdrawal Request';
    });
});

function loadPaymentMethodsCatalog() {
    const formData = new FormData();
    formData.append('action', 'get_payment_methods');
    fetch(`${API_BASE}/withdrawal_system.php`, {
        method: 'POST',
        headers: { 'Authorization': `Bearer ${AUTH_TOKEN}` },
        body: formData
    })
    .then(r => r.json())
    .then(data => {
        const methods = Array.isArray(data?.data) ? data.data : (Array.isArray(data?.methods) ? data.methods : (data?.data?.methods || []));
        const usdtMethod = methods.find(m => String(m.name).toUpperCase() === 'USDT' || m.type === 'crypto');
        if (usdtMethod && usdtMethod.fee_percent !== undefined) {
            currentUsdtFeePercent = parseFloat(usdtMethod.fee_percent);
            const labelEl = document.getElementById('feeLabelText');
            if (labelEl) labelEl.textContent = `Company Fee (${currentUsdtFeePercent}%):`;
            updateCalculation();
        }
    })
    .catch(() => {});
}

// Init
document.addEventListener('DOMContentLoaded', function() {
    if (USER_ID <= 0) {
        document.body.innerHTML = '<div class="container py-5 text-center"><div class="alert alert-warning"><h4>Login Required</h4><p>Please login to access withdrawals.</p></div></div>';
        return;
    }
    loadBalance();
    loadWithdrawals();
    loadPaymentMethodsCatalog();
});
</script>

</body>
</html>
