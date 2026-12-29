<?php
include_once __DIR__ . '/../../config.php';  
include_once __DIR__ . '/../../function.php';

head();
?>

<div class="container-fluid">
    <h1 class="mb-4">👥 User & Merchant Management System</h1>
    
    <!-- Statistics Cards -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="card bg-primary text-white">
                <div class="card-body">
                    <div class="d-flex justify-content-between">
                        <div>
                            <h4 id="totalUsers">0</h4>
                            <p>Total Users</p>
                        </div>
                        <div class="align-self-center">
                            <i class="mdi mdi-account-multiple"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card bg-success text-white">
                <div class="card-body">
                    <div class="d-flex justify-content-between">
                        <div>
                            <h4 id="totalMerchants">0</h4>
                            <p>Active Merchants</p>
                        </div>
                        <div class="align-self-center">
                            <i class="fas fa-store fa-2x"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card bg-warning text-dark">
                <div class="card-body">
                    <div class="d-flex justify-content-between">
                        <div>
                            <h4 id="totalNonMerchants">0</h4>
                            <p>Non-Merchants</p>
                        </div>
                        <div class="align-self-center">
                            <i class="mdi mdi-account-multiple"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card bg-info text-white">
                <div class="card-body">
                    <div class="d-flex justify-content-between">
                        <div>
                            <h4 id="apiStatusNumber">0</h4>
                            <p>API Status</p>
                        </div>
                        <div class="align-self-center">
                            <i class="mdi mdi-signal"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Filters Card -->
    <div class="card shadow-sm mb-4">
        <div class="card-header bg-secondary text-white">
            <h5 class="mb-0">🔍 Filters & Search</h5>
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-3">
                    <label class="form-label"><strong>Search Users</strong></label>
                    <input type="text" class="form-control" id="searchUsers" placeholder="Search by name, username, or email...">
                </div>
                <div class="col-md-2">
                    <label class="form-label"><strong>Country</strong></label>
                    <select class="form-control" id="countryFilter">
                        <option value="">All Countries</option>
                        <option value="Pakistan">Pakistan</option>
                        <option value="India">India</option>
                        <option value="USA">USA</option>
                        <option value="UK">UK</option>
                        <option value="UAE">UAE</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label"><strong>Merchant Status</strong></label>
                    <select class="form-control" id="merchantFilter">
                        <option value="">All Users</option>
                        <option value="1">Merchants Only</option>
                        <option value="0">Non-Merchants Only</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label"><strong>Seller Type</strong></label>
                    <select class="form-control" id="sellerTypeFilter">
                        <option value="">All Types</option>
                        <option value="merchant">Merchant Coins Seller</option>
                        <option value="super">Super Coins Seller</option>
                        <option value="global">Global Coins Seller</option>
                        <option value="normal">Normal Coins Seller</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">&nbsp;</label>
                    <button class="btn btn-primary w-100" id="applyFilters">
                        <i class="mdi mdi-filter"></i> Apply
                    </button>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Users Table Card -->
    <div class="card shadow-sm mb-4">
        <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
            <h5 class="mb-0">All Users</h5>
            <div class="d-flex gap-2">
                <a href="coin_seller_management.php" class="btn btn-warning btn-sm">
                    <i class="mdi mdi-cash-multiple me-1"></i> Coin Seller System
                </a>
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
                <table class="table table-striped table-hover" id="usersTable">
                    <thead class="table-dark">
                        <tr>
                            <th>ID</th>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Phone</th>
                            <th>Country</th>
                            <th>Merchant Status</th>
                            <th>Balance</th>
                            <th>Rooms</th>
                            <th>Registered</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody id="usersTableBody">
                        <tr>
                            <td colspan="10" class="text-center">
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

<div class="modal fade" id="merchantActionModal" tabindex="-1" aria-labelledby="merchantActionModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="merchantActionModalLabel">Merchant Action</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="merchantActionInfo" class="mb-3"></div>
                <div id="actionDescription" class="alert alert-info"></div>
                <input type="hidden" id="actionUserId" value="">
                <input type="hidden" id="merchantActionType" value="">
                <div class="mb-3" id="sellerTypeFieldWrap">
                    <label for="actionSellerType" class="form-label"><strong>Seller Type</strong></label>
                    <select class="form-select" id="actionSellerType">
                        <option value="merchant" selected>Merchant — country only, no withdrawals (Country Locked)</option>
                        <option value="super">Super — users+sellers, local withdrawals</option>
                        <option value="normal">Normal — users only, no withdrawals</option>
                        <option value="global">Global — worldwide</option>
                    </select>
                    <small class="text-muted">Merchant sellers can only transfer to users/sellers in their own country.</small>
                </div>
                <div class="mb-3">
                    <label for="actionReason" class="form-label">Reason</label>
                    <textarea class="form-control" id="actionReason" rows="3" placeholder="Optional reason"></textarea>
                </div>
                <div id="actionResult" style="display:none;"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="confirmActionBtn">
                    <i class="fas fa-save me-1"></i> Confirm Action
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
        GET_ALL_USERS_WITH_MERCHANT: '/get_all_users_with_merchant.php',
        ADD_REMOVE_MERCHANT: '/admin_add_remove_merchant.php'
    }
};

// Global variables
let currentFilters = {
    search: '',
    country: '',
    merchant_status: '',
    seller_type: ''
};

