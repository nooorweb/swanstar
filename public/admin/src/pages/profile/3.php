<?php
include_once __DIR__ . '/../../config.php';  
include_once __DIR__ . '/../../function.php';

head();
?>

<h1 class="mb-4">User Ban Management</h1>

<div class="card shadow-sm mb-4">
    <div class="card-header bg-danger text-white d-flex justify-content-between align-items-center">
        <h5 class="mb-0">All Users - Quick Ban Control</h5>
        <button class="btn btn-light btn-sm" id="refreshUsers">
            <i class="fas fa-sync-alt"></i> Refresh
        </button>
    </div>
    <div class="card-body">
        <div class="alert alert-info d-flex align-items-center mb-3">
            <i class="mdi mdi-information-outline"></i>
            <div>
                <strong>API Status:</strong> 
                <span id="apiStatus">Checking...</span>
            </div>
        </div>
        
        <div class="table-responsive">
            <table class="table table-striped table-hover" id="usersTable">
                <thead class="table-dark">
                    <tr>
                        <th>ID</th>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Phone</th>
                        <th>Country</th>
                        <th>Status</th>
                        <th>Ban Until</th>
                        <th>Ban Stats</th> <!-- New Column -->
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="usersTableBody">
                    <tr>
                        <td colspan="9" class="text-center">
                            <div class="spinner-border text-primary" role="status">
                                <span class="visually-hidden">Loading...</span>
                            </div>
                            <p class="mt-2">Loading users...</p>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Ban Modal -->
<div class="modal fade" id="banModal" tabindex="-1" aria-labelledby="banModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title" id="banModalLabel">
                    <i class="fas fa-ban me-2"></i>Ban User
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="banUserInfo" class="mb-3 p-3 bg-light rounded">
                    <!-- User info will be loaded here -->
                </div>
                
                <form id="banForm">
                    <input type="hidden" id="banUserId" name="user_id">
                    <input type="hidden" id="banAdminId" name="admin_id" value="1">
                    
                    <div class="mb-3">
                        <label class="form-label"><strong>Ban Duration</strong></label>
                        <select class="form-control" id="banDuration" name="ban_duration" required>
                            <option value="1day">1 Day</option>
                            <option value="3days" selected>3 Days</option>
                            <option value="7days">7 Days</option>
                            <option value="1month">1 Month</option>
                            <option value="permanent">Permanent</option>
                        </select>
                        <div class="form-text">Select how long to ban the user</div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label"><strong>Ban Reason</strong></label>
                        <textarea class="form-control" id="banReason" name="ban_reason" rows="3" 
                                  placeholder="Enter reason for banning..." required></textarea>
                    </div>
                </form>
                
                <div id="banResult" class="mt-3" style="display: none;"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" id="confirmBanBtn">
                    <i class="fas fa-ban me-1"></i> Confirm Ban
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Unban Modal -->
<div class="modal fade" id="unbanModal" tabindex="-1" aria-labelledby="unbanModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title" id="unbanModalLabel">
                    <i class="fas fa-check-circle me-2"></i>Unban User
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="unbanUserInfo" class="mb-3 p-3 bg-light rounded">
                    <!-- User info will be loaded here -->
                </div>
                
                <form id="unbanForm">
                    <input type="hidden" id="unbanUserId" name="user_id">
                    <input type="hidden" id="unbanAdminId" name="admin_id" value="1">
                    
                    <div class="mb-3">
                        <label class="form-label"><strong>Unban Reason</strong></label>
                        <textarea class="form-control" id="unbanReason" name="unban_reason" rows="3" 
                                  placeholder="Enter reason for unbanning..." required></textarea>
                    </div>
                </form>
                
                <div id="unbanResult" class="mt-3" style="display: none;"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-success" id="confirmUnbanBtn">
                    <i class="fas fa-check me-1"></i> Confirm Unban
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Ban Stats Modal -->
<div class="modal fade" id="banStatsModal" tabindex="-1" aria-labelledby="banStatsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-info text-white">
                <h5 class="modal-title" id="banStatsModalLabel">
                    <i class="fas fa-chart-bar me-2"></i>Ban Statistics
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="banStatsUserInfo" class="mb-3 p-3 bg-light rounded">
                    <!-- User info will be loaded here -->
                </div>
                
                <!-- Current Ban Status -->
                <div class="card mb-3">
                    <div class="card-header bg-warning">
                        <h6 class="mb-0">Current Ban Status</h6>
                    </div>
                    <div class="card-body">
                        <div id="currentBanStatus" class="text-center">
                            <div class="spinner-border spinner-border-sm" role="status">
                                <span class="visually-hidden">Loading...</span>
                            </div>
                            <span class="ms-2">Loading...</span>
                        </div>
                    </div>
                </div>
                
                <!-- Ban History -->
                <div class="card">
                    <div class="card-header">
                        <h6 class="mb-0">Ban History (Last 20 Records)</h6>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-sm table-hover" id="banHistoryTable">
                                <thead>
                                    <tr>
                                        <th>Type</th>
                                        <th>Room</th>
                                        <th>Duration</th>
                                        <th>Reason</th>
                                        <th>Banned By</th>
                                        <th>Date</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody id="banHistoryBody">
                                    <tr>
                                        <td colspan="7" class="text-center">
                                            <div class="spinner-border spinner-border-sm" role="status">
                                                <span class="visually-hidden">Loading...</span>
                                            </div>
                                            Loading ban history...
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                
                <div id="banStatsResult" class="mt-3" style="display: none;"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Configuration
