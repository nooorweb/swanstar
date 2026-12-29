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
    <title>User Management System with Levels</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-color: #4361ee;
            --secondary-color: #3f37c9;
            --success-color: #4cc9f0;
            --info-color: #4895ef;
            --warning-color: #f72585;
            --light-bg: #f8f9fa;
            --dark-bg: #212529;
            --card-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            --hover-shadow: 0 10px 15px rgba(0, 0, 0, 0.1);
        }
        
        body {
            font-family: 'Poppins', sans-serif;
            background-color: #f5f7fb;
            color: #333;
        }
        
        .card {
            border: none;
            border-radius: 12px;
            box-shadow: var(--card-shadow);
            transition: all 0.3s ease;
            margin-bottom: 20px;
        }
        
        .card:hover {
            transform: translateY(-5px);
            box-shadow: var(--hover-shadow);
        }
        
        .card-header {
            border-radius: 12px 12px 0 0 !important;
            font-weight: 600;
        }
        
        .stat-card {
            color: white;
            border-radius: 12px;
            padding: 20px;
        }
        
        .stat-card i {
            font-size: 2.5rem;
            opacity: 0.8;
        }
        
        .table th {
            border-top: none;
            font-weight: 600;
            color: #495057;
            background-color: #f8f9fa;
        }
        
        .badge-level {
            font-size: 0.75rem;
            padding: 0.4em 0.6em;
        }
        
        .progress {
            height: 8px;
            border-radius: 10px;
        }
        
        .progress-bar {
            border-radius: 10px;
        }
        
        .user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            object-fit: cover;
            border: 2px solid #e9ecef;
        }
        
        .level-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 30px;
            height: 30px;
            border-radius: 50%;
            font-weight: bold;
            font-size: 0.8rem;
            color: white;
        }
        
        .btn {
            border-radius: 8px;
            font-weight: 500;
            padding: 0.5rem 1rem;
        }
        
        .filter-section {
            background: white;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: var(--card-shadow);
        }
        
        .nav-tabs .nav-link {
            border-radius: 8px 8px 0 0;
            font-weight: 500;
        }
        
        .nav-tabs .nav-link.active {
            background-color: var(--primary-color);
            color: white;
            border: none;
        }
        
        .exp-display {
            font-size: 0.85rem;
            color: #6c757d;
        }
        
        .user-row:hover {
            background-color: #f8f9fa;
            cursor: pointer;
        }
        
        .search-box {
            position: relative;
        }
        
        .search-box i {
            position: absolute;
            left: 15px;
            top: 12px;
            color: #6c757d;
        }
        
        .search-box input {
            padding-left: 40px;
        }
        
        @media (max-width: 768px) {
            .table-responsive {
                font-size: 0.875rem;
            }
            
            .btn-sm {
                padding: 0.25rem 0.5rem;
                font-size: 0.75rem;
            }
        }
        
        .level-progress {
            min-width: 120px;
        }
        
        .sending-badge {
            background: linear-gradient(135deg, #ff9a9e 0%, #fad0c4 100%);
        }
        
        .receiving-badge {
            background: linear-gradient(135deg, #a1c4fd 0%, #c2e9fb 100%);
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row mb-4">
            <div class="col-12">
                <h1 class="mb-2"><i class="fas fa-users me-2"></i>User Management System</h1>
                <p class="text-muted">Manage and view all users with their levels and statistics</p>
            </div>
        </div>
        
        <!-- Statistics Cards -->
        <div class="row mb-4">
            <div class="col-md-3">
                <div class="card stat-card" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h2 id="totalUsers">0</h2>
                                <p class="mb-0">Total Users</p>
                            </div>
                            <div>
                                <i class="fas fa-users"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card stat-card" style="background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h2 id="avgSendingLevel">0</h2>
                                <p class="mb-0">Avg Sending Level</p>
                            </div>
                            <div>
                                <i class="fas fa-paper-plane"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card stat-card" style="background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h2 id="avgReceivingLevel">0</h2>
                                <p class="mb-0">Avg Receiving Level</p>
                            </div>
                            <div>
                                <i class="fas fa-gift"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card stat-card" style="background: linear-gradient(135deg, #43e97b 0%, #38f9d7 100%);">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h2 id="topLevel">0</h2>
                                <p class="mb-0">Top Level User</p>
                            </div>
                            <div>
                                <i class="fas fa-trophy"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Filters Section -->
        <div class="filter-section">
            <div class="row">
                <div class="col-md-4 mb-3">
                    <label class="form-label fw-bold">Search Users</label>
                    <div class="search-box">
                        <i class="fas fa-search"></i>
                        <input type="text" class="form-control" id="searchUsers" placeholder="Search by name, username, or email...">
                    </div>
                </div>
                <div class="col-md-3 mb-3">
                    <label class="form-label fw-bold">Country</label>
                    <select class="form-select" id="countryFilter">
                        <option value="">All Countries</option>
                        <option value="Pakistan">Pakistan</option>
                        <option value="India">India</option>
                        <option value="USA">USA</option>
                        <option value="UK">UK</option>
                        <option value="UAE">UAE</option>
                    </select>
                </div>
                <div class="col-md-3 mb-3">
                    <label class="form-label fw-bold">Sort By</label>
                    <select class="form-select" id="sortBy">
                        <option value="name">Name</option>
                        <option value="sending_level">Sending Level</option>
                        <option value="receiving_level">Receiving Level</option>
                        <option value="total_exp">Total EXP</option>
                        <option value="registration_date">Registration Date</option>
                    </select>
                </div>
                <div class="col-md-2 mb-3 d-flex align-items-end">
                    <button class="btn btn-primary w-100" id="applyFilters">
                        <i class="fas fa-filter me-1"></i> Apply
                    </button>
                </div>
            </div>
        </div>
        
        <!-- Users Table -->
        <div class="card">
            <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="fas fa-list me-2"></i>All Users</h5>
                <div>
                    <button class="btn btn-light btn-sm" id="refreshUsers">
                        <i class="fas fa-sync-alt"></i> Refresh
                    </button>
                </div>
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
                    <table class="table table-hover" id="usersTable">
                        <thead class="table-light">
                            <tr>
                                <th>User</th>
                                <th>Contact</th>
                                <th>Country</th>
                                <th>Sending Level</th>
                                <th>Receiving Level</th>
                                <th>Total EXP</th>
                                <th>Registration</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody id="usersTableBody">
                            <tr>
                                <td colspan="8" class="text-center py-4">
                                    <div class="spinner-border text-primary" role="status">
                                        <span class="visually-hidden">Loading...</span>
                                    </div>
                                    <p class="mt-2 mb-0">Loading users...</p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                
                <!-- Pagination -->
                <div class="d-flex justify-content-between align-items-center mt-3">
                    <div class="text-muted" id="paginationInfo">
                        Showing 0 of 0 users
                    </div>
                    <nav>
                        <ul class="pagination pagination-sm mb-0" id="pagination">
                            <!-- Pagination will be generated here -->
                        </ul>
                    </nav>
                </div>
            </div>
        </div>
    </div>

    <!-- User Details Modal -->
    <div class="modal fade" id="userDetailsModal" tabindex="-1" aria-labelledby="userDetailsModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title" id="userDetailsModalLabel">
                        <i class="fas fa-user-circle me-2"></i>User Details
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="userDetailsContent">
                    <!-- User details will be loaded here -->
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Enhanced function to display user details with level management
function displayUserDetails(user, levelError = false) {
    logFunctionStart('displayUserDetails', { 
        userId: user.id, 
        userName: user.name || user.username,
        levelError: levelError
    });
    
    const modalContent = document.getElementById('userDetailsContent');
    const levelData = user.levelData;
    
    const sendingLevel = levelData ? levelData.sending.current_level : 0;
    const receivingLevel = levelData ? levelData.receiving.current_level : 0;
    const sendingExp = levelData ? levelData.total_sending_exp : 0;
    const receivingExp = levelData ? levelData.total_receiving_exp : 0;
    const totalExp = sendingExp + receivingExp;
    
    const sendingProgress = levelData ? levelData.sending.progress_percentage : 0;
    const receivingProgress = levelData ? levelData.receiving.progress_percentage : 0;
    
    const sendingNextLevel = levelData ? levelData.sending.exp_to_next_level : 0;
    const receivingNextLevel = levelData ? levelData.receiving.exp_to_next_level : 0;
    
    const createdAt = new Date(user.created_at || user.registration_date);
    const formattedDate = createdAt.toLocaleDateString();
    
    modalContent.innerHTML = `
        <div class="row">
            <div class="col-md-4 text-center mb-4">
                <img src="${user.profile_url || 'https://via.placeholder.com/120'}" 
                     class="rounded-circle mb-3" width="120" height="120" alt="${user.name || user.username}">
                <h4>${user.name || user.username || 'Unknown User'}</h4>
                <p class="text-muted">User ID: ${user.id}</p>
                
                <!-- Quick Actions -->
                <div class="mt-3">
                    <button class="btn btn-warning btn-sm me-1" onclick="quickAddExp(${user.id}, 1000, 'sending')">
                        <i class="fas fa-plus"></i> 1K Send
                    </button>
                    <button class="btn btn-info btn-sm me-1" onclick="quickAddExp(${user.id}, 1000, 'receiving')">
                        <i class="fas fa-plus"></i> 1K Receive
                    </button>
                    <button class="btn btn-danger btn-sm" onclick="resetUserLevelsConfirm(${user.id})">
                        <i class="fas fa-undo"></i> Reset
                    </button>
                </div>
            </div>
            <div class="col-md-8">
                <div class="row">
                    <div class="col-12 mb-3">
                        <h5><i class="fas fa-info-circle me-2"></i>Basic Information</h5>
                        <div class="card">
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-6">
                                        <p><strong>Username:</strong> ${user.username || 'N/A'}</p>
                                        <p><strong>Email:</strong> ${user.email || 'N/A'}</p>
                                        <p><strong>Phone:</strong> ${user.phone || 'N/A'}</p>
                                    </div>
                                    <div class="col-md-6">
                                        <p><strong>Country:</strong> ${user.country || 'N/A'}</p>
                                        <p><strong>Registered:</strong> ${formattedDate}</p>
                                        <p><strong>Status:</strong> ${user.merchant === 1 ? 
                                            '<span class="badge bg-success">Merchant</span>' : 
                                            '<span class="badge bg-secondary">User</span>'}</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Level Management Section -->
                    <div class="col-12 mb-3">
                        <h5><i class="fas fa-cogs me-2"></i>Level Management</h5>
                        <div class="card">
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-6">
                                        <h6>Sending Level Control</h6>
                                        <div class="input-group mb-2">
                                            <span class="input-group-text">Level</span>
                                            <input type="number" id="sendingLevelInput" class="form-control" value="${sendingLevel}" min="1" max="100">
                                            <button class="btn btn-outline-warning" onclick="updateSendingLevel(${user.id})">Update</button>
                                        </div>
                                       
                                    </div>
                                    <div class="col-md-6">
                                        <h6>Receiving Level Control</h6>
                                        <div class="input-group mb-2">
                                            <span class="input-group-text">Level</span>
                                            <input type="number" id="receivingLevelInput" class="form-control" value="${receivingLevel}" min="1" max="100">
                                            <button class="btn btn-outline-info" onclick="updateReceivingLevel(${user.id})">Update</button>
                                        </div>
                                        
                                    </div>
                                </div>
                                
                                
                               
                            </div>
                        </div>
                    </div>
                    
                    <div class="col-12">
                        <h5><i class="fas fa-chart-line me-2"></i>Level Statistics</h5>
                        ${levelError ? `
                            <div class="alert alert-warning">
                                <i class="fas fa-exclamation-triangle me-2"></i>
                                Level data could not be loaded for this user.
                            </div>
                        ` : `
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <div class="card">
                                        <div class="card-header bg-warning text-dark">
                                            <h6 class="mb-0"><i class="fas fa-paper-plane me-2"></i>Sending Level</h6>
                                        </div>
                                        <div class="card-body text-center">
                                            <div class="h1 mb-2">${sendingLevel}</div>
                                            <div class="progress mb-2">
                                                <div class="progress-bar bg-warning" role="progressbar" 
                                                     style="width: ${sendingProgress}%" 
                                                     aria-valuenow="${sendingProgress}" 
                                                     aria-valuemin="0" 
                                                     aria-valuemax="100"></div>
                                            </div>
                                            <p class="small mb-1">Progress: ${sendingProgress}%</p>
                                            <p class="small text-muted">Next Level: ${formatNumber(sendingNextLevel)} EXP needed</p>
                                            <p class="small text-muted">Total EXP: ${formatNumber(sendingExp)}</p>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <div class="card">
                                        <div class="card-header bg-info text-white">
                                            <h6 class="mb-0"><i class="fas fa-gift me-2"></i>Receiving Level</h6>
                                        </div>
                                        <div class="card-body text-center">
                                            <div class="h1 mb-2">${receivingLevel}</div>
                                            <div class="progress mb-2">
                                                <div class="progress-bar bg-info" role="progressbar" 
                                                     style="width: ${receivingProgress}%" 
                                                     aria-valuenow="${receivingProgress}" 
                                                     aria-valuemin="0" 
                                                     aria-valuemax="100"></div>
                                            </div>
                                            <p class="small mb-1">Progress: ${receivingProgress}%</p>
                                            <p class="small text-muted">Next Level: ${formatNumber(receivingNextLevel)} EXP needed</p>
                                            <p class="small text-muted">Total EXP: ${formatNumber(receivingExp)}</p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="card">
                                <div class="card-header bg-success text-white">
                                    <h6 class="mb-0"><i class="fas fa-star me-2"></i>Total Experience</h6>
                                </div>
                                <div class="card-body text-center">
                                    <h2 class="text-success">${formatNumber(totalExp)} EXP</h2>
                                    <div class="row mt-3">
                                        <div class="col-6">
                                            <p class="mb-0"><strong>Sending EXP:</strong></p>
                                            <p class="h5 text-warning">${formatNumber(sendingExp)}</p>
                                        </div>
                                        <div class="col-6">
                                            <p class="mb-0"><strong>Receiving EXP:</strong></p>
                                            <p class="h5 text-info">${formatNumber(receivingExp)}</p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        `}
                    </div>
                </div>
            </div>
        </div>
    `;
    
    console.log(`✅ [displayUserDetails] User details rendered for user ${user.id}`);
    logFunctionEnd('displayUserDetails', { rendered: true });
}

// Helper functions for level management
function updateSendingLevel(userId) {
    const level = parseInt(document.getElementById('sendingLevelInput').value);
    if (level && level > 0) {
        updateUserLevels(userId, { sending_level: level })
            .then(() => showAlert('Sending level updated successfully!', 'success'))
            .catch(error => showAlert('Error updating sending level: ' + error.message, 'danger'));
    }
}

function updateReceivingLevel(userId) {
    const level = parseInt(document.getElementById('receivingLevelInput').value);
    if (level && level > 0) {
        updateUserLevels(userId, { receiving_level: level })
            .then(() => showAlert('Receiving level updated successfully!', 'success'))
            .catch(error => showAlert('Error updating receiving level: ' + error.message, 'danger'));
    }
}

function updateSendingExp(userId) {
    const exp = parseInt(document.getElementById('sendingExpInput').value);
    if (exp >= 0) {
        updateUserLevels(userId, { sending_exp: exp })
            .then(() => showAlert('Sending EXP updated successfully!', 'success'))
            .catch(error => showAlert('Error updating sending EXP: ' + error.message, 'danger'));
    }
}

function updateReceivingExp(userId) {
    const exp = parseInt(document.getElementById('receivingExpInput').value);
    if (exp >= 0) {
        updateUserLevels(userId, { receiving_exp: exp })
            .then(() => showAlert('Receiving EXP updated successfully!', 'success'))
            .catch(error => showAlert('Error updating receiving EXP: ' + error.message, 'danger'));
    }
}

function quickAddExp(userId, amount, type) {
    addUserExp(userId, amount, type)
        .then(() => showAlert(`Added ${amount} ${type} EXP successfully!`, 'success'))
        .catch(error => showAlert('Error adding EXP: ' + error.message, 'danger'));
}

function resetUserLevelsConfirm(userId) {
    if (confirm('Are you sure you want to reset this user\'s levels to default? This cannot be undone.')) {
        resetUserLevels(userId)
            .then(() => showAlert('User levels reset successfully!', 'success'))
            .catch(error => showAlert('Error resetting levels: ' + error.message, 'danger'));
    }
}

// Utility function to show alerts
function showAlert(message, type) {
    const alertDiv = document.createElement('div');
    alertDiv.className = `alert alert-${type} alert-dismissible fade show`;
    alertDiv.innerHTML = `
        ${message}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    `;
    
    document.querySelector('.container-fluid').insertBefore(alertDiv, document.querySelector('.container-fluid').firstChild);
    
    setTimeout(() => {
        if (alertDiv.parentNode) {
            alertDiv.remove();
        }
    }, 5000);
}
        // Configuration
        const API_CONFIG = {
            BASE_URL: (window.ADMIN_APP_CONFIG && window.ADMIN_APP_CONFIG.apiBaseUrl)
                ? window.ADMIN_APP_CONFIG.apiBaseUrl
                : window.location.origin,
            AUTH_TOKEN: '<CHANGE_ME>',
            ENDPOINTS: {
                GET_ALL_USERS: '/get_all_users_with_merchant.php',
                GET_USER_LEVELS: '/level.php?action=get_user_levels',
                UPDATE_LEVELS: '/update_levels.php'
            }
        };

        // Global variables
        let allUsers = [];
        let filteredUsers = [];
        let currentPage = 1;
        const usersPerPage = 10;
        let currentFilters = {
            search: '',
            country: '',
            sortBy: 'name'
        };

        // ==================== EXTENSIVE LOGGING FUNCTIONS ====================
        function logFunctionStart(functionName, parameters = {}) {
            console.log(`🚀 [${functionName}] STARTED with parameters:`, parameters);
        }
        
        function logFunctionEnd(functionName, result = {}) {
            console.log(`✅ [${functionName}] COMPLETED with result:`, result);
        }
        
        function logFunctionError(functionName, error) {
            console.error(`❌ [${functionName}] ERROR:`, error);
        }
        
        function logVariableState(variableName, value) {
            console.log(`📊 [VARIABLE STATE] ${variableName}:`, value);
        }
        
        function logDataTransformation(transformationName, before, after) {
            console.log(`🔄 [DATA TRANSFORMATION] ${transformationName}:`, { before, after });
        }
        
        function logApiCall(apiName, url, method, headers, body = null) {
            console.log(`📡 [API CALL] ${apiName}:`, { 
                url, 
                method, 
                headers,
                body: body ? JSON.stringify(body).substring(0, 200) + '...' : 'No body'
            });
        }
        
        function logApiResponse(apiName, response) {
            console.log(`📨 [API RESPONSE] ${apiName}:`, {
                status: response.status,
                statusText: response.statusText,
                headers: Object.fromEntries(response.headers.entries()),
                ok: response.ok
            });
        }
        
        function logApiData(apiName, data) {
            console.log(`📦 [API DATA] ${apiName}:`, data);
        }
        
        function logFilterApplication(filters, beforeCount, afterCount) {
            console.log(`🔍 [FILTER APPLICATION] Applied filters:`, filters);
            console.log(`🔍 [FILTER APPLICATION] Users before: ${beforeCount}, after: ${afterCount}`);
        }
        
        function logSorting(sortBy, usersCount) {
            console.log(`📊 [SORTING] Sorting ${usersCount} users by: ${sortBy}`);
        }
        
        function logPagination(currentPage, totalPages, startIndex, endIndex, totalUsers) {
            console.log(`📄 [PAGINATION] Page ${currentPage}/${totalPages}, showing ${startIndex+1}-${endIndex} of ${totalUsers} users`);
        }
        
        function logUserLevelLoading(userId, levelData) {
            console.log(`👤 [USER LEVEL] User ID ${userId}:`, levelData);
        }
        
        function logStatisticsCalculation(usersCount, avgSending, avgReceiving, topLevel) {
            console.log(`📈 [STATISTICS] Users: ${usersCount}, Avg Sending: ${avgSending}, Avg Receiving: ${avgReceiving}, Top Level: ${topLevel}`);
        }
        
        function logModalAction(action, userId) {
            console.log(`🪟 [MODAL] ${action} for user ID: ${userId}`);
        }
        // ==================== END LOGGING FUNCTIONS ====================

        document.addEventListener('DOMContentLoaded', function() {
            console.log("🎯 ========== DOM CONTENT LOADED ==========");
            logFunctionStart('DOMContentLoaded');
            
            // Load users on page load
            loadUsers();
            
            // Set up event listeners
            document.getElementById('refreshUsers').addEventListener('click', function() {
                console.log("🔄 [EVENT] Refresh Users button clicked");
                loadUsers();
            });
            
            document.getElementById('applyFilters').addEventListener('click', function() {
                console.log("🔍 [EVENT] Apply Filters button clicked");
                applyFilters();
            });
            
            document.getElementById('searchUsers').addEventListener('input', function(e) {
                console.log("🔍 [EVENT] Search input changed:", e.target.value);
                // Apply filters after a short delay to avoid too many requests
                clearTimeout(this.searchTimeout);
                this.searchTimeout = setTimeout(function() {
                    console.log("⏰ [SEARCH TIMEOUT] Applying filters after delay");
                    applyFilters();
                }, 500);
            });
            
            document.getElementById('sortBy').addEventListener('change', function(e) {
                console.log("📊 [EVENT] Sort by changed:", e.target.value);
                applyFilters();
            });
            
            // Load user levels for all users after initial load
            setTimeout(function() {
                console.log("⏰ [TIMEOUT] Loading all user levels after initial delay");
                loadAllUserLevels();
            }, 1000);
            
            logFunctionEnd('DOMContentLoaded');
        });

        // Function to load users from API
        function loadUsers() {
            logFunctionStart('loadUsers');
            
            const apiUrl = `${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.GET_ALL_USERS}`;
            
            console.log("🔹 [loadUsers] Fetching users from:", apiUrl);
            logApiCall('Get All Users', apiUrl, 'GET', {
                'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
                'Content-Type': 'application/json'
            });

            document.getElementById('usersTableBody').innerHTML = `
                <tr>
                    <td colspan="8" class="text-center py-4">
                        <div class="spinner-border text-primary" role="status">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                        <p class="mt-2 mb-0">Loading users...</p>
                    </td>
                </tr>
            `;
            
            document.getElementById('apiStatus').innerHTML = '<span class="text-warning">🔄 Loading...</span>';
            
            // Make API call with Bearer token
            fetch(apiUrl, {
                method: 'GET',
                headers: {
                    'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
                    'Content-Type': 'application/json'
                }
            })
            .then(response => {
                logApiResponse('Get All Users', response);
                console.log("📦 [loadUsers] Response received:", response);
                if (!response.ok) {
                    throw new Error(`HTTP error! status: ${response.status}`);
                }
                return response.json();
            })
            .then(data => {
                logApiData('Get All Users', data);
                console.log("✅ [loadUsers] Response JSON:", data);
                if (data.status === 'success') {
                    document.getElementById('apiStatus').innerHTML = '<span class="text-success">✅ Connected</span>';
                    
                    // Store all users
                    allUsers = data.users || [];
                    logVariableState('allUsers', allUsers);
                    
                    // Update statistics
                    updateStatistics(allUsers);
                    
                    console.log(`👥 [loadUsers] Total users fetched: ${allUsers.length}`);
                    
                    // Apply filters and display users
                    applyFilters();
                    
                    // Load user levels for all users
                    loadAllUserLevels();
                    
                    logFunctionEnd('loadUsers', { usersCount: allUsers.length });
                } else {
                    console.warn("⚠️ [loadUsers] API returned error status:", data);
                    throw new Error(data.message || 'Failed to fetch users');
                }
            })
            .catch(error => {
                logFunctionError('loadUsers', error);
                console.error('❌ [loadUsers] Error loading users:', error);
                document.getElementById('apiStatus').innerHTML = '<span class="text-danger">❌ Connection Failed</span>';
                document.getElementById('usersTableBody').innerHTML = `
                    <tr>
                        <td colspan="8" class="text-center text-danger py-4">
                            <i class="fas fa-exclamation-triangle fa-2x mb-3"></i> 
                            <div>Failed to load users.</div>
                            <small class="text-muted">Error: ${error.message}</small>
                            <div class="mt-3">
                                <button class="btn btn-primary btn-sm" onclick="loadUsers()">
                                    <i class="fas fa-redo me-1"></i> Try Again
                                </button>
                            </div>
                        </td>
                    </tr>
                `;
            });
        }

        window.loadUsers = loadUsers;

        // Function to load levels for all users
        function loadAllUserLevels() {
            logFunctionStart('loadAllUserLevels', { allUsersCount: allUsers.length });
            
            if (allUsers.length === 0) {
                console.log("⚠️ [loadAllUserLevels] No users to load levels for");
                logFunctionEnd('loadAllUserLevels', { loaded: 0 });
                return;
            }
            
            console.log(`📊 [loadAllUserLevels] Loading levels for ${allUsers.length} users`);
            
            // We'll load levels for the first 20 users initially to avoid too many requests
            const usersToLoad = allUsers.slice(0, 20);
            console.log(`📊 [loadAllUserLevels] Loading levels for first ${usersToLoad.length} users`);
            
            let loadedCount = 0;
            let errorCount = 0;
            
            usersToLoad.forEach(user => {
                console.log(`👤 [loadAllUserLevels] Loading level for user ${user.id}: ${user.name || user.username}`);
                loadUserLevel(user.id)
                    .then(levelData => {
                        // Add level data to user object
                        user.levelData = levelData;
                        loadedCount++;
                        
                        logUserLevelLoading(user.id, levelData);
                        
                        // Update display if this user is currently visible
                        updateUserRow(user.id);
                        
                        // Update statistics when all levels are loaded
                        if (loadedCount + errorCount === usersToLoad.length) {
                            console.log(`📊 [loadAllUserLevels] Completed: ${loadedCount} loaded, ${errorCount} errors`);
                            updateStatistics(allUsers);
                            applyFilters(); // Refresh the display with level data
                            
                            logFunctionEnd('loadAllUserLevels', { 
                                loaded: loadedCount, 
                                errors: errorCount,
                                total: usersToLoad.length
                            });
                        }
                    })
                    .catch(error => {
                        console.error(`❌ [loadAllUserLevels] Error loading level for user ${user.id}:`, error);
                        errorCount++;
                        loadedCount++;
                        
                        if (loadedCount + errorCount === usersToLoad.length) {
                            console.log(`📊 [loadAllUserLevels] Completed with errors: ${loadedCount} loaded, ${errorCount} errors`);
                            updateStatistics(allUsers);
                            applyFilters();
                            
                            logFunctionEnd('loadAllUserLevels', { 
                                loaded: loadedCount, 
                                errors: errorCount,
                                total: usersToLoad.length
                            });
                        }
                    });
            });
        }

        // Function to load level data for a specific user
        function loadUserLevel(userId) {
            logFunctionStart('loadUserLevel', { userId });
            
            return new Promise((resolve, reject) => {
                const apiUrl = `${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.GET_USER_LEVELS}&user_id=${userId}`;
                
                logApiCall('Get User Level', apiUrl, 'GET', {
                    'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
                    'Content-Type': 'application/json'
                });
                
                fetch(apiUrl, {
                    method: 'GET',
                    headers: {
                        'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
                        'Content-Type': 'application/json'
                    }
                })
                .then(response => {
                    logApiResponse('Get User Level', response);
                    if (!response.ok) {
                        throw new Error(`HTTP error! status: ${response.status}`);
                    }
                    return response.json();
                })
                .then(data => {
                    logApiData('Get User Level', data);
                    if (data.status === 'success') {
                        console.log(`✅ [loadUserLevel] Successfully loaded level for user ${userId}`);
                        logFunctionEnd('loadUserLevel', { userId, success: true });
                        resolve(data.data);
                    } else {
                        console.warn(`⚠️ [loadUserLevel] API returned error for user ${userId}:`, data);
                        reject(new Error(data.message || 'Failed to fetch user level'));
                    }
                })
                .catch(error => {
                    logFunctionError('loadUserLevel', error);
                    reject(error);
                });
            });
        }

        // Function to apply filters and sort
        function applyFilters() {
            logFunctionStart('applyFilters', { currentFilters });
            
            currentFilters.search = document.getElementById('searchUsers').value.toLowerCase();
            currentFilters.country = document.getElementById('countryFilter').value;
            currentFilters.sortBy = document.getElementById('sortBy').value;
            
            console.log("🔍 [applyFilters] Current filters:", currentFilters);
            
            // Filter users
            const beforeFilterCount = allUsers.length;
            filteredUsers = allUsers.filter(user => {
                const matchesSearch = !currentFilters.search || 
                    (user.name && user.name.toLowerCase().includes(currentFilters.search)) ||
                    (user.username && user.username.toLowerCase().includes(currentFilters.search)) ||
                    (user.email && user.email.toLowerCase().includes(currentFilters.search));
                
                const matchesCountry = !currentFilters.country || 
                    (user.country && user.country === currentFilters.country);
                
                return matchesSearch && matchesCountry;
            });
            
            logFilterApplication(currentFilters, beforeFilterCount, filteredUsers.length);
            
            // Sort users
            logSorting(currentFilters.sortBy, filteredUsers.length);
            filteredUsers.sort((a, b) => {
                switch (currentFilters.sortBy) {
                    case 'sending_level':
                        const aSendingLevel = a.levelData ? a.levelData.sending.current_level : 0;
                        const bSendingLevel = b.levelData ? b.levelData.sending.current_level : 0;
                        console.log(`📊 [applyFilters] Sorting by sending level: ${aSendingLevel} vs ${bSendingLevel}`);
                        return bSendingLevel - aSendingLevel;
                    
                    case 'receiving_level':
                        const aReceivingLevel = a.levelData ? a.levelData.receiving.current_level : 0;
                        const bReceivingLevel = b.levelData ? b.levelData.receiving.current_level : 0;
                        console.log(`📊 [applyFilters] Sorting by receiving level: ${aReceivingLevel} vs ${bReceivingLevel}`);
                        return bReceivingLevel - aReceivingLevel;
                    
                    case 'total_exp':
                        const aTotalExp = a.levelData ? 
                            (a.levelData.total_sending_exp + a.levelData.total_receiving_exp) : 0;
                        const bTotalExp = b.levelData ? 
                            (b.levelData.total_sending_exp + b.levelData.total_receiving_exp) : 0;
                        console.log(`📊 [applyFilters] Sorting by total exp: ${aTotalExp} vs ${bTotalExp}`);
                        return bTotalExp - aTotalExp;
                    
                    case 'registration_date':
                        const aDate = new Date(a.created_at);
                        const bDate = new Date(b.created_at);
                        console.log(`📊 [applyFilters] Sorting by registration date: ${aDate} vs ${bDate}`);
                        return bDate - aDate;
                    
                    case 'name':
                    default:
                        const aName = (a.name || a.username || '').toLowerCase();
                        const bName = (b.name || b.username || '').toLowerCase();
                        console.log(`📊 [applyFilters] Sorting by name: ${aName} vs ${bName}`);
                        return aName.localeCompare(bName);
                }
            });
            
            // Reset to first page
            currentPage = 1;
            console.log(`📄 [applyFilters] Reset to page: ${currentPage}`);
            
            // Display users
            displayUsers();
            
            // Update pagination
            setupPagination();
            
            logFunctionEnd('applyFilters', { 
                filteredUsersCount: filteredUsers.length,
                currentPage: currentPage
            });
        }



        // // Function to display users in the table
        // function displayUsers() {
        //     logFunctionStart('displayUsers', { 
        //         filteredUsersCount: filteredUsers.length,
        //         currentPage: currentPage,
        //         usersPerPage: usersPerPage
        //     });
            
        //     const usersTableBody = document.getElementById('usersTableBody');
            
        //     if (filteredUsers.length === 0) {
        //         console.log("📋 [displayUsers] No users to display");
        //         usersTableBody.innerHTML = `
        //             <tr>
        //                 <td colspan="8" class="text-center text-muted py-4">
        //                     <i class="fas fa-users-slash fa-2x mb-3"></i>
        //                     <div>No users found matching your criteria.</div>
        //                     <small>Try adjusting your filters</small>
        //                 </td>
        //             </tr>
        //         `;
        //         logFunctionEnd('displayUsers', { displayed: 0 });
        //         return;
        //     }
            
        //     // Calculate pagination
        //     const startIndex = (currentPage - 1) * usersPerPage;
        //     const endIndex = Math.min(startIndex + usersPerPage, filteredUsers.length);
        //     const usersToDisplay = filteredUsers.slice(startIndex, endIndex);
            
        //     logPagination(currentPage, Math.ceil(filteredUsers.length / usersPerPage), startIndex, endIndex, filteredUsers.length);
            
        //     let html = '';
        //     usersToDisplay.forEach((user, index) => {
        //         const createdAt = new Date(user.created_at || user.registration_date);
        //         const formattedDate = createdAt.toLocaleDateString();
                
        //         // Get level data
        //         const levelData = user.levelData;
        //         const sendingLevel = levelData ? levelData.sending.current_level : 0;
        //         const receivingLevel = levelData ? levelData.receiving.current_level : 0;
        //         const totalExp = levelData ? 
        //             (levelData.total_sending_exp + levelData.total_receiving_exp) : 0;
                
        //         // Format EXP for display
        //         const formattedExp = formatNumber(totalExp);
                
        //         // Create progress bars
        //         const sendingProgress = levelData ? levelData.sending.progress_percentage : 0;
        //         const receivingProgress = levelData ? levelData.receiving.progress_percentage : 0;
                
        //         console.log(`👤 [displayUsers] Rendering user ${index+1}: ${user.name || user.username}`, {
        //             id: user.id,
        //             sendingLevel,
        //             receivingLevel,
        //             totalExp,
        //             sendingProgress,
        //             receivingProgress
        //         });
                
        //         html += `
        //             <tr class="user-row" onclick="openUserDetailsModal(${user.id})">
        //                 <td>
        //                     <div class="d-flex align-items-center">
        //                         <img src="${user.profile_url || 'https://via.placeholder.com/40'}" 
        //                              class="user-avatar me-3" alt="${user.name || user.username}">
        //                         <div>
        //                             <div class="fw-bold">${user.name || user.username || 'Unknown User'}</div>
        //                             <small class="text-muted">ID: ${user.id}</small>
        //                         </div>
        //                     </div>
        //                 </td>
        //                 <td>
        //                     <div class="small">
        //                         <div><i class="fas fa-envelope text-primary me-1"></i> ${user.email || 'N/A'}</div>
        //                         <div><i class="fas fa-phone text-success me-1"></i> ${user.phone || 'N/A'}</div>
        //                     </div>
        //                 </td>
        //                 <td>${user.country || '<span class="text-muted">N/A</span>'}</td>
        //                 <td>
        //                     <div class="d-flex align-items-center">
        //                         <span class="level-badge sending-badge me-2">${sendingLevel}</span>
        //                         <div class="level-progress">
        //                             <div class="progress" style="height: 6px;">
        //                                 <div class="progress-bar bg-warning" role="progressbar" 
        //                                      style="width: ${sendingProgress}%" 
        //                                      aria-valuenow="${sendingProgress}" 
        //                                      aria-valuemin="0" 
        //                                      aria-valuemax="100"></div>
        //                             </div>
        //                             <small class="exp-display">${sendingProgress}%</small>
        //                         </div>
        //                     </div>
        //                 </td>
        //                 <td>
        //                     <div class="d-flex align-items-center">
        //                         <span class="level-badge receiving-badge me-2">${receivingLevel}</span>
        //                         <div class="level-progress">
        //                             <div class="progress" style="height: 6px;">
        //                                 <div class="progress-bar bg-info" role="progressbar" 
        //                                      style="width: ${receivingProgress}%" 
        //                                      aria-valuenow="${receivingProgress}" 
        //                                      aria-valuemin="0" 
        //                                      aria-valuemax="100"></div>
        //                             </div>
        //                             <small class="exp-display">${receivingProgress}%</small>
        //                         </div>
        //                     </div>
        //                 </td>
        //                 <td>
        //                     <span class="fw-bold">${formattedExp}</span>
        //                     <div class="exp-display">EXP</div>
        //                 </td>
        //                 <td><small class="text-muted">${formattedDate}</small></td>
        //                 <td>
        //                     <button class="btn btn-sm btn-outline-primary" onclick="event.stopPropagation(); openUserDetailsModal(${user.id})">
        //                         <i class="fas fa-eye"></i>
        //                     </button>
        //                 </td>
        //             </tr>
        //         `;
        //     });
            
        //     usersTableBody.innerHTML = html;
            
        //     // Update pagination info
        //     document.getElementById('paginationInfo').textContent = 
        //         `Showing ${startIndex + 1}-${endIndex} of ${filteredUsers.length} users`;
                
        //     console.log(`📋 [displayUsers] Displayed ${usersToDisplay.length} users`);
        //     logFunctionEnd('displayUsers', { displayed: usersToDisplay.length });
        // }


// Function to display users in the table
function displayUsers() {
    logFunctionStart('displayUsers', { 
        filteredUsersCount: filteredUsers.length,
        currentPage: currentPage,
        usersPerPage: usersPerPage
    });
    
    const usersTableBody = document.getElementById('usersTableBody');
    
    if (filteredUsers.length === 0) {
        console.log("📋 [displayUsers] No users to display");
        usersTableBody.innerHTML = `
            <tr>
                <td colspan="8" class="text-center text-muted py-4">
                    <i class="fas fa-users-slash fa-2x mb-3"></i>
                    <div>No users found matching your criteria.</div>
                    <small>Try adjusting your filters</small>
                </td>
            </tr>
        `;
        logFunctionEnd('displayUsers', { displayed: 0 });
        return;
    }
    
    // Calculate pagination
    const startIndex = (currentPage - 1) * usersPerPage;
    const endIndex = Math.min(startIndex + usersPerPage, filteredUsers.length);
    const usersToDisplay = filteredUsers.slice(startIndex, endIndex);
    
    logPagination(currentPage, Math.ceil(filteredUsers.length / usersPerPage), startIndex, endIndex, filteredUsers.length);
    
    let html = '';
    usersToDisplay.forEach((user, index) => {
        const createdAt = new Date(user.created_at || user.registration_date);
        const formattedDate = createdAt.toLocaleDateString();
        
        // Get level data - FIXED: Handle null values
        const levelData = user.levelData;
        
        // Safely get sending level
        let sendingLevel = 1;
        let sendingProgress = 0;
        if (levelData && levelData.sending) {
            sendingLevel = levelData.sending.current_level || levelData.sending_level || 1;
            sendingProgress = levelData.sending.progress_percentage || 0;
        } else if (levelData && levelData.sending_level) {
            sendingLevel = levelData.sending_level;
            sendingProgress = 0;
        }
        
        // Safely get receiving level
        let receivingLevel = 1;
        let receivingProgress = 0;
        if (levelData && levelData.receiving) {
            receivingLevel = levelData.receiving.current_level || levelData.receiving_level || 1;
            receivingProgress = levelData.receiving.progress_percentage || 0;
        } else if (levelData && levelData.receiving_level) {
            receivingLevel = levelData.receiving_level;
            receivingProgress = 0;
        }
        
        // Calculate total EXP safely
        let totalExp = 0;
        if (levelData) {
            const sendingExp = levelData.total_sending_exp || levelData.sending_exp || 0;
            const receivingExp = levelData.total_receiving_exp || levelData.receiving_exp || 0;
            totalExp = sendingExp + receivingExp;
        }
        
        // Format EXP for display
        const formattedExp = formatNumber(totalExp);
        
        console.log(`👤 [displayUsers] Rendering user ${index+1}: ${user.name || user.username}`, {
            id: user.id,
            sendingLevel,
            receivingLevel,
            totalExp,
            sendingProgress,
            receivingProgress,
            levelData: levelData
        });
        
        html += `
            <tr class="user-row" onclick="openUserDetailsModal(${user.id})">
                <td>
                    <div class="d-flex align-items-center">
                        <img src="${user.profile_url || 'https://via.placeholder.com/40'}" 
                             class="user-avatar me-3" alt="${user.name || user.username}">
                        <div>
                            <div class="fw-bold">${user.name || user.username || 'Unknown User'}</div>
                            <small class="text-muted">ID: ${user.id}</small>
                        </div>
                    </div>
                </td>
                <td>
                    <div class="small">
                        <div><i class="fas fa-envelope text-primary me-1"></i> ${user.email || 'N/A'}</div>
                        <div><i class="fas fa-phone text-success me-1"></i> ${user.phone || 'N/A'}</div>
                    </div>
                </td>
                <td>${user.country || '<span class="text-muted">N/A</span>'}</td>
                <td>
                    <div class="d-flex align-items-center">
                        <span class="level-badge sending-badge me-2">${sendingLevel}</span>
                        <div class="level-progress">
                            <div class="progress" style="height: 6px;">
                                <div class="progress-bar bg-warning" role="progressbar" 
                                     style="width: ${sendingProgress}%" 
                                     aria-valuenow="${sendingProgress}" 
                                     aria-valuemin="0" 
                                     aria-valuemax="100"></div>
                            </div>
                            <small class="exp-display">${sendingProgress}%</small>
                        </div>
                    </div>
                </td>
                <td>
                    <div class="d-flex align-items-center">
                        <span class="level-badge receiving-badge me-2">${receivingLevel}</span>
                        <div class="level-progress">
                            <div class="progress" style="height: 6px;">
                                <div class="progress-bar bg-info" role="progressbar" 
                                     style="width: ${receivingProgress}%" 
                                     aria-valuenow="${receivingProgress}" 
                                     aria-valuemin="0" 
                                     aria-valuemax="100"></div>
                            </div>
                            <small class="exp-display">${receivingProgress}%</small>
                        </div>
                    </div>
                </td>
                <td>
                    <span class="fw-bold">${formattedExp}</span>
                    <div class="exp-display">EXP</div>
                </td>
                <td><small class="text-muted">${formattedDate}</small></td>
                <td>
                    <button class="btn btn-sm btn-outline-primary" onclick="event.stopPropagation(); openUserDetailsModal(${user.id})">
                        <i class="fas fa-eye"></i>
                    </button>
                </td>
            </tr>
        `;
    });
    
    usersTableBody.innerHTML = html;
    
    // Update pagination info
    document.getElementById('paginationInfo').textContent = 
        `Showing ${startIndex + 1}-${endIndex} of ${filteredUsers.length} users`;
        
    console.log(`📋 [displayUsers] Displayed ${usersToDisplay.length} users`);
    logFunctionEnd('displayUsers', { displayed: usersToDisplay.length });
}




        // Function to update a specific user row
        function updateUserRow(userId) {
            logFunctionStart('updateUserRow', { userId });
            
            const user = allUsers.find(u => u.id === userId);
            if (!user) {
                console.warn(`⚠️ [updateUserRow] User with ID ${userId} not found`);
                logFunctionEnd('updateUserRow', { found: false });
                return;
            }
            
            console.log(`👤 [updateUserRow] Updating row for user: ${user.name || user.username}`);
            
            // Find the row for this user and update it
            const rows = document.querySelectorAll('#usersTableBody tr');
            let rowFound = false;
            
            rows.forEach(row => {
                if (row.textContent.includes(`ID: ${userId}`)) {
                    // This row needs to be updated
                    console.log(`✅ [updateUserRow] Found row for user ${userId}, updating...`);
                    rowFound = true;
                    
                    // For simplicity, we'll just re-render the entire table
                    // In a more optimized version, we would update just this row
                    displayUsers();
                }
            });
            
            if (!rowFound) {
                console.log(`ℹ️ [updateUserRow] User ${userId} not currently displayed in table`);
            }
            
            logFunctionEnd('updateUserRow', { found: rowFound });
        }

        // Function to setup pagination
        function setupPagination() {
            logFunctionStart('setupPagination', { 
                filteredUsersCount: filteredUsers.length,
                usersPerPage: usersPerPage,
                currentPage: currentPage
            });
            
            const paginationElement = document.getElementById('pagination');
            const totalPages = Math.ceil(filteredUsers.length / usersPerPage);
            
            console.log(`📄 [setupPagination] Total pages: ${totalPages}`);
            
            if (totalPages <= 1) {
                console.log("📄 [setupPagination] No pagination needed (1 page or less)");
                paginationElement.innerHTML = '';
                logFunctionEnd('setupPagination', { pages: 0 });
                return;
            }
            
            let html = '';
            
            // Previous button
            html += `
                <li class="page-item ${currentPage === 1 ? 'disabled' : ''}">
                    <a class="page-link" href="#" onclick="changePage(${currentPage - 1})">Previous</a>
                </li>
            `;
            
            // Page numbers
            for (let i = 1; i <= totalPages; i++) {
                if (i === 1 || i === totalPages || (i >= currentPage - 1 && i <= currentPage + 1)) {
                    html += `
                        <li class="page-item ${i === currentPage ? 'active' : ''}">
                            <a class="page-link" href="#" onclick="changePage(${i})">${i}</a>
                        </li>
                    `;
                } else if (i === currentPage - 2 || i === currentPage + 2) {
                    html += `<li class="page-item disabled"><a class="page-link" href="#">...</a></li>`;
                }
            }
            
            // Next button
            html += `
                <li class="page-item ${currentPage === totalPages ? 'disabled' : ''}">
                    <a class="page-link" href="#" onclick="changePage(${currentPage + 1})">Next</a>
                </li>
            `;
            
            paginationElement.innerHTML = html;
            
            console.log(`📄 [setupPagination] Created pagination with ${totalPages} pages`);
            logFunctionEnd('setupPagination', { pages: totalPages });
        }

        // Function to change page
        function changePage(page) {
            logFunctionStart('changePage', { 
                fromPage: currentPage, 
                toPage: page,
                totalPages: Math.ceil(filteredUsers.length / usersPerPage)
            });
            
            if (page < 1 || page > Math.ceil(filteredUsers.length / usersPerPage)) {
                console.warn(`⚠️ [changePage] Invalid page: ${page}`);
                logFunctionEnd('changePage', { changed: false, reason: 'Invalid page' });
                return;
            }
            
            console.log(`📄 [changePage] Changing from page ${currentPage} to page ${page}`);
            currentPage = page;
            displayUsers();
            setupPagination();
            
            logFunctionEnd('changePage', { changed: true, newPage: currentPage });
        }



        // // Function to update statistics
        // function updateStatistics(users) {
        //     logFunctionStart('updateStatistics', { usersCount: users.length });
            
        //     document.getElementById('totalUsers').textContent = users.length;
        //     console.log(`📊 [updateStatistics] Total users: ${users.length}`);
            
        //     // Calculate average levels
        //     let totalSendingLevel = 0;
        //     let totalReceivingLevel = 0;
        //     let topLevel = 0;
        //     let usersWithLevels = 0;
            
        //     users.forEach((user, index) => {
        //         if (user.levelData) {
        //             totalSendingLevel += user.levelData.sending.current_level;
        //             totalReceivingLevel += user.levelData.receiving.current_level;
                    
        //             const userMaxLevel = Math.max(
        //                 user.levelData.sending.current_level, 
        //                 user.levelData.receiving.current_level
        //             );
                    
        //             if (userMaxLevel > topLevel) {
        //                 topLevel = userMaxLevel;
        //                 console.log(`🏆 [updateStatistics] New top level: ${topLevel} (user: ${user.name || user.username})`);
        //             }
                    
        //             usersWithLevels++;
        //         }
        //     });
            
        //     const avgSendingLevel = usersWithLevels > 0 ? 
        //         Math.round(totalSendingLevel / usersWithLevels) : 0;
        //     const avgReceivingLevel = usersWithLevels > 0 ? 
        //         Math.round(totalReceivingLevel / usersWithLevels) : 0;
            
        //     document.getElementById('avgSendingLevel').textContent = avgSendingLevel;
        //     document.getElementById('avgReceivingLevel').textContent = avgReceivingLevel;
        //     document.getElementById('topLevel').textContent = topLevel;
            
        //     logStatisticsCalculation(users.length, avgSendingLevel, avgReceivingLevel, topLevel);
        //     console.log(`📊 [updateStatistics] Users with level data: ${usersWithLevels}/${users.length}`);
        //     console.log(`📊 [updateStatistics] Average sending level: ${avgSendingLevel}`);
        //     console.log(`📊 [updateStatistics] Average receiving level: ${avgReceivingLevel}`);
        //     console.log(`📊 [updateStatistics] Top level: ${topLevel}`);
            
        //     logFunctionEnd('updateStatistics', {
        //         totalUsers: users.length,
        //         avgSendingLevel,
        //         avgReceivingLevel,
        //         topLevel,
        //         usersWithLevels
        //     });
        // }

// Function to update statistics
function updateStatistics(users) {
    logFunctionStart('updateStatistics', { usersCount: users.length });
    
    document.getElementById('totalUsers').textContent = users.length;
    
    // Calculate average levels
    let totalSendingLevel = 0;
    let totalReceivingLevel = 0;
    let topLevel = 0;
    let usersWithLevels = 0;
    
    users.forEach((user, index) => {
        if (user.levelData && user.levelData.sending && user.levelData.receiving) {
            // Safely access level data with fallbacks
            const sendingLevel = user.levelData.sending.current_level || 0;
            const receivingLevel = user.levelData.receiving.current_level || 0;
            
            totalSendingLevel += sendingLevel;
            totalReceivingLevel += receivingLevel;
            
            const userMaxLevel = Math.max(sendingLevel, receivingLevel);
            
            if (userMaxLevel > topLevel) {
                topLevel = userMaxLevel;
            }
            
            usersWithLevels++;
        }
    });
    
    const avgSendingLevel = usersWithLevels > 0 ? 
        Math.round(totalSendingLevel / usersWithLevels) : 0;
    const avgReceivingLevel = usersWithLevels > 0 ? 
        Math.round(totalReceivingLevel / usersWithLevels) : 0;
    
    document.getElementById('avgSendingLevel').textContent = avgSendingLevel;
    document.getElementById('avgReceivingLevel').textContent = avgReceivingLevel;
    document.getElementById('topLevel').textContent = topLevel;
    
    logFunctionEnd('updateStatistics', {
        totalUsers: users.length,
        avgSendingLevel,
        avgReceivingLevel,
        topLevel,
        usersWithLevels
    });
}














        // Function to format large numbers
        function formatNumber(num) {
            logFunctionStart('formatNumber', { input: num });
            
            let result;
            if (num >= 1000000) {
                result = (num / 1000000).toFixed(1) + 'M';
            } else if (num >= 1000) {
                result = (num / 1000).toFixed(1) + 'K';
            } else {
                result = num.toString();
            }
            
            logDataTransformation('formatNumber', num, result);
            logFunctionEnd('formatNumber', { result });
            return result;
        }

        // Function to open user details modal
        function openUserDetailsModal(userId) {
            logModalAction('Opening', userId);
            logFunctionStart('openUserDetailsModal', { userId });
            
            const user = allUsers.find(u => u.id === userId);
            if (!user) {
                console.error(`❌ [openUserDetailsModal] User with ID ${userId} not found`);
                alert('User not found!');
                logFunctionEnd('openUserDetailsModal', { found: false });
                return;
            }
            
            console.log(`👤 [openUserDetailsModal] Found user: ${user.name || user.username}`);
            
            const modalTitle = document.getElementById('userDetailsModalLabel');
            const modalContent = document.getElementById('userDetailsContent');
            
            modalTitle.textContent = `User Details - ${user.name || user.username || 'Unknown User'}`;
            
            // Show loading state
            modalContent.innerHTML = `
                <div class="text-center py-4">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <p class="mt-2">Loading user details...</p>
                </div>
            `;
            
            console.log(`👤 [openUserDetailsModal] User level data already loaded: ${!!user.levelData}`);
            
            // Load user level data if not already loaded
            if (!user.levelData) {
                console.log(`👤 [openUserDetailsModal] Loading level data for user ${userId}`);
                loadUserLevel(userId)
                    .then(levelData => {
                        user.levelData = levelData;
                        console.log(`✅ [openUserDetailsModal] Level data loaded for user ${userId}`);
                        displayUserDetails(user);
                        logFunctionEnd('openUserDetailsModal', { levelDataLoaded: true });
                    })
                    .catch(error => {
                        console.error(`❌ [openUserDetailsModal] Error loading level for user ${userId}:`, error);
                        displayUserDetails(user, true);
                        logFunctionEnd('openUserDetailsModal', { levelDataLoaded: false, error: error.message });
                    });
            } else {
                console.log(`✅ [openUserDetailsModal] Using cached level data for user ${userId}`);
                displayUserDetails(user);
                logFunctionEnd('openUserDetailsModal', { levelDataLoaded: true, fromCache: true });
            }
            
            // Show modal
            const userDetailsModal = new bootstrap.Modal(document.getElementById('userDetailsModal'));
            userDetailsModal.show();
            console.log(`🪟 [openUserDetailsModal] Modal shown for user ${userId}`);
        }




        // // Function to display user details in modal
        // function displayUserDetails(user, levelError = false) {
        //     logFunctionStart('displayUserDetails', { 
        //         userId: user.id, 
        //         userName: user.name || user.username,
        //         levelError: levelError
        //     });
            
        //     const modalContent = document.getElementById('userDetailsContent');
        //     const levelData = user.levelData;
            
        //     const sendingLevel = levelData ? levelData.sending.current_level : 0;
        //     const receivingLevel = levelData ? levelData.receiving.current_level : 0;
        //     const sendingExp = levelData ? levelData.total_sending_exp : 0;
        //     const receivingExp = levelData ? levelData.total_receiving_exp : 0;
        //     const totalExp = sendingExp + receivingExp;
            
        //     const sendingProgress = levelData ? levelData.sending.progress_percentage : 0;
        //     const receivingProgress = levelData ? levelData.receiving.progress_percentage : 0;
            
        //     const sendingNextLevel = levelData ? levelData.sending.exp_to_next_level : 0;
        //     const receivingNextLevel = levelData ? levelData.receiving.exp_to_next_level : 0;
            
        //     const createdAt = new Date(user.created_at || user.registration_date);
        //     const formattedDate = createdAt.toLocaleDateString();
            
        //     console.log(`👤 [displayUserDetails] Rendering details for user ${user.id}:`, {
        //         sendingLevel,
        //         receivingLevel,
        //         totalExp,
        //         sendingProgress,
        //         receivingProgress
        //     });
            
        //     modalContent.innerHTML = `
        //         <div class="row">
        //             <div class="col-md-4 text-center mb-4">
                       
        //                      class="rounded-circle mb-3" width="120" height="120" alt="${user.name || user.username}">
        //                 <h4>${user.name || user.username || 'Unknown User'}</h4>
        //                 <p class="text-muted">User ID: ${user.id}</p>
        //             </div>
        //             <div class="col-md-8">
        //                 <div class="row">
        //                     <div class="col-12 mb-3">
        //                         <h5><i class="fas fa-info-circle me-2"></i>Basic Information</h5>
        //                         <div class="card">
        //                             <div class="card-body">
        //                                 <div class="row">
        //                                     <div class="col-md-6">
        //                                         <p><strong>Username:</strong> ${user.username || 'N/A'}</p>
        //                                         <p><strong>Email:</strong> ${user.email || 'N/A'}</p>
        //                                         <p><strong>Phone:</strong> ${user.phone || 'N/A'}</p>
        //                                     </div>
        //                                     <div class="col-md-6">
        //                                         <p><strong>Country:</strong> ${user.country || 'N/A'}</p>
        //                                         <p><strong>Registered:</strong> ${formattedDate}</p>
        //                                         <p><strong>Status:</strong> ${user.merchant === 1 ? 
        //                                             '<span class="badge bg-success">Merchant</span>' : 
        //                                             '<span class="badge bg-secondary">User</span>'}</p>
        //                                     </div>
        //                                 </div>
        //                             </div>
        //                         </div>
        //                     </div>
                            
        //                     <div class="col-12">
        //                         <h5><i class="fas fa-chart-line me-2"></i>Level Statistics</h5>
        //                         ${levelError ? `
        //                             <div class="alert alert-warning">
        //                                 <i class="fas fa-exclamation-triangle me-2"></i>
        //                                 Level data could not be loaded for this user.
        //                             </div>
        //                         ` : `
        //                             <div class="row">
        //                                 <div class="col-md-6 mb-3">
        //                                     <div class="card">
        //                                         <div class="card-header bg-warning text-dark">
        //                                             <h6 class="mb-0"><i class="fas fa-paper-plane me-2"></i>Sending Level</h6>
        //                                         </div>
        //                                         <div class="card-body text-center">
        //                                             <div class="h1 mb-2">${sendingLevel}</div>
        //                                             <div class="progress mb-2">
        //                                                 <div class="progress-bar bg-warning" role="progressbar" 
        //                                                      style="width: ${sendingProgress}%" 
        //                                                      aria-valuenow="${sendingProgress}" 
        //                                                      aria-valuemin="0" 
        //                                                      aria-valuemax="100"></div>
        //                                             </div>
        //                                             <p class="small mb-1">Progress: ${sendingProgress}%</p>
        //                                             <p class="small text-muted">Next Level: ${formatNumber(sendingNextLevel)} EXP needed</p>
        //                                             <p class="small text-muted">Total EXP: ${formatNumber(sendingExp)}</p>
        //                                         </div>
        //                                     </div>
        //                                 </div>
        //                                 <div class="col-md-6 mb-3">
        //                                     <div class="card">
        //                                         <div class="card-header bg-info text-white">
        //                                             <h6 class="mb-0"><i class="fas fa-gift me-2"></i>Receiving Level</h6>
        //                                         </div>
        //                                         <div class="card-body text-center">
        //                                             <div class="h1 mb-2">${receivingLevel}</div>
        //                                             <div class="progress mb-2">
        //                                                 <div class="progress-bar bg-info" role="progressbar" 
        //                                                      style="width: ${receivingProgress}%" 
        //                                                      aria-valuenow="${receivingProgress}" 
        //                                                      aria-valuemin="0" 
        //                                                      aria-valuemax="100"></div>
        //                                             </div>
        //                                             <p class="small mb-1">Progress: ${receivingProgress}%</p>
        //                                             <p class="small text-muted">Next Level: ${formatNumber(receivingNextLevel)} EXP needed</p>
        //                                             <p class="small text-muted">Total EXP: ${formatNumber(receivingExp)}</p>
        //                                         </div>
        //                                     </div>
        //                                 </div>
        //                             </div>
        //                             <div class="card">
        //                                 <div class="card-header bg-success text-white">
        //                                     <h6 class="mb-0"><i class="fas fa-star me-2"></i>Total Experience</h6>
        //                                 </div>
        //                                 <div class="card-body text-center">
        //                                     <h2 class="text-success">${formatNumber(totalExp)} EXP</h2>
        //                                     <div class="row mt-3">
        //                                         <div class="col-6">
        //                                             <p class="mb-0"><strong>Sending EXP:</strong></p>
        //                                             <p class="h5 text-warning">${formatNumber(sendingExp)}</p>
        //                                         </div>
        //                                         <div class="col-6">
        //                                             <p class="mb-0"><strong>Receiving EXP:</strong></p>
        //                                             <p class="h5 text-info">${formatNumber(receivingExp)}</p>
        //                                         </div>
        //                                     </div>
        //                                 </div>
        //                             </div>
        //                         `}
        //                     </div>
        //                 </div>
        //             </div>
        //         </div>
        //     `;
            
        //     console.log(`✅ [displayUserDetails] User details rendered for user ${user.id}`);
        //     logFunctionEnd('displayUserDetails', { rendered: true });
        // }
       
        // ==================== ALERT MANAGEMENT SYSTEM ====================
     
function showAlert(message, type = 'info', duration = 5000) {
    logFunctionStart('showAlert', { message, type, duration });
    
    // Create alert container if it doesn't exist
    let alertContainer = document.getElementById('alertContainer');
    if (!alertContainer) {
        alertContainer = document.createElement('div');
        alertContainer.id = 'alertContainer';
        alertContainer.style.cssText = `
            position: fixed;
            top: 80px;
            right: 20px;
            z-index: 9999;
            width: 350px;
        `;
        document.body.appendChild(alertContainer);
    }
    
    // Create alert element
    const alertId = 'alert-' + Date.now();
    const alertDiv = document.createElement('div');
    alertDiv.id = alertId;
    alertDiv.className = `alert alert-${type} alert-dismissible fade show shadow`;
    alertDiv.style.cssText = `
        animation: slideIn 0.3s ease;
        margin-bottom: 10px;
    `;
    
    // Add icon based on type
    const icons = {
        'success': 'check-circle',
        'danger': 'exclamation-triangle',
        'warning': 'exclamation-circle',
        'info': 'info-circle'
    };
    
    alertDiv.innerHTML = `
        <div class="d-flex align-items-start">
            <i class="fas fa-${icons[type] || 'info-circle'} me-2 mt-1"></i>
            <div class="flex-grow-1">${message}</div>
            <button type="button" class="btn-close" onclick="removeAlert('${alertId}')"></button>
        </div>
    `;
    
    // Add CSS animation for alerts
    if (!document.getElementById('alertStyles')) {
        const style = document.createElement('style');
        style.id = 'alertStyles';
        style.textContent = `
            @keyframes slideIn {
                from {
                    transform: translateX(100%);
                    opacity: 0;
                }
                to {
                    transform: translateX(0);
                    opacity: 1;
                }
            }
            
            @keyframes slideOut {
                from {
                    transform: translateX(0);
                    opacity: 1;
                }
                to {
                    transform: translateX(100%);
                    opacity: 0;
                }
            }
            
            .alert-slide-out {
                animation: slideOut 0.3s ease forwards;
            }
        `;
        document.head.appendChild(style);
    }
    
    // Add to container
    alertContainer.appendChild(alertDiv);
    
    // Auto remove after duration
    setTimeout(() => {
        removeAlert(alertId);
    }, duration);
    
    console.log(`🔔 [showAlert] Alert shown: ${message}`);
    logFunctionEnd('showAlert', { alertId, message });
}

function removeAlert(alertId) {
    const alert = document.getElementById(alertId);
    if (alert) {
        alert.classList.add('alert-slide-out');
        setTimeout(() => {
            if (alert.parentNode) {
                alert.remove();
            }
        }, 300);
        console.log(`🔔 [removeAlert] Alert removed: ${alertId}`);
    }
}

// Function to show confirmation alert for both values
function showLevelChangeAlert(sendingValue, receivingValue, action = 'updated') {
    logFunctionStart('showLevelChangeAlert', { sendingValue, receivingValue, action });
    
    const message = `
        <div>
            <strong>Levels ${action} successfully!</strong>
            <div class="mt-2 small">
                <div><i class="fas fa-paper-plane text-warning me-2"></i>Sending Level: ${sendingValue}</div>
                <div><i class="fas fa-gift text-info me-2"></i>Receiving Level: ${receivingValue}</div>
            </div>
        </div>
    `;
    
    showAlert(message, 'success');
    logFunctionEnd('showLevelChangeAlert');
}
// ==================== END ALERT MANAGEMENT ====================


   // Helper functions for level management
function updateSendingLevel(userId) {
    const level = parseInt(document.getElementById(`sendingLevelInput_${userId}`).value);
    if (level && level > 0) {
        updateUserLevels(userId, { sending_level: level })
            .then(() => showAlert(`Sending level updated to ${level}`, 'success'))
            .catch(error => showAlert(`Error updating sending level: ${error.message}`, 'danger'));
    }
}

function updateReceivingLevel(userId) {
    const level = parseInt(document.getElementById(`receivingLevelInput_${userId}`).value);
    if (level && level > 0) {
        updateUserLevels(userId, { receiving_level: level })
            .then(() => showAlert(`Receiving level updated to ${level}`, 'success'))
            .catch(error => showAlert(`Error updating receiving level: ${error.message}`, 'danger'));
    }
}

function updateSendingExp(userId) {
    const exp = parseInt(document.getElementById(`sendingExpInput_${userId}`).value);
    if (exp >= 0) {
        updateUserLevels(userId, { sending_exp: exp })
            .then(() => showAlert(`Sending EXP updated to ${formatNumber(exp)}`, 'success'))
            .catch(error => showAlert(`Error updating sending EXP: ${error.message}`, 'danger'));
    }
}

function updateReceivingExp(userId) {
    const exp = parseInt(document.getElementById(`receivingExpInput_${userId}`).value);
    if (exp >= 0) {
        updateUserLevels(userId, { receiving_exp: exp })
            .then(() => showAlert(`Receiving EXP updated to ${formatNumber(exp)}`, 'success'))
            .catch(error => showAlert(`Error updating receiving EXP: ${error.message}`, 'danger'));
    }
}

function quickAddExp(userId, amount, type) {
    addUserExp(userId, amount, type)
        .then(() => showAlert(`Added ${amount} ${type} EXP successfully!`, 'success'))
        .catch(error => showAlert(`Error adding EXP: ${error.message}`, 'danger'));
}

function resetUserLevelsConfirm(userId) {
    if (confirm('Are you sure you want to reset this user\'s levels to default? This cannot be undone.')) {
        resetUserLevels(userId)
            .then(() => {
                showLevelChangeAlert('1', '1', 'reset');
                // Refresh user details
                const user = allUsers.find(u => u.id === userId);
                if (user) {
                    user.levelData = null;
                    loadUserLevel(userId)
                        .then(levelData => {
                            user.levelData = levelData;
                            displayUserDetails(user);
                        });
                }
            })
            .catch(error => showAlert(`Error resetting levels: ${error.message}`, 'danger'));
    }
}

// Function to update both levels at once with single alert
function updateBothLevels(userId) {
    const sendingLevel = parseInt(document.getElementById(`sendingLevelInput_${userId}`).value);
    const receivingLevel = parseInt(document.getElementById(`receivingLevelInput_${userId}`).value);
    
    if (sendingLevel > 0 && receivingLevel > 0) {
        updateUserLevels(userId, { 
            sending_level: sendingLevel,
            receiving_level: receivingLevel
        })
            .then(() => showLevelChangeAlert(sendingLevel, receivingLevel, 'updated'))
            .catch(error => showAlert(`Error updating levels: ${error.message}`, 'danger'));
    }
}
// ==================== LEVEL MANAGEMENT API FUNCTIONS ====================
function updateUserLevels(userId, levelData) {
    logFunctionStart('updateUserLevels', { userId, levelData });
    
    const apiUrl = `${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.UPDATE_LEVELS}?action=update_user_levels`;
    
    return new Promise((resolve, reject) => {
        logApiCall('Update User Levels', apiUrl, 'POST', {
            'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
            'Content-Type': 'application/json'
        }, { userId, ...levelData });
        
        fetch(apiUrl, {
            method: 'POST',
            headers: {
                'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                user_id: userId,
                ...levelData
            })
        })
        .then(response => {
            logApiResponse('Update User Levels', response);
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            return response.json();
        })
        .then(data => {
            logApiData('Update User Levels', data);
            if (data.status === 'success') {
                console.log(`✅ [updateUserLevels] Successfully updated levels for user ${userId}`);
                
                // Check for max level in response
                if (data.is_max_level) {
                    console.log(`🎉 [MAX LEVEL ACHIEVED] User ${userId} has reached maximum level ${data.level}!`);
                    alert(`🎉 MAX LEVEL ACHIEVED! User ${userId} has reached maximum level ${data.level}!`);
                }
                if (data.is_max_exp) {
                    console.log(`📊 [MAX EXP REACHED] User ${userId} has maximum experience (${data.exp}) for their level!`);
                    alert(`📊 MAX EXP REACHED! User ${userId} has maximum experience for level ${data.level}!`);
                }
                
                logFunctionEnd('updateUserLevels', { success: true });
                resolve(data);
                
                // Reload user data to reflect changes
                loadUserLevel(userId)
                    .then(levelData => {
                        const user = allUsers.find(u => u.id === userId);
                        if (user) {
                            user.levelData = levelData;
                            updateUserRow(userId);
                            updateStatistics(allUsers);
                            
                            // Check for max level in loaded data
                            if (levelData.is_max_level) {
                                console.log(`🎯 [LEVEL SYNC] User ${userId} is at MAX LEVEL ${levelData.level}`);
                                alert(`🎯 User ${userId} is at MAX LEVEL ${levelData.level}!`);
                            }
                            if (levelData.is_max_exp) {
                                console.log(`⚡ [EXP SYNC] User ${userId} has MAX EXP (${levelData.current_exp}/${levelData.exp_to_next_level})`);
                                alert(`⚡ User ${userId} has MAXIMUM EXP for their level!`);
                            }
                        }
                    });
            } else {
                console.warn(`⚠️ [updateUserLevels] API returned error:`, data);
                reject(new Error(data.message || 'Failed to update user levels'));
            }
        })
        .catch(error => {
            logFunctionError('updateUserLevels', error);
            reject(error);
        });
    });
}

function addUserExp(userId, amount, type) {
    logFunctionStart('addUserExp', { userId, amount, type });
    
    const apiUrl = `${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.UPDATE_LEVELS}?action=add_user_exp`;
    
    return new Promise((resolve, reject) => {
        logApiCall('Add User EXP', apiUrl, 'POST', {
            'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
            'Content-Type': 'application/json'
        }, { userId, amount, type });
        
        fetch(apiUrl, {
            method: 'POST',
            headers: {
                'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                user_id: userId,
                amount: amount,
                type: type
            })
        })
        .then(response => {
            logApiResponse('Add User EXP', response);
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            return response.json();
        })
        .then(data => {
            logApiData('Add User EXP', data);
            if (data.status === 'success') {
                console.log(`✅ [addUserExp] Successfully added ${amount} ${type} EXP to user ${userId}`);
                
                // Check for max level/exp in response
                if (data.level_up) {
                    console.log(`⬆️ [LEVEL UP] User ${userId} leveled up to level ${data.new_level}!`);
                    
                    if (data.is_max_level) {
                        console.log(`🏆 [MAX LEVEL REACHED] User ${userId} has achieved MAXIMUM LEVEL ${data.new_level}!`);
                        alert(`🏆 MAXIMUM LEVEL ACHIEVED! User ${userId} is now at MAX LEVEL ${data.new_level}!`);
                    } else {
                        alert(`🎉 LEVEL UP! User ${userId} is now level ${data.new_level}!`);
                    }
                }
                
                if (data.is_max_exp) {
                    console.log(`📈 [MAX EXP] User ${userId} now has MAXIMUM EXP (${data.current_exp}/${data.exp_to_next_level})`);
                    alert(`📈 User ${userId} has reached MAXIMUM EXP for their current level!`);
                }
                
                logFunctionEnd('addUserExp', { success: true });
                resolve(data);
                
                // Reload user data
                loadUserLevel(userId)
                    .then(levelData => {
                        const user = allUsers.find(u => u.id === userId);
                        if (user) {
                            user.levelData = levelData;
                            updateUserRow(userId);
                            updateStatistics(allUsers);
                            
                            // Additional max level checks after reload
                            if (levelData.is_max_level) {
                                console.log(`🔥 [FINAL MAX CHECK] User ${userId} confirmed at MAX LEVEL ${levelData.level}`);
                                alert(`🔥 CONFIRMED: User ${userId} is at ABSOLUTE MAX LEVEL ${levelData.level}!`);
                            }
                            if (levelData.is_max_exp) {
                                console.log(`💯 [FINAL MAX EXP] User ${userId} confirmed with FULL EXP: ${levelData.current_exp}`);
                                alert(`💯 User ${userId} has FULL MAXIMUM EXP possible!`);
                            }
                        }
                    });
            } else {
                console.warn(`⚠️ [addUserExp] API returned error:`, data);
                reject(new Error(data.message || 'Failed to add user EXP'));
            }
        })
        .catch(error => {
            logFunctionError('addUserExp', error);
            reject(error);
        });
    });
}

function resetUserLevels(userId) {
    logFunctionStart('resetUserLevels', { userId });
    
    const apiUrl = `${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.UPDATE_LEVELS}?action=reset_user_levels`;
    
    return new Promise((resolve, reject) => {
        logApiCall('Reset User Levels', apiUrl, 'POST', {
            'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
            'Content-Type': 'application/json'
        }, { userId });
        
        fetch(apiUrl, {
            method: 'POST',
            headers: {
                'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                user_id: userId
            })
        })
        .then(response => {
            logApiResponse('Reset User Levels', response);
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            return response.json();
        })
        .then(data => {
            logApiData('Reset User Levels', data);
            if (data.status === 'success') {
                console.log(`✅ [resetUserLevels] Successfully reset levels for user ${userId}`);
                console.log(`🔄 [RESET COMPLETE] User ${userId} level data has been completely reset to defaults`);
                alert(`🔄 User ${userId} level data has been completely reset!`);
                
                logFunctionEnd('resetUserLevels', { success: true });
                resolve(data);
                
                // Reload user data
                loadUserLevel(userId)
                    .then(levelData => {
                        const user = allUsers.find(u => u.id === userId);
                        if (user) {
                            user.levelData = levelData;
                            updateUserRow(userId);
                            updateStatistics(allUsers);
                            console.log(`🔄 [RELOAD COMPLETE] User ${userId} data reloaded after reset`);
                        }
                    });
            } else {
                console.warn(`⚠️ [resetUserLevels] API returned error:`, data);
                reject(new Error(data.message || 'Failed to reset user levels'));
            }
        })
        .catch(error => {
            logFunctionError('resetUserLevels', error);
            reject(error);
        });
    });
}
// ==================== END LEVEL MANAGEMENT API ====================

// Enhanced function to display user details with level management
function displayUserDetails(user, levelError = false) {
    logFunctionStart('displayUserDetails', { 
        userId: user.id, 
        userName: user.name || user.username,
        levelError: levelError
    });
    
    const modalContent = document.getElementById('userDetailsContent');
    const levelData = user.levelData;
    
    // Safely get sending level and progress
    let sendingLevel = 1;
    let sendingExp = 0;
    let sendingProgress = 0;
    let sendingNextLevel = 0;
    
    if (levelData) {
        sendingExp = levelData.total_sending_exp || 0;
        
        if (levelData.sending) {
            sendingLevel = levelData.sending.current_level || levelData.sending_level || 1;
            sendingProgress = levelData.sending.progress_percentage || 0;
            sendingNextLevel = levelData.sending.exp_to_next_level || 0;
        } else if (levelData.sending_level) {
            sendingLevel = levelData.sending_level;
            sendingProgress = 0;
            sendingNextLevel = 1000;
        }
    }
    
    // Safely get receiving level and progress
    let receivingLevel = 1;
    let receivingExp = 0;
    let receivingProgress = 0;
    let receivingNextLevel = 0;
    
    if (levelData) {
        receivingExp = levelData.total_receiving_exp || 0;
        
        if (levelData.receiving) {
            receivingLevel = levelData.receiving.current_level || levelData.receiving_level || 1;
            receivingProgress = levelData.receiving.progress_percentage || 0;
            receivingNextLevel = levelData.receiving.exp_to_next_level || 0;
        } else if (levelData.receiving_level) {
            receivingLevel = levelData.receiving_level;
            receivingProgress = 0;
            receivingNextLevel = 1000;
        }
    }
    
    const totalExp = sendingExp + receivingExp;
    const createdAt = new Date(user.created_at || user.registration_date);
    const formattedDate = createdAt.toLocaleDateString();
    
    modalContent.innerHTML = `
        <div class="row">
            <div class="col-md-4 text-center mb-4">
                <img src="${user.profile_url || 'https://via.placeholder.com/120'}" 
                     class="rounded-circle mb-3" width="120" height="120" alt="${user.name || user.username}">
                <h4>${user.name || user.username || 'Unknown User'}</h4>
                <p class="text-muted">User ID: ${user.id}</p>
                
                <!-- Quick Actions -->
                <div class="mt-3">
                    <button class="btn btn-warning btn-sm me-1" onclick="quickAddExp(${user.id}, 1000, 'sending')">
                        <i class="fas fa-plus"></i> 1K Send
                    </button>
                    <button class="btn btn-info btn-sm me-1" onclick="quickAddExp(${user.id}, 1000, 'receiving')">
                        <i class="fas fa-plus"></i> 1K Receive
                    </button>
                    <button class="btn btn-danger btn-sm" onclick="resetUserLevelsConfirm(${user.id})">
                        <i class="fas fa-undo"></i> Reset
                    </button>
                </div>
            </div>
            <div class="col-md-8">
                <div class="row">
                    <div class="col-12 mb-3">
                        <h5><i class="fas fa-info-circle me-2"></i>Basic Information</h5>
                        <div class="card">
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-6">
                                        <p><strong>Username:</strong> ${user.username || 'N/A'}</p>
                                        <p><strong>Email:</strong> ${user.email || 'N/A'}</p>
                                        <p><strong>Phone:</strong> ${user.phone || 'N/A'}</p>
                                    </div>
                                    <div class="col-md-6">
                                        <p><strong>Country:</strong> ${user.country || 'N/A'}</p>
                                        <p><strong>Registered:</strong> ${formattedDate}</p>
                                        <p><strong>Status:</strong> ${user.merchant === 1 ? 
                                            '<span class="badge bg-success">Merchant</span>' : 
                                            '<span class="badge bg-secondary">User</span>'}</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Level Management Section -->
                    <div class="col-12 mb-3">
                        <h5><i class="fas fa-cogs me-2"></i>Level Management</h5>
                        <div class="card">
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-6">
                                        <h6>Sending Level Control</h6>
                                        <div class="input-group mb-2">
                                            <span class="input-group-text">Level</span>
                                            <input type="number" id="sendingLevelInput_${user.id}" class="form-control" value="${sendingLevel}" min="1" max="100">
                                            <button class="btn btn-outline-warning" onclick="updateSendingLevel(${user.id})">Update</button>
                                        </div>
                                        
                                    </div>
                                    <div class="col-md-6">
                                        <h6>Receiving Level Control</h6>
                                        <div class="input-group mb-2">
                                            <span class="input-group-text">Level</span>
                                            <input type="number" id="receivingLevelInput_${user.id}" class="form-control" value="${receivingLevel}" min="1" max="100">
                                            <button class="btn btn-outline-info" onclick="updateReceivingLevel(${user.id})">Update</button>
                                        </div>
                                      
                                    </div>
                                </div>
                                
                                <!-- Quick EXP Addition -->
                              
                            </div>
                        </div>
                    </div>
                    
                    <div class="col-12">
                        <h5><i class="fas fa-chart-line me-2"></i>Level Statistics</h5>
                        ${levelError ? `
                            <div class="alert alert-warning">
                                <i class="fas fa-exclamation-triangle me-2"></i>
                                Level data could not be loaded for this user.
                            </div>
                        ` : `
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <div class="card">
                                        <div class="card-header bg-warning text-dark">
                                            <h6 class="mb-0"><i class="fas fa-paper-plane me-2"></i>Sending Level</h6>
                                        </div>
                                        <div class="card-body text-center">
                                            <div class="h1 mb-2">${sendingLevel}</div>
                                            <div class="progress mb-2">
                                                <div class="progress-bar bg-warning" role="progressbar" 
                                                     style="width: ${sendingProgress}%" 
                                                     aria-valuenow="${sendingProgress}" 
                                                     aria-valuemin="0" 
                                                     aria-valuemax="100"></div>
                                            </div>
                                            <p class="small mb-1">Progress: ${sendingProgress}%</p>
                                            <p class="small text-muted">Next Level: ${formatNumber(sendingNextLevel)} EXP needed</p>
                                            <p class="small text-muted">Total EXP: ${formatNumber(sendingExp)}</p>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <div class="card">
                                        <div class="card-header bg-info text-white">
                                            <h6 class="mb-0"><i class="fas fa-gift me-2"></i>Receiving Level</h6>
                                        </div>
                                        <div class="card-body text-center">
                                            <div class="h1 mb-2">${receivingLevel}</div>
                                            <div class="progress mb-2">
                                                <div class="progress-bar bg-info" role="progressbar" 
                                                     style="width: ${receivingProgress}%" 
                                                     aria-valuenow="${receivingProgress}" 
                                                     aria-valuemin="0" 
                                                     aria-valuemax="100"></div>
                                            </div>
                                            <p class="small mb-1">Progress: ${receivingProgress}%</p>
                                            <p class="small text-muted">Next Level: ${formatNumber(receivingNextLevel)} EXP needed</p>
                                            <p class="small text-muted">Total EXP: ${formatNumber(receivingExp)}</p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="card">
                                <div class="card-header bg-success text-white">
                                    <h6 class="mb-0"><i class="fas fa-star me-2"></i>Total Experience</h6>
                                </div>
                                <div class="card-body text-center">
                                    <h2 class="text-success">${formatNumber(totalExp)} EXP</h2>
                                    <div class="row mt-3">
                                        <div class="col-6">
                                            <p class="mb-0"><strong>Sending EXP:</strong></p>
                                            <p class="h5 text-warning">${formatNumber(sendingExp)}</p>
                                        </div>
                                        <div class="col-6">
                                            <p class="mb-0"><strong>Receiving EXP:</strong></p>
                                            <p class="h5 text-info">${formatNumber(receivingExp)}</p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        `}
                    </div>
                </div>
            </div>
        </div>
    `;
    
    console.log(`✅ [displayUserDetails] User details rendered for user ${user.id}`);
    logFunctionEnd('displayUserDetails', { rendered: true });
}













// // Function to display user details in modal
// function displayUserDetails(user, levelError = false) {
//     logFunctionStart('displayUserDetails', { 
//         userId: user.id, 
//         userName: user.name || user.username,
//         levelError: levelError
//     });
    
//     const modalContent = document.getElementById('userDetailsContent');
//     const levelData = user.levelData;
    
//     // Safely get sending level and progress
//     let sendingLevel = 1;
//     let sendingExp = 0;
//     let sendingProgress = 0;
//     let sendingNextLevel = 0;
    
//     if (levelData) {
//         sendingExp = levelData.total_sending_exp || 0;
        
//         if (levelData.sending) {
//             sendingLevel = levelData.sending.current_level || levelData.sending_level || 1;
//             sendingProgress = levelData.sending.progress_percentage || 0;
//             sendingNextLevel = levelData.sending.exp_to_next_level || 0;
//         } else if (levelData.sending_level) {
//             sendingLevel = levelData.sending_level;
//             sendingProgress = 0;
//             sendingNextLevel = 1000; // Default value
//         }
//     }
    
//     // Safely get receiving level and progress
//     let receivingLevel = 1;
//     let receivingExp = 0;
//     let receivingProgress = 0;
//     let receivingNextLevel = 0;
    
//     if (levelData) {
//         receivingExp = levelData.total_receiving_exp || 0;
        
//         if (levelData.receiving) {
//             receivingLevel = levelData.receiving.current_level || levelData.receiving_level || 1;
//             receivingProgress = levelData.receiving.progress_percentage || 0;
//             receivingNextLevel = levelData.receiving.exp_to_next_level || 0;
//         } else if (levelData.receiving_level) {
//             receivingLevel = levelData.receiving_level;
//             receivingProgress = 0;
//             receivingNextLevel = 1000; // Default value
//         }
//     }
    
//     const totalExp = sendingExp + receivingExp;
    
//     const createdAt = new Date(user.created_at || user.registration_date);
//     const formattedDate = createdAt.toLocaleDateString();
    
//     console.log(`👤 [displayUserDetails] Rendering details for user ${user.id}:`, {
//         sendingLevel,
//         receivingLevel,
//         totalExp,
//         sendingProgress,
//         receivingProgress,
//         levelData
//     });
    
//     modalContent.innerHTML = `
//         <div class="row">
//             <div class="col-md-4 text-center mb-4">
//                 <img src="${user.profile_url || 'https://via.placeholder.com/120'}" 
//                      class="rounded-circle mb-3" width="120" height="120" alt="${user.name || user.username}">
//                 <h4>${user.name || user.username || 'Unknown User'}</h4>
//                 <p class="text-muted">User ID: ${user.id}</p>
//             </div>
//             <div class="col-md-8">
//                 <div class="row">
//                     <div class="col-12 mb-3">
//                         <h5><i class="fas fa-info-circle me-2"></i>Basic Information</h5>
//                         <div class="card">
//                             <div class="card-body">
//                                 <div class="row">
//                                     <div class="col-md-6">
//                                         <p><strong>Username:</strong> ${user.username || 'N/A'}</p>
//                                         <p><strong>Email:</strong> ${user.email || 'N/A'}</p>
//                                         <p><strong>Phone:</strong> ${user.phone || 'N/A'}</p>
//                                     </div>
//                                     <div class="col-md-6">
//                                         <p><strong>Country:</strong> ${user.country || 'N/A'}</p>
//                                         <p><strong>Registered:</strong> ${formattedDate}</p>
//                                         <p><strong>Status:</strong> ${user.merchant === 1 ? 
//                                             '<span class="badge bg-success">Merchant</span>' : 
//                                             '<span class="badge bg-secondary">User</span>'}</p>
//                                     </div>
//                                 </div>
//                             </div>
//                         </div>
//                     </div>
                    
//                     <div class="col-12">
//                         <h5><i class="fas fa-chart-line me-2"></i>Level Statistics</h5>
//                         ${levelError ? `
//                             <div class="alert alert-warning">
//                                 <i class="fas fa-exclamation-triangle me-2"></i>
//                                 Level data could not be loaded for this user.
//                             </div>
//                         ` : `
//                             <div class="row">
//                                 <div class="col-md-6 mb-3">
//                                     <div class="card">
//                                         <div class="card-header bg-warning text-dark">
//                                             <h6 class="mb-0"><i class="fas fa-paper-plane me-2"></i>Sending Level</h6>
//                                         </div>
//                                         <div class="card-body text-center">
//                                             <div class="h1 mb-2">${sendingLevel}</div>
//                                             <div class="progress mb-2">
//                                                 <div class="progress-bar bg-warning" role="progressbar" 
//                                                      style="width: ${sendingProgress}%" 
//                                                      aria-valuenow="${sendingProgress}" 
//                                                      aria-valuemin="0" 
//                                                      aria-valuemax="100"></div>
//                                             </div>
//                                             <p class="small mb-1">Progress: ${sendingProgress}%</p>
//                                             <p class="small text-muted">Next Level: ${formatNumber(sendingNextLevel)} EXP needed</p>
//                                             <p class="small text-muted">Total EXP: ${formatNumber(sendingExp)}</p>
//                                         </div>
//                                     </div>
//                                 </div>
//                                 <div class="col-md-6 mb-3">
//                                     <div class="card">
//                                         <div class="card-header bg-info text-white">
//                                             <h6 class="mb-0"><i class="fas fa-gift me-2"></i>Receiving Level</h6>
//                                         </div>
//                                         <div class="card-body text-center">
//                                             <div class="h1 mb-2">${receivingLevel}</div>
//                                             <div class="progress mb-2">
//                                                 <div class="progress-bar bg-info" role="progressbar" 
//                                                      style="width: ${receivingProgress}%" 
//                                                      aria-valuenow="${receivingProgress}" 
//                                                      aria-valuemin="0" 
//                                                      aria-valuemax="100"></div>
//                                             </div>
//                                             <p class="small mb-1">Progress: ${receivingProgress}%</p>
//                                             <p class="small text-muted">Next Level: ${formatNumber(receivingNextLevel)} EXP needed</p>
//                                             <p class="small text-muted">Total EXP: ${formatNumber(receivingExp)}</p>
//                                         </div>
//                                     </div>
//                                 </div>
//                             </div>
//                             <div class="card">
//                                 <div class="card-header bg-success text-white">
//                                     <h6 class="mb-0"><i class="fas fa-star me-2"></i>Total Experience</h6>
//                                 </div>
//                                 <div class="card-body text-center">
//                                     <h2 class="text-success">${formatNumber(totalExp)} EXP</h2>
//                                     <div class="row mt-3">
//                                         <div class="col-6">
//                                             <p class="mb-0"><strong>Sending EXP:</strong></p>
//                                             <p class="h5 text-warning">${formatNumber(sendingExp)}</p>
//                                         </div>
//                                         <div class="col-6">
//                                             <p class="mb-0"><strong>Receiving EXP:</strong></p>
//                                             <p class="h5 text-info">${formatNumber(receivingExp)}</p>
//                                         </div>
//                                     </div>
//                                 </div>
//                             </div>
//                         `}
//                     </div>
//                 </div>
//             </div>
//         </div>
//     `;
    
//     console.log(`✅ [displayUserDetails] User details rendered for user ${user.id}`);
//     logFunctionEnd('displayUserDetails', { rendered: true });
// }





        // Global state logging function (can be called from console)
        window.logGlobalState = function() {
            console.log("🔍 ========== GLOBAL STATE DUMP ==========");
            console.log("📊 All Users:", allUsers);
            console.log("🔍 Filtered Users:", filteredUsers);
            console.log("📄 Pagination:", {
                currentPage,
                usersPerPage,
                totalPages: Math.ceil(filteredUsers.length / usersPerPage)
            });
            console.log("⚙️ Current Filters:", currentFilters);
            console.log("🌐 API Config:", API_CONFIG);
            console.log("🔍 ========== END GLOBAL STATE ==========");
        };
    </script>
</body>
</html>

<?php
foot();
?>



















































