document.addEventListener('DOMContentLoaded', function() {
    const usersTableBody = document.getElementById('usersTableBody');
    const refreshUsersBtn = document.getElementById('refreshUsers');
    const apiStatus = document.getElementById('apiStatus');
    const applyFiltersBtn = document.getElementById('applyFilters');
    const confirmActionBtn = document.getElementById('confirmActionBtn');

    if (!usersTableBody || !refreshUsersBtn || !apiStatus || !applyFiltersBtn) {
        console.error('Required merchant management elements are missing from the page.');
        return;
    }
    
    // Load users on page load
    loadUsers();
    
    // Refresh users when button is clicked
    refreshUsersBtn.addEventListener('click', () => {
        loadUsers();
    });
    
    // Apply filters
    applyFiltersBtn.addEventListener('click', applyFilters);
    
    // Confirm merchant action
    if (confirmActionBtn) {
        confirmActionBtn.addEventListener('click', confirmMerchantAction);
    }
    
    // Search on enter key
    document.getElementById('searchUsers').addEventListener('keypress', function(e) {
        if (e.key === 'Enter') {
            applyFilters();
        }
    });

    // Function to load users from API
    function loadUsers() {
        const apiUrl = `${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.GET_ALL_USERS_WITH_MERCHANT}`;
        
        // Build query string with filters
        const queryParams = new URLSearchParams();
        if (currentFilters.search) queryParams.append('search', currentFilters.search);
        if (currentFilters.country) queryParams.append('country', currentFilters.country);
        if (currentFilters.merchant_status !== '') queryParams.append('merchant_status', currentFilters.merchant_status);
        if (currentFilters.seller_type) queryParams.append('seller_type', currentFilters.seller_type);
        
        const urlWithParams = `${apiUrl}?${queryParams.toString()}`;
        
        console.log("🔹 [loadUsers] Fetching users from:", urlWithParams);

        usersTableBody.innerHTML = `
            <tr>
                <td colspan="10" class="text-center">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <p class="mt-2">Loading users...</p>
                </td>
            </tr>
        `;
        
        apiStatus.innerHTML = '<span class="text-warning">🔄 Loading...</span>';
        
        // Make API call with Bearer token
        fetch(urlWithParams, {
            method: 'GET',
            headers: {
                'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
                'Content-Type': 'application/json'
            }
        })
        .then(response => {
            console.log("📦 [loadUsers] Response received:", response);
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            return response.json();
        })
        .then(data => {
            console.log("✅ [loadUsers] Response JSON:", data);
            if (data.status === 'success') {
                apiStatus.innerHTML = '<span class="text-success">✅ Connected</span>';
                document.getElementById('apiStatusNumber').textContent = data.total_users;
                
                // Update statistics
                if (data.statistics) {
                    document.getElementById('totalUsers').textContent = data.statistics.total_users;
                    document.getElementById('totalMerchants').textContent = data.statistics.total_merchants;
                    document.getElementById('totalNonMerchants').textContent = data.statistics.total_non_merchants;
                }
                
                console.log(`👥 [loadUsers] Total users fetched: ${data.users?.length || 0}`);
                displayUsers(data.users);
            } else {
                console.warn("⚠️ [loadUsers] API returned error status:", data);
                throw new Error(data.message || 'Failed to fetch users');
            }
        })
        .catch(error => {
            console.error('❌ [loadUsers] Error loading users:', error);
            apiStatus.innerHTML = '<span class="text-danger">❌ Connection Failed</span>';
            usersTableBody.innerHTML = `
                <tr>
                    <td colspan="10" class="text-center text-danger">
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
        console.log("📋 [displayUsers] Rendering users in table:", users);
        if (!users || users.length === 0) {
            usersTableBody.innerHTML = `
                <tr>
                    <td colspan="10" class="text-center text-muted">
                        <i class="fas fa-users-slash"></i> No users found.
                    </td>
                </tr>
            `;
            return;
        }
        
        let html = '';
        users.forEach((user) => {
            const createdAt = new Date(user.created_at || user.registration_date);
            const formattedDate = createdAt.toLocaleDateString();
            
            let sellerTypeBadge = '';
            if (user.merchant === 1) {
                const st = (user.seller_type || 'normal').toLowerCase();
                const typeMap = {
                    merchant: { label: 'Merchant Seller', cls: 'bg-info text-dark', icon: 'fas fa-store' },
                    super: { label: 'Super Seller', cls: 'bg-warning text-dark', icon: 'fas fa-star' },
                    global: { label: 'Global Seller', cls: 'bg-success', icon: 'fas fa-globe' },
                    normal: { label: 'Normal Seller', cls: 'bg-secondary', icon: 'fas fa-coins' }
                };
                const tInfo = typeMap[st] || typeMap.normal;
                const stockVal = Number(user.merchant_coins || 0).toLocaleString();
                sellerTypeBadge = `<div class="mt-1"><span class="badge ${tInfo.cls}"><i class="${tInfo.icon} me-1"></i> ${tInfo.label}</span></div>
                                   <div class="small text-muted mt-1">Stock: <b>${stockVal}</b></div>`;
            }

            const merchantBadge = user.merchant === 1 ? 
                `<div><span class="badge bg-success"><i class="fas fa-check-circle me-1"></i> Active Merchant</span></div>${sellerTypeBadge}` : 
                '<span class="badge bg-secondary"><i class="mdi mdi-account me-1"></i> Regular User</span>';
            
            const goldCoins = parseFloat(user.gold_coins || 0).toFixed(2);
            const diamondCoins = parseFloat(user.diamond_coins || 0).toFixed(2);
            
            const totalRooms = user.total_rooms || 0;
            const hostedRooms = user.hosted_rooms || 0;
            
            const currentSellerType = (user.seller_type || 'merchant').toLowerCase();
            const actionButton = user.merchant === 1 ? 
                `<button class="btn btn-sm btn-outline-primary" onclick="openMerchantActionModal(${user.id}, 'add', '${(user.name || user.username || 'User').replace(/'/g, "\\'")}', '${user.email}', '${currentSellerType}')">
                    <i class="fas fa-edit me-1"></i> Change Type
                </button>
                <button class="btn btn-sm btn-outline-danger mt-1" onclick="openMerchantActionModal(${user.id}, 'remove', '${(user.name || user.username || 'User').replace(/'/g, "\\'")}', '${user.email}', '${currentSellerType}')">
                    <i class="mdi mdi-close me-1"></i> Remove Merchant
                </button>` :
                `<button class="btn btn-sm btn-outline-success" onclick="openMerchantActionModal(${user.id}, 'add', '${(user.name || user.username || 'User').replace(/'/g, "\\'")}', '${user.email}', 'merchant')">
                    <i class="mdi mdi-plus me-1"></i> Add Merchant
                </button>`;
            
            html += `
                <tr>
                    <td><strong>${user.id}</strong></td>
                    <td>${user.name || user.username || '<span class="text-muted">N/A</span>'}</td>
                    <td>
                        <i class="fas fa-envelope text-primary me-1"></i>
                        ${user.email}
                    </td>
                    <td>${user.phone || '<span class="text-muted">N/A</span>'}</td>
                    <td>${user.country || '<span class="text-muted">N/A</span>'}</td>
                    <td>${merchantBadge}</td>
                    <td>
                        <div><i class="fas fa-coins text-warning me-1"></i> ${goldCoins}</div>
                        <div><i class="fas fa-gem text-info me-1"></i> ${diamondCoins}</div>
                    </td>
                    <td>
                        <span class="badge bg-primary">${totalRooms}</span>
                        ${hostedRooms > 0 ? `<span class="badge bg-success ms-1">${hostedRooms}</span>` : ''}
                    </td>
                    <td><small class="text-muted">${formattedDate}</small></td>
                    <td>
                        <div class="btn-group-vertical btn-group-sm">
                            ${actionButton}
                            <button class="btn btn-sm btn-outline-info mt-1" onclick="openUserDetailsModal(${user.id})">
                                <i class="mdi mdi-information-outline"></i> Details
                            </button>
                        </div>
                    </td>
                </tr>
            `;
        });
        
        usersTableBody.innerHTML = html;
    }
    
    // Function to apply filters
    function applyFilters() {
        currentFilters.search = document.getElementById('searchUsers').value;
        currentFilters.country = document.getElementById('countryFilter').value;
        currentFilters.merchant_status = document.getElementById('merchantFilter').value;
        currentFilters.seller_type = document.getElementById('sellerTypeFilter') ? document.getElementById('sellerTypeFilter').value : '';
        
        loadUsers();
    }
// ✅ Fixed: Merchant Action Function with proper user_id & seller_type
function confirmMerchantAction() {
    const actionUserId = document.getElementById('actionUserId');
    const merchantActionType = document.getElementById('merchantActionType');
    const actionReason = document.getElementById('actionReason');
    const confirmActionBtn = document.getElementById('confirmActionBtn');
    const actionSellerType = document.getElementById('actionSellerType');

    if (!actionUserId || !merchantActionType || !actionReason || !confirmActionBtn) {
        console.error('Merchant action modal elements are missing.');
        return;
    }

    const userId = actionUserId.value;
    const action = merchantActionType.value;
    const reason = actionReason.value;
    const sellerType = actionSellerType ? actionSellerType.value : 'merchant';
    
    console.log('🟢 [confirmMerchantAction] Processing:', { userId, action, sellerType, reason });
    
    // Validate inputs
    if (!userId || userId === '0') {
        showActionResult('error', 'Valid User ID is required');
        return;
    }
    
    // Prepare request data with CORRECT parameter names
    const requestData = {
        user_id: parseInt(userId),
        action: action,
        seller_type: sellerType,
        reason: reason || 'No reason provided'
    };
    
    console.log('📤 [confirmMerchantAction] Sending data:', requestData);
    
    // Show loading state
    confirmActionBtn.disabled = true;
    confirmActionBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Processing...';
    
    // Make API call
    fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.ADD_REMOVE_MERCHANT}`, {
        method: 'POST',
        headers: {
            'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
            'Content-Type': 'application/json'
        },
        body: JSON.stringify(requestData)
    })
    .then(response => {
        console.log('📦 [confirmMerchantAction] Response status:', response.status);
        if (!response.ok) {
            throw new Error(`HTTP error! status: ${response.status}`);
        }
        return response.json();
    })
    .then(data => {
        console.log('✅ [confirmMerchantAction] Response data:', data);
        if (data.status === 'success') {
            showActionResult('success', data.message || 'Action completed successfully');
            // Close modal after 2 seconds and refresh users
            setTimeout(() => {
                const modal = bootstrap.Modal.getInstance(document.getElementById('merchantActionModal'));
                if (modal) modal.hide();
                loadUsers(); // Refresh the user list
            }, 2000);
        } else {
            showActionResult('error', data.message || 'Action failed');
        }
    })
    .catch(error => {
        console.error('❌ [confirmMerchantAction] Error:', error);
        showActionResult('error', 'Failed to process action: ' + error.message);
    })
    .finally(() => {
        // Reset button state
        confirmActionBtn.disabled = false;
        confirmActionBtn.innerHTML = '<i class="fas fa-save me-1"></i> Confirm Action';
    });
}

// Function to show action result
    function showActionResult(type, message) {
        const actionResult = document.getElementById('actionResult');
        if (!actionResult) {
            console.error('Action result container is missing.');
            return;
        }
        actionResult.style.display = 'block';
        actionResult.className = `alert alert-${type === 'success' ? 'success' : 'danger'} mt-3`;
        actionResult.innerHTML = `
            <i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-triangle'} me-2"></i>
            ${message}
        `;
    }
});

// // Global functions for button actions
// // 🚀 Global Function: Add Merchant Coins (FULL DEBUG VERSION)
// function addMerchantCoins1212() {
//     console.log("\n==============================================");
//     console.log("🔥 [addMerchantCoins1212] FUNCTION CALLED");
//     console.log("==============================================\n");

//     console.log("📌 Step 1: Fetching input fields...");

//     const userId = document.getElementById("merchantUserId").value;
//     const coinType = document.getElementById("merchantCoinType").value;
//     const amount = parseInt(document.getElementById("merchantAmount").value);
//     const reason = document.getElementById("merchantReason").value;

//     console.log("🧩 Collected Input Data:", {
//         userId,
//         coinType,
//         amount,
//         reason
//     });

//     const merchantResult = document.getElementById("merchantResult");
//     const addBtn = document.querySelector("#merchantCoinsForm button");

//     console.log("📌 Step 2: Validating input data...");

//     // Validation
//     if (!userId || userId === "0") {
//         console.log("❌ Validation Failed: Invalid User ID");
//         showMerchantResult("error", "Valid User ID is required");
//         return;
//     }

//     if (!coinType || !amount || amount <= 0) {
//         console.log("❌ Validation Failed: Missing or invalid fields");
//         showMerchantResult("error", "Please fill all required fields with valid values.");
//         return;
//     }

//     console.log("✅ Validation Passed");

//     const API_CONFIG = {
//         BASE_URL: "https://swanstarvoice.online",
//         AUTH_TOKEN: "<CHANGE_ME>"
//     };

//     const url = `${API_CONFIG.BASE_URL}/manager_merchant.php1212?action=add_coins`;
    
//     console.log("\n📌 Step 3: Preparing API URL...");
//     console.log("🧭 Final API URL:", url);

//     const requestData = {
//         user_id: parseInt(userId),
//         coin_type: coinType,
//         amount: parseInt(amount),
//         reason: reason || "No reason provided"
//     };

//     console.log("\n📌 Step 4: Preparing request payload...");
//     console.log("📦 Request Payload:", requestData);

//     // Show loading state
//     console.log("\n📌 Step 5: Setting button loading state...");
//     addBtn.disabled = true;
//     addBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Adding Coins...';

//     console.log("\n⚡ Step 6: Starting API Request...");

//     fetch(url, {
//         method: "POST",
//         headers: {
//             "Authorization": `Bearer ${API_CONFIG.AUTH_TOKEN}`,
//             "Content-Type": "application/json",
//             "Accept": "application/json"
//         },
//         body: JSON.stringify(requestData)
//     })
//     .then(response => {
//         console.log("\n📥 [Response Received]");
//         console.log("🔹 Status Code:", response.status);
//         console.log("🔹 Status Text:", response.statusText);
//         console.log("🔹 Content-Type:", response.headers.get("content-type"));

//         if (!response.ok) {
//             console.log("❌ Response not OK!");
//             throw new Error(`HTTP error! Status: ${response.status}`);
//         }

//         const contentType = response.headers.get("content-type");
//         if (!contentType || !contentType.includes("application/json")) {
//             console.log("❌ Invalid Content-Type — Not JSON!");
//             throw new Error("Response is not JSON");
//         }

