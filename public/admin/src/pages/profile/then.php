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
    <title>Admin - Theme Approval</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --primary-color: #2c3e50;
            --secondary-color: #3498db;
            --danger-color: #e74c3c;
            --success-color: #2ecc71;
            --warning-color: #f39c12;
        }
        
        body {
            background: #f8f9fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        .sidebar {
            background: var(--primary-color);
            color: white;
            /* min-height: 100vh; */
            /* position: fixed; */
            /* width: 250px; */
        }
        
        .main-content {
            margin-left: 100px;
            padding: 20px;
        }
        
        .stat-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            transition: transform 0.3s;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
        }
        
        .stat-icon {
            width: 50px;
            height: 50px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
        }
        
        .stat-pending { background: rgba(243, 156, 18, 0.1); color: var(--warning-color); }
        .stat-approved { background: rgba(46, 204, 113, 0.1); color: var(--success-color); }
        .stat-rejected { background: rgba(231, 76, 60, 0.1); color: var(--danger-color); }
        .stat-revenue { background: rgba(52, 152, 219, 0.1); color: var(--secondary-color); }
        
        .request-card {
            background: white;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 15px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05);
            border-left: 4px solid var(--warning-color);
        }
        
        .request-card.approved { border-left-color: var(--success-color); }
        .request-card.rejected { border-left-color: var(--danger-color); }
        
        .badge-status {
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 12px;
        }
        
        .badge-pending { background: var(--warning-color); color: white; }
        .badge-approved { background: var(--success-color); color: white; }
        .badge-rejected { background: var(--danger-color); color: white; }
        
        .btn-action {
            padding: 5px 15px;
            border-radius: 20px;
            border: none;
            font-weight: bold;
        }
        
        .btn-approve { background: var(--success-color); color: white; }
        .btn-reject { background: var(--danger-color); color: white; }
        
        .user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            object-fit: cover;
        }
        
        .search-box {
            background: white;
            border-radius: 25px;
            padding: 10px 20px;
            border: 2px solid #dee2e6;
        }
        
        .filter-badge {
            background: #e9ecef;
            color: #495057;
            padding: 5px 10px;
            border-radius: 15px;
            margin-right: 5px;
            cursor: pointer;
        }
        
        .filter-badge.active {
            background: var(--secondary-color);
            color: white;
        }
        
        .modal-xl-custom {
            max-width: 1200px;
        }
        
        .payment-screenshot {
            max-width: 100%;
            max-height: 400px;
            border-radius: 10px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        
        @media (max-width: 768px) {
            .sidebar {
                width: 100%;
                position: relative;
                min-height: auto;
            }
            
            .main-content {
                margin-left: 0;
            }
        }
    </style>
</head>
<body>

<div style="display: flex;">

    <!-- Sidebar -->
    <div class="sidebar d-none d-lg-block">
        <div class="p-3">
            <h4 class="mb-4">
                <i class="fas fa-palette"></i> Theme Admin
            </h4>
            
            <div class="mb-4">
                <h6 class="text-uppercase text-muted small mb-3">Main Menu</h6>
                <div class="list-group list-group-flush">
                    <a href="#" class="list-group-item list-group-item-action bg-transparent text-white border-0 active"
                       onclick="loadDashboard()">
                        <i class="fas fa-tachometer-alt me-2"></i> Dashboard
                    </a>
                    <a href="#" class="list-group-item list-group-item-action bg-transparent text-white border-0"
                       onclick="loadPendingRequests()">
                        <i class="fas fa-clock me-2"></i> Pending Requests
                    </a>
                    <a href="#" class="list-group-item list-group-item-action bg-transparent text-white border-0"
                       onclick="loadAllRequests()">
                        <i class="fas fa-list me-2"></i> All Requests
                    </a>
                    <a href="#" class="list-group-item list-group-item-action bg-transparent text-white border-0"
                       onclick="loadThemeManager()">
                        <i class="fas fa-paint-brush me-2"></i> Theme Manager
                    </a>
                </div>
            </div>
            
            <div class="mb-4">
                <h6 class="text-uppercase text-muted small mb-3">Filters</h6>
                <div class="ps-3">
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" id="filterPending" checked>
                        <label class="form-check-label" for="filterPending">
                            Pending
                        </label>
                    </div>
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" id="filterApproved">
                        <label class="form-check-label" for="filterApproved">
                            Approved
                        </label>
                    </div>
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" id="filterRejected">
                        <label class="form-check-label" for="filterRejected">
                            Rejected
                        </label>
                    </div>
                </div>
            </div>
            
            <div class="mb-4">
                <h6 class="text-uppercase text-muted small mb-3">Quick Actions</h6>
                <button class="btn btn-outline-light btn-sm w-100 mb-2" onclick="bulkApprove()">
                    <i class="fas fa-check-double"></i> Bulk Approve
                </button>
                <button class="btn btn-outline-light btn-sm w-100 mb-2" onclick="bulkReject()">
                    <i class="fas fa-times-circle"></i> Bulk Reject
                </button>
                <button class="btn btn-outline-light btn-sm w-100" onclick="exportData()">
                    <i class="fas fa-download"></i> Export Data
                </button>
            </div>
        </div>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Top Bar -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h3 id="pageTitle">Theme Approval Dashboard</h3>
                <p class="text-muted mb-0" id="pageSubtitle">Manage room theme purchase requests</p>
            </div>
            <div class="d-flex align-items-center">
                <div class="search-box me-3">
                    <i class="fas fa-search text-muted"></i>
                    <input type="text" class="border-0 ms-2" placeholder="Search requests..." 
                           style="outline: none; width: 200px;" id="searchInput">
                </div>
                <div class="dropdown">
                    <button class="btn btn-light dropdown-toggle" type="button" data-bs-toggle="dropdown">
                        <i class="fas fa-user-circle"></i> Admin
                    </button>
                    <ul class="dropdown-menu">
                        <li><a class="dropdown-item" href="#"><i class="fas fa-cog"></i> Settings</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item" href="#"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
                    </ul>
                </div>
            </div>
        </div>

        <!-- Stats Cards -->
        <div class="row mb-4" id="statsContainer">
            <div class="col-md-3 mb-3">
                <div class="stat-card">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h2 id="totalRequests">0</h2>
                            <p class="text-muted mb-0">Total Requests</p>
                        </div>
                        <div class="stat-icon stat-pending">
                            <i class="fas fa-inbox"></i>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-3 mb-3">
                <div class="stat-card">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h2 id="pendingCount">0</h2>
                            <p class="text-muted mb-0">Pending</p>
                        </div>
                        <div class="stat-icon stat-pending">
                            <i class="fas fa-clock"></i>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-3 mb-3">
                <div class="stat-card">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h2 id="approvedCount">0</h2>
                            <p class="text-muted mb-0">Approved</p>
                        </div>
                        <div class="stat-icon stat-approved">
                            <i class="fas fa-check-circle"></i>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-3 mb-3">
                <div class="stat-card">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h2 id="revenueCount">0</h2>
                            <p class="text-muted mb-0">Revenue</p>
                        </div>
                        <div class="stat-icon stat-revenue">
                            <i class="fas fa-coins"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Filters -->
        <div class="d-flex mb-3 flex-wrap" id="filterContainer">
            <span class="filter-badge active" onclick="setTimeFilter('today')">Today</span>
            <span class="filter-badge" onclick="setTimeFilter('week')">This Week</span>
            <span class="filter-badge" onclick="setTimeFilter('month')">This Month</span>
            <span class="filter-badge" onclick="setTimeFilter('year')">This Year</span>
            <span class="filter-badge" onclick="setTimeFilter('all')">All Time</span>
        </div>

        <!-- Content Area -->
        <div id="contentArea">
            <!-- Dashboard will be loaded here -->
        </div>
    </div>

    <!-- Request Details Modal -->
    <div class="modal fade" id="requestDetailsModal" tabindex="-1">
        <div class="modal-dialog modal-xl-custom">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Request Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="requestDetailsContent"></div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-danger" onclick="rejectRequest()">Reject</button>
                    <button type="button" class="btn btn-success" onclick="approveRequest()">Approve</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Bulk Action Modal -->
    <div class="modal fade" id="bulkActionModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="bulkActionTitle"></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p id="bulkActionMessage"></p>
                    <div class="mb-3">
                        <label class="form-label">Admin Notes (Optional)</label>
                        <textarea class="form-control" id="bulkAdminNotes" rows="3"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="bulkActionConfirm">Confirm</button>
                </div>
            </div>
        </div>
    </div>

</div>


    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>









<script>
    // Configuration
    const API_BASE = 'https://swanstarvoice.online/';
    let adminId = localStorage.getItem('admin_id') || 1;
    let currentView = 'dashboard';
    let currentTimeFilter = 'today';
    let selectedRequests = [];
    let currentRequestId = null;

    // Initialize
    document.addEventListener('DOMContentLoaded', function() {
        console.log('DOM loaded. Initializing admin dashboard...');
        console.log('Admin ID:', adminId);
        console.log('API Base URL:', API_BASE);
        
        loadDashboard();
        loadStats();
        
        // Setup search
        document.getElementById('searchInput').addEventListener('keyup', function(e) {
            console.log('Search key pressed:', e.key);
            if (e.key === 'Enter') {
                console.log('Enter key detected, performing search...');
                performSearch();
            }
        });
        
        console.log('Initialization complete.');
    });

    // Load dashboard
    async function loadDashboard() {
        console.log('Loading dashboard view...');
        currentView = 'dashboard';
        document.getElementById('pageTitle').textContent = 'Theme Approval Dashboard';
        document.getElementById('pageSubtitle').textContent = 'Manage room theme purchase requests';
        
        const content = document.getElementById('contentArea');
        console.log('Setting up dashboard HTML structure...');
        content.innerHTML = `
            <div class="row">
                <div class="col-lg-8">
                    <div class="card">
                        <div class="card-header">
                            <h6>Recent Requests</h6>
                        </div>
                        <div class="card-body">
                            <div id="recentRequests"></div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-4">
                    <div class="card">
                        <div class="card-header">
                            <h6>Quick Actions</h6>
                        </div>
                        <div class="card-body">
                            <div class="d-grid gap-2">
                                <button class="btn btn-primary" onclick="loadPendingRequests()">
                                    <i class="fas fa-clock"></i> View Pending Requests
                                </button>
                                <button class="btn btn-success" onclick="loadThemeManager()">
                                    <i class="fas fa-paint-brush"></i> Manage Themes
                                </button>
                                <button class="btn btn-info" onclick="generateReport()">
                                    <i class="fas fa-chart-bar"></i> Generate Report
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        `;
        
        console.log('Dashboard HTML set. Loading recent requests...');
        await loadRecentRequests();
        console.log('Dashboard loaded successfully.');
    }

    // Load stats
    async function loadStats() {
        console.log('Loading statistics...');
        console.log('Current time filter:', currentTimeFilter);
        
        try {
            const url = `${API_BASE}admin_theme_approval_api.php?action=get_stats&time_period=${currentTimeFilter}`;
            console.log('Fetching stats from:', url);
            
            const response = await fetch(url);
            console.log('Stats response status:', response.status);
            
            const data = await response.json();
            console.log('Stats API response:', data);
            
            if (data.status === 'success') {
                const stats = data.stats;
                console.log('Statistics received:', stats);
                
                document.getElementById('totalRequests').textContent = stats.total_requests || 0;
                document.getElementById('pendingCount').textContent = stats.pending_count || 0;
                document.getElementById('approvedCount').textContent = stats.approved_count || 0;
                document.getElementById('revenueCount').textContent = `${(stats.total_revenue || 0).toLocaleString()} coins`;
                
                console.log('Stats updated in UI.');
                console.log('Total Requests:', stats.total_requests);
                console.log('Pending:', stats.pending_count);
                console.log('Approved:', stats.approved_count);
                console.log('Revenue:', stats.total_revenue);
            } else {
                console.error('API returned error:', data.message);
            }
        } catch (error) {
            console.error('Error loading stats:', error);
            console.error('Error details:', error.message);
        }
    }

    // Load recent requests
    async function loadRecentRequests() {
        console.log('Loading recent requests...');
        try {
            const url = `${API_BASE}admin_theme_approval_api.php?action=get_all_requests&limit=10`;
            console.log('Fetching recent requests from:', url);
            
            const response = await fetch(url);
            console.log('Recent requests response status:', response.status);
            
            const data = await response.json();
            console.log('Recent requests API response:', data);
            
            if (data.status === 'success') {
                const container = document.getElementById('recentRequests');
                console.log('Found', data.data.length, 'recent requests');
                
                if (data.data.length === 0) {
                    console.log('No recent requests found');
                    container.innerHTML = `
                        <div class="text-center py-5">
                            <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                            <h5>No requests found</h5>
                        </div>
                    `;
                    return;
                }
                
                console.log('Building recent requests table...');
                let html = `
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>User</th>
                                <th>Room</th>
                                <th>Amount</th>
                                <th>Status</th>
                                <th>Date</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                `;
                
                data.data.forEach(request => {
                    console.log('Processing request:', request.id, '-', request.status);
                    html += `
                        <tr>
                            <td>${request.id}</td>
                            <td>
                                <div class="d-flex align-items-center">
                                    <div class="me-2">
                                        <div style="width: 30px; height: 30px; border-radius: 50%; background: #eee; display: flex; align-items: center; justify-content: center;">
                                            ${request.user_name ? request.user_name.charAt(0).toUpperCase() : 'U'}
                                        </div>
                                    </div>
                                    <div>
                                        <div class="small">${request.user_name || 'Unknown'}</div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div class="small">${request.room_name}</div>
                                <div class="text-muted smaller">${request.room_code}</div>
                            </td>
                            <td>${request.total_amount} coins</td>
                            <td>
                                <span class="badge badge-${request.status}">
                                    ${request.status}
                                </span>
                            </td>
                            <td>${new Date(request.requested_at).toLocaleDateString()}</td>
                            <td>
                                <button class="btn btn-sm btn-outline-primary" onclick="viewRequestDetails(${request.id})">
                                    <i class="fas fa-eye"></i> View
                                </button>
                            </td>
                        </tr>
                    `;
                });
                
                html += `</tbody></table>`;
                container.innerHTML = html;
                console.log('Recent requests table built successfully');
            }
        } catch (error) {
            console.error('Error loading recent requests:', error);
            console.error('Error stack:', error.stack);
            document.getElementById('recentRequests').innerHTML = `
                <div class="alert alert-danger">Failed to load recent requests</div>
            `;
        }
    }

    // Load pending requests
    async function loadPendingRequests() {
        console.log('Loading pending requests view...');
        currentView = 'pending';
        document.getElementById('pageTitle').textContent = 'Pending Requests';
        document.getElementById('pageSubtitle').textContent = 'Review and approve theme purchase requests';
        
        const content = document.getElementById('contentArea');
        console.log('Setting up pending requests HTML structure...');
        content.innerHTML = `
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h6 class="mb-0">Pending Approval Requests</h6>
                    <div>
                        <button class="btn btn-sm btn-success" onclick="selectAllRequests()">
                            <i class="fas fa-check-square"></i> Select All
                        </button>
                        <button class="btn btn-sm btn-danger" onclick="deselectAllRequests()">
                            <i class="fas fa-times-circle"></i> Clear Selection
                        </button>
                    </div>
                </div>
                <div class="card-body">
                    <div id="pendingRequestsList"></div>
                </div>
            </div>
        `;
        
        console.log('Loading pending requests list...');
        await loadPendingRequestsList();
    }

    // Load pending requests list
    async function loadPendingRequestsList() {
        console.log('Fetching pending requests from API...');
        try {
            const url = `${API_BASE}admin_theme_approval_api.php?action=get_pending_requests`;
            console.log('API URL:', url);
            
            const response = await fetch(url);
            console.log('Response status:', response.status);
            
            const data = await response.json();
            console.log('Pending requests API response:', data);
            
            if (data.status === 'success') {
                const container = document.getElementById('pendingRequestsList');
                console.log('Found', data.data.length, 'pending requests');
                
                if (data.data.length === 0) {
                    console.log('No pending requests available');
                    container.innerHTML = `
                        <div class="text-center py-5">
                            <i class="fas fa-check-circle fa-3x text-success mb-3"></i>
                            <h5>No pending requests</h5>
                            <p class="text-muted">All requests have been processed</p>
                        </div>
                    `;
                    return;
                }
                
                console.log('Building pending requests cards...');
                let html = '';
                data.data.forEach(request => {
                    console.log('Request details:', {
                        id: request.id,
                        user: request.user_name,
                        room: request.room_name,
                        amount: request.total_amount
                    });
                    
                    html += `
                        <div class="request-card">
                            <div class="row align-items-center">
                                <div class="col-auto">
                                    <div class="form-check">
                                        <input class="form-check-input request-checkbox" type="checkbox" 
                                               value="${request.id}" onchange="toggleRequestSelection(${request.id})">
                                    </div>
                                </div>
                                <div class="col">
                                    <div class="d-flex align-items-center mb-2">
                                        <div style="width: 40px; height: 40px; border-radius: 50%; background: #eee; display: flex; align-items: center; justify-content: center; margin-right: 10px;">
                                            ${request.user_name ? request.user_name.charAt(0).toUpperCase() : 'U'}
                                        </div>
                                        <div>
                                            <strong>${request.user_name || 'Unknown User'}</strong>
                                            <div class="text-muted small">
                                                Room: ${request.room_name} (${request.room_code})
                                            </div>
                                        </div>
                                    </div>
                                    <div class="row">
                                        <div class="col-md-4">
                                            <div class="small">
                                                <strong>Theme:</strong> ${request.theme_name}
                                            </div>
                                        </div>
                                        <div class="col-md-3">
                                            <div class="small">
                                                <strong>Amount:</strong> ${request.total_amount} coins
                                            </div>
                                        </div>
                                        <div class="col-md-3">
                                            <div class="small">
                                                <strong>Duration:</strong> ${request.duration_days} days
                                            </div>
                                        </div>
                                        <div class="col-md-2">
                                            <div class="small">
                                                <strong>Requested:</strong> 
                                                ${new Date(request.requested_at).toLocaleDateString()}
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-auto">
                                    <div class="btn-group">
                                        <button class="btn btn-sm btn-success" onclick="quickApprove(${request.id})">
                                            <i class="fas fa-check"></i> Approve
                                        </button>
                                        <button class="btn btn-sm btn-danger" onclick="quickReject(${request.id})">
                                            <i class="fas fa-times"></i> Reject
                                        </button>
                                        <button class="btn btn-sm btn-primary" onclick="viewRequestDetails(${request.id})">
                                            <i class="fas fa-eye"></i> Details
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    `;
                });
                
                container.innerHTML = html;
                console.log('Pending requests list loaded successfully');
            } else {
                console.error('API returned error:', data.message);
            }
        } catch (error) {
            console.error('Error loading pending requests:', error);
            console.error('Error details:', error.message);
            console.error('Error stack:', error.stack);
            document.getElementById('pendingRequestsList').innerHTML = `
                <div class="alert alert-danger">Failed to load pending requests</div>
            `;
        }
    }

    // Load all requests
    async function loadAllRequests() {
        console.log('Loading all requests view...');
        currentView = 'all';
        document.getElementById('pageTitle').textContent = 'All Requests';
        document.getElementById('pageSubtitle').textContent = 'View all theme purchase requests';
        
        const content = document.getElementById('contentArea');
        console.log('Setting up all requests HTML structure...');
        content.innerHTML = `
            <div class="card">
                <div class="card-header">
                    <h6>All Requests</h6>
                </div>
                <div class="card-body">
                    <div class="row mb-3">
                        <div class="col-md-3">
                            <select class="form-control" id="statusFilter" onchange="filterAllRequests()">
                                <option value="">All Status</option>
                                <option value="pending">Pending</option>
                                <option value="approved">Approved</option>
                                <option value="rejected">Rejected</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <input type="date" class="form-control" id="startDate" onchange="filterAllRequests()">
                        </div>
                        <div class="col-md-3">
                            <input type="date" class="form-control" id="endDate" onchange="filterAllRequests()">
                        </div>
                        <div class="col-md-3">
                            <button class="btn btn-outline-secondary w-100" onclick="resetFilters()">
                                <i class="fas fa-redo"></i> Reset
                            </button>
                        </div>
                    </div>
                    <div id="allRequestsList"></div>
                </div>
            </div>
        `;
        
        console.log('Loading all requests list...');
        await loadAllRequestsList();
    }

    // Load all requests list
    async function loadAllRequestsList(status = '', startDate = '', endDate = '') {
        console.log('Loading all requests with filters:', { status, startDate, endDate });
        try {
            let url = `${API_BASE}admin_theme_approval_api.php?action=get_all_requests`;
            
            const params = [];
            if (status) params.push(`status=${status}`);
            if (startDate) params.push(`start_date=${startDate}`);
            if (endDate) params.push(`end_date=${endDate}`);
            
            if (params.length > 0) {
                url += '&' + params.join('&');
            }
            
            console.log('API URL for all requests:', url);
            const response = await fetch(url);
            console.log('Response status:', response.status);
            
            const data = await response.json();
            console.log('All requests API response:', data);
            
            if (data.status === 'success') {
                const container = document.getElementById('allRequestsList');
                console.log('Found', data.data.length, 'total requests');
                
                if (data.data.length === 0) {
                    console.log('No requests found with current filters');
                    container.innerHTML = `
                        <div class="text-center py-5">
                            <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                            <h5>No requests found</h5>
                        </div>
                    `;
                    return;
                }
                
                console.log('Building all requests table...');
                let html = `
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>User</th>
                                    <th>Room</th>
                                    <th>Theme</th>
                                    <th>Amount</th>
                                    <th>Status</th>
                                    <th>Requested</th>
                                    <th>Processed</th>
                                    <th>Admin</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                `;
                
                data.data.forEach(request => {
                    console.log('Processing request:', {
                        id: request.id,
                        user: request.user_name,
                        status: request.status,
                        amount: request.total_amount
                    });
                    
                    html += `
                        <tr>
                            <td>${request.id}</td>
                            <td>${request.user_name || 'Unknown'}</td>
                            <td>
                                <div class="small">${request.room_name}</div>
                                <div class="text-muted smaller">${request.room_code}</div>
                            </td>
                            <td>${request.theme_name}</td>
                            <td>${request.total_amount} coins</td>
                            <td>
                                <span class="badge badge-${request.status}">
                                    ${request.status}
                                </span>
                            </td>
                            <td>${new Date(request.requested_at).toLocaleDateString()}</td>
                            <td>${request.processed_at ? new Date(request.processed_at).toLocaleDateString() : '—'}</td>
                            <td>${request.admin_name || '—'}</td>
                            <td>
                                <button class="btn btn-sm btn-outline-primary" onclick="viewRequestDetails(${request.id})">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </td>
                        </tr>
                    `;
                });
                
                html += `</tbody></table></div>`;
                
                // Add pagination if needed
                if (data.total_pages > 1) {
                    console.log('Adding pagination for', data.total_pages, 'pages');
                    html += `
                        <nav class="mt-3">
                            <ul class="pagination justify-content-center">
                    `;
                    
                    for (let i = 1; i <= data.total_pages; i++) {
                        html += `
                            <li class="page-item ${i === data.page ? 'active' : ''}">
                                <a class="page-link" href="#" onclick="changePage(${i})">${i}</a>
                            </li>
                        `;
                    }
                    
                    html += `</ul></nav>`;
                }
                
                container.innerHTML = html;
                console.log('All requests table built successfully');
            } else {
                console.error('API returned error:', data.message);
            }
        } catch (error) {
            console.error('Error loading all requests:', error);
            console.error('Error details:', error.message);
            document.getElementById('allRequestsList').innerHTML = `
                <div class="alert alert-danger">Failed to load requests</div>
            `;
        }
    }

    // Load theme manager
    function loadThemeManager() {
        console.log('Loading theme manager view...');
        currentView = 'themes';
        document.getElementById('pageTitle').textContent = 'Theme Manager';
        document.getElementById('pageSubtitle').textContent = 'Create and manage room themes';
        
        const content = document.getElementById('contentArea');
        console.log('Setting up theme manager HTML structure...');
        content.innerHTML = `
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h6 class="mb-0">Theme Management</h6>
                    <button class="btn btn-primary btn-sm" onclick="showCreateThemeModal()">
                        <i class="fas fa-plus"></i> Create New Theme
                    </button>
                </div>
                <div class="card-body">
                    <div id="themeManagerContent">
                        <p class="text-muted text-center py-5">
                            <i class="fas fa-spinner fa-spin"></i> Loading themes...
                        </p>
                    </div>
                </div>
            </div>
        `;
        
        console.log('Loading themes list...');
        loadThemesList();
    }

    // View request details
    async function viewRequestDetails(requestId) {
        console.log('Viewing request details for ID:', requestId);
        currentRequestId = requestId;
        
        try {
            const url = `${API_BASE}admin_theme_approval_api.php?action=get_request_details&request_id=${requestId}`;
            console.log('Fetching request details from:', url);
            
            const response = await fetch(url);
            console.log('Request details response status:', response.status);
            
            const data = await response.json();
            console.log('Request details API response:', data);
            
            if (data.status === 'success') {
                const request = data.data;
                console.log('Request details loaded:', request);
                
                const modalContent = document.getElementById('requestDetailsContent');
                console.log('Building request details modal content...');
                
                modalContent.innerHTML = `
                    <div class="row">
                        <div class="col-md-6">
                            <div class="card mb-3">
                                <div class="card-header">
                                    <h6>Request Information</h6>
                                </div>
                                <div class="card-body">
                                    <table class="table table-sm">
                                        <tr>
                                            <td><strong>Request ID:</strong></td>
                                            <td>${request.id}</td>
                                        </tr>
                                        <tr>
                                            <td><strong>Status:</strong></td>
                                            <td>
                                                <span class="badge badge-${request.status}">
                                                    ${request.status}
                                                </span>
                                            </td>
                                        </tr>
                                        <tr>
                                            <td><strong>Requested:</strong></td>
                                            <td>${new Date(request.requested_at).toLocaleString()}</td>
                                        </tr>
                                        <tr>
                                            <td><strong>Processed:</strong></td>
                                            <td>${request.processed_at ? new Date(request.processed_at).toLocaleString() : 'Pending'}</td>
                                        </tr>
                                        <tr>
                                            <td><strong>Duration:</strong></td>
                                            <td>${request.duration_days} days</td>
                                        </tr>
                                        <tr>
                                            <td><strong>Total Amount:</strong></td>
                                            <td>${request.total_amount} coins</td>
                                        </tr>
                                        <tr>
                                            <td><strong>Payment Method:</strong></td>
                                            <td>${request.payment_method || 'Not specified'}</td>
                                        </tr>
                                        <tr>
                                            <td><strong>Transaction ID:</strong></td>
                                            <td>${request.transaction_id || 'Not provided'}</td>
                                        </tr>
                                    </table>
                                </div>
                            </div>
                        </div>
                        
                        <div class="col-md-6">
                            <div class="card mb-3">
                                <div class="card-header">
                                    <h6>User Information</h6>
                                </div>
                                <div class="card-body">
                                    <table class="table table-sm">
                                        <tr>
                                            <td><strong>User ID:</strong></td>
                                            <td>${request.user_id}</td>
                                        </tr>
                                        <tr>
                                            <td><strong>Username:</strong></td>
                                            <td>${request.user_name || 'Unknown'}</td>
                                        </tr>
                                        <tr>
                                            <td><strong>Email:</strong></td>
                                            <td>${request.user_email || 'Not provided'}</td>
                                        </tr>
                                        <tr>
                                            <td><strong>Country:</strong></td>
                                            <td>${request.user_country || 'Not specified'}</td>
                                        </tr>
                                        <tr>
                                            <td><strong>Gold Coins:</strong></td>
                                            <td>${request.user_gold_coins || 0}</td>
                                        </tr>
                                        <tr>
                                            <td><strong>Diamond Coins:</strong></td>
                                            <td>${request.user_diamond_coins || 0}</td>
                                        </tr>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="card mb-3">
                                <div class="card-header">
                                    <h6>Room Information</h6>
                                </div>
                                <div class="card-body">
                                    <table class="table table-sm">
                                        <tr>
                                            <td><strong>Room ID:</strong></td>
                                            <td>${request.room_id}</td>
                                        </tr>
                                        <tr>
                                            <td><strong>Room Name:</strong></td>
                                            <td>${request.room_name}</td>
                                        </tr>
                                        <tr>
                                            <td><strong>Room Code:</strong></td>
                                            <td>${request.room_code}</td>
                                        </tr>
                                        <tr>
                                            <td><strong>Room Owner:</strong></td>
                                            <td>${request.user_name} (ID: ${request.room_owner_id})</td>
                                        </tr>
                                    </table>
                                </div>
                            </div>
                        </div>
                        
                        <div class="col-md-6">
                            <div class="card mb-3">
                                <div class="card-header">
                                    <h6>Theme Information</h6>
                                </div>
                                <div class="card-body">
                                    <table class="table table-sm">
                                        <tr>
                                            <td><strong>Theme ID:</strong></td>
                                            <td>${request.theme_id}</td>
                                        </tr>
                                        <tr>
                                            <td><strong>Theme Name:</strong></td>
                                            <td>${request.theme_name}</td>
                                        </tr>
                                        <tr>
                                            <td><strong>Original Price:</strong></td>
                                            <td>${request.theme_original_price} coins</td>
                                        </tr>
                                        <tr>
                                            <td><strong>Description:</strong></td>
                                            <td>${request.theme_description || 'No description'}</td>
                                        </tr>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-12">
                            <div class="card mb-3">
                                <div class="card-header">
                                    <h6>Payment Screenshot</h6>
                                </div>
                                <div class="card-body text-center">
                                    ${request.screenshot_path ? 
                                        `<img src="${request.screenshot_path}" class="payment-screenshot img-fluid mb-3">
                                         <p><a href="${request.screenshot_path}" target="_blank" class="btn btn-sm btn-outline-primary">
                                            <i class="fas fa-download"></i> Download Screenshot
                                         </a></p>` :
                                        `<div class="text-muted py-4">
                                            <i class="fas fa-receipt fa-3x mb-3"></i>
                                            <p>No screenshot provided</p>
                                        </div>`
                                    }
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    ${request.admin_notes ? `
                        <div class="alert alert-info">
                            <h6><i class="fas fa-sticky-note"></i> Admin Notes</h6>
                            <p>${request.admin_notes}</p>
                        </div>
                    ` : ''}
                `;
                
                console.log('Showing request details modal...');
                const modal = new bootstrap.Modal(document.getElementById('requestDetailsModal'));
                modal.show();
                console.log('Request details modal displayed');
            } else {
                console.error('API returned error:', data.message);
            }
        } catch (error) {
            console.error('Error loading request details:', error);
            console.error('Error details:', error.message);
            alert('Failed to load request details');
        }
    }

    // Approve request
    async function approveRequest() {
        console.log('Approving request ID:', currentRequestId);
        const adminNotes = prompt('Enter approval notes (optional):', '');
        console.log('Admin notes for approval:', adminNotes);
        
        try {
            const formData = new FormData();
            formData.append('action', 'approve_request');
            formData.append('request_id', currentRequestId);
            formData.append('admin_id', adminId);
            formData.append('admin_notes', adminNotes || '');
            
            console.log('Sending approval request...');
            console.log('Form data:', {
                action: 'approve_request',
                request_id: currentRequestId,
                admin_id: adminId,
                admin_notes: adminNotes
            });
            
            const response = await fetch(`${API_BASE}admin_theme_approval_api.php`, {
                method: 'POST',
                body: formData
            });
            
            console.log('Approval response status:', response.status);
            const data = await response.json();
            console.log('Approval API response:', data);
            
            if (data.status === 'success') {
                console.log('Request approved successfully!');
                alert('Request approved successfully!');
                bootstrap.Modal.getInstance(document.getElementById('requestDetailsModal')).hide();
                
                console.log('Refreshing current view:', currentView);
                // Refresh current view
                if (currentView === 'pending') {
                    loadPendingRequests();
                } else if (currentView === 'all') {
                    loadAllRequests();
                } else {
                    loadDashboard();
                }
                
                loadStats();
            } else {
                console.error('Approval failed:', data.message);
                alert(data.message || 'Failed to approve request');
            }
        } catch (error) {
            console.error('Error approving request:', error);
            console.error('Error details:', error.message);
            alert('Failed to approve request');
        }
    }

    // Reject request
    async function rejectRequest() {
        console.log('Rejecting request ID:', currentRequestId);
        const adminNotes = prompt('Enter rejection reason (required):', '');
        
        if (!adminNotes) {
            console.log('No rejection reason provided, aborting...');
            alert('Rejection reason is required');
            return;
        }
        
        console.log('Rejection reason:', adminNotes);
        
        try {
            const formData = new FormData();
            formData.append('action', 'reject_request');
            formData.append('request_id', currentRequestId);
            formData.append('admin_id', adminId);
            formData.append('admin_notes', adminNotes);
            
            console.log('Sending rejection request...');
            const response = await fetch(`${API_BASE}admin_theme_approval_api.php`, {
                method: 'POST',
                body: formData
            });
            
            console.log('Rejection response status:', response.status);
            const data = await response.json();
            console.log('Rejection API response:', data);
            
            if (data.status === 'success') {
                console.log('Request rejected successfully!');
                alert('Request rejected successfully!');
                bootstrap.Modal.getInstance(document.getElementById('requestDetailsModal')).hide();
                
                // Refresh current view
                console.log('Refreshing current view:', currentView);
                if (currentView === 'pending') {
                    loadPendingRequests();
                } else if (currentView === 'all') {
                    loadAllRequests();
                } else {
                    loadDashboard();
                }
                
                loadStats();
            } else {
                console.error('Rejection failed:', data.message);
                alert(data.message || 'Failed to reject request');
            }
        } catch (error) {
            console.error('Error rejecting request:', error);
            console.error('Error details:', error.message);
            alert('Failed to reject request');
        }
    }

    // Quick approve
    async function quickApprove(requestId) {
        console.log('Quick approving request ID:', requestId);
        if (confirm('Are you sure you want to approve this request?')) {
            try {
                const formData = new FormData();
                formData.append('action', 'approve_request');
                formData.append('request_id', requestId);
                formData.append('admin_id', adminId);
                formData.append('admin_notes', 'Quick approved');
                
                console.log('Sending quick approval request...');
                const response = await fetch(`${API_BASE}admin_theme_approval_api.php`, {
                    method: 'POST',
                    body: formData
                });
                
                console.log('Quick approval response status:', response.status);
                const data = await response.json();
                console.log('Quick approval API response:', data);
                
                if (data.status === 'success') {
                    console.log('Request quick approved successfully!');
                    alert('Request approved successfully!');
                    loadPendingRequests();
                    loadStats();
                } else {
                    console.error('Quick approval failed:', data.message);
                    alert(data.message || 'Failed to approve request');
                }
            } catch (error) {
                console.error('Error quick approving:', error);
                console.error('Error details:', error.message);
                alert('Failed to approve request');
            }
        }
    }

    // Quick reject
    async function quickReject(requestId) {
        console.log('Quick rejecting request ID:', requestId);
        if (confirm('Are you sure you want to reject this request?')) {
            const reason = prompt('Enter rejection reason:', 'Violation of terms');
            console.log('Quick rejection reason:', reason);
            
            if (reason) {
                try {
                    const formData = new FormData();
                    formData.append('action', 'reject_request');
                    formData.append('request_id', requestId);
                    formData.append('admin_id', adminId);
                    formData.append('admin_notes', reason);
                    
                    console.log('Sending quick rejection request...');
                    const response = await fetch(`${API_BASE}admin_theme_approval_api.php`, {
                        method: 'POST',
                        body: formData
                    });
                    
                    console.log('Quick rejection response status:', response.status);
                    const data = await response.json();
                    console.log('Quick rejection API response:', data);
                    
                    if (data.status === 'success') {
                        console.log('Request quick rejected successfully!');
                        alert('Request rejected successfully!');
                        loadPendingRequests();
                        loadStats();
                    } else {
                        console.error('Quick rejection failed:', data.message);
                        alert(data.message || 'Failed to reject request');
                    }
                } catch (error) {
                    console.error('Error quick rejecting:', error);
                    console.error('Error details:', error.message);
                    alert('Failed to reject request');
                }
            }
        }
    }

    // Bulk approve
    function bulkApprove() {
        console.log('Bulk approve triggered');
        console.log('Selected requests:', selectedRequests);
        
        if (selectedRequests.length === 0) {
            console.warn('No requests selected for bulk approval');
            alert('Please select requests first');
            return;
        }
        
        console.log('Setting up bulk approve modal for', selectedRequests.length, 'requests');
        document.getElementById('bulkActionTitle').textContent = 'Bulk Approve Requests';
        document.getElementById('bulkActionMessage').textContent = `Approve ${selectedRequests.length} selected requests?`;
        document.getElementById('bulkActionConfirm').textContent = 'Approve';
        document.getElementById('bulkActionConfirm').className = 'btn btn-success';
        document.getElementById('bulkActionConfirm').onclick = performBulkApprove;
        
        const modal = new bootstrap.Modal(document.getElementById('bulkActionModal'));
        modal.show();
    }

    async function performBulkApprove() {
        const adminNotes = document.getElementById('bulkAdminNotes').value || 'Bulk approved';
        console.log('Performing bulk approve for requests:', selectedRequests);
        console.log('Admin notes:', adminNotes);
        
        try {
            const formData = new FormData();
            formData.append('action', 'bulk_approve');
            formData.append('request_ids', selectedRequests.join(','));
            formData.append('admin_id', adminId);
            formData.append('admin_notes', adminNotes);
            
            console.log('Sending bulk approval request...');
            const response = await fetch(`${API_BASE}admin_theme_approval_api.php`, {
                method: 'POST',
                body: formData
            });
            
            console.log('Bulk approval response status:', response.status);
            const data = await response.json();
            console.log('Bulk approval API response:', data);
            
            if (data.status === 'success') {
                console.log(`Bulk approval successful: ${data.approved_count} approved, ${data.failed_count} failed`);
                alert(`Successfully approved ${data.approved_count} requests. ${data.failed_count} failed.`);
                bootstrap.Modal.getInstance(document.getElementById('bulkActionModal')).hide();
                
                console.log('Refreshing views after bulk approval');
                // Refresh views
                if (currentView === 'pending') {
                    loadPendingRequests();
                }
                loadStats();
                selectedRequests = [];
                console.log('Selected requests cleared');
            } else {
                console.error('Bulk approval failed:', data.message);
                alert(data.message || 'Bulk approval failed');
            }
        } catch (error) {
            console.error('Error bulk approving:', error);
            console.error('Error details:', error.message);
            alert('Bulk approval failed');
        }
    }

    // Bulk reject
    function bulkReject() {
        console.log('Bulk reject triggered');
        console.log('Selected requests:', selectedRequests);
        
        if (selectedRequests.length === 0) {
            console.warn('No requests selected for bulk rejection');
            alert('Please select requests first');
            return;
        }
        
        console.log('Setting up bulk reject modal for', selectedRequests.length, 'requests');
        document.getElementById('bulkActionTitle').textContent = 'Bulk Reject Requests';
        document.getElementById('bulkActionMessage').textContent = `Reject ${selectedRequests.length} selected requests?`;
        document.getElementById('bulkActionConfirm').textContent = 'Reject';
        document.getElementById('bulkActionConfirm').className = 'btn btn-danger';
        document.getElementById('bulkActionConfirm').onclick = performBulkReject;
        
        const modal = new bootstrap.Modal(document.getElementById('bulkActionModal'));
        modal.show();
    }

    async function performBulkReject() {
        const adminNotes = document.getElementById('bulkAdminNotes').value || 'Bulk rejected';
        console.log('Performing bulk reject for requests:', selectedRequests);
        console.log('Admin notes:', adminNotes);
        
        try {
            const formData = new FormData();
            formData.append('action', 'bulk_reject');
            formData.append('request_ids', selectedRequests.join(','));
            formData.append('admin_id', adminId);
            formData.append('admin_notes', adminNotes);
            
            console.log('Sending bulk rejection request...');
            const response = await fetch(`${API_BASE}admin_theme_approval_api.php`, {
                method: 'POST',
                body: formData
            });
            
            console.log('Bulk rejection response status:', response.status);
            const data = await response.json();
            console.log('Bulk rejection API response:', data);
            
            if (data.status === 'success') {
                console.log(`Bulk rejection successful: ${data.rejected_count} rejected`);
                alert(`Successfully rejected ${data.rejected_count} requests.`);
                bootstrap.Modal.getInstance(document.getElementById('bulkActionModal')).hide();
                
                console.log('Refreshing views after bulk rejection');
                // Refresh views
                if (currentView === 'pending') {
                    loadPendingRequests();
                }
                loadStats();
                selectedRequests = [];
                console.log('Selected requests cleared');
            } else {
                console.error('Bulk rejection failed:', data.message);
                alert(data.message || 'Bulk rejection failed');
            }
        } catch (error) {
            console.error('Error bulk rejecting:', error);
            console.error('Error details:', error.message);
            alert('Bulk rejection failed');
        }
    }

    // Toggle request selection
    function toggleRequestSelection(requestId) {
        console.log('Toggling selection for request ID:', requestId);
        const index = selectedRequests.indexOf(requestId);
        if (index === -1) {
            selectedRequests.push(requestId);
            console.log('Request added to selection. Selected count:', selectedRequests.length);
        } else {
            selectedRequests.splice(index, 1);
            console.log('Request removed from selection. Selected count:', selectedRequests.length);
        }
        console.log('Current selection:', selectedRequests);
    }

    // Select all requests
    function selectAllRequests() {
        console.log('Selecting all requests...');
        selectedRequests = [];
        const checkboxes = document.querySelectorAll('.request-checkbox');
        console.log('Found', checkboxes.length, 'checkboxes');
        
        checkboxes.forEach(checkbox => {
            checkbox.checked = true;
            selectedRequests.push(parseInt(checkbox.value));
        });
        
        console.log('All', selectedRequests.length, 'requests selected');
        console.log('Selected requests:', selectedRequests);
    }

    // Deselect all requests
    function deselectAllRequests() {
        console.log('Deselecting all requests...');
        selectedRequests = [];
        const checkboxes = document.querySelectorAll('.request-checkbox');
        console.log('Found', checkboxes.length, 'checkboxes to deselect');
        
        checkboxes.forEach(checkbox => {
            checkbox.checked = false;
        });
        
        console.log('All requests deselected');
    }

    // Set time filter
    function setTimeFilter(filter) {
        console.log('Setting time filter to:', filter);
        currentTimeFilter = filter;
        
        document.querySelectorAll('.filter-badge').forEach(badge => {
            badge.classList.remove('active');
        });
        event.target.classList.add('active');
        
        console.log('Time filter updated, loading stats...');
        loadStats();
    }

    // Filter all requests
    function filterAllRequests() {
        const status = document.getElementById('statusFilter').value;
        const startDate = document.getElementById('startDate').value;
        const endDate = document.getElementById('endDate').value;
        
        console.log('Filtering all requests with:', {
            status: status,
            startDate: startDate,
            endDate: endDate
        });
        
        loadAllRequestsList(status, startDate, endDate);
    }

    // Reset filters
    function resetFilters() {
        console.log('Resetting all filters...');
        document.getElementById('statusFilter').value = '';
        document.getElementById('startDate').value = '';
        document.getElementById('endDate').value = '';
        loadAllRequestsList();
    }

    // Perform search
    function performSearch() {
        const searchTerm = document.getElementById('searchInput').value;
        console.log('Performing search for:', searchTerm);
        
        if (currentView === 'pending') {
            console.log('Search in pending requests view');
            alert('Search functionality for pending requests');
        } else if (currentView === 'all') {
            console.log('Search in all requests view');
            alert('Search functionality for all requests');
        }
    }

    // Export data
    function exportData() {
        console.log('Export data triggered');
        alert('Export functionality will be implemented here');
    }

    // Generate report
    function generateReport() {
        console.log('Generate report triggered');
        alert('Report generation will be implemented here');
    }

    // Load themes list for theme manager
    async function loadThemesList() {
        console.log('Loading themes list...');
        // This would call the room_theme_api.php for theme management
        alert('Theme management will be implemented here');
    }

    // Show create theme modal
    function showCreateThemeModal() {
        console.log('Show create theme modal triggered');
        alert('Create theme functionality will be implemented here');
    }

    // Change page for pagination
    function changePage(page) {
        console.log('Changing to page:', page);
        // Implement pagination
        alert(`Page ${page} will be loaded`);
    }
</script>

















</body>
</html>











<?php
foot();
?>












































































































