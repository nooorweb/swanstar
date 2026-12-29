<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

// Ensure logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: ../../../login/');
    exit();
}

head();
?>

<h1 class="mb-4">Feedback Management</h1>

<div class="card shadow-sm mb-4">
    <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
        <h5 class="mb-0"><i class="mdi mdi-comment-text-outline me-2"></i>All Feedback Submissions</h5>
        <button class="btn btn-light btn-sm" id="refreshFeedback">
            <i class="fas fa-sync-alt"></i> Refresh
        </button>
    </div>
    <div class="card-body">
        <!-- Filters -->
        <div class="row mb-3">
            <div class="col-md-3">
                <label class="form-label">Filter by Category</label>
                <select class="form-select" id="categoryFilter">
                    <option value="">All Categories</option>
                    <option value="App problems">App problems</option>
                    <option value="Suggestion">Suggestion</option>
                    <option value="Hashtag">Hashtag</option>
                    <option value="Recharge">Recharge</option>
                    <option value="Room">Room</option>
                    <option value="Others">Others</option>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label">Filter by Status</label>
                <select class="form-select" id="statusFilter">
                    <option value="">All Status</option>
                    <option value="pending">Pending</option>
                    <option value="reviewed">Reviewed</option>
                    <option value="resolved">Resolved</option>
                    <option value="rejected">Rejected</option>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label">Search</label>
                <input type="text" class="form-control" id="searchInput" placeholder="Search by user, description...">
            </div>
            <div class="col-md-3 d-flex align-items-end">
                <button class="btn btn-primary w-100" id="applyFilters">
                    <i class="fas fa-filter me-1"></i> Apply Filters
                </button>
            </div>
        </div>

        <div class="alert alert-info d-flex align-items-center mb-3" id="apiStatusAlert" style="display: none;">
            <i class="mdi mdi-information me-2"></i>
            <div>
                <strong>Status:</strong>
                <span id="apiStatus">Loading...</span>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-striped table-hover" id="feedbackTable">
                <thead class="table-dark">
                    <tr>
                        <th>ID</th>
                        <th>User</th>
                        <th>Category</th>
                        <th>Description</th>
                        <th>Screenshot</th>
                        <th>Status</th>
                        <th>Created At</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="feedbackTableBody">
                    <tr>
                        <td colspan="8" class="text-center">
                            <div class="spinner-border text-primary" role="status">
                                <span class="visually-hidden">Loading...</span>
                            </div>
                            <p class="mt-2">Loading feedback...</p>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <div class="d-flex justify-content-between align-items-center mt-3">
            <div class="text-muted" id="tableInfo">
                Showing 0 to 0 of 0 entries
            </div>
            <div id="pagination" class="d-flex gap-2">
                <!-- Pagination buttons will be generated here -->
            </div>
        </div>
    </div>
</div>

<!-- Update Status Modal -->
<div class="modal fade" id="updateStatusModal" tabindex="-1" aria-labelledby="updateStatusModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="updateStatusModalLabel">
                    <i class="mdi mdi-update me-2"></i>Update Feedback Status
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="feedbackInfo" class="mb-3 p-3 bg-light rounded">
                    <!-- Feedback info will be loaded here -->
                </div>
                
                <form id="updateStatusForm">
                    <input type="hidden" id="feedbackId" name="feedback_id">
                    
                    <div class="mb-3">
                        <label class="form-label"><strong>Status</strong></label>
                        <select class="form-select" id="newStatus" name="status" required>
                            <option value="pending">Pending</option>
                            <option value="reviewed">Reviewed</option>
                            <option value="resolved">Resolved</option>
                            <option value="rejected">Rejected</option>
                        </select>
                        <div class="form-text">Select the new status for this feedback</div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label"><strong>Admin Comment</strong></label>
                        <textarea class="form-control" id="adminComment" name="admin_comment" rows="4" 
                                  placeholder="Enter your comment about this feedback (optional)"></textarea>
                        <div class="form-text">Add a comment or note about this feedback</div>
                    </div>
                </form>
                
                <div id="updateResult" class="mt-3" style="display: none;"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="confirmUpdateBtn">
                    <i class="mdi mdi-check me-1"></i> Update Status
                </button>
            </div>
        </div>
    </div>
</div>

<!-- View Feedback Details Modal -->
<div class="modal fade" id="viewFeedbackModal" tabindex="-1" aria-labelledby="viewFeedbackModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-info text-white">
                <h5 class="modal-title" id="viewFeedbackModalLabel">
                    <i class="mdi mdi-eye me-2"></i>Feedback Details
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="feedbackDetailsContent">
                <!-- Feedback details will be loaded here -->
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
let allFeedback = [];
let filteredFeedback = [];
let currentPage = 1;
let itemsPerPage = 10;

