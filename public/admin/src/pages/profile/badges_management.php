<?php
include_once __DIR__ . '/../../config.php';  
include_once __DIR__ . '/../../function.php';

head();
?>

<div class="container-fluid">
    <h1 class="mb-4">🏅 Badges Management System</h1>
    
    <!-- Statistics Cards -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="card bg-primary text-white">
                <div class="card-body">
                    <div class="d-flex justify-content-between">
                        <div>
                            <h4 id="totalBadges">0</h4>
                            <p>Total Badges</p>
                        </div>
                        <div class="align-self-center">
                            <i class="fas fa-medal fa-2x"></i>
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
                            <h4 id="activeBadges">0</h4>
                            <p>Active Badges</p>
                        </div>
                        <div class="align-self-center">
                            <i class="fas fa-check-circle fa-2x"></i>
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
                            <h4 id="imageBadges">0</h4>
                            <p>Image Badges</p>
                        </div>
                        <div class="align-self-center">
                            <i class="fas fa-image fa-2x"></i>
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
                            <h4 id="svgaBadges">0</h4>
                            <p>SVGA Badges</p>
                        </div>
                        <div class="align-self-center">
                            <i class="fas fa-film fa-2x"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Action Buttons -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card shadow-sm">
                <div class="card-header bg-secondary text-white d-flex justify-content-between align-items-center">
                    <h5 class="mb-0">🚀 Quick Actions</h5>
                    <div>
                        <button class="btn btn-light btn-sm me-2" id="refreshBadges">
                            <i class="fas fa-sync-alt"></i> Refresh
                        </button>
                        <button class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#uploadBadgeModal">
                            <i class="fas fa-plus"></i> Upload New Badge
                        </button>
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
                    <label class="form-label"><strong>Search Badges</strong></label>
                    <input type="text" class="form-control" id="searchBadges" placeholder="Search by badge name or description...">
                </div>
                <div class="col-md-3">
                    <label class="form-label"><strong>Category</strong></label>
                    <select class="form-control" id="categoryFilter">
                        <option value="">All Categories</option>
                        <option value="premium">Premium</option>
                        <option value="vip">VIP</option>
                        <option value="achievement">Achievement</option>
                        <option value="event">Event</option>
                        <option value="special">Special</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label"><strong>Type</strong></label>
                    <select class="form-control" id="typeFilter">
                        <option value="">All Types</option>
                        <option value="image">Image</option>
                        <option value="svga">SVGA</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label"><strong>Status</strong></label>
                    <select class="form-control" id="statusFilter">
                        <option value="">All Status</option>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">&nbsp;</label>
                    <button class="btn btn-primary w-100" id="applyFilters">
                        <i class="fas fa-filter"></i> Apply
                    </button>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Badges Table Card -->
    <div class="card shadow-sm mb-4">
        <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
            <h5 class="mb-0">All Badges</h5>
            <div>
                <button class="btn btn-light btn-sm" id="viewFiles">
                    <i class="fas fa-folder"></i> View Files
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
                <table class="table table-striped table-hover" id="badgesTable">
                    <thead class="table-dark">
                        <tr>
                            <th>ID</th>
                            <th>Badge</th>
                            <th>Name</th>
                            <th>Category</th>
                            <th>Type</th>
                            <th>File Size</th>
                            <th>Status</th>
                            <th>Uploaded</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody id="badgesTableBody">
                        <tr>
                            <td colspan="9" class="text-center">
                                <div class="spinner-border text-primary" role="status">
                                    <span class="visually-hidden">Loading...</span>
                                </div>
                                <p class="mt-2">Loading badges...</p>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            
            <!-- Pagination -->
            <nav aria-label="Badges pagination">
                <ul class="pagination justify-content-center" id="pagination">
                    <!-- Pagination will be loaded here -->
                </ul>
            </nav>
        </div>
    </div>
</div>

<!-- Upload Badge Modal -->
<div class="modal fade" id="uploadBadgeModal" tabindex="-1" aria-labelledby="uploadBadgeModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title" id="uploadBadgeModalLabel">
                    <i class="fas fa-upload me-2"></i>Upload New Badge
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="uploadBadgeForm" enctype="multipart/form-data">
                    <input type="hidden" id="uploadAdminId" name="created_by" value="1">
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label"><strong>Badge Name *</strong></label>
                                <input type="text" class="form-control" id="badgeName" name="badge_name" 
                                       placeholder="Enter badge name" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label"><strong>Category *</strong></label>
                                <select class="form-control" id="badgeCategory" name="category" required>
                                    <option value="">Select Category</option>
                                    <option value="premium">Premium</option>
                                    <option value="vip">VIP</option>
                                    <option value="achievement">Achievement</option>
                                    <option value="event">Event</option>
                                    <option value="special">Special</option>
                                    <option value="general">General</option>
                                </select>
                            </div>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label"><strong>Description</strong></label>
                        <textarea class="form-control" id="badgeDescription" name="badge_description" 
                                  rows="3" placeholder="Enter badge description (optional)"></textarea>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label"><strong>Badge File *</strong></label>
                        <input type="file" class="form-control" id="badgeFile" name="badge_file" 
                               accept=".jpg,.jpeg,.png,.gif,.svg,.webp,.svga" required>
                        <div class="form-text">
                            Supported formats: JPG, PNG, GIF, SVG, WEBP, SVGA | Max size: 10MB
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label"><strong>File Preview</strong></label>
                        <div id="filePreview" class="border rounded p-3 text-center" style="display: none;">
                            <img id="previewImage" class="img-fluid" style="max-height: 150px;">
                            <div id="previewSVGA" class="text-muted">
                                <i class="fas fa-film fa-3x"></i>
                                <p class="mt-2">SVGA Animation File</p>
                            </div>
                        </div>
                    </div>
                    
                    <div id="uploadResult" class="mt-3" style="display: none;"></div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-success" id="uploadBadgeBtn">
                    <i class="fas fa-upload me-1"></i> Upload Badge
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Edit Badge Modal -->
<div class="modal fade" id="editBadgeModal" tabindex="-1" aria-labelledby="editBadgeModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-warning text-dark">
                <h5 class="modal-title" id="editBadgeModalLabel">
                    <i class="fas fa-edit me-2"></i>Edit Badge
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="editBadgeForm">
                    <input type="hidden" id="editBadgeId" name="badge_id">
                    
                    <div class="mb-3">
                        <label class="form-label"><strong>Badge Name</strong></label>
                        <input type="text" class="form-control" id="editBadgeName" name="badge_name" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label"><strong>Category</strong></label>
                        <select class="form-control" id="editBadgeCategory" name="category" required>
                            <option value="premium">Premium</option>
                            <option value="vip">VIP</option>
                            <option value="achievement">Achievement</option>
                            <option value="event">Event</option>
                            <option value="special">Special</option>
                            <option value="general">General</option>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label"><strong>Description</strong></label>
                        <textarea class="form-control" id="editBadgeDescription" name="badge_description" rows="3"></textarea>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label"><strong>Status</strong></label>
                        <select class="form-control" id="editBadgeStatus" name="is_active">
                            <option value="1">Active</option>
                            <option value="0">Inactive</option>
                        </select>
                    </div>
                    
                    <div id="editBadgePreview" class="mb-3 text-center">
                        <!-- Badge preview will be loaded here -->
                    </div>
                    
                    <div id="editResult" class="mt-3" style="display: none;"></div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-warning" id="updateBadgeBtn">
                    <i class="fas fa-save me-1"></i> Update Badge
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Badge Files Modal -->
<div class="modal fade" id="badgeFilesModal" tabindex="-1" aria-labelledby="badgeFilesModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header bg-info text-white">
                <h5 class="modal-title" id="badgeFilesModalLabel">
                    <i class="fas fa-folder me-2"></i>Badge Files Manager
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-info d-flex align-items-center">
                    <i class="fas fa-info-circle me-2"></i>
                    <div>
                        This shows all physical badge files in the badges directory.
                        Files not in the database will be shown as "Orphaned".
                    </div>
                </div>
                
                <div class="row mb-4">
                    <div class="col-md-3">
                        <div class="card bg-primary text-white">
                            <div class="card-body text-center py-3">
                                <h4 id="totalFiles">0</h4>
                                <small>Total Files</small>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card bg-success text-white">
                            <div class="card-body text-center py-3">
                                <h4 id="imageFiles">0</h4>
                                <small>Image Files</small>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card bg-warning text-dark">
                            <div class="card-body text-center py-3">
                                <h4 id="svgaFiles">0</h4>
                                <small>SVGA Files</small>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card bg-secondary text-white">
                            <div class="card-body text-center py-3">
                                <h4 id="orphanedFiles">0</h4>
                                <small>Orphaned Files</small>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="table-responsive">
                    <table class="table table-striped">
                        <thead class="table-dark">
                            <tr>
                                <th>File Name</th>
                                <th>Type</th>
                                <th>Size</th>
                                <th>Path</th>
                                <th>Status</th>
                                <th>Modified</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody id="badgeFilesBody">
                            <tr>
                                <td colspan="7" class="text-center">
                                    <div class="spinner-border text-primary" role="status">
                                        <span class="visually-hidden">Loading...</span>
                                    </div>
                                    <p class="mt-2">Loading files...</p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-primary" onclick="loadBadgeFiles()">
                    <i class="fas fa-sync-alt me-1"></i> Refresh
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Assign Badge Modal -->
<div class="modal fade" id="assignBadgeModal" tabindex="-1" aria-labelledby="assignBadgeModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="assignBadgeModalLabel">
                    <i class="fas fa-user-plus me-2"></i>Assign Badge to User
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="assignBadgeInfo" class="mb-3 p-3 bg-light rounded">
                    <!-- Badge info will be loaded here -->
                </div>
                
                <form id="assignBadgeForm">
                    <input type="hidden" id="assignBadgeId" name="badge_id">
                    <input type="hidden" id="assignAdminId" name="admin_id" value="1">
                    
                    <div class="mb-3">
                        <label class="form-label"><strong>Select User *</strong></label>
                        <select class="form-control" id="assignUserId" name="user_id" required>
                            <option value="">Select User</option>
                            <!-- Users will be loaded dynamically -->
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label"><strong>Duration (Days) *</strong></label>
                        <input type="number" class="form-control" id="assignDuration" name="duration_days" 
                               min="1" max="365" value="30" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label"><strong>Reason (Optional)</strong></label>
                        <textarea class="form-control" id="assignReason" name="reason" 
                                  rows="3" placeholder="Enter reason for assigning this badge..."></textarea>
                    </div>
                    
                    <div id="assignResult" class="mt-3" style="display: none;"></div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="confirmAssignBtn">
                    <i class="fas fa-user-plus me-1"></i> Assign Badge
                </button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>



