<?php
session_start();

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

// Ensure logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: ../../../login/');
    exit();
}

head();
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gift Management System</title>
    <style>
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
            max-width: 1200px;
            margin: 0 auto;
            padding: 20px;
        }

        .header {
            text-align: center;
            margin-bottom: 30px;
            color: white;
        }

        .header h1 {
            font-size: 2.5rem;
            margin-bottom: 10px;
            text-shadow: 2px 2px 4px rgba(0, 0, 0, 0.3);
        }

        .header p {
            font-size: 1.1rem;
            opacity: 0.9;
        }

        .tabs {
            display: flex;
            background: white;
            border-radius: 10px 10px 0 0;
            overflow: hidden;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
        }

        .tab {
            flex: 1;
            padding: 15px 20px;
            text-align: center;
            background: #f8f9fa;
            border: none;
            cursor: pointer;
            font-size: 1rem;
            font-weight: 600;
            transition: all 0.3s ease;
            color: #6c757d;
        }

        /* Delete Button Styles */
        .gift-actions {
            display: flex;
            gap: 10px;
            margin-top: 15px;
            padding-top: 15px;
            border-top: 1px solid #e9ecef;
        }

        .delete-btn {
            background: #dc3545;
            color: white;
            border: none;
            padding: 8px 15px;
            border-radius: 6px;
            cursor: pointer;
            font-size: 0.9rem;
            font-weight: 600;
            transition: all 0.3s ease;
            flex: 1;
        }

        .delete-btn:hover {
            background: #c82333;
            transform: translateY(-2px);
        }

        .edit-btn {
            background: #007bff;
            color: white;
            border: none;
            padding: 8px 15px;
            border-radius: 6px;
            cursor: pointer;
            font-size: 0.9rem;
            font-weight: 600;
            transition: all 0.3s ease;
            flex: 1;
        }

        .edit-btn:hover {
            background: #0056b3;
            transform: translateY(-2px);
        }

        .view-btn {
            background: #28a745;
            color: white;
            border: none;
            padding: 8px 15px;
            border-radius: 6px;
            cursor: pointer;
            font-size: 0.9rem;
            font-weight: 600;
            transition: all 0.3s ease;
            flex: 1;
        }

        .view-btn:hover {
            background: #218838;
            transform: translateY(-2px);
        }

        /* Confirmation Modal */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            z-index: 1000;
            align-items: center;
            justify-content: center;
        }

        .modal-content {
            background: white;
            padding: 30px;
            border-radius: 12px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.3);
            max-width: 600px;
            width: 90%;
            text-align: center;
        }

        .modal h3 {
            margin-bottom: 15px;
            color: #495057;
        }

        .modal p {
            margin-bottom: 25px;
            color: #6c757d;
        }

        .modal-buttons {
            display: flex;
            gap: 15px;
            justify-content: center;
        }

        .confirm-delete-btn {
            background: #dc3545;
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 6px;
            cursor: pointer;
            font-weight: 600;
            transition: background 0.3s ease;
        }

        .confirm-delete-btn:hover {
            background: #c82333;
        }

        .cancel-delete-btn {
            background: #6c757d;
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 6px;
            cursor: pointer;
            font-weight: 600;
            transition: background 0.3s ease;
        }

        .cancel-delete-btn:hover {
            background: #545b62;
        }

        .tab.active {
            background: white;
            color: #667eea;
            border-bottom: 3px solid #667eea;
        }

        .tab:hover {
            background: #e9ecef;
        }

        .content {
            background: white;
            border-radius: 0 0 10px 10px;
            padding: 30px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
            min-height: 500px;
        }

        .tab-content {
            display: none;
        }

        .tab-content.active {
            display: block;
            animation: fadeIn 0.5s ease;
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(10px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Add Gift Form Styles */
        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 20px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group.full-width {
            grid-column: 1 / -1;
        }

        label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #495057;
        }

        input,
        select,
        textarea {
            width: 100%;
            padding: 12px;
            border: 2px solid #e9ecef;
            border-radius: 8px;
            font-size: 1rem;
            transition: border-color 0.3s ease;
        }

        input:focus,
        select:focus,
        textarea:focus {
            outline: none;
            border-color: #667eea;
        }

        textarea {
            resize: vertical;
            min-height: 80px;
        }

        .file-input {
            padding: 10px;
            background: #f8f9fa;
            border: 2px dashed #dee2e6;
            border-radius: 8px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .file-input:hover {
            border-color: #667eea;
            background: #e3f2fd;
        }

        .file-input input {
            display: none;
        }

        .file-info {
            margin-top: 5px;
            font-size: 0.9rem;
            color: #6c757d;
        }

        .submit-btn {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            padding: 15px 30px;
            border-radius: 8px;
            font-size: 1.1rem;
            font-weight: 600;
            cursor: pointer;
            transition: transform 0.3s ease;
            width: 100%;
        }

        .submit-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.4);
        }

        .submit-btn:disabled {
            background: #6c757d;
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }

        /* Gifts Grid Styles */
        .filters {
            display: flex;
            gap: 15px;
            margin-bottom: 25px;
            flex-wrap: wrap;
        }

        .filter-group {
            flex: 1;
            min-width: 150px;
        }

        .refresh-btn {
            background: #28a745;
            color: white;
            border: none;
            padding: 12px 20px;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 600;
            transition: background 0.3s ease;
        }

        .refresh-btn:hover {
            background: #218838;
        }

        .gifts-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }

        .gift-card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
            overflow: hidden;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            border: 1px solid #e9ecef;
        }

        .gift-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
        }

        .gift-image {
            width: 100%;
            height: 200px;
            background: #f8f9fa;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
        }

        .gift-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .gift-image .placeholder {
            color: #6c757d;
            font-size: 3rem;
        }

        .gift-info {
            padding: 20px;
        }

        .gift-name {
            font-size: 1.3rem;
            font-weight: 700;
            color: #495057;
            margin-bottom: 8px;
        }

        .gift-price {
            font-size: 1.5rem;
            font-weight: 700;
            color: #28a745;
            margin-bottom: 10px;
        }

        .gift-meta {
            display: flex;
            justify-content: space-between;
            margin-bottom: 10px;
            font-size: 0.9rem;
        }

        .gift-category {
            background: #667eea;
            color: white;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 0.8rem;
            font-weight: 600;
        }

        .gift-coin {
            background: #ffc107;
            color: #212529;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 0.8rem;
            font-weight: 600;
        }

        .gift-description {
            color: #6c757d;
            font-size: 0.95rem;
            line-height: 1.4;
        }

        /* Loading and Message Styles */
        .loading {
            text-align: center;
            padding: 40px;
            color: #6c757d;
        }

        .spinner {
            border: 4px solid #f3f3f3;
            border-top: 4px solid #667eea;
            border-radius: 50%;
            width: 40px;
            height: 40px;
            animation: spin 1s linear infinite;
            margin: 0 auto 15px;
        }

        @keyframes spin {
            0% {
                transform: rotate(0deg);
            }

            100% {
                transform: rotate(360deg);
            }
        }

        .message {
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            text-align: center;
            font-weight: 600;
        }

        .message.success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .message.error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: #6c757d;
        }

        .empty-state i {
            font-size: 4rem;
            margin-bottom: 20px;
            opacity: 0.5;
        }

        .pagination {
            display: flex;
            justify-content: center;
            align-items: center;
            margin-top: 30px;
            gap: 15px;
        }

        .page-btn {
            padding: 10px 20px;
            border: 2px solid #667eea;
            background: white;
            color: #667eea;
            border-radius: 6px;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .page-btn:hover:not(:disabled) {
            background: #667eea;
            color: white;
        }

        .page-btn:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        .page-info {
            font-weight: 600;
            color: #495057;
        }

        /* Media Preview Styles */
        .media-preview {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 15px;
            margin: 20px 0;
        }

        .media-item {
            text-align: center;
            padding: 10px;
            border: 1px solid #e9ecef;
            border-radius: 8px;
            background: #f8f9fa;
        }

        .media-item img,
        .media-item video {
            max-width: 100%;
            max-height: 120px;
            border-radius: 6px;
        }

        .media-label {
            font-size: 0.8rem;
            font-weight: 600;
            margin-top: 5px;
            color: #495057;
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .form-grid {
                grid-template-columns: 1fr;
            }

            .filters {
                flex-direction: column;
            }

            .gifts-grid {
                grid-template-columns: 1fr;
            }

            .header h1 {
                font-size: 2rem;
            }

            .gift-actions {
                flex-direction: column;
            }

            .media-preview {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>
    <div class="container">
        <div class="header">
            <h1>🎁 Gift Management System</h1>
            <p style="color: black;">Add and manage gifts for your application</p>
        </div>

        <div class="tabs">
            <button class="tab active" onclick="switchTab('add-gift')">Add New Gift</button>
            <button class="tab" onclick="switchTab('view-gifts')">View All Gifts</button>
        </div>

        <div class="content">
            <!-- Add Gift Tab -->
            <div id="add-gift" class="tab-content active">
                <h2 id="giftFormTitle" style="margin-bottom: 20px; color: #495057;">Add New Gift</h2>

                <div id="addMessage"></div>

                <form id="addGiftForm" enctype="multipart/form-data">
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="gift_name">Gift Name *</label>
                            <input type="text" id="gift_name" name="gift_name" required
                                placeholder="Enter gift name (e.g., Rose Bouquet)">
                        </div>

                        <div class="form-group">
                            <label for="gift_price">Gift Price *</label>
                            <input type="number" id="gift_price" name="gift_price" step="0.01" min="0.01" required
                                placeholder="0.00">
                        </div>

                        <div class="form-group">
                            <label for="coin_type">Coin Type *</label>
                            <select id="coin_type" name="coin_type" required>
                                <option value="gold">Gold Coins</option>
                                <option value="diamond">Diamond Coins</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="category">Category *</label>
                            <select id="category" name="category" required>
                                <option value="normal" selected>Normal</option>
                                <option value="cp">CP</option>
                                <option value="lucky">lucky</option>
                                <option value="tiktok">TikTok</option>
                                <option value="special">Special</option>
                                <option value="vip">vip</option>
                                <option value="country">Country</option>
                                <option value="unique">Unique</option>
                                <option value="agency">Agency</option>
                                <option value="event">Event</option>
                            </select>
                        </div>

                        <div class="form-group full-width">
                            <label for="is_global"><input type="checkbox" id="is_global" name="is_global" value="1" style="width: auto;"> Global gift (same-country rooms)</label>
                            <small>Play this gift in occupied rooms in the sending room's country.</small>
                        </div>
                        <div class="form-group full-width">
                            <label for="description">Description</label>
                            <textarea id="description" name="description"
                                placeholder="Enter gift description..."></textarea>
                        </div>

                        <div class="form-group">
                            <label>Gift Image (JPG/PNG/GIF/WEBP)</label>
                            <div class="file-input" onclick="document.getElementById('image').click()">
                                <span>📷 Click to upload image</span>
                                <input type="file" id="image" name="image"
                                    accept=".jpg,.jpeg,.png,.gif,.webp,image/*">
                            </div>
                            <div class="file-info" id="imageInfo">No file selected</div>
                        </div>

                        <div class="form-group">
                            <label>Video File (MP4/MOV/AVI/WEBM) or SVGA</label>
                            <div class="file-input" onclick="document.getElementById('video_file').click()">
                                <span>🎬 Click to upload video / SVGA</span>
                                <input type="file" id="video_file" name="video_file"
                                    accept=".mp4,.mov,.avi,.webm,.mkv,.svga,.svg,video/*">
                            </div>
                            <div class="file-info" id="videoInfo">No file selected</div>
                        </div>

                        <div class="form-group">
                            <label>SVG/SVGA Animation File</label>
                            <div class="file-input" onclick="document.getElementById('svg_file').click()">
                                <span>🔄 Click to upload SVG/SVGA</span>
                                <input type="file" id="svg_file" name="svg_file"
                                    accept=".svg,.svga,application/octet-stream">
                            </div>
                            <div class="file-info" id="svgInfo">No file selected</div>
                        </div>
                        <div class="form-group">
                            <label>Animation File (MP4/SVGA) - Legacy</label>
                            <div class="file-input" onclick="document.getElementById('animation_file').click()">
                                <span>🎬 Click to upload animation</span>
                                <input type="file" id="animation_file" name="animation_file"
                                    accept=".mp4,.svga,.mov,.avi,.webm,.svg">
                            </div>
                            <div class="file-info" id="animationInfo">No file selected</div>
                        </div>
                    </div>

                    <button type="submit" class="submit-btn" id="submitBtn">
                        🎁 Add Gift
                    </button>
                    <button type="button" id="cancelGiftEdit" class="view-btn" hidden onclick="resetGiftEditor()">Cancel edit</button>
                </form>
            </div>

            <!-- Delete Confirmation Modal -->
            <div class="modal" id="deleteModal">
                <div class="modal-content">
                    <h3>🗑️ Delete Gift</h3>
                    <p id="deleteMessage">Are you sure you want to delete this gift?</p>
                    <div class="modal-buttons">
                        <button class="cancel-delete-btn" onclick="hideDeleteConfirmation()">
                            Cancel
                        </button>
                        <button class="confirm-delete-btn" onclick="confirmDelete()">
                            Delete Gift
                        </button>
                    </div>
                </div>
            </div>

            <!-- Gift Details Modal -->
            <div class="modal" id="giftDetailsModal">
                <div class="modal-content">
                    <h3 id="giftDetailsTitle">🎁 Gift Details</h3>
                    <div id="giftDetailsContent">
                        <!-- Content will be loaded dynamically -->
                    </div>
                    <div class="modal-buttons">
                        <button class="cancel-delete-btn" onclick="hideGiftDetails()">
                            Close
                        </button>
                    </div>
                </div>
            </div>

            <!-- View Gifts Tab -->
            <div id="view-gifts" class="tab-content">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                    <h2 style="color: #495057;">All Gifts</h2>
                    <button class="refresh-btn" onclick="loadGifts()">
                        🔄 Refresh
                    </button>
                </div>

                <div class="filters">
                    <div class="filter-group">
                        <label for="filterCategory">Category</label>
                        <select id="filterCategory" onchange="loadGifts()">
                            <option value="">All Categories</option>
                            <option value="normal">Normal</option>
                            <option value="cp">CP</option>
                            <option value="lucky">lucky</option>
                            <option value="tiktok">TikTok</option>
                            <option value="special">Special</option>
                            <option value="country">Country</option>
                            <option value="unique">Unique</option>
                            <option value="agency">Agency</option>
                            <option value="event">Event</option>
                        </select>
                    </div>

                    <div class="filter-group">
                        <label for="filterCoinType">Coin Type</label>
                        <select id="filterCoinType" onchange="loadGifts()">
                            <option value="">All Coin Types</option>
                            <option value="gold">Gold</option>
                            <option value="diamond">Diamond</option>
                        </select>
                    </div>

                    <div class="filter-group">
                        <label for="filterStatus">Status</label>
                        <select id="filterStatus" onchange="loadGifts()">
                            <option value="1">Active</option>
                            <option value="0">Inactive</option>
                            <option value="-1">All</option>
                        </select>
                    </div>
                </div>

                <div id="giftsMessage"></div>
                <div id="giftsContainer">
                    <div class="loading">
                        <div class="spinner"></div>
                        <p>Loading gifts...</p>
                    </div>
                </div>

                <div class="pagination" id="pagination" style="display: none;">
                    <button class="page-btn" id="prevPage" onclick="changePage(-1)">← Previous</button>
                    <span class="page-info" id="pageInfo">Page 1 of 1</span>
                    <button class="page-btn" id="nextPage" onclick="changePage(1)">Next →</button>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Configuration — always same host as this admin panel
        const API_BASE_URL = (window.ADMIN_APP_CONFIG && window.ADMIN_APP_CONFIG.apiBaseUrl)
            ? window.ADMIN_APP_CONFIG.apiBaseUrl
            : window.location.origin;
        let currentPage = 1;
        let totalPages = 1;
        const itemsPerPage = 9;
        let giftToDelete = null;
        let editingGiftId = null;

        // Tab switching
        function switchTab(tabName) {
            // Hide all tab contents
            document.querySelectorAll('.tab-content').forEach(tab => {
                tab.classList.remove('active');
            });

            // Async edit loading has no browser click event to identify the tab.
            document.querySelectorAll('.tab').forEach(tab => {
                tab.classList.toggle('active', tab.getAttribute('onclick') === `switchTab('${tabName}')`);
            });

            // Show selected tab content
            document.getElementById(tabName).classList.add('active');

            // Load gifts when switching to view tab
            if (tabName === 'view-gifts') {
                loadGifts();
            }
        }

        // File input handlers
        document.getElementById('image').addEventListener('change', function(e) {
            const file = e.target.files[0];
            document.getElementById('imageInfo').textContent = file ? file.name : 'No file selected';
        });

        document.getElementById('video_file').addEventListener('change', function(e) {
            const file = e.target.files[0];
            document.getElementById('videoInfo').textContent = file ? file.name : 'No file selected';
        });

        document.getElementById('svg_file').addEventListener('change', function(e) {
            const file = e.target.files[0];
            document.getElementById('svgInfo').textContent = file ? file.name : 'No file selected';
        });

        document.getElementById('animation_file').addEventListener('change', function(e) {
            const file = e.target.files[0];
            document.getElementById('animationInfo').textContent = file ? file.name : 'No file selected';
        });

        // Add Gift Form Submission
        document.getElementById('addGiftForm').addEventListener('submit', async function(e) {
            e.preventDefault();

            const submitBtn = document.getElementById('submitBtn');

            try {
                submitBtn.textContent = editingGiftId ? 'Saving gift...' : 'Adding gift...';
                submitBtn.disabled = true;

                console.log("Submitting Add Gift Form");
                console.log("Form Data:", new FormData(this));


                const formData = new FormData(this);
                formData.set('is_global', document.getElementById('is_global').checked ? '1' : '0');
                if (editingGiftId) formData.set('gift_id', editingGiftId);
                console.log("Form Data Entries:", Array.from(formData.entries())); // Add this line

                const response = await fetch(`${API_BASE_URL}/${editingGiftId ? 'edit_gift.php' : 'add_gift.php'}`, {
                    method: 'POST',
                    body: formData
                });

                const result = await response.json();
                console.log("Add Gift Response:", result);

                if (result.status === 'success') {
                    showMessage('addMessage', editingGiftId ? 'Gift updated successfully!' : 'Gift added successfully!', 'success');
                    resetGiftEditor();
                    document.getElementById('addGiftForm').reset();
                    document.getElementById('imageInfo').textContent = 'No file selected';
                    document.getElementById('videoInfo').textContent = 'No file selected';
                    document.getElementById('svgInfo').textContent = 'No file selected';
                    document.getElementById('animationInfo').textContent = 'No file selected';
                } else {
                    showMessage('addMessage', result.message, 'error');
                }
            } catch (error) {
                showMessage('addMessage', 'Network error: ' + error.message, 'error');
            } finally {
                submitBtn.textContent = editingGiftId ? 'Save Gift' : '🎁 Add Gift';
                submitBtn.disabled = false;
            }
        });

        // Delete Gift Functionality
        function showDeleteConfirmation(giftId, giftName) {
            giftToDelete = giftId;

            const modal = document.getElementById('deleteModal');
            const message = document.getElementById('deleteMessage');

            message.innerHTML = `Are you sure you want to delete <strong>"${giftName}"</strong>? This action cannot be undone.`;
            modal.style.display = 'flex';
        }

        function hideDeleteConfirmation() {
            const modal = document.getElementById('deleteModal');
            modal.style.display = 'none';
            giftToDelete = null;
        }

        async function confirmDelete() {
            if (!giftToDelete) return;

            const confirmBtn = document.querySelector('.confirm-delete-btn');
            const originalText = confirmBtn.innerHTML;

            try {
                confirmBtn.innerHTML = '⏳ Deleting...';
                confirmBtn.disabled = true;

                const formData = new FormData();
                formData.append('gift_id', giftToDelete);

                const response = await fetch(`${API_BASE_URL}/delete_gift.php`, {
                    method: 'POST',
                    body: formData
                });

                const result = await response.json();

                if (result.status === 'success') {
                    showMessage('giftsMessage', `Gift deleted successfully!`, 'success');
                    hideDeleteConfirmation();
                    loadGifts(currentPage); // Refresh the gifts list
                } else {
                    showMessage('giftsMessage', result.message, 'error');
                    hideDeleteConfirmation();
                }
            } catch (error) {
                showMessage('giftsMessage', 'Network error: ' + error.message, 'error');
                hideDeleteConfirmation();
            } finally {
                confirmBtn.innerHTML = originalText;
                confirmBtn.disabled = false;
            }
        }


    //     async function loadGifts(page = 1) {
    //         const container = document.getElementById('giftsContainer');
    //         const pagination = document.getElementById('pagination');

    //         container.innerHTML = `
    //     <div class="loading">
    //         <div class="spinner"></div>
    //         <p>Loading gifts...</p>
    //     </div>
    // `;
    //         pagination.style.display = 'none';

    //         try {
    //             const category = document.getElementById('filterCategory').value;
    //             const coinType = document.getElementById('filterCoinType').value;
    //             const isActive = document.getElementById('filterStatus').value;

    //             let url = `${API_BASE_URL}/get_gifts.php?limit=${itemsPerPage}&offset=${(page - 1) * itemsPerPage}&include_excluded=1`;
    //             if (category) url += `&category=${category}`;
    //             if (coinType) url += `&coin_type=${coinType}`;
    //             if (isActive) url += `&is_active=${isActive}`;

    //             const response = await fetch(url);
    //             const text = await response.text();

    //             console.log("Raw response:", text);

    //             let result;

    //             // SIMPLIFIED APPROACH: Just take the first JSON object
    //             try {
    //                 // Find the first complete JSON object
    //                 const firstBrace = text.indexOf('{');
    //                 const lastBrace = text.lastIndexOf('}');

    //                 if (firstBrace !== -1 && lastBrace !== -1) {
    //                     const jsonText = text.substring(firstBrace, lastBrace + 1);
    //                     result = JSON.parse(jsonText);
    //                 } else {
    //                     throw new Error("No valid JSON structure found");
    //                 }
    //             } catch (parseError) {
    //                 console.error("JSON parsing failed:", parseError);

    //                 // Alternative: Try to extract just the first JSON object
    //                 const jsonMatch = text.match(/\{.*?\}(?=\{|$)/s);
    //                 if (jsonMatch) {
    //                     try {
    //                         result = JSON.parse(jsonMatch[0]);
    //                     } catch (e) {
    //                         throw new Error("Could not parse JSON response");
    //                     }
    //                 } else {
    //                     throw new Error("No valid JSON found in response");
    //                 }
    //             }

    //             if (result && result.status === 'success') {
    //                 displayGifts(result.data.gifts);
    //                 updatePagination(result.data);
    //                 showMessage('giftsMessage', `Found ${result.data.total_gifts} gifts`, 'success');
    //             } else {
    //                 const errorMsg = result ? result.message : 'Unknown error occurred';
    //                 showMessage('giftsMessage', errorMsg, 'error');
    //                 container.innerHTML = '<div class="empty-state">❌ Failed to load gifts</div>';
    //             }

    //         } catch (error) {
    //             console.error("Load gifts error:", error);
    //             // alert("An error occurred while loading gifts: " + error.message);
    //             // Use a safe error message
    //             const errorMsg = error.message || 'Unknown error occurred';
    //             showMessage('giftsMessage', 'Error: ' + errorMsg, 'error');
    //             container.innerHTML = '<div class="empty-state">❌ Error loading gifts</div>';
    //         }
    //     }


async function loadGifts(page = 1) {
    const container = document.getElementById('giftsContainer');
    const pagination = document.getElementById('pagination');

    container.innerHTML = `
        <div class="loading">
            <div class="spinner"></div>
            <p>Loading gifts...</p>
        </div>
    `;
    pagination.style.display = 'none';

    try {
        const category = document.getElementById('filterCategory').value;
        const coinType = document.getElementById('filterCoinType').value;
        const isActive = document.getElementById('filterStatus').value;

        let url = `${API_BASE_URL}/get_gifts.php?limit=${itemsPerPage}&offset=${(page - 1) * itemsPerPage}&include_excluded=1`;
        if (category) url += `&category=${category}`;
        if (coinType) url += `&coin_type=${coinType}`;
        if (isActive !== '') url += `&is_active=${isActive}`;

        const response = await fetch(url);
        const rawText = await response.text();

        console.log("RAW RESPONSE >>>", rawText);

        /* ===============================
           🔥 JSON CLEANING (CORE FIX)
        =============================== */

        // Find LAST valid JSON response
        const jsonStart = rawText.lastIndexOf('{"status"');
        const jsonEnd = rawText.lastIndexOf('}') + 1;

        if (jsonStart === -1 || jsonEnd === -1) {
            throw new Error("No valid JSON found in response");
        }

        const cleanJson = rawText.substring(jsonStart, jsonEnd);

        let result;
        try {
            result = JSON.parse(cleanJson);
        } catch (e) {
            console.error("PARSED JSON TEXT >>>", cleanJson);
            throw new Error("Invalid JSON structure");
        }

        /* ===============================
           ✅ SUCCESS HANDLING
        =============================== */

        if (result.status === 'success') {
            displayGifts(result.data.gifts);
            updatePagination({
                total_pages: result.data.total_pages,
                current_page: result.data.current_page
            });

            showMessage(
                'giftsMessage',
                `Found ${result.data.total_gifts} gifts`,
                'success'
            );

            pagination.style.display = 'block';
        } else {
            throw new Error(result.message || 'Failed to load gifts');
        }

    } catch (error) {
        console.error("LOAD GIFTS ERROR >>>", error);

        showMessage(
            'giftsMessage',
            error.message || 'Something went wrong',
            'error'
        );

        container.innerHTML = `
            <div class="empty-state">
                ❌ Unable to load gifts
            </div>
        `;
    }
}

        function displayGifts(gifts) {
            const container = document.getElementById('giftsContainer');

            if (gifts.length === 0) {
                container.innerHTML = `
                    <div class="empty-state">
                        <div style="font-size: 4rem;">🎁</div>
                        <h3>No gifts found</h3>
                        <p>Try changing your filters or add some gifts first!</p>
                    </div>
                `;
                return;
            }

            container.innerHTML = `
                <div class="gifts-grid">
                    ${gifts.map(gift => `
                        <div class="gift-card">
                            <div class="gift-image">
                                ${gift.gift_image ? 
                                    `<img src="${API_BASE_URL}/${gift.gift_image}" alt="${gift.gift_name}" onerror="this.style.display='none'; this.parentNode.innerHTML='<div class=\"placeholder\">🎁</div>'">` :
                                    `<div class="placeholder">🎁</div>`
                                }
                            </div>
                            <div class="gift-info">
                                <div class="gift-name">${gift.gift_name}</div>
                                <div class="gift-price">${gift.gift_price} ${gift.coin_type === 'gold' ? '🥇' : '💎'}</div>
                                <div class="gift-meta">
                                    <span class="gift-category">${gift.category}</span>
                                    ${Number(gift.is_global) === 1 ? '<span class="gift-category">Global</span>' : ''}
                                    <span class="gift-coin">${gift.coin_type}</span>
                                </div>
                                ${gift.description ? `<div class="gift-description">${gift.description}</div>` : ''}
                                <div style="margin-top: 10px; font-size: 0.8rem; color: #6c757d;">
                                    Added: ${new Date(gift.created_at).toLocaleDateString()}
                                    ${gift.is_active ? '✅' : '❌'}
                                </div>
                                <div class="gift-actions">
                                    <button class="view-btn" onclick="viewGiftDetails(${gift.id})">
                                        👁️ View
                                    </button>
                                    <button class="edit-btn" onclick="editGift(${gift.id})">
                                        ✏️ Edit
                                    </button>
                                    <button class="delete-btn" onclick="showDeleteConfirmation(${gift.id}, '${gift.gift_name.replace(/'/g, "\\'")}')">
                                        🗑️ Delete
                                    </button>
                                </div>
                            </div>
                        </div>
                    `).join('')}
                </div>
            `;
        }

        // Pagination Functions
        function updatePagination(data) {
            const pagination = document.getElementById('pagination');
            const pageInfo = document.getElementById('pageInfo');
            const prevBtn = document.getElementById('prevPage');
            const nextBtn = document.getElementById('nextPage');

            currentPage = data.current_page;
            totalPages = data.total_pages;

            if (totalPages > 1) {
                pagination.style.display = 'flex';
                pageInfo.textContent = `Page ${currentPage} of ${totalPages}`;
                prevBtn.disabled = currentPage === 1;
                nextBtn.disabled = currentPage === totalPages;
            } else {
                pagination.style.display = 'none';
            }
        }

        function changePage(direction) {
            const newPage = currentPage + direction;
            if (newPage >= 1 && newPage <= totalPages) {
                loadGifts(newPage);
            }
        }

        // View Gift Details
        async function viewGiftDetails(giftId) {
            try {
                const response = await fetch(`${API_BASE_URL}/get_gift_details.php?gift_id=${giftId}`);
                const result = await response.json();

                if (result.status === 'success') {
                    showGiftDetailsModal(result.data.gift);
                } else {
                    showMessage('giftsMessage', result.message, 'error');
                }
            } catch (error) {
                showMessage('giftsMessage', 'Network error: ' + error.message, 'error');
            }
        }

        // function showGiftDetailsModal(gift) {
        //     const modal = document.getElementById('giftDetailsModal');
        //     const title = document.getElementById('giftDetailsTitle');
        //     const content = document.getElementById('giftDetailsContent');

        //     title.textContent = `🎁 ${gift.gift_name}`;

        //     let mediaHtml = '';
        //     if (gift.gift_image || gift.gift_video || gift.gift_svg) {
        //         mediaHtml = `
        //             <div class="media-preview">
        //                 ${gift.gift_image ? `
        //                     <div class="media-item">
        //                         <img src="${API_BASE_URL}/${gift.gift_image}" alt="Gift Image">
        //                         <div class="media-label">Image</div>
        //                     </div>
        //                 ` : ''}
        //                 ${gift.gift_video ? `
        //                     <div class="media-item">
        //                         <video controls style="max-width: 100%; max-height: 120px;">
        //                             <source src="${API_BASE_URL}/${gift.gift_video}" type="video/mp4">
        //                         </video>
        //                         <div class="media-label">Video</div>
        //                     </div>
        //                 ` : ''}
        //                 ${gift.gift_svg ? `
        //                     <div class="media-item">
        //                         <img src="${API_BASE_URL}/${gift.gift_svg}" alt="SVG Animation">
        //                         <div class="media-label">SVG</div>
        //                     </div>
        //                 ` : ''}
        //             </div>
        //         `;
        //     }

        //     content.innerHTML = `
        //         <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin: 20px 0;">
        //             <div>
        //                 <strong>Price:</strong> ${gift.gift_price} ${gift.coin_type === 'gold' ? '🥇' : '💎'}<br>
        //                 <strong>Category:</strong> ${gift.category}<br>
        //                 <strong>Status:</strong> ${gift.is_active ? '✅ Active' : '❌ Inactive'}<br>
        //                 <strong>Created:</strong> ${new Date(gift.created_at).toLocaleDateString()}
        //             </div>
        //             <div>
        //                 ${gift.description ? `<strong>Description:</strong><br>${gift.description}` : 'No description'}
        //             </div>
        //         </div>
        //         ${mediaHtml}
        //     `;

        //     modal.style.display = 'flex';
        // }

        //
        function showGiftDetailsModal(gift) {
            const modal = document.getElementById('giftDetailsModal');
            const title = document.getElementById('giftDetailsTitle');
            const content = document.getElementById('giftDetailsContent');

            title.textContent = `🎁 ${gift.gift_name}`;

            let mediaHtml = '';
            const mediaItems = [];

            // Add image if exists
            if (gift.gift_image) {
                mediaItems.push(`
            <div class="media-item">
                <img src="${API_BASE_URL}/${gift.gift_image}" alt="Gift Image" onerror="this.style.display='none'">
                <div class="media-label">Image</div>
            </div>
        `);
            }

            // Add video if exists
            if (gift.gift_video) {
                mediaItems.push(`
            <div class="media-item">
                <video controls style="max-width: 100%; max-height: 120px;">
                    <source src="${API_BASE_URL}/${gift.gift_video}" type="video/mp4">
                </video>
                <div class="media-label">Video</div>
            </div>
        `);
            }

            // Add SVG if exists
            if (gift.gift_svg) {
                mediaItems.push(`
            <div class="media-item">
                ${gift.gift_svg.endsWith('.svg') ? 
                    `<img src="${API_BASE_URL}/${gift.gift_svg}" alt="SVG Animation" style="max-width: 100px;">` :
                    `<div style="padding: 20px; background: #f8f9fa; border-radius: 8px;">
                        <div style="font-size: 2rem;">🔄</div>
                        <div>SVGA File</div>
                        <small>${gift.gift_svg.split('/').pop()}</small>
                    </div>`
                }
                <div class="media-label">SVG/SVGA</div>
            </div>
        `);
            }

            // Add animation file if exists
            if (gift.gift_file) {
                mediaItems.push(`
            <div class="media-item">
                ${gift.gift_file.endsWith('.mp4') || gift.gift_file.endsWith('.mov') || gift.gift_file.endsWith('.avi') ? 
                    `<video controls style="max-width: 100%; max-height: 120px;">
                        <source src="${API_BASE_URL}/${gift.gift_file}" type="video/mp4">
                    </video>` :
                    `<div style="padding: 20px; background: #f8f9fa; border-radius: 8px;">
                        <div style="font-size: 2rem;">🎬</div>
                        <div>Animation File</div>
                        <small>${gift.gift_file.split('/').pop()}</small>
                    </div>`
                }
                <div class="media-label">Animation</div>
            </div>
        `);
            }

            if (mediaItems.length > 0) {
                mediaHtml = `
            <div class="media-preview">
                ${mediaItems.join('')}
            </div>
        `;
            }

            content.innerHTML = `
        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin: 20px 0;">
            <div>
                <strong>Price:</strong> ${gift.gift_price} ${gift.coin_type === 'gold' ? '🥇' : '💎'}<br>
                <strong>Category:</strong> ${gift.category}<br>
                <strong>Status:</strong> ${gift.is_active ? '✅ Active' : '❌ Inactive'}<br>
                <strong>Created:</strong> ${new Date(gift.created_at).toLocaleDateString()}
            </div>
            <div>
                ${gift.description ? `<strong>Description:</strong><br>${gift.description}` : 'No description'}
            </div>
        </div>
        ${mediaHtml}
        <div style="margin-top: 20px; font-size: 0.9rem; color: #6c757d;">
            <strong>File Paths:</strong><br>
            ${gift.gift_image ? `Image: ${gift.gift_image}<br>` : ''}
            ${gift.gift_video ? `Video: ${gift.gift_video}<br>` : ''}
            ${gift.gift_svg ? `SVG: ${gift.gift_svg}<br>` : ''}
            ${gift.gift_file ? `Animation: ${gift.gift_file}` : ''}
        </div>
    `;

            modal.style.display = 'flex';
        }

        function hideGiftDetails() {
            const modal = document.getElementById('giftDetailsModal');
            modal.style.display = 'none';
        }

        function resetGiftEditor() {
            editingGiftId = null;
            document.getElementById('addGiftForm').reset();
            document.getElementById('giftFormTitle').textContent = 'Add New Gift';
            document.getElementById('submitBtn').textContent = '🎁 Add Gift';
            document.getElementById('cancelGiftEdit').hidden = true;
            for (const field of ['video_file', 'svg_file']) {
                document.getElementById(field).closest('.form-group').style.display = '';
            }
            for (const field of ['imageInfo', 'videoInfo', 'svgInfo', 'animationInfo']) {
                document.getElementById(field).textContent = 'No file selected';
            }
        }

        async function editGift(giftId) {
            try {
                const response = await fetch(`${API_BASE_URL}/get_gift_details.php?gift_id=${giftId}`);
                const result = await response.json();
                if (result.status !== 'success') throw new Error(result.message || 'Unable to load gift');
                resetGiftEditor();
                const gift = result.data.gift;
                editingGiftId = giftId;
                for (const field of ['gift_name', 'gift_price', 'coin_type', 'category', 'description']) {
                    const input = document.getElementById(field);
                    if (field === 'category' && !Array.from(input.options).some(option => option.value === gift[field])) {
                        input.add(new Option(gift[field], gift[field]));
                    }
                    input.value = gift[field] ?? '';
                }
                document.getElementById('is_global').checked = Number(gift.is_global) === 1;
                document.getElementById('giftFormTitle').textContent = 'Edit Gift';
                document.getElementById('submitBtn').textContent = 'Save Gift';
                document.getElementById('cancelGiftEdit').hidden = false;
                // edit_gift.php accepts image + animation_file only.
                for (const field of ['video_file', 'svg_file']) {
                    document.getElementById(field).closest('.form-group').style.display = 'none';
                }
                switchTab('add-gift');
                document.getElementById('gift_name').focus();
            } catch (error) {
                showMessage('giftsMessage', error.message, 'error');
            }
        }

        // Utility Functions
        function showMessage(containerId, message, type) {
            const container = document.getElementById(containerId);
            container.innerHTML = `
                <div class="message ${type}">
                    ${message}
                </div>
            `;

            // Auto-hide success messages after 5 seconds
            if (type === 'success') {
                setTimeout(() => {
                    container.innerHTML = '';
                }, 5000);
            }
        }

        // Initialize
        document.addEventListener('DOMContentLoaded', function() {
            loadGifts();
        });
    </script>
</body>

</html>

<?php
foot();
?>















