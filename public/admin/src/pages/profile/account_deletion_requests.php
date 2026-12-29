<?php
/**
 * ACCOUNT DELETION REQUESTS - ADMIN PAGE
 * 
 * Lists all account deletion requests and allows admin to approve/reject them.
 */

include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

head();
?>

<h1 class="mb-4">Account Deletion Requests</h1>

<div class="card shadow-sm mb-4">
    <div class="card-header bg-danger text-white d-flex justify-content-between align-items-center">
        <h5 class="mb-0">
            <i class="mdi mdi-account-remove"></i> Pending Deletion Requests
        </h5>
        <button class="btn btn-light btn-sm" id="refreshRequests">
            <i class="fas fa-sync-alt"></i> Refresh
        </button>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-striped table-hover">
                <thead class="table-dark">
                    <tr>
                        <th>ID</th>
                        <th>User ID</th>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Reason</th>
                        <th>Requested At</th>
                        <th>IP Address</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="requestsTableBody">
                    <tr>
                        <td colspan="9" class="text-center">
                            <div class="spinner-border text-primary" role="status">
                                <span class="visually-hidden">Loading...</span>
                            </div>
                            <p class="mt-2">Loading requests...</p>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- View Details Modal -->
<div class="modal fade" id="viewDetailsModal" tabindex="-1" aria-labelledby="viewDetailsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="viewDetailsModalLabel">
                    <i class="mdi mdi-information"></i> Deletion Request Details
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="requestDetails">
                <!-- Details will be loaded here -->
            </div>
        </div>
    </div>
</div>

<!-- Confirm Delete Modal -->
<div class="modal fade" id="confirmDeleteModal" tabindex="-1" aria-labelledby="confirmDeleteModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title" id="confirmDeleteModalLabel">
                    <i class="mdi mdi-alert"></i> Confirm Account Deletion
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-warning">
                    <strong>⚠️ Warning!</strong> This action cannot be undone. All user data will be permanently deleted.
                </div>
                <div id="deleteRequestInfo"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" id="confirmDeleteBtn">
                    <i class="mdi mdi-delete"></i> Delete Account
                </button>
            </div>
        </div>
    </div>
</div>

<script>
let currentRequestId = null;

// Load requests on page load
$(document).ready(function() {
    loadRequests();
    
    $('#refreshRequests').click(function() {
        loadRequests();
    });
});

function loadRequests() {
    $.ajax({
        url: '../../../../admin_account_deletion_api.php',
        method: 'GET',
        data: { action: 'list' },
        dataType: 'json',
        success: function(response) {
            if (response.status === 'success') {
                displayRequests(response.data);
            } else {
                $('#requestsTableBody').html('<tr><td colspan="9" class="text-center text-danger">' + response.message + '</td></tr>');
            }
        },
        error: function() {
            $('#requestsTableBody').html('<tr><td colspan="9" class="text-center text-danger">Error loading requests</td></tr>');
        }
    });
}

function displayRequests(requests) {
    let html = '';
    
    if (requests.length === 0) {
        html = '<tr><td colspan="9" class="text-center">No pending deletion requests</td></tr>';
    } else {
        requests.forEach(function(request) {
            const statusBadge = request.status === 'pending' 
                ? '<span class="badge bg-warning">Pending</span>'
                : request.status === 'approved'
                ? '<span class="badge bg-success">Approved</span>'
                : '<span class="badge bg-danger">Rejected</span>';
            
            const reasonPreview = request.deletion_reason.length > 50 
                ? request.deletion_reason.substring(0, 50) + '...'
                : request.deletion_reason;
            
            html += `
                <tr>
                    <td>${request.id}</td>
                    <td>${request.user_id}</td>
                    <td>${request.user_name || 'N/A'}</td>
                    <td>${request.user_email}</td>
                    <td>${reasonPreview}</td>
                    <td>${new Date(request.requested_at).toLocaleString()}</td>
                    <td>${request.ip_address || 'N/A'}</td>
                    <td>${statusBadge}</td>
                    <td>
                        ${request.status === 'pending' ? `
                            <button class="btn btn-sm btn-info" onclick="viewDetails(${request.id})" title="View Details">
                                <i class="mdi mdi-eye"></i>
                            </button>
                            ${(window.ADMIN_ROLE_FLAGS && window.ADMIN_ROLE_FLAGS.canDeleteUser)
                                ? `<button class="btn btn-sm btn-danger" onclick="confirmDelete(${request.id}, ${request.user_id})" title="Delete Account">
                                <i class="mdi mdi-delete"></i>
                            </button>` : ''}
                            <button class="btn btn-sm btn-secondary" onclick="rejectRequest(${request.id})" title="Reject Request">
                                <i class="mdi mdi-close"></i>
                            </button>
                        ` : `
                            <button class="btn btn-sm btn-info" onclick="viewDetails(${request.id})" title="View Details">
                                <i class="mdi mdi-eye"></i>
                            </button>
                        `}
                    </td>
                </tr>
            `;
        });
    }
    
    $('#requestsTableBody').html(html);
}

