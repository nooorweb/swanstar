<?php
session_start();
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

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
    <title>BD Agency Management</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        .stat-card { border-radius: 8px; color: #fff; }
        .stat-card h6 { opacity: 0.9; }
        .table-agency td { vertical-align: middle; }
        .badge-suspended { background: #dc3545; }
        .badge-active { background: #28a745; }
    </style>
</head>
<body>
    <div class="container-fluid">
        <h1 class="mb-4"><i class="fas fa-building"></i> BD Agency Management</h1>

        <!-- Dashboard -->
        <div class="row mb-4">
            <div class="col-md-3">
                <div class="card stat-card bg-primary">
                    <div class="card-body text-center">
                        <h6>Total Agencies</h6>
                        <h3 id="statTotalAgencies">0</h3>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card stat-card bg-success">
                    <div class="card-body text-center">
                        <h6>Active Agencies</h6>
                        <h3 id="statActiveAgencies">0</h3>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card stat-card bg-info">
                    <div class="card-body text-center">
                        <h6>Total Monthly Revenue</h6>
                        <h3 id="statMonthlyRevenue">0</h3>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card stat-card bg-warning text-dark">
                    <div class="card-body text-center">
                        <h6>Target Achieved %</h6>
                        <h3 id="statTargetPercent">0%</h3>
                    </div>
                </div>
            </div>
        </div>

        <!-- Toolbar -->
        <div class="card mb-4">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center">
                <h5 class="mb-0">Agency List</h5>
                <div class="d-flex flex-wrap gap-2 align-items-center">
                    <input type="text" class="form-control form-control-sm" id="searchAgency" placeholder="Search agency..." style="max-width: 200px;">
                    <select class="form-control form-control-sm" id="filterMonth" style="max-width: 150px;">
                        <option value="">Current month</option>
                    </select>
                    <select class="form-control form-control-sm" id="filterStatus" style="max-width: 120px;">
                        <option value="">All status</option>
                        <option value="active">Active</option>
                        <option value="suspended">Suspended</option>
                    </select>
                    <button class="btn btn-sm btn-success" onclick="showCreateModal()"><i class="fas fa-plus"></i> Create Agency</button>
                    <a class="btn btn-sm btn-secondary" href="#" id="exportCsvLink"><i class="fas fa-file-csv"></i> Export CSV</a>
                    <a class="btn btn-sm btn-secondary" href="#" id="exportExcelLink"><i class="fas fa-file-excel"></i> Export Excel</a>
                    <button class="btn btn-sm btn-primary" onclick="loadDashboard(); loadAgencies();"><i class="fas fa-sync-alt"></i> Refresh</button>
                </div>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover table-agency mb-0">
                        <thead class="thead-light">
                            <tr>
                                <th>Agency ID</th>
                                <th>Name</th>
                                <th>Owner</th>
                                <th>Agencies</th>
                                <th>Monthly Target</th>
                                <th>Achieved</th>
                                <th>Remaining</th>
                                <th>Revenue</th>
                                <th>Status</th>
                                <th>Created</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody id="agencyTableBody">
                            <tr><td colspan="11" class="text-center py-5"><i class="fas fa-spinner fa-spin"></i> Loading...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Create Agency Modal -->
    <div class="modal fade" id="createModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header"><h5 class="modal-title">Create Agency</h5><button type="button" class="close" data-dismiss="modal">&times;</button></div>
                <div class="modal-body">
                    <div class="form-group">
                        <label>Agency Name *</label>
                        <input type="text" class="form-control" id="createName" required>
                    </div>
                    <div class="form-group">
                        <label>Logo URL (optional)</label>
                        <input type="url" class="form-control" id="createLogoUrl" placeholder="https://...">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" onclick="createAgency()"><i class="fas fa-plus"></i> Create</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Edit Agency Modal -->
    <div class="modal fade" id="editModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header"><h5 class="modal-title">Edit Agency</h5><button type="button" class="close" data-dismiss="modal">&times;</button></div>
                <div class="modal-body">
                    <input type="hidden" id="editAgencyId">
                    <div class="form-group">
                        <label>Agency Name *</label>
                        <input type="text" class="form-control" id="editName" required>
                    </div>
                    <div class="form-group">
                        <label>Logo URL</label>
                        <input type="url" class="form-control" id="editLogoUrl">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" onclick="updateAgency()"><i class="fas fa-save"></i> Update</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Set Target Modal -->
    <div class="modal fade" id="targetModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header"><h5 class="modal-title">Set Monthly Target</h5><button type="button" class="close" data-dismiss="modal">&times;</button></div>
                <div class="modal-body">
                    <input type="hidden" id="targetAgencyId">
                    <p class="text-muted">Agency: <strong id="targetAgencyName"></strong></p>
                    <div class="form-group">
                        <label>Monthly Target *</label>
                        <input type="number" class="form-control" id="targetMonthlyTarget" min="0" step="0.01" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" onclick="saveTarget()"><i class="fas fa-check"></i> Save</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Report Modal -->
    <div class="modal fade" id="reportModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title"><i class="fas fa-chart-bar"></i> Agency Report</h5>
                    <button type="button" class="close text-white" data-bs-dismiss="modal" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                </div>
                <div class="modal-body" id="reportModalBody">
                    <div class="text-center py-5"><i class="fas fa-spinner fa-spin fa-2x"></i><p class="mt-2">Loading report...</p></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" data-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <script>
        const API_BASE = (function() {
            const origin = window.location.origin;
            const path = window.location.pathname;
            if (path.indexOf('/admin/') !== -1) return origin + '/bd_voice_agency_api.php';
            return origin + '/public/bd_voice_agency_api.php';
        })();

        let allAgencies = [];
        let currentMonth = new Date().toISOString().slice(0, 7);

        function buildMonthOptions() {
            const sel = document.getElementById('filterMonth');
            const opts = [sel.innerHTML];
            for (let i = 0; i < 12; i++) {
                const d = new Date();
                d.setMonth(d.getMonth() - i);
                const ym = d.toISOString().slice(0, 7);
                opts.push('<option value="' + ym + '">' + ym + '</option>');
            }
            sel.innerHTML = opts[0] + opts.slice(1).join('');
        }

        window.onload = function() {
            buildMonthOptions();
            loadDashboard();
            loadAgencies();
            document.getElementById('searchAgency').oninput = filterTable;
            document.getElementById('filterStatus').onchange = loadAgencies;
            document.getElementById('filterMonth').onchange = loadAgencies;
        };

        function getListParams() {
            const status = document.getElementById('filterStatus').value;
            const ym = document.getElementById('filterMonth').value || currentMonth;
            return { status, year_month: ym };
        }

        async function loadDashboard() {
            try {
                const r = await fetch(API_BASE + '?action=dashboard');
                const res = await r.json();
                if (res.status !== 'success') return;
                const d = res.data;
                document.getElementById('statTotalAgencies').textContent = d.total_agencies || 0;
                document.getElementById('statActiveAgencies').textContent = d.active_agencies || 0;
                document.getElementById('statMonthlyRevenue').textContent = formatNum(d.total_monthly_revenue);
                document.getElementById('statTargetPercent').textContent = (d.target_achieved_percent || 0) + '%';
            } catch (e) { console.error(e); }
        }

        async function loadAgencies() {
            const tbody = document.getElementById('agencyTableBody');
            tbody.innerHTML = '<tr><td colspan="11" class="text-center py-5"><i class="fas fa-spinner fa-spin"></i> Loading...</td></tr>';
            const { status, year_month } = getListParams();
            let url = API_BASE + '?action=list&year_month=' + encodeURIComponent(year_month);
            if (status) url += '&status=' + encodeURIComponent(status);
            try {
                const r = await fetch(url);
                const res = await r.json();
                if (res.status !== 'success') {
                    tbody.innerHTML = '<tr><td colspan="11" class="text-center text-danger">Error loading list</td></tr>';
                    return;
                }
                allAgencies = res.data || [];
                renderTable(allAgencies);
                setExportLinks(year_month);
            } catch (e) {
                tbody.innerHTML = '<tr><td colspan="11" class="text-center text-danger">Request failed</td></tr>';
            }
        }

        function setExportLinks(ym) {
            const base = API_BASE + '?action=export_monthly&year_month=' + encodeURIComponent(ym || currentMonth);
            document.getElementById('exportCsvLink').href = base + '&format=csv';
            document.getElementById('exportExcelLink').href = base + '&format=excel';
        }

        function filterTable() {
            const q = document.getElementById('searchAgency').value.trim().toLowerCase();
            if (!q) {
                renderTable(allAgencies);
                return;
            }
            const filtered = allAgencies.filter(a =>
                (a.agency_id && a.agency_id.toLowerCase().includes(q)) ||
                (a.agency_name && a.agency_name.toLowerCase().includes(q)) ||
                'admin'.includes(q)
            );
            renderTable(filtered);
        }

        function formatNum(n) {
            if (n == null) return '0';
            return new Intl.NumberFormat(undefined, { maximumFractionDigits: 2 }).format(n);
        }

        function renderTable(rows) {
            const tbody = document.getElementById('agencyTableBody');
            if (!rows || rows.length === 0) {
                tbody.innerHTML = '<tr><td colspan="11" class="text-center py-4">No agencies found</td></tr>';
                return;
            }
            tbody.innerHTML = rows.map(a => {
                const statusClass = a.status === 'suspended' ? 'badge-suspended' : 'badge-active';
                const remaining = Math.max(0, (a.monthly_target || 0) - (a.achieved_target || 0));
                return '<tr>' +
                    '<td>' + escapeHtml(a.agency_id) + '</td>' +
                    '<td>' + escapeHtml(a.agency_name) + '</td>' +
                    '<td>Admin</td>' +
                    '<td>' + (a.total_agencies || 0) + '</td>' +
                    '<td>' + formatNum(a.monthly_target) + '</td>' +
                    '<td>' + formatNum(a.achieved_target) + '</td>' +
                    '<td>' + formatNum(remaining) + '</td>' +
                    '<td>' + formatNum(a.revenue) + '</td>' +
                    '<td><span class="badge ' + statusClass + '">' + (a.status || 'active') + '</span></td>' +
                    '<td>' + (a.created_at ? a.created_at.slice(0, 10) : '-') + '</td>' +
                    '<td>' +
                    '<button type="button" class="btn btn-sm btn-outline-primary mr-1" onclick="event.preventDefault(); showReport(\'' + escapeHtml(a.agency_id) + '\'); return false;" title="Report"><i class="fas fa-chart-bar"></i></button>' +
                    '<button class="btn btn-sm btn-outline-secondary mr-1" onclick="showTargetModal(\'' + escapeHtml(a.agency_id) + '\',\'' + escapeHtml(a.agency_name) + '\',' + (a.monthly_target || 0) + ')" title="Set Target"><i class="fas fa-bullseye"></i></button>' +
                    '<button class="btn btn-sm btn-outline-info mr-1" onclick="showEditModal(\'' + escapeHtml(a.agency_id) + '\',\'' + escapeHtml(a.agency_name || '') + '\',\'' + escapeHtml((a.logo_url || '')) + '\')" title="Edit"><i class="fas fa-edit"></i></button>' +
                    (a.status === 'active' ? '<button class="btn btn-sm btn-outline-warning mr-1" onclick="suspendAgency(\'' + escapeHtml(a.agency_id) + '\')" title="Suspend"><i class="fas fa-pause"></i></button>' : '<button class="btn btn-sm btn-outline-success mr-1" onclick="activateAgency(\'' + escapeHtml(a.agency_id) + '\')" title="Activate"><i class="fas fa-play"></i></button>') +
                    '<button class="btn btn-sm btn-outline-danger" onclick="deleteAgency(\'' + escapeHtml(a.agency_id) + '\',\'' + escapeHtml(a.agency_name || '') + '\')" title="Delete"><i class="fas fa-trash"></i></button>' +
                    '</td></tr>';
            }).join('');
        }

        function escapeHtml(s) {
            if (s == null) return '';
            const div = document.createElement('div');
            div.textContent = s;
            return div.innerHTML;
        }

        function showCreateModal() {
            document.getElementById('createName').value = '';
            document.getElementById('createLogoUrl').value = '';
            $('#createModal').modal('show');
        }

        async function createAgency() {
            const name = document.getElementById('createName').value.trim();
            const logoUrl = document.getElementById('createLogoUrl').value.trim();
            if (!name) {
                alert('Agency name is required.');
                return;
            }
            const fd = new FormData();
            fd.append('action', 'create');
            fd.append('agency_name', name);
            if (logoUrl) fd.append('logo_url', logoUrl);
            try {
                const r = await fetch(API_BASE, { method: 'POST', body: fd });
                const res = await r.json();
                if (res.status === 'success') {
                    alert('Agency created: ' + res.agency_id);
                    $('#createModal').modal('hide');
                    loadDashboard();
                    loadAgencies();
                } else {
                    alert('Error: ' + (res.message || 'Unknown'));
                }
            } catch (e) {
                alert('Request failed: ' + e.message);
            }
        }

        function showEditModal(agencyId, name, logoUrl) {
            document.getElementById('editAgencyId').value = agencyId;
            document.getElementById('editName').value = name || '';
            document.getElementById('editLogoUrl').value = logoUrl || '';
            $('#editModal').modal('show');
        }

        async function updateAgency() {
            const agencyId = document.getElementById('editAgencyId').value;
            const name = document.getElementById('editName').value.trim();
            const logoUrl = document.getElementById('editLogoUrl').value.trim();
            if (!name) {
                alert('Name is required.');
                return;
            }
            const fd = new FormData();
            fd.append('action', 'edit');
            fd.append('agency_id', agencyId);
            fd.append('agency_name', name);
            fd.append('logo_url', logoUrl);
            try {
                const r = await fetch(API_BASE, { method: 'POST', body: fd });
                const res = await r.json();
                if (res.status === 'success') {
                    alert('Agency updated.');
                    $('#editModal').modal('hide');
                    loadAgencies();
                } else {
                    alert('Error: ' + (res.message || 'Unknown'));
                }
            } catch (e) {
                alert('Request failed: ' + e.message);
            }
        }

        function showTargetModal(agencyId, agencyName, currentTarget) {
            document.getElementById('targetAgencyId').value = agencyId;
            document.getElementById('targetAgencyName').textContent = agencyName || agencyId;
            document.getElementById('targetMonthlyTarget').value = currentTarget || 0;
            $('#targetModal').modal('show');
        }

        async function saveTarget() {
            const agencyId = document.getElementById('targetAgencyId').value;
            const monthlyTarget = document.getElementById('targetMonthlyTarget').value;
            const fd = new FormData();
            fd.append('action', 'target-update');
            fd.append('agency_id', agencyId);
            fd.append('monthly_target', monthlyTarget);
            try {
                const r = await fetch(API_BASE, { method: 'POST', body: fd });
                const res = await r.json();
                if (res.status === 'success') {
                    alert('Target updated.');
                    $('#targetModal').modal('hide');
                    loadDashboard();
                    loadAgencies();
                } else {
                    alert('Error: ' + (res.message || 'Unknown'));
                }
            } catch (e) {
                alert('Request failed: ' + e.message);
            }
        }

        async function showReport(agencyId) {
            var reportModalEl = document.getElementById('reportModal');
            if (!reportModalEl) return;
            if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                var reportModal;
                if (typeof bootstrap.Modal.getOrCreateInstance === 'function') {
                    reportModal = bootstrap.Modal.getOrCreateInstance(reportModalEl);
                } else {
                    reportModal = bootstrap.Modal.getInstance ? bootstrap.Modal.getInstance(reportModalEl) : null;
                    if (!reportModal) reportModal = new bootstrap.Modal(reportModalEl);
                }
                reportModal.show();
            } else {
                $(reportModalEl).modal('show');
            }
            const body = document.getElementById('reportModalBody');
            body.innerHTML = '<div class="text-center py-5"><i class="fas fa-spinner fa-spin fa-2x"></i><p class="mt-2">Loading report...</p></div>';
            try {
                const r = await fetch(API_BASE + '?action=report&agency_id=' + encodeURIComponent(agencyId));
                const res = await r.json();
                if (res.status !== 'success') {
                    body.innerHTML = '<div class="alert alert-danger">' + escapeHtml(res.message || 'Failed to load report') + '</div>';
                    return;
                }
                const d = res.data;
                let html = '<div class="mb-4">';
                if (d.logo_url) html += '<p class="text-center"><img src="' + escapeHtml(d.logo_url) + '" alt="Logo" class="img-thumbnail" style="max-height: 80px;"></p>';
                html += '<h5 class="text-center">' + escapeHtml(d.agency_name || d.agency_id) + '</h5>';
                html += '<p class="text-center text-muted small">' + escapeHtml(d.agency_id) + ' &nbsp;|&nbsp; Owner: Admin &nbsp;|&nbsp; Status: <span class="badge ' + (d.status === 'active' ? 'badge-active' : 'badge-suspended') + '">' + escapeHtml(d.status) + '</span> &nbsp;|&nbsp; Created: ' + (d.created_at ? d.created_at.slice(0, 10) : '-') + '</p></div>';
                html += '<div class="row mb-4">';
                html += '<div class="col-md-3"><div class="card bg-light"><div class="card-body text-center"><h6 class="text-muted">Agencies Created</h6><h4>' + (d.total_agencies || 0) + '</h4></div></div></div>';
                html += '<div class="col-md-3"><div class="card bg-light"><div class="card-body text-center"><h6 class="text-muted">Monthly Target</h6><h4>' + formatNum(d.monthly_target) + '</h4></div></div></div>';
                html += '<div class="col-md-3"><div class="card bg-light"><div class="card-body text-center"><h6 class="text-muted">Achieved</h6><h4>' + formatNum(d.achieved_target) + '</h4></div></div></div>';
                html += '<div class="col-md-3"><div class="card bg-light"><div class="card-body text-center"><h6 class="text-muted">Revenue</h6><h4>' + formatNum(d.revenue) + '</h4></div></div></div>';
                html += '</div>';
                html += '<p class="mb-2"><strong>Current month:</strong> ' + escapeHtml(d.current_month || '') + ' &nbsp; <strong>Remaining target:</strong> ' + formatNum(d.remaining_target) + '</p>';
                if (d.assigned_agencies && d.assigned_agencies.length > 0) {
                    html += '<h6 class="mt-4 mb-2">Agencies under this BD</h6>';
                    html += '<div class="table-responsive"><table class="table table-sm table-bordered"><thead class="thead-light"><tr><th>#</th><th>Agency</th><th>Code</th><th>Owner/User</th><th>Assigned</th></tr></thead><tbody>';
                    d.assigned_agencies.forEach(function(agency, index) {
                        html += '<tr>';
                        html += '<td>' + (index + 1) + '</td>';
                        html += '<td>' + escapeHtml(agency.agency_name || '') + '<br><small class="text-muted">ID: ' + escapeHtml(String(agency.agency_id || '')) + '</small></td>';
                        html += '<td><code>' + escapeHtml(agency.agency_code || '-') + '</code></td>';
                        html += '<td>' + escapeHtml(agency.agency_owner_name || 'N/A') + '<br><small class="text-muted">ID: ' + escapeHtml(String(agency.agency_owner_id || '')) + (agency.agency_owner_email ? ' | ' + escapeHtml(agency.agency_owner_email) : '') + '</small></td>';
                        html += '<td>' + (agency.assigned_at ? escapeHtml(agency.assigned_at.slice(0, 10)) : '-') + '</td>';
                        html += '</tr>';
                    });
                    html += '</tbody></table></div>';
                } else {
                    html += '<p class="text-muted small mt-3">No agencies are created under this BD yet.</p>';
                }
                if (d.history && d.history.length > 0) {
                    html += '<h6 class="mt-4 mb-2">Last 12 months history</h6>';
                    html += '<div class="table-responsive"><table class="table table-sm table-bordered"><thead class="thead-light"><tr><th>Month</th><th>Target</th><th>Achieved</th><th>Revenue</th></tr></thead><tbody>';
                    d.history.forEach(function(row) {
                        html += '<tr><td>' + escapeHtml(row.year_month) + '</td><td>' + formatNum(row.monthly_target) + '</td><td>' + formatNum(row.achieved_target) + '</td><td>' + formatNum(row.revenue) + '</td></tr>';
                    });
                    html += '</tbody></table></div>';
                } else {
                    html += '<p class="text-muted small mt-3">No monthly history yet.</p>';
                }
                body.innerHTML = html;
            } catch (e) {
                body.innerHTML = '<div class="alert alert-danger">Error loading report: ' + escapeHtml(e.message) + '</div>';
            }
        }

        async function suspendAgency(agencyId) {
            if (!confirm('Suspend this agency?')) return;
            const fd = new FormData();
            fd.append('action', 'suspend');
            fd.append('agency_id', agencyId);
            try {
                const r = await fetch(API_BASE, { method: 'POST', body: fd });
                const res = await r.json();
                if (res.status === 'success') {
                    loadDashboard();
                    loadAgencies();
                } else alert('Error: ' + (res.message || 'Unknown'));
            } catch (e) { alert('Request failed'); }
        }

        async function activateAgency(agencyId) {
            const fd = new FormData();
            fd.append('action', 'activate');
            fd.append('agency_id', agencyId);
            try {
                const r = await fetch(API_BASE, { method: 'POST', body: fd });
                const res = await r.json();
                if (res.status === 'success') {
                    loadDashboard();
                    loadAgencies();
                } else alert('Error: ' + (res.message || 'Unknown'));
            } catch (e) { alert('Request failed'); }
        }

        function deleteAgency(agencyId, agencyName) {
            if (!confirm('Delete agency “‘ + agencyName + ’”? This cannot be undone.')) return;
            const fd = new FormData();
            fd.append('action', 'delete');
            fd.append('agency_id', agencyId);
            fetch(API_BASE, { method: 'POST', body: fd })
                .then(r => r.json())
                .then(res => {
                    if (res.status === 'success') {
                        alert('Agency deleted.');
                        loadDashboard();
                        loadAgencies();
                    } else alert('Error: ' + (res.message || 'Unknown'));
                })
                .catch(() => alert('Request failed'));
        }
    </script>
</body>
</html>
