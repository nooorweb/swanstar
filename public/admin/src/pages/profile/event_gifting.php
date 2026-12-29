<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../../../login/');
    exit();
}

if (!check_access('event_gifting')) {
    echo '<div class="alert alert-danger m-4">You do not have permission to access Event Gifting.</div>';
    foot();
    exit;
}

head();
?>

<h1 class="mb-4">Event Gifting</h1>
<p class="text-muted mb-4">Leaderboard: user who <strong>bought (sent) the most event gifts</strong> appears at the <strong>top</strong>, sorted by event gift count, then total coins spent.</p>

<div class="card shadow-sm mb-4">
    <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
        <h5 class="mb-0"><i class="mdi mdi-party-popper me-2"></i>Event Gift Leaderboard</h5>
        <button class="btn btn-light btn-sm" id="refreshRankings">
            <i class="fas fa-sync-alt"></i> Refresh
        </button>
    </div>
    <div class="card-body">
        <div class="row mb-3">
            <div class="col-md-2">
                <label class="form-label">Start Date</label>
                <input type="date" class="form-control" id="startDateFilter">
            </div>
            <div class="col-md-2">
                <label class="form-label">End Date</label>
                <input type="date" class="form-control" id="endDateFilter">
            </div>
            <div class="col-md-2 d-flex align-items-end">
                <button class="btn btn-primary w-100" id="applyFilters">
                    <i class="fas fa-filter me-1"></i> Apply
                </button>
            </div>
            <div class="col-md-4">
                <label class="form-label">Search User</label>
                <input type="text" class="form-control" id="searchInput" placeholder="Name, username, email, or user ID">
            </div>
            <div class="col-md-2 d-flex align-items-end">
                <button class="btn btn-outline-secondary w-100" id="clearFilters">Clear</button>
            </div>
        </div>

        <div class="row mb-3">
            <div class="col-md-3">
                <div class="card bg-info text-white">
                    <div class="card-body py-3">
                        <h6 class="card-title mb-1">Users (this page)</h6>
                        <h3 class="mb-0" id="summaryUsers">0</h3>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card bg-success text-white">
                    <div class="card-body py-3">
                        <h6 class="card-title mb-1">Event Gifts Sent</h6>
                        <h3 class="mb-0" id="summaryEventCount">0</h3>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card bg-warning text-dark">
                    <div class="card-body py-3">
                        <h6 class="card-title mb-1">Total Gold (page)</h6>
                        <h3 class="mb-0" id="summaryGold">0</h3>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card bg-primary text-white">
                    <div class="card-body py-3">
                        <h6 class="card-title mb-1">Total Diamonds (page)</h6>
                        <h3 class="mb-0" id="summaryDiamond">0</h3>
                    </div>
                </div>
            </div>
        </div>

        <div class="alert alert-info py-2 mb-3" id="apiStatusAlert">
            <strong>Status:</strong> <span id="apiStatus">Loading...</span>
        </div>

        <div class="table-responsive">
            <table class="table table-striped table-hover align-middle" id="eventGiftingTable">
                <thead class="table-dark">
                    <tr>
                        <th>#</th>
                        <th>User</th>
                        <th>User ID</th>
                        <th>Country</th>
                        <th>Event Gift Count <i class="mdi mdi-sort-descending text-warning" title="Highest first"></i></th>
                        <th>Total Coins</th>
                        <th>Gold</th>
                        <th>Diamonds</th>
                        <th>Last Event Gift</th>
                    </tr>
                </thead>
                <tbody id="eventGiftingTableBody">
                    <tr>
                        <td colspan="9" class="text-center py-4">
                            <div class="spinner-border text-primary" role="status"></div>
                            <p class="mt-2 mb-0">Loading rankings...</p>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="d-flex justify-content-between align-items-center mt-3">
            <div>
                <span id="paginationInfo" class="text-muted">Showing 0 users</span>
            </div>
            <div>
                <button class="btn btn-outline-primary btn-sm" id="prevPage" disabled>Previous</button>
                <span class="mx-2" id="pageIndicator">Page 1</span>
                <button class="btn btn-outline-primary btn-sm" id="nextPage" disabled>Next</button>
            </div>
        </div>
    </div>
</div>

<script>
const EVENT_GIFT_API = ((window.ADMIN_APP_CONFIG && window.ADMIN_APP_CONFIG.apiBaseUrl)
    ? window.ADMIN_APP_CONFIG.apiBaseUrl
    : window.location.origin) + '/get_event_gift_ranking.php';

let allRankings = [];
let currentPage = 1;
const itemsPerPage = 25;
let totalUsers = 0;

$(document).ready(function() {
    loadRankings();

    $('#refreshRankings, #applyFilters').on('click', function() {
        currentPage = 1;
        loadRankings();
    });

    $('#clearFilters').on('click', function() {
        $('#startDateFilter, #endDateFilter, #searchInput').val('');
        currentPage = 1;
        loadRankings();
    });

    $('#searchInput').on('keypress', function(e) {
        if (e.key === 'Enter') {
            currentPage = 1;
            loadRankings();
        }
    });

    $('#prevPage').on('click', function() {
        if (currentPage > 1) {
            currentPage--;
            loadRankings();
        }
    });

    $('#nextPage').on('click', function() {
        const maxPage = Math.ceil(totalUsers / itemsPerPage) || 1;
        if (currentPage < maxPage) {
            currentPage++;
            loadRankings();
        }
    });
});

