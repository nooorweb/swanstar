<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

head();

// Optional: specific permission check here
if (!admin_is_super_admin() && !check_access('can_manage_play_payments')) {
    echo '<div class="alert alert-danger"><i class="mdi mdi-lock"></i> You do not have permission to manage Google Play Payments.</div>';
    foot();
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Play Payments</title>
    <!-- Assuming standard assets are already loaded by head() -->
    <style>
        .page-header {
            margin-bottom: 20px;
        }
        .filter-card {
            margin-bottom: 20px;
        }
        .stat-card {
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            padding: 20px;
            margin-bottom: 20px;
            text-align: center;
            background: #fff;
        }
        .stat-card h3 {
            margin-bottom: 10px;
            color: #4CAF50;
        }
        .stat-card.danger h3 {
            color: #F44336;
        }
    </style>
</head>
<body>

<div class="content-wrapper">
    <div class="page-header">
        <h3 class="page-title">Google Play In-App Payments</h3>
    </div>

    <div class="row">
        <div class="col-md-3">
            <div class="stat-card">
                <h6 class="text-muted">Total Orders</h6>
                <h3 id="statTotalOrders">0</h3>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card">
                <h6 class="text-muted">Total Gold Credited</h6>
                <h3 id="statTotalCredited">0</h3>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card danger">
                <h6 class="text-muted">Total Gold Refunded</h6>
                <h3 id="statTotalRefunded">0</h3>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card danger">
                <h6 class="text-muted">Failed Orders</h6>
                <h3 id="statTotalFailed">0</h3>
            </div>
        </div>
    </div>

    <div class="card filter-card">
        <div class="card-body">
            <form id="filterForm" class="row align-items-center">
                <div class="col-md-3 mb-2">
                    <label>Search (ID, Token, etc)</label>
                    <input type="text" id="search" name="search" class="form-control" placeholder="Search...">
                </div>
                <div class="col-md-2 mb-2">
                    <label>Status</label>
                    <select id="status" name="status" class="form-control">
                        <option value="">All</option>
                        <option value="credited">Paid</option>
                        <option value="refunded">Refunded</option>
                        <option value="failed">Failed</option>
                    </select>
                </div>
                <div class="col-md-2 mb-2">
                    <label>User ID</label>
                    <input type="number" id="user_id" name="user_id" class="form-control" placeholder="User ID">
                </div>
                <div class="col-md-3 mb-2">
                    <label>&nbsp;</label><br>
                    <button type="submit" class="btn btn-primary"><i class="mdi mdi-magnify"></i> Search</button>
                    <button type="button" class="btn btn-secondary" onclick="resetFilters()">Reset</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-striped table-hover" id="paymentsTable">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Date</th>
                            <th>User</th>
                            <th>Package</th>
                            <th>Gold</th>
                            <th>USD</th>
                            <th>Play Order ID</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody id="paymentsBody">
                        <tr><td colspan="9" class="text-center">Loading...</td></tr>
                    </tbody>
                </table>
            </div>
            
            <!-- Pagination -->
            <div class="mt-3 d-flex justify-content-between align-items-center">
                <div>
                    Page <span id="currentPage">1</span> of <span id="totalPages">1</span>
                </div>
                <div>
                    <button class="btn btn-sm btn-outline-primary" id="btnPrev" onclick="changePage(-1)">Previous</button>
                    <button class="btn btn-sm btn-outline-primary" id="btnNext" onclick="changePage(1)">Next</button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal for Detail -->
<div class="modal fade" id="detailModal" tabindex="-1" role="dialog">
  <div class="modal-dialog modal-lg" role="document">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Payment Detail</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body" id="detailBody">
        Loading...
      </div>
    </div>
  </div>
</div>

<!-- Modal for Refund -->
<div class="modal fade" id="refundModal" tabindex="-1" role="dialog">
  <div class="modal-dialog" role="document">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Refund Payment</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <p class="text-danger"><i class="mdi mdi-alert"></i> WARNING: This action is irreversible. It will attempt to call the Google Play API to revoke the payment and refund the user.</p>
        <form id="refundForm">
            <input type="hidden" id="refundOrderId" name="order_row_id">
            <div class="mb-3">
                <label>Reason</label>
                <input type="text" id="refundReason" name="reason" class="form-control" required placeholder="Reason for refund">
            </div>
            <div class="form-check mb-3">
                <input class="form-check-input" type="checkbox" id="revokeAccess" name="revoke" value="1" checked>
                <label class="form-check-label" for="revokeAccess">
                    Revoke Play Store Entitlement (Standard)
                </label>
            </div>
            <div class="form-check mb-3">
                <input class="form-check-input" type="checkbox" id="debitGold" name="debit_gold" value="1" checked>
                <label class="form-check-label" for="debitGold">
                    Debit Gold from User Wallet
                </label>
            </div>
            <button type="submit" class="btn btn-danger w-100" id="btnProcessRefund">Process Refund</button>
        </form>
      </div>
    </div>
  </div>
</div>

<script>
let currentPage = 1;

function fetchPayments() {
    $('#paymentsBody').html('<tr><td colspan="9" class="text-center"><div class="spinner-border text-primary" role="status"></div></td></tr>');
    
    let formData = {
        page: currentPage,
        search: $('#search').val(),
        status: $('#status').val(),
        user_id: $('#user_id').val()
    };
    
    $.ajax({
        url: '../../../admin_play_payments_list.php',
        type: 'POST',
        data: JSON.stringify(formData),
        contentType: 'application/json',
        success: function(res) {
            if (res.success) {
                renderTable(res.orders);
                renderSummary(res.summary);
                $('#currentPage').text(res.page);
                $('#totalPages').text(res.total_pages);
                
                $('#btnPrev').prop('disabled', res.page <= 1);
                $('#btnNext').prop('disabled', res.page >= res.total_pages);
            } else {
                $('#paymentsBody').html(`<tr><td colspan="9" class="text-center text-danger">${res.message}</td></tr>`);
            }
        },
        error: function() {
            $('#paymentsBody').html('<tr><td colspan="9" class="text-center text-danger">Failed to fetch data</td></tr>');
        }
    });
}

function renderTable(orders) {
    let html = '';
    if (orders.length === 0) {
        html = '<tr><td colspan="9" class="text-center">No records found</td></tr>';
    } else {
        orders.forEach(o => {
            let badgeClass = o.status === 'credited' ? 'badge-success' : (o.status === 'refunded' ? 'badge-danger' : 'badge-warning');
            
            html += `<tr>
                <td>${o.id}</td>
                <td>${o.created_at}</td>
                <td>
                    <a href="profile.php?id=${o.user_id}" target="_blank">${o.user_nickname}</a>
                    <br><small class="text-muted">ID: ${o.display_user_id}</small>
                </td>
                <td>${o.product_label}</td>
                <td class="text-warning fw-bold">${o.gold_coins.toLocaleString()}</td>
                <td>$${o.play_price_usd}</td>
                <td><small>${o.order_id || 'N/A'}</small></td>
                <td><span class="badge ${badgeClass}">${o.status_label}</span></td>
                <td>
                    <button class="btn btn-sm btn-info" onclick="viewDetail(${o.id})"><i class="mdi mdi-eye"></i></button>
                    ${o.can_refund ? `<button class="btn btn-sm btn-danger" onclick="openRefundModal(${o.id})"><i class="mdi mdi-cash-refund"></i></button>` : ''}
                </td>
            </tr>`;
        });
    }
    $('#paymentsBody').html(html);
}

function renderSummary(summary) {
    $('#statTotalOrders').text(summary.total_orders.toLocaleString());
    $('#statTotalCredited').text(summary.gold_credited_total.toLocaleString());
    $('#statTotalRefunded').text(summary.gold_refunded_total.toLocaleString());
    $('#statTotalFailed').text(summary.failed_count.toLocaleString());
}

function changePage(dir) {
    currentPage += dir;
    fetchPayments();
}

function resetFilters() {
    $('#filterForm')[0].reset();
    currentPage = 1;
    fetchPayments();
}

$('#filterForm').on('submit', function(e) {
    e.preventDefault();
    currentPage = 1;
    fetchPayments();
});

function viewDetail(id) {
    $('#detailBody').html('<div class="text-center"><div class="spinner-border text-primary"></div></div>');
    var myModal = new bootstrap.Modal(document.getElementById('detailModal'));
    myModal.show();
    
    $.ajax({
        url: '../../../admin_play_payment_detail.php',
        type: 'POST',
        data: JSON.stringify({order_row_id: id}),
        contentType: 'application/json',
        success: function(res) {
            if (res.success) {
                let o = res.order;
                let html = `
                    <table class="table table-bordered">
                        <tr><th>ID</th><td>${o.id}</td><th>User ID</th><td>${o.user_id} (${o.display_user_id})</td></tr>
                        <tr><th>Status</th><td>${o.status_label}</td><th>Date</th><td>${o.created_at}</td></tr>
                        <tr><th>Product ID</th><td>${o.product_id}</td><th>Package</th><td>${o.package_name}</td></tr>
                        <tr><th>Gold Credited</th><td>${o.gold_coins}</td><th>Play Order ID</th><td>${o.order_id || 'N/A'}</td></tr>
                        <tr><th>Purchase Token</th><td colspan="3" style="word-break:break-all;"><small>${o.purchase_token}</small></td></tr>
                    </table>
                `;
                
                if (o.status === 'refunded') {
                    html += `
                        <h6 class="mt-3 text-danger">Refund Details</h6>
                        <table class="table table-bordered border-danger text-danger">
                            <tr><th>Refunded At</th><td>${o.refunded_at}</td><th>Refund Reason</th><td>${o.refund_reason}</td></tr>
                            <tr><th>Gold Debited</th><td>${o.refund_gold_debited}</td><th>Gold Shortfall?</th><td>${o.gold_shortfall ? 'YES (User balance floored)' : 'NO'}</td></tr>
                        </table>
                    `;
                }
                $('#detailBody').html(html);
            } else {
                $('#detailBody').html(`<div class="alert alert-danger">${res.message}</div>`);
            }
        },
        error: function() {
            $('#detailBody').html('<div class="alert alert-danger">Error loading details</div>');
        }
    });
}

function openRefundModal(id) {
    $('#refundOrderId').val(id);
    $('#refundReason').val('');
    $('#btnProcessRefund').prop('disabled', false).text('Process Refund');
    var myModal = new bootstrap.Modal(document.getElementById('refundModal'));
    myModal.show();
}

$('#refundForm').on('submit', function(e) {
    e.preventDefault();
    
    if (!confirm('Are you absolutely sure you want to refund this order?')) {
        return;
    }
    
    $('#btnProcessRefund').prop('disabled', true).html('<i class="mdi mdi-loading mdi-spin"></i> Processing...');
    
    let formData = {
        order_row_id: $('#refundOrderId').val(),
        reason: $('#refundReason').val(),
        revoke: $('#revokeAccess').is(':checked') ? 1 : 0,
        debit_gold: $('#debitGold').is(':checked') ? 1 : 0
    };
    
    $.ajax({
        url: '../../../admin_play_payment_refund.php',
        type: 'POST',
        data: JSON.stringify(formData),
        contentType: 'application/json',
        success: function(res) {
            if (res.success) {
                alert('Refund successful. ' + (res.gold_shortfall ? 'Warning: User did not have enough gold, balance floored to 0.' : ''));
                let m = bootstrap.Modal.getInstance(document.getElementById('refundModal'));
                m.hide();
                fetchPayments();
            } else {
                alert('Refund failed: ' + res.message);
                $('#btnProcessRefund').prop('disabled', false).text('Process Refund');
            }
        },
        error: function() {
            alert('A network error occurred.');
            $('#btnProcessRefund').prop('disabled', false).text('Process Refund');
        }
    });
});

// Init
$(document).ready(function() {
    fetchPayments();
});
</script>

</body>
</html>
<?php foot(); ?>
