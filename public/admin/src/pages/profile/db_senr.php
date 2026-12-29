<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

head();
?>

<h1 class="mb-4">BD Center</h1>

<!-- BD Management Modal -->
<div class="modal fade" id="bdManagementModal" tabindex="-1" aria-labelledby="bdManagementModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="bdManagementModalLabel">
                    <i class="mdi mdi-account-tie me-2"></i>
                    BD Management
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <!-- User Info Section -->
                <div class="row mb-4">
                    <div class="col-md-12">
                        <h6>User Information</h6>
                        <div class="card bg-light">
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-3">
                                        <p class="mb-1"><strong>User ID:</strong><br><span id="modalUserId">-</span></p>
                                    </div>
                                    <div class="col-md-3">
                                        <p class="mb-1"><strong>Name:</strong><br><span id="modalUserName">-</span></p>
                                    </div>
                                    <div class="col-md-3">
                                        <p class="mb-1"><strong>Email:</strong><br><span id="modalUserEmail">-</span></p>
                                    </div>
                                    <div class="col-md-3">
                                        <p class="mb-1"><strong>Country:</strong><br><span id="modalUserCountry">-</span></p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- BD Status Section -->
                <div class="row mb-4">
                    <div class="col-md-12">
                        <div class="card">
                            <div class="card-body text-center">
                                <h5 id="bdStatusBadge" class="badge bg-secondary fs-5 mb-3">Loading BD Status...</h5>
                                <div id="bdActions" class="d-flex justify-content-center gap-2">
                                    <!-- BD actions will be loaded here dynamically -->
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Assigned Agencies Section (Only for BD Developers) -->
                <div class="row" id="agenciesSection">
                    <div class="col-md-12">
                        <h6>Assigned Agencies</h6>
                        <div class="card">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-center mb-3">
                                    <span>Total Agencies: <span id="totalAgenciesBadge" class="badge bg-primary">0</span></span>
                                    <button class="btn btn-sm btn-success" onclick="showAssignAgencyModal()">
                                        <i class="mdi mdi-plus me-1"></i> Assign Agency
                                    </button>
                                </div>
                                <div class="table-responsive">
                                    <table class="table table-sm table-hover">
                                        <thead>
                                            <tr>
                                                <th>#</th>
                                                <th>Agency Name</th>
                                                <th>Agency Code</th>
                                                <th>Owner</th>
                                                <th>Assigned On</th>
                                                <th>Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody id="assignedAgenciesTable">
                                            <tr>
                                                <td colspan="6" class="text-center text-muted">
                                                    <div class="spinner-border spinner-border-sm text-primary" role="status">
                                                        <span class="visually-hidden">Loading...</span>
                                                    </div>
                                                    Loading agencies...
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Assign Agency Modal -->
<div class="modal fade" id="assignAgencyModal" tabindex="-1" aria-labelledby="assignAgencyModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title" id="assignAgencyModalLabel">
                    <i class="mdi mdi-office-building me-2"></i>
                    Assign Agency to BD
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="assignAgencyForm">
                    <input type="hidden" id="assignAgencyBDId">
                    <div class="mb-3">
                        <label for="agencySelect" class="form-label">Select Agency *</label>
                        <select class="form-select" id="agencySelect" required>
                            <option value="">-- Select Agency --</option>
                            <!-- Agencies will be loaded here -->
                        </select>
                    </div>
                    <div class="d-flex justify-content-end gap-2">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-success">
                            <i class="mdi mdi-check me-1"></i> Assign Agency
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Main Content -->
<div class="row">
    <div class="col-md-3">
        <div class="card mb-4">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0"><i class="mdi mdi-chart-bar me-2"></i> Statistics</h5>
            </div>
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <span>Total Users:</span>
                    <span class="badge bg-info fs-6" id="totalUsers">0</span>
                </div>
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <span>BD Developers:</span>
                    <span class="badge bg-success fs-6" id="totalBdUsers">0</span>
                </div>
                <div class="d-flex justify-content-between align-items-center">
                    <span>Regular Users:</span>
                    <span class="badge bg-secondary fs-6" id="regularUsers">0</span>
                </div>
            </div>
        </div>
        
        <div class="card">
            <div class="card-header bg-secondary text-white">
                <h5 class="mb-0"><i class="mdi mdi-filter me-2"></i> Quick Filters</h5>
            </div>
            <div class="card-body">
                <button class="btn btn-primary w-100 mb-2" onclick="showAllUsers()">
                    <i class="mdi mdi-account-group me-1"></i> All Users
                </button>
                <button class="btn btn-success w-100 mb-2" onclick="showBDUsersOnly()">
                    <i class="mdi mdi-account-tie me-1"></i> BD Developers Only
                </button>
                <button class="btn btn-outline-primary w-100" onclick="showNonBDUsers()">
                    <i class="mdi mdi-account me-1"></i> Non-BD Users
                </button>
            </div>
        </div>
    </div>
    
    <div class="col-md-9">
        <div class="card">
            <div class="card-header">
                <div class="row align-items-center">
                    <div class="col-md-6">
                        <h5 class="mb-0"><i class="mdi mdi-account-group me-2"></i> All Users</h5>
                    </div>
                    <div class="col-md-6">
                        <div class="d-flex justify-content-end align-items-center">
                            <div class="input-group input-group-sm me-2" style="width: 250px;">
                                <span class="input-group-text bg-light border-end-0">
                                    <i class="mdi mdi-magnify"></i>
                                </span>
                                <input type="text" 
                                       class="form-control border-start-0" 
                                       id="searchInput" 
                                       placeholder="Search users..." 
                                       onkeyup="searchUsers()">
                                <button class="btn btn-outline-secondary" type="button" onclick="clearSearch()">
                                    <i class="mdi mdi-close"></i>
                                </button>
                            </div>
                            <span class="me-2">API: <span id="apiStatus" class="badge bg-warning">Checking...</span></span>
                            <button class="btn btn-sm btn-outline-primary" onclick="loadAllUsers()">
                                <i class="mdi mdi-refresh"></i>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover table-striped">
                        <thead>
                            <tr>
                                <th>User ID</th>
                                <th>User Info</th>
                                <th>Contact</th>
                                <th>Country</th>
                                <th>BD Status</th>
                                <th>Agencies</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody id="usersTableBody">
                            <tr>
                                <td colspan="7" class="text-center">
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
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<script>
    // Configuration
    const API_CONFIG = {
        BASE_URL: (window.ADMIN_APP_CONFIG && window.ADMIN_APP_CONFIG.apiBaseUrl) ? window.ADMIN_APP_CONFIG.apiBaseUrl : window.location.origin,
        AUTH_TOKEN: '<CHANGE_ME>',
        ENDPOINTS: {
            GET_ALL_USERS: '/get_all_users.php',
            GET_ALL_BDs: '/bd_management.php?action=get_all_bds',
            CHECK_BD_STATUS: '/bd_management.php?action=check_bd_status',
            GET_BD_AGENCIES: '/bd_management.php?action=get_bd_agencies',
            MAKE_BD: '/bd_management.php',
            REMOVE_BD: '/bd_management.php',
            ASSIGN_AGENCY: '/bd_management.php',
            REMOVE_AGENCY: '/bd_management.php',
            GET_ALL_AGENCIES: '/get_all_agencies.php'
        }
    };

    // Global variables
    let currentBDUserId = null;
    let allUsers = [];
    let allBDs = [];
    let allAgencies = [];
    let bdManagementModal = null;
    let assignAgencyModal = null;
    let currentFilter = 'all'; // 'all', 'bd', 'non-bd'

    // Initialize on page load
    document.addEventListener('DOMContentLoaded', function() {
        bdManagementModal = new bootstrap.Modal(document.getElementById('bdManagementModal'));
        assignAgencyModal = new bootstrap.Modal(document.getElementById('assignAgencyModal'));
        loadAllUsers();
    });

    async function parseApiResponse(response) {
        const text = await response.text();
        if (!text || !text.trim()) {
            throw new Error('Empty response from server (HTTP ' + response.status + ')');
        }
        try {
            return JSON.parse(text);
        } catch (error) {
            throw new Error('Invalid JSON response: ' + text.slice(0, 120));
        }
    }

    // Function to load all users
    function loadAllUsers() {
        const apiUrl = `${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.GET_ALL_USERS}`;
        const usersTableBody = document.getElementById('usersTableBody');
        const apiStatus = document.getElementById('apiStatus');

        console.log("🔹 [loadAllUsers] Fetching users from:", apiUrl);

        usersTableBody.innerHTML = `
            <tr>
                <td colspan="7" class="text-center">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <p class="mt-2">Loading users...</p>
                </td>
            </tr>
        `;

        apiStatus.innerHTML = '<span class="badge bg-warning">🔄 Loading...</span>';

        // Fetch all users
        fetch(apiUrl, {
            method: 'GET',
            headers: {
                'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
                'Content-Type': 'application/json'
            }
        })
        .then(response => {
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            return parseApiResponse(response);
        })
        .then(usersData => {
            if (usersData.status === 'success') {
                // Now fetch BD developers
                return fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.GET_ALL_BDs}`, {
                    method: 'GET',
                    headers: {
                        'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
                        'Content-Type': 'application/json'
                    }
                })
                .then(bdResponse => {
                    if (!bdResponse.ok) {
                        throw new Error(`HTTP error! status: ${bdResponse.status}`);
                    }
                    return parseApiResponse(bdResponse);
                })
                .then(bdData => {
                    if (bdData.status === 'success') {
                        apiStatus.innerHTML = '<span class="badge bg-success">✅ Connected</span>';
                        allUsers = usersData.users || [];
                        allBDs = bdData.bds || [];
                        
                        // Mark BD developers in the users array
                        markBDDevelopers(allUsers, allBDs);
                        displayUsers(allUsers);
                        updateStatistics(allUsers, allBDs);
                    } else {
                        throw new Error(bdData.message || 'Failed to fetch BD developers');
                    }
                });
            } else {
                throw new Error(usersData.message || 'Failed to fetch users');
            }
        })
        .catch(error => {
            console.error('❌ Error loading data:', error);
            apiStatus.innerHTML = '<span class="badge bg-danger">❌ Connection Failed</span>';
            usersTableBody.innerHTML = `
                <tr>
                    <td colspan="7" class="text-center text-danger">
                        <i class="mdi mdi-exclamation-thick me-2"></i>
                        <div>Failed to load data.</div>
                        <small class="text-muted">Error: ${error.message}</small>
                    </td>
                </tr>
            `;
        });
    }

    // Function to mark BD developers in users array
    function markBDDevelopers(users, bds) {
        // Create a map of BD user IDs for quick lookup
        const bdUserIds = new Set();
        bds.forEach(bd => {
            bdUserIds.add(bd.user_id);
            // Store BD data on user object
            const user = users.find(u => u.id == bd.user_id);
            if (user) {
                user.is_bd = true;
                user.bd_id = bd.bd_id;
                user.bd_since = bd.bd_since;
                user.bd_agencies_count = bd.total_agencies || 0;
            }
        });
        
        // Mark non-BD users
        users.forEach(user => {
            if (!user.is_bd) {
                user.is_bd = false;
                user.bd_agencies_count = 0;
            }
        });
    }

    // Function to display users in table
    function displayUsers(users) {
        const usersTableBody = document.getElementById('usersTableBody');
        
        // Apply filter
        let filteredUsers = users;
        if (currentFilter === 'bd') {
            filteredUsers = users.filter(user => user.is_bd);
        } else if (currentFilter === 'non-bd') {
            filteredUsers = users.filter(user => !user.is_bd);
        }
        
        if (!filteredUsers || filteredUsers.length === 0) {
            usersTableBody.innerHTML = `
                <tr>
                    <td colspan="7" class="text-center text-muted">
                        <i class="mdi mdi-account-off me-2"></i> No users found.
                    </td>
                </tr>
            `;
            return;
        }

        let html = '';
        filteredUsers.forEach((user) => {
            // Determine BD status badge
            let bdBadge = '';
            let bdSince = '';
            
            if (user.is_bd) {
                bdBadge = `
                    <span class="badge bg-success">
                        <i class="mdi mdi-account-tie me-1"></i>
                        BD Developer
                    </span>
                `;
                bdSince = user.bd_since ? `
                    <br><small class="text-muted">Since: ${new Date(user.bd_since).toLocaleDateString()}</small>
                ` : '';
            } else {
                bdBadge = `
                    <span class="badge bg-secondary">
                        <i class="mdi mdi-account me-1"></i>
                        Regular User
                    </span>
                `;
            }
            
            // Determine agencies count
            const agenciesCount = user.bd_agencies_count || 0;
            const agenciesBadge = user.is_bd ? `
                <span class="badge ${agenciesCount > 0 ? 'bg-info' : 'bg-light text-dark'}">
                    ${agenciesCount}
                </span>
                <small class="d-block text-muted">agencies</small>
            ` : '<span class="text-muted">-</span>';

            html += `
                <tr>
                    <th><strong>${user.id}</strong></th>
                    <td>
                        <div class="d-flex align-items-center">
                            <div class="me-2">
                                <i class="mdi mdi-account-circle ${user.is_bd ? 'text-success' : 'text-primary'} fs-5"></i>
                            </div>
                            <div>
                                <strong>${escapeHtml(user.name || user.username || 'User')}</strong><br>
                                <small class="text-muted">ID: ${user.id}</small>
                            </div>
                        </div>
                    </td>
                    <td>
                        <div>
                            <i class="mdi mdi-email text-primary me-1"></i> ${escapeHtml(user.email || 'N/A')}<br>
                            ${user.phone ? `<i class="mdi mdi-phone text-success me-1"></i> ${user.phone}` : ''}
                        </div>
                    </td>
                    <td>
                        ${user.country ? `<span class="badge bg-info">${user.country}</span>` : '<span class="text-muted">-</span>'}
                    </td>
                    <td>
                        ${bdBadge}
                        ${bdSince}
                    </td>
                    <td class="text-center">
                        ${agenciesBadge}
                    </td>
                    <td>
                        <div class="btn-group btn-group-sm" role="group">
                            <button class="btn btn-outline-primary" title="Manage BD" onclick="openBDManagementModal(${user.id})">
                                <i class="mdi mdi-cog"></i>
                            </button>
                            ${user.is_bd ? `
                                <button class="btn btn-outline-danger" title="Remove BD" onclick="removeBDDeveloper(${user.id}, '${escapeHtml(user.name || user.username)}')">
                                    <i class="mdi mdi-account-remove"></i>
                                </button>
                            ` : `
                                <button class="btn btn-outline-success" title="Make BD" onclick="makeBDDeveloper(${user.id}, '${escapeHtml(user.name || user.username)}')">
                                    <i class="mdi mdi-account-tie"></i>
                                </button>
                            `}
                        </div>
                    </td>
                </tr>
            `;
        });
        
        usersTableBody.innerHTML = html;
    }

    // Function to open BD management modal
    function openBDManagementModal(userId) {
        currentBDUserId = userId;
        
        // Reset modal content
        document.getElementById('assignedAgenciesTable').innerHTML = `
            <tr>
                <td colspan="6" class="text-center text-muted">
                    <div class="spinner-border spinner-border-sm text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    Loading agencies...
                </td>
            </tr>
        `;
        
        // Show/hide agencies section based on BD status
        const agenciesSection = document.getElementById('agenciesSection');
        agenciesSection.style.display = 'none';
        
        // Fetch user info and BD status
        fetchUserInfo(userId);
        
        // Open modal
        bdManagementModal.show();
    }

    // Function to fetch user information
    async function fetchUserInfo(userId) {
        try {
            // First check BD status
            const bdStatusUrl = `${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.CHECK_BD_STATUS}&user_id=${userId}`;
            const bdResponse = await fetch(bdStatusUrl, {
                headers: {
                    'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`
                }
            });
            
            if (bdResponse.ok) {
                const bdData = await bdResponse.json();
                
                // Update BD status badge
                const bdStatusBadge = document.getElementById('bdStatusBadge');
                const bdActions = document.getElementById('bdActions');
                const agenciesSection = document.getElementById('agenciesSection');
                
                if (bdData.is_bd) {
                    bdStatusBadge.className = 'badge bg-success fs-5 mb-3';
                    bdStatusBadge.innerHTML = '<i class="mdi mdi-account-tie me-1"></i> BD Developer';
                    agenciesSection.style.display = 'block';
                    
                    bdActions.innerHTML = `
                        <button class="btn btn-danger btn-sm" onclick="removeBDDeveloper(${userId})">
                            <i class="mdi mdi-account-remove me-1"></i> Remove BD
                        </button>
                    `;
                    
                    // Fetch agencies for this BD
                    fetchBDAgencies(userId);
                } else {
                    bdStatusBadge.className = 'badge bg-secondary fs-5 mb-3';
                    bdStatusBadge.innerHTML = '<i class="mdi mdi-account-question me-1"></i> Not a BD';
                    agenciesSection.style.display = 'none';
                    
                    bdActions.innerHTML = `
                        <button class="btn btn-success btn-sm" onclick="makeBDDeveloper(${userId})">
                            <i class="mdi mdi-account-tie me-1"></i> Make BD Developer
                        </button>
                    `;
                    
                    // Show message in agencies table
                    document.getElementById('assignedAgenciesTable').innerHTML = `
                        <tr>
                            <td colspan="6" class="text-center text-muted">
                                <i class="mdi mdi-information-outline me-1"></i>
                                User must be a BD developer to assign agencies
                            </td>
                        </tr>
                    `;
                }
            }
            
            // Then fetch user details from users array
            const user = allUsers.find(u => u.id == userId);
            if (user) {
                document.getElementById('modalUserId').textContent = user.id;
                document.getElementById('modalUserName').textContent = user.name || user.username || 'Not set';
                document.getElementById('modalUserEmail').textContent = user.email || 'Not set';
                document.getElementById('modalUserCountry').textContent = user.country || 'Not set';
            }
            
        } catch (error) {
            console.error('Error fetching user info:', error);
        }
    }

    // Function to fetch BD agencies
    async function fetchBDAgencies(userId) {
        try {
            const url = `${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.GET_BD_AGENCIES}&bd_user_id=${userId}`;
            const response = await fetch(url, {
                headers: {
                    'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`
                }
            });
            
            if (response.ok) {
                const data = await response.json();
                if (data.status === 'success') {
                    displayBDAgencies(data.agencies);
                    document.getElementById('totalAgenciesBadge').textContent = data.total_agencies || 0;
                }
            }
        } catch (error) {
            console.error('Error fetching BD agencies:', error);
        }
    }

    // Function to display BD agencies in modal
    function displayBDAgencies(agencies) {
        const tableBody = document.getElementById('assignedAgenciesTable');
        
        if (!agencies || agencies.length === 0) {
            tableBody.innerHTML = `
                <tr>
                    <td colspan="6" class="text-center text-muted">
                        <i class="mdi mdi-office-building-off me-1"></i>
                        No agencies assigned to this BD
                    </td>
                </tr>
            `;
            return;
        }

        let html = '';
        agencies.forEach((agency, index) => {
            const assignedDate = new Date(agency.assigned_at).toLocaleDateString();
            
            html += `
                <tr>
                    <td>${index + 1}</td>
                    <td>
                        <strong>${escapeHtml(agency.agency_name)}</strong><br>
                        <small class="text-muted">ID: ${agency.agency_id}</small>
                    </td>
                    <td><code>${agency.agency_code}</code></td>
                    <td>
                        ${escapeHtml(agency.agency_owner_name || 'N/A')}<br>
                        <small class="text-muted">ID: ${agency.agency_owner_id}</small>
                    </td>
                    <td>
                        ${assignedDate}<br>
                        <small class="text-muted">${timeAgo(new Date(agency.assigned_at))}</small>
                    </td>
                    <td>
                        <button class="btn btn-sm btn-outline-danger" onclick="removeAgencyFromBD(${agency.agency_id})">
                            <i class="mdi mdi-trash-can"></i>
                        </button>
                    </td>
                </tr>
            `;
        });
        
        tableBody.innerHTML = html;
    }

    // Function to make a user a BD developer
    async function makeBDDeveloper(userId, username = '') {
        const confirmMsg = username 
            ? `Are you sure you want to make "${username}" a BD Developer?`
            : 'Are you sure you want to make this user a BD Developer?';
        
        if (!confirm(confirmMsg)) {
            return;
        }

        try {
            const response = await fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.MAKE_BD}`, {
                method: 'POST',
                headers: {
                    'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    action: 'make_bd',
                    user_id: userId
                })
            });

            const data = await parseApiResponse(response);
            
            if (data.status === 'success') {
                alert('✅ User successfully made a BD Developer!');
                loadAllUsers(); // Refresh the list
                if (currentBDUserId === userId) {
                    fetchUserInfo(userId); // Refresh modal
                }
            } else {
                alert('❌ Error: ' + data.message);
            }
        } catch (error) {
            alert('❌ Network error: ' + error.message);
        }
    }

    // Function to remove BD developer
    async function removeBDDeveloper(userId, username = '') {
        const confirmMsg = username 
            ? `Are you sure you want to remove BD Developer status from "${username}"?`
            : 'Are you sure you want to remove BD Developer status from this user?';
        
        if (!confirm(confirmMsg)) {
            return;
        }

        try {
            const response = await fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.REMOVE_BD}`, {
                method: 'POST',
                headers: {
                    'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    action: 'remove_bd',
                    user_id: userId
                })
            });

            const data = await parseApiResponse(response);
            
            if (data.status === 'success') {
                alert('✅ BD Developer removed successfully!');
                loadAllUsers(); // Refresh the list
                if (currentBDUserId === userId) {
                    bdManagementModal.hide(); // Close modal
                }
            } else {
                alert('❌ Error: ' + data.message);
            }
        } catch (error) {
            alert('❌ Network error: ' + error.message);
        }
    }

    // Function to show assign agency modal
    async function showAssignAgencyModal() {
        try {
            // Fetch all agencies
            const agenciesUrl = `${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.GET_ALL_AGENCIES}`;
            const response = await fetch(agenciesUrl, {
                headers: {
                    'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`
                }
            });

            if (response.ok) {
                const data = await response.json();
                if (data.status === 'success') {
                    populateAgencySelect(data.agencies);
                    document.getElementById('assignAgencyBDId').value = currentBDUserId;
                    assignAgencyModal.show();
                }
            }
        } catch (error) {
            console.error('Error fetching agencies:', error);
            alert('Error loading agencies. Please try again.');
        }
    }

    // Function to populate agency select dropdown
    function populateAgencySelect(agencies) {
        const select = document.getElementById('agencySelect');
        select.innerHTML = '<option value="">-- Select Agency --</option>';
        
        if (agencies && agencies.length > 0) {
            agencies.forEach(agency => {
                const option = document.createElement('option');
                option.value = agency.id;
                option.textContent = `${agency.agency_name} (${agency.agency_code}) - ${agency.owner_name || 'Owner'}`;
                select.appendChild(option);
            });
        } else {
            const option = document.createElement('option');
            option.value = "";
            option.textContent = "No agencies available";
            select.appendChild(option);
        }
    }

    // Function to assign agency to BD
    document.getElementById('assignAgencyForm').addEventListener('submit', async function(e) {
        e.preventDefault();
        
        const bdUserId = document.getElementById('assignAgencyBDId').value;
        const agencyId = document.getElementById('agencySelect').value;
        
        if (!agencyId) {
            alert('Please select an agency');
            return;
        }

        try {
            const response = await fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.ASSIGN_AGENCY}`, {
                method: 'POST',
                headers: {
                    'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    action: 'assign_agency_to_bd',
                    bd_user_id: bdUserId,
                    agency_id: agencyId
                })
            });

            const data = await response.json();
            
            if (data.status === 'success') {
                alert('✅ Agency assigned to BD successfully!');
                assignAgencyModal.hide();
                fetchBDAgencies(bdUserId); // Refresh agencies list
                loadAllUsers(); // Refresh main list
            } else {
                alert('❌ Error: ' + data.message);
            }
        } catch (error) {
            alert('❌ Network error: ' + error.message);
        }
    });

    // Function to remove agency from BD
    async function removeAgencyFromBD(agencyId) {
        if (!confirm('Are you sure you want to remove this agency from the BD?')) {
            return;
        }

        try {
            const response = await fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.REMOVE_AGENCY}`, {
                method: 'POST',
                headers: {
                    'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    action: 'remove_agency_from_bd',
                    bd_user_id: currentBDUserId,
                    agency_id: agencyId
                })
            });

            const data = await parseApiResponse(response);
            
            if (data.status === 'success') {
                alert('✅ Agency removed from BD successfully!');
                fetchBDAgencies(currentBDUserId); // Refresh agencies list
                loadAllUsers(); // Refresh main list
            } else {
                alert('❌ Error: ' + data.message);
            }
        } catch (error) {
            alert('❌ Network error: ' + error.message);
        }
    }

    // Function to update statistics
    function updateStatistics(users, bds) {
        const totalUsers = users.length;
        const totalBDs = bds.length;
        const regularUsers = totalUsers - totalBDs;
        
        document.getElementById('totalUsers').textContent = totalUsers;
        document.getElementById('totalBdUsers').textContent = totalBDs;
        document.getElementById('regularUsers').textContent = regularUsers;
    }

    // Filter functions
    function showAllUsers() {
        currentFilter = 'all';
        displayUsers(allUsers);
        updateButtonStates('all');
    }

    function showBDUsersOnly() {
        currentFilter = 'bd';
        displayUsers(allUsers);
        updateButtonStates('bd');
    }

    function showNonBDUsers() {
        currentFilter = 'non-bd';
        displayUsers(allUsers);
        updateButtonStates('non-bd');
    }

    // Function to update filter button states
    function updateButtonStates(activeFilter) {
        // This is a placeholder - you can add visual feedback for active filter
        console.log('Active filter:', activeFilter);
    }

    // Function to search users
    function searchUsers() {
        const searchInput = document.getElementById('searchInput');
        const searchTerm = searchInput.value.toLowerCase().trim();
        
        if (!searchTerm) {
            displayUsers(allUsers);
            return;
        }
        
        const filteredUsers = allUsers.filter(user => {
            return (
                (user.id && user.id.toString().includes(searchTerm)) ||
                (user.name && user.name.toLowerCase().includes(searchTerm)) ||
                (user.username && user.username.toLowerCase().includes(searchTerm)) ||
                (user.email && user.email.toLowerCase().includes(searchTerm)) ||
                (user.country && user.country.toLowerCase().includes(searchTerm)) ||
                (user.phone && user.phone.includes(searchTerm))
            );
        });
        
        displayUsers(filteredUsers);
    }

    // Function to clear search
    function clearSearch() {
        document.getElementById('searchInput').value = '';
        displayUsers(allUsers);
    }

    // Utility function to escape HTML
    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    // Utility function to calculate time ago
    function timeAgo(date) {
        const now = new Date();
        const diffMs = now - date;
        const diffSecs = Math.floor(diffMs / 1000);
        const diffMins = Math.floor(diffSecs / 60);
        const diffHours = Math.floor(diffMins / 60);
        const diffDays = Math.floor(diffHours / 24);

        if (diffDays > 0) {
            return diffDays === 1 ? '1 day ago' : `${diffDays} days ago`;
        } else if (diffHours > 0) {
            return diffHours === 1 ? '1 hour ago' : `${diffHours} hours ago`;
        } else if (diffMins > 0) {
            return diffMins === 1 ? '1 minute ago' : `${diffMins} minutes ago`;
        } else {
            return 'Just now';
        }
    }

    // Auto-refresh every 30 seconds
    // setInterval(loadAllUsers, 30000);