$(document).ready(function() {
    loadFeedbackData();
    
    $('#refreshFeedback').click(function() {
        loadFeedbackData();
    });
    
    $('#applyFilters').click(function() {
        applyFilters();
    });
    
    $('#categoryFilter, #statusFilter').change(function() {
        applyFilters();
    });
    
    $('#searchInput').on('keyup', function(e) {
        if (e.key === 'Enter') {
            applyFilters();
        }
    });
    
    $('#confirmUpdateBtn').click(function() {
        updateFeedbackStatus();
    });
});

function loadFeedbackData() {
    showLoading();
    $('#apiStatusAlert').show();
    $('#apiStatus').text('Loading...');
    
    $.ajax({
        url: ((window.ADMIN_APP_CONFIG && window.ADMIN_APP_CONFIG.apiBaseUrl) ? window.ADMIN_APP_CONFIG.apiBaseUrl : window.location.origin) + '/get_all_feedback.php',
        method: 'GET',
        dataType: 'json',
        success: function(response) {
            hideLoading();
            
            if (response.status === 'success') {
                allFeedback = response.data.feedback || [];
                filteredFeedback = [...allFeedback];
                $('#apiStatus').text('Loaded ' + allFeedback.length + ' feedback entries');
                displayTableData();
            } else {
                $('#apiStatus').text('Error: ' + response.message);
                showError('Failed to load feedback data: ' + response.message);
            }
        },
        error: function(xhr, status, error) {
            hideLoading();
            $('#apiStatus').text('Error loading data');
            showError('Network error occurred while loading data');
        }
    });
}

function applyFilters() {
    const categoryFilter = $('#categoryFilter').val();
    const statusFilter = $('#statusFilter').val();
    const searchTerm = $('#searchInput').val().toLowerCase();
    
    filteredFeedback = allFeedback.filter(function(feedback) {
        let matchesCategory = true;
        if (categoryFilter) {
            matchesCategory = feedback.category === categoryFilter;
        }
        
        let matchesStatus = true;
        if (statusFilter) {
            matchesStatus = feedback.status === statusFilter;
        }
        
        let matchesSearch = true;
        if (searchTerm) {
            matchesSearch = 
                (feedback.username && feedback.username.toLowerCase().includes(searchTerm)) ||
                (feedback.email && feedback.email.toLowerCase().includes(searchTerm)) ||
                (feedback.description && feedback.description.toLowerCase().includes(searchTerm)) ||
                (feedback.category && feedback.category.toLowerCase().includes(searchTerm));
        }
        
        return matchesCategory && matchesStatus && matchesSearch;
    });
    
    currentPage = 1;
    displayTableData();
}

function displayTableData() {
    const start = (currentPage - 1) * itemsPerPage;
    const end = start + itemsPerPage;
    const pageData = filteredFeedback.slice(start, end);
    
    let tableHtml = '';
    
    if (pageData.length === 0) {
        tableHtml = '<tr><td colspan="8" class="text-center">No feedback found</td></tr>';
    } else {
        pageData.forEach(function(feedback) {
            const statusBadge = getStatusBadge(feedback.status);
            const description = feedback.description.length > 50 
                ? feedback.description.substring(0, 50) + '...' 
                : feedback.description;
            
            tableHtml += `
                <tr>
                    <td>${feedback.id}</td>
                    <td>
                        <div>
                            <strong>${feedback.username || 'N/A'}</strong><br>
                            <small class="text-muted">${feedback.email || 'N/A'}</small>
                        </div>
                    </td>
                    <td><span class="badge bg-secondary">${feedback.category}</span></td>
                    <td>${escapeHtml(description)}</td>
                    <td>
                        ${feedback.screenshot_url 
                            ? `<a href="${feedback.screenshot_url}" target="_blank" class="btn btn-sm btn-info">
                                <i class="mdi mdi-image"></i> View
                               </a>`
                            : '<span class="text-muted">No screenshot</span>'}
                    </td>
                    <td>${statusBadge}</td>
                    <td>${formatDate(feedback.created_at)}</td>
                    <td>
                        <button class="btn btn-sm btn-primary me-1" onclick="viewFeedback(${feedback.id})">
                            <i class="mdi mdi-eye"></i>
                        </button>
                        <button class="btn btn-sm btn-warning" onclick="openUpdateModal(${feedback.id})">
                            <i class="mdi mdi-update"></i>
                        </button>
                    </td>
                </tr>
            `;
        });
    }
    
    $('#feedbackTableBody').html(tableHtml);
    updatePagination();
    updateTableInfo();
}

