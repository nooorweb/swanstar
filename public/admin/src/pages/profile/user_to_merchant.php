<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

// Ensure logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: ../../../login/');
    exit();
}

head();
?>

<h1 class="mb-4">User to Merchant Diamond Transactions</h1>

<div class="card shadow-sm mb-4">
    <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
        <h5 class="mb-0"><i class="mdi mdi-diamond-stone me-2"></i>All User to Merchant Transactions</h5>
        <button class="btn btn-light btn-sm" id="refreshTransactions">
            <i class="fas fa-sync-alt"></i> Refresh
        </button>
    </div>
    <div class="card-body">
        <!-- Filters -->
        <div class="row mb-3">
            <div class="col-md-3">
                <label class="form-label">Filter by User ID</label>
                <input type="number" class="form-control" id="userIdFilter" placeholder="User ID">
            </div>
            <div class="col-md-3">
                <label class="form-label">Filter by Merchant ID</label>
                <input type="number" class="form-control" id="merchantIdFilter" placeholder="Merchant ID">
            </div>
            <div class="col-md-2">
                <label class="form-label">Start Date</label>
                <input type="date" class="form-control" id="startDateFilter">
            </div>
            <div class="col-md-2">
                <label class="form-label">End Date</label>
                <input type="date" class="form-control" id="endDateFilter">
            </div>
            <div class="col-md-2 d-flex align-items-end">
                <button class="btn btn-primary w-100" id="applyFilters">
                    <i class="fas fa-filter me-1"></i> Apply
                </button>
            </div>
        </div>

        <!-- Summary Cards -->
        <div class="row mb-3">
            <div class="col-md-4">
                <div class="card bg-info text-white">
                    <div class="card-body">
                        <h6 class="card-title">Total Transactions</h6>
                        <h3 id="totalTransactions">0</h3>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card bg-success text-white">
                    <div class="card-body">
                        <h6 class="card-title">Total Diamonds Sent</h6>
                        <h3 id="totalDiamonds">0</h3>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card bg-warning text-white">
                    <div class="card-body">
                        <h6 class="card-title">Total Gold Received</h6>
                        <h3 id="totalGold">0</h3>
                    </div>
                </div>
            </div>
        </div>

        <div class="alert alert-info d-flex align-items-center mb-3" id="apiStatusAlert" style="display: none;">
            <i class="mdi mdi-information me-2"></i>
            <div>
                <strong>Status:</strong>
                <span id="apiStatus">Loading...</span>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-striped table-hover" id="transactionsTable">
                <thead class="table-dark">
                    <tr>
                        <th>Transaction ID</th>
                        <th>User</th>
                        <th>Merchant</th>
                        <th>Diamonds Sent</th>
                        <th>Gold Received</th>
                        <th>Date</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="transactionsTableBody">
                    <tr>
                        <td colspan="7" class="text-center">
                            <div class="spinner-border text-primary" role="status">
                                <span class="visually-hidden">Loading...</span>
                            </div>
                            <p class="mt-2">Loading transactions...</p>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <div class="d-flex justify-content-between align-items-center mt-3">
            <div class="text-muted" id="tableInfo">
                Showing 0 to 0 of 0 entries
            </div>
            <div id="pagination" class="d-flex gap-2">
                <!-- Pagination buttons will be generated here -->
            </div>
        </div>
    </div>
</div>

<!-- View Transaction Details Modal -->
<div class="modal fade" id="viewTransactionModal" tabindex="-1" aria-labelledby="viewTransactionModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-info text-white">
                <h5 class="modal-title" id="viewTransactionModalLabel">
                    <i class="mdi mdi-eye me-2"></i>Transaction Details
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="transactionDetailsContent">
                <!-- Transaction details will be loaded here -->
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
let allTransactions = [];
let filteredTransactions = [];
let currentPage = 1;
let itemsPerPage = 10;

$(document).ready(function() {
    loadTransactionData();
    
    $('#refreshTransactions').click(function() {
        loadTransactionData();
    });
    
    $('#applyFilters').click(function() {
        applyFilters();
    });
    
    $('#userIdFilter, #merchantIdFilter, #startDateFilter, #endDateFilter').on('keypress', function(e) {
        if (e.key === 'Enter') {
            applyFilters();
        }
    });
});

