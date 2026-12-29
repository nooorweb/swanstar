<?php
include_once __DIR__ . '/../../config.php';  
include_once __DIR__ . '/../../function.php';

head();
?>

<div class="container-fluid">
    <h1 class="mb-4">🎪 Merchant Management System</h1>
    
    <div class="card shadow-sm mb-4">
        <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
            <h5 class="mb-0">All Merchants</h5>
            <button class="btn btn-light btn-sm" id="refreshMerchants">
                <i class="fas fa-sync-alt"></i> Refresh
            </button>
        </div>
        <div class="card-body">
            <div class="alert alert-info d-flex align-items-center mb-3">
                <i class="fas fa-info-circle me-2"></i>
                <div>
                    <strong>API Status:</strong> 
                    <span id="apiStatus">Checking...</span>
                </div>
            </div>
            
            <div class="table-responsive">
                <table class="table table-striped table-hover" id="merchantsTable">
                    <thead class="table-dark">
                        <tr>
                            <th>ID</th>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Phone</th>
                            <th>Country</th>
                            <th>Status</th>
                            <th>Balance</th>
                            <th>Merchant Since</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody id="merchantsTableBody">
                        <tr>
                            <td colspan="9" class="text-center">
                                <div class="spinner-border text-primary" role="status">
                                    <span class="visually-hidden">Loading...</span>
                                </div>
                                <p class="mt-2">Loading merchants...</p>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Merchant Status Modal -->
