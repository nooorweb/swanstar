<?php
include_once __DIR__ . '/../../config.php';  
include_once __DIR__ . '/../../function.php';

if (!isset($user_id) || $user_id === '') {
    $user_id = $_SESSION['user_id'] ?? '';
}

head();
?>

<!-- VIP Management Interface -->
<div class="container-fluid py-4">
    <!-- Header Section -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-0 text-gray-800">
                <i class="fas fa-crown text-warning me-2"></i>VIP Management
            </h1>
            <p class="text-muted">Manage VIP items and assign them to users</p>
        </div>
        <div>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createVipModal">
                <i class="fas fa-plus me-2"></i>Create VIP Item
            </button>
        </div>
    </div>

    <!-- VIP Items Section -->
    <div class="card shadow mb-4">
        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
            <h6 class="m-0 font-weight-bold text-primary">
                <i class="fas fa-gem me-2"></i>VIP Items
            </h6>
            <div class="d-flex gap-2">
                <select id="categoryFilter" class="form-select form-select-sm">
                    <option value="">All Categories</option>
                    <option value="headwear">Headwear</option>
                    <option value="ride">Ride</option>
                    <option value="unique_id">Unique ID</option>
                    <option value="business_card">Business Card</option>
                    <option value="bubble">Bubble</option>
                    <option value="theme">Theme</option>
                    <option value="room_headwear">Room Headwear</option>
                </select>
                <button id="refreshVipItems" class="btn btn-sm btn-outline-primary">
                    <i class="fas fa-sync-alt"></i>
                </button>
            </div>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover" id="vipItemsTable">
                    <thead class="table-light">
                        <tr>
                            <th>ID</th>
                            <th>Item Name</th>
                            <th>Category</th>
                            <th>Price</th>
                            <th>Duration</th>
                            <th>Status</th>
                            <th>Created</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody id="vipItemsTableBody">
                        <tr>
                            <td colspan="8" class="text-center py-4">
                                <div class="spinner-border text-primary" role="status">
                                    <span class="visually-hidden">Loading...</span>
                                </div>
                                <p class="mt-2 text-muted">Loading VIP items...</p>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- User Search Section -->
    <div class="card shadow mb-4">
        <div class="card-header bg-white py-3">
            <h6 class="m-0 font-weight-bold text-primary">
                <i class="fas fa-users me-2"></i>User Search & VIP Assignment
            </h6>
        </div>
        <div class="card-body">
            <div class="row mb-4">
                <div class="col-md-6">
                    <div class="input-group">
                        <input type="text" id="userSearchInput" class="form-control" 
                               placeholder="Search by User ID, Username, or Email">
                        <button class="btn btn-primary" type="button" id="searchUserBtn">
                            <i class="fas fa-search me-2"></i>Search
                        </button>
                    </div>
                </div>
            </div>
            
            <div id="userSearchResults" class="d-none">
                <h6 class="mb-3">Search Results</h6>
                <div class="table-responsive">
                    <table class="table table-sm" id="userSearchResultsTable">
                        <thead>
                            <tr>
                                <th>User ID</th>
                                <th>Name</th>
                                <th>Email</th>
                                <th>Current VIPs</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody id="userSearchResultsBody"></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Create VIP Item Modal -->
<div class="modal fade" id="createVipModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="fas fa-plus-circle me-2"></i>Create VIP Item
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="createVipForm" enctype="multipart/form-data">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Item Name *</label>
                            <input type="text" class="form-control" name="item_name" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Category *</label>
                            <select class="form-select" name="category" required>
                                <option value="">Select Category</option>
                                <option value="headwear">Headwear</option>
                                <option value="ride">Ride</option>
                                <option value="unique_id">Unique ID</option>
                                <option value="business_card">Business Card</option>
                                <option value="bubble">Bubble</option>
                                <option value="theme">Theme</option>
                                <option value="room_headwear">Room Headwear</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Price *</label>
                            <input type="text" inputmode="decimal" class="form-control" name="price" min="0" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Duration (Days) *</label>
                            <input type="number" class="form-control" name="duration_days" min="1" required>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">VIP Identity</label>
                            <input type="text" class="form-control" name="vip_identity">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Exclusive Headwear</label>
                            <input type="text" class="form-control" name="exclusive_headwear">
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Exclusive Ride</label>
                            <input type="text" class="form-control" name="exclusive_ride">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Mic Sound</label>
                            <input type="text" class="form-control" name="mic_sound">
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Bubble Effect</label>
                        <input type="text" class="form-control" name="bubble_effect">
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea class="form-control" name="description" rows="3"></textarea>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Image File</label>
                            <input type="file" class="form-control" name="image_file" accept=".jpg,.jpeg,.png,.gif">
                            <small class="text-muted">Accepted: JPG, JPEG, PNG, GIF</small>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">SVGA File</label>
                            <input type="file" class="form-control" name="svga_file" accept=".svga">
                            <small class="text-muted">Accepted: SVGA files only</small>
                        </div>
                    </div>
                    
                    <input type="hidden" name="action" value="create_vip">
                    <input type="hidden" name="admin_id" value="<?php echo $user_id; ?>">
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="createVipBtn">
                    <i class="fas fa-save me-2"></i>Create VIP Item
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Edit VIP Item Modal -->
<div class="modal fade" id="editVipModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="fas fa-edit me-2"></i>Edit VIP Item
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="editVipForm" enctype="multipart/form-data">
                    <!-- Form content will be populated dynamically -->
                    <input type="hidden" name="action" value="update_vip">
                    <input type="hidden" name="admin_id" value="<?php echo $user_id; ?>">
                    <input type="hidden" name="vip_item_id" id="editVipItemId">
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="updateVipBtn">
                    <i class="fas fa-save me-2"></i>Update VIP Item
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Assign VIP Modal -->
<div class="modal fade" id="assignVipModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="fas fa-gift me-2"></i>Assign VIP to User
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="assignUserInfo" class="alert alert-info mb-3"></div>
                
                <div class="mb-3">
                    <label class="form-label">Select VIP Item *</label>
                    <select class="form-select" id="assignVipItemSelect" required>
                        <option value="">Select VIP Item</option>
                    </select>
                </div>
                
                <div class="mb-3">
                    <label class="form-label">Notes (Optional)</label>
                    <textarea class="form-control" id="assignNotes" rows="3" 
                              placeholder="Add notes about this assignment..."></textarea>
                </div>
                
                <div id="assignVipResult" class="alert d-none"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="assignVipBtn">
                    <i class="fas fa-gift me-2"></i>Assign VIP
                </button>
            </div>
        </div>
    </div>
</div>

<!-- VIP Preview Modal -->
<div class="modal fade" id="vipPreviewModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="vipPreviewTitle">
                    <i class="fas fa-eye me-2"></i>VIP Item Preview
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="vipPreviewContent">
                    <!-- Preview content will be populated dynamically -->
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- User VIPs Modal -->
<div class="modal fade" id="userVipsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="fas fa-crown me-2"></i>User VIP Assignments
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="userVipsInfo" class="alert alert-info mb-3"></div>
                <div class="table-responsive">
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <th>VIP Item</th>
                                <th>Category</th>
                                <th>Assigned</th>
                                <th>Expires</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody id="userVipsTableBody"></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
console.log("🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹");
console.log("🔹 [VIP Management] MAX DEBUG MODE ACTIVATED - FULL DEBUGGING ENABLED");
console.log("🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹");

// VIP Management Configuration - MAX DEBUG VERSION
const VIP_CONFIG = {
    BASE_URL: 'https://swanstarvoice.online',
    AUTH_TOKEN: '<CHANGE_ME>',
    ENDPOINTS: {
        VIP_MANAGEMENT: '/vip_management.php',
        GET_ALL_USERS: '/get_all_users.php'
    }
};