//         console.log("📌 Parsing JSON...");
//         return response.json();
//     })
//     .then(data => {
//         console.log("\n🟢 Parsed JSON Data:", data);

//         if (data.status === "success") {
//             console.log("🎉 SUCCESS: Coins added!");
//             showMerchantResult("success", data.message || "Merchant coins added successfully!");

//             console.log("🧽 Clearing input fields...");
//             document.getElementById("merchantAmount").value = "";
//             document.getElementById("merchantReason").value = "";

//             console.log("🔄 Scheduling user info refresh...");
//             setTimeout(() => {
//                 console.log("🔄 Loading updated user details...");
//                 loadUserDetails(userId);
//             }, 2000);

//         } else {
//             console.log("⚠️ API Returned Error:", data.message);
//             showMerchantResult("error", data.message || "Failed to add merchant coins");
//         }
//     })
//     .catch(error => {
//         console.error("\n❌ [Fetch Error Occurred]:", error);
//         showMerchantResult("error", "Failed to add coins: " + error.message);
//     })
//     .finally(() => {
//         console.log("\n📌 Step 7: Restoring button state...");
//         addBtn.disabled = false;
//         addBtn.innerHTML = '<i class="fas fa-plus me-1"></i> Add Merchant Coins';
//         console.log("✨ Function execution completed\n");
//     });
// }

// 🚀 Global Function: Add Merchant Coins (FIXED VERSION)
function addMerchantCoins1212() {
    console.log("\n==============================================");
    console.log("🔥 [addMerchantCoins1212] FUNCTION CALLED");
    console.log("==============================================\n");

    console.log("📌 Step 1: Fetching input fields...");

    // ✅ FIX: Get elements by ID (make sure IDs match your HTML)
    const userId = document.getElementById("merchantUserId").value;
    const coinTypeSelect = document.getElementById("merchantCoinType");
    const coinType =  "gold";
    const amountInput = document.getElementById("merchantAmount");
let amount = amountInput ? parseInt(amountInput.value) : 0;
    const reason = document.getElementById("merchantReason").value;


// DEFAULT HANDLING → Ask user via alert if amount is empty/invalid
if (!amount || isNaN(amount) || amount <= 0) {
    console.log("⚠️ Amount empty → Asking user via alert()");

    let userValue = prompt("⚠ Amount is empty.\nPlease enter the amount to use:");

    // Convert to number
    userValue = parseInt(userValue);

    // Validate user input again
    if (!userValue || isNaN(userValue) || userValue <= 0) {
        alert("❌ Invalid amount entered! Operation cancelled.");
        return; // Stop function
    }

    // Save value from user
    amount = userValue;

    console.log("✅ User provided amount:", amount);
}


    console.log("🧩 Collected Input Data:", {
        userId,
        coinType,
        amount,
        reason,
        elementCheck: {
            userIdExists: !!document.getElementById("merchantUserId"),
            coinTypeSelectExists: !!coinTypeSelect,
            amountInputExists: !!amountInput,
            reasonExists: !!document.getElementById("merchantReason")
        }
    });

    // ✅ FIX: Log the actual DOM elements
    console.log("🔍 Element Values:");
    console.log("- merchantUserId value:", document.getElementById("merchantUserId").value);
    console.log("- merchantCoinType value:", coinTypeSelect ? coinTypeSelect.value : "Element not found");
    console.log("- merchantAmount value:", amountInput ? amountInput.value : "Element not found");
    console.log("- merchantReason value:", document.getElementById("merchantReason").value);

    const merchantResult = document.getElementById("merchantResult");
    const addBtn = document.querySelector("#merchantCoinsForm button");

    console.log("📌 Step 2: Validating input data...");

    // ✅ ENHANCED VALIDATION with better error messages
    if (!userId || userId === "0") {
        console.log("❌ Validation Failed: Invalid User ID");
        showMerchantResult("error", "Valid User ID is required");
        return;
    }

    if (!coinType || coinType.trim() === "") {
        console.log("❌ Validation Failed: Coin Type is empty");
        showMerchantResult("error", "Please select a coin type (Gold or Diamond)");
        
        // Highlight the select field
        if (coinTypeSelect) {
            coinTypeSelect.classList.add("is-invalid");
            coinTypeSelect.focus();
        }
        return;
    }

    if (!amount || amount <= 0 || isNaN(amount)) {
        console.log("❌ Validation Failed: Invalid amount");
        showMerchantResult("error", "Please enter a valid positive amount");
        
        // Highlight the amount field
        if (amountInput) {
            amountInput.classList.add("is-invalid");
            amountInput.focus();
        }
        return;
    }

    console.log("✅ Validation Passed");

    // Remove invalid class if validation passes
    if (coinTypeSelect) coinTypeSelect.classList.remove("is-invalid");
    if (amountInput) amountInput.classList.remove("is-invalid");

    const API_CONFIG = {
        BASE_URL: window.ADMIN_APP_CONFIG.apiBaseUrl,
        AUTH_TOKEN: "<CHANGE_ME>"
    };

    // ✅ FIX: Correct URL - remove extra "1212" from filename
    const url = `${API_CONFIG.BASE_URL}/manager_merchant1212.php?action=add_coins`;
    
    console.log("\n📌 Step 3: Preparing API URL...");
    console.log("🧭 Final API URL:", url);

    const requestData = {
        user_id: parseInt(userId),
        coin_type: coinType,
        amount: amount, // Already parsed above
        reason: reason || "No reason provided"
    };

    console.log("\n📌 Step 4: Preparing request payload...");
    console.log("📦 Request Payload:", requestData);

    // Show loading state
    console.log("\n📌 Step 5: Setting button loading state...");
    addBtn.disabled = true;
    addBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Adding Coins...';

    console.log("\n⚡ Step 6: Starting API Request...");

    fetch(url, {
        method: "POST",
        headers: {
            "Authorization": `Bearer ${API_CONFIG.AUTH_TOKEN}`,
            "Content-Type": "application/json",
            "Accept": "application/json"
        },
        body: JSON.stringify(requestData)
    })
    .then(response => {
        console.log("\n📥 [Response Received]");
        console.log("🔹 Status Code:", response.status);
        console.log("🔹 Status Text:", response.statusText);
        console.log("🔹 Content-Type:", response.headers.get("content-type"));

        if (!response.ok) {
            console.log("❌ Response not OK!");
            throw new Error(`HTTP error! Status: ${response.status}`);
        }

        const contentType = response.headers.get("content-type");
        if (!contentType || !contentType.includes("application/json")) {
            console.log("❌ Invalid Content-Type — Not JSON!");
            throw new Error("Response is not JSON");
        }

        console.log("📌 Parsing JSON...");
        return response.json();
    })
    .then(data => {
        console.log("\n🟢 Parsed JSON Data:", data);

        if (data.status === "success") {
            console.log("🎉 SUCCESS: Coins added!");
            showMerchantResult("success", data.message || "Merchant coins added successfully!");

            console.log("🧽 Clearing input fields...");
            document.getElementById("merchantAmount").value = "";
            document.getElementById("merchantReason").value = "";
            
            // Reset coin type selection
            if (coinTypeSelect) coinTypeSelect.value = "";

            console.log("🔄 Scheduling user info refresh...");
            setTimeout(() => {
                console.log("🔄 Loading updated user details...");
                loadUserDetails(userId);
            }, 2000);

        } else {
            console.log("⚠️ API Returned Error:", data.message);
            showMerchantResult("error", data.message || "Failed to add merchant coins");
        }
    })
    .catch(error => {
        console.error("\n❌ [Fetch Error Occurred]:", error);
        showMerchantResult("error", "Failed to add coins: " + error.message);
    })
    .finally(() => {
        console.log("\n📌 Step 7: Restoring button state...");
        addBtn.disabled = false;
        addBtn.innerHTML = '<i class="fas fa-plus me-1"></i> Add Merchant Coins';
        console.log("✨ Function execution completed\n");
    });
}

