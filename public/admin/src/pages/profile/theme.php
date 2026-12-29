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
    <title>Room Theme Manager</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --primary-color: #4361ee;
            --secondary-color: #3a0ca3;
            --success-color: #4cc9f0;
            --danger-color: #f72585;
            --warning-color: #ff9e00;
            --dark-color: #14213d;
            --light-color: #f8f9fa;
            --gray-color: #6c757d;
            --border-color: #dee2e6;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            
        }
        
        .container {
            max-width: 1400px;
            margin: 0 auto;
            background: rgba(255, 255, 255, 0.95);
            border-radius: 20px;
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.2);
            overflow: hidden;
        }
        
        .header {
            background: linear-gradient(to right, var(--primary-color), var(--secondary-color));
            color: white;
            padding: 25px 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .header h1 {
            font-size: 28px;
            font-weight: 600;
        }
        
        .header-actions {
            display: flex;
            gap: 15px;
        }
        
        .btn {
            padding: 12px 24px;
            border: none;
            border-radius: 10px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 14px;
        }
        
        .btn-primary {
            background: var(--success-color);
            color: white;
        }
        
        .btn-primary:hover {
            background: #3ab8d9;
            transform: translateY(-2px);
        }
        
        .btn-secondary {
            background: var(--gray-color);
            color: white;
        }
        
        .btn-danger {
            background: var(--danger-color);
            color: white;
        }
        
        .btn-warning {
            background: var(--warning-color);
            color: white;
        }
        
        .tabs {
            display: flex;
            background: var(--light-color);
            border-bottom: 2px solid var(--border-color);
        }
        
        .tab {
            padding: 18px 30px;
            cursor: pointer;
            font-weight: 600;
            color: var(--gray-color);
            border-bottom: 3px solid transparent;
            transition: all 0.3s ease;
        }
        
        .tab.active {
            color: var(--primary-color);
            border-bottom-color: var(--primary-color);
            background: white;
        }
        
        .tab:hover:not(.active) {
            color: var(--dark-color);
            background: rgba(0, 0, 0, 0.05);
        }
        
        .tab-content {
            display: none;
            padding: 30px;
            animation: fadeIn 0.5s ease;
        }
        
        .tab-content.active {
            display: block;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 25px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.08);
            border: 1px solid var(--border-color);
        }
        
        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 2px solid var(--light-color);
        }
        
        .card-title {
            font-size: 20px;
            font-weight: 600;
            color: var(--dark-color);
        }
        
        .search-box {
            position: relative;
            max-width: 400px;
        }
        
        .search-box input {
            width: 100%;
            padding: 12px 20px 12px 45px;
            border: 2px solid var(--border-color);
            border-radius: 10px;
            font-size: 14px;
            transition: all 0.3s ease;
        }
        
        .search-box input:focus {
            outline: none;
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(67, 97, 238, 0.2);
        }
        
        .search-box i {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--gray-color);
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: var(--dark-color);
        }
        
        .form-control {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid var(--border-color);
            border-radius: 10px;
            font-size: 14px;
            transition: all 0.3s ease;
        }
        
        .form-control:focus {
            outline: none;
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(67, 97, 238, 0.2);
        }
        
        .row {
            display: flex;
            flex-wrap: wrap;
            gap: 20px;
        }
        
        .col {
            flex: 1;
            min-width: 300px;
        }
        
        .image-preview {
            width: 100%;
            height: 200px;
            border: 2px dashed var(--border-color);
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            background: var(--light-color);
            cursor: pointer;
            transition: all 0.3s ease;
        }
        
        .image-preview:hover {
            border-color: var(--primary-color);
            background: rgba(67, 97, 238, 0.05);
        }
        
        .image-preview img {
            max-width: 100%;
            max-height: 100%;
            object-fit: cover;
        }
        
        .image-preview span {
            color: var(--gray-color);
            text-align: center;
            padding: 20px;
        }
        
        .theme-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 25px;
            margin-top: 20px;
        }
        
        .theme-card {
            background: white;
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.08);
            transition: all 0.3s ease;
            border: 1px solid var(--border-color);
        }
        
        .theme-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.15);
        }
        
        .theme-image {
            height: 200px;
            width: 100%;
            object-fit: cover;
        }
        
        .theme-info {
            padding: 20px;
        }
        
        .theme-name {
            font-size: 18px;
            font-weight: 600;
            margin-bottom: 10px;
            color: var(--dark-color);
        }
        
        .theme-description {
            color: var(--gray-color);
            font-size: 14px;
            margin-bottom: 15px;
            line-height: 1.5;
        }
        
        .theme-meta {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding-top: 15px;
            border-top: 1px solid var(--border-color);
        }
        
        .theme-price {
            font-weight: 600;
            color: var(--primary-color);
            font-size: 16px;
        }
        
        .theme-actions {
            display: flex;
            gap: 10px;
        }
        
        .btn-sm {
            padding: 8px 15px;
            font-size: 13px;
        }
        
        .rooms-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 25px;
            margin-top: 20px;
        }
        
        .room-card {
            background: white;
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.08);
            border: 1px solid var(--border-color);
        }
        
        .room-header {
            padding: 20px;
            background: var(--light-color);
            border-bottom: 1px solid var(--border-color);
        }
        
        .room-title {
            font-size: 18px;
            font-weight: 600;
            margin-bottom: 5px;
            color: var(--dark-color);
        }
        
        .room-code {
            color: var(--gray-color);
            font-size: 14px;
        }
        
        .room-body {
            padding: 20px;
        }
        
        .room-theme {
            text-align: center;
            margin-bottom: 20px;
        }
        
        .theme-status {
            display: inline-block;
            padding: 6px 15px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            margin-bottom: 15px;
        }
        
        .status-active {
            background: rgba(76, 201, 240, 0.2);
            color: var(--success-color);
        }
        
        .status-inactive {
            background: rgba(247, 37, 133, 0.2);
            color: var(--danger-color);
        }
        
        .room-theme-image {
            width: 100%;
            height: 150px;
            object-fit: cover;
            border-radius: 10px;
            margin-bottom: 15px;
        }
        
        .theme-details {
            font-size: 14px;
            color: var(--gray-color);
        }
        
        .theme-details div {
            margin-bottom: 5px;
            display: flex;
            justify-content: space-between;
        }
        
        .theme-details strong {
            color: var(--dark-color);
        }
        
        .loading {
            text-align: center;
            padding: 50px;
            color: var(--gray-color);
        }
        
        .loading i {
            font-size: 40px;
            margin-bottom: 20px;
            color: var(--primary-color);
            animation: spin 1s linear infinite;
        }
        
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        
        .alert {
            padding: 15px 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 15px;
            animation: slideIn 0.5s ease;
        }
        
        @keyframes slideIn {
            from { opacity: 0; transform: translateX(-20px); }
            to { opacity: 1; transform: translateX(0); }
        }
        
        .alert-success {
            background: rgba(76, 201, 240, 0.2);
            color: var(--success-color);
            border: 1px solid rgba(76, 201, 240, 0.3);
        }
        
        .alert-error {
            background: rgba(247, 37, 133, 0.2);
            color: var(--danger-color);
            border: 1px solid rgba(247, 37, 133, 0.3);
        }
        
        .alert-warning {
            background: rgba(255, 158, 0, 0.2);
            color: var(--warning-color);
            border: 1px solid rgba(255, 158, 0, 0.3);
        }
        
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.7);
            z-index: 1000;
            align-items: center;
            justify-content: center;
            animation: fadeIn 0.3s ease;
        }
        
        .modal.active {
            display: flex;
        }
        
        .modal-content {
            background: white;
            border-radius: 15px;
            max-width: 500px;
            width: 90%;
            max-height: 90vh;
            overflow-y: auto;
            animation: slideUp 0.4s ease;
            margin-top: 100px;
        }
        
        @keyframes slideUp {
            from { opacity: 0; transform: translateY(50px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .modal-header {
            padding: 25px 30px;
            border-bottom: 1px solid var(--border-color);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .modal-title {
            font-size: 22px;
            font-weight: 600;
            color: var(--dark-color);
        }
        
        .modal-close {
            background: none;
            border: none;
            font-size: 24px;
            cursor: pointer;
            color: var(--gray-color);
            transition: color 0.3s ease;
        }
        
        .modal-close:hover {
            color: var(--danger-color);
        }
        
        .modal-body {
            padding: 30px;
        }
        
        .modal-footer {
            padding: 20px 30px;
            border-top: 1px solid var(--border-color);
            display: flex;
            justify-content: flex-end;
            gap: 15px;
        }
        
        .pagination {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 10px;
            margin-top: 30px;
        }
        
        .page-btn {
            padding: 8px 15px;
            border: 1px solid var(--border-color);
            background: white;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        
        .page-btn:hover:not(.active) {
            background: var(--light-color);
        }
        
        .page-btn.active {
            background: var(--primary-color);
            color: white;
            border-color: var(--primary-color);
        }
        
        .empty-state {
            text-align: center;
            padding: 50px 30px;
            color: var(--gray-color);
        }
        
        .empty-state i {
            font-size: 60px;
            margin-bottom: 20px;
            color: var(--border-color);
        }
        
        .badge {
            display: inline-block;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }
        
        .badge-success {
            background: rgba(76, 201, 240, 0.2);
            color: var(--success-color);
        }
        
        .badge-warning {
            background: rgba(255, 158, 0, 0.2);
            color: var(--warning-color);
        }
        
        .badge-danger {
            background: rgba(247, 37, 133, 0.2);
            color: var(--danger-color);
        }
        
        .filter-tabs {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
            flex-wrap: wrap;
        }
        
        .filter-tab {
            padding: 10px 20px;
            background: var(--light-color);
            border-radius: 10px;
            cursor: pointer;
            font-weight: 600;
            color: var(--gray-color);
            transition: all 0.3s ease;
        }
        
        .filter-tab.active {
            background: var(--primary-color);
            color: white;
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Header -->
        <div class="header">
            <h1><i class="fas fa-palette"></i> Room Theme Manager</h1>
            <div class="header-actions">
                <button class="btn btn-primary" onclick="showCreateThemeModal()">
                    <i class="fas fa-plus"></i> New Theme
                </button>
                <button class="btn btn-secondary" onclick="refreshAllData()">
                    <i class="fas fa-sync-alt"></i> Refresh
                </button>
            </div>
        </div>
        
        <!-- Tabs -->
        <div class="tabs">
            <div class="tab active" onclick="switchTab('themes')">All Themes</div>
            <div class="tab" onclick="switchTab('rooms')">Room Themes</div>
            <div class="tab" onclick="switchTab('create')">Create Theme</div>
            <div class="tab" style="display: none;" onclick="switchTab('settings')">Settings</div>
        </div>
        
        <!-- Tab Contents -->
        <div class="tab-content active" id="themes-tab">
            <div class="card">
                <div class="card-header">
                    <div class="card-title">Available Themes</div>
                    <div class="search-box">
                        <i class="fas fa-search"></i>
                        <input type="text" id="searchThemes" placeholder="Search themes..." onkeyup="searchThemes()">
                    </div>
                </div>
                <div id="themes-container">
                    <div class="loading">
                        <i class="fas fa-spinner"></i>
                        <p>Loading themes...</p>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="tab-content" id="rooms-tab">
            <div class="card">
                <div class="card-header">
                    <div class="card-title">Rooms with Applied Themes</div>
                    <div class="search-box">
                        <i class="fas fa-search"></i>
                        <input type="text" id="searchRooms" placeholder="Search rooms..." onkeyup="searchRooms()">
                    </div>
                </div>
                <div class="filter-tabs">
                    <div class="filter-tab active" onclick="filterRooms('all')">All Rooms</div>
                    <div class="filter-tab" onclick="filterRooms('with_theme')">With Theme</div>
                    <div class="filter-tab" onclick="filterRooms('without_theme')">Without Theme</div>
                    <div class="filter-tab" onclick="filterRooms('expiring')">Expiring Soon</div>
                </div>
                <div id="rooms-container">
                    <div class="loading">
                        <i class="fas fa-spinner"></i>
                        <p>Loading rooms...</p>
                    </div>
                </div>
                <div class="pagination" id="rooms-pagination"></div>
            </div>
        </div>
        
        <div class="tab-content" id="create-tab">
            <div class="card">
                <div class="card-header">
                    <div class="card-title">Create New Theme</div>
                </div>
                <form id="createThemeForm" enctype="multipart/form-data">
                    <div class="row">
                        <div class="col">
                            <div class="form-group">
                                <label for="themeName">Theme Name *</label>
                                <input type="text" id="themeName" name="themeName" class="form-control" required>
                            </div>
                            <div class="form-group">
                                <label for="themeDescription">Description</label>
                                <textarea id="themeDescription" name="themeDescription" class="form-control" rows="4"></textarea>
                            </div>
                            <div class="form-group">
                                <label for="themePrice">Price Amount ($)</label>
                                <input type="number" id="themePrice" name="themePrice" class="form-control" step="0.01" min="0" value="0.00">
                            </div>
                            <div class="form-group">
                                <label for="priceDuration">Price Duration</label>
                                <select id="priceDuration" name="priceDuration" class="form-control">
                                    <option value="7_days">7 Days</option>
                                    <option value="30_days">30 Days</option>
                                    <option value="90_days">90 Days</option>
                                    <option value="365_days">365 Days</option>
                                </select>
                            </div>
                        </div>
                        <div class="col">
                            <div class="form-group">
                                <label for="themeImage">Theme Image *</label>
                                <div class="image-preview" onclick="document.getElementById('imageUpload').click()">
                                    <span id="imagePreviewText">
                                        <i class="fas fa-cloud-upload-alt fa-3x"></i><br>
                                        Click to upload image<br>
                                        (JPG, PNG, GIF, WebP, max 10MB)
                                    </span>
                                    <img id="imagePreview" style="display: none;">
                                </div>
                                <input type="file" id="imageUpload" name="themeImage" accept="image/*" style="display: none;" onchange="previewImage(event)" required>
                            </div>
                            <div class="form-group">
                                <label for="adminId">Admin ID *</label>
                                <input type="number" id="adminId" name="adminId" class="form-control" required>
                            </div>
                        </div>
                    </div>
                    <div class="form-group">
                        <button type="submit" class="btn btn-primary" style="width: 100%; padding: 15px;">
                            <i class="fas fa-plus"></i> Create Theme
                        </button>
                    </div>
                </form>
            </div>
        </div>
        
        <div class="tab-content" id="settings-tab">
            <div class="card">
                <div class="card-header">
                    <div class="card-title">Theme Settings</div>
                </div>
                <div class="form-group">
                    <label>API Endpoint</label>
                    <input type="text" id="apiEndpoint" class="form-control" value="room_theme_api.php">
                </div>
                <div class="form-group">
                    <label>Default Duration (Days)</label>
                    <input type="number" id="defaultDuration" class="form-control" value="7" min="1" max="365">
                </div>
                <div class="form-group">
                    <label>Auto-refresh Interval (Seconds)</label>
                    <input type="number" id="refreshInterval" class="form-control" value="30" min="5" max="300">
                </div>
                <button class="btn btn-primary" onclick="saveSettings()">
                    <i class="fas fa-save"></i> Save Settings
                </button>
            </div>
        </div>
    </div>
    
    <!-- Apply Theme Modal -->
    <div class="modal" id="applyThemeModal">
        <div class="modal-content">
            <div class="modal-header">
                <div class="modal-title">Apply Theme to Room</div>
                <button class="modal-close" onclick="closeModal('applyThemeModal')">&times;</button>
            </div>
            <div class="modal-body">
                <form id="applyThemeForm">
                    <input type="hidden" id="applyThemeId">
                    <div class="form-group">
                        <label for="selectRoom">Select Room *</label>
                        <select id="selectRoom" name="roomId" class="form-control" required>
                            <option value="">Loading rooms...</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="durationDays">Duration (Days) *</label>
                        <input type="number" id="durationDays" name="durationDays" class="form-control" value="7" min="1" max="365" required>
                    </div>
                    <div class="form-group">
                        <label for="applyPrice">Price Paid ($)</label>
                        <input type="number" id="applyPrice" name="pricePaid" class="form-control" step="0.01" min="0" value="0.00">
                    </div>
                    <div class="form-group">
                        <label for="applyAdminId">Admin ID *</label>
                        <input type="number" id="applyAdminId" name="adminId" class="form-control" required>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" onclick="closeModal('applyThemeModal')">Cancel</button>
                <button class="btn btn-primary" onclick="applyTheme()">Apply Theme</button>
            </div>
        </div>
    </div>
    
    <!-- Edit Theme Modal -->
    <div class="modal" id="editThemeModal">
        <div class="modal-content">
            <div class="modal-header">
                <div class="modal-title">Edit Theme</div>
                <button class="modal-close" onclick="closeModal('editThemeModal')">&times;</button>
            </div>
            <div class="modal-body">
                <form id="editThemeForm">
                    <input type="hidden" id="editThemeId">
                    <div class="form-group">
                        <label for="editThemeName">Theme Name</label>
                        <input type="text" id="editThemeName" name="themeName" class="form-control">
                    </div>
                    <div class="form-group">
                        <label for="editThemeDescription">Description</label>
                        <textarea id="editThemeDescription" name="themeDescription" class="form-control" rows="4"></textarea>
                    </div>
                    <div class="form-group">
                        <label for="editThemePrice">Price Amount ($)</label>
                        <input type="number" id="editThemePrice" name="themePrice" class="form-control" step="0.01" min="0">
                    </div>
                    <div class="form-group">
                        <label for="editPriceDuration">Price Duration</label>
                        <select id="editPriceDuration" name="priceDuration" class="form-control">
                            <option value="7_days">7 Days</option>
                            <option value="30_days">30 Days</option>
                            <option value="90_days">90 Days</option>
                            <option value="365_days">365 Days</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="editIsActive">Status</label>
                        <select id="editIsActive" name="isActive" class="form-control">
                            <option value="1">Active</option>
                            <option value="0">Inactive</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="editAdminId">Admin ID *</label>
                        <input type="number" id="editAdminId" name="adminId" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label>Update Image (Optional)</label>
                        <div class="image-preview" onclick="document.getElementById('editImageUpload').click()">
                            <span id="editImagePreviewText">
                                <i class="fas fa-cloud-upload-alt fa-3x"></i><br>
                                Click to change image
                            </span>
                            <img id="editImagePreview" style="display: none;">
                        </div>
                        <input type="file" id="editImageUpload" name="themeImage" accept="image/*" style="display: none;" onchange="previewEditImage(event)">
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-danger" onclick="deleteTheme()">Delete</button>
                <button class="btn btn-secondary" onclick="closeModal('editThemeModal')">Cancel</button>
                <button class="btn btn-primary" onclick="updateTheme()">Update Theme</button>
            </div>
        </div>
    </div>
    
    <!-- Room Theme Details Modal -->
    <div class="modal" id="roomDetailsModal">
        <div class="modal-content">
            <div class="modal-header">
                <div class="modal-title">Room Theme Details</div>
                <button class="modal-close" onclick="closeModal('roomDetailsModal')">&times;</button>
            </div>
            <div class="modal-body">
                <div id="roomDetailsContent">
                    Loading...
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" onclick="closeModal('roomDetailsModal')">Close</button>
            </div>
        </div>
    </div>
    
    <!-- Alert Container -->
    <div id="alertContainer" style="position: fixed; top: 20px; right: 20px; z-index: 9999; max-width: 400px;"></div>
    

















<script>
    // Configuration
    const config = {
        apiEndpoint: 'https://swanstarvoice.online/room_theme_api.php',
        defaultDuration: 7,
        refreshInterval: 30000,
        currentPage: 1,
        itemsPerPage: 12,
        currentThemePage: 1,
        currentRoomPage: 1
    };
    
    console.log('Script initialized. Config:', config);
    
    // Load saved settings - FIXED: Always use full URL if saved value is relative
    function loadSettings() {
        console.log('loadSettings() called');
        const savedEndpoint = localStorage.getItem('themeApiEndpoint');
        const savedDuration = localStorage.getItem('themeDefaultDuration');
        const savedInterval = localStorage.getItem('themeRefreshInterval');
        
        console.log('Saved settings from localStorage:', {
            endpoint: savedEndpoint,
            duration: savedDuration,
            interval: savedInterval
        });
        
        // FIX: Check if saved endpoint is relative path, convert to full URL if needed
        if (savedEndpoint) {
            if (savedEndpoint.startsWith('http')) {
                config.apiEndpoint = savedEndpoint;
            } else {
                // Convert relative path to absolute URL
                const baseUrl = window.location.origin;
                config.apiEndpoint = baseUrl + '/' + savedEndpoint.replace(/^\//, '');
                console.log('Converted relative path to absolute URL:', config.apiEndpoint);
            }
        }
        
        if (savedDuration) config.defaultDuration = parseInt(savedDuration);
        if (savedInterval) config.refreshInterval = parseInt(savedInterval);
        
        // Ensure the input shows the full URL
        document.getElementById('apiEndpoint').value = config.apiEndpoint;
        document.getElementById('defaultDuration').value = config.defaultDuration;
        document.getElementById('refreshInterval').value = config.refreshInterval / 1000;
        
        console.log('Settings loaded. Current config:', config);
    }
    
    // Save settings - FIXED: Always save full URL
    function saveSettings() {
        console.log('saveSettings() called');
        let endpoint = document.getElementById('apiEndpoint').value;
        
        // Ensure we save the endpoint as a full URL
        if (!endpoint.startsWith('http')) {
            const baseUrl = window.location.origin;
            endpoint = baseUrl + '/' + endpoint.replace(/^\//, '');
            document.getElementById('apiEndpoint').value = endpoint;
            console.log('Converted to full URL:', endpoint);
        }
        
        config.apiEndpoint = endpoint;
        config.defaultDuration = parseInt(document.getElementById('defaultDuration').value);
        config.refreshInterval = parseInt(document.getElementById('refreshInterval').value) * 1000;
        
        console.log('Saving to localStorage:', {
            endpoint: config.apiEndpoint,
            duration: config.defaultDuration,
            interval: config.refreshInterval
        });
        
        localStorage.setItem('themeApiEndpoint', config.apiEndpoint);
        localStorage.setItem('themeDefaultDuration', config.defaultDuration);
        localStorage.setItem('themeRefreshInterval', config.refreshInterval);
        
        showAlert('Settings saved successfully!', 'success');
        clearInterval(refreshInterval);
        setupAutoRefresh();
        
        console.log('Settings saved successfully');
    }
    
    // Alert system
    function showAlert(message, type = 'success') {
        console.log(`showAlert() called: ${type} - ${message}`);
        const alertContainer = document.getElementById('alertContainer');
        const alertId = 'alert-' + Date.now();
        
        const alert = document.createElement('div');
        alert.className = `alert alert-${type}`;
        alert.id = alertId;
        alert.innerHTML = `
            <i class="fas fa-${type === 'success' ? 'check-circle' : type === 'error' ? 'exclamation-circle' : 'info-circle'}"></i>
            <span>${message}</span>
        `;
        
        alertContainer.appendChild(alert);
        
        console.log(`Alert ${alertId} created and appended`);
        
        // Remove alert after 5 seconds
        setTimeout(() => {
            const alertToRemove = document.getElementById(alertId);
            if (alertToRemove) {
                console.log(`Removing alert ${alertId}`);
                alertToRemove.style.opacity = '0';
                alertToRemove.style.transform = 'translateX(20px)';
                setTimeout(() => alertToRemove.remove(), 300);
            }
        }, 5000);
    }
    
    // Tab switching
    function switchTab(tabName) {
        console.log(`switchTab() called with: ${tabName}`);
        
        // Update tabs
        const tabs = document.querySelectorAll('.tab');
        console.log(`Found ${tabs.length} tabs`);
        
        tabs.forEach(tab => {
            const wasActive = tab.classList.contains('active');
            tab.classList.remove('active');
            if (tab.textContent.includes(tabName.charAt(0).toUpperCase() + tabName.slice(1))) {
                tab.classList.add('active');
                console.log(`Tab "${tab.textContent}" set to active`);
            }
        });
        
        // Update tab contents
        document.querySelectorAll('.tab-content').forEach(content => {
            content.classList.remove('active');
        });
        
        const targetTab = document.getElementById(tabName + '-tab');
        if (targetTab) {
            targetTab.classList.add('active');
            console.log(`Tab content "${tabName}-tab" set to active`);
        } else {
            console.error(`Tab content "${tabName}-tab" not found!`);
        }
        
        // Load data for the tab
        console.log(`Loading data for tab: ${tabName}`);
        switch(tabName) {
            case 'themes':
                loadThemes();
                break;
            case 'rooms':
                loadRooms();
                break;
            case 'settings':
                loadSettings();
                break;
            case 'create':
                console.log('Create tab selected - no data to load');
                break;
            default:
                console.warn(`Unknown tab: ${tabName}`);
        }
    }
    
    // Image preview
    function previewImage(event) {
        console.log('previewImage() called', event);
        const input = event.target;
        const preview = document.getElementById('imagePreview');
        const previewText = document.getElementById('imagePreviewText');
        
        console.log('File input:', input);
        console.log('Files:', input.files);
        
        if (input.files && input.files[0]) {
            console.log('File selected:', input.files[0]);
            const reader = new FileReader();
            reader.onload = function(e) {
                console.log('File read successfully');
                preview.src = e.target.result;
                preview.style.display = 'block';
                previewText.style.display = 'none';
            }
            reader.onerror = function(e) {
                console.error('Error reading file:', e);
            }
            reader.readAsDataURL(input.files[0]);
        } else {
            console.log('No file selected');
        }
    }
    
    function previewEditImage(event) {
        console.log('previewEditImage() called', event);
        const input = event.target;
        const preview = document.getElementById('editImagePreview');
        const previewText = document.getElementById('editImagePreviewText');
        
        if (input.files && input.files[0]) {
            console.log('Edit file selected:', input.files[0]);
            const reader = new FileReader();
            reader.onload = function(e) {
                console.log('Edit file read successfully');
                preview.src = e.target.result;
                preview.style.display = 'block';
                previewText.style.display = 'none';
            }
            reader.readAsDataURL(input.files[0]);
        }
    }
    
    // Modal functions
    function showModal(modalId) {
        console.log(`showModal() called: ${modalId}`);
        const modal = document.getElementById(modalId);
        if (modal) {
            modal.classList.add('active');
            console.log(`Modal ${modalId} shown`);
        } else {
            console.error(`Modal ${modalId} not found!`);
        }
    }
    
    function closeModal(modalId) {
        console.log(`closeModal() called: ${modalId}`);
        const modal = document.getElementById(modalId);
        if (modal) {
            modal.classList.remove('active');
            console.log(`Modal ${modalId} closed`);
        }
    }
    
    // Create theme form submission
    document.getElementById('createThemeForm').addEventListener('submit', async function(e) {
        console.log('Create theme form submitted');
        e.preventDefault();
        
        const formData = new FormData();
        formData.append('action', 'create_theme');
        formData.append('name', document.getElementById('themeName').value);
        formData.append('description', document.getElementById('themeDescription').value);
        formData.append('price_duration', document.getElementById('priceDuration').value);
        formData.append('price_amount', document.getElementById('themePrice').value);
        formData.append('admin_id', document.getElementById('adminId').value);
        formData.append('theme_image', document.getElementById('imageUpload').files[0]);
        
        console.log('Form data prepared:', {
            name: document.getElementById('themeName').value,
            adminId: document.getElementById('adminId').value,
            hasImage: !!document.getElementById('imageUpload').files[0],
            apiEndpoint: config.apiEndpoint
        });
        
        try {
            console.log(`Sending request to: ${config.apiEndpoint}`);
            const response = await fetch(config.apiEndpoint, {
                method: 'POST',
                body: formData
            });
            
            console.log('Response received:', response);
            
            // Check if response is OK before parsing JSON
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status} ${response.statusText}`);
            }
            
            // Try to get response as text first for debugging
            const responseText = await response.text();
            console.log('Response text:', responseText);
            
            let result;
            try {
                result = JSON.parse(responseText);
                console.log('Response JSON:', result);
            } catch (jsonError) {
                console.error('Failed to parse JSON:', jsonError);
                console.error('Response was:', responseText);
                throw new Error(`Invalid JSON response: ${responseText.substring(0, 100)}...`);
            }
            
            if (result.status === 'success') {
                console.log('Theme creation successful');
                showAlert('Theme created successfully!', 'success');
                resetCreateForm();
                loadThemes();
                switchTab('themes');
            } else {
                console.log('Theme creation failed:', result.message);
                showAlert(result.message || 'Failed to create theme', 'error');
            }
        } catch (error) {
            console.error('Network error:', error);
            showAlert('API Error: ' + error.message, 'error');
        }
    });
    
    function resetCreateForm() {
        console.log('resetCreateForm() called');
        document.getElementById('createThemeForm').reset();
        document.getElementById('imagePreview').style.display = 'none';
        document.getElementById('imagePreviewText').style.display = 'block';
        console.log('Create form reset');
    }
    
    // Load themes - FIXED: Better error handling
    async function loadThemes() {
        console.log('loadThemes() called');
        const container = document.getElementById('themes-container');
        console.log('Themes container:', container);
        
        container.innerHTML = `
            <div class="loading">
                <i class="fas fa-spinner"></i>
                <p>Loading themes...</p>
            </div>
        `;
        
        const url = `${config.apiEndpoint}?action=get_all_themes&_=${Date.now()}`; // Add timestamp to prevent caching
        console.log(`Fetching themes from: ${url}`);
        
        try {
            const response = await fetch(url);
            console.log('Themes response status:', response.status, response.statusText);
            
            // Check if response is OK
            if (!response.ok) {
                throw new Error(`HTTP ${response.status}: ${response.statusText}`);
            }
            
            const responseText = await response.text();
            console.log('Themes response text (first 500 chars):', responseText.substring(0, 500));
            
            let result;
            try {
                result = JSON.parse(responseText);
            } catch (jsonError) {
                console.error('Failed to parse JSON:', jsonError);
                throw new Error('Server returned invalid JSON. Check API endpoint.');
            }
            
            console.log('Themes result:', result);
            
            if (result.status === 'success') {
                console.log(`Successfully loaded ${result.data ? result.data.length : 0} themes`);
                displayThemes(result.data);
            } else {
                console.error('Failed to load themes:', result.message);
                container.innerHTML = `
                    <div class="empty-state">
                        <i class="fas fa-exclamation-circle"></i>
                        <h3>Failed to load themes</h3>
                        <p>${result.message || 'Please check API endpoint'}</p>
                        <p>Current endpoint: ${config.apiEndpoint}</p>
                    </div>
                `;
            }
        } catch (error) {
            console.error('Network error loading themes:', error);
            container.innerHTML = `
                <div class="empty-state">
                    <i class="fas fa-exclamation-circle"></i>
                    <h3>Network Error</h3>
                    <p>${error.message}</p>
                    <p>API Endpoint: ${config.apiEndpoint}</p>
                    <button class="btn btn-primary" onclick="testApiConnection()" style="margin-top: 10px;">
                        Test API Connection
                    </button>
                </div>
            `;
        }
    }
    
    // function displayThemes(themes) {
    //     console.log('displayThemes() called with:', themes);
    //     const container = document.getElementById('themes-container');
        
    //     if (!themes || themes.length === 0) {
    //         console.log('No themes to display');
    //         container.innerHTML = `
    //             <div class="empty-state">
    //                 <i class="fas fa-palette"></i>
    //                 <h3>No Themes Found</h3>
    //                 <p>Create your first theme to get started!</p>
    //                 <button class="btn btn-primary" onclick="switchTab('create')" style="margin-top: 20px;">
    //                     <i class="fas fa-plus"></i> Create Theme
    //                 </button>
    //             </div>
    //         `;
    //         return;
    //     }
        
    //     console.log(`Displaying ${themes.length} themes`);
    //     let html = '<div class="theme-grid">';
        
    //     themes.forEach((theme, index) => {
    //         console.log(`Theme ${index}:`, theme);
    //         const isActive = theme.is_active == 1;
    //         const activeCount = theme.active_applications || 0;
            
    //         html += `
    //             <div class="theme-card" data-theme-id="${theme.id}">
    //                 <img src="${theme.theme_image}" alt="${theme.name}" class="theme-image" onerror="this.onerror=null; this.src='https://via.placeholder.com/300x200?text=No+Image';">
    //                 <div class="theme-info">
    //                     <div class="theme-name">${theme.name}</div>
    //                     <div class="theme-description">${theme.description || 'No description'}</div>
    //                     <div class="theme-meta">
    //                         <div class="theme-price">$${parseFloat(theme.price_amount).toFixed(2)} / ${theme.price_duration.replace('_', ' ')}</div>
    //                         <div class="theme-actions">
    //                             <span class="badge ${isActive ? 'badge-success' : 'badge-danger'}">
    //                                 ${isActive ? 'Active' : 'Inactive'}
    //                             </span>
    //                             ${activeCount > 0 ? `<span class="badge badge-warning">${activeCount} room(s)</span>` : ''}
    //                         </div>
    //                     </div>
    //                     <div style="margin-top: 15px; display: flex; gap: 10px;">
    //                         <button class="btn btn-primary btn-sm" onclick="showApplyThemeModal(${theme.id})">
    //                             <i class="fas fa-paint-roller"></i> Apply
    //                         </button>
    //                         <button class="btn btn-secondary btn-sm" onclick="showEditThemeModal(${theme.id})">
    //                             <i class="fas fa-edit"></i> Edit
    //                         </button>
    //                     </div>
    //                 </div>
    //             </div>
    //         `;
    //     });
        
    //     html += '</div>';
    //     container.innerHTML = html;
    //     console.log('Themes displayed successfully');
    // }
    function displayThemes(themes) {
    console.log('displayThemes() called with:', themes);
    const container = document.getElementById('themes-container');
    
    if (!themes || themes.length === 0) {
        console.log('No themes to display');
        container.innerHTML = `
            <div class="empty-state">
                <i class="fas fa-palette"></i>
                <h3>No Themes Found</h3>
                <p>Create your first theme to get started!</p>
                <button class="btn btn-primary" onclick="switchTab('create')" style="margin-top: 20px;">
                    <i class="fas fa-plus"></i> Create Theme
                </button>
            </div>
        `;
        return;
    }
    
    console.log(`Displaying ${themes.length} themes`);
    let html = '<div class="theme-grid">';
    
    themes.forEach((theme, index) => {
        console.log(`Theme ${index}:`, theme);
        const isActive = theme.is_active == 1;
        const activeCount = theme.active_applications || 0;
        
        // FIXED: Check if theme_image has a full URL, if not add the base URL
        let imageUrl = theme.theme_image;
        if (imageUrl && !imageUrl.startsWith('http')) {
            // Add the base URL to relative paths
            imageUrl = 'https://swanstarvoice.online' + (imageUrl.startsWith('/') ? '' : '/') + imageUrl;
        }
        console.log(`Image URL for theme ${theme.id}: ${imageUrl}`);
        
        html += `
            <div class="theme-card" data-theme-id="${theme.id}">
                <img src="${imageUrl}" alt="${theme.name}" class="theme-image" onerror="this.onerror=null; this.src='https://via.placeholder.com/300x200?text=No+Image';">
                <div class="theme-info">
                    <div class="theme-name">${theme.name}</div>
                    <div class="theme-description">${theme.description || 'No description'}</div>
                    <div class="theme-meta">
                        <div class="theme-price">$${parseFloat(theme.price_amount).toFixed(2)} / ${theme.price_duration.replace('_', ' ')}</div>
                        <div class="theme-actions">
                            <span class="badge ${isActive ? 'badge-success' : 'badge-danger'}">
                                ${isActive ? 'Active' : 'Inactive'}
                            </span>
                            ${activeCount > 0 ? `<span class="badge badge-warning">${activeCount} room(s)</span>` : ''}
                        </div>
                    </div>
                    <div style="margin-top: 15px; display: flex; gap: 10px;">
                        <button class="btn btn-primary btn-sm" onclick="showApplyThemeModal(${theme.id})">
                            <i class="fas fa-paint-roller"></i> Apply
                        </button>
                        <button class="btn btn-secondary btn-sm" onclick="showEditThemeModal(${theme.id})">
                            <i class="fas fa-edit"></i> Edit
                        </button>
                    </div>
                </div>
            </div>
        `;
    });
    
    html += '</div>';
    container.innerHTML = html;
    console.log('Themes displayed successfully');
}
    // Search themes
    function searchThemes() {
        console.log('searchThemes() called');
        const searchTerm = document.getElementById('searchThemes').value.toLowerCase();
        console.log(`Search term: "${searchTerm}"`);
        
        const themeCards = document.querySelectorAll('.theme-card');
        console.log(`Found ${themeCards.length} theme cards to filter`);
        
        themeCards.forEach((card, index) => {
            const themeName = card.querySelector('.theme-name').textContent.toLowerCase();
            const themeDesc = card.querySelector('.theme-description').textContent.toLowerCase();
            
            const matches = themeName.includes(searchTerm) || themeDesc.includes(searchTerm);
            card.style.display = matches ? 'block' : 'none';
            
            if (!matches) {
                console.log(`Card ${index} hidden (doesn't match search)`);
            }
        });
    }
    
    // Test API connection
    async function testApiConnection() {
        console.log('Testing API connection to:', config.apiEndpoint);
        showAlert('Testing API connection...', 'warning');
        
        try {
            const response = await fetch(config.apiEndpoint + '?action=test');
            const text = await response.text();
            console.log('API test response:', text);
            
            if (response.ok) {
                showAlert('API is reachable! Status: ' + response.status, 'success');
            } else {
                showAlert('API error: ' + response.status + ' - ' + text, 'error');
            }
        } catch (error) {
            showAlert('Cannot connect to API: ' + error.message, 'error');
        }
    }
    
    // Show apply theme modal
    async function showApplyThemeModal(themeId) {
        console.log(`showApplyThemeModal() called with themeId: ${themeId}`);
        document.getElementById('applyThemeId').value = themeId;
        document.getElementById('applyAdminId').value = '';
        document.getElementById('durationDays').value = config.defaultDuration;
        
        // Load rooms
        const select = document.getElementById('selectRoom');
        select.innerHTML = '<option value="">Loading rooms...</option>';
        
        console.log('Loading rooms for apply modal');
        
        try {
            const response = await fetch(`${config.apiEndpoint}?action=get_all_rooms`);
            const result = await response.json();
            console.log('Rooms response:', result);
            
            if (result.status === 'success') {
                console.log(`Loaded ${result.data.length} rooms`);
                select.innerHTML = '<option value="">Select a room</option>';
                result.data.forEach(room => {
                    const option = document.createElement('option');
                    option.value = room.id;
                    option.textContent = `${room.name} (${room.room_code || 'No code'})`;
                    select.appendChild(option);
                });
            } else {
                console.error('Failed to load rooms:', result.message);
                select.innerHTML = '<option value="">Error loading rooms</option>';
            }
        } catch (error) {
            console.error('Error loading rooms:', error);
            select.innerHTML = '<option value="">Network error loading rooms</option>';
        }
        
        showModal('applyThemeModal');
        console.log('Apply theme modal shown');
    }
    
    // Apply theme to room
    async function applyTheme() {
        console.log('applyTheme() called');
        const themeId = document.getElementById('applyThemeId').value;
        const roomId = document.getElementById('selectRoom').value;
        const durationDays = document.getElementById('durationDays').value;
        const pricePaid = document.getElementById('applyPrice').value;
        const adminId = document.getElementById('applyAdminId').value;
        
        console.log('Apply theme data:', {
            themeId,
            roomId,
            durationDays,
            pricePaid,
            adminId
        });
        
        if (!roomId || !adminId) {
            console.warn('Validation failed: Missing roomId or adminId');
            showAlert('Please fill all required fields', 'error');
            return;
        }
        
        const formData = new FormData();
        formData.append('action', 'apply_theme_to_room');
        formData.append('theme_id', themeId);
        formData.append('room_id', roomId);
        formData.append('admin_id', adminId);
        formData.append('duration_days', durationDays);
        formData.append('price_paid', pricePaid);
        
        console.log('Sending apply theme request to:', config.apiEndpoint);
        
        try {
            const response = await fetch(config.apiEndpoint, {
                method: 'POST',
                body: formData
            });
            
            console.log('Apply theme response:', response);
            
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            
            const result = await response.json();
            console.log('Apply theme result:', result);
            
            if (result.status === 'success') {
                console.log('Theme applied successfully');
                showAlert('Theme applied successfully!', 'success');
                closeModal('applyThemeModal');
                loadRooms();
                loadThemes();
            } else {
                console.error('Failed to apply theme:', result.message);
                showAlert(result.message || 'Failed to apply theme', 'error');
            }
        } catch (error) {
            console.error('Network error applying theme:', error);
            showAlert('Network error: ' + error.message, 'error');
        }
    }
    
    // Show edit theme modal
    async function showEditThemeModal(themeId) {
        console.log(`showEditThemeModal() called with themeId: ${themeId}`);
        
        try {
            const url = `${config.apiEndpoint}?action=get_theme_by_id&theme_id=${themeId}`;
            console.log(`Fetching theme from: ${url}`);
            
            const response = await fetch(url);
            
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            
            const result = await response.json();
            console.log('Theme data response:', result);
            
            if (result.status === 'success' && result.data) {
                const theme = result.data;
                console.log('Theme data loaded:', theme);
                
                document.getElementById('editThemeId').value = theme.id;
                document.getElementById('editThemeName').value = theme.name;
                document.getElementById('editThemeDescription').value = theme.description || '';
                document.getElementById('editThemePrice').value = theme.price_amount;
                document.getElementById('editPriceDuration').value = theme.price_duration;
                document.getElementById('editIsActive').value = theme.is_active;
                document.getElementById('editAdminId').value = '';
                
                // Show current image
                const preview = document.getElementById('editImagePreview');
                const previewText = document.getElementById('editImagePreviewText');
                
                if (theme.theme_image) {
                    console.log('Theme has image:', theme.theme_image);
                    preview.src = theme.theme_image;
                    preview.style.display = 'block';
                    previewText.style.display = 'none';
                } else {
                    console.log('Theme has no image');
                    preview.style.display = 'none';
                    previewText.style.display = 'block';
                }
                
                showModal('editThemeModal');
                console.log('Edit theme modal shown');
            } else {
                console.error('Failed to load theme details:', result.message);
                showAlert('Failed to load theme details', 'error');
            }
        } catch (error) {
            console.error('Network error loading theme:', error);
            showAlert('Network error: ' + error.message, 'error');
        }
    }
    
    // Update theme
    async function updateTheme() {
        console.log('updateTheme() called');
        const themeId = document.getElementById('editThemeId').value;
        const adminId = document.getElementById('editAdminId').value;
        
        console.log('Update theme data:', {
            themeId,
            adminId
        });
        
        if (!adminId) {
            console.warn('Admin ID is required for update');
            showAlert('Admin ID is required', 'error');
            return;
        }
        
        const formData = new FormData();
        formData.append('action', 'update_theme');
        formData.append('theme_id', themeId);
        formData.append('admin_id', adminId);
        
        // Add optional fields
        const name = document.getElementById('editThemeName').value;
        const description = document.getElementById('editThemeDescription').value;
        const price = document.getElementById('editThemePrice').value;
        const duration = document.getElementById('editPriceDuration').value;
        const isActive = document.getElementById('editIsActive').value;
        
        console.log('Optional fields:', {
            name,
            description,
            price,
            duration,
            isActive
        });
        
        if (name) formData.append('name', name);
        if (description !== null) formData.append('description', description);
        if (price !== '') formData.append('price_amount', price);
        if (duration) formData.append('price_duration', duration);
        if (isActive !== '') formData.append('is_active', isActive);
        
        // Add image if uploaded
        const imageInput = document.getElementById('editImageUpload');
        if (imageInput.files && imageInput.files[0]) {
            console.log('Image file included in update:', imageInput.files[0]);
            formData.append('theme_image', imageInput.files[0]);
        }
        
        console.log('Sending update request to:', config.apiEndpoint);
        
        try {
            const response = await fetch(config.apiEndpoint, {
                method: 'POST',
                body: formData
            });
            
            console.log('Update response:', response);
            
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            
            const result = await response.json();
            console.log('Update result:', result);
            
            if (result.status === 'success') {
                console.log('Theme updated successfully');
                showAlert('Theme updated successfully!', 'success');
                closeModal('editThemeModal');
                loadThemes();
            } else {
                console.error('Failed to update theme:', result.message);
                showAlert(result.message || 'Failed to update theme', 'error');
            }
        } catch (error) {
            console.error('Network error updating theme:', error);
            showAlert('Network error: ' + error.message, 'error');
        }
    }
    
    // Delete theme
    async function deleteTheme() {
        console.log('deleteTheme() called');
        const themeId = document.getElementById('editThemeId').value;
        const adminId = document.getElementById('editAdminId').value;
        
        console.log('Delete theme data:', {
            themeId,
            adminId
        });
        
        if (!adminId) {
            console.warn('Admin ID is required for delete');
            showAlert('Admin ID is required', 'error');
            return;
        }
        
        if (!confirm('Are you sure you want to delete this theme? This action cannot be undone.')) {
            console.log('Theme deletion cancelled by user');
            return;
        }
        
        const formData = new FormData();
        formData.append('action', 'delete_theme');
        formData.append('theme_id', themeId);
        formData.append('admin_id', adminId);
        
        console.log('Sending delete request to:', config.apiEndpoint);
        
        try {
            const response = await fetch(config.apiEndpoint, {
                method: 'POST',
                body: formData
            });
            
            console.log('Delete response:', response);
            
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            
            const result = await response.json();
            console.log('Delete result:', result);
            
            if (result.status === 'success') {
                console.log('Theme deleted successfully');
                showAlert('Theme deleted successfully!', 'success');
                closeModal('editThemeModal');
                loadThemes();
            } else {
                console.error('Failed to delete theme:', result.message);
                showAlert(result.message || 'Failed to delete theme', 'error');
            }
        } catch (error) {
            console.error('Network error deleting theme:', error);
            showAlert('Network error: ' + error.message, 'error');
        }
    }
    
    // Load rooms with themes
    async function loadRooms(page = 1) {
        console.log(`loadRooms() called with page: ${page}`);
        config.currentRoomPage = page;
        const container = document.getElementById('rooms-container');
        console.log('Rooms container:', container);
        
        const searchTerm = document.getElementById('searchRooms').value || '';
        const url = `${config.apiEndpoint}?action=get_rooms_with_themes&page=${page}&limit=${config.itemsPerPage}&search=${searchTerm}&_=${Date.now()}`;
        console.log(`Fetching rooms from: ${url}`);
        
        container.innerHTML = `
            <div class="loading">
                <i class="fas fa-spinner"></i>
                <p>Loading rooms...</p>
            </div>
        `;
        
        try {
            const response = await fetch(url);
            console.log('Rooms response status:', response.status, response.statusText);
            
            if (!response.ok) {
                throw new Error(`HTTP ${response.status}: ${response.statusText}`);
            }
            
            const responseText = await response.text();
            console.log('Rooms response text (first 500 chars):', responseText.substring(0, 500));
            
            let result;
            try {
                result = JSON.parse(responseText);
            } catch (jsonError) {
                console.error('Failed to parse JSON:', jsonError);
                throw new Error('Server returned invalid JSON');
            }
            
            console.log('Rooms result:', result);
            
            if (result.status === 'success') {
                console.log(`Successfully loaded ${result.data ? result.data.length : 0} rooms`);
                displayRooms(result.data, result.total, result.total_pages, page);
            } else {
                console.error('Failed to load rooms:', result.message);
                container.innerHTML = `
                    <div class="empty-state">
                        <i class="fas fa-exclamation-circle"></i>
                        <h3>Failed to load rooms</h3>
                        <p>${result.message || 'Please try again later'}</p>
                        <p>Current endpoint: ${config.apiEndpoint}</p>
                    </div>
                `;
            }
        } catch (error) {
            console.error('Network error loading rooms:', error);
            container.innerHTML = `
                <div class="empty-state">
                    <i class="fas fa-exclamation-circle"></i>
                    <h3>Network Error</h3>
                    <p>${error.message}</p>
                    <p>API Endpoint: ${config.apiEndpoint}</p>
                </div>
            `;
        }
    }
    
    function displayRooms(rooms, total, totalPages, currentPage) {
        console.log('displayRooms() called with:', {
            rooms,
            total,
            totalPages,
            currentPage
        });
        
        const container = document.getElementById('rooms-container');
        
        if (!rooms || rooms.length === 0) {
            console.log('No rooms to display');
            container.innerHTML = `
                <div class="empty-state">
                    <i class="fas fa-door-closed"></i>
                    <h3>No Rooms Found</h3>
                    <p>No rooms match your search criteria.</p>
                </div>
            `;
            document.getElementById('rooms-pagination').innerHTML = '';
            return;
        }
        
        console.log(`Displaying ${rooms.length} rooms`);
        let html = '<div class="rooms-grid">';
        
        rooms.forEach((room, index) => {
            console.log(`Room ${index}:`, room);
            const hasTheme = room.theme_name && room.theme_image;
            const daysRemaining = room.days_remaining !== null ? parseInt(room.days_remaining) : null;
            
            html += `
                <div class="room-card" data-room-id="${room.id}">
                    <div class="room-header">
                        <div class="room-title">${room.name}</div>
                        <div class="room-code">Code: ${room.room_code || 'N/A'}</div>
                    </div>
                    <div class="room-body">
                        <div class="room-theme">
                            <div class="theme-status ${hasTheme ? 'status-active' : 'status-inactive'}">
                                ${hasTheme ? 'Theme Applied' : 'No Theme'}
                            </div>
                            
                            ${hasTheme ? `
<img src="${room.theme_image.startsWith('http') ? room.theme_image : 'https://swanstarvoice.online' + (room.theme_image.startsWith('/') ? '' : '/') + room.theme_image}" alt="${room.theme_name}" class="room-theme-image" onerror="this.onerror=null; this.src='https://via.placeholder.com/350x150?text=Theme+Image';">                                <div class="theme-name">${room.theme_name}</div>
                                <div class="theme-details">
                                    <div><strong>Applied:</strong> ${new Date(room.applied_at).toLocaleDateString()}</div>
                                    <div><strong>Expires:</strong> ${new Date(room.expires_at).toLocaleDateString()}</div>
                                    <div><strong>By:</strong> ${room.applied_by_username || 'Admin'}</div>
                                    ${daysRemaining !== null ? `
                                        <div>
                                            <strong>Remaining:</strong> 
                                            <span class="${daysRemaining <= 3 ? 'badge badge-danger' : daysRemaining <= 7 ? 'badge badge-warning' : ''}">
                                                ${daysRemaining} day(s)
                                            </span>
                                        </div>
                                    ` : ''}
                                </div>
                            ` : `
                                <div class="empty-state" style="padding: 20px;">
                                    <i class="fas fa-palette" style="font-size: 40px;"></i>
                                    <p>No theme applied</p>
                                </div>
                            `}
                        </div>
                        <div style="display: flex; gap: 10px; margin-top: 15px;">
                            ${hasTheme ? `
                                <button class="btn btn-danger btn-sm" onclick="removeRoomTheme(${room.id})" style="flex: 1;">
                                    <i class="fas fa-trash"></i> Remove Theme
                                </button>
                            ` : `
                                <button class="btn btn-primary btn-sm" onclick="showApplyToRoom(${room.id})" style="flex: 1;">
                                    <i class="fas fa-paint-roller"></i> Apply Theme
                                </button>
                            `}
                            <button class="btn btn-secondary btn-sm" onclick="showRoomDetails(${room.id})" style="flex: 1;">
                                <i class="fas fa-info-circle"></i> Details
                            </button>
                        </div>
                    </div>
                </div>
            `;
        });
        
        html += '</div>';
        container.innerHTML = html;
        
        // Update pagination
        updatePagination('rooms-pagination', totalPages, currentPage, loadRooms);
        console.log('Rooms displayed successfully');
    }
    
    function updatePagination(containerId, totalPages, currentPage, callback) {
        console.log(`updatePagination() called:`, {
            containerId,
            totalPages,
            currentPage,
            callback: callback.name
        });
        
        const container = document.getElementById(containerId);
        
        if (totalPages <= 1) {
            console.log('Only one page or less, hiding pagination');
            container.innerHTML = '';
            return;
        }
        
        console.log(`Creating pagination for ${totalPages} pages, current: ${currentPage}`);
        let html = '';
        
        // Previous button
        if (currentPage > 1) {
            html += `<button class="page-btn" onclick="${callback.name}(${currentPage - 1})"><i class="fas fa-chevron-left"></i></button>`;
        }
        
        // Page numbers
        const startPage = Math.max(1, currentPage - 2);
        const endPage = Math.min(totalPages, currentPage + 2);
        
        console.log(`Page range: ${startPage} to ${endPage}`);
        
        for (let i = startPage; i <= endPage; i++) {
            html += `<button class="page-btn ${i === currentPage ? 'active' : ''}" onclick="${callback.name}(${i})">${i}</button>`;
        }
        
        // Next button
        if (currentPage < totalPages) {
            html += `<button class="page-btn" onclick="${callback.name}(${currentPage + 1})"><i class="fas fa-chevron-right"></i></button>`;
        }
        
        container.innerHTML = html;
        console.log('Pagination updated');
    }
    
    // Search rooms
    function searchRooms() {
        console.log('searchRooms() called');
        const searchTerm = document.getElementById('searchRooms').value;
        console.log(`Search term: "${searchTerm}"`);
        loadRooms(1);
    }
    
    // Filter rooms
    function filterRooms(filterType) {
        console.log(`filterRooms() called with filter: ${filterType}`, event);
        
        // Update active filter tab
        document.querySelectorAll('.filter-tab').forEach(tab => {
            tab.classList.remove('active');
        });
        event.target.classList.add('active');
        
        console.log(`Filter ${filterType} activated`);
        
        // Note: This is a client-side filter. For server-side filtering,
        // you would need to modify the API call in loadRooms()
        const roomCards = document.querySelectorAll('.room-card');
        console.log(`Found ${roomCards.length} room cards to filter`);
        
        roomCards.forEach((card, index) => {
            const hasTheme = card.querySelector('.status-active');
            const daysRemainingText = card.querySelector('.badge');
            let daysRemaining = null;
            
            if (daysRemainingText) {
                const match = daysRemainingText.textContent.match(/(\d+)/);
                if (match) daysRemaining = parseInt(match[1]);
            }
            
            let showCard = true;
            
            switch (filterType) {
                case 'with_theme':
                    showCard = hasTheme !== null;
                    break;
                case 'without_theme':
                    showCard = hasTheme === null;
                    break;
                case 'expiring':
                    showCard = hasTheme !== null && daysRemaining !== null && daysRemaining <= 7;
                    break;
                case 'all':
                    showCard = true;
                    break;
                default:
                    console.warn(`Unknown filter type: ${filterType}`);
                    showCard = true;
            }
            
            card.style.display = showCard ? 'block' : 'none';
            
            if (!showCard) {
                console.log(`Card ${index} hidden by filter`);
            }
        });
        
        console.log(`Filter ${filterType} applied`);
    }
    
    // Remove theme from room
    async function removeRoomTheme(roomId) {
        console.log(`removeRoomTheme() called for roomId: ${roomId}`);
        
        if (!confirm('Are you sure you want to remove the theme from this room?')) {
            console.log('Theme removal cancelled by user');
            return;
        }
        
        const adminId = prompt('Please enter your Admin ID:');
        if (!adminId) {
            console.log('Admin ID not provided, cancelling removal');
            return;
        }
        
        console.log(`Removing theme from room ${roomId} by admin ${adminId}`);
        
        const formData = new FormData();
        formData.append('action', 'remove_theme_from_room');
        formData.append('room_id', roomId);
        formData.append('admin_id', adminId);
        
        try {
            const response = await fetch(config.apiEndpoint, {
                method: 'POST',
                body: formData
            });
            
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            
            const result = await response.json();
            console.log('Remove theme response:', result);
            
            if (result.status === 'success') {
                console.log('Theme removed successfully');
                showAlert('Theme removed successfully!', 'success');
                loadRooms(config.currentRoomPage);
            } else {
                console.error('Failed to remove theme:', result.message);
                showAlert(result.message || 'Failed to remove theme', 'error');
            }
        } catch (error) {
            console.error('Network error removing theme:', error);
            showAlert('Network error: ' + error.message, 'error');
        }
    }
    
    // Show apply theme to specific room
    async function showApplyToRoom(roomId) {
        console.log(`showApplyToRoom() called for roomId: ${roomId}`);
        
        // First load themes
        const themesResponse = await fetch(`${config.apiEndpoint}?action=get_all_themes`);
        const themesResult = await themesResponse.json();
        
        console.log('Available themes:', themesResult);
        
        if (themesResult.status !== 'success' || themesResult.data.length === 0) {
            console.warn('No themes available to apply');
            showAlert('No themes available to apply', 'error');
            return;
        }
        
        let themeOptions = '';
        themesResult.data.forEach(theme => {
            if (theme.is_active == 1) {
                themeOptions += `${theme.id}: ${theme.name} ($${theme.price_amount})\n`;
            }
        });
        
        console.log('Theme options:', themeOptions);
        
        const themeId = prompt(`Select theme for room ${roomId}:\n\n${themeOptions}`, '');
        if (!themeId) {
            console.log('Theme selection cancelled');
            return;
        }
        
        const durationDays = prompt('Enter duration in days:', config.defaultDuration);
        if (!durationDays) {
            console.log('Duration input cancelled');
            return;
        }
        
        const adminId = prompt('Enter your Admin ID:');
        if (!adminId) {
            console.log('Admin ID input cancelled');
            return;
        }
        
        const pricePaid = prompt('Enter price paid (leave empty for 0):', '0');
        
        console.log('Apply to room data:', {
            themeId,
            roomId,
            durationDays,
            adminId,
            pricePaid: pricePaid || '0'
        });
        
        // Apply the theme
        const formData = new FormData();
        formData.append('action', 'apply_theme_to_room');
        formData.append('theme_id', themeId);
        formData.append('room_id', roomId);
        formData.append('admin_id', adminId);
        formData.append('duration_days', durationDays);
        formData.append('price_paid', pricePaid || '0');
        
        try {
            const response = await fetch(config.apiEndpoint, {
                method: 'POST',
                body: formData
            });
            
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            
            const result = await response.json();
            console.log('Apply to room response:', result);
            
            if (result.status === 'success') {
                console.log('Theme applied to room successfully');
                showAlert('Theme applied successfully!', 'success');
                loadRooms(config.currentRoomPage);
            } else {
                console.error('Failed to apply theme to room:', result.message);
                showAlert(result.message || 'Failed to apply theme', 'error');
            }
        } catch (error) {
            console.error('Network error applying theme to room:', error);
            showAlert('Network error: ' + error.message, 'error');
        }
    }
    
    // Show room theme details
    async function showRoomDetails(roomId) {
        console.log(`showRoomDetails() called for roomId: ${roomId}`);
        const content = document.getElementById('roomDetailsContent');
        content.innerHTML = 'Loading...';
        
        try {
            const url = `${config.apiEndpoint}?action=get_room_themes&room_id=${roomId}`;
            console.log(`Fetching room details from: ${url}`);
            
            const response = await fetch(url);
            
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            
            const result = await response.json();
            console.log('Room details response:', result);
            
            if (result.status === 'success') {
                let html = '';
                
                if (result.active_theme) {
                    const theme = result.active_theme;
                    const daysRemaining = theme.days_remaining !== null ? parseInt(theme.days_remaining) : null;
                    
                    console.log('Active theme found:', theme);
                    
                    html += `
                        <div style="text-align: center; margin-bottom: 30px;">
                            <h3 style="margin-bottom: 10px;">Current Theme</h3>
<img src="${theme.theme_image.startsWith('http') ? theme.theme_image : 'https://swanstarvoice.online' + (theme.theme_image.startsWith('/') ? '' : '/') + theme.theme_image}" alt="${theme.theme_name}" style="width: 100%; max-height: 200px; object-fit: cover; border-radius: 10px; margin-bottom: 15px;" onerror="this.onerror=null; this.src='https://via.placeholder.com/500x200?text=Theme+Image';">                            <h4>${theme.theme_name}</h4>
                            <p>${theme.theme_description || 'No description'}</p>
                            
                            <div style="background: #f8f9fa; padding: 15px; border-radius: 10px; margin-top: 15px;">
                                <div style="display: flex; justify-content: space-between; margin-bottom: 8px;">
                                    <strong>Applied:</strong> ${new Date(theme.applied_at).toLocaleString()}
                                </div>
                                <div style="display: flex; justify-content: space-between; margin-bottom: 8px;">
                                    <strong>Expires:</strong> ${new Date(theme.expires_at).toLocaleString()}
                                </div>
                                <div style="display: flex; justify-content: space-between; margin-bottom: 8px;">
                                    <strong>Duration:</strong> ${theme.duration_days} days
                                </div>
                                <div style="display: flex; justify-content: space-between; margin-bottom: 8px;">
                                    <strong>Price Paid:</strong> $${parseFloat(theme.price_paid || 0).toFixed(2)}
                                </div>
                                <div style="display: flex; justify-content: space-between;">
                                    <strong>Applied By:</strong> ${theme.applied_by_username || 'Admin'}
                                </div>
                                ${daysRemaining !== null ? `
                                    <div style="margin-top: 15px; padding: 10px; background: ${daysRemaining <= 3 ? '#f8d7da' : daysRemaining <= 7 ? '#fff3cd' : '#d1ecf1'}; border-radius: 5px;">
                                        <strong>Days Remaining:</strong> ${daysRemaining}
                                    </div>
                                ` : ''}
                            </div>
                        </div>
                    `;
                } else {
                    console.log('No active theme for this room');
                    html += `
                        <div style="text-align: center; padding: 30px;">
                            <i class="fas fa-palette fa-3x" style="color: #6c757d; margin-bottom: 15px;"></i>
                            <h3>No Active Theme</h3>
                            <p>This room doesn't have an active theme applied.</p>
                        </div>
                    `;
                }
                
                // Theme history
                if (result.theme_history && result.theme_history.length > 0) {
                    console.log(`Found ${result.theme_history.length} theme history entries`);
                    
                    html += `
                        <div style="margin-top: 30px;">
                            <h4 style="margin-bottom: 15px; padding-bottom: 10px; border-bottom: 2px solid #dee2e6;">Theme History</h4>
                            <div style="max-height: 300px; overflow-y: auto;">
                                <table style="width: 100%; border-collapse: collapse;">
                                    <thead>
                                        <tr style="background: #f8f9fa;">
                                            <th style="padding: 10px; text-align: left; border-bottom: 2px solid #dee2e6;">Theme</th>
                                            <th style="padding: 10px; text-align: left; border-bottom: 2px solid #dee2e6;">Applied</th>
                                            <th style="padding: 10px; text-align: left; border-bottom: 2px solid #dee2e6;">Expired</th>
                                            <th style="padding: 10px; text-align: left; border-bottom: 2px solid #dee2e6;">Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                    `;
                    
                    result.theme_history.forEach(history => {
                        const isActive = history.is_active == 1;
                        const expired = history.expires_at && new Date(history.expires_at) < new Date();
                        
                        html += `
                            <tr style="border-bottom: 1px solid #dee2e6;">
                                <td style="padding: 10px;">${history.theme_name}</td>
                                <td style="padding: 10px;">${new Date(history.applied_at).toLocaleDateString()}</td>
                                <td style="padding: 10px;">${history.expires_at ? new Date(history.expires_at).toLocaleDateString() : 'N/A'}</td>
                                <td style="padding: 10px;">
                                    <span class="badge ${isActive ? 'badge-success' : expired ? 'badge-danger' : 'badge-warning'}">
                                        ${isActive ? 'Active' : expired ? 'Expired' : 'Inactive'}
                                    </span>
                                </td>
                            </tr>
                        `;
                    });
                    
                    html += `
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    `;
                } else {
                    console.log('No theme history found');
                }
                
                content.innerHTML = html;
                console.log('Room details loaded successfully');
            } else {
                console.error('Failed to load room details:', result.message);
                content.innerHTML = `<p style="color: #f72585;">${result.message || 'Failed to load room details'}</p>`;
            }
        } catch (error) {
            console.error('Network error loading room details:', error);
            content.innerHTML = `<p style="color: #f72585;">Network error: ${error.message}</p>`;
        }
        
        showModal('roomDetailsModal');
        console.log('Room details modal shown');
    }
    
    // Refresh all data
    function refreshAllData() {
        console.log('refreshAllData() called');
        const activeTab = document.querySelector('.tab.active');
        const activeTabName = activeTab ? activeTab.textContent.trim().toLowerCase() : 'unknown';
        
        console.log(`Active tab: ${activeTabName}`);
        
        switch(activeTabName) {
            case 'all themes':
                console.log('Refreshing themes');
                loadThemes();
                break;
            case 'room themes':
                console.log('Refreshing rooms');
                loadRooms();
                break;
            default:
                console.log(`No refresh action for tab: ${activeTabName}`);
        }
        
        showAlert('Data refreshed successfully!', 'success');
        console.log('Refresh complete');
    }
    
    // Auto refresh setup
    let refreshInterval;
    function setupAutoRefresh() {
        console.log(`setupAutoRefresh() called with interval: ${config.refreshInterval}ms`);
        
        if (refreshInterval) {
            console.log('Clearing existing interval');
            clearInterval(refreshInterval);
        }
        
        refreshInterval = setInterval(() => {
            console.log('Auto-refresh triggered');
            refreshAllData();
        }, config.refreshInterval);
        
        console.log('Auto-refresh interval set');
    }
    
    // Show create theme modal from anywhere
    function showCreateThemeModal() {
        console.log('showCreateThemeModal() called');
        switchTab('create');
    }
    
    // Initialize
    window.onload = function() {
        console.log('Window loaded, initializing...');
        console.log('Initial state:', {
            windowLoaded: true,
            config,
            location: window.location.href
        });
        
        try {
            // Clear localStorage to ensure fresh start
            localStorage.removeItem('themeApiEndpoint');
            
            loadSettings();
            console.log('Settings loaded');
            
            loadThemes();
            console.log('Initial themes loaded');
            
            setupAutoRefresh();
            console.log('Auto-refresh set up');
            
            console.log('Initialization complete!');
        } catch (error) {
            console.error('Initialization error:', error);
            showAlert('Initialization error: ' + error.message, 'error');
        }
    };
    
    // Add event listeners for debugging
    console.log('Adding event listeners...');
    
    // Log all clicks for debugging
    document.addEventListener('click', function(e) {
        console.log('Click event:', {
            target: e.target,
            targetId: e.target.id,
            targetClass: e.target.className,
            timestamp: new Date().toISOString()
        });
    });
    
    // Log all fetch requests
    const originalFetch = window.fetch;
    window.fetch = function(...args) {
        console.log('Fetch request:', {
            url: args[0],
            options: args[1],
            timestamp: new Date().toISOString()
        });
        return originalFetch.apply(this, args);
    };
    
    console.log('Debug mode activated with comprehensive logging');
</script>













</body>
</html>




<?php
foot();
?>


























































































































































