function loadTransactionData() {
    showLoading();
    $('#apiStatusAlert').show();
    $('#apiStatus').text('Loading...');
    
    $.ajax({
        url: 'https://swanstarvoice.online/get_user_to_merchant_transactions.php',
        method: 'GET',
        dataType: 'json',
        success: function(response) {
            hideLoading();
            
            if (response.status === 'success') {
                allTransactions = response.transactions || [];
                filteredTransactions = [...allTransactions];
                $('#apiStatus').text('Loaded ' + allTransactions.length + ' transactions');
                
                // Update summary
                updateSummary(response.summary);
                displayTableData();
            } else {
                $('#apiStatus').text('Error: ' + response.message);
                showError('Failed to load transaction data: ' + response.message);
            }
        },
        error: function(xhr, status, error) {
            hideLoading();
            $('#apiStatus').text('Error loading data');
            showError('Network error occurred while loading data');
        }
    });
}

function updateSummary(summary) {
    $('#totalTransactions').text(summary.total_transactions || 0);
    $('#totalDiamonds').text(formatNumber(summary.total_diamond_coins_sent || 0));
    $('#totalGold').text(formatNumber(summary.total_gold_coins_received || 0));
}

function formatNumber(num) {
    return parseFloat(num).toLocaleString('en-US', {minimumFractionDigits: 0, maximumFractionDigits: 2});
}

function applyFilters() {
    const userId = $('#userIdFilter').val();
    const merchantId = $('#merchantIdFilter').val();
    const startDate = $('#startDateFilter').val();
    const endDate = $('#endDateFilter').val();
    
    // Build query parameters
    let queryParams = {};
    if (userId) queryParams.user_id = userId;
    if (merchantId) queryParams.merchant_id = merchantId;
    if (startDate) queryParams.start_date = startDate;
    if (endDate) queryParams.end_date = endDate;
    
    showLoading();
    $('#apiStatus').text('Loading filtered data...');
    
    $.ajax({
        url: 'https://swanstarvoice.online/get_user_to_merchant_transactions.php',
        method: 'GET',
        data: queryParams,
        dataType: 'json',
        success: function(response) {
            hideLoading();
            
            if (response.status === 'success') {
                allTransactions = response.transactions || [];
                filteredTransactions = [...allTransactions];
                $('#apiStatus').text('Loaded ' + allTransactions.length + ' filtered transactions');
                
                // Update summary
                updateSummary(response.summary);
                currentPage = 1;
                displayTableData();
            } else {
                $('#apiStatus').text('Error: ' + response.message);
                showError('Failed to load filtered data: ' + response.message);
            }
        },
        error: function(xhr, status, error) {
            hideLoading();
            $('#apiStatus').text('Error loading filtered data');
            showError('Network error occurred while loading filtered data');
        }
    });
}

function displayTableData() {
    const start = (currentPage - 1) * itemsPerPage;
    const end = start + itemsPerPage;
    const pageData = filteredTransactions.slice(start, end);
    
    let tableHtml = '';
    
    if (pageData.length === 0) {
        tableHtml = '<tr><td colspan="7" class="text-center">No transactions found</td></tr>';
    } else {
        pageData.forEach(function(transaction) {
            tableHtml += `
                <tr>
                    <td>${transaction.transaction_id}</td>
                    <td>
                        <div>
                            <strong>${transaction.user_username || 'N/A'}</strong><br>
                            <small class="text-muted">ID: ${transaction.user_id}</small><br>
                            <small class="text-muted">${transaction.user_country || 'N/A'}</small>
                        </div>
                    </td>
                    <td>
                        <div>
                            <strong>${transaction.merchant_username || 'N/A'}</strong><br>
                            <small class="text-muted">ID: ${transaction.merchant_id}</small><br>
                            <small class="text-muted">${transaction.merchant_country || 'N/A'}</small>
                        </div>
                    </td>
                    <td><span class="badge bg-primary">${formatNumber(transaction.diamond_coins_sent || 0)} 💎</span></td>
                    <td><span class="badge bg-warning">${formatNumber(transaction.gold_coins_sent || 0)} 🪙</span></td>
                    <td>${formatDate(transaction.transaction_date)}</td>
                    <td>
                        <button class="btn btn-sm btn-info" onclick="viewTransaction(${transaction.transaction_id})">
                            <i class="mdi mdi-eye"></i> View
                        </button>
                    </td>
                </tr>
            `;
        });
    }
    
    $('#transactionsTableBody').html(tableHtml);
    updatePagination();
    updateTableInfo();
}

