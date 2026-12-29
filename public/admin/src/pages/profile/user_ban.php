<?php
include_once __DIR__ . '/../../config.php';  
include_once __DIR__ . '/../../function.php';

head();
$adminCountry = function_exists('admin_get_country') ? trim((string) admin_get_country()) : '';
$isGodAdmin = function_exists('admin_is_super_admin') ? admin_is_super_admin() : false;
$lockedCountry = (!$isGodAdmin && $adminCountry !== '' && strcasecmp($adminCountry, 'Global') !== 0)
    ? $adminCountry
    : '';
?>

<h1 class="mb-4">User Ban Management</h1>

<div class="card shadow-sm mb-4">
    <div class="card-header bg-danger text-white d-flex justify-content-between align-items-center">
        <h5 class="mb-0">All Users - Ban Control</h5>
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
                        <th>Rooms</th>
                        <th>Last Activity</th>
                        <th>Ban Status</th>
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



<!-- Ban User Modal -->
<div class="modal fade" id="banUserModal" tabindex="-1" aria-labelledby="banUserModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-warning text-dark">
                <h5 class="modal-title" id="banUserModalLabel">
                    <i class="fas fa-ban me-2"></i>Ban User
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="banUserInfo" class="mb-3 p-3 bg-light rounded">
                    <!-- User info will be loaded here -->
                </div>
                
                <form id="banUserForm">
                    <input type="hidden" id="banTargetUserId" name="target_user_id">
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
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="banAllRooms" name="ban_all_rooms" checked>
                            <label class="form-check-label" for="banAllRooms">
                                <strong>Ban from ALL rooms</strong>
                            </label>
                        </div>
                        <div class="form-text">If checked, user will be banned from all rooms they are currently in</div>
                    </div>
                    
                    <div id="roomSelectionSection" class="mb-3" style="display: none;">
                        <label class="form-label"><strong>Select Rooms to Ban From</strong></label>
                        <div id="userRoomsList" class="border rounded p-3" style="max-height: 200px; overflow-y: auto;">
                            <!-- Rooms will be loaded here -->
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label"><strong>Ban Reason (Optional)</strong></label>
                        <textarea class="form-control" id="banReason" name="ban_reason" rows="3" 
                                  placeholder="Enter reason for banning..."></textarea>
                    </div>
                </form>
                
                <div id="banResult" class="mt-3" style="display: none;"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-warning" id="confirmBanBtn">
                    <i class="fas fa-ban me-1"></i> Confirm Ban
                </button>
            </div>
        </div>
    </div>
</div>