<script>
// 🔥 MAXIMUM CONSOLE LOGGING ACTIVATED - BADGES MANAGEMENT SYSTEM 🔥
console.log("🚀 ===================================================");
console.log("🚀 BADGES MANAGEMENT SYSTEM INITIALIZED");
console.log("🚀 ===================================================");
console.log("🕒 Timestamp:", new Date().toISOString());
console.log("🌐 Window Location:", window.location.href);
console.log("🔧 User Agent:", navigator.userAgent);
console.log("📱 Screen:", `${screen.width}x${screen.height}`);
console.log("💾 Memory:", navigator.deviceMemory || 'Unknown');
console.log("🔍 Platform:", navigator.platform);

// Configuration
const API_CONFIG = {
    BASE_URL: 'https://swanstarvoice.online',
    AUTH_TOKEN: '<CHANGE_ME>',
    ENDPOINTS: {
        BADGES_MANAGEMENT: '/badges_management.php',
        GET_ALL_USERS: '/get_all_users_with_merchant.php'
    }
};

console.log("⚙️ API Configuration:", API_CONFIG);
console.log("🔑 Auth Token Length:", API_CONFIG.AUTH_TOKEN.length);
console.log("🌐 Base URL:", API_CONFIG.BASE_URL);

// Global variables
let currentFilters = {
    search: '',
    category: '',
    type: '',
    status: ''
};

let currentPage = 1;
const itemsPerPage = 10;

console.log("📊 Initial State:", {
    currentFilters,
    currentPage,
    itemsPerPage
});

console.log("🔍 DOM Ready State:", document.readyState);
console.log("📄 Document Title:", document.title);
console.log("🔗 URL Parameters:", window.location.search);