function showBsModal(id) {
    var el = document.getElementById(id);
    if (!el) return null;
    try {
        if (window.bootstrap && bootstrap.Modal && typeof bootstrap.Modal.getOrCreateInstance === 'function') {
            var inst = bootstrap.Modal.getOrCreateInstance(el);
            inst.show();
            return inst;
        }
    } catch (e) {}
    try {
        if (window.jQuery && jQuery.fn.modal) {
            jQuery(el).modal('show');
            return true;
        }
    } catch (e2) {}
    el.classList.add('show');
    el.style.display = 'block';
    return null;
}

console.log("🔹 [CONFIG] VIP Configuration Loaded:", VIP_CONFIG);
console.log("🔹 [CONFIG] Base URL:", VIP_CONFIG.BASE_URL);
console.log("🔹 [CONFIG] Auth Token Length:", VIP_CONFIG.AUTH_TOKEN.length);
console.log("🔹 [CONFIG] Endpoints:", VIP_CONFIG.ENDPOINTS);

// Global variables with debug tracking
let currentVipItems = [];
let currentUserForAssignment = null;
let debugCounter = {
    loadVipItems: 0,
    searchUsers: 0,
    createVip: 0,
    updateVip: 0,
    deleteVip: 0,
    assignVip: 0
};

console.log("🔹 [INIT] Global variables initialized");
console.log("🔹 [INIT] Debug counter initialized:", debugCounter);

// Initialize when DOM is loaded
document.addEventListener('DOMContentLoaded', function() {
    console.log("🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹");
    console.log("🔹 [DOM] Document fully loaded and parsed");
    console.log("🔹 [DOM] Starting VIP Management System Initialization");
    console.log("🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹");
    
    // Load initial data
    console.log("🔹 [INIT] Calling loadVipItems() for initial data load");
    loadVipItems();
    
    // Event listeners with debug logging
    console.log("🔹 [EVENTS] Setting up event listeners...");
    
    document.getElementById('refreshVipItems').addEventListener('click', function() {
        console.log("🔄 [EVENT] Refresh VIP Items button clicked");
        debugCounter.loadVipItems++;
        console.log("🔄 [DEBUG] loadVipItems call count:", debugCounter.loadVipItems);
        loadVipItems();
    });
    
    document.getElementById('categoryFilter').addEventListener('change', function(e) {
        console.log("🔍 [EVENT] Category filter changed:", e.target.value);
        console.log("🔍 [DEBUG] Filtering VIP items with category:", e.target.value);
        loadVipItems();
    });
    
    document.getElementById('searchUserBtn').addEventListener('click', function() {
        console.log("👥 [EVENT] Search Users button clicked");
        debugCounter.searchUsers++;
        console.log("👥 [DEBUG] searchUsers call count:", debugCounter.searchUsers);
        searchUsers();
    });
    
    document.getElementById('createVipBtn').addEventListener('click', function() {
        console.log("➕ [EVENT] Create VIP Item button clicked");
        debugCounter.createVip++;
        console.log("➕ [DEBUG] createVipItem call count:", debugCounter.createVip);
        createVipItem();
    });
    
    document.getElementById('updateVipBtn').addEventListener('click', function() {
        console.log("✏️ [EVENT] Update VIP Item button clicked");
        debugCounter.updateVip++;
        console.log("✏️ [DEBUG] updateVipItem call count:", debugCounter.updateVip);
        updateVipItem();
    });
    
    document.getElementById('assignVipBtn').addEventListener('click', function() {
        console.log("🎁 [EVENT] Assign VIP button clicked");
        debugCounter.assignVip++;
        console.log("🎁 [DEBUG] assignVipToUser call count:", debugCounter.assignVip);
        assignVipToUser();
    });
    
    // Enter key for user search
    document.getElementById('userSearchInput').addEventListener('keypress', function(e) {
        if (e.key === 'Enter') {
            console.log("⌨️ [EVENT] Enter key pressed in user search input");
            searchUsers();
        }
    });
    
    console.log("✅ [EVENTS] All event listeners successfully attached");
    console.log("🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹");
    console.log("✅ [INIT] VIP Management System Initialization Complete");
    console.log("🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹");
});

// Load VIP items with MAX debugging
function loadVipItems() {
    console.log("🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹");
    console.log("📋 [loadVipItems] FUNCTION CALLED - Loading VIP items from server");
    console.log("🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹");
    
    const tableBody = document.getElementById('vipItemsTableBody');
    const categoryFilter = document.getElementById('categoryFilter').value;
    
    console.log("📋 [loadVipItems] DOM Elements:");
    console.log("📋 [loadVipItems] - tableBody:", tableBody ? "Found" : "NOT FOUND");
    console.log("📋 [loadVipItems] - categoryFilter value:", categoryFilter);
    
    console.log("📋 [loadVipItems] Setting loading state in table body");
    tableBody.innerHTML = `
        <tr>
            <td colspan="8" class="text-center py-4">
                <div class="spinner-border text-primary" role="status">
                    <span class="visually-hidden">Loading...</span>
                </div>
                <p class="mt-2 text-muted">Loading VIP items...</p>
            </td>
        </tr>
    `;
    
    const formData = new FormData();
    formData.append('action', 'get_all_vip');
    formData.append('admin_id', <?php echo $user_id; ?>);
    
    if (categoryFilter) {
        formData.append('category_filter', categoryFilter);
        console.log("📋 [loadVipItems] Added category filter to formData:", categoryFilter);
    }
    
    console.log("📋 [loadVipItems] FormData contents:");
    for (let [key, value] of formData.entries()) {
        console.log(`📋 [loadVipItems] - ${key}: ${value}`);
    }
    
    console.log("📋 [loadVipItems] Making API request to:", `${VIP_CONFIG.BASE_URL}${VIP_CONFIG.ENDPOINTS.VIP_MANAGEMENT}`);
    console.log("📋 [loadVipItems] Request method: POST");
    console.log("📋 [loadVipItems] Headers:", {
        'Authorization': `Bearer ${VIP_CONFIG.AUTH_TOKEN}`
    });
    
    fetch(`${VIP_CONFIG.BASE_URL}${VIP_CONFIG.ENDPOINTS.VIP_MANAGEMENT}`, {
        method: 'POST',
        headers: {
            'Authorization': `Bearer ${VIP_CONFIG.AUTH_TOKEN}`
        },
        body: formData
    })
    .then(response => {
        console.log("📋 [loadVipItems] Fetch response received");
        console.log("📋 [loadVipItems] Response status:", response.status);
        console.log("📋 [loadVipItems] Response headers:", Object.fromEntries(response.headers.entries()));
        return response.json();
    })
    .then(data => {
        console.log("📋 [loadVipItems] JSON response parsed successfully");
        console.log("📋 [loadVipItems] Full response data:", data);
        console.log("📋 [loadVipItems] Response status:", data.status);
        console.log("📋 [loadVipItems] Response message:", data.message);
        
        if (data.status === 'success') {
            console.log("✅ [loadVipItems] SUCCESS - VIP items loaded successfully");
            console.log("📋 [loadVipItems] Number of VIP items received:", data.data.vip_items ? data.data.vip_items.length : 0);
            currentVipItems = data.data.vip_items || [];
            console.log("📋 [loadVipItems] currentVipItems array set with", currentVipItems.length, "items");
            displayVipItems(currentVipItems);
        } else {
            console.log("❌ [loadVipItems] ERROR - Server returned error status");
            console.log("❌ [loadVipItems] Error message:", data.message);
            throw new Error(data.message || 'Failed to load VIP items');
        }
    })
    .catch(error => {
        console.error('❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌');
        console.error('❌ [loadVipItems] CRITICAL ERROR - Failed to load VIP items');
        console.error('❌ [loadVipItems] Error name:', error.name);
        console.error('❌ [loadVipItems] Error message:', error.message);
        console.error('❌ [loadVipItems] Error stack:', error.stack);
        console.error('❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌');
        
        tableBody.innerHTML = `
            <tr>
                <td colspan="8" class="text-center text-danger py-4">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    Failed to load VIP items: ${error.message}
                </td>
            </tr>
        `;
    })
    .finally(() => {
        console.log("🔹 [loadVipItems] Function execution completed");
        console.log("🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹");
    });
}

