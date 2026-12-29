<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';
if (file_exists(dirname(__DIR__, 4) . '/user_tag_helper.php')) {
    require_once dirname(__DIR__, 4) . '/user_tag_helper.php';
} elseif (file_exists(__DIR__ . '/../../../../user_tag_helper.php')) {
    require_once __DIR__ . '/../../../../user_tag_helper.php';
} else {
    require_once dirname(__DIR__, 3) . '/../user_tag_helper.php';
}

if ($conn instanceof mysqli) {
    user_tag_ensure_schema($conn);
}

head();

// Fetch initial catalog tags for SSR rendering
$initialCatalog = [];
if ($conn instanceof mysqli) {
    $initialCatalog = user_tag_get_catalog($conn);
}
?>
<style>
.user-tag-pill {
    background-color: #4EA5DE !important;
    color: #ffffff !important;
    padding: 2px 8px;
    border-radius: 4px;
    font-size: 12px;
    font-weight: 500;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    margin: 2px 2px;
    box-shadow: 0 1px 2px rgba(0,0,0,0.08);
    line-height: 1.2;
    vertical-align: middle;
    max-width: 100%;
}
.user-tag-pill img.tag-img-thumb {
    height: 20px;
    width: auto;
    max-width: 75px;
    object-fit: contain;
    border-radius: 2px;
    background: rgba(255,255,255,0.15);
    flex-shrink: 0;
    vertical-align: middle;
}
.table-responsive {
    overflow-x: auto;
    position: relative;
    border-radius: 0.375rem;
}
.col-actions {
    position: sticky;
    right: 0;
    z-index: 5;
    min-width: 140px;
    width: 140px;
    text-align: center;
    box-shadow: -3px 0 6px rgba(0, 0, 0, 0.08);
}
thead th.col-actions {
    background-color: #212529 !important;
    color: #ffffff !important;
    z-index: 6;
}
tbody td.col-actions {
    background-color: #ffffff !important;
    z-index: 5;
}
.table-striped > tbody > tr:nth-of-type(odd) > td.col-actions {
    background-color: #f8f9fa !important;
}
.table-striped > tbody > tr:nth-of-type(even) > td.col-actions {
    background-color: #ffffff !important;
}
.table-hover > tbody > tr:hover > td.col-actions {
    background-color: #f1f4f8 !important;
}
.btn-action-tag {
    padding: 4px 8px;
    font-size: 12px;
    font-weight: 500;
    display: inline-flex;
    align-items: center;
    gap: 4px;
}
.tag-selection-container {
    max-height: 340px;
    overflow-y: auto;
    overflow-x: hidden;
    background: #fafbfc;
    border: 1px solid #dee2e6;
    border-radius: 6px;
    padding: 10px;
}
.tag-selection-container::-webkit-scrollbar {
    width: 6px;
}
.tag-selection-container::-webkit-scrollbar-thumb {
    background: #c1c9d2;
    border-radius: 3px;
}
.tag-check-item {
    padding-left: 0 !important;
    min-height: 34px;
}
.tag-check-item .form-check-input {
    margin-top: 0 !important;
    margin-left: 0 !important;
    float: none !important;
    width: 1.15em;
    height: 1.15em;
}
.cursor-pointer {
    cursor: pointer;
}
.catalog-tag-preview {
    max-height: 28px;
    max-width: 110px;
    object-fit: contain;
}
.catalog-tag-card {
    border: 1px solid #e2e8f0;
    border-radius: 6px;
    padding: 8px 12px;
    background: #fff;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    transition: background-color 0.15s ease-in-out;
}
.catalog-tag-card:hover {
    background-color: #f8fafc;
}
.min-h-50 {
    min-height: 50px;
}
.table td {
    vertical-align: middle;
}
.badge {
    font-size: 0.75em;
}
</style>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h3 mb-0 text-gray-800">Tag Management</h1>
    <div class="d-flex align-items-center gap-2">
        <button class="btn btn-warning btn-sm text-dark fw-bold" id="openCatalogBtn" data-bs-toggle="modal" data-bs-target="#tagCatalogModal">
            <i class="fas fa-tags me-1"></i> Tag Catalog
        </button>
        <button class="btn btn-primary btn-sm" id="refreshUsers">
            <i class="fas fa-sync-alt me-1"></i> Refresh
        </button>
    </div>
</div>

