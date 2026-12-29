






















<?php
include_once __DIR__ . '/../../config.php';  
include_once __DIR__ . '/../../function.php';

head();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>🎁 Gift Transactions History</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        :root {
            --primary-color: #6f42c1;
            --secondary-color: #20c997;
            --danger-color: #dc3545;
            --warning-color: #ffc107;
            --info-color: #17a2b8;
            --light-bg: #f8f9fa;
            --dark-bg: #343a40;
            --border-color: #dee2e6;
        }
        
        body {
            background-color: #f5f7fb;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        .navbar-custom {
            background: linear-gradient(135deg, var(--primary-color) 0%, #9c27b0 100%);
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        .card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.05);
            transition: transform 0.3s ease;
            margin-bottom: 20px;
        }
        
        .card:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 12px rgba(0,0,0,0.1);
        }
        
        .stat-card {
            border-left: 4px solid var(--primary-color);
        }
        
        .stat-card.gold {
            border-left-color: #ffc107;
        }
        
        .stat-card.diamond {
            border-left-color: #17a2b8;
        }
        
        .stat-card.total {
            border-left-color: #20c997;
        }
        
        .stat-icon {
            width: 50px;
            height: 50px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
        }
        
        .badge-gold {
            background-color: #ffc107;
            color: #212529;
        }
        
        .badge-diamond {
            background-color: #17a2b8;
            color: white;
        }
        
        .transaction-item {
            border-left: 3px solid var(--primary-color);
            padding: 15px;
            margin-bottom: 10px;
            background: white;
            border-radius: 8px;
            transition: all 0.3s ease;
        }
        
        .transaction-item:hover {
            background-color: #f8f9fa;
            transform: translateX(5px);
        }
        
        .gift-img {
            width: 60px;
            height: 60px;
            object-fit: cover;
            border-radius: 8px;
            border: 2px solid #dee2e6;
        }
        
        .filter-btn {
            border-radius: 20px;
            padding: 8px 20px;
            margin: 0 5px 10px 0;
        }
        
        .date-range {
            background: linear-gradient(135deg, #6f42c1 0%, #9c27b0 100%);
            color: white;
            padding: 15px;
            border-radius: 12px;
        }
        
        .pagination-custom .page-link {
            border-radius: 8px;
            margin: 0 3px;
            color: var(--primary-color);
            border: 1px solid var(--border-color);
        }
        
        .pagination-custom .page-item.active .page-link {
            background-color: var(--primary-color);
            border-color: var(--primary-color);
        }
        
        .top-user-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 20px;
        }
        
        .top-user-avatar {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            border: 3px solid white;
            object-fit: cover;
        }
        
        .loader {
            border: 5px solid #f3f3f3;
            border-top: 5px solid var(--primary-color);
            border-radius: 50%;
            width: 40px;
            height: 40px;
            animation: spin 1s linear infinite;
            margin: 50px auto;
        }
        
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        
        .tab-content {
            background: white;
            border-radius: 12px;
            padding: 20px;
            margin-top: 20px;
        }
        
        .nav-tabs .nav-link {
            border: none;
            color: #6c757d;
            font-weight: 500;
            border-radius: 8px 8px 0 0;
        }
        
        .nav-tabs .nav-link.active {
            background-color: white;
            color: var(--primary-color);
            border-bottom: 3px solid var(--primary-color);
        }
        
        .search-box {
            border-radius: 25px;
            border: 1px solid var(--border-color);
            padding: 10px 20px;
            width: 100%;
        }
        
        .time-badge {
            font-size: 0.8rem;
            background-color: #f1f3f5;
            color: #495057;
            padding: 3px 10px;
            border-radius: 15px;
        }
        
        .export-btn {
            background: linear-gradient(135deg, #20c997 0%, #17a2b8 100%);
            color: white;
            border: none;
            border-radius: 25px;
            padding: 10px 25px;
            font-weight: 500;
        }
        
        .filter-tag {
            background-color: #e9ecef;
            color: #495057;
            padding: 5px 10px;
            border-radius: 15px;
            font-size: 0.9rem;
            margin-right: 5px;
            margin-bottom: 5px;
            display: inline-block;
        }
        
        @media (max-width: 768px) {
            .stat-icon {
                width: 40px;
                height: 40px;
                font-size: 1.2rem;
            }
            
            .gift-img {
                width: 50px;
                height: 50px;
            }
        }
    </style>
</head>
<body>
    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg navbar-dark navbar-custom">
        <div class="container-fluid">
            <a class="navbar-brand" href="#">
                <i class="fas fa-gift me-2"></i>
                <strong>Gift Transactions Report</strong>
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <a class="nav-link active" href="#"><i class="fas fa-history me-1"></i> History</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#stats"><i class="fas fa-chart-bar me-1"></i> Stats</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#topUsers"><i class="fas fa-crown me-1"></i> Top Users</a>
                    </li>
                    <li class="nav-item">
                        <button class="btn btn-outline-light btn-sm ms-2" onclick="exportData()">
                            <i class="fas fa-download me-1"></i> Export
                        </button>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Main Container -->
    <div class="container-fluid mt-4">
        <!-- Filters Section -->
        <div class="row">
            <div class="col-lg-12">
                <div class="card">
                    <div class="card-body">
                        <h5 class="card-title"><i class="fas fa-filter me-2"></i>Filters</h5>
                        <div class="row">
                            <div class="col-md-3">
                                <div class="mb-3">
                                    <label class="form-label">Sender ID</label>
                                    <input type="number" class="form-control" id="senderId" placeholder="Enter sender ID">
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="mb-3">
                                    <label class="form-label">Receiver ID</label>
                                    <input type="number" class="form-control" id="receiverId" placeholder="Enter receiver ID">
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="mb-3">
                                    <label class="form-label">Gift ID</label>
                                    <input type="number" class="form-control" id="giftId" placeholder="Enter gift ID">
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="mb-3">
                                    <label class="form-label">Room ID</label>
                                    <input type="number" class="form-control" id="roomId" placeholder="Enter room ID">
                                </div>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-3">
                                <div class="mb-3">
                                    <label class="form-label">Coin Type</label>
                                    <select class="form-control" id="coinType">
                                        <option value="">All</option>
                                        <option value="gold">Gold</option>
                                        <option value="diamond">Diamond</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="mb-3">
                                    <label class="form-label">Date Range</label>
                                    <input type="text" class="form-control" id="dateRange" placeholder="Select date range">
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="mb-3">
                                    <label class="form-label">Sort By</label>
                                    <select class="form-control" id="sortBy">
                                        <option value="created_at">Date</option>
                                        <option value="gift_price">Price</option>
                                        <option value="sender_id">Sender</option>
                                        <option value="receiver_id">Receiver</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="mb-3">
                                    <label class="form-label">Sort Order</label>
                                    <select class="form-control" id="sortOrder">
                                        <option value="DESC">Descending</option>
                                        <option value="ASC">Ascending</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-12">
                                <div class="d-flex flex-wrap">
                                    <button class="btn btn-primary filter-btn" onclick="applyFilter('today')">
                                        <i class="fas fa-calendar-day me-1"></i> Today
                                    </button>
                                    <button class="btn btn-outline-primary filter-btn" onclick="applyFilter('weekly')">
                                        <i class="fas fa-calendar-week me-1"></i> This Week
                                    </button>
                                    <button class="btn btn-outline-primary filter-btn" onclick="applyFilter('monthly')">
                                        <i class="fas fa-calendar-alt me-1"></i> This Month
                                    </button>
                                    <button class="btn btn-outline-primary filter-btn" onclick="applyFilter('yearly')">
                                        <i class="fas fa-calendar me-1"></i> This Year
                                    </button>
                                    <button class="btn btn-outline-danger filter-btn ms-auto" onclick="clearFilters()">
                                        <i class="fas fa-times me-1"></i> Clear Filters
                                    </button>
                                    <button class="btn btn-success filter-btn" onclick="loadTransactions()">
                                        <i class="fas fa-search me-1"></i> Search
                                    </button>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Active Filters -->
                        <div class="mt-3" id="activeFilters" style="display: none;">
                            <small class="text-muted">Active Filters:</small>
                            <div id="filterTags"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Statistics Cards -->
        <div class="row" id="stats">
            <div class="col-md-3">
                <div class="card stat-card total">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h6 class="text-muted mb-2">Total Transactions</h6>
                                <h3 id="totalTransactions">0</h3>
                                <span class="text-success" id="todayCount">Today: 0</span>
                            </div>
                            <div class="stat-icon bg-primary text-white">
                                <i class="fas fa-exchange-alt"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card stat-card gold">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h6 class="text-muted mb-2">Gold Transactions</h6>
                                <h3 id="goldTransactions">0</h3>
                                <span class="text-muted" id="goldValue">Value: 0</span>
                            </div>
                            <div class="stat-icon bg-warning text-dark">
                                <i class="fas fa-coins"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card stat-card diamond">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h6 class="text-muted mb-2">Diamond Transactions</h6>
                                <h3 id="diamondTransactions">0</h3>
                                <span class="text-muted" id="diamondValue">Value: 0</span>
                            </div>
                            <div class="stat-icon bg-info text-white">
                                <i class="fas fa-gem"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card stat-card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h6 class="text-muted mb-2">Unique Users</h6>
                                <h3 id="uniqueUsers">0</h3>
                                <span class="text-muted" id="uniqueGifts">Gifts: 0</span>
                            </div>
                            <div class="stat-icon bg-success text-white">
                                <i class="fas fa-users"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Charts Row -->
        <div class="row">
            <div class="col-lg-8">
                <div class="card">
                    <div class="card-body">
                        <h5 class="card-title"><i class="fas fa-chart-line me-2"></i>Transaction Trend</h5>
                        <canvas id="transactionChart" height="250"></canvas>
                    </div>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="card">
                    <div class="card-body">
                        <h5 class="card-title"><i class="fas fa-chart-pie me-2"></i>Coin Type Distribution</h5>
                        <canvas id="coinChart" height="250"></canvas>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Top Users Section -->
        <div class="row" id="topUsers">
            <div class="col-lg-12">
                <div class="card">
                    <div class="card-body">
                        <h5 class="card-title"><i class="fas fa-crown me-2"></i>Top Users</h5>
                        <div class="row">
                            <!-- Top Senders -->
                            <div class="col-md-6">
                                <h6 class="text-center mb-3">🎁 Top Gift Senders</h6>
                                <div id="topSenders"></div>
                            </div>
                            <!-- Top Receivers -->
                            <div class="col-md-6">
                                <h6 class="text-center mb-3">💝 Top Gift Receivers</h6>
                                <div id="topReceivers"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Transactions Table -->
        <div class="row">
            <div class="col-lg-12">
                <div class="card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h5 class="card-title mb-0"><i class="fas fa-list me-2"></i>Transactions</h5>
                            <div class="d-flex align-items-center">
                                <span class="me-3 text-muted" id="showingResults">Showing 0 results</span>
                                <select class="form-control form-control-sm" id="limitSelect" style="width: auto;" onchange="changeLimit()">
                                    <option value="10">10 per page</option>
                                    <option value="25" selected>25 per page</option>
                                    <option value="50">50 per page</option>
                                    <option value="100">100 per page</option>
                                </select>
                            </div>
                        </div>
                        
                        <!-- Loading Spinner -->
                        <div id="loadingSpinner" class="text-center">
                            <div class="loader"></div>
                            <p class="mt-2">Loading transactions...</p>
                        </div>
                        
                        <!-- Transactions Container -->
                        <div id="transactionsContainer" style="display: none;">
                            <!-- Transactions will be loaded here -->
                        </div>
                        
                        <!-- Pagination -->
                        <div id="paginationContainer" class="mt-4"></div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Summary Info -->
        <div class="row">
            <div class="col-lg-12">
                <div class="card">
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-4">
                                <small class="text-muted">Total Value:</small>
                                <h4 id="totalValue">0</h4>
                            </div>
                            <div class="col-md-4">
                                <small class="text-muted">Average Gift Value:</small>
                                <h4 id="avgValue">0</h4>
                            </div>
                            <div class="col-md-4">
                                <small class="text-muted">Last Updated:</small>
                                <h6 id="lastUpdated">Loading...</h6>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
    <script>
        let currentPage = 1;
        let limit = 25;
        let totalPages = 1;
        let filters = {};
        let transactionChart = null;
        let coinChart = null;
        
        // Initialize date picker
        flatpickr("#dateRange", {
            mode: "range",
            dateFormat: "Y-m-d",
            placeholder: "Select date range"
        });
        
        // Load transactions on page load
        document.addEventListener('DOMContentLoaded', function() {
            loadTransactions();
        });
        
        function loadTransactions(page = 1) {
            currentPage = page;
            limit = parseInt(document.getElementById('limitSelect').value);
            
            // Collect filters
            filters = {
                sender_id: document.getElementById('senderId').value || null,
                receiver_id: document.getElementById('receiverId').value || null,
                gift_id: document.getElementById('giftId').value || null,
                room_id: document.getElementById('roomId').value || null,
                coin_type: document.getElementById('coinType').value || null,
                date_range: document.getElementById('dateRange').value || null,
                sort_by: document.getElementById('sortBy').value,
                sort_order: document.getElementById('sortOrder').value,
                page: currentPage,
                limit: limit
            };
            
            // Build query string
            let queryParams = [];
            for (let key in filters) {
                if (filters[key] !== null && filters[key] !== '') {
                    queryParams.push(`${key}=${encodeURIComponent(filters[key])}`);
                }
            }
            
            let queryString = queryParams.length > 0 ? '?' + queryParams.join('&') : '';
            let apiUrl = 'https://swanstarvoice.online/gift_transactions_report.php' + queryString;
            
            // Show loading
            document.getElementById('loadingSpinner').style.display = 'block';
            document.getElementById('transactionsContainer').style.display = 'none';
            
            // Fetch data
            fetch(apiUrl)
                .then(response => response.json())
                .then(data => {
                    if (data.status === 'success') {
                        updateStatistics(data);
                        renderTransactions(data.data.transactions);
                        renderPagination(data.data.pagination);
                        updateActiveFilters();
                        renderCharts(data.data.transactions);
                        renderTopUsers(data.data.transactions);
                    } else {
                        showError('Failed to load transactions');
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    showError('Failed to load transactions: ' + error.message);
                })
                .finally(() => {
                    document.getElementById('loadingSpinner').style.display = 'none';
                    document.getElementById('transactionsContainer').style.display = 'block';
                });
        }
        
        function updateStatistics(data) {
            // Update stats cards
            document.getElementById('totalTransactions').textContent = data.data.summary.total_transactions.toLocaleString();
            document.getElementById('todayCount').textContent = `Today: ${data.data.summary.today_transactions}`;
            
            // Find gold and diamond stats
            let goldStats = data.data.summary.by_coin_type.find(stat => stat.coin_type === 'gold') || {count: 0, total_value: 0};
            let diamondStats = data.data.summary.by_coin_type.find(stat => stat.coin_type === 'diamond') || {count: 0, total_value: 0};
            
            document.getElementById('goldTransactions').textContent = goldStats.count.toLocaleString();
            document.getElementById('goldValue').textContent = `Value: ${goldStats.total_value.toLocaleString()}`;
            
            document.getElementById('diamondTransactions').textContent = diamondStats.count.toLocaleString();
            document.getElementById('diamondValue').textContent = `Value: ${diamondStats.total_value.toLocaleString()}`;
            
            document.getElementById('uniqueUsers').textContent = data.data.summary.unique_senders.toLocaleString();
            document.getElementById('uniqueGifts').textContent = `Gifts: ${data.data.summary.unique_gifts}`;
            
            // Update showing results
            let showing = data.data.pagination.transactions_per_page;
            let total = data.data.pagination.total_transactions;
            let start = ((currentPage - 1) * limit) + 1;
            let end = Math.min(start + showing - 1, total);
            document.getElementById('showingResults').textContent = `Showing ${start}-${end} of ${total} transactions`;
            
            // Update total value
            let totalValue = 0;
            data.data.summary.by_coin_type.forEach(stat => {
                totalValue += stat.total_value;
            });
            document.getElementById('totalValue').textContent = totalValue.toLocaleString();
            
            // Update average value
            let avgValue = total > 0 ? (totalValue / total).toFixed(2) : 0;
            document.getElementById('avgValue').textContent = avgValue.toLocaleString();
            
            // Update last updated
            document.getElementById('lastUpdated').textContent = new Date().toLocaleString();
        }
        
        function renderTransactions(transactions) {
            let container = document.getElementById('transactionsContainer');
            container.innerHTML = '';
            
            if (transactions.length === 0) {
                container.innerHTML = `
                    <div class="text-center py-5">
                        <i class="fas fa-gift fa-3x text-muted mb-3"></i>
                        <h5>No transactions found</h5>
                        <p class="text-muted">Try changing your filters</p>
                    </div>
                `;
                return;
            }
            
            let html = '';
            transactions.forEach(transaction => {
                let coinBadge = transaction.coin_type === 'gold' ? 
                    '<span class="badge badge-gold me-2">Gold</span>' : 
                    '<span class="badge badge-diamond me-2">Diamond</span>';
                
                let roomInfo = transaction.room_id ? 
                    `<small class="text-muted me-2">Room: ${transaction.room_id}</small>` : '';
                
                let seatInfo = transaction.seat_number ? 
                    `<small class="text-muted">Seat: ${transaction.seat_number}</small>` : '';
                
                html += `
                    <div class="transaction-item">
                        <div class="row align-items-center">
                            <div class="col-md-1">
                                <img src="${transaction.gift_image || 'https://via.placeholder.com/60x60?text=Gift'}" 
                                     alt="${transaction.gift_name}" 
                                     class="gift-img">
                            </div>
                            <div class="col-md-3">
                                <strong>${transaction.gift_name}</strong>
                                <div class="mt-1">
                                    ${coinBadge}
                                    <strong class="text-primary">${transaction.gift_price.toLocaleString()}</strong>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="d-flex align-items-center">
                                    <div class="me-3">
                                        <small class="text-muted">From</small>
                                        <div><strong>${transaction.sender_username}</strong> <small>(ID: ${transaction.sender_id})</small></div>
                                    </div>
                                    <i class="fas fa-arrow-right text-muted mx-2"></i>
                                    <div>
                                        <small class="text-muted">To</small>
                                        <div><strong>${transaction.receiver_username}</strong> <small>(ID: ${transaction.receiver_id})</small></div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-2">
                                ${roomInfo}
                                ${seatInfo}
                                <div class="mt-1">
                                    <span class="time-badge">${transaction.time_only}</span>
                                </div>
                            </div>
                            <div class="col-md-2 text-end">
                                <small class="text-muted">${transaction.formatted_date}</small>
                                <div class="mt-1">
                                    <span class="badge bg-light text-dark">#${transaction.id}</span>
                                </div>
                            </div>
                        </div>
                        <div class="mt-2 text-muted small">
                            <i class="fas fa-comment me-1"></i>${transaction.message}
                        </div>
                    </div>
                `;
            });
            
            container.innerHTML = html;
        }
        
        function renderPagination(pagination) {
            let container = document.getElementById('paginationContainer');
            container.innerHTML = '';
            
            if (pagination.total_pages <= 1) return;
            
            let html = '<nav><ul class="pagination pagination-custom justify-content-center">';
            
            // Previous button
            if (pagination.has_previous_page) {
                html += `<li class="page-item">
                    <a class="page-link" href="#" onclick="loadTransactions(${currentPage - 1})">
                        <i class="fas fa-chevron-left"></i>
                    </a>
                </li>`;
            }
            
            // Page numbers
            let startPage = Math.max(1, currentPage - 2);
            let endPage = Math.min(pagination.total_pages, currentPage + 2);
            
            for (let i = startPage; i <= endPage; i++) {
                html += `<li class="page-item ${i === currentPage ? 'active' : ''}">
                    <a class="page-link" href="#" onclick="loadTransactions(${i})">${i}</a>
                </li>`;
            }
            
            // Next button
            if (pagination.has_next_page) {
                html += `<li class="page-item">
                    <a class="page-link" href="#" onclick="loadTransactions(${currentPage + 1})">
                        <i class="fas fa-chevron-right"></i>
                    </a>
                </li>`;
            }
            
            html += '</ul></nav>';
            container.innerHTML = html;
        }
        
        function renderCharts(transactions) {
            // Destroy existing charts
            if (transactionChart) transactionChart.destroy();
            if (coinChart) coinChart.destroy();
            
            // Prepare data for line chart (last 7 days)
            let last7Days = [];
            for (let i = 6; i >= 0; i--) {
                let date = new Date();
                date.setDate(date.getDate() - i);
                last7Days.push(date.toISOString().split('T')[0]);
            }
            
            let dailyCounts = {};
            let dailyValues = {};
            last7Days.forEach(date => {
                dailyCounts[date] = 0;
                dailyValues[date] = 0;
            });
            
            transactions.forEach(t => {
                let date = t.date_only;
                if (dailyCounts[date] !== undefined) {
                    dailyCounts[date]++;
                    dailyValues[date] += t.gift_price;
                }
            });
            
            // Line Chart
            let ctx1 = document.getElementById('transactionChart').getContext('2d');
            transactionChart = new Chart(ctx1, {
                type: 'line',
                data: {
                    labels: last7Days.map(d => formatDate(d)),
                    datasets: [{
                        label: 'Transactions Count',
                        data: last7Days.map(d => dailyCounts[d]),
                        borderColor: '#6f42c1',
                        backgroundColor: 'rgba(111, 66, 193, 0.1)',
                        borderWidth: 2,
                        fill: true,
                        tension: 0.4
                    }, {
                        label: 'Total Value',
                        data: last7Days.map(d => dailyValues[d]),
                        borderColor: '#20c997',
                        backgroundColor: 'rgba(32, 201, 151, 0.1)',
                        borderWidth: 2,
                        fill: true,
                        tension: 0.4,
                        yAxisID: 'y1'
                    }]
                },
                options: {
                    responsive: true,
                    interaction: {
                        mode: 'index',
                        intersect: false,
                    },
                    scales: {
                        y: {
                            type: 'linear',
                            display: true,
                            position: 'left',
                            title: {
                                display: true,
                                text: 'Count'
                            }
                        },
                        y1: {
                            type: 'linear',
                            display: true,
                            position: 'right',
                            title: {
                                display: true,
                                text: 'Value'
                            },
                            grid: {
                                drawOnChartArea: false,
                            },
                        }
                    }
                }
            });
            
            // Pie Chart for coin types
            let goldCount = transactions.filter(t => t.coin_type === 'gold').length;
            let diamondCount = transactions.filter(t => t.coin_type === 'diamond').length;
            
            let ctx2 = document.getElementById('coinChart').getContext('2d');
            coinChart = new Chart(ctx2, {
                type: 'pie',
                data: {
                    labels: ['Gold', 'Diamond'],
                    datasets: [{
                        data: [goldCount, diamondCount],
                        backgroundColor: ['#ffc107', '#17a2b8'],
                        borderColor: ['#ffc107', '#17a2b8'],
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    plugins: {
                        legend: {
                            position: 'bottom',
                        }
                    }
                }
            });
        }
        
        function renderTopUsers(transactions) {
            // Calculate top senders
            let senderStats = {};
            transactions.forEach(t => {
                if (!senderStats[t.sender_id]) {
                    senderStats[t.sender_id] = {
                        id: t.sender_id,
                        username: t.sender_username,
                        count: 0,
                        total: 0
                    };
                }
                senderStats[t.sender_id].count++;
                senderStats[t.sender_id].total += t.gift_price;
            });
            
            let topSenders = Object.values(senderStats)
                .sort((a, b) => b.count - a.count)
                .slice(0, 5);
            
            // Calculate top receivers
            let receiverStats = {};
            transactions.forEach(t => {
                if (!receiverStats[t.receiver_id]) {
                    receiverStats[t.receiver_id] = {
                        id: t.receiver_id,
                        username: t.receiver_username,
                        count: 0,
                        total: 0
                    };
                }
                receiverStats[t.receiver_id].count++;
                receiverStats[t.receiver_id].total += t.gift_price;
            });
            
            let topReceivers = Object.values(receiverStats)
                .sort((a, b) => b.count - a.count)
                .slice(0, 5);
            
            // Render top senders
            let sendersHtml = '';
            topSenders.forEach((sender, index) => {
                sendersHtml += `
                    <div class="top-user-card mb-3">
                        <div class="d-flex justify-content-between align-items-center">
                            <div class="d-flex align-items-center">
                                <div class="me-3 position-relative">
                                    <span class="position-absolute top-0 start-100 translate-middle badge bg-danger rounded-pill" 
                                          style="font-size: 0.7rem;">
                                        #${index + 1}
                                    </span>
                                    <div style="width: 40px; height: 40px; background: rgba(255,255,255,0.2); border-radius: 50%; 
                                                display: flex; align-items: center; justify-content: center;">
                                        <i class="fas fa-user"></i>
                                    </div>
                                </div>
                                <div>
                                    <h6 class="mb-0">${sender.username}</h6>
                                    <small>ID: ${sender.id}</small>
                                </div>
                            </div>
                            <div class="text-end">
                                <div class="h5 mb-0">${sender.count}</div>
                                <small>transactions</small>
                            </div>
                        </div>
                        <div class="mt-2 text-center">
                            <small>Total: ${sender.total.toLocaleString()} coins</small>
                        </div>
                    </div>
                `;
            });
            document.getElementById('topSenders').innerHTML = sendersHtml;
            
            // Render top receivers
            let receiversHtml = '';
            topReceivers.forEach((receiver, index) => {
                receiversHtml += `
                    <div class="top-user-card mb-3">
                        <div class="d-flex justify-content-between align-items-center">
                            <div class="d-flex align-items-center">
                                <div class="me-3 position-relative">
                                    <span class="position-absolute top-0 start-100 translate-middle badge bg-danger rounded-pill" 
                                          style="font-size: 0.7rem;">
                                        #${index + 1}
                                    </span>
                                    <div style="width: 40px; height: 40px; background: rgba(255,255,255,0.2); border-radius: 50%; 
                                                display: flex; align-items: center; justify-content: center;">
                                        <i class="fas fa-user"></i>
                                    </div>
                                </div>
                                <div>
                                    <h6 class="mb-0">${receiver.username}</h6>
                                    <small>ID: ${receiver.id}</small>
                                </div>
                            </div>
                            <div class="text-end">
                                <div class="h5 mb-0">${receiver.count}</div>
                                <small>gifts received</small>
                            </div>
                        </div>
                        <div class="mt-2 text-center">
                            <small>Total: ${receiver.total.toLocaleString()} coins</small>
                        </div>
                    </div>
                `;
            });
            document.getElementById('topReceivers').innerHTML = receiversHtml;
        }
        
        function applyFilter(type) {
            let today = new Date();
            let startDate, endDate;
            
            switch(type) {
                case 'today':
                    startDate = today.toISOString().split('T')[0];
                    endDate = startDate;
                    break;
                case 'weekly':
                    let firstDay = new Date(today.setDate(today.getDate() - today.getDay()));
                    startDate = firstDay.toISOString().split('T')[0];
                    endDate = new Date().toISOString().split('T')[0];
                    break;
                case 'monthly':
                    startDate = new Date(today.getFullYear(), today.getMonth(), 1).toISOString().split('T')[0];
                    endDate = new Date(today.getFullYear(), today.getMonth() + 1, 0).toISOString().split('T')[0];
                    break;
                case 'yearly':
                    startDate = new Date(today.getFullYear(), 0, 1).toISOString().split('T')[0];
                    endDate = new Date(today.getFullYear(), 11, 31).toISOString().split('T')[0];
                    break;
            }
            
            document.getElementById('dateRange').value = `${startDate} to ${endDate}`;
            loadTransactions();
        }
        
        function clearFilters() {
            document.getElementById('senderId').value = '';
            document.getElementById('receiverId').value = '';
            document.getElementById('giftId').value = '';
            document.getElementById('roomId').value = '';
            document.getElementById('coinType').value = '';
            document.getElementById('dateRange').value = '';
            document.getElementById('sortBy').value = 'created_at';
            document.getElementById('sortOrder').value = 'DESC';
            
            filters = {};
            document.getElementById('activeFilters').style.display = 'none';
            loadTransactions();
        }
        
        function updateActiveFilters() {
            let filterTags = document.getElementById('filterTags');
            filterTags.innerHTML = '';
            
            let hasFilters = false;
            
            if (filters.sender_id) {
                filterTags.innerHTML += `<span class="filter-tag">Sender: ${filters.sender_id}</span>`;
                hasFilters = true;
            }
            if (filters.receiver_id) {
                filterTags.innerHTML += `<span class="filter-tag">Receiver: ${filters.receiver_id}</span>`;
                hasFilters = true;
            }
            if (filters.gift_id) {
                filterTags.innerHTML += `<span class="filter-tag">Gift: ${filters.gift_id}</span>`;
                hasFilters = true;
            }
            if (filters.room_id) {
                filterTags.innerHTML += `<span class="filter-tag">Room: ${filters.room_id}</span>`;
                hasFilters = true;
            }
            if (filters.coin_type) {
                filterTags.innerHTML += `<span class="filter-tag">Coin: ${filters.coin_type}</span>`;
                hasFilters = true;
            }
            if (filters.date_range) {
                filterTags.innerHTML += `<span class="filter-tag">Date: ${filters.date_range}</span>`;
                hasFilters = true;
            }
            
            document.getElementById('activeFilters').style.display = hasFilters ? 'block' : 'none';
        }
        
        function changeLimit() {
            currentPage = 1;
            loadTransactions();
        }
        
        function formatDate(dateStr) {
            let date = new Date(dateStr);
            return date.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
        }
        
        function showError(message) {
            let container = document.getElementById('transactionsContainer');
            container.innerHTML = `
                <div class="alert alert-danger">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    ${message}
                </div>
            `;
            container.style.display = 'block';
        }
        
        function exportData() {
            let queryParams = [];
            for (let key in filters) {
                if (filters[key] !== null && filters[key] !== '') {
                    queryParams.push(`${key}=${encodeURIComponent(filters[key])}`);
                }
            }
            
            let queryString = queryParams.length > 0 ? '?' + queryParams.join('&') : '';
            let exportUrl = 'https://swanstarvoice.online/gift_transactions_api.php' + queryString + '&limit=1000';
            
            fetch(exportUrl)
                .then(response => response.json())
                .then(data => {
                    if (data.status === 'success') {
                        exportToCSV(data.data.transactions);
                    }
                });
        }
        
        function exportToCSV(transactions) {
            let csv = 'ID,Sender ID,Sender Name,Receiver ID,Receiver Name,Gift ID,Gift Name,Price,Coin Type,Room ID,Seat,Date\n';
            
            transactions.forEach(t => {
                csv += `"${t.id}","${t.sender_id}","${t.sender_username}","${t.receiver_id}","${t.receiver_username}","${t.gift_id}","${t.gift_name}","${t.gift_price}","${t.coin_type}","${t.room_id || ''}","${t.seat_number || ''}","${t.created_at}"\n`;
            });
            
            let blob = new Blob([csv], { type: 'text/csv' });
            let url = window.URL.createObjectURL(blob);
            let a = document.createElement('a');
            a.href = url;
            a.download = `gift_transactions_${new Date().toISOString().split('T')[0]}.csv`;
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            window.URL.revokeObjectURL(url);
        }
    </script>
</body>
</html>

<?php
foot();
?>