<div class="modal fade" id="merchantStatusModal" tabindex="-1" aria-labelledby="merchantStatusModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-warning text-dark">
                <h5 class="modal-title" id="merchantStatusModalLabel">
                    <i class="fas fa-store me-2"></i>Merchant Status Management
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="merchantStatusInfo" class="mb-3 p-3 bg-light rounded">
                    <!-- Merchant info will be loaded here -->
                </div>
                
                <form id="merchantStatusForm">
                    <input type="hidden" id="statusMerchantId" name="merchant_id">
                    <input type="hidden" id="statusAdminId" name="admin_id" value="1">
                    
                    <div class="mb-3">
                        <label class="form-label"><strong>Merchant Status</strong></label>
                        <select class="form-control" id="merchantStatus" name="merchant_status" required>
                            <option value="1">Active Merchant</option>
                            <option value="0">Remove Merchant Status</option>
                        </select>
                        <div class="form-text">Set user as merchant or remove merchant status</div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label"><strong>Reason (Optional)</strong></label>
                        <textarea class="form-control" id="statusReason" name="reason" rows="3" 
                                  placeholder="Enter reason for status change..."></textarea>
                    </div>
                </form>
                
                <div id="statusResult" class="mt-3" style="display: none;"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-warning" id="confirmStatusBtn">
                    <i class="fas fa-save me-1"></i> Update Status
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Merchant Balance Modal -->
<div class="modal fade" id="merchantBalanceModal" tabindex="-1" aria-labelledby="merchantBalanceModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title" id="merchantBalanceModalLabel">
                    <i class="fas fa-wallet me-2"></i>Merchant Balance Management
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="merchantBalanceInfo" class="mb-3 p-3 bg-light rounded">
                    <!-- Merchant info will be loaded here -->
                </div>
                
                <div class="row mb-4">
                    <div class="col-md-6">
                        <div class="card bg-warning text-dark">
                            <div class="card-body text-center">
                                <h6 class="card-title">
                                    <i class="fas fa-coins me-2"></i>Gold Coins
                                </h6>
                                <h3 id="merchantCurrentGoldCoins" class="mb-0">0.00</h3>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="card bg-info text-white">
                            <div class="card-body text-center">
                                <h6 class="card-title">
                                    <i class="fas fa-gem me-2"></i>Diamond Coins
                                </h6>
                                <h3 id="merchantCurrentDiamondCoins" class="mb-0">0.00</h3>
                            </div>
                        </div>
                    </div>
                </div>
                
                <form id="merchantBalanceForm">
                    <input type="hidden" id="merchantBalanceId" name="merchant_id">
                    <input type="hidden" id="merchantBalanceAdminId" name="admin_id" value="1">
                    
                    <div class="mb-3">
                        <label class="form-label"><strong>Operation Type</strong></label>
                        <select class="form-control" id="merchantBalanceOperation" name="action">
                            <option value="add">Add Coins</option>
                            <option value="deduct">Deduct Coins</option>
                            <option value="update">Set Exact Amount</option>
                        </select>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label"><strong>Gold Coins Amount</strong></label>
                            <input type="number" class="form-control" id="merchantBalanceGold" name="gold_coins" 
                                   min="0" step="0.01" value="0">
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label class="form-label"><strong>Diamond Coins Amount</strong></label>
                            <input type="number" class="form-control" id="merchantBalanceDiamond" name="diamond_coins" 
                                   min="0" step="0.01" value="0">
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label"><strong>Reason (Optional)</strong></label>
                        <textarea class="form-control" id="merchantBalanceReason" name="reason" rows="2" 
                                  placeholder="Enter reason for balance adjustment..."></textarea>
                    </div>
                </form>
                
                <div id="merchantBalanceResult" class="mt-3" style="display: none;"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-dark" id="updateMerchantBalanceBtn">
                    <i class="fas fa-sync-alt me-1"></i> Update Balance
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Merchant Transactions Modal -->
<div class="modal fade" id="merchantTransactionsModal" tabindex="-1" aria-labelledby="merchantTransactionsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title" id="merchantTransactionsModalLabel">
                    <i class="fas fa-history me-2"></i>Merchant Transaction History
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="merchantTransactionsInfo" class="mb-3 p-3 bg-light rounded">
                    <!-- Merchant info will be loaded here -->
                </div>
                
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div class="btn-group" role="group">
                        <button type="button" class="btn btn-outline-primary active" data-filter="all">All Transactions</button>
                        <button type="button" class="btn btn-outline-primary" data-filter="gold">Gold Coins</button>
                        <button type="button" class="btn btn-outline-primary" data-filter="diamond">Diamond Coins</button>
                    </div>
                    <div>
                        <input type="text" class="form-control" id="transactionSearch" placeholder="Search transactions...">
                    </div>
                </div>
                
                <div class="table-responsive">
                    <table class="table table-sm table-hover">
                        <thead class="table-dark">
                            <tr>
                                <th>ID</th>
                                <th>Type</th>
                                <th>Amount</th>
                                <th>Currency</th>
                                <th>Description</th>
                                <th>Date</th>
                                <th>Status</th>
                                <th>Reference</th>
                            </tr>
                        </thead>
                        <tbody id="merchantTransactionsTableBody">
                            <!-- Transactions data will be loaded here -->
                        </tbody>
                    </table>
                </div>
                
                <div class="d-flex justify-content-between align-items-center mt-3">
                    <div class="text-muted" id="transactionsSummary">
                        Showing 0 transactions
                    </div>
                    <nav>
                        <ul class="pagination pagination-sm" id="transactionsPagination">
                            <!-- Pagination will be loaded here -->
                        </ul>
                    </nav>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-success" id="exportTransactionsBtn">
                    <i class="fas fa-download me-1"></i> Export CSV
                </button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<script>
// Configuration
const API_CONFIG = {
    BASE_URL: window.ADMIN_APP_CONFIG.apiBaseUrl,
    AUTH_TOKEN: '<CHANGE_ME>',
    ENDPOINTS: {
        GET_ALL_MERCHANTS: '/get_all_merchants.php',
        UPDATE_MERCHANT_STATUS: '/admin_merchant_status.php',
        UPDATE_MERCHANT_BALANCE: '/admin_merchant_balance.php',
        GET_MERCHANT_TRANSACTIONS: '/admin_merchant_transactions.php'
    }
};

// Global variables
let currentMerchantId = null;
let currentTransactions = [];
let currentTransactionFilter = 'all';
let currentTransactionPage = 1;
const TRANSACTIONS_PER_PAGE = 10;