<!-- User Rooms Modal -->
<div class="modal fade" id="userRoomsModal" tabindex="-1" aria-labelledby="userRoomsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-info text-white">
                <h5 class="modal-title" id="userRoomsModalLabel">
                    <i class="fas fa-door-open me-2"></i>User Rooms
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="userRoomsInfo" class="mb-3 p-3 bg-light rounded">
                    <!-- User info will be loaded here -->
                </div>
                
                <div class="table-responsive">
                    <table class="table table-sm table-hover">
                        <thead class="table-dark">
                            <tr>
                                <th>Room ID</th>
                                <th>Room Name</th>
                                <th>Room Code</th>
                                <th>Status</th>
                                <th>Joined At</th>
                                <th>Is Host</th>
                                <th>Ban Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody id="userRoomsTableBody">
                            <!-- Rooms data will be loaded here -->
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-warning" id="banFromRoomsBtn">
                    <i class="fas fa-ban me-1"></i> Ban from All Rooms
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Quick Ban Modal -->
<div class="modal fade" id="quickBanModal" tabindex="-1" aria-labelledby="quickBanModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title" id="quickBanModalLabel">
                    <i class="fas fa-ban me-2"></i>Quick Ban User
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="quickBanUserInfo" class="mb-3 p-3 bg-light rounded">
                    <!-- User info will be loaded here -->
                </div>
                
                <form id="quickBanForm">
                    <input type="hidden" id="quickBanTargetUserId" name="target_user_id">
                    <input type="hidden" id="quickBanAdminId" name="admin_id" value="1">
                    
                    <div class="mb-3">
                        <label class="form-label"><strong>Ban Duration</strong></label>
                        <select class="form-control" id="quickBanDuration" name="ban_duration" required>
                            <option value="1day">1 Day</option>
                            <option value="3days" selected>3 Days</option>
                            <option value="7days">7 Days</option>
                            <option value="1month">1 Month</option>
                            <option value="permanent">Permanent</option>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label"><strong>Ban Reason (Optional)</strong></label>
                        <textarea class="form-control" id="quickBanReason" name="ban_reason" rows="2" 
                                  placeholder="Enter reason for banning..."></textarea>
                    </div>
                </form>
                
                <div id="quickBanResult" class="mt-3" style="display: none;"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" id="confirmQuickBanBtn">
                    <i class="fas fa-ban me-1"></i> Quick Ban
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Room Users Modal -->
<div class="modal fade" id="roomUsersModal" tabindex="-1" aria-labelledby="roomUsersModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header bg-info text-white">
                <h5 class="modal-title" id="roomUsersModalLabel">
                    <i class="fas fa-users me-2"></i>Room Users
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="roomUsersInfo" class="mb-3 p-3 bg-light rounded">
                    <!-- Room info will be loaded here -->
                </div>
                
                <div class="table-responsive">
                    <table class="table table-sm table-hover">
                        <thead class="table-dark">
                            <tr>
                                <th>ID</th>
                                <th>Name</th>
                                <th>Email</th>
                                <th>Country</th>
                                <th>Is Host</th>
                                <th>Joined At</th>
                                <th>Ban Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody id="roomUsersTableBody">
                            <!-- Room users data will be loaded here -->
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Configuration
const API_CONFIG = {
    BASE_URL: (window.ADMIN_APP_CONFIG && window.ADMIN_APP_CONFIG.apiBaseUrl) ? window.ADMIN_APP_CONFIG.apiBaseUrl : window.location.origin,
    AUTH_TOKEN: '<CHANGE_ME>',
    ENDPOINTS: {
        GET_ALL_USERS: '/get_all_users.php',
        GET_ALL_ROOMS: '/get_all_rooms.php',
        GET_ROOM_USERS: '/get_room_users.php',
        GET_USER_ROOMS: '/admin_user_rooms.php',
        BAN_USER: '/admin_ban_user.php',
        UNBAN_USER: '/admin_unban_user.php'
    }
};
const LOCKED_COUNTRY = <?php echo json_encode($lockedCountry, JSON_UNESCAPED_UNICODE); ?>;

// Global variables
let currentBanUserId = null;
let currentUserRooms = [];

console.log("🔹 [DEBUG] API Configuration loaded");