// Display VIP items in table with MAX debugging
function displayVipItems(items) {
    console.log("🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹");
    console.log("📊 [displayVipItems] FUNCTION CALLED - Displaying VIP items in table");
    console.log("🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹");
    
    const tableBody = document.getElementById('vipItemsTableBody');
    console.log("📊 [displayVipItems] Table body element:", tableBody ? "Found" : "NOT FOUND");
    console.log("📊 [displayVipItems] Items to display:", items);
    console.log("📊 [displayVipItems] Number of items:", items.length);
    
    if (!items || items.length === 0) {
        console.log("📊 [displayVipItems] No items to display - showing empty state");
        tableBody.innerHTML = `
            <tr>
                <td colspan="8" class="text-center text-muted py-4">
                    <i class="fas fa-gem me-2"></i>No VIP items found
                </td>
            </tr>
        `;
        console.log("📊 [displayVipItems] Empty state displayed");
        return;
    }
    
    console.log("📊 [displayVipItems] Generating HTML for", items.length, "VIP items");
    
    let html = '';
    items.forEach((item, index) => {
        console.log(`📊 [displayVipItems] Processing item ${index + 1}:`, item);
        
        const createdDate = item.created_at ? 
            new Date(item.created_at).toLocaleDateString() : 'N/A';
        
        const statusBadge = item.status === 'active' ? 
            '<span class="badge bg-success">Active</span>' : 
            '<span class="badge bg-secondary">Inactive</span>';
        
        html += `
            <tr>
                <td><strong>${item.id}</strong></td>
                <td>
                    <div class="d-flex align-items-center">
                        ${item.image_url ? 
                            `<img src="${VIP_CONFIG.BASE_URL}/${item.image_url}" 
                                  class="rounded me-2" width="40" height="40" 
                                  style="object-fit: cover;">` : 
                            `<div class="bg-light rounded me-2 d-flex align-items-center justify-content-center" 
                                  style="width: 40px; height: 40px;">
                                <i class="fas fa-gem text-muted"></i>
                             </div>`
                        }
                        <div>
                            <div class="fw-bold">${item.item_name}</div>
                            <small class="text-muted">${item.description || 'No description'}</small>
                        </div>
                    </div>
                </td>
                <td>
                    <span class="badge bg-primary">${item.category}</span>
                </td>
                <td>
                    <span class="fw-bold text-success">${item.price}</span>
                </td>
                <td>
                    <span class="text-muted">${item.duration_days} days</span>
                </td>
                <td>${statusBadge}</td>
                <td><small class="text-muted">${createdDate}</small></td>
                <td>
                    <div class="btn-group btn-group-sm">
                        <button class="btn btn-outline-info" onclick="previewVipItem(${item.id})">
                            <i class="fas fa-eye"></i>
                        </button>
                        <button class="btn btn-outline-warning" onclick="editVipItem(${item.id})">
                            <i class="fas fa-edit"></i>
                        </button>
                        <button class="btn btn-outline-danger" onclick="deleteVipItem(${item.id})">
                            <i class="fas fa-trash"></i>
                        </button>
                    </div>
                </td>
            </tr>
        `;
    });
    
    console.log("📊 [displayVipItems] Generated HTML length:", html.length);
    console.log("📊 [displayVipItems] Setting innerHTML on table body");
    
    tableBody.innerHTML = html;
    
    console.log("✅ [displayVipItems] VIP items displayed successfully");
    console.log("🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹");
}

// Search users with MAX debugging
function searchUsers() {
    console.log("🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹");
    console.log("👥 [searchUsers] FUNCTION CALLED - Searching for users");
    console.log("🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹");
    
    const searchInput = document.getElementById('userSearchInput').value.trim();
    const resultsContainer = document.getElementById('userSearchResults');
    const resultsBody = document.getElementById('userSearchResultsBody');
    
    console.log("👥 [searchUsers] Search input value:", searchInput);
    console.log("👥 [searchUsers] Results container:", resultsContainer ? "Found" : "NOT FOUND");
    console.log("👥 [searchUsers] Results body:", resultsBody ? "Found" : "NOT FOUND");
    
    if (!searchInput) {
        console.log("👥 [searchUsers] WARNING - Empty search input");
        alert('Please enter a search term');
        return;
    }
    
    console.log("👥 [searchUsers] Setting loading state in results table");
    resultsBody.innerHTML = `
        <tr>
            <td colspan="5" class="text-center py-3">
                <div class="spinner-border spinner-border-sm text-primary me-2" role="status"></div>
                Searching users...
            </td>
        </tr>
    `;
    
    resultsContainer.classList.remove('d-none');
    console.log("👥 [searchUsers] Results container made visible");
    
    console.log("👥 [searchUsers] Making API request to:", `${VIP_CONFIG.BASE_URL}${VIP_CONFIG.ENDPOINTS.GET_ALL_USERS}`);
    console.log("👥 [searchUsers] Request method: GET");
    console.log("👥 [searchUsers] Headers:", {
        'Authorization': `Bearer ${VIP_CONFIG.AUTH_TOKEN}`,
        'Content-Type': 'application/json'
    });
    
    fetch(`${VIP_CONFIG.BASE_URL}${VIP_CONFIG.ENDPOINTS.GET_ALL_USERS}`, {
        method: 'GET',
        headers: {
            'Authorization': `Bearer ${VIP_CONFIG.AUTH_TOKEN}`,
            'Content-Type': 'application/json'
        }
    })
    .then(response => {
        console.log("👥 [searchUsers] Fetch response received");
        console.log("👥 [searchUsers] Response status:", response.status);
        return response.json();
    })
    .then(data => {
        console.log("👥 [searchUsers] JSON response parsed successfully");
        console.log("👥 [searchUsers] Full response data:", data);
        console.log("👥 [searchUsers] Response status:", data.status);
        
        if (data.status === 'success') {
            console.log("✅ [searchUsers] SUCCESS - Users data loaded");
            const users = data.users || [];
            console.log("👥 [searchUsers] Total users received:", users.length);
            
            const filteredUsers = users.filter(user => 
                user.id.toString().includes(searchInput) ||
                (user.name && user.name.toLowerCase().includes(searchInput.toLowerCase())) ||
                (user.email && user.email.toLowerCase().includes(searchInput.toLowerCase()))
            );
            
            console.log("👥 [searchUsers] Filtered users count:", filteredUsers.length);
            console.log("👥 [searchUsers] Filtered users:", filteredUsers);
            displayUserSearchResults(filteredUsers);
        } else {
            console.log("❌ [searchUsers] ERROR - Server returned error status");
            console.log("❌ [searchUsers] Error message:", data.message);
            throw new Error(data.message || 'Failed to search users');
        }
    })
    .catch(error => {
        console.error('❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌');
        console.error('❌ [searchUsers] CRITICAL ERROR - Failed to search users');
        console.error('❌ [searchUsers] Error name:', error.name);
        console.error('❌ [searchUsers] Error message:', error.message);
        console.error('❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌');
        
        resultsBody.innerHTML = `
            <tr>
                <td colspan="5" class="text-center text-danger py-3">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    Search failed: ${error.message}
                </td>
            </tr>
        `;
    })
    .finally(() => {
        console.log("🔹 [searchUsers] Function execution completed");
        console.log("🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹");
    });
}

