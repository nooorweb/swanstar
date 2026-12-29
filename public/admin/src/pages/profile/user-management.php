<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

head();
$adminCountry = function_exists('admin_get_country') ? trim((string) admin_get_country()) : '';
$isGodAdmin = function_exists('admin_is_super_admin') ? admin_is_super_admin() : false;
$lockedCountry = (!$isGodAdmin && $adminCountry !== '' && strcasecmp($adminCountry, 'Global') !== 0)
    ? $adminCountry
    : '';
?>

<h1 class="mb-4">User Management</h1>

<div class="card shadow-sm mb-4">
    <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
        <h5 class="mb-0">All Users</h5>
        <button class="btn btn-light btn-sm" id="refreshUsers">
            <i class="fas fa-sync-alt"></i> Refresh
        </button>
    </div>
    <div class="card-body">
        <div class="alert alert-info d-flex align-items-center mb-3">
            <i class="mdi mdi-information me-2"></i>
            <div>
                <strong>API Status:</strong>
                <span id="apiStatus">Checking...</span>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-striped table-hover">
                <thead class="table-dark">
                    <tr class="text-wrap">
                        <th scope="col text-wrap text-break">#</th>
                        <th scope="col" class="text-center">DP</th>
                        <th scope="col text-wrap text-break">Name</th>
                        <th scope="col text-wrap text-break" class="admin-email-col">Email</th>
                        <th scope="col text-wrap text-break">Phone</th>
                        <th scope="col text-wrap text-break">Country</th>
                        <th scope="col text-wrap text-break">Rooms</th>
                        <th scope="col text-wrap text-break">Ban Status</th>
                        <th scope="col text-wrap text-break">BD</th>
                        <th scope="col text-wrap text-break">Global ID</th>
                        <th scope="col text-wrap text-break">Action</th>
                    </tr>
                </thead>
                <tbody id="usersTableBody">
                    <tr>
                        <td colspan="11" class="text-center">
                            <div class="spinner-border text-primary" role="status">
                                <span class="visually-hidden">Loading...</span>
                            </div>
                            <p class="mt-2">Loading users...</p>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <div class="d-flex justify-content-between align-items-center mt-3">
            <div class="text-muted" id="paginationInfo">
                Showing 0 to 0 of 0 entries
            </div>
            <nav>
                <ul class="pagination mb-0" id="pagination">
                    <!-- Pagination will be generated here -->
                </ul>
            </nav>
        </div>
    </div>
</div>

<!-- Ban User Modal -->
<div class="modal fade" id="banUserModal" tabindex="-1" aria-labelledby="banUserModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-warning text-dark">
                <h5 class="modal-title" id="banUserModalLabel">
                    <i class="fas fa-ban me-2"></i>Ban User
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="banUserInfo" class="mb-3 p-3 bg-light rounded">
                    <!-- User info will be loaded here -->
                </div>

                <form id="banUserForm">
                    <input type="hidden" id="banTargetUserId" name="target_user_id">
                    <input type="hidden" id="banAdminId" name="admin_id" value="1">

                    <div class="mb-3">
                        <label class="form-label"><strong>Ban Duration (Days)</strong></label>
                        <input type="number" class="form-control" id="banDuration" name="ban_duration" min="1" max="365"
                            value="7" required>
                        <div class="form-text">Enter number of days to ban (1-365)</div>
                    </div>

                    <div class="mb-3">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="banAllRooms" name="ban_all_rooms">
                            <label class="form-check-label" for="banAllRooms">
                                <strong>Ban from ALL rooms</strong>
                            </label>
                        </div>
                        <div class="form-text">If checked, user will be banned from all rooms they are currently in
                        </div>
                    </div>

                    <div id="roomSelectionSection" class="mb-3">
                        <label class="form-label"><strong>Select Rooms to Ban From</strong></label>
                        <div id="userRoomsList" class="border rounded p-3" style="max-height: 200px; overflow-y: auto;">
                            <!-- Rooms will be loaded here -->
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label"><strong>Ban Reason (Optional)</strong></label>
                        <textarea class="form-control" id="banReason" name="ban_reason" rows="3"
                            placeholder="Enter reason for banning..."></textarea>
                    </div>
                </form>

                <div id="banResult" class="mt-3" style="display: none;"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-warning" id="confirmBanBtn">
                    <i class="fas fa-ban me-1"></i> Confirm Ban
                </button>
            </div>
        </div>
    </div>
</div>

