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
    <title>User Gold Coin Earnings - Admin Dashboard</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <link rel="stylesheet" type="text/css" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/moment.js/2.29.4/moment.min.js"></script>
    <style>
        .loading {
            display: inline-block;
            width: 20px;
            height: 20px;
            border: 3px solid rgba(255,255,255,.3);
            border-radius: 50%;
            border-top-color: #fff;
            animation: spin 1s ease-in-out infinite;
        }
        @keyframes spin {
            to { transform: rotate(360deg); }
        }
        #detailsModal {
            position: fixed !important;
            top: 0 !important;
            left: 0 !important;
            right: 0 !important;
            bottom: 0 !important;
            z-index: 9999 !important;
        }
        #detailsModal > div {
            position: relative;
            z-index: 10000 !important;
            margin: auto;
        }
    </style>
</head>
<body class="bg-gray-100">
    <div class="container-fluid px-4 py-4">
        <!-- Header -->
        <div class="bg-white rounded-lg shadow-lg p-6 mb-6">
            <div class="flex justify-between items-center mb-6">
                <div>
                    <h1 class="text-3xl font-bold text-gray-800 mb-2">User Gold Coin Earnings</h1>
                    <p class="text-gray-600">View detailed gold coin earnings from merchant-to-user transactions only</p>
                </div>
            </div>

            <!-- Filters -->
            <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">User ID</label>
                    <input type="number" id="userIdFilter" placeholder="Enter User ID" 
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Period</label>
                    <select id="periodFilter" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                        <option value="all">All Time</option>
                        <option value="daily">Today</option>
                        <option value="weekly">This Week</option>
                        <option value="monthly">This Month</option>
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
                
                <div class="flex items-end">
                    <button onclick="loadEarningsData()" 
                            class="w-full bg-blue-600 hover:bg-blue-700 text-white font-medium py-2 px-4 rounded-lg transition duration-200 flex items-center justify-center">
                        <i class="fas fa-search mr-2"></i> Search
                    </button>
                </div>
            </div>

            <!-- Summary Cards -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-6" id="summaryCards">
                <div class="bg-blue-50 p-4 rounded-lg border border-blue-200">
                    <div class="flex items-center">
                        <div class="bg-blue-100 p-3 rounded-lg mr-4">
                            <i class="fas fa-calendar-day text-blue-600 text-xl"></i>
                        </div>
                        <div>
                            <h3 class="text-sm font-semibold text-blue-800">DAILY EARNINGS</h3>
                            <p class="text-2xl font-bold text-gray-800" id="dailyEarnings">0.00</p>
                        </div>
                    </div>
                </div>
                
                <div class="bg-green-50 p-4 rounded-lg border border-green-200">
                    <div class="flex items-center">
                        <div class="bg-green-100 p-3 rounded-lg mr-4">
                            <i class="fas fa-calendar-week text-green-600 text-xl"></i>
                        </div>
                        <div>
                            <h3 class="text-sm font-semibold text-green-800">WEEKLY EARNINGS</h3>
                            <p class="text-2xl font-bold text-gray-800" id="weeklyEarnings">0.00</p>
                        </div>
                    </div>
                </div>
                
                <div class="bg-purple-50 p-4 rounded-lg border border-purple-200">
                    <div class="flex items-center">
                        <div class="bg-purple-100 p-3 rounded-lg mr-4">
                            <i class="fas fa-calendar-alt text-purple-600 text-xl"></i>
                        </div>
                        <div>
                            <h3 class="text-sm font-semibold text-purple-800">MONTHLY EARNINGS</h3>
                            <p class="text-2xl font-bold text-gray-800" id="monthlyEarnings">0.00</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Transactions Table -->
        <div class="bg-white rounded-lg shadow-lg p-6">
            <div class="flex justify-between items-center mb-4">
                <h2 class="text-xl font-bold text-gray-800">Transaction Details</h2>
                <div class="text-sm text-gray-600">
                    Total Records: <span id="totalRecords">0</span>
                </div>
            </div>
            
            <div class="overflow-x-auto">
                <table id="transactionsTable" class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date & Time</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Source</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Coins Earned</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Transaction Type</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Description</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Details</th>
                        </tr>
                    </thead>
                    <tbody id="transactionsTableBody" class="bg-white divide-y divide-gray-200">
                        <tr>
                            <td colspan="6" class="px-6 py-4 text-center text-gray-500">
                                Enter a User ID and click Search to view earnings.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Details Modal -->
    <div id="detailsModal" class="fixed inset-0 bg-black bg-opacity-50 hidden items-center justify-center p-4" style="display: none; z-index: 9999;">
        <div class="bg-white rounded-lg shadow-xl w-full max-w-2xl max-h-[90vh] overflow-y-auto" style="z-index: 10000;">
            <div class="flex justify-between items-center border-b p-6">
                <h3 class="text-xl font-bold text-gray-800">Transaction Details</h3>
                <button onclick="closeDetailsModal()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times text-2xl"></i>
                </button>
            </div>
            <div class="p-6" id="detailsModalContent">
            </div>
        </div>
    </div>

    <script>
        let currentUserId = null;
        let dataTable = null;
        window.transactionData = {};

        $(document).ready(function() {
            setupEventListeners();
            
            // Load data if user_id is in URL
            const urlParams = new URLSearchParams(window.location.search);
            const userId = urlParams.get('user_id');
            if (userId) {
                $('#userIdFilter').val(userId);
                loadEarningsData();
            }
        });

        function setupEventListeners() {
            $('#periodFilter').change(function() {
                const period = $(this).val();
                if (period === 'custom') {
                    $('#customDateRange').removeClass('hidden');
                } else {
                    $('#customDateRange').addClass('hidden');
                }
                
                // Auto-reload if user_id is already set
                const userId = $('#userIdFilter').val();
                if (userId && userId > 0) {
                    loadEarningsData();
                }
            });

            $('#userIdFilter').keypress(function(e) {
                if (e.which === 13) {
                    loadEarningsData();
                }
            });
        }

        function loadEarningsData() {
            const userId = $('#userIdFilter').val();
            if (!userId || userId <= 0) {
                alert('Please enter a valid User ID');
                return;
            }

            currentUserId = userId;
            showLoading();

            // Load summary first (always shows daily/weekly/monthly totals)
            loadSummary(userId);
            
            // Load detailed transactions (filtered by period)
            loadTransactions(userId);
        }

        function loadSummary(userId) {
            $.ajax({
                url: ((window.ADMIN_APP_CONFIG && window.ADMIN_APP_CONFIG.apiBaseUrl) ? window.ADMIN_APP_CONFIG.apiBaseUrl : window.location.origin) + '/get_user_gold_earnings.php',
                method: 'GET',
                data: { user_id: userId },
                dataType: 'json',
                success: function(response) {
                    if (response.status === 'success') {
                        $('#dailyEarnings').text(formatNumber(response.data.daily_earnings));
                        $('#weeklyEarnings').text(formatNumber(response.data.weekly_earnings));
                        $('#monthlyEarnings').text(formatNumber(response.data.monthly_earnings));
                    }
                },
                error: function() {
                    console.error('Failed to load summary');
                }
            });
        }

        function loadTransactions(userId) {
            const period = $('#periodFilter').val();
            const fromDate = $('#fromDate').val();
            const toDate = $('#toDate').val();

            const params = {
                user_id: userId,
                period: period === 'custom' ? 'all' : period,
                limit: 1000
            };

            if (period === 'custom') {
                if (fromDate) {
                    params.from_date = fromDate;
                }
                if (toDate) {
                    params.to_date = toDate;
                }
            }

            console.log('Loading transactions with params:', params);

            $.ajax({
                url: ((window.ADMIN_APP_CONFIG && window.ADMIN_APP_CONFIG.apiBaseUrl) ? window.ADMIN_APP_CONFIG.apiBaseUrl : window.location.origin) + '/get_user_gold_earnings_details.php',
                method: 'GET',
                data: params,
                dataType: 'json',
                success: function(response) {
                    console.log('Transactions response:', response);
                    if (response.status === 'success') {
                        // Use returned_count instead of total_count for accurate display
                        $('#totalRecords').text(response.returned_count || response.transactions.length);
                        displayTransactions(response.transactions || []);
                    } else {
                        showError(response.message || 'Failed to load transactions');
                    }
                },
                error: function(xhr, status, error) {
                    console.error('Error loading transactions:', error, xhr.responseText);
                    showError('Failed to load transactions. Please try again.');
                }
            });
        }

        function displayTransactions(transactions) {
            // Destroy DataTable first if it exists
            if (dataTable) {
                try {
                    dataTable.clear();
                    dataTable.destroy();
                } catch(e) {
                    console.log('Error destroying DataTable:', e);
                }
                dataTable = null;
            }

            const tbody = $('#transactionsTableBody');
            tbody.empty();
            window.transactionData = {}; // Reset transaction data

            if (!transactions || transactions.length === 0) {
                tbody.append(`
                    <tr>
                        <td colspan="6" class="px-6 py-4 text-center text-gray-500">
                            No transactions found for the selected period.
                        </td>
                    </tr>
                `);
                // Reinitialize DataTable even with empty data
                dataTable = $('#transactionsTable').DataTable({
                    pageLength: 25,
                    lengthMenu: [[10, 25, 50, 100, -1], [10, 25, 50, 100, "All"]],
                    order: [[0, 'desc']],
                    language: {
                        search: "_INPUT_",
                        searchPlaceholder: "Search transactions..."
                    }
                });
                return;
            }

            transactions.forEach(function(transaction) {
                const dateTime = moment(transaction.transaction_time).format('YYYY-MM-DD HH:mm:ss');
                const sourceBadge = transaction.source === 'lucky_gift' 
                    ? '<span class="px-2 py-1 text-xs font-semibold rounded-full bg-purple-100 text-purple-800">Lucky Gift</span>'
                    : '<span class="px-2 py-1 text-xs font-semibold rounded-full bg-blue-100 text-blue-800">Transaction</span>';
                
                const typeBadge = transaction.transaction_type === 'lucky_gift_win'
                    ? '<span class="px-2 py-1 text-xs font-semibold rounded-full bg-green-100 text-green-800">Win</span>'
                    : '<span class="px-2 py-1 text-xs font-semibold rounded-full bg-gray-100 text-gray-800">' + (transaction.transaction_type || 'N/A') + '</span>';

                const description = transaction.description || 'N/A';
                const coinsEarned = formatNumber(transaction.coins_earned);

                const transactionId = transaction.id || Math.random();
                window.transactionData = window.transactionData || {};
                window.transactionData[transactionId] = transaction;
                
                let detailsHtml = `
                    <button onclick="showDetailsById('${transactionId}')" 
                            class="text-blue-600 hover:text-blue-800 text-sm font-medium">
                        <i class="fas fa-info-circle mr-1"></i> View Details
                    </button>
                `;

                const row = `
                    <tr class="hover:bg-gray-50">
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">${dateTime}</td>
                        <td class="px-6 py-4 whitespace-nowrap">${sourceBadge}</td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm font-semibold text-green-600">${coinsEarned}</td>
                        <td class="px-6 py-4 whitespace-nowrap">${typeBadge}</td>
                        <td class="px-6 py-4 text-sm text-gray-600">${description}</td>
                        <td class="px-6 py-4 whitespace-nowrap">${detailsHtml}</td>
                    </tr>
                `;
                tbody.append(row);
            });

            // Initialize DataTable if not already initialized
            if (dataTable) {
                dataTable.destroy();
            }
            dataTable = $('#transactionsTable').DataTable({
                pageLength: 25,
                lengthMenu: [[10, 25, 50, 100, -1], [10, 25, 50, 100, "All"]],
                order: [[0, 'desc']],
                language: {
                    search: "_INPUT_",
                    searchPlaceholder: "Search transactions..."
                }
            });
        }

        function showDetailsById(transactionId) {
            const transaction = window.transactionData[transactionId];
            if (!transaction) return;
            showDetails(transaction);
        }

        function showDetails(transaction) {
            let detailsHtml = '<div class="space-y-4">';
            
            if (transaction.source === 'lucky_gift') {
                detailsHtml += `
                    <div class="grid grid-cols-2 gap-4">
                        <div class="p-3 bg-gray-50 rounded"><strong class="text-gray-700">Coins Earned:</strong><br><span class="text-green-600 font-bold text-lg">${formatNumber(transaction.coins_earned)}</span></div>
                        <div class="p-3 bg-gray-50 rounded"><strong class="text-gray-700">Multiplier:</strong><br><span class="text-blue-600 font-bold">${transaction.multiplier}x</span></div>
                        <div class="p-3 bg-gray-50 rounded"><strong class="text-gray-700">Gift Price:</strong><br>${formatNumber(transaction.gift_price)}</div>
                        <div class="p-3 bg-gray-50 rounded"><strong class="text-gray-700">Mode:</strong><br>${transaction.mode || 'N/A'}</div>
                        <div class="p-3 bg-gray-50 rounded"><strong class="text-gray-700">Sender ID:</strong><br>${transaction.sender_id}</div>
                        <div class="p-3 bg-gray-50 rounded"><strong class="text-gray-700">Receiver ID:</strong><br>${transaction.receiver_id}</div>
                        <div class="col-span-2 p-3 bg-gray-50 rounded"><strong class="text-gray-700">Transaction Time:</strong><br>${moment(transaction.transaction_time).format('YYYY-MM-DD HH:mm:ss')}</div>
                    </div>
                `;
            } else {
                detailsHtml += `
                    <div class="grid grid-cols-2 gap-4">
                        <div class="p-3 bg-gray-50 rounded"><strong class="text-gray-700">Coins Earned:</strong><br><span class="text-green-600 font-bold text-lg">${formatNumber(transaction.coins_earned)}</span></div>
                        <div class="p-3 bg-gray-50 rounded"><strong class="text-gray-700">Transaction Type:</strong><br>${transaction.transaction_type || 'N/A'}</div>
                        <div class="p-3 bg-gray-50 rounded"><strong class="text-gray-700">Sender ID:</strong><br>${transaction.sender_id}</div>
                        <div class="p-3 bg-gray-50 rounded"><strong class="text-gray-700">Receiver ID:</strong><br>${transaction.receiver_id}</div>
                        <div class="col-span-2 p-3 bg-gray-50 rounded"><strong class="text-gray-700">Description:</strong><br>${transaction.description || 'N/A'}</div>
                        <div class="col-span-2 p-3 bg-gray-50 rounded"><strong class="text-gray-700">Transaction Time:</strong><br>${moment(transaction.transaction_time).format('YYYY-MM-DD HH:mm:ss')}</div>
                    </div>
                `;
            }
            
            detailsHtml += '</div>';
            
            $('#detailsModalContent').html(detailsHtml);
            $('#detailsModal').removeClass('hidden').css('display', 'flex');
        }

        function closeDetailsModal() {
            $('#detailsModal').addClass('hidden').css('display', 'none');
        }

        function formatNumber(num) {
            return parseFloat(num).toLocaleString('en-US', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            });
        }

        function showLoading() {
            const tbody = $('#transactionsTableBody');
            tbody.html(`
                <tr>
                    <td colspan="6" class="px-6 py-4 text-center text-gray-500">
                        <div class="flex items-center justify-center">
                            <div class="loading mr-2"></div>
                            Loading transactions...
                        </div>
                    </td>
                </tr>
            `);
        }

        function showError(message) {
            const tbody = $('#transactionsTableBody');
            tbody.html(`
                <tr>
                    <td colspan="6" class="px-6 py-4 text-center text-red-500">
                        <i class="fas fa-exclamation-circle mr-2"></i>${message}
                    </td>
                </tr>
            `);
        }
    </script>
</body>
</html>