// Display user search results with MAX debugging
function displayUserSearchResults(users) {
    console.log("🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹");
    console.log("📊 [displayUserSearchResults] FUNCTION CALLED - Displaying user search results");
    console.log("🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹");
    
    const resultsBody = document.getElementById('userSearchResultsBody');
    console.log("📊 [displayUserSearchResults] Results body element:", resultsBody ? "Found" : "NOT FOUND");
    console.log("📊 [displayUserSearchResults] Users to display:", users);
    console.log("📊 [displayUserSearchResults] Number of users:", users.length);
    
    if (!users || users.length === 0) {
        console.log("📊 [displayUserSearchResults] No users to display - showing empty state");
        resultsBody.innerHTML = `
            <tr>
                <td colspan="5" class="text-center text-muted py-3">
                    <i class="fas fa-users-slash me-2"></i>No users found
                </td>
            </tr>
        `;
        console.log("📊 [displayUserSearchResults] Empty state displayed");
        return;
    }
    
    console.log("📊 [displayUserSearchResults] Generating HTML for", users.length, "users");
    
    let html = '';
    users.forEach((user, index) => {
        console.log(`📊 [displayUserSearchResults] Processing user ${index + 1}:`, user);
        
        html += `
            <tr>
                <td><strong>${user.id}</strong></td>
                <td>${user.name || '<span class="text-muted">No Name</span>'}</td>
                <td>${user.email}</td>
                <td>
                    <button class="btn btn-sm btn-outline-info" onclick="viewUserVips(${user.id}, '${(user.name || 'User').replace(/'/g, "\\'")}')">
                        <i class="fas fa-crown me-1"></i>View VIPs
                    </button>
                </td>
                <td>
                    <button class="btn btn-sm btn-primary" onclick="openAssignVipModal(${user.id}, '${(user.name || 'User').replace(/'/g, "\\'")}', '${user.email}')">
                        <i class="fas fa-gift me-1"></i>Assign VIP
                    </button>
                </td>
            </tr>
        `;
    });
    
    console.log("📊 [displayUserSearchResults] Generated HTML length:", html.length);
    console.log("📊 [displayUserSearchResults] Setting innerHTML on results body");
    
    resultsBody.innerHTML = html;
    
    console.log("✅ [displayUserSearchResults] User search results displayed successfully");
    console.log("🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹");
}

// Create VIP item with MAX debugging
function createVipItem() {
    console.log("🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹");
    console.log("➕ [createVipItem] FUNCTION CALLED - Creating new VIP item");
    console.log("🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹");
    
    const form = document.getElementById('createVipForm');
    const formData = new FormData(form);
    const createBtn = document.getElementById('createVipBtn');
    
    console.log("➕ [createVipItem] Form element:", form ? "Found" : "NOT FOUND");
    console.log("➕ [createVipItem] Create button:", createBtn ? "Found" : "NOT FOUND");
    
    console.log("➕ [createVipItem] FormData contents:");
    for (let [key, value] of formData.entries()) {
        if (key === 'image_file' || key === 'svga_file') {
            console.log(`➕ [createVipItem] - ${key}:`, value.name, `(File, size: ${value.size} bytes)`);
        } else {
            console.log(`➕ [createVipItem] - ${key}: ${value}`);
        }
    }
    
    // Validate required fields
    const requiredFields = ['item_name', 'category', 'price', 'duration_days'];
    console.log("➕ [createVipItem] Validating required fields:", requiredFields);
    
    for (let field of requiredFields) {
        const value = formData.get(field);
        console.log(`➕ [createVipItem] Field '${field}':`, value);
        if (!value) {
            console.log(`❌ [createVipItem] VALIDATION FAILED - Missing required field: ${field}`);
            alert(`Please fill in the ${field.replace('_', ' ')}`);
            return;
        }
    }
    
    console.log("✅ [createVipItem] All required fields validated successfully");
    
    // Show loading state
    console.log("➕ [createVipItem] Setting button to loading state");
    createBtn.disabled = true;
    createBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Creating...';
    
    console.log("➕ [createVipItem] Making API request to:", `${VIP_CONFIG.BASE_URL}${VIP_CONFIG.ENDPOINTS.VIP_MANAGEMENT}`);
    console.log("➕ [createVipItem] Request method: POST");
    console.log("➕ [createVipItem] Headers:", {
        'Authorization': `Bearer ${VIP_CONFIG.AUTH_TOKEN}`
    });
    
    fetch(`${VIP_CONFIG.BASE_URL}${VIP_CONFIG.ENDPOINTS.VIP_MANAGEMENT}`, {
        method: 'POST',
        headers: {
            'Authorization': `Bearer ${VIP_CONFIG.AUTH_TOKEN}`
        },
        body: formData
    })
    .then(response => {
        console.log("➕ [createVipItem] Fetch response received");
        console.log("➕ [createVipItem] Response status:", response.status);
        return response.json();
    })
    .then(data => {
        console.log("➕ [createVipItem] JSON response parsed successfully");
        console.log("➕ [createVipItem] Full response data:", data);
        console.log("➕ [createVipItem] Response status:", data.status);
        console.log("➕ [createVipItem] Response message:", data.message);
        
        if (data.status === 'success') {
            console.log("✅ [createVipItem] SUCCESS - VIP item created successfully");
            alert('VIP item created successfully!');
            
            // Close modal and refresh list
            const modal = bootstrap.Modal.getInstance(document.getElementById('createVipModal'));
            console.log("➕ [createVipItem] Modal instance:", modal ? "Found" : "NOT FOUND");
            if (modal) {
                modal.hide();
                console.log("➕ [createVipItem] Modal closed");
            }
            
            form.reset();
            console.log("➕ [createVipItem] Form reset");
            
            loadVipItems();
            console.log("➕ [createVipItem] VIP items list refreshed");
        } else {
            console.log("❌ [createVipItem] ERROR - Server returned error status");
            console.log("❌ [createVipItem] Error message:", data.message);
            throw new Error(data.message || 'Failed to create VIP item');
        }
    })
    .catch(error => {
        console.error('❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌');
        console.error('❌ [createVipItem] CRITICAL ERROR - Failed to create VIP item');
        console.error('❌ [createVipItem] Error name:', error.name);
        console.error('❌ [createVipItem] Error message:', error.message);
        console.error('❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌');
        alert('Failed to create VIP item: ' + error.message);
    })
    .finally(() => {
        // Reset button state
        console.log("➕ [createVipItem] Resetting button state");
        createBtn.disabled = false;
        createBtn.innerHTML = '<i class="fas fa-save me-2"></i>Create VIP Item';
        
        console.log("🔹 [createVipItem] Function execution completed");
        console.log("🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹");
    });
}

// Edit VIP item with MAX debugging
function editVipItem(vipId) {
    console.log("🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹");
    console.log("✏️ [editVipItem] FUNCTION CALLED - Editing VIP item ID:", vipId);
    console.log("🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹");
    
    console.log("✏️ [editVipItem] Looking for VIP item in currentVipItems:");
    const vipItem = currentVipItems.find(item => item.id === vipId);
    console.log("✏️ [editVipItem] Found VIP item:", vipItem);
    
    const formData = new FormData();
    formData.append('action', 'get_vip');
    formData.append('admin_id', <?php echo $user_id; ?>);
    formData.append('vip_item_id', vipId);
    
    console.log("✏️ [editVipItem] FormData contents for get_vip request:");
    for (let [key, value] of formData.entries()) {
        console.log(`✏️ [editVipItem] - ${key}: ${value}`);
    }
    
    console.log("✏️ [editVipItem] Making API request to:", `${VIP_CONFIG.BASE_URL}${VIP_CONFIG.ENDPOINTS.VIP_MANAGEMENT}`);
    console.log("✏️ [editVipItem] Request method: POST");
    console.log("✏️ [editVipItem] Headers:", {
        'Authorization': `Bearer ${VIP_CONFIG.AUTH_TOKEN}`
    });
    
    fetch(`${VIP_CONFIG.BASE_URL}${VIP_CONFIG.ENDPOINTS.VIP_MANAGEMENT}`, {
        method: 'POST',
        headers: {
            'Authorization': `Bearer ${VIP_CONFIG.AUTH_TOKEN}`
        },
        body: formData
    })
    .then(response => {
        console.log("✏️ [editVipItem] Fetch response received");
        console.log("✏️ [editVipItem] Response status:", response.status);
        return response.json();
    })
    .then(data => {
        console.log("✏️ [editVipItem] JSON response parsed successfully");
        console.log("✏️ [editVipItem] Full response data:", data);
        console.log("✏️ [editVipItem] Response status:", data.status);
        
        if (data.status === 'success') {
            console.log("✅ [editVipItem] SUCCESS - VIP item data loaded");
            console.log("✏️ [editVipItem] VIP item data:", data.data);
            populateEditForm(data.data);
            
            showBsModal('editVipModal');
            console.log("✏️ [editVipItem] Edit modal shown");
        } else {
            console.log("❌ [editVipItem] ERROR - Server returned error status");
            console.log("❌ [editVipItem] Error message:", data.message);
            throw new Error(data.message || 'Failed to load VIP item');
        }
    })
    .catch(error => {
        console.error('❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌');
        console.error('❌ [editVipItem] CRITICAL ERROR - Failed to load VIP item');
        console.error('❌ [editVipItem] Error name:', error.name);
        console.error('❌ [editVipItem] Error message:', error.message);
        console.error('❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌');
        alert('Failed to load VIP item: ' + error.message);
    })
    .finally(() => {
        console.log("🔹 [editVipItem] Function execution completed");
        console.log("🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹");
    });
}