document.addEventListener('DOMContentLoaded', function() {
    const merchantsTableBody = document.getElementById('merchantsTableBody');
    const refreshMerchantsBtn = document.getElementById('refreshMerchants');
    const apiStatus = document.getElementById('apiStatus');
    const confirmStatusBtn = document.getElementById('confirmStatusBtn');
    const updateMerchantBalanceBtn = document.getElementById('updateMerchantBalanceBtn');
    const exportTransactionsBtn = document.getElementById('exportTransactionsBtn');

    // Load merchants on page load
    loadMerchants();
    
    // Refresh merchants when button is clicked
    refreshMerchantsBtn.addEventListener('click', () => {
        loadMerchants();
    });
    
    // Confirm merchant status button
    confirmStatusBtn.addEventListener('click', updateMerchantStatus);
    
    // Update merchant balance button
    updateMerchantBalanceBtn.addEventListener('click', updateMerchantBalance);
    
    // Export transactions button
    exportTransactionsBtn.addEventListener('click', exportTransactions);
    
    // Transaction filter buttons
    document.querySelectorAll('[data-filter]').forEach(button => {
        button.addEventListener('click', function() {
            const filter = this.getAttribute('data-filter');
            setTransactionFilter(filter);
        });
    });
    
    // Transaction search
    document.getElementById('transactionSearch').addEventListener('input', function() {
        filterTransactions();
    });

    // Function to load merchants from API
    function loadMerchants() {
        const apiUrl = `${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.GET_ALL_MERCHANTS}`;
        
        console.log("🔹 [loadMerchants] Called — Fetching merchants from:", apiUrl);

        merchantsTableBody.innerHTML = `
            <tr>
                <td colspan="9" class="text-center">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <p class="mt-2">Loading merchants...</p>
                </td>
            </tr>
        `;
        
        apiStatus.innerHTML = '<span class="text-warning">🔄 Loading...</span>';
        
        // Make API call with Bearer token
        fetch(apiUrl, {
            method: 'GET',
            headers: {
                'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
                'Content-Type': 'application/json'
            }
        })
        .then(response => {
            console.log("📦 [loadMerchants] Response received:", response);
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            return response.json();
        })
        .then(data => {
            console.log("✅ [loadMerchants] Response JSON:", data);
            if (data.status === 'success') {
                apiStatus.innerHTML = '<span class="text-success">✅ Connected</span>';
                console.log(`👥 [loadMerchants] Total merchants fetched: ${data.merchants?.length || 0}`);
                displayMerchants(data.merchants);
            } else {
                console.warn("⚠️ [loadMerchants] API returned error status:", data);
                throw new Error(data.message || 'Failed to fetch merchants');
            }
        })
        .catch(error => {
            console.error('❌ [loadMerchants] Error loading merchants:', error);
            apiStatus.innerHTML = '<span class="text-danger">❌ Connection Failed</span>';
            merchantsTableBody.innerHTML = `
                <tr>
                    <td colspan="9" class="text-center text-danger">
                        <i class="fas fa-exclamation-triangle"></i> 
                        <div>Failed to load merchants.</div>
                        <small class="text-muted">Error: ${error.message}</small>
                    </td>
                </tr>
            `;
        });
    }
    
    // Function to display merchants in the table
    function displayMerchants(merchants) {
        console.log("📋 [displayMerchants] Rendering merchants in table:", merchants);
        if (!merchants || merchants.length === 0) {
            merchantsTableBody.innerHTML = `
                <tr>
                    <td colspan="9" class="text-center text-muted">
                        <i class="fas fa-store-slash"></i> No merchants found.
                    </td>
                </tr>
            `;
            return;
        }
        
        let html = '';
        merchants.forEach((merchant) => {
            const merchantSince = new Date(merchant.merchant_since || merchant.created_at);
            const formattedDate = merchantSince.toLocaleDateString();
            
            const statusBadge = merchant.merchant_status === 1 ? 
                '<span class="badge bg-success">Active</span>' : 
                '<span class="badge bg-secondary">Inactive</span>';
            
            const goldCoins = parseFloat(merchant.gold_coins || 0).toFixed(2);
            const diamondCoins = parseFloat(merchant.diamond_coins || 0).toFixed(2);
            
            html += `
                <tr>
                    <td><strong>${merchant.id}</strong></td>
                    <td>${merchant.name || '<span class="text-muted"><i class="fas fa-minus"></i> Not provided</span>'}</td>
                    <td>
                        <i class="fas fa-envelope text-primary me-1"></i>
                        ${merchant.email}
                    </td>
                    <td>${merchant.phone || '<span class="text-muted"><i class="fas fa-minus"></i> Not provided</span>'}</td>
                    <td>${merchant.country || '<span class="text-muted"><i class="fas fa-minus"></i> Not provided</span>'}</td>
                    <td>${statusBadge}</td>
                    <td>
                        <div><i class="fas fa-coins text-warning me-1"></i> ${goldCoins}</div>
                        <div><i class="fas fa-gem text-info me-1"></i> ${diamondCoins}</div>
                    </td>
                    <td><small class="text-muted">${formattedDate}</small></td>
                    <td>
                        <div class="btn-group btn-group-sm" role="group">
                            <button class="btn btn-outline-warning" onclick="openMerchantStatusModal(${merchant.id}, '${(merchant.name || merchant.username || 'Merchant').replace(/'/g, "\\'")}', '${merchant.email}', ${merchant.merchant_status || 0})">
                                <i class="fas fa-store"></i> Status
                            </button>
                            <button class="btn btn-outline-dark" onclick="openMerchantBalanceModal(${merchant.id}, '${(merchant.name || merchant.username || 'Merchant').replace(/'/g, "\\'")}')">
                                <i class="fas fa-wallet"></i> Balance
                            </button>
                            <button class="btn btn-outline-success" onclick="openMerchantTransactionsModal(${merchant.id}, '${(merchant.name || merchant.username || 'Merchant').replace(/'/g, "\\'")}')">
                                <i class="fas fa-history"></i> History
                            </button>
                        </div>
                    </td>
                </tr>
            `;
        });
        
        merchantsTableBody.innerHTML = html;
    }
    
    // Function to update merchant status
    function updateMerchantStatus() {
        const merchantId = document.getElementById('statusMerchantId').value;
        const adminId = document.getElementById('statusAdminId').value;
        const merchantStatus = document.getElementById('merchantStatus').value;
        const reason = document.getElementById('statusReason').value;
        
        const statusResult = document.getElementById('statusResult');
        const confirmStatusBtn = document.getElementById('confirmStatusBtn');
        
        // Validate inputs
        if (!merchantId) {
            showStatusResult('error', 'Merchant ID is required');
            return;
        }
        
        // Prepare request data
        const requestData = {
            admin_id: parseInt(adminId),
            merchant_id: parseInt(merchantId),
            merchant_status: parseInt(merchantStatus),
            reason: reason
        };
        
        // Show loading state
        confirmStatusBtn.disabled = true;
        confirmStatusBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Updating...';
        
        // Make API call
        fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.UPDATE_MERCHANT_STATUS}`, {
            method: 'POST',
            headers: {
                'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
                'Content-Type': 'application/json'
            },
            body: JSON.stringify(requestData)
        })
        .then(response => response.json())
        .then(data => {
            if (data.status === 'success') {
                showStatusResult('success', data.message);
                // Close modal after 2 seconds
                setTimeout(() => {
                    const modal = bootstrap.Modal.getInstance(document.getElementById('merchantStatusModal'));
                    modal.hide();
                    // Refresh merchants list
                    loadMerchants();
                }, 2000);
            } else {
                showStatusResult('error', data.message);
            }
        })
        .catch(error => {
            console.error('Status update error:', error);
            showStatusResult('error', 'Failed to update merchant status: ' + error.message);
        })
        .finally(() => {
            // Reset button state
            confirmStatusBtn.disabled = false;
            confirmStatusBtn.innerHTML = '<i class="fas fa-save me-1"></i> Update Status';
        });
    }
    
    // Function to show status result
    function showStatusResult(type, message) {
        const statusResult = document.getElementById('statusResult');
        statusResult.style.display = 'block';
        statusResult.className = `alert alert-${type === 'success' ? 'success' : 'danger'} mt-3`;
        statusResult.innerHTML = `
            <i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-triangle'} me-2"></i>
            ${message}
        `;
    }
    
    // Function to update merchant balance
    function updateMerchantBalance() {
        const merchantId = document.getElementById('merchantBalanceId').value;
        const adminId = document.getElementById('merchantBalanceAdminId').value;
        const operation = document.getElementById('merchantBalanceOperation').value;
        const goldAmount = parseFloat(document.getElementById('merchantBalanceGold').value) || 0;
        const diamondAmount = parseFloat(document.getElementById('merchantBalanceDiamond').value) || 0;
        const reason = document.getElementById('merchantBalanceReason').value;
        
        const balanceResult = document.getElementById('merchantBalanceResult');
        const updateBtn = document.getElementById('updateMerchantBalanceBtn');
        
        // Validate inputs
        if (!merchantId) {
            showBalanceResult('error', 'Merchant ID is required');
            return;
        }
        
        if (goldAmount < 0 || diamondAmount < 0) {
            showBalanceResult('error', 'Amounts cannot be negative');
            return;
        }
        
        if (goldAmount === 0 && diamondAmount === 0) {
            showBalanceResult('error', 'Please enter at least one coin amount');
            return;
        }
        
        // Prepare request data
        const requestData = {
            admin_id: parseInt(adminId),
            merchant_id: parseInt(merchantId),
            action: operation,
            gold_coins: goldAmount,
            diamond_coins: diamondAmount,
            reason: reason
        };
        
        // Show loading state
        updateBtn.disabled = true;
        updateBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Updating...';
        
        console.log('🔄 Starting merchant balance update...', requestData);
        
        // Make API call
        fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.UPDATE_MERCHANT_BALANCE}`, {
            method: 'POST',
            headers: {
                'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
                'Content-Type': 'application/json'
            },
            body: JSON.stringify(requestData)
        })
        .then(response => {
            console.log('📥 Raw merchant balance response:', response);
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            return response.text().then(text => {
                console.log('📦 Raw merchant response text:', text);
                try {
                    return JSON.parse(text);
                } catch (e) {
                    console.error('❌ JSON parse error:', e);
                    throw new Error('Invalid JSON response from server');
                }
            });
        })
        .then(data => {
            console.log('✅ Parsed merchant balance response:', data);
            balanceResult.style.display = 'block';
            
            if (data.status === 'success') {
                balanceResult.className = 'alert alert-success mt-3';
                balanceResult.innerHTML = `
                    <i class="fas fa-check-circle me-2"></i> ${data.message}
                    <div class="mt-2">
                        <strong>Gold Coins:</strong> ${data.data.changes.gold_coins >= 0 ? '+' : ''}${data.data.changes.gold_coins}<br>
                        <strong>Diamond Coins:</strong> ${data.data.changes.diamond_coins >= 0 ? '+' : ''}${data.data.changes.diamond_coins}
                    </div>
                `;
                
                // Update current balance display
                document.getElementById('merchantCurrentGoldCoins').textContent = parseFloat(data.data.new_balance.gold_coins).toFixed(2);
                document.getElementById('merchantCurrentDiamondCoins').textContent = parseFloat(data.data.new_balance.diamond_coins).toFixed(2);
                
                // Clear form
                document.getElementById('merchantBalanceGold').value = '0';
                document.getElementById('merchantBalanceDiamond').value = '0';
                document.getElementById('merchantBalanceReason').value = '';
            } else {
                balanceResult.className = 'alert alert-danger mt-3';
                balanceResult.innerHTML = `<i class="fas fa-exclamation-triangle me-2"></i> ${data.message}`;
            }
        })
        .catch(error => {
            console.error('❌ Merchant balance update error:', error);
            balanceResult.style.display = 'block';
            balanceResult.className = 'alert alert-danger mt-3';
            balanceResult.innerHTML = `<i class="fas fa-exclamation-triangle me-2"></i> Failed to update balance: ${error.message}`;
        })
        .finally(() => {
            updateBtn.disabled = false;
            updateBtn.innerHTML = '<i class="fas fa-sync-alt me-1"></i> Update Balance';
        });
    }
    
    // Function to show balance result
    function showBalanceResult(type, message) {
        const balanceResult = document.getElementById('merchantBalanceResult');
        balanceResult.style.display = 'block';
        balanceResult.className = `alert alert-${type === 'success' ? 'success' : 'danger'} mt-3`;
        balanceResult.innerHTML = `
            <i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-triangle'} me-2"></i>
            ${message}
        `;
    }
    
    // Function to set transaction filter
    function setTransactionFilter(filter) {
        currentTransactionFilter = filter;
        
        // Update active button
        document.querySelectorAll('[data-filter]').forEach(button => {
            button.classList.remove('active');
        });
        document.querySelector(`[data-filter="${filter}"]`).classList.add('active');
        
        // Reset to first page
        currentTransactionPage = 1;
        
        // Filter and display transactions
        filterTransactions();
    }
    
    // Function to filter transactions
    function filterTransactions() {
        const searchTerm = document.getElementById('transactionSearch').value.toLowerCase();
        
        let filteredTransactions = currentTransactions;
        
        // Apply type filter
        if (currentTransactionFilter !== 'all') {
            filteredTransactions = filteredTransactions.filter(transaction => 
                transaction.currency === currentTransactionFilter
            );
        }
        
        // Apply search filter
        if (searchTerm) {
            filteredTransactions = filteredTransactions.filter(transaction => 
                transaction.description.toLowerCase().includes(searchTerm) ||
                transaction.reference.toLowerCase().includes(searchTerm) ||
                transaction.type.toLowerCase().includes(searchTerm)
            );
        }
        
        // Display filtered transactions
        displayTransactions(filteredTransactions);
    }
    
    // Function to display transactions
    function displayTransactions(transactions) {
        const tableBody = document.getElementById('merchantTransactionsTableBody');
        const summary = document.getElementById('transactionsSummary');
        const pagination = document.getElementById('transactionsPagination');
        
        if (!transactions || transactions.length === 0) {
            tableBody.innerHTML = `
                <tr>
                    <td colspan="8" class="text-center text-muted">
                        <i class="fas fa-receipt"></i> No transactions found
                    </td>
                </tr>
            `;
            summary.textContent = 'Showing 0 transactions';
            pagination.innerHTML = '';
            return;
        }
        
        // Calculate pagination
        const totalPages = Math.ceil(transactions.length / TRANSACTIONS_PER_PAGE);
        const startIndex = (currentTransactionPage - 1) * TRANSACTIONS_PER_PAGE;
        const endIndex = Math.min(startIndex + TRANSACTIONS_PER_PAGE, transactions.length);
        const pageTransactions = transactions.slice(startIndex, endIndex);
        
        // Display transactions
        let html = '';
        pageTransactions.forEach(transaction => {
            const transactionDate = new Date(transaction.created_at || transaction.date);
            const formattedDate = transactionDate.toLocaleString();
            
            const amountClass = transaction.amount >= 0 ? 'text-success' : 'text-danger';
            const amountSign = transaction.amount >= 0 ? '+' : '';
            
            const statusBadge = transaction.status === 'completed' ? 
                '<span class="badge bg-success">Completed</span>' :
                transaction.status === 'pending' ? 
                '<span class="badge bg-warning">Pending</span>' :
                '<span class="badge bg-danger">Failed</span>';
            
            html += `
                <tr>
                    <td><small>${transaction.id}</small></td>
                    <td><span class="badge bg-secondary">${transaction.type}</span></td>
                    <td class="${amountClass}"><strong>${amountSign}${transaction.amount}</strong></td>
                    <td>
                        ${transaction.currency === 'gold' ? 
                            '<i class="fas fa-coins text-warning me-1"></i> Gold' : 
                            '<i class="fas fa-gem text-info me-1"></i> Diamond'}
                    </td>
                    <td>${transaction.description}</td>
                    <td><small>${formattedDate}</small></td>
                    <td>${statusBadge}</td>
                    <td><small><code>${transaction.reference || 'N/A'}</code></small></td>
                </tr>
            `;
        });
        
        tableBody.innerHTML = html;
        
        // Update summary
        summary.textContent = `Showing ${startIndex + 1}-${endIndex} of ${transactions.length} transactions`;
        
        // Update pagination
        let paginationHtml = '';
        
        // Previous button
        if (currentTransactionPage > 1) {
            paginationHtml += `
                <li class="page-item">
                    <a class="page-link" href="#" data-page="${currentTransactionPage - 1}">Previous</a>
                </li>
            `;
        }
        
        // Page numbers
        for (let i = 1; i <= totalPages; i++) {
            paginationHtml += `
                <li class="page-item ${i === currentTransactionPage ? 'active' : ''}">
                    <a class="page-link" href="#" data-page="${i}">${i}</a>
                </li>
            `;
        }
        
        // Next button
        if (currentTransactionPage < totalPages) {
            paginationHtml += `
                <li class="page-item">
                    <a class="page-link" href="#" data-page="${currentTransactionPage + 1}">Next</a>
                </li>
            `;
        }
        
        pagination.innerHTML = paginationHtml;
        
        // Add event listeners to pagination links
        pagination.querySelectorAll('.page-link').forEach(link => {
            link.addEventListener('click', function(e) {
                e.preventDefault();
                currentTransactionPage = parseInt(this.getAttribute('data-page'));
                filterTransactions();
            });
        });
    }
    
    // Function to export transactions
    function exportTransactions() {
        if (currentTransactions.length === 0) {
            alert('No transactions to export');
            return;
        }
        
        // Create CSV content
        let csvContent = 'ID,Type,Amount,Currency,Description,Date,Status,Reference\n';
        
        currentTransactions.forEach(transaction => {
            const date = new Date(transaction.created_at || transaction.date).toLocaleString();
            csvContent += `"${transaction.id}","${transaction.type}","${transaction.amount}","${transaction.currency}","${transaction.description}","${date}","${transaction.status}","${transaction.reference || ''}"\n`;
        });
        
        // Create download link
        const blob = new Blob([csvContent], { type: 'text/csv' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = `merchant-${currentMerchantId}-transactions-${new Date().toISOString().split('T')[0]}.csv`;
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        URL.revokeObjectURL(url);
    }
});

