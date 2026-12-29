<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

head();

if (!check_access('mall_send')) {
    echo '<div class="alert alert-danger"><i class="mdi mdi-lock"></i> You do not have permission to access Mall Send.</div>';
    foot();
    exit;
}

$adminSessionId = (int) ($_SESSION['user_id'] ?? 0);
$adminSessionRole = (string) ($_SESSION['role'] ?? '');
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mall Management - Send Items to Users</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary-color: #0d6efd;
            --secondary-color: #6c757d;
            --success-color: #198754;
            --warning-color: #ffc107;
            --danger-color: #dc3545;
        }
        .spinner-border-sm {
    width: 1rem;
    height: 1rem;
    border-width: 0.2em;
}

/* Error modal styling */
.error-modal .modal-header {
    background: linear-gradient(135deg, var(--danger-color), #dc3545);
}

/* Loading overlay */
.loading-overlay {
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(0, 0, 0, 0.5);
    display: flex;
    align-items: center;
    justify-content: center;
    z-index: 9999;
}
        body {
            background-color: #f8f9fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        .header {
            background: linear-gradient(135deg, var(--primary-color), #5a2d9c);
            color: white;
            padding: 20px 0;
            margin-bottom: 30px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }
        
        .card {
            border-radius: 12px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
            border: none;
            margin-bottom: 20px;
            transition: transform 0.3s ease;
        }
        
        .card:hover {
            transform: translateY(-2px);
        }
        
        .user-avatar {
            width: 50px;
            height: 50px;
            background: linear-gradient(135deg, var(--primary-color), #5a2d9c);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
            font-size: 20px;
        }
        
        .mall-item-card {
            border: 1px solid #e0e0e0;
            border-radius: 10px;
            overflow: hidden;
            transition: all 0.3s ease;
            height: 100%;
        }
        
        .mall-item-card:hover {
            box-shadow: 0 6px 15px rgba(0, 0, 0, 0.1);
            border-color: var(--primary-color);
        }
        
        .item-image-container {
            height: 180px;
            background-color: #f8f9fa;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
        }
        
        .item-image-container img {
            max-height: 100%;
            max-width: 100%;
            object-fit: contain;
            padding: 10px;
        }
        
        .item-category-badge {
            display: inline-block;
            background-color: rgba(13, 110, 253, 0.1);
            color: var(--primary-color);
            padding: 3px 10px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
        }
        
        .price-tag {
            display: inline-flex;
            align-items: center;
            font-weight: 700;
            color: var(--primary-color);
            font-size: 1.2rem;
        }

        .diamond-price-inline {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            white-space: nowrap;
        }

        .diamond-price-inline .fa-gem {
            color: #20c9ff;
            font-size: 0.9em;
            line-height: 1;
        }
        
        .send-btn {
            background: linear-gradient(135deg, var(--success-color), #198754);
            color: white;
            border: none;
            padding: 8px 20px;
            border-radius: 6px;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        
        .send-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(25, 135, 84, 0.3);
        }
        
        .days-selector {
            display: flex;
            gap: 10px;
            margin-bottom: 15px;
        }
        
        .day-option {
            flex: 1;
            text-align: center;
            padding: 10px;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        
        .day-option:hover {
            border-color: var(--primary-color);
            background-color: rgba(13, 110, 253, 0.05);
        }
        
        .day-option.selected {
            border-color: var(--success-color);
            background-color: rgba(25, 135, 84, 0.1);
            color: var(--success-color);
            font-weight: 600;
        }
        
        .modal-header {
            background: linear-gradient(135deg, var(--primary-color), #5a2d9c);
            color: white;
        }
        
        .loading-spinner {
            display: inline-block;
            width: 3rem;
            height: 3rem;
            border: 0.25em solid currentColor;
            border-right-color: transparent;
            border-radius: 50%;
            animation: spinner-border 0.75s linear infinite;
        }
        
        @keyframes spinner-border {
            to { transform: rotate(360deg); }
        }
        
        .status-badge {
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
        }
        
        .status-active {
            background-color: rgba(25, 135, 84, 0.1);
            color: var(--success-color);
        }
        
        .status-inactive {
            background-color: rgba(108, 117, 125, 0.1);
            color: var(--secondary-color);
        }
        
        .search-box {
            position: relative;
        }
        
        .search-box i {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: #6c757d;
        }
        
        .search-box input {
            padding-left: 40px;
        }
        
        #mallItemsModal .modal-dialog {
            max-width: 95%;
        }
    </style>
</head>
<body>
    <!-- Header -->
    <div class="header">
        <div class="container">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h1><i class="fas fa-shopping-cart me-2"></i> Mall Management</h1>
                    <p class="mb-0">Send mall items to users</p>
                </div>
                <div class="text-end">
                    <div class="btn-group">
                        <button class="btn btn-light" onclick="refreshUsers()">
                            <i class="fas fa-sync-alt me-2"></i> Refresh
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="container">
        <!-- Users Section -->
        <div class="card">
            <div class="card-header bg-white">
                <h4 class="mb-0"><i class="fas fa-users me-2"></i> All Users</h4>
            </div>
            <div class="card-body">
                <div class="row mb-3 align-items-center g-2" id="adminUserIdSearchBar">
                    <div class="col-md-8 col-lg-7">
                        <div class="input-group">
                            <span class="input-group-text bg-white"><i class="fas fa-search text-muted"></i></span>
                            <input type="text" class="form-control" id="searchUsers" 
                                   placeholder="Search by User ID, Public ID, Name, Email, or Phone..." 
                                   autocomplete="off"
                                   oninput="handleSearchInput()"
                                   onkeydown="if(event.key==='Enter'){event.preventDefault();performUserSearch(true);}">
                            <button class="btn btn-primary px-3" type="button" id="btnSearchUsers" onclick="performUserSearch(true)">
                                <i class="fas fa-search me-1"></i> Search
                            </button>
                            <button class="btn btn-outline-secondary px-3" type="button" id="btnClearSearch" onclick="clearUserSearch()">
                                <i class="fas fa-times me-1"></i> Clear
                            </button>
                        </div>
                        <div class="d-flex align-items-center mt-1">
                            <small class="text-muted" id="searchStatusHint">
                                Search across the database by User ID, public ID, name, email, or phone.
                            </small>
                            <span id="searchSpinner" class="spinner-border spinner-border-sm text-primary d-none ms-2" role="status"></span>
                        </div>
                    </div>
                    <div class="col-md-4 col-lg-5 text-md-end">
                        <span class="badge bg-primary p-2 fs-6">
                            <i class="fas fa-user me-1"></i>
                            <span id="userCount">0</span> Users
                        </span>
                        <button class="btn btn-sm btn-outline-primary ms-2" onclick="refreshUsers()" title="Refresh Users">
                            <i class="fas fa-sync-alt"></i> Refresh
                        </button>
                    </div>
                </div>
                
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead class="table-light">
                            <tr>
                                <th>ID</th>
                                <th>User</th>
                                <th>Email</th>
                                <th>Phone</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody id="usersTableBody">
                            <tr>
                                <td colspan="6" class="text-center py-5">
                                    <div class="loading-spinner text-primary"></div>
                                    <p class="mt-2">Loading users...</p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Mall Items Modal -->
    <div class="modal fade" id="mallItemsModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-gift me-2"></i>
                        Send Mall Items to: <span id="modalUserName"></span>
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <!-- User Info -->
                    <div class="row mb-4">
                        <div class="col-md-6">
                            <div class="card">
                                <div class="card-body">
                                    <h6><i class="fas fa-user-circle me-2"></i> User Information</h6>
                                    <div class="row mt-3">
                                        <div class="col-6">
                                            <small class="text-muted">ID</small>
                                            <p class="mb-1 fw-bold" id="modalUserId"></p>
                                        </div>
                                        <div class="col-6">
                                            <small class="text-muted">Name</small>
                                            <p class="mb-1 fw-bold" id="modalUserNameInfo"></p>
                                        </div>
                                        <div class="col-6">
                                            <small class="text-muted">Email</small>
                                            <p class="mb-1" id="modalUserEmail"></p>
                                        </div>
                                        <div class="col-6">
                                            <small class="text-muted">Phone</small>
                                            <p class="mb-1" id="modalUserPhone"></p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="card">
                                <div class="card-body">
                                    <h6><i class="fas fa-calendar-alt me-2"></i> Select Duration</h6>
                                    <div class="days-selector mt-3">
                                        <div class="day-option selected" data-days="7" onclick="selectDays(7)">
                                            <div class="fs-5">7 Days</div>
                                            <small class="text-muted">Standard</small>
                                        </div>
                                        <div class="day-option" data-days="30" onclick="selectDays(30)">
                                            <div class="fs-5">30 Days</div>
                                            <small class="text-muted">Extended</small>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Mall Items Grid -->
                    <h6 class="mb-3"><i class="fas fa-boxes me-2"></i> Available Mall Items</h6>
                    <div class="row" id="mallItemsContainer">
                        <div class="col-12 text-center py-5">
                            <div class="loading-spinner text-primary"></div>
                            <p class="mt-3">Loading mall items...</p>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        <i class="fas fa-times me-2"></i> Close
                    </button>
                    <button type="button" class="btn btn-primary" onclick="sendSelectedItem()">
                        <i class="fas fa-paper-plane me-2"></i> Send Selected Item
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Success Modal -->
    <div class="modal fade" id="successModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title">
                        <i class="fas fa-check-circle me-2"></i> Success!
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body text-center">
                    <i class="fas fa-gift text-success fa-4x mb-3"></i>
                    <h4>Item Sent Successfully!</h4>
                    <p>The mall item has been sent to the user.</p>
                    <div class="alert alert-info mt-3">
                        <i class="fas fa-info-circle me-2"></i>
                        This feature is coming soon with full integration!
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-success" data-bs-dismiss="modal">OK</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Configuration
// Replace this configuration at the top of your <script> section
const API_CONFIG = {
    AUTH_TOKEN: "<CHANGE_ME>",
    BASE_URL: (window.ADMIN_APP_CONFIG && window.ADMIN_APP_CONFIG.apiBaseUrl) ? window.ADMIN_APP_CONFIG.apiBaseUrl : window.location.origin,
    ENDPOINTS: {
        GET_USERS: '/get_all_users.php',
        MALL_ITEMS: '/mall_management.php',
        SEND_ITEM: '/admin_send_item.php'
    }
};
const ADMIN_SESSION = <?php echo json_encode(['id' => $adminSessionId, 'role' => $adminSessionRole]); ?>;

        // Global variables
        let allUsers = [];
        let currentDisplayedUsers = [];
        let allMallItems = [];
        let currentUserId = null;
        let currentUserName = '';
        let selectedDays = 7;
        let selectedItemId = null;
        let searchDebounceTimer = null;
        let isSearchingServer = false;

        // Escape HTML helper
        function escapeHtml(str) {
            if (str === null || str === undefined) return '';
            return String(str)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }

        // Initialize on page load
        document.addEventListener('DOMContentLoaded', function() {
            loadUsers();
            loadMallItems();
        });

        // Load all users
        async function loadUsers() {
            const usersTableBody = document.getElementById('usersTableBody');
            
            try {
                const response = await fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.GET_USERS}`, {
                    headers: {
                        'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`
                    }
                });

                const data = await response.json();
                console.log("Users API Response:", data);

                // Handle different response formats
                if (Array.isArray(data)) {
                    allUsers = data;
                } else if (data.status === 'success' && Array.isArray(data.users)) {
                    allUsers = data.users;
                } else if (data.users && Array.isArray(data.users)) {
                    allUsers = data.users;
                } else if (data.response && Array.isArray(data.response)) {
                    allUsers = data.response;
                } else if (data.id) {
                    allUsers = [data];
                } else {
                    allUsers = [];
                }

                // If search query is currently active, re-filter; otherwise show all
                const currentSearch = document.getElementById('searchUsers') ? document.getElementById('searchUsers').value.trim() : '';
                if (currentSearch) {
                    handleSearchInput();
                } else {
                    displayUsers(allUsers);
                }
                
            } catch (error) {
                console.error("Error loading users:", error);
                usersTableBody.innerHTML = `
                    <tr>
                        <td colspan="6" class="text-center text-danger py-5">
                            <i class="fas fa-exclamation-triangle fa-2x mb-3"></i>
                            <p>Error loading users. Please try again.</p>
                            <button class="btn btn-primary" onclick="loadUsers()">
                                <i class="fas fa-redo me-2"></i> Retry
                            </button>
                        </td>
                    </tr>
                `;
            }
        }

        // Display users in table
        function displayUsers(users) {
            const usersTableBody = document.getElementById('usersTableBody');
            const userCount = document.getElementById('userCount');
            currentDisplayedUsers = Array.isArray(users) ? users : [];
            
            if (!currentDisplayedUsers || currentDisplayedUsers.length === 0) {
                const searchVal = document.getElementById('searchUsers') ? document.getElementById('searchUsers').value.trim() : '';
                usersTableBody.innerHTML = `
                    <tr>
                        <td colspan="6" class="text-center py-5">
                            <i class="fas fa-search-minus fa-2x text-muted mb-3"></i>
                            <p class="text-muted mb-2">No users found${searchVal ? ` matching "<strong>${escapeHtml(searchVal)}</strong>"` : ''}</p>
                            ${searchVal ? `<button class="btn btn-sm btn-outline-primary mt-1" onclick="clearUserSearch()"><i class="fas fa-times me-1"></i> Clear Search</button>` : ''}
                        </td>
                    </tr>
                `;
                if (userCount) userCount.textContent = '0';
                return;
            }

            if (userCount) userCount.textContent = currentDisplayedUsers.length;

            usersTableBody.innerHTML = currentDisplayedUsers.map(user => {
                const displayName = (user.name && user.name.trim()) ? user.name.trim() : 'N/A';
                const firstLetter = (displayName !== 'N/A') ? displayName.charAt(0).toUpperCase() : 'U';
                
                // Determine ban/active status
                const isBanned = (user.is_banned == 1 || user.is_banned === '1' || user.status === 'banned' || user.status === 'inactive');
                const statusClass = isBanned ? 'status-inactive' : 'status-active';
                const statusText = isBanned ? (user.ban_reason ? `Banned (${escapeHtml(user.ban_reason)})` : 'Banned') : 'Active';

                // Avatar rendering with image support and fallback
                let avatarHtml = `<div class="user-avatar me-3">${firstLetter}</div>`;
                if (user.profile_url) {
                    const avatarUrl = user.profile_url.startsWith('http') 
                        ? user.profile_url 
                        : `${API_CONFIG.BASE_URL}/${user.profile_url.replace(/^\/+/, '')}`;
                    avatarHtml = `
                        <div class="me-3 position-relative" style="width: 50px; height: 50px; min-width: 50px;">
                            <img src="${escapeHtml(avatarUrl)}" alt="${escapeHtml(displayName)}" class="rounded-circle w-100 h-100" style="object-fit: cover;" onerror="this.onerror=null; this.parentElement.innerHTML='<div class=\\'user-avatar\\'>${firstLetter}</div>';">
                        </div>
                    `;
                }

                // ID column with public / unique / old ID if present
                let idDisplay = `<div class="fw-bold">${user.id}</div>`;
                if (user.unique_user_id) {
                    idDisplay += `<small class="text-primary d-block" title="Public ID"><i class="fas fa-id-badge me-1"></i>${escapeHtml(user.unique_user_id)}</small>`;
                }
                if (user.old_user_id) {
                    idDisplay += `<small class="text-muted d-block" title="Old ID">Old: ${escapeHtml(user.old_user_id)}</small>`;
                }
                
                return `
                    <tr data-user-id="${user.id}">
                        <td class="align-middle">${idDisplay}</td>
                        <td class="align-middle">
                            <div class="d-flex align-items-center">
                                ${avatarHtml}
                                <div>
                                    <div class="fw-bold">${escapeHtml(displayName)}</div>
                                    <small class="text-muted">UID: ${user.id}</small>
                                </div>
                            </div>
                        </td>
                        <td class="align-middle">${escapeHtml(user.email || 'N/A')}</td>
                        <td class="align-middle">${escapeHtml(user.phone || 'N/A')}</td>
                        <td class="align-middle">
                            <span class="status-badge ${statusClass}">${statusText}</span>
                        </td>
                        <td class="align-middle">
                            <button class="btn btn-primary btn-sm" 
                                    onclick="openMallItemsModal(${user.id})"
                                    data-user-id="${user.id}">
                                <i class="fas fa-gift me-1"></i> Send Item
                            </button>
                        </td>
                    </tr>
                `;
            }).join('');
        }

        // Fast in-memory filter matching ID, Public ID, Old ID, Name, Email, Phone
        function filterLocalUsers(query) {
            const q = String(query || '').trim().toLowerCase();
            if (!q) return allUsers;
            return allUsers.filter(user => {
                const idStr = String(user.id || '').toLowerCase();
                const uniqueIdStr = String(user.unique_user_id || '').toLowerCase();
                const oldIdStr = String(user.old_user_id || '').toLowerCase();
                const nameStr = String(user.name || '').toLowerCase();
                const emailStr = String(user.email || '').toLowerCase();
                const phoneStr = String(user.phone || '').toLowerCase();
                return idStr.includes(q) || 
                       uniqueIdStr.includes(q) || 
                       oldIdStr.includes(q) || 
                       nameStr.includes(q) || 
                       emailStr.includes(q) || 
                       phoneStr.includes(q);
            });
        }

        // Search users directly on server database (covers all registered users outside initial batch)
        async function searchUsersOnServer(query) {
            const q = String(query || '').trim();
            if (!q) {
                clearUserSearch();
                return;
            }

            const spinner = document.getElementById('searchSpinner');
            const hint = document.getElementById('searchStatusHint');
            if (spinner) spinner.classList.remove('d-none');
            if (hint) hint.innerHTML = `<i class="fas fa-spinner fa-spin me-1"></i> Searching database for "<strong>${escapeHtml(q)}</strong>"...`;
            isSearchingServer = true;

            try {
                if (typeof window.adminSetUserSearchQuery === 'function') {
                    window.adminSetUserSearchQuery(q);
                }

                const url = `${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.GET_USERS}?search=${encodeURIComponent(q)}`;
                const response = await fetch(url, {
                    headers: {
                        'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`
                    }
                });

                const data = await response.json();
                console.log("Server search response:", data);

                let serverUsers = [];
                if (Array.isArray(data)) {
                    serverUsers = data;
                } else if (data.status === 'success' && Array.isArray(data.users)) {
                    serverUsers = data.users;
                } else if (data.users && Array.isArray(data.users)) {
                    serverUsers = data.users;
                } else if (data.response && Array.isArray(data.response)) {
                    serverUsers = data.response;
                } else if (data.id) {
                    serverUsers = [data];
                }

                // Merge server results with any local matches from allUsers
                const seenIds = new Set(serverUsers.map(u => String(u.id)));
                const localMatches = filterLocalUsers(q);
                for (const lu of localMatches) {
                    if (!seenIds.has(String(lu.id))) {
                        serverUsers.push(lu);
                        seenIds.add(String(lu.id));
                    }
                }

                displayUsers(serverUsers);

                if (hint) {
                    if (serverUsers.length > 0) {
                        hint.innerHTML = `<span class="text-success"><i class="fas fa-check-circle me-1"></i> Found <strong>${serverUsers.length}</strong> user(s) matching "<strong>${escapeHtml(q)}</strong>"</span>`;
                    } else {
                        hint.innerHTML = `<span class="text-danger"><i class="fas fa-exclamation-circle me-1"></i> No users found matching "<strong>${escapeHtml(q)}</strong>"</span>`;
                    }
                }
            } catch (error) {
                console.error("Error searching users on server:", error);
                const localMatches = filterLocalUsers(q);
                displayUsers(localMatches);
                if (hint) {
                    hint.innerHTML = `<span class="text-muted">Showing <strong>${localMatches.length}</strong> local match(es) for "<strong>${escapeHtml(q)}</strong>"</span>`;
                }
            } finally {
                isSearchingServer = false;
                if (spinner) spinner.classList.add('d-none');
            }
        }

        // Live search handler: instant local display + debounced server query
        function handleSearchInput() {
            const input = document.getElementById('searchUsers');
            const q = input ? input.value.trim() : '';

            if (!q) {
                clearUserSearch();
                return;
            }

            // Step 1: Instantly display local matches
            const localMatches = filterLocalUsers(q);
            displayUsers(localMatches);

            const hint = document.getElementById('searchStatusHint');
            if (hint) {
                hint.innerHTML = `Filtering... (searching database for "<strong>${escapeHtml(q)}</strong>")`;
            }

            // Step 2: Debounced server query
            clearTimeout(searchDebounceTimer);
            searchDebounceTimer = setTimeout(() => {
                searchUsersOnServer(q);
            }, 350);
        }

        // Explicit search trigger (Search button or Enter key)
        function performUserSearch(forceServer = true) {
            clearTimeout(searchDebounceTimer);
            const input = document.getElementById('searchUsers');
            const q = input ? input.value.trim() : '';
            if (!q) {
                clearUserSearch();
                return;
            }
            searchUsersOnServer(q);
        }

        // Clear search input and restore full user list
        function clearUserSearch() {
            clearTimeout(searchDebounceTimer);
            const input = document.getElementById('searchUsers');
            if (input) input.value = '';
            const hint = document.getElementById('searchStatusHint');
            if (hint) {
                hint.textContent = 'Search across the database by User ID, public ID, name, email, or phone.';
            }
            const spinner = document.getElementById('searchSpinner');
            if (spinner) spinner.classList.add('d-none');
            if (typeof window.adminClearUserSearch === 'function') {
                window.adminClearUserSearch();
            }
            displayUsers(allUsers);
        }

        // Backward compatibility for filterUsers
        function filterUsers() {
            handleSearchInput();
        }

        // Refresh users list
        function refreshUsers() {
            clearUserSearch();
            loadUsers();
        }

        // Load mall items
        async function loadMallItems() {
            try {
                const response = await fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.MALL_ITEMS}`, {
                    method: 'POST',
                    headers: {
                        'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify({
                        action: 'get_all_items',
                        admin_id: ADMIN_SESSION.id || 0
                    })
                });

                const data = await response.json();
                console.log("Mall Items API Response:", data);

                if (data.status === 'success') {
                    allMallItems = (data.data && data.data.mall_items) ? data.data.mall_items : [];
                } else {
                    console.error('Mall items API error:', data.message || data);
                    allMallItems = [];
                }
                
                // Always refresh when modal is open (Reload button + open)
                const modalEl = document.getElementById('mallItemsModal');
                if (modalEl && (modalEl.classList.contains('show') || modalEl.style.display === 'block')) {
                    displayMallItems();
                }
                
            } catch (error) {
                console.error("Error loading mall items:", error);
                allMallItems = [];
                const modalEl = document.getElementById('mallItemsModal');
                if (modalEl && modalEl.classList.contains('show')) {
                    displayMallItems();
                }
            }
        }

        // Open mall items modal for a specific user
        function openMallItemsModal(userId, userName, userEmail, userPhone) {
            const user = (currentDisplayedUsers && currentDisplayedUsers.find(u => String(u.id) === String(userId)))
                      || (allUsers && allUsers.find(u => String(u.id) === String(userId)))
                      || {};

            currentUserId = userId;
            currentUserName = userName || user.name || ('User #' + userId);
            const resolvedEmail = userEmail || user.email || 'N/A';
            const resolvedPhone = userPhone || user.phone || 'N/A';
            selectedItemId = null;
            
            // Set user info in modal
            document.getElementById('modalUserId').textContent = userId;
            document.getElementById('modalUserName').textContent = currentUserName;
            document.getElementById('modalUserNameInfo').textContent = currentUserName;
            document.getElementById('modalUserEmail').textContent = resolvedEmail;
            document.getElementById('modalUserPhone').textContent = resolvedPhone;
            
            // Reset days selection
            selectedDays = 7;
            document.querySelectorAll('.day-option').forEach(option => {
                option.classList.remove('selected');
                if (option.dataset.days === '7') {
                    option.classList.add('selected');
                }
            });
            
            // Show modal
            const modal = new bootstrap.Modal(document.getElementById('mallItemsModal'));
            modal.show();
            
            // Display mall items
            displayMallItems();
        }

        // Display mall items in modal
        function formatMallPriceWithDiamond(value) {
            const amount = parseFloat(value);
            const formatted = Number.isFinite(amount) ? amount.toFixed(2) : '0.00';
            return `<span class="diamond-price-inline"><i class="fas fa-gem"></i><span>${formatted}</span></span>`;
        }

        function displayMallItems() {
            const container = document.getElementById('mallItemsContainer');
            
            if (allMallItems.length === 0) {
                container.innerHTML = `
                    <div class="col-12 text-center py-5">
                        <i class="fas fa-box-open fa-3x text-muted mb-3"></i>
                        <p>No mall items available</p>
                        <button class="btn btn-primary" onclick="loadMallItems()">
                            <i class="fas fa-redo me-2"></i> Reload Items
                        </button>
                    </div>
                `;
                return;
            }
            
            container.innerHTML = allMallItems.map(item => {
                // Format category name
                const categoryName = item.category ? item.category.replace('_', ' ') : 'Uncategorized';
                
                // Get price based on selected days
                const price = selectedDays === 7 ? item.price_7_days : item.price_30_days;
                
                // Check if image URL is valid
                const imageUrl = item.image_url 
                    ? `${API_CONFIG.BASE_URL}/${item.image_url}`
                    : null;
                
                // Determine if this item is selected
                const isSelected = selectedItemId === item.id;
                const selectedClass = isSelected ? 'border-success border-2' : '';
                
                return `
                    <div class="col-md-4 col-lg-3 mb-4">
                        <div class="mall-item-card ${selectedClass}" onclick="selectItem(${item.id})" 
                             style="cursor: pointer;">
                            <div class="item-image-container">
                                ${imageUrl 
                                    ? `<img src="${imageUrl}" alt="${item.item_name}" 
                                         onerror="this.onerror=null; this.src='#'; this.outerHTML='<i class=\\'fas fa-image fa-3x text-muted\\'></i>';">` 
                                    : `<i class="fas fa-image fa-3x text-muted"></i>`
                                }
                            </div>
                            <div class="p-3">
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <div class="item-category-badge">${categoryName}</div>
                                    <div class="price-tag">${formatMallPriceWithDiamond(price)}</div>
                                </div>
                                <h6 class="fw-bold mb-1">${item.item_name}</h6>
                                ${item.description ? `<p class="small text-muted mb-2">${item.description.substring(0, 60)}...</p>` : ''}
                                <div class="d-flex justify-content-between align-items-center">
                                    <small class="text-muted">${item.validity_days} days validity</small>
                                    ${isSelected ? '<i class="fas fa-check-circle text-success"></i>' : ''}
                                </div>
                            </div>
                        </div>
                    </div>
                `;
            }).join('');
        }

        // Select duration (7 or 30 days)
        function selectDays(days) {
            selectedDays = days;
            
            // Update UI
            document.querySelectorAll('.day-option').forEach(option => {
                option.classList.remove('selected');
                if (parseInt(option.dataset.days) === days) {
                    option.classList.add('selected');
                }
            });
            
            // Refresh items display to show updated prices
            displayMallItems();
        }

        // Select an item
        function selectItem(itemId) {
            selectedItemId = itemId;
            displayMallItems();
        }

        // Send selected item to user
        // function sendSelectedItem() {
        //     if (!selectedItemId) {
        //         alert('Please select an item to send');
        //         return;
        //     }
            
        //     // Find the selected item
        //     const selectedItem = allMallItems.find(item => item.id === selectedItemId);
            
        //     if (!selectedItem) {
        //         alert('Selected item not found');
        //         return;
        //     }
            
        //     // Show success modal with details
        //     const successModal = new bootstrap.Modal(document.getElementById('successModal'));
        //     successModal.show();
            
        //     // Log the transaction details (for debugging)
        //     console.log({
        //         action: 'send_mall_item',
        //         user_id: currentUserId,
        //         user_name: currentUserName,
        //         item_id: selectedItemId,
        //         item_name: selectedItem.item_name,
        //         days: selectedDays,
        //         price: selectedDays === 7 ? selectedItem.price_7_days : selectedItem.price_30_days,
        //         timestamp: new Date().toISOString(),
        //         note: 'This is a demo. Actual API integration coming soon!'
        //     });
            
        //     // Show coming soon message
        //     setTimeout(() => {
        //         alert(`🚧 Feature Coming Soon! 🚧\n\nWe're working on integrating the mall item sending functionality.\n\nSelected Item: ${selectedItem.item_name}\nDuration: ${selectedDays} days\nUser: ${currentUserName}\n\nThis feature will be available soon!`);
        //     }, 1000);
            
        //     // Close the mall items modal
        //     const mallModal = bootstrap.Modal.getInstance(document.getElementById('mallItemsModal'));
        //     mallModal.hide();
        // }


// Send selected item to user
async function sendSelectedItem() {
    if (!selectedItemId) {
        console.log('ERROR', 'No item selected - please select an item to send');
        alert('Please select an item to send');
        return;
    }
    
    if (!currentUserId) {
        console.log('ERROR', 'User ID not found - currentUserId is null or undefined');
        alert('User ID not found');
        return;
    }
    
    console.log('INFO', `Starting item send process:`, {
        userId: currentUserId,
        userName: currentUserName,
        itemId: selectedItemId,
        selectedDays: selectedDays
    });
    
    // Find the selected item
    const selectedItem = allMallItems.find(item => item.id === selectedItemId);
    
    if (!selectedItem) {
        console.log('ERROR', `Selected item not found in allMallItems:`, {
            itemId: selectedItemId,
            totalItems: allMallItems.length,
            availableItemIds: allMallItems.map(item => item.id)
        });
        alert('Selected item not found');
        return;
    }
    
    console.log('INFO', `Found selected item:`, {
        itemName: selectedItem.item_name,
        itemId: selectedItem.id,
        itemCategory: selectedItem.category,
        itemPrice: selectedItem.price
    });
    
    // Show loading state
    const sendBtn = document.querySelector('#mallItemsModal .btn-primary');
    const originalText = sendBtn.innerHTML;
    sendBtn.innerHTML = '<span class="loading-spinner spinner-border-sm me-2"></span> Sending...';
    sendBtn.disabled = true;
    
    console.log('INFO', 'Button state updated to loading');
    
    try {
        // Prepare the request data
        const requestData = {
            user_id: currentUserId,
            item_id: selectedItemId,
            days: selectedDays,
            sent_by_admin_id: ADMIN_SESSION.id || 0,
            sent_by_role: ADMIN_SESSION.role || ''
        };
        
        console.log('REQUEST', 'Sending item with data:', requestData);
        console.log('Sending item with data:', requestData);
        
        const sendUrl = `${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.SEND_ITEM}`;
        console.log('INFO', 'API Configuration:', {
            endpoint: sendUrl,
            hasAuthToken: !!API_CONFIG.AUTH_TOKEN,
            tokenLength: API_CONFIG.AUTH_TOKEN ? API_CONFIG.AUTH_TOKEN.length : 0
        });
        
        // Make API call
        const response = await fetch(sendUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`
            },
            body: JSON.stringify(requestData)
        });
        
        console.log('RESPONSE', 'Raw API Response:', {
            status: response.status,
            statusText: response.statusText,
            headers: Object.fromEntries(response.headers.entries())
        });
        
        const result = await response.json();
        console.log('RESPONSE', 'Parsed API Response:', result);
        console.log('API Response:', result);
        
        // Reset button state
        sendBtn.innerHTML = originalText;
        sendBtn.disabled = false;
        console.log('INFO', 'Button state reset to original');
        
        // Handle response
        if (result.status === 'success' || result.success) {
            console.log('SUCCESS', 'Item sent successfully:', {
                userId: currentUserId,
                userName: currentUserName,
                itemId: selectedItemId,
                itemName: selectedItem.item_name,
                days: selectedDays,
                serverResponse: result
            });
            
            // Show success modal
            const successModal = new bootstrap.Modal(document.getElementById('successModal'));
            successModal.show();
            console.log('UI', 'Success modal shown');
            
            // Update success modal message if needed
            const successMessage = document.querySelector('#successModal .modal-body p');
            if (successMessage && result.message) {
                successMessage.textContent = result.message;
                console.log('UI', `Success message updated: "${result.message}"`);
            }
            
            // Log the successful transaction
            console.log('TRANSACTION', 'Complete transaction log:', {
                timestamp: new Date().toISOString(),
                admin_action: 'send_item',
                user_id: currentUserId,
                user_name: currentUserName,
                item_id: selectedItemId,
                item_name: selectedItem.item_name,
                days: selectedDays,
                item_details: selectedItem,
                server_response: result
            });
            
            console.log('Item sent successfully:', {
                user_id: currentUserId,
                user_name: currentUserName,
                item_id: selectedItemId,
                item_name: selectedItem.item_name,
                days: selectedDays,
                response: result
            });
            
            // Close the mall items modal after a delay
            console.log('UI', 'Will close mall items modal in 2 seconds');
            setTimeout(() => {
                const mallModal = bootstrap.Modal.getInstance(document.getElementById('mallItemsModal'));
                if (mallModal) {
                    mallModal.hide();
                    console.log('UI', 'Mall items modal closed');
                } else {
                    console.log('WARN', 'Mall modal instance not found, may already be closed');
                }
            }, 2000);
            
        } else {
            console.log('ERROR', 'API returned non-success status:', {
                result: result,
                hasMessage: !!result.message,
                hasError: !!result.error,
                statusCode: result.status || 'unknown'
            });
            
            // Handle error
            let errorMessage = 'Failed to send item. Please try again.';
            if (result.message) {
                errorMessage = result.message;
            } else if (result.error) {
                errorMessage = result.error;
            }
            
            console.log('UI', `Showing error alert: "${errorMessage}"`);
            alert('Error: ' + errorMessage);
        }
        
    } catch (error) {
        console.log('ERROR', 'Exception during item send process:', {
            errorName: error.name,
            errorMessage: error.message,
            errorStack: error.stack,
            timestamp: new Date().toISOString()
        });
        
        console.error('Error sending item:', error);
        
        // Reset button state
        sendBtn.innerHTML = originalText;
        sendBtn.disabled = false;
        console.log('UI', 'Button state reset after error');
        
        console.log('UI', 'Showing network error alert');
        alert('Network error. Please check your connection and try again.');
    } finally {
        console.log('INFO', 'Item send process completed (success or error)');
    }
}

// Make functions available globally
        window.filterUsers = filterUsers;
        window.handleSearchInput = handleSearchInput;
        window.performUserSearch = performUserSearch;
        window.clearUserSearch = clearUserSearch;
        window.refreshUsers = refreshUsers;
        window.openMallItemsModal = openMallItemsModal;
        window.selectDays = selectDays;
        window.selectItem = selectItem;
        window.sendSelectedItem = sendSelectedItem;
        window.loadMallItems = loadMallItems;
    </script>
</body>
</html>