<!-- User Rooms Modal -->
<div class="modal fade" id="userRoomsModal" tabindex="-1" aria-labelledby="userRoomsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-info text-white">
                <h5 class="modal-title" id="userRoomsModalLabel">
                    <i class="fas fa-door-open me-2"></i>User Rooms
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="userRoomsInfo" class="mb-3 p-3 bg-light rounded">
                    <!-- User info will be loaded here -->
                </div>

                <div class="table-responsive">
                    <table class="table table-sm table-hover">
                        <thead class="table-dark">
                            <tr>
                                <th>Room ID</th>
                                <th>Room Name</th>
                                <th>Room Code</th>
                                <th>Status</th>
                                <th>Joined At</th>
                                <th>Is Host</th>
                                <th>Ban Status</th>
                            </tr>
                        </thead>
                        <tbody id="userRoomsTableBody">
                            <!-- Rooms data will be loaded here -->
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-warning" id="banFromRoomsBtn">
                    <i class="fas fa-ban me-1"></i> Ban from Rooms
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Profile Update Modal -->
<div class="modal fade" id="profileModal" tabindex="-1" aria-labelledby="profileModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title" id="profileModalLabel">
                    <i class="fas fa-user-edit me-2"></i>Update User Profile
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="profileUserInfo" class="mb-3 p-3 bg-light rounded">
                    <!-- User info will be loaded here -->
                </div>

                <form id="profileForm">
                    <input type="hidden" id="profileUserId" name="user_id">

                    <?php if ($isGodAdmin): ?>
                    <div class="border rounded p-3 mb-4" id="profileAntiBanPanel">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" id="profileAntiBan" disabled>
                            <label class="form-check-label" for="profileAntiBan"><strong>Anti-Ban</strong></label>
                        </div>
                        <div class="form-text">Protect this user from room kicks, room bans, and staff account bans.</div>
                        <div class="small mt-2" id="profileAntiBanStatus" aria-live="polite">Loading Anti-Ban...</div>
                        <button type="button" class="btn btn-outline-primary btn-sm mt-2" id="saveProfileAntiBan" disabled>Save Anti-Ban</button>
                    </div>
                    <?php endif; ?>

                    <div class="user-profile-dp-editor mb-4">
                        <div class="user-profile-dp-preview" id="profileDpPreview" aria-label="Current user profile picture">
                            <span id="profileDpFallback" aria-hidden="true">U</span>
                            <img id="profileDpImage" alt="Current user profile picture" hidden>
                        </div>
                        <div class="user-profile-dp-controls">
                            <div id="profileDpStatusBadge" class="mb-2" style="display: none;">
                                <span class="badge bg-danger"><i class="mdi mdi-image-off me-1"></i> Profile Picture Banned</span>
                                <div id="profileDpBanReasonText" class="small text-danger mt-1"></div>
                            </div>
                            <label class="form-label" for="profileImage"><strong>Replace Profile Picture</strong></label>
                            <input type="file" class="form-control" id="profileImage" name="profile_image"
                                accept="image/jpeg,image/png,image/gif,image/webp">
                            <div class="form-text" id="profileImageHelpText">JPG, JPEG, PNG, GIF, or WebP. Maximum 5 MB.</div>

                            <div id="profileDpBanSection">
                                <label class="form-label mt-3" for="profileDpBanReason"><strong>DP Ban Reason</strong></label>
                                <textarea class="form-control" id="profileDpBanReason" rows="2" maxlength="500"
                                    placeholder="Required when banning the current DP"></textarea>
                                <button type="button" class="btn btn-outline-danger btn-sm mt-2" id="banProfileDpBtn">
                                    <i class="mdi mdi-cancel me-1" aria-hidden="true"></i> Ban DP
                                </button>
                                <div class="form-text">Banning replaces this DP with the app logo and blocks this user from adding or updating a new DP.</div>
                            </div>

                            <div id="profileDpUnbanSection" style="display: none;">
                                <button type="button" class="btn btn-outline-success btn-sm mt-2" id="unbanProfileDpBtn">
                                    <i class="mdi mdi-check-circle me-1" aria-hidden="true"></i> Lift DP Ban
                                </button>
                                <div class="form-text text-muted">Lifting the DP ban allows the user to upload or set a profile picture again.</div>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label"><strong>User ID (Database Key)</strong></label>
                            <input type="number" class="form-control bg-light" id="profileId" readonly disabled>
                            <div class="form-text text-muted">Permanent database ID (cannot be changed).</div>
                        </div>

                        <div class="col-md-6 mb-3">
                            <label class="form-label"><strong>Name</strong></label>
                            <input type="text" class="form-control" id="profileName" name="name">
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3 admin-email-field">
                            <label class="form-label"><strong>Email</strong></label>
                            <input type="email" class="form-control" id="profileEmail" name="email">
                        </div>

                        <div class="col-md-6 mb-3">
                            <label class="form-label"><strong>Phone</strong></label>
                            <input type="text" class="form-control" id="profilePhone" name="phone">
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label"><strong>Country</strong></label>
                            <div class="country-combobox" id="profileCountryPicker">
                                <input type="hidden" id="profileCountry" name="country">
                                <input type="text" class="form-control" id="profileCountrySearch"
                                    placeholder="Search country" autocomplete="off">
                                <div class="country-combobox-menu shadow-sm" id="profileCountryOptions"></div>
                            </div>
                        </div>

                        <div class="col-md-6 mb-3">
                            <label class="form-label"><strong>Gender</strong></label>
                            <select class="form-control" id="profileGender" name="gender">
                                <option value="">Select Gender</option>
                                <option value="male">Male</option>
                                <option value="female">Female</option>
                                <option value="other">Other</option>
                            </select>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label"><strong>Date of Birth</strong></label>
                            <input type="date" class="form-control" id="profileDob" name="dob">
                        </div>

                        <div class="col-md-6 mb-3">
                            <label class="form-label"><strong>Username</strong></label>
                            <input type="text" class="form-control" id="profileUsername" name="username">
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label"><strong>Host</strong></label>
                            <select class="form-control" id="profileHost" name="host">
                                <option value="0">No</option>
                                <option value="1">Yes</option>
                            </select>
                        </div>

                        <div class="col-md-6 mb-3">
                            <label class="form-label"><strong>Merchant</strong></label>
                            <select class="form-control" id="profileMerchant" name="merchant">
                                <option value="0">No</option>
                                <option value="1">Yes</option>
                            </select>
                        </div>
                    </div>
                </form>

                <div id="profileResult" class="mt-3" style="display: none;"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-success" id="updateProfileBtn">
                    <i class="mdi mdi-content-save"></i> Update Profile
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Quick Ban User Modal -->
<div class="modal fade" id="quickBanModal" tabindex="-1" aria-labelledby="quickBanModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title" id="quickBanModalLabel">
                    <i class="fas fa-ban me-2"></i>Ban User
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"
                    aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="quickBanUserInfo" class="mb-3 p-3 bg-light rounded">
                    <!-- User info will be loaded here -->
                </div>
                <form id="quickBanForm">
                    <input type="hidden" id="quickBanUserId" name="user_id">
                    <div class="mb-3">
                        <label class="form-label"><strong>Ban Duration</strong></label>
                        <select class="form-control" id="quickBanDuration" name="ban_duration" required>
                            <option value="1hour">1 Hour</option>
                            <option value="1day" selected>1 Day</option>
                            <option value="3days">3 Days</option>
                            <option value="7days">7 Days</option>
                            <option value="1month">1 Month</option>
                            <option value="permanent">Permanent</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label"><strong>Ban Reason</strong></label>
                        <textarea class="form-control" id="quickBanReason" name="ban_reason" rows="3"
                            placeholder="Enter reason for banning...">Violation of community guidelines</textarea>
                    </div>
                </form>
                <div id="quickBanResult" class="mt-3" style="display: none;"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" id="confirmQuickBanBtn">
                    <i class="fas fa-ban me-1"></i> Confirm Ban
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Quick Unban User Modal -->
<div class="modal fade" id="quickUnbanModal" tabindex="-1" aria-labelledby="quickUnbanModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title" id="quickUnbanModalLabel">
                    <i class="fas fa-check-circle me-2"></i>Unban User
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"
                    aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="quickUnbanUserInfo" class="mb-3 p-3 bg-light rounded">
                    <!-- User info will be loaded here -->
                </div>
                <form id="quickUnbanForm">
                    <input type="hidden" id="quickUnbanUserId" name="user_id">
                    <div class="mb-3">
                        <label class="form-label"><strong>Unban Reason</strong></label>
                        <textarea class="form-control" id="quickUnbanReason" name="unban_reason" rows="3"
                            placeholder="Enter reason for unbanning...">Admin decision</textarea>
                    </div>
                </form>
                <div id="quickUnbanResult" class="mt-3" style="display: none;"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-success" id="confirmQuickUnbanBtn">
                    <i class="fas fa-check-circle me-1"></i> Confirm Unban
                </button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<script>
    // Configuration
    const API_CONFIG = {
        BASE_URL: (window.ADMIN_APP_CONFIG && window.ADMIN_APP_CONFIG.apiBaseUrl) ? window.ADMIN_APP_CONFIG.apiBaseUrl : window.location.origin,
        AUTH_TOKEN: '<CHANGE_ME>',
        ENDPOINTS: {
            GET_ALL_USERS: '/get_all_users.php',
            GET_USER_ROOMS: '/admin_user_rooms.php',
            BAN_USER: '/admin_ban_user.php',
            BAN_USER_G: '/admin_ban_user_g.php',
            UNBAN_USER_G: '/admin_unban_user_g.php',
            BD_MANAGEMENT: '/bd_management.php',
            GLOBAL_MANAGEMENT: '/global_id_management.php'
        }
    };
    const LOCKED_COUNTRY = <?php echo json_encode($lockedCountry, JSON_UNESCAPED_UNICODE); ?>;

    // Global variables
    let currentBanUserId = null;
    let currentUserRooms = [];
    let allUsers = [];
    let currentPage = 1;
    let itemsPerPage = 20;
    const PROFILE_COUNTRIES = [
        'Afghanistan', 'Albania', 'Algeria', 'Andorra', 'Angola', 'Antigua and Barbuda', 'Argentina',
        'Armenia', 'Australia', 'Austria', 'Azerbaijan', 'Bahamas', 'Bahrain', 'Bangladesh', 'Barbados',
        'Belarus', 'Belgium', 'Belize', 'Benin', 'Bhutan', 'Bolivia', 'Bosnia and Herzegovina',
        'Botswana', 'Brazil', 'Brunei', 'Bulgaria', 'Burkina Faso', 'Burundi', 'Cabo Verde', 'Cambodia',
        'Cameroon', 'Canada', 'Central African Republic', 'Chad', 'Chile', 'China', 'Colombia', 'Comoros',
        'Congo', 'Costa Rica', 'Croatia', 'Cuba', 'Cyprus', 'Czechia', 'Democratic Republic of the Congo',
        'Denmark', 'Djibouti', 'Dominica', 'Dominican Republic', 'Ecuador', 'Egypt', 'El Salvador',
        'Equatorial Guinea', 'Eritrea', 'Estonia', 'Eswatini', 'Ethiopia', 'Fiji', 'Finland', 'France',
        'Gabon', 'Gambia', 'Georgia', 'Germany', 'Ghana', 'Greece', 'Grenada', 'Guatemala', 'Guinea',
        'Guinea-Bissau', 'Guyana', 'Haiti', 'Honduras', 'Hungary', 'Iceland', 'India', 'Indonesia',
        'Iran', 'Iraq', 'Ireland', 'Israel', 'Italy', 'Ivory Coast', 'Jamaica', 'Japan', 'Jordan',
        'Kazakhstan', 'Kenya', 'Kiribati', 'Kuwait', 'Kyrgyzstan', 'Laos', 'Latvia', 'Lebanon', 'Lesotho',
        'Liberia', 'Libya', 'Liechtenstein', 'Lithuania', 'Luxembourg', 'Madagascar', 'Malawi', 'Malaysia',
        'Maldives', 'Mali', 'Malta', 'Marshall Islands', 'Mauritania', 'Mauritius', 'Mexico', 'Micronesia',
        'Moldova', 'Monaco', 'Mongolia', 'Montenegro', 'Morocco', 'Mozambique', 'Myanmar', 'Namibia',
        'Nauru', 'Nepal', 'Netherlands', 'New Zealand', 'Nicaragua', 'Niger', 'Nigeria', 'North Korea',
        'North Macedonia', 'Norway', 'Oman', 'Pakistan', 'Palau', 'Palestine', 'Panama', 'Papua New Guinea',
        'Paraguay', 'Peru', 'Philippines', 'Poland', 'Portugal', 'Qatar', 'Romania', 'Russia', 'Rwanda',
        'Saint Kitts and Nevis', 'Saint Lucia', 'Saint Vincent and the Grenadines', 'Samoa', 'San Marino',
        'Sao Tome and Principe', 'Saudi Arabia', 'Senegal', 'Serbia', 'Seychelles', 'Sierra Leone',
        'Singapore', 'Slovakia', 'Slovenia', 'Solomon Islands', 'Somalia', 'South Africa', 'South Korea',
        'South Sudan', 'Spain', 'Sri Lanka', 'Sudan', 'Suriname', 'Sweden', 'Switzerland', 'Syria',
        'Tajikistan', 'Tanzania', 'Thailand', 'Timor-Leste', 'Togo', 'Tonga', 'Trinidad and Tobago',
        'Tunisia', 'Turkey', 'Turkmenistan', 'Tuvalu', 'Uganda', 'Ukraine', 'United Arab Emirates',
        'United Kingdom', 'United States', 'Uruguay', 'Uzbekistan', 'Vanuatu', 'Vatican City', 'Venezuela',
        'Vietnam', 'Yemen', 'Zambia', 'Zimbabwe'
    ];

    function escapeCountryHtml(value) {
        return String(value || '').replace(/[&<>"']/g, function (char) {
            return {
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;'
            }[char];
        });
    }

    function getUserProfileImageUrl(profileUrl) {
        const value = String(profileUrl || '').trim();
        if (!value) return '';

        try {
            const baseUrl = `${String(API_CONFIG.BASE_URL || window.location.origin).replace(/\/+$/, '')}/`;
            const resolvedUrl = new URL(value.replace(/^\/+/, ''), baseUrl);
            return ['http:', 'https:'].includes(resolvedUrl.protocol) ? resolvedUrl.href : '';
        } catch (error) {
            return '';
        }
    }

    function renderUserDp(user) {
        const displayName = String(user.name || user.username || 'User').trim() || 'User';
        const escapedName = escapeCountryHtml(displayName);
        const initial = escapeCountryHtml(displayName.charAt(0).toUpperCase() || 'U');
        const imageUrl = getUserProfileImageUrl(user.profile_url);

        return `
            <div class="user-management-avatar" title="${escapedName}">
                <span class="user-management-avatar-fallback" aria-hidden="true">${initial}</span>
                ${imageUrl ? `<img src="${escapeCountryHtml(imageUrl)}" alt="${escapedName} profile picture" loading="lazy" onerror="this.remove()">` : ''}
            </div>
        `;
    }

    function setProfileDpPreview(profileUrl, displayName) {
        const image = document.getElementById('profileDpImage');
        const fallback = document.getElementById('profileDpFallback');
        const banButton = document.getElementById('banProfileDpBtn');
        const resolvedUrl = getUserProfileImageUrl(profileUrl);
        const name = String(displayName || 'User').trim() || 'User';
        fallback.textContent = name.charAt(0).toUpperCase() || 'U';

        if (resolvedUrl) {
            image.src = resolvedUrl;
            image.hidden = false;
            fallback.hidden = true;
            image.onerror = function () {
                this.hidden = true;
                fallback.hidden = false;
                banButton.disabled = true;
            };
            banButton.disabled = false;
        } else {
            image.removeAttribute('src');
            image.hidden = true;
            fallback.hidden = false;
            banButton.disabled = true;
        }
    }

    function updateProfileDpBanState(isBanned, reason = '') {
        const statusBadge = document.getElementById('profileDpStatusBadge');
        const reasonText = document.getElementById('profileDpBanReasonText');
        const banSection = document.getElementById('profileDpBanSection');
        const unbanSection = document.getElementById('profileDpUnbanSection');
        const fileInput = document.getElementById('profileImage');
        const helpText = document.getElementById('profileImageHelpText');

        if (isBanned) {
            if (statusBadge) statusBadge.style.display = 'block';
            if (reasonText) reasonText.textContent = reason ? `Reason: ${reason}` : '';
            if (unbanSection) unbanSection.style.display = 'block';
            if (banSection) banSection.style.display = 'none';
            if (fileInput) {
                fileInput.disabled = true;
                fileInput.value = '';
            }
            if (helpText) {
                helpText.innerHTML = '<span class="text-danger fw-semibold"><i class="mdi mdi-alert-circle-outline me-1"></i>Profile picture updates are blocked while DP ban is active. Lift the DP ban first to allow changes.</span>';
            }
        } else {
            if (statusBadge) statusBadge.style.display = 'none';
            if (reasonText) reasonText.textContent = '';
            if (unbanSection) unbanSection.style.display = 'none';
            if (banSection) banSection.style.display = 'block';
            if (fileInput) fileInput.disabled = false;
            if (helpText) {
                helpText.textContent = 'JPG, JPEG, PNG, GIF, or WebP. Maximum 5 MB.';
            }
        }
    }

    function renderProfileCountryOptions(filterValue = '') {
        const menu = document.getElementById('profileCountryOptions');
        if (!menu) return;

        const query = filterValue.trim().toLowerCase();
        const countries = PROFILE_COUNTRIES.filter(country => country.toLowerCase().includes(query));

        if (!countries.length) {
            menu.innerHTML = '<div class="country-combobox-empty">No countries found</div>';
            return;
        }

        menu.innerHTML = countries.map(country => (
            `<button type="button" class="country-combobox-option" data-country="${escapeCountryHtml(country)}">${escapeCountryHtml(country)}</button>`
        )).join('');
    }

    function setProfileCountryValue(country) {
        const hiddenInput = document.getElementById('profileCountry');
        const searchInput = document.getElementById('profileCountrySearch');
        if (!hiddenInput || !searchInput) return;

        const value = country || '';
        hiddenInput.value = value;
        searchInput.value = value;
        renderProfileCountryOptions(value);
    }

    function initializeProfileCountryPicker() {
        const picker = document.getElementById('profileCountryPicker');
        const hiddenInput = document.getElementById('profileCountry');
        const searchInput = document.getElementById('profileCountrySearch');
        const menu = document.getElementById('profileCountryOptions');

        if (!picker || !hiddenInput || !searchInput || !menu) return;

        renderProfileCountryOptions();

        searchInput.addEventListener('focus', function () {
            picker.classList.add('is-open');
            renderProfileCountryOptions(searchInput.value);
        });

        searchInput.addEventListener('input', function () {
            const exactCountry = PROFILE_COUNTRIES.find(country => country.toLowerCase() === searchInput.value.trim().toLowerCase());
            hiddenInput.value = exactCountry || '';
            picker.classList.add('is-open');
            renderProfileCountryOptions(searchInput.value);
        });

        searchInput.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                picker.classList.remove('is-open');
                searchInput.blur();
            }
        });

        menu.addEventListener('click', function (event) {
            const option = event.target.closest('.country-combobox-option');
            if (!option) return;

            setProfileCountryValue(option.dataset.country);
            picker.classList.remove('is-open');
            searchInput.focus();
        });

        document.addEventListener('click', function (event) {
            if (!picker.contains(event.target)) {
                picker.classList.remove('is-open');
                if (!hiddenInput.value && searchInput.value.trim()) {
                    const exactCountry = PROFILE_COUNTRIES.find(country => country.toLowerCase() === searchInput.value.trim().toLowerCase());
                    setProfileCountryValue(exactCountry || '');
                }
            }
        });
    }

    // Function to load users from API (global scope)
    function loadUsers() {
        const usersTableBody = document.getElementById('usersTableBody');
        const apiStatus = document.getElementById('apiStatus');

        if (!usersTableBody || !apiStatus) {
            console.error('Required DOM elements not found');
            return;
        }
        let apiUrl = window.adminAppendUserSearchParams(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.GET_ALL_USERS}`);
        if (typeof LOCKED_COUNTRY !== 'undefined' && LOCKED_COUNTRY) {
            const sep = apiUrl.includes('?') ? '&' : '?';
            apiUrl += sep + 'country=' + encodeURIComponent(LOCKED_COUNTRY);
        }

        console.log("🔹 [loadUsers] Called — Fetching users from:", apiUrl);
        console.log("🔹 [loadUsers] Using token:", API_CONFIG.AUTH_TOKEN);

        usersTableBody.innerHTML = `
            <tr>
                <td colspan="11" class="text-center">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <p class="mt-2">Loading users...</p>
                </td>
            </tr>
        `;

        apiStatus.innerHTML = '<span class="text-warning">🔄 Loading...</span>';

        // Make API call with Bearer token
        fetch(apiUrl, {
            method: 'GET',
            credentials: 'include',
            headers: {
                'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
                'Content-Type': 'application/json'
            }
        })
            .then(response => {
                console.log("📦 [loadUsers] Response received:", response);
                if (!response.ok) {
                    throw new Error(`HTTP error! status: ${response.status}`);
                }
                return response.json();
            })
            .then(data => {
                console.log("✅ [loadUsers] Response JSON:", data);
                if (data.status === 'success') {
                    apiStatus.innerHTML = '<span class="text-success">✅ Connected</span>';
                    console.log(`👥 [loadUsers] Total users fetched: ${data.users?.length || 0}`);
                    allUsers = data.users || [];
                    // Debug: Log first user to check old_user_id
                    if (allUsers.length > 0) {
                        console.log('First user data:', allUsers[0]);
                        console.log('First user old_user_id:', allUsers[0].old_user_id, 'Type:', typeof allUsers[0].old_user_id);
                    }
                    currentPage = 1;
                    displayUsers();
                } else {
                    console.warn("⚠️ [loadUsers] API returned error status:", data);
                    throw new Error(data.message || 'Failed to fetch users');
                }
            })
            .catch(error => {
                console.error('❌ [loadUsers] Error loading users:', error);
                apiStatus.innerHTML = '<span class="text-danger">❌ Connection Failed</span>';
                usersTableBody.innerHTML = `
                <tr>
                    <td colspan="11" class="text-center text-danger">
                        <i class="fas fa-exclamation-triangle"></i> 
                        <div>Failed to load users.</div>
                        <small class="text-muted">Error: ${error.message}</small>
                    </td>
                </tr>
            `;
            });
    }

    window.loadUsers = loadUsers;

    // Function to display users in the table (global scope)
    function displayUsers() {
        const usersTableBody = document.getElementById('usersTableBody');

        if (!usersTableBody) {
            console.error('usersTableBody not found');
            return;
        }

        if (!allUsers || allUsers.length === 0) {
            usersTableBody.innerHTML = `
                <tr>
                    <td colspan="11" class="text-center text-muted">
                        <i class="fas fa-users-slash"></i> No users found.
                    </td>
                </tr>
            `;
            updatePagination();
            return;
        }

        // Calculate pagination
        const totalPages = Math.ceil(allUsers.length / itemsPerPage);
        const startIndex = (currentPage - 1) * itemsPerPage;
        const endIndex = Math.min(startIndex + itemsPerPage, allUsers.length);
        const paginatedUsers = allUsers.slice(startIndex, endIndex);

        let html = '';
        paginatedUsers.forEach((user) => {
            const createdAt = new Date(user.created_at);
            const formattedDate = createdAt.toLocaleDateString() + ' ' + createdAt.toLocaleTimeString();

            const lastActivity = user.last_activity ?
                new Date(user.last_activity).toLocaleDateString() :
                '<span class="text-muted">Never</span>';

            const totalRooms = user.total_rooms || 0;
            const hostedRooms = user.hosted_rooms || 0;

            html += `
                <tr data-user-id="${user.id}" data-user-search="${user.id} ${user.unique_user_id || ''} ${user.old_user_id || ''} ${user.email || ''} ${user.name || ''}">
                    <th>
                        <strong>${user.id}</strong>
                        ${user.old_user_id && user.old_user_id !== null ? `<br><small class="text-muted">Old: ${user.old_user_id}</small>` : ''}
                    </th>
                    <td class="text-center">${renderUserDp(user)}</td>
                    <td class="text-wrap">${user.name || '<span class="text-muted"><i class="mdi mdi-minus"></i> Not provided</span>'}</td>
                    <td class="text-wrap w-25 admin-email-col">
                        ${(window.ADMIN_ROLE_FLAGS && window.ADMIN_ROLE_FLAGS.canSeeEmail === false)
                    ? '<span class="text-muted">Hidden</span>'
                    : `<i class="mdi mdi-email text-primary me-1"></i>${user.email || '<span class="text-muted">Not provided</span>'}`}
                    </td>
                    <td class="text-wrap">${user.phone || '<span class="text-muted"><i class="mdi mdi-minus"></i> Not provided</span>'}</td>
                    <td class="text-wrap">${user.country || '<span class="text-muted"><i class="mdi mdi-minus"></i> Not provided</span>'}</td>
                    <td class="text-wrap">
                        <span class="badge bg-primary">${totalRooms} rooms</span>
                        ${hostedRooms > 0 ? `<span class="badge bg-success ms-1">${hostedRooms} hosted</span>` : ''}
                    </td>
                    <td class="text-wrap text-center">
                        ${user.is_banned == 1 ?
                    `<span class="badge bg-danger">Banned</span><br><small class="text-muted">${user.ban_expires_at ? 'Until: ' + new Date(user.ban_expires_at).toLocaleDateString() : 'Permanent'}</small>` :
                    `<span class="badge bg-success">Active</span>`
                }
                        ${user.is_profile_dp_banned == 1 ? `<br><span class="badge bg-danger mt-1" title="${escapeCountryHtml(user.profile_dp_ban_reason || 'DP Banned')}"><i class="mdi mdi-image-off me-1"></i>DP Banned</span>` : ''}
                    </td>
                    <td class="text-wrap text-center">
                        ${user.is_bd == 1 ?
                    `<span class="badge bg-info me-1">BD</span><button class="btn btn-sm btn-outline-secondary" title="Remove BD" onclick="setBdUser(${user.id}, false, this)">
                                <i class="mdi mdi-account-remove"></i> Remove
                            </button>` :
                    `<button class="btn btn-sm btn-outline-info" title="Set as BD" onclick="setBdUser(${user.id}, true, this)">
                                <i class="mdi mdi-account-check"></i> Set BD
                            </button>`
                }
                    </td>
                    <td class="text-wrap text-center">
                        ${user.is_global_id == 1 ?
                    `<span class="badge bg-primary me-1">Global</span><button class="btn btn-sm btn-outline-secondary" title="Remove Global" onclick="setGlobalUser(${user.id}, false, this)">
                                <i class="mdi mdi-earth-off"></i> Remove
                            </button>` :
                    `<button class="btn btn-sm btn-outline-primary" title="Set as Global" onclick="setGlobalUser(${user.id}, true, this)">
                                <i class="mdi mdi-earth"></i> Set Global
                            </button>`
                }
                    </td>
                    <td class="text-wrap text-center">
                    <button class="btn btn-sm btn-outline-success" title="Update Profile" onclick="openProfileModal(${user.id})">
                        <i class="mdi mdi-pencil"></i>
                    </button>
                    ${user.is_banned == 1 ?
                    `<button class="btn btn-sm btn-outline-success ml-1" title="Unban User" onclick="unbanUser(${user.id}, '${String(user.name || user.username || 'User').replace(/'/g, "\\'")}')">
                            <i class="mdi mdi-account-check"></i>
                        </button>` :
                    `<button class="btn btn-sm btn-outline-danger ml-1" title="Ban User" onclick="banUser(${user.id}, '${String(user.name || user.username || 'User').replace(/'/g, "\\'")}')">
                            <i class="mdi mdi-account-off"></i>
                        </button>`
                }
                    </td>
                </tr>
            `;
        });

        usersTableBody.innerHTML = html;

        // Add click event listener for dropdowns (only once, not in loop)
        document.addEventListener("click", function (event) {
            const toggleBtn = event.target.closest(".action-btn");
            const openDropdown = document.querySelector(".dropdown-menu.show");

            // Close any already open dropdowns
            if (openDropdown && (!toggleBtn || openDropdown !== toggleBtn.nextElementSibling)) {
                openDropdown.classList.remove("show");
            }

            // If the clicked element is the dropdown button
            if (toggleBtn) {
                const menu = toggleBtn.nextElementSibling;
                menu.classList.toggle("show");
            }
        });
        updatePagination();
    }

    // Function to update pagination controls
    function updatePagination() {
        const totalPages = Math.ceil(allUsers.length / itemsPerPage);
        const startIndex = (currentPage - 1) * itemsPerPage;
        const endIndex = Math.min(startIndex + itemsPerPage, allUsers.length);

        // Update pagination info
        const paginationInfo = document.getElementById('paginationInfo');
        if (paginationInfo) {
            paginationInfo.textContent = `Showing ${allUsers.length > 0 ? startIndex + 1 : 0} to ${endIndex} of ${allUsers.length} entries`;
        }

        // Update pagination buttons
        const pagination = document.getElementById('pagination');
        if (!pagination) return;

        if (totalPages <= 1) {
            pagination.innerHTML = '';
            return;
        }

        let paginationHtml = '';

        // Previous button
        paginationHtml += `
            <li class="page-item ${currentPage === 1 ? 'disabled' : ''}">
                <a class="page-link" href="#" onclick="changePage(${currentPage - 1}); return false;" ${currentPage === 1 ? 'tabindex="-1" aria-disabled="true"' : ''}>
                    &lt;
                </a>
            </li>
        `;

        // Page numbers
        for (let i = 1; i <= totalPages; i++) {
            if (i === 1 || i === totalPages || (i >= currentPage - 2 && i <= currentPage + 2)) {
                paginationHtml += `
                    <li class="page-item ${currentPage === i ? 'active' : ''}">
                        <a class="page-link" href="#" onclick="changePage(${i}); return false;">${i}</a>
                    </li>
                `;
            } else if (i === currentPage - 3 || i === currentPage + 3) {
                paginationHtml += `<li class="page-item disabled"><span class="page-link">...</span></li>`;
            }
        }

        // Next button
        paginationHtml += `
            <li class="page-item ${currentPage === totalPages ? 'disabled' : ''}">
                <a class="page-link" href="#" onclick="changePage(${currentPage + 1}); return false;" ${currentPage === totalPages ? 'tabindex="-1" aria-disabled="true"' : ''}>
                    &gt;
                </a>
            </li>
        `;

        pagination.innerHTML = paginationHtml;
    }

    // Function to change page
    function changePage(page) {
        const totalPages = Math.ceil(allUsers.length / itemsPerPage);
        if (page < 1 || page > totalPages) return;
        currentPage = page;
        displayUsers();
        // Scroll to top of table
        document.querySelector('.table-responsive')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    document.addEventListener('DOMContentLoaded', function () {
        const usersTableBody = document.getElementById('usersTableBody');
        const refreshUsersBtn = document.getElementById('refreshUsers');
        const apiStatus = document.getElementById('apiStatus');
        const banAllRoomsCheckbox = document.getElementById('banAllRooms');
        const roomSelectionSection = document.getElementById('roomSelectionSection');
        const confirmBanBtn = document.getElementById('confirmBanBtn');
        const banFromRoomsBtn = document.getElementById('banFromRoomsBtn');
        initializeProfileCountryPicker();

        // Load users on page load
        loadUsers();

        // Refresh users when button is clicked
        refreshUsersBtn.addEventListener('click', () => {
            loadUsers();
        });

        // Toggle room selection when "ban all rooms" is checked
        banAllRoomsCheckbox.addEventListener('change', function () {
            roomSelectionSection.style.display = this.checked ? 'none' : 'block';
        });

        // Confirm ban button
        confirmBanBtn.addEventListener('click', confirmBan);

        // Ban from rooms button in rooms modal
        banFromRoomsBtn.addEventListener('click', function () {
            const banUserModal = new bootstrap.Modal(document.getElementById('banUserModal'));
            banUserModal.show();
        });

        // Quick ban confirm button
        const confirmQuickBanBtn = document.getElementById('confirmQuickBanBtn');
        if (confirmQuickBanBtn) {
            confirmQuickBanBtn.addEventListener('click', function () {
                const userId = document.getElementById('quickBanUserId').value;
                const banDuration = document.getElementById('quickBanDuration').value;
                const banReason = document.getElementById('quickBanReason').value;

                if (!userId || !banDuration) {
                    showQuickBanResult('error', 'Please fill all required fields');
                    return;
                }

                const requestData = {
                    admin_id: <?php echo (int) ($_SESSION['user_id'] ?? 0); ?>,
                    target_user_id: parseInt(userId),
                    ban_type: 'account_ban',
                    ban_duration: banDuration,
                    ban_reason: banReason || 'Violation of community guidelines'
                };

                confirmQuickBanBtn.disabled = true;
                confirmQuickBanBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Banning...';

                fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.BAN_USER_G}`, {
                    method: 'POST',
                    headers: {
                        'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify(requestData)
                })
                    .then(response => response.json())
                    .then(data => {
                        if (data.status === 'success') {
                            showQuickBanResult('success', 'User banned successfully!');
                            setTimeout(() => {
                                const modal = bootstrap.Modal.getInstance(document.getElementById('quickBanModal'));
                                modal.hide();
                                loadUsers();
                            }, 1500);
                        } else {
                            showQuickBanResult('error', data.message);
                        }
                    })
                    .catch(error => {
                        console.error('Ban error:', error);
                        showQuickBanResult('error', 'Failed to ban user: ' + error.message);
                    })
                    .finally(() => {
                        confirmQuickBanBtn.disabled = false;
                        confirmQuickBanBtn.innerHTML = '<i class="fas fa-ban me-1"></i> Confirm Ban';
                    });
            });
        }

        // Quick unban confirm button
        const confirmQuickUnbanBtn = document.getElementById('confirmQuickUnbanBtn');
        if (confirmQuickUnbanBtn) {
            confirmQuickUnbanBtn.addEventListener('click', function () {
                const userId = document.getElementById('quickUnbanUserId').value;
                const unbanReason = document.getElementById('quickUnbanReason').value;

                if (!userId) {
                    showQuickUnbanResult('error', 'User ID is required');
                    return;
                }

                const requestData = {
                    admin_id: 1,
                    target_user_id: parseInt(userId),
                    unban_type: 'account',
                    unban_reason: unbanReason || 'Admin decision'
                };

                confirmQuickUnbanBtn.disabled = true;
                confirmQuickUnbanBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Unbanning...';

                fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.UNBAN_USER_G}`, {
                    method: 'POST',
                    headers: {
                        'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify(requestData)
                })
                    .then(response => response.json())
                    .then(data => {
                        if (data.status === 'success') {
                            showQuickUnbanResult('success', 'User unbanned successfully!');
                            setTimeout(() => {
                                const modal = bootstrap.Modal.getInstance(document.getElementById('quickUnbanModal'));
                                modal.hide();
                                loadUsers();
                            }, 1500);
                        } else {
                            showQuickUnbanResult('error', data.message);
                        }
                    })
                    .catch(error => {
                        console.error('Unban error:', error);
                        showQuickUnbanResult('error', 'Failed to unban user: ' + error.message);
                    })
                    .finally(() => {
                        confirmQuickUnbanBtn.disabled = false;
                        confirmQuickUnbanBtn.innerHTML = '<i class="fas fa-check-circle me-1"></i> Confirm Unban';
                    });
            });
        }

        // Function to confirm and execute ban
        function confirmBan() {
            const targetUserId = document.getElementById('banTargetUserId').value;
            const adminId = document.getElementById('banAdminId').value;
            const banDuration = document.getElementById('banDuration').value;
            const banAllRooms = document.getElementById('banAllRooms').checked;
            const banReason = document.getElementById('banReason').value;

            const banResult = document.getElementById('banResult');
            const confirmBanBtn = document.getElementById('confirmBanBtn');

            // Validate inputs
            if (!targetUserId || !banDuration) {
                showBanResult('error', 'Please fill all required fields');
                return;
            }

            // Prepare room IDs
            let roomIds = [];
            if (!banAllRooms) {
                const roomCheckboxes = document.querySelectorAll('.room-checkbox:checked');
                roomIds = Array.from(roomCheckboxes).map(cb => parseInt(cb.value));

                if (roomIds.length === 0) {
                    showBanResult('error', 'Please select at least one room or choose "Ban from ALL rooms"');
                    return;
                }
            }

            // Prepare request data
            const requestData = {
                admin_id: parseInt(adminId),
                target_user_id: parseInt(targetUserId),
                room_ids: roomIds,
                ban_duration: parseInt(banDuration),
                ban_all_rooms: banAllRooms,
                ban_reason: banReason
            };

            // Show loading state
            confirmBanBtn.disabled = true;
            confirmBanBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Banning...';

            // Make API call
            fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.BAN_USER}`, {
                method: 'POST',
                headers: {
                    'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify(requestData)
            })
                .then(response => response.json())
                .then(data => {
                    if (data.status === 'success') {
                        showBanResult('success', data.message);
                        // Close modal after 2 seconds
                        setTimeout(() => {
                            const modal = bootstrap.Modal.getInstance(document.getElementById('banUserModal'));
                            modal.hide();
                            // Refresh users list
                            loadUsers();
                        }, 2000);
                    } else {
                        showBanResult('error', data.message);
                    }
                })
                .catch(error => {
                    console.error('Ban error:', error);
                    showBanResult('error', 'Failed to ban user: ' + error.message);
                })
                .finally(() => {
                    // Reset button state
                    confirmBanBtn.disabled = false;
                    confirmBanBtn.innerHTML = '<i class="fas fa-ban me-1"></i> Confirm Ban';
                });
        }

        // Function to show ban result
        function showBanResult(type, message) {
            const banResult = document.getElementById('banResult');
            banResult.style.display = 'block';
            banResult.className = `alert alert-${type === 'success' ? 'success' : 'danger'} mt-3`;
            banResult.innerHTML = `
            <i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-triangle'} me-2"></i>
            ${message}
        `;
        }

        // Function to show quick ban result
        function showQuickBanResult(type, message) {
            const banResult = document.getElementById('quickBanResult');
            banResult.style.display = 'block';
            banResult.className = `alert alert-${type === 'success' ? 'success' : 'danger'} mt-3`;
            banResult.innerHTML = `
            <i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-triangle'} me-2"></i>
            ${message}
        `;
        }

        // Function to show quick unban result
        function showQuickUnbanResult(type, message) {
            const unbanResult = document.getElementById('quickUnbanResult');
            unbanResult.style.display = 'block';
            unbanResult.className = `alert alert-${type === 'success' ? 'success' : 'danger'} mt-3`;
            unbanResult.innerHTML = `
            <i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-triangle'} me-2"></i>
            ${message}
        `;
        }

        // Profile update button
        const updateProfileBtn = document.getElementById('updateProfileBtn');
        if (updateProfileBtn) {
            updateProfileBtn.addEventListener('click', function () {
                const formData = new FormData(document.getElementById('profileForm'));
                formData.append('action', 'update');

                const updateBtn = this;
                updateBtn.disabled = true;
                updateBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Updating...';

                fetch(`${API_CONFIG.BASE_URL}/admin_user_profile.php`, {
                    method: 'POST',
                    body: formData
                })
                    .then(response => response.json())
                    .then(data => {
                        const resultDiv = document.getElementById('profileResult');
                        resultDiv.style.display = 'block';

                        if (data.status === 'success') {
                            resultDiv.className = 'alert alert-success mt-3';
                            resultDiv.innerHTML = `<i class="fas fa-check-circle me-2"></i> ${data.message}`;

                            setTimeout(() => {
                                const modal = bootstrap.Modal.getInstance(document.getElementById('profileModal'));
                                modal.hide();
                                loadUsers(); // Refresh users list
                            }, 2000);
                        } else {
                            resultDiv.className = 'alert alert-danger mt-3';
                            resultDiv.innerHTML = `<i class="fas fa-exclamation-triangle me-2"></i> ${data.message}`;
                        }
                    })
                    // In the profile update fetch catch block - make it more user-friendly
                    .catch(error => {
                        console.error('Profile update error:', error);
                        const resultDiv = document.getElementById('profileResult');
                        resultDiv.style.display = 'block';
                        resultDiv.className = 'alert alert-danger mt-3';

                        let errorMessage = error.message;
                        if (errorMessage.includes('username') && errorMessage.includes('already exists')) {
                            errorMessage = 'This username is already taken. Please choose a different username.';
                        } else if (errorMessage.includes('email') && errorMessage.includes('already exists')) {
                            errorMessage = 'This email is already registered. Please use a different email.';
                        }

                        resultDiv.innerHTML = `<i class="fas fa-exclamation-triangle me-2"></i> ${errorMessage}`;
                    });
            });
        }

        const profileImageInput = document.getElementById('profileImage');
        if (profileImageInput) {
            profileImageInput.addEventListener('change', function () {
                const file = this.files && this.files[0];
                if (!file) return;
                const image = document.getElementById('profileDpImage');
                const fallback = document.getElementById('profileDpFallback');
                const objectUrl = URL.createObjectURL(file);
                image.src = objectUrl;
                image.hidden = false;
                fallback.hidden = true;
                document.getElementById('banProfileDpBtn').disabled = true;
                image.onload = function () {
                    URL.revokeObjectURL(objectUrl);
                };
                image.onerror = function () {
                    URL.revokeObjectURL(objectUrl);
                    this.hidden = true;
                    fallback.hidden = false;
                };
            });
        }

        const banProfileDpBtn = document.getElementById('banProfileDpBtn');
        if (banProfileDpBtn) {
            banProfileDpBtn.addEventListener('click', function () {
                const userId = Number(document.getElementById('profileUserId').value || 0);
                const reason = document.getElementById('profileDpBanReason').value.trim();
                const resultDiv = document.getElementById('profileResult');
                if (!userId || !reason || reason.length > 500) {
                    resultDiv.className = 'alert alert-danger mt-3';
                    resultDiv.textContent = 'A DP ban reason of up to 500 characters is required.';
                    resultDiv.style.display = 'block';
                    return;
                }
                if (!window.confirm('Ban this profile picture? It will be removed and the same uploaded image or external image URL will be blocked globally.')) {
                    return;
                }

                const formData = new FormData();
                formData.append('action', 'ban_profile_image');
                formData.append('user_id', String(userId));
                formData.append('reason', reason);
                const button = this;
                button.disabled = true;
                button.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status"></span> Banning...';

                fetch(`${API_CONFIG.BASE_URL}/admin_user_profile.php`, {
                    method: 'POST',
                    body: formData
                })
                    .then(response => response.json())
                    .then(data => {
                        resultDiv.className = `alert alert-${data.status === 'success' ? 'success' : 'danger'} mt-3`;
                        resultDiv.textContent = data.message;
                        resultDiv.style.display = 'block';
                        if (data.status === 'success') {
                            setProfileDpPreview('logo.png', document.getElementById('profileName').value);
                            updateProfileDpBanState(true, reason);
                            document.getElementById('profileImage').value = '';
                            document.getElementById('profileDpBanReason').value = '';
                            loadUsers();
                        }
                    })
                    .catch(error => {
                        resultDiv.className = 'alert alert-danger mt-3';
                        resultDiv.textContent = `Failed to ban DP: ${error.message}`;
                        resultDiv.style.display = 'block';
                    })
                    .finally(() => {
                        button.innerHTML = '<i class="mdi mdi-cancel me-1" aria-hidden="true"></i> Ban DP';
                        button.disabled = document.getElementById('profileDpImage').hidden;
                    });
            });
        }

        const unbanProfileDpBtn = document.getElementById('unbanProfileDpBtn');
        if (unbanProfileDpBtn) {
            unbanProfileDpBtn.addEventListener('click', function () {
                const userId = Number(document.getElementById('profileUserId').value || 0);
                const resultDiv = document.getElementById('profileResult');
                if (!userId) {
                    resultDiv.className = 'alert alert-danger mt-3';
                    resultDiv.textContent = 'A valid user ID is required.';
                    resultDiv.style.display = 'block';
                    return;
                }
                if (!window.confirm('Lift profile picture ban for this user? The user will be permitted to upload and update their profile picture again.')) {
                    return;
                }

                const formData = new FormData();
                formData.append('action', 'unban_profile_image');
                formData.append('user_id', String(userId));
                const button = this;
                button.disabled = true;
                button.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status"></span> Lifting Ban...';

                fetch(`${API_CONFIG.BASE_URL}/admin_user_profile.php`, {
                    method: 'POST',
                    body: formData
                })
                    .then(response => response.json())
                    .then(data => {
                        resultDiv.className = `alert alert-${data.status === 'success' ? 'success' : 'danger'} mt-3`;
                        resultDiv.textContent = data.message;
                        resultDiv.style.display = 'block';
                        if (data.status === 'success') {
                            updateProfileDpBanState(false);
                            loadUsers();
                        }
                    })
                    .catch(error => {
                        resultDiv.className = 'alert alert-danger mt-3';
                        resultDiv.textContent = `Failed to lift DP ban: ${error.message}`;
                        resultDiv.style.display = 'block';
                    })
                    .finally(() => {
                        button.disabled = false;
                        button.innerHTML = '<i class="mdi mdi-check-circle me-1" aria-hidden="true"></i> Lift DP Ban';
                    });
            });
        }

    });

    // Global functions for button actions
    function viewUserRooms(userId, userName) {
        currentBanUserId = userId;

        // Load user rooms data
        fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.GET_USER_ROOMS}?user_id=${userId}`, {
            method: 'GET',
            headers: {
                'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
                'Content-Type': 'application/json'
            }
        })
            .then(response => response.json())
            .then(data => {
                if (data.status === 'success') {
                    displayUserRooms(data.data.users, userName);
                } else {
                    alert('Failed to load user rooms: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Error loading user rooms:', error);
                alert('Failed to load user rooms: ' + error.message);
            });
    }

    function displayUserRooms(users, userName) {
        const userRoomsInfo = document.getElementById('userRoomsInfo');
        const userRoomsTableBody = document.getElementById('userRoomsTableBody');

        // Update modal title and user info
        document.getElementById('userRoomsModalLabel').textContent = `Rooms: ${userName}`;
        userRoomsInfo.innerHTML = `
        <strong>User:</strong> ${userName}<br>
        <strong>Total Rooms:</strong> ${users.length}
    `;

        // Display rooms data
        if (users.length === 0) {
            userRoomsTableBody.innerHTML = `
            <tr>
                <td colspan="7" class="text-center text-muted">
                    <i class="fas fa-door-closed"></i> User is not in any rooms
                </td>
            </tr>
        `;
        } else {
            let html = '';
            users.forEach(room => {
                const joinedAt = room.joined_at ? new Date(room.joined_at).toLocaleString() : 'N/A';
                const isHost = room.is_host ? '<span class="badge bg-success">Yes</span>' : '<span class="badge bg-secondary">No</span>';
                const banStatus = room.banned_until ?
                    `<span class="badge bg-danger">Banned until ${new Date(room.banned_until).toLocaleDateString()}</span>` :
                    '<span class="badge bg-success">Active</span>';

                html += `
                <tr>
                    <td>${room.room_id || 'N/A'}</td>
                    <td>${room.room_name || 'N/A'}</td>
                    <td><code>${room.room_code || 'N/A'}</code></td>
                    <td><span class="badge bg-${room.room_status === 'open' ? 'success' : 'warning'}">${room.room_status || 'N/A'}</span></td>
                    <td><small>${joinedAt}</small></td>
                    <td>${isHost}</td>
                    <td>${banStatus}</td>
                </tr>
            `;
            });
            userRoomsTableBody.innerHTML = html;
        }

        // Store rooms for ban modal
        currentUserRooms = users;

        // Show modal
        const userRoomsModal = new bootstrap.Modal(document.getElementById('userRoomsModal'));
        userRoomsModal.show();
    }

    function openBanModal(userId, userName, userEmail) {
        currentBanUserId = userId;

        // Update modal content
        document.getElementById('banUserModalLabel').textContent = `Ban User: ${userName}`;
        document.getElementById('banUserInfo').innerHTML = `
        <strong>User ID:</strong> ${userId}<br>
        <strong>Name:</strong> ${userName}<br>
        <strong>Email:</strong> ${userEmail}
    `;

        document.getElementById('banTargetUserId').value = userId;
        document.getElementById('banDuration').value = 7;
        document.getElementById('banAllRooms').checked = false;
        document.getElementById('banReason').value = '';
        document.getElementById('banResult').style.display = 'none';

        // Load user rooms for selection
        loadUserRoomsForBan(userId);

        // Show modal
        const banUserModal = new bootstrap.Modal(document.getElementById('banUserModal'));
        banUserModal.show();
    }

    function loadUserRoomsForBan(userId) {
        const userRoomsList = document.getElementById('userRoomsList');

        userRoomsList.innerHTML = `
        <div class="text-center">
            <div class="spinner-border spinner-border-sm text-primary me-2" role="status"></div>
            Loading rooms...
        </div>
    `;

        fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.GET_USER_ROOMS}?user_id=${userId}`, {
            method: 'GET',
            headers: {
                'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
                'Content-Type': 'application/json'
            }
        })
            .then(response => response.json())
            .then(data => {
                if (data.status === 'success' && data.data.users.length > 0) {
                    displayRoomsForSelection(data.data.users);
                } else {
                    userRoomsList.innerHTML = `
                <div class="text-muted">
                    <i class="fas fa-door-closed me-2"></i>
                    User is not in any rooms
                </div>
            `;
                }
            })
            .catch(error => {
                console.error('Error loading user rooms:', error);
                userRoomsList.innerHTML = `
            <div class="text-danger">
                <i class="fas fa-exclamation-triangle me-2"></i>
                Failed to load rooms
            </div>
        `;
            });
    }

    function displayRoomsForSelection(rooms) {
        const userRoomsList = document.getElementById('userRoomsList');

        let html = '';
        rooms.forEach(room => {
            const isBanned = room.banned_until && new Date(room.banned_until) > new Date();

            html += `
            <div class="form-check ${isBanned ? 'text-muted' : ''}">
                <input class="form-check-input room-checkbox" type="checkbox" 
                       value="${room.room_id}" id="room_${room.room_id}" 
                       ${isBanned ? 'disabled' : 'checked'}>
                <label class="form-check-label" for="room_${room.room_id}">
                    ${room.room_name} (ID: ${room.room_id})
                    ${room.is_host ? '<span class="badge bg-success ms-1">Host</span>' : ''}
                    ${isBanned ? '<span class="badge bg-danger ms-1">Already Banned</span>' : ''}
                </label>
            </div>
        `;
        });

        userRoomsList.innerHTML = html;
    }

    // ✅ Profile Management Functions
    <?php if ($isGodAdmin): ?>
    let antiBanProfileUserId = 0;
    let antiBanProfileLoaded = false;

    function renderProfileAntiBan(data) {
        const enabled = Number(data.anti_ban) === 1;
        document.getElementById('profileAntiBan').checked = enabled;
        document.getElementById('profileAntiBan').disabled = false;
        const setter = data.anti_ban_set_by_name || (data.anti_ban_set_by ? `Admin #${data.anti_ban_set_by}` : '');
        document.getElementById('profileAntiBanStatus').textContent = `Anti-Ban: ${enabled ? 'ON' : 'OFF'}`
            + (enabled ? ` — Set by ${setter} at ${data.anti_ban_set_at || ''}` : '');
        antiBanProfileLoaded = true;
        document.getElementById('saveProfileAntiBan').disabled = false;
    }

    function loadProfileAntiBan(userId) {
        antiBanProfileUserId = userId;
        antiBanProfileLoaded = false;
        document.getElementById('profileAntiBan').disabled = true;
        document.getElementById('saveProfileAntiBan').disabled = true;
        document.getElementById('profileAntiBanStatus').textContent = 'Loading Anti-Ban...';
        fetch(`/admin_antiban_kick.php?action=get_kick_ban_protection&target_user_id=${encodeURIComponent(userId)}`, {
            credentials: 'same-origin', cache: 'no-store'
        }).then(response => response.json()).then(data => {
            if (antiBanProfileUserId !== userId) return;
            if (data.status !== 'success') throw new Error(data.message || 'Could not load Anti-Ban.');
            renderProfileAntiBan(data);
        }).catch(error => {
            if (antiBanProfileUserId === userId) document.getElementById('profileAntiBanStatus').textContent = error.message;
        });
    }

    document.getElementById('saveProfileAntiBan').addEventListener('click', async function () {
        if (!antiBanProfileLoaded) return;
        const userId = antiBanProfileUserId;
        this.disabled = true;
        document.getElementById('profileAntiBan').disabled = true;
        try {
            const response = await fetch('/admin_antiban_kick.php', {
                method: 'POST', credentials: 'same-origin',
                body: new URLSearchParams({
                    action: document.getElementById('profileAntiBan').checked ? 'set_anti_ban' : 'remove_anti_ban',
                    target_user_id: userId, admin_id: <?= json_encode((int) ($_SESSION['user_id'] ?? 0)) ?>
                })
            });
            const data = await response.json();
            if (data.status !== 'success') throw new Error(data.message || 'Could not save Anti-Ban.');
            if (antiBanProfileUserId === userId) renderProfileAntiBan(data);
        } catch (error) {
            if (antiBanProfileUserId === userId) {
                document.getElementById('profileAntiBanStatus').textContent = error.message;
                document.getElementById('profileAntiBan').disabled = false;
                this.disabled = false;
            }
        }
    });
    <?php endif; ?>

    function openProfileModal(userId) {
        console.log('🟢 [openProfileModal] Triggered for User ID:', userId);

        const url = `${API_CONFIG.BASE_URL}/admin_user_profile.php?user_id=${userId}&action=get`;
        console.log('📡 Fetching user profile from URL:', url);

        fetch(url, {
            method: 'GET',
            headers: {
                'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`,
                'Content-Type': 'application/json'
            }
        })
            .then(response => {
                console.log('📥 Raw response object:', response);
                return response.json();
            })
            .then(data => {
                console.log('📦 Parsed response data:', data);

                if (data.status === 'success') {
                    console.log('✅ Profile data fetch successful');
                    const user = data.data.profile;
                    <?php if ($isGodAdmin): ?>
                    loadProfileAntiBan(Number(user.id));
                    <?php endif; ?>
                    console.log('👤 User profile data:', user);

                    // Update modal content
                    const label = document.getElementById('profileModalLabel');
                    label.textContent = `Update Profile: ${user.name || 'User ' + userId}`;
                    console.log('📝 Modal Label Updated:', label.textContent);

                    const infoHTML = `
                <strong>User ID:</strong> ${user.id}<br>
                <strong>Current Name:</strong> ${user.name || 'Not set'}<br>
                <strong>Email:</strong> ${user.email}<br>
                <strong>Joined:</strong> ${new Date(user.created_at).toLocaleDateString()}
            `;
                    document.getElementById('profileUserInfo').innerHTML = infoHTML;
                    console.log('ℹ️ User info updated in modal:', infoHTML);

                    // Fill form fields
                    document.getElementById('profileUserId').value = user.id;
                    document.getElementById('profileId').value = user.id;
                    document.getElementById('profileName').value = user.name || '';
                    document.getElementById('profileEmail').value = user.email || '';
                    document.getElementById('profilePhone').value = user.phone || '';
                    setProfileCountryValue(user.country || '');
                    document.getElementById('profileGender').value = user.gender || '';
                    document.getElementById('profileDob').value = user.dob || '';
                    document.getElementById('profileUsername').value = user.username || '';
                    document.getElementById('profileHost').value = user.host || '0';
                    document.getElementById('profileMerchant').value = user.merchant || '0';
                    document.getElementById('profileImage').value = '';
                    document.getElementById('profileDpBanReason').value = '';
                    setProfileDpPreview(user.profile_url, user.name || user.username || `User ${user.id}`);
                    updateProfileDpBanState(Number(user.is_profile_dp_banned) === 1, user.profile_dp_ban_reason || '');
                    console.log('🧾 Form fields filled successfully');

                    document.getElementById('profileResult').style.display = 'none';
                    console.log('📴 Result section hidden for new load');

                    // Show modal
                    const profileModal = new bootstrap.Modal(document.getElementById('profileModal'));
                    profileModal.show();
                    console.log('🪟 Profile modal displayed');
                } else {
                    console.warn('⚠️ Failed to load user profile:', data.message);
                    alert('Failed to load user profile: ' + data.message);
                }
            })
            .catch(error => {
                console.error('❌ Error loading user profile:', error);
                alert('Failed to load user profile: ' + error.message);
            });
    }

    // Set or remove BD (app users only; admins are not in this list)
    async function parseBdApiResponse(response) {
        const text = await response.text();
        if (!text || !text.trim()) {
            throw new Error('Empty response from server (HTTP ' + response.status + ')');
        }
        try {
            return JSON.parse(text);
        } catch (error) {
            throw new Error('Invalid JSON response: ' + text.slice(0, 120));
        }
    }

    function setBdUser(userId, makeBd, btnEl) {
        if (btnEl) {
            btnEl.disabled = true;
            btnEl.innerHTML = '<span class="spinner-border spinner-border-sm" role="status"></span>';
        }
        const url = API_CONFIG.BASE_URL + API_CONFIG.ENDPOINTS.BD_MANAGEMENT;
        const opts = {
            method: 'POST',
            headers: {
                'Authorization': 'Bearer ' + API_CONFIG.AUTH_TOKEN,
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                action: makeBd ? 'make_bd' : 'remove_bd',
                user_id: userId
            })
        };
        fetch(url, opts)
            .then(r => parseBdApiResponse(r))
            .then(data => {
                if (data.status === 'success') {
                    const user = allUsers.find(u => u.id == userId);
                    if (user) user.is_bd = makeBd ? 1 : 0;
                    displayUsers();
                } else {
                    alert(data.message || 'Failed to update BD status');
                }
            })
            .catch(err => {
                alert('Request failed: ' + (err.message || 'Unknown error'));
            })
            .finally(() => {
                if (btnEl) {
                    btnEl.disabled = false;
                    btnEl.innerHTML = makeBd
                        ? '<i class="mdi mdi-account-check"></i> Set BD'
                        : '<i class="mdi mdi-account-remove"></i> Remove';
                }
            });
    }

    function setGlobalUser(userId, makeGlobal, btnEl) {
        if (btnEl) {
            btnEl.disabled = true;
            btnEl.innerHTML = '<span class="spinner-border spinner-border-sm" role="status"></span>';
        }
        const url = API_CONFIG.BASE_URL + API_CONFIG.ENDPOINTS.GLOBAL_MANAGEMENT;
        const opts = {
            method: 'POST',
            headers: {
                'Authorization': 'Bearer ' + API_CONFIG.AUTH_TOKEN,
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                action: makeGlobal ? 'set_global' : 'remove_global',
                user_id: userId
            })
        };
        fetch(url, opts)
            .then(r => r.json())
            .then(data => {
                if (data.status === 'success') {
                    const user = allUsers.find(u => u.id == userId);
                    if (user) user.is_global_id = makeGlobal ? 1 : 0;
                    displayUsers();
                } else {
                    alert(data.message || 'Failed to update Global status');
                }
            })
            .catch(err => {
                alert('Request failed: ' + (err.message || 'Unknown error'));
            })
            .finally(() => {
                if (btnEl) {
                    btnEl.disabled = false;
                    btnEl.innerHTML = makeGlobal
                        ? '<i class="mdi mdi-earth"></i> Set Global'
                        : '<i class="mdi mdi-earth-off"></i> Remove';
                }
            });
    }

    // ✅ Ban User Function
    function banUser(userId, userName) {
        // Find user data
        const user = allUsers.find(u => u.id == userId);

        // Update modal content
        document.getElementById('quickBanModalLabel').textContent = `Ban User: ${userName}`;
        document.getElementById('quickBanUserInfo').innerHTML = `
            <strong>User ID:</strong> ${userId}<br>
            <strong>Name:</strong> ${userName}<br>
            <strong>Email:</strong> ${user?.email || 'N/A'}
        `;

        // Reset form
        document.getElementById('quickBanUserId').value = userId;
        document.getElementById('quickBanDuration').value = '7days';
        document.getElementById('quickBanReason').value = 'Violation of community guidelines';
        document.getElementById('quickBanResult').style.display = 'none';

        // Show modal
        const modal = new bootstrap.Modal(document.getElementById('quickBanModal'));
        modal.show();
    }

    // ✅ Unban User Function
    function unbanUser(userId, userName) {
        // Find user data
        const user = allUsers.find(u => u.id == userId);

        // Update modal content
        document.getElementById('quickUnbanModalLabel').textContent = `Unban User: ${userName}`;
        document.getElementById('quickUnbanUserInfo').innerHTML = `
            <strong>User ID:</strong> ${userId}<br>
            <strong>Name:</strong> ${userName}<br>
            <strong>Email:</strong> ${user?.email || 'N/A'}<br>
            <strong>Ban Expires:</strong> ${user?.ban_expires_at ? new Date(user.ban_expires_at).toLocaleString() : 'Permanent'}
        `;

        // Reset form
        document.getElementById('quickUnbanUserId').value = userId;
        document.getElementById('quickUnbanReason').value = 'Admin decision';
        document.getElementById('quickUnbanResult').style.display = 'none';

        // Show modal
        const modal = new bootstrap.Modal(document.getElementById('quickUnbanModal'));
        modal.show();
    }

