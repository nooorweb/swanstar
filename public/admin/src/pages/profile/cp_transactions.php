<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

// Ensure logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: ../../../login/');
    exit();
}

if (!check_access('cp_transactions')) {
    echo '<div class="alert alert-danger m-4">You do not have permission to access CP Transactions.</div>';
    foot();
    exit;
}

head();
?>

<h1 class="mb-4">CP Transactions</h1>

<div class="card shadow-sm mb-4">
    <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
        <h5 class="mb-0"><i class="mdi mdi-heart-multiple me-2"></i>All CP (Couple) Transactions</h5>
        <button class="btn btn-light btn-sm" id="refreshTransactions">
            <i class="fas fa-sync-alt"></i> Refresh
        </button>
    </div>
    <div class="card-body">
        <!-- Filters -->
        <div class="row mb-3">
            <div class="col-md-3">
                <label class="form-label">Filter by CP User ID</label>
                <input type="number" class="form-control" id="cpUserIdFilter" placeholder="CP User ID">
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
            <div class="col-md-3">
                <label class="form-label">Search</label>
                <input type="text" class="form-control" id="searchInput" placeholder="Search by name, email...">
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
                        <h6 class="card-title">Total Diamonds</h6>
                        <h3 id="totalDiamonds">0</h3>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card bg-warning text-white">
                    <div class="card-body">
                        <h6 class="card-title">This Week's Top CP</h6>
                        <h5 id="topCPCount">0</h5>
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
                        <th>Sender</th>
                        <th>CP User</th>
                        <th>CP Partner</th>
                        <th>Gift</th>
                        <th>Amount</th>
                        <th>Room/Seat</th>
                        <th>Date</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="transactionsTableBody">
                    <tr>
                        <td colspan="9" class="text-center">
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
const CP_TRANSACTIONS_API = ((window.ADMIN_APP_CONFIG && window.ADMIN_APP_CONFIG.apiBaseUrl)
    ? window.ADMIN_APP_CONFIG.apiBaseUrl
    : window.location.origin) + '/get_cp_transactions.php';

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
    
    $('#cpUserIdFilter, #startDateFilter, #endDateFilter').on('keypress', function(e) {
        if (e.key === 'Enter') {
            applyFilters();
        }
    });
    
    $('#searchInput').on('keyup', function(e) {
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
        url: CP_TRANSACTIONS_API,
        method: 'GET',
        dataType: 'json',
        success: function(response) {
            hideLoading();
            
            if (response.status === 'success') {
                allTransactions = response.transactions || [];
                filteredTransactions = [...allTransactions];
                $('#apiStatus').text('Loaded ' + allTransactions.length + ' transactions');
                
                // Update summary
                updateSummary(response.summary, response.top_cp_rankings);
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

function updateSummary(summary, topRankings) {
    $('#totalTransactions').text(summary.total_transactions || 0);
    $('#totalDiamonds').text(formatNumber(summary.total_diamond_coins || 0));
    $('#topCPCount').text(topRankings ? topRankings.length : 0);
}

function formatNumber(num) {
    return parseFloat(num).toLocaleString('en-US', {minimumFractionDigits: 0, maximumFractionDigits: 2});
}

function applyFilters() {
    const cpUserId = $('#cpUserIdFilter').val();
    const startDate = $('#startDateFilter').val();
    const endDate = $('#endDateFilter').val();
    const searchTerm = $('#searchInput').val().toLowerCase();
    
    // Build query parameters
    let queryParams = {};
    if (cpUserId) queryParams.cp_user_id = cpUserId;
    if (startDate) queryParams.start_date = startDate;
    if (endDate) queryParams.end_date = endDate;
    
    showLoading();
    $('#apiStatus').text('Loading filtered data...');
    
    $.ajax({
        url: CP_TRANSACTIONS_API,
        method: 'GET',
        data: queryParams,
        dataType: 'json',
        success: function(response) {
            hideLoading();
            
            if (response.status === 'success') {
                allTransactions = response.transactions || [];
                
                // Apply search filter
                if (searchTerm) {
                    filteredTransactions = allTransactions.filter(function(transaction) {
                        return (
                            (transaction.sender_username && transaction.sender_username.toLowerCase().includes(searchTerm)) ||
                            (transaction.cp_username && transaction.cp_username.toLowerCase().includes(searchTerm)) ||
                            (transaction.cp_partner_username && transaction.cp_partner_username.toLowerCase().includes(searchTerm)) ||
                            (transaction.gift_name && transaction.gift_name.toLowerCase().includes(searchTerm)) ||
                            (transaction.sender_email && transaction.sender_email.toLowerCase().includes(searchTerm)) ||
                            (transaction.cp_email && transaction.cp_email.toLowerCase().includes(searchTerm))
                        );
                    });
                } else {
                    filteredTransactions = [...allTransactions];
                }
                
                $('#apiStatus').text('Loaded ' + filteredTransactions.length + ' filtered transactions');
                
                // Update summary
                updateSummary(response.summary, response.top_cp_rankings);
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
        tableHtml = '<tr><td colspan="9" class="text-center">No transactions found</td></tr>';
    } else {
        pageData.forEach(function(transaction) {
            const coinBadge = transaction.coin_type === 'diamond' 
                ? `<span class="badge bg-primary">${formatNumber(transaction.gift_price || 0)} 💎</span>`
                : `<span class="badge bg-warning">${formatNumber(transaction.gift_price || 0)} 🪙</span>`;
            
            tableHtml += `
                <tr>
                    <td>${transaction.transaction_id}</td>
                    <td>
                        <div>
                            <strong>${transaction.sender_username || 'N/A'}</strong><br>
                            <small class="text-muted">ID: ${transaction.sender_id}</small>
                        </div>
                    </td>
                    <td>
                        <div>
                            <strong>${transaction.cp_username || 'N/A'}</strong><br>
                            <small class="text-muted">ID: ${transaction.cp_user_id}</small>
                        </div>
                    </td>
                    <td>
                        <div>
                            <strong>${transaction.cp_partner_username || 'N/A'}</strong><br>
                            <small class="text-muted">${transaction.cp_maker ? 'ID: ' + transaction.cp_maker : 'No partner'}</small>
                        </div>
                    </td>
                    <td>${transaction.gift_name || 'N/A'}</td>
                    <td>${coinBadge}</td>
                    <td>
                        ${transaction.room_id ? `Room: ${transaction.room_id}` : 'N/A'}<br>
                        ${transaction.seat_number ? `Seat: ${transaction.seat_number}` : ''}
                    </td>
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
                <p><span class="badge bg-primary">${transaction.transaction_type || 'gift'}</span></p>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label"><strong>Sender ID</strong></label>
                <p>${transaction.sender_id || 'N/A'}</p>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label"><strong>Sender Name</strong></label>
                <p>${transaction.sender_username || 'N/A'}</p>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label"><strong>Sender Email</strong></label>
                <p>${transaction.sender_email || 'N/A'}</p>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label"><strong>Sender Country</strong></label>
                <p>${transaction.sender_country || 'N/A'}</p>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label"><strong>CP User ID</strong></label>
                <p>${transaction.cp_user_id || 'N/A'}</p>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label"><strong>CP User Name</strong></label>
                <p>${transaction.cp_username || 'N/A'}</p>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label"><strong>CP User Email</strong></label>
                <p>${transaction.cp_email || 'N/A'}</p>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label"><strong>CP User Country</strong></label>
                <p>${transaction.cp_country || 'N/A'}</p>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label"><strong>CP Partner ID</strong></label>
                <p>${transaction.cp_maker || 'N/A'}</p>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label"><strong>CP Partner Name</strong></label>
                <p>${transaction.cp_partner_username || 'N/A'}</p>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label"><strong>Gift Name</strong></label>
                <p>${transaction.gift_name || 'N/A'}</p>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label"><strong>Gift Price</strong></label>
                <p><span class="badge bg-${transaction.coin_type === 'diamond' ? 'primary' : 'warning'} fs-6">
                    ${formatNumber(transaction.gift_price || 0)} ${transaction.coin_type === 'diamond' ? '💎' : '🪙'}
                </span></p>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label"><strong>Coin Type</strong></label>
                <p><span class="badge bg-secondary">${transaction.coin_type || 'N/A'}</span></p>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label"><strong>Room ID</strong></label>
                <p>${transaction.room_id || 'N/A'}</p>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label"><strong>Seat Number</strong></label>
                <p>${transaction.seat_number || 'N/A'}</p>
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
            <td colspan="9" class="text-center">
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