// Populate edit form with VIP data with MAX debugging
function populateEditForm(vipData) {
    console.log("🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹");
    console.log("📝 [populateEditForm] FUNCTION CALLED - Populating edit form with VIP data");
    console.log("🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹");
    
    const form = document.getElementById('editVipForm');
    console.log("📝 [populateEditForm] Edit form element:", form ? "Found" : "NOT FOUND");
    console.log("📝 [populateEditForm] VIP data to populate:", vipData);
    
    document.getElementById('editVipItemId').value = vipData.id;
    console.log("📝 [populateEditForm] Set editVipItemId to:", vipData.id);
    
    // Clear existing form content and populate with new form
    console.log("📝 [populateEditForm] Generating new form HTML with VIP data");
    
    form.innerHTML = `
        <div class="row">
            <div class="col-md-6 mb-3">
                <label class="form-label">Item Name *</label>
                <input type="text" class="form-control" name="item_name" value="${vipData.item_name || ''}" required>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label">Category *</label>
                <select class="form-select" name="category" required>
                    <option value="">Select Category</option>
                    <option value="headwear" ${vipData.category === 'headwear' ? 'selected' : ''}>Headwear</option>
                    <option value="ride" ${vipData.category === 'ride' ? 'selected' : ''}>Ride</option>
                    <option value="unique_id" ${vipData.category === 'unique_id' ? 'selected' : ''}>Unique ID</option>
                    <option value="business_card" ${vipData.category === 'business_card' ? 'selected' : ''}>Business Card</option>
                    <option value="bubble" ${vipData.category === 'bubble' ? 'selected' : ''}>Bubble</option>
                    <option value="theme" ${vipData.category === 'theme' ? 'selected' : ''}>Theme</option>
                    <option value="room_headwear" ${vipData.category === 'room_headwear' ? 'selected' : ''}>Room Headwear</option>
                </select>
            </div>
        </div>
        
        <div class="row">
            <div class="col-md-6 mb-3">
                <label class="form-label">Price *</label>
                <input type="text" inputmode="decimal" class="form-control" name="price" value="${vipData.price || ''}" required>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label">Duration (Days) *</label>
                <input type="number" class="form-control" name="duration_days" value="${vipData.duration_days || ''}" min="1" required>
            </div>
        </div>
        
        <div class="row">
            <div class="col-md-6 mb-3">
                <label class="form-label">VIP Identity</label>
                <input type="text" class="form-control" name="vip_identity" value="${vipData.vip_identity || ''}">
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label">Exclusive Headwear</label>
                <input type="text" class="form-control" name="exclusive_headwear" value="${vipData.exclusive_headwear || ''}">
            </div>
        </div>
        
        <div class="row">
            <div class="col-md-6 mb-3">
                <label class="form-label">Exclusive Ride</label>
                <input type="text" class="form-control" name="exclusive_ride" value="${vipData.exclusive_ride || ''}">
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label">Mic Sound</label>
                <input type="text" class="form-control" name="mic_sound" value="${vipData.mic_sound || ''}">
            </div>
        </div>
        
        <div class="mb-3">
            <label class="form-label">Bubble Effect</label>
            <input type="text" class="form-control" name="bubble_effect" value="${vipData.bubble_effect || ''}">
        </div>
        
        <div class="mb-3">
            <label class="form-label">Description</label>
            <textarea class="form-control" name="description" rows="3">${vipData.description || ''}</textarea>
        </div>
        
        <div class="row">
            <div class="col-md-6 mb-3">
                <label class="form-label">Image File</label>
                <input type="file" class="form-control" name="image_file" accept=".jpg,.jpeg,.png,.gif">
                <small class="text-muted">Current: ${vipData.image_url || 'None'}</small>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label">SVGA File</label>
                <input type="file" class="form-control" name="svga_file" accept=".svga">
                <small class="text-muted">Current: ${vipData.svga_url || 'None'}</small>
            </div>
        </div>
        
        <input type="hidden" name="action" value="update_vip">
        <input type="hidden" name="admin_id" value="<?php echo $user_id; ?>">
        <input type="hidden" name="vip_item_id" id="editVipItemId" value="${vipData.id}">
    `;
    
    console.log("✅ [populateEditForm] Edit form populated successfully");
    console.log("🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹");
}

// Update VIP item with MAX debugging
function updateVipItem() {
    console.log("🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹");
    console.log("🔄 [updateVipItem] FUNCTION CALLED - Updating VIP item");
    console.log("🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹");
    
    const form = document.getElementById('editVipForm');
    const formData = new FormData(form);
    const updateBtn = document.getElementById('updateVipBtn');
    
    console.log("🔄 [updateVipItem] Form element:", form ? "Found" : "NOT FOUND");
    console.log("🔄 [updateVipItem] Update button:", updateBtn ? "Found" : "NOT FOUND");
    
    console.log("🔄 [updateVipItem] FormData contents:");
    for (let [key, value] of formData.entries()) {
        if (key === 'image_file' || key === 'svga_file') {
            console.log(`🔄 [updateVipItem] - ${key}:`, value.name, `(File, size: ${value.size} bytes)`);
        } else {
            console.log(`🔄 [updateVipItem] - ${key}: ${value}`);
        }
    }
    
    // Show loading state
    console.log("🔄 [updateVipItem] Setting button to loading state");
    updateBtn.disabled = true;
    updateBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Updating...';
    
    console.log("🔄 [updateVipItem] Making API request to:", `${VIP_CONFIG.BASE_URL}${VIP_CONFIG.ENDPOINTS.VIP_MANAGEMENT}`);
    console.log("🔄 [updateVipItem] Request method: POST");
    console.log("🔄 [updateVipItem] Headers:", {
        'Authorization': `Bearer ${VIP_CONFIG.AUTH_TOKEN}`
    });
    
    fetch(`${VIP_CONFIG.BASE_URL}${VIP_CONFIG.ENDPOINTS.VIP_MANAGEMENT}`, {
        method: 'POST',
        headers: {
            'Authorization': `Bearer ${VIP_CONFIG.AUTH_TOKEN}`
        },
        body: formData
    })
    .then(response => {
        console.log("🔄 [updateVipItem] Fetch response received");
        console.log("🔄 [updateVipItem] Response status:", response.status);
        return response.json();
    })
    .then(data => {
        console.log("🔄 [updateVipItem] JSON response parsed successfully");
        console.log("🔄 [updateVipItem] Full response data:", data);
        console.log("🔄 [updateVipItem] Response status:", data.status);
        console.log("🔄 [updateVipItem] Response message:", data.message);
        
        if (data.status === 'success') {
            console.log("✅ [updateVipItem] SUCCESS - VIP item updated successfully");
            alert('VIP item updated successfully!');
            
            // Close modal and refresh list
            try {
                var el = document.getElementById('editVipModal');
                if (window.bootstrap && bootstrap.Modal && el) {
                    var modal = bootstrap.Modal.getInstance(el) || bootstrap.Modal.getOrCreateInstance(el);
                    if (modal) modal.hide();
                } else if (window.jQuery) {
                    jQuery('#editVipModal').modal('hide');
                }
            } catch (eHide) {}
            
            loadVipItems();
            console.log("🔄 [updateVipItem] VIP items list refreshed");
        } else {
            console.log("❌ [updateVipItem] ERROR - Server returned error status");
            console.log("❌ [updateVipItem] Error message:", data.message);
            throw new Error(data.message || 'Failed to update VIP item');
        }
    })
    .catch(error => {
        console.error('❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌');
        console.error('❌ [updateVipItem] CRITICAL ERROR - Failed to update VIP item');
        console.error('❌ [updateVipItem] Error name:', error.name);
        console.error('❌ [updateVipItem] Error message:', error.message);
        console.error('❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌');
        alert('Failed to update VIP item: ' + error.message);
    })
    .finally(() => {
        // Reset button state
        console.log("🔄 [updateVipItem] Resetting button state");
        updateBtn.disabled = false;
        updateBtn.innerHTML = '<i class="fas fa-save me-2"></i>Update VIP Item';
        
        console.log("🔹 [updateVipItem] Function execution completed");
        console.log("🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹");
    });
}

