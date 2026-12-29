<?php
session_start();
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';
require_once __DIR__ . '/../../../../referral_apply_helper.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../../../login/');
    exit();
}

$toggleMessage = '';
$toggleMessageType = 'success';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle_invite') {
    $enabledVal = isset($_POST['invite_management_enabled']) && $_POST['invite_management_enabled'] === '1' ? '1' : '0';
    $disabledMsg = trim((string) ($_POST['invite_management_disabled_message'] ?? ''));
    if ($disabledMsg === '') {
        $disabledMsg = 'Invite rewards are temporarily unavailable.';
    }
    $ok1 = referral_set_setting($conn, 'invite_management_enabled', $enabledVal);
    $ok2 = referral_set_setting($conn, 'invite_management_disabled_message', $disabledMsg);
    if ($ok1 && $ok2) {
        $toggleMessage = $enabledVal === '1'
            ? 'Invite Management ENABLED — invite/referral works in the mobile app.'
            : 'Invite Management DISABLED — invite APIs and referral rewards are blocked for the app.';
        $toggleMessageType = 'success';
    } else {
        $toggleMessage = 'Failed to save Invite Management setting.';
        $toggleMessageType = 'danger';
    }
}

$inviteEnabled = referral_invite_enabled($conn);
$inviteDisabledMessage = referral_invite_disabled_message($conn);

head();
?>

