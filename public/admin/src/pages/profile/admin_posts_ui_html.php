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
    <title>Admin Dashboard - Post Management</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css">
    <style>
        :root {
            --primary-color: #4361ee;
            --secondary-color: #3a0ca3;
            --success-color: #4cc9f0;
            --danger-color: #f72585;
            --warning-color: #f8961e;
            --light-bg: #f8f9fa;
            --dark-bg: #212529;
            --border-color: #dee2e6;
        }
        
        body {
            background-color: #f5f7fb;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        .sidebar {
            /* background: linear-gradient(180deg, var(--primary-color), var(--secondary-color)); */
            min-height: 100vh;
            color: white;
            box-shadow: 3px 0 10px rgba(0,0,0,0.1);
        }
        
        .sidebar .nav-link {
            color: rgba(255,255,255,0.8);
            /* padding: 12px 20px; */
            margin: 5px 0;
            border-radius: 8px;
            transition: all 0.3s;
        }
        
        .sidebar .nav-link:hover {
            background: rgba(255,255,255,0.1);
            color: white;
            transform: translateX(5px);
        }
        
        .sidebar .nav-link.active {
            background: rgba(255,255,255,0.15);
            color: white;
            font-weight: 600;
        }
        
        .card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.05);
            transition: transform 0.3s, box-shadow 0.3s;
            margin-bottom: 20px;
        }
        
        .card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 15px rgba(0,0,0,0.1);
        }
        
        .stat-card {
            border-radius: 12px;
            color: white;
            padding: 20px;
            margin-bottom: 20px;
        }
        
        .stat-card i {
            font-size: 2.5rem;
            opacity: 0.9;
        }
        
        .stat-card .number {
            font-size: 2.2rem;
            font-weight: bold;
            margin: 10px 0;
        }
        
        .stat-card .label {
            font-size: 0.9rem;
            opacity: 0.9;
        }
        
        .post-card {
            background: white;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 20px;
        }
        
        .post-media {
            width: 100%;
            max-height: 300px;
            object-fit: cover;
            border-radius: 8px;
            margin: 10px 0;
        }
        
        .user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            object-fit: cover;
        }
        
        .hashtag-badge {
            background: #e9ecef;
            color: #495057;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 0.8rem;
            margin: 2px;
            display: inline-block;
        }
        
        .action-btn {
            padding: 6px 12px;
            border-radius: 6px;
            font-size: 0.85rem;
            margin: 2px;
        }
        
        .filter-section {
            background: white;
            padding: 20px;
            border-radius: 12px;
            margin-bottom: 20px;
        }
        
        .pagination {
            justify-content: center;
        }
        
        .loading {
            display: none;
            text-align: center;
            padding: 50px;
        }
        
        .no-posts {
            text-align: center;
            padding: 50px;
            color: #6c757d;
        }
        
        .post-status-badge {
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 500;
        }
        
        .status-active {
            background: #d4edda;
            color: #155724;
        }
        
        .status-inactive {
            background: #f8d7da;
            color: #721c24;
        }
        
        .comment-box {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 10px;
            margin: 5px 0;
        }
        
        .modal-xl {
            max-width: 90%;
        }
        
        .selected-count {
            position: fixed;
            bottom: 20px;
            right: 20px;
            background: var(--primary-color);
            color: white;
            padding: 10px 20px;
            border-radius: 25px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.2);
            z-index: 1000;
            display: none;
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <!-- <nav class="col-md-3 col-lg-2 d-md-block sidebar collapse">
                <div class="position-sticky pt-3">
                    <div class="sidebar-header p-4 text-center">
                        <h3 class="mb-0">📱 <?php $h = isset($_SERVER['HTTP_HOST']) ? strtolower($_SERVER['HTTP_HOST']) : ''; echo htmlspecialchars((strpos($h, 'swanstarvoice.online') !== false) ? 'Swan Star Admin' : 'Dark Party Admin'); ?></h3>
                        <p class="text-muted mb-0">Post Management</p>
                    </div>
                    
                    <ul class="nav flex-column">
                        <li class="nav-item">
                            <a class="nav-link active" href="#">
                                <i class="fas fa-newspaper me-2"></i>
                                Posts Management
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="#">
                                <i class="fas fa-users me-2"></i>
                                User Management
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="#">
                                <i class="fas fa-gift me-2"></i>
                                Gifts Management
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="#">
                                <i class="fas fa-chart-bar me-2"></i>
                                Analytics
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="#">
                                <i class="fas fa-cog me-2"></i>
                                Settings
                            </a>
                        </li>
                    </ul>
                    
                    <div class="mt-auto p-4">
                        <div class="card bg-dark text-white">
                            <div class="card-body">
                                <h6>Admin Info</h6>
                                <p class="mb-1" id="adminUsername">Loading...</p>
                                <button class="btn btn-sm btn-outline-light w-100 mt-2" onclick="logout()">
                                    <i class="fas fa-sign-out-alt me-1"></i> Logout
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </nav> --> <!-- <nav class="col-md-3 col-lg-2 d-md-block sidebar collapse">
                <div class="position-sticky pt-3">
                    <div class="sidebar-header p-4 text-center">
                        <h3 class="mb-0">📱 <?php $h = isset($_SERVER['HTTP_HOST']) ? strtolower($_SERVER['HTTP_HOST']) : ''; echo htmlspecialchars((strpos($h, 'swanstarvoice.online') !== false) ? 'Swan Star Admin' : 'Dark Party Admin'); ?></h3>
                        <p class="text-muted mb-0">Post Management</p>
                    </div>
                    
                    <ul class="nav flex-column">
                        <li class="nav-item">
                            <a class="nav-link active" href="#">
                                <i class="fas fa-newspaper me-2"></i>
                                Posts Management
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="#">
                                <i class="fas fa-users me-2"></i>
                                User Management
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="#">
                                <i class="fas fa-gift me-2"></i>
                                Gifts Management
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="#">
                                <i class="fas fa-chart-bar me-2"></i>
                                Analytics
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="#">
                                <i class="fas fa-cog me-2"></i>
                                Settings
                            </a>
                        </li>
                    </ul>
                    
                    <div class="mt-auto p-4">
                        <div class="card bg-dark text-white">
                            <div class="card-body">
                                <h6>Admin Info</h6>
                                <p class="mb-1" id="adminUsername">Loading...</p>
                                <button class="btn btn-sm btn-outline-light w-100 mt-2" onclick="logout()">
                                    <i class="fas fa-sign-out-alt me-1"></i> Logout
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </nav>

            <!-- Main Content -->
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 py-4">
                <!-- Header -->
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h1 class="h2">
                        <i class="fas fa-newspaper text-primary me-2"></i>
                        Post Management
                    </h1>
                    <div class="btn-group">
                        <button class="btn btn-outline-primary" onclick="exportToCSV()">
                            <i class="fas fa-file-export me-1"></i> Export
                        </button>
                        <button class="btn btn-primary" onclick="showPostModal()">
                            <i class="fas fa-plus me-1"></i> Create Post
                        </button>
                    </div>
                </div>

                <!-- Statistics Cards -->
                <div class="row mb-4">
                    <div class="col-md-3">
                        <div class="stat-card" style="background: linear-gradient(135deg, #4361ee, #3a0ca3);">
                            <i class="fas fa-newspaper"></i>
                            <div class="number" id="totalPosts">0</div>
                            <div class="label">Total Posts</div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="stat-card" style="background: linear-gradient(135deg, #4cc9f0, #4895ef);">
                            <i class="fas fa-check-circle"></i>
                            <div class="number" id="activePosts">0</div>
                            <div class="label">Active Posts</div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="stat-card" style="background: linear-gradient(135deg, #f8961e, #f3722c);">
                            <i class="fas fa-image"></i>
                            <div class="number" id="imagePosts">0</div>
                            <div class="label">Image Posts</div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="stat-card" style="background: linear-gradient(135deg, #f72585, #b5179e);">
                            <i class="fas fa-comments"></i>
                            <div class="number" id="avgLikes">0</div>
                            <div class="label">Avg Likes</div>
                        </div>
                    </div>
                </div>

                <!-- Filters -->
                <div class="filter-section">
                    <div class="row">
                        <div class="col-md-3 mb-3">
                            <label class="form-label">Search</label>
                            <input type="text" class="form-control" id="searchInput" placeholder="Search posts...">
                        </div>
                        <div class="col-md-2 mb-3">
                            <label class="form-label">User ID</label>
                            <input type="number" class="form-control" id="userIdInput" placeholder="User ID">
                        </div>
                        <div class="col-md-2 mb-3">
                            <label class="form-label">Media Type</label>
                            <select class="form-select" id="mediaTypeSelect">
                                <option value="all">All Types</option>
                                <option value="text">Text</option>
                                <option value="image">Image</option>
                                <option value="video">Video</option>
                            </select>
                        </div>
                        <div class="col-md-2 mb-3">
                            <label class="form-label">Status</label>
                            <select class="form-select" id="statusSelect">
                                <option value="all">All Status</option>
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label">Sort By</label>
                            <select class="form-select" id="sortSelect">
                                <option value="newest">Newest First</option>
                                <option value="oldest">Oldest First</option>
                                <option value="most_likes">Most Likes</option>
                                <option value="most_comments">Most Comments</option>
                            </select>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-3 mb-3">
                            <label class="form-label">From Date</label>
                            <input type="date" class="form-control" id="dateFromInput">
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label">To Date</label>
                            <input type="date" class="form-control" id="dateToInput">
                        </div>
                        <div class="col-md-6 d-flex align-items-end mb-3">
                            <button class="btn btn-primary me-2" onclick="loadPosts()">
                                <i class="fas fa-search me-1"></i> Apply Filters
                            </button>
                            <button class="btn btn-outline-secondary" onclick="resetFilters()">
                                <i class="fas fa-redo me-1"></i> Reset
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Posts Table -->
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="mb-0">Posts List</h5>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="selectAllCheckbox" onclick="toggleSelectAll()">
                            <label class="form-check-label" for="selectAllCheckbox">
                                Select All
                            </label>
                        </div>
                    </div>
                    <div class="card-body">
                        <div id="loadingPosts" class="loading">
                            <div class="spinner-border text-primary" role="status">
                                <span class="visually-hidden">Loading...</span>
                            </div>
                            <p class="mt-2">Loading posts...</p>
                        </div>
                        
                        <div id="noPosts" class="no-posts" style="display: none;">
                            <i class="fas fa-newspaper fa-3x mb-3 text-muted"></i>
                            <h4>No posts found</h4>
                            <p class="text-muted">Try changing your filters or create a new post</p>
                        </div>
                        
                        <div id="postsContainer"></div>
                        
                        <!-- Pagination -->
                        <nav id="paginationContainer" class="mt-4" style="display: none;">
                            <ul class="pagination justify-content-center" id="pagination">
                            </ul>
                        </nav>
                    </div>
                </div>

                <!-- Bulk Actions -->
                <div class="selected-count" id="selectedCount">
                    <span id="selectedPostsCount">0</span> posts selected
                    <div class="btn-group ms-3">
                        <button class="btn btn-sm btn-success" onclick="bulkAction('activate')">
                            <i class="fas fa-check me-1"></i> Activate
                        </button>
                        <button class="btn btn-sm btn-warning" onclick="bulkAction('deactivate')">
                            <i class="fas fa-ban me-1"></i> Deactivate
                        </button>
                        <button class="btn btn-sm btn-danger" onclick="bulkAction('delete')">
                            <i class="fas fa-trash me-1"></i> Delete
                        </button>
                        <button class="btn btn-sm btn-secondary" onclick="clearSelection()">
                            <i class="fas fa-times me-1"></i> Clear
                        </button>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <!-- View Post Modal -->
    <div class="modal fade" id="viewPostModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Post Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="postDetailsContent">
                    <!-- Content loaded dynamically -->
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.6.0/jquery.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js"></script>
    
    <script>
        // Configuration
        const API_URL = 'https://swanstarvoice.online/admin_posts_api.php';
        let currentPage = 1;
        let totalPages = 1;
        let selectedPosts = new Set();
        
        // Admin credentials (should be from login in real scenario)
        const adminCredentials = {
            username: 'Admin',
            password: 'admin123'
        };

        // Initialize when page loads
        document.addEventListener('DOMContentLoaded', function() {
            updateAdminInfo();
            loadPosts();
            setupEventListeners();
        });

        function updateAdminInfo() {
            document.getElementById('adminUsername').textContent = adminCredentials.username;
        }

        function setupEventListeners() {
            // Search on enter
            document.getElementById('searchInput').addEventListener('keypress', function(e) {
                if (e.key === 'Enter') loadPosts();
            });
            
            // Auto-refresh every 30 seconds
            setInterval(loadPosts, 30000);
        }

        function loadPosts(page = 1) {
            currentPage = page;
            
            // Show loading
            document.getElementById('loadingPosts').style.display = 'block';
            document.getElementById('postsContainer').innerHTML = '';
            document.getElementById('noPosts').style.display = 'none';
            document.getElementById('paginationContainer').style.display = 'none';
            
            // Gather filters
            const filters = {
                page: page,
                limit: 10,
                search: document.getElementById('searchInput').value,
                user_id: document.getElementById('userIdInput').value,
                media_type: document.getElementById('mediaTypeSelect').value,
                status: document.getElementById('statusSelect').value,
                sort_by: document.getElementById('sortSelect').value,
                date_from: document.getElementById('dateFromInput').value,
                date_to: document.getElementById('dateToInput').value
            };
            
            // Build query string
            let queryString = Object.keys(filters)
                .filter(key => filters[key])
                .map(key => `${key}=${encodeURIComponent(filters[key])}`)
                .join('&');
            
            // Make API request
            fetch(`${API_URL}?${queryString}`, {
                method: 'GET',
                headers: {
                    'Authorization': 'Basic ' + btoa(`${adminCredentials.username}:${adminCredentials.password}`)
                }
            })
            .then(response => response.json())
            .then(data => {
                document.getElementById('loadingPosts').style.display = 'none';
                
                if (data.status === 'success') {
                    // Update statistics
                    updateStatistics(data.data.statistics);
                    
                    // Display posts
                    displayPosts(data.data.posts);
                    
                    // Update pagination
                    updatePagination(data.data.pagination);
                    
                    if (data.data.posts.length === 0) {
                        document.getElementById('noPosts').style.display = 'block';
                    }
                } else {
                    toastr.error(data.message || 'Error loading posts');
                    document.getElementById('noPosts').style.display = 'block';
                }
            })
            .catch(error => {
                document.getElementById('loadingPosts').style.display = 'none';
                document.getElementById('noPosts').style.display = 'block';
                toastr.error('Network error: ' + error.message);
            });
        }

        function updateStatistics(stats) {
            document.getElementById('totalPosts').textContent = stats.total_posts || 0;
            document.getElementById('activePosts').textContent = stats.active_posts || 0;
            document.getElementById('imagePosts').textContent = stats.image_posts || 0;
            document.getElementById('avgLikes').textContent = Math.round(stats.avg_likes || 0);
        }

        function displayPosts(posts) {
            const container = document.getElementById('postsContainer');
            container.innerHTML = '';
            
            posts.forEach(post => {
                const isSelected = selectedPosts.has(post.id);
                const postHtml = `
                    <div class="post-card border ${isSelected ? 'border-primary' : ''}">
                        <div class="row">
                            <div class="col-md-1">
                                <div class="form-check">
                                    <input class="form-check-input post-checkbox" type="checkbox" 
                                           data-post-id="${post.id}" 
                                           ${isSelected ? 'checked' : ''}
                                           onchange="togglePostSelection(${post.id})">
                                </div>
                            </div>
                            <div class="col-md-11">
                                <div class="d-flex justify-content-between align-items-start mb-3">
                                    <div class="d-flex align-items-center">
                                        <img src="${post.profile_url || 'https://via.placeholder.com/40'}" 
                                             class="user-avatar me-3" alt="User">
                                        <div>
                                            <h6 class="mb-0">${post.user_name || post.username}</h6>
                                            <small class="text-muted">
                                                @${post.username} • ID: ${post.user_id} • ${post.time_ago}
                                            </small>
                                            <br>
                                            <small class="text-muted">
                                                ${post.user_email} • ${post.user_country || 'Unknown'}
                                            </small>
                                        </div>
                                    </div>
                                    <span class="post-status-badge ${post.is_active ? 'status-active' : 'status-inactive'}">
                                        ${post.is_active ? 'Active' : 'Inactive'}
                                    </span>
                                </div>
                                
                                <p class="mb-2">${escapeHtml(post.caption || 'No caption')}</p>
                                
                                ${post.hashtags && post.hashtags.length > 0 ? `
                                    <div class="mb-3">
                                        ${post.hashtags.map(tag => `
                                            <span class="hashtag-badge">#${tag}</span>
                                        `).join('')}
                                    </div>
                                ` : ''}
                                
                                ${post.media_url && post.media_type !== 'text' ? `
                                    <div class="text-center mb-3">
                                        ${post.media_type === 'image' ? `
                                            <img src="${post.media_url}" class="post-media" 
                                                 alt="Post image" onclick="viewImage('${post.media_url}')"
                                                 style="cursor: pointer;">
                                        ` : ''}
                                        ${post.media_type === 'video' ? `
                                            ${post.media_preview ? `
                                                <img src="${post.media_preview}" class="post-media" 
                                                     alt="Video thumbnail" onclick="viewVideo('${post.media_url}')"
                                                     style="cursor: pointer;">
                                            ` : `
                                                <div class="post-media bg-light d-flex align-items-center justify-content-center">
                                                    <i class="fas fa-video fa-3x text-muted"></i>
                                                </div>
                                            `}
                                        ` : ''}
                                    </div>
                                ` : ''}
                                
                                <div class="row mb-3">
                                    <div class="col-md-4">
                                        <div class="d-flex align-items-center">
                                            <i class="fas fa-heart text-danger me-2"></i>
                                            <span class="me-3">${post.likes_count} Likes</span>
                                            
                                            <i class="fas fa-comment text-primary me-2"></i>
                                            <span>${post.comments_count} Comments</span>
                                        </div>
                                    </div>
                                    <div class="col-md-8 text-end">
                                        <button class="btn btn-sm btn-outline-primary action-btn" 
                                                onclick="viewPostDetails(${post.id})">
                                            <i class="fas fa-eye me-1"></i> View
                                        </button>
                                        ${post.is_active ? `
                                            <button class="btn btn-sm btn-warning action-btn" 
                                                    onclick="togglePostStatus(${post.id}, 0)">
                                                <i class="fas fa-ban me-1"></i> Deactivate
                                            </button>
                                        ` : `
                                            <button class="btn btn-sm btn-success action-btn" 
                                                    onclick="togglePostStatus(${post.id}, 1)">
                                                <i class="fas fa-check me-1"></i> Activate
                                            </button>
                                        `}
                                        <button class="btn btn-sm btn-danger action-btn" 
                                                onclick="deletePost(${post.id})">
                                            <i class="fas fa-trash me-1"></i> Delete
                                        </button>
                                    </div>
                                </div>
                                
                                ${post.comments_preview && post.comments_preview.length > 0 ? `
                                    <div class="border-top pt-3">
                                        <h6>Recent Comments:</h6>
                                        ${post.comments_preview.slice(0, 2).map(comment => `
                                            <div class="comment-box mb-2">
                                                <div class="d-flex justify-content-between">
                                                    <strong>${comment.user_name}</strong>
                                                    <small class="text-muted">${comment.formatted_date}</small>
                                                </div>
                                                <p class="mb-0">${escapeHtml(comment.comment)}</p>
                                            </div>
                                        `).join('')}
                                        ${post.comments_count > 2 ? `
                                            <small class="text-muted">
                                                + ${post.comments_count - 2} more comments
                                            </small>
                                        ` : ''}
                                    </div>
                                ` : ''}
                            </div>
                        </div>
                    </div>
                `;
                container.innerHTML += postHtml;
            });
        }

        function updatePagination(pagination) {
            if (pagination.pages <= 1) {
                document.getElementById('paginationContainer').style.display = 'none';
                return;
            }
            
            totalPages = pagination.pages;
            const paginationEl = document.getElementById('pagination');
            paginationEl.innerHTML = '';
            
            // Previous button
            const prevDisabled = currentPage <= 1 ? 'disabled' : '';
            paginationEl.innerHTML += `
                <li class="page-item ${prevDisabled}">
                    <a class="page-link" href="#" onclick="loadPosts(${currentPage - 1}); return false;">
                        <i class="fas fa-chevron-left"></i>
                    </a>
                </li>
            `;
            
            // Page numbers
            const startPage = Math.max(1, currentPage - 2);
            const endPage = Math.min(totalPages, currentPage + 2);
            
            for (let i = startPage; i <= endPage; i++) {
                const active = i === currentPage ? 'active' : '';
                paginationEl.innerHTML += `
                    <li class="page-item ${active}">
                        <a class="page-link" href="#" onclick="loadPosts(${i}); return false;">
                            ${i}
                        </a>
                    </li>
                `;
            }
            
            // Next button
            const nextDisabled = currentPage >= totalPages ? 'disabled' : '';
            paginationEl.innerHTML += `
                <li class="page-item ${nextDisabled}">
                    <a class="page-link" href="#" onclick="loadPosts(${currentPage + 1}); return false;">
                        <i class="fas fa-chevron-right"></i>
                    </a>
                </li>
            `;
            
            document.getElementById('paginationContainer').style.display = 'block';
        }

        function togglePostSelection(postId) {
            if (selectedPosts.has(postId)) {
                selectedPosts.delete(postId);
            } else {
                selectedPosts.add(postId);
            }
            updateSelectedCount();
            updateSelectAllCheckbox();
        }

        function toggleSelectAll() {
            const checkboxes = document.querySelectorAll('.post-checkbox');
            const selectAll = document.getElementById('selectAllCheckbox').checked;
            
            if (selectAll) {
                // Add all posts on current page to selection
                checkboxes.forEach(checkbox => {
                    const postId = parseInt(checkbox.dataset.postId);
                    selectedPosts.add(postId);
                    checkbox.checked = true;
                });
            } else {
                // Remove all posts from selection
                selectedPosts.clear();
                checkboxes.forEach(checkbox => checkbox.checked = false);
            }
            
            updateSelectedCount();
        }

        function updateSelectAllCheckbox() {
            const checkboxes = document.querySelectorAll('.post-checkbox');
            const allSelected = checkboxes.length > 0 && 
                               Array.from(checkboxes).every(cb => cb.checked);
            document.getElementById('selectAllCheckbox').checked = allSelected;
        }

        function updateSelectedCount() {
            const count = selectedPosts.size;
            document.getElementById('selectedPostsCount').textContent = count;
            
            if (count > 0) {
                document.getElementById('selectedCount').style.display = 'flex';
            } else {
                document.getElementById('selectedCount').style.display = 'none';
            }
        }

        function clearSelection() {
            selectedPosts.clear();
            document.querySelectorAll('.post-checkbox').forEach(cb => cb.checked = false);
            document.getElementById('selectAllCheckbox').checked = false;
            updateSelectedCount();
        }

        function bulkAction(action) {
            if (selectedPosts.size === 0) {
                toastr.warning('Please select posts first');
                return;
            }
            
            if (action === 'delete' && !confirm(`Are you sure you want to delete ${selectedPosts.size} posts? This action cannot be undone.`)) {
                return;
            }
            
            fetch(API_URL, {
                method: 'POST',
                headers: {
                    'Authorization': 'Basic ' + btoa(`${adminCredentials.username}:${adminCredentials.password}`),
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    action: 'bulk_update',
                    post_ids: Array.from(selectedPosts),
                    action: action
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.status === 'success') {
                    toastr.success(data.message);
                    clearSelection();
                    loadPosts(currentPage);
                } else {
                    toastr.error(data.message);
                }
            })
            .catch(error => {
                toastr.error('Error: ' + error.message);
            });
        }

        function togglePostStatus(postId, status) {
            fetch(API_URL, {
                method: 'POST',
                headers: {
                    'Authorization': 'Basic ' + btoa(`${adminCredentials.username}:${adminCredentials.password}`),
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    action: 'update_post_status',
                    post_id: postId,
                    is_active: status
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.status === 'success') {
                    toastr.success(data.message);
                    loadPosts(currentPage);
                } else {
                    toastr.error(data.message);
                }
            })
            .catch(error => {
                toastr.error('Error: ' + error.message);
            });
        }

        function deletePost(postId) {
            if (!confirm('Are you sure you want to delete this post? This action cannot be undone.')) {
                return;
            }
            
            fetch(API_URL, {
                method: 'DELETE',
                headers: {
                    'Authorization': 'Basic ' + btoa(`${adminCredentials.username}:${adminCredentials.password}`),
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    post_id: postId
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.status === 'success') {
                    toastr.success(data.message);
                    loadPosts(currentPage);
                } else {
                    toastr.error(data.message);
                }
            })
            .catch(error => {
                toastr.error('Error: ' + error.message);
            });
        }

        function viewPostDetails(postId) {
            // Load post details via AJAX and show in modal
            fetch(`${API_URL}?post_id=${postId}`, {
                method: 'GET',
                headers: {
                    'Authorization': 'Basic ' + btoa(`${adminCredentials.username}:${adminCredentials.password}`)
                }
            })
            .then(response => response.json())
            .then(data => {
                if (data.status === 'success' && data.data.posts && data.data.posts.length > 0) {
                    const post = data.data.posts[0];
                    const modalContent = document.getElementById('postDetailsContent');
                    
                    modalContent.innerHTML = `
                        <div class="row">
                            <div class="col-md-8">
                                <div class="mb-4">
                                    <h5>Post Content</h5>
                                    <p>${escapeHtml(post.caption || 'No caption')}</p>
                                    
                                    ${post.media_url && post.media_type === 'image' ? `
                                        <img src="${post.media_url}" class="img-fluid rounded" alt="Post image">
                                    ` : ''}
                                    
                                    ${post.media_url && post.media_type === 'video' ? `
                                        <div class="ratio ratio-16x9">
                                            <iframe src="${post.media_url}" allowfullscreen></iframe>
                                        </div>
                                    ` : ''}
                                </div>
                                
                                ${post.hashtags && post.hashtags.length > 0 ? `
                                    <div class="mb-4">
                                        <h5>Hashtags</h5>
                                        ${post.hashtags.map(tag => `
                                            <span class="hashtag-badge me-2">#${tag}</span>
                                        `).join('')}
                                    </div>
                                ` : ''}
                            </div>
                            
                            <div class="col-md-4">
                                <div class="card">
                                    <div class="card-header">
                                        <h6 class="mb-0">Post Information</h6>
                                    </div>
                                    <div class="card-body">
                                        <table class="table table-sm">
                                            <tr>
                                                <td><strong>Post ID:</strong></td>
                                                <td>${post.id}</td>
                                            </tr>
                                            <tr>
                                                <td><strong>Status:</strong></td>
                                                <td>
                                                    <span class="post-status-badge ${post.is_active ? 'status-active' : 'status-inactive'}">
                                                        ${post.is_active ? 'Active' : 'Inactive'}
                                                    </span>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td><strong>Visibility:</strong></td>
                                                <td>${post.visibility}</td>
                                            </tr>
                                            <tr>
                                                <td><strong>Created:</strong></td>
                                                <td>${post.formatted_date}</td>
                                            </tr>
                                            <tr>
                                                <td><strong>Likes:</strong></td>
                                                <td>${post.likes_count}</td>
                                            </tr>
                                            <tr>
                                                <td><strong>Comments:</strong></td>
                                                <td>${post.comments_count}</td>
                                            </tr>
                                        </table>
                                    </div>
                                </div>
                                
                                <div class="card mt-3">
                                    <div class="card-header">
                                        <h6 class="mb-0">User Information</h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="d-flex align-items-center mb-3">
                                            <img src="${post.profile_url || 'https://via.placeholder.com/50'}" 
                                                 class="user-avatar me-3">
                                            <div>
                                                <h6 class="mb-0">${post.user_name}</h6>
                                                <small class="text-muted">@${post.username}</small>
                                            </div>
                                        </div>
                                        <table class="table table-sm">
                                            <tr>
                                                <td><strong>User ID:</strong></td>
                                                <td>${post.user_id}</td>
                                            </tr>
                                            <tr>
                                                <td><strong>Email:</strong></td>
                                                <td>${post.user_email || 'N/A'}</td>
                                            </tr>
                                            <tr>
                                                <td><strong>Country:</strong></td>
                                                <td>${post.user_country || 'N/A'}</td>
                                            </tr>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    `;
                    
                    const modal = new bootstrap.Modal(document.getElementById('viewPostModal'));
                    modal.show();
                } else {
                    toastr.error('Failed to load post details');
                }
            })
            .catch(error => {
                toastr.error('Error: ' + error.message);
            });
        }

        function resetFilters() {
            document.getElementById('searchInput').value = '';
            document.getElementById('userIdInput').value = '';
            document.getElementById('mediaTypeSelect').value = 'all';
            document.getElementById('statusSelect').value = 'all';
            document.getElementById('sortSelect').value = 'newest';
            document.getElementById('dateFromInput').value = '';
            document.getElementById('dateToInput').value = '';
            loadPosts(1);
        }

        function exportToCSV() {
            toastr.info('Export feature coming soon!');
        }

        function showPostModal() {
            toastr.info('Create post feature coming soon!');
        }

        function viewImage(url) {
            window.open(url, '_blank');
        }

        function viewVideo(url) {
            window.open(url, '_blank');
        }

        function logout() {
            if (confirm('Are you sure you want to logout?')) {
                // In real scenario, clear session and redirect
                toastr.info('Logged out successfully');
                setTimeout(() => {
                    window.location.href = 'login.html';
                }, 1000);
            }
        }

        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }
    </script>
</body>
</html>















<?php
foot();
?>
