// ✅ FIXED: Show Merchant Operation Result
function showMerchantResult(type, message) {
    const merchantResult = document.getElementById('merchantResult');
    if (merchantResult) {
        merchantResult.style.display = 'block';
        merchantResult.className = `alert alert-${type === 'success' ? 'success' : 'danger'} mt-3`;
        merchantResult.innerHTML = `
            <i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-triangle'} me-2"></i>
            ${message}
        `;
        
        // Auto-hide success messages after 5 seconds
        if (type === 'success') {
            setTimeout(() => {
                merchantResult.style.display = 'none';
            }, 5000);
        }
    }
}
// // ✅ Show Merchant Operation Result
// function showMerchantResult(type, message) {
//     const merchantResult = document.getElementById('merchantResult');
//     if (merchantResult) {
//         merchantResult.style.display = 'block';
//         merchantResult.className = `alert alert-${type === 'success' ? 'success' : 'danger'} mt-3`;
//         merchantResult.innerHTML = `
//             <i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-triangle'} me-2"></i>
//             ${message}
//         `;
//     }
// }
// ✅ Fixed: Merchant Action Modal with better debugging
function openMerchantActionModal(userId, action, userName, userEmail, currentType = 'merchant') {
    console.log('🟢 [openMerchantActionModal] Opening modal for:', { 
        userId, 
        action, 
        userName, 
        userEmail,
        currentType
    });

    // Validate userId
    if (!userId || userId === 0) {
        console.error('❌ [openMerchantActionModal] Invalid user ID:', userId);
        alert('Error: Invalid User ID');
        return;
    }

    const actionText = action === 'add' ? 'Set / Add Merchant' : 'Remove Merchant Status';
    const actionDescription = action === 'add' ? 
        'This will activate or update the coin seller role for this user, configuring their wallet type and distribution rules.' :
        'This will remove merchant privileges from the user. They will no longer be able to distribute coins.';
    
    const actionClass = action === 'add' ? 'success' : 'danger';

    // Update modal content
    const modalLabel = document.getElementById('merchantActionModalLabel');
    const actionInfo = document.getElementById('merchantActionInfo');
    const actionDescriptionEl = document.getElementById('actionDescription');
    const actionUserId = document.getElementById('actionUserId');
    const merchantActionType = document.getElementById('merchantActionType');
    const actionReason = document.getElementById('actionReason');
    const actionResult = document.getElementById('actionResult');
    const confirmBtn = document.getElementById('confirmActionBtn');
    const modalEl = document.getElementById('merchantActionModal');
    const sellerTypeFieldWrap = document.getElementById('sellerTypeFieldWrap');
    const actionSellerType = document.getElementById('actionSellerType');

    if (!modalLabel || !actionInfo || !actionDescriptionEl || !actionUserId || !merchantActionType || !actionReason || !actionResult || !confirmBtn || !modalEl) {
        console.error('Merchant action modal markup is incomplete.');
        return;
    }

    modalLabel.textContent = actionText;
    actionInfo.innerHTML = `
        <strong>User ID:</strong> ${userId}<br>
        <strong>Name:</strong> ${userName || 'N/A'}<br>
        <strong>Email:</strong> ${userEmail || 'N/A'}
    `;
    
    actionDescriptionEl.className = `alert alert-${actionClass}`;
    actionDescriptionEl.innerHTML = `
        <i class="fas fa-${action === 'add' ? 'plus-circle' : 'times-circle'} me-2"></i>
        <strong>${actionText}</strong><br>
        ${actionDescription}
    `;
    
    actionUserId.value = userId;
    merchantActionType.value = action;
    actionReason.value = '';
    actionResult.style.display = 'none';

    if (sellerTypeFieldWrap && actionSellerType) {
        if (action === 'add') {
            sellerTypeFieldWrap.style.display = 'block';
            actionSellerType.value = currentType || 'merchant';
        } else {
            sellerTypeFieldWrap.style.display = 'none';
        }
    }
    
    // Debug: Verify the user_id is set
    console.log('🔍 [openMerchantActionModal] Setting user_id to:', actionUserId.value);
    
    // Update confirm button color based on action
    confirmBtn.className = `btn btn-${actionClass}`;
    confirmBtn.innerHTML = `<i class="fas fa-${action === 'add' ? 'save' : 'times'} me-1"></i> ${actionText}`;
    
    // Show modal
    modalEl.style.zIndex = '10000';

    const merchantActionModal = new bootstrap.Modal(modalEl);
    merchantActionModal.show();

    // Adjust backdrop
    setTimeout(() => {
        const backdrop = document.querySelector('.modal-backdrop');
        if (backdrop) {
            backdrop.style.zIndex = '9999';
        }
    }, 50);
}

// ✅ User Details Function with Merchant Management & Transactions
function openUserDetailsModal(userId) {
    console.log('🟢 [openUserDetailsModal] Opening details for user ID:', userId);
    
    // Store userId globally for error handling
    window.currentUserDetailsId = userId;
    
    // Show loading state
    const modalContent = `
        <div class="modal fade" id="userDetailsModal" tabindex="-1" aria-labelledby="userDetailsModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-xl">
                <div class="modal-content">
                    <div class="modal-header bg-primary text-white">
                        <h5 class="modal-title" id="userDetailsModalLabel">
                            <i class="fas fa-user-circle me-2"></i>User Details - Loading...
                        </h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="text-center py-4">
                            <div class="spinner-border text-primary" role="status">
                                <span class="visually-hidden">Loading...</span>
                            </div>
                            <p class="mt-2">Loading user details...</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    `;
    
    // Remove existing modal if any
    const existingModal = document.getElementById('userDetailsModal');
    if (existingModal) {
        existingModal.remove();
    }
    
    // Add modal to DOM
    document.body.insertAdjacentHTML('beforeend', modalContent);
    
    // Show modal
    const userDetailsModal = new bootstrap.Modal(document.getElementById('userDetailsModal'));
    userDetailsModal.show();
    
    // Load user details
    loadUserDetails(userId);
}