</script>

<style>
    .badge {
        font-size: 0.85em;
    }
    .table td {
        vertical-align: middle;
    }
    .btn-group .btn {
        border-radius: 4px !important;
    }
    .modal-header {
        border-radius: 0.5rem 0.5rem 0 0;
    }
    .card {
        border-radius: 0.5rem;
        box-shadow: 0 2px 4px rgba(0,0,0,0.05);
    }
    .card-header {
        border-radius: 0.5rem 0.5rem 0 0 !important;
    }
    /* Search bar styling */
    #searchInput:focus {
        box-shadow: none;
        border-color: #dee2e6;
    }
    .input-group-text {
        border-right: none;
    }
    .input-group .form-control {
        border-left: none;
    }
    /* Make search responsive */
    @media (max-width: 768px) {
        .input-group {
            width: 100% !important;
            margin-bottom: 10px;
        }
        .card-header .row {
            flex-direction: column;
        }
        .card-header .col-md-6 {
            width: 100%;
            margin-bottom: 10px;
        }
    }
    /* Agency table styling */
    #assignedAgenciesTable tr:hover {
        background-color: #f8f9fa;
    }
    /* Action buttons */
    .btn-group-sm .btn {
        padding: 0.25rem 0.5rem;
    }
    /* Status badges */
    .badge.fs-5 {
        font-size: 1.1rem !important;
        padding: 0.5rem 1rem;
    }
    .badge.fs-6 {
        font-size: 1rem !important;
        padding: 0.4rem 0.8rem;
    }
    /* User status indicators */
    .bd-status-badge {
        font-size: 0.75rem;
        padding: 0.25rem 0.5rem;
    }
</style>

<?php
foot();
?>








