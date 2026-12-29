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
    <title>Transaction History - Merchant Dashboard</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <link rel="stylesheet" type="text/css" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/moment.js/2.29.4/moment.min.js"></script>
</head>
<body class="bg-gray-100">
    <div class="container mx-auto px-4 py-8">
        <!-- Header -->
        <div class="bg-white rounded-lg shadow-lg p-6 mb-8">
            <div class="flex justify-between items-center mb-6">
                <div>
                    <h1 class="text-3xl font-bold text-gray-800 mb-2">Transaction History</h1>
                    <p class="text-gray-600">Complete view of all transactions with user details</p>
                </div>
                <!-- <div>
                    <button onclick="window.location.href='merchant_dashboard.php'" 
                            class="bg-blue-600 hover:bg-blue-700 text-white font-medium py-2 px-4 rounded-lg transition duration-200 flex items-center">
                        <i class="fas fa-arrow-left mr-2"></i> Back to Dashboard
                    </button>
                </div> -->
            </div>

            <!-- Filters -->
            <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Date Range</label>
                    <select id="dateFilter" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                        <option value="all">All Time</option>
                        <option value="today">Today</option>
                        <option value="yesterday">Yesterday</option>
                        <option value="week">This Week</option>
                        <option value="month">This Month</option>
                        <option value="custom">Custom Range</option>
                    </select>
                </div>
                
                <div id="customDateRange" class="hidden md:col-span-2">
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">From Date</label>
                            <input type="date" id="fromDate" class="w-full px-3 py-2 border border-gray-300 rounded-lg">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">To Date</label>
                            <input type="date" id="toDate" class="w-full px-3 py-2 border border-gray-300 rounded-lg">
                        </div>
                    </div>
                </div>
                
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Transaction Type</label>
                    <select id="typeFilter" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                        <option value="all">All Types</option>
                        <option value="admin_to_merchant">Admin to Merchant</option>
                        <option value="merchant_to_user">Merchant to User</option>
                        <option value="self_transfer">Self Transfer</option>
                    </select>
                </div>
            </div>

            <!-- Search Bar -->
            <div class="relative mb-6">
                <input type="text" id="globalSearch" placeholder="Search by User ID, Merchant ID, Amount, or Room..." 
                       class="w-full px-4 py-3 pl-12 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                <i class="fas fa-search absolute left-4 top-3.5 text-gray-400"></i>
                <button onclick="applyFilters()" 
                        class="absolute right-2 top-2 bg-blue-600 text-white px-4 py-1.5 rounded-md hover:bg-blue-700">
                    <i class="fas fa-filter mr-1"></i> Apply Filters
                </button>
            </div>

            <!-- Stats Cards -->
            <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mt-6">
                <div class="bg-blue-50 p-4 rounded-lg border border-blue-200">
                    <div class="flex items-center">
                        <div class="bg-blue-100 p-3 rounded-lg mr-4">
                            <i class="fas fa-exchange-alt text-blue-600 text-xl"></i>
                        </div>
                        <div>
                            <h3 class="text-sm font-semibold text-blue-800">TOTAL TRANSACTIONS</h3>
                            <p class="text-2xl font-bold text-gray-800" id="totalTransactions">0</p>
                        </div>
                    </div>
                </div>
                
                <div class="bg-green-50 p-4 rounded-lg border border-green-200">
                    <div class="flex items-center">
                        <div class="bg-green-100 p-3 rounded-lg mr-4">
                            <i class="fas fa-coins text-green-600 text-xl"></i>
                        </div>
                        <div>
                            <h3 class="text-sm font-semibold text-green-800">TOTAL COINS</h3>
                            <p class="text-2xl font-bold text-gray-800" id="totalCoins">0</p>
                        </div>
                    </div>
                </div>
                
                <div class="bg-purple-50 p-4 rounded-lg border border-purple-200">
                    <div class="flex items-center">
                        <div class="bg-purple-100 p-3 rounded-lg mr-4">
                            <i class="fas fa-users text-purple-600 text-xl"></i>
                        </div>
                        <div>
                            <h3 class="text-sm font-semibold text-purple-800">UNIQUE USERS</h3>
                            <p class="text-2xl font-bold text-gray-800" id="uniqueUsers">0</p>
                        </div>
                    </div>
                </div>
                
                <div class="bg-yellow-50 p-4 rounded-lg border border-yellow-200">
                    <div class="flex items-center">
                        <div class="bg-yellow-100 p-3 rounded-lg mr-4">
                            <i class="fas fa-store text-yellow-600 text-xl"></i>
                        </div>
                        <div>
                            <h3 class="text-sm font-semibold text-yellow-800">ACTIVE MERCHANTS</h3>
                            <p class="text-2xl font-bold text-gray-800" id="activeMerchants">0</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Main Table -->
        <div class="bg-white rounded-lg shadow-lg p-6">
            <div class="flex justify-between items-center mb-6">
                <h2 class="text-xl font-bold text-gray-800">Transaction Records</h2>
                <div class="flex space-x-2">
                    <button onclick="exportToCSV()" class="bg-green-600 hover:bg-green-700 text-white px-4 py-2 rounded-lg flex items-center">
                        <i class="fas fa-file-csv mr-2"></i> Export CSV
                    </button>
                    <button onclick="printTable()" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg flex items-center">
                        <i class="fas fa-print mr-2"></i> Print
                    </button>
                    <button onclick="refreshData()" class="bg-gray-600 hover:bg-gray-700 text-white px-4 py-2 rounded-lg flex items-center">
                        <i class="fas fa-sync-alt mr-2"></i> Refresh
                    </button>
                </div>
            </div>

            <!-- Transaction Table -->
            <div class="overflow-x-auto">
                <table id="transactionsTable" class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Transaction ID</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date & Time</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Sender Details</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Receiver Details</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Amount</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Type</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Room/Seat</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="transactionsBody" class="bg-white divide-y divide-gray-200">
                        <!-- Data will be loaded here -->
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <div class="flex items-center justify-between mt-6">
                <div class="text-sm text-gray-700" id="tableInfo">
                    Showing 0 to 0 of 0 entries
                </div>
                <div class="flex space-x-2" id="pagination">
                    <!-- Pagination will be generated here -->
                </div>
            </div>
        </div>

        <!-- Loading Overlay -->
        <div id="loadingOverlay" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 hidden">
            <div class="bg-white p-8 rounded-lg shadow-xl text-center">
                <i class="fas fa-spinner fa-spin text-3xl text-blue-500 mb-4"></i>
                <p class="text-lg font-semibold text-gray-700">Loading Transaction Data...</p>
                <p class="text-gray-500 mt-2">Please wait while we fetch the latest records</p>
            </div>
        </div>
    </div>

    <!-- User Details Modal -->
    <div id="userDetailsModal" style="overflow-y: auto; margin-top: 120px;" class="fixed inset-0 bg-black bg-opacity-50 hidden items-center justify-center z-50 p-4">
        <div class="bg-white rounded-lg shadow-xl w-full max-w-4xl max-h-[90vh] overflow-y-auto">
            <div class="flex justify-between items-center border-b p-6">
                <h3 class="text-xl font-bold text-gray-800">User Details</h3>
                <button onclick="closeUserDetailsModal()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times text-2xl"></i>
                </button>
            </div>
            <div class="p-6">
                <div id="userDetailsContent"></div>
            </div>
        </div>
    </div>

    <!-- Transaction Details Modal -->
    <div id="transactionDetailsModal" class="fixed inset-0 bg-black bg-opacity-50 hidden items-center justify-center z-50 p-4"
    style="overflow-y: auto; margin-top: 120px;"
    >
        <div class="bg-white rounded-lg shadow-xl w-full max-w-2xl max-h-[90vh] overflow-y-auto">
            <div class="flex justify-between items-center border-b p-6">
                <h3 class="text-xl font-bold text-gray-800">Transaction Details</h3>
                <button onclick="closeTransactionDetailsModal()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times text-2xl"></i>
                </button>
            </div>
            <div class="p-6">
                <div id="transactionDetailsContent"></div>
            </div>
        </div>
    </div>














    <script>
        let allTransactions = [];
        let currentPage = 1;
        let itemsPerPage = 10;
        let filteredTransactions = [];

        $(document).ready(function() {
            loadTransactionData();
            setupEventListeners();
            // initializeDataTable();
        });

        function setupEventListeners() {
            $('#dateFilter').change(function() {
                if ($(this).val() === 'custom') {
                    $('#customDateRange').removeClass('hidden');
                } else {
                    $('#customDateRange').addClass('hidden');
                }
            });

            $('#globalSearch').keypress(function(e) {
                if (e.which === 13) {
                    applyFilters();
                }
            });
        }

        function initializeDataTable() {
            $('#transactionsTable').DataTable({
                pageLength: 10,
                lengthMenu: [[10, 25, 50, 100, -1], [10, 25, 50, 100, "All"]],
                order: [[1, 'desc']],
                language: {
                    search: "_INPUT_",
                    searchPlaceholder: "Search transactions..."
                }
            });
        }






