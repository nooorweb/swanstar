<?php
/**
 * Top Rechargers Leaderboard Page — Swan Star Admin Dashboard.
 * Features:
 *  - Global view by default
 *  - Country filtering (Bangladesh, Pakistan, Egypt, Indonesia, etc.)
 *  - Period filtering (All Time, This Month, Today)
 *  - Individual "Download DP" action button on every row
 *  - "Export PDF" formatted report with DPs
 *  - "Download All DPs (ZIP)" bulk package
 */
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

head();

$hasAccess = check_access('user_coin_report') || check_access('top_rechargers') || admin_is_super_admin();
?>

<style>
.tr-card {
    border-radius: 12px;
    border: none;
    box-shadow: 0 4px 12px rgba(0,0,0,0.06);
    transition: transform .2s ease;
}
.tr-stat-card {
    border-radius: 10px;
    padding: 18px 20px;
    color: #fff;
    position: relative;
    overflow: hidden;
    margin-bottom: 18px;
}
.tr-stat-card .icon-watermark {
    position: absolute;
    right: 15px;
    bottom: 5px;
    font-size: 50px;
    opacity: 0.18;
}
.tr-stat-card h3 {
    font-size: 1.8rem;
    font-weight: 700;
    margin-bottom: 2px;
}
.tr-stat-card .lbl {
    font-size: 0.85rem;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    opacity: 0.9;
}
.bg-gradient-gold {
    background: linear-gradient(135deg, #f59e0b, #d97706);
}
.bg-gradient-green {
    background: linear-gradient(135deg, #10b981, #059669);
}
.bg-gradient-blue {
    background: linear-gradient(135deg, #3b82f6, #1d4ed8);
}
.bg-gradient-purple {
    background: linear-gradient(135deg, #8b5cf6, #6d28d9);
}

.dp-avatar {
    width: 48px;
    height: 48px;
    border-radius: 50%;
    object-fit: cover;
    border: 2px solid #e2e8f0;
    transition: transform .2s ease, box-shadow .2s ease;
    cursor: pointer;
}
.dp-avatar:hover {
    transform: scale(1.15);
    box-shadow: 0 4px 10px rgba(0,0,0,0.2);
}
.rank-badge-cell {
    width: 32px;
    height: 32px;
    line-height: 32px;
    text-align: center;
    border-radius: 50%;
    font-weight: 700;
    font-size: 0.95rem;
    display: inline-block;
}
.rank-1-badge {
    background: #fef3c7;
    color: #b45309;
    border: 1px solid #fde68a;
    box-shadow: 0 2px 6px rgba(245, 158, 11, 0.3);
}
.rank-2-badge {
    background: #f1f5f9;
    color: #475569;
    border: 1px solid #cbd5e1;
    box-shadow: 0 2px 6px rgba(100, 116, 139, 0.2);
}
.rank-3-badge {
    background: #ffedd5;
    color: #c2410c;
    border: 1px solid #fed7aa;
    box-shadow: 0 2px 6px rgba(249, 115, 22, 0.2);
}
.rank-other-badge {
    color: #64748b;
    font-weight: 600;
}
.country-badge {
    display: inline-block;
    padding: 4px 10px;
    border-radius: 6px;
    background: #f1f5f9;
    color: #334155;
    font-weight: 600;
    font-size: 0.8rem;
}
.badge-vip {
    background: #fef08a;
    color: #854d0e;
    font-size: 0.75rem;
    padding: 2px 6px;
    border-radius: 4px;
    font-weight: 700;
}
.badge-svip {
    background: #fbcfe8;
    color: #9d174d;
    font-size: 0.75rem;
    padding: 2px 6px;
    border-radius: 4px;
    font-weight: 700;
}
.btn-download-dp {
    border-radius: 6px;
    font-size: 0.8rem;
    font-weight: 600;
    padding: 4px 10px;
}
</style>

<div class="container-fluid py-2">
    <!-- Header -->
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h2 class="mb-1 text-dark fw-bold">
                <i class="mdi mdi-trophy-award text-warning"></i> Top Rechargers Leaderboard
            </h2>
            <p class="text-muted mb-0">
                Official ranking of top coin buyers & rechargers across Swan Star. Default is Global.
            </p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <button type="button" class="btn btn-outline-secondary btn-sm" id="btnRefresh">
                <i class="mdi mdi-refresh"></i> Refresh
            </button>
            <button type="button" class="btn btn-danger btn-sm" id="btnExportPdf">
                <i class="mdi mdi-file-pdf-box"></i> Export PDF Report
            </button>
            <button type="button" class="btn btn-primary btn-sm" id="btnDownloadZip">
                <i class="mdi mdi-folder-download"></i> Download All DPs (ZIP)
            </button>
        </div>
    </div>

    <?php if (!$hasAccess): ?>
        <div class="alert alert-danger">
            <i class="mdi mdi-lock"></i> You do not have permission to view the Top Rechargers leaderboard.
        </div>
    <?php else: ?>

    <!-- Summary Stats -->
    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3">
            <div class="tr-stat-card bg-gradient-gold shadow-sm">
                <div class="lbl">Total Recharged (Coins)</div>
                <h3 id="statTotalCoins">...</h3>
                <div class="small">1,000,000 coins = $1.00 USD</div>
                <i class="mdi mdi-coin icon-watermark"></i>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="tr-stat-card bg-gradient-green shadow-sm">
                <div class="lbl">Total Value (USD)</div>
                <h3 id="statTotalUsd">...</h3>
                <div class="small">Official virtual currency turnover</div>
                <i class="mdi mdi-currency-usd icon-watermark"></i>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="tr-stat-card bg-gradient-blue shadow-sm">
                <div class="lbl">Rechargers Listed</div>
                <h3 id="statUserCount">0</h3>
                <div class="small" id="statFilterTag">Global ranking</div>
                <i class="mdi mdi-account-group icon-watermark"></i>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="tr-stat-card bg-gradient-purple shadow-sm">
                <div class="lbl">🥇 #1 Recharger</div>
                <h3 id="statTopUser" style="font-size: 1.4rem; text-overflow: ellipsis; overflow: hidden; white-space: nowrap;">...</h3>
                <div class="small">Platform Champion</div>
                <i class="mdi mdi-crown icon-watermark"></i>
            </div>
        </div>
    </div>

    <!-- Filter Card -->
    <div class="card tr-card mb-4">
        <div class="card-body">
            <form id="filterForm" class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label class="form-label fw-bold text-secondary small">Country</label>
                    <select class="form-select" id="fCountry">
                        <option value="" selected>🌐 Global (All Countries)</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label fw-bold text-secondary small">Period</label>
                    <select class="form-select" id="fPeriod">
                        <option value="30days" selected>Last 30 Days (1 Month)</option>
                        <option value="month">This Month (Calendar)</option>
                        <option value="all">All Time</option>
                        <option value="today">Today</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label fw-bold text-secondary small">Limit</label>
                    <select class="form-select" id="fLimit">
                        <option value="10">Top 10</option>
                        <option value="25">Top 25</option>
                        <option value="50" selected>Top 50</option>
                        <option value="100">Top 100</option>
                        <option value="200">Top 200</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-bold text-secondary small">Search</label>
                    <input type="text" class="form-control" id="fSearch" placeholder="Search by name, ID or Unique ID...">
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary w-100 fw-bold">
                        <i class="mdi mdi-filter"></i> Apply Filter
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Leaderboard Table Card -->
    <div class="card tr-card">
        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap">
            <h5 class="mb-0 fw-bold text-dark">
                <i class="mdi mdi-format-list-numbered text-primary"></i> 
                <span id="tableTitle">Global Top Rechargers</span>
            </h5>
            <span class="badge bg-light text-dark border" id="tableCounter">Showing 0 users</span>
        </div>
        <div class="card-body p-0 table-responsive">
            <table class="table table-hover align-middle mb-0" id="mainTable">
                <thead class="table-light">
                    <tr>
                        <th style="width: 60px; text-align: center;">Rank</th>
                        <th style="width: 70px; text-align: center;">DP</th>
                        <th>User Details</th>
                        <th>Country</th>
                        <th style="text-align: right;">Total Recharged (Coins)</th>
                        <th style="text-align: right;">USD Value</th>
                        <th style="text-align: center; width: 90px;">Transfers</th>
                        <th style="width: 140px; text-align: center;">Action</th>
                    </tr>
                </thead>
                <tbody id="tableBody">
                    <tr>
                        <td colspan="8" class="text-center py-5 text-muted">
                            <i class="mdi mdi-loading mdi-spin fs-2"></i>
                            <div class="mt-2">Loading leaderboard data...</div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <?php endif; ?>
</div>

<!-- Modal for DP Preview -->
<div class="modal fade" id="dpModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 shadow-lg text-center p-3">
            <div class="modal-body p-0">
                <img id="dpModalImg" src="/logo.png" class="img-fluid rounded mb-3" style="max-height: 280px; object-fit: cover; width: 100%;" alt="DP Preview">
                <h5 class="fw-bold mb-1" id="dpModalName">User Name</h5>
                <p class="text-muted small mb-3" id="dpModalId">ID: ...</p>
                <a id="dpModalDownloadBtn" href="#" class="btn btn-primary btn-sm w-100">
                    <i class="mdi mdi-download"></i> Download Profile Picture
                </a>
            </div>
        </div>
    </div>
</div>

<script>
(function() {
    const API_URL = <?php echo json_encode(rtrim((string) (defined('BASE_URL') ? BASE_URL : ''), '/') . '/pages/profile/top_rechargers_api.php'); ?>;
    const PRINT_URL = <?php echo json_encode(rtrim((string) (defined('BASE_URL') ? BASE_URL : ''), '/') . '/pages/profile/top_rechargers_print.php'); ?>;
    
    let currentData = [];

    // Load available countries dropdown
    function loadCountries() {
        fetch(API_URL + '?action=countries')
            .then(res => res.json())
            .then(res => {
                if (res.status === 'success' && Array.isArray(res.data)) {
                    const select = document.getElementById('fCountry');
                    res.data.forEach(item => {
                        if (item.country && item.country.toLowerCase() !== 'unknown') {
                            const opt = document.createElement('option');
                            opt.value = item.country;
                            opt.textContent = `${item.country} (${item.user_count} users)`;
                            select.appendChild(opt);
                        }
                    });
                }
            })
            .catch(err => console.error('Error loading countries:', err));
    }

    // Load leaderboard data
    function loadLeaderboard() {
        const country = document.getElementById('fCountry').value;
        const period = document.getElementById('fPeriod').value;
        const limit = document.getElementById('fLimit').value;
        const search = document.getElementById('fSearch').value;

        const tbody = document.getElementById('tableBody');
        tbody.innerHTML = `
            <tr>
                <td colspan="8" class="text-center py-5 text-muted">
                    <i class="mdi mdi-loading mdi-spin fs-2 text-primary"></i>
                    <div class="mt-2">Fetching ranking data...</div>
                </td>
            </tr>
        `;

        const params = new URLSearchParams({
            action: 'list',
            country: country,
            period: period,
            limit: limit,
            search: search
        });

        fetch(API_URL + '?' + params.toString())
            .then(res => res.json())
            .then(res => {
                if (res.status !== 'success') {
                    tbody.innerHTML = `<tr><td colspan="8" class="text-center text-danger py-4">${res.message || 'Error loading data'}</td></tr>`;
                    return;
                }

                currentData = res.data || [];
                const summary = res.summary || {};

                // Update summary cards
                document.getElementById('statTotalCoins').textContent = summary.total_coins_formatted || '0';
                document.getElementById('statTotalUsd').textContent = summary.total_usd_formatted || '$0.00';
                document.getElementById('statUserCount').textContent = summary.count || 0;
                document.getElementById('statTopUser').textContent = summary.top_user || 'N/A';
                document.getElementById('statFilterTag').textContent = country ? `${country} ranking` : 'Global ranking';
                
                document.getElementById('tableTitle').textContent = country 
                    ? `Top Rechargers — ${country}` 
                    : 'Global Top Rechargers';
                document.getElementById('tableCounter').textContent = `Showing ${currentData.length} users`;

                if (currentData.length === 0) {
                    tbody.innerHTML = `<tr><td colspan="8" class="text-center text-muted py-5">No rechargers found matching your filter criteria.</td></tr>`;
                    return;
                }

                let html = '';
                currentData.forEach(user => {
                    let rankBadge = '';
                    if (user.rank === 1) {
                        rankBadge = `<span class="rank-badge-cell rank-1-badge">🥇</span>`;
                    } else if (user.rank === 2) {
                        rankBadge = `<span class="rank-badge-cell rank-2-badge">🥈</span>`;
                    } else if (user.rank === 3) {
                        rankBadge = `<span class="rank-badge-cell rank-3-badge">🥉</span>`;
                    } else {
                        rankBadge = `<span class="rank-badge-cell rank-other-badge">#${user.rank}</span>`;
                    }

                    let vipPill = '';
                    if (user.svip_level > 0) {
                        vipPill = `<span class="badge-svip ms-1">SVIP ${user.svip_level}</span>`;
                    } else if (user.vip_level > 0) {
                        vipPill = `<span class="badge-vip ms-1">VIP ${user.vip_level}</span>`;
                    }

                    const safeName = escapeHtml(user.name);
                    const safeUname = escapeHtml(user.username);
                    const safeUniqueId = escapeHtml(user.unique_user_id);
                    const dpUrl = escapeHtml(user.dp_url);

                    html += `
                        <tr>
                            <td class="text-center">${rankBadge}</td>
                            <td class="text-center">
                                <img src="${dpUrl}" 
                                     class="dp-avatar" 
                                     alt="DP" 
                                     onclick="previewDp('${dpUrl}', '${safeName}', '${safeUniqueId}', '${user.user_id}')"
                                     onerror="this.src='/logo.png'">
                            </td>
                            <td>
                                <div class="fw-bold text-dark">${safeName} ${vipPill}</div>
                                <div class="small text-muted">
                                    Unique ID: <strong class="text-primary">${safeUniqueId}</strong> 
                                    <span class="text-secondary">(ID: ${user.user_id})</span>
                                    ${user.wealth_level > 1 ? `<span class="badge bg-light text-dark ms-1">Lv ${user.wealth_level}</span>` : ''}
                                </div>
                            </td>
                            <td>
                                <span class="country-badge">${escapeHtml(user.country)}</span>
                            </td>
                            <td class="text-end fw-bold text-dark fs-6">
                                ${user.total_coins_formatted}
                            </td>
                            <td class="text-end fw-bold text-success">
                                ${user.total_usd_formatted}
                            </td>
                            <td class="text-center text-muted">
                                ${user.tx_count}
                            </td>
                            <td class="text-center">
                                <a href="${API_URL}?action=download_dp&user_id=${user.user_id}" 
                                   class="btn btn-outline-primary btn-sm btn-download-dp"
                                   title="Download DP image to your computer">
                                    <i class="mdi mdi-download"></i> Download DP
                                </a>
                            </td>
                        </tr>
                    `;
                });

                tbody.innerHTML = html;
            })
            .catch(err => {
                console.error('Error fetching leaderboard:', err);
                tbody.innerHTML = `<tr><td colspan="8" class="text-center text-danger py-4">Failed to connect to API</td></tr>`;
            });
    }

    function escapeHtml(str) {
        if (!str) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    // Modal preview for DP
    window.previewDp = function(url, name, uniqueId, userId) {
        document.getElementById('dpModalImg').src = url;
        document.getElementById('dpModalName').textContent = name;
        document.getElementById('dpModalId').textContent = `Unique ID: ${uniqueId} (System ID: ${userId})`;
        document.getElementById('dpModalDownloadBtn').href = `${API_URL}?action=download_dp&user_id=${userId}`;
        
        const modal = new bootstrap.Modal(document.getElementById('dpModal'));
        modal.show();
    };

    // Filter Form Submit
    document.getElementById('filterForm').addEventListener('submit', function(e) {
        e.preventDefault();
        loadLeaderboard();
    });

    // Refresh Button
    document.getElementById('btnRefresh').addEventListener('click', function() {
        loadLeaderboard();
    });

    // Export PDF Button
    document.getElementById('btnExportPdf').addEventListener('click', function() {
        const country = document.getElementById('fCountry').value;
        const period = document.getElementById('fPeriod').value;
        const limit = document.getElementById('fLimit').value;
        
        const params = new URLSearchParams({
            country: country,
            period: period,
            limit: limit,
            autoprint: '0'
        });
        
        window.open(PRINT_URL + '?' + params.toString(), '_blank');
    });

    // Download All DPs (ZIP) Button
    document.getElementById('btnDownloadZip').addEventListener('click', function() {
        const country = document.getElementById('fCountry').value;
        const period = document.getElementById('fPeriod').value;
        const limit = document.getElementById('fLimit').value;
        
        const params = new URLSearchParams({
            action: 'download_zip',
            country: country,
            period: period,
            limit: limit
        });
        
        window.location.href = API_URL + '?' + params.toString();
    });

    // Init
    loadCountries();
    loadLeaderboard();
})();
</script>