function getStatusBadge(status) {
    const badges = {
        'pending': '<span class="badge bg-warning">Pending</span>',
        'reviewed': '<span class="badge bg-info">Reviewed</span>',
        'resolved': '<span class="badge bg-success">Resolved</span>',
        'rejected': '<span class="badge bg-danger">Rejected</span>'
    };
    return badges[status] || '<span class="badge bg-secondary">' + status + '</span>';
}

function formatDate(dateString) {
    if (!dateString) return 'N/A';
    const date = new Date(dateString);
    return date.toLocaleString();
}

function escapeHtml(text) {
    const map = {
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;'
    };
    return text.replace(/[&<>"']/g, function(m) { return map[m]; });
}

function viewFeedback(feedbackId) {
    const feedback = allFeedback.find(f => f.id === feedbackId);
    if (!feedback) {
        showError('Feedback not found');
        return;
    }
    
    const screenshotHtml = feedback.screenshot_url 
        ? `<div class="mb-3">
            <label class="form-label"><strong>Screenshot</strong></label>
            <div>
                <img src="${feedback.screenshot_url}" class="img-fluid rounded" alt="Screenshot" style="max-height: 400px;">
            </div>
        </div>`
        : '<p class="text-muted">No screenshot provided</p>';
    
    const detailsHtml = `
        <div class="row">
            <div class="col-md-6 mb-3">
                <label class="form-label"><strong>Feedback ID</strong></label>
                <p>${feedback.id}</p>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label"><strong>Status</strong></label>
                <p>${getStatusBadge(feedback.status)}</p>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label"><strong>User ID</strong></label>
                <p>${feedback.user_id || 'N/A'}</p>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label"><strong>User Name</strong></label>
                <p>${feedback.username || 'N/A'}</p>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label"><strong>Email</strong></label>
                <p>${feedback.email || 'N/A'}</p>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label"><strong>Country</strong></label>
                <p>${feedback.country || 'N/A'}</p>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label"><strong>Category</strong></label>
                <p><span class="badge bg-secondary">${feedback.category}</span></p>
            </div>
            <div class="col-12 mb-3">
                <label class="form-label"><strong>Description</strong></label>
                <p class="border p-3 rounded">${escapeHtml(feedback.description)}</p>
            </div>
            <div class="col-12 mb-3">
                ${screenshotHtml}
            </div>
            <div class="col-12 mb-3">
                <label class="form-label"><strong>Admin Comment</strong></label>
                <p class="border p-3 rounded bg-light">${feedback.admin_comment ? escapeHtml(feedback.admin_comment) : '<span class="text-muted">No comment yet</span>'}</p>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label"><strong>Created At</strong></label>
                <p>${formatDate(feedback.created_at)}</p>
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label"><strong>Updated At</strong></label>
                <p>${formatDate(feedback.updated_at)}</p>
            </div>
        </div>
    `;
    
    $('#feedbackDetailsContent').html(detailsHtml);
    $('#viewFeedbackModal').modal('show');
}

function openUpdateModal(feedbackId) {
    const feedback = allFeedback.find(f => f.id === feedbackId);
    if (!feedback) {
        showError('Feedback not found');
        return;
    }
    
    $('#feedbackId').val(feedback.id);
    $('#newStatus').val(feedback.status);
    $('#adminComment').val(feedback.admin_comment || '');
    
    const infoHtml = `
        <div class="row">
            <div class="col-md-6 mb-2">
                <strong>Feedback ID:</strong> ${feedback.id}
            </div>
            <div class="col-md-6 mb-2">
                <strong>User ID:</strong> ${feedback.user_id || 'N/A'}
            </div>
            <div class="col-md-6 mb-2">
                <strong>User Name:</strong> ${feedback.username || 'N/A'}
            </div>
            <div class="col-md-6 mb-2">
                <strong>Country:</strong> ${feedback.country || 'N/A'}
            </div>
            <div class="col-md-6 mb-2">
                <strong>Category:</strong> <span class="badge bg-secondary">${feedback.category}</span>
            </div>
            <div class="col-md-6 mb-2">
                <strong>Current Status:</strong> ${getStatusBadge(feedback.status)}
            </div>
            <div class="col-12 mb-2">
                <strong>Description:</strong> 
                <div class="border p-2 rounded mt-1">${escapeHtml(feedback.description)}</div>
            </div>
        </div>
    `;
    
    $('#feedbackInfo').html(infoHtml);
    $('#updateResult').hide().html('');
    $('#updateStatusModal').modal('show');
}

function updateFeedbackStatus() {
    const feedbackId = $('#feedbackId').val();
    const newStatus = $('#newStatus').val();
    const adminComment = $('#adminComment').val();
    
    if (!feedbackId || !newStatus) {
        showError('Please fill in all required fields');
        return;
    }
    
    $('#confirmUpdateBtn').prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i> Updating...');
    
    $.ajax({
        url: ((window.ADMIN_APP_CONFIG && window.ADMIN_APP_CONFIG.apiBaseUrl) ? window.ADMIN_APP_CONFIG.apiBaseUrl : window.location.origin) + '/update_feedback_status.php',
        method: 'POST',
        contentType: 'application/json',
        data: JSON.stringify({
            feedback_id: feedbackId,
            status: newStatus,
            admin_comment: adminComment
        }),
        dataType: 'json',
        success: function(response) {
            $('#confirmUpdateBtn').prop('disabled', false).html('<i class="mdi mdi-check me-1"></i> Update Status');
            
            if (response.status === 'success') {
                $('#updateResult').removeClass('alert-danger').addClass('alert alert-success')
                    .html('<i class="mdi mdi-check-circle me-2"></i>' + response.message).show();
                
                // Update local data
                const index = allFeedback.findIndex(f => f.id === feedbackId);
                if (index !== -1) {
                    allFeedback[index] = response.data;
                    applyFilters();
                }
                
                setTimeout(function() {
                    $('#updateStatusModal').modal('hide');
                    loadFeedbackData();
                }, 1500);
            } else {
                $('#updateResult').removeClass('alert-success').addClass('alert alert-danger')
                    .html('<i class="mdi mdi-alert-circle me-2"></i>' + response.message).show();
            }
        },
        error: function(xhr, status, error) {
            $('#confirmUpdateBtn').prop('disabled', false).html('<i class="mdi mdi-check me-1"></i> Update Status');
            $('#updateResult').removeClass('alert-success').addClass('alert alert-danger')
                .html('<i class="mdi mdi-alert-circle me-2"></i>Network error occurred').show();
        }
    });
}

function updatePagination() {
    const totalPages = Math.ceil(filteredFeedback.length / itemsPerPage);
    let paginationHtml = '';
    
    if (totalPages <= 1) {
        $('#pagination').html('');
        return;
    }
    
    // Previous button
    paginationHtml += `
        <button class="btn btn-sm btn-outline-primary" onclick="changePage(${currentPage - 1})" 
                ${currentPage === 1 ? 'disabled' : ''}>
            &lt;
        </button>
    `;
    
    // Page numbers
    for (let i = 1; i <= totalPages; i++) {
        if (i === 1 || i === totalPages || (i >= currentPage - 2 && i <= currentPage + 2)) {
            paginationHtml += `
                <button class="btn btn-sm ${currentPage === i ? 'btn-primary' : 'btn-outline-primary'}" 
                        onclick="changePage(${i})">
                    ${i}
                </button>
            `;
        } else if (i === currentPage - 3 || i === currentPage + 3) {
            paginationHtml += `<span class="px-2">...</span>`;
        }
    }
    
    // Next button
    paginationHtml += `
        <button class="btn btn-sm btn-outline-primary" onclick="changePage(${currentPage + 1})" 
                ${currentPage === totalPages ? 'disabled' : ''}>
            &gt;
        </button>
    `;
    
    $('#pagination').html(paginationHtml);
}

function changePage(page) {
    const totalPages = Math.ceil(filteredFeedback.length / itemsPerPage);
    if (page >= 1 && page <= totalPages) {
        currentPage = page;
        displayTableData();
    }
}

function updateTableInfo() {
    const start = (currentPage - 1) * itemsPerPage + 1;
    const end = Math.min(currentPage * itemsPerPage, filteredFeedback.length);
    const total = filteredFeedback.length;
    
    $('#tableInfo').text(`Showing ${start} to ${end} of ${total} entries`);
}

function showLoading() {
    $('#feedbackTableBody').html(`
        <tr>
            <td colspan="8" class="text-center">
                <div class="spinner-border text-primary" role="status">
                    <span class="visually-hidden">Loading...</span>
                </div>
                <p class="mt-2">Loading feedback...</p>
            </td>
        </tr>
    `);
}

function hideLoading() {
    // Loading will be replaced by displayTableData
}

function showError(message) {
    alert(message);
}
</script>

<?php
foot();
?>