// Delete VIP item with MAX debugging
function deleteVipItem(vipId) {
    console.log("🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹");
    console.log("🗑️ [deleteVipItem] FUNCTION CALLED - Deleting VIP item ID:", vipId);
    console.log("🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹");
    
    if (!confirm('Are you sure you want to delete this VIP item? This action cannot be undone.')) {
        console.log("🗑️ [deleteVipItem] User cancelled deletion");
        return;
    }
    
    console.log("🗑️ [deleteVipItem] User confirmed deletion");
    debugCounter.deleteVip++;
    console.log("🗑️ [deleteVipItem] deleteVipItem call count:", debugCounter.deleteVip);
    
    const formData = new FormData();
    formData.append('action', 'delete_vip');
    formData.append('admin_id', <?php echo $user_id; ?>);
    formData.append('vip_item_id', vipId);
    
    console.log("🗑️ [deleteVipItem] FormData contents:");
    for (let [key, value] of formData.entries()) {
        console.log(`🗑️ [deleteVipItem] - ${key}: ${value}`);
    }
    
    console.log("🗑️ [deleteVipItem] Making API request to:", `${VIP_CONFIG.BASE_URL}${VIP_CONFIG.ENDPOINTS.VIP_MANAGEMENT}`);
    console.log("🗑️ [deleteVipItem] Request method: POST");
    console.log("🗑️ [deleteVipItem] Headers:", {
        'Authorization': `Bearer ${VIP_CONFIG.AUTH_TOKEN}`
    });
    
    fetch(`${VIP_CONFIG.BASE_URL}${VIP_CONFIG.ENDPOINTS.VIP_MANAGEMENT}`, {
        method: 'POST',
        headers: {
            'Authorization': `Bearer ${VIP_CONFIG.AUTH_TOKEN}`
        },
        body: formData
    })
    .then(response => {
        console.log("🗑️ [deleteVipItem] Fetch response received");
        console.log("🗑️ [deleteVipItem] Response status:", response.status);
        return response.json();
    })
    .then(data => {
        console.log("🗑️ [deleteVipItem] JSON response parsed successfully");
        console.log("🗑️ [deleteVipItem] Full response data:", data);
        console.log("🗑️ [deleteVipItem] Response status:", data.status);
        console.log("🗑️ [deleteVipItem] Response message:", data.message);
        
        if (data.status === 'success') {
            console.log("✅ [deleteVipItem] SUCCESS - VIP item deleted successfully");
            alert('VIP item deleted successfully!');
            loadVipItems();
            console.log("🗑️ [deleteVipItem] VIP items list refreshed");
        } else {
            console.log("❌ [deleteVipItem] ERROR - Server returned error status");
            console.log("❌ [deleteVipItem] Error message:", data.message);
            throw new Error(data.message || 'Failed to delete VIP item');
        }
    })
    .catch(error => {
        console.error('❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌');
        console.error('❌ [deleteVipItem] CRITICAL ERROR - Failed to delete VIP item');
        console.error('❌ [deleteVipItem] Error name:', error.name);
        console.error('❌ [deleteVipItem] Error message:', error.message);
        console.error('❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌');
        alert('Failed to delete VIP item: ' + error.message);
    })
    .finally(() => {
        console.log("🔹 [deleteVipItem] Function execution completed");
        console.log("🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹");
    });
}

// Preview VIP item with MAX debugging
function previewVipItem(vipId) {
    console.log("🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹");
    console.log("👁️ [previewVipItem] FUNCTION CALLED - Previewing VIP item ID:", vipId);
    console.log("🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹");
    
    const vipItem = currentVipItems.find(item => item.id === vipId);
    console.log("👁️ [previewVipItem] Found VIP item:", vipItem);
    
    if (!vipItem) {
        console.log("❌ [previewVipItem] ERROR - VIP item not found in currentVipItems");
        return;
    }
    
    const modalTitle = document.getElementById('vipPreviewTitle');
    const modalContent = document.getElementById('vipPreviewContent');
    
    console.log("👁️ [previewVipItem] Modal title element:", modalTitle ? "Found" : "NOT FOUND");
    console.log("👁️ [previewVipItem] Modal content element:", modalContent ? "Found" : "NOT FOUND");
    
    modalTitle.textContent = `VIP Preview: ${vipItem.item_name}`;
    console.log("👁️ [previewVipItem] Modal title set to:", modalTitle.textContent);
    
    console.log("👁️ [previewVipItem] Generating preview content HTML");
    modalContent.innerHTML = `
        <div class="row">
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header">
                        <h6 class="mb-0">Item Details</h6>
                    </div>
                    <div class="card-body">
                        <table class="table table-sm">
                            <tr>
                                <th>ID:</th>
                                <td>${vipItem.id}</td>
                            </tr>
                            <tr>
                                <th>Name:</th>
                                <td>${vipItem.item_name}</td>
                            </tr>
                            <tr>
                                <th>Category:</th>
                                <td><span class="badge bg-primary">${vipItem.category}</span></td>
                            </tr>
                            <tr>
                                <th>Price:</th>
                                <td class="text-success fw-bold">${vipItem.price}</td>
                            </tr>
                            <tr>
                                <th>Duration:</th>
                                <td>${vipItem.duration_days} days</td>
                            </tr>
                            <tr>
                                <th>Status:</th>
                                <td>
                                    ${vipItem.status === 'active' ? 
                                        '<span class="badge bg-success">Active</span>' : 
                                        '<span class="badge bg-secondary">Inactive</span>'}
                                </td>
                            </tr>
                        </table>
                    </div>
                </div>
                
                ${vipItem.description ? `
                <div class="card mt-3">
                    <div class="card-header">
                        <h6 class="mb-0">Description</h6>
                    </div>
                    <div class="card-body">
                        <p class="mb-0">${vipItem.description}</p>
                    </div>
                </div>
                ` : ''}
            </div>
            
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header">
                        <h6 class="mb-0">Media Preview</h6>
                    </div>
                    <div class="card-body text-center">
                        ${vipItem.image_url ? `
                            <img src="${VIP_CONFIG.BASE_URL}/${vipItem.image_url}" 
                                 class="img-fluid rounded mb-3" 
                                 style="max-height: 200px; object-fit: contain;">
                        ` : `
                            <div class="bg-light rounded d-flex align-items-center justify-content-center mb-3" 
                                 style="height: 200px;">
                                <i class="fas fa-gem fa-3x text-muted"></i>
                            </div>
                            <p class="text-muted">No image available</p>
                        `}
                        
                        ${vipItem.svga_url ? `
                            <div class="mt-3">
                                <small class="text-muted">SVGA Animation File Available</small>
                            </div>
                        ` : ''}
                    </div>
                </div>
                
                <div class="card mt-3">
                    <div class="card-header">
                        <h6 class="mb-0">VIP Features</h6>
                    </div>
                    <div class="card-body">
                        <div class="row small">
                            ${vipItem.vip_identity ? `
                                <div class="col-6 mb-2">
                                    <strong>VIP Identity:</strong><br>
                                    <span class="text-muted">${vipItem.vip_identity}</span>
                                </div>
                            ` : ''}
                            ${vipItem.exclusive_headwear ? `
                                <div class="col-6 mb-2">
                                    <strong>Exclusive Headwear:</strong><br>
                                    <span class="text-muted">${vipItem.exclusive_headwear}</span>
                                </div>
                            ` : ''}
                            ${vipItem.exclusive_ride ? `
                                <div class="col-6 mb-2">
                                    <strong>Exclusive Ride:</strong><br>
                                    <span class="text-muted">${vipItem.exclusive_ride}</span>
                                </div>
                            ` : ''}
                            ${vipItem.mic_sound ? `
                                <div class="col-6 mb-2">
                                    <strong>Mic Sound:</strong><br>
                                    <span class="text-muted">${vipItem.mic_sound}</span>
                                </div>
                            ` : ''}
                            ${vipItem.bubble_effect ? `
                                <div class="col-6 mb-2">
                                    <strong>Bubble Effect:</strong><br>
                                    <span class="text-muted">${vipItem.bubble_effect}</span>
                                </div>
                            ` : ''}
                        </div>
                    </div>
                </div>
            </div>
        </div>
    `;
    
    console.log("👁️ [previewVipItem] Preview content generated and set");
    
    showBsModal('vipPreviewModal');
    console.log("👁️ [previewVipItem] Preview modal shown");
    
    console.log("✅ [previewVipItem] VIP item preview displayed successfully");
    console.log("🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹");
}

