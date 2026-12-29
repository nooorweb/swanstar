<?php
include_once __DIR__ . '/../../config.php';  
include_once __DIR__ . '/../../function.php';

head();
?>








<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Host-to-Merchant Transaction Dashboard</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* Base Styles */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        :root {
            --primary-color: #2c3e50;
            --secondary-color: #3498db;
            --success-color: #27ae60;
            --warning-color: #f39c12;
            --danger-color: #e74c3c;
            --light-color: #ecf0f1;
            --dark-color: #2c3e50;
            --gray-color: #95a5a6;
            --shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }

        body {
            background-color: #f5f7fa;
            color: #333;
            line-height: 1.6;
        }

        .container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 20px;
        }

        /* Header Styles */
        header {
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            color: white;
            padding: 20px 0;
            box-shadow: var(--shadow);
            margin-bottom: 30px;
        }

        .header-content {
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
            font-size: 2.5rem;
        }

        .logo h1 {
            font-size: 1.8rem;
            font-weight: 700;
        }

        .logo span {
            font-size: 1rem;
            opacity: 0.9;
        }

        .language-selector {
            background: rgba(255, 255, 255, 0.1);
            border: none;
            color: white;
            padding: 8px 15px;
            border-radius: 5px;
            cursor: pointer;
        }

        /* Filter Section */
        .filters-section {
            background-color: white;
            border-radius: 10px;
            padding: 25px;
            box-shadow: var(--shadow);
            margin-bottom: 30px;
        }

        .filters-section h2 {
            color: var(--primary-color);
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .filter-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 20px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
        }

        .form-group label {
            margin-bottom: 8px;
            font-weight: 600;
            color: var(--dark-color);
        }

        .form-control {
            padding: 12px 15px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 1rem;
            transition: border 0.3s;
        }

        .form-control:focus {
            outline: none;
            border-color: var(--secondary-color);
            box-shadow: 0 0 0 2px rgba(52, 152, 219, 0.2);
        }

        .filter-actions {
            display: flex;
            justify-content: flex-end;
            gap: 15px;
            margin-top: 10px;
        }

        .btn {
            padding: 12px 25px;
            border: none;
            border-radius: 5px;
            font-weight: 600;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s;
        }

        .btn-primary {
            background-color: var(--secondary-color);
            color: white;
        }

        .btn-primary:hover {
            background-color: #2980b9;
            transform: translateY(-2px);
        }

        .btn-secondary {
            background-color: var(--gray-color);
            color: white;
        }

        .btn-secondary:hover {
            background-color: #7f8c8d;
        }

        /* Stats Section */
        .stats-section {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background-color: white;
            border-radius: 10px;
            padding: 25px;
            box-shadow: var(--shadow);
            display: flex;
            align-items: center;
            gap: 20px;
        }

        .stat-icon {
            width: 70px;
            height: 70px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            color: white;
        }

        .stat-icon.gold {
            background-color: var(--warning-color);
        }

        .stat-icon.diamond {
            background-color: var(--secondary-color);
        }

        .stat-icon.transactions {
            background-color: var(--success-color);
        }

        .stat-info h3 {
            font-size: 1rem;
            color: var(--gray-color);
            margin-bottom: 5px;
        }

        .stat-info .value {
            font-size: 1.8rem;
            font-weight: 700;
            color: var(--primary-color);
        }

        /* Top Stats Section */
        .top-stats-section {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(450px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .top-stats-card {
            background-color: white;
            border-radius: 10px;
            padding: 25px;
            box-shadow: var(--shadow);
        }

        .top-stats-card h3 {
            color: var(--primary-color);
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
            padding-bottom: 15px;
            border-bottom: 1px solid #eee;
        }

        .top-user-list {
            display: flex;
            flex-direction: column;
            gap: 15px;
        }

        .top-user-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 15px;
            background-color: #f8f9fa;
            border-radius: 8px;
            transition: all 0.3s;
        }

        .top-user-item:hover {
            transform: translateX(5px);
            background-color: #e9f7fe;
        }

        .user-info {
            display: flex;
            flex-direction: column;
        }

        .user-name {
            font-weight: 600;
            color: var(--primary-color);
        }

        .user-id {
            font-size: 0.9rem;
            color: var(--gray-color);
        }

        .user-stats {
            text-align: right;
        }

        .coins-count {
            font-weight: 700;
            color: var(--dark-color);
        }

        .transactions-count {
            font-size: 0.9rem;
            color: var(--gray-color);
        }

        /* Transactions Table */
        .transactions-section {
            background-color: white;
            border-radius: 10px;
            padding: 25px;
            box-shadow: var(--shadow);
            margin-bottom: 30px;
            overflow-x: auto;
        }

        .transactions-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }

        .transactions-header h2 {
            color: var(--primary-color);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .table-container {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 1000px;
        }

        thead {
            background-color: #f8f9fa;
        }

        th {
            padding: 15px;
            text-align: left;
            font-weight: 600;
            color: var(--primary-color);
            border-bottom: 2px solid #eee;
        }

        td {
            padding: 15px;
            border-bottom: 1px solid #eee;
        }

        tbody tr:hover {
            background-color: #f8f9fa;
        }

        .transaction-id {
            font-weight: 600;
            color: var(--secondary-color);
        }

        .user-cell {
            display: flex;
            flex-direction: column;
        }

        .username {
            font-weight: 600;
        }

        .user-id {
            font-size: 0.8rem;
            color: var(--gray-color);
        }

        .coins-cell {
            display: flex;
            flex-direction: column;
        }

        .gold-coins {
            color: var(--warning-color);
            font-weight: 600;
        }

        .diamond-coins {
            color: var(--secondary-color);
            font-weight: 600;
        }

        .badge {
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
        }

        .badge-success {
            background-color: rgba(39, 174, 96, 0.1);
            color: var(--success-color);
        }

        .badge-info {
            background-color: rgba(52, 152, 219, 0.1);
            color: var(--secondary-color);
        }

        /* Pagination */
        .pagination {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 20px;
            padding-top: 20px;
            border-top: 1px solid #eee;
        }

        .pagination-info {
            color: var(--gray-color);
        }

        .pagination-controls {
            display: flex;
            gap: 10px;
        }

        .page-btn {
            padding: 8px 15px;
            border: 1px solid #ddd;
            background-color: white;
            border-radius: 5px;
            cursor: pointer;
            transition: all 0.3s;
        }

        .page-btn:hover:not(:disabled) {
            background-color: var(--secondary-color);
            color: white;
            border-color: var(--secondary-color);
        }

        .page-btn:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        .page-btn.active {
            background-color: var(--secondary-color);
            color: white;
            border-color: var(--secondary-color);
        }

        /* Footer */
        footer {
            text-align: center;
            padding: 20px;
            color: var(--gray-color);
            font-size: 0.9rem;
            border-top: 1px solid #eee;
            margin-top: 30px;
        }

        /* Responsive Design */
        @media (max-width: 992px) {
            .top-stats-section {
                grid-template-columns: 1fr;
            }
            
            .header-content {
                flex-direction: column;
                gap: 15px;
                text-align: center;
            }
        }

        @media (max-width: 768px) {
            .filter-grid {
                grid-template-columns: 1fr;
            }
            
            .stats-section {
                grid-template-columns: 1fr;
            }
            
            .filter-actions {
                flex-direction: column;
            }
            
            .btn {
                width: 100%;
                justify-content: center;
            }
        }

        /* Loading State */
        .loading {
            text-align: center;
            padding: 40px;
            color: var(--gray-color);
        }

        .loading i {
            font-size: 2rem;
            margin-bottom: 15px;
            color: var(--secondary-color);
        }

        /* Error State */
        .error {
            text-align: center;
            padding: 40px;
            color: var(--danger-color);
            background-color: rgba(231, 76, 60, 0.1);
            border-radius: 10px;
            margin: 20px 0;
        }

        .error i {
            font-size: 2rem;
            margin-bottom: 15px;
        }

        /* API Token Input */
        .token-section {
            background-color: white;
            border-radius: 10px;
            padding: 25px;
            box-shadow: var(--shadow);
            margin-bottom: 30px;
        }

        .token-input-group {
            display: flex;
            gap: 10px;
        }

        .token-input-group input {
            flex-grow: 1;
        }

        .token-warning {
            margin-top: 10px;
            color: var(--warning-color);
            font-size: 0.9rem;
            display: flex;
            align-items: center;
            gap: 8px;
        }
    </style>
</head>
<body>
    <!-- Header Section -->
    <header>
        <div class="container">
            <div class="header-content">
                <div class="logo">
                    <i class="fas fa-exchange-alt"></i>
                    <div>
                        <h1>Host-to-Merchant Transaction Dashboard</h1>
                        <span>Real-time transaction monitoring and analytics</span>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <div class="container">
        <!-- API Token Section -->
        <section class="token-section" style="display:none;">
            <h2><i class="fas fa-key"></i> API Authentication</h2>
            <div class="token-input-group">
  <input type="text" id="<CHANGE_ME>" class="form-control" 
               placeholder="Enter your API token here (Bearer token)" 
               value="<CHANGE_ME>">
        <button class="btn btn-primary" id="saveTokenBtn">
            <i class="fas fa-save"></i> Save Token
        </button>
            </div>
            <div class="token-warning">
                <i class="fas fa-exclamation-triangle"></i>
                Your token is stored locally in your browser and never sent to our servers.
            </div>
        </section>

        <!-- Filter Section -->
        <section class="filters-section">
            <h2><i class="fas fa-filter"></i> Filter Transactions</h2>
            <div class="filter-grid">
                <div class="form-group">
                    <label for="hostId">Host ID</label>
                    <input type="number" id="hostId" class="form-control" placeholder="e.g., 100421">
                </div>
                <div class="form-group">
                    <label for="merchantId">Merchant ID</label>
                    <input type="number" id="merchantId" class="form-control" placeholder="e.g., 100423">
                </div>
                <div class="form-group">
                    <label for="startDate">Start Date</label>
                    <input type="date" id="startDate" class="form-control">
                </div>
                <div class="form-group">
                    <label for="endDate">End Date</label>
                    <input type="date" id="endDate" class="form-control">
                </div>
                <div class="form-group">
                    <label for="limit">Results Per Page</label>
                    <select id="limit" class="form-control">
                        <option value="10">10</option>
                        <option value="20" selected>20</option>
                        <option value="50">50</option>
                        <option value="100">100</option>
                    </select>
                </div>
            </div>
            <div class="filter-actions">
                <button class="btn btn-secondary" id="resetFiltersBtn">
                    <i class="fas fa-redo"></i> Reset Filters
                </button>
                <button class="btn btn-primary" id="applyFiltersBtn">
                    <i class="fas fa-search"></i> Apply Filters
                </button>
            </div>
        </section>

        <!-- Stats Summary Section -->
        <section class="stats-section">
            <div class="stat-card">
                <div class="stat-icon transactions">
                    <i class="fas fa-list-alt"></i>
                </div>
                <div class="stat-info">
                    <h3>Total Transactions</h3>
                    <div class="value" id="totalTransactions">0</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon gold">
                    <i class="fas fa-coins"></i>
                </div>
                <div class="stat-info">
                    <h3>Total Gold Coins Sent</h3>
                    <div class="value" id="totalGoldCoins">0.00</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon diamond">
                    <i class="fas fa-gem"></i>
                </div>
                <div class="stat-info">
                    <h3>Total Diamond Coins Sent</h3>
                    <div class="value" id="totalDiamondCoins">0.00</div>
                </div>
            </div>
        </section>

        <!-- Top Stats Section -->
        <section class="top-stats-section">
            <div class="top-stats-card">
                <h3><i class="fas fa-crown"></i> Top Hosts by Coins Sent</h3>
                <div class="top-user-list" id="topHostsList">
                    <!-- Top hosts will be populated here by JavaScript -->
                </div>
            </div>
            <div class="top-stats-card">
                <h3><i class="fas fa-store"></i> Top Merchants by Coins Received</h3>
                <div class="top-user-list" id="topMerchantsList">
                    <!-- Top merchants will be populated here by JavaScript -->
                </div>
            </div>
        </section>

        <!-- Transactions Table Section -->
        <section class="transactions-section">
            <div class="transactions-header">
                <h2><i class="fas fa-history"></i> Transaction History</h2>
                <div class="pagination-info" id="paginationInfo">Showing 0 transactions</div>
            </div>
            
            <div id="loadingIndicator" class="loading">
                <i class="fas fa-spinner fa-spin"></i>
                <p>Loading transactions...</p>
            </div>
            
            <div id="errorDisplay" class="error" style="display: none;">
                <i class="fas fa-exclamation-circle"></i>
                <p id="errorMessage">An error occurred while fetching transactions</p>
            </div>
            
            <div class="table-container">
                <table id="transactionsTable">
                    <thead>
                        <tr>
                            <th>Transaction ID</th>
                            <th>Host</th>
                            <th>Merchant</th>
                            <th>Coins Transferred</th>
                            <th>Reason</th>
                            <th>Date & Time</th>
                            <th>Agency</th>
                        </tr>
                    </thead>
                    <tbody id="transactionsTableBody">
                        <!-- Transactions will be populated here by JavaScript -->
                    </tbody>
                </table>
            </div>
            
            <div class="pagination">
                <div class="pagination-info" id="pageInfo">Page 1 of 1</div>
                <div class="pagination-controls">
                    <button class="page-btn" id="firstPageBtn" disabled><i class="fas fa-angle-double-left"></i></button>
                    <button class="page-btn" id="prevPageBtn" disabled><i class="fas fa-angle-left"></i></button>
                    <button class="page-btn active" id="page1Btn">1</button>
                    <button class="page-btn" id="page2Btn">2</button>
                    <button class="page-btn" id="page3Btn">3</button>
                    <button class="page-btn" id="nextPageBtn"><i class="fas fa-angle-right"></i></button>
                    <button class="page-btn" id="lastPageBtn"><i class="fas fa-angle-double-right"></i></button>
                </div>
            </div>
        </section>
        
        <!-- Footer -->
        <footer>
            <p>Host-to-Merchant Transaction Dashboard &copy; 2025 | API Version 1.0</p>
            <p>This dashboard retrieves data from <code>/api/get_host_to_merchant_transactions.php</code> endpoint</p>
        </footer>
    </div>


<script>
        // ============================================================================
        // MAIN APPLICATION VARIABLES AND CONSTANTS
        // ============================================================================
        console.log('============================================================================');
        console.log('INITIALIZING APPLICATION VARIABLES AND CONSTANTS');
        console.log('============================================================================');
        
        // API endpoint URL - This is the main endpoint we'll be calling
        const API_ENDPOINT = `${window.ADMIN_APP_CONFIG.apiBaseUrl}/get_host_to_merchant_transactions.php`;
        console.log('API_ENDPOINT set to:', API_ENDPOINT);
        
        // Current application state
        let currentState = {
            apiToken:  '<CHANGE_ME>',
            filters: {
                host_id: '',
                merchant_id: '',
                start_date: '',
                end_date: '',
                limit: 20,
                offset: 0
            },
            currentData: null,
            currentPage: 1,
            totalPages: 1
        };
        console.log('Initial currentState:', JSON.stringify(currentState, null, 2));
        
        // DOM elements - caching for better performance
        const domElements = {
            // API token section
            apiTokenInput: document.getElementById('<CHANGE_ME>'),
            saveTokenBtn: document.getElementById('saveTokenBtn'),
            
            // Filter elements
            hostIdInput: document.getElementById('hostId'),
            merchantIdInput: document.getElementById('merchantId'),
            startDateInput: document.getElementById('startDate'),
            endDateInput: document.getElementById('endDate'),
            limitSelect: document.getElementById('limit'),
            applyFiltersBtn: document.getElementById('applyFiltersBtn'),
            resetFiltersBtn: document.getElementById('resetFiltersBtn'),
            
            // Stats elements
            totalTransactionsEl: document.getElementById('totalTransactions'),
            totalGoldCoinsEl: document.getElementById('totalGoldCoins'),
            totalDiamondCoinsEl: document.getElementById('totalDiamondCoins'),
            
            // Top stats lists
            topHostsList: document.getElementById('topHostsList'),
            topMerchantsList: document.getElementById('topMerchantsList'),
            
            // Transactions table
            transactionsTableBody: document.getElementById('transactionsTableBody'),
            loadingIndicator: document.getElementById('loadingIndicator'),
            errorDisplay: document.getElementById('errorDisplay'),
            errorMessage: document.getElementById('errorMessage'),
            
            // Pagination elements
            paginationInfo: document.getElementById('paginationInfo'),
            pageInfo: document.getElementById('pageInfo'),
            firstPageBtn: document.getElementById('firstPageBtn'),
            prevPageBtn: document.getElementById('prevPageBtn'),
            page1Btn: document.getElementById('page1Btn'),
            page2Btn: document.getElementById('page2Btn'),
            page3Btn: document.getElementById('page3Btn'),
            nextPageBtn: document.getElementById('nextPageBtn'),
            lastPageBtn: document.getElementById('lastPageBtn')
        };
        console.log('DOM Elements found:', Object.keys(domElements).length);
        console.log('DOM Elements details:', domElements);
        
        // ============================================================================
        // UTILITY FUNCTIONS
        // ============================================================================
        console.log('============================================================================');
        console.log('DEFINING UTILITY FUNCTIONS');
        console.log('============================================================================');
        
        /**
         * Format a number with commas for better readability
         * @param {number} num - The number to format
         * @returns {string} Formatted number with commas
         */
        function formatNumber(num) {
            console.log('formatNumber called with num:', num, 'type:', typeof num);
            const result = num.toLocaleString('en-US', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            });
            console.log('formatNumber result:', result);
            return result;
        }
        
        /**
         * Format a date string to a more readable format
         * @param {string} dateString - ISO date string
         * @returns {string} Formatted date string
         */
        function formatDate(dateString) {
            console.log('formatDate called with dateString:', dateString);
            const date = new Date(dateString);
            console.log('Parsed date object:', date);
            const result = date.toLocaleString('en-US', {
                year: 'numeric',
                month: 'short',
                day: 'numeric',
                hour: '2-digit',
                minute: '2-digit'
            });
            console.log('formatDate result:', result);
            return result;
        }
        
        /**
         * Show loading indicator and hide error
         */
        function showLoading() {
            console.log('showLoading called');
            console.log('loadingIndicator display before:', domElements.loadingIndicator.style.display);
            console.log('errorDisplay display before:', domElements.errorDisplay.style.display);
            
            domElements.loadingIndicator.style.display = 'block';
            domElements.errorDisplay.style.display = 'none';
            domElements.transactionsTableBody.innerHTML = '';
            
            console.log('loadingIndicator display after:', domElements.loadingIndicator.style.display);
            console.log('errorDisplay display after:', domElements.errorDisplay.style.display);
            console.log('Cleared transactionsTableBody');
        }
        
        /**
         * Hide loading indicator
         */
        function hideLoading() {
            console.log('hideLoading called');
            console.log('loadingIndicator display before:', domElements.loadingIndicator.style.display);
            
            domElements.loadingIndicator.style.display = 'none';
            
            console.log('loadingIndicator display after:', domElements.loadingIndicator.style.display);
        }
        
        /**
         * Show error message
         * @param {string} message - Error message to display
         */
        function showError(message) {
            console.log('showError called with message:', message);
            console.log('loadingIndicator display before:', domElements.loadingIndicator.style.display);
            console.log('errorDisplay display before:', domElements.errorDisplay.style.display);
            console.log('errorMessage content before:', domElements.errorMessage.textContent);
            
            domElements.loadingIndicator.style.display = 'none';
            domElements.errorDisplay.style.display = 'block';
            domElements.errorMessage.textContent = message;
            
            console.log('loadingIndicator display after:', domElements.loadingIndicator.style.display);
            console.log('errorDisplay display after:', domElements.errorDisplay.style.display);
            console.log('errorMessage content after:', domElements.errorMessage.textContent);
        }
        
        /**
         * Update pagination controls based on current state
         */
        function updatePaginationControls() {
            console.log('updatePaginationControls called');
            console.log('Current state:', {
                currentPage: currentState.currentPage,
                totalPages: currentState.totalPages
            });
            
            const { currentPage, totalPages } = currentState;
            
            // Update page info text
            domElements.pageInfo.textContent = `Page ${currentPage} of ${totalPages}`;
            console.log('Set pageInfo text to:', domElements.pageInfo.textContent);
            
            // Update button states
            domElements.firstPageBtn.disabled = currentPage === 1;
            domElements.prevPageBtn.disabled = currentPage === 1;
            domElements.nextPageBtn.disabled = currentPage === totalPages;
            domElements.lastPageBtn.disabled = currentPage === totalPages;
            
            console.log('Button disabled states:', {
                firstPageBtn: domElements.firstPageBtn.disabled,
                prevPageBtn: domElements.prevPageBtn.disabled,
                nextPageBtn: domElements.nextPageBtn.disabled,
                lastPageBtn: domElements.lastPageBtn.disabled
            });
            
            // Update page buttons
            const pageButtons = [domElements.page1Btn, domElements.page2Btn, domElements.page3Btn];
            console.log('Page buttons:', pageButtons);
            
            // Calculate which page numbers to show
            let startPage = Math.max(1, currentPage - 1);
            if (startPage + 2 > totalPages) {
                startPage = Math.max(1, totalPages - 2);
            }
            console.log('Calculated startPage:', startPage);
            
            // Update button text and visibility
            pageButtons.forEach((btn, index) => {
                const pageNum = startPage + index;
                console.log(`Processing button ${index}: current pageNum would be ${pageNum}`);
                
                if (pageNum <= totalPages) {
                    btn.textContent = pageNum;
                    btn.style.display = 'block';
                    const isActive = pageNum === currentPage;
                    btn.classList.toggle('active', isActive);
                    console.log(`Button ${index}: set to page ${pageNum}, display: block, active: ${isActive}`);
                } else {
                    btn.style.display = 'none';
                    console.log(`Button ${index}: hiding (pageNum ${pageNum} > totalPages ${totalPages})`);
                }
            });
            
            // Hide buttons if there's only one page
            if (totalPages <= 1) {
                console.log('Total pages <= 1, hiding all page buttons');
                pageButtons.forEach(btn => btn.style.display = 'none');
            }
            
            console.log('Finished updatePaginationControls');
        }
        
        // ============================================================================
        // API CALL FUNCTION
        // ============================================================================
        console.log('============================================================================');
        console.log('DEFINING API CALL FUNCTION');
        console.log('============================================================================');
        
        /**
         * Fetch transactions from API with current filters
         */
        async function fetchTransactions() {
            console.log('============================================================================');
            console.log('fetchTransactions CALLED');
            console.log('============================================================================');
            console.log('Current state:', JSON.stringify(currentState, null, 2));
            
            // Check if API token is set
            if (!currentState.apiToken) {
                console.error('API token is not set!');
                showError('Please set your API token first');
                return;
            }
            
            console.log('API token is set, proceeding with API call');
            
            showLoading();
            
            // Build query string from filters
            const queryParams = new URLSearchParams();
            console.log('Initial queryParams:', queryParams.toString());
            
            // Add filters to query params if they have values
            Object.entries(currentState.filters).forEach(([key, value]) => {
                if (value !== '' && value !== null && value !== undefined) {
                    queryParams.append(key, value);
                    console.log(`Added filter: ${key}=${value}`);
                }
            });
            
            console.log('Final queryParams:', queryParams.toString());
            
            // Construct the full URL
            const url = `${API_ENDPOINT}?${queryParams.toString()}`;
            console.log('Full API URL:', url);
            
            try {
                console.log('Making API call to:', url);
                console.log('Headers:', {
                    'Authorization': `Bearer ${currentState.apiToken}`,
                    'Accept': 'application/json'
                });
                
                // Make API call with Authorization header
                const response = await fetch(url, {
                    method: 'GET',
                    headers: {
                        'Authorization': `Bearer ${currentState.apiToken}`,
                        'Accept': 'application/json'
                    }
                });
                
                console.log('API Response received');
                console.log('Response status:', response.status);
                console.log('Response status text:', response.statusText);
                console.log('Response headers:', Object.fromEntries(response.headers.entries()));
                
                // Check if response is OK
                if (!response.ok) {
                    console.error(`API returned error status: ${response.status}`);
                    throw new Error(`API returned status ${response.status}`);
                }
                
                // Parse JSON response
                const data = await response.json();
                console.log('Parsed JSON data:', JSON.stringify(data, null, 2));
                
                // Check if API returned success
                if (data.status !== 'success') {
                    console.error('API returned non-success status:', data.status);
                    console.error('API message:', data.message);
                    throw new Error(data.message || 'API returned an error');
                }
                
                console.log('API call successful!');
                
                // Store the data in current state
                currentState.currentData = data;
                console.log('Updated currentState.currentData');
                
                // Calculate total pages
                const totalTransactions = data.summary.total_transactions || 0;
                const limit = currentState.filters.limit || 20;
                currentState.totalPages = Math.ceil(totalTransactions / limit);
                
                console.log('Calculated pagination:', {
                    totalTransactions,
                    limit,
                    totalPages: currentState.totalPages
                });
                
                // Update UI with the received data
                updateUIWithData(data);
                
            } catch (error) {
                // Handle any errors
                console.error('Error fetching transactions:', error);
                console.error('Error stack:', error.stack);
                showError(`Failed to fetch transactions: ${error.message}`);
            } finally {
                console.log('API call finished, hiding loading indicator');
                hideLoading();
            }
        }
        
        // ============================================================================
        // UI UPDATE FUNCTIONS
        // ============================================================================
        console.log('============================================================================');
        console.log('DEFINING UI UPDATE FUNCTIONS');
        console.log('============================================================================');
        
        /**
         * Update the UI with the data received from API
         * @param {object} data - The data object from API response
         */
        function updateUIWithData(data) {
            console.log('============================================================================');
            console.log('updateUIWithData CALLED');
            console.log('============================================================================');
            console.log('Data received:', JSON.stringify(data, null, 2));
            
            // Update summary stats
            updateSummaryStats(data.summary);
            
            // Update top stats
            updateTopStats(data.top_stats);
            
            // Update transactions table
            updateTransactionsTable(data.transactions);
            
            // Update pagination info
            updatePaginationInfo(data.summary);
            
            // Update pagination controls
            updatePaginationControls();
            
            console.log('Finished updateUIWithData');
        }
        
        /**
         * Update summary statistics section
         * @param {object} summary - Summary data from API
         */
        function updateSummaryStats(summary) {
            console.log('updateSummaryStats called with summary:', summary);
            
            if (!summary) {
                console.warn('No summary data provided');
                return;
            }
            
            console.log('Summary data:', {
                total_transactions: summary.total_transactions,
                total_gold_coins_sent: summary.total_gold_coins_sent,
                total_diamond_coins_sent: summary.total_diamond_coins_sent
            });
            
            const totalTransactions = summary.total_transactions || 0;
            const totalGoldCoins = formatNumber(summary.total_gold_coins_sent || 0);
            const totalDiamondCoins = formatNumber(summary.total_diamond_coins_sent || 0);
            
            console.log('Setting DOM elements:', {
                totalTransactionsEl: totalTransactions,
                totalGoldCoinsEl: totalGoldCoins,
                totalDiamondCoinsEl: totalDiamondCoins
            });
            
            domElements.totalTransactionsEl.textContent = totalTransactions;
            domElements.totalGoldCoinsEl.textContent = totalGoldCoins;
            domElements.totalDiamondCoinsEl.textContent = totalDiamondCoins;
            
            console.log('DOM elements after update:', {
                totalTransactionsEl: domElements.totalTransactionsEl.textContent,
                totalGoldCoinsEl: domElements.totalGoldCoinsEl.textContent,
                totalDiamondCoinsEl: domElements.totalDiamondCoinsEl.textContent
            });
        }
        
        /**
         * Update top hosts and merchants sections
         * @param {object} topStats - Top stats data from API
         */
        function updateTopStats(topStats) {
            console.log('updateTopStats called with topStats:', topStats);
            
            // Update top hosts list
            if (topStats && topStats.top_hosts_by_sent) {
                console.log('Found top_hosts_by_sent data:', topStats.top_hosts_by_sent);
                updateTopUsersList(domElements.topHostsList, topStats.top_hosts_by_sent, 'sent');
            } else {
                console.log('No top_hosts_by_sent data available');
                domElements.topHostsList.innerHTML = '<div class="top-user-item">No host data available</div>';
            }
            
            // Update top merchants list
            if (topStats && topStats.top_merchants_by_received) {
                console.log('Found top_merchants_by_received data:', topStats.top_merchants_by_received);
                updateTopUsersList(domElements.topMerchantsList, topStats.top_merchants_by_received, 'received');
            } else {
                console.log('No top_merchants_by_received data available');
                domElements.topMerchantsList.innerHTML = '<div class="top-user-item">No merchant data available</div>';
            }
        }
        
        /**
         * Update a top users list (hosts or merchants)
         * @param {HTMLElement} listElement - The DOM element to update
         * @param {Array} users - Array of user objects
         * @param {string} type - 'sent' for hosts or 'received' for merchants
         */
        function updateTopUsersList(listElement, users, type) {
            console.log('updateTopUsersList called:', {
                listElement,
                users,
                type,
                usersCount: users ? users.length : 0
            });
            
            if (!users || users.length === 0) {
                console.log('No users data, showing placeholder');
                listElement.innerHTML = '<div class="top-user-item">No data available</div>';
                return;
            }
            
            console.log(`Processing ${users.length} users for ${type} list`);
            
            // Clear the list
            listElement.innerHTML = '';
            console.log('Cleared list element');
            
            // Add each user to the list
            users.forEach((user, index) => {
                console.log(`Processing user ${index + 1}:`, user);
                
                const userElement = document.createElement('div');
                userElement.className = 'top-user-item';
                
                // Determine which properties to use based on type
                const isHost = type === 'sent';
                const userId = isHost ? user.host_id : user.merchant_id;
                const username = isHost ? user.host_username : user.merchant_username;
                const goldAmount = isHost ? user.total_gold_sent : user.total_gold_received;
                const diamondAmount = isHost ? user.total_diamond_sent : user.total_diamond_received;
                
                console.log(`User ${index + 1} details:`, {
                    isHost,
                    userId,
                    username,
                    goldAmount,
                    diamondAmount,
                    transaction_count: user.transaction_count
                });
                
                userElement.innerHTML = `
                    <div class="user-info">
                        <div class="user-name">${username || 'Unknown'}</div>
                        <div class="user-id">ID: ${userId}</div>
                    </div>
                    <div class="user-stats">
                        <div class="coins-count">
                            <span class="gold-coins">${formatNumber(goldAmount || 0)} Gold</span>
                            <span> | </span>
                            <span class="diamond-coins">${formatNumber(diamondAmount || 0)} Diamond</span>
                        </div>
                        <div class="transactions-count">${user.transaction_count || 0} transactions</div>
                    </div>
                `;
                
                listElement.appendChild(userElement);
                console.log(`Appended user ${index + 1} to list`);
            });
            
            console.log(`Finished updating ${type} list with ${users.length} users`);
        }
        
        /**
         * Update transactions table with new data
         * @param {Array} transactions - Array of transaction objects
         */
        function updateTransactionsTable(transactions) {
            console.log('updateTransactionsTable called with transactions:', transactions);
            console.log('Transactions count:', transactions ? transactions.length : 0);
            
            // Clear the table body
            domElements.transactionsTableBody.innerHTML = '';
            console.log('Cleared transactions table body');
            
            // Check if there are transactions
            if (!transactions || transactions.length === 0) {
                console.log('No transactions found, showing empty state');
                const row = document.createElement('tr');
                row.innerHTML = `
                    <td colspan="7" style="text-align: center; padding: 40px; color: #95a5a6;">
                        <i class="fas fa-inbox" style="font-size: 2rem; margin-bottom: 10px;"></i>
                        <p>No transactions found with the current filters</p>
                    </td>
                `;
                domElements.transactionsTableBody.appendChild(row);
                console.log('Added empty state row to table');
                return;
            }
            
            console.log(`Adding ${transactions.length} transactions to table`);
            
            // Add each transaction as a row
            transactions.forEach((transaction, index) => {
                console.log(`Processing transaction ${index + 1}:`, transaction);
                
                const row = document.createElement('tr');
                
                // Format the coins values
                const goldCoins = formatNumber(transaction.gold_coins || 0);
                const diamondCoins = formatNumber(transaction.diamond_coins || 0);
                
                console.log(`Transaction ${index + 1} formatted values:`, {
                    goldCoins,
                    diamondCoins,
                    operation: transaction.operation
                });
                
                // Determine badge for operation
                let operationBadge = '';
                if (transaction.operation === 'add') {
                    operationBadge = '<span class="badge badge-success">Add</span>';
                    console.log(`Transaction ${index + 1}: operation is 'add'`);
                } else if (transaction.operation === 'subtract') {
                    operationBadge = '<span class="badge badge-info">Subtract</span>';
                    console.log(`Transaction ${index + 1}: operation is 'subtract'`);
                } else {
                    console.log(`Transaction ${index + 1}: unknown operation '${transaction.operation}'`);
                }
                
                row.innerHTML = `
                    <td>
                        <div class="transaction-id">#${transaction.transaction_id}</div>
                        ${operationBadge}
                    </td>
                    <td>
                        <div class="user-cell">
                            <div class="username">${transaction.host_username || 'Unknown'}</div>
                            <div class="user-id">ID: ${transaction.host_id}</div>
                        </div>
                    </td>
                    <td>
                        <div class="user-cell">
                            <div class="username">${transaction.merchant_username || 'Unknown'}</div>
                            <div class="user-id">ID: ${transaction.merchant_id}</div>
                        </div>
                    </td>
                    <td>
                        <div class="coins-cell">
                            <div class="gold-coins">${goldCoins} Gold</div>
                            <div class="diamond-coins">${diamondCoins} Diamond</div>
                        </div>
                    </td>
                    <td>${transaction.reason || 'No reason provided'}</td>
                    <td>${formatDate(transaction.transaction_date)}</td>
                    <td>
                        <div>${transaction.agency_name || 'N/A'}</div>
                        <div class="user-id">${transaction.agency_code || ''}</div>
                    </td>
                `;
                
                domElements.transactionsTableBody.appendChild(row);
                console.log(`Appended transaction ${index + 1} row to table`);
            });
            
            console.log(`Finished updating table with ${transactions.length} transactions`);
        }
        
        /**
         * Update pagination information
         * @param {object} summary - Summary data from API
         */
        function updatePaginationInfo(summary) {
            console.log('updatePaginationInfo called with summary:', summary);
            
            if (!summary) {
                console.warn('No summary data provided for pagination');
                return;
            }
            
            const total = summary.total_transactions || 0;
            const current = summary.current_page_transactions || 0;
            const offset = currentState.filters.offset || 0;
            
            console.log('Pagination calculations:', {
                total,
                current,
                offset
            });
            
            const start = total > 0 ? offset + 1 : 0;
            const end = Math.min(offset + current, total);
            
            const paginationText = `Showing ${start}-${end} of ${total} transactions`;
            domElements.paginationInfo.textContent = paginationText;
            
            console.log('Set paginationInfo text to:', paginationText);
        }
        
        // ============================================================================
        // EVENT HANDLERS AND INITIALIZATION
        // ============================================================================
        console.log('============================================================================');
        console.log('DEFINING EVENT HANDLERS AND INITIALIZATION');
        console.log('============================================================================');
        
        /**
         * Apply filters from UI inputs to current state
         */
        function applyFiltersFromUI() {
            console.log('============================================================================');
            console.log('applyFiltersFromUI CALLED');
            console.log('============================================================================');
            
            // Get values from UI inputs
            const hostId = domElements.hostIdInput.value.trim() || '';
            const merchantId = domElements.merchantIdInput.value.trim() || '';
            const startDate = domElements.startDateInput.value || '';
            const endDate = domElements.endDateInput.value || '';
            const limit = parseInt(domElements.limitSelect.value) || 20;
            
            console.log('UI Input values:', {
                hostId,
                merchantId,
                startDate,
                endDate,
                limit,
                limitSelectValue: domElements.limitSelect.value
            });
            
            // Update current state
            currentState.filters.host_id = hostId;
            currentState.filters.merchant_id = merchantId;
            currentState.filters.start_date = startDate;
            currentState.filters.end_date = endDate;
            currentState.filters.limit = limit;
            currentState.filters.offset = 0; // Reset to first page when applying new filters
            currentState.currentPage = 1;
            
            console.log('Updated currentState:', JSON.stringify(currentState, null, 2));
            
            // Fetch transactions with new filters
            fetchTransactions();
        }
        
        /**
         * Reset all filters to default values
         */
        function resetFilters() {
            console.log('============================================================================');
            console.log('resetFilters CALLED');
            console.log('============================================================================');
            
            // Clear UI inputs
            domElements.hostIdInput.value = '';
            domElements.merchantIdInput.value = '';
            domElements.startDateInput.value = '';
            domElements.endDateInput.value = '';
            domElements.limitSelect.value = '20';
            
            console.log('Cleared all filter inputs');
            
            // Reset state
            currentState.filters = {
                host_id: '',
                merchant_id: '',
                start_date: '',
                end_date: '',
                limit: 20,
                offset: 0
            };
            currentState.currentPage = 1;
            
            console.log('Reset currentState to:', JSON.stringify(currentState, null, 2));
            
            // Fetch transactions with reset filters
            fetchTransactions();
        }
        
        /**
         * Change to a specific page
         * @param {number} pageNum - Page number to navigate to (1-indexed)
         */
        function goToPage(pageNum) {
            console.log('============================================================================');
            console.log('goToPage CALLED with pageNum:', pageNum);
            console.log('============================================================================');
            
            console.log('Current state before:', {
                currentPage: currentState.currentPage,
                offset: currentState.filters.offset,
                limit: currentState.filters.limit
            });
            
            const limit = currentState.filters.limit;
            currentState.filters.offset = (pageNum - 1) * limit;
            currentState.currentPage = pageNum;
            
            console.log('Current state after:', {
                currentPage: currentState.currentPage,
                offset: currentState.filters.offset,
                limit: currentState.filters.limit,
                calculatedOffset: (pageNum - 1) * limit
            });
            
            fetchTransactions();
        }
        
        /**
         * Save API token to localStorage and update state
         */
        function saveApiToken() {
            console.log('============================================================================');
            console.log('saveApiToken CALLED');
            console.log('============================================================================');
            
            const token = domElements.apiTokenInput.value.trim();
            console.log('Token input value:', token);
            
            if (!token) {
                console.error('No token provided');
                alert('Please enter a valid API token');
                return;
            }
            
            // Save to localStorage
            localStorage.setItem('apiToken', token);
            console.log('Saved token to localStorage');
            
            // Update state
            currentState.apiToken = token;
            console.log('Updated currentState.apiToken to:', token);
            
            // Show success message
            console.log('Showing success alert');
            alert('API token saved successfully!');
            
            // Fetch transactions with the new token
            fetchTransactions();
        }
        
        /**
         * Initialize the application
         */
        function init() {
            console.log('============================================================================');
            console.log('init CALLED - INITIALIZING APPLICATION');
            console.log('============================================================================');
            
            // Set initial API token if available
            if (currentState.apiToken) {
                console.log('Setting initial API token in input field:', currentState.apiToken);
                domElements.apiTokenInput.value = currentState.apiToken;
            } else {
                console.log('No initial API token in currentState');
            }
            
            // Set today's date as default end date
            const today = new Date().toISOString().split('T')[0];
            domElements.endDateInput.value = today;
            console.log('Set endDate to today:', today);
            
            // Set start date to 30 days ago
            const thirtyDaysAgo = new Date();
            thirtyDaysAgo.setDate(thirtyDaysAgo.getDate() - 30);
            const thirtyDaysAgoStr = thirtyDaysAgo.toISOString().split('T')[0];
            domElements.startDateInput.value = thirtyDaysAgoStr;
            console.log('Set startDate to 30 days ago:', thirtyDaysAgoStr);
            
            // Add event listeners
            console.log('Adding event listeners...');
            
            domElements.saveTokenBtn.addEventListener('click', saveApiToken);
            console.log('Added click listener to saveTokenBtn');
            
            domElements.applyFiltersBtn.addEventListener('click', applyFiltersFromUI);
            console.log('Added click listener to applyFiltersBtn');
            
            domElements.resetFiltersBtn.addEventListener('click', resetFilters);
            console.log('Added click listener to resetFiltersBtn');
            
            // Add event listeners for pagination buttons
            domElements.firstPageBtn.addEventListener('click', () => {
                console.log('firstPageBtn clicked');
                goToPage(1);
            });
            console.log('Added click listener to firstPageBtn');
            
            domElements.prevPageBtn.addEventListener('click', () => {
                console.log('prevPageBtn clicked, current page:', currentState.currentPage);
                goToPage(currentState.currentPage - 1);
            });
            console.log('Added click listener to prevPageBtn');
            
            domElements.nextPageBtn.addEventListener('click', () => {
                console.log('nextPageBtn clicked, current page:', currentState.currentPage);
                goToPage(currentState.currentPage + 1);
            });
            console.log('Added click listener to nextPageBtn');
            
            domElements.lastPageBtn.addEventListener('click', () => {
                console.log('lastPageBtn clicked, total pages:', currentState.totalPages);
                goToPage(currentState.totalPages);
            });
            console.log('Added click listener to lastPageBtn');
            
            // Add event listeners for page number buttons
            [domElements.page1Btn, domElements.page2Btn, domElements.page3Btn].forEach((btn, index) => {
                btn.addEventListener('click', () => {
                    const pageNum = parseInt(btn.textContent);
                    console.log(`page${index + 1}Btn clicked, button text: ${btn.textContent}, parsed pageNum: ${pageNum}`);
                    if (!isNaN(pageNum)) {
                        goToPage(pageNum);
                    } else {
                        console.error(`Could not parse page number from button text: ${btn.textContent}`);
                    }
                });
                console.log(`Added click listener to page${index + 1}Btn`);
            });
            
            // Allow pressing Enter in API token input to save
            domElements.apiTokenInput.addEventListener('keypress', (e) => {
                console.log('API token input keypress event:', {
                    key: e.key,
                    keyCode: e.keyCode,
                    targetValue: e.target.value
                });
                if (e.key === 'Enter') {
                    console.log('Enter key pressed in API token input');
                    saveApiToken();
                }
            });
            console.log('Added keypress listener to apiTokenInput');
            
            // If API token is already set, fetch initial data
            if (currentState.apiToken) {
                console.log('API token is set, fetching initial data...');
                // Apply filters from UI (which sets dates)
                applyFiltersFromUI();
            } else {
                console.log('No API token set, showing error message');
                // Show instruction to set API token
                showError('Please set your API token to load transactions');
                hideLoading();
            }
            
            console.log('Application initialization complete!');
        }
        
        // ============================================================================
        // START THE APPLICATION WHEN PAGE LOADS
        // ============================================================================
        console.log('============================================================================');
        console.log('REGISTERING DOM CONTENT LOADED LISTENER');
        console.log('============================================================================');
        
        // Initialize the application when DOM is fully loaded
        document.addEventListener('DOMContentLoaded', () => {
            console.log('============================================================================');
            console.log('DOM CONTENT LOADED - STARTING APPLICATION');
            console.log('============================================================================');
            init();
        });
        
        console.log('Script loaded and event listener registered');
    </script>

</body>
</html>




















<?php
foot();
?>