function viewDetails(requestId) {
    $.ajax({
        url: '../../../../admin_account_deletion_api.php',
        method: 'GET',
        data: { action: 'get', request_id: requestId },
        dataType: 'json',
        success: function(response) {
            if (response.status === 'success') {
                const request = response.data;
                const html = `
                    <div class="mb-3">
                        <strong>Request ID:</strong> ${request.id}<br>
                        <strong>User ID:</strong> ${request.user_id}<br>
                        <strong>Name:</strong> ${request.user_name || 'N/A'}<br>
                        <strong>Email:</strong> ${request.user_email}<br>
                        <strong>Status:</strong> <span class="badge bg-${request.status === 'pending' ? 'warning' : request.status === 'approved' ? 'success' : 'danger'}">${request.status}</span><br>
                        <strong>Requested At:</strong> ${new Date(request.requested_at).toLocaleString()}<br>
                        <strong>IP Address:</strong> ${request.ip_address || 'N/A'}<br>
                        ${request.processed_at ? `<strong>Processed At:</strong> ${new Date(request.processed_at).toLocaleString()}<br>` : ''}
                        ${request.processed_by ? `<strong>Processed By:</strong> Admin ID ${request.processed_by}<br>` : ''}
                    </div>
                    <div class="mb-3">
                        <strong>Deletion Reason:</strong>
                        <div class="p-3 bg-light rounded mt-2">${request.deletion_reason}</div>
                    </div>
                `;
                $('#requestDetails').html(html);
                $('#viewDetailsModal').modal('show');
            } else {
                alert('Error: ' + response.message);
            }
        }
    });
}

function confirmDelete(requestId, userId) {
    currentRequestId = requestId;
    $.ajax({
        url: '../../../../admin_account_deletion_api.php',
        method: 'GET',
        data: { action: 'get', request_id: requestId },
        dataType: 'json',
        success: function(response) {
            if (response.status === 'success') {
                const request = response.data;
                const html = `
                    <p><strong>User ID:</strong> ${request.user_id}</p>
                    <p><strong>Name:</strong> ${request.user_name || 'N/A'}</p>
                    <p><strong>Email:</strong> ${request.user_email}</p>
                    <p><strong>Reason:</strong> ${request.deletion_reason}</p>
                `;
                $('#deleteRequestInfo').html(html);
                $('#confirmDeleteModal').modal('show');
            }
        }
    });
}

$('#confirmDeleteBtn').click(function() {
    if (!currentRequestId) return;
    
    $.ajax({
        url: '../../../../admin_account_deletion_api.php',
        method: 'POST',
        data: {
            action: 'approve',
            request_id: currentRequestId
        },
        dataType: 'json',
        success: function(response) {
            if (response.status === 'success') {
                $('#confirmDeleteModal').modal('hide');
                alert('Account deleted successfully');
                loadRequests();
            } else {
                alert('Error: ' + response.message);
            }
        },
        error: function() {
            alert('Error processing request');
        }
    });
});

function rejectRequest(requestId) {
    if (!confirm('Are you sure you want to reject this deletion request?')) {
        return;
    }
    
    $.ajax({
        url: '../../../../admin_account_deletion_api.php',
        method: 'POST',
        data: {
            action: 'reject',
            request_id: requestId
        },
        dataType: 'json',
        success: function(response) {
            if (response.status === 'success') {
                alert('Request rejected successfully');
                loadRequests();
            } else {
                alert('Error: ' + response.message);
            }
        },
        error: function() {
            alert('Error processing request');
        }
    });
}
</script>

<?php
foot();
?>