const API_CONFIG = {
    BASE_URL: 'https://swanstarvoice.online',
    AUTH_TOKEN: '<CHANGE_ME>',
    ENDPOINTS: {
        GET_ALL_USERS: '/get_all_users.php',
        BAN_USER: '/admin_ban_user_g.php',
        UNBAN_USER: '/admin_unban_user_g.php',
        CHECK_BAN_STATUS: '/checkUserBanStatus.php'
    }
};

console.log("🔹 [DEBUG] API Configuration loaded");

// Main application logic
document.addEventListener('DOMContentLoaded', function() {
    const usersTableBody = document.getElementById('usersTableBody');
    const refreshUsersBtn = document.getElementById('refreshUsers');
    const apiStatus = document.getElementById('apiStatus');
    const confirmBanBtn = document.getElementById('confirmBanBtn');
    const confirmUnbanBtn = document.getElementById('confirmUnbanBtn');

    console.log("🔹 [DOMContentLoaded] Initializing application...");

    // Load users on page load
    loadUsers();
    
    // Refresh users when button is clicked
    refreshUsersBtn.addEventListener('click', () => {
        console.log("🔹 [refreshUsers] Refresh button clicked");
        loadUsers();
    });
    
    // Confirm ban button
    if (confirmBanBtn) {
        confirmBanBtn.addEventListener('click', confirmBan);
    }
    
    // Confirm unban button
    if (confirmUnbanBtn) {
        confirmUnbanBtn.addEventListener('click', confirmUnban);
    }

    // Function to load users from API
    function loadUsers() {
        const apiUrl = `${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.GET_ALL_USERS}`;
        
        console.log("🔹 [loadUsers] Fetching users from:", apiUrl);

        usersTableBody.innerHTML = `
            <tr>
                <td colspan="9" class="text-center">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <p class="mt-2">Loading users...</p>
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
            console.log("🔹 [loadUsers] API Response status:", response.status);
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            return response.json();
        })
        .then(data => {
            console.log("🔹 [loadUsers] API Response data:", data);
            if (data.status === 'success') {
                apiStatus.innerHTML = '<span class="text-success">✅ Connected</span>';
                displayUsers(data.users);
            } else {
                throw new Error(data.message || 'Failed to fetch users');
            }
        })
        .catch(error => {
            console.error('❌ [loadUsers] Error loading users:', error);
            apiStatus.innerHTML = '<span class="text-danger">❌ Connection Failed</span>';
            usersTableBody.innerHTML = `
                <tr>
                    <td colspan="9" class="text-center text-danger">
                        <i class="fas fa-exclamation-triangle"></i> 
                        <div>Failed to load users.</div>
                        <small class="text-muted">Error: ${error.message}</small>
                    </td>
                </tr>
            `;
        });
    }
    
    // Function to display users in the table
    function displayUsers(users) {
        console.log("🔹 [displayUsers] Displaying users:", users);
        
        if (!users || users.length === 0) {
            usersTableBody.innerHTML = `
                <tr>
                    <td colspan="9" class="text-center text-muted">
                        <i class="fas fa-users-slash"></i> No users found.
                    </td>
                </tr>
            `;
            return;
        }
        
        let html = '';
        users.forEach((user) => {
            // Check if user is banned
            const isBanned = user.is_banned == 1 || (user.banned_until && new Date(user.banned_until) > new Date());
            
            // Format ban until date
            let banUntilText = '';
            if (isBanned) {
                if (user.ban_expires_at) {
                    banUntilText = new Date(user.ban_expires_at).toLocaleDateString();
                } else if (user.banned_until) {
                    banUntilText = new Date(user.banned_until).toLocaleDateString();
                } else {
                    banUntilText = 'Permanent';
                }
            }
            
            html += `
                <tr>
                    <td><strong>${user.id}</strong></td>
                    <td>${user.name || user.username || '<span class="text-muted">No Name</span>'}</td>
                    <td>
                        <i class="fas fa-envelope text-primary me-1"></i>
                        ${user.email || '<span class="text-muted">No Email</span>'}
                    </td>
                    <td>${user.phone || '<span class="text-muted">-</span>'}</td>
                    <td>${user.country || '<span class="text-muted">-</span>'}</td>
                    <td>
                        ${isBanned ? 
                            `<span class="badge bg-danger">Banned</span>` : 
                            `<span class="badge bg-success">Active</span>`
                        }
                    </td>
                    <td>
                        ${isBanned ? 
                            `<small class="text-danger">${banUntilText}</small>` : 
                            `<span class="text-muted">-</span>`
                        }
                    </td>
                    <td>
                        <button class="btn btn-sm btn-outline-info" 
                                onclick="openBanStatsModal(${user.id}, '${(user.name || user.username || 'User').replace(/'/g, "\\'")}', '${user.email || ''}')"
                                title="View Ban Statistics">
                            <i class="fas fa-chart-bar"></i> Stats
                        </button>
                    </td>
                    <td>
                        <div class="btn-group btn-group-sm">
                            ${!isBanned ? 
                                `<button class="btn btn-outline-danger" onclick="openBanModal(${user.id}, '${(user.name || user.username || 'User').replace(/'/g, "\\'")}', '${user.email || ''}')">
                                    <i class="fas fa-ban"></i> Ban
                                </button>` : 
                                `<button class="btn btn-outline-success" onclick="openUnbanModal(${user.id}, '${(user.name || user.username || 'User').replace(/'/g, "\\'")}', '${user.email || ''}')">
                                    <i class="fas fa-check"></i> Unban
                                </button>`
                            }
                        </div>
                    </td>
                </tr>
            `;
        });
        
        usersTableBody.innerHTML = html;
    }
    
    // Function to confirm and execute ban
    function confirmBan() {
        const userId = document.getElementById('banUserId').value;
        const adminId = document.getElementById('banAdminId').value;
        const banDuration = document.getElementById('banDuration').value;
        const banReason = document.getElementById('banReason').value;
        
        const banResult = document.getElementById('banResult');
        const confirmBanBtn = document.getElementById('confirmBanBtn');
        
        console.log("🔹 [confirmBan] Starting ban process");
        
        // Validate inputs
        if (!userId || !banDuration || !banReason) {
            showResult('banResult', 'error', 'Please fill all required fields');
            return;
        }
        
        // Prepare request data for ban (ban from all rooms)
        const requestData = {
            admin_id: parseInt(adminId),
            target_user_id: parseInt(userId),
            room_ids: [],
            ban_duration: banDuration,
            ban_all_rooms: true,
            ban_reason: banReason
        };
        
        console.log("🔹 [confirmBan] Sending ban request:", requestData);
        
        // Show loading state
        confirmBanBtn.disabled = true;
        confirmBanBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Banning...';
        
        // Make API call
        fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.BAN_USER}`, {
            method: 'POST',
            headers: {
                'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
                'Content-Type': 'application/json'
            },
            body: JSON.stringify(requestData)
        })
        .then(response => {
            console.log("🔹 [confirmBan] Ban API response status:", response.status);
            return response.json();
        })
        .then(data => {
            console.log("🔹 [confirmBan] Ban API response data:", data);
            if (data.status === 'success') {
                showResult('banResult', 'success', data.message);
                // Close modal after 2 seconds and refresh
                setTimeout(() => {
                    const modal = bootstrap.Modal.getInstance(document.getElementById('banModal'));
                    if (modal) modal.hide();
                    loadUsers();
                }, 2000);
            } else {
                showResult('banResult', 'error', data.message);
            }
        })
        .catch(error => {
            console.error('❌ [confirmBan] Ban error:', error);
            showResult('banResult', 'error', 'Failed to ban user: ' + error.message);
        })
        .finally(() => {
            // Reset button state
            confirmBanBtn.disabled = false;
            confirmBanBtn.innerHTML = '<i class="fas fa-ban me-1"></i> Confirm Ban';
        });
    }
    
    // Function to confirm and execute unban
    function confirmUnban() {
        const userId = document.getElementById('unbanUserId').value;
        const adminId = document.getElementById('unbanAdminId').value;
        const unbanReason = document.getElementById('unbanReason').value;
        
        const unbanResult = document.getElementById('unbanResult');
        const confirmUnbanBtn = document.getElementById('confirmUnbanBtn');
        
        console.log("🔹 [confirmUnban] Starting unban process");
        
        // Validate inputs
        if (!userId || !unbanReason) {
            showResult('unbanResult', 'error', 'Please fill all required fields');
            return;
        }
        
        // Prepare request data for unban
        const requestData = {
            admin_id: parseInt(adminId),
            target_user_id: parseInt(userId),
            unban_reason: unbanReason,
            unban_type: 'account'
        };
        
        console.log("🔹 [confirmUnban] Sending unban request:", requestData);
        
        // Show loading state
        confirmUnbanBtn.disabled = true;
        confirmUnbanBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Unbanning...';
        
        // Make API call
        fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.UNBAN_USER}`, {
            method: 'POST',
            headers: {
                'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
                'Content-Type': 'application/json'
            },
            body: JSON.stringify(requestData)
        })
        .then(response => {
            console.log("🔹 [confirmUnban] Unban API response status:", response.status);
            return response.json();
        })
        .then(data => {
            console.log("🔹 [confirmUnban] Unban API response data:", data);
            if (data.status === 'success') {
                showResult('unbanResult', 'success', data.message);
                // Close modal after 2 seconds and refresh
                setTimeout(() => {
                    const modal = bootstrap.Modal.getInstance(document.getElementById('unbanModal'));
                    if (modal) modal.hide();
                    loadUsers();
                }, 2000);
            } else {
                showResult('unbanResult', 'error', data.message);
            }
        })
        .catch(error => {
            console.error('❌ [confirmUnban] Unban error:', error);
            showResult('unbanResult', 'error', 'Failed to unban user: ' + error.message);
        })
        .finally(() => {
            // Reset button state
            confirmUnbanBtn.disabled = false;
            confirmUnbanBtn.innerHTML = '<i class="fas fa-check me-1"></i> Confirm Unban';
        });
    }
    
    // Function to show result messages
    function showResult(elementId, type, message) {
        const resultElement = document.getElementById(elementId);
        if (resultElement) {
            resultElement.style.display = 'block';
            resultElement.className = `alert alert-${type === 'success' ? 'success' : 'danger'} mt-3`;
            resultElement.innerHTML = `
                <i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-triangle'} me-2"></i>
                ${message}
            `;
        }
        console.log(`🔹 [showResult] ${type}: ${message}`);
    }
});

// Global functions for button actions
function openBanModal(userId, userName, userEmail) {
    console.log("🔹 [openBanModal] Opening ban modal for user:", userId, userName);
    
    // Update modal content
    document.getElementById('banModalLabel').textContent = `Ban User: ${userName}`;
    document.getElementById('banUserInfo').innerHTML = `
        <strong>User ID:</strong> ${userId}<br>
        <strong>Name:</strong> ${userName}<br>
        <strong>Email:</strong> ${userEmail || 'No email'}
    `;
    
    document.getElementById('banUserId').value = userId;
    document.getElementById('banDuration').value = '3days';
    document.getElementById('banReason').value = '';
    
    const banResult = document.getElementById('banResult');
    if (banResult) {
        banResult.style.display = 'none';
    }
    
    // Show modal
    const banModalElement = document.getElementById('banModal');
    if (banModalElement) {
        const banModal = new bootstrap.Modal(banModalElement);
        banModal.show();
    }
}

function openUnbanModal(userId, userName, userEmail) {
    console.log("🔹 [openUnbanModal] Opening unban modal for user:", userId, userName);
    
    // Update modal content
    document.getElementById('unbanModalLabel').textContent = `Unban User: ${userName}`;
    document.getElementById('unbanUserInfo').innerHTML = `
        <strong>User ID:</strong> ${userId}<br>
        <strong>Name:</strong> ${userName}<br>
        <strong>Email:</strong> ${userEmail || 'No email'}
    `;
    
    document.getElementById('unbanUserId').value = userId;
    document.getElementById('unbanReason').value = '';
    
    const unbanResult = document.getElementById('unbanResult');
    if (unbanResult) {
        unbanResult.style.display = 'none';
    }
    
    // Show modal
    const unbanModalElement = document.getElementById('unbanModal');
    if (unbanModalElement) {
        const unbanModal = new bootstrap.Modal(unbanModalElement);
        unbanModal.show();
    }
}

function openBanStatsModal(userId, userName, userEmail) {
    console.log("🔹 [openBanStatsModal] Opening ban stats modal for user:", userId, userName);
    
    // Update modal content
    document.getElementById('banStatsModalLabel').textContent = `Ban Statistics: ${userName}`;
    document.getElementById('banStatsUserInfo').innerHTML = `
        <strong>User ID:</strong> ${userId}<br>
        <strong>Name:</strong> ${userName}<br>
        <strong>Email:</strong> ${userEmail || 'No email'}
    `;
    
    // Reset content
    document.getElementById('currentBanStatus').innerHTML = `
        <div class="spinner-border spinner-border-sm" role="status">
            <span class="visually-hidden">Loading...</span>
        </div>
        <span class="ms-2">Loading...</span>
    `;
    
    document.getElementById('banHistoryBody').innerHTML = `
        <tr>
            <td colspan="7" class="text-center">
                <div class="spinner-border spinner-border-sm" role="status">
                    <span class="visually-hidden">Loading...</span>
                </div>
                Loading ban history...
            </td>
        </tr>
    `;
    
    // Load ban statistics
    loadBanStatistics(userId);
    
    // Show modal
    const banStatsModalElement = document.getElementById('banStatsModal');
    if (banStatsModalElement) {
        const banStatsModal = new bootstrap.Modal(banStatsModalElement);
        banStatsModal.show();
    }
}

function loadBanStatistics(userId) {
    console.log("🔹 [loadBanStatistics] Loading ban stats for user:", userId);
    
    const requestData = {
        user_id: parseInt(userId),
        admin_id: 1
    };
    
    fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.CHECK_BAN_STATUS}`, {
        method: 'POST',
        headers: {
            'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
            'Content-Type': 'application/json'
        },
        body: JSON.stringify(requestData)
    })
    .then(response => {
        console.log("🔹 [loadBanStatistics] API Response status:", response.status);
        return response.json();
    })
    .then(data => {
        console.log("🔹 [loadBanStatistics] API Response data:", data);
        
        if (data.status === 'success') {
            // Display current ban status
            const currentStatus = data.data.current_ban_status;
            let statusHTML = '';
            
            if (currentStatus.is_banned) {
                const expiresText = currentStatus.expires_at ? 
                    `Expires: ${new Date(currentStatus.expires_at).toLocaleString()}` : 
                    'Permanent Ban';
                
                statusHTML = `
                    <div class="alert alert-danger">
                        <i class="fas fa-ban me-2"></i>
                        <strong>Currently Banned</strong><br>
                        <small>${expiresText}</small>
                    </div>
                `;
            } else {
                statusHTML = `
                    <div class="alert alert-success">
                        <i class="fas fa-check-circle me-2"></i>
                        <strong>Currently Not Banned</strong>
                    </div>
                `;
            }
            
            // Add room-specific bans
            if (currentStatus.room_bans && currentStatus.room_bans.length > 0) {
                statusHTML += '<div class="mt-2"><small><strong>Room Bans:</strong></small>';
                currentStatus.room_bans.forEach(ban => {
                    statusHTML += `
                        <div class="badge bg-warning text-dark ms-1 mb-1">
                            ${ban.room_name || 'Unknown Room'}
                        </div>
                    `;
                });
                statusHTML += '</div>';
            }
            
            document.getElementById('currentBanStatus').innerHTML = statusHTML;
            
            // Display ban history
            const banHistory = data.data.ban_history || [];
            let historyHTML = '';
            
            if (banHistory.length === 0) {
                historyHTML = `
                    <tr>
                        <td colspan="7" class="text-center text-muted">
                            <i class="fas fa-history"></i> No ban history found.
                        </td>
                    </tr>
                `;
            } else {
                banHistory.forEach(record => {
                    const isActive = record.is_active == 1;
                    const badgeClass = isActive ? 'badge bg-danger' : 'badge bg-success';
                    const statusText = isActive ? 'Active' : 'Inactive';
                    
                    historyHTML += `
                        <tr>
                            <td><small>${record.ban_type || 'Account'}</small></td>
                            <td>${record.room_name || 'All Rooms'}</td>
                            <td>${record.ban_duration || 'Permanent'}</td>
                            <td><small>${record.ban_reason || '-'}</small></td>
                            <td>${record.banned_by || 'System'}</td>
                            <td><small>${new Date(record.banned_at).toLocaleDateString()}</small></td>
                            <td><span class="${badgeClass}">${statusText}</span></td>
                        </tr>
                    `;
                });
            }
            
            document.getElementById('banHistoryBody').innerHTML = historyHTML;
        } else {
            document.getElementById('currentBanStatus').innerHTML = `
                <div class="alert alert-warning">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    Failed to load ban status
                </div>
            `;
            document.getElementById('banHistoryBody').innerHTML = `
                <tr>
                    <td colspan="7" class="text-center text-danger">
                        <i class="fas fa-exclamation-circle"></i> ${data.message}
                    </td>
                </tr>
            `;
        }
    })
    .catch(error => {
        console.error('❌ [loadBanStatistics] Error:', error);
        document.getElementById('currentBanStatus').innerHTML = `
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-triangle me-2"></i>
                Error loading ban status: ${error.message}
            </div>
        `;
        document.getElementById('banHistoryBody').innerHTML = `
            <tr>
                <td colspan="7" class="text-center text-danger">
                    <i class="fas fa-exclamation-circle"></i> Failed to load ban history
                </td>
            </tr>
        `;
    });
}

console.log("🔹 [FINAL] All JavaScript code loaded successfully!");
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

#banHistoryTable {
    font-size: 0.875rem;
}

#banHistoryTable th {
    background-color: #f8f9fa;
}

#banHistoryTable td {
    padding: 0.5rem;
}
</style>

<?php
foot();
?>