// Main application logic
document.addEventListener('DOMContentLoaded', function() {
    const usersTableBody = document.getElementById('usersTableBody');
    const refreshUsersBtn = document.getElementById('refreshUsers');
    const apiStatus = document.getElementById('apiStatus');
    const confirmBanBtn = document.getElementById('confirmBanBtn');
    const confirmQuickBanBtn = document.getElementById('confirmQuickBanBtn');

    console.log("🔹 [DOMContentLoaded] Initializing application...");

    // Load users on page load
    loadUsers();
    // loadrooms();
    
    // Refresh users when button is clicked
    refreshUsersBtn.addEventListener('click', () => {
        console.log("🔹 [refreshUsers] Refresh button clicked");
        loadUsers();
    });
    
    // Confirm ban button
    if (confirmBanBtn) {
        confirmBanBtn.addEventListener('click', confirmBan);
    }
    
    // Confirm quick ban button
    if (confirmQuickBanBtn) {
        confirmQuickBanBtn.addEventListener('click', confirmQuickBan);
    }

    // Function to load users from API
    function loadUsers() {
        let apiUrl = window.adminAppendUserSearchParams(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.GET_ALL_USERS}`);
        if (typeof LOCKED_COUNTRY !== 'undefined' && LOCKED_COUNTRY) {
            const sep = apiUrl.includes('?') ? '&' : '?';
            apiUrl += sep + 'country=' + encodeURIComponent(LOCKED_COUNTRY);
        }
        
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
            credentials: 'include',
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
            const lastActivity = user.last_activity ? 
                new Date(user.last_activity).toLocaleDateString() : 
                '<span class="text-muted">Never</span>';
            
            const totalRooms = user.total_rooms || 0;
            const hostedRooms = user.hosted_rooms || 0;
            
            // Account ban uses is_banned / ban_expires_at; room ban may use banned_until
            const accountBanned = Number(user.is_banned) === 1 && (
                !user.ban_expires_at || new Date(user.ban_expires_at) > new Date()
            );
            const roomBanned = !!(user.banned_until && new Date(user.banned_until) > new Date());
            const isBanned = accountBanned || roomBanned;
            let banStatus = '<span class="badge bg-success">Active</span>';
            if (accountBanned) {
                banStatus = '<span class="badge bg-danger" title="' +
                    String(user.ban_reason || 'Account banned').replace(/"/g, '&quot;') +
                    '">Banned</span>';
            } else if (roomBanned) {
                banStatus = '<span class="badge bg-warning text-dark">Room Banned</span>';
            }
            
            html += `
                <tr>
                    <td class="text-wrap"><strong>${user.id}</strong></td>
                    <td class="text-wrap">${user.name || '<span class="text-muted">No Name</span>'}</td>
                    <td class="text-wrap">
                        <i class="fas fa-envelope text-primary me-1"></i>
                        ${user.email}
                    </td>
                    <td class="text-wrap">${user.phone || '<span class="text-muted">-</span>'}</td>
                    <td class="text-wrap">${user.country || '<span class="text-muted">-</span>'}</td>
                    <td class="text-wrap">
                       <button class="btn btn-sm btn-outline-info" onclick="viewUserRooms(${user.id}, '${(user.name || 'User').replace(/'/g, "\\'")}')">
                            <i class="fas fa-door-open"></i> All Rooms
                        </button>
                    </td>
                    <td class="text-wrap"><small class="text-muted">${lastActivity}</small></td>
                    <td class="text-wrap">${banStatus}</td>
                    <td class="text-wrap">
                        <div class="btn-group btn-group-sm">
                            ${isBanned ? `
                            <button class="btn btn-outline-secondary" disabled title="Account already banned">
                                <i class="fas fa-ban"></i> Banned
                            </button>
                            ` : `
                            <button class="btn btn-outline-danger" onclick="openQuickBanModal(${user.id}, '${(user.name || 'User').replace(/'/g, "\\'")}', '${user.email}')">
                                <i class="fas fa-ban"></i> Ban
                            </button>
                            <button class="btn btn-outline-warning" onclick="openBanModal(${user.id}, '${(user.name || 'User').replace(/'/g, "\\'")}', '${user.email}')">
                                <i class="fas fa-cog"></i> Advanced
                            </button>
                            `}
                        </div>
                    </td>
                </tr>
            `;
        });
        
        usersTableBody.innerHTML = html;
    }

    window.loadUsers = loadUsers;
    
    // Function to confirm and execute ban
    function confirmBan() {
        const targetUserId = document.getElementById('banTargetUserId').value;
        const adminId = document.getElementById('banAdminId').value;
        const banDuration = document.getElementById('banDuration').value;
        const banAllRooms = document.getElementById('banAllRooms').checked;
        const banReason = document.getElementById('banReason').value;
        
        const banResult = document.getElementById('banResult');
        const confirmBanBtn = document.getElementById('confirmBanBtn');
        
        console.log("🔹 [confirmBan] Starting ban process");
        
        // Validate inputs
        if (!targetUserId || !banDuration) {
            showBanResult('error', 'Please fill all required fields');
            return;
        }
        
        // Prepare request data
        const requestData = {
            admin_id: parseInt(adminId),
            target_user_id: parseInt(targetUserId),
            room_ids: [],
            ban_duration: banDuration,
            ban_all_rooms: banAllRooms,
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
                showBanResult('success', data.message);
                // Close modal after 2 seconds
                setTimeout(() => {
                    const modal = bootstrap.Modal.getInstance(document.getElementById('banUserModal'));
                    if (modal) modal.hide();
                    // Refresh users list
                    loadUsers();
                }, 2000);
            } else {
                showBanResult('error', data.message);
            }
        })
        .catch(error => {
            console.error('❌ [confirmBan] Ban error:', error);
            showBanResult('error', 'Failed to ban user: ' + error.message);
        })
        .finally(() => {
            // Reset button state
            confirmBanBtn.disabled = false;
            confirmBanBtn.innerHTML = '<i class="fas fa-ban me-1"></i> Confirm Ban';
        });
    }
    
    // Function to confirm quick ban
    function confirmQuickBan() {
        const targetUserId = document.getElementById('quickBanTargetUserId').value;
        const adminId = document.getElementById('quickBanAdminId').value;
        const banDuration = document.getElementById('quickBanDuration').value;
        const banReason = document.getElementById('quickBanReason').value;
        
        const quickBanResult = document.getElementById('quickBanResult');
        const confirmQuickBanBtn = document.getElementById('confirmQuickBanBtn');
        
        console.log("🔹 [confirmQuickBan] Starting quick ban process");
        
        // Validate inputs
        if (!targetUserId || !banDuration) {
            showQuickBanResult('error', 'Please fill all required fields');
            return;
        }
        
        // Prepare request data for quick ban (ban from all rooms)
        const requestData = {
            admin_id: parseInt(adminId),
            target_user_id: parseInt(targetUserId),
            room_ids: [],
            ban_duration: banDuration,
            ban_all_rooms: true,
            ban_reason: banReason
        };
        
        console.log("🔹 [confirmQuickBan] Sending quick ban request:", requestData);
        
        // Show loading state
        confirmQuickBanBtn.disabled = true;
        confirmQuickBanBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Banning...';
        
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
            console.log("🔹 [confirmQuickBan] Quick ban API response status:", response.status);
            return response.json();
        })
        .then(data => {
            console.log("🔹 [confirmQuickBan] Quick ban API response data:", data);
            if (data.status === 'success') {
                showQuickBanResult('success', data.message);
                // Close modal after 2 seconds
                setTimeout(() => {
                    const modal = bootstrap.Modal.getInstance(document.getElementById('quickBanModal'));
                    if (modal) modal.hide();
                    // Refresh users list
                    loadUsers();
                }, 2000);
            } else {
                showQuickBanResult('error', data.message);
            }
        })
        .catch(error => {
            console.error('❌ [confirmQuickBan] Quick ban error:', error);
            showQuickBanResult('error', 'Failed to ban user: ' + error.message);
        })
        .finally(() => {
            // Reset button state
            confirmQuickBanBtn.disabled = false;
            confirmQuickBanBtn.innerHTML = '<i class="fas fa-ban me-1"></i> Quick Ban';
        });
    }
    
    // Function to show ban result
    function showBanResult(type, message) {
        const banResult = document.getElementById('banResult');
        if (banResult) {
            banResult.style.display = 'block';
            banResult.className = `alert alert-${type === 'success' ? 'success' : 'danger'} mt-3`;
            banResult.innerHTML = `
                <i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-triangle'} me-2"></i>
                ${message}
            `;
        }
        console.log(`🔹 [showBanResult] ${type}: ${message}`);
    }
    
    // Function to show quick ban result
    function showQuickBanResult(type, message) {
        const quickBanResult = document.getElementById('quickBanResult');
        if (quickBanResult) {
            quickBanResult.style.display = 'block';
            quickBanResult.className = `alert alert-${type === 'success' ? 'success' : 'danger'} mt-3`;
            quickBanResult.innerHTML = `
                <i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-triangle'} me-2"></i>
                ${message}
            `;
        }
        console.log(`🔹 [showQuickBanResult] ${type}: ${message}`);
    }
});

// Global functions for button actions
function viewUserRooms(userId, userName) {
    currentBanUserId = userId;
    
    console.log("🔹 [viewUserRooms] Loading rooms for user:", userId, userName);
    
    // Load user rooms data
    fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.GET_USER_ROOMS}?user_id=${userId}`, {
        method: 'GET',
        headers: {
            'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
            'Content-Type': 'application/json'
        }
    })
    .then(response => response.json())
    .then(data => {
        console.log("🔹 [viewUserRooms] User rooms data:", data);
        if (data.status === 'success') {
            displayUserRooms(data.data.users, userName);
        } else {
            alert('Failed to load user rooms: ' + data.message);
        }
    })
    .catch(error => {
        console.error('❌ [viewUserRooms] Error loading user rooms:', error);
        alert('Failed to load user rooms: ' + error.message);
    });
}

