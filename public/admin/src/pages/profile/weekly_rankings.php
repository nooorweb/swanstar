<?php
/**
 * Weekly Rankings Dashboard — Swan Star Admin Dashboard.
 * Dual leaderboards for:
 *   1. 👑 Game King (King Gaming Winners) — Settled match wins
 *   2. ⭐ Weekly Star (Top Gifters) — Event gifts or all gifts
 * Features:
 *   - This Week vs Previous Week (Last Week) toggle
 *   - Country filter (Global default + all active countries)
 *   - Top 10 / 20 / 50 limit selector
 *   - Top 3 visual podium cards
 *   - DP preview modal & instant DP download
 */
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

head();

$hasAccess = check_access('user_coin_report') || check_access('top_rechargers') || admin_is_super_admin() || admin_is_country_super_admin();
?>

<style>
.wr-card {
    border-radius: 12px;
    border: none;
    box-shadow: 0 4px 16px rgba(0,0,0,0.06);
    transition: transform .2s ease;
    background: #ffffff;
}
.wr-tab-btn {
    border-radius: 8px;
    font-weight: 600;
    padding: 10px 22px;
    font-size: 0.95rem;
    transition: all .2s ease;
    border: 1px solid #e2e8f0;
    background: #f8fafc;
    color: #475569;
}
.wr-tab-btn:hover {
    background: #edf2f7;
    color: #1e293b;
}
.wr-tab-btn.active {
    background: #1e283d;
    color: #ffffff;
    border-color: #1e283d;
    box-shadow: 0 4px 10px rgba(30,40,61,0.25);
}
.period-btn-group .btn {
    font-size: 0.85rem;
    font-weight: 600;
    padding: 6px 14px;
}
.period-btn-group .btn.active {
    background-color: #0d6efd;
    color: #ffffff;
    border-color: #0d6efd;
}