<div class="main-panel">
  <div class="content-wrapper">

    <!-- Header -->
    <div class="row mb-4">
      <div class="col-12 d-flex justify-content-between align-items-start flex-wrap">
        <div>
          <h4 class="mb-1"><i class="fas fa-users"></i> Invite Management</h4>
          <p class="text-muted mb-0">Track all referral activity — who invited whom, referral codes, and coins disbursed.</p>
        </div>
        <span class="badge <?php echo $inviteEnabled ? 'badge-success' : 'badge-danger'; ?> p-2 mt-1">
          <?php echo $inviteEnabled ? 'ENABLED' : 'DISABLED'; ?>
        </span>
      </div>
    </div>

    <?php if ($toggleMessage): ?>
    <div class="alert alert-<?php echo htmlspecialchars($toggleMessageType); ?>"><?php echo htmlspecialchars($toggleMessage); ?></div>
    <?php endif; ?>

    <div class="row mb-4">
      <div class="col-12">
        <div class="card border-<?php echo $inviteEnabled ? 'success' : 'danger'; ?>">
          <div class="card-header <?php echo $inviteEnabled ? 'bg-success' : 'bg-danger'; ?> text-white">
            <h5 class="mb-0"><i class="fas fa-toggle-on"></i> Invite kill switch</h5>
          </div>
          <div class="card-body">
            <p class="text-muted mb-3">
              OFF = mobile invite/referral is blocked:
              <code>invite_api.php</code>, apply-code on profile, and register referral rewards.
              App can poll <code>invite_status.php</code> or <code>invite_api.php?action=status</code>.
            </p>
            <form method="post" class="mb-0">
              <input type="hidden" name="action" value="toggle_invite">
              <div class="form-check form-switch mb-3">
                <input class="form-check-input" type="checkbox" role="switch" id="inviteSwitch"
                    name="invite_management_enabled" value="1"
                    <?php echo $inviteEnabled ? 'checked' : ''; ?>
                    style="width: 3em; height: 1.5em;"
                    onchange="document.getElementById('inviteLabel').textContent = this.checked ? 'ENABLED — invites allowed' : 'DISABLED — blocked for app';">
                <label class="form-check-label ml-2 font-weight-bold" for="inviteSwitch" id="inviteLabel">
                  <?php echo $inviteEnabled ? 'ENABLED — invites allowed' : 'DISABLED — blocked for app'; ?>
                </label>
              </div>
              <label class="font-weight-bold">Disabled message (returned to app)</label>
              <input type="text" class="form-control mb-3" name="invite_management_disabled_message"
                  value="<?php echo htmlspecialchars($inviteDisabledMessage); ?>"
                  placeholder="Invite rewards are temporarily unavailable.">
              <button type="submit" class="btn btn-primary">Save</button>
            </form>
          </div>
        </div>
      </div>
    </div>

    <!-- Stats Cards -->
    <div class="row mb-4" id="statsRow">
      <div class="col-xl-3 col-md-6 mb-3">
        <div class="card border-left-primary shadow h-100 py-2">
          <div class="card-body">
            <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">Total Invites</div>
            <div class="h5 mb-0 font-weight-bold text-gray-800" id="statTotalInvites">---</div>
          </div>
        </div>
      </div>
      <div class="col-xl-3 col-md-6 mb-3">
        <div class="card border-left-success shadow h-100 py-2">
          <div class="card-body">
            <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Total Inviters</div>
            <div class="h5 mb-0 font-weight-bold text-gray-800" id="statTotalInviters">---</div>
          </div>
        </div>
      </div>
      <div class="col-xl-3 col-md-6 mb-3">
        <div class="card border-left-warning shadow h-100 py-2">
          <div class="card-body">
            <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">Today Invites</div>
            <div class="h5 mb-0 font-weight-bold text-gray-800" id="statTodayInvites">---</div>
          </div>
        </div>
      </div>
      <div class="col-xl-3 col-md-6 mb-3">
        <div class="card border-left-danger shadow h-100 py-2">
          <div class="card-body">
            <div class="text-xs font-weight-bold text-danger text-uppercase mb-1">Total Coins Disbursed</div>
            <div class="h5 mb-0 font-weight-bold text-gray-800" id="statTotalCoins">---</div>
          </div>
        </div>
      </div>
    </div>

    <!-- Filters -->
    <div class="row mb-4">
      <div class="col-12">
        <div class="card">
          <div class="card-body">
            <h5 class="card-title"><i class="fas fa-filter"></i> Filters</h5>
            <div class="row">
              <div class="col-md-3 form-group">
                <label>Search</label>
                <input type="text" class="form-control" id="filterSearch" placeholder="Username or referral code...">
              </div>
              <div class="col-md-2 form-group">
                <label>Date From</label>
                <input type="date" class="form-control" id="filterDateFrom">
              </div>
              <div class="col-md-2 form-group">
                <label>Date To</label>
                <input type="date" class="form-control" id="filterDateTo">
              </div>
              <div class="col-md-2 form-group">
                <label>&nbsp;</label>
                <button class="btn btn-primary btn-block" id="btnApply">
                  <i class="fas fa-search"></i> Apply
                </button>
              </div>
              <div class="col-md-2 form-group">
                <label>&nbsp;</label>
                <button class="btn btn-outline-secondary btn-block" id="btnReset">
                  <i class="fas fa-redo"></i> Reset
                </button>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Data Table -->
    <div class="row">
      <div class="col-12 grid-margin stretch-card">
        <div class="card">
          <div class="card-body">
            <h5 class="card-title"><i class="fas fa-table"></i> Referral Records</h5>
            <div class="table-responsive">
              <table class="table table-striped table-hover" id="inviteTable">
                <thead class="table-dark">
                  <tr>
                    <th>#</th>
                    <th>Who Invited</th>
                    <th>Who Came on Invitation</th>
                    <th>Referral Code</th>
                    <th>Coins Disbursed</th>
                    <th>Date</th>
                  </tr>
                </thead>
                <tbody id="inviteTableBody">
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
    const API_URL = (window.ADMIN_APP_CONFIG && window.ADMIN_APP_CONFIG.apiBaseUrl)
        ? window.ADMIN_APP_CONFIG.apiBaseUrl.replace(/\/$/, '') + '/invite_management_api.php'
        : 'https://swanstarvoice.online/invite_management_api.php';
    let currentPage = 1;
    let totalPages = 1;

    function loadData(page) {
        page = page || 1;
        currentPage = page;

        $('#inviteTableBody').html('<tr><td colspan="6" class="text-center"><div class="spinner-border text-primary" role="status"></div><p class="mt-2">Loading...</p></td></tr>');

        $.ajax({
            url: API_URL,
            type: 'POST',
            data: {
                action: 'fetch_invites',
                page: page,
                search: $('#filterSearch').val(),
                date_from: $('#filterDateFrom').val(),
                date_to: $('#filterDateTo').val()
            },
            dataType: 'json',
            success: function(response) {
                if (response.status === 'success') {
                    // Update stats
                    const stats = response.stats;
                    $('#statTotalInvites').text(numberFormat(stats.total_invites));
                    $('#statTotalInviters').text(numberFormat(stats.total_inviters));
                    $('#statTodayInvites').text(numberFormat(stats.today_invites || 0));
                    $('#statTotalCoins').text(numberFormat(stats.total_coins_disbursed, 0) + ' Gold');

                    // Render table
                    if (response.data && response.data.length > 0) {
                        let html = '';
                        response.data.forEach(function(row, index) {
                            const rowNum = ((page - 1) * 25) + index + 1;
                            html += `
                                <tr>
                                    <td>${rowNum}</td>
                                    <td>
                                        <strong>${escapeHtml(row.inviter_username)}</strong>
                                        <br><small class="text-muted">ID: ${row.inviter_id}</small>
                                    </td>
                                    <td>
                                        <strong>${escapeHtml(row.invitee_username)}</strong>
                                        <br><small class="text-muted">ID: ${row.invitee_id}</small>
                                    </td>
                                    <td>
                                        <code>${escapeHtml(row.used_referral_code)}</code>
                                        <br><small class="text-muted">Owner: ${escapeHtml(row.inviter_code)}</small>
                                    </td>
                                    <td>
                                        <span class="badge badge-success">+${numberFormat(row.coins_disbursed, 0)} Gold</span>
                                    </td>
                                    <td>${escapeHtml(row.joined_at)}</td>
                                </tr>`;
                        });
                        $('#inviteTableBody').html(html);
                    } else {
                        $('#inviteTableBody').html('<tr><td colspan="6" class="text-center text-muted">No referral records found.</td></tr>');
                    }

                    // Pagination
                    const pag = response.pagination;
                    totalPages = pag.total_pages;
                    const start = (page - 1) * 25 + 1;
                    const end = Math.min(page * 25, pag.total);
                    $('#paginationInfo').text('Showing ' + start + ' to ' + end + ' of ' + pag.total + ' entries');

                    let pagHtml = '';
                    if (totalPages > 1) {
                        pagHtml += '<li class="page-item ' + (page <= 1 ? 'disabled' : '') + '"><a class="page-link" href="#" data-page="' + (page - 1) + '">&laquo; Prev</a></li>';
                        for (let i = 1; i <= totalPages; i++) {
                            if (i === 1 || i === totalPages || (i >= page - 2 && i <= page + 2)) {
                                pagHtml += '<li class="page-item ' + (i === page ? 'active' : '') + '"><a class="page-link" href="#" data-page="' + i + '">' + i + '</a></li>';
                            } else if (i === page - 3 || i === page + 3) {
                                pagHtml += '<li class="page-item disabled"><span class="page-link">...</span></li>';
                            }
                        }
                        pagHtml += '<li class="page-item ' + (page >= totalPages ? 'disabled' : '') + '"><a class="page-link" href="#" data-page="' + (page + 1) + '">Next &raquo;</a></li>';
                    }
                    $('#paginationNav').html(pagHtml);
                }
            },
            error: function() {
                $('#inviteTableBody').html('<tr><td colspan="6" class="text-center text-danger">Failed to load data.</td></tr>');
            }
        });
    }

    function escapeHtml(str) {
        if (!str) return '';
        return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function numberFormat(num, decimals) {
        decimals = (decimals !== undefined) ? decimals : 0;
        num = parseFloat(num) || 0;
        return num.toLocaleString('en-US', { minimumFractionDigits: decimals, maximumFractionDigits: decimals });
    }

    // Initial load
    loadData(1);

    // Apply filters
    $('#btnApply').on('click', function() {
        loadData(1);
    });

    // Reset filters
    $('#btnReset').on('click', function() {
        $('#filterSearch').val('');
        $('#filterDateFrom').val('');
        $('#filterDateTo').val('');
        loadData(1);
    });

    // Pagination click
    $(document).on('click', '#paginationNav .page-link[data-page]', function(e) {
        e.preventDefault();
        const page = parseInt($(this).data('page'));
        if (page >= 1 && page <= totalPages) {
            loadData(page);
            $('html, body').animate({ scrollTop: $('#inviteTable').offset().top - 100 }, 300);
        }
    });
});
</script>

<style>
.border-left-primary { border-left: 4px solid #4e73df !important; }
.border-left-success { border-left: 4px solid #1cc88a !important; }
.border-left-warning { border-left: 4px solid #f6c23e !important; }
.border-left-danger { border-left: 4px solid #e74a3b !important; }
</style>

<?php
foot();
?>
