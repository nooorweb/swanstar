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
    <title>Custom Room Themes Management</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        .theme-card {
            border: 1px solid #dee2e6;
            border-radius: 8px;
            overflow: hidden;
            transition: transform 0.2s;
        }
        .theme-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        .theme-image {
            width: 100%;
            height: 200px;
            object-fit: cover;
        }
        .status-badge {
            padding: 4px 12px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 600;
        }
        .status-pending { background: #ffc107; color: #000; }
        .status-approved { background: #28a745; color: #fff; }
        .status-rejected { background: #dc3545; color: #fff; }
    </style>
</head>
<body>
    <div class="container-fluid">
        <h1 class="mb-4"><i class="fas fa-palette"></i> Custom Room Themes Management</h1>
        
        <!-- Stats Cards -->
        <div class="row mb-4">
            <div class="col-md-3">
                <div class="card bg-primary text-white">
                    <div class="card-body text-center">
                        <h6>Total Themes</h6>
                        <h3 id="totalThemes">0</h3>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card bg-warning text-dark">
                    <div class="card-body text-center">
                        <h6>Pending Approval</h6>
                        <h3 id="pendingThemes">0</h3>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card bg-success text-white">
                    <div class="card-body text-center">
                        <h6>Approved</h6>
                        <h3 id="approvedThemes">0</h3>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card bg-info text-white">
                    <div class="card-body text-center">
                        <h6>Total Revenue</h6>
                        <h3 id="totalRevenue">0</h3>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Tabs -->
        <ul class="nav nav-tabs mb-4" id="themeTabs" role="tablist">
            <li class="nav-item">
                <a class="nav-link active" id="pending-tab" data-toggle="tab" href="#pending" role="tab">
                    <i class="fas fa-clock"></i> Pending Approval
                    <span class="badge badge-warning ml-2" id="pendingCount">0</span>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" id="all-tab" data-toggle="tab" href="#all" role="tab">
                    <i class="fas fa-list"></i> All Themes
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" id="admin-tab" data-toggle="tab" href="#admin" role="tab">
                    <i class="fas fa-plus"></i> Create Admin Theme
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" id="history-tab" data-toggle="tab" href="#history" role="tab">
                    <i class="fas fa-history"></i> Purchase History
                </a>
            </li>
        </ul>
        
        <!-- Tab Content -->
        <div class="tab-content" id="themeTabContent">
            <!-- Pending Approval Tab -->
            <div class="tab-pane fade show active" id="pending" role="tabpanel">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5>Pending Theme Approvals</h5>
                        <div class="d-flex align-items-center" style="gap: 15px;">
                            <div class="custom-control custom-checkbox">
                                <input type="checkbox" class="custom-control-input" id="selectAllThemes" onclick="toggleAllThemes(this)">
                                <label class="custom-control-label" for="selectAllThemes" style="margin-right: 10px;">Select All</label>
                            </div>
                            <button class="btn btn-sm btn-success" onclick="showBulkApprovalModal()" id="btnApproveSelected" style="display:none;">
                                <i class="fas fa-check-double"></i> Approve Selected
                            </button>
                            <button class="btn btn-sm btn-primary" onclick="loadPendingThemes()">
                                <i class="fas fa-sync-alt"></i> Refresh
                            </button>
                        </div>
                    </div>
                    <div class="card-body">
                        <div id="pendingThemesContainer" class="row">
                            <div class="col-12 text-center py-5">
                                <i class="fas fa-spinner fa-spin fa-2x"></i>
                                <p>Loading pending themes...</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- All Themes Tab -->
            <div class="tab-pane fade" id="all" role="tabpanel">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5>All Themes</h5>
                        <div class="d-flex gap-2">
                            <select class="form-control form-control-sm" id="filterStatus" onchange="loadAllThemes()">
                                <option value="">All Status</option>
                                <option value="pending">Pending</option>
                                <option value="approved">Approved</option>
                                <option value="rejected">Rejected</option>
                            </select>
                            <select class="form-control form-control-sm" id="filterType" onchange="loadAllThemes()">
                                <option value="">All Types</option>
                                <option value="user_upload">User Upload</option>
                                <option value="admin_official">Admin Official</option>
                            </select>
                            <button class="btn btn-sm btn-primary" onclick="loadAllThemes()">
                                <i class="fas fa-sync-alt"></i> Refresh
                            </button>
                        </div>
                    </div>
                    <div class="card-body">
                        <div id="allThemesContainer" class="row">
                            <div class="col-12 text-center py-5">
                                <i class="fas fa-spinner fa-spin fa-2x"></i>
                                <p>Loading themes...</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Create Admin Theme Tab -->
            <div class="tab-pane fade" id="admin" role="tabpanel">
                <div class="card">
                    <div class="card-header">
                        <h5>Create Admin Official Theme</h5>
                    </div>
                    <div class="card-body">
                        <form id="createAdminThemeForm" enctype="multipart/form-data">
                            <div class="form-group">
                                <label>Theme Name *</label>
                                <input type="text" class="form-control" id="adminThemeName" required>
                            </div>
                            <div class="form-group">
                                <label>Description</label>
                                <textarea class="form-control" id="adminThemeDescription" rows="3"></textarea>
                            </div>
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Price (Gold Coins) *</label>
                                        <input type="number" class="form-control" id="adminThemePrice" value="0" min="0" step="0.01" required>
                                        <small class="form-text text-muted">Set to 0 for free theme</small>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Validity (Days) *</label>
                                        <input type="number" class="form-control" id="adminThemeValidity" value="7" min="1" required>
                                    </div>
                                </div>
                            </div>
                            <div class="form-group">
                                <label>Theme Image * (JPG, PNG, GIF - Max 10MB)</label>
                                <input type="file" class="form-control-file" id="adminThemeImage" accept="image/*" required>
                                <div id="adminThemePreview" class="mt-2"></div>
                            </div>
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-plus"></i> Create Theme
                            </button>
                        </form>
                    </div>
                </div>
            </div>
            
            <!-- Purchase History Tab -->
            <div class="tab-pane fade" id="history" role="tabpanel">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5>Purchase History</h5>
                        <button class="btn btn-sm btn-primary" onclick="loadPurchaseHistory()">
                            <i class="fas fa-sync-alt"></i> Refresh
                        </button>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>User</th>
                                        <th>Theme</th>
                                        <th>Room</th>
                                        <th>Coins Paid</th>
                                        <th>Purchased At</th>
                                        <th>Expired At</th>
                                    </tr>
                                </thead>
                                <tbody id="purchaseHistoryTable">
                                    <tr>
                                        <td colspan="6" class="text-center">
                                            <i class="fas fa-spinner fa-spin"></i> Loading...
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
    
    <!-- Approval Modal -->
    <div class="modal fade" id="approvalModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Approve Theme</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close" onclick="$('#approvalModal').modal('hide');">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <form id="approvalForm">
                        <input type="hidden" id="approvalThemeId">
                        <div class="form-group">
                            <label>Admin Message (Optional)</label>
                            <textarea class="form-control" id="approvalMessage" rows="3"></textarea>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal" onclick="$('#approvalModal').modal('hide');">Cancel</button>
                    <button type="button" class="btn btn-success" onclick="approveTheme()">
                        <i class="fas fa-check"></i> Approve
                    </button>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Bulk Approval Modal -->
    <div class="modal fade" id="bulkApprovalModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Approve Selected Themes</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close" onclick="$('#bulkApprovalModal').modal('hide');">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <p>Are you sure you want to approve <strong id="bulkApprovalCount">0</strong> selected themes?</p>
                    <form id="bulkApprovalForm">
                        <div class="form-group">
                            <label>Admin Message for All (Optional)</label>
                            <textarea class="form-control" id="bulkApprovalMessage" rows="3"></textarea>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal" onclick="$('#bulkApprovalModal').modal('hide');">Cancel</button>
                    <button type="button" class="btn btn-success" onclick="approveSelectedThemes()" id="btnConfirmBulkApprove">
                        <i class="fas fa-check-double"></i> Approve All Selected
                    </button>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Rejection Modal -->
    <div class="modal fade" id="rejectionModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title">Reject Theme</h5>
                    <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close" onclick="$('#rejectionModal').modal('hide');">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <form id="rejectionForm">
                        <input type="hidden" id="rejectionThemeId">
                        <div class="alert alert-warning">
                            <i class="fas fa-exclamation-triangle"></i> 
                            <strong>Note:</strong> 15,000 coins are non-refundable.
                        </div>
                        <div class="form-group">
                            <label>Rejection Reason *</label>
                            <textarea class="form-control" id="rejectionReason" rows="3" required></textarea>
                        </div>
                        <div class="form-group">
                            <label>Admin Message (Optional)</label>
                            <textarea class="form-control" id="rejectionMessage" rows="3"></textarea>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal" onclick="$('#rejectionModal').modal('hide');">Cancel</button>
                    <button type="button" class="btn btn-danger" onclick="rejectTheme()">
                        <i class="fas fa-times"></i> Reject
                    </button>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Edit Theme Modal -->
    <div class="modal fade" id="editThemeModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Admin Theme</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close" onclick="$('#editThemeModal').modal('hide');">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <form id="editThemeForm" enctype="multipart/form-data">
                        <input type="hidden" id="editThemeId">
                        <div class="form-group">
                            <label>Theme Name *</label>
                            <input type="text" class="form-control" id="editThemeName" required>
                        </div>
                        <div class="form-group">
                            <label>Description</label>
                            <textarea class="form-control" id="editThemeDescription" rows="3"></textarea>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label>Price (Gold Coins) *</label>
                                    <input type="number" class="form-control" id="editThemePrice" min="0" step="0.01" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label>Validity (Days) *</label>
                                    <input type="number" class="form-control" id="editThemeValidity" min="1" required>
                                </div>
                            </div>
                        </div>
                        <div class="form-group">
                            <label>Status</label>
                            <select class="form-control" id="editThemeIsActive">
                                <option value="1">Active</option>
                                <option value="0">Inactive</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Update Theme Image (Optional)</label>
                            <input type="file" class="form-control-file" id="editThemeImage" accept="image/*">
                            <div id="editThemePreview" class="mt-2"></div>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal" onclick="$('#editThemeModal').modal('hide');">Cancel</button>
                    <button type="button" class="btn btn-primary" onclick="updateTheme()">
                        <i class="fas fa-save"></i> Update Theme
                    </button>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Delete Theme Modal -->
    <div class="modal fade" id="deleteThemeModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title">Delete Theme</h5>
                    <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close" onclick="$('#deleteThemeModal').modal('hide');">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <form id="deleteThemeForm">
                        <input type="hidden" id="deleteThemeId">
                        <div class="alert alert-warning">
                            <i class="fas fa-exclamation-triangle"></i> 
                            <strong>Warning:</strong> This action cannot be undone!
                        </div>
                        <p>Are you sure you want to delete the theme: <strong id="deleteThemeName"></strong>?</p>
                        <p class="text-muted small">Note: Theme cannot be deleted if it's currently in use by active purchases.</p>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal" onclick="$('#deleteThemeModal').modal('hide');">Cancel</button>
                    <button type="button" class="btn btn-danger" onclick="deleteTheme()">
                        <i class="fas fa-trash"></i> Delete Theme
                    </button>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        // Ensure jQuery and Bootstrap are loaded
        if (typeof jQuery === 'undefined') {
            console.error('jQuery is not loaded');
        }
        
        // Helper function to close modals
        function closeModal(modalId) {
            $('#' + modalId).modal('hide');
        }
        
        // Add click handlers for all close buttons as backup
        $(document).ready(function() {
            // Close modals on close button click
            $('.modal .close').on('click', function() {
                $(this).closest('.modal').modal('hide');
            });
            
            // Close modals on cancel button click
            $('.modal .btn-secondary[data-dismiss="modal"]').on('click', function() {
                $(this).closest('.modal').modal('hide');
            });
            
            // Close modals when clicking outside
            $('.modal').on('click', function(e) {
                if ($(e.target).hasClass('modal')) {
                    $(this).modal('hide');
                }
            });
        });
    </script>
    
    <script>
        const API_BASE = 'https://swanstarvoice.online/admin_custom_themes_api.php';
        
        // Load stats on page load
        window.onload = function() {
            loadStats();
            loadPendingThemes();
        };
        
        // Load statistics
        async function loadStats() {
            try {
                const response = await fetch(`${API_BASE}?action=get_stats`);
                const result = await response.json();
                
                if (result.status === 'success') {
                    document.getElementById('totalThemes').textContent = result.data.total_themes;
                    document.getElementById('pendingThemes').textContent = result.data.pending_themes;
                    document.getElementById('approvedThemes').textContent = result.data.approved_themes;
                    document.getElementById('totalRevenue').textContent = 
                        new Intl.NumberFormat().format(result.data.total_revenue || 0);
                    document.getElementById('pendingCount').textContent = result.data.pending_themes;
                }
            } catch (error) {
                console.error('Error loading stats:', error);
            }
        }
        
        // Load pending themes
        async function loadPendingThemes() {
            const container = document.getElementById('pendingThemesContainer');
            container.innerHTML = '<div class="col-12 text-center py-5"><i class="fas fa-spinner fa-spin fa-2x"></i><p>Loading...</p></div>';
            
            // Reset bulk selection
            document.getElementById('selectAllThemes').checked = false;
            updateBulkApproveButton();
            
            try {
                const response = await fetch(`${API_BASE}?action=get_pending_themes`);
                const result = await response.json();
                
                if (result.status === 'success') {
                    if (result.data.length === 0) {
                        container.innerHTML = '<div class="col-12 text-center py-5"><p>No pending themes</p></div>';
                        return;
                    }
                    
                    let html = '';
                    result.data.forEach(theme => {
                        html += `
                            <div class="col-md-4 mb-4">
                                <div class="theme-card position-relative">
                                    <div class="position-absolute" style="top: 10px; left: 10px; z-index: 10;">
                                        <div class="custom-control custom-checkbox" style="background: rgba(255,255,255,0.8); padding: 5px; border-radius: 4px; padding-left: 2rem;">
                                            <input type="checkbox" class="custom-control-input theme-checkbox" id="theme_chk_${theme.theme_id}" value="${theme.theme_id}" onchange="updateBulkApproveButton()">
                                            <label class="custom-control-label" for="theme_chk_${theme.theme_id}"></label>
                                        </div>
                                    </div>
                                    <img src="${theme.theme_image}" class="theme-image" alt="${theme.name}">
                                    <div class="card-body">
                                        <h6>${theme.name}</h6>
                                        <p class="text-muted small">${theme.description || 'No description'}</p>
                                        <p class="small"><strong>User:</strong> ${theme.user.username || 'N/A'}</p>
                                        <p class="small"><strong>Price:</strong> ${theme.price_coins} coins</p>
                                        <div class="d-flex gap-2 mt-3">
                                            <button class="btn btn-sm btn-success flex-fill" onclick="showApprovalModal(${theme.theme_id})">
                                                <i class="fas fa-check"></i> Approve
                                            </button>
                                            <button class="btn btn-sm btn-danger flex-fill" onclick="showRejectionModal(${theme.theme_id})">
                                                <i class="fas fa-times"></i> Reject
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        `;
                    });
                    container.innerHTML = html;
                }
            } catch (error) {
                container.innerHTML = '<div class="col-12 alert alert-danger">Error loading themes</div>';
                console.error('Error:', error);
            }
        }
        
        // Bulk Approval Functions
        function toggleAllThemes(source) {
            const checkboxes = document.querySelectorAll('.theme-checkbox');
            checkboxes.forEach(cb => cb.checked = source.checked);
            updateBulkApproveButton();
        }
        
        function updateBulkApproveButton() {
            const checkedCount = document.querySelectorAll('.theme-checkbox:checked').length;
            const btn = document.getElementById('btnApproveSelected');
            const selectAllCb = document.getElementById('selectAllThemes');
            const allCount = document.querySelectorAll('.theme-checkbox').length;
            
            if (checkedCount > 0) {
                btn.style.display = 'inline-block';
                btn.innerHTML = `<i class="fas fa-check-double"></i> Approve Selected (${checkedCount})`;
            } else {
                btn.style.display = 'none';
            }
            
            if (checkedCount === allCount && allCount > 0) {
                selectAllCb.checked = true;
            } else {
                selectAllCb.checked = false;
            }
        }
        
        function showBulkApprovalModal() {
            const checkedCount = document.querySelectorAll('.theme-checkbox:checked').length;
            if (checkedCount === 0) return;
            
            document.getElementById('bulkApprovalCount').textContent = checkedCount;
            document.getElementById('bulkApprovalMessage').value = '';
            $('#bulkApprovalModal').modal('show');
        }
        
        async function approveSelectedThemes() {
            const checkboxes = document.querySelectorAll('.theme-checkbox:checked');
            if (checkboxes.length === 0) return;
            
            const message = document.getElementById('bulkApprovalMessage').value;
            const btn = document.getElementById('btnConfirmBulkApprove');
            const originalBtnHtml = btn.innerHTML;
            
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Processing...';
            
            let successCount = 0;
            let errorCount = 0;
            
            // Process approvals sequentially to avoid overwhelming the server
            for (let i = 0; i < checkboxes.length; i++) {
                const themeId = checkboxes[i].value;
                const formData = new FormData();
                formData.append('action', 'approve_theme');
                formData.append('theme_id', themeId);
                formData.append('admin_message', message);
                
                try {
                    const response = await fetch(API_BASE, {
                        method: 'POST',
                        body: formData
                    });
                    const result = await response.json();
                    if (result.status === 'success') {
                        successCount++;
                    } else {
                        errorCount++;
                        console.error('Error approving theme', themeId, ':', result.message);
                    }
                } catch (error) {
                    errorCount++;
                    console.error('Error approving theme', themeId, ':', error);
                }
            }
            
            btn.disabled = false;
            btn.innerHTML = originalBtnHtml;
            $('#bulkApprovalModal').modal('hide');
            
            if (errorCount > 0) {
                alert(`Approved ${successCount} themes. Failed to approve ${errorCount} themes. Check console for details.`);
            } else {
                alert(`Successfully approved ${successCount} themes!`);
            }
            
            loadPendingThemes();
            loadStats();
        }
        
        // Load all themes
        async function loadAllThemes() {
            const container = document.getElementById('allThemesContainer');
            const status = document.getElementById('filterStatus').value;
            const type = document.getElementById('filterType').value;
            
            container.innerHTML = '<div class="col-12 text-center py-5"><i class="fas fa-spinner fa-spin fa-2x"></i><p>Loading...</p></div>';
            
            try {
                let url = `${API_BASE}?action=get_all_themes`;
                if (status) url += `&status=${status}`;
                if (type) url += `&theme_type=${type}`;
                
                const response = await fetch(url);
                const result = await response.json();
                
                if (result.status === 'success') {
                    if (result.data.length === 0) {
                        container.innerHTML = '<div class="col-12 text-center py-5"><p>No themes found</p></div>';
                        return;
                    }
                    
                    let html = '';
                    result.data.forEach(theme => {
                        const statusClass = `status-${theme.status}`;
                        html += `
                            <div class="col-md-4 mb-4">
                                <div class="theme-card">
                                    <img src="${theme.theme_image}" class="theme-image" alt="${theme.name}">
                                    <div class="card-body">
                                        <div class="d-flex justify-content-between align-items-center mb-2">
                                            <h6>${theme.name}</h6>
                                            <span class="status-badge ${statusClass}">${theme.status}</span>
                                        </div>
                                        <p class="text-muted small">${theme.description || 'No description'}</p>
                                        <p class="small"><strong>Type:</strong> ${theme.theme_type}</p>
                                        <p class="small"><strong>Price:</strong> ${theme.price_coins} coins</p>
                                        <p class="small"><strong>Validity:</strong> ${theme.validity_days} days</p>
                                        <p class="small"><strong>Active Rooms:</strong> ${theme.stats.active_rooms}</p>
                                        <p class="small"><strong>Purchases:</strong> ${theme.stats.purchase_count}</p>
                                        <div class="d-flex gap-2 mt-3">
                                            <button class="btn btn-sm btn-info" onclick="viewThemeDetails(${theme.theme_id})">
                                                <i class="fas fa-eye"></i> Details
                                            </button>
                                            ${theme.theme_type === 'admin_official' ? `
                                                <button class="btn btn-sm btn-warning" onclick="showEditThemeModal(${theme.theme_id})">
                                                    <i class="fas fa-edit"></i> Edit
                                                </button>
                                                <button class="btn btn-sm btn-danger" onclick="showDeleteThemeModal(${theme.theme_id}, '${theme.name}')">
                                                    <i class="fas fa-trash"></i> Delete
                                                </button>
                                            ` : ''}
                                        </div>
                                    </div>
                                </div>
                            </div>
                        `;
                    });
                    container.innerHTML = html;
                }
            } catch (error) {
                container.innerHTML = '<div class="col-12 alert alert-danger">Error loading themes</div>';
                console.error('Error:', error);
            }
        }
        
        // Show approval modal
        function showApprovalModal(themeId) {
            document.getElementById('approvalThemeId').value = themeId;
            $('#approvalModal').modal('show');
        }
        
        // Show rejection modal
        function showRejectionModal(themeId) {
            document.getElementById('rejectionThemeId').value = themeId;
            $('#rejectionModal').modal('show');
        }
        
        // Approve theme
        async function approveTheme() {
            const themeId = document.getElementById('approvalThemeId').value;
            const message = document.getElementById('approvalMessage').value;
            
            const formData = new FormData();
            formData.append('action', 'approve_theme');
            formData.append('theme_id', themeId);
            formData.append('admin_message', message);
            
            try {
                const response = await fetch(API_BASE, {
                    method: 'POST',
                    body: formData
                });
                
                const result = await response.json();
                
                if (result.status === 'success') {
                    alert('Theme approved successfully!');
                    $('#approvalModal').modal('hide');
                    loadPendingThemes();
                    loadStats();
                } else {
                    alert('Error: ' + result.message);
                }
            } catch (error) {
                alert('Error approving theme: ' + error.message);
            }
        }
        
        // Reject theme
        async function rejectTheme() {
            const themeId = document.getElementById('rejectionThemeId').value;
            const reason = document.getElementById('rejectionReason').value;
            const message = document.getElementById('rejectionMessage').value;
            
            if (!reason) {
                alert('Rejection reason is required');
                return;
            }
            
            const formData = new FormData();
            formData.append('action', 'reject_theme');
            formData.append('theme_id', themeId);
            formData.append('rejection_reason', reason);
            formData.append('admin_message', message);
            
            try {
                const response = await fetch(API_BASE, {
                    method: 'POST',
                    body: formData
                });
                
                const result = await response.json();
                
                if (result.status === 'success') {
                    alert('Theme rejected successfully!');
                    $('#rejectionModal').modal('hide');
                    loadPendingThemes();
                    loadStats();
                } else {
                    alert('Error: ' + result.message);
                }
            } catch (error) {
                alert('Error rejecting theme: ' + error.message);
            }
        }
        
        // Create admin theme
        document.getElementById('createAdminThemeForm').addEventListener('submit', async function(e) {
            e.preventDefault();
            
            const formData = new FormData();
            formData.append('action', 'create_admin_theme');
            formData.append('name', document.getElementById('adminThemeName').value);
            formData.append('description', document.getElementById('adminThemeDescription').value);
            formData.append('price_coins', document.getElementById('adminThemePrice').value);
            formData.append('validity_days', document.getElementById('adminThemeValidity').value);
            formData.append('theme_image', document.getElementById('adminThemeImage').files[0]);
            
            try {
                const response = await fetch(API_BASE, {
                    method: 'POST',
                    body: formData
                });
                
                const result = await response.json();
                
                if (result.status === 'success') {
                    alert('Admin theme created successfully!');
                    this.reset();
                    document.getElementById('adminThemePreview').innerHTML = '';
                    loadAllThemes();
                    loadStats();
                } else {
                    alert('Error: ' + result.message);
                }
            } catch (error) {
                alert('Error creating theme: ' + error.message);
            }
        });
        
        // Preview admin theme image
        document.getElementById('adminThemeImage').addEventListener('change', function(e) {
            const file = e.target.files[0];
            if (file) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    document.getElementById('adminThemePreview').innerHTML = 
                        `<img src="${e.target.result}" class="img-thumbnail" style="max-height: 200px;">`;
                };
                reader.readAsDataURL(file);
            }
        });
        
        // Load purchase history
        async function loadPurchaseHistory() {
            const tbody = document.getElementById('purchaseHistoryTable');
            tbody.innerHTML = '<tr><td colspan="6" class="text-center"><i class="fas fa-spinner fa-spin"></i> Loading...</td></tr>';
            
            try {
                const response = await fetch(`${API_BASE}?action=get_purchase_history`);
                const result = await response.json();
                
                if (result.status === 'success') {
                    if (result.data.length === 0) {
                        tbody.innerHTML = '<tr><td colspan="6" class="text-center">No purchase history</td></tr>';
                        return;
                    }
                    
                    let html = '';
                    result.data.forEach(purchase => {
                        html += `
                            <tr>
                                <td>${purchase.username} (${purchase.user_id})</td>
                                <td>${purchase.theme_name}</td>
                                <td>${purchase.room_name || 'N/A'} (${purchase.room_code || 'N/A'})</td>
                                <td>${purchase.coins_paid}</td>
                                <td>${new Date(purchase.purchased_at).toLocaleString()}</td>
                                <td>${purchase.expired_at ? new Date(purchase.expired_at).toLocaleString() : 'N/A'}</td>
                            </tr>
                        `;
                    });
                    tbody.innerHTML = html;
                }
            } catch (error) {
                tbody.innerHTML = '<tr><td colspan="6" class="text-center alert alert-danger">Error loading history</td></tr>';
            }
        }
        
        // View theme details
        async function viewThemeDetails(themeId) {
            try {
                const response = await fetch(`${API_BASE}?action=get_theme_details&theme_id=${themeId}`);
                const result = await response.json();
                
                if (result.status === 'success') {
                    const theme = result.data;
                    alert(`Theme Details:\n\nName: ${theme.name}\nType: ${theme.theme_type}\nStatus: ${theme.status}\nPrice: ${theme.price_coins} coins\nValidity: ${theme.validity_days} days`);
                }
            } catch (error) {
                alert('Error loading theme details');
            }
        }
        
        // Show edit theme modal
        async function showEditThemeModal(themeId) {
            try {
                const response = await fetch(`${API_BASE}?action=get_theme_details&theme_id=${themeId}`);
                const result = await response.json();
                
                if (result.status === 'success') {
                    const theme = result.data;
                    document.getElementById('editThemeId').value = theme.theme_id;
                    document.getElementById('editThemeName').value = theme.name;
                    document.getElementById('editThemeDescription').value = theme.description || '';
                    document.getElementById('editThemePrice').value = theme.price_coins;
                    document.getElementById('editThemeValidity').value = theme.validity_days;
                    document.getElementById('editThemeIsActive').value = theme.is_active ? '1' : '0';
                    
                    // Show current image
                    if (theme.theme_image) {
                        document.getElementById('editThemePreview').innerHTML = 
                            `<img src="${theme.theme_image}" class="img-thumbnail" style="max-height: 200px;"><br><small>Current image</small>`;
                    }
                    
                    $('#editThemeModal').modal('show');
                } else {
                    alert('Error loading theme: ' + result.message);
                }
            } catch (error) {
                alert('Error loading theme: ' + error.message);
            }
        }
        
        // Update theme
        async function updateTheme() {
            const themeId = document.getElementById('editThemeId').value;
            
            const formData = new FormData();
            formData.append('action', 'update_admin_theme');
            formData.append('theme_id', themeId);
            formData.append('name', document.getElementById('editThemeName').value);
            formData.append('description', document.getElementById('editThemeDescription').value);
            formData.append('price_coins', document.getElementById('editThemePrice').value);
            formData.append('validity_days', document.getElementById('editThemeValidity').value);
            formData.append('is_active', document.getElementById('editThemeIsActive').value);
            
            // Add image if selected
            const imageFile = document.getElementById('editThemeImage').files[0];
            if (imageFile) {
                formData.append('theme_image', imageFile);
            }
            
            try {
                const response = await fetch(API_BASE, {
                    method: 'POST',
                    body: formData
                });
                
                const result = await response.json();
                
                if (result.status === 'success') {
                    alert('Theme updated successfully!');
                    $('#editThemeModal').modal('hide');
                    loadAllThemes();
                    loadStats();
                } else {
                    alert('Error: ' + result.message);
                }
            } catch (error) {
                alert('Error updating theme: ' + error.message);
            }
        }
        
        // Show delete theme modal
        function showDeleteThemeModal(themeId, themeName) {
            document.getElementById('deleteThemeId').value = themeId;
            document.getElementById('deleteThemeName').textContent = themeName;
            $('#deleteThemeModal').modal('show');
        }
        
        // Delete theme
        async function deleteTheme() {
            const themeId = document.getElementById('deleteThemeId').value;
            
            if (!confirm('Are you absolutely sure you want to delete this theme? This action cannot be undone!')) {
                return;
            }
            
            const formData = new FormData();
            formData.append('action', 'delete_theme');
            formData.append('theme_id', themeId);
            
            try {
                const response = await fetch(API_BASE, {
                    method: 'POST',
                    body: formData
                });
                
                const result = await response.json();
                
                if (result.status === 'success') {
                    alert('Theme deleted successfully!');
                    $('#deleteThemeModal').modal('hide');
                    loadAllThemes();
                    loadStats();
                } else {
                    alert('Error: ' + result.message);
                }
            } catch (error) {
                alert('Error deleting theme: ' + error.message);
            }
        }
        
        // Preview edit theme image
        document.getElementById('editThemeImage').addEventListener('change', function(e) {
            const file = e.target.files[0];
            if (file) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    document.getElementById('editThemePreview').innerHTML = 
                        `<img src="${e.target.result}" class="img-thumbnail" style="max-height: 200px;"><br><small>New image preview</small>`;
                };
                reader.readAsDataURL(file);
            }
        });
    </script>
    
    <?php foot(); ?>
</body>
</html>
