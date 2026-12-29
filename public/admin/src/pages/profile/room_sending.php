<?php
include_once __DIR__ . '/../../config.php';  
include_once __DIR__ . '/../../function.php';

head();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Room Statistics Dashboard</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        /* body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 20px;
        } */

        .container {
            max-width: 1400px;
            margin: 0 auto;
            background: rgba(255, 255, 255, 0.95);
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            overflow: hidden;
        }

        header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 25px 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .logo {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .logo i {
            font-size: 32px;
        }

        .logo h1 {
            font-size: 28px;
            font-weight: 600;
        }

        .header-controls {
            display: flex;
            gap: 15px;
            align-items: center;
        }

        .time-period {
            background: rgba(255, 255, 255, 0.15);
            border: none;
            color: white;
            padding: 10px 15px;
            border-radius: 10px;
            font-size: 14px;
            cursor: pointer;
            transition: background 0.3s;
        }

        .time-period:hover {
            background: rgba(255, 255, 255, 0.25);
        }

        .time-period option {
            background: #764ba2;
            color: white;
        }

        .refresh-btn {
            background: #4CAF50;
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 10px;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 14px;
            transition: background 0.3s;
        }

        .refresh-btn:hover {
            background: #45a049;
        }

        .dashboard {
            padding: 25px;
        }

        .summary-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.08);
            transition: transform 0.3s, box-shadow 0.3s;
            cursor: pointer;
        }

        .card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.15);
        }

        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
        }

        .card-icon {
            width: 50px;
            height: 50px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            color: white;
        }

        .card-icon.gifts { background: linear-gradient(135deg, #667eea, #764ba2); }
        .card-icon.value { background: linear-gradient(135deg, #4CAF50, #8BC34A); }
        .card-icon.active { background: linear-gradient(135deg, #FF9800, #FF5722); }
        .card-icon.performance { background: linear-gradient(135deg, #2196F3, #03A9F4); }

        .card h3 {
            color: #666;
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        .card .value {
            font-size: 32px;
            font-weight: 700;
            color: #333;
            margin: 10px 0;
        }

        .card .change {
            font-size: 14px;
            color: #4CAF50;
        }

        .filters {
            background: #f8f9fa;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 30px;
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
        }

        .filter-group {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .filter-group label {
            font-size: 14px;
            font-weight: 600;
            color: #555;
        }

        .filter-select, .search-input {
            padding: 10px 15px;
            border: 2px solid #e0e0e0;
            border-radius: 10px;
            font-size: 14px;
            transition: border-color 0.3s;
        }

        .filter-select:focus, .search-input:focus {
            outline: none;
            border-color: #667eea;
        }

        .search-input {
            display: flex;
            align-items: center;
            gap: 10px;
            background: white;
        }

        .search-input input {
            flex: 1;
            border: none;
            outline: none;
            font-size: 14px;
        }

        .rooms-table-container {
            background: white;
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.08);
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        thead {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        th {
            padding: 18px 15px;
            text-align: left;
            font-weight: 600;
            cursor: pointer;
            user-select: none;
            transition: background 0.3s;
        }

        th:hover {
            background: rgba(255, 255, 255, 0.1);
        }

        th i {
            margin-left: 5px;
            font-size: 12px;
        }

        tbody tr {
            border-bottom: 1px solid #f0f0f0;
            transition: background 0.3s;
        }

        tbody tr:hover {
            background: #f9f9f9;
        }

        td {
            padding: 15px;
        }

        .room-info {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .room-avatar {
            width: 50px;
            height: 50px;
            border-radius: 10px;
            object-fit: cover;
        }

        .room-details h4 {
            font-weight: 600;
            color: #333;
            margin-bottom: 5px;
        }

        .room-details .code {
            font-size: 12px;
            color: #666;
            background: #f0f0f0;
            padding: 3px 8px;
            border-radius: 5px;
            display: inline-block;
        }

        .status-badge {
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }

        .status-active { background: #d4edda; color: #155724; }
        .status-inactive { background: #f8d7da; color: #721c24; }
        .status-pending { background: #fff3cd; color: #856404; }

        .private-badge {
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            background: #e3f2fd;
            color: #0d47a1;
        }

        .performance-bar {
            width: 100px;
            height: 8px;
            background: #e0e0e0;
            border-radius: 4px;
            overflow: hidden;
        }

        .performance-fill {
            height: 100%;
            border-radius: 4px;
        }

        .performance-high { background: linear-gradient(90deg, #4CAF50, #8BC34A); }
        .performance-medium { background: linear-gradient(90deg, #FF9800, #FF5722); }
        .performance-low { background: linear-gradient(90deg, #f44336, #e53935); }

        .leaderboards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
            margin-top: 30px;
        }

        .leaderboard-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.08);
        }

        .leaderboard-card h3 {
            color: #333;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .leaderboard-item {
            display: flex;
            align-items: center;
            gap: 15px;
            padding: 12px 0;
            border-bottom: 1px solid #f0f0f0;
        }

        .leaderboard-item:last-child {
            border-bottom: none;
        }

        .rank {
            width: 30px;
            height: 30px;
            background: #667eea;
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
        }

        .rank-1 { background: #FFD700; }
        .rank-2 { background: #C0C0C0; }
        .rank-3 { background: #CD7F32; }

        .leaderboard-info h4 {
            font-weight: 600;
            margin-bottom: 5px;
        }

        .leaderboard-info .value {
            font-size: 14px;
            color: #666;
        }

        .pagination {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 10px;
            padding: 20px;
        }

        .pagination-btn {
            padding: 10px 20px;
            background: #667eea;
            color: white;
            border: none;
            border-radius: 10px;
            cursor: pointer;
            transition: background 0.3s;
        }

        .pagination-btn:hover:not(:disabled) {
            background: #764ba2;
        }

        .pagination-btn:disabled {
            background: #cccccc;
            cursor: not-allowed;
        }

        .page-info {
            color: #666;
            font-size: 14px;
        }

        .loading {
            text-align: center;
            padding: 50px;
            color: #666;
        }

        .loading i {
            font-size: 48px;
            margin-bottom: 20px;
            color: #667eea;
        }

        @media (max-width: 768px) {
            .container {
                margin: 10px;
                border-radius: 15px;
            }
            
            header {
                flex-direction: column;
                gap: 15px;
                text-align: center;
            }
            
            .header-controls {
                width: 100%;
                justify-content: center;
            }
            
            .filters {
                grid-template-columns: 1fr;
            }
            
            table {
                display: block;
                overflow-x: auto;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <header>
            <div class="logo">
                <i class="fas fa-chart-line"></i>
                <h1>Room Statistics Dashboard</h1>
            </div>
            <div class="header-controls">
                <select id="timePeriod" class="time-period">
                    <option value="weekly">Weekly View</option>
                    <option value="monthly">Monthly View</option>
                    <option value="all">All Time</option>
                </select>
                <button id="refreshBtn" class="refresh-btn">
                    <i class="fas fa-sync-alt"></i>
                    Refresh Data
                </button>
            </div>
        </header>

        <div class="dashboard">
            <div class="summary-cards">
                <!-- Cards will be populated by JavaScript -->
            </div>

            <div class="filters">
                <div class="filter-group">
                    <label for="statusFilter">Status</label>
                    <select id="statusFilter" class="filter-select">
                        <option value="">All Status</option>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                        <option value="pending">Pending</option>
                    </select>
                </div>
                <div class="filter-group">
                    <label for="privacyFilter">Privacy</label>
                    <select id="privacyFilter" class="filter-select">
                        <option value="">All Rooms</option>
                        <option value="1">Private</option>
                        <option value="0">Public</option>
                    </select>
                </div>
                <div class="filter-group">
                    <label for="sortBy">Sort By</label>
                    <select id="sortBy" class="filter-select">
                        <option value="total_gifts_sent">Total Gifts</option>
                        <option value="total_gift_value">Total Value</option>
                        <option value="weekly_gifts_sent">Weekly Gifts</option>
                        <option value="today_gifts_sent">Today Gifts</option>
                    </select>
                </div>
                <div class="filter-group">
                    <label for="sortOrder">Sort Order</label>
                    <select id="sortOrder" class="filter-select">
                        <option value="DESC">Descending</option>
                        <option value="ASC">Ascending</option>
                    </select>
                </div>
                <div class="filter-group">
                    <label for="search">Search</label>
                    <div class="search-input">
                        <i class="fas fa-search"></i>
                        <input type="text" id="search" placeholder="Search rooms or codes...">
                    </div>
                </div>
            </div>

            <div class="rooms-table-container">
                <table id="roomsTable">
                    <thead>
                        <tr>
                            <th onclick="sortTable('room_name')">Room Name <i class="fas fa-sort"></i></th>
                            <th onclick="sortTable('status')">Status <i class="fas fa-sort"></i></th>
                            <th onclick="sortTable('is_private')">Privacy <i class="fas fa-sort"></i></th>
                            <th onclick="sortTable('total_gifts_sent')">Total Gifts <i class="fas fa-sort"></i></th>
                            <th onclick="sortTable('total_gift_value')">Total Value <i class="fas fa-sort"></i></th>
                            <th onclick="sortTable('weekly_gifts_sent')">This Week <i class="fas fa-sort"></i></th>
                            <th onclick="sortTable('performance_scores.value_score')">Performance <i class="fas fa-sort"></i></th>
                        </tr>
                    </thead>
                    <tbody id="roomsTableBody">
                        <!-- Data will be populated by JavaScript -->
                    </tbody>
                </table>
            </div>

            <div class="pagination" id="pagination">
                <!-- Pagination will be populated by JavaScript -->
            </div>

            <div class="leaderboards" id="leaderboards">
                <!-- Leaderboards will be populated by JavaScript -->
            </div>
        </div>
    </div>

    <script>
        // Configuration
        const API_URL = 'https://swanstarvoice.online/rooms_stats2.php'; // Replace with your API URL
        let currentPage = 1;
        let currentSort = 'total_gifts_sent';
        let currentOrder = 'DESC';
        let currentFilters = {
            time_period: 'weekly',
            status: '',
            is_private: '',
            search: ''
        };

        // DOM Elements
        const summaryCards = document.querySelector('.summary-cards');
        const roomsTableBody = document.getElementById('roomsTableBody');
        const paginationContainer = document.getElementById('pagination');
        const leaderboardsContainer = document.getElementById('leaderboards');

        // Initialize dashboard
        document.addEventListener('DOMContentLoaded', () => {
            loadDashboardData();
            
            // Add event listeners
            document.getElementById('refreshBtn').addEventListener('click', loadDashboardData);
            document.getElementById('timePeriod').addEventListener('change', (e) => {
                currentFilters.time_period = e.target.value;
                loadDashboardData();
            });
            document.getElementById('statusFilter').addEventListener('change', (e) => {
                currentFilters.status = e.target.value;
                currentPage = 1;
                loadDashboardData();
            });
            document.getElementById('privacyFilter').addEventListener('change', (e) => {
                currentFilters.is_private = e.target.value;
                currentPage = 1;
                loadDashboardData();
            });
            document.getElementById('sortBy').addEventListener('change', (e) => {
                currentSort = e.target.value;
                loadDashboardData();
            });
            document.getElementById('sortOrder').addEventListener('change', (e) => {
                currentOrder = e.target.value;
                loadDashboardData();
            });
            document.getElementById('search').addEventListener('input', debounce((e) => {
                currentFilters.search = e.target.value;
                currentPage = 1;
                loadDashboardData();
            }, 500));
        });

        // Load dashboard data
        async function loadDashboardData() {
            try {
                showLoading();
                
                // Build query parameters
                const params = new URLSearchParams({
                    time_period: currentFilters.time_period,
                    status: currentFilters.status,
                    is_private: currentFilters.is_private,
                    sort_by: currentSort,
                    sort_order: currentOrder,
                    page: currentPage,
                    limit: 20,
                    search: currentFilters.search
                });

                // Fetch data from API
                const response = await fetch(`${API_URL}?${params}`);
                const data = await response.json();

                if (data.status === 'success') {
                    updateSummaryCards(data.data.summary);
                    updateRoomsTable(data.data.rooms);
                    updatePagination(data.data.pagination);
                    updateLeaderboards(data.data.leaderboards);
                } else {
                    throw new Error(data.message || 'Failed to load data');
                }
            } catch (error) {
                console.error('Error loading dashboard data:', error);
                showError('Failed to load data. Please try again.');
            } finally {
                hideLoading();
            }
        }

        function formatDiamondValue(value) {
            const num = parseFloat(value || 0);
            return `💎 ${num.toLocaleString(undefined, { maximumFractionDigits: 2 })}`;
        }

        // Update summary cards
        function updateSummaryCards(summary) {
            const cards = [
                {
                    icon: 'fas fa-box-open',
                    iconClass: 'gifts',
                    title: 'Total Rooms',
                    value: summary.total_rooms.toLocaleString(),
                    change: `${summary.active_rooms_count} active`
                },
                {
                    icon: 'fas fa-gift',
                    iconClass: 'value',
                    title: 'Total Gifts Sent',
                    value: summary.total_analytics.total_gifts_sent.toLocaleString(),
                    change: `${summary.total_analytics.weekly_gifts_sent} this week`
                },
                {
                    icon: 'fas fa-gem',
                    iconClass: 'active',
                    title: 'Total Gift Value',
                    value: formatDiamondValue(summary.total_analytics.total_value),
                    change: `${formatDiamondValue(summary.total_analytics.avg_gifts_per_room)} per room`
                },
                {
                    icon: 'fas fa-chart-line',
                    iconClass: 'performance',
                    title: 'High Performance Rooms',
                    value: summary.high_performance_rooms,
                    change: `${Math.round((summary.high_performance_rooms / summary.total_rooms) * 100)}% of total`
                }
            ];

            summaryCards.innerHTML = cards.map(card => `
                <div class="card">
                    <div class="card-header">
                        <h3>${card.title}</h3>
                        <div class="card-icon ${card.iconClass}">
                            <i class="${card.icon}"></i>
                        </div>
                    </div>
                    <div class="value">${card.value}</div>
                    <div class="change">${card.change}</div>
                </div>
            `).join('');
        }

        // Update rooms table
        function updateRoomsTable(rooms) {
            if (rooms.length === 0) {
                roomsTableBody.innerHTML = `
                    <tr>
                        <td colspan="7" style="text-align: center; padding: 50px;">
                            <i class="fas fa-inbox" style="font-size: 48px; color: #ccc; margin-bottom: 20px;"></i>
                            <p style="color: #666;">No rooms found matching your criteria</p>
                        </td>
                    </tr>
                `;
                return;
            }

            roomsTableBody.innerHTML = rooms.map(room => `
                <tr>
                    <td>
                        <div class="room-info">
                            <img src="${room.room_profile}" alt="${room.room_name}" class="room-avatar">
                            <div class="room-details">
                                <h4>${room.room_name}</h4>
                                <span class="code">${room.room_code}</span>
                                <div style="font-size: 12px; color: #666; margin-top: 5px;">
                                    <i class="fas fa-user"></i> ${room.creator.username}
                                </div>
                            </div>
                        </div>
                    </td>
                    <td>
                        <span class="status-badge status-${room.status}">${room.status}</span>
                    </td>
                    <td>
                        ${room.is_private ? 
                            '<span class="private-badge"><i class="fas fa-lock"></i> Private</span>' : 
                            '<span style="color: #666;"><i class="fas fa-globe"></i> Public</span>'}
                    </td>
                    <td>
                        <strong>${room.gift_analytics.total.gifts_sent.toLocaleString()}</strong>
                        <div style="font-size: 12px; color: #666; margin-top: 5px;">
                            ${room.gift_analytics.weekly.gifts_sent} this week
                        </div>
                    </td>
                    <td>
                        <strong>${formatDiamondValue(room.gift_analytics.total.total_value)}</strong>
                        <div style="font-size: 12px; color: #666; margin-top: 5px;">
                            ${formatDiamondValue(room.gift_analytics.weekly.total_value)} this week
                        </div>
                    </td>
                    <td>
                        <div style="font-weight: 600; color: #333;">${room.gift_analytics.weekly.gifts_sent}</div>
                        <div style="font-size: 12px; color: ${room.gift_analytics.today.gifts_sent > 0 ? '#4CAF50' : '#666'};">
                            ${room.gift_analytics.today.gifts_sent} today
                        </div>
                    </td>
                    <td>
                        <div class="performance-bar">
                            <div class="performance-fill ${getPerformanceClass(room.performance_scores.value_score)}" 
                                 style="width: ${room.performance_scores.value_score}%"></div>
                        </div>
                        <div style="font-size: 12px; color: #666; margin-top: 5px;">
                            ${room.performance_scores.value_score}/100
                        </div>
                    </td>
                </tr>
            `).join('');
        }

        // Update pagination
        function updatePagination(pagination) {
            const pages = [];
            const maxPagesToShow = 5;
            let startPage = Math.max(1, pagination.current_page - Math.floor(maxPagesToShow / 2));
            let endPage = Math.min(pagination.total_pages, startPage + maxPagesToShow - 1);

            if (endPage - startPage + 1 < maxPagesToShow) {
                startPage = Math.max(1, endPage - maxPagesToShow + 1);
            }

            for (let i = startPage; i <= endPage; i++) {
                pages.push(i);
            }

            paginationContainer.innerHTML = `
                <button class="pagination-btn" ${pagination.current_page === 1 ? 'disabled' : ''} 
                        onclick="changePage(${pagination.current_page - 1})">
                    <i class="fas fa-chevron-left"></i> Previous
                </button>
                
                <div class="page-info">
                    Page ${pagination.current_page} of ${pagination.total_pages}
                    <span style="color: #666; margin-left: 10px;">
                        (${pagination.total_rooms.toLocaleString()} rooms)
                    </span>
                </div>
                
                <button class="pagination-btn" ${!pagination.has_next_page ? 'disabled' : ''} 
                        onclick="changePage(${pagination.current_page + 1})">
                    Next <i class="fas fa-chevron-right"></i>
                </button>
            `;
        }

        // Update leaderboards
        function updateLeaderboards(leaderboards) {
            const boards = [
                {
                    title: 'Top Rooms by Total Gifts',
                    icon: 'fas fa-gift',
                    data: leaderboards.by_total_gifts,
                    key: 'count'
                },
                {
                    title: 'Top Rooms by Value',
                    icon: 'fas fa-gem',
                    data: leaderboards.by_total_value,
                    key: 'value'
                },
                {
                    title: 'Fastest Growing Rooms',
                    icon: 'fas fa-chart-line',
                    data: leaderboards.by_weekly_growth,
                    key: 'growth_percentage',
                    isPercentage: true
                }
            ];

            leaderboardsContainer.innerHTML = boards.map(board => `
                <div class="leaderboard-card">
                    <h3>
                        <i class="${board.icon}"></i>
                        ${board.title}
                    </h3>
                    ${board.data.map((item, index) => `
                        <div class="leaderboard-item">
                            <div class="rank rank-${index + 1}">${index + 1}</div>
                            <div class="leaderboard-info">
                                <h4>${item.name}</h4>
                                <div class="value">
                                    ${board.isPercentage ? 
                                        `${item[board.key]}% growth` : 
                                        board.key === 'value' ? 
                                            formatDiamondValue(item[board.key]) : 
                                            `${item[board.key].toLocaleString()} gifts`}
                                </div>
                            </div>
                        </div>
                    `).join('')}
                </div>
            `).join('');
        }

        // Helper functions
        function changePage(page) {
            currentPage = page;
            loadDashboardData();
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }

        function sortTable(column) {
            currentSort = column;
            currentOrder = currentOrder === 'DESC' ? 'ASC' : 'DESC';
            loadDashboardData();
        }

        function getPerformanceClass(score) {
            if (score >= 70) return 'performance-high';
            if (score >= 40) return 'performance-medium';
            return 'performance-low';
        }

        function showLoading() {
            roomsTableBody.innerHTML = `
                <tr>
                    <td colspan="7" class="loading">
                        <i class="fas fa-spinner fa-spin"></i>
                        <p>Loading room data...</p>
                    </td>
                </tr>
            `;
        }

        function hideLoading() {
            // Loading state is removed when data is loaded
        }

        function showError(message) {
            roomsTableBody.innerHTML = `
                <tr>
                    <td colspan="7" style="text-align: center; padding: 50px; color: #d32f2f;">
                        <i class="fas fa-exclamation-triangle" style="font-size: 48px; margin-bottom: 20px;"></i>
                        <p>${message}</p>
                        <button onclick="loadDashboardData()" 
                                style="margin-top: 20px; padding: 10px 20px; background: #667eea; color: white; border: none; border-radius: 5px; cursor: pointer;">
                            Retry
                        </button>
                    </td>
                </tr>
            `;
        }

        // Debounce function for search input
        function debounce(func, wait) {
            let timeout;
            return function executedFunction(...args) {
                const later = () => {
                    clearTimeout(timeout);
                    func(...args);
                };
                clearTimeout(timeout);
                timeout = setTimeout(later, wait);
            };
        }

        // Export data function
        window.exportData = function(format = 'json') {
            const params = new URLSearchParams({
                time_period: currentFilters.time_period,
                status: currentFilters.status,
                is_private: currentFilters.is_private,
                sort_by: currentSort,
                sort_order: currentOrder,
                search: currentFilters.search,
                limit: 1000 // Maximum export limit
            });

            fetch(`${API_URL}?${params}`)
                .then(response => response.json())
                .then(data => {
                    if (format === 'csv') {
                        exportToCSV(data.data.rooms);
                    } else {
                        exportToJSON(data.data);
                    }
                })
                .catch(error => {
                    console.error('Export error:', error);
                    alert('Failed to export data');
                });
        };

        function exportToJSON(data) {
            const blob = new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' });
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = `room-statistics-${new Date().toISOString().split('T')[0]}.json`;
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            URL.revokeObjectURL(url);
        }

        function exportToCSV(rooms) {
            const headers = ['Room Name', 'Room Code', 'Status', 'Privacy', 'Total Gifts', 'Total Value', 'Weekly Gifts', 'Performance Score'];
            const rows = rooms.map(room => [
                room.room_name,
                room.room_code,
                room.status,
                room.is_private ? 'Private' : 'Public',
                room.gift_analytics.total.gifts_sent,
                room.gift_analytics.total.total_value,
                room.gift_analytics.weekly.gifts_sent,
                room.performance_scores.value_score
            ]);

            const csvContent = [
                headers.join(','),
                ...rows.map(row => row.map(cell => `"${cell}"`).join(','))
            ].join('\n');

            const blob = new Blob([csvContent], { type: 'text/csv' });
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = `room-statistics-${new Date().toISOString().split('T')[0]}.csv`;
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            URL.revokeObjectURL(url);
        }
    </script>
</body>
</html>

<?php
foot();
?>



