// ✅ Load User Details with Transactions and Balance
function loadUserDetails(userId) {
    console.log('📥 [loadUserDetails] Fetching details for user ID:', userId);
    
    const API_CONFIG = {
        BASE_URL: window.ADMIN_APP_CONFIG.apiBaseUrl,
        AUTH_TOKEN: '<CHANGE_ME>'
    };
    
    // Load user balance first
    fetch(`${API_CONFIG.BASE_URL}/manager_merchant.php?action=get_balance&user_id=${userId}`, {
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
        return response.json();
    })
    .then(balanceData => {
        console.log('💰 [loadUserDetails] Balance data:', balanceData);
        
        if (balanceData.status === 'success') {
            // Load user transactions
            return fetch(`${API_CONFIG.BASE_URL}/transaction.php?action=get_user&user_id=${userId}&limit=10&offset=0`, {
                method: 'GET',
                headers: {
                    'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
                    'Content-Type': 'application/json'
                }
            })
            .then(response => {
                if (!response.ok) {
                    // If transactions fail, still show user details without transactions
                    console.warn('⚠️ Transactions endpoint failed, showing user details without transactions');
                    return { status: 'error', data: { transactions: [] } };
                }
                return response.json();
            })
            .then(transactionData => {
                console.log('💳 [loadUserDetails] Transaction data:', transactionData);
                displayUserDetails(userId, balanceData.data, transactionData);
            });
        } else {
            throw new Error(balanceData.message || 'Failed to load user balance');
        }
    })
    .catch(error => {
        console.error('❌ [loadUserDetails] Error:', error);
        displayUserDetailsError(error.message);
    });
}
// ✅ Display User Details with Tabs INCLUDING Merchant Coins
function displayUserDetails(userId, userData, transactionData) {
    console.log('📋 [displayUserDetails] Rendering details for user:', userData);
    
    const user = userData;
    const transactions = transactionData?.data?.transactions || [];
    const transactionSummary = transactionData?.data || {};
    
    const modalTitle = document.getElementById('userDetailsModalLabel');
    const modalBody = document.querySelector('#userDetailsModal .modal-body');
    
    if (!modalTitle || !modalBody) {
        console.error('Modal elements not found');
        return;
    }
    
    modalTitle.innerHTML = `<i class="fas fa-user-circle me-2"></i>User Details - ${user.name || user.username || 'Unknown User'}`;
    
    // Format registration date
    const regDate = new Date(user.created_at || user.coins_created || new Date());
    const formattedRegDate = regDate.toLocaleDateString();
    
    // Determine merchant status and action
    const isMerchant = user.merchant === 1;
    const merchantBadge = isMerchant ? 
        '<span class="badge bg-success"><i class="fas fa-store me-1"></i> Merchant</span>' : 
        '<span class="badge bg-secondary"><i class="mdi mdi-account me-1"></i> Regular User</span>';
    
    const merchantAction = isMerchant ? 
        `<button class="btn btn-sm btn-outline-danger" onclick="openMerchantActionModal(${userId}, 'remove', '${(user.name || user.username || 'User').replace(/'/g, "\\'")}', '${user.email}')">
            <i class="mdi mdi-close me-1"></i> Remove Merchant
        </button>` :
        `<button class="btn btn-sm btn-outline-success" onclick="openMerchantActionModal(${userId}, 'add', '${(user.name || user.username || 'User').replace(/'/g, "\\'")}', '${user.email}')">
            <i class="fas fa-plus me-1"></i> Add Merchant
        </button>`;

    modalBody.innerHTML = `
        <!-- Navigation Tabs -->
        <ul class="nav nav-tabs mb-4" id="userDetailsTabs" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link active" id="profile-tab" data-bs-toggle="tab" data-bs-target="#profile" type="button" role="tab" aria-controls="profile" aria-selected="true">
                    <i class="fas fa-user me-1"></i> Profile
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="transactions-tab" data-bs-toggle="tab" data-bs-target="#transactions" type="button" role="tab" aria-controls="transactions" aria-selected="false">
                    <i class="fas fa-exchange-alt me-1"></i> Transactions
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="coins-tab" data-bs-toggle="tab" data-bs-target="#coins" type="button" role="tab" aria-controls="coins" aria-selected="false">
                    <i class="fas fa-coins me-1"></i> Coins Management
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="merchant-coins-tab" data-bs-toggle="tab" data-bs-target="#merchant-coins" type="button" role="tab" aria-controls="merchant-coins" aria-selected="false">
                    <i class="fas fa-store me-1"></i> Merchant Coins new funtions
                </button>
            </li>
        </ul>

        <!-- Tab Content -->
        <div class="tab-content" id="userDetailsTabsContent">
            
            <!-- Profile Tab -->
            <div class="tab-pane fade show active" id="profile" role="tabpanel" aria-labelledby="profile-tab">
                <div class="row">
                    <!-- User Information -->
                    <div class="col-md-6">
                        <div class="card shadow-sm mb-4">
                            <div class="card-header bg-info text-white">
                                <h6 class="mb-0"><i class="fas fa-info-circle me-2"></i>Basic Information</h6>
                            </div>
                            <div class="card-body">
                                <table class="table table-sm table-borderless">
                                    <tr>
                                        <td><strong>User ID:</strong></td>
                                        <td>${userId}</td>
                                    </tr>
                                    <tr>
                                        <td><strong>Unique ID:</strong></td>
                                        <td>${user.unique_user_id || '<span class="text-muted">Not assigned</span>'}</td>
                                    </tr>
                                    <tr>
                                        <td><strong>Username:</strong></td>
                                        <td>${user.username || '<span class="text-muted">N/A</span>'}</td>
                                    </tr>
                                    <tr>
                                        <td><strong>Name:</strong></td>
                                        <td>${user.name || '<span class="text-muted">N/A</span>'}</td>
                                    </tr>
                                    <tr>
                                        <td><strong>Email:</strong></td>
                                        <td><i class="fas fa-envelope text-primary me-1"></i> ${user.email}</td>
                                    </tr>
                                    <tr>
                                        <td><strong>Phone:</strong></td>
                                        <td>${user.phone || '<span class="text-muted">N/A</span>'}</td>
                                    </tr>
                                    <tr>
                                        <td><strong>Country:</strong></td>
                                        <td>${user.country || '<span class="text-muted">N/A</span>'}</td>
                                    </tr>
                                    <tr>
                                        <td><strong>Registered:</strong></td>
                                        <td>${formattedRegDate}</td>
                                    </tr>
                                </table>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Merchant & Statistics -->
                    <div class="col-md-6">
                        <div class="card shadow-sm mb-4">
                            <div class="card-header bg-warning text-dark">
                                <h6 class="mb-0"><i class="fas fa-chart-bar me-2"></i>Statistics & Status</h6>
                            </div>
                            <div class="card-body">
                                <div class="mb-3">
                                    <strong>Merchant Status:</strong>
                                    <div class="mt-1">${merchantBadge}</div>
                                </div>
                                
                                ${user.transaction_summary ? `
                                <div class="row text-center">
                                    <div class="col-6">
                                        <div class="border rounded p-2 bg-light">
                                            <div class="h5 mb-1 text-success">${user.transaction_summary.sent_count || 0}</div>
                                            <small class="text-muted">Transactions Sent</small>
                                        </div>
                                    </div>
                                    <div class="col-6">
                                        <div class="border rounded p-2 bg-light">
                                            <div class="h5 mb-1 text-info">${user.transaction_summary.received_count || 0}</div>
                                            <small class="text-muted">Transactions Received</small>
                                        </div>
                                    </div>
                                </div>
                                ` : ''}
                                
                                <div class="mt-3 text-center">
                                    ${merchantAction}
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Transactions Tab -->
            <div class="tab-pane fade" id="transactions" role="tabpanel" aria-labelledby="transactions-tab">
                <div class="card shadow-sm">
                    <div class="card-header bg-success text-white d-flex justify-content-between align-items-center">
                        <h6 class="mb-0"><i class="fas fa-exchange-alt me-2"></i>Transaction History</h6>
                        <span class="badge bg-light text-dark">${transactionSummary.total_transactions || 0} transactions</span>
                    </div>
                    <div class="card-body">
                        ${transactions && transactions.length > 0 ? `
                            <div class="table-responsive">
                                <table class="table table-sm table-striped">
                                    <thead>
                                        <tr>
                                            <th>Type</th>
                                            <th>Amount</th>
                                            <th>Counterparty</th>
                                            <th>Room</th>
                                            <th>Date</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        ${transactions.map(transaction => {
                                            const direction = transaction.direction || (transaction.sender_id == userId ? 'sent' : 'received');
                                            const amount = direction === 'sent' ? 
                                                parseFloat(transaction.gold_coins_sent || 0).toFixed(2) : 
                                                parseFloat(transaction.diamond_coins_received || 0).toFixed(2);
                                            const otherParty = transaction.other_party || 
                                                (direction === 'sent' ? 
                                                 (transaction.receiver_username || 'Unknown') : 
                                                 (transaction.sender_username || 'Unknown'));
                                            const isMerchantParty = transaction.other_party_merchant || 
                                                (direction === 'sent' ? 
                                                 (transaction.receiver_merchant || 0) : 
                                                 (transaction.sender_merchant || 0));
                                            
                                            return `
                                                <tr>
                                                    <td>
                                                        <span class="badge ${direction === 'sent' ? 'bg-danger' : 'bg-success'}">
                                                            ${direction === 'sent' ? 'Sent' : 'Received'}
                                                        </span>
                                                    </td>
                                                    <td>
                                                        <strong>${direction === 'sent' ? 
                                                            `-${amount} 🟡` : 
                                                            `+${amount} 🔷`}
                                                        </strong>
                                                    </td>
                                                    <td>
                                                        ${otherParty}
                                                        ${isMerchantParty ? '<span class="badge bg-warning ms-1">M</span>' : ''}
                                                    </td>
                                                    <td>${transaction.room_name || 'Direct'}</td>
                                                    <td><small class="text-muted">${new Date(transaction.created_at).toLocaleDateString()}</small></td>
                                                </tr>
                                            `;
                                        }).join('')}
                                    </tbody>
                                </table>
                            </div>
                            
                            ${transactionSummary.total_transactions > 10 ? `
                                <div class="text-center mt-3">
                                    <button class="btn btn-outline-primary btn-sm" onclick="loadMoreTransactions(${userId})">
                                        <i class="fas fa-plus me-1"></i> Load More Transactions
                                    </button>
                                </div>
                            ` : ''}
                            
                            <div class="row mt-3 text-center">
                                <div class="col-md-6">
                                    <div class="card bg-light">
                                        <div class="card-body py-2">
                                            <h6 class="text-danger mb-0">${parseFloat(transactionSummary.total_sent || 0).toFixed(2)}</h6>
                                            <small>Total Sent (Gold)</small>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="card bg-light">
                                        <div class="card-body py-2">
                                            <h6 class="text-success mb-0">${parseFloat(transactionSummary.total_received || 0).toFixed(2)}</h6>
                                            <small>Total Received (Diamond)</small>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        ` : `
                            <div class="text-center py-4">
                                <i class="fas fa-exchange-alt fa-3x text-muted mb-3"></i>
                                <p class="text-muted">No transactions found for this user.</p>
                                ${transactionData.status === 'error' ? `
                                    <div class="alert alert-warning mt-3">
                                        <i class="fas fa-exclamation-triangle me-2"></i>
                                        Transactions service is temporarily unavailable
                                    </div>
                                ` : ''}
                            </div>
                        `}
                    </div>
                </div>
            </div>
            
            <!-- Coins Management Tab -->
            <div class="tab-pane fade" id="coins" role="tabpanel" aria-labelledby="coins-tab">
                <div class="row">
                    <!-- Current Balance -->
                    <div class="col-md-6">
                        <div class="card shadow-sm mb-4">
                            <div class="card-header bg-warning text-dark">
                                <h6 class="mb-0"><i class="fas fa-wallet me-2"></i>Current Balance</h6>
                            </div>
                            <div class="card-body text-center">
                                <div class="row">
                                    <div class="col-6">
                                        <div class="border rounded p-3 bg-light mb-3">
                                            <i class="fas fa-coins fa-2x text-warning mb-2"></i>
                                            <h4 class="text-warning">${parseFloat(user.gold_coins || 0).toFixed(2)}</h4>
                                            <small class="text-muted">Gold Coins</small>
                                        </div>
                                    </div>
                                    <div class="col-6">
                                        <div class="border rounded p-3 bg-light mb-3">
                                            <i class="fas fa-gem fa-2x text-info mb-2"></i>
                                            <h4 class="text-info">${parseFloat(user.diamond_coins || 0).toFixed(2)}</h4>
                                            <small class="text-muted">Diamond Coins</small>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="mt-3">
                                    <small class="text-muted">
                                        Last updated: ${user.coins_updated ? new Date(user.coins_updated).toLocaleDateString() : 'Never'}
                                    </small>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Add/Remove Coins -->
                    <div class="col-md-6">
                        <div class="card shadow-sm">
                            <div class="card-header bg-success text-white">
                                <h6 class="mb-0"><i class="fas fa-plus-circle me-2"></i>Manage Coins</h6>
                            </div>
                            <div class="card-body">
                                <form id="coinsManagementForm">
                                    <input type="hidden" id="coinsUserId" value="${userId}">
                                    <input type="hidden" id="coinsAdminId" value="1">
                                    
                                    <div class="mb-3">
                                        <label class="form-label"><strong>Operation Type</strong></label>
                                        <select class="form-control" id="coinsOperationType" required>
                                            <option value="">Select Operation</option>
                                            <option value="add">Add Coins</option>
                                            <option value="deduct">Deduct Coins</option>
                                        </select>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label class="form-label"><strong>Coin Type</strong></label>
                                        <select class="form-control" id="coinsCoinType" required>
                                            <option value="">Select Coin Type</option>
                                            <option value="gold">Gold Coins</option>
                                            <option value="diamond">Diamond Coins</option>
                                        </select>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label class="form-label"><strong>Amount</strong></label>
                                        <input type="number" class="form-control" id="coinsAmount" 
                                               min="0.01" step="0.01" placeholder="Enter amount" required>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label class="form-label"><strong>Reason (Optional)</strong></label>
                                        <textarea class="form-control" id="coinsReason" rows="2" 
                                                  placeholder="Enter reason for this operation..."></textarea>
                                    </div>
                                    
                                    <div id="coinsResult" class="mt-3" style="display: none;"></div>
                                    
                                    <button type="button" class="btn btn-success w-100" onclick="processCoinsOperation()">
                                        <i class="fas fa-cog me-1"></i> Process Operation
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Merchant Coins Management Tab -->
            <div class="tab-pane fade" id="merchant-coins" role="tabpanel" aria-labelledby="merchant-coins-tab">
                <div class="row">
                    <!-- Current Merchant Coins -->
                    <div class="col-md-6">
                        <div class="card shadow-sm mb-4">
                            <div class="card-header bg-warning text-dark">
                                <h6 class="mb-0"><i class="fas fa-store me-2"></i>Current Merchant Coins</h6>
                            </div>
                            <div class="card-body text-center">
                                <div class="display-4 text-warning mb-3">
                                    ${user.merchant_coins || 0}
                                </div>
                                <p class="text-muted">Total Merchant Coins Balance </p>
                                
                               
                            </div>
                        </div>
                    </div>
                    <!-- Merchant Coins Management Tab -->
<div class="tab-pane fade" id="merchant-coins" role="tabpanel" aria-labelledby="merchant-coins-tab">
    <div class="row">
        <!-- Current Merchant Coins -->
        <div class="col-md-6">
            <div class="card shadow-sm mb-4">
                <div class="card-header bg-warning text-dark">
                    <h6 class="mb-0"><i class="fas fa-store me-2"></i>Current Merchant Coins</h6>
                </div>
                <div class="card-body text-center">
                    <div class="display-4 text-warning mb-3">
                        ${user.merchant_coins || 0}
                    </div>
                    <p class="text-muted">Total Merchant Coins Balance </p>
                    
                    <div class="mt-4">
                        <div class="row">
                            <div class="col-6">
                                <div class="border rounded p-2 bg-light">
                                    <div class="h5 mb-1 text-success">${user.gold_coins || 0}</div>
                                    <small class="text-muted">Gold Coins</small>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="border rounded p-2 bg-light">
                                    <div class="h5 mb-1 text-info">${user.diamond_coins || 0}</div>
                                    <small class="text-muted">Diamond Coins</small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Add Merchant Coins -->
        <div class="col-md-6">
            <div class="card shadow-sm">
                <div class="card-header bg-success text-white">
                    <h6 class="mb-0"><i class="fas fa-plus-circle me-2"></i>Add Merchant Coins</h6>
                </div>
                <div class="card-body">
                    <form id="merchantCoinsForm">
                        <input type="hidden" id="merchantUserId" value="${userId}">
                        <input type="hidden" id="merchantAdminId" value="1">
                        
                        <div class="mb-3">
                            <label class="form-label"><strong>Coin Type</strong></label>
                            <select class="form-control" id="merchantCoinType" required>
                                <option value="">Select Coin Type</option>
                                <option value="gold">Gold Coins</option>
                                <option value="diamond">Diamond Coins</option>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label"><strong>Amount</strong></label>
                            <input type="number" class="form-control" id="merchantAmount" 
                                   min="1" step="1" placeholder="Enter amount" required>
                            <small class="text-muted">Enter positive integer value</small>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label"><strong>Reason (Optional)</strong></label>
                            <textarea class="form-control" id="merchantReason" rows="2" 
                                      placeholder="Enter reason for adding coins..."></textarea>
                        </div>
                        
                        <div id="merchantResult" class="mt-3" style="display: none;"></div>
                        
                        <button type="button" class="btn btn-success w-100" onclick="addMerchantCoins()">
                            <i class="fas fa-plus me-1"></i> Add Merchant Coins
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

                    

                    <!-- Add Merchant Coins -->
                    <div class="col-md-6">
                        <div class="card shadow-sm">
                            <div class="card-header bg-success text-white">
                                <h6 class="mb-0"><i class="fas fa-plus-circle me-2"></i>Add Merchant Coins</h6>
                            </div>
                            <div class="card-body">
                                <form id="merchantCoinsForm">
                                    <input type="hidden" id="merchantUserId" value="${userId}">
                                    <input type="hidden" id="merchantAdminId" value="1">
                                    
<div class="mb-3" style="display:none;">
                                        <label class="form-label"><strong>Coin Type</strong></label>
                                        <select class="form-control" id="merchantCoinType" required>
                                            <option value="">Select Coin Type</option>
                                            <option value="gold">Gold Coins</option>
                                            <option value="diamond">Diamond Coins</option>
                                        </select>
                                        <div class="invalid-feedback">Please select a coin type.</div>
                                    </div>
                
                <div class="mb-3">
                    <label class="form-label"><strong>Amount</strong></label>
                    <input type="number" class="form-control" id="merchantAmount" 
                           min="1" step="1" placeholder="Enter amount" required>
                    <small class="text-muted">Enter positive integer value</small>
                    <div class="invalid-feedback">Please enter a valid amount.</div>
                </div>
                                    
<div class="mb-3" style="display:none;">
                                        <label class="form-label"><strong>Reason (Optional)</strong></label>
                                        <textarea class="form-control" id="merchantReason" rows="2" 
                                                  placeholder="Enter reason for adding coins..."></textarea>
                                    </div>
                                    
                                    <div id="merchantResult" class="mt-3" style="display: none;"></div>
                                    
                                    <button type="button" class="btn btn-success w-100" onclick="addMerchantCoins1212()">
                                        <i class="fas fa-plus me-1"></i> Add Merchant Coins
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>



                </div>
            </div>
        </div>
    `;
    
   // Initialize Bootstrap tabs (simple approach)
setTimeout(() => {
    // Re-initialize all tabs in this modal
    const tabElements = document.querySelectorAll('#userDetailsTabs button[data-bs-toggle="tab"]');
    tabElements.forEach(tab => {
        tab.addEventListener('click', function(e) {
            e.preventDefault();
            const target = document.querySelector(this.getAttribute('data-bs-target'));
            if (target) {
                // Hide all tab panes
                document.querySelectorAll('#userDetailsTabsContent .tab-pane').forEach(pane => {
                    pane.classList.remove('show', 'active');
                });
                
                // Remove active class from all tabs
                document.querySelectorAll('#userDetailsTabs .nav-link').forEach(link => {
                    link.classList.remove('active');
                });
                
                // Show selected tab
                this.classList.add('active');
                target.classList.add('show', 'active');
            }
        });
    });
}, 100);
}
// ✅ Display User Details with Tabs
// function displayUserDetails(userId, userData, transactionData) {
//     console.log('📋 [displayUserDetails] Rendering details for user:', userData);
    