// Global functions for button actions

// ✅ Merchant Status Management Functions
function openMerchantStatusModal(merchantId, merchantName, merchantEmail, currentStatus) {
    console.log('🟢 [openMerchantStatusModal] Triggered for Merchant:', merchantName, '| ID:', merchantId);

    // Update modal content
    document.getElementById('merchantStatusModalLabel').textContent = `Merchant Status: ${merchantName}`;
    document.getElementById('merchantStatusInfo').innerHTML = `
        <strong>Merchant ID:</strong> ${merchantId}<br>
        <strong>Name:</strong> ${merchantName}<br>
        <strong>Email:</strong> ${merchantEmail}<br>
        <strong>Current Status:</strong> ${currentStatus === 1 ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-secondary">Inactive</span>'}
    `;
    
    document.getElementById('statusMerchantId').value = merchantId;
    document.getElementById('merchantStatus').value = currentStatus;
    document.getElementById('statusReason').value = '';
    document.getElementById('statusResult').style.display = 'none';
    
    // Show modal
    const merchantStatusModal = new bootstrap.Modal(document.getElementById('merchantStatusModal'));
    merchantStatusModal.show();
}

// ✅ Merchant Balance Management Functions
function openMerchantBalanceModal(merchantId, merchantName) {
    console.log('🟢 [openMerchantBalanceModal] Triggered for Merchant:', merchantName, '| ID:', merchantId);

    const url = `${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.GET_ALL_MERCHANTS}?merchant_id=${merchantId}`;
    console.log('📡 Fetching merchant balance from URL:', url);

    fetch(url, {
        method: 'GET',
        headers: {
            'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
            'Content-Type': 'application/json'
        }
    })
    .then(response => {
        console.log('📥 Raw response object:', response);
        return response.json();
    })
    .then(data => {
        console.log('📦 Parsed response data:', data);

        if (data.status === 'success' && data.merchants && data.merchants.length > 0) {
            console.log('✅ Merchant data fetch successful');
            const merchant = data.merchants.find(m => m.id == merchantId) || data.merchants[0];
            console.log('💰 Merchant balance data:', merchant);
            
            // Update modal content
            document.getElementById('merchantBalanceModalLabel').textContent = `Balance: ${merchantName}`;
            console.log('📝 Modal Label Updated:', `Balance: ${merchantName}`);

            const infoHTML = `
                <strong>Merchant:</strong> ${merchantName}<br>
                <strong>Merchant ID:</strong> ${merchantId}
            `;
            document.getElementById('merchantBalanceInfo').innerHTML = infoHTML;
            console.log('ℹ️ Balance merchant info updated:', infoHTML);
            
            // Update current balance display
            const gold = parseFloat(merchant.gold_coins || 0).toFixed(2);
            const diamond = parseFloat(merchant.diamond_coins || 0).toFixed(2);
            document.getElementById('merchantCurrentGoldCoins').textContent = gold;
            document.getElementById('merchantCurrentDiamondCoins').textContent = diamond;
            console.log('💎 Current balances set | Gold:', gold, '| Diamond:', diamond);

            // Fill form fields
            document.getElementById('merchantBalanceId').value = merchantId;
            document.getElementById('merchantBalanceGold').value = '0';
            document.getElementById('merchantBalanceDiamond').value = '0';
            document.getElementById('merchantBalanceReason').value = '';
            console.log('🧾 Balance adjustment fields initialized');

            document.getElementById('merchantBalanceResult').style.display = 'none';
            console.log('📴 Result section hidden for new load');
            
            // Show modal
            const balanceModal = new bootstrap.Modal(document.getElementById('merchantBalanceModal'));
            balanceModal.show();
            console.log('🪟 Balance modal displayed');
        } else {
            console.warn('⚠️ Failed to load merchant balance:', data.message);
            alert('Failed to load merchant balance: ' + data.message);
        }
    })
    .catch(error => {
        console.error('❌ Error loading merchant balance:', error);
        alert('Failed to load merchant balance: ' + error.message);
    });
}