/* Podium Cards */
.podium-card {
    border-radius: 14px;
    padding: 20px 16px;
    text-align: center;
    position: relative;
    overflow: hidden;
    color: #1e293b;
    border: 1px solid rgba(0,0,0,0.06);
    box-shadow: 0 4px 14px rgba(0,0,0,0.05);
    background: #fff;
    transition: transform .25s ease, box-shadow .25s ease;
}
.podium-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 8px 22px rgba(0,0,0,0.1);
}
.podium-rank-1 {
    background: linear-gradient(180deg, #fffbeb 0%, #ffffff 100%);
    border: 2px solid #fcd34d;
}
.podium-rank-2 {
    background: linear-gradient(180deg, #f8fafc 0%, #ffffff 100%);
    border: 2px solid #cbd5e1;
}
.podium-rank-3 {
    background: linear-gradient(180deg, #fff7ed 0%, #ffffff 100%);
    border: 2px solid #fdba74;
}
.podium-crown {
    font-size: 1.8rem;
    line-height: 1;
    margin-bottom: 6px;
}
.podium-dp {
    width: 72px;
    height: 72px;
    border-radius: 50%;
    object-fit: cover;
    margin: 0 auto 10px;
    display: block;
    border: 3px solid #ffffff;
    box-shadow: 0 4px 10px rgba(0,0,0,0.12);
    cursor: pointer;
    transition: transform .2s ease;
}
.podium-dp:hover {
    transform: scale(1.1);
}
.podium-name {
    font-size: 1.05rem;
    font-weight: 700;
    margin-bottom: 2px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.podium-sub {
    font-size: 0.8rem;
    color: #64748b;
    margin-bottom: 8px;
}
.podium-score {
    font-size: 1.35rem;
    font-weight: 800;
    color: #0f172a;
    margin-bottom: 2px;
}
.podium-score-sub {
    font-size: 0.78rem;
    color: #94a3b8;
}

/* Leaderboard Table Badges */
.rank-badge-cell {
    width: 34px;
    height: 34px;
    line-height: 34px;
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
    background: #f8fafc;
    border: 1px solid #e2e8f0;
}
.dp-avatar {
    width: 46px;
    height: 46px;
    border-radius: 50%;
    object-fit: cover;
    border: 2px solid #e2e8f0;
    transition: transform .2s ease, box-shadow .2s ease;
    cursor: pointer;
}
.dp-avatar:hover {
    transform: scale(1.15);
    box-shadow: 0 4px 10px rgba(0,0,0,0.18);
}
.country-badge {
    display: inline-block;
    padding: 3px 8px;
    border-radius: 6px;
    background: #f1f5f9;
    color: #334155;
    font-weight: 600;
    font-size: 0.78rem;
}
.btn-download-dp {
    border-radius: 6px;
    font-size: 0.8rem;
    font-weight: 600;
    padding: 4px 10px;
}
.date-range-badge {
    font-size: 0.85rem;
    padding: 6px 12px;
    border-radius: 8px;
    background: #e2e8f0;
    color: #334155;
    font-weight: 600;
}
</style>

<div class="container-fluid py-2">
    <!-- Header -->
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h2 class="mb-1 text-dark fw-bold">
                <i class="mdi mdi-crown text-warning"></i> Weekly Rankings
            </h2>
            <p class="text-muted mb-0">
                Official leaderboards for <strong>King Gaming</strong> (Game King) and <strong>Weekly Stars</strong> across Swan Star.
            </p>
        </div>
        <div class="d-flex gap-2 align-items-center flex-wrap">
            <span class="date-range-badge" id="dateRangeDisplay">
                <i class="mdi mdi-calendar-range"></i> Loading dates...
            </span>
            <button type="button" class="btn btn-outline-secondary btn-sm" id="btnRefresh">
                <i class="mdi mdi-refresh"></i> Refresh
            </button>
        </div>
    </div>

    <?php if (!$hasAccess): ?>
        <div class="alert alert-danger">
            <i class="mdi mdi-lock"></i> You do not have permission to view the Weekly Rankings.
        </div>
    <?php else: ?>

    <!-- Main Navigation Tabs: Game King vs Weekly Star -->
    <div class="d-flex gap-2 mb-3 border-bottom pb-2 flex-wrap align-items-center">
        <button type="button" class="wr-tab-btn active" id="tabGameKing" data-tab="game_king">
            <i class="mdi mdi-gamepad-variant"></i> 👑 King Gaming (Game King)
        </button>
        <button type="button" class="wr-tab-btn" id="tabWeeklyStar" data-tab="weekly_star">
            <i class="mdi mdi-star-circle"></i> ⭐ Weekly Star
        </button>
    </div>

    <!-- Filter Control Bar -->
    <div class="card wr-card mb-4">
        <div class="card-body p-3">
            <form id="filterForm" class="row g-2 align-items-center">
                <!-- Period Toggle -->
                <div class="col-auto">
                    <label class="form-label small text-muted mb-1 d-block">Period</label>
                    <div class="btn-group period-btn-group" role="group">
                        <button type="button" class="btn btn-outline-primary active" id="periodThisWeek" data-period="this_week">
                            This Week
                        </button>
                        <button type="button" class="btn btn-outline-primary" id="periodLastWeek" data-period="last_week">
                            Previous Week
                        </button>
                    </div>
                </div>

                <!-- Country Filter -->
                <div class="col-auto">
                    <label class="form-label small text-muted mb-1 d-block" for="fCountry">Country</label>
                    <select id="fCountry" class="form-select form-select-sm" style="min-width: 170px;">
                        <option value="all">🌍 Global (All Countries)</option>
                    </select>
                </div>

                <!-- Weekly Star Category Toggle (Visible only when Weekly Star tab is active) -->
                <div class="col-auto" id="starCategoryContainer" style="display: none;">
                    <label class="form-label small text-muted mb-1 d-block" for="fCategory">Category</label>
                    <select id="fCategory" class="form-select form-select-sm">
                        <option value="event">🎁 Event Gifts (Official Weekly Star)</option>
                        <option value="all">💎 All Gifts Sent</option>
                    </select>
                </div>

                <!-- Limit Selector -->
                <div class="col-auto">
                    <label class="form-label small text-muted mb-1 d-block" for="fLimit">Limit</label>
                    <select id="fLimit" class="form-select form-select-sm" style="width: 110px;">
                        <option value="10" selected>Top 10</option>
                        <option value="20">Top 20</option>
                        <option value="50">Top 50</option>
                    </select>
                </div>

                <div class="col-auto ms-auto align-self-end">
                    <button type="submit" class="btn btn-primary btn-sm px-3">
                        <i class="mdi mdi-filter"></i> Apply Filter
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Top 3 Podium Highlights -->
    <div id="podiumSection" class="row g-3 mb-4 justify-content-center" style="display: none;">
        <!-- Rank 2 (Left) -->
        <div class="col-12 col-md-4 order-2 order-md-1">
            <div class="podium-card podium-rank-2" id="podiumRank2">
                <div class="podium-crown">🥈</div>
                <img src="/logo.png" alt="Rank 2" class="podium-dp" id="podiumDp2" onerror="this.src='/logo.png'">
                <div class="podium-name" id="podiumName2">--</div>
                <div class="podium-sub" id="podiumSub2">Unique ID: --</div>
                <div class="mb-2">
                    <span class="country-badge" id="podiumCountry2">--</span>
                </div>
                <div class="podium-score" id="podiumScore2">0</div>
                <div class="podium-score-sub" id="podiumScoreLabel2">Coins Won</div>
            </div>
        </div>

        <!-- Rank 1 (Center) -->
        <div class="col-12 col-md-4 order-1 order-md-2">
            <div class="podium-card podium-rank-1" id="podiumRank1">
                <div class="podium-crown">👑 🥇</div>
                <img src="/logo.png" alt="Rank 1" class="podium-dp" id="podiumDp1" onerror="this.src='/logo.png'">
                <div class="podium-name" id="podiumName1">--</div>
                <div class="podium-sub" id="podiumSub1">Unique ID: --</div>
                <div class="mb-2">
                    <span class="country-badge" id="podiumCountry1">--</span>
                </div>
                <div class="podium-score text-warning" id="podiumScore1">0</div>
                <div class="podium-score-sub" id="podiumScoreLabel1">Coins Won</div>
            </div>
        </div>

        <!-- Rank 3 (Right) -->
        <div class="col-12 col-md-4 order-3 order-md-3">
            <div class="podium-card podium-rank-3" id="podiumRank3">
                <div class="podium-crown">🥉</div>
                <img src="/logo.png" alt="Rank 3" class="podium-dp" id="podiumDp3" onerror="this.src='/logo.png'">
                <div class="podium-name" id="podiumName3">--</div>
                <div class="podium-sub" id="podiumSub3">Unique ID: --</div>
                <div class="mb-2">
                    <span class="country-badge" id="podiumCountry3">--</span>
                </div>
                <div class="podium-score" id="podiumScore3">0</div>
                <div class="podium-score-sub" id="podiumScoreLabel3">Coins Won</div>
            </div>
        </div>
    </div>

    <!-- Main Leaderboard Table Card -->
    <div class="card wr-card">
        <div class="card-header bg-white py-3 border-0 d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 text-dark fw-bold" id="tableTitle">
                    👑 Game King Leaderboard
                </h5>
                <small class="text-muted" id="tableSubtitle">Showing top users for the selected period</small>
            </div>
            <div class="text-muted small">
                Total Shown: <strong class="text-dark" id="statTotalShown">0</strong> users
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="text-center" style="width: 70px;">Rank</th>
                        <th class="text-center" style="width: 70px;">Avatar</th>
                        <th>User Details</th>
                        <th>Country</th>
                        <th class="text-center" id="colActivityHeader">Rounds Won</th>
                        <th class="text-end" id="colScoreHeader">Total Coins Won</th>
                        <th class="text-end" id="colSecondaryHeader">Biggest Win</th>
                        <th class="text-center" style="width: 140px;">Actions</th>
                    </tr>
                </thead>
                <tbody id="leaderboardBody">
                    <tr>
                        <td colspan="8" class="text-center py-5 text-muted">
                            <div class="spinner-border text-primary spinner-border-sm me-2" role="status"></div>
                            Loading weekly leaderboard...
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
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="dpModalName">User Profile Picture</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body text-center p-4">
                <img id="dpModalImg" src="" alt="DP" class="img-fluid rounded shadow mb-3" style="max-height: 380px;">
                <div class="text-muted small" id="dpModalId"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                <a id="dpModalDownloadBtn" href="#" class="btn btn-primary btn-sm">
                    <i class="mdi mdi-download"></i> Download High-Res DP
                </a>
            </div>
        </div>
    </div>
</div>

<script>
(function() {
    const API_URL = <?php echo json_encode(rtrim((string) (defined('BASE_URL') ? BASE_URL : '/admin/src/'), '/') . '/pages/profile/weekly_rankings_api.php'); ?>;
    let currentTab = 'game_king';
    let currentPeriod = 'this_week';
    let currentData = [];

    // Elements
    const tabGameKing = document.getElementById('tabGameKing');
    const tabWeeklyStar = document.getElementById('tabWeeklyStar');
    const periodThisWeek = document.getElementById('periodThisWeek');
    const periodLastWeek = document.getElementById('periodLastWeek');
    const fCountry = document.getElementById('fCountry');
    const fLimit = document.getElementById('fLimit');
    const fCategory = document.getElementById('fCategory');
    const starCategoryContainer = document.getElementById('starCategoryContainer');
    const tbody = document.getElementById('leaderboardBody');
    const tableTitle = document.getElementById('tableTitle');
    const tableSubtitle = document.getElementById('tableSubtitle');
    const colActivityHeader = document.getElementById('colActivityHeader');
    const colScoreHeader = document.getElementById('colScoreHeader');
    const colSecondaryHeader = document.getElementById('colSecondaryHeader');
    const dateRangeDisplay = document.getElementById('dateRangeDisplay');
    const podiumSection = document.getElementById('podiumSection');
    const statTotalShown = document.getElementById('statTotalShown');

    function escapeHtml(str) {
        if (!str) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    // Load available countries
    function loadCountries() {
        fetch(`${API_URL}?action=countries`)
            .then(res => res.json())
            .then(res => {
                if (res.status === 'success' && Array.isArray(res.data)) {
                    fCountry.innerHTML = '<option value="all">🌍 Global (All Countries)</option>';
                    res.data.forEach(item => {
                        const opt = document.createElement('option');
                        opt.value = item.code;
                        opt.textContent = `${item.name} (${item.code})`;
                        fCountry.appendChild(opt);
                    });
                }
            })
            .catch(err => console.error('Error loading countries:', err));
    }

    // Load Leaderboard Data
    function loadLeaderboard() {
        tbody.innerHTML = `
            <tr>
                <td colspan="8" class="text-center py-5 text-muted">
                    <div class="spinner-border text-primary spinner-border-sm me-2" role="status"></div>
                    Fetching ${currentTab === 'game_king' ? 'King Gaming' : 'Weekly Star'} rankings...
                </td>
            </tr>
        `;

        const country = fCountry.value;
        const limit = fLimit.value;
        const category = fCategory ? fCategory.value : 'event';

        const params = new URLSearchParams({
            action: currentTab,
            period: currentPeriod,
            country: country,
            limit: limit,
        });

        if (currentTab === 'weekly_star') {
            params.set('category', category);
        }

        fetch(`${API_URL}?` + params.toString())
            .then(res => res.json())
            .then(res => {
                if (res.status !== 'success') {
                    tbody.innerHTML = `<tr><td colspan="8" class="text-center text-danger py-4">${escapeHtml(res.message || 'Error loading rankings')}</td></tr>`;
                    podiumSection.style.display = 'none';
                    return;
                }

                currentData = res.leaderboard || [];
                statTotalShown.textContent = currentData.length;

                // Update date badge
                if (res.starts_at && res.ends_at) {
                    const startStr = res.starts_at.split(' ')[0];
                    const endStr = res.ends_at.split(' ')[0];
                    const periodLabel = currentPeriod === 'last_week' ? 'Previous Week' : 'This Week';
                    dateRangeDisplay.innerHTML = `<i class="mdi mdi-calendar-range"></i> <strong>${periodLabel}:</strong> ${startStr} to ${endStr}`;
                }

                // Update table column headers
                if (currentTab === 'game_king') {
                    tableTitle.innerHTML = '👑 Game King Leaderboard';
                    tableSubtitle.textContent = `Settled coins won in games (${currentPeriod === 'last_week' ? 'Previous Week' : 'This Week'})`;
                    colActivityHeader.textContent = 'Rounds Won';
                    colScoreHeader.textContent = 'Total Coins Won';
                    colSecondaryHeader.textContent = 'Biggest Win';
                    colSecondaryHeader.style.display = '';
                } else {
                    const catLabel = category === 'all' ? 'All Gifts' : 'Event Gifts';
                    tableTitle.innerHTML = `⭐ Weekly Star Leaderboard <span class="badge bg-warning text-dark ms-1">${catLabel}</span>`;
                    tableSubtitle.textContent = `Top gifters by value sent (${currentPeriod === 'last_week' ? 'Previous Week' : 'This Week'})`;
                    colActivityHeader.textContent = 'Gifts Sent';
                    colScoreHeader.textContent = 'Total Gift Points';
                    colSecondaryHeader.textContent = 'Last Activity';
                }

                // Render Podium
                renderPodium(currentData);

                // Render Rows
                if (currentData.length === 0) {
                    tbody.innerHTML = `<tr><td colspan="8" class="text-center text-muted py-5">No records found for the selected period and country filter.</td></tr>`;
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

                    const safeName = escapeHtml(user.display_name);
                    const safeUniqueId = escapeHtml(user.unique_user_id);
                    const safeCountry = escapeHtml(user.country);
                    const dpUrl = escapeHtml(user.dp_url);
                    const genderBadge = user.gender === 'female' ? '♀' : (user.gender === 'male' ? '♂' : '');
                    const genderColor = user.gender === 'female' ? 'text-danger' : 'text-primary';

                    let activityCol = '';
                    let scoreCol = '';
                    let secondaryCol = '';

                    if (currentTab === 'game_king') {
                        activityCol = `<span class="badge bg-light text-dark fw-bold fs-7">${user.winning_rounds.toLocaleString()} wins</span>`;
                        scoreCol = `
                            <div class="fw-bold text-dark fs-6">${escapeHtml(user.total_win_coins_formatted)}</div>
                            <div class="small text-warning fw-bold">${escapeHtml(user.total_win_coins_abbr)} gold</div>
                        `;
                        secondaryCol = `
                            <div class="text-dark small fw-bold">${escapeHtml(user.biggest_win_formatted)}</div>
                            <div class="text-muted" style="font-size: 11px;">${escapeHtml(user.biggest_win_abbr)}</div>
                        `;
                    } else {
                        activityCol = `<span class="badge bg-light text-dark fw-bold fs-7">${user.gifts_sent.toLocaleString()} gifts</span>`;
                        scoreCol = `
                            <div class="fw-bold text-dark fs-6">${escapeHtml(user.total_score_formatted)}</div>
                            <div class="small text-success fw-bold">${escapeHtml(user.total_score_abbr)} pts</div>
                        `;
                        secondaryCol = `<div class="text-muted small">${user.last_gift_at ? escapeHtml(user.last_gift_at.split(' ')[0]) : '--'}</div>`;
                    }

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
                                <div class="fw-bold text-dark">
                                    ${safeName} <span class="${genderColor} fw-bold">${genderBadge}</span>
                                </div>
                                <div class="small text-muted">
                                    Unique ID: <strong class="text-primary">${safeUniqueId}</strong> 
                                    <span class="text-secondary">(ID: ${user.user_id})</span>
                                </div>
                            </td>
                            <td>
                                <span class="country-badge">${safeCountry}</span>
                            </td>
                            <td class="text-center">${activityCol}</td>
                            <td class="text-end">${scoreCol}</td>
                            <td class="text-end">${secondaryCol}</td>
                            <td class="text-center">
                                <a href="${API_URL}?action=download_dp&user_id=${user.user_id}" 
                                   class="btn btn-outline-primary btn-sm btn-download-dp"
                                   title="Download user DP image">
                                    <i class="mdi mdi-download"></i> DP
                                </a>
                            </td>
                        </tr>
                    `;
                });

                tbody.innerHTML = html;
            })
            .catch(err => {
                console.error('Error fetching rankings:', err);
                tbody.innerHTML = `<tr><td colspan="8" class="text-center text-danger py-4">Failed to connect to API</td></tr>`;
                podiumSection.style.display = 'none';
            });
    }

    // Render Podium for Top 3
    function renderPodium(data) {
        if (!data || data.length === 0) {
            podiumSection.style.display = 'none';
            return;
        }

        podiumSection.style.display = 'flex';
        const isGameKing = (currentTab === 'game_king');
        const scoreLabel = isGameKing ? 'Total Coins Won' : 'Gift Points';

        for (let i = 1; i <= 3; i++) {
            const user = data[i - 1];
            const dpEl = document.getElementById(`podiumDp${i}`);
            const nameEl = document.getElementById(`podiumName${i}`);
            const subEl = document.getElementById(`podiumSub${i}`);
            const countryEl = document.getElementById(`podiumCountry${i}`);
            const scoreEl = document.getElementById(`podiumScore${i}`);
            const scoreLabelEl = document.getElementById(`podiumScoreLabel${i}`);

            if (user) {
                dpEl.src = user.dp_url;
                dpEl.onclick = () => previewDp(user.dp_url, user.display_name, user.unique_user_id, user.user_id);
                nameEl.textContent = user.display_name;
                subEl.textContent = `ID: ${user.unique_user_id || user.user_id}`;
                countryEl.textContent = user.country;
                scoreEl.textContent = isGameKing ? user.total_win_coins_abbr : user.total_score_abbr;
                scoreLabelEl.textContent = scoreLabel;
            } else {
                dpEl.src = '/logo.png';
                dpEl.onclick = null;
                nameEl.textContent = '--';
                subEl.textContent = 'No winner';
                countryEl.textContent = '--';
                scoreEl.textContent = '0';
                scoreLabelEl.textContent = scoreLabel;
            }
        }
    }

    // Lightbox modal for DP preview
    window.previewDp = function(url, name, uniqueId, userId) {
        document.getElementById('dpModalImg').src = url;
        document.getElementById('dpModalName').textContent = name;
        document.getElementById('dpModalId').textContent = `Unique ID: ${uniqueId} (System ID: ${userId})`;
        document.getElementById('dpModalDownloadBtn').href = `${API_URL}?action=download_dp&user_id=${userId}`;
        
        const modal = new bootstrap.Modal(document.getElementById('dpModal'));
        modal.show();
    };

    // Tab Switches
    tabGameKing.addEventListener('click', function() {
        if (currentTab === 'game_king') return;
        currentTab = 'game_king';
        tabGameKing.classList.add('active');
        tabWeeklyStar.classList.remove('active');
        starCategoryContainer.style.display = 'none';
        loadLeaderboard();
    });

    tabWeeklyStar.addEventListener('click', function() {
        if (currentTab === 'weekly_star') return;
        currentTab = 'weekly_star';
        tabWeeklyStar.classList.add('active');
        tabGameKing.classList.remove('active');
        starCategoryContainer.style.display = '';
        loadLeaderboard();
    });

    // Period Switches
    periodThisWeek.addEventListener('click', function() {
        if (currentPeriod === 'this_week') return;
        currentPeriod = 'this_week';
        periodThisWeek.classList.add('active');
        periodLastWeek.classList.remove('active');
        loadLeaderboard();
    });

    periodLastWeek.addEventListener('click', function() {
        if (currentPeriod === 'last_week') return;
        currentPeriod = 'last_week';
        periodLastWeek.classList.add('active');
        periodThisWeek.classList.remove('active');
        loadLeaderboard();
    });

    // Filter Form Submit
    document.getElementById('filterForm').addEventListener('submit', function(e) {
        e.preventDefault();
        loadLeaderboard();
    });

    // Refresh
    document.getElementById('btnRefresh').addEventListener('click', function() {
        loadLeaderboard();
    });

    // Init
    loadCountries();
    loadLeaderboard();
})();
</script>

<?php
foot();
?>