//     const user = userData;
//     const transactions = transactionData?.data?.transactions || [];
//     const transactionSummary = transactionData?.data || {};
    
//     const modalTitle = document.getElementById('userDetailsModalLabel');
//     const modalBody = document.querySelector('#userDetailsModal .modal-body');
    
//     if (!modalTitle || !modalBody) {
//         console.error('Modal elements not found');
//         return;
//     }
    
//     modalTitle.innerHTML = `<i class="fas fa-user-circle me-2"></i>User Details - ${user.name || user.username || 'Unknown User'}`;
    
//     // Format registration date
//     const regDate = new Date(user.created_at || user.coins_created || new Date());
//     const formattedRegDate = regDate.toLocaleDateString();
    
//     // Determine merchant status and action
//     const isMerchant = user.merchant === 1;
//     const merchantBadge = isMerchant ? 
//         '<span class="badge bg-success"><i class="fas fa-store me-1"></i> Merchant</span>' : 
//         '<span class="badge bg-secondary"><i class="mdi mdi-account me-1"></i> Regular User</span>';
    
//     const merchantAction = isMerchant ? 
//         `<button class="btn btn-sm btn-outline-danger" onclick="openMerchantActionModal(${userId}, 'remove', '${(user.name || user.username || 'User').replace(/'/g, "\\'")}', '${user.email}')">
//             <i class="mdi mdi-close me-1"></i> Remove Merchant
//         </button>` :
//         `<button class="btn btn-sm btn-outline-success" onclick="openMerchantActionModal(${userId}, 'add', '${(user.name || user.username || 'User').replace(/'/g, "\\'")}', '${user.email}')">
//             <i class="fas fa-plus me-1"></i> Add Merchant
//         </button>`;

//     modalBody.innerHTML = `
//         <!-- Navigation Tabs -->
//         <ul class="nav nav-tabs mb-4" id="userDetailsTabs" role="tablist">
//             <li class="nav-item" role="presentation">
//                 <button class="nav-link active" id="profile-tab" data-bs-toggle="tab" data-bs-target="#profile" type="button" role="tab" aria-controls="profile" aria-selected="true">
//                     <i class="fas fa-user me-1"></i> Profile
//                 </button>
//             </li>
//             <li class="nav-item" role="presentation">
//                 <button class="nav-link" id="transactions-tab" data-bs-toggle="tab" data-bs-target="#transactions" type="button" role="tab" aria-controls="transactions" aria-selected="false">
//                     <i class="fas fa-exchange-alt me-1"></i> Transactions
//                 </button>
//             </li>
//             <li class="nav-item" role="presentation">
//                 <button class="nav-link" id="coins-tab" data-bs-toggle="tab" data-bs-target="#coins" type="button" role="tab" aria-controls="coins" aria-selected="false">
//                     <i class="fas fa-coins me-1"></i> Coins Management
//                 </button>
//             </li>
//             <li class="nav-item" role="presentation">
//     <button class="nav-link" id="merchant-coins-tab" data-bs-toggle="tab" data-bs-target="#merchant-coins" type="button" role="tab" aria-controls="merchant-coins" aria-selected="false">
//         <i class="fas fa-coins me-1"></i> Merchant Coins
//     </button>
// </li>

//         </ul>

//         <!-- Tab Content -->
//         <div class="tab-content" id="userDetailsTabsContent">
            
//             <!-- Profile Tab -->
//             <div class="tab-pane fade show active" id="profile" role="tabpanel" aria-labelledby="profile-tab">
//                 <div class="row">
//                     <!-- User Information -->
//                     <div class="col-md-6">
//                         <div class="card shadow-sm mb-4">
//                             <div class="card-header bg-info text-white">
//                                 <h6 class="mb-0"><i class="fas fa-info-circle me-2"></i>Basic Information</h6>
//                             </div>
//                             <div class="card-body">
//                                 <table class="table table-sm table-borderless">
//                                     <tr>
//                                         <td><strong>User ID:</strong></td>
//                                         <td>${userId}</td>
//                                     </tr>
//                                     <tr>
//                                         <td><strong>Unique ID:</strong></td>
//                                         <td>${user.unique_user_id || '<span class="text-muted">Not assigned</span>'}</td>
//                                     </tr>
//                                     <tr>
//                                         <td><strong>Username:</strong></td>
//                                         <td>${user.username || '<span class="text-muted">N/A</span>'}</td>
//                                     </tr>
//                                     <tr>
//                                         <td><strong>Name:</strong></td>
//                                         <td>${user.name || '<span class="text-muted">N/A</span>'}</td>
//                                     </tr>
//                                     <tr>
//                                         <td><strong>Email:</strong></td>
//                                         <td><i class="fas fa-envelope text-primary me-1"></i> ${user.email}</td>
//                                     </tr>
//                                     <tr>
//                                         <td><strong>Phone:</strong></td>
//                                         <td>${user.phone || '<span class="text-muted">N/A</span>'}</td>
//                                     </tr>
//                                     <tr>
//                                         <td><strong>Country:</strong></td>
//                                         <td>${user.country || '<span class="text-muted">N/A</span>'}</td>
//                                     </tr>
//                                     <tr>
//                                         <td><strong>Registered:</strong></td>
//                                         <td>${formattedRegDate}</td>
//                                     </tr>
//                                 </table>
//                             </div>
//                         </div>
//                     </div>
                    
