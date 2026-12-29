<?php
session_start();
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../../../login/');
    exit();
}

$admin_id = intval($_GET['admin_id'] ?? 0);
$admin_name = htmlspecialchars($_GET['name'] ?? 'Sub-Admin');

if ($admin_id <= 0) {
    header("Location: track_activity.php");
    exit();
}

head();
?>

<div class="main-panel">
  <div class="content-wrapper">

    <!-- Back Button & Header -->
    <div class="row mb-3">
      <div class="col-12">
        <a href="track_activity.php" class="btn btn-outline-secondary">
          <i class="fas fa-arrow-left"></i> Back to Sub-Admins
        </a>
      </div>
    </div>

    <!-- Admin Info Card -->
    <div class="row mb-4">
      <div class="col-12 grid-margin stretch-card">
        <div class="card">
          <div class="card-body">
            <h4 class="card-title"><i class="fas fa-user-shield"></i> Activity Log: <strong id="adminNameDisplay"><?php echo $admin_name; ?></strong></h4>
            <div class="row mt-3" id="adminStats">
              <div class="col-md-3">
                <div class="card bg-light">
                  <div class="card-body text-center py-3">
                    <h6 class="text-muted mb-1">Role</h6>
                    <span class="badge badge-info" id="adminRole">Loading...</span>
                  </div>
                </div>
              </div>
              <div class="col-md-3">
                <div class="card bg-light">
                  <div class="card-body text-center py-3">
                    <h6 class="text-muted mb-1">Country Access</h6>
                    <strong id="adminCountry">---</strong>
                  </div>
                </div>
              </div>
              <div class="col-md-3">
                <div class="card bg-light">
                  <div class="card-body text-center py-3">
                    <h6 class="text-muted mb-1">Total Actions</h6>
                    <h4 class="mb-0 font-weight-bold text-primary" id="adminTotalActions">0</h4>
                  </div>
                </div>
              </div>
              <div class="col-md-3">
                <div class="card bg-light">
                  <div class="card-body text-center py-3">
                    <h6 class="text-muted mb-1">Today's Actions</h6>
                    <h4 class="mb-0 font-weight-bold text-success" id="adminTodayActions">0</h4>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Filters -->
    <div class="row mb-4">
      <div class="col-12 grid-margin stretch-card">
        <div class="card">
          <div class="card-body">
            <h5 class="card-title"><i class="fas fa-filter"></i> Filters</h5>
            <div class="row">
              <div class="col-md-2 form-group">
                <label>Date From</label>
                <input type="date" class="form-control" id="filterDateFrom">
              </div>
              <div class="col-md-2 form-group">
                <label>Date To</label>
                <input type="date" class="form-control" id="filterDateTo">
              </div>
              <div class="col-md-3 form-group">
                <label>Action Type</label>
                <select class="form-control" id="filterAction">
                  <option value="">All Actions</option>
                </select>
              </div>
              <div class="col-md-2 form-group">
                <label>&nbsp;</label>
                <button class="btn btn-primary btn-block" id="btnApplyFilter">
                  <i class="fas fa-search"></i> Apply
                </button>
              </div>
              <div class="col-md-2 form-group">
                <label>&nbsp;</label>
                <button class="btn btn-outline-secondary btn-block" id="btnResetFilter">
                  <i class="fas fa-redo"></i> Reset
                </button>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Activity Log Table -->
    <div class="row">
      <div class="col-12 grid-margin stretch-card">
        <div class="card">
          <div class="card-body">
            <h5 class="card-title"><i class="fas fa-list-alt"></i> Activity Logs</h5>
            <div class="table-responsive">
              <table class="table table-striped table-hover" id="activityTable">
                <thead class="table-dark">
                  <tr>
                    <th>#</th>
                    <th>Date & Time</th>
                    <th>Action</th>
                    <th>Target User</th>
                    <th>Old Value</th>
                    <th>New Value</th>
                  </tr>
                </thead>
                <tbody id="activityTableBody">
                  <tr><td colspan="6" class="text-center">Loading...</td></tr>
                </tbody>
              </table>
            </div>

            <!-- Pagination -->
            <div class="d-flex justify-content-between align-items-center mt-3">
              <div class="text-muted" id="paginationInfo">Showing 0 of 0 entries</div>
              <nav>
                <ul class="pagination mb-0" id="paginationNav"></ul>
              </nav>
            </div>
          </div>
        </div>
      </div>
    </div>

  </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script>