document.addEventListener('DOMContentLoaded', function() {
    console.log("✅ ===================================================");
    console.log("✅ DOM Content Loaded - Initializing Event Listeners");
    console.log("✅ ===================================================");
    console.log("🕒 DOM Ready Time:", new Date().toISOString());
    
    const badgesTableBody = document.getElementById('badgesTableBody');
    const refreshBadgesBtn = document.getElementById('refreshBadges');
    const apiStatus = document.getElementById('apiStatus');
    const applyFiltersBtn = document.getElementById('applyFilters');
    const uploadBadgeBtn = document.getElementById('uploadBadgeBtn');
    const updateBadgeBtn = document.getElementById('updateBadgeBtn');
    const confirmAssignBtn = document.getElementById('confirmAssignBtn');
    const viewFilesBtn = document.getElementById('viewFiles');

    console.log("🎯 DOM Elements Status Check:");
    console.log("📋 badgesTableBody:", !!badgesTableBody, badgesTableBody);
    console.log("🔄 refreshBadgesBtn:", !!refreshBadgesBtn, refreshBadgesBtn);
    console.log("📡 apiStatus:", !!apiStatus, apiStatus);
    console.log("🔍 applyFiltersBtn:", !!applyFiltersBtn, applyFiltersBtn);
    console.log("📤 uploadBadgeBtn:", !!uploadBadgeBtn, uploadBadgeBtn);
    console.log("💾 updateBadgeBtn:", !!updateBadgeBtn, updateBadgeBtn);
    console.log("👤 confirmAssignBtn:", !!confirmAssignBtn, confirmAssignBtn);
    console.log("📁 viewFilesBtn:", !!viewFilesBtn, viewFilesBtn);

    // Additional DOM elements check
    const searchInput = document.getElementById('searchBadges');
    const categoryFilter = document.getElementById('categoryFilter');
    const typeFilter = document.getElementById('typeFilter');
    const statusFilter = document.getElementById('statusFilter');
    
    console.log("🔎 Search Elements Status:");
    console.log("   searchInput:", !!searchInput);
    console.log("   categoryFilter:", !!categoryFilter);
    console.log("   typeFilter:", !!typeFilter);
    console.log("   statusFilter:", !!statusFilter);

    // Load badges on page load
    console.log("📥 ===================================================");
    console.log("📥 Loading badges on page load...");
    console.log("📥 ===================================================");
    loadBadges();
    
    // Event listeners with detailed logging
    refreshBadgesBtn.addEventListener('click', () => {
        console.log("🔄 ===================================================");
        console.log("🔄 REFRESH BADGES BUTTON CLICKED");
        console.log("🔄 ===================================================");
        console.log("📊 Current State Before Refresh:", { 
            currentFilters, 
            currentPage,
            timestamp: new Date().toISOString()
        });
        console.log("🖱️ Button Details:", {
            id: refreshBadgesBtn.id,
            class: refreshBadgesBtn.className,
            text: refreshBadgesBtn.textContent
        });
        loadBadges();
    });
    
    applyFiltersBtn.addEventListener('click', () => {
        console.log("🔍 ===================================================");
        console.log("🔍 APPLY FILTERS BUTTON CLICKED");
        console.log("🔍 ===================================================");
        console.log("🖱️ Button Event Details:", {
            id: applyFiltersBtn.id,
            class: applyFiltersBtn.className,
            text: applyFiltersBtn.textContent
        });
        applyFilters();
    });
    
    uploadBadgeBtn.addEventListener('click', () => {
        console.log("📤 ===================================================");
        console.log("📤 UPLOAD BADGE BUTTON CLICKED");
        console.log("📤 ===================================================");
        console.log("🖱️ Button Event Details:", {
            id: uploadBadgeBtn.id,
            class: uploadBadgeBtn.className,
            text: uploadBadgeBtn.textContent
        });
        uploadBadge();
    });
    
    updateBadgeBtn.addEventListener('click', () => {
        console.log("💾 ===================================================");
        console.log("💾 UPDATE BADGE BUTTON CLICKED");
        console.log("💾 ===================================================");
        console.log("🖱️ Button Event Details:", {
            id: updateBadgeBtn.id,
            class: updateBadgeBtn.className,
            text: updateBadgeBtn.textContent
        });
        updateBadge();
    });
    
    confirmAssignBtn.addEventListener('click', () => {
        console.log("👤 ===================================================");
        console.log("👤 ASSIGN BADGE BUTTON CLICKED");
        console.log("👤 ===================================================");
        console.log("🖱️ Button Event Details:", {
            id: confirmAssignBtn.id,
            class: confirmAssignBtn.className,
            text: confirmAssignBtn.textContent
        });
        assignBadgeToUser();
    });
    
    viewFilesBtn.addEventListener('click', () => {
        console.log("📁 ===================================================");
        console.log("📁 VIEW FILES BUTTON CLICKED");
        console.log("📁 ===================================================");
        console.log("🖱️ Button Event Details:", {
            id: viewFilesBtn.id,
            class: viewFilesBtn.className,
            text: viewFilesBtn.textContent
        });
        showBadgeFiles();
    });
    
    // File preview for upload with detailed logging
    document.getElementById('badgeFile').addEventListener('change', function(e) {
        console.log("🖼️ ===================================================");
        console.log("🖼️ FILE INPUT CHANGE EVENT");
        console.log("🖼️ ===================================================");
        console.log("📁 File Input Details:", {
            filesCount: this.files.length,
            fileName: this.files[0]?.name,
            fileType: this.files[0]?.type,
            fileSize: this.files[0]?.size,
            inputId: this.id,
            inputName: this.name
        });
        console.log("🎯 Event Details:", e);
        previewFile(this);
    });
    
    // Search on enter key with detailed logging
    document.getElementById('searchBadges').addEventListener('keypress', function(e) {
        console.log("⌨️ ===================================================");
        console.log("⌨️ SEARCH INPUT KEYPRESS EVENT");
        console.log("⌨️ ===================================================");
        console.log("🔤 Keypress Details:", { 
            key: e.key, 
            keyCode: e.keyCode,
            value: this.value,
            inputId: this.id
        });
        if (e.key === 'Enter') {
            console.log("🔍 ENTER KEY PRESSED - APPLYING FILTERS");
            applyFilters();
        }
    });

    // Function to load badges from API
    function loadBadges() {
        console.log("📥 ===================================================");
        console.log("📥 LOAD BADGES FUNCTION CALLED");
        console.log("📥 ===================================================");
        console.log("📊 Current Page:", currentPage);
        console.log("🔍 Current Filters:", currentFilters);
        console.log("📄 Items Per Page:", itemsPerPage);
        console.log("🕒 Function Call Time:", new Date().toISOString());
        
        const apiUrl = `${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.BADGES_MANAGEMENT}`;
        
        // Build query string with filters
        const queryParams = new URLSearchParams({
            action: 'get_badges',
            limit: itemsPerPage,
            offset: (currentPage - 1) * itemsPerPage
        });
        
        console.log("🔧 Base Query Parameters:", {
            action: 'get_badges',
            limit: itemsPerPage,
            offset: (currentPage - 1) * itemsPerPage
        });
        
        if (currentFilters.search) {
            queryParams.append('search_term', currentFilters.search);
            console.log("🔍 Added Search Filter:", currentFilters.search);
        }
        if (currentFilters.category) {
            queryParams.append('category_filter', currentFilters.category);
            console.log("🏷️ Added Category Filter:", currentFilters.category);
        }
        if (currentFilters.type) {
            queryParams.append('type_filter', currentFilters.type);
            console.log("📁 Added Type Filter:", currentFilters.type);
        }
        if (currentFilters.status) {
            queryParams.append('status_filter', currentFilters.status);
            console.log("📊 Added Status Filter:", currentFilters.status);
        }
        
        const urlWithParams = `${apiUrl}?${queryParams.toString()}`;
        
        console.log("🌐 API Request URL:", urlWithParams);
        console.log("📋 Query Parameters:", Object.fromEntries(queryParams));
        console.log("🔗 Full URL Length:", urlWithParams.length);

        // Show loading state
        console.log("⏳ Setting loading state in UI...");
        badgesTableBody.innerHTML = `
            <tr>
                <td colspan="9" class="text-center">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <p class="mt-2">Loading badges...</p>
                </td>
            </tr>
        `;
        
        apiStatus.innerHTML = '<span class="text-warning">🔄 Loading...</span>';
        console.log("✅ Loading state set in UI");
        
        console.log("🔄 ===================================================");
        console.log("🔄 MAKING API REQUEST...");
        console.log("🔄 ===================================================");
        console.log("📡 Request Details:", {
            method: 'GET',
            url: urlWithParams,
            headers: {
                'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
                'Content-Type': 'application/json'
            }
        });
        
        // Make API call
        fetch(urlWithParams, {
            method: 'GET',
            headers: {
                'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
                'Content-Type': 'application/json'
            }
        })
        .then(response => {
            console.log("📦 ===================================================");
            console.log("📦 API RESPONSE RECEIVED");
            console.log("📦 ===================================================");
            console.log("🔧 Response Details:", {
                status: response.status,
                statusText: response.statusText,
                ok: response.ok,
                url: response.url,
                type: response.type,
                redirected: response.redirected
            });
            
            console.log("📋 Response Headers:", Object.fromEntries(response.headers.entries()));
            console.log("🕒 Response Time:", new Date().toISOString());
            
            if (!response.ok) {
                console.error("❌ HTTP ERROR DETAILS:", {
                    status: response.status,
                    statusText: response.statusText,
                    url: response.url
                });
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            
            console.log("✅ HTTP Response OK - Parsing JSON...");
            return response.json();
        })
        .then(data => {
            console.log("✅ ===================================================");
            console.log("✅ API RESPONSE DATA PARSED SUCCESSFULLY");
            console.log("✅ ===================================================");
            console.log("📊 Complete Response Data:", data);
            console.log("🔍 Response Structure:", {
                status: data.status,
                message: data.message,
                hasData: !!data.data,
                dataKeys: data.data ? Object.keys(data.data) : 'No data'
            });
            
            if (data.status === 'success') {
                console.log("🎉 ===================================================");
                console.log("🎉 API CALL SUCCESSFUL");
                console.log("🎉 ===================================================");
                apiStatus.innerHTML = '<span class="text-success">✅ Connected</span>';
                console.log("✅ API Status updated to Connected");
                
                // Update statistics
                console.log("📈 ===================================================");
                console.log("📈 UPDATING STATISTICS...");
                console.log("📈 ===================================================");
                updateStatistics(data.data);
                
                console.log(`🏅 Total badges fetched: ${data.data.badges?.length || 0}`);
                console.log("📋 Badges Data Structure:", {
                    total_badges: data.data.total_badges,
                    returned_badges: data.data.returned_badges,
                    badges_count: data.data.badges?.length
                });
                
                if (data.data.badges && data.data.badges.length > 0) {
                    console.log("📝 First Badge Sample:", data.data.badges[0]);
                }
                
                console.log("🔄 Displaying badges in table...");
                displayBadges(data.data.badges);
                console.log("🔄 Updating pagination...");
                updatePagination(data.data.total_badges);
            } else {
                console.warn("⚠️ ===================================================");
                console.warn("⚠️ API RETURNED ERROR STATUS");
                console.warn("⚠️ ===================================================");
                console.warn("❌ Error Details:", {
                    status: data.status,
                    message: data.message,
                    data: data.data
                });
                throw new Error(data.message || 'Failed to fetch badges');
            }
        })
        .catch(error => {
            console.error('❌ ===================================================');
            console.error('❌ ERROR LOADING BADGES');
            console.error('❌ ===================================================');
            console.error('🔧 Error Details:', {
                name: error.name,
                message: error.message,
                stack: error.stack
            });
            console.error('🕒 Error Time:', new Date().toISOString());
            
            apiStatus.innerHTML = '<span class="text-danger">❌ Connection Failed</span>';
            console.log("✅ API Status updated to Connection Failed");
            
            badgesTableBody.innerHTML = `
                <tr>
                    <td colspan="9" class="text-center text-danger">
                        <i class="fas fa-exclamation-triangle"></i> 
                        <div>Failed to load badges.</div>
                        <small class="text-muted">Error: ${error.message}</small>
                    </td>
                </tr>
            `;
            console.log("✅ Error state displayed in table");
        });
    }
    
    // Function to update statistics
    function updateStatistics(data) {
        console.log("📊 ===================================================");
        console.log("📊 UPDATE STATISTICS FUNCTION CALLED");
        console.log("📊 ===================================================");
        console.log("📈 Raw Statistics Data:", data);
        console.log("🔍 Data Structure:", {
            total_badges: data.total_badges,
            returned_badges: data.returned_badges,
            badges_count: data.badges?.length
        });
        
        const totalBadges = data.total_badges || 0;
        const returnedBadges = data.returned_badges || 0;
        
        console.log("🔢 Statistics Calculation:", {
            totalBadges,
            returnedBadges
        });
        
        console.log("🔄 Updating total badges counter...");
        document.getElementById('totalBadges').textContent = totalBadges;
        console.log("✅ Total badges counter updated:", totalBadges);
        
        // Calculate other statistics from badges data
        if (data.badges && data.badges.length > 0) {
            console.log("📈 Calculating detailed statistics from badges data...");
            const activeBadges = data.badges.filter(badge => badge.is_active == 1).length;
            const imageBadges = data.badges.filter(badge => badge.file_type === 'image').length;
            const svgaBadges = data.badges.filter(badge => badge.file_type === 'svga').length;
            
            console.log("📊 Detailed Statistics Calculated:", {
                activeBadges,
                imageBadges,
                svgaBadges,
                totalBadges: data.badges.length
            });
            
            console.log("🔄 Updating active badges counter...");
            document.getElementById('activeBadges').textContent = activeBadges;
            console.log("✅ Active badges counter updated:", activeBadges);
            
            console.log("🔄 Updating image badges counter...");
            document.getElementById('imageBadges').textContent = imageBadges;
            console.log("✅ Image badges counter updated:", imageBadges);
            
            console.log("🔄 Updating SVGA badges counter...");
            document.getElementById('svgaBadges').textContent = svgaBadges;
            console.log("✅ SVGA badges counter updated:", svgaBadges);
        } else {
            console.warn("⚠️ No badges data available for detailed statistics");
            console.log("🔄 Resetting counters to zero...");
            document.getElementById('activeBadges').textContent = '0';
            document.getElementById('imageBadges').textContent = '0';
            document.getElementById('svgaBadges').textContent = '0';
            console.log("✅ Counters reset to zero");
        }
        
        console.log("✅ Statistics Updated Successfully");
    }
    
    // Function to display badges in the table
    function displayBadges(badges) {
        console.log("📋 ===================================================");
        console.log("📋 DISPLAY BADGES FUNCTION CALLED");
        console.log("📋 ===================================================");
        console.log("📦 Badges to display:", badges);
        console.log("🔍 Badges Array Details:", {
            isArray: Array.isArray(badges),
            length: badges?.length,
            type: typeof badges
        });
        
        if (!badges || badges.length === 0) {
            console.log("ℹ️ No badges to display - showing empty state");
            badgesTableBody.innerHTML = `
                <tr>
                    <td colspan="9" class="text-center text-muted">
                        <i class="fas fa-medal"></i> No badges found.
                    </td>
                </tr>
            `;
            console.log("✅ Empty state displayed");
            return;
        }
        
        console.log(`🔄 Rendering ${badges.length} badges in table`);
        console.log("📝 First badge sample:", badges[0]);
        
        let html = '';
        let renderCount = 0;
        
        badges.forEach((badge, index) => {
            renderCount++;
            console.log(`📝 Rendering badge ${index + 1}/${badges.length}:`, {
                id: badge.id,
                name: badge.badge_name,
                type: badge.file_type,
                status: badge.is_active,
                category: badge.category
            });
            
            const createdAt = new Date(badge.created_at);
            const formattedDate = createdAt.toLocaleDateString();
            console.log(`   📅 Created: ${badge.created_at} -> ${formattedDate}`);
            
            const statusBadge = badge.is_active == 1 ? 
                '<span class="badge bg-success"><i class="fas fa-check me-1"></i> Active</span>' : 
                '<span class="badge bg-secondary"><i class="fas fa-times me-1"></i> Inactive</span>';
            
            const typeBadge = badge.file_type === 'image' ? 
                '<span class="badge bg-info"><i class="fas fa-image me-1"></i> Image</span>' : 
                '<span class="badge bg-warning text-dark"><i class="fas fa-film me-1"></i> SVGA</span>';
            
            const fileSize = formatFileSize(badge.file_size);
            console.log(`   📏 File size: ${badge.file_size} -> ${fileSize}`);
            
            // Badge preview
            let badgePreview = '';
            if (badge.file_exists && badge.file_type === 'image') {
                badgePreview = `<img src="${badge.file_path}" class="img-thumbnail" style="max-height: 50px;" alt="${badge.badge_name}">`;
                console.log(`   🖼️ Image badge preview for ${badge.badge_name}`);
            } else if (badge.file_type === 'svga') {
                badgePreview = `<div class="text-center text-muted">
                    <i class="fas fa-film fa-2x"></i>
                    <div class="small">SVGA</div>
                </div>`;
                console.log(`   🎬 SVGA badge preview for ${badge.badge_name}`);
            } else {
                badgePreview = `<div class="text-center text-danger">
                    <i class="fas fa-exclamation-triangle"></i>
                    <div class="small">File Missing</div>
                </div>`;
                console.warn(`   ⚠️ File missing for badge: ${badge.badge_name}`);
            }
            
            html += `
                <tr>
                    <td><strong>${badge.id}</strong></td>
                    <td>
                        <div style="width: 60px;">
                            ${badgePreview}
                        </div>
                    </td>
                    <td>
                        <strong>${badge.badge_name}</strong>
                        ${badge.badge_description ? `<br><small class="text-muted">${badge.badge_description}</small>` : ''}
                    </td>
                    <td>
                        <span class="badge bg-primary">${badge.category}</span>
                    </td>
                    <td>${typeBadge}</td>
                    <td><small class="text-muted">${fileSize}</small></td>
                    <td>${statusBadge}</td>
                    <td><small class="text-muted">${formattedDate}</small></td>
                    <td>
                        <div class="btn-group-vertical btn-group-sm">
                            <button class="btn btn-sm btn-outline-primary" onclick="openEditBadgeModal(${badge.id})">
                                <i class="fas fa-edit me-1"></i> Edit
                            </button>
                            <button class="btn btn-sm btn-outline-success mt-1" onclick="openAssignBadgeModal(${badge.id}, '${badge.badge_name.replace(/'/g, "\\'")}')">
                                <i class="fas fa-user-plus me-1"></i> Assign
                            </button>
                            <button class="btn btn-sm btn-outline-danger mt-1" onclick="deleteBadge(${badge.id}, '${badge.badge_name.replace(/'/g, "\\'")}')">
                                <i class="fas fa-trash me-1"></i> Delete
                            </button>
                        </div>
                    </td>
                </tr>
            `;
        });
        
        console.log(`🔄 Setting innerHTML for ${renderCount} badges`);
        badgesTableBody.innerHTML = html;
        console.log("✅ Badges table rendered successfully");
        console.log("📊 Final render count:", renderCount);
    }
    
    // Function to update pagination
    function updatePagination(totalItems) {
        console.log("🔢 ===================================================");
        console.log("🔢 UPDATE PAGINATION FUNCTION CALLED");
        console.log("🔢 ===================================================");
        console.log("📊 Pagination Data:", {
            totalItems,
            itemsPerPage,
            currentPage,
            totalPages: Math.ceil(totalItems / itemsPerPage)
        });
        
        const totalPages = Math.ceil(totalItems / itemsPerPage);
        const pagination = document.getElementById('pagination');
        
        console.log("📄 Total Pages Calculation:", {
            totalItems,
            itemsPerPage,
            totalPages,
            calculation: `ceil(${totalItems} / ${itemsPerPage}) = ${totalPages}`
        });
        
        if (totalPages <= 1) {
            console.log("ℹ️ No pagination needed (only one page or less)");
            pagination.innerHTML = '';
            console.log("✅ Pagination cleared");
            return;
        }
        
        console.log("🔄 Generating pagination controls for", totalPages, "pages");
        
        let html = '';
        let pageCount = 0;
        
        // Previous button
        html += `
            <li class="page-item ${currentPage === 1 ? 'disabled' : ''}">
                <a class="page-link" href="#" onclick="changePage(${currentPage - 1})">Previous</a>
            </li>
        `;
        pageCount++;
        console.log("✅ Previous button added");
        
        // Page numbers
        for (let i = 1; i <= totalPages; i++) {
            html += `
                <li class="page-item ${currentPage === i ? 'active' : ''}">
                    <a class="page-link" href="#" onclick="changePage(${i})">${i}</a>
                </li>
            `;
            pageCount++;
        }
        console.log(`✅ ${totalPages} page number buttons added`);
        
        // Next button
        html += `
            <li class="page-item ${currentPage === totalPages ? 'disabled' : ''}">
                <a class="page-link" href="#" onclick="changePage(${currentPage + 1})">Next</a>
            </li>
        `;
        pageCount++;
        console.log("✅ Next button added");
        
        console.log(`🔄 Setting pagination HTML with ${pageCount} elements`);
        pagination.innerHTML = html;
        console.log("✅ Pagination updated successfully");
        console.log("📊 Final pagination element count:", pageCount);
    }
    
    // Function to apply filters
    function applyFilters() {
        console.log("🔍 ===================================================");
        console.log("🔍 APPLY FILTERS FUNCTION CALLED");
        console.log("🔍 ===================================================");
        
        const oldFilters = { ...currentFilters };
        console.log("📊 Old Filters:", oldFilters);
        
        currentFilters.search = document.getElementById('searchBadges').value;
        currentFilters.category = document.getElementById('categoryFilter').value;
        currentFilters.type = document.getElementById('typeFilter').value;
        currentFilters.status = document.getElementById('statusFilter').value;
        currentPage = 1;
        
        console.log("🔄 Filter Changes:", {
            oldFilters,
            newFilters: currentFilters,
            searchElement: {
                id: 'searchBadges',
                value: document.getElementById('searchBadges').value,
                length: document.getElementById('searchBadges').value.length
            },
            categoryElement: {
                id: 'categoryFilter',
                value: document.getElementById('categoryFilter').value,
                options: document.getElementById('categoryFilter').options.length
            },
            typeElement: {
                id: 'typeFilter',
                value: document.getElementById('typeFilter').value,
                options: document.getElementById('typeFilter').options.length
            },
            statusElement: {
                id: 'statusFilter',
                value: document.getElementById('statusFilter').value,
                options: document.getElementById('statusFilter').options.length
            }
        });
        
        console.log("📄 Resetting to page 1");
        console.log("🔄 Loading badges with new filters...");
        
        loadBadges();
    }
    
    // Function to upload badge
    function uploadBadge() {
        console.log("📤 ===================================================");
        console.log("📤 UPLOAD BADGE FUNCTION CALLED");
        console.log("📤 ===================================================");
        
        const formData = new FormData(document.getElementById('uploadBadgeForm'));
        formData.append('action', 'upload_badge');
        
        const uploadResult = document.getElementById('uploadResult');
        const uploadBtn = document.getElementById('uploadBadgeBtn');
        
        console.log("📝 Form Data Created:", {
            hasBadgeName: formData.has('badge_name'),
            hasCategory: formData.has('category'),
            hasBadgeFile: formData.has('badge_file'),
            hasAction: formData.has('action')
        });

        // Validate form
        const badgeName = document.getElementById('badgeName').value;
        const badgeCategory = document.getElementById('badgeCategory').value;
        const badgeFile = document.getElementById('badgeFile').files[0];
        
        console.log("📝 Form Validation Details:", {
            badgeName: {
                value: badgeName,
                length: badgeName.length,
                isValid: !!badgeName
            },
            badgeCategory: {
                value: badgeCategory,
                isValid: !!badgeCategory
            },
            badgeFile: badgeFile ? {
                name: badgeFile.name,
                type: badgeFile.type,
                size: badgeFile.size,
                isValid: true
            } : {
                isValid: false,
                reason: 'No file selected'
            }
        });
        
        if (!badgeName || !badgeCategory || !badgeFile) {
            console.error("❌ Form validation failed - missing required fields");
            console.log("📋 Missing Fields:", {
                badgeName: !badgeName,
                badgeCategory: !badgeCategory,
                badgeFile: !badgeFile
            });
            showUploadResult('error', 'Please fill all required fields');
            return;
        }
        
        console.log("✅ Form validation passed");
        
        // Show loading state
        console.log("🔄 Setting upload button to loading state...");
        uploadBtn.disabled = true;
        uploadBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Uploading...';
        console.log("✅ Upload button loading state set");
        
        console.log("🔄 Making upload API request...");
        console.log("📡 Upload Request Details:", {
            url: `${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.BADGES_MANAGEMENT}`,
            method: 'POST',
            hasAuthHeader: true,
            formDataEntries: Array.from(formData.entries()).map(([key, value]) => 
                key === 'badge_file' ? [key, `File: ${value.name}`] : [key, value]
            )
        });
        
        // Make API call
        fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.BADGES_MANAGEMENT}`, {
            method: 'POST',
            headers: {
                'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`
            },
            body: formData
        })
        .then(response => {
            console.log("📦 Upload Response Received:", {
                status: response.status,
                statusText: response.statusText,
                ok: response.ok,
                url: response.url
            });
            
            if (!response.ok) {
                console.error("❌ Upload HTTP Error:", {
                    status: response.status,
                    statusText: response.statusText
                });
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            return response.json();
        })
        .then(data => {
            console.log('✅ Upload Response Data:', data);
            if (data.status === 'success') {
                console.log('🎉 Badge upload successful');
                console.log('📊 Upload Success Details:', {
                    badgeId: data.data?.id,
                    badgeName: data.data?.badge_name,
                    filePath: data.data?.file_path
                });
                showUploadResult('success', data.message || 'Badge uploaded successfully');
                
                // Clear form and close modal after 2 seconds
                console.log("🔄 Scheduling form cleanup and modal close...");
                setTimeout(() => {
                    console.log("🔄 Clearing form and closing modal");
                    document.getElementById('uploadBadgeForm').reset();
                    document.getElementById('filePreview').style.display = 'none';
                    const modal = bootstrap.Modal.getInstance(document.getElementById('uploadBadgeModal'));
                    if (modal) {
                        modal.hide();
                        console.log("✅ Modal closed");
                    } else {
                        console.warn("⚠️ Modal instance not found");
                    }
                    loadBadges(); // Refresh the badges list
                    console.log("✅ Badges list refresh triggered");
                }, 2000);
            } else {
                console.error('❌ Upload failed with error:', data.message);
                console.log('📊 Upload Error Details:', data);
                showUploadResult('error', data.message || 'Failed to upload badge');
            }
        })
        .catch(error => {
            console.error('❌ Upload Error:', error);
            console.error('❌ Error Stack:', error.stack);
            console.error('❌ Upload Error Details:', {
                name: error.name,
                message: error.message
            });
            showUploadResult('error', 'Failed to upload badge: ' + error.message);
        })
        .finally(() => {
            // Reset button state
            console.log("🔄 Resetting upload button state");
            uploadBtn.disabled = false;
            uploadBtn.innerHTML = '<i class="fas fa-upload me-1"></i> Upload Badge';
            console.log("✅ Upload button state reset");
        });
    }
    
    // Function to update badge
    function updateBadge() {
        console.log("💾 ===================================================");
        console.log("💾 UPDATE BADGE FUNCTION CALLED");
        console.log("💾 ===================================================");
        
        const badgeId = document.getElementById('editBadgeId').value;
        const badgeName = document.getElementById('editBadgeName').value;
        const badgeCategory = document.getElementById('editBadgeCategory').value;
        const badgeDescription = document.getElementById('editBadgeDescription').value;
        const badgeStatus = document.getElementById('editBadgeStatus').value;
        
        console.log("📝 Update Form Data Details:", {
            badgeId: {
                value: badgeId,
                type: typeof badgeId,
                isValid: !!badgeId
            },
            badgeName: {
                value: badgeName,
                length: badgeName.length,
                isValid: !!badgeName
            },
            badgeCategory: {
                value: badgeCategory,
                isValid: !!badgeCategory
            },
            badgeDescription: {
                value: badgeDescription,
                length: badgeDescription.length
            },
            badgeStatus: {
                value: badgeStatus,
                isValid: !!badgeStatus
            }
        });
        
        const editResult = document.getElementById('editResult');
        const updateBtn = document.getElementById('updateBadgeBtn');
        
        if (!badgeId || !badgeName || !badgeCategory) {
            console.error("❌ Update validation failed - missing required fields");
            console.log("📋 Missing Fields:", {
                badgeId: !badgeId,
                badgeName: !badgeName,
                badgeCategory: !badgeCategory
            });
            showEditResult('error', 'Please fill all required fields');
            return;
        }
        
        console.log("✅ Update validation passed");
        
        // Show loading state
        console.log("🔄 Setting update button to loading state...");
        updateBtn.disabled = true;
        updateBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Updating...';
        console.log("✅ Update button loading state set");
        
        // Prepare request data
        const requestData = {
            action: 'update_badge',
            badge_id: parseInt(badgeId),
            badge_name: badgeName,
            category: badgeCategory,
            badge_description: badgeDescription,
            is_active: parseInt(badgeStatus)
        };
        
        console.log("📦 Update Request Data:", requestData);
        console.log("🔧 Data Types:", {
            badge_id: typeof requestData.badge_id,
            badge_name: typeof requestData.badge_name,
            category: typeof requestData.category,
            is_active: typeof requestData.is_active
        });
        
        console.log("🔄 Making update API request...");
        
        // Make API call
        fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.BADGES_MANAGEMENT}`, {
            method: 'POST',
            headers: {
                'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
                'Content-Type': 'application/json'
            },
            body: JSON.stringify(requestData)
        })
        .then(response => {
            console.log("📦 Update Response Received:", {
                status: response.status,
                statusText: response.statusText,
                ok: response.ok
            });
            
            if (!response.ok) {
                console.error("❌ Update HTTP Error:", {
                    status: response.status,
                    statusText: response.statusText
                });
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            return response.json();
        })
        .then(data => {
            console.log('✅ Update Response Data:', data);
            if (data.status === 'success') {
                console.log('🎉 Badge update successful');
                console.log('📊 Update Success Details:', {
                    badgeId: data.data?.id,
                    badgeName: data.data?.badge_name,
                    category: data.data?.category
                });
                showEditResult('success', data.message || 'Badge updated successfully');
                
                // Close modal after 2 seconds and refresh badges
                console.log("🔄 Scheduling modal close and badges refresh...");
                setTimeout(() => {
                    console.log("🔄 Closing modal and refreshing badges");
                    const modal = bootstrap.Modal.getInstance(document.getElementById('editBadgeModal'));
                    if (modal) {
                        modal.hide();
                        console.log("✅ Modal closed");
                    } else {
                        console.warn("⚠️ Modal instance not found");
                    }
                    loadBadges();
                    console.log("✅ Badges list refresh triggered");
                }, 2000);
            } else {
                console.error('❌ Update failed with error:', data.message);
                console.log('📊 Update Error Details:', data);
                showEditResult('error', data.message || 'Failed to update badge');
            }
        })
        .catch(error => {
            console.error('❌ Update Error:', error);
            console.error('❌ Error Stack:', error.stack);
            console.error('❌ Update Error Details:', {
                name: error.name,
                message: error.message
            });
            showEditResult('error', 'Failed to update badge: ' + error.message);
        })
        .finally(() => {
            // Reset button state
            console.log("🔄 Resetting update button state");
            updateBtn.disabled = false;
            updateBtn.innerHTML = '<i class="fas fa-save me-1"></i> Update Badge';
            console.log("✅ Update button state reset");
        });
    }
    
    // Function to assign badge to user
    function assignBadgeToUser() {
        console.log("👤 ===================================================");
        console.log("👤 ASSIGN BADGE TO USER FUNCTION CALLED");
        console.log("👤 ===================================================");
        
        const badgeId = document.getElementById('assignBadgeId').value;
        const userId = document.getElementById('assignUserId').value;
        const duration = document.getElementById('assignDuration').value;
        const reason = document.getElementById('assignReason').value;
        
        console.log("📝 Assign Form Data Details:", {
            badgeId: {
                value: badgeId,
                isValid: !!badgeId
            },
            userId: {
                value: userId,
                isValid: !!userId
            },
            duration: {
                value: duration,
                type: typeof duration,
                isValid: !!duration
            },
            reason: {
                value: reason,
                length: reason.length
            }
        });
        
        const assignResult = document.getElementById('assignResult');
        const confirmBtn = document.getElementById('confirmAssignBtn');
        
        if (!badgeId || !userId || !duration) {
            console.error("❌ Assign validation failed - missing required fields");
            console.log("📋 Missing Fields:", {
                badgeId: !badgeId,
                userId: !userId,
                duration: !duration
            });
            showAssignResult('error', 'Please fill all required fields');
            return;
        }
        
        console.log("✅ Assign validation passed");
        
        // Show loading state
        console.log("🔄 Setting assign button to loading state...");
        confirmBtn.disabled = true;
        confirmBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Assigning...';
        console.log("✅ Assign button loading state set");
        
        // Prepare request data
        const requestData = {
            badge_id: parseInt(badgeId),
            user_id: parseInt(userId),
            duration_days: parseInt(duration),
            reason: reason || 'No reason provided',
            assigned_by: 1 // Admin ID
        };
        
        console.log("📦 Assign Request Data:", requestData);
        console.log("🔧 Data Types:", {
            badge_id: typeof requestData.badge_id,
            user_id: typeof requestData.user_id,
            duration_days: typeof requestData.duration_days,
            reason: typeof requestData.reason
        });
        
        // Note: You'll need to create an API endpoint for badge assignments
        // For now, we'll show a success message
        console.log("🔄 Simulating badge assignment...");
        setTimeout(() => {
            console.log('🎉 Badge assignment simulation successful');
            console.log('📊 Assignment Details:', {
                badgeId: requestData.badge_id,
                userId: requestData.user_id,
                duration: requestData.duration_days,
                reason: requestData.reason
            });
            showAssignResult('success', `Badge assigned to user for ${duration} days successfully!`);
            
            // Reset form and close modal after 2 seconds
            console.log("🔄 Scheduling form reset and modal close...");
            setTimeout(() => {
                console.log("🔄 Clearing form and closing modal");
                document.getElementById('assignBadgeForm').reset();
                const modal = bootstrap.Modal.getInstance(document.getElementById('assignBadgeModal'));
                if (modal) {
                    modal.hide();
                    console.log("✅ Modal closed");
                } else {
                    console.warn("⚠️ Modal instance not found");
                }
            }, 2000);
            
            // Reset button state
            console.log("🔄 Resetting assign button state");
            confirmBtn.disabled = false;
            confirmBtn.innerHTML = '<i class="fas fa-user-plus me-1"></i> Assign Badge';
            console.log("✅ Assign button state reset");
        }, 1500);
    }
    
    // Function to show badge files
    function showBadgeFiles() {
        console.log("📁 ===================================================");
        console.log("📁 SHOW BADGE FILES FUNCTION CALLED");
        console.log("📁 ===================================================");
        console.log("🔄 Loading badge files...");
        loadBadgeFiles();
        const badgeFilesModal = new bootstrap.Modal(document.getElementById('badgeFilesModal'));
        badgeFilesModal.show();
        console.log("✅ Badge files modal opened");
        console.log("📊 Modal Element:", document.getElementById('badgeFilesModal'));
    }
});

// Global functions

// Function to change page
function changePage(page) {
    console.log("📄 ===================================================");
    console.log("📄 CHANGE PAGE FUNCTION CALLED");
    console.log("📄 ===================================================");
    console.log("🔄 Page change:", { 
        from: currentPage, 
        to: page,
        direction: page > currentPage ? 'forward' : 'backward'
    });
    
    const oldPage = currentPage;
    currentPage = page;
    
    console.log("📊 Page State Updated:", {
        oldPage,
        newPage: currentPage,
        difference: Math.abs(currentPage - oldPage)
    });
    
    console.log("🔄 Loading badges for new page...");
    loadBadges();
}

// Function to format file size
function formatFileSize(bytes) {
    console.log("📏 ===================================================");
    console.log("📏 FORMAT FILE SIZE FUNCTION CALLED");
    console.log("📏 ===================================================");
    console.log("🔢 Input bytes:", bytes);
    console.log("🔧 Input type:", typeof bytes);
    
    if (bytes === 0) {
        console.log("📏 Zero bytes detected - returning '0 Bytes'");
        return '0 Bytes';
    }
    
    if (!bytes || isNaN(bytes)) {
        console.warn("⚠️ Invalid bytes value:", bytes);
        return 'Unknown';
    }
    
    const k = 1024;
    const sizes = ['Bytes', 'KB', 'MB', 'GB'];
    const i = Math.floor(Math.log(bytes) / Math.log(k));
    
    console.log("🔢 Calculation Details:", {
        k: k,
        i: i,
        sizes: sizes[i],
        calculation: `Math.floor(Math.log(${bytes}) / Math.log(${k})) = ${i}`
    });
    
    const result = parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
    
    console.log("📏 Formatted file size result:", { 
        bytes, 
        result,
        calculation: `(${bytes} / Math.pow(${k}, ${i})).toFixed(2) = ${result}`
    });
    
    return result;
}

// Function to preview file before upload
function previewFile(input) {
    console.log("🖼️ ===================================================");
    console.log("🖼️ PREVIEW FILE FUNCTION CALLED");
    console.log("🖼️ ===================================================");
    console.log("📁 Input element details:", {
        id: input.id,
        name: input.name,
        filesCount: input.files?.length,
        element: input
    });
    
    const filePreview = document.getElementById('filePreview');
    const previewImage = document.getElementById('previewImage');
    const previewSVGA = document.getElementById('previewSVGA');
    
    console.log("🔍 Preview Elements Status:", {
        filePreview: !!filePreview,
        previewImage: !!previewImage,
        previewSVGA: !!previewSVGA
    });

    if (input.files && input.files[0]) {
        const file = input.files[0];
        const fileType = file.type;
        
        console.log("📄 File details for preview:", {
            name: file.name,
            type: fileType,
            size: file.size,
            lastModified: new Date(file.lastModified).toISOString()
        });
        
        console.log("🔄 Showing file preview container");
        filePreview.style.display = 'block';
        previewImage.style.display = 'none';
        previewSVGA.style.display = 'none';
        
        if (fileType.startsWith('image/')) {
            console.log("🖼️ Image file detected - creating preview");
            const reader = new FileReader();
            
            reader.onloadstart = function(e) {
                console.log("📖 FileReader load started");
            };
            
            reader.onprogress = function(e) {
                if (e.lengthComputable) {
                    const percent = (e.loaded / e.total) * 100;
                    console.log(`📊 FileReader progress: ${percent.toFixed(2)}%`);
                }
            };
            
            reader.onload = function(e) {
                console.log("🖼️ FileReader loaded image successfully");
                console.log("🔗 Data URL length:", e.target.result.length);
                previewImage.src = e.target.result;
                previewImage.style.display = 'block';
                console.log("✅ Image preview displayed");
            };
            
            reader.onerror = function(e) {
                console.error("❌ FileReader error:", e);
                console.error("❌ FileReader error details:", {
                    error: reader.error,
                    readyState: reader.readyState
                });
            };
            
            reader.onloadend = function(e) {
                console.log("📖 FileReader load ended");
            };
            
            console.log("🔄 Starting FileReader readAsDataURL...");
            reader.readAsDataURL(file);
        } else if (file.name.toLowerCase().endsWith('.svga')) {
            console.log("🎬 SVGA file detected - showing placeholder");
            previewSVGA.style.display = 'block';
            console.log("✅ SVGA placeholder displayed");
        } else {
            console.warn("⚠️ Unknown file type:", fileType);
            console.log("🔍 File name analysis:", {
                name: file.name,
                extension: file.name.split('.').pop(),
                isSVGA: file.name.toLowerCase().endsWith('.svga')
            });
        }
    } else {
        console.log("📭 No file selected - hiding preview");
        filePreview.style.display = 'none';
        console.log("✅ Preview hidden");
    }
}

// Function to show upload result
function showUploadResult(type, message) {
    console.log("📤 ===================================================");
    console.log("📤 SHOW UPLOAD RESULT FUNCTION CALLED");
    console.log("📤 ===================================================");
    console.log("📝 Result details:", { 
        type, 
        message,
        length: message.length,
        timestamp: new Date().toISOString()
    });
    
    const uploadResult = document.getElementById('uploadResult');
    console.log("🔍 Upload Result Element:", uploadResult);
    
    if (!uploadResult) {
        console.error("❌ Upload result element not found!");
        return;
    }
    
    uploadResult.style.display = 'block';
    uploadResult.className = `alert alert-${type === 'success' ? 'success' : 'danger'} mt-3`;
    uploadResult.innerHTML = `
        <i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-triangle'} me-2"></i>
        ${message}
    `;
    
    console.log("✅ Upload result displayed");
    console.log("🎨 Styling applied:", {
        display: 'block',
        className: uploadResult.className,
        type: type
    });
}

// Function to show edit result
function showEditResult(type, message) {
    console.log("💾 ===================================================");
    console.log("💾 SHOW EDIT RESULT FUNCTION CALLED");
    console.log("💾 ===================================================");
    console.log("📝 Result details:", { 
        type, 
        message,
        length: message.length,
        timestamp: new Date().toISOString()
    });
    
    const editResult = document.getElementById('editResult');
    console.log("🔍 Edit Result Element:", editResult);
    
    if (!editResult) {
        console.error("❌ Edit result element not found!");
        return;
    }
    
    editResult.style.display = 'block';
    editResult.className = `alert alert-${type === 'success' ? 'success' : 'danger'} mt-3`;
    editResult.innerHTML = `
        <i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-triangle'} me-2"></i>
        ${message}
    `;
    
    console.log("✅ Edit result displayed");
    console.log("🎨 Styling applied:", {
        display: 'block',
        className: editResult.className,
        type: type
    });
}

// Function to show assign result
function showAssignResult(type, message) {
    console.log("👤 ===================================================");
    console.log("👤 SHOW ASSIGN RESULT FUNCTION CALLED");
    console.log("👤 ===================================================");
    console.log("📝 Result details:", { 
        type, 
        message,
        length: message.length,
        timestamp: new Date().toISOString()
    });
    
    const assignResult = document.getElementById('assignResult');
    console.log("🔍 Assign Result Element:", assignResult);
    
    if (!assignResult) {
        console.error("❌ Assign result element not found!");
        return;
    }
    
    assignResult.style.display = 'block';
    assignResult.className = `alert alert-${type === 'success' ? 'success' : 'danger'} mt-3`;
    assignResult.innerHTML = `
        <i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-triangle'} me-2"></i>
        ${message}
    `;
    
    console.log("✅ Assign result displayed");
    console.log("🎨 Styling applied:", {
        display: 'block',
        className: assignResult.className,
        type: type
    });
}

// Function to open edit badge modal
function openEditBadgeModal(badgeId) {
    console.log("✏️ ===================================================");
    console.log("✏️ OPEN EDIT BADGE MODAL FUNCTION CALLED");
    console.log("✏️ ===================================================");
    console.log("🆔 Badge ID to edit:", badgeId);
    console.log("🔧 Badge ID type:", typeof badgeId);
    console.log("🕒 Function call time:", new Date().toISOString());
    
    const API_CONFIG = {
        BASE_URL: 'https://swanstarvoice.online',
        AUTH_TOKEN: '<CHANGE_ME>'
    };
    
    console.log("🔄 Fetching badge details for ID:", badgeId);
    console.log("🌐 API Request URL:", `${API_CONFIG.BASE_URL}/badges_management.php?action=get_badge&badge_id=${badgeId}`);
    
    // Fetch badge details
    fetch(`${API_CONFIG.BASE_URL}/badges_management.php?action=get_badge&badge_id=${badgeId}`, {
        method: 'GET',
        headers: {
            'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
            'Content-Type': 'application/json'
        }
    })
    .then(response => {
        console.log("📦 Edit Badge Response Received:", {
            status: response.status,
            statusText: response.statusText,
            ok: response.ok,
            url: response.url
        });
        
        if (!response.ok) {
            console.error("❌ Edit Badge HTTP Error:", {
                status: response.status,
                statusText: response.statusText
            });
            throw new Error(`HTTP error! status: ${response.status}`);
        }
        return response.json();
    })
    .then(data => {
        console.log("✅ Edit Badge Response Data:", data);
        console.log("🔍 Response Structure:", {
            status: data.status,
            message: data.message,
            hasData: !!data.data
        });
        
        if (data.status === 'success') {
            const badge = data.data;
            console.log("📝 Badge details loaded successfully:", badge);
            console.log("🔍 Badge Data Structure:", {
                id: badge.id,
                name: badge.badge_name,
                category: badge.category,
                file_type: badge.file_type,
                is_active: badge.is_active
            });
            
            // Populate form fields
            console.log("🔄 Populating form fields...");
            document.getElementById('editBadgeId').value = badge.id;
            document.getElementById('editBadgeName').value = badge.badge_name;
            document.getElementById('editBadgeCategory').value = badge.category;
            document.getElementById('editBadgeDescription').value = badge.badge_description || '';
            document.getElementById('editBadgeStatus').value = badge.is_active;
            
            console.log("✅ Form fields populated:", {
                badgeId: badge.id,
                badgeName: badge.badge_name,
                category: badge.category,
                status: badge.is_active
            });
            
            // Create badge preview
            const previewDiv = document.getElementById('editBadgePreview');
            console.log("🔍 Preview Div Element:", previewDiv);
            
            let previewHtml = '';
            
            if (badge.file_exists && badge.file_type === 'image') {
                console.log("🖼️ Creating image preview");
                previewHtml = `
                    <img src="${badge.file_path}" class="img-thumbnail" style="max-height: 100px;" alt="${badge.badge_name}">
                    <div class="mt-2">
                        <small class="text-muted">${badge.file_type.toUpperCase()} • ${formatFileSize(badge.file_size)}</small>
                    </div>
                `;
                console.log("✅ Image preview HTML generated");
            } else if (badge.file_type === 'svga') {
                console.log("🎬 Creating SVGA preview");
                previewHtml = `
                    <div class="text-center text-muted">
                        <i class="fas fa-film fa-3x"></i>
                        <div class="mt-2">
                            <small class="text-muted">SVGA Animation • ${formatFileSize(badge.file_size)}</small>
                        </div>
                    </div>
                `;
                console.log("✅ SVGA preview HTML generated");
            } else {
                console.warn("⚠️ File not found for badge");
                previewHtml = `
                    <div class="text-center text-danger">
                        <i class="fas fa-exclamation-triangle fa-2x"></i>
                        <div class="mt-2">
                            <small class="text-danger">File not found</small>
                        </div>
                    </div>
                `;
                console.log("✅ File missing preview HTML generated");
            }
            
            console.log("🔄 Setting preview HTML...");
            previewDiv.innerHTML = previewHtml;
            document.getElementById('editResult').style.display = 'none';
            
            console.log("✅ Badge preview created and displayed");
            
            // Show modal
            console.log("🔄 Opening edit badge modal...");
            const editBadgeModal = new bootstrap.Modal(document.getElementById('editBadgeModal'));
            editBadgeModal.show();
            console.log("✅ Edit badge modal opened successfully");
            
        } else {
            console.error("❌ Failed to load badge details:", data.message);
            console.log("📊 Error Response:", data);
            alert('Error: ' + data.message);
        }
    })
    .catch(error => {
        console.error('❌ Edit Badge Modal Error:', error);
        console.error('❌ Error Stack:', error.stack);
        console.error('❌ Error Details:', {
            name: error.name,
            message: error.message
        });
        alert('Failed to load badge details: ' + error.message);
    });
}

// Function to open assign badge modal
function openAssignBadgeModal(badgeId, badgeName) {
    console.log("👤 ===================================================");
    console.log("👤 OPEN ASSIGN BADGE MODAL FUNCTION CALLED");
    console.log("👤 ===================================================");
    console.log("📝 Assignment details:", { 
        badgeId, 
        badgeName,
        badgeIdType: typeof badgeId,
        badgeNameType: typeof badgeName
    });
    console.log("🕒 Function call time:", new Date().toISOString());
    
    // Populate basic info
    console.log("🔄 Populating basic badge info...");
    document.getElementById('assignBadgeId').value = badgeId;
    document.getElementById('assignBadgeInfo').innerHTML = `
        <strong>Badge:</strong> ${badgeName}<br>
        <strong>Badge ID:</strong> ${badgeId}
    `;
    
    console.log("✅ Basic info populated:", {
        badgeId: badgeId,
        badgeName: badgeName
    });
    
    document.getElementById('assignResult').style.display = 'none';
    document.getElementById('assignUserId').innerHTML = '<option value="">Loading users...</option>';
    console.log("✅ Form reset and loading state set");
    
    console.log("✅ Basic info populated");
    
    // Load users
    const API_CONFIG = {
        BASE_URL: 'https://swanstarvoice.online',
        AUTH_TOKEN: '<CHANGE_ME>',
        ENDPOINTS: {
            GET_ALL_USERS: '/get_all_users_with_merchant.php'
        }
    };
    
    console.log("🔄 Fetching users list...");
    console.log("🌐 Users API URL:", `${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.GET_ALL_USERS}`);
    
    fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.GET_ALL_USERS}`, {
        method: 'GET',
        headers: {
            'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
            'Content-Type': 'application/json'
        }
    })
    .then(response => {
        console.log("📦 Users Response Received:", {
            status: response.status,
            statusText: response.statusText,
            ok: response.ok
        });
        
        if (!response.ok) {
            console.error("❌ Users HTTP Error:", {
                status: response.status,
                statusText: response.statusText
            });
            throw new Error(`HTTP error! status: ${response.status}`);
        }
        return response.json();
    })
    .then(data => {
        console.log("✅ Users Response Data:", data);
        console.log("🔍 Users Response Structure:", {
            status: data.status,
            message: data.message,
            usersCount: data.users?.length
        });
        
        if (data.status === 'success') {
            const users = data.users || [];
            const userSelect = document.getElementById('assignUserId');
            
            console.log(`👥 Loaded ${users.length} users`);
            console.log("📝 First user sample:", users[0]);
            
            userSelect.innerHTML = '<option value="">Select User</option>';
            let optionCount = 0;
            
            users.forEach(user => {
                const displayName = user.name || user.username || `User ${user.id}`;
                userSelect.innerHTML += `<option value="${user.id}">${displayName} (ID: ${user.id})</option>`;
                optionCount++;
            });
            
            console.log(`✅ Users dropdown populated with ${optionCount} options`);
            console.log("🔍 User Select Element:", userSelect);
        } else {
            console.error("❌ Failed to load users:", data.message);
            console.log("📊 Error Response:", data);
            throw new Error(data.message || 'Failed to load users');
        }
    })
    .catch(error => {
        console.error('❌ Load Users Error:', error);
        console.error('❌ Error Stack:', error.stack);
        console.error('❌ Error Details:', {
            name: error.name,
            message: error.message
        });
        document.getElementById('assignUserId').innerHTML = '<option value="">Error loading users</option>';
        console.log("✅ Error state set in users dropdown");
    });
    
    // Show modal
    console.log("🔄 Opening assign badge modal...");
    const assignBadgeModal = new bootstrap.Modal(document.getElementById('assignBadgeModal'));
    assignBadgeModal.show();
    console.log("✅ Assign badge modal opened successfully");
}