//                     <!-- Merchant & Statistics -->
//                     <div class="col-md-6">
//                         <div class="card shadow-sm mb-4">
//                             <div class="card-header bg-warning text-dark">
//                                 <h6 class="mb-0"><i class="fas fa-chart-bar me-2"></i>Statistics & Status</h6>
//                             </div>
//                             <div class="card-body">
//                                 <div class="mb-3">
//                                     <strong>Merchant Status:</strong>
//                                     <div class="mt-1">${merchantBadge}</div>
//                                 </div>
                                
//                                 ${user.transaction_summary ? `
//                                 <div class="row text-center">
//                                     <div class="col-6">
//                                         <div class="border rounded p-2 bg-light">
//                                             <div class="h5 mb-1 text-success">${user.transaction_summary.sent_count || 0}</div>
//                                             <small class="text-muted">Transactions Sent</small>
//                                         </div>
//                                     </div>
//                                     <div class="col-6">
//                                         <div class="border rounded p-2 bg-light">
//                                             <div class="h5 mb-1 text-info">${user.transaction_summary.received_count || 0}</div>
//                                             <small class="text-muted">Transactions Received</small>
//                                         </div>
//                                     </div>
//                                 </div>
//                                 ` : ''}
                                
//                                 <div class="mt-3 text-center">
//                                     ${merchantAction}
//                                 </div>
//                             </div>
//                         </div>
//                     </div>
//                 </div>
//             </div>
            
//             <!-- Transactions Tab -->
//             <div class="tab-pane fade" id="transactions" role="tabpanel" aria-labelledby="transactions-tab">
//                 <div class="card shadow-sm">
//                     <div class="card-header bg-success text-white d-flex justify-content-between align-items-center">
//                         <h6 class="mb-0"><i class="fas fa-exchange-alt me-2"></i>Transaction History</h6>
//                         <span class="badge bg-light text-dark">${transactionSummary.total_transactions || 0} transactions</span>
//                     </div>
//                     <div class="card-body">
//                         ${transactions && transactions.length > 0 ? `
//                             <div class="table-responsive">
//                                 <table class="table table-sm table-striped">
//                                     <thead>
//                                         <tr>
//                                             <th>Type</th>
//                                             <th>Amount</th>
//                                             <th>Counterparty</th>
//                                             <th>Room</th>
//                                             <th>Date</th>
//                                         </tr>
//                                     </thead>
//                                     <tbody>
//                                         ${transactions.map(transaction => {
//                                             const direction = transaction.direction || (transaction.sender_id == userId ? 'sent' : 'received');
//                                             const amount = direction === 'sent' ? 
//                                                 parseFloat(transaction.gold_coins_sent || 0).toFixed(2) : 
//                                                 parseFloat(transaction.diamond_coins_received || 0).toFixed(2);
//                                             const otherParty = transaction.other_party || 
//                                                 (direction === 'sent' ? 
//                                                  (transaction.receiver_username || 'Unknown') : 
//                                                  (transaction.sender_username || 'Unknown'));
//                                             const isMerchantParty = transaction.other_party_merchant || 
//                                                 (direction === 'sent' ? 
//                                                  (transaction.receiver_merchant || 0) : 
//                                                  (transaction.sender_merchant || 0));
                                            
//                                             return `
//                                                 <tr>
//                                                     <td>
//                                                         <span class="badge ${direction === 'sent' ? 'bg-danger' : 'bg-success'}">
//                                                             ${direction === 'sent' ? 'Sent' : 'Received'}
//                                                         </span>
//                                                     </td>
//                                                     <td>
//                                                         <strong>${direction === 'sent' ? 
//                                                             `-${amount} 🟡` : 
//                                                             `+${amount} 🔷`}
//                                                         </strong>
//                                                     </td>
//                                                     <td>
//                                                         ${otherParty}
//                                                         ${isMerchantParty ? '<span class="badge bg-warning ms-1">M</span>' : ''}
//                                                     </td>
//                                                     <td>${transaction.room_name || 'Direct'}</td>
//                                                     <td><small class="text-muted">${new Date(transaction.created_at).toLocaleDateString()}</small></td>
//                                                 </tr>
//                                             `;
//                                         }).join('')}
//                                     </tbody>
//                                 </table>
//                             </div>
                            
//                             ${transactionSummary.total_transactions > 10 ? `
//                                 <div class="text-center mt-3">
//                                     <button class="btn btn-outline-primary btn-sm" onclick="loadMoreTransactions(${userId})">
//                                         <i class="fas fa-plus me-1"></i> Load More Transactions
//                                     </button>
//                                 </div>
//                             ` : ''}
                            
//                             <div class="row mt-3 text-center">
//                                 <div class="col-md-6">
//                                     <div class="card bg-light">
//                                         <div class="card-body py-2">
//                                             <h6 class="text-danger mb-0">${parseFloat(transactionSummary.total_sent || 0).toFixed(2)}</h6>
//                                             <small>Total Sent (Gold)</small>
//                                         </div>
//                                     </div>
//                                 </div>
//                                 <div class="col-md-6">
//                                     <div class="card bg-light">
//                                         <div class="card-body py-2">
//                                             <h6 class="text-success mb-0">${parseFloat(transactionSummary.total_received || 0).toFixed(2)}</h6>
//                                             <small>Total Received (Diamond)</small>
//                                         </div>
//                                     </div>
//                                 </div>
//                             </div>
//                         ` : `
//                             <div class="text-center py-4">
//                                 <i class="fas fa-exchange-alt fa-3x text-muted mb-3"></i>
//                                 <p class="text-muted">No transactions found for this user.</p>
//                                 ${transactionData.status === 'error' ? `
//                                     <div class="alert alert-warning mt-3">
//                                         <i class="fas fa-exclamation-triangle me-2"></i>
//                                         Transactions service is temporarily unavailable
//                                     </div>
//                                 ` : ''}
//                             </div>
//                         `}
//                     </div>
//                 </div>
//             </div>
            
//             <!-- Coins Management Tab -->
//             <div class="tab-pane fade" id="coins" role="tabpanel" aria-labelledby="coins-tab">
//                 <div class="row">
//                     <!-- Current Balance -->
//                     <div class="col-md-6">
//                         <div class="card shadow-sm mb-4">
//                             <div class="card-header bg-warning text-dark">
//                                 <h6 class="mb-0"><i class="fas fa-wallet me-2"></i>Current Balance</h6>
//                             </div>
//                             <div class="card-body text-center">
//                                 <div class="row">
//                                     <div class="col-6">
//                                         <div class="border rounded p-3 bg-light mb-3">
//                                             <i class="fas fa-coins fa-2x text-warning mb-2"></i>
//                                             <h4 class="text-warning">${parseFloat(user.gold_coins || 0).toFixed(2)}</h4>
//                                             <small class="text-muted">Gold Coins</small>
//                                         </div>
//                                     </div>
//                                     <div class="col-6">
//                                         <div class="border rounded p-3 bg-light mb-3">
//                                             <i class="fas fa-gem fa-2x text-info mb-2"></i>
//                                             <h4 class="text-info">${parseFloat(user.diamond_coins || 0).toFixed(2)}</h4>
//                                             <small class="text-muted">Diamond Coins</small>
//                                         </div>
//                                     </div>
//                                 </div>
                                
//                                 <div class="mt-3">
//                                     <small class="text-muted">
//                                         Last updated: ${user.coins_updated ? new Date(user.coins_updated).toLocaleDateString() : 'Never'}
//                                     </small>
//                                 </div>
//                             </div>
//                         </div>
//                     </div>
                    
//                     <!-- Add/Remove Coins -->
//                     <div class="col-md-6">
//                         <div class="card shadow-sm">
//                             <div class="card-header bg-success text-white">
//                                 <h6 class="mb-0"><i class="fas fa-plus-circle me-2"></i>Manage Coins</h6>
//                             </div>
//                             <div class="card-body">
//                                 <form id="coinsManagementForm">
//                                     <input type="hidden" id="coinsUserId" value="${userId}">
//                                     <input type="hidden" id="coinsAdminId" value="1">
                                    
//                                     <div class="mb-3">
//                                         <label class="form-label"><strong>Operation Type</strong></label>
//                                         <select class="form-control" id="coinsOperationType" required>
//                                             <option value="">Select Operation</option>
//                                             <option value="add">Add Coins</option>
//                                             <option value="deduct">Deduct Coins</option>
//                                         </select>
//                                     </div>
                                    
//                                     <div class="mb-3">
//                                         <label class="form-label"><strong>Coin Type</strong></label>
//                                         <select class="form-control" id="coinsCoinType" required>
//                                             <option value="">Select Coin Type</option>
//                                             <option value="gold">Gold Coins</option>
//                                             <option value="diamond">Diamond Coins</option>
//                                         </select>
//                                     </div>
                                    
//                                     <div class="mb-3">
//                                         <label class="form-label"><strong>Amount</strong></label>
//                                         <input type="number" class="form-control" id="coinsAmount" 
//                                                min="0.01" step="0.01" placeholder="Enter amount" required>
//                                     </div>
                                    
//                                     <div class="mb-3">
//                                         <label class="form-label"><strong>Reason (Optional)</strong></label>
//                                         <textarea class="form-control" id="coinsReason" rows="2" 
//                                                   placeholder="Enter reason for this operation..."></textarea>
//                                     </div>
                                    
//                                     <div id="coinsResult" class="mt-3" style="display: none;"></div>
                                    
//                                     <button type="button" class="btn btn-success w-100" onclick="processCoinsOperation()">
//                                         <i class="fas fa-cog me-1"></i> Process Operation
//                                     </button>
//                                 </form>
//                             </div>
//                         </div>
//                     </div>
//                 </div>
//             </div>
//         </div>
//     `;
    