$(document).ready(function() {
    const ADMIN_ID = <?php echo $admin_id; ?>;
    const API_URL = 'https://swanstarvoice.online/track_activity_api.php';
    let currentPage = 1;
    let totalPages = 1;

    // Load admin info
    function loadAdminInfo() {
        $.ajax({
            url: API_URL,
            type: 'POST',
            data: { action: 'get_admin_info', admin_id: ADMIN_ID },
            dataType: 'json',
            success: function(response) {
                if (response.status === 'success') {
                    const admin = response.admin;
                    $('#adminNameDisplay').text(admin.username);
                    $('#adminRole').text(admin.role);
                    $('#adminCountry').text(admin.country || 'Global');
                    $('#adminTotalActions').text(admin.total_actions);
                    $('#adminTodayActions').text(admin.today_actions);
                }
            }
        });
    }

    // Load activity logs
    function loadLogs(page) {
        page = page || 1;
        currentPage = page;

        const params = {
            action: 'fetch_logs',
            admin_id: ADMIN_ID,
            page: page,
            date_from: $('#filterDateFrom').val(),
            date_to: $('#filterDateTo').val(),
            action_filter: $('#filterAction').val()
        };

        $('#activityTableBody').html('<tr><td colspan="6" class="text-center"><div class="spinner-border text-primary" role="status"></div><p class="mt-2">Loading activities...</p></td></tr>');

        $.ajax({
            url: API_URL,
            type: 'POST',
            data: params,
            dataType: 'json',
            success: function(response) {
                if (response.status === 'success') {
                    // Update action filter dropdown if on page 1
                    if (page === 1 && response.actions && response.actions.length > 0) {
                        const $select = $('#filterAction');
                        const currentVal = $select.val();
                        const nonSelected = response.actions.filter(a => a !== currentVal);
                        $('#filterAction option[value!=""]').remove();
                        response.actions.forEach(function(action) {
                            if (!$('#filterAction option[value="'+action+'"]').length) {
                                $('#filterAction').append('<option value="'+action+'">'+action.replace(/_/g, ' ').toUpperCase()+'</option>');
                            }
                        });
                    }

                    // Render table
                    if (response.data && response.data.length > 0) {
                        let html = '';
                        response.data.forEach(function(log, index) {
                            const rowNum = ((page - 1) * 50) + index + 1;
                            html += `
                                <tr>
                                    <td>${rowNum}</td>
                                    <td>${escapeHtml(log.created_at)}</td>
                                    <td><span class="badge badge-primary">${escapeHtml(log.action).replace(/_/g, ' ')}</span></td>
                                    <td>${log.target_user_id ? '<a href="user-management.php" class="text-primary">#' + log.target_user_id + '</a>' : '---'}</td>
                                    <td><small>${escapeHtml(log.old_value || '---')}</small></td>
                                    <td><small>${escapeHtml(log.new_value || '---')}</small></td>
                                </tr>`;
                        });
                        $('#activityTableBody').html(html);
                    } else {
                        $('#activityTableBody').html('<tr><td colspan="6" class="text-center text-muted">No activities found for this admin.</td></tr>');
                    }

                    // Pagination
                    const pag = response.pagination;
                    totalPages = pag.total_pages;
                    $('#paginationInfo').text('Showing ' + ((page-1)*50 + 1) + ' to ' + Math.min(page*50, pag.total) + ' of ' + pag.total + ' entries');

                    let pagHtml = '';
                    if (totalPages > 1) {
                        pagHtml += '<li class="page-item ' + (page <= 1 ? 'disabled' : '') + '"><a class="page-link" href="#" data-page="' + (page-1) + '">&laquo; Prev</a></li>';
                        for (let i = 1; i <= totalPages; i++) {
                            if (i === 1 || i === totalPages || (i >= page-2 && i <= page+2)) {
                                pagHtml += '<li class="page-item ' + (i === page ? 'active' : '') + '"><a class="page-link" href="#" data-page="' + i + '">' + i + '</a></li>';
                            } else if (i === page-3 || i === page+3) {
                                pagHtml += '<li class="page-item disabled"><span class="page-link">...</span></li>';
                            }
                        }
                        pagHtml += '<li class="page-item ' + (page >= totalPages ? 'disabled' : '') + '"><a class="page-link" href="#" data-page="' + (page+1) + '">Next &raquo;</a></li>';
                    }
                    $('#paginationNav').html(pagHtml);
                }
            }
        });
    }

    function escapeHtml(str) {
        if (!str) return '---';
        return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    // Initial load
    loadAdminInfo();
    loadLogs(1);

    // Filter apply
    $('#btnApplyFilter').on('click', function() {
        loadLogs(1);
    });

    // Filter reset
    $('#btnResetFilter').on('click', function() {
        $('#filterDateFrom').val('');
        $('#filterDateTo').val('');
        $('#filterAction').val('');
        loadLogs(1);
    });

    // Pagination click
    $(document).on('click', '#paginationNav .page-link[data-page]', function(e) {
        e.preventDefault();
        const page = parseInt($(this).data('page'));
        if (page >= 1 && page <= totalPages) {
            loadLogs(page);
            $('html, body').animate({ scrollTop: $('#activityTable').offset().top - 100 }, 300);
        }
    });
});
</script>

<?php
foot();
?>