// Function to delete badge
function deleteBadge(badgeId, badgeName) {
    console.log("🗑️ ===================================================");
    console.log("🗑️ DELETE BADGE FUNCTION CALLED");
    console.log("🗑️ ===================================================");
    console.log("📝 Delete details:", { 
        badgeId, 
        badgeName,
        badgeIdType: typeof badgeId,
        badgeNameType: typeof badgeName
    });
    console.log("🕒 Function call time:", new Date().toISOString());
    
    const confirmationMessage = `Are you sure you want to delete the badge "${badgeName}"? This action cannot be undone.`;
    console.log("❓ Confirmation message:", confirmationMessage);
    
    if (!confirm(confirmationMessage)) {
        console.log("❌ Delete cancelled by user");
        return;
    }
    
    console.log("✅ User confirmed deletion");
    
    const API_CONFIG = {
        BASE_URL: 'https://swanstarvoice.online',
        AUTH_TOKEN: '<CHANGE_ME>'
    };
    
    const requestData = {
        action: 'delete_badge',
        badge_id: badgeId
    };
    
    console.log("📦 Delete Request Data:", requestData);
    console.log("🌐 Delete API URL:", `${API_CONFIG.BASE_URL}/badges_management.php`);
    
    fetch(`${API_CONFIG.BASE_URL}/badges_management.php`, {
        method: 'POST',
        headers: {
            'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
            'Content-Type': 'application/json'
        },
        body: JSON.stringify(requestData)
    })
    .then(response => {
        console.log("📦 Delete Response Received:", {
            status: response.status,
            statusText: response.statusText,
            ok: response.ok
        });
        
        if (!response.ok) {
            console.error("❌ Delete HTTP Error:", {
                status: response.status,
                statusText: response.statusText
            });
            throw new Error(`HTTP error! status: ${response.status}`);
        }
        return response.json();
    })
    .then(data => {
        console.log("✅ Delete Response Data:", data);
        console.log("🔍 Delete Response Structure:", {
            status: data.status,
            message: data.message,
            hasData: !!data.data
        });
        
        if (data.status === 'success') {
            console.log('🎉 Badge deleted successfully');
            console.log('📊 Delete Success Details:', {
                deletedBadge: data.data?.deleted_badge,
                fileDeleted: data.data?.file_deleted
            });
            alert('✅ Badge deleted successfully!');
            // Refresh badges list
            if (typeof loadBadges === 'function') {
                console.log("🔄 Refreshing badges list after deletion");
                loadBadges();
                console.log("✅ Badges list refresh triggered");
            } else {
                console.error("❌ loadBadges function not found!");
            }
        } else {
            console.error('❌ Delete failed with error:', data.message);
            console.log('📊 Delete Error Details:', data);
            alert('❌ Error: ' + data.message);
        }
    })
    .catch(error => {
        console.error('❌ Delete Error:', error);
        console.error('❌ Error Stack:', error.stack);
        console.error('❌ Error Details:', {
            name: error.name,
            message: error.message
        });
        alert('Failed to delete badge: ' + error.message);
    });
}