function displayUserRooms(users, userName) {
    const userRoomsInfo = document.getElementById('userRoomsInfo');
    const userRoomsTableBody = document.getElementById('userRoomsTableBody');
    
    console.log("🔹 [displayUserRooms] Displaying user rooms:", users);
    
    // Update modal title and user info
    document.getElementById('userRoomsModalLabel').textContent = `Rooms: ${userName}`;
    userRoomsInfo.innerHTML = `
        <strong>User:</strong> ${userName}<br>
        <strong>Total Rooms:</strong> ${users.length}
    `;
    
    // Display rooms data
    if (users.length === 0) {
        userRoomsTableBody.innerHTML = `
            <tr>
                <td colspan="8" class="text-center text-muted">
                    <i class="fas fa-door-closed"></i> User is not in any rooms
                </td>
            </tr>
        `;
    } else {
        let html = '';
        users.forEach(room => {
            const joinedAt = room.joined_at ? new Date(room.joined_at).toLocaleString() : 'N/A';
            const isHost = room.is_host ? '<span class="badge bg-success">Yes</span>' : '<span class="badge bg-secondary">No</span>';
            const isBanned = room.banned_until && new Date(room.banned_until) > new Date();
            const banStatus = isBanned ? 
                `<span class="badge bg-danger">Banned until ${new Date(room.banned_until).toLocaleDateString()}</span>` : 
                '<span class="badge bg-success">Active</span>';
            
            html += `
                <tr>
                    <td>${room.room_id || 'N/A'}</td>
                    <td>${room.room_name || 'N/A'}</td>
                    <td><code>${room.room_code || 'N/A'}</code></td>
                    <td><span class="badge bg-${room.room_status === 'open' ? 'success' : 'warning'}">${room.room_status || 'N/A'}</span></td>
                    <td><small>${joinedAt}</small></td>
                    <td>${isHost}</td>
                    <td>${banStatus}</td>
                    <td>
                        ${!isBanned ? `
                        <button class="btn btn-sm btn-outline-danger" onclick="banFromSingleRoom(${room.room_id}, ${currentBanUserId}, '${room.room_name || 'Room'}')">
                            <i class="fas fa-ban"></i>
                        </button>
                        ` : `
                        <button class="btn btn-sm btn-outline-success" onclick="unbanFromSingleRoom(${room.room_id}, ${currentBanUserId})">
                            <i class="fas fa-check"></i>
                        </button>
                        `}
                    </td>
                </tr>
            `;
        });
        userRoomsTableBody.innerHTML = html;
    }
    
    // Store rooms for ban modal
    currentUserRooms = users;
    
    // Show modal
    const userRoomsModalElement = document.getElementById('userRoomsModal');
    if (userRoomsModalElement) {
        const userRoomsModal = new bootstrap.Modal(userRoomsModalElement);
        userRoomsModal.show();
    }
}

