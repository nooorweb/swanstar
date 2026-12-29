<?php
session_start();
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../../../login/');
    exit();
}

head();

$adminManagerUrl = admin_manager_url();
$trackActivityApiUrl = admin_site_origin() . '/track_activity_api.php';
?>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script>
const ADMIN_MANAGER_URL = <?php echo json_encode($adminManagerUrl, JSON_UNESCAPED_SLASHES); ?>;
const TRACK_ACTIVITY_API_URL = <?php echo json_encode($trackActivityApiUrl, JSON_UNESCAPED_SLASHES); ?>;
</script>

<div class="main-panel">
  <div class="content-wrapper">

    <div class="row">
      <div class="col-12 grid-margin stretch-card">
        <div class="card">
          <div class="card-body">
            <h4 class="card-title"><i class="fas fa-history"></i> Track Sub-Admin Activity</h4>
            <p class="card-description">Monitor what your sub-admins are doing — view their activity logs.</p>

            <div class="table-responsive">
              <table class="table table-hover" id="subAdminsTable">
                <thead>
                  <tr>
                    <th>ID</th>
                    <th>Username</th>
                    <th>Country</th>
                    <th>Role</th>
                    <th>Created At</th>
                    <th>Total Actions</th>
                    <th>Action</th>
                  </tr>
                </thead>
                <tbody id="subAdminsTableBody">
                  <tr><td colspan="7" class="text-center">Loading...</td></tr>
                </tbody>
              </table>
            </div>

          </div>
        </div>
      </div>
    </div>

  </div>
</div>

<script>
$(document).ready(function() {
    loadSubAdmins();

    function loadSubAdmins() {
        $.ajax({
            url: ADMIN_MANAGER_URL,
            type: 'POST',
            data: { action: 'fetch_admins' },
            dataType: 'json',
            success: function(response) {
                if (response.status === 'success') {
                    let html = '';
                    if (response.data && response.data.length > 0) {
                        // Filter only sub_admins and fetch activity counts
                        const subAdmins = response.data.filter(u => u.role === 'sub_admin');
                        if (subAdmins.length > 0) {
                            let loaded = 0;
                            subAdmins.forEach(function(user) {
                                // Get activity count for this admin
                                $.ajax({
                                    url: TRACK_ACTIVITY_API_URL,
                                    type: 'POST',
                                    data: { action: 'count', admin_id: user.id },
                                    dataType: 'json',
                                    success: function(res) {
                                        loaded++;
                                        const count = (res.status === 'success') ? res.count : 0;
                                        updateRow(user, count);
                                        if (loaded === subAdmins.length) {
                                            sortTable();
                                        }
                                    },
                                    error: function() {
                                        loaded++;
                                        updateRow(user, 0);
                                        if (loaded === subAdmins.length) {
                                            sortTable();
                                        }
                                    }
                                });
                            });

                            function updateRow(user, count) {
                                let row = `
                                    <tr data-id="${user.id}">
                                        <td>${user.id}</td>
                                        <td><strong>${escapeHtml(user.username)}</strong></td>
                                        <td>${escapeHtml(user.country || 'Global')}</td>
                                        <td><span class="badge badge-info">${escapeHtml(user.role)}</span></td>
                                        <td>${escapeHtml(user.created_at)}</td>
                                        <td><span class="badge badge-primary">${count}</span></td>
                                        <td>
                                            <a href="view_admin_activity.php?admin_id=${user.id}&name=${encodeURIComponent(user.username)}"
                                               class="btn btn-sm btn-primary text-white" title="View Activity">
                                                <i class="fas fa-eye"></i> View Activity
                                            </a>
                                        </td>
                                    </tr>`;
                                html += row;
                            }

                            if (html === '') {
                                html = '<tr><td colspan="7" class="text-center">No sub-admins found.</td></tr>';
                            }
                            $('#subAdminsTableBody').html(html);
                        } else {
                            html = '<tr><td colspan="7" class="text-center">No sub-admin accounts found.</td></tr>';
                            $('#subAdminsTableBody').html(html);
                        }
                    } else {
                        html = '<tr><td colspan="7" class="text-center">No users found.</td></tr>';
                        $('#subAdminsTableBody').html(html);
                    }
                }
            }
        });
    }

    function escapeHtml(str) {
        if (!str) return '';
        return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }
});
</script>

<?php
foot();
?>