// ✅ Merchant Transactions Functions
function openMerchantTransactionsModal(merchantId, merchantName) {
    console.log('🟢 [openMerchantTransactionsModal] Triggered for Merchant:', merchantName, '| ID:', merchantId);
    
    currentMerchantId = merchantId;

    const url = `${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.GET_MERCHANT_TRANSACTIONS}?merchant_id=${merchantId}`;
    console.log('📡 Fetching merchant transactions from URL:', url);

    fetch(url, {
        method: 'GET',
        headers: {
            'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
            'Content-Type': 'application/json'
        }
    })
    .then(response => {
        console.log('📥 Raw response object:', response);
        return response.json();
    })
    .then(data => {
        console.log('📦 Parsed response data:', data);

        if (data.status === 'success') {
            console.log('✅ Transactions data fetch successful');
            currentTransactions = data.transactions || [];
            console.log('📊 Merchant transactions data:', currentTransactions);
            
            // Update modal content
            document.getElementById('merchantTransactionsModalLabel').textContent = `Transactions: ${merchantName}`;
            console.log('📝 Modal Label Updated:', `Transactions: ${merchantName}`);

            const infoHTML = `
                <strong>Merchant:</strong> ${merchantName}<br>
                <strong>Merchant ID:</strong> ${merchantId}<br>
                <strong>Total Transactions:</strong> ${currentTransactions.length}
            `;
            document.getElementById('merchantTransactionsInfo').innerHTML = infoHTML;
            console.log('ℹ️ Transactions merchant info updated:', infoHTML);

            // Reset filters and search
            currentTransactionFilter = 'all';
            currentTransactionPage = 1;
            document.getElementById('transactionSearch').value = '';
            
            // Update active filter button
            document.querySelectorAll('[data-filter]').forEach(button => {
                button.classList.remove('active');
            });
            document.querySelector('[data-filter="all"]').classList.add('active');
            
            // Display transactions
            filterTransactions();
            
            // Show modal
            const transactionsModal = new bootstrap.Modal(document.getElementById('merchantTransactionsModal'));
            transactionsModal.show();
            console.log('🪟 Transactions modal displayed');
        } else {
            console.warn('⚠️ Failed to load merchant transactions:', data.message);
            alert('Failed to load merchant transactions: ' + data.message);
        }
    })
    .catch(error => {
        console.error('❌ Error loading merchant transactions:', error);
        alert('Failed to load merchant transactions: ' + error.message);
    });
}
</script>

<style>
.table-responsive {
    border-radius: 0.375rem;
 
}

.table td {
    vertical-align: middle;
}

.badge {
    font-size: 0.75em;
}

.btn-group-sm .btn {
    padding: 0.25rem 0.5rem;
}

@media (max-width: 768px) {
    .table-responsive {
        font-size: 0.875rem;
    }
    
    .btn-group-sm .btn {
        padding: 0.2rem 0.4rem;
    }
}

.modal-header {
    border-bottom: none;
}

.modal-footer {
    border-top: none;
}

.merchant-container {
    max-width: 100%;
    margin: 0 auto;
}

.page-item.active .page-link {
    background-color: #0d6efd;
    border-color: #0d6efd;
}
</style>

<?php
foot();
?>