function loadTransactionData() {
    showLoading();

    // Destroy DataTable safely
    if ($.fn.DataTable.isDataTable('#transactionsTable')) {
        $('#transactionsTable').DataTable().clear().destroy();
    }

    $.ajax({
        url: 'https://swanstarvoice.online/get_all_transactions2.php',
        method: 'GET',
        dataType: 'json',
        success: function(response) {
            hideLoading();

            if (response.status === 'success') {
                allTransactions = response.transactions || [];
                filteredTransactions = [...allTransactions];

                updateTransactionStats(allTransactions);

                // ✅ FIRST render rows
                displayTableData();

                // ✅ THEN initialize DataTable (ONLY HERE)
                initializeDataTable();
            } else {
                showError('Failed to load transaction data');
            }
        },
        error: function() {
            hideLoading();
            showError('Network error occurred while loading data');
        }
    });
}











        function updateTransactionStats(transactions) {
            const totalTransactions = transactions.length;
            const totalCoins = transactions.reduce((sum, t) => sum + parseFloat(t.gold_coins_sent || 0), 0);
            
            // Get unique users
            const userSet = new Set();
            const merchantSet = new Set();
            
            transactions.forEach(t => {
                userSet.add(t.sender_id);
                userSet.add(t.receiver_id);
                // Assuming merchants are users with merchant flag - we'll need additional API call for accurate count
            });
            
            $('#totalTransactions').text(totalTransactions);
            $('#totalCoins').text(totalCoins.toFixed(2));
            $('#uniqueUsers').text(userSet.size);
            // For active merchants, we'll need a separate API call
        }




















        function displayTableData() {
            const startIndex = (currentPage - 1) * itemsPerPage;
            const endIndex = startIndex + itemsPerPage;
            const pageData = filteredTransactions.slice(startIndex, endIndex);
            
            let html = '';
            
            pageData.forEach(transaction => {
                const transactionDate = new Date(transaction.created_at);
                const formattedDate = transactionDate.toLocaleDateString('en-US', {
                    year: 'numeric',
                    month: 'short',
                    day: 'numeric',
                    hour: '2-digit',
                    minute: '2-digit'
                });
                
                // Determine transaction type and styling
                const { type, typeClass, icon, amountColor, amountSign } = getTransactionTypeInfo(transaction);
                
                html += `
                    <tr class="hover:bg-gray-50 transition duration-150">
                        <td class="px-6 py-4 whitespace-nowrap">
                            <div class="text-sm font-medium text-gray-900">${transaction.transaction_id || 'N/A'}</div>
                            <div class="text-xs text-gray-500">${transaction.id || ''}</div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <div class="text-sm text-gray-900">${formattedDate}</div>
                        </td>
                        <td class="px-6 py-4">
                            <div class="flex items-center">
                                <div class="flex-shrink-0 h-10 w-10 bg-blue-100 rounded-full flex items-center justify-center mr-3">
                                    <i class="fas fa-user text-blue-600"></i>
                                </div>
                                <div>
                                    <div class="text-sm font-medium text-gray-900">
                                        <button onclick="viewUserDetails(${transaction.sender_id})" class="text-blue-600 hover:text-blue-800">
                                            User ${transaction.sender_id}
                                            <i class="fas fa-external-link-alt ml-1 text-xs"></i>
                                        </button>
                                    </div>
                                    <div class="text-xs text-gray-500">
                                        ${transaction.sender_is_merchant ? '<span class="bg-purple-100 text-purple-800 text-xs px-2 py-0.5 rounded-full">Merchant</span>' : ''}
                                    </div>
                                </div>
                            </div>
                        </td>
                        <td class="px-6 py-4">
                            <div class="flex items-center">
                                <div class="flex-shrink-0 h-10 w-10 bg-green-100 rounded-full flex items-center justify-center mr-3">
                                    <i class="fas fa-user text-green-600"></i>
                                </div>
                                <div>
                                    <div class="text-sm font-medium text-gray-900">
                                        <button onclick="viewUserDetails(${transaction.receiver_id})" class="text-green-600 hover:text-green-800">
                                            User ${transaction.receiver_id}
                                            <i class="fas fa-external-link-alt ml-1 text-xs"></i>
                                        </button>
                                    </div>
                                    <div class="text-xs text-gray-500">
                                        ${transaction.receiver_is_merchant ? '<span class="bg-purple-100 text-purple-800 text-xs px-2 py-0.5 rounded-full">Merchant</span>' : ''}
                                    </div>
                                </div>
                            </div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <div class="text-lg font-bold ${amountColor}">
                                ${amountSign}${parseFloat(transaction.gold_coins_sent || 0).toFixed(2)}
                            </div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <span class="${typeClass} text-xs font-medium px-2.5 py-1 rounded-full">
                                <i class="fas ${icon} mr-1"></i> ${type}
                            </span>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            ${transaction.room_id ? `
                                <div class="text-sm text-gray-900">
                                    <i class="fas fa-door-closed mr-1"></i> ${transaction.room_id}
                                    ${transaction.seat_number ? `| Seat: ${transaction.seat_number}` : ''}
                                </div>
                            ` : '<span class="text-gray-400">-</span>'}
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                            <div class="flex space-x-2">
                                <button onclick="viewTransactionDetails(${transaction.id})" 
                                        class="text-blue-600 hover:text-blue-900">
                                    <i class="fas fa-eye"></i> View
                                </button>
                                <button onclick="viewUserDetails(${transaction.sender_id})" 
                                        class="text-green-600 hover:text-green-900">
                                    <i class="fas fa-user"></i> Sender
                                </button>
                                <button onclick="viewUserDetails(${transaction.receiver_id})" 
                                        class="text-purple-600 hover:text-purple-900">
                                    <i class="fas fa-user"></i> Receiver
                                </button>
                            </div>
                        </td>
                    </tr>
                `;
            });
            
            $('#transactionsBody').html(html || `
                <tr>
                    <td colspan="8" class="px-6 py-8 text-center text-gray-500">
                        <i class="fas fa-inbox text-3xl mb-2"></i>
                        <p>No transactions found</p>
                    </td>
                </tr>
            `);
            
            updatePagination();
            updateTableInfo();
        }











        function getTransactionTypeInfo(transaction) {
            let type = 'Unknown';
            let typeClass = 'bg-gray-100 text-gray-800';
            let icon = 'fa-question-circle';
            let amountColor = 'text-gray-600';
            let amountSign = '';
            
            // Check transaction type based on sender/receiver
            if (transaction.sender_id == transaction.receiver_id) {
                type = 'Self Transfer';
                typeClass = 'bg-purple-100 text-purple-800';
                icon = 'fa-sync';
                amountColor = 'text-purple-600';
                amountSign = '↻ ';
            } else if (transaction.sender_is_merchant && !transaction.receiver_is_merchant) {
                type = 'Merchant to User';
                typeClass = 'bg-green-100 text-green-800';
                icon = 'fa-arrow-up';
                amountColor = 'text-red-600';
                amountSign = '-';
            } else if (!transaction.sender_is_merchant && transaction.receiver_is_merchant) {
                type = 'User to Merchant';
                typeClass = 'bg-blue-100 text-blue-800';
                icon = 'fa-arrow-down';
                amountColor = 'text-green-600';
                amountSign = '+';
            } else if (transaction.sender_is_merchant && transaction.receiver_is_merchant) {
                type = 'Merchant to Merchant';
                typeClass = 'bg-yellow-100 text-yellow-800';
                icon = 'fa-exchange-alt';
                amountColor = 'text-yellow-600';
                amountSign = '⇄ ';
            }
            
            return { type, typeClass, icon, amountColor, amountSign };
        }

        function applyFilters() {
            const searchTerm = $('#globalSearch').val().toLowerCase();
            const dateFilter = $('#dateFilter').val();
            const typeFilter = $('#typeFilter').val();
            
            filteredTransactions = allTransactions.filter(transaction => {
                // Search filter
                const matchesSearch = !searchTerm || 
                    transaction.id.toString().includes(searchTerm) ||
                    transaction.sender_id.toString().includes(searchTerm) ||
                    transaction.receiver_id.toString().includes(searchTerm) ||
                    (transaction.room_id && transaction.room_id.toString().includes(searchTerm)) ||
                    transaction.gold_coins_sent.toString().includes(searchTerm);
                
                // Date filter
                let matchesDate = true;
                if (dateFilter !== 'all') {
                    const transactionDate = new Date(transaction.created_at);
                    const today = new Date();
                    
                    switch(dateFilter) {
                        case 'today':
                            matchesDate = transactionDate.toDateString() === today.toDateString();
                            break;
                        case 'yesterday':
                            const yesterday = new Date(today);
                            yesterday.setDate(yesterday.getDate() - 1);
                            matchesDate = transactionDate.toDateString() === yesterday.toDateString();
                            break;
                        case 'week':
                            const weekAgo = new Date(today);
                            weekAgo.setDate(weekAgo.getDate() - 7);
                            matchesDate = transactionDate >= weekAgo;
                            break;
                        case 'month':
                            const monthAgo = new Date(today);
                            monthAgo.setMonth(monthAgo.getMonth() - 1);
                            matchesDate = transactionDate >= monthAgo;
                            break;
                        case 'custom':
                            const fromDate = new Date($('#fromDate').val());
                            const toDate = new Date($('#toDate').val());
                            matchesDate = transactionDate >= fromDate && transactionDate <= toDate;
                            break;
                    }
                }
                
                // Type filter
                let matchesType = true;
                if (typeFilter !== 'all') {
                    const { type } = getTransactionTypeInfo(transaction);
                    matchesType = type.toLowerCase().replace(/ /g, '_') === typeFilter;
                }
                
                return matchesSearch && matchesDate && matchesType;
            });
            
            currentPage = 1;
            displayTableData();
            updateTransactionStats(filteredTransactions);
        }

        function updatePagination() {
            const totalPages = Math.ceil(filteredTransactions.length / itemsPerPage);
            
            if (totalPages <= 1) {
                $('#pagination').html('');
                return;
            }
            
            let paginationHtml = '';
            
            // Previous button
            paginationHtml += `
                <button onclick="changePage(${currentPage - 1})" 
                        ${currentPage === 1 ? 'disabled' : ''}
                        class="px-3 py-1 rounded-md ${currentPage === 1 ? 'bg-gray-200 text-gray-400' : 'bg-gray-100 text-gray-700 hover:bg-gray-200'}">
                    <i class="fas fa-chevron-left"></i>
                </button>
            `;
            
            // Page numbers
            for (let i = 1; i <= totalPages; i++) {
                if (i === 1 || i === totalPages || (i >= currentPage - 2 && i <= currentPage + 2)) {
                    paginationHtml += `
                        <button onclick="changePage(${i})" 
                                class="px-3 py-1 rounded-md ${currentPage === i ? 'bg-blue-600 text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200'}">
                            ${i}
                        </button>
                    `;
                } else if (i === currentPage - 3 || i === currentPage + 3) {
                    paginationHtml += `<span class="px-2">...</span>`;
                }
            }
            
            // Next button
            paginationHtml += `
                <button onclick="changePage(${currentPage + 1})" 
                        ${currentPage === totalPages ? 'disabled' : ''}
                        class="px-3 py-1 rounded-md ${currentPage === totalPages ? 'bg-gray-200 text-gray-400' : 'bg-gray-100 text-gray-700 hover:bg-gray-200'}">
                    <i class="fas fa-chevron-right"></i>
                </button>
            `;
            
            $('#pagination').html(paginationHtml);
        }

        function changePage(page) {
            const totalPages = Math.ceil(filteredTransactions.length / itemsPerPage);
            if (page < 1 || page > totalPages) return;
            
            currentPage = page;
            displayTableData();
            
            // Scroll to top of table
            $('html, body').animate({
                scrollTop: $('#transactionsTable').offset().top - 100
            }, 300);
        }

        function updateTableInfo() {
            const startIndex = (currentPage - 1) * itemsPerPage + 1;
            const endIndex = Math.min(currentPage * itemsPerPage, filteredTransactions.length);
            
            $('#tableInfo').html(`
                Showing ${startIndex} to ${endIndex} of ${filteredTransactions.length} entries
                ${filteredTransactions.length !== allTransactions.length ? 
                    `<span class="text-blue-600 ml-2">(filtered from ${allTransactions.length} total entries)</span>` : ''}
            `);
        }

        function viewUserDetails(userId) {
            showLoading();
            $.ajax({
                url: 'https://swanstarvoice.online/get_user_details.php',
                method: 'GET',
                data: { user_id: userId },
                dataType: 'json',
                success: function(response) {
                    hideLoading();
                    if (response.status === 'success') {
                        openUserDetailsModal(response.user);
                    } else {
                        alert('User not found');
                    }
                },
                error: function() {
                    hideLoading();
                    alert('Error loading user details');
                }
            });
        }

        function viewTransactionDetails(transactionId) {
            const transaction = allTransactions.find(t => t.id == transactionId);
            if (!transaction) {
                alert('Transaction not found');
                return;
            }
            
            const { type, typeClass, icon } = getTransactionTypeInfo(transaction);
            const transactionDate = new Date(transaction.created_at);
            
            const html = `
                <div class="space-y-6">
                    <!-- Transaction Header -->
                    <div class="bg-gradient-to-r from-blue-500 to-purple-600 text-white p-6 rounded-lg">
                        <div class="flex justify-between items-center">
                            <div>
                                <h4 class="text-2xl font-bold">Transaction #${transaction.id}</h4>
                                <p class="opacity-90 mt-1">${transactionDate.toLocaleString()}</p>
                            </div>
                            <span class="${typeClass} text-sm font-medium px-3 py-1.5 rounded-full">
                                <i class="fas ${icon} mr-1"></i> ${type}
                            </span>
                        </div>
                    </div>

                    <!-- Amount Card -->
                    <div class="bg-gray-50 p-6 rounded-lg border border-gray-200">
                        <div class="text-center">
                            <p class="text-sm text-gray-600 mb-1">Transaction Amount</p>
                            <p class="text-4xl font-bold text-gray-800">
                                ${parseFloat(transaction.gold_coins_sent || 0).toFixed(2)}
                                <span class="text-lg text-gray-600"> Coins</span>
                            </p>
                        </div>
                    </div>

                    <!-- Parties Involved -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div class="bg-blue-50 p-4 rounded-lg border border-blue-200">
                            <h5 class="font-bold text-blue-800 mb-3 flex items-center">
                                <i class="fas fa-paper-plane mr-2"></i> Sender Details
                            </h5>
                            <div class="space-y-2">
                                <div class="flex justify-between">
                                    <span class="text-gray-600">User ID:</span>
                                    <span class="font-semibold">
                                        <button onclick="viewUserDetails(${transaction.sender_id})" class="text-blue-600 hover:text-blue-800">
                                            ${transaction.sender_id} <i class="fas fa-external-link-alt ml-1 text-xs"></i>
                                        </button>
                                    </span>
                                </div>
                                ${transaction.sender_is_merchant ? 
                                    '<div class="flex justify-between"><span class="text-gray-600">Type:</span><span class="bg-purple-100 text-purple-800 text-xs px-2 py-0.5 rounded-full">Merchant</span></div>' : 
                                    ''}
                            </div>
                        </div>

                        <div class="bg-green-50 p-4 rounded-lg border border-green-200">
                            <h5 class="font-bold text-green-800 mb-3 flex items-center">
                                <i class="fas fa-user-check mr-2"></i> Receiver Details
                            </h5>
                            <div class="space-y-2">
                                <div class="flex justify-between">
                                    <span class="text-gray-600">User ID:</span>
                                    <span class="font-semibold">
                                        <button onclick="viewUserDetails(${transaction.receiver_id})" class="text-green-600 hover:text-green-800">
                                            ${transaction.receiver_id} <i class="fas fa-external-link-alt ml-1 text-xs"></i>
                                        </button>
                                    </span>
                                </div>
                                ${transaction.receiver_is_merchant ? 
                                    '<div class="flex justify-between"><span class="text-gray-600">Type:</span><span class="bg-purple-100 text-purple-800 text-xs px-2 py-0.5 rounded-full">Merchant</span></div>' : 
                                    ''}
                            </div>
                        </div>
                    </div>

                    <!-- Additional Details -->
                    <div class="bg-gray-50 p-4 rounded-lg border border-gray-200">
                        <h5 class="font-bold text-gray-700 mb-3 flex items-center">
                            <i class="fas fa-info-circle mr-2"></i> Additional Information
                        </h5>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            ${transaction.room_id ? `
                                <div>
                                    <p class="text-sm text-gray-600">Room ID</p>
                                    <p class="font-semibold">${transaction.room_id}</p>
                                </div>
                            ` : ''}
                            ${transaction.seat_number ? `
                                <div>
                                    <p class="text-sm text-gray-600">Seat Number</p>
                                    <p class="font-semibold">${transaction.seat_number}</p>
                                </div>
                            ` : ''}
                            <div>
                                <p class="text-sm text-gray-600">Transaction ID</p>
                                <p class="font-semibold">${transaction.transaction_id || 'N/A'}</p>
                            </div>
                            <div>
                                <p class="text-sm text-gray-600">Created At</p>
                                <p class="font-semibold">${transactionDate.toLocaleString()}</p>
                            </div>
                        </div>
                    </div>

                    <!-- Actions -->
                    <div class="flex justify-center space-x-4 pt-4">
                        <button onclick="closeTransactionDetailsModal()" 
                                class="px-4 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50">
                            Close
                        </button>
                        <button onclick="viewUserDetails(${transaction.sender_id})" 
                                class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                            View Sender
                        </button>
                        <button onclick="viewUserDetails(${transaction.receiver_id})" 
                                class="px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700">
                            View Receiver
                        </button>
                    </div>
                </div>
            `;
            
            $('#transactionDetailsContent').html(html);
            $('#transactionDetailsModal').removeClass('hidden').addClass('flex');
        }

        function openUserDetailsModal(user) {
            const profileImage = user.profile_url ? 
                `<img src="https://swanstarvoice.online/${user.profile_url}" alt="Profile" class="w-24 h-24 rounded-full border-4 border-white shadow-lg">` :
                `<div class="w-24 h-24 rounded-full border-4 border-white shadow-lg bg-gradient-to-r from-blue-500 to-purple-600 flex items-center justify-center">
                    <span class="text-3xl text-white font-bold">${user.username.charAt(0).toUpperCase()}</span>
                </div>`;
            
            const html = `
                <div class="space-y-4">
                    <div class="flex flex-col md:flex-row items-center md:items-start gap-6">
                        <div class="flex-shrink-0">
                            ${profileImage}
                        </div>
                        <div class="flex-1 text-center md:text-left">
                            <h2 class="text-xl font-bold text-gray-800">${user.username}</h2>
                            <div class="flex flex-wrap gap-2 mt-2">
                                <span class="bg-blue-100 text-blue-800 text-xs font-medium px-2.5 py-0.5 rounded-full">
                                    <i class="fas fa-id-card mr-1"></i> ID: ${user.id}
                                </span>
                                ${user.merchant == 1 ? 
                                    '<span class="bg-purple-100 text-purple-800 text-xs font-medium px-2.5 py-0.5 rounded-full"><i class="fas fa-store mr-1"></i> Merchant</span>' : 
                                    ''}
                            </div>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                        <div class="bg-yellow-50 p-3 rounded-lg">
                            <p class="text-xs text-gray-600">Gold Coins</p>
                            <p class="text-lg font-bold text-gray-800">${parseFloat(user.gold_coins).toFixed(2)}</p>
                        </div>
                        <div class="bg-blue-50 p-3 rounded-lg">
                            <p class="text-xs text-gray-600">Diamond Coins</p>
                            <p class="text-lg font-bold text-gray-800">${parseFloat(user.diamond_coins).toFixed(2)}</p>
                        </div>
                        ${user.merchant == 1 ? `
                            <div class="bg-purple-50 p-3 rounded-lg">
                                <p class="text-xs text-gray-600">Merchant Coins</p>
                                <p class="text-lg font-bold text-gray-800">${parseFloat(user.merchant_coins).toFixed(2)}</p>
                            </div>
                        ` : ''}
                        <div class="bg-green-50 p-3 rounded-lg">
                            <p class="text-xs text-gray-600">VIP Level</p>
                            <p class="text-lg font-bold text-gray-800">${user.vip_level}</p>
                        </div>
                    </div>

                    <div class="flex justify-center space-x-4 pt-4">
                        <button onclick="closeUserDetailsModal()" 
                                class="px-4 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50">
                            Close
                        </button>
                    </div>
                </div>
            `;
            
            $('#userDetailsContent').html(html);
            $('#userDetailsModal').removeClass('hidden').addClass('flex');
        }

        function closeUserDetailsModal() {
            $('#userDetailsModal').removeClass('flex').addClass('hidden');
        }

        function closeTransactionDetailsModal() {
            $('#transactionDetailsModal').removeClass('flex').addClass('hidden');
        }

        function exportToCSV() {
            const headers = ['Transaction ID', 'Date', 'Sender ID', 'Receiver ID', 'Amount', 'Type', 'Room', 'Seat'];
            const csvData = filteredTransactions.map(t => {
                const { type } = getTransactionTypeInfo(t);
                return [
                    t.id,
                    new Date(t.created_at).toLocaleString(),
                    t.sender_id,
                    t.receiver_id,
                    t.gold_coins_sent,
                    type,
                    t.room_id || '',
                    t.seat_number || ''
                ];
            });
            
            const csvContent = [
                headers.join(','),
                ...csvData.map(row => row.join(','))
            ].join('\n');
            
            const blob = new Blob([csvContent], { type: 'text/csv' });
            const url = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = `transactions_${new Date().toISOString().split('T')[0]}.csv`;
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            window.URL.revokeObjectURL(url);
        }

        function printTable() {
            const printWindow = window.open('', '_blank');
            printWindow.document.write(`
                <html>
                <head>
                    <title>Transaction History Report</title>
                    <style>
                        body { font-family: Arial, sans-serif; margin: 20px; }
                        h1 { color: #333; }
                        table { width: 100%; border-collapse: collapse; margin-top: 20px; }
                        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
                        th { background-color: #f4f4f4; }
                        .total { font-weight: bold; margin-top: 20px; }
                    </style>
                </head>
                <body>
                    <h1>Transaction History Report</h1>
                    <p>Generated on: ${new Date().toLocaleString()}</p>
                    <p>Total Transactions: ${filteredTransactions.length}</p>
                    <table>
                        <thead>
                            <tr>
                                ${$('#transactionsTable thead th').map(function() {
                                    return `<th>${$(this).text()}</th>`;
                                }).get().join('')}
                            </tr>
                        </thead>
                        <tbody>
                            ${$('#transactionsTable tbody tr').map(function() {
                                return `<tr>${$(this).find('td').map(function() {
                                    return `<td>${$(this).text().replace(/\s+/g, ' ').trim()}</td>`;
                                }).get().join('')}</tr>`;
                            }).get().join('')}
                        </tbody>
                    </table>
                </body>
                </html>
            `);
            printWindow.document.close();
            printWindow.print();
        }

        function refreshData() {
            loadTransactionData();
        }

        function showLoading() {
            $('#loadingOverlay').removeClass('hidden').addClass('flex');
        }

        function hideLoading() {
            $('#loadingOverlay').removeClass('flex').addClass('hidden');
        }

        function showError(message) {
            $('#transactionsBody').html(`
                <tr>
                    <td colspan="8" class="px-6 py-8 text-center text-red-500">
                        <i class="fas fa-exclamation-triangle text-3xl mb-2"></i>
                        <p class="text-lg font-semibold">${message}</p>
                        <button onclick="refreshData()" class="mt-2 text-blue-600 hover:text-blue-800">
                            <i class="fas fa-redo mr-1"></i> Try Again
                        </button>
                    </td>
                </tr>
            `);
        }
    </script>


















</body>
</html>

<?php
foot();
?>


