function openBanModal(userId, userName, userEmail) {
    currentBanUserId = userId;
    
    console.log("🔹 [openBanModal] Opening ban modal for user:", userId, userName);
    
    // Update modal content
    document.getElementById('banUserModalLabel').textContent = `Ban User: ${userName}`;
    document.getElementById('banUserInfo').innerHTML = `
        <strong>User ID:</strong> ${userId}<br>
        <strong>Name:</strong> ${userName}<br>
        <strong>Email:</strong> ${userEmail}
    `;
    
    document.getElementById('banTargetUserId').value = userId;
    document.getElementById('banDuration').value = '3days';
    document.getElementById('banAllRooms').checked = true;
    document.getElementById('banReason').value = '';
    
    const banResult = document.getElementById('banResult');
    if (banResult) {
        banResult.style.display = 'none';
    }
    
    // Show modal
    const banUserModalElement = document.getElementById('banUserModal');
    if (banUserModalElement) {
        const banUserModal = new bootstrap.Modal(banUserModalElement);
        banUserModal.show();
    }
}

function openQuickBanModal(userId, userName, userEmail) {
    console.log("🔹 [openQuickBanModal] Opening quick ban modal for user:", userId, userName);
    
    // Update modal content
    document.getElementById('quickBanModalLabel').textContent = `Quick Ban: ${userName}`;
    document.getElementById('quickBanUserInfo').innerHTML = `
        <strong>User ID:</strong> ${userId}<br>
        <strong>Name:</strong> ${userName}<br>
        <strong>Email:</strong> ${userEmail}
    `;
    
    document.getElementById('quickBanTargetUserId').value = userId;
    document.getElementById('quickBanDuration').value = '3days';
    document.getElementById('quickBanReason').value = '';
    
    const quickBanResult = document.getElementById('quickBanResult');
    if (quickBanResult) {
        quickBanResult.style.display = 'none';
    }
    
    // Show modal
    const quickBanModalElement = document.getElementById('quickBanModal');
    if (quickBanModalElement) {
        const quickBanModal = new bootstrap.Modal(quickBanModalElement);
        quickBanModal.show();
    }
}

