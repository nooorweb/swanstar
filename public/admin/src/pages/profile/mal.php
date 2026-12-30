<?php
include_once __DIR__ . '/../../config.php';  
include_once __DIR__ . '/../../function.php';

$mall_form_flash = $_SESSION['mall_form_flash'] ?? null;
unset($_SESSION['mall_form_flash']);

head();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mall Management System - Debug Mode</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary-color: #0d121f9c;
            --secondary-color: #e83e8c;
            --success-color: #198754;
            --warning-color: #ffc107;
            --danger-color: #dc3545;
            --light-color: #f8f9fa;
            --dark-color: #212529;
        }
        
        body {
            background-color: #f5f7fb;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        .sidebar {
            background: linear-gradient(135deg, var(--primary-color), #5a2d9c);
            color: white;
            min-height: 100vh;
            box-shadow: 3px 0 10px rgba(0, 0, 0, 0.1);
        }
        
        .sidebar .nav-link {
            color: rgba(255, 255, 255, 0.8);
            padding: 12px 20px;
            margin: 5px 0;
            border-radius: 8px;
            transition: all 0.3s;
        }
        
        .sidebar .nav-link:hover, .sidebar .nav-link.active {
            background-color: rgba(255, 255, 255, 0.1);
            color: white;
        }
        
        .sidebar .nav-link i {
            margin-right: 10px;
            width: 20px;
            text-align: center;
        }
        
        .main-content {
            padding: 20px;
        }
        
        .card {
            border-radius: 12px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
            border: none;
            margin-bottom: 20px;
            transition: transform 0.3s;
        }
        
        .card:hover {
            transform: translateY(-5px);
        }
        
        .card-header {
            background-color: white;
            border-bottom: 1px solid #eee;
            font-weight: 600;
            padding: 15px 20px;
            border-radius: 12px 12px 0 0 !important;
        }
        
        .stats-card {
            text-align: center;
            padding: 20px;
        }
        
        .stats-card i {
            font-size: 2.5rem;
            margin-bottom: 15px;
            opacity: 0.8;
        }
        
        .stats-card .count {
            font-size: 2rem;
            font-weight: 700;
            margin: 10px 0;
        }
        
        .stats-card .label {
            color: #6c757d;
            font-size: 0.9rem;
        }
        
        .category-badge {
            font-size: 0.75rem;
            padding: 5px 10px;
            border-radius: 20px;
        }
        
        .item-card {
            border: 1px solid #eaeaea;
            border-radius: 10px;
            overflow: hidden;
            transition: all 0.3s;
            height: 100%;
        }
        
        .item-card:hover {
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
        }
        
        .item-image {
            height: 180px;
            background-color: #f8f9fa;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
        }
        
        .item-image img {
            max-height: 100%;
            max-width: 100%;
            object-fit: contain;
        }
        
        .item-details {
            padding: 15px;
        }
        
        .item-name {
            font-weight: 600;
            font-size: 1.1rem;
            margin-bottom: 5px;
        }
        
        .item-price {
            font-weight: 700;
            color: var(--primary-color);
            font-size: 1.2rem;
        }

        .diamond-price-inline {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            white-space: nowrap;
            vertical-align: middle;
        }

        .diamond-price-inline .fa-gem {
            color: #20c9ff;
            font-size: 0.9em;
            line-height: 1;
        }

        .diamond-price-row {
            display: flex;
            align-items: center;
            gap: 6px;
            flex-wrap: nowrap;
            white-space: nowrap;
        }

        .input-group-text .fa-gem {
            color: #20c9ff;
        }
        
        .item-validity {
            color: #6c757d;
            font-size: 0.9rem;
        }
        
        .action-buttons .btn {
            margin-right: 5px;
            margin-bottom: 5px;
        }
        
        .status-badge {
            font-size: 0.75rem;
            padding: 5px 10px;
            border-radius: 20px;
        }
        
        .form-section {
            background-color: white;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
        }
        
        .preview-image {
            max-width: 200px;
            max-height: 200px;
            border: 1px dashed #ddd;
            border-radius: 8px;
            padding: 10px;
            margin-top: 10px;
        }
        
        .file-upload-area {
            border: 2px dashed #dee2e6;
            border-radius: 8px;
            padding: 20px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .file-upload-area:hover {
            border-color: var(--primary-color);
            background-color: rgba(111, 66, 193, 0.05);
        }
        
        .file-upload-area i {
            font-size: 2rem;
            color: #6c757d;
            margin-bottom: 10px;
        }
        
        .category-filter {
            margin-bottom: 20px;
        }
        
        .category-filter .btn {
            margin-right: 5px;
            margin-bottom: 5px;
        }
        
        .loading-spinner {
            display: inline-block;
            width: 2rem;
            height: 2rem;
            border: 0.25em solid currentColor;
            border-right-color: transparent;
            border-radius: 50%;
            animation: spinner-border 0.75s linear infinite;
        }
        
        @keyframes spinner-border {
            to { transform: rotate(360deg); }
        }
        
        .toast-container {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 1055;
        }
        
        .toast {
            box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.15);
        }
        
        .debug-panel {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            background: #1e1e1e;
            color: #00ff00;
            font-family: monospace;
            font-size: 12px;
            max-height: 200px;
            overflow-y: auto;
            padding: 10px;
            border-top: 1px solid #333;
            z-index: 9999;
        }
        
        .debug-toggle {
            position: fixed;
            bottom: 210px;
            right: 20px;
            z-index: 10000;
        }
    </style>
</head>
<body>
    <div class="">
        <div class="row">
            <!-- Sidebar -->
            <div class="col-md-3 col-lg-2 sidebar p-0">
                <div class="d-flex flex-column p-3">
                    <div class="text-center mb-4">
                        <h4 class="fw-bold">Mall Manager</h4>
                        <p class="text-light small">Debug Mode Active</p>
                    </div>
                    
                    <ul class="nav nav-pills flex-column mb-auto">
                        <li class="nav-item">
                            <a href="#" class="nav-link active" id="nav-dashboard">
                                <i class="fas fa-tachometer-alt"></i> Dashboard
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="#" class="nav-link" id="nav-items">
                                <i class="fas fa-shopping-bag"></i> Mall Items
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="#" class="nav-link" id="nav-categories">
                                <i class="fas fa-tags"></i> Categories
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="#" class="nav-link" id="nav-add-item">
                                <i class="fas fa-plus-circle"></i> Add New Item
                            </a>
                        </li>
                    </ul>
                    
                    <div class="mt-auto pt-3 border-top">
                        <div class="d-flex align-items-center">
                            <div>
                                <h6 class="mb-0">Admin User</h6>
                                <small class="text-light">Debug Mode</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Main Content -->
            <div class="col-md-9 col-lg-10 main-content">
                <!-- Dashboard Section -->
                <div id="dashboard-section">
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <h2 class="fw-bold">Mall Management Dashboard</h2>
                        <div class="d-flex">
                            <button class="btn btn-primary me-2" id="refresh-data">
                                <i class="fas fa-sync-alt me-1"></i> Refresh Data
                            </button>
                        </div>
                    </div>
                    
                    <!-- Stats Cards -->
                    <div class="row mb-4">
                        <div class="col-md-3">
                            <div class="card stats-card text-primary">
                                <i class="fas fa-shopping-bag"></i>
                                <div class="count" id="total-items">0</div>
                                <div class="label">Total Items</div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card stats-card text-success">
                                <i class="fas fa-check-circle"></i>
                                <div class="count" id="active-items">0</div>
                                <div class="label">Active Items</div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card stats-card text-warning">
                                <i class="fas fa-tags"></i>
                                <div class="count" id="total-categories">0</div>
                                <div class="label">Categories</div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card stats-card text-info">
                                <i class="fas fa-chart-line"></i>
                                <div class="count" id="featured-items">0</div>
                                <div class="label">Featured Items</div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Recent Items -->
                    <div class="card">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h5 class="mb-0">Recent Items</h5>
                            <a href="#" class="btn btn-sm btn-outline-primary" id="view-all-items">View All</a>
                        </div>
                        <div class="card-body">
                            <div class="row" id="recent-items-container">
                                <!-- Recent items will be loaded here -->
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Items Section -->
                <div id="items-section" class="d-none">
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <h2 class="fw-bold">Mall Items Management</h2>
                        <div class="d-flex">
                            <button class="btn btn-primary me-2" id="add-item-btn">
                                <i class="fas fa-plus me-1"></i> Add New Item
                            </button>
                            <button class="btn btn-outline-secondary" id="refresh-items">
                                <i class="fas fa-sync-alt me-1"></i> Refresh
                            </button>
                        </div>
                    </div>
                    
                    <!-- Filters -->
                    <div class="category-filter">
                        <button class="btn btn-outline-primary active" data-category="">All Items</button>
                        <button class="btn btn-outline-primary" data-category="headwear">Headwear</button>
                        <button class="btn btn-outline-primary" data-category="ride">Ride</button>
                        <button class="btn btn-outline-primary" data-category="unique_id">Unique ID</button>
                        <button class="btn btn-outline-primary" data-category="business_card">Business Card</button>
                        <button class="btn btn-outline-primary" data-category="bubble">Bubble</button>
                        <button class="btn btn-outline-primary" data-category="theme">Theme</button>
                        <button class="btn btn-outline-primary" data-category="room_headwear">Room Headwear</button>
                    </div>
                    
                    <!-- Items Grid -->
                    <div class="row" id="items-container">
                        <!-- Items will be loaded here -->
                    </div>
                </div>
                
                <!-- Categories Section -->
                <div id="categories-section" class="d-none">
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <h2 class="fw-bold">Categories Management</h2>
                        <button class="btn btn-outline-secondary" id="refresh-categories">
                            <i class="fas fa-sync-alt me-1"></i> Refresh
                        </button>
                    </div>
                    
                    <div class="row" id="categories-container">
                        <!-- Categories will be loaded here -->
                    </div>
                </div>
                
                <!-- Add/Edit Item Section -->
                <div id="add-item-section" class="d-none">
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <h2 class="fw-bold" id="form-title">Add New Mall Item</h2>
                        <button class="btn btn-outline-secondary" id="back-to-items">
                            <i class="fas fa-arrow-left me-1"></i> Back to Items
                        </button>
                    </div>
                    
                    <div class="form-section">
                        <form id="item-form" method="post" enctype="multipart/form-data">
                            <input type="hidden" id="item-id" name="item_id" value="">
                            
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label for="item-name" class="form-label">Item Name *</label>
                                        <input type="text" class="form-control" id="item-name" name="item_name" required>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label for="category" class="form-label">Category *</label>
                                        <select class="form-select" id="category" name="category" required>
                                            <option value="">Select Category</option>
                                            <option value="headwear">Headwear</option>
                                            <option value="ride">Ride</option>
                                            <option value="unique_id">Unique ID</option>
                                            <option value="business_card">Business Card</option>
                                            <option value="bubble">Bubble</option>
                                            <option value="theme">Theme</option>
                                            <option value="room_headwear">Room Headwear</option>
                                        </select>
                                    </div>
                                    
                                    <!-- <div class="mb-3">
                                        <label for="price" class="form-label">Price *</label>
                                        <div class="input-group">
                                            <span class="input-group-text"><i class="fas fa-gem"></i></span>
                                            <input type="number" class="form-control" id="price" min="0" step="0.01" required>
                                        </div>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label for="validity-days" class="form-label">Validity (Days) *</label>
                                        <input type="number" class="form-control" id="validity-days" min="1" required>
                                    </div> -->
                                    <!-- NEW CODE (Replace with this): -->
<div class="mb-3">
    <label for="price-7-days" class="form-label">Price for 7 Days *</label>
    <div class="input-group">
        <span class="input-group-text"><i class="fas fa-gem"></i></span>
        <input type="number" class="form-control" id="price-7-days" name="price_7_days" min="0" step="0.01">
    </div>
</div>

<div class="mb-3">
    <label for="price-30-days" class="form-label">Price for 30 Days *</label>
    <div class="input-group">
        <span class="input-group-text"><i class="fas fa-gem"></i></span>
        <input type="number" class="form-control" id="price-30-days" name="price_30_days" min="0" step="0.01">
    </div>
</div>
<div class="mb-3">
    <label for="price" class="form-label">Fixed Price</label>
    <input type="number" class="form-control" id="price" name="price" min="0" step="0.01">
</div>
<div class="mb-3">
    <label for="validity-days" class="form-label">Fixed Validity (Days)</label>
    <input type="number" class="form-control" id="validity-days" name="validity_days" min="1">
</div>
<div class="form-check mb-2">
    <input class="form-check-input" type="checkbox" id="is-visible" name="is_visible" value="1" checked>
    <label class="form-check-label" for="is-visible">Visible in app store</label>
</div>
<div class="form-check mb-3">
    <input class="form-check-input" type="checkbox" id="is-free" name="is_free" value="1">
    <label class="form-check-label" for="is-free">Free to claim</label>
</div>
                                </div>
                                
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Item Image</label>
                                        <div class="file-upload-area" id="image-upload-area">
                                            <i class="fas fa-cloud-upload-alt"></i>
                                            <p>Click to upload item image</p>
                                            <small class="text-muted">PNG, JPG, GIF, WEBP up to 5MB</small>
                                            <input type="file" class="d-none" id="image-file" name="image_file" accept="image/*">
                                        </div>
                                        <div id="image-preview" class="mt-2"></div>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label class="form-label">Animation — SVGA or MP4 (Optional)</label>
                                        <div class="file-upload-area" id="svga-upload-area">
                                            <i class="fas fa-film"></i>
                                            <p>Click to upload SVGA or MP4</p>
                                            <small class="text-muted">Upload one file only (.svga or .mp4, up to 10MB)</small>
                                            <input type="file" class="d-none" id="svga-file" name="svga_file" accept=".svga,.mp4,.webp,.gif,.png,video/mp4,image/*">
                                        </div>
                                        <div id="svga-preview" class="mt-2"></div>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="mb-3">
                                <label for="description" class="form-label">Description</label>
                                <textarea class="form-control" id="description" name="description" rows="3"></textarea>
                            </div>
                            
                            <div class="mb-3" id="status-section">
                                <label for="status" class="form-label">Status</label>
                                <select class="form-select" id="status" name="status">
                                    <option value="active">Active</option>
                                    <option value="inactive">Inactive</option>
                                </select>
                            </div>
                            
                            <div class="d-flex justify-content-end">
                                <button type="button" class="btn btn-secondary me-2" id="cancel-form">Cancel</button>
                                <button type="submit" class="btn btn-primary" id="submit-form">
                                    <i class="fas fa-save me-1"></i> Save Item
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Debug Panel -->
    <button class="btn btn-warning debug-toggle" id="toggle-debug">
        <i class="fas fa-bug"></i> Toggle Debug
    </button>
    <div class="debug-panel" id="debug-panel" style="display: none;">
        <div id="debug-log"></div>
    </div>
    
    <!-- Toast Container for Notifications -->
    <div class="toast-container"></div>
    
    <!-- Delete Confirmation Modal -->
    <div class="modal fade" id="deleteModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Confirm Deletion</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p>Are you sure you want to delete this item? This action cannot be undone.</p>
                    <p><strong id="delete-item-name"></strong></p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-danger" id="confirm-delete">Delete</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // =============================================
        // DEBUG UTILITIES - MAXIMUM LOGGING
        // =============================================
        console.log("🟢 [DEBUG INIT] Starting Mall Management System with MAXIMUM DEBUG LOGGING");
        
        // Debug logging function with maximum detail
        function serializeDebugData(data) {
            if (data instanceof Error) {
                return {
                    name: data.name,
                    message: data.message,
                    stack: data.stack || ''
                };
            }

            if (Array.isArray(data)) {
                return data.map(serializeDebugData);
            }

            if (data && typeof data === 'object') {
                const serialized = {};
                Object.keys(data).forEach(key => {
                    serialized[key] = serializeDebugData(data[key]);
                });
                return serialized;
            }

            return data;
        }

        function debugLog(component, action, message, data = null) {
            const timestamp = new Date().toISOString();
            const logMessage = `[${timestamp}] [${component}] ${action}: ${message}`;
            const serializedData = serializeDebugData(data);
            
            // Console logging
            console.log(`🔹 ${logMessage}`);
            if (serializedData) {
                console.log(`🔹 [${component}] Data:`, serializedData);
            }
            
            // Debug panel logging
            const debugLog = document.getElementById('debug-log');
            if (debugLog) {
                const logEntry = document.createElement('div');
                logEntry.textContent = logMessage;
                debugLog.appendChild(logEntry);
                debugLog.scrollTop = debugLog.scrollHeight;
            }

            const shouldSendToServer = (
                action.includes('ERROR') ||
                action === 'API_ERROR' ||
                action === 'API_PARSE_ERROR' ||
                action === 'API_RAW_RESPONSE' ||
                action === 'API_REQUEST' ||
                action === 'SUBMIT'
            );

            if (shouldSendToServer) {
                const payload = {
                    level: action.includes('ERROR') || action === 'API_ERROR' || action === 'API_PARSE_ERROR' ? 'error' : 'info',
                    component,
                    action,
                    message,
                    context: serializedData,
                    page: 'mal.php',
                    url: window.location.href
                };

                const body = JSON.stringify(payload);
                fetch(`${window.ADMIN_APP_CONFIG.apiBaseUrl}/admin/src/log_mall_frontend.php`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json'
                    },
                    body
                }).catch(() => {});
            }
        }
        
        // API Configuration
        const API_CONFIG = {
            BASE_URL: window.ADMIN_APP_CONFIG.apiBaseUrl,
            AUTH_TOKEN: '<CHANGE_ME>',
            ENDPOINTS: {
                MALL_MANAGEMENT: '/mall_management.php'
            }
        };
        const SERVER_FLASH = <?php echo json_encode($mall_form_flash, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>;
        const MAX_IMAGE_FILE_SIZE = 10 * 1024 * 1024;
        const MAX_SVGA_FILE_SIZE = 10 * 1024 * 1024;
        const ALLOWED_ANIMATION_EXTENSIONS = ['svga', 'mp4', 'webp', 'gif', 'png'];

        function isMp4Animation(urlOrName) {
            return String(urlOrName || '').toLowerCase().endsWith('.mp4');
        }

        function getAnimationPreviewIcon(fileName) {
            return isMp4Animation(fileName) ? 'fas fa-file-video text-danger' : 'fas fa-file-code text-primary';
        }

        function getAnimationTypeLabel(fileName) {
            return isMp4Animation(fileName) ? 'MP4' : 'SVGA';
        }
        
        debugLog("CONFIG", "LOAD", "API Configuration loaded", API_CONFIG);

        // Global variables
        let currentItems = [];
        let currentCategories = [];
        let currentEditingItem = null;
        let deleteItemId = null;

        debugLog("GLOBAL", "INIT", "Global variables initialized");

        // DOM Elements
        const dashboardSection = document.getElementById('dashboard-section');
        const itemsSection = document.getElementById('items-section');
        const categoriesSection = document.getElementById('categories-section');
        const addItemSection = document.getElementById('add-item-section');
        
        debugLog("DOM", "INIT", "DOM elements cached", {
            dashboardSection: !!dashboardSection,
            itemsSection: !!itemsSection,
            categoriesSection: !!categoriesSection,
            addItemSection: !!addItemSection
        });

        // =============================================
        // EVENT LISTENERS SETUP
        // =============================================
        debugLog("EVENTS", "SETUP", "Setting up event listeners");
        
        // Navigation
        document.getElementById('nav-dashboard').addEventListener('click', () => {
            debugLog("NAV", "CLICK", "Dashboard navigation clicked");
            showSection('dashboard');
        });
        document.getElementById('nav-items').addEventListener('click', () => {
            debugLog("NAV", "CLICK", "Items navigation clicked");
            showSection('items');
        });
        document.getElementById('nav-categories').addEventListener('click', () => {
            debugLog("NAV", "CLICK", "Categories navigation clicked");
            showSection('categories');
        });
        document.getElementById('nav-add-item').addEventListener('click', () => {
            debugLog("NAV", "CLICK", "Add Item navigation clicked");
            showSection('add-item');
        });
        document.getElementById('view-all-items').addEventListener('click', (e) => {
            e.preventDefault();
            debugLog("NAV", "CLICK", "View All Items clicked");
            showSection('items');
        });
        document.getElementById('add-item-btn').addEventListener('click', () => {
            debugLog("NAV", "CLICK", "Add Item button clicked");
            showSection('add-item');
        });
        document.getElementById('back-to-items').addEventListener('click', () => {
            debugLog("NAV", "CLICK", "Back to Items clicked");
            showSection('items');
        });
        document.getElementById('cancel-form').addEventListener('click', () => {
            debugLog("FORM", "CLICK", "Cancel form clicked");
            showSection('items');
        });

        // Refresh buttons
        document.getElementById('refresh-data').addEventListener('click', () => {
            debugLog("DASHBOARD", "CLICK", "Refresh data clicked");
            loadDashboardData();
        });
        document.getElementById('refresh-items').addEventListener('click', () => {
            debugLog("ITEMS", "CLICK", "Refresh items clicked");
            loadItems();
        });
        document.getElementById('refresh-categories').addEventListener('click', () => {
            debugLog("CATEGORIES", "CLICK", "Refresh categories clicked");
            loadCategories();
        });

        // Category filters
        document.querySelectorAll('.category-filter .btn').forEach(btn => {
            btn.addEventListener('click', function() {
                const category = this.getAttribute('data-category');
                debugLog("FILTER", "CLICK", `Category filter clicked: ${category}`);
                
                document.querySelectorAll('.category-filter .btn').forEach(b => b.classList.remove('active'));
                this.classList.add('active');
                filterItemsByCategory(category);
            });
        });

        // File upload handling
        document.getElementById('image-upload-area').addEventListener('click', () => {
            debugLog("UPLOAD", "CLICK", "Image upload area clicked");
            document.getElementById('image-file').click();
        });
        
        document.getElementById('svga-upload-area').addEventListener('click', () => {
            debugLog("UPLOAD", "CLICK", "SVGA upload area clicked");
            document.getElementById('svga-file').click();
        });
        
        document.getElementById('image-file').addEventListener('change', handleImageUpload);
        document.getElementById('svga-file').addEventListener('change', handleSvgaUpload);

        // Form submission
        document.getElementById('item-form').addEventListener('submit', handleFormSubmit);

        // Delete modal
        const deleteModal = new bootstrap.Modal(document.getElementById('deleteModal'));
        document.getElementById('confirm-delete').addEventListener('click', confirmDelete);

        // Debug panel toggle
        document.getElementById('toggle-debug').addEventListener('click', () => {
            const debugPanel = document.getElementById('debug-panel');
            debugPanel.style.display = debugPanel.style.display === 'none' ? 'block' : 'none';
            debugLog("DEBUG", "TOGGLE", "Debug panel toggled");
        });

        debugLog("EVENTS", "COMPLETE", "All event listeners set up successfully");

        // =============================================
        // INITIALIZATION
        // =============================================
        document.addEventListener('DOMContentLoaded', function() {
            debugLog("APP", "INIT", "DOM Content Loaded - Initializing application");
            console.log("🔹 [DEBUG] DOM fully loaded and parsed");
            loadDashboardData();

            if (SERVER_FLASH && typeof SERVER_FLASH === 'object') {
                if (SERVER_FLASH.status === 'success') {
                    showToast(SERVER_FLASH.message || 'Mall item saved successfully', 'success');
                    try {
                        showSection('items');
                        loadItems();
                        loadDashboardData();
                    } catch (flashError) {
                        debugLog("FORM", "FLASH_REFRESH_ERROR", "Saved via redirect fallback, but refresh failed", {
                            error: flashError.message
                        });
                    }
                } else {
                    showToast(SERVER_FLASH.message || 'Failed to save item', 'error');
                }
            }
        });

        // =============================================
        // CORE FUNCTIONS WITH MAXIMUM DEBUG LOGGING
        // =============================================

        function formatMallPriceWithDiamond(value) {
            return `<span class="diamond-price-inline"><i class="fas fa-gem"></i><span>${formatMallPrice(value)}</span></span>`;
        }

        function formatMallPrice(value) {
            if (value === null || value === undefined || value === '') {
                return '0.00';
            }

            const stringValue = String(value).trim();
            if (/^\d+(?:\.\d{1,2})?$/.test(stringValue)) {
                return stringValue.includes('.') ? stringValue : `${stringValue}.00`;
            }

            const numericValue = Number(stringValue);
            if (Number.isFinite(numericValue)) {
                return numericValue.toFixed(2);
            }

            debugLog("PRICE", "FORMAT_FALLBACK", "Using raw price value because numeric formatting failed", { value });
            return stringValue;
        }

        // Section navigation
        function showSection(section) {
            debugLog("NAVIGATION", "SHOW_SECTION", `Showing section: ${section}`);
            
            // Hide all sections
            dashboardSection.classList.add('d-none');
            itemsSection.classList.add('d-none');
            categoriesSection.classList.add('d-none');
            addItemSection.classList.add('d-none');
            
            debugLog("NAVIGATION", "HIDE_SECTIONS", "All sections hidden");
            
            // Update navigation
            document.querySelectorAll('.sidebar .nav-link').forEach(link => {
                link.classList.remove('active');
            });
            
            debugLog("NAVIGATION", "UPDATE_NAV", "Navigation links reset");
            
            // Show selected section and update navigation
            switch(section) {
                case 'dashboard':
                    dashboardSection.classList.remove('d-none');
                    document.getElementById('nav-dashboard').classList.add('active');
                    debugLog("NAVIGATION", "SWITCH", "Dashboard section activated");
                    loadDashboardData();
                    break;
                case 'items':
                    itemsSection.classList.remove('d-none');
                    document.getElementById('nav-items').classList.add('active');
                    debugLog("NAVIGATION", "SWITCH", "Items section activated");
                    loadItems();
                    break;
                case 'categories':
                    categoriesSection.classList.remove('d-none');
                    document.getElementById('nav-categories').classList.add('active');
                    debugLog("NAVIGATION", "SWITCH", "Categories section activated");
                    loadCategories();
                    break;
                case 'add-item':
                    addItemSection.classList.remove('d-none');
                    document.getElementById('nav-add-item').classList.add('active');
                    debugLog("NAVIGATION", "SWITCH", "Add Item section activated");
                    resetForm();
                    break;
            }
            
            debugLog("NAVIGATION", "COMPLETE", `Section ${section} displayed successfully`);
        }

        // Load dashboard data
        function loadDashboardData() {
            debugLog("DASHBOARD", "LOAD_DATA", "Loading dashboard data");
            
            // Show loading state
            document.getElementById('total-items').innerHTML = '<span class="loading-spinner"></span>';
            document.getElementById('active-items').innerHTML = '<span class="loading-spinner"></span>';
            document.getElementById('total-categories').innerHTML = '<span class="loading-spinner"></span>';
            document.getElementById('featured-items').innerHTML = '<span class="loading-spinner"></span>';
            
            debugLog("DASHBOARD", "UI_UPDATE", "Loading spinners displayed");
            
            // Load all items for dashboard
            const requestBody = {
                action: 'get_all_items',
                admin_id: 1
            };
            
            debugLog("DASHBOARD", "API_REQUEST", "Making API request", requestBody);
            
            fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.MALL_MANAGEMENT}`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify(requestBody)
            })
            .then(response => {
                debugLog("DASHBOARD", "API_RESPONSE", "Received API response", {
                    status: response.status,
                    statusText: response.statusText,
                    ok: response.ok
                });
                return response.json();
            })
            .then(data => {
                debugLog("DASHBOARD", "API_DATA", "API data received", data);
                
                if (data.status === 'success') {
                    currentItems = data.data.mall_items || [];
                    debugLog("DASHBOARD", "DATA_PROCESS", "Items data processed", {
                        itemCount: currentItems.length,
                        items: currentItems
                    });
                    
                    updateDashboardStats(currentItems);
                    displayRecentItems(currentItems);
                    
                    debugLog("DASHBOARD", "COMPLETE", "Dashboard data loaded successfully");
                } else {
                    debugLog("DASHBOARD", "API_ERROR", "API returned error status", data);
                    throw new Error(data.message || 'Failed to fetch items');
                }
            })
            .catch(error => {
                debugLog("DASHBOARD", "ERROR", "Error loading dashboard data", error);
                console.error('❌ [DASHBOARD] Error loading items:', error);
                showToast('Failed to load dashboard data: ' + error.message, 'error');
            });
        }

        // Update dashboard statistics
        function updateDashboardStats(items) {
            debugLog("DASHBOARD", "UPDATE_STATS", "Updating dashboard statistics", {
                totalItems: items.length
            });
            
            const totalItems = items.length;
            const activeItems = items.filter(item => item.status === 'active').length;
            
            debugLog("DASHBOARD", "STATS_CALC", "Active items calculated", { activeItems });
            
            // Count categories
            const categories = [...new Set(items.map(item => item.category))];
            const totalCategories = categories.length;
            
            debugLog("DASHBOARD", "STATS_CALC", "Categories calculated", {
                categories: categories,
                totalCategories: totalCategories
            });
            
           // NEW: You might want to change this logic based on new pricing
const featuredItems = items.filter(item => {
    const price7 = Number(item.price_7_days);
    const price30 = Number(item.price_30_days);
    return item.status === 'active' && (
        (Number.isFinite(price7) && price7 > 30) ||
        (Number.isFinite(price30) && price30 > 100)
    );
}).length;

            
            debugLog("DASHBOARD", "STATS_CALC", "Featured items calculated", { featuredItems });
            
            document.getElementById('total-items').textContent = totalItems;
            document.getElementById('active-items').textContent = activeItems;
            document.getElementById('total-categories').textContent = totalCategories;
            document.getElementById('featured-items').textContent = featuredItems;
            
            debugLog("DASHBOARD", "STATS_UPDATE", "Statistics updated in UI", {
                totalItems,
                activeItems,
                totalCategories,
                featuredItems
            });
        }

        // Display recent items on dashboard
        function displayRecentItems(items) {
            debugLog("DASHBOARD", "DISPLAY_RECENT", "Displaying recent items", {
                totalItems: items.length,
                showing: Math.min(4, items.length)
            });
            
            const container = document.getElementById('recent-items-container');
            const recentItems = items.slice(0, 4); // Get first 4 items
            
            if (recentItems.length === 0) {
                debugLog("DASHBOARD", "NO_ITEMS", "No items to display");
                container.innerHTML = `
                    <div class="col-12 text-center py-5">
                        <i class="fas fa-shopping-bag fa-3x text-muted mb-3"></i>
                        <p class="text-muted">No items found. Add your first mall item!</p>
                    </div>
                `;
                return;
            }
            
            let html = '';
            recentItems.forEach(item => {
                debugLog("DASHBOARD", "ITEM_RENDER", "Rendering item", item);
                html += `
                    <div class="col-md-6 col-lg-3 mb-4">
                        <div class="item-card">
                            <div class="item-image">
                                ${item.image_url ? 
                                    `<img src="${API_CONFIG.BASE_URL}/${item.image_url}" alt="${item.item_name}" class="img-fluid">` : 
                                    `<i class="fas fa-image text-muted fa-2x"></i>`
                                }
                            </div>
                            <div class="item-details">
                                <div class="item-name">${item.item_name}</div>
                                <div class="d-flex justify-content-between align-items-center">
                                    <div class="item-price">
    <div class="diamond-price-row small"><span>7 Days:</span>${formatMallPriceWithDiamond(item.price_7_days)}</div>
    <div class="diamond-price-row small"><span>30 Days:</span>${formatMallPriceWithDiamond(item.price_30_days)}</div>
</div>
                                    <span class="category-badge badge bg-primary">${item.category}</span>
                                </div>
                                <div class="item-validity">Valid for ${item.validity_days} days</div>
                            </div>
                        </div>
                    </div>
                `;
            });
            
            container.innerHTML = html;
            debugLog("DASHBOARD", "RENDER_COMPLETE", "Recent items rendered successfully");
        }

        // Load all items
        function loadItems() {
            debugLog("ITEMS", "LOAD", "Loading all items");
            
            const container = document.getElementById('items-container');
            container.innerHTML = `
                <div class="col-12 text-center py-5">
                    <span class="loading-spinner text-primary"></span>
                    <p class="mt-2">Loading items...</p>
                </div>
            `;
            
            debugLog("ITEMS", "UI_UPDATE", "Loading state displayed");
            
            fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.MALL_MANAGEMENT}`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    action: 'get_all_items',
                    admin_id: 1
                })
            })
            .then(response => {
                debugLog("ITEMS", "API_RESPONSE", "Received API response", {
                    status: response.status,
                    ok: response.ok
                });
                return response.json();
            })
            .then(data => {
                debugLog("ITEMS", "API_DATA", "Items data received", data);
                
                if (data.status === 'success') {
                    currentItems = data.data.mall_items || [];
                    debugLog("ITEMS", "DATA_PROCESS", "Items data processed", {
                        itemCount: currentItems.length
                    });
                    
                    displayItems(currentItems);
                    debugLog("ITEMS", "COMPLETE", "Items loaded and displayed successfully");
                } else {
                    debugLog("ITEMS", "API_ERROR", "API returned error", data);
                    throw new Error(data.message || 'Failed to fetch items');
                }
            })
            .catch(error => {
                debugLog("ITEMS", "ERROR", "Error loading items", error);
                console.error('❌ [ITEMS] Error loading items:', error);
                container.innerHTML = `
                    <div class="col-12 text-center py-5">
                        <i class="fas fa-exclamation-triangle fa-2x text-danger mb-3"></i>
                        <p class="text-danger">Failed to load items</p>
                        <small class="text-muted">${error.message}</small>
                    </div>
                `;
            });
        }

        // Display items in grid
        function displayItems(items) {
            debugLog("ITEMS", "DISPLAY", "Displaying items in grid", {
                itemCount: items.length
            });
            
            const container = document.getElementById('items-container');
            
            if (items.length === 0) {
                debugLog("ITEMS", "NO_ITEMS", "No items to display");
                container.innerHTML = `
                    <div class="col-12 text-center py-5">
                        <i class="fas fa-shopping-bag fa-3x text-muted mb-3"></i>
                        <p class="text-muted">No items found. Add your first mall item!</p>
                        <button class="btn btn-primary mt-2" onclick="showSection('add-item')">
                            <i class="fas fa-plus me-1"></i> Add New Item
                        </button>
                    </div>
                `;
                return;
            }
            
            let html = '';
            items.forEach(item => {
                debugLog("ITEMS", "ITEM_RENDER", "Rendering item", item);
                
                const statusBadge = item.status === 'active' ? 
                    '<span class="status-badge badge bg-success">Active</span>' : 
                    '<span class="status-badge badge bg-secondary">Inactive</span>';
                
                html += `
                    <div class="col-md-6 col-lg-4 col-xl-3 mb-4">
                        <div class="item-card">
                            <div class="item-image">
                                ${item.image_url ? 
                                    `<img src="${API_CONFIG.BASE_URL}/${item.image_url}" alt="${item.item_name}" class="img-fluid">` : 
                                    `<i class="fas fa-image text-muted fa-2x"></i>`
                                }
                            </div>
                            <div class="item-details">
                                <div class="item-name">${item.item_name}</div>
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    

<div class="item-price">
    <div class="diamond-price-row">7D: ${formatMallPriceWithDiamond(item.price_7_days)}</div>
    <div class="diamond-price-row">30D: ${formatMallPriceWithDiamond(item.price_30_days)}</div>
</div>
                                    ${statusBadge}
                                </div>
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span class="category-badge badge bg-primary">${item.category}</span>
                                    <div class="item-validity">${item.validity_days} days</div>
                                </div>
                                ${item.description ? `<p class="small text-muted mb-2">${item.description}</p>` : ''}
                                <div class="action-buttons">
                                    <button class="btn btn-sm btn-outline-primary"  style="display: none;" onclick="editItem(${item.id})">
                                        <i class="fas fa-edit"></i> Edit
                                    </button>
                                    <button class="btn btn-sm btn-outline-secondary" onclick="toggleMallVisibility(${item.id}, ${item.is_visible == 0 ? 1 : 0})">
                                        ${item.is_visible == 0 ? 'Show' : 'Hide'}
                                    </button>
                                    <button class="btn btn-sm btn-outline-danger" onclick="openDeleteModal(${item.id}, '${item.item_name.replace(/'/g, "\\'")}')">
                                        <i class="fas fa-trash"></i> Archive
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                `;
            });
            
            container.innerHTML = html;
            debugLog("ITEMS", "RENDER_COMPLETE", "Items grid rendered successfully");
        }

        // Filter items by category
        function filterItemsByCategory(category) {
            debugLog("FILTER", "APPLY", "Filtering items by category", { category });
            
            if (!category) {
                debugLog("FILTER", "SHOW_ALL", "Showing all items (no filter)");
                displayItems(currentItems);
                return;
            }
            
            const filteredItems = currentItems.filter(item => item.category === category);
            debugLog("FILTER", "RESULTS", "Filter results", {
                originalCount: currentItems.length,
                filteredCount: filteredItems.length,
                filteredItems: filteredItems
            });
            
            displayItems(filteredItems);
            debugLog("FILTER", "COMPLETE", "Filter applied and displayed");
        }

        // Load categories
        function loadCategories() {
            debugLog("CATEGORIES", "LOAD", "Loading categories");
            
            const container = document.getElementById('categories-container');
            container.innerHTML = `
                <div class="col-12 text-center py-5">
                    <span class="loading-spinner text-primary"></span>
                    <p class="mt-2">Loading categories...</p>
                </div>
            `;
            
            debugLog("CATEGORIES", "UI_UPDATE", "Loading state displayed");
            
            fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.MALL_MANAGEMENT}`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    action: 'get_categories',
                    admin_id: 1
                })
            })
            .then(response => {
                debugLog("CATEGORIES", "API_RESPONSE", "Received API response", {
                    status: response.status,
                    ok: response.ok
                });
                return response.json();
            })
            .then(data => {
                debugLog("CATEGORIES", "API_DATA", "Categories data received", data);
                
                if (data.status === 'success') {
                    currentCategories = data.data.categories || [];
                    debugLog("CATEGORIES", "DATA_PROCESS", "Categories data processed", {
                        categoryCount: currentCategories.length,
                        categories: currentCategories
                    });
                    
                    displayCategories(currentCategories);
                    debugLog("CATEGORIES", "COMPLETE", "Categories loaded and displayed successfully");
                } else {
                    debugLog("CATEGORIES", "API_ERROR", "API returned error", data);
                    throw new Error(data.message || 'Failed to fetch categories');
                }
            })
            .catch(error => {
                debugLog("CATEGORIES", "ERROR", "Error loading categories", error);
                console.error('❌ [CATEGORIES] Error loading categories:', error);
                container.innerHTML = `
                    <div class="col-12 text-center py-5">
                        <i class="fas fa-exclamation-triangle fa-2x text-danger mb-3"></i>
                        <p class="text-danger">Failed to load categories</p>
                        <small class="text-muted">${error.message}</small>
                    </div>
                `;
            });
        }

        // Display categories
        function displayCategories(categories) {
            debugLog("CATEGORIES", "DISPLAY", "Displaying categories", {
                categoryCount: categories.length
            });
            
            const container = document.getElementById('categories-container');
            
            if (categories.length === 0) {
                debugLog("CATEGORIES", "NO_CATEGORIES", "No categories to display");
                container.innerHTML = `
                    <div class="col-12 text-center py-5">
                        <i class="fas fa-tags fa-3x text-muted mb-3"></i>
                        <p class="text-muted">No categories found.</p>
                    </div>
                `;
                return;
            }
            
            let html = '';
            categories.forEach(category => {
                debugLog("CATEGORIES", "CATEGORY_RENDER", "Rendering category", category);
                
                const activePercentage = category.item_count > 0 ? 
                    Math.round((category.active_count / category.item_count) * 100) : 0;
                
                html += `
                    <div class="col-md-6 col-lg-4 mb-4">
                        <div class="card h-100">
                            <div class="card-body">
                                <h5 class="card-title text-capitalize">${category.category.replace('_', ' ')}</h5>
                                <div class="d-flex justify-content-between mb-2">
                                    <span>Total Items:</span>
                                    <strong>${category.item_count}</strong>
                                </div>
                                <div class="d-flex justify-content-between mb-2">
                                    <span>Active Items:</span>
                                    <strong class="text-success">${category.active_count}</strong>
                                </div>
                                <div class="progress mb-3">
                                    <div class="progress-bar bg-success" role="progressbar" 
                                         style="width: ${activePercentage}%" 
                                         aria-valuenow="${activePercentage}" 
                                         aria-valuemin="0" 
                                         aria-valuemax="100">
                                        ${activePercentage}%
                                    </div>
                                </div>
                                <button class="btn btn-sm btn-outline-primary w-100" onclick="filterItemsByCategory('${category.category}')">
                                    View Items
                                </button>
                            </div>
                        </div>
                    </div>
                `;
            });
            
            container.innerHTML = html;
            debugLog("CATEGORIES", "RENDER_COMPLETE", "Categories rendered successfully");
        }

        // Handle image upload
        function handleImageUpload(event) {
            debugLog("UPLOAD", "IMAGE", "Handling image upload");
            
            const file = event.target.files[0];
            if (!file) {
                debugLog("UPLOAD", "IMAGE", "No file selected");
                return;
            }

            if (file.size > MAX_IMAGE_FILE_SIZE) {
                debugLog("UPLOAD", "IMAGE_ERROR", "Image file exceeds allowed size", {
                    name: file.name,
                    size: file.size,
                    maxSize: MAX_IMAGE_FILE_SIZE
                });
                showToast('Image file exceeds 10MB limit', 'error');
                event.target.value = '';
                clearImageUpload();
                return;
            }
            
            debugLog("UPLOAD", "IMAGE", "File selected", {
                name: file.name,
                size: file.size,
                type: file.type
            });
            
            const preview = document.getElementById('image-preview');
            const reader = new FileReader();
            
            reader.onload = function(e) {
                debugLog("UPLOAD", "IMAGE", "File read successfully", {
                    resultLength: e.target.result.length
                });
                
                preview.innerHTML = `
                    <div class="d-flex align-items-center">
                        <img src="${e.target.result}" class="preview-image me-3" alt="Preview">
                        <div>
                            <p class="mb-1">${file.name}</p>
                            <small class="text-muted">${(file.size / 1024).toFixed(2)} KB</small>
                            <button type="button" class="btn btn-sm btn-outline-danger ms-2" onclick="clearImageUpload()">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                    </div>
                `;
                
                debugLog("UPLOAD", "IMAGE", "Preview updated");
            };
            
            reader.onerror = function(error) {
                debugLog("UPLOAD", "IMAGE_ERROR", "Error reading file", error);
            };
            
            reader.readAsDataURL(file);
        }

        // Handle SVGA upload
        function handleSvgaUpload(event) {
            debugLog("UPLOAD", "ANIMATION", "Handling animation upload");
            
            const file = event.target.files[0];
            if (!file) {
                debugLog("UPLOAD", "ANIMATION", "No file selected");
                return;
            }

            const extension = file.name.split('.').pop().toLowerCase();
            if (!ALLOWED_ANIMATION_EXTENSIONS.includes(extension)) {
                showToast('Please upload an SVGA or MP4 file only', 'error');
                event.target.value = '';
                clearSvgaUpload();
                return;
            }

            if (file.size > MAX_SVGA_FILE_SIZE) {
                debugLog("UPLOAD", "ANIMATION_ERROR", "Animation file exceeds allowed size", {
                    name: file.name,
                    size: file.size,
                    maxSize: MAX_SVGA_FILE_SIZE
                });
                showToast('Animation file exceeds 10MB limit', 'error');
                event.target.value = '';
                clearSvgaUpload();
                return;
            }
            
            debugLog("UPLOAD", "ANIMATION", "File selected", {
                name: file.name,
                size: file.size,
                type: file.type,
                extension
            });
            
            const preview = document.getElementById('svga-preview');
            const typeLabel = getAnimationTypeLabel(file.name);
            const iconClass = getAnimationPreviewIcon(file.name);
            
            preview.innerHTML = `
                <div class="d-flex align-items-center">
                    <i class="${iconClass} fa-2x me-3"></i>
                    <div>
                        <p class="mb-1">${typeLabel}: ${file.name}</p>
                        <small class="text-muted">${(file.size / 1024).toFixed(2)} KB</small>
                        <button type="button" class="btn btn-sm btn-outline-danger ms-2" onclick="clearSvgaUpload()">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                </div>
            `;
            
            debugLog("UPLOAD", "ANIMATION", "Preview updated");
        }

        // Clear image upload
        function clearImageUpload() {
            debugLog("UPLOAD", "CLEAR_IMAGE", "Clearing image upload");
            document.getElementById('image-file').value = '';
            document.getElementById('image-preview').innerHTML = '';
        }

        // Clear SVGA upload
        function clearSvgaUpload() {
            debugLog("UPLOAD", "CLEAR_SVGA", "Clearing SVGA upload");
            document.getElementById('svga-file').value = '';
            document.getElementById('svga-preview').innerHTML = '';
        }

        // Reset form
        function resetForm() {
            debugLog("FORM", "RESET", "Resetting form");
            document.getElementById('item-form').reset();
            document.getElementById('item-id').value = '';
            document.getElementById('form-title').textContent = 'Add New Mall Item';
            document.getElementById('status-section').classList.add('d-none');
            clearImageUpload();
            clearSvgaUpload();
            currentEditingItem = null;
            debugLog("FORM", "RESET_COMPLETE", "Form reset complete");
        }

        // Edit item
        function editItem(itemId) {
            debugLog("EDIT", "START", "Editing item", { itemId });
            
            // Find the item
            const item = currentItems.find(i => i.id == itemId);
            if (!item) {
                debugLog("EDIT", "ERROR", "Item not found", { itemId });
                showToast('Item not found', 'error');
                return;
            }
            
            debugLog("EDIT", "ITEM_FOUND", "Item found", item);
            
            currentEditingItem = item;
            
            // Populate form
            document.getElementById('item-id').value = item.id;
            document.getElementById('item-name').value = item.item_name;
            document.getElementById('category').value = item.category;
            // document.getElementById('price').value = item.price;
            // document.getElementById('validity-days').value = item.validity_days;
            document.getElementById('price-7-days').value = item.price_7_days;
document.getElementById('price-30-days').value = item.price_30_days;
            document.getElementById('price').value = item.price || '';
            document.getElementById('validity-days').value = item.validity_days || '';
            document.getElementById('is-visible').checked = item.is_visible != 0;
            document.getElementById('is-free').checked = item.is_free == 1;
            document.getElementById('description').value = item.description || '';
            document.getElementById('status').value = item.status;
            
            debugLog("EDIT", "FORM_POPULATED", "Form populated with item data");
            
            // Show image if exists
            if (item.image_url) {
                debugLog("EDIT", "IMAGE_PREVIEW", "Setting image preview", { image_url: item.image_url });
                document.getElementById('image-preview').innerHTML = `
                    <div class="d-flex align-items-center">
                        <img src="${API_CONFIG.BASE_URL}/${item.image_url}" class="preview-image me-3" alt="Preview">
                        <div>
                            <p class="mb-1">Current image</p>
                            <small class="text-muted">Keep existing or upload new</small>
                        </div>
                    </div>
                `;
            }
            
            // Show animation if exists (SVGA or MP4 stored in svga_url)
            if (item.svga_url) {
                const animationLabel = getAnimationTypeLabel(item.svga_url);
                const animationIcon = getAnimationPreviewIcon(item.svga_url);
                debugLog("EDIT", "ANIMATION_PREVIEW", "Setting animation preview", { svga_url: item.svga_url });
                document.getElementById('svga-preview').innerHTML = `
                    <div class="d-flex align-items-center">
                        <i class="${animationIcon} fa-2x me-3"></i>
                        <div>
                            <p class="mb-1">Current ${animationLabel} file</p>
                            <small class="text-muted">${item.svga_url.split('/').pop()}</small>
                            <div><small class="text-muted">Keep existing or upload new (SVGA or MP4)</small></div>
                        </div>
                    </div>
                `;
            }
            
            document.getElementById('form-title').textContent = `Edit Item: ${item.item_name}`;
            document.getElementById('status-section').classList.remove('d-none');
            
            debugLog("EDIT", "FORM_READY", "Edit form ready");
            
            showSection('add-item');
        }

        function submitFormViaRedirectFallback(isEdit) {
            const form = document.getElementById('item-form');
            const cleanupNodes = [];
            const originalAction = form.getAttribute('action');
            const originalMethod = form.getAttribute('method');
            const originalEnctype = form.getAttribute('enctype');
            const originalTarget = form.getAttribute('target');

            function appendHiddenInput(name, value) {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = name;
                input.value = value;
                form.appendChild(input);
                cleanupNodes.push(input);
            }

            appendHiddenInput('action', isEdit ? 'update_item' : 'create_item');
            appendHiddenInput('admin_id', '1');
            appendHiddenInput('response_mode', 'redirect');
            appendHiddenInput('return_to', '/admin/src/pages/profile/mal.php');

            form.setAttribute('action', `${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.MALL_MANAGEMENT}`);
            form.setAttribute('method', 'post');
            form.setAttribute('enctype', 'multipart/form-data');

            if (originalTarget === null) {
                form.removeAttribute('target');
            } else {
                form.setAttribute('target', originalTarget);
            }

            debugLog("FORM", "FALLBACK_SUBMIT", "Submitting form through direct redirect fallback");
            form.submit();

            window.setTimeout(() => {
                cleanupNodes.forEach(node => node.remove());

                if (originalAction === null) {
                    form.removeAttribute('action');
                } else {
                    form.setAttribute('action', originalAction);
                }

                if (originalMethod === null) {
                    form.removeAttribute('method');
                } else {
                    form.setAttribute('method', originalMethod);
                }

                if (originalEnctype === null) {
                    form.removeAttribute('enctype');
                } else {
                    form.setAttribute('enctype', originalEnctype);
                }
            }, 0);

            return new Promise(() => {});
        }

        // Handle form submission
        function handleFormSubmit(event) {
            event.preventDefault();
            debugLog("FORM", "SUBMIT", "Form submission started");
            
            const formData = new FormData();
            const submitBtn = document.getElementById('submit-form');
            const originalText = submitBtn.innerHTML;
            const itemId = document.getElementById('item-id').value;
            const isEdit = !!itemId;
            
            debugLog("FORM", "MODE", isEdit ? "Edit mode" : "Create mode", { itemId });
            
            // Add basic fields
            formData.append('action', isEdit ? 'update_item' : 'create_item');
            formData.append('admin_id', 1);
            
            if (isEdit) {
                formData.append('item_id', itemId);
            }
            
            formData.append('item_name', document.getElementById('item-name').value);
            formData.append('category', document.getElementById('category').value);
            // formData.append('price', document.getElementById('price').value);
            // formData.append('validity_days', document.getElementById('validity-days').value);
            formData.append('description', document.getElementById('description').value);
            formData.append('price_7_days', document.getElementById('price-7-days').value);
formData.append('price_30_days', document.getElementById('price-30-days').value);
            formData.append('price', document.getElementById('price').value);
            formData.append('validity_days', document.getElementById('validity-days').value);
            formData.append('is_visible', document.getElementById('is-visible').checked ? 1 : 0);
            formData.append('is_free', document.getElementById('is-free').checked ? 1 : 0);


            if (isEdit) {
                formData.append('status', document.getElementById('status').value);
            }
            
            debugLog("FORM", "FIELDS_ADDED", "Form fields added to FormData");
            
            // Add files if selected
            const imageFile = document.getElementById('image-file').files[0];
            if (imageFile) {
                if (imageFile.size > MAX_IMAGE_FILE_SIZE) {
                    debugLog("FORM", "IMAGE_ERROR", "Image file exceeds allowed size during submit", {
                        name: imageFile.name,
                        size: imageFile.size,
                        maxSize: MAX_IMAGE_FILE_SIZE
                    });
                    showToast('Image file exceeds 10MB limit', 'error');
                    return;
                }
                formData.append('image_file', imageFile);
                debugLog("FORM", "IMAGE_ADDED", "Image file added", {
                    name: imageFile.name,
                    size: imageFile.size
                });
            }
            
            const svgaFile = document.getElementById('svga-file').files[0];
            if (svgaFile) {
                const extension = svgaFile.name.split('.').pop().toLowerCase();
                if (!ALLOWED_ANIMATION_EXTENSIONS.includes(extension)) {
                    showToast('Please upload an SVGA or MP4 file only', 'error');
                    return;
                }
                if (svgaFile.size > MAX_SVGA_FILE_SIZE) {
                    debugLog("FORM", "ANIMATION_ERROR", "Animation file exceeds allowed size during submit", {
                        name: svgaFile.name,
                        size: svgaFile.size,
                        maxSize: MAX_SVGA_FILE_SIZE
                    });
                    showToast('Animation file exceeds 10MB limit', 'error');
                    return;
                }
                formData.append('svga_file', svgaFile);
                debugLog("FORM", "ANIMATION_ADDED", "Animation file added", {
                    name: svgaFile.name,
                    size: svgaFile.size,
                    extension
                });
            }
            
            // Show loading state
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<span class="loading-spinner me-2"></span> Saving...';
            
            debugLog("FORM", "UI_UPDATE", "Submit button set to loading state");
            
            // Make API call
            debugLog("FORM", "API_REQUEST", "Making API request with FormData");
            
            new Promise((resolve, reject) => {
                const xhr = new XMLHttpRequest();
                xhr.open('POST', `${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.MALL_MANAGEMENT}`, true);
                xhr.responseType = 'text';

                xhr.onload = function () {
                    const rawText = typeof xhr.responseText === 'string' ? xhr.responseText : '';

                    debugLog("FORM", "API_RESPONSE", "Received API response", {
                        status: xhr.status,
                        ok: xhr.status >= 200 && xhr.status < 300,
                        contentType: xhr.getResponseHeader('Content-Type')
                    });
                    debugLog("FORM", "API_RAW_RESPONSE", "Raw API response received", {
                        rawText
                    });

                    let data;
                    try {
                        data = JSON.parse(rawText);
                    } catch (parseError) {
                        debugLog("FORM", "API_PARSE_ERROR", "Failed to parse API response as JSON", {
                            error: parseError.message,
                            rawText
                        });
                        reject(new Error(`Invalid JSON response: ${rawText || 'empty response'}`));
                        return;
                    }

                    resolve(data);
                };

                xhr.onerror = function () {
                    reject(new Error('Network request failed before reaching the server'));
                };

                xhr.onabort = function () {
                    reject(new Error('Upload request was aborted'));
                };

                xhr.ontimeout = function () {
                    reject(new Error('Upload request timed out'));
                };

                xhr.send(formData);
            })
            .catch(error => {
                const shouldFallback = [
                    'Network request failed before reaching the server',
                    'Upload request was aborted',
                    'Upload request timed out'
                ].includes(error.message);

                if (!shouldFallback) {
                    throw error;
                }

                debugLog("FORM", "FALLBACK_START", "XHR upload failed, retrying with direct form submission", {
                    error: error.message
                });

                showToast('Upload retrying with direct form submission...', 'warning');
                return submitFormViaRedirectFallback(isEdit);
            })
            .then(data => {
                debugLog("FORM", "API_DATA", "API response data", data);
                
                if (data.status === 'success') {
                    debugLog("FORM", "SUCCESS", "Form submitted successfully");
                    showToast(
                        isEdit ? 'Item updated successfully!' : 'Item created successfully!', 
                        'success'
                    );

                    try {
                        resetForm();
                        showSection('items');
                    } catch (uiError) {
                        debugLog("FORM", "POST_SUCCESS_UI_ERROR", "Save succeeded but immediate UI update failed", {
                            error: uiError.message
                        });
                        console.error('❌ [FORM] Post-save UI error:', uiError);
                        showToast('Item saved, but the page refresh failed: ' + uiError.message, 'warning');
                    }

                    window.setTimeout(() => {
                        try {
                            loadItems();
                            loadDashboardData();
                        } catch (refreshError) {
                            debugLog("FORM", "POST_SUCCESS_REFRESH_ERROR", "Deferred refresh failed after successful save", {
                                error: refreshError.message
                            });
                            console.error('❌ [FORM] Deferred refresh error:', refreshError);
                            showToast('Item saved, but refresh failed: ' + refreshError.message, 'warning');
                        }
                    }, 0);
                } else {
                    debugLog("FORM", "API_ERROR", "API returned error", data);
                    throw new Error(data.message || 'Failed to save item');
                }
            })
            .catch(error => {
                debugLog("FORM", "ERROR", "Error submitting form", error);
                console.error('❌ [FORM] Error submitting form:', error);
                showToast('Failed to save item: ' + error.message, 'error');
            })
            .finally(() => {
                submitBtn.disabled = false;
                submitBtn.innerHTML = originalText;
                debugLog("FORM", "UI_RESET", "Submit button reset to normal state");
            });
        }

        // Open delete confirmation modal
        function openDeleteModal(itemId, itemName) {
            debugLog("DELETE", "MODAL_OPEN", "Opening delete confirmation modal", {
                itemId,
                itemName
            });
            
            deleteItemId = itemId;
            document.getElementById('delete-item-name').textContent = itemName;
            deleteModal.show();
            
            debugLog("DELETE", "MODAL_SHOWN", "Delete modal displayed");
        }

        // Confirm deletion
        function confirmDelete() {
            if (!deleteItemId) {
                debugLog("DELETE", "ERROR", "No item ID to delete");
                return;
            }
            
            debugLog("DELETE", "CONFIRM", "Confirming deletion", { itemId: deleteItemId });
            
            const formData = new FormData();
            formData.append('action', 'delete_item');
            formData.append('admin_id', 1);
            formData.append('item_id', deleteItemId);
            
            debugLog("DELETE", "API_REQUEST", "Making delete API request");
            
            fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.MALL_MANAGEMENT}`, {
                method: 'POST',
                body: formData
            })
            .then(response => {
                debugLog("DELETE", "API_RESPONSE", "Received API response", {
                    status: response.status,
                    ok: response.ok
                });
                return response.json();
            })
            .then(data => {
                debugLog("DELETE", "API_DATA", "Delete response data", data);
                
                if (data.status === 'success') {
                    debugLog("DELETE", "SUCCESS", "Item deleted successfully");
                    showToast('Item deleted successfully!', 'success');
                    deleteModal.hide();
                    loadItems(); // Refresh items list
                    loadDashboardData(); // Refresh dashboard
                } else {
                    debugLog("DELETE", "API_ERROR", "API returned error", data);
                    throw new Error(data.message || 'Failed to delete item');
                }
            })
            .catch(error => {
                debugLog("DELETE", "ERROR", "Error deleting item", error);
                console.error('❌ [DELETE] Error deleting item:', error);
                showToast('Failed to delete item: ' + error.message, 'error');
            });
        }

        function toggleMallVisibility(itemId, nextVisible) {
            const formData = new FormData();
            formData.append('action', 'set_visibility');
            formData.append('admin_id', 1);
            formData.append('item_id', itemId);
            formData.append('is_visible', nextVisible);
            fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.MALL_MANAGEMENT}`, {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.status === 'success') {
                    showToast(nextVisible == 1 ? 'Item is now visible' : 'Item is now hidden', 'success');
                    loadItems();
                } else {
                    throw new Error(data.message || 'Failed to update visibility');
                }
            })
            .catch(error => {
                showToast('Failed to update visibility: ' + error.message, 'error');
            });
        }

        // Show toast notification
        function showToast(message, type = 'info') {
            debugLog("TOAST", "SHOW", "Showing toast notification", {
                message,
                type
            });
            
            const toastContainer = document.querySelector('.toast-container');
            const toastId = 'toast-' + Date.now();
            
            const bgClass = {
                'success': 'bg-success',
                'error': 'bg-danger',
                'warning': 'bg-warning',
                'info': 'bg-info'
            }[type] || 'bg-info';
            
            const icon = {
                'success': 'fa-check-circle',
                'error': 'fa-exclamation-circle',
                'warning': 'fa-exclamation-triangle',
                'info': 'fa-info-circle'
            }[type] || 'fa-info-circle';
            
            const toastHTML = `
                <div id="${toastId}" class="toast align-items-center text-white ${bgClass} border-0" role="alert">
                    <div class="d-flex">
                        <div class="toast-body">
                            <i class="fas ${icon} me-2"></i> ${message}
                        </div>
                        <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
                    </div>
                </div>
            `;
            
            toastContainer.insertAdjacentHTML('beforeend', toastHTML);
            
            const toastElement = document.getElementById(toastId);
            const toast = new bootstrap.Toast(toastElement, { delay: 5000 });
            toast.show();
            
            debugLog("TOAST", "DISPLAYED", "Toast notification displayed");
            
            // Remove toast from DOM after it's hidden
            toastElement.addEventListener('hidden.bs.toast', () => {
                toastElement.remove();
                debugLog("TOAST", "REMOVED", "Toast notification removed from DOM");
            });
        }

        debugLog("APP", "INIT_COMPLETE", "Mall Management System initialized successfully with maximum debugging!");
        console.log("🔹 [DEBUG FINAL] Application fully loaded and ready");
    </script>
</body>
</html>

<?php
foot();
?>