function viewTransaction(transactionId) {
    const transaction = allTransactions.find(t => t.transaction_id === transactionId);
    if (!transaction) {
        showError('Transaction not found');
        return;
    }
    
    const detailsHtml = `
        <div class="row">
            <div class="col-md-6 mb-3">
                <label class="form-label"><strong>Transaction ID</strong></label>
                <p>${transaction.transaction_id}</p>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label"><strong>Transaction Type</strong></label>
                <p><span class="badge bg-primary">${transaction.transaction_type || 'user_to_merchant'}</span></p>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label"><strong>User ID</strong></label>
                <p>${transaction.user_id || 'N/A'}</p>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label"><strong>User Name</strong></label>
                <p>${transaction.user_username || 'N/A'}</p>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label"><strong>User Email</strong></label>
                <p>${transaction.user_email || 'N/A'}</p>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label"><strong>User Country</strong></label>
                <p>${transaction.user_country || 'N/A'}</p>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label"><strong>Merchant ID</strong></label>
                <p>${transaction.merchant_id || 'N/A'}</p>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label"><strong>Merchant Name</strong></label>
                <p>${transaction.merchant_username || 'N/A'}</p>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label"><strong>Merchant Email</strong></label>
                <p>${transaction.merchant_email || 'N/A'}</p>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label"><strong>Merchant Country</strong></label>
                <p>${transaction.merchant_country || 'N/A'}</p>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label"><strong>Diamonds Sent</strong></label>
                <p><span class="badge bg-primary fs-6">${formatNumber(transaction.diamond_coins_sent || 0)} 💎</span></p>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label"><strong>Gold Received</strong></label>
                <p><span class="badge bg-warning fs-6">${formatNumber(transaction.gold_coins_sent || 0)} 🪙</span></p>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label"><strong>Transaction Date</strong></label>
                <p>${formatDate(transaction.transaction_date)}</p>
            </div>
        </div>
    `;
    
    $('#transactionDetailsContent').html(detailsHtml);
    $('#viewTransactionModal').modal('show');
}

function formatDate(dateString) {
    if (!dateString) return 'N/A';
    const date = new Date(dateString);
    return date.toLocaleString();
}

function updatePagination() {
    const totalPages = Math.ceil(filteredTransactions.length / itemsPerPage);
    let paginationHtml = '';
    
    if (totalPages <= 1) {
        $('#pagination').html('');
        return;
    }
    
    // Previous button
    paginationHtml += `
        <button class="btn btn-sm btn-outline-primary" onclick="changePage(${currentPage - 1})" 
                ${currentPage === 1 ? 'disabled' : ''}>
            &lt;
        </button>
    `;
    
    // Page numbers
    for (let i = 1; i <= totalPages; i++) {
        if (i === 1 || i === totalPages || (i >= currentPage - 2 && i <= currentPage + 2)) {
            paginationHtml += `
                <button class="btn btn-sm ${currentPage === i ? 'btn-primary' : 'btn-outline-primary'}" 
                        onclick="changePage(${i})">
                    ${i}
                </button>
            `;
        } else if (i === currentPage - 3 || i === currentPage + 3) {
            paginationHtml += `<span class="px-2">...</span>`;
        }
    }
    
    // Next button
    paginationHtml += `
        <button class="btn btn-sm btn-outline-primary" onclick="changePage(${currentPage + 1})" 
                ${currentPage === totalPages ? 'disabled' : ''}>
            &gt;
        </button>
    `;
    
    $('#pagination').html(paginationHtml);
}

function changePage(page) {
    const totalPages = Math.ceil(filteredTransactions.length / itemsPerPage);
    if (page >= 1 && page <= totalPages) {
        currentPage = page;
        displayTableData();
    }
}

function updateTableInfo() {
    const start = (currentPage - 1) * itemsPerPage + 1;
    const end = Math.min(currentPage * itemsPerPage, filteredTransactions.length);
    const total = filteredTransactions.length;
    
    $('#tableInfo').text(`Showing ${start} to ${end} of ${total} entries`);
}

function showLoading() {
    $('#transactionsTableBody').html(`
        <tr>
            <td colspan="7" class="text-center">
                <div class="spinner-border text-primary" role="status">
                    <span class="visually-hidden">Loading...</span>
                </div>
                <p class="mt-2">Loading transactions...</p>
            </td>
        </tr>
    `);
}

function hideLoading() {
    // Loading will be replaced by displayTableData
}

function showError(message) {
    alert(message);
}
</script>

<?php
foot();
?>
