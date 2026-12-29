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
    <title>Room Themes - <?php $h = isset($_SERVER['HTTP_HOST']) ? strtolower($_SERVER['HTTP_HOST']) : ''; echo htmlspecialchars((strpos($h, 'swanstarvoice.online') !== false) ? 'Swan Star' : 'Dark Party Voice'); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --primary-color: #4a00e0;
            --secondary-color: #8e2de2;
            --accent-color: #ff416c;
        }
        
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        .theme-card {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 15px;
            overflow: hidden;
            transition: all 0.3s ease;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
            height: 100%;
        }
        
        .theme-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 40px rgba(0, 0, 0, 0.2);
        }
        
        .theme-image {
            width: 100%;
            height: 200px;
            object-fit: cover;
            border-bottom: 3px solid var(--primary-color);
        }
        
        .theme-price {
            background: linear-gradient(45deg, var(--primary-color), var(--secondary-color));
            color: white;
            padding: 8px 15px;
            border-radius: 20px;
            font-weight: bold;
            display: inline-block;
        }
        
        .badge-status {
            padding: 5px 10px;
            border-radius: 10px;
            font-size: 12px;
        }
        
        .badge-pending { background: #ffc107; color: #000; }
        .badge-approved { background: #28a745; color: white; }
        .badge-rejected { background: #dc3545; color: white; }
        
        .nav-tabs .nav-link.active {
            background: linear-gradient(45deg, var(--primary-color), var(--secondary-color));
            color: white;
            border-radius: 10px;
        }
        
        .modal-content {
            border-radius: 15px;
            border: none;
        }
        
        .btn-primary {
            background: linear-gradient(45deg, var(--primary-color), var(--secondary-color));
            border: none;
            padding: 10px 25px;
            border-radius: 25px;
            font-weight: bold;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.2);
        }
        
        .search-box {
            background: rgba(255, 255, 255, 0.9);
            border-radius: 25px;
            padding: 10px 20px;
            border: 2px solid var(--primary-color);
        }
        
        .room-selector {
            background: rgba(255, 255, 255, 0.9);
            border-radius: 15px;
            padding: 15px;
            margin-bottom: 20px;
        }
        
        .duration-option {
            border: 2px solid #ddd;
            border-radius: 10px;
            padding: 15px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .duration-option:hover, .duration-option.active {
            border-color: var(--primary-color);
            background: rgba(74, 0, 224, 0.1);
        }
        
        .file-upload {
            border: 2px dashed #ddd;
            border-radius: 10px;
            padding: 30px;
            text-align: center;
            cursor: pointer;
        }
        
        .file-upload:hover {
            border-color: var(--primary-color);
        }
    </style>
</head>
<body>
    <div class="container py-4">
        <!-- Header -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="d-flex justify-content-between align-items-center">
                    <h1 class="text-white">
                        <i class="fas fa-palette"></i> Room Themes
                    </h1>
                    <div>
                        <button class="btn btn-light" onclick="showMyRequests()">
                            <i class="fas fa-history"></i> My Requests
                        </button>
                        <button class="btn btn-light" onclick="showMyRooms()">
                            <i class="fas fa-door-open"></i> My Rooms
                        </button>
                    </div>
                </div>
                <p class="text-white-50">Browse and purchase beautiful themes for your rooms</p>
            </div>
        </div>

        <!-- Search and Filter -->
        <div class="row mb-4">
            <div class="col-md-8">
                <div class="search-box">
                    <div class="input-group">
                        <span class="input-group-text bg-transparent border-0">
                            <i class="fas fa-search"></i>
                        </span>
                        <input type="text" id="searchInput" class="form-control border-0" 
                               placeholder="Search themes by name or description..."
                               onkeyup="searchThemes()">
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <select class="form-control search-box" id="sortSelect" onchange="loadThemes()">
                    <option value="newest">Newest First</option>
                    <option value="price_low">Price: Low to High</option>
                    <option value="price_high">Price: High to Low</option>
                    <option value="popular">Most Popular</option>
                </select>
            </div>
        </div>

        <!-- Room Selector (for purchase) -->
        <div id="roomSelectorSection" class="d-none">
            <div class="room-selector">
                <h5><i class="fas fa-door-open"></i> Select Room for Theme</h5>
                <div class="row" id="roomList"></div>
            </div>
        </div>

        <!-- Main Content -->
        <div class="row">
            <!-- Themes Grid -->
            <div class="col-lg-9">
                <div id="themesContainer" class="row row-cols-1 row-cols-md-2 row-cols-lg-3 g-4">
                    <!-- Themes will be loaded here -->
                </div>
                <div id="loadingSpinner" class="text-center py-5">
                    <div class="spinner-border text-light" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                </div>
                <div id="noThemes" class="text-center text-white py-5 d-none">
                    <i class="fas fa-palette fa-3x mb-3"></i>
                    <h4>No themes found</h4>
                    <p>Try adjusting your search criteria</p>
                </div>
                <div class="text-center mt-4">
                    <button id="loadMoreBtn" class="btn btn-primary d-none" onclick="loadMoreThemes()">
                        <i class="fas fa-sync"></i> Load More Themes
                    </button>
                </div>
            </div>

            <!-- Sidebar -->
            <div class="col-lg-3">
                <!-- User Info -->
                <div class="theme-card p-3 mb-3">
                    <h6><i class="fas fa-user-circle"></i> User Info</h6>
                    <div class="d-flex align-items-center mb-2">
                        <div class="me-3">
                            <img id="userAvatar" src="" class="rounded-circle" width="50" height="50" 
                                 onerror="this.src='https://via.placeholder.com/50'">
                        </div>
                        <div>
                            <strong id="userName">Guest</strong><br>
                            <small class="text-muted" id="userId">ID: --</small>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-6">
                            <small>Gold Coins</small>
                            <div class="fw-bold text-warning">
                                <i class="fas fa-coins"></i> <span id="goldCoins">0</span>
                            </div>
                        </div>
                        <div class="col-6">
                            <small>Diamond Coins</small>
                            <div class="fw-bold text-info">
                                <i class="fas fa-gem"></i> <span id="diamondCoins">0</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Categories -->
                <div class="theme-card p-3 mb-3">
                    <h6><i class="fas fa-filter"></i> Filter by Duration</h6>
                    <div class="list-group list-group-flush">
                        <a href="#" class="list-group-item list-group-item-action border-0" 
                           onclick="filterByDuration('all')">All Durations</a>
                        <a href="#" class="list-group-item list-group-item-action border-0" 
                           onclick="filterByDuration('7_days')">7 Days</a>
                        <a href="#" class="list-group-item list-group-item-action border-0" 
                           onclick="filterByDuration('30_days')">30 Days</a>
                        <a href="#" class="list-group-item list-group-item-action border-0" 
                           onclick="filterByDuration('90_days')">90 Days</a>
                    </div>
                </div>

                <!-- Quick Stats -->
                <div class="theme-card p-3">
                    <h6><i class="fas fa-chart-bar"></i> Quick Stats</h6>
                    <div class="mb-2">
                        <small>Active Rooms</small>
                        <div class="fw-bold" id="activeRoomsCount">0</div>
                    </div>
                    <div class="mb-2">
                        <small>Pending Requests</small>
                        <div class="fw-bold" id="pendingRequestsCount">0</div>
                    </div>
                    <div class="mb-2">
                        <small>Total Purchases</small>
                        <div class="fw-bold" id="totalPurchases">0</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Purchase Modal -->
    <div class="modal fade" id="purchaseModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Purchase Theme</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div id="purchaseForm">
                        <!-- Form will be loaded here -->
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- My Rooms Modal -->
    <div class="modal fade" id="roomsModal" tabindex="-1">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">My Rooms</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div id="roomsList"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- My Requests Modal -->
    <div class="modal fade" id="requestsModal" tabindex="-1">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">My Purchase Requests</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <ul class="nav nav-tabs" id="requestsTab">
                        <li class="nav-item">
                            <button class="nav-link active" onclick="loadUserRequests('pending')">
                                Pending
                            </button>
                        </li>
                        <li class="nav-item">
                            <button class="nav-link" onclick="loadUserRequests('approved')">
                                Approved
                            </button>
                        </li>
                        <li class="nav-item">
                            <button class="nav-link" onclick="loadUserRequests('rejected')">
                                Rejected
                            </button>
                        </li>
                    </ul>
                    <div class="mt-3" id="requestsList"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Theme Details Modal -->
    <div class="modal fade" id="themeDetailsModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Theme Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="themeDetailsContent"></div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Configuration
        const API_BASE = 'https://swanstarvoice.online/';
        let currentPage = 1;
        let currentSearch = '';
        let currentSort = 'newest';
        let currentDuration = 'all';
        let hasMoreThemes = true;
        let selectedThemeId = null;
        let userId = localStorage.getItem('user_id') || 0;
        let userData = null;

        // Initialize
        document.addEventListener('DOMContentLoaded', function() {
            loadUserData();
            loadThemes();
            loadUserStats();
        });

        // Load user data
        async function loadUserData() {
            if (!userId) {
                alert('Please login first');
                window.location.href = 'login.html';
                return;
            }

            try {
                // In a real app, you would fetch user data from your API
                // This is a mock implementation
                userData = {
                    id: userId,
                    username: localStorage.getItem('username') || 'Guest',
                    profile_image: localStorage.getItem('profile_image') || '',
                    gold_coins: localStorage.getItem('gold_coins') || 0,
                    diamond_coins: localStorage.getItem('diamond_coins') || 0
                };

                document.getElementById('userName').textContent = userData.username;
                document.getElementById('userId').textContent = `ID: ${userData.id}`;
                document.getElementById('goldCoins').textContent = userData.gold_coins;
                document.getElementById('diamondCoins').textContent = userData.diamond_coins;
                
                if (userData.profile_image) {
                    document.getElementById('userAvatar').src = userData.profile_image;
                }
            } catch (error) {
                console.error('Error loading user data:', error);
            }
        }

        // Load themes
        async function loadThemes(resetPage = true) {
            if (resetPage) {
                currentPage = 1;
                document.getElementById('themesContainer').innerHTML = '';
                hasMoreThemes = true;
            }

            document.getElementById('loadingSpinner').classList.remove('d-none');
            document.getElementById('noThemes').classList.add('d-none');
            document.getElementById('loadMoreBtn').classList.add('d-none');

            try {
                const response = await fetch(`${API_BASE}user_theme_api.php?action=get_all_themes&page=${currentPage}&search=${currentSearch}&sort=${currentSort}&duration=${currentDuration}`);
                const data = await response.json();

                if (data.status === 'success') {
                    const themesContainer = document.getElementById('themesContainer');
                    
                    if (currentPage === 1) {
                        themesContainer.innerHTML = '';
                    }

                    if (data.data.length === 0 && currentPage === 1) {
                        document.getElementById('noThemes').classList.remove('d-none');
                    } else {
                        data.data.forEach(theme => {
                            themesContainer.appendChild(createThemeCard(theme));
                        });
                    }

                    hasMoreThemes = data.data.length === 20; // Assuming limit is 20
                    if (hasMoreThemes) {
                        document.getElementById('loadMoreBtn').classList.remove('d-none');
                    }
                }
            } catch (error) {
                console.error('Error loading themes:', error);
                alert('Failed to load themes');
            } finally {
                document.getElementById('loadingSpinner').classList.add('d-none');
            }
        }

        // Create theme card
        function createThemeCard(theme) {
            const col = document.createElement('div');
            col.className = 'col';
            
            const card = document.createElement('div');
            card.className = 'theme-card h-100';
            card.innerHTML = `
                <img src="${theme.theme_image}" class="theme-image" alt="${theme.name}">
                <div class="p-3">
                    <h5 class="mb-2">${theme.name}</h5>
                    <p class="text-muted small mb-3">${theme.description || 'No description available'}</p>
                    
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <span class="theme-price">
                            <i class="fas fa-coins"></i> ${theme.price_amount} coins
                        </span>
                        <small class="text-muted">${theme.price_duration.replace('_', ' ')}</small>
                    </div>
                    
                    <div class="d-grid gap-2">
                        <button class="btn btn-sm btn-primary" onclick="showThemeDetails(${theme.id})">
                            <i class="fas fa-eye"></i> View Details
                        </button>
                        <button class="btn btn-sm btn-outline-primary" onclick="initiatePurchase(${theme.id}, '${theme.name}', ${theme.price_amount})">
                            <i class="fas fa-shopping-cart"></i> Purchase
                        </button>
                    </div>
                </div>
            `;
            
            col.appendChild(card);
            return col;
        }

        // Search themes
        function searchThemes() {
            currentSearch = document.getElementById('searchInput').value;
            loadThemes(true);
        }

        // Load more themes
        function loadMoreThemes() {
            currentPage++;
            loadThemes(false);
        }

        // Filter by duration
        function filterByDuration(duration) {
            currentDuration = duration;
            loadThemes(true);
        }

        // Show theme details
        async function showThemeDetails(themeId) {
            try {
                const response = await fetch(`${API_BASE}user_theme_api.php?action=get_theme_details&theme_id=${themeId}`);
                const data = await response.json();

                if (data.status === 'success') {
                    const theme = data.data;
                    const modalContent = document.getElementById('themeDetailsContent');
                    
                    modalContent.innerHTML = `
                        <div class="text-center mb-4">
                            <img src="${theme.theme_image}" class="img-fluid rounded" style="max-height: 300px;">
                        </div>
                        
                        <h3>${theme.name}</h3>
                        <p>${theme.description || 'No description available'}</p>
                        
                        <div class="row mb-4">
                            <div class="col-md-6">
                                <div class="card">
                                    <div class="card-body">
                                        <h6><i class="fas fa-tags"></i> Pricing</h6>
                                        <table class="table table-sm">
                                            <tr>
                                                <td>7 Days</td>
                                                <td class="text-end">${theme.prices['7_days']} coins</td>
                                            </tr>
                                            <tr>
                                                <td>30 Days</td>
                                                <td class="text-end">${theme.prices['30_days']} coins</td>
                                            </tr>
                                            <tr>
                                                <td>90 Days</td>
                                                <td class="text-end">${theme.prices['90_days']} coins</td>
                                            </tr>
                                            <tr>
                                                <td>365 Days</td>
                                                <td class="text-end">${theme.prices['365_days']} coins</td>
                                            </tr>
                                        </table>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="card">
                                    <div class="card-body">
                                        <h6><i class="fas fa-info-circle"></i> Details</h6>
                                        <p><strong>Created By:</strong> ${theme.created_by_name || 'System'}</p>
                                        <p><strong>Active Rooms:</strong> ${theme.active_applications}</p>
                                        <p><strong>Created:</strong> ${new Date(theme.created_at).toLocaleDateString()}</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="text-center">
                            <button class="btn btn-primary btn-lg" onclick="initiatePurchase(${theme.id}, '${theme.name}', ${theme.prices['7_days']})">
                                <i class="fas fa-shopping-cart"></i> Purchase Now
                            </button>
                        </div>
                    `;
                    
                    const modal = new bootstrap.Modal(document.getElementById('themeDetailsModal'));
                    modal.show();
                }
            } catch (error) {
                console.error('Error loading theme details:', error);
                alert('Failed to load theme details');
            }
        }

        // Initiate purchase
        async function initiatePurchase(themeId, themeName, basePrice) {
            selectedThemeId = themeId;
            
            // Load user's rooms
            try {
                const response = await fetch(`${API_BASE}user_theme_api.php?action=get_my_rooms&user_id=${userId}`);
                const data = await response.json();

                if (data.status === 'success') {
                    if (data.data.length === 0) {
                        alert('You need to create a room first before purchasing themes.');
                        return;
                    }

                    const roomList = document.getElementById('roomList');
                    roomList.innerHTML = '';
                    
                    data.data.forEach(room => {
                        const roomCard = document.createElement('div');
                        roomCard.className = 'col-md-6';
                        roomCard.innerHTML = `
                            <div class="card mb-3">
                                <div class="card-body">
                                    <h6>${room.room_name}</h6>
                                    <p class="text-muted small">Code: ${room.room_code}</p>
                                    ${room.current_theme_name ? 
                                        `<p class="small text-warning"><i class="fas fa-exclamation-triangle"></i> Has active theme</p>` : 
                                        ''
                                    }
                                    <button class="btn btn-sm btn-primary w-100" onclick="selectRoomForPurchase(${room.id}, '${room.room_name}')">
                                        Select Room
                                    </button>
                                </div>
                            </div>
                        `;
                        roomList.appendChild(roomCard);
                    });

                    document.getElementById('roomSelectorSection').classList.remove('d-none');
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                }
            } catch (error) {
                console.error('Error loading rooms:', error);
                alert('Failed to load your rooms');
            }
        }

        // Select room for purchase
        function selectRoomForPurchase(roomId, roomName) {
            // Show purchase form
            const purchaseForm = document.getElementById('purchaseForm');
            purchaseForm.innerHTML = `
                <h6>Purchase Theme for: <strong>${roomName}</strong></h6>
                <input type="hidden" id="selectedRoomId" value="${roomId}">
                
                <div class="mb-3">
                    <label class="form-label">Select Duration</label>
                    <div class="row g-2">
                        <div class="col-6">
                            <div class="duration-option" onclick="selectDuration(7, ${basePrice})">
                                <h5>7 Days</h5>
                                <div class="text-primary">${basePrice} coins</div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="duration-option" onclick="selectDuration(30, ${basePrice * 4})">
                                <h5>30 Days</h5>
                                <div class="text-primary">${basePrice * 4} coins</div>
                                <small class="text-success">Save 5%</small>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="duration-option" onclick="selectDuration(90, ${basePrice * 12})">
                                <h5>90 Days</h5>
                                <div class="text-primary">${basePrice * 12} coins</div>
                                <small class="text-success">Save 10%</small>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="duration-option" onclick="selectDuration(365, ${basePrice * 50})">
                                <h5>365 Days</h5>
                                <div class="text-primary">${basePrice * 50} coins</div>
                                <small class="text-success">Save 20%</small>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="mb-3">
                    <label class="form-label">Payment Method</label>
                    <select class="form-control" id="paymentMethod">
                        <option value="jazzcash">JazzCash</option>
                        <option value="easypasia">EasyPasia</option>
                        <option value="bank_transfer">Bank Transfer</option>
                        <option value="wallet">Wallet Balance</option>
                    </select>
                </div>
                
                <div class="mb-3">
                    <label class="form-label">Transaction ID (if any)</label>
                    <input type="text" class="form-control" id="transactionId" placeholder="Optional">
                </div>
                
                <div class="mb-3">
                    <label class="form-label">Payment Screenshot (if applicable)</label>
                    <div class="file-upload" onclick="document.getElementById('screenshotFile').click()">
                        <i class="fas fa-cloud-upload-alt fa-2x mb-2"></i>
                        <p>Click to upload payment screenshot</p>
                        <small class="text-muted">JPG, PNG, PDF up to 5MB</small>
                        <input type="file" id="screenshotFile" class="d-none" accept="image/*,.pdf">
                    </div>
                    <div id="fileName" class="mt-2 small text-muted"></div>
                </div>
                
                <div class="alert alert-info">
                    <i class="fas fa-info-circle"></i> Your request will be reviewed by admin. You will be notified once approved.
                </div>
                
                <div class="text-center">
                    <button class="btn btn-primary" onclick="submitPurchaseRequest()">
                        <i class="fas fa-paper-plane"></i> Submit Request
                    </button>
                </div>
            `;
            
            const modal = new bootstrap.Modal(document.getElementById('purchaseModal'));
            modal.show();
        }

        // Select duration
        function selectDuration(days, price) {
            // Add active class to selected duration
            document.querySelectorAll('.duration-option').forEach(opt => {
                opt.classList.remove('active');
            });
            event.target.closest('.duration-option').classList.add('active');
            
            // Store selected duration and price
            window.selectedDuration = days;
            window.selectedPrice = price;
        }

        // Submit purchase request
        async function submitPurchaseRequest() {
            const roomId = document.getElementById('selectedRoomId').value;
            const paymentMethod = document.getElementById('paymentMethod').value;
            const transactionId = document.getElementById('transactionId').value;
            const screenshotFile = document.getElementById('screenshotFile').files[0];
            
            if (!window.selectedDuration || !window.selectedPrice) {
                alert('Please select a duration');
                return;
            }
            
            const formData = new FormData();
            formData.append('action', 'request_theme_purchase');
            formData.append('room_id', roomId);
            formData.append('theme_id', selectedThemeId);
            formData.append('user_id', userId);
            formData.append('duration_days', window.selectedDuration);
            formData.append('total_amount', window.selectedPrice);
            formData.append('payment_method', paymentMethod);
            formData.append('transaction_id', transactionId);
            
            if (screenshotFile) {
                formData.append('screenshot', screenshotFile);
            }
            
            try {
                const response = await fetch(`${API_BASE}user_theme_api.php`, {
                    method: 'POST',
                    body: formData
                });
                
                const data = await response.json();
                
                if (data.status === 'success') {
                    alert('Purchase request submitted successfully! Admin will review your request.');
                    bootstrap.Modal.getInstance(document.getElementById('purchaseModal')).hide();
                    loadUserStats();
                } else {
                    alert(data.message || 'Failed to submit request');
                }
            } catch (error) {
                console.error('Error submitting request:', error);
                alert('Failed to submit request');
            }
        }

        // Show my rooms
        async function showMyRooms() {
            try {
                const response = await fetch(`${API_BASE}user_theme_api.php?action=get_my_rooms&user_id=${userId}`);
                const data = await response.json();
                
                if (data.status === 'success') {
                    const roomsList = document.getElementById('roomsList');
                    roomsList.innerHTML = '';
                    
                    if (data.data.length === 0) {
                        roomsList.innerHTML = `
                            <div class="text-center py-5">
                                <i class="fas fa-door-closed fa-3x text-muted mb-3"></i>
                                <h5>No rooms found</h5>
                                <p>Create a room to start using themes</p>
                                <button class="btn btn-primary">Create Room</button>
                            </div>
                        `;
                        return;
                    }
                    
                    const row = document.createElement('div');
                    row.className = 'row row-cols-1 row-cols-md-2 row-cols-lg-3 g-4';
                    
                    data.data.forEach(room => {
                        const col = document.createElement('div');
                        col.className = 'col';
                        col.innerHTML = `
                            <div class="card h-100">
                                ${room.current_theme_image ? 
                                    `<img src="${room.current_theme_image}" class="card-img-top" style="height: 150px; object-fit: cover;">` : 
                                    `<div class="card-img-top bg-light d-flex align-items-center justify-content-center" style="height: 150px;">
                                        <i class="fas fa-door-open fa-3x text-muted"></i>
                                    </div>`
                                }
                                <div class="card-body">
                                    <h5 class="card-title">${room.room_name}</h5>
                                    <p class="text-muted small">Code: ${room.room_code}</p>
                                    
                                    ${room.current_theme_name ? 
                                        `<div class="alert alert-success py-2">
                                            <strong>Theme:</strong> ${room.current_theme_name}
                                            <br>
                                            <small>Expires: ${room.theme_days_remaining} days remaining</small>
                                        </div>` :
                                        `<div class="alert alert-warning py-2">
                                            <i class="fas fa-exclamation-circle"></i> No active theme
                                        </div>`
                                    }
                                    
                                    <button class="btn btn-sm btn-outline-primary w-100" onclick="viewRoomThemes(${room.id})">
                                        <i class="fas fa-palette"></i> View Themes
                                    </button>
                                </div>
                            </div>
                        `;
                        row.appendChild(col);
                    });
                    
                    roomsList.appendChild(row);
                }
            } catch (error) {
                console.error('Error loading rooms:', error);
                roomsList.innerHTML = `<div class="alert alert-danger">Failed to load rooms</div>`;
            }
            
            const modal = new bootstrap.Modal(document.getElementById('roomsModal'));
            modal.show();
        }

        // Show my requests
        async function showMyRequests() {
            loadUserRequests('pending');
            const modal = new bootstrap.Modal(document.getElementById('requestsModal'));
            modal.show();
        }

        // Load user requests
        async function loadUserRequests(status) {
            try {
                const response = await fetch(`${API_BASE}user_theme_api.php?action=get_user_requests&user_id=${userId}&status=${status}`);
                const data = await response.json();
                
                if (data.status === 'success') {
                    const requestsList = document.getElementById('requestsList');
                    requestsList.innerHTML = '';
                    
                    if (data.data.length === 0) {
                        requestsList.innerHTML = `
                            <div class="text-center py-5">
                                <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                                <h5>No ${status} requests</h5>
                            </div>
                        `;
                        return;
                    }
                    
                    const table = document.createElement('table');
                    table.className = 'table table-hover';
                    table.innerHTML = `
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Room</th>
                                <th>Theme</th>
                                <th>Amount</th>
                                <th>Status</th>
                                <th>Requested</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${data.data.map(request => `
                                <tr>
                                    <td>${request.id}</td>
                                    <td>${request.room_name}</td>
                                    <td>${request.theme_name}</td>
                                    <td>${request.total_amount} coins</td>
                                    <td>
                                        <span class="badge badge-${request.status}">
                                            ${request.status}
                                        </span>
                                    </td>
                                    <td>${new Date(request.requested_at).toLocaleDateString()}</td>
                                    <td>
                                        ${request.status === 'pending' ? 
                                            `<button class="btn btn-sm btn-danger" onclick="cancelRequest(${request.id})">
                                                <i class="fas fa-times"></i> Cancel
                                            </button>` : 
                                            `<button class="btn btn-sm btn-info" onclick="viewRequestDetails(${request.id})">
                                                <i class="fas fa-eye"></i> View
                                            </button>`
                                        }
                                    </td>
                                </tr>
                            `).join('')}
                        </tbody>
                    `;
                    
                    requestsList.appendChild(table);
                }
            } catch (error) {
                console.error('Error loading requests:', error);
                document.getElementById('requestsList').innerHTML = `
                    <div class="alert alert-danger">Failed to load requests</div>
                `;
            }
        }

        // Cancel request
        async function cancelRequest(requestId) {
            if (!confirm('Are you sure you want to cancel this request?')) return;
            
            try {
                const formData = new FormData();
                formData.append('action', 'cancel_purchase_request');
                formData.append('request_id', requestId);
                formData.append('user_id', userId);
                
                const response = await fetch(`${API_BASE}user_theme_api.php`, {
                    method: 'POST',
                    body: formData
                });
                
                const data = await response.json();
                
                if (data.status === 'success') {
                    alert('Request cancelled successfully');
                    loadUserRequests('pending');
                    loadUserStats();
                } else {
                    alert(data.message || 'Failed to cancel request');
                }
            } catch (error) {
                console.error('Error cancelling request:', error);
                alert('Failed to cancel request');
            }
        }

        // Load user stats
        async function loadUserStats() {
            try {
                // Load pending requests count
                const response = await fetch(`${API_BASE}user_theme_api.php?action=get_user_requests&user_id=${userId}&status=pending`);
                const data = await response.json();
                
                if (data.status === 'success') {
                    document.getElementById('pendingRequestsCount').textContent = data.total || 0;
                }
                
                // Load user rooms count
                const roomsResponse = await fetch(`${API_BASE}user_theme_api.php?action=get_my_rooms&user_id=${userId}`);
                const roomsData = await roomsResponse.json();
                
                if (roomsData.status === 'success') {
                    document.getElementById('activeRoomsCount').textContent = roomsData.total || 0;
                }
                
                // Load purchase history
                const historyForm = new FormData();
                historyForm.append('action', 'get_user_purchase_history');
                historyForm.append('user_id', userId);
                
                const historyResponse = await fetch(`${API_BASE}user_theme_api.php`, {
                    method: 'POST',
                    body: historyForm
                });
                
                const historyData = await historyResponse.json();
                if (historyData.status === 'success') {
                    document.getElementById('totalPurchases').textContent = historyData.total || 0;
                }
                
            } catch (error) {
                console.error('Error loading stats:', error);
            }
        }

        // View room themes
        function viewRoomThemes(roomId) {
            // Implement room themes view
            alert('Room themes view will be implemented here');
        }

        // View request details
        function viewRequestDetails(requestId) {
            // Implement request details view
            alert('Request details view will be implemented here');
        }

        // File upload display
        document.addEventListener('change', function(e) {
            if (e.target.id === 'screenshotFile' && e.target.files.length > 0) {
                document.getElementById('fileName').textContent = `Selected: ${e.target.files[0].name}`;
            }
        });
    </script>
</body>
</html>

























<?php
foot();
?>