// Function to ban from single room
function banFromSingleRoom(roomId, userId, roomName) {
    console.log("🔹 [banFromSingleRoom] Banning user from single room:", roomId, userId, roomName);
    
    if (!confirm(`Are you sure you want to ban user ${userId} from room "${roomName}"?`)) {
        return;
    }
    
    const requestData = {
        admin_id: 1,
        target_user_id: userId,
        room_ids: [roomId],
        ban_duration: '7days',
        ban_all_rooms: false,
        ban_reason: 'Manual ban from room management'
    };
    
    console.log("🔹 [banFromSingleRoom] Sending ban request:", requestData);
    
    fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.BAN_USER}`, {
        method: 'POST',
        headers: {
            'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
            'Content-Type': 'application/json'
        },
        body: JSON.stringify(requestData)
    })
    .then(response => response.json())
    .then(data => {
        console.log("🔹 [banFromSingleRoom] Ban response:", data);
        if (data.status === 'success') {
            alert('User banned from room successfully!');
            // Refresh the rooms modal
            if (currentBanUserId) {
                viewUserRooms(currentBanUserId, 'User');
            }
        } else {
            alert('Failed to ban user: ' + data.message);
        }
    })
    .catch(error => {
        console.error('❌ [banFromSingleRoom] Ban error:', error);
        alert('Failed to ban user: ' + error.message);
    });
}

// Function to unban from single room
function unbanFromSingleRoom(roomId, userId) {
    console.log("🔹 [unbanFromSingleRoom] Unbanning user from single room:", roomId, userId);
    
    if (!confirm(`Are you sure you want to unban user ${userId} from this room?`)) {
        return;
    }
    
    const requestData = {
        admin_id: 1,
        target_user_id: userId,
        room_id: roomId
    };
    
    console.log("🔹 [unbanFromSingleRoom] Sending unban request:", requestData);
    
    fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.UNBAN_USER}`, {
        method: 'POST',
        headers: {
            'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
            'Content-Type': 'application/json'
        },
        body: JSON.stringify(requestData)
    })
    .then(response => response.json())
    .then(data => {
        console.log("🔹 [unbanFromSingleRoom] Unban response:", data);
        if (data.status === 'success') {
            alert('User unbanned from room successfully!');
            // Refresh the rooms modal
            if (currentBanUserId) {
                viewUserRooms(currentBanUserId, 'User');
            }
        } else {
            alert('Failed to unban user: ' + data.message);
        }
    })
    .catch(error => {
        console.error('❌ [unbanFromSingleRoom] Unban error:', error);
        alert('Failed to unban user: ' + error.message);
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

.room-checkbox:disabled + label {
    opacity: 0.6;
}
</style>

<?php
foot();
?>
















