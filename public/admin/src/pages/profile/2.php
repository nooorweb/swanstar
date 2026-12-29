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
    <title>Merchant Dashboard</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
</head>

<body class="bg-gray-100">
    <div class="container mx-auto px-4 py-8">
        <!-- Header -->
        <div class="bg-white rounded-lg shadow-lg p-6 mb-8">
            <h1 class="text-3xl font-bold text-gray-800 mb-2">Merchant Management Dashboard</h1>
            <p class="text-gray-600">Manage merchants and their coin distributions</p>
            
            <!-- User Search Bar -->
            <div class="mt-6 max-w-md">
                <div class="relative">
                    <input type="number" id="globalUserSearch" placeholder="Enter User ID to search..." 
                           class="w-full px-4 py-3 pl-12 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                    <i class="fas fa-user absolute left-4 top-3.5 text-gray-400"></i>
                    <button onclick="searchUserById()" 
                            class="absolute right-2 top-2 bg-blue-600 text-white px-4 py-1.5 rounded-md hover:bg-blue-700">
                        <i class="fas fa-search mr-1"></i> Search
                    </button>
                </div>
                <p class="text-xs text-gray-500 mt-1">Enter any User ID to view complete details</p>
            </div>
            
            <!-- Stats Cards -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mt-6">
                <div class="bg-blue-50 p-4 rounded-lg border border-blue-200">
                    <div class="flex items-center">
                        <div class="bg-blue-100 p-3 rounded-lg mr-4">
                            <i class="fas fa-users text-blue-600 text-xl"></i>
                        </div>
                        <div>
                            <h3 class="text-sm font-semibold text-blue-800">TOTAL MERCHANTS</h3>
                            <p class="text-2xl font-bold text-gray-800" id="totalMerchants">0</p>
                        </div>
                    </div>
                </div>
                
                <div class="bg-green-50 p-4 rounded-lg border border-green-200">
                    <div class="flex items-center">
                        <div class="bg-green-100 p-3 rounded-lg mr-4">
                            <i class="fas fa-coins text-green-600 text-xl"></i>
                        </div>
                        <div>
                            <h3 class="text-sm font-semibold text-green-800">TOTAL COINS DISTRIBUTED</h3>
                            <p class="text-2xl font-bold text-gray-800" id="totalCoinsDistributed">0</p>
                        </div>
                    </div>
                </div>
                
                <div class="bg-purple-50 p-4 rounded-lg border border-purple-200">
                    <div class="flex items-center">
                        <div class="bg-purple-100 p-3 rounded-lg mr-4">
                            <i class="fas fa-exchange-alt text-purple-600 text-xl"></i>
                        </div>
                        <div>
                            <h3 class="text-sm font-semibold text-purple-800">TOTAL TRANSACTIONS</h3>
                            <p class="text-2xl font-bold text-gray-800" id="totalTransactions">0</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Main Content -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
            <!-- Left Column: All Merchants List -->
            <div class="lg:col-span-1">
                <div class="bg-white rounded-lg shadow-lg p-6">
                    <div class="flex justify-between items-center mb-6">
                        <h2 class="text-xl font-bold text-gray-800">All Merchants</h2>
                        <div class="relative">
                            <input type="text" id="searchMerchant" placeholder="Search merchant..." 
                                   class="pl-10 pr-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                            <i class="fas fa-search absolute left-3 top-3 text-gray-400"></i>
                        </div>
                    </div>
                    
                    <div class="overflow-y-auto" style="max-height: 600px;">
                        <div id="merchantsList">
                            <!-- Merchants will be loaded here dynamically -->
                            <div class="text-center py-8">
                                <i class="fas fa-spinner fa-spin text-2xl text-blue-500"></i>
                                <p class="mt-2 text-gray-500">Loading merchants...</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right Column: Merchant Details & Users -->
            <div class="lg:col-span-2">
                <!-- Merchant Details Card -->
                <div class="bg-white rounded-lg shadow-lg p-6 mb-6">
                    <div id="merchantDetails" class="hidden">
                        <div class="flex justify-between items-start mb-6">
                            <div>
                                <h2 class="text-2xl font-bold text-gray-800" id="merchantName">Merchant Name</h2>
                                <div class="flex items-center mt-2">
                                    <span class="bg-blue-100 text-blue-800 text-xs font-medium px-2.5 py-0.5 rounded-full mr-3">
                                        <i class="fas fa-id-badge mr-1"></i> Merchant ID: <span id="merchantId">0</span>
                                    </span>
                                    <span class="bg-green-100 text-green-800 text-xs font-medium px-2.5 py-0.5 rounded-full">
                                        <i class="fas fa-calendar-alt mr-1"></i> Joined: <span id="merchantJoined">2024-01-01</span>
                                    </span>
                                    <button onclick="searchUserById($('#merchantId').text())" 
                                            class="ml-3 text-blue-600 hover:text-blue-800 text-sm">
                                        <i class="fas fa-external-link-alt mr-1"></i> View Details
                                    </button>
                                </div>
                            </div>
                            <div class="text-right">
                                <div class="bg-gradient-to-r from-blue-500 to-purple-600 text-white p-4 rounded-lg shadow">
                                    <p class="text-sm opacity-90">Current Balance</p>
                                    <p class="text-3xl font-bold mt-1"><span id="merchantBalance">0.00</span> <span class="text-lg">Coins</span></p>
                                </div>
                            </div>
                        </div>

                        <!-- Action Buttons -->
                        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4 mb-6">
                            <button onclick="openAddCoinsModal()" class="bg-blue-600 hover:bg-blue-700 text-white font-medium py-3 px-4 rounded-lg transition duration-200 flex items-center justify-center text-sm text-center">
                                <i class="fas fa-plus-circle mr-2"></i> Add Coins to Merchant
                            </button>
                            <button onclick="openRefundCoinsModal()" class="bg-red-600 hover:bg-red-700 text-white font-medium py-3 px-4 rounded-lg transition duration-200 flex items-center justify-center text-sm text-center">
                                <i class="fas fa-undo mr-2"></i> Refund Coins from Merchant
                            </button>
                            <button onclick="openSendCoinsModal()" class="bg-green-600 hover:bg-green-700 text-white font-medium py-3 px-4 rounded-lg transition duration-200 flex items-center justify-center text-sm text-center">
                                <i class="fas fa-share-alt mr-2"></i> Merchant to User Transfer
                            </button>
                            <button onclick="loadMerchantTransactions()" class="bg-purple-600 hover:bg-purple-700 text-white font-medium py-3 px-4 rounded-lg transition duration-200 flex items-center justify-center text-sm text-center">
                                <i class="fas fa-history mr-2"></i> View Transaction History
                            </button>
                        </div>

                        <!-- Users List Section -->
                        <div>
                            <div class="flex justify-between items-center mb-4">
                                <h3 class="text-lg font-bold text-gray-800">Users Receiving Coins</h3>
                                <span class="bg-gray-100 text-gray-800 text-sm font-medium px-3 py-1 rounded-full">
                                    Total Users: <span id="totalUsers">0</span>
                                </span>
                            </div>
                            
                            <div class="overflow-x-auto">
                                <table class="min-w-full bg-white border border-gray-200 rounded-lg">
                                    <thead class="bg-gray-50">
                                        <tr>
                                            <th class="py-3 px-4 border-b text-left text-sm font-semibold text-gray-700">User Details</th>
                                            <th class="py-3 px-4 border-b text-left text-sm font-semibold text-gray-700">Coins Received</th>
                                            <th class="py-3 px-4 border-b text-left text-sm font-semibold text-gray-700">Last Transaction</th>
                                            <th class="py-3 px-4 border-b text-left text-sm font-semibold text-gray-700">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody id="usersList">
                                        <!-- Users will be loaded here -->
                                        <tr>
                                            <td colspan="5" class="py-8 text-center text-gray-500">
                                                <i class="fas fa-user-friends text-3xl mb-2"></i>
                                                <p>Select a merchant to view users</p>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Empty State -->
                    <div id="emptyState" class="text-center py-12">
                        <div class="inline-block p-4 bg-blue-50 rounded-full mb-4">
                            <i class="fas fa-store text-4xl text-blue-500"></i>
                        </div>
                        <h3 class="text-xl font-bold text-gray-700 mb-2">Select a Merchant</h3>
                        <p class="text-gray-500 max-w-md mx-auto">Click on any merchant from the list to view their details, balance, and users who received coins.</p>
                    </div>
                </div>

                <!-- Transaction History -->
                <div class="bg-white rounded-lg shadow-lg p-6">
                    <div class="flex justify-between items-center mb-4">
                        <h3 class="text-xl font-bold text-gray-800">Transaction History</h3>
                        <button onclick="searchTransactionUsers()" class="text-sm text-blue-600 hover:text-blue-800">
                            <i class="fas fa-search mr-1"></i> Search Users in Transactions
                        </button>
                    </div>
                    <div id="transactionHistory">
                        <!-- Transactions will be loaded here -->
                        <div class="text-center py-8 text-gray-500">
                            <i class="fas fa-exchange-alt text-3xl mb-2"></i>
                            <p>No transaction history available</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modals -->
    <!-- Add Coins to Merchant Modal -->
    <div id="addCoinsModal" class="fixed inset-0 bg-black bg-opacity-50 hidden items-center justify-center z-50 p-4">
        <div class="bg-white rounded-lg shadow-xl w-full max-w-md">
            <div class="flex justify-between items-center border-b p-6">
                <h3 class="text-xl font-bold text-gray-800">Add Coins to Merchant</h3>
                <button onclick="closeAddCoinsModal()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times text-2xl"></i>
                </button>
            </div>
            
            <div class="p-6">
                <form id="addCoinsForm">
                    <input type="hidden" id="modalMerchantId">
                    
                    <div class="mb-4">
                        <label class="block text-sm font-medium text-gray-700 mb-2">Admin ID</label>
                        <input type="number" id="adminId" required 
                               class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    
                    <div class="mb-4">
                        <label class="block text-sm font-medium text-gray-700 mb-2">Amount</label>
                        <div class="relative">
                            <input type="number" id="addAmount" step="0.01" min="0.01" required 
                                   class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 pl-10">
                            <span class="absolute left-3 top-2.5 text-gray-500">₹</span>
                        </div>
                    </div>
                    
                    <div class="flex justify-end space-x-3 mt-8">
                        <button type="button" onclick="closeAddCoinsModal()" 
                                class="px-4 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50">
                            Cancel
                        </button>
                        <button type="submit" 
                                class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                            Add Coins
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Refund Coins from Merchant Modal -->
    <div id="refundCoinsModal" class="fixed inset-0 bg-black bg-opacity-50 hidden items-center justify-center z-50 p-4">
        <div class="bg-white rounded-lg shadow-xl w-full max-w-md">
            <div class="flex justify-between items-center border-b p-6">
                <h3 class="text-xl font-bold text-gray-800">Refund Coins from Merchant</h3>
                <button onclick="closeRefundCoinsModal()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times text-2xl"></i>
                </button>
            </div>
            
            <div class="p-6">
                <form id="refundCoinsForm">
                    
                    <div class="mb-4">
                        <label class="block text-sm font-medium text-gray-700 mb-2">Admin ID</label>
                        <input type="number" id="refundAdminId" required 
                               class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    
                    <div class="mb-4">
                        <label class="block text-sm font-medium text-gray-700 mb-2">Amount to Refund</label>
                        <div class="relative">
                            <input type="number" id="refundAmount" step="0.01" min="0.01" required 
                                   class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 pl-10">
                            <span class="absolute left-3 top-2.5 text-gray-500">₹</span>
                        </div>
                    </div>
                    
                    <div class="flex justify-end space-x-3 mt-8">
                        <button type="button" onclick="closeRefundCoinsModal()" 
                                class="px-4 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50">
                            Cancel
                        </button>
                        <button type="submit" 
                                class="px-4 py-2 bg-red-600 text-white rounded-lg hover:bg-red-700">
                            Refund Coins
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <!-- Send Coins to User Modal -->
    <div id="sendCoinsModal" class="fixed inset-0 bg-black bg-opacity-50 hidden items-center justify-center z-50 p-4">
        <div class="bg-white rounded-lg shadow-xl w-full max-w-md">
            <div class="flex justify-between items-center border-b p-6">
                <h3 class="text-xl font-bold text-gray-800">Send Coins to User</h3>
                <button onclick="closeSendCoinsModal()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times text-2xl"></i>
                </button>
            </div>
            
            <div class="p-6">
                <form id="sendCoinsForm">
                    <input type="hidden" id="sendMerchantId">
                    
                    <div class="mb-4">
                        <label class="block text-sm font-medium text-gray-700 mb-2">User ID</label>
                        <div class="flex">
                            <input type="number" id="userId" required 
                                   class="w-full px-4 py-2 border border-gray-300 rounded-l-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                            <button type="button" onclick="searchUserById($('#userId').val())" 
                                    class="bg-blue-600 text-white px-4 rounded-r-lg hover:bg-blue-700">
                                <i class="fas fa-search"></i>
                            </button>
                        </div>
                    </div>
                    
                    <div class="mb-4">
                        <label class="block text-sm font-medium text-gray-700 mb-2">Amount</label>
                        <div class="relative">
                            <input type="number" id="sendAmount" step="0.01" min="0.01" required 
                                   class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 pl-10">
                            <span class="absolute left-3 top-2.5 text-gray-500">₹</span>
                        </div>
                        <p class="text-xs text-gray-500 mt-1">Merchant Available Balance: <span id="merchantAvailableBalance" class="font-semibold">0.00</span></p>
                    </div>
                    
                    <div class="mb-4">
                        <label class="block text-sm font-medium text-gray-700 mb-2">Room ID (Optional)</label>
                        <input type="number" id="roomId" 
                               class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    
                    <div class="mb-4">
                        <label class="block text-sm font-medium text-gray-700 mb-2">Seat Number (Optional)</label>
                        <input type="number" id="seatNumber" 
                               class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    
                    <div class="flex justify-end space-x-3 mt-8">
                        <button type="button" onclick="closeSendCoinsModal()" 
                                class="px-4 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50">
                            Cancel
                        </button>
                        <button type="submit" 
                                class="px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700">
                            Send Coins
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- User Details Modal -->
    <div id="userDetailsModal" class="fixed inset-0 bg-black bg-opacity-50 hidden items-center justify-center z-50 p-4">
        <div class="bg-white rounded-lg shadow-xl w-full max-w-4xl max-h-[90vh] overflow-y-auto">
            <div class="flex justify-between items-center border-b p-6">
                <h3 class="text-xl font-bold text-gray-800">User Details</h3>
                <button onclick="closeUserDetailsModal()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times text-2xl"></i>
                </button>
            </div>
            
            <div class="p-6">
                <div id="userDetailsContent">
                    <!-- User details will be loaded here -->
                    <div class="text-center py-8">
                        <i class="fas fa-spinner fa-spin text-2xl text-blue-500"></i>
                        <p class="mt-2 text-gray-500">Loading user details...</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- JavaScript -->
    <script>
        let currentMerchantId = null;
        let currentMerchantBalance = 0;
        let userDetailsCache = {}; // Cache for user details

        // Load all merchants on page load
        $(document).ready(function() {
            loadAllMerchants();
            loadStats();
            
            // Enable Enter key for user search
            $('#globalUserSearch').keypress(function(e) {
                if (e.which === 13) {
                    searchUserById();
                }
            });
            
            // Enable search for merchants
            $('#searchMerchant').on('input', function() {
                const searchTerm = $(this).val().toLowerCase();
                $('.merchant-item').each(function() {
                    const merchantText = $(this).text().toLowerCase();
                    $(this).toggle(merchantText.includes(searchTerm));
                });
            });
        });

        // Search user by ID
        function searchUserById(userId = null) {
            const userInput = userId || $('#globalUserSearch').val();
            
            if (!userInput) {
                alert('Please enter a User ID');
                return;
            }
            
            openUserDetailsModal(userInput);
        }

        // Search users in transaction history
        function searchTransactionUsers() {
            const userId = prompt('Enter User ID to search in transactions:');
            if (userId) {
                searchUserById(userId);
            }
        }

        // Open user details modal
        function openUserDetailsModal(userId) {
            $('#userDetailsModal').removeClass('hidden').addClass('flex');
            loadUserDetails(userId);
        }

        // Close user details modal
        function closeUserDetailsModal() {
            $('#userDetailsModal').removeClass('flex').addClass('hidden');
            $('#userDetailsContent').html(`
                <div class="text-center py-8">
                    <i class="fas fa-spinner fa-spin text-2xl text-blue-500"></i>
                    <p class="mt-2 text-gray-500">Loading user details...</p>
                </div>
            `);
        }

        // Load user details from API
        function loadUserDetails(userId) {
            // Check cache first
            if (userDetailsCache[userId]) {
                displayUserDetails(userDetailsCache[userId]);
                return;
            }

            $.ajax({
                url: 'https://swanstarvoice.online/get_user_details.php',
                method: 'GET',
                data: { user_id: userId },
                dataType: 'json',
                success: function(response) {
                    if (response.status === 'success') {
                        // Cache the user details
                        userDetailsCache[userId] = response.user;
                        displayUserDetails(response.user);
                    } else {
                        $('#userDetailsContent').html(`
                            <div class="text-center py-8 text-red-500">
                                <i class="fas fa-exclamation-triangle text-3xl mb-2"></i>
                                <p class="text-lg font-bold">User Not Found</p>
                                <p class="text-gray-500">User ID: ${userId} does not exist</p>
                            </div>
                        `);
                    }
                },
                error: function() {
                    $('#userDetailsContent').html(`
                        <div class="text-center py-8 text-red-500">
                            <i class="fas fa-exclamation-triangle text-3xl mb-2"></i>
                            <p>Failed to load user details</p>
                        </div>
                    `);
                }
            });
        }

        // Function to get user details (with caching)
        function getUserDetails(userId) {
            return new Promise((resolve, reject) => {
                // Check cache first
                if (userDetailsCache[userId]) {
                    resolve(userDetailsCache[userId]);
                    return;
                }

                $.ajax({
                    url: 'https://swanstarvoice.online/get_user_details.php',
                    method: 'GET',
                    data: { user_id: userId },
                    dataType: 'json',
                    success: function(response) {
                        if (response.status === 'success') {
                            userDetailsCache[userId] = response.user;
                            resolve(response.user);
                        } else {
                            reject(new Error('User not found'));
                        }
                    },
                    error: function() {
                        reject(new Error('Failed to load user details'));
                    }
                });
            });
        }

        // Display user details
        function displayUserDetails(user) {
            const profileImage = user.profile_url ? 
                `<img src="https://swanstarvoice.online/${user.profile_url}" alt="Profile" class="w-32 h-32 rounded-full border-4 border-white shadow-lg" onerror="this.src='https://via.placeholder.com/150'">` :
                `<div class="w-32 h-32 rounded-full border-4 border-white shadow-lg bg-gradient-to-r from-blue-500 to-purple-600 flex items-center justify-center">
                    <span class="text-4xl text-white font-bold">${user.username ? user.username.charAt(0).toUpperCase() : 'U'}</span>
                </div>`;
            
            const html = `
                <div class="space-y-6">
                    <!-- Profile Header -->
                    <div class="flex flex-col md:flex-row items-center md:items-start gap-6">
                        <div class="flex-shrink-0">
                            ${profileImage}
                        </div>
                        <div class="flex-1 text-center md:text-left">
                            <h2 class="text-2xl font-bold text-gray-800">${user.username || 'Unknown User'}</h2>
                            <div class="flex flex-wrap gap-2 mt-2">
                                <span class="bg-blue-100 text-blue-800 text-xs font-medium px-2.5 py-0.5 rounded-full">
                                    <i class="fas fa-id-card mr-1"></i> ID: ${user.id}
                                </span>
                                <span class="bg-green-100 text-green-800 text-xs font-medium px-2.5 py-0.5 rounded-full">
                                    <i class="fas fa-user-tag mr-1"></i> Unique ID: ${user.unique_user_id || 'N/A'}
                                </span>
                                ${user.merchant == 1 ? 
                                    '<span class="bg-purple-100 text-purple-800 text-xs font-medium px-2.5 py-0.5 rounded-full"><i class="fas fa-store mr-1"></i> Merchant</span>' : 
                                    ''}
                                ${user.is_cp == 1 ? 
                                    '<span class="bg-yellow-100 text-yellow-800 text-xs font-medium px-2.5 py-0.5 rounded-full"><i class="fas fa-crown mr-1"></i> Content Partner</span>' : 
                                    ''}
                            </div>
                            <p class="text-gray-600 mt-3">${user.email || 'No email provided'}</p>
                        </div>
                    </div>

                    <!-- Stats Cards -->
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div class="bg-gradient-to-r from-yellow-400 to-yellow-500 text-white p-4 rounded-lg shadow">
                            <div class="flex items-center">
                                <div class="mr-4">
                                    <i class="fas fa-coins text-2xl"></i>
                                </div>
                                <div>
                                    <p class="text-sm opacity-90">Gold Coins</p>
                                    <p class="text-2xl font-bold">${parseFloat(user.gold_coins || 0).toFixed(2)}</p>
                                </div>
                            </div>
                        </div>
                        
                        <div class="bg-gradient-to-r from-blue-400 to-blue-500 text-white p-4 rounded-lg shadow">
                            <div class="flex items-center">
                                <div class="mr-4">
                                    <i class="fas fa-gem text-2xl"></i>
                                </div>
                                <div>
                                    <p class="text-sm opacity-90">Diamond Coins</p>
                                    <p class="text-2xl font-bold">${parseFloat(user.diamond_coins || 0).toFixed(2)}</p>
                                </div>
                            </div>
                        </div>
                        
                        <div class="bg-gradient-to-r from-green-400 to-green-500 text-white p-4 rounded-lg shadow">
                            <div class="flex items-center">
                                <div class="mr-4">
                                    <i class="fas fa-level-up-alt text-2xl"></i>
                                </div>
                                <div>
                                    <p class="text-sm opacity-90">VIP Level</p>
                                    <p class="text-2xl font-bold">${user.vip_level || 0}</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Merchant Coins (if merchant) -->
                    ${user.merchant == 1 ? `
                        <div class="bg-gradient-to-r from-purple-500 to-pink-500 text-white p-4 rounded-lg shadow">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center">
                                    <div class="mr-4">
                                        <i class="fas fa-store text-2xl"></i>
                                    </div>
                                    <div>
                                        <p class="text-sm opacity-90">Merchant Coins</p>
                                        <p class="text-2xl font-bold">${parseFloat(user.merchant_coins || 0).toFixed(2)}</p>
                                    </div>
                                </div>
                                <button onclick="selectMerchant(${user.id}, '${user.username || 'Unknown'}', ${user.merchant_coins || 0}, '${user.created_at || ''}')" 
                                        class="bg-white text-purple-600 px-4 py-2 rounded-lg font-semibold hover:bg-gray-100">
                                    <i class="fas fa-external-link-alt mr-1"></i> View as Merchant
                                </button>
                            </div>
                        </div>
                    ` : ''}

                    <!-- User Details Grid -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div class="bg-gray-50 p-4 rounded-lg">
                            <h4 class="font-bold text-gray-700 mb-3 flex items-center">
                                <i class="fas fa-info-circle mr-2 text-blue-500"></i> Basic Information
                            </h4>
                            <div class="space-y-2">
                                <div class="flex justify-between">
                                    <span class="text-gray-600">Name:</span>
                                    <span class="font-semibold">${user.name || 'N/A'}</span>
                                </div>
                                <div class="flex justify-between">
                                    <span class="text-gray-600">Phone:</span>
                                    <span class="font-semibold">${user.phone || 'N/A'}</span>
                                </div>
                                <div class="flex justify-between">
                                    <span class="text-gray-600">Gender:</span>
                                    <span class="font-semibold">${user.gender || 'N/A'}</span>
                                </div>
                                <div class="flex justify-between">
                                    <span class="text-gray-600">Date of Birth:</span>
                                    <span class="font-semibold">${user.dob || 'N/A'}</span>
                                </div>
                                <div class="flex justify-between">
                                    <span class="text-gray-600">Country:</span>
                                    <span class="font-semibold">${user.country || 'N/A'}</span>
                                </div>
                            </div>
                        </div>

                        <div class="bg-gray-50 p-4 rounded-lg">
                            <h4 class="font-bold text-gray-700 mb-3 flex items-center">
                                <i class="fas fa-qrcode mr-2 text-green-500"></i> Referral & Codes
                            </h4>
                            <div class="space-y-2">
                                <div class="flex justify-between">
                                    <span class="text-gray-600">My Referral Code:</span>
                                    <span class="font-semibold">${user.my_referral_code || 'N/A'}</span>
                                </div>
                                <div class="flex justify-between">
                                    <span class="text-gray-600">Used Referral Code:</span>
                                    <span class="font-semibold">${user.user_referral_code || 'N/A'}</span>
                                </div>
                                <div class="flex justify-between">
                                    <span class="text-gray-600">Total Referrals:</span>
                                    <span class="font-semibold">${user.total_referrals || 0}</span>
                                </div>
                                <div class="flex justify-between">
                                    <span class="text-gray-600">Google ID:</span>
                                    <span class="font-semibold text-sm">${user.google_id || 'N/A'}</span>
                                </div>
                                <div class="flex justify-between">
                                    <span class="text-gray-600">API Token:</span>
                                    <span class="font-semibold text-sm truncate max-w-[200px]">${user.api_token || 'N/A'}</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Additional Information -->
                    <div class="bg-gray-50 p-4 rounded-lg">
                        <h4 class="font-bold text-gray-700 mb-3 flex items-center">
                            <i class="fas fa-calendar-alt mr-2 text-purple-500"></i> Account Information
                        </h4>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <div>
                                <p class="text-sm text-gray-600">Account Created</p>
                                <p class="font-semibold">${formatDateTime(user.created_at)}</p>
                            </div>
                            <div>
                                <p class="text-sm text-gray-600">Last Updated</p>
                                <p class="font-semibold">${formatDateTime(user.updated_at)}</p>
                            </div>
                            ${user.is_cp == 1 ? `
                                <div>
                                    <p class="text-sm text-gray-600">CP Since</p>
                                    <p class="font-semibold">${formatDateTime(user.cp_since)}</p>
                                </div>
                                <div>
                                    <p class="text-sm text-gray-600">CP Maker</p>
                                    <p class="font-semibold">${user.cp_maker || 'N/A'}</p>
                                </div>
                            ` : ''}
                        </div>
                    </div>

                    <!-- Quick Actions -->
                    <div class="flex justify-center space-x-4 pt-4">
                        <button onclick="closeUserDetailsModal()" 
                                class="px-4 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50">
                            Close
                        </button>
                        <button onclick="useUserIdForTransaction(${user.id})" 
                                class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                            <i class="fas fa-exchange-alt mr-1"></i> Use for Transaction
                        </button>
                        ${user.merchant == 1 ? `
                            <button onclick="selectMerchant(${user.id}, '${user.username}', ${user.merchant_coins || 0}, '${user.created_at || ''}')" 
                                    class="px-4 py-2 bg-purple-600 text-white rounded-lg hover:bg-purple-700">
                                <i class="fas fa-store mr-1"></i> Open as Merchant
                            </button>
                        ` : ''}
                    </div>
                </div>
            `;
            
            $('#userDetailsContent').html(html);
        }

        // Use user ID for transaction
        function useUserIdForTransaction(userId) {
            closeUserDetailsModal();
            $('#userId').val(userId);
            openSendCoinsModal();
        }

        // Load all merchants with full user details
        async function loadAllMerchants() {
            try {
                const response = await $.ajax({
                    url: 'https://swanstarvoice.online/get_merchants.php',
                    method: 'GET',
                    dataType: 'json'
                });

                if (response.status === 'success') {
                    await displayMerchantsWithDetails(response.merchants);
                    if (response.stats) {
                        updateStats(response.stats);
                    }
                }
            } catch (error) {
                $('#merchantsList').html(`
                    <div class="text-center py-8 text-red-500">
                        <i class="fas fa-exclamation-triangle text-3xl mb-2"></i>
                        <p>Failed to load merchants</p>
                        <p class="text-sm">Error: ${error.message || 'Unknown error'}</p>
                    </div>
                `);
            }
        }

        // Display merchants with full details
        async function displayMerchantsWithDetails(merchants) {
            if (!merchants || merchants.length === 0) {
                $('#merchantsList').html(`
                    <div class="text-center py-8 text-gray-500">
                        <i class="fas fa-store-slash text-3xl mb-2"></i>
                        <p>No merchants found</p>
                    </div>
                `);
                return;
            }

            let html = '';
            for (const merchant of merchants) {
                try {
                    // Load user details for each merchant
                    const userDetails = await getUserDetails(merchant.id).catch(() => null);
                    
                    const profileImage = userDetails && userDetails.profile_url ? 
                        `<img src="https://swanstarvoice.online/${userDetails.profile_url}" alt="Profile" class="w-10 h-10 rounded-full object-cover border-2 border-white" onerror="this.src='https://via.placeholder.com/40'">` :
                        `<div class="w-10 h-10 rounded-full bg-gradient-to-r from-blue-500 to-purple-600 flex items-center justify-center text-white font-bold border-2 border-white">
                            ${userDetails ? (userDetails.username || '').charAt(0).toUpperCase() : 'M'}
                        </div>`;
                    
                    html += `
                        <div class="merchant-item bg-white border border-gray-200 rounded-lg p-4 mb-3 cursor-pointer hover:bg-blue-50 hover:border-blue-300 transition duration-200"
                             onclick="selectMerchant(${merchant.id}, '${merchant.username || 'Unknown'}', ${merchant.merchant_coins || 0}, '${merchant.created_at || ''}')">
                            <div class="flex items-center">
                                <div class="flex-shrink-0 mr-4">
                                    ${profileImage}
                                </div>
                                <div class="flex-1 min-w-0">
                                    <div class="flex justify-between items-start">
                                        <div>
                                            <h4 class="font-bold text-gray-800 truncate">${merchant.username || 'Unknown Merchant'}</h4>
                                            <div class="flex flex-wrap items-center gap-2 mt-1">
                                                <span class="text-xs text-gray-600">
                                                    <i class="fas fa-id-badge mr-1"></i> ID: ${merchant.id}
                                                </span>
                                                <span class="text-xs text-blue-600">
                                                    <i class="fas fa-envelope mr-1"></i> ${userDetails ? (userDetails.email || 'N/A') : 'N/A'}
                                                </span>
                                                ${userDetails && userDetails.phone ? `
                                                    <span class="text-xs text-green-600">
                                                        <i class="fas fa-phone mr-1"></i> ${userDetails.phone}
                                                    </span>
                                                ` : ''}
                                            </div>
                                        </div>
                                        <div class="text-right">
                                            <div class="text-xs text-gray-500 mb-1">${formatDate(merchant.created_at)}</div>
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">
                                                <i class="fas fa-coins mr-1"></i> ${parseFloat(merchant.merchant_coins || 0).toFixed(2)}
                                            </span>
                                        </div>
                                    </div>
                                    <div class="mt-2">
                                        ${userDetails && userDetails.name ? `
                                            <span class="text-xs text-gray-600 mr-3">
                                                <i class="fas fa-user mr-1"></i> ${userDetails.name}
                                            </span>
                                        ` : ''}
                                        ${userDetails && userDetails.country ? `
                                            <span class="text-xs text-gray-600">
                                                <i class="fas fa-globe mr-1"></i> ${userDetails.country}
                                            </span>
                                        ` : ''}
                                    </div>
                                </div>
                            </div>
                            <div class="flex justify-end mt-3">
                                <button onclick="event.stopPropagation(); searchUserById(${merchant.id})" 
                                        class="text-xs text-blue-600 hover:text-blue-800">
                                    <i class="fas fa-external-link-alt mr-1"></i> View Full Details
                                </button>
                            </div>
                        </div>
                    `;
                } catch (error) {
                    // If user details fail to load, show basic merchant info
                    html += `
                        <div class="merchant-item bg-white border border-gray-200 rounded-lg p-4 mb-3 cursor-pointer hover:bg-blue-50 hover:border-blue-300 transition duration-200"
                             onclick="selectMerchant(${merchant.id}, '${merchant.username || 'Unknown'}', ${merchant.merchant_coins || 0}, '${merchant.created_at || ''}')">
                            <div class="flex justify-between items-center">
                                <div>
                                    <h4 class="font-bold text-gray-800">${merchant.username || 'Unknown Merchant'}</h4>
                                    <div class="flex items-center mt-1">
                                        <span class="text-sm text-gray-600 mr-3">
                                            <i class="fas fa-id-badge mr-1"></i> ID: ${merchant.id}
                                        </span>
                                        <span class="text-sm text-green-600 font-semibold">
                                            <i class="fas fa-coins mr-1"></i> ${parseFloat(merchant.merchant_coins || 0).toFixed(2)}
                                        </span>
                                    </div>
                                </div>
                                <div class="text-right">
                                    <div class="text-xs text-gray-500">${formatDate(merchant.created_at)}</div>
                                    <button onclick="event.stopPropagation(); searchUserById(${merchant.id})" 
                                            class="mt-1 text-xs text-blue-600 hover:text-blue-800">
                                        <i class="fas fa-external-link-alt mr-1"></i> Details
                                    </button>
                                </div>
                            </div>
                        </div>
                    `;
                }
            }
            $('#merchantsList').html(html);
        }

        // Select a merchant
        function selectMerchant(id, username, balance, joinedDate) {
            currentMerchantId = id;
            currentMerchantBalance = parseFloat(balance || 0);
            
            // Update UI
            $('#merchantId').text(id);
            $('#merchantName').text(username);
            $('#merchantBalance').text(currentMerchantBalance.toFixed(2));
            $('#merchantJoined').text(formatDate(joinedDate));
            
            // Show merchant details, hide empty state
            $('#merchantDetails').removeClass('hidden');
            $('#emptyState').addClass('hidden');
            
            // Load merchant's users and transactions
            loadMerchantUsers(id);
            loadMerchantTransactions();
            
            // Update modal values
            $('#modalMerchantId').val(id);
            $('#sendMerchantId').val(id);
            $('#merchantAvailableBalance').text(currentMerchantBalance.toFixed(2));
            
            // Highlight selected merchant
            $('.merchant-item').removeClass('border-blue-500 bg-blue-100');
            $(`.merchant-item:contains('ID: ${id}')`).addClass('border-blue-500 bg-blue-100');
            
            // Close user modal if open
            closeUserDetailsModal();
        }

        // Load merchant's users with full details
        async function loadMerchantUsers(merchantId) {
            try {
                const response = await $.ajax({
                    url: 'get_merchant_users.php',
                    method: 'GET',
                    data: { merchant_id: merchantId },
                    dataType: 'json'
                });

                if (response.users && response.users.length > 0) {
                    await displayUsersWithDetails(response.users);
                } else {
                    $('#usersList').html(`
                        <tr>
                            <td colspan="5" class="py-8 text-center text-gray-500">
                                <i class="fas fa-user-times text-2xl mb-2"></i>
                                <p>No users received coins from this merchant</p>
                            </td>
                        </tr>
                    `);
                }
                $('#totalUsers').text(response.total || 0);
            } catch (error) {
                console.error('Error loading users:', error);
                $('#usersList').html(`
                    <tr>
                        <td colspan="5" class="py-8 text-center text-red-500">
                            <i class="fas fa-exclamation-triangle text-2xl mb-2"></i>
                            <p>Failed to load users</p>
                        </td>
                    </tr>
                `);
            }
        }

        // Display users with full details
        async function displayUsersWithDetails(users) {
            if (!users || users.length === 0) return;
            
            let html = '';
            
            // Process users in batches to avoid too many simultaneous requests
            const batchSize = 5;
            for (let i = 0; i < users.length; i += batchSize) {
                const batch = users.slice(i, i + batchSize);
                const batchPromises = batch.map(async (user) => {
                    try {
                        const userDetails = await getUserDetails(user.user_id).catch(() => null);
                        
                        const profileImage = userDetails && userDetails.profile_url ? 
                            `<img src="https://swanstarvoice.online/${userDetails.profile_url}" alt="Profile" class="w-10 h-10 rounded-full object-cover" onerror="this.src='https://via.placeholder.com/40'">` :
                            `<div class="w-10 h-10 rounded-full bg-gradient-to-r from-blue-400 to-blue-600 flex items-center justify-center text-white font-bold">
                                ${userDetails ? (userDetails.username || '').charAt(0).toUpperCase() : 'U'}
                            </div>`;
                        
                        return `
                            <tr class="hover:bg-gray-50">
                                <td class="py-3 px-4 border-b">
                                    <div class="flex items-center">
                                        <div class="flex-shrink-0 mr-3">
                                            ${profileImage}
                                        </div>
                                        <div>
                                            <div class="font-medium text-gray-900">${userDetails ? userDetails.username : `User ${user.user_id}`}</div>
                                            <div class="text-sm text-gray-500">
                                                <div class="flex flex-wrap gap-2 mt-1">
                                                    <span class="flex items-center">
                                                        <i class="fas fa-id-card text-xs mr-1"></i> ${user.user_id}
                                                    </span>
                                                    <span class="flex items-center">
                                                        <i class="fas fa-envelope text-xs mr-1"></i> ${userDetails ? (userDetails.email || 'N/A') : 'N/A'}
                                                    </span>
                                                    ${userDetails && userDetails.phone ? `
                                                        <span class="flex items-center">
                                                            <i class="fas fa-phone text-xs mr-1"></i> ${userDetails.phone}
                                                        </span>
                                                    ` : ''}
                                                </div>
                                                ${userDetails && userDetails.name ? `
                                                    <div class="mt-1">
                                                        <i class="fas fa-user text-xs mr-1"></i> ${userDetails.name}
                                                    </div>
                                                ` : ''}
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td class="py-3 px-4 border-b">
                                    <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-bold bg-green-100 text-green-800">
                                        <i class="fas fa-coins mr-1"></i> ${parseFloat(user.total_received || 0).toFixed(2)}
                                    </span>
                                </td>
                                <td class="py-3 px-4 border-b">
                                    <div class="text-sm text-gray-900">${formatDate(user.last_transaction)}</div>
                                    <div class="text-xs text-gray-500">${formatDateTime(user.last_transaction)}</div>
                                </td>
                                <td class="py-3 px-4 border-b">
                                    <div class="flex space-x-2">
                                        <button onclick="event.stopPropagation(); searchUserById(${user.user_id})" 
                                                class="text-blue-600 hover:text-blue-800 px-3 py-1 rounded-md hover:bg-blue-50 transition duration-150">
                                            <i class="fas fa-info-circle mr-1"></i> Details
                                        </button>
                                        <button onclick="useUserIdForTransaction(${user.user_id})" 
                                                class="text-green-600 hover:text-green-800 px-3 py-1 rounded-md hover:bg-green-50 transition duration-150">
                                            <i class="fas fa-exchange-alt mr-1"></i> Send Coins
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        `;
                    } catch (error) {
                        // If user details fail to load, show basic info
                        return `
                            <tr class="hover:bg-gray-50">
                                <td class="py-3 px-4 border-b">
                                    <div class="flex items-center">
                                        <div class="w-10 h-10 rounded-full bg-gray-200 flex items-center justify-center mr-3">
                                            <i class="fas fa-user text-gray-500"></i>
                                        </div>
                                        <div>
                                            <div class="font-medium text-gray-900">User ${user.user_id}</div>
                                            <div class="text-sm text-gray-500">
                                                <i class="fas fa-id-card text-xs mr-1"></i> ${user.user_id}
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td class="py-3 px-4 border-b">
                                    <span class="font-bold text-green-600">${parseFloat(user.total_received || 0).toFixed(2)}</span>
                                </td>
                                <td class="py-3 px-4 border-b">${formatDate(user.last_transaction)}</td>
                                <td class="py-3 px-4 border-b">
                                    <div class="flex space-x-2">
                                        <button onclick="event.stopPropagation(); searchUserById(${user.user_id})" 
                                                class="text-blue-600 hover:text-blue-800">
                                            <i class="fas fa-info-circle"></i> Details
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        `;
                    }
                });

                const batchResults = await Promise.all(batchPromises);
                html += batchResults.join('');
            }
            
            $('#usersList').html(html);
        }

        // Load transaction history with full user details
        async function loadMerchantTransactions() {
            if (!currentMerchantId) return;
            
            try {
                const response = await $.ajax({
                    url: 'https://swanstarvoice.online/get_transactions.php',
                    method: 'GET',
                    data: { merchant_id: currentMerchantId, limit: 15 },
                    dataType: 'json'
                });

                if (response.transactions && response.transactions.length > 0) {
                    await displayTransactionsWithDetails(response.transactions);
                } else {
                    $('#transactionHistory').html(`
                        <div class="text-center py-8 text-gray-500">
                            <i class="fas fa-exchange-alt text-3xl mb-2"></i>
                            <p>No transactions found</p>
                        </div>
                    `);
                }
            } catch (error) {
                console.error('Error loading transactions:', error);
                $('#transactionHistory').html(`
                    <div class="text-center py-8 text-red-500">
                        <i class="fas fa-exclamation-triangle text-3xl mb-2"></i>
                        <p>Failed to load transactions</p>
                        <p class="text-sm">${error.message || 'Check network connection'}</p>
                    </div>
                `);
            }
        }

        // Display transactions with full user details
        async function displayTransactionsWithDetails(transactions) {
            if (!transactions || transactions.length === 0) return;
            
            let html = '<div class="space-y-4">';
            
            // Process transactions in batches
            const batchSize = 5;
            for (let i = 0; i < transactions.length; i += batchSize) {
                const batch = transactions.slice(i, i + batchSize);
                const batchPromises = batch.map(async (transaction) => {
                    try {
                        // Get sender and receiver details
                        const [senderDetails, receiverDetails] = await Promise.all([
                            getUserDetails(transaction.sender_id).catch(() => null),
                            getUserDetails(transaction.receiver_id).catch(() => null)
                        ]);

                        // Transaction type detection
                        let transactionType = 'other';
                        let typeClass = 'bg-gray-100 text-gray-800';
                        let icon = 'fa-exchange-alt';
                        let amountColor = 'text-gray-600';
                        let amountSign = '';
                        
                        if (transaction.sender_id == currentMerchantId && transaction.receiver_id != currentMerchantId) {
                            transactionType = 'merchant_to_user';
                            typeClass = 'bg-green-100 text-green-800';
                            icon = 'fa-arrow-up';
                            amountColor = 'text-red-600';
                            amountSign = '-';
                        } else if (transaction.receiver_id == currentMerchantId && transaction.sender_id != currentMerchantId) {
                            transactionType = 'admin_to_merchant';
                            typeClass = 'bg-blue-100 text-blue-800';
                            icon = 'fa-arrow-down';
                            amountColor = 'text-green-600';
                            amountSign = '+';
                        } else if (transaction.sender_id == currentMerchantId && transaction.receiver_id != currentMerchantId && transaction.transaction_type === 'admin_refund_merchant') {
                            transactionType = 'refund_to_admin';
                            typeClass = 'bg-red-100 text-red-800';
                            icon = 'fa-undo';
                            amountColor = 'text-red-600';
                            amountSign = '-';
                        } else if (transaction.sender_id == transaction.receiver_id) {
                            transactionType = 'self_transfer';
                            typeClass = 'bg-purple-100 text-purple-800';
                            icon = 'fa-sync';
                            amountColor = 'text-purple-600';
                            amountSign = '↻';
                        }
                        
                        return `
                            <div class="border border-gray-200 rounded-lg p-4 hover:bg-gray-50 transition duration-150">
                                <div class="flex flex-col md:flex-row md:items-center justify-between">
                                    <div class="flex-1">
                                        <span class="${typeClass} text-xs font-medium px-2.5 py-0.5 rounded-full mb-2 inline-block">
                                            <i class="fas ${icon} mr-1"></i> ${transactionType.replace(/_/g, ' ').toUpperCase()}
                                        </span>
                                        
                                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mt-3">
                                            <!-- Sender Details -->
                                            <div class="bg-gray-50 p-3 rounded-lg">
                                                <div class="flex items-center justify-between mb-2">
                                                    <span class="text-sm font-medium text-gray-600">From:</span>
                                                    <button onclick="event.stopPropagation(); searchUserById(${transaction.sender_id})" 
                                                            class="text-blue-600 hover:text-blue-800 text-xs">
                                                        <i class="fas fa-external-link-alt mr-1"></i> View
                                                    </button>
                                                </div>
                                                ${senderDetails ? `
                                                    <div class="flex items-center">
                                                        <div class="w-8 h-8 rounded-full bg-gradient-to-r from-blue-400 to-blue-600 flex items-center justify-center text-white font-bold text-sm mr-2">
                                                            ${senderDetails.username ? senderDetails.username.charAt(0).toUpperCase() : 'U'}
                                                        </div>
                                                        <div>
                                                            <div class="font-medium text-gray-900">${senderDetails.username || `User ${transaction.sender_id}`}</div>
                                                            <div class="text-xs text-gray-500">ID: ${transaction.sender_id}</div>
                                                        </div>
                                                    </div>
                                                    ${senderDetails.email ? `
                                                        <div class="text-xs text-gray-600 mt-1">
                                                            <i class="fas fa-envelope mr-1"></i> ${senderDetails.email}
                                                        </div>
                                                    ` : ''}
                                                ` : `
                                                    <div class="text-sm text-gray-500">User ID: ${transaction.sender_id}</div>
                                                `}
                                            </div>
                                            
                                            <!-- Receiver Details -->
                                            <div class="bg-gray-50 p-3 rounded-lg">
                                                <div class="flex items-center justify-between mb-2">
                                                    <span class="text-sm font-medium text-gray-600">To:</span>
                                                    <button onclick="event.stopPropagation(); searchUserById(${transaction.receiver_id})" 
                                                            class="text-blue-600 hover:text-blue-800 text-xs">
                                                        <i class="fas fa-external-link-alt mr-1"></i> View
                                                    </button>
                                                </div>
                                                ${receiverDetails ? `
                                                    <div class="flex items-center">
                                                        <div class="w-8 h-8 rounded-full bg-gradient-to-r from-green-400 to-green-600 flex items-center justify-center text-white font-bold text-sm mr-2">
                                                            ${receiverDetails.username ? receiverDetails.username.charAt(0).toUpperCase() : 'U'}
                                                        </div>
                                                        <div>
                                                            <div class="font-medium text-gray-900">${receiverDetails.username || `User ${transaction.receiver_id}`}</div>
                                                            <div class="text-xs text-gray-500">ID: ${transaction.receiver_id}</div>
                                                        </div>
                                                    </div>
                                                    ${receiverDetails.email ? `
                                                        <div class="text-xs text-gray-600 mt-1">
                                                            <i class="fas fa-envelope mr-1"></i> ${receiverDetails.email}
                                                        </div>
                                                    ` : ''}
                                                ` : `
                                                    <div class="text-sm text-gray-500">User ID: ${transaction.receiver_id}</div>
                                                `}
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div class="md:text-right mt-4 md:mt-0 md:ml-4">
                                        <p class="text-xl md:text-2xl font-bold ${amountColor}">
                                            ${amountSign}${parseFloat(transaction.gold_coins_sent || 0).toFixed(2)}
                                            <span class="text-sm">Coins</span>
                                        </p>
                                        <p class="text-sm text-gray-500 mt-1">${formatDateTime(transaction.created_at)}</p>
                                        ${transaction.room_id ? `
                                            <div class="flex items-center justify-center md:justify-end mt-2 text-xs text-gray-500">
                                                <i class="fas fa-door-closed mr-1"></i> Room: ${transaction.room_id}
                                                ${transaction.seat_number ? ` | Seat: ${transaction.seat_number}` : ''}
                                            </div>
                                        ` : ''}
                                    </div>
                                </div>
                            </div>
                        `;
                    } catch (error) {
                        // If details fail to load, show basic transaction info
                        return `
                            <div class="border border-gray-200 rounded-lg p-4 hover:bg-gray-50">
                                <div class="flex justify-between items-center">
                                    <div>
                                        <div class="text-sm text-gray-600">
                                            From: ${transaction.sender_id} → To: ${transaction.receiver_id}
                                        </div>
                                    </div>
                                    <div class="text-right">
                                        <p class="text-lg font-bold text-gray-600">
                                            ${parseFloat(transaction.gold_coins_sent || 0).toFixed(2)}
                                        </p>
                                        <p class="text-xs text-gray-500">${formatDateTime(transaction.created_at)}</p>
                                    </div>
                                </div>
                            </div>
                        `;
                    }
                });

                const batchResults = await Promise.all(batchPromises);
                html += batchResults.join('');
            }
            
            html += '</div>';
            $('#transactionHistory').html(html);
        }

        // Load stats
        function loadStats() {
            $.ajax({
                url: 'https://swanstarvoice.online/get_stats.php',
                method: 'GET',
                dataType: 'json',
                success: function(response) {
                    if (response.status === 'success') {
                        updateStats(response);
                    }
                },
                error: function(error) {
                    console.error('Error loading stats:', error);
                }
            });
        }

        function updateStats(stats) {
            // Fixed: Ensure the value is a number before calling toFixed
            const totalCoinsDistributed = parseFloat(stats.total_coins_distributed || 0);
            
            $('#totalMerchants').text(stats.total_merchants || 0);
            $('#totalCoinsDistributed').text(isNaN(totalCoinsDistributed) ? '0.00' : totalCoinsDistributed.toFixed(2));
            $('#totalTransactions').text(stats.total_transactions || 0);
        }

        // Modal functions
        function openAddCoinsModal() {
            if (!currentMerchantId) {
                alert('Please select a merchant first');
                return;
            }
            $('#addCoinsModal').removeClass('hidden').addClass('flex');
        }

        function closeAddCoinsModal() {
            $('#addCoinsModal').removeClass('flex').addClass('hidden');
            $('#addCoinsForm')[0].reset();
        }

        function openRefundCoinsModal() {
            if (!currentMerchantId) {
                alert('Please select a merchant first');
                return;
            }
            $('#refundCoinsModal').removeClass('hidden').addClass('flex');
        }

        function closeRefundCoinsModal() {
            $('#refundCoinsModal').removeClass('flex').addClass('hidden');
            $('#refundCoinsForm')[0].reset();
        }

        function openSendCoinsModal() {
            if (!currentMerchantId) {
                alert('Please select a merchant first');
                return;
            }
            $('#sendCoinsModal').removeClass('hidden').addClass('flex');
        }

        function closeSendCoinsModal() {
            $('#sendCoinsModal').removeClass('flex').addClass('hidden');
            $('#sendCoinsForm')[0].reset();
        }

        // Add coins form submission
        $('#addCoinsForm').submit(function(e) {
            e.preventDefault();
            
            const formData = {
                admin_id: $('#adminId').val(),
                merchant_id: currentMerchantId,
                amount: $('#addAmount').val(),
                action_type: 'admin_to_merchant'
            };
            
            $.ajax({
                url: 'https://swanstarvoice.online/Merchant_Coins_Distribution_API.php',
                method: 'POST',
                data: formData,
                dataType: 'json',
                success: function(response) {
                    if (response.status === 'success') {
                        alert(response.message);
                        closeAddCoinsModal();
                        // Refresh merchant data
                        loadAllMerchants();
                        if (currentMerchantId) {
                            selectMerchant(currentMerchantId, 
                                          $('#merchantName').text(),
                                          response.data.merchant_new_balance,
                                          $('#merchantJoined').text());
                        }
                    } else {
                        alert('Error: ' + response.message);
                    }
                },
                error: function() {
                    alert('Network error occurred');
                }
            });
        });

        // Refund coins form submission
        $('#refundCoinsForm').submit(function(e) {
            e.preventDefault();
            
            const amount = parseFloat($('#refundAmount').val());
            if (amount > currentMerchantBalance) {
                alert('Cannot refund more coins than the merchant currently has (' + currentMerchantBalance.toFixed(2) + ').');
                return;
            }
            
            const formData = {
                admin_id: $('#refundAdminId').val(),
                merchant_id: currentMerchantId,
                amount: amount,
                action_type: 'admin_refund_merchant'
            };
            
            $.ajax({
                url: 'https://swanstarvoice.online/Merchant_Coins_Distribution_API.php',
                method: 'POST',
                data: formData,
                dataType: 'json',
                success: function(response) {
                    if (response.status === 'success') {
                        alert(response.message);
                        closeRefundCoinsModal();
                        // Refresh merchant data
                        loadAllMerchants();
                        if (currentMerchantId) {
                            selectMerchant(currentMerchantId, 
                                          $('#merchantName').text(),
                                          response.data.merchant_new_balance,
                                          $('#merchantJoined').text());
                        }
                    } else {
                        alert('Error: ' + response.message);
                    }
                },
                error: function() {
                    alert('Network error occurred');
                }
            });
        });

        // Send coins form submission
        $('#sendCoinsForm').submit(function(e) {
            e.preventDefault();
            
            if (parseFloat($('#sendAmount').val()) > currentMerchantBalance) {
                alert('Merchant has insufficient balance');
                return;
            }
            
            const formData = {
                admin_id: 1, // Default admin ID
                merchant_id: currentMerchantId,
                user_id: $('#userId').val(),
                amount: $('#sendAmount').val(),
                action_type: 'merchant_to_user',
                room_id: $('#roomId').val() || null,
                seat_number: $('#seatNumber').val() || null
            };
            
            $.ajax({
                url: 'https://swanstarvoice.online/Merchant_Coins_Distribution_API.php',
                method: 'POST',
                data: formData,
                dataType: 'json',
                success: function(response) {
                    if (response.status === 'success') {
                        alert(response.message);
                        closeSendCoinsModal();
                        // Refresh merchant data
                        loadAllMerchants();
                        if (currentMerchantId) {
                            selectMerchant(currentMerchantId, 
                                          $('#merchantName').text(),
                                          response.data.merchant_new_balance,
                                          $('#merchantJoined').text());
                        }
                    } else {
                        alert('Error: ' + response.message);
                    }
                },
                error: function() {
                    alert('Network error occurred');
                }
            });
        });

        // Utility functions
        function formatDate(dateString) {
            if (!dateString) return 'N/A';
            try {
                const date = new Date(dateString);
                if (isNaN(date.getTime())) return 'Invalid Date';
                return date.toLocaleDateString('en-US', {
                    year: 'numeric',
                    month: 'short',
                    day: 'numeric'
                });
            } catch (e) {
                return 'Invalid Date';
            }
        }

        function formatDateTime(dateTimeString) {
            if (!dateTimeString) return 'N/A';
            try {
                const date = new Date(dateTimeString);
                if (isNaN(date.getTime())) return 'Invalid Date';
                return date.toLocaleString('en-US', {
                    year: 'numeric',
                    month: 'short',
                    day: 'numeric',
                    hour: '2-digit',
                    minute: '2-digit',
                    hour12: true
                });
            } catch (e) {
                return 'Invalid Date';
            }
        }
    </script>
</body>
</html>

<?php
foot();
?>





