<div class="card shadow-sm mb-4">
    <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center flex-wrap gap-2">
        <h5 class="mb-0">All Users</h5>
        <div class="d-flex align-items-center gap-2">
            <input type="text" id="userTableSearch" class="form-control form-control-sm bg-white" placeholder="ðŸ” Search ID, Name, Phone..." style="width: 260px;">
        </div>
    </div>
    <div class="card-body">
        <div class="alert alert-info d-flex align-items-center justify-content-between mb-3 py-2">
            <div>
                <i class="mdi mdi-information me-2"></i>
                <strong>API Status:</strong>
                <span id="apiStatus">Checking...</span>
            </div>
            <div id="usersCountBadge" class="badge bg-primary text-white">0 users loaded</div>
        </div>

        <div class="table-responsive">
            <table class="table table-striped table-hover mb-0">
                <thead class="table-dark">
                    <tr class="text-wrap">
                        <th scope="col" style="width: 80px;">#</th>
                        <th scope="col" style="min-width: 140px;">Name</th>
                        <th scope="col" style="min-width: 160px;">Email</th>
                        <th scope="col" style="min-width: 120px;">Phone</th>
                        <th scope="col" style="width: 100px;">Country</th>
                        <th scope="col" style="min-width: 220px;">Tags</th>
                        <th scope="col" style="width: 120px;">Rooms</th>
                        <th scope="col" class="col-actions">Actions</th>
                    </tr>
                </thead>
                <tbody id="usersTableBody">
                    <tr>
                        <td colspan="8" class="text-center py-4">
                            <div class="spinner-border text-primary" role="status">
                                <span class="visually-hidden">Loading...</span>
                            </div>
                            <p class="mt-2 mb-0">Loading users...</p>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Pagination Controls -->
        <div class="d-flex justify-content-between align-items-center mt-3 flex-wrap gap-2" id="paginationContainer">
            <div class="text-muted small" id="paginationInfo">Showing 0 to 0 of 0 users</div>
            <div class="d-flex align-items-center gap-2">
                <label class="small text-muted mb-0 me-1">Per page:</label>
                <select class="form-select form-select-sm" id="pageSizeSelect" style="width: 80px;">
                    <option value="25" selected>25</option>
                    <option value="50">50</option>
                    <option value="100">100</option>
                </select>
                <button class="btn btn-outline-primary btn-sm" id="prevPageBtn" disabled>
                    <i class="fas fa-chevron-left"></i> Prev
                </button>
                <span class="badge bg-light text-dark px-3 py-2 border" id="currentPageBadge">Page 1</span>
                <button class="btn btn-outline-primary btn-sm" id="nextPageBtn" disabled>
                    Next <i class="fas fa-chevron-right"></i>
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Add Tag Modal -->
<div class="modal fade" id="addTagModal" tabindex="-1" aria-labelledby="addTagModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="addTagModalLabel">
                    <i class="fas fa-tag me-2"></i>Add Tag to User
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="tagUserInfo" class="mb-3 p-3 bg-light rounded">
                    <!-- User info will be loaded here -->
                </div>

                <form id="addTagForm">
                    <input type="hidden" id="tagTargetUserId" name="user_id">
                    <input type="hidden" id="tagAdminId" name="admin_id" value="1">
                    
                    <div class="mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label fw-bold mb-0">Select from Tag Catalog</label>
                            <input type="text" id="modalTagFilter" class="form-control form-control-sm" placeholder="ðŸ” Filter tags..." style="width: 200px;">
                        </div>
                        <div class="tag-selection-container">
                            <div class="row g-2" id="modalCatalogTagsList">
                                <?php
                                if (!empty($initialCatalog)):
                                    foreach ($initialCatalog as $idx => $item):
                                        $tName = htmlspecialchars($item['tag_name']);
                                        $tImg = !empty($item['image_url']) ? htmlspecialchars($item['image_url']) : '';
                                        $imgHtml = $tImg ? '<img src="' . $tImg . '" alt="" class="tag-img-thumb me-1">' : '';
                                        $chkId = 'tagChk_' . $item['id'];
                                ?>
                                <div class="col-12 col-md-6 mb-1 tag-modal-item" data-tag-name="<?= strtolower($tName) ?>">
                                    <div class="form-check tag-check-item d-flex align-items-center m-0">
                                        <input class="form-check-input tag-checkbox me-2 flex-shrink-0" type="checkbox" value="<?= $tName ?>" id="<?= $chkId ?>" data-img="<?= $tImg ?>">
                                        <label class="form-check-label d-inline-flex align-items-center m-0 cursor-pointer" for="<?= $chkId ?>" title="<?= $tName ?>">
                                            <span class="user-tag-pill"><?= $imgHtml ?><span><?= $tName ?></span></span>
                                        </label>
                                    </div>
                                </div>
                                <?php endforeach; else: ?>
                                <div class="col-12 text-center text-muted py-3">No catalog tags found.</div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <div class="card p-3 mb-3 bg-light border">
                        <label class="form-label mb-1"><strong>Add Custom / Unlisted Tag</strong></label>
                        <div class="input-group mb-2">
                            <input type="text" class="form-control" id="customTagInput" placeholder="Enter custom tag name...">
                            <button type="button" class="btn btn-outline-primary" id="addCustomTagBtn">
                                <i class="fas fa-plus me-1"></i> Add to Selection
                            </button>
                        </div>
                        <div class="row g-2 align-items-center">
                            <div class="col-auto">
                                <label class="form-label mb-0 small text-muted">Attach Custom Image:</label>
                            </div>
                            <div class="col">
                                <input type="file" class="form-control form-control-sm" id="customTagImage" accept="image/png,image/jpeg,image/jpg,image/gif,image/webp">
                            </div>
                            <div class="col-auto">
                                <img id="customTagImagePreview" alt="" class="rounded border d-none" style="height:26px;width:auto;max-width:90px;object-fit:contain;">
                            </div>
                        </div>
                    </div>

                    <div class="mb-3" id="selectedTagsContainer">
                        <label class="form-label"><strong>Selected Tags to Apply</strong></label>
                        <div id="selectedTags" class="d-flex flex-wrap gap-2 p-2 border rounded min-h-50 bg-white">
                            <span class="text-muted">No tags selected</span>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label"><strong>Tag Expiration (Optional)</strong></label>
                        <input type="date" class="form-control" id="tagExpiration">
                        <div class="form-text">Leave empty for permanent tag.</div>
                    </div>
                </form>

                <div id="tagResult" class="mt-3" style="display: none;"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="saveTagsBtn">
                    <i class="fas fa-save me-1"></i> Save Tags
                </button>
            </div>
        </div>
    </div>
</div>