function loadRankings() {
    const offset = (currentPage - 1) * itemsPerPage;
    const params = new URLSearchParams({
        limit: String(itemsPerPage),
        offset: String(offset),
    });

    const startDate = $('#startDateFilter').val();
    const endDate = $('#endDateFilter').val();
    const search = $('#searchInput').val().trim();

    if (startDate) params.set('start_date', startDate);
    if (endDate) params.set('end_date', endDate);
    if (search) params.set('search', search);

    $('#apiStatus').text('Loading...');
    $('#eventGiftingTableBody').html(`
        <tr><td colspan="9" class="text-center py-4">
            <div class="spinner-border text-primary" role="status"></div>
        </td></tr>
    `);

    $.ajax({
        url: EVENT_GIFT_API + '?' + params.toString(),
        method: 'GET',
        dataType: 'json',
        success: function(response) {
            if (response.status !== 'success') {
                $('#apiStatus').text('Error: ' + (response.message || 'Unknown'));
                showTableMessage(response.message || 'Failed to load data');
                return;
            }

            allRankings = response.rankings || [];
            totalUsers = (response.pagination && response.pagination.total_users) || 0;

            updateSummary(response.summary || {});
            renderTable();
            updatePagination();

            $('#apiStatus').text('Loaded ' + allRankings.length + ' of ' + totalUsers + ' users');
        },
        error: function() {
            $('#apiStatus').text('Network error');
            showTableMessage('Network error while loading event gift rankings');
        },
    });
}

function updateSummary(summary) {
    $('#summaryUsers').text(summary.users_in_page || 0);
    $('#summaryEventCount').text(formatNumber(summary.event_gifts_in_page || 0));
    $('#summaryGold').text(formatNumber(summary.total_gold_in_page || 0));
    $('#summaryDiamond').text(formatNumber(summary.total_diamond_in_page || 0));
}

function renderTable() {
    if (!allRankings.length) {
        showTableMessage('No event gift activity found for the selected filters.');
        return;
    }

    let html = '';
    allRankings.forEach(function(row) {
        const profile = row.profile_url
            ? `<img src="${escapeHtml(row.profile_url)}" alt="" class="rounded-circle me-2" width="36" height="36" onerror="this.style.display='none'">`
            : '';

        const rankBadge = row.rank === 1
            ? 'bg-warning text-dark'
            : (row.rank === 2 ? 'bg-secondary' : (row.rank === 3 ? 'bg-info' : 'bg-secondary'));
        const rowClass = row.rank <= 3 ? 'table-warning' : '';

        html += `
            <tr class="${rowClass}">
                <td><span class="badge ${rankBadge}">${row.rank}</span></td>
                <td>
                    <div class="d-flex align-items-center">
                        ${profile}
                        <div>
                            <strong>${escapeHtml(row.display_name || 'N/A')}</strong><br>
                            <small class="text-muted">${escapeHtml(row.email || '')}</small>
                        </div>
                    </div>
                </td>
                <td>${row.user_id}</td>
                <td>${escapeHtml(row.country || '—')}</td>
                <td><span class="badge bg-success fs-6">${formatNumber(row.event_gift_count)}</span></td>
                <td><strong>${formatNumber(row.total_coins)}</strong></td>
                <td><span class="badge bg-warning text-dark">${formatNumber(row.total_gold)} 🪙</span></td>
                <td><span class="badge bg-primary">${formatNumber(row.total_diamond)} 💎</span></td>
                <td>${formatDate(row.last_event_gift_at)}</td>
            </tr>
        `;
    });

    $('#eventGiftingTableBody').html(html);
}

function showTableMessage(message) {
    $('#eventGiftingTableBody').html(`<tr><td colspan="9" class="text-center text-muted py-4">${escapeHtml(message)}</td></tr>`);
}

function updatePagination() {
    const maxPage = Math.ceil(totalUsers / itemsPerPage) || 1;
    const start = totalUsers === 0 ? 0 : (currentPage - 1) * itemsPerPage + 1;
    const end = Math.min(currentPage * itemsPerPage, totalUsers);

    $('#paginationInfo').text(totalUsers ? `Showing ${start}–${end} of ${totalUsers} users` : 'Showing 0 users');
    $('#pageIndicator').text('Page ' + currentPage + ' / ' + maxPage);
    $('#prevPage').prop('disabled', currentPage <= 1);
    $('#nextPage').prop('disabled', currentPage >= maxPage);
}

function formatNumber(value) {
    const num = Number(value) || 0;
    return num.toLocaleString(undefined, { maximumFractionDigits: 2 });
}

function formatDate(value) {
    if (!value) return '—';
    const d = new Date(value);
    if (isNaN(d.getTime())) return value;
    return d.toLocaleString();
}

function escapeHtml(text) {
    if (text == null) return '';
    return String(text)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}
</script>

<?php
foot();