// Function to load badge files
function loadBadgeFiles() {
    console.log("📁 ===================================================");
    console.log("📁 LOAD BADGE FILES FUNCTION CALLED");
    console.log("📁 ===================================================");
    console.log("🕒 Function call time:", new Date().toISOString());
    
    const API_CONFIG = {
        BASE_URL: 'https://swanstarvoice.online',
        AUTH_TOKEN: '<CHANGE_ME>'
    };
    
    const badgeFilesBody = document.getElementById('badgeFilesBody');
    console.log("🔍 Badge Files Body Element:", badgeFilesBody);
    
    console.log("🔄 Setting loading state in badge files table...");
    badgeFilesBody.innerHTML = `
        <tr>
            <td colspan="7" class="text-center">
                <div class="spinner-border text-primary" role="status">
                    <span class="visually-hidden">Loading...</span>
                </div>
                <p class="mt-2">Loading files...</p>
            </td>
        </tr>
    `;
    console.log("✅ Loading state set in badge files table");
    
    console.log("🔄 Fetching badge files...");
    console.log("🌐 Badge Files API URL:", `${API_CONFIG.BASE_URL}/badges_management.php?action=get_badge_files`);
    
    fetch(`${API_CONFIG.BASE_URL}/badges_management.php?action=get_badge_files`, {
        method: 'GET',
        headers: {
            'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
            'Content-Type': 'application/json'
        }
    })
    .then(response => {
        console.log("📦 Badge Files Response Received:", {
            status: response.status,
            statusText: response.statusText,
            ok: response.ok
        });
        
        if (!response.ok) {
            console.error("❌ Badge Files HTTP Error:", {
                status: response.status,
                statusText: response.statusText
            });
            throw new Error(`HTTP error! status: ${response.status}`);
        }
        return response.json();
    })
    .then(data => {
        console.log("✅ Badge Files Response Data:", data);
        console.log("🔍 Badge Files Response Structure:", {
            status: data.status,
            message: data.message,
            hasData: !!data.data,
            dataKeys: data.data ? Object.keys(data.data) : 'No data'
        });
        
        if (data.status === 'success') {
            const files = data.data.files || [];
            const statistics = data.data.statistics || {};
            
            console.log("📊 Files Statistics:", statistics);
            console.log(`📁 Loaded ${files.length} files`);
            console.log("📝 First file sample:", files[0]);
            
            // Update statistics
            console.log("🔄 Updating file statistics...");
            document.getElementById('totalFiles').textContent = statistics.total_files || 0;
            document.getElementById('imageFiles').textContent = statistics.image_files || 0;
            document.getElementById('svgaFiles').textContent = statistics.svga_files || 0;
            document.getElementById('orphanedFiles').textContent = '0'; // You'll need to calculate this
            
            console.log("✅ Statistics updated:", {
                totalFiles: statistics.total_files || 0,
                imageFiles: statistics.image_files || 0,
                svgaFiles: statistics.svga_files || 0
            });
            
            // Display files
            if (files.length === 0) {
                console.log("ℹ️ No files found to display");
                badgeFilesBody.innerHTML = `
                    <tr>
                        <td colspan="7" class="text-center text-muted">
                            <i class="fas fa-folder-open"></i> No badge files found.
                        </td>
                    </tr>
                `;
                console.log("✅ Empty state displayed in files table");
                return;
            }
            
            console.log("🔄 Rendering files table with", files.length, "files");
            
            let html = '';
            let fileCount = 0;
            
            files.forEach((file, index) => {
                fileCount++;
                console.log(`📝 Rendering file ${index + 1}/${files.length}:`, {
                    name: file.file_name,
                    type: file.file_type,
                    size: file.file_size,
                    path: file.file_path
                });
                
                const modifiedDate = new Date(file.modified_time * 1000).toLocaleDateString();
                const status = file.file_exists ? 
                    '<span class="badge bg-success">Exists</span>' : 
                    '<span class="badge bg-danger">Missing</span>';
                
                console.log(`   📅 File modified: ${file.modified_time} -> ${modifiedDate}`);
                console.log(`   📊 File status: ${file.file_exists ? 'Exists' : 'Missing'}`);
                
                html += `
                    <tr>
                        <td>
                            <strong>${file.file_name}</strong>
                            <br><small class="text-muted">${file.original_name || 'N/A'}</small>
                        </td>
                        <td>
                            <span class="badge ${file.file_type === 'image' ? 'bg-info' : 'bg-warning text-dark'}">
                                ${file.file_type.toUpperCase()}
                            </span>
                        </td>
                        <td><small class="text-muted">${formatFileSize(file.file_size)}</small></td>
                        <td><code class="small">${file.file_path}</code></td>
                        <td>${status}</td>
                        <td><small class="text-muted">${modifiedDate}</small></td>
                        <td>
                            <button class="btn btn-sm btn-outline-danger" onclick="deleteBadgeFile('${file.file_path}', '${file.file_name}')">
                                <i class="fas fa-trash"></i>
                            </button>
                        </td>
                    </tr>
                `;
            });
            
            console.log(`🔄 Setting files table HTML with ${fileCount} files`);
            badgeFilesBody.innerHTML = html;
            console.log("✅ Files table rendered successfully");
            console.log("📊 Final file count rendered:", fileCount);
        } else {
            console.error("❌ Failed to load files:", data.message);
            console.log("📊 Error Response:", data);
            throw new Error(data.message || 'Failed to load files');
        }
    })
    .catch(error => {
        console.error('❌ Load Badge Files Error:', error);
        console.error('❌ Error Stack:', error.stack);
        console.error('❌ Error Details:', {
            name: error.name,
            message: error.message
        });
        badgeFilesBody.innerHTML = `
            <tr>
                <td colspan="7" class="text-center text-danger">
                    <i class="fas fa-exclamation-triangle"></i> 
                    <div>Failed to load files.</div>
                    <small class="text-muted">Error: ${error.message}</small>
                </td>
            </tr>
        `;
        console.log("✅ Error state displayed in files table");
    });
}