</script>

<style>
    .table-responsive {
        border-radius: 0.375rem;
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
    }

    .table {
        min-width: 800px;
        width: 100%;
    }

    .table td {
        vertical-align: middle;
        white-space: nowrap;
    }

    .table td.text-wrap {
        white-space: normal;
        word-wrap: break-word;
        max-width: 200px;
    }

    .user-management-avatar {
        position: relative;
        display: inline-flex;
        width: 44px;
        height: 44px;
        align-items: center;
        justify-content: center;
        overflow: hidden;
        border: 2px solid #e2e8f0;
        border-radius: 50%;
        background: #eef2ff;
        color: #4338ca;
        font-weight: 700;
        line-height: 1;
    }

    .user-management-avatar img {
        position: absolute;
        inset: 0;
        width: 100%;
        height: 100%;
        object-fit: cover;
    }

    .user-management-avatar-fallback {
        font-size: 1rem;
    }

    .user-profile-dp-editor {
        display: flex;
        align-items: flex-start;
        gap: 1rem;
        padding: 1rem;
        border: 1px solid #e2e8f0;
        border-radius: 0.5rem;
        background: #f8fafc;
    }

    .user-profile-dp-preview {
        position: relative;
        display: flex;
        width: 96px;
        height: 96px;
        min-width: 96px;
        min-height: 96px;
        aspect-ratio: 1 / 1;
        align-items: center;
        justify-content: center;
        overflow: hidden;
        border: 3px solid #dbeafe;
        border-radius: 50%;
        background: #e0e7ff;
        color: #3730a3;
        font-size: 2rem;
        font-weight: 700;
    }

    .user-profile-dp-preview img {
        position: absolute;
        inset: 0;
        width: 100%;
        height: 100%;
        object-fit: cover;
        object-position: center;
    }

    .user-profile-dp-controls {
        flex: 1 1 320px;
        min-width: 0;
    }

    .badge {
        font-size: 0.75em;
    }

    .btn-group-sm .btn {
        padding: 0.25rem 0.5rem;
        margin: 0.1rem;
    }

    @media (max-width: 768px) {
        .user-profile-dp-editor {
            flex-direction: column;
        }

        .table-responsive {
            font-size: 0.875rem;
        }

        .table {
            min-width: 1000px;
        }

        .btn-group-sm .btn {
            padding: 0.2rem 0.4rem;
            font-size: 0.75rem;
        }

        .table td.text-wrap {
            max-width: 150px;
        }
    }

    @media (max-width: 576px) {
        .table {
            min-width: 1200px;
        }

        .btn-group-sm .btn {
            padding: 0.15rem 0.3rem;
            font-size: 0.7rem;
        }
    }

    .modal-header {
        border-bottom: none;
    }

    .modal-footer {
        border-top: none;
    }

    .select-wrapper {
        position: relative;
    }

    .select-wrapper::after {
        content: "▼";
        font-size: 12px;
        position: absolute;
        right: 12px;
        top: 50%;
        transform: translateY(-50%);
        pointer-events: none;
        color: #6c757d;
    }

    .country-combobox {
        position: relative;
    }

    .country-combobox::after {
        content: "▼";
        font-size: 10px;
        position: absolute;
        right: 12px;
        top: 19px;
        color: #6c757d;
        pointer-events: none;
    }

    .country-combobox .form-control {
        padding-right: 2rem;
    }

    .country-combobox-menu {
        background: #fff;
        border: 1px solid #dee2e6;
        border-radius: 0.375rem;
        display: none;
        left: 0;
        max-height: 230px;
        overflow-y: auto;
        position: absolute;
        right: 0;
        top: calc(100% + 4px);
        z-index: 1065;
    }

    .country-combobox.is-open .country-combobox-menu {
        display: block;
    }

    .country-combobox-option {
        background: #fff;
        border: 0;
        color: #212529;
        display: block;
        padding: 0.5rem 0.75rem;
        text-align: left;
        width: 100%;
    }

    .country-combobox-option:hover,
    .country-combobox-option:focus {
        background: #f1f5f9;
        outline: none;
    }

    .country-combobox-empty {
        color: #6c757d;
        padding: 0.65rem 0.75rem;
    }
</style>

<script>
    (function () {
        const flags = window.ADMIN_ROLE_FLAGS || {};
        if (flags.canSeeEmail === false) {
            document.querySelectorAll('.admin-email-col, .admin-email-field').forEach(el => {
                el.style.display = 'none';
            });
        }
        if (flags.canTransferCountry === false) {
            const picker = document.getElementById('profileCountryPicker');
            if (picker) {
                picker.querySelectorAll('input').forEach(inp => { inp.readOnly = true; });
            }
        }
    })();
</script>

<?php
foot();
?>