<!-- View Tags Modal -->
<div class="modal fade" id="viewTagsModal" tabindex="-1" aria-labelledby="viewTagsModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-info text-white">
                <h5 class="modal-title" id="viewTagsModalLabel">
                    <i class="fas fa-tags me-2"></i>User Tags
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="viewTagsUserInfo" class="mb-3 p-3 bg-light rounded">
                    <!-- User info will be loaded here -->
                </div>

                <div class="mb-3">
                    <h6>Current Active Tags</h6>
                    <div id="currentTagsList" class="d-flex flex-wrap gap-2 min-h-50 p-2 border rounded bg-white">
                        <!-- Current tags will be loaded here -->
                    </div>
                </div>

                <div id="tagsHistorySection" style="display: none;">
                    <h6>Tags History</h6>
                    <div class="table-responsive">
                        <table class="table table-sm">
                            <thead>
                                <tr>
                                    <th>Tag</th>
                                    <th>Added By</th>
                                    <th>Added On</th>
                                    <th>Expires</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody id="tagsHistoryBody">
                                <!-- Tags history will be loaded here -->
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-warning text-dark" id="removeTagsBtn">
                    <i class="fas fa-trash me-1"></i> Remove Tags
                </button>
                <button type="button" class="btn btn-primary" id="addMoreTagsBtn">
                    <i class="fas fa-plus me-1"></i> Add More Tags
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Remove Tags Modal -->
<div class="modal fade" id="removeTagsModal" tabindex="-1" aria-labelledby="removeTagsModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-warning text-dark">
                <h5 class="modal-title" id="removeTagsModalLabel">
                    <i class="fas fa-trash me-2"></i>Remove Tags
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="removeTagsUserInfo" class="mb-3 p-3 bg-light rounded">
                    <!-- User info will be loaded here -->
                </div>

                <div class="mb-3">
                    <label class="form-label"><strong>Select Tags to Remove</strong></label>
                    <div id="removeTagsList" class="border rounded p-3" style="max-height: 200px; overflow-y: auto;">
                        <!-- Tags checkboxes will be loaded here -->
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label"><strong>Removal Reason (Optional)</strong></label>
                    <textarea class="form-control" id="removeTagsReason" rows="2" placeholder="Enter reason for removing tags..."></textarea>
                </div>

                <div id="removeTagsResult" class="mt-3" style="display: none;"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" id="confirmRemoveTagsBtn">
                    <i class="fas fa-trash me-1"></i> Remove Selected Tags
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Tag Catalog Management Modal -->
<div class="modal fade" id="tagCatalogModal" tabindex="-1" aria-labelledby="tagCatalogModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title" id="tagCatalogModalLabel">
                    <i class="fas fa-tags me-2"></i>Tag Catalog Manager
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <!-- Create New Tag Form -->
                    <div class="col-md-4 border-end">
                        <h6 class="fw-bold mb-3"><i class="fas fa-plus-circle text-primary me-1"></i> Add Tag to Catalog</h6>
                        <form id="createCatalogTagForm">
                            <div class="mb-3">
                                <label class="form-label small fw-bold">Tag Name</label>
                                <input type="text" class="form-control" id="catalogNewTagName" placeholder="e.g. VIP Seller, Swan Star Official" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label small fw-bold">Ribbon Image (PNG/WEBP/SVGA)</label>
                                <input type="file" class="form-control" id="catalogNewTagImage" accept="image/png,image/jpeg,image/webp,image/svg+xml" required>
                                <div class="mt-2 text-center p-2 bg-light border rounded">
                                    <img id="catalogNewTagPreview" alt="Preview" class="d-none" style="height:32px;width:auto;max-width:140px;object-fit:contain;">
                                    <span id="catalogNewTagPreviewPlaceholder" class="text-muted small">Image preview will appear here</span>
                                </div>
                            </div>
                            <div class="mb-3">
                                <label class="form-label small fw-bold">Tag Pill Color</label>
                                <input type="color" class="form-control form-control-color w-100" id="catalogNewTagColor" value="#4EA5DE" title="Choose color">
                            </div>
                            <div class="mb-3 form-check">
                                <input type="checkbox" class="form-check-input" id="catalogSyncExisting" checked>
                                <label class="form-check-label small" for="catalogSyncExisting">Sync image to existing user tags with same name</label>
                            </div>
                            <button type="submit" class="btn btn-primary w-100" id="saveCatalogTagBtn">
                                <i class="fas fa-upload me-1"></i> Save to Catalog
                            </button>
                        </form>
                        <div id="catalogSaveResult" class="mt-3" style="display: none;"></div>
                    </div>

                    <!-- Catalog Tags List -->
                    <div class="col-md-8">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h6 class="fw-bold mb-0"><i class="fas fa-list text-info me-1"></i> Existing Catalog Tags (<span id="catalogCount">0</span>)</h6>
                            <input type="text" id="catalogSearchInput" class="form-control form-control-sm" placeholder="ðŸ” Search catalog..." style="width: 200px;">
                        </div>
                        <div class="table-responsive" style="max-height: 460px; overflow-y: auto;">
                            <table class="table table-sm table-hover align-middle">
                                <thead class="table-light sticky-top">
                                    <tr>
                                        <th>Name</th>
                                        <th>Ribbon Image</th>
                                        <th style="width: 80px;">Color</th>
                                        <th style="width: 90px;" class="text-end">Actions</th>
                                    </tr>
                                </thead>
                                <tbody id="catalogTableBody">
                                    <tr>
                                        <td colspan="4" class="text-center py-3">
                                            <div class="spinner-border spinner-border-sm text-primary"></div> Loading catalog...
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<script>
    const API_CONFIG = {
        BASE_URL: (window.ADMIN_APP_CONFIG && window.ADMIN_APP_CONFIG.apiBaseUrl) ? window.ADMIN_APP_CONFIG.apiBaseUrl : window.location.origin,
        AUTH_TOKEN: (window.ADMIN_APP_CONFIG && window.ADMIN_APP_CONFIG.apiAuthToken) ? window.ADMIN_APP_CONFIG.apiAuthToken : 'starchat_token_2026',
        ENDPOINTS: {
            GET_ALL_USERS: '/get_all_users.php',
            GET_USER_ROOMS: '/admin_user_rooms.php',
            BAN_USER: '/admin_ban_user.php',
            GET_USER_TAGS: '/admin_get_user_tags.php',
            ADD_USER_TAGS: '/admin_add_user_tags.php',
            REMOVE_USER_TAGS: '/admin_remove_user_tags.php',
            MANAGE_TAGS: '/admin_manage_tags.php'
        }
    };

    function ensureImageUrl(path) {
        if (!path) return '';
        path = String(path).trim();
        if (/^https?:\/\//i.test(path) || path.startsWith('blob:') || path.startsWith('data:')) {
            return path;
        }
        return '/' + path.replace(/^\/+/, '');
    }

    // State
    let allUsers = [];
    let filteredUsers = [];
    let currentPage = 1;
    let pageSize = 25;
    let userTagsCache = {};
    let catalogTags = [];
    let currentTagUserId = null;
    let selectedTags = [];

    document.addEventListener('DOMContentLoaded', function() {
        initializeTagManagement();
        loadCatalog();
        loadUsers();

        document.getElementById('refreshUsers').addEventListener('click', function() {
            userTagsCache = {};
            loadUsers();
        });

        // Search input
        const searchInput = document.getElementById('userTableSearch');
        if (searchInput) {
            searchInput.addEventListener('input', function() {
                filterUsers(this.value.trim());
            });
        }

        // Page size
        const pageSizeSelect = document.getElementById('pageSizeSelect');
        if (pageSizeSelect) {
            pageSizeSelect.addEventListener('change', function() {
                pageSize = parseInt(this.value, 10) || 25;
                currentPage = 1;
                renderUserTablePage();
            });
        }

        // Pagination buttons
        document.getElementById('prevPageBtn').addEventListener('click', function() {
            if (currentPage > 1) {
                currentPage--;
                renderUserTablePage();
            }
        });

        document.getElementById('nextPageBtn').addEventListener('click', function() {
            const maxPage = Math.ceil(filteredUsers.length / pageSize) || 1;
            if (currentPage < maxPage) {
                currentPage++;
                renderUserTablePage();
            }
        });

        // Modal tag filter
        const modalTagFilter = document.getElementById('modalTagFilter');
        if (modalTagFilter) {
            modalTagFilter.addEventListener('input', function() {
                const q = this.value.trim().toLowerCase();
                document.querySelectorAll('.tag-modal-item').forEach(el => {
                    const name = el.getAttribute('data-tag-name') || '';
                    el.style.display = (!q || name.includes(q)) ? '' : 'none';
                });
            });
        }

        // Catalog search
        const catalogSearch = document.getElementById('catalogSearchInput');
        if (catalogSearch) {
            catalogSearch.addEventListener('input', function() {
                renderCatalogTable(this.value.trim());
            });
        }
    });

    function initializeTagManagement() {
        // Custom tag image preview
        const customTagImage = document.getElementById('customTagImage');
        if (customTagImage) {
            customTagImage.addEventListener('change', function() {
                const preview = document.getElementById('customTagImagePreview');
                const file = this.files && this.files[0];
                if (!preview) return;
                if (!file) {
                    preview.classList.add('d-none');
                    preview.removeAttribute('src');
                    return;
                }
                preview.src = URL.createObjectURL(file);
                preview.classList.remove('d-none');
            });
        }

        // Add custom tag button
        const addCustomTagBtn = document.getElementById('addCustomTagBtn');
        if (addCustomTagBtn) {
            addCustomTagBtn.addEventListener('click', function() {
                const customTagInput = document.getElementById('customTagInput');
                const customTag = customTagInput.value.trim();
                const imageInput = document.getElementById('customTagImage');
                const file = imageInput && imageInput.files ? imageInput.files[0] : null;
                if (customTag) {
                    addTagToSelection(customTag, file, file ? URL.createObjectURL(file) : '');
                    customTagInput.value = '';
                    if (imageInput) imageInput.value = '';
                    const preview = document.getElementById('customTagImagePreview');
                    if (preview) {
                        preview.classList.add('d-none');
                        preview.removeAttribute('src');
                    }
                }
            });
        }

        // Custom tag enter key
        const customTagInput = document.getElementById('customTagInput');
        if (customTagInput) {
            customTagInput.addEventListener('keypress', function(e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    document.getElementById('addCustomTagBtn').click();
                }
            });
        }

        // Bind existing checkboxes
        bindTagCheckboxes();

        // Save tags button
        document.getElementById('saveTagsBtn').addEventListener('click', saveTags);

        // Add more tags button
        document.getElementById('addMoreTagsBtn').addEventListener('click', function() {
            const viewModal = bootstrap.Modal.getInstance(document.getElementById('viewTagsModal'));
            if (viewModal) viewModal.hide();
            setTimeout(() => {
                openAddTagModalById(currentTagUserId);
            }, 300);
        });

        // Remove tags button
        document.getElementById('removeTagsBtn').addEventListener('click', function() {
            const viewModal = bootstrap.Modal.getInstance(document.getElementById('viewTagsModal'));
            if (viewModal) viewModal.hide();
            setTimeout(() => {
                openRemoveTagsModal(currentTagUserId);
            }, 300);
        });

        // Confirm remove tags button
        document.getElementById('confirmRemoveTagsBtn').addEventListener('click', removeSelectedTags);

        // Catalog create form
        const createCatalogForm = document.getElementById('createCatalogTagForm');
        if (createCatalogForm) {
            createCatalogForm.addEventListener('submit', handleCatalogTagSubmit);
        }

        const catalogImgInput = document.getElementById('catalogNewTagImage');
        if (catalogImgInput) {
            catalogImgInput.addEventListener('change', function() {
                const preview = document.getElementById('catalogNewTagPreview');
                const placeholder = document.getElementById('catalogNewTagPreviewPlaceholder');
                const file = this.files && this.files[0];
                if (file) {
                    preview.src = URL.createObjectURL(file);
                    preview.classList.remove('d-none');
                    if (placeholder) placeholder.classList.add('d-none');
                } else {
                    preview.classList.add('d-none');
                    if (placeholder) placeholder.classList.remove('d-none');
                }
            });
        }
    }

    function bindTagCheckboxes() {
        document.querySelectorAll('.tag-checkbox').forEach(cb => {
            cb.onchange = function() {
                const img = this.getAttribute('data-img') || '';
                if (this.checked) {
                    addTagToSelection(this.value, null, img);
                } else {
                    removeTagFromSelection(this.value);
                }
            };
        });
    }

    function tagNameOf(tag) {
        if (typeof tag === 'string') return tag;
        return (tag && tag.name) ? String(tag.name) : '';
    }

    function hasSelectedTag(tagName) {
        return selectedTags.some(tag => tagNameOf(tag) === tagName);
    }

    function addTagToSelection(tagName, imageFile, imagePreviewUrl) {
        if (!tagName || hasSelectedTag(tagName)) {
            updateSelectedTagsDisplay();
            return;
        }
        let preview = imagePreviewUrl || '';
        if (imageFile) {
            preview = URL.createObjectURL(imageFile);
        } else if (!preview) {
            preview = getTagDefaultImageUrl(tagName);
        }
        selectedTags.push({
            name: tagName,
            file: imageFile || null,
            preview: preview,
            imageUrl: imagePreviewUrl || ''
        });
        updateSelectedTagsDisplay();
    }

    function removeTagFromSelection(tagName) {
        selectedTags = selectedTags.filter(tag => tagNameOf(tag) !== tagName);
        const checkbox = document.querySelector('.tag-checkbox[value="' + String(tagName).replace(/"/g, '\\"') + '"]');
        if (checkbox) checkbox.checked = false;
        updateSelectedTagsDisplay();
    }

    function getTagDefaultImageUrl(tagName) {
        if (!tagName) return '';
        const norm = String(tagName).trim().toLowerCase();
        // Check loaded catalog
        const match = catalogTags.find(c => c.tag_name && c.tag_name.toLowerCase() === norm);
        if (match && match.image_url) {
            return ensureImageUrl(match.image_url);
        }
        // Known fallback map
        const map = {
            'super admin': '/uploads/user_tags/tag_Super_ADmin_1794989559_06d29e.png',
            'admin': '/uploads/user_tags/tag_Admin_1794989260_0efd6c.png',
            'agency': '/uploads/user_tags/tag_Agency_1794989358_ef10b6.png',
            'assistant': '/uploads/user_tags/tag_Assistant_1794989385_4e5c51.png',
            'bd': '/uploads/user_tags/tag_Bd_1794989407_1cb241.png',
            'bd leader': '/uploads/user_tags/tag_Bd_leader_1794989502_9089a8.png',
            'coin seller': '/uploads/user_tags/tag_Coin_seller_1794989473_08d2a0.png',
            'cs': '/uploads/user_tags/tag_Cs_1794989445_b28a09.png',
            'host': '/uploads/user_tags/tag_Host_1794989426_5ce7a2.png',
            'official': '/uploads/user_tags/tag_Official_1794990575_a13d4e.png',
            'fairy star': '/uploads/user_tags/tag_Love_Star_1794990604_6d36c4.png',
            'love star': '/uploads/user_tags/tag_Love_Star_1794990604_6d36c4.png'
        };
        return map[norm] || '';
    }

    function updateSelectedTagsDisplay() {
        const div = document.getElementById('selectedTags');
        if (!div) return;

        if (selectedTags.length === 0) {
            div.innerHTML = '<span class="text-muted">No tags selected</span>';
            return;
        }

        let html = '';
        selectedTags.forEach(tag => {
            const name = tagNameOf(tag);
            const img = (tag && tag.preview) ? tag.preview : getTagDefaultImageUrl(name);
            const imgHtml = img ? `<img src="${ensureImageUrl(img)}" alt="" class="tag-img-thumb me-1">` : '';
            html += `
                <span class="user-tag-pill d-inline-flex align-items-center">
                    ${imgHtml}<span>${name}</span>
                    <button type="button" class="btn-close btn-close-white ms-2" style="font-size: 0.5rem;"
                            data-tag-name="${String(name).replace(/"/g, '&quot;')}"
                            onclick="removeTagFromSelection(this.dataset.tagName); event.stopPropagation();"></button>
                </span>
            `;
        });
        div.innerHTML = html;
    }

    // Load Users
    function loadUsers() {
        const usersTableBody = document.getElementById('usersTableBody');
        const apiStatus = document.getElementById('apiStatus');

        usersTableBody.innerHTML = `
            <tr>
                <td colspan="8" class="text-center py-4">
                    <div class="spinner-border text-primary" role="status"></div>
                    <p class="mt-2 mb-0">Loading users...</p>
                </td>
            </tr>
        `;
        apiStatus.innerHTML = '<span class="text-warning">ðŸ”„ Loading...</span>';

        fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.GET_ALL_USERS}`, {
            method: 'GET',
            headers: {
                'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
                'Content-Type': 'application/json'
            }
        })
        .then(r => r.json())
        .then(data => {
            if (data.status === 'success') {
                apiStatus.innerHTML = '<span class="text-success">âœ… Connected</span>';
                allUsers = data.users || [];
                filteredUsers = allUsers;
                document.getElementById('usersCountBadge').textContent = `${allUsers.length} users`;
                currentPage = 1;
                renderUserTablePage();
            } else {
                throw new Error(data.message || 'Failed to fetch users');
            }
        })
        .catch(err => {
            apiStatus.innerHTML = '<span class="text-danger">âŒ Connection Failed</span>';
            usersTableBody.innerHTML = `
                <tr>
                    <td colspan="8" class="text-center text-danger py-4">
                        <i class="fas fa-exclamation-triangle fa-2x mb-2"></i>
                        <div>Failed to load users: ${err.message}</div>
                    </td>
                </tr>
            `;
        });
    }

    function filterUsers(query) {
        if (!query) {
            filteredUsers = allUsers;
        } else {
            const q = query.toLowerCase();
            filteredUsers = allUsers.filter(u => {
                const id = String(u.id || '');
                const name = String(u.name || '').toLowerCase();
                const email = String(u.email || '').toLowerCase();
                const phone = String(u.phone || '').toLowerCase();
                const country = String(u.country || '').toLowerCase();
                return id.includes(q) || name.includes(q) || email.includes(q) || phone.includes(q) || country.includes(q);
            });
        }
        currentPage = 1;
        renderUserTablePage();
    }

    function renderUserTablePage() {
        const usersTableBody = document.getElementById('usersTableBody');
        if (!filteredUsers || filteredUsers.length === 0) {
            usersTableBody.innerHTML = `
                <tr>
                    <td colspan="8" class="text-center text-muted py-4">
                        <i class="fas fa-users-slash me-1"></i> No users found.
                    </td>
                </tr>
            `;
            updatePaginationUI(0, 0, 0);
            return;
        }

        const total = filteredUsers.length;
        const maxPage = Math.ceil(total / pageSize) || 1;
        if (currentPage > maxPage) currentPage = maxPage;
        if (currentPage < 1) currentPage = 1;

        const startIdx = (currentPage - 1) * pageSize;
        const endIdx = Math.min(startIdx + pageSize, total);
        const pageUsers = filteredUsers.slice(startIdx, endIdx);

        window.allUsersMap = window.allUsersMap || {};
        let html = '';
        const visibleUserIds = [];

        pageUsers.forEach(user => {
            window.allUsersMap[user.id] = user;
            visibleUserIds.push(user.id);
            const totalRooms = user.total_rooms || 0;
            const hostedRooms = user.hosted_rooms || 0;

            html += `
                <tr>
                    <th><strong>${user.id}</strong></th>
                    <td class="text-wrap">${user.name || '<span class="text-muted">â€”</span>'}</td>
                    <td class="text-wrap"><small>${user.email || '<span class="text-muted">â€”</span>'}</small></td>
                    <td class="text-wrap"><small>${user.phone || '<span class="text-muted">â€”</span>'}</small></td>
                    <td><span class="badge bg-light text-dark border">${user.country || 'Global'}</span></td>
                    <td class="text-wrap">
                        <div id="userTags-${user.id}" class="d-flex flex-wrap gap-1 align-items-center">
                            <span class="spinner-border spinner-border-sm text-primary" role="status"></span>
                        </div>
                    </td>
                    <td>
                        <span class="badge bg-primary">${totalRooms} rooms</span>
                        ${hostedRooms > 0 ? `<span class="badge bg-success ms-1">${hostedRooms} hosted</span>` : ''}
                    </td>
                    <td class="col-actions text-nowrap">
                        <button class="btn btn-primary btn-sm btn-action-tag me-1" onclick="openAddTagModalById(${user.id})" title="Add Tag">
                            <i class="fas fa-plus"></i> Tag
                        </button>
                        <button class="btn btn-info btn-sm btn-action-tag text-white" onclick="viewUserTagsById(${user.id})" title="View Tags">
                            <i class="fas fa-eye"></i> View
                        </button>
                    </td>
                </tr>
            `;
        });

        usersTableBody.innerHTML = html;
        updatePaginationUI(startIdx + 1, endIdx, total);

        // Fetch batch tags for visible users
        loadUserTagsBatch(visibleUserIds);
    }

    function updatePaginationUI(start, end, total) {
        const info = document.getElementById('paginationInfo');
        const prevBtn = document.getElementById('prevPageBtn');
        const nextBtn = document.getElementById('nextPageBtn');
        const badge = document.getElementById('currentPageBadge');

        info.textContent = total > 0 ? `Showing ${start} to ${end} of ${total} users` : 'No users to display';
        const maxPage = Math.ceil(total / pageSize) || 1;
        badge.textContent = `Page ${currentPage} of ${maxPage}`;
        prevBtn.disabled = (currentPage <= 1);
        nextBtn.disabled = (currentPage >= maxPage);
    }

    // Batch load tags
    function loadUserTagsBatch(userIds) {
        if (!userIds || userIds.length === 0) return;

        const uncached = userIds.filter(id => !userTagsCache[id]);
        if (uncached.length === 0) {
            userIds.forEach(id => renderUserTags(id, userTagsCache[id]));
            return;
        }

        const url = `${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.GET_USER_TAGS}?action=batch&user_ids=${uncached.join(',')}`;
        fetch(url, {
            headers: {
                'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
                'Content-Type': 'application/json'
            }
        })
        .then(r => r.json())
        .then(data => {
            const byUser = data.tags_by_user || {};
            uncached.forEach(id => {
                userTagsCache[id] = byUser[id] || [];
            });
            userIds.forEach(id => renderUserTags(id, userTagsCache[id]));
        })
        .catch(err => {
            uncached.forEach(id => {
                const el = document.getElementById(`userTags-${id}`);
                if (el) el.innerHTML = '<span class="text-muted small">None</span>';
            });
        });
    }

    function renderUserTags(userId, tags) {
        const container = document.getElementById(`userTags-${userId}`);
        if (!container) return;

        if (!tags || tags.length === 0) {
            container.innerHTML = '<span class="text-muted small">â€”</span>';
            return;
        }

        let html = '';
        tags.forEach(t => {
            const tagName = typeof t === 'string' ? t : (t.tag_name || t.name || '');
            let img = (t && typeof t === 'object') ? (t.image_url || t.tag_image || '') : '';
            if (!img) img = getTagDefaultImageUrl(tagName);

            const imgHtml = img ? `<img src="${ensureImageUrl(img)}" alt="" class="tag-img-thumb me-1">` : '';
            html += `<span class="user-tag-pill">${imgHtml}<span>${tagName}</span></span>`;
        });
        container.innerHTML = html;
    }

    function openAddTagModalById(userId) {
        const u = (window.allUsersMap && window.allUsersMap[userId]) || { id: userId, name: 'User ' + userId, email: '' };
        openAddTagModal(u.id, u.name || u.username || ('User ' + u.id), u.email || '');
    }

    function viewUserTagsById(userId) {
        const u = (window.allUsersMap && window.allUsersMap[userId]) || { id: userId, name: 'User ' + userId, email: '' };
        viewUserTags(u.id, u.name || u.username || ('User ' + u.id), u.email || '');
    }

    function openAddTagModal(userId, userName, userEmail) {
        currentTagUserId = userId;
        selectedTags = [];

        document.getElementById('addTagModalLabel').innerHTML = `<i class="fas fa-tag me-2"></i>Add Tag: <strong>${userName}</strong>`;
        document.getElementById('tagUserInfo').innerHTML = `
            <strong>User ID:</strong> ${userId} &nbsp;|&nbsp;
            <strong>Name:</strong> ${userName} &nbsp;|&nbsp;
            <strong>Email:</strong> ${userEmail || 'â€”'}
        `;
        document.getElementById('tagTargetUserId').value = userId;

        // Reset inputs
        document.querySelectorAll('.tag-checkbox').forEach(cb => cb.checked = false);
        document.getElementById('customTagInput').value = '';
        const customImage = document.getElementById('customTagImage');
        if (customImage) customImage.value = '';
        const customPreview = document.getElementById('customTagImagePreview');
        if (customPreview) {
            customPreview.classList.add('d-none');
            customPreview.removeAttribute('src');
        }
        document.getElementById('tagExpiration').value = '';
        document.getElementById('tagResult').style.display = 'none';
        updateSelectedTagsDisplay();

        const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('addTagModal'));
        modal.show();
    }

    function saveTags() {
        const userId = document.getElementById('tagTargetUserId').value;
        const adminId = document.getElementById('tagAdminId').value;
        const expiration = document.getElementById('tagExpiration').value;
        const saveBtn = document.getElementById('saveTagsBtn');
        const resultDiv = document.getElementById('tagResult');

        const customNameEl = document.getElementById('customTagInput');
        const customName = customNameEl ? customNameEl.value.trim() : '';
        const customImgEl = document.getElementById('customTagImage');
        const customFile = (customImgEl && customImgEl.files && customImgEl.files[0]) ? customImgEl.files[0] : null;
        if (customName) {
            addTagToSelection(customName, customFile, customFile ? URL.createObjectURL(customFile) : '');
            customNameEl.value = '';
        }

        if (selectedTags.length === 0) {
            resultDiv.style.display = 'block';
            resultDiv.className = 'alert alert-warning mt-3 py-2';
            resultDiv.innerHTML = '<i class="fas fa-exclamation-triangle me-2"></i> Please select at least one tag.';
            return;
        }

        const tagNames = selectedTags.map(tagNameOf).filter(Boolean);
        const tagImagesMap = {};
        selectedTags.forEach(t => {
            const name = tagNameOf(t);
            if (t.imageUrl) {
                tagImagesMap[name] = t.imageUrl;
            }
        });

        const formData = new FormData();
        formData.append('admin_id', String(parseInt(adminId, 10) || 1));
        formData.append('user_id', String(userId || '').trim());
        formData.append('tags', JSON.stringify(tagNames));
        formData.append('tag_images', JSON.stringify(tagImagesMap));
        if (expiration) formData.append('expires_at', expiration);

        selectedTags.forEach(tag => {
            const name = tagNameOf(tag);
            if (tag.file && name) {
                formData.append('tag_image[' + name + ']', tag.file, tag.file.name);
            }
        });

        saveBtn.disabled = true;
        saveBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Saving...';

        fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.ADD_USER_TAGS}`, {
            method: 'POST',
            headers: {
                'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`
            },
            credentials: 'include',
            body: formData
        })
        .then(async r => {
            const text = await r.text();
            try { return JSON.parse(text); } catch (e) {
                const m = text.match(/\{[\s\S]*\}/);
                if (m) return JSON.parse(m[0]);
                throw new Error('Server returned invalid response');
            }
        })
        .then(data => {
            resultDiv.style.display = 'block';
            if (data.status === 'success') {
                resultDiv.className = 'alert alert-success mt-3 py-2';
                resultDiv.innerHTML = `<i class="fas fa-check-circle me-2"></i> ${data.message || 'Tags saved successfully'}`;

                // Invalidate cache and reload tags for user
                delete userTagsCache[userId];
                loadUserTagsBatch([userId]);

                setTimeout(() => {
                    const modal = bootstrap.Modal.getInstance(document.getElementById('addTagModal'));
                    if (modal) modal.hide();
                }, 1200);
            } else {
                resultDiv.className = 'alert alert-danger mt-3 py-2';
                resultDiv.innerHTML = `<i class="fas fa-exclamation-triangle me-2"></i> ${data.message || 'Failed to save tags'}`;
            }
        })
        .catch(err => {
            resultDiv.style.display = 'block';
            resultDiv.className = 'alert alert-danger mt-3 py-2';
            resultDiv.innerHTML = `<i class="fas fa-exclamation-triangle me-2"></i> Error: ${err.message}`;
        })
        .finally(() => {
            saveBtn.disabled = false;
            saveBtn.innerHTML = '<i class="fas fa-save me-1"></i> Save Tags';
        });
    }

    // View User Tags
    function viewUserTags(userId, userName, userEmail) {
        currentTagUserId = userId;
        document.getElementById('viewTagsModalLabel').innerHTML = `<i class="fas fa-tags me-2"></i>Tags: <strong>${userName}</strong>`;
        document.getElementById('viewTagsUserInfo').innerHTML = `
            <strong>User ID:</strong> ${userId} &nbsp;|&nbsp;
            <strong>Name:</strong> ${userName} &nbsp;|&nbsp;
            <strong>Email:</strong> ${userEmail || 'â€”'}
        `;

        const currentTagsList = document.getElementById('currentTagsList');
        currentTagsList.innerHTML = '<div class="spinner-border spinner-border-sm text-primary"></div>';

        const url = `${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.GET_USER_TAGS}?user_id=${userId}&include_history=true`;
        fetch(url, {
            headers: {
                'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
                'Content-Type': 'application/json'
            }
        })
        .then(r => r.json())
        .then(data => {
            if (data.status === 'success' && data.current_tags && data.current_tags.length > 0) {
                let html = '';
                data.current_tags.forEach(t => {
                    const finalImg = t.image_url || t.tag_image || getTagDefaultImageUrl(t.tag_name);
                    const imgHtml = finalImg ? `<img src="${ensureImageUrl(finalImg)}" alt="" class="tag-img-thumb me-1">` : '';
                    html += `
                        <span class="user-tag-pill p-2 d-inline-flex align-items-center">
                            ${imgHtml}<span>${t.tag_name}</span>
                        </span>
                    `;
                });
                currentTagsList.innerHTML = html;
            } else {
                currentTagsList.innerHTML = '<span class="text-muted small">No active tags assigned</span>';
            }
        })
        .catch(err => {
            currentTagsList.innerHTML = '<span class="text-danger small">Error loading tags</span>';
        });

        const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('viewTagsModal'));
        modal.show();
    }

    // Remove tags
    function openRemoveTagsModal(userId) {
        currentTagUserId = userId;
        const removeList = document.getElementById('removeTagsList');
        const resultDiv = document.getElementById('removeTagsResult');
        resultDiv.style.display = 'none';
        removeList.innerHTML = '<div class="spinner-border spinner-border-sm text-primary"></div>';

        const url = `${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.GET_USER_TAGS}?user_id=${userId}`;
        fetch(url, {
            headers: {
                'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
                'Content-Type': 'application/json'
            }
        })
        .then(r => r.json())
        .then(data => {
            if (data.status === 'success' && data.current_tags && data.current_tags.length > 0) {
                let html = '';
                data.current_tags.forEach(t => {
                    const img = t.image_url || t.tag_image || getTagDefaultImageUrl(t.tag_name);
                    const imgHtml = img ? `<img src="${ensureImageUrl(img)}" alt="" class="tag-img-thumb me-1">` : '';
                    html += `
                        <div class="form-check mb-2">
                            <input class="form-check-input remove-tag-checkbox" type="checkbox" value="${t.id}" id="remTag_${t.id}">
                            <label class="form-check-label d-inline-flex align-items-center cursor-pointer" for="remTag_${t.id}">
                                <span class="user-tag-pill">${imgHtml}<span>${t.tag_name}</span></span>
                            </label>
                        </div>
                    `;
                });
                removeList.innerHTML = html;
            } else {
                removeList.innerHTML = '<span class="text-muted small">No active tags to remove</span>';
            }
        });

        const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('removeTagsModal'));
        modal.show();
    }

    function removeSelectedTags() {
        const selectedCheckboxes = document.querySelectorAll('.remove-tag-checkbox:checked');
        const tagIds = Array.from(selectedCheckboxes).map(cb => parseInt(cb.value, 10)).filter(id => id > 0);
        const reason = document.getElementById('removeTagsReason').value.trim();
        const resultDiv = document.getElementById('removeTagsResult');
        const btn = document.getElementById('confirmRemoveTagsBtn');

        if (tagIds.length === 0) {
            resultDiv.style.display = 'block';
            resultDiv.className = 'alert alert-warning py-2 mt-2';
            resultDiv.innerHTML = '<i class="fas fa-exclamation-triangle me-1"></i> Please select at least one tag.';
            return;
        }

        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Removing...';

        fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.REMOVE_USER_TAGS}`, {
            method: 'POST',
            headers: {
                'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                admin_id: 1,
                user_id: currentTagUserId,
                tag_ids: tagIds,
                reason: reason
            })
        })
        .then(r => r.json())
        .then(data => {
            resultDiv.style.display = 'block';
            if (data.status === 'success') {
                resultDiv.className = 'alert alert-success py-2 mt-2';
                resultDiv.innerHTML = `<i class="fas fa-check-circle me-1"></i> ${data.message || 'Tags removed'}`;
                delete userTagsCache[currentTagUserId];
                loadUserTagsBatch([currentTagUserId]);
                setTimeout(() => {
                    const m = bootstrap.Modal.getInstance(document.getElementById('removeTagsModal'));
                    if (m) m.hide();
                }, 1200);
            } else {
                resultDiv.className = 'alert alert-danger py-2 mt-2';
                resultDiv.innerHTML = `<i class="fas fa-exclamation-triangle me-1"></i> ${data.message || 'Error removing tags'}`;
            }
        })
        .finally(() => {
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-trash me-1"></i> Remove Selected Tags';
        });
    }

    // Catalog functions
    function loadCatalog() {
        fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.MANAGE_TAGS}?action=get_catalog`)
        .then(r => r.json())
        .then(data => {
            if (data.status === 'success') {
                catalogTags = data.tags || [];
                document.getElementById('catalogCount').textContent = catalogTags.length;
                renderCatalogTable();
                updateModalCatalogList();
            }
        })
        .catch(err => console.error('Error loading catalog:', err));
    }

    function renderCatalogTable(searchQuery = '') {
        const tbody = document.getElementById('catalogTableBody');
        if (!tbody) return;

        let filtered = catalogTags;
        if (searchQuery) {
            const q = searchQuery.toLowerCase();
            filtered = catalogTags.filter(t => t.tag_name && t.tag_name.toLowerCase().includes(q));
        }

        if (filtered.length === 0) {
            tbody.innerHTML = '<tr><td colspan="4" class="text-center text-muted py-3">No matching tags found</td></tr>';
            return;
        }

        let html = '';
        filtered.forEach(t => {
            const img = t.image_url ? `<img src="${ensureImageUrl(t.image_url)}" class="catalog-tag-preview me-2" alt="">` : '<span class="text-muted small">None</span>';
            const colorDot = `<span style="display:inline-block;width:16px;height:16px;border-radius:50%;background-color:${t.tag_color || '#4EA5DE'};border:1px solid #ccc;"></span>`;

            html += `
                <tr>
                    <td class="fw-bold">${t.tag_name}</td>
                    <td>${img}</td>
                    <td>${colorDot}</td>
                    <td class="text-end">
                        <button class="btn btn-outline-danger btn-sm py-0 px-2" onclick="deleteCatalogTag(${t.id}, '${t.tag_name}')" title="Delete tag">
                            <i class="fas fa-trash"></i>
                        </button>
                    </td>
                </tr>
            `;
        });
        tbody.innerHTML = html;
    }

    function updateModalCatalogList() {
        const container = document.getElementById('modalCatalogTagsList');
        if (!container || catalogTags.length === 0) return;

        let html = '';
        catalogTags.forEach(item => {
            const tName = item.tag_name;
            const tImg = item.image_url ? ensureImageUrl(item.image_url) : '';
            const imgHtml = tImg ? `<img src="${tImg}" alt="" class="tag-img-thumb me-1">` : '';
            const chkId = 'tagChk_' + item.id;

            html += `
                <div class="col-12 col-md-6 mb-1 tag-modal-item" data-tag-name="${tName.toLowerCase()}">
                    <div class="form-check tag-check-item d-flex align-items-center m-0">
                        <input class="form-check-input tag-checkbox me-2 flex-shrink-0" type="checkbox" value="${tName}" id="${chkId}" data-img="${tImg}">
                        <label class="form-check-label d-inline-flex align-items-center m-0 cursor-pointer" for="${chkId}" title="${tName}">
                            <span class="user-tag-pill">${imgHtml}<span>${tName}</span></span>
                        </label>
                    </div>
                </div>
            `;
        });
        container.innerHTML = html;
        bindTagCheckboxes();
    }

    function handleCatalogTagSubmit(e) {
        e.preventDefault();
        const nameInput = document.getElementById('catalogNewTagName');
        const imgInput = document.getElementById('catalogNewTagImage');
        const colorInput = document.getElementById('catalogNewTagColor');
        const syncInput = document.getElementById('catalogSyncExisting');
        const btn = document.getElementById('saveCatalogTagBtn');
        const resDiv = document.getElementById('catalogSaveResult');

        const tagName = nameInput.value.trim();
        const file = imgInput.files && imgInput.files[0];
        if (!tagName) return;

        const fd = new FormData();
        fd.append('action', 'save_tag');
        fd.append('tag_name', tagName);
        fd.append('tag_color', colorInput.value);
        if (syncInput.checked) fd.append('sync_user_tags', '1');
        if (file) fd.append('tag_image', file, file.name);

        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Saving...';

        fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.MANAGE_TAGS}`, {
            method: 'POST',
            body: fd
        })
        .then(r => r.json())
        .then(data => {
            resDiv.style.display = 'block';
            if (data.status === 'success') {
                resDiv.className = 'alert alert-success py-2 mt-2';
                resDiv.innerHTML = `<i class="fas fa-check-circle me-1"></i> ${data.message || 'Saved to catalog'}`;
                nameInput.value = '';
                imgInput.value = '';
                document.getElementById('catalogNewTagPreview').classList.add('d-none');
                document.getElementById('catalogNewTagPreviewPlaceholder').classList.remove('d-none');
                loadCatalog();
            } else {
                resDiv.className = 'alert alert-danger py-2 mt-2';
                resDiv.innerHTML = `<i class="fas fa-exclamation-triangle me-1"></i> ${data.message || 'Save failed'}`;
            }
        })
        .finally(() => {
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-upload me-1"></i> Save to Catalog';
        });
    }

    function deleteCatalogTag(id, name) {
        if (!confirm(`Are you sure you want to delete tag "${name}" from the catalog?`)) {
            return;
        }

        fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.MANAGE_TAGS}?action=delete_tag&id=${id}`)
        .then(r => r.json())
        .then(data => {
            if (data.status === 'success') {
                loadCatalog();
            } else {
                alert(data.message || 'Delete failed');
            }
        });
    }
</script>

<?php
foot();
?>

