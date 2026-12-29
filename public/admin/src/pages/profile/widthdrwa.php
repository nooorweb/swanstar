<?php
session_start();
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

// Ensure logged in
if (!isset($_SESSION['user_id'])) {
  header('Location: ../../../login/');
  exit();
}

head();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment Management - Admin</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            font-family: Arial, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            /* padding: 20px; */
        }
        .container {
            max-width: 1200px;
            margin: 0 auto;
            background: white;
            border-radius: 10px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
            overflow: hidden;
        }
        .header {
            background: #2d3748;
            color: white;
            padding: 20px;
            text-align: center;
        }
        .stats {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
            padding: 20px;
        }
        .stat-card {
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
            text-align: center;
        }
        .stat-number {
            font-size: 2em;
            font-weight: bold;
            margin: 10px 0;
        }
        .pending { border-left: 4px solid #d69e2e; }
        .approved { border-left: 4px solid #38a169; }
        .rejected { border-left: 4px solid #e53e3e; }
        
        /* SEARCH BAR STYLES ADDED HERE */
        .search-wrapper {
            padding: 0 20px 20px 20px;
        }
        .search-input {
            width: 100%;
            padding: 12px 15px;
            font-size: 16px;
            border: 2px solid #e2e8f0;
            border-radius: 8px;
            outline: none;
            transition: border-color 0.3s ease;
        }
        .search-input:focus {
            border-color: #667eea;
        }
        /* END SEARCH BAR STYLES */

        .tabs {
            display: flex;
            background: #f7fafc;
            border-bottom: 1px solid #e2e8f0;
        }
        .tab {
            padding: 15px 20px;
            cursor: pointer;
            border-bottom: 3px solid transparent;
        }
        .tab.active {
            border-bottom-color: #4299e1;
            color: #4299e1;
            font-weight: bold;
        }
        .tab-content {
            display: none;
            padding: 20px;
        }
        .tab-content.active {
            display: block;
        }
        .request-item {
            border: 1px solid #e2e8f0;
            padding: 20px;
            margin-bottom: 15px;
            border-radius: 8px;
            background: white;
        }
        .request-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 10px;
        }
        .request-actions {
            display: flex;
            gap: 10px;
            margin-top: 15px;
        }
        button {
            padding: 8px 16px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 14px;
        }
        .btn-approve { background: #48bb78; color: white; }
        .btn-reject { background: #f56565; color: white; }
        .status-badge {
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: bold;
        }
        .status-pending { background: #fefcbf; color: #744210; }
        .status-approved { background: #c6f6d5; color: #22543d; }
        .status-rejected { background: #fed7d7; color: #742a2a; }
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 1000;
        }
        .modal-content {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            background: white;
            padding: 30px;
            border-radius: 8px;
            min-width: 400px;
        }
        .form-group {
            margin-bottom: 15px;
        }
        label {
            display: block;
            margin-bottom: 5px;
            font-weight: bold;
        }
        input, textarea, select {
            width: 100%;
            padding: 8px;
            border: 1px solid #e2e8f0;
            border-radius: 4px;
        }
        textarea {
            height: 100px;
            resize: vertical;
        }
        .message {
            padding: 10px;
            margin: 10px 0;
            border-radius: 4px;
            text-align: center;
        }
        .success { background: #c6f6d5; color: #22543d; }
        .error { background: #fed7d7; color: #742a2a; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>Payment Management - Admin Panel</h1>
            <p>Manage withdrawal requests</p>
        </div>
        
        <div class="stats">
            <div class="stat-card pending">
                <h3>Pending Requests</h3>
                <div class="stat-number" id="pendingCount">0</div>
            </div>
            <div class="stat-card approved">
                <h3>Approved Requests</h3>
                <div class="stat-number" id="approvedCount">0</div>
            </div>
            <div class="stat-card rejected">
                <h3>Rejected Requests</h3>
                <div class="stat-number" id="rejectedCount">0</div>
            </div>
        </div>

        <div class="search-wrapper">
            <input type="text" id="orderSearch" class="search-input" placeholder="Search requests by Name, Email, ID, or Amount..." onkeyup="filterOrders()">
        </div>
        
        <div class="tabs">
            <div class="tab active" onclick="switchTab('pending')">Pending Requests</div>
            <div class="tab" onclick="switchTab('approved')">Approved Requests</div>
            <div class="tab" onclick="switchTab('rejected')">Rejected Requests</div>
        </div>
        
        <div id="pendingTab" class="tab-content active">
            <div id="pendingRequests"></div>
        </div>
        
        <div id="approvedTab" class="tab-content">
            <div id="approvedRequests"></div>
        </div>
        
        <div id="rejectedTab" class="tab-content">
            <div id="rejectedRequests"></div>
        </div>
    </div>
    
    <div id="approveModal" class="modal">
        <div class="modal-content">
            <h3>Approve Withdrawal Request</h3>
            <div class="form-group">
                <label>Upload Payment Proof (Optional)</label>
                <input type="file" id="paymentProof" accept="image/*,.pdf">
            </div>
            <div class="request-actions">
                <button class="btn-approve" onclick="confirmApprove()">Confirm Approval</button>
                <button onclick="closeModal('approveModal')">Cancel</button>
            </div>
        </div>
    </div>
    
    <div id="rejectModal" class="modal">
        <div class="modal-content">
            <h3>Reject Withdrawal Request</h3>
            <div class="form-group">
                <label>Reason for Rejection</label>
                <textarea id="rejectReason" placeholder="Enter reason for rejection..."></textarea>
            </div>
            <div class="request-actions">
                <button class="btn-reject" onclick="confirmReject()">Confirm Rejection</button>
                <button onclick="closeModal('rejectModal')">Cancel</button>
            </div>
        </div>
    </div>

    <script>
        const ADMIN_ID = 1; // Replace with actual admin ID from session
        let currentRequestId = null;
        
        document.addEventListener('DOMContentLoaded', function() {
            loadRequests('pending');
            loadRequests('approved');
            loadRequests('rejected');
            updateStats();
        });

        // FUNCTION TO FILTER ORDERS
        function filterOrders() {
            const input = document.getElementById('orderSearch');
            const filter = input.value.toLowerCase();
            const requestItems = document.getElementsByClassName('request-item');

            for (let i = 0; i < requestItems.length; i++) {
                const item = requestItems[i];
                const textContent = item.textContent || item.innerText;
                
                if (textContent.toLowerCase().indexOf(filter) > -1) {
                    item.style.display = "";
                } else {
                    item.style.display = "none";
                }
            }
        }
        
        function switchTab(tabName) {
            document.querySelectorAll('.tab').forEach(tab => tab.classList.remove('active'));
            document.querySelectorAll('.tab-content').forEach(content => content.classList.remove('active'));
            
            document.querySelector(`.tab:nth-child(${tabName === 'pending' ? 1 : tabName === 'approved' ? 2 : 3})`).classList.add('active');
            document.getElementById(tabName + 'Tab').classList.add('active');
        }
        
        function loadRequests(status) {
            fetch('https://swanstarvoice.online/payment_manager_admin.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'get_requests', status: status, admin_id: ADMIN_ID })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    displayRequests(status, data.requests);
                    updateStats();
                }
            });
        }
        
        function displayRequests(status, requests) {
            const container = document.getElementById(status + 'Requests');
            container.innerHTML = '';
            
            if (requests.length === 0) {
                container.innerHTML = '<p>No ' + status + ' requests found.</p>';
                return;
            }
            
            requests.forEach(request => {
                const requestItem = document.createElement('div');
                requestItem.className = 'request-item';
                requestItem.innerHTML = `
                    <div class="request-header">
                        <div>
                            <strong>User: ${request.user_name} (ID: ${request.unique_user_id})</strong>
                            <div>Email: ${request.email}</div>
                        </div>
                        <span class="status-badge status-${request.status}">${request.status.toUpperCase()}</span>
                    </div>
                    <div><strong>Amount:</strong> ${request.amount} Diamond Coins</div>
                    <div><strong>Payment Method:</strong> ${request.payment_method_name}</div>
                    <div><strong>User Account:</strong> ${request.user_account}</div>
                    <div><strong>Payment Month:</strong> ${request.payment_month}</div>
                    <div><strong>Request Date:</strong> ${new Date(request.created_at).toLocaleString()}</div>
                    ${request.admin_notes ? `<div><strong>Admin Notes:</strong> ${request.admin_notes}</div>` : ''}
                    ${request.payment_proof_path ? `<div><strong>Payment Proof:</strong> <a href="${request.payment_proof_path}" target="_blank">View Proof</a></div>` : ''}
                    ${request.processed_at ? `<div><strong>Processed Date:</strong> ${new Date(request.processed_at).toLocaleString()}</div>` : ''}
                    ${status === 'pending' ? `
                        <div class="request-actions">
                            <button class="btn-approve" onclick="openApproveModal(${request.id})">Approve</button>
                            <button class="btn-reject" onclick="openRejectModal(${request.id})">Reject</button>
                        </div>
                    ` : ''}
                `;
                container.appendChild(requestItem);
            });
            // Re-apply filter if text exists in search box after loading
            filterOrders();
        }
        
        function updateStats() {
            ['pending', 'approved', 'rejected'].forEach(status => {
                fetch('https://swanstarvoice.online/payment_manager_admin.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'get_requests', status: status, admin_id: ADMIN_ID })
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        document.getElementById(status + 'Count').textContent = data.requests.length;
                    }
                });
            });
        }
        
       

function openApproveModal(requestId) {
    currentRequestId = requestId;
    document.getElementById('approveModal').style.display = 'block';
}

function openRejectModal(requestId) {
    currentRequestId = requestId;
    document.getElementById('rejectModal').style.display = 'block';
}

function closeModal(modalId) {
    document.getElementById(modalId).style.display = 'none';
    // Reset form fields
    if (modalId === 'rejectModal') {
        document.getElementById('rejectReason').value = '';
    }
    if (modalId === 'approveModal') {
        document.getElementById('paymentProof').value = '';
    }
}

// function confirmApprove() {
//     if (!currentRequestId) return;

//     const paymentProof = document.getElementById('paymentProof').files[0];
    
//     // Create FormData to handle file upload
//     const formData = new FormData();
//     formData.append('action', 'approve_request');
//     formData.append('request_id', currentRequestId);
//     formData.append('admin_id', ADMIN_ID);
    
//     if (paymentProof) {
//         formData.append('payment_proof', paymentProof);
//     }

//     fetch('https://swanstarvoice.online/payment_manager_admin.php', {
//         method: 'POST',
//         body: formData
//     })
//     .then(response => response.json())
//     .then(data => {
//         if (data.success) {
//             showMessage(data.message, 'success');
//             closeModal('approveModal');
//             // Reload all tabs and stats
//             loadRequests('pending');
//             loadRequests('approved');
//             loadRequests('rejected');
//             updateStats();
//         } else {
//             showMessage(data.message, 'error');
//         }
//     })
//     .catch(error => {
//         console.error('Error:', error);
//         showMessage('An error occurred while approving the request', 'error');
//     });
// }
function confirmApprove() {
    console.log(">>> confirmApprove() Function Triggered");
    
    if (!currentRequestId) {
        console.error("!!! Error: currentRequestId is missing/null. Aborting.");
        return;
    }

    console.log("Current Request ID:", currentRequestId);
    console.log("Admin ID:", ADMIN_ID);

    const fileInput = document.getElementById('paymentProof');
    console.log("File Input Element:", fileInput);
    
    const paymentProof = fileInput.files[0];
    console.log("Selected File:", paymentProof ? paymentProof.name : "No file selected");
    
    // Create FormData to handle file upload
    console.log("Creating FormData object...");
    const formData = new FormData();
    formData.append('action', 'approve_request');
    formData.append('request_id', currentRequestId);
    formData.append('admin_id', ADMIN_ID);
    
    if (paymentProof) {
        console.log("Appending file to FormData...");
        formData.append('payment_proof', paymentProof);
    } else {
        console.log("No file to append (optional).");
    }

    // DEBUG: Log all FormData entries to see exactly what is being sent
    console.log("--- FormData Payload Check ---");
    for (var pair of formData.entries()) {
        console.log(pair[0] + ': ' + pair[1]);
    }
    console.log("------------------------------");

    const url = 'https://swanstarvoice.online/payment_manager_admin.php';
    console.log("Initiating Fetch Request to:", url);

    fetch(url, {
        method: 'POST',
        body: formData
    })
    .then(response => {
        console.log("Raw Fetch Response received:", response);
        console.log("Response Status:", response.status);
        console.log("Response Text:", response.statusText);
        return response.json();
    })
    .then(data => {
        console.log("Parsed JSON Data:", data);

        if (data.success) {
            console.log("Server returned SUCCESS.");
            showMessage(data.message, 'success');
            
            console.log("Closing Modal...");
            closeModal('approveModal');
            
            console.log("Reloading all tabs and stats...");
            loadRequests('pending');
            loadRequests('approved');
            loadRequests('rejected');
            updateStats();
        } else {
            console.warn("Server returned FAILURE/FALSE.");
            console.warn("Error Message:", data.message);
            showMessage(data.message, 'error');
        }
    })
    .catch(error => {
        console.error("!!! CRITICAL ERROR (Fetch or Parsing) !!!");
        console.error(error);
        showMessage('An error occurred while approving the request', 'error');
    });
}
function confirmReject() {
    if (!currentRequestId) return;

    const rejectReason = document.getElementById('rejectReason').value.trim();
    
    if (!rejectReason) {
        showMessage('Please provide a reason for rejection', 'error');
        return;
    }

    fetch('https://swanstarvoice.online/payment_manager_admin.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
            action: 'reject_request',
            request_id: currentRequestId,
            admin_id: ADMIN_ID,
            admin_notes: rejectReason
        })
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            showMessage(data.message, 'success');
            closeModal('rejectModal');
            // Reload all tabs and stats
            loadRequests('pending');
            loadRequests('approved');
            loadRequests('rejected');
            updateStats();
        } else {
            showMessage(data.message, 'error');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        showMessage('An error occurred while rejecting the request', 'error');
    });
}

function showMessage(message, type) {
    // Create a temporary message element
    const messageDiv = document.createElement('div');
    messageDiv.className = `message ${type}`;
    messageDiv.textContent = message;
    messageDiv.style.position = 'fixed';
    messageDiv.style.top = '20px';
    messageDiv.style.left = '50%';
    messageDiv.style.transform = 'translateX(-50%)';
    messageDiv.style.zIndex = '1001';
    messageDiv.style.padding = '15px 20px';
    messageDiv.style.borderRadius = '5px';
    messageDiv.style.minWidth = '300px';
    messageDiv.style.textAlign = 'center';
    messageDiv.style.fontWeight = 'bold';
    
    document.body.appendChild(messageDiv);
    
    setTimeout(() => {
        document.body.removeChild(messageDiv);
    }, 5000);
}

// Close modals when clicking outside
window.onclick = function(event) {
    const approveModal = document.getElementById('approveModal');
    const rejectModal = document.getElementById('rejectModal');
    
    if (event.target === approveModal) {
        closeModal('approveModal');
    }
    if (event.target === rejectModal) {
        closeModal('rejectModal');
    }
}

// Add keyboard event listener to close modals with ESC key
document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        closeModal('approveModal');
        closeModal('rejectModal');
    }
});
    </script>
</body>
</html>


<?php
foot();
?>