// Open assign VIP modal with MAX debugging
function openAssignVipModal(userId, userName, userEmail) {
    console.log("🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹");
    console.log("🎁 [openAssignVipModal] FUNCTION CALLED - Opening assign VIP modal");
    console.log("🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹");
    
    currentUserForAssignment = { id: userId, name: userName, email: userEmail };
    console.log("🎁 [openAssignVipModal] currentUserForAssignment set to:", currentUserForAssignment);
    
    const userInfo = document.getElementById('assignUserInfo');
    const vipSelect = document.getElementById('assignVipItemSelect');
    const resultDiv = document.getElementById('assignVipResult');
    
    console.log("🎁 [openAssignVipModal] User info element:", userInfo ? "Found" : "NOT FOUND");
    console.log("🎁 [openAssignVipModal] VIP select element:", vipSelect ? "Found" : "NOT FOUND");
    console.log("🎁 [openAssignVipModal] Result div element:", resultDiv ? "Found" : "NOT FOUND");
    
    userInfo.innerHTML = `
        <strong>User:</strong> ${userName} (ID: ${userId})<br>
        <strong>Email:</strong> ${userEmail}
    `;
    console.log("🎁 [openAssignVipModal] User info populated");
    
    // Populate VIP items dropdown
    console.log("🎁 [openAssignVipModal] Populating VIP items dropdown");
    console.log("🎁 [openAssignVipModal] currentVipItems count:", currentVipItems.length);
    console.log("🎁 [openAssignVipModal] currentVipItems:", currentVipItems);
    
    vipSelect.innerHTML = '<option value="">Select VIP Item</option>';
    let activeItemsCount = 0;
    
    currentVipItems.forEach(item => {
        if (item.status === 'active') {
            activeItemsCount++;
            vipSelect.innerHTML += `
                <option value="${item.id}">
                    ${item.item_name} (${item.category}) - ${item.price} - ${item.duration_days} days
                </option>
            `;
        }
    });
    
    console.log(`🎁 [openAssignVipModal] Added ${activeItemsCount} active VIP items to dropdown`);
    
    // Clear previous results
    resultDiv.className = 'alert d-none';
    resultDiv.innerHTML = '';
    document.getElementById('assignNotes').value = '';
    console.log("🎁 [openAssignVipModal] Previous results cleared");
    
    showBsModal('assignVipModal');
    console.log("🎁 [openAssignVipModal] Assign modal shown");
    
    console.log("✅ [openAssignVipModal] Assign VIP modal opened successfully");
    console.log("🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹");
}

// Assign VIP to user with MAX debugging
function assignVipToUser() {
    console.log("🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹");
    console.log("🎁 [assignVipToUser] FUNCTION CALLED - Assigning VIP to user");
    console.log("🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹");
    
    const vipItemId = document.getElementById('assignVipItemSelect').value;
    const notes = document.getElementById('assignNotes').value;
    const resultDiv = document.getElementById('assignVipResult');
    const assignBtn = document.getElementById('assignVipBtn');
    
    console.log("🎁 [assignVipToUser] VIP Item ID selected:", vipItemId);
    console.log("🎁 [assignVipToUser] Notes:", notes);
    console.log("🎁 [assignVipToUser] Result div:", resultDiv ? "Found" : "NOT FOUND");
    console.log("🎁 [assignVipToUser] Assign button:", assignBtn ? "Found" : "NOT FOUND");
    console.log("🎁 [assignVipToUser] currentUserForAssignment:", currentUserForAssignment);
    
    if (!vipItemId) {
        console.log("❌ [assignVipToUser] VALIDATION FAILED - No VIP item selected");
        alert('Please select a VIP item');
        return;
    }
    
    if (!currentUserForAssignment) {
        console.log("❌ [assignVipToUser] VALIDATION FAILED - No user selected");
        alert('No user selected');
        return;
    }
    
    console.log("🎁 [assignVipToUser] Assignment details:", {
        userId: currentUserForAssignment.id,
        userName: currentUserForAssignment.name,
        userEmail: currentUserForAssignment.email,
        vipItemId: vipItemId,
        notes: notes
    });
    
    // Show loading state
    console.log("🎁 [assignVipToUser] Setting button to loading state");
    assignBtn.disabled = true;
    assignBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Assigning...';
    
    const formData = new FormData();
    formData.append('action', 'assign_vip');
    formData.append('admin_id', <?php echo $user_id; ?>);
    formData.append('vip_item_id', vipItemId);
    formData.append('user_id', currentUserForAssignment.id);
    formData.append('username', currentUserForAssignment.name);
    formData.append('notes', notes);
    
    console.log("🎁 [assignVipToUser] FormData contents:");
    for (let [key, value] of formData.entries()) {
        console.log(`🎁 [assignVipToUser] - ${key}: ${value}`);
    }
    
    console.log("🎁 [assignVipToUser] Making API request to:", `${VIP_CONFIG.BASE_URL}${VIP_CONFIG.ENDPOINTS.VIP_MANAGEMENT}`);
    console.log("🎁 [assignVipToUser] Request method: POST");
    console.log("🎁 [assignVipToUser] Headers:", {
        'Authorization': `Bearer ${VIP_CONFIG.AUTH_TOKEN}`
    });
    
    fetch(`${VIP_CONFIG.BASE_URL}${VIP_CONFIG.ENDPOINTS.VIP_MANAGEMENT}`, {
        method: 'POST',
        headers: {
            'Authorization': `Bearer ${VIP_CONFIG.AUTH_TOKEN}`
        },
        body: formData
    })
    .then(response => {
        console.log("🎁 [assignVipToUser] Fetch response received");
        console.log("🎁 [assignVipToUser] Response status:", response.status);
        return response.json();
    })
    .then(data => {
        console.log("🎁 [assignVipToUser] JSON response parsed successfully");
        console.log("🎁 [assignVipToUser] Full response data:", data);
        console.log("🎁 [assignVipToUser] Response status:", data.status);
        console.log("🎁 [assignVipToUser] Response message:", data.message);
        
        if (data.status === 'success') {
            console.log("✅ [assignVipToUser] SUCCESS - VIP assigned successfully");
            console.log("🎁 [assignVipToUser] Assignment details:", data.data);
            
            resultDiv.className = 'alert alert-success';
            resultDiv.innerHTML = `
                <i class="fas fa-check-circle me-2"></i>
                VIP assigned successfully!<br>
                <small class="text-muted">
                    Expires: ${new Date(data.data.expires_at).toLocaleString()}
                </small>
            `;
            console.log("🎁 [assignVipToUser] Success result displayed");
            
            // Clear form after successful assignment
            setTimeout(() => {
                const modal = bootstrap.Modal.getInstance(document.getElementById('assignVipModal'));
                console.log("🎁 [assignVipToUser] Modal instance for closing:", modal ? "Found" : "NOT FOUND");
                if (modal) {
                    modal.hide();
                    console.log("🎁 [assignVipToUser] Modal closed after successful assignment");
                }
            }, 2000);
        } else {
            console.log("❌ [assignVipToUser] ERROR - Server returned error status");
            console.log("❌ [assignVipToUser] Error message:", data.message);
            throw new Error(data.message || 'Failed to assign VIP');
        }
    })
    .catch(error => {
        console.error('❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌');
        console.error('❌ [assignVipToUser] CRITICAL ERROR - Failed to assign VIP');
        console.error('❌ [assignVipToUser] Error name:', error.name);
        console.error('❌ [assignVipToUser] Error message:', error.message);
        console.error('❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌');
        
        resultDiv.className = 'alert alert-danger';
        resultDiv.innerHTML = `
            <i class="fas fa-exclamation-triangle me-2"></i>
            Failed to assign VIP: ${error.message}
        `;
        console.log("🎁 [assignVipToUser] Error result displayed");
    })
    .finally(() => {
        // Reset button state
        console.log("🎁 [assignVipToUser] Resetting button state");
        assignBtn.disabled = false;
        assignBtn.innerHTML = '<i class="fas fa-gift me-2"></i>Assign VIP';
        
        console.log("🔹 [assignVipToUser] Function execution completed");
        console.log("🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹");
    });
}