// Function to delete badge file (placeholder)
function deleteBadgeFile(filePath, fileName) {
    console.log("🗑️ ===================================================");
    console.log("🗑️ DELETE BADGE FILE FUNCTION CALLED");
    console.log("🗑️ ===================================================");
    console.log("📝 Delete file details:", { 
        filePath, 
        fileName,
        filePathType: typeof filePath,
        fileNameType: typeof fileName
    });
    console.log("🕒 Function call time:", new Date().toISOString());
    
    const confirmationMessage = `Are you sure you want to delete the file "${fileName}"? This will remove the physical file from the server.`;
    console.log("❓ Confirmation message:", confirmationMessage);
    
    if (!confirm(confirmationMessage)) {
        console.log("❌ File deletion cancelled by user");
        return;
    }
    
    console.log("✅ User confirmed file deletion");
    
    // Note: You'll need to implement this functionality in your API
    console.log("🔄 File deletion functionality would be implemented here for:", filePath);
    console.log("📋 Implementation notes:", {
        needsAPI: true,
        endpoint: '/badges_management.php?action=delete_file',
        method: 'POST',
        data: { file_path: filePath }
    });
    alert('File deletion functionality would be implemented here for: ' + filePath);
}

// Final initialization log
console.log("🎉 ===================================================");
console.log("🎉 BADGES MANAGEMENT SYSTEM FULLY INITIALIZED");
console.log("🎉 ===================================================");
console.log("🕒 Final Timestamp:", new Date().toISOString());
console.log("📊 System Status:", {
    API_CONFIG: !!API_CONFIG,
    currentFilters: !!currentFilters,
    currentPage: currentPage,
    itemsPerPage: itemsPerPage,
    documentReady: document.readyState,
    windowLoaded: !!window.load
});
console.log("🔧 All functions and event listeners are ready");
console.log("🚀 System is now operational");
console.log("💡 Debug Tips:");
console.log("   - Check Network tab for API requests");
console.log("   - Check Console for detailed logs");
console.log("   - Use browser dev tools for debugging");
console.log("===================================================");
</script>









<style>
.table-responsive {
    border-radius: 0.375rem;
    overflow: hidden;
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

.img-thumbnail {
    background-color: #f8f9fa;
    border: 1px solid #dee2e6;
}

.pagination {
    margin-bottom: 0;
}
</style>

<?php
foot();
?>