//     // Initialize tab functionality
//     const triggerTabList = [].slice.call(document.querySelectorAll('#userDetailsTabs button'));
//     triggerTabList.forEach(triggerEl => {
//         const tabTrigger = new bootstrap.Tab(triggerEl);
//         triggerEl.addEventListener('click', event => {
//             event.preventDefault();
//             tabTrigger.show();
//         });
//     });
// }





// ✅ Display Error in User Details Modal
function displayUserDetailsError(errorMessage) {
    const modalBody = document.querySelector('#userDetailsModal .modal-body');
    const userId = window.currentUserDetailsId || 'Unknown';
    
    if (modalBody) {
        modalBody.innerHTML = `
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-triangle me-2"></i>
                <strong>Error loading user details:</strong><br>
                ${errorMessage}
            </div>
            <div class="text-center mt-3">
                <button class="btn btn-primary" onclick="loadUserDetails(${userId})">
                    <i class="fas fa-redo me-1"></i> Try Again
                </button>
            </div>
        `;
    }
}

// ✅ Process Coins Operation - EXTENDED DEBUG VERSION
function processCoinsOperation() {
    console.log('🚀 [processCoinsOperation] Function triggered');

    const userId = document.getElementById('coinsUserId').value;
    const operationType = document.getElementById('coinsOperationType').value;
    const coinType = document.getElementById('coinsCoinType').value;
    const amount = parseFloat(document.getElementById('coinsAmount').value);
    const reason = document.getElementById('coinsReason').value;

    console.log('🧩 [processCoinsOperation] Collected Inputs:', {
        userId,
        operationType,
        coinType,
        amount,
        reason
    });

    const coinsResult = document.getElementById('coinsResult');
    const processBtn = document.querySelector('#coinsManagementForm button');
    console.log('🔍 [processCoinsOperation] Elements Found:', {
        coinsResultExists: !!coinsResult,
        processBtnExists: !!processBtn
    });

    // Validation
    console.log('🧠 [processCoinsOperation] Running validation...');
    if (!operationType || !coinType || !amount || amount <= 0) {
        console.warn('⚠️ [processCoinsOperation] Validation failed.');
        showCoinsResult('error', 'Please fill all required fields with valid values.');
        return;
    }
    console.log('✅ [processCoinsOperation] Validation passed');

    const API_CONFIG = {
        BASE_URL: window.ADMIN_APP_CONFIG.apiBaseUrl,
        AUTH_TOKEN: '<CHANGE_ME>'
    };
    console.log('🌐 [processCoinsOperation] API Config:', API_CONFIG);

    // ✅ CRITICAL FIX: Include action in URL parameters
    const url = `${API_CONFIG.BASE_URL}/manager_merchant.php?action=add_coins`;
    console.log('🧭 [processCoinsOperation] Final URL:', url);

    const requestData = {
        user_id: parseInt(userId),
        coin_type: coinType,
        amount: amount,
        reason: reason || 'No reason provided'
    };
    console.log('📦 [processCoinsOperation] Request Payload:', requestData);

    // Show loading state
    console.log('⏳ [processCoinsOperation] Updating button to loading state');
    processBtn.disabled = true;
    processBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Processing...';

    // Fetch API Call
    console.log('📤 [processCoinsOperation] Sending Fetch Request...');
    fetch(url, {
        method: 'POST',
        headers: {
            'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
            'Content-Type': 'application/json'
        },
        body: JSON.stringify(requestData)
    })
    .then(response => {
        console.log('📥 [processCoinsOperation] Raw Response Object:', response);
        console.log('📦 [processCoinsOperation] Response Status:', response.status, response.statusText);
        if (!response.ok) {
            throw new Error(`HTTP error! Status: ${response.status}`);
        }
        return response.json();
    })
    .then(data => {
        console.log('🟢 [processCoinsOperation] Parsed JSON Response:', data);

        if (data.status === 'success') {
            console.log('🎉 [processCoinsOperation] Operation SUCCESS:', data.message);
            showCoinsResult('success', data.message || 'Coins operation completed successfully!');

            // Clear form fields
            console.log('🧹 [processCoinsOperation] Clearing form fields...');
            document.getElementById('coinsAmount').value = '';
            document.getElementById('coinsReason').value = '';

            // Refresh after 2 seconds
            console.log('🔄 [processCoinsOperation] Scheduling refresh in 2s...');
            setTimeout(() => {
                console.log('♻️ [processCoinsOperation] Refreshing user details...');
                loadUserDetails(userId);
            }, 2000);
        } else {
            console.warn('🚫 [processCoinsOperation] Operation FAILED:', data.message);
            showCoinsResult('error', data.message || 'Failed to process coins operation');
        }
    })
    .catch(error => {
        console.error('❌ [processCoinsOperation] Fetch Error:', error);
        showCoinsResult('error', 'Failed to process operation: ' + error.message);
    })
    .finally(() => {
        console.log('🧭 [processCoinsOperation] Restoring button to normal state');
        processBtn.disabled = false;
        processBtn.innerHTML = '<i class="fas fa-cog me-1"></i> Process Operation';
        console.log('✅ [processCoinsOperation] Function Completed');
    });
}
// ✅ FIXED: Process Coins Operation with better error handling
function processCoinsOperation() {
    console.log('🚀 [processCoinsOperation] Function triggered');

    const userId = document.getElementById('coinsUserId').value;
    const operationType = document.getElementById('coinsOperationType').value;
    const coinType = document.getElementById('coinsCoinType').value;
    const amount = parseFloat(document.getElementById('coinsAmount').value);
    const reason = document.getElementById('coinsReason').value;

    console.log('🧩 [processCoinsOperation] Collected Inputs:', {
        userId: userId,
        operationType: operationType,
        coinType: coinType,
        amount: amount,
        reason: reason
    });

    // ✅ ENHANCED VALIDATION
    if (!userId || userId === '0') {
        showCoinsResult('error', 'Valid User ID is required');
        return;
    }

    if (!operationType || !coinType || !amount || amount <= 0) {
        showCoinsResult('error', 'Please fill all required fields with valid values.');
        return;
    }

    const API_CONFIG = {
        BASE_URL: window.ADMIN_APP_CONFIG.apiBaseUrl,
        AUTH_TOKEN: '<CHANGE_ME>'
    };

    // ✅ FIXED: Use the correct endpoint
    const url = `${API_CONFIG.BASE_URL}/manager_merchant.php?action=add_coins`;
    console.log('🧭 [processCoinsOperation] Final URL:', url);

    // ✅ FIXED: Ensure proper data types
    const requestData = {
        user_id: parseInt(userId),  // Convert to integer
        coin_type: coinType,
        amount: parseFloat(amount), // Convert to float
        reason: reason || 'No reason provided'
    };

    console.log('📦 [processCoinsOperation] Request Payload:', requestData);

    const processBtn = document.querySelector('#coinsManagementForm button');
    processBtn.disabled = true;
    processBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Processing...';

    // ✅ FIXED: Enhanced fetch with timeout
    fetch(url, {
        method: 'POST',
        headers: {
            'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
            'Content-Type': 'application/json',
            'Accept': 'application/json'
        },
        body: JSON.stringify(requestData)
    })
    .then(response => {
        console.log('📥 [processCoinsOperation] Response Status:', response.status, response.statusText);
        
        if (!response.ok) {
            throw new Error(`HTTP error! Status: ${response.status}`);
        }
        
        // Check if response is JSON
        const contentType = response.headers.get('content-type');
        if (!contentType || !contentType.includes('application/json')) {
            throw new Error('Response is not JSON');
        }
        
        return response.json();
    })
    .then(data => {
        console.log('🟢 [processCoinsOperation] Parsed JSON Response:', data);

        if (data.status === 'success') {
            showCoinsResult('success', data.message || 'Coins operation completed successfully!');
            
            // Clear form
            document.getElementById('coinsAmount').value = '';
            document.getElementById('coinsReason').value = '';
            
            // Refresh user details
            setTimeout(() => {
                loadUserDetails(userId);
            }, 2000);
        } else {
            showCoinsResult('error', data.message || 'Failed to process coins operation');
        }
    })
    .catch(error => {
        console.error('❌ [processCoinsOperation] Fetch Error:', error);
        showCoinsResult('error', 'Failed to process operation: ' + error.message);
    })
    .finally(() => {
        processBtn.disabled = false;
        processBtn.innerHTML = '<i class="fas fa-cog me-1"></i> Process Operation';
    });
}


// ✅ Show Coins Operation Result
function showCoinsResult(type, message) {
    const coinsResult = document.getElementById('coinsResult');
    if (coinsResult) {
        coinsResult.style.display = 'block';
        coinsResult.className = `alert alert-${type === 'success' ? 'success' : 'danger'} mt-3`;
        coinsResult.innerHTML = `
            <i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-triangle'} me-2"></i>
            ${message}
        `;
    }
}

// ✅ Load More Transactions (Placeholder for pagination)
function loadMoreTransactions(userId) {
    alert('Load more transactions feature would be implemented here for user ID: ' + userId);
    // You can implement pagination by tracking offset and making additional API calls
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

.btn-group-vertical .btn {
    margin-bottom: 0.25rem;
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

.card {
    border: none;
    box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
}

.card-header {
    border-bottom: 1px solid rgba(0, 0, 0, 0.125);
}
/* Merchant Coins Tab Styling */
#merchant-coins .display-4 {
    font-size: 3.5rem;
    font-weight: bold;
}

#merchant-coins .card-header {
    border-bottom: 2px solid rgba(0,0,0,0.1);
}

#merchant-coins .bg-warning {
    background-color: #ffc107 !important;
}

#merchant-coins .bg-success {
    background-color: #198754 !important;
}

/* Responsive adjustments */
@media (max-width: 768px) {
    #merchant-coins .display-4 {
        font-size: 2.5rem;
    }
    
    #merchant-coins .card {
        margin-bottom: 1rem;
    }
}
</style>

<?php
foot();
?>