// View user VIPs with MAX debugging
function viewUserVips(userId, userName) {
    console.log("🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹");
    console.log("👑 [viewUserVips] FUNCTION CALLED - Viewing VIPs for user");
    console.log("🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹");
    
    console.log("👑 [viewUserVips] User ID:", userId);
    console.log("👑 [viewUserVips] User Name:", userName);
    
    const formData = new FormData();
    formData.append('action', 'get_user_vips');
    formData.append('admin_id', <?php echo $user_id; ?>);
    formData.append('user_id', userId);
    
    console.log("👑 [viewUserVips] FormData contents:");
    for (let [key, value] of formData.entries()) {
        console.log(`👑 [viewUserVips] - ${key}: ${value}`);
    }
    
    console.log("👑 [viewUserVips] Making API request to:", `${VIP_CONFIG.BASE_URL}${VIP_CONFIG.ENDPOINTS.VIP_MANAGEMENT}`);
    console.log("👑 [viewUserVips] Request method: POST");
    console.log("👑 [viewUserVips] Headers:", {
        'Authorization': `Bearer ${VIP_CONFIG.AUTH_TOKEN}`
    });
    
    fetch(`${VIP_CONFIG.BASE_URL}${VIP_CONFIG.ENDPOINTS.VIP_MANAGEMENT}`, {
        method: 'POST',
        headers: {
            'Authorization': `Bearer ${VIP_CONFIG.AUTH_TOKEN}`
        },
        body: formData
    })
    .then(response => {
        console.log("👑 [viewUserVips] Fetch response received");
        console.log("👑 [viewUserVips] Response status:", response.status);
        return response.json();
    })
    .then(data => {
        console.log("👑 [viewUserVips] JSON response parsed successfully");
        console.log("👑 [viewUserVips] Full response data:", data);
        console.log("👑 [viewUserVips] Response status:", data.status);
        
        if (data.status === 'success') {
            console.log("✅ [viewUserVips] SUCCESS - User VIPs data loaded");
            console.log("👑 [viewUserVips] User VIPs data:", data.data);
            displayUserVips(data.data, userName);
        } else {
            console.log("❌ [viewUserVips] ERROR - Server returned error status");
            console.log("❌ [viewUserVips] Error message:", data.message);
            throw new Error(data.message || 'Failed to load user VIPs');
        }
    })
    .catch(error => {
        console.error('❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌');
        console.error('❌ [viewUserVips] CRITICAL ERROR - Failed to load user VIPs');
        console.error('❌ [viewUserVips] Error name:', error.name);
        console.error('❌ [viewUserVips] Error message:', error.message);
        console.error('❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌❌');
        alert('Failed to load user VIPs: ' + error.message);
    })
    .finally(() => {
        console.log("🔹 [viewUserVips] Function execution completed");
        console.log("🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹");
    });
}

// Display user VIPs with MAX debugging
function displayUserVips(userData, userName) {
    console.log("🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹");
    console.log("📊 [displayUserVips] FUNCTION CALLED - Displaying user VIP assignments");
    console.log("🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹");
    
    const infoDiv = document.getElementById('userVipsInfo');
    const tableBody = document.getElementById('userVipsTableBody');
    
    console.log("📊 [displayUserVips] Info div element:", infoDiv ? "Found" : "NOT FOUND");
    console.log("📊 [displayUserVips] Table body element:", tableBody ? "Found" : "NOT FOUND");
    console.log("📊 [displayUserVips] User data:", userData);
    console.log("📊 [displayUserVips] User name:", userName);
    
    infoDiv.innerHTML = `
        <strong>User:</strong> ${userName}<br>
        <strong>Total VIP Assignments:</strong> ${userData.total_vips}
    `;
    console.log("📊 [displayUserVips] User info populated");
    
    if (!userData.vip_assignments || userData.vip_assignments.length === 0) {
        console.log("📊 [displayUserVips] No VIP assignments found - showing empty state");
        tableBody.innerHTML = `
            <tr>
                <td colspan="5" class="text-center text-muted py-3">
                    <i class="fas fa-crown me-2"></i>No VIP assignments found
                </td>
            </tr>
        `;
        console.log("📊 [displayUserVips] Empty state displayed");
    } else {
        console.log("📊 [displayUserVips] Generating HTML for", userData.vip_assignments.length, "VIP assignments");
        
        let html = '';
        userData.vip_assignments.forEach((assignment, index) => {
            console.log(`📊 [displayUserVips] Processing assignment ${index + 1}:`, assignment);
            
            const assignedDate = assignment.assigned_at ? 
                new Date(assignment.assigned_at).toLocaleDateString() : 'N/A';
            const expiresDate = assignment.expires_at ? 
                new Date(assignment.expires_at).toLocaleDateString() : 'N/A';
            
            const statusBadge = assignment.assignment_status === 'active' ? 
                '<span class="badge bg-success">Active</span>' : 
                assignment.assignment_status === 'expired' ? 
                '<span class="badge bg-danger">Expired</span>' : 
                '<span class="badge bg-secondary">Inactive</span>';
            
            html += `
                <tr>
                    <td>
                        <strong>${assignment.item_name}</strong><br>
                        <small class="text-muted">${assignment.category}</small>
                    </td>
                    <td><small>${assignedDate}</small></td>
                    <td><small>${expiresDate}</small></td>
                    <td>${statusBadge}</td>
                </tr>
            `;
        });
        
        console.log("📊 [displayUserVips] Generated HTML length:", html.length);
        console.log("📊 [displayUserVips] Setting innerHTML on table body");
        tableBody.innerHTML = html;
    }
    
    showBsModal('userVipsModal');
    console.log("📊 [displayUserVips] User VIPs modal shown");
    
    console.log("✅ [displayUserVips] User VIP assignments displayed successfully");
    console.log("🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹");
}

console.log("🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹");
console.log("✅ [VIP Management] MAX DEBUG UI loaded successfully!");
console.log("🔹 [DEBUG] Function call counters:", debugCounter);
console.log("🔹 [DEBUG] Current VIP items count:", currentVipItems.length);
console.log("🔹 [DEBUG] Current user for assignment:", currentUserForAssignment);
console.log("🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹🔹");
</script>

<?php
foot